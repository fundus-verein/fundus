<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Erkennung\Erkennungsregeln;
use App\Dokumente\Erkennung\TesseractTexterkenner;
use App\Dokumente\Erkennung\Texterkenner;
use App\Dokumente\Stapel\Stapelanalyse;
use App\Dokumente\Stapel\Stapelteilung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\Support\MerkendeStapelerkennung;
use Tests\Support\Stapelscan;
use Tests\TestCase;

/**
 * Texterkennung für Anträge ohne QR-Code (Fachkonzept 11.9 Stufe 2). Die Regeltests laufen ohne
 * Programm; die Stapeltests lesen echte Seiten mit Tesseract (in der CI und im Image installiert).
 * Alle Texte sind erfunden.
 */
final class TexterkennungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /**
     * Eine Seite mit Titel und ein paar Zeilen. Alle Tests nehmen genau diese Seite, damit
     * QR-Suche und Tesseract sie nur einmal lesen (MerkendeStapelerkennung).
     */
    private const array SEITE_MIT_TITEL = ['titel' => 'Beitrittserklärung', 'zeilen' => 8];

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

    #[Test]
    public function die_regeln_vergleichen_ohne_ruecksicht_auf_schreibweise_und_zeilenumbrueche(): void
    {
        $regeln = new Erkennungsregeln;

        $treffer = $regeln->treffer("Verein der Freunde\nBEITRITTS-\nERKLÄRUNG  für Mitglieder");
        $this->assertSame('beitrittserklaerung', $treffer?->dokumentklasse);
        $this->assertSame('Beitrittserklärung', $treffer->stichwort);

        $this->assertNull($regeln->treffer('Einladung zum Sommerfest'));
        $this->assertNull($regeln->treffer(''));
    }

    /**
     * Jeder Tesseract-Prozess bekommt nur einen Kern, sonst bremsen sich mehrere gegenseitig aus (Audit 22.12.2026, P4).
     * Ein Ersatzprogramm im Suchpfad zeigt, was bei ihm ankommt.
     */
    #[Test]
    public function jeder_tesseract_prozess_nutzt_nur_einen_kern(): void
    {
        $ordner = sys_get_temp_dir().'/fundus-tesseract-'.bin2hex(random_bytes(4));
        mkdir($ordner);
        file_put_contents($ordner.'/tesseract', "#!/bin/sh\necho \"Kerne: \$OMP_THREAD_LIMIT\"\n");
        chmod($ordner.'/tesseract', 0755);
        $pfad = (string) getenv('PATH');
        putenv("PATH={$ordner}:{$pfad}");
        try {
            $erkenner = new TesseractTexterkenner;
            $this->assertSame('Kerne: 1', trim($erkenner->lesen('seite.png')));
            $this->assertSame(['Kerne: 1', 'Kerne: 1'], array_map(trim(...), $erkenner->mehrereLesen(['a.png', 'b.png'], 2)));
        } finally {
            putenv("PATH={$pfad}");
            unlink($ordner.'/tesseract');
            rmdir($ordner);
        }
    }

    #[Test]
    public function bei_mehreren_treffern_gewinnt_der_titel_oben(): void
    {
        $text = "Kündigung der Mitgliedschaft\n\nAnlage: bitte Beitrittserklärung beilegen";
        $this->assertSame('kuendigung', (new Erkennungsregeln)->treffer($text)?->dokumentklasse);
    }

    #[Test]
    public function abgeschaltete_regeln_und_arten_zaehlen_nicht(): void
    {
        Kontextpflicht::testaufbau(fn () => DB::table('erkennungsregel')->where('stichwort', 'Beitrittserklärung')->update(['aktiv' => false]));
        $this->assertNull((new Erkennungsregeln)->treffer('Beitrittserklärung'));

        Kontextpflicht::testaufbau(fn () => DB::table('dokumentklasse')->where('schluessel', 'kuendigung')->update(['aktiv' => false]));
        $this->assertNull((new Erkennungsregeln)->treffer('Austrittserklärung'));
        $this->assertSame('beitrittserklaerung', (new Erkennungsregeln)->treffer('Aufnahmeantrag')?->dokumentklasse);
    }

    #[Test]
    public function ein_stichwort_ohne_substanz_wird_abgelehnt(): void
    {
        $this->expectException(QueryException::class);
        DB::table('erkennungsregel')->insert(['dokumentklasse' => 'rechnung', 'stichwort' => 'Re.']);
    }

    #[Test]
    public function der_original_stapel_laeuft_nach_drei_monaten_aus(): void
    {
        $this->assertSame(3, (int) DB::table('aufbewahrungsklasse')->where('schluessel', 'scanstapel')->value('frist_monate'));
        $this->assertSame('scanstapel', DB::table('dokumentklasse')->where('schluessel', 'scanstapel')->value('aufbewahrungsklasse'));
    }

    #[Test]
    #[Group('langsam')]
    public function tesseract_liest_den_titel_und_die_erkennung_schlaegt_ein_dokument_vor(): void
    {
        ['version' => $version] = $this->stapel([
            ['zeilen' => 6],
            self::SEITE_MIT_TITEL,
            ['zeilen' => 6],
        ]);

        app(Stapelanalyse::class)->analysieren($version);

        $seite = fn (int $nummer): \stdClass => DB::table('stapelanalyse_seite')->where('dokument_version_id', $version)->where('seite', $nummer)->sole();
        $this->assertSame('Anfang', $seite(2)->rolle);
        $this->assertSame('beitrittserklaerung', $seite(2)->dokumentklasse);
        $this->assertSame('Beitrittserklärung', $seite(2)->erkannt_stichwort);
        $this->assertTrue((bool) $seite(2)->beginnt_dokument);

        // Die Seite ohne Titel hängt am Antrag davor. Dass eine Seite mit Titel neu beginnt, zeigt Seite 2;
        // eine vierte Seite mit zweitem Titel kostete gut 1,5 s Tesseract ohne neue Aussage.
        $this->assertSame('Ohne Kennung', $seite(3)->rolle);
        $this->assertFalse((bool) $seite(3)->beginnt_dokument);

        // Die erste Seite ohne Titel beginnt trotzdem ein Schriftstück (erste Seite)
        $this->assertNull($seite(1)->erkannt_stichwort);
        $this->assertSame('Leerseiten + Text', DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('verfahren'));

        $teile = app(Stapelteilung::class)->teile($version);
        $this->assertCount(2, $teile);
        $this->assertSame('beitrittserklaerung', $teile[1]->dokumentklasse);
        $this->assertSame([2, 3], $teile[1]->seiten);
    }

    #[Test]
    public function der_gelesene_text_wird_nicht_gespeichert(): void
    {
        ['version' => $version] = $this->stapel([self::SEITE_MIT_TITEL]);
        app(Stapelanalyse::class)->analysieren($version);

        $this->assertSame(
            ['dokument_version_id', 'seite', 'rolle', 'dokumentklasse', 'beginnt_dokument', 'ausgeschlossen', 'beginnt_dokument_vorschlag', 'ausgeschlossen_vorschlag', 'erkannt_stichwort', 'ki_beginnt', 'ki_dokumentklasse', 'art_gewaehlt', 'gelernt_dokumentklasse', 'gelernt_sicherheit', 'gelernt_beginnt', 'lesestand', 'von_hand'],
            array_keys((array) DB::table('stapelanalyse_seite')->sole()),
        );
        // Fürs Lernen nur gehashte Wortzähler (26.11.2026): Fächer als Zahlen, kein Wort der Seite
        $merkmal = DB::table('stapelanalyse_merkmal')->sole();
        $this->assertSame(['dokument_version_id', 'seite', 'merkmale', 'schluessel'], array_keys((array) $merkmal));
        $faecher = json_decode((string) $merkmal->merkmale, true);
        $this->assertNotEmpty($faecher);
        foreach ($faecher as $fach => $anzahl) {
            $this->assertMatchesRegularExpression('/^\d+$/', (string) $fach);
            $this->assertIsInt($anzahl);
        }
        $this->assertStringNotContainsStringIgnoringCase('beitritt', (string) $merkmal->merkmale);
    }

    #[Test]
    public function der_schalter_in_den_vereinsparametern_stellt_die_texterkennung_ab(): void
    {
        app(Vereinsparameter::class)->festlegen('dokumente.stapel_texterkennung', '2027-01-01', false, heute: '2027-01-01');
        $this->app->bind(Texterkenner::class, fn (): Texterkenner => new class implements Texterkenner
        {
            public function lesen(string $bild): string
            {
                throw new \LogicException('Darf nicht aufgerufen werden.');
            }
        });
        ['version' => $version] = $this->stapel([self::SEITE_MIT_TITEL]);

        $this->travelTo('2027-01-20');
        app(Stapelanalyse::class)->analysieren($version);

        $this->assertSame('Ohne Kennung', DB::table('stapelanalyse_seite')->where('dokument_version_id', $version)->value('rolle'));
        $this->assertSame('Leerseiten', DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('verfahren'));
    }

    #[Test]
    public function faellt_das_programm_aus_bleibt_der_stapel_von_hand_teilbar(): void
    {
        $this->app->bind(Texterkenner::class, fn (): Texterkenner => new class implements Texterkenner
        {
            public function lesen(string $bild): string
            {
                throw new \RuntimeException('tesseract fehlt');
            }
        });
        ['version' => $version] = $this->stapel([
            ['zeilen' => 6],
            self::SEITE_MIT_TITEL,
        ]);

        $this->assertSame(2, app(Stapelanalyse::class)->analysieren($version));

        $this->assertSame('Ohne Kennung', DB::table('stapelanalyse_seite')->where('dokument_version_id', $version)->where('seite', 1)->value('rolle'));
        $this->assertSame('Ohne Kennung', DB::table('stapelanalyse_seite')->where('dokument_version_id', $version)->where('seite', 2)->value('rolle'));
        $this->assertSame('Leerseiten', DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('verfahren'));
    }

    /**
     * @param  list<array{qr?: string, leer?: bool, zeilen?: int, titel?: string}>  $seiten
     * @return array{dokument: int, version: int}
     */
    private function stapel(array $seiten): array
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'stapel');
        Stapelscan::schreiben($seiten, $pfad);
        try {
            $dokument = app(Dokumente::class)->ablegen($pfad, 'scan.pdf', 'Scan', Eingangsweg::Scan, '2027-01-20');
        } finally {
            unlink($pfad);
        }

        return ['dokument' => $dokument, 'version' => (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id')];
    }
}
