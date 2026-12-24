<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Einordnung;
use App\Dokumente\Stapel\Pdfwerkzeug;
use App\Dokumente\Stapel\Stapelanalyse;
use App\Dokumente\Stapel\Stapelteilung;
use App\Dokumente\Stapel\UebergrosseSeite;
use App\Models\Dokument;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\LeeresPdf;
use Tests\Support\MerkendeStapelerkennung;
use Tests\Support\Stapelscan;
use Tests\TestCase;

/** Scan-Stapel erkennen, korrigieren und in Teildokumente aufteilen (Fachkonzept 11.7, 11.9) */
final class StapelTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        // Echte Erkennung, aber jede Seite nur einmal je Testprozess (siehe dort)
        MerkendeStapelerkennung::einschalten($this->app);
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Schriftfuehrung);
        $this->actingAs($user);
    }

    /**
     * Sieben Seiten, wie sie nach einem Elternabend aus dem Scanner kommen (alle Angaben erfunden):
     *   1–2 Beitrittserklärung mit Mandat (Titel auf Seite 1)
     *   3   leere Rückseite
     *   4–5 Austrittserklärung (Titel auf Seite 4)
     *   6–7 weitere Beitrittserklärung
     * Gleiche Seiten ergeben gleiche Bilder; Tesseract liest so nur vier verschiedene Seiten (MerkendeStapelerkennung).
     *
     * @param  list<array{qr?: string, leer?: bool, zeilen?: int, titel?: string}>|null  $seiten
     * @return array{dokument: int, version: int}
     */
    private function stapel(?array $seiten = null): array
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'stapel');
        Stapelscan::schreiben($seiten ?? [
            ['titel' => 'Beitrittserklärung', 'zeilen' => 8],
            [],
            ['leer' => true],
            ['titel' => 'Austrittserklärung', 'zeilen' => 8],
            ['zeilen' => 6],
            ['titel' => 'Beitrittserklärung', 'zeilen' => 8],
            [],
        ], $pfad);
        try {
            $dokument = app(Dokumente::class)->ablegen($pfad, 'scan-2027-01-20.pdf', 'Scan Elternabend', Eingangsweg::Scan, '2027-01-20');
        } finally {
            unlink($pfad);
        }

        return ['dokument' => $dokument, 'version' => (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id')];
    }

    #[Test]
    #[Group('langsam')]
    public function die_erkennung_liest_titel_findet_leerseiten_und_schlaegt_die_teile_vor(): void
    {
        ['version' => $version] = $this->stapel();

        $this->assertSame(7, app(Stapelanalyse::class)->analysieren($version));

        $seiten = app(Stapelteilung::class)->seiten($version);
        $this->assertSame(['Anfang', 'Ohne Kennung', 'Leer', 'Anfang', 'Ohne Kennung', 'Anfang', 'Ohne Kennung'], array_column($seiten, 'rolle'));
        $this->assertSame('beitrittserklaerung', $seiten[0]->dokumentklasse);
        $this->assertSame('kuendigung', $seiten[3]->dokumentklasse);
        $this->assertSame('Leerseiten + Text', DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('verfahren'));

        $teile = app(Stapelteilung::class)->teile($version);
        $this->assertSame([[1, 2], [4, 5], [6, 7]], array_map(fn ($t) => $t->seiten, $teile));
        $this->assertSame(['beitrittserklaerung', 'kuendigung', 'beitrittserklaerung'], array_map(fn ($t) => $t->dokumentklasse, $teile));

        // Die Analyse legt noch kein Dokument an (I35: ein Vorschlag ändert nie selbst Fachdaten)
        $this->assertSame(1, DB::table('dokument')->count());
        $this->assertSame(0, DB::table('dokument_teil')->count());
    }

    #[Test]
    public function ein_stapel_wird_nur_einmal_erkannt(): void
    {
        ['version' => $version] = $this->stapel();
        app(Stapelanalyse::class)->analysieren($version);

        $this->expectExceptionMessage('schon erkannt');
        app(Stapelanalyse::class)->analysieren($version);
    }

    #[Test]
    public function eine_uebergrosse_seite_bekommt_eine_meldung_statt_eines_speicherueberlaufs(): void
    {
        // A4 und ein Bauplan von 141 × 71 cm (größer als DIN A0)
        $pfad = (string) tempnam(sys_get_temp_dir(), 'plan');
        LeeresPdf::schreiben([[595, 842], [4000, 2000]], $pfad);
        $dokument = app(Dokumente::class)->ablegen($pfad, 'bauplan.pdf', 'Bauplan', Eingangsweg::Upload, '2027-01-20');
        unlink($pfad);
        $version = (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');

        try {
            app(Stapelanalyse::class)->analysieren($version);
            $this->fail('Die übergroße Seite muss abgelehnt werden.');
        } catch (UebergrosseSeite $e) {
            $this->assertStringStartsWith('Seite 2 ist 141,1 × 70,6 cm groß.', $e->getMessage());
        }
        $this->assertSame(0, DB::table('stapelanalyse_seite')->where('dokument_version_id', $version)->count());
    }

    #[Test]
    public function ein_bild_ist_ein_eingang_mit_einer_seite(): void
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'bild');
        file_put_contents($pfad, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $dokument = app(Dokumente::class)->ablegen($pfad, 'foto.png', 'Foto', Eingangsweg::Upload, '2027-01-20');
        unlink($pfad);
        $version = (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');

        // Seit „Eingang bearbeiten“ liest die Analyse auch Bilder: ein Bild ist eine Seite
        $this->assertSame(1, app(Stapelanalyse::class)->analysieren($version));
        $this->assertSame(1, DB::table('stapelanalyse_seite')->where('dokument_version_id', $version)->count());
    }

    #[Test]
    #[Group('langsam')]
    public function qr_codes_teilen_nichts_mehr(): void
    {
        // Auch die früheren Fundus-Kennungen und Trennblätter nicht (24.11.2026): geteilt wird von Hand
        ['version' => $version] = $this->stapel([
            ['qr' => 'FV1|TRENNER'],
            ['qr' => 'BCD|002|1|SCT|BICXXXXX|Beispielverein|DE02120300000000202051|EUR12.34'],
            ['qr' => 'FV1|EINTRITT|neu|F-2027-0001|1/1'],
        ]);

        app(Stapelanalyse::class)->analysieren($version);

        $seiten = DB::table('stapelanalyse_seite')->where('dokument_version_id', $version)->orderBy('seite')->get();
        $this->assertSame(['Ohne Kennung', 'Ohne Kennung', 'Ohne Kennung'], $seiten->pluck('rolle')->all());
        $this->assertCount(1, app(Stapelteilung::class)->teile($version));
    }

    #[Test]
    public function in_einzelseiten_auftrennen_und_wieder_verbinden(): void
    {
        ['version' => $version] = $this->stapel();
        app(Stapelanalyse::class)->analysieren($version);
        $teilung = app(Stapelteilung::class);

        // Jede Seite ein Schriftstück; die leere Rückseite bleibt weggelassen
        $teilung->alleSeitenTrennen($version, true);
        $this->assertSame([[1], [2], [4], [5], [6], [7]], array_map(fn ($t) => $t->seiten, $teilung->teile($version)));

        // Alles ein Schriftstück, wieder ohne die leere Seite
        $teilung->alleSeitenTrennen($version, false);
        $this->assertSame([[1, 2, 4, 5, 6, 7]], array_map(fn ($t) => $t->seiten, $teilung->teile($version)));
        // Der Vorschlag der Erkennung bleibt daneben stehen (Trefferquote, 11.9)
        $this->assertTrue($teilung->seiten($version)[3]->beginnt_dokument_vorschlag);

        $teilung->uebernehmen($version, [1 => 'sonstiges']);
        $this->expectExceptionMessage('schon aufgeteilt');
        $teilung->alleSeitenTrennen($version, true);
    }

    #[Test]
    public function korrigieren_aendert_die_teile_und_laesst_den_vorschlag_stehen(): void
    {
        ['version' => $version] = $this->stapel();
        app(Stapelanalyse::class)->analysieren($version);
        $teilung = app(Stapelteilung::class);

        // Seite 5 ist ein eigener Antrag ohne Titel
        $teilung->beginnSetzen($version, 5, true);
        // Die Rückseite von Seite 3 soll doch mit
        $teilung->ausschlussSetzen($version, 3, false);

        $this->assertSame([[1, 2, 3], [4], [5], [6, 7]], array_map(fn ($t) => $t->seiten, $teilung->teile($version)));

        $fuenf = $teilung->seiten($version)[4];
        $this->assertTrue($fuenf->beginnt_dokument);
        $this->assertFalse($fuenf->beginnt_dokument_vorschlag, 'Der Vorschlag des Systems bleibt für die Trefferquote erhalten.');
        $this->assertTrue($teilung->seiten($version)[2]->ausgeschlossen_vorschlag);
    }

    #[Test]
    public function uebernehmen_legt_dokumente_mit_eigener_datei_art_und_verweis_an(): void
    {
        ['dokument' => $stapel, 'version' => $version] = $this->stapel();
        app(Stapelanalyse::class)->analysieren($version);
        $teilung = app(Stapelteilung::class);

        $ids = $teilung->uebernehmen($version, [1 => 'beitrittserklaerung', 2 => 'kuendigung', 3 => null]);

        $this->assertCount(3, $ids);
        $dokumente = DB::table('dokument')->whereIn('id', $ids)->orderBy('id')->get();
        $this->assertCount(3, $dokumente);

        // Art, Status, Eingang und Weg: erst die Art macht aus „neu“ ein klassifiziertes Dokument
        $this->assertSame(['beitrittserklaerung', 'kuendigung', null], $dokumente->pluck('dokumentklasse')->all());
        $this->assertSame(['klassifiziert', 'klassifiziert', 'neu'], $dokumente->pluck('status')->all());
        $this->assertSame(['2027-01-20', '2027-01-20', '2027-01-20'], $dokumente->pluck('eingangsdatum')->all());
        $this->assertSame(['Scan', 'Scan', 'Scan'], $dokumente->pluck('eingangsweg')->all());
        $this->assertSame('Beitrittserklärung (Seite 1–2) aus Scan Elternabend', $dokumente->get(0)?->titel);
        $this->assertSame('Dokument (Seite 6–7) aus Scan Elternabend', $dokumente->get(2)?->titel);

        // Verweis auf den Stapel mit den Seiten
        $verweise = DB::table('dokument_teil')->whereIn('dokument_id', $ids)->orderBy('dokument_id')->get();
        $this->assertSame([$version, $version, $version], $verweise->pluck('quelle_version_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['{1,2}', '{4,5}', '{6,7}'], $verweise->pluck('seiten')->all());

        // Jedes Teil ist eine eigene PDF-Datei mit genau den Seiten, und die Datei passt zur Prüfsumme
        $zahlen = [];
        foreach ($ids as $id) {
            $v = DB::table('dokument_version')->where('dokument_id', $id)->first();
            $this->assertNotNull($v);
            $this->assertSame('application/pdf', $v->mime);
            $inhalt = Dokumente::ablage()->get(Dokumente::ablagepfad((string) $v->sha256));
            $this->assertSame($v->sha256, hash('sha256', (string) $inhalt));
            $datei = (string) tempnam(sys_get_temp_dir(), 'teil');
            file_put_contents($datei, $inhalt);
            $zahlen[] = app(Pdfwerkzeug::class)->seitenzahl($datei);
            unlink($datei);
        }
        $this->assertSame([2, 2, 2], $zahlen);

        // Ein Teil liegt noch im Eingang: Der Stapel wartet dort mit (26.11.2026, Entscheidung „Teile bleiben im Eingang“)
        $this->assertNull(DB::table('dokument')->where('id', $stapel)->value('dokumentklasse'));
        $this->assertSame(1, DB::table('dokument_version')->where('dokument_id', $stapel)->count());
        $this->assertNotNull(DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('uebernommen_am'));

        // Ist das letzte Teil eingeordnet, wird der Stapel „Scan-Stapel“ (kurze Frist) und verlässt den Eingang
        app(Dokumente::class)->klassifizieren($ids[2], 'beitrittserklaerung');
        $this->assertSame('scanstapel', DB::table('dokument')->where('id', $stapel)->value('dokumentklasse'));
        $this->assertSame('klassifiziert', DB::table('dokument')->where('id', $stapel)->value('status'));
    }

    #[Test]
    public function aufteilen_legt_die_teile_ohne_klasse_im_eingang_an(): void
    {
        ['dokument' => $stapel, 'version' => $version] = $this->stapel();
        app(Stapelanalyse::class)->analysieren($version);

        $ids = app(Stapelteilung::class)->aufteilen($version);

        // Alle Teile „neu“ im Eingang, der Titel nennt den Vorschlag (Erkennungsregel)
        $dokumente = DB::table('dokument')->whereIn('id', $ids)->orderBy('id')->get();
        $this->assertSame([null, null, null], $dokumente->pluck('dokumentklasse')->all());
        $this->assertSame(['neu', 'neu', 'neu'], $dokumente->pluck('status')->all());
        $this->assertSame('Beitrittserklärung (Seite 1–2) aus Scan Elternabend', $dokumente->get(0)?->titel);
        $this->assertSame('Kündigung (Seite 4–5) aus Scan Elternabend', $dokumente->get(1)?->titel);
        // Der Einordnen-Dialog findet den Vorschlag über den Stapel
        $this->assertSame('kuendigung', app(Einordnung::class)->teilImStapel($ids[1])?->dokumentklasse);
        $this->assertNull(DB::table('dokument')->where('id', $stapel)->value('dokumentklasse'));

        // Einordnen eins nach dem anderen; erst mit dem letzten geht der Stapel aus dem Eingang
        app(Einordnung::class)->einordnen($ids[0], 'beitrittserklaerung');
        app(Einordnung::class)->einordnen($ids[1], 'kuendigung');
        $this->assertSame('neu', DB::table('dokument')->where('id', $stapel)->value('status'));
        // Die Dokumentliste zeigt am Stapel, wie weit das Einordnen ist („aufgeteilt, 2 von 3 Teilen eingeordnet“)
        $zeile = Dokument::mitVorschlag(Dokument::liste())->where('dokument.id', $stapel)->firstOrFail();
        $this->assertSame([3, 2], [$zeile->stapel_teile, $zeile->stapel_teile_eingeordnet]);
        app(Einordnung::class)->einordnen($ids[2], 'beitrittserklaerung');
        $this->assertSame('scanstapel', DB::table('dokument')->where('id', $stapel)->value('dokumentklasse'));
    }

    #[Test]
    public function ein_einziges_schriftstueck_wird_eingeordnet_statt_aufgeteilt(): void
    {
        ['version' => $version] = $this->stapel([['titel' => 'Beitrittserklärung', 'zeilen' => 8], []]);
        app(Stapelanalyse::class)->analysieren($version);

        $this->expectExceptionMessage('direkt einordnen');
        app(Stapelteilung::class)->aufteilen($version);
    }

    #[Test]
    public function ein_aufgeteilter_stapel_laesst_sich_nicht_noch_einmal_aufteilen_oder_aendern(): void
    {
        ['version' => $version] = $this->stapel();
        app(Stapelanalyse::class)->analysieren($version);
        $teilung = app(Stapelteilung::class);
        $teilung->uebernehmen($version, []);

        try {
            $teilung->uebernehmen($version, []);
            $this->fail('Zweites Aufteilen muss scheitern.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('schon aufgeteilt', $e->getMessage());
        }
        $this->expectExceptionMessage('schon aufgeteilt');
        $teilung->beginnSetzen($version, 2, true);
    }

    #[Test]
    public function ohne_seite_oder_mit_unbekannter_art_wird_nichts_angelegt(): void
    {
        ['version' => $version] = $this->stapel([['titel' => 'Beitrittserklärung', 'zeilen' => 8]]);
        app(Stapelanalyse::class)->analysieren($version);
        $teilung = app(Stapelteilung::class);

        try {
            $teilung->uebernehmen($version, [1 => 'gibt_es_nicht']);
            $this->fail('Eine unbekannte Art muss abgelehnt werden.');
        } catch (\DomainException) {
            $this->assertSame(0, DB::table('dokument_teil')->count());
        }

        $teilung->ausschlussSetzen($version, 1, true);
        $this->expectExceptionMessage('keine Seite übrig');
        $teilung->uebernehmen($version, []);
    }

    #[Test]
    public function die_einstellungen_aus_den_vereinsparametern_wirken(): void
    {
        $parameter = app(Vereinsparameter::class);
        $this->assertTrue($parameter->wert('dokumente.stapel_leerseiten_entfernen', '2027-01-20'));
        $this->assertSame('an das vorige Dokument anhängen', $parameter->wert('dokumente.stapel_seite_ohne_kennung', '2027-01-20'));
    }
}
