<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Erkennung\LernendeErkennung;
use App\Dokumente\Erkennung\Wortmerkmale;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/**
 * Lernende Erkennung aus gehashten Wortmerkmalen (Fachkonzept 11.9; 26.11.2026, Entscheidung „Nur Wortmerkmale (gehasht)“). Die Beispielseiten entstehen ohne Tesseract direkt
 * als Merkmale aus erfundenem Text; das Lesen selbst prüfen TexterkennungTest und EingangBildmodellTest.
 */
final class LernendeErkennungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->travelTo('2027-03-02 10:00');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Schriftfuehrung);
        $this->actingAs($user);
    }

    /**
     * Ein gelesener Eingang wie nach der Stapelanalyse: Dokument mit Klasse (oder ohne, also noch nicht eingeordnet),
     * je Seite eine Zeile in stapelanalyse_seite und ihre Wortmerkmale.
     *
     * @param  list<string>  $seiten  erfundener Text je Seite
     * @param  string|null  $gelernt  was die lernende Erkennung damals für die Seiten vorgeschlagen hat
     */
    private function eingang(array $seiten, ?string $klasse, ?string $gelernt = null): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'lern');
        file_put_contents($pfad, "%PDF-1.4\n% ".uniqid()."\n%%EOF\n");
        $dokument = app(Dokumente::class)->ablegen($pfad, 'Scan.pdf', 'Scan', Eingangsweg::Scan, '2027-03-01', $klasse);
        unlink($pfad);
        $version = (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');
        // Testaufbau am Dienst vorbei (Stapelanalyse): eigener Vorgang wegen der Kontextpflicht (E-07)
        Kontextpflicht::testaufbau(function () use ($version, $seiten, $gelernt): void {
            DB::table('stapelanalyse')->insert(['dokument_version_id' => $version, 'seitenzahl' => count($seiten), 'verfahren' => 'Leerseiten + Text']);
            foreach ($seiten as $i => $text) {
                $seite = $i + 1;
                DB::table('stapelanalyse_seite')->insert([
                    'dokument_version_id' => $version, 'seite' => $seite, 'rolle' => 'Ohne Kennung',
                    'beginnt_dokument' => $seite === 1, 'ausgeschlossen' => false, 'beginnt_dokument_vorschlag' => $seite === 1, 'ausgeschlossen_vorschlag' => false,
                    'gelernt_dokumentklasse' => $gelernt, 'gelernt_sicherheit' => $gelernt === null ? null : 90,
                ]);
                DB::table('stapelanalyse_merkmal')->insert([
                    'dokument_version_id' => $version, 'seite' => $seite,
                    'merkmale' => json_encode(Wortmerkmale::aus($text), JSON_FORCE_OBJECT), 'schluessel' => Wortmerkmale::kennung(),
                ]);
            }
        });

        return $version;
    }

    /** @return array{klasse: ?string, sicherheit: ?int, beginnt: ?bool}|null */
    private function vorschlag(string $text): ?array
    {
        return app(LernendeErkennung::class)->vorschlagen([1 => Wortmerkmale::aus($text)])[1] ?? null;
    }

    #[Test]
    public function die_merkmale_enthalten_keinen_text_keine_zahlen_und_zaehlen_den_kopf_doppelt(): void
    {
        $merkmale = Wortmerkmale::aus("Rechnung\nIBAN DE02120300000000202051 Betrag 84,50 EUR am 01.03.2027\nab");

        // „rechnung“ und „^rechnung“ (Kopfwort), „iban“, „^iban“, „betrag“, „^betrag“, „eur“, „^eur“; ohne Ziffernwörter, ohne „am“, „ab“
        $this->assertSame(8, array_sum($merkmale));
        foreach (array_keys($merkmale) as $fach) {
            $this->assertGreaterThanOrEqual(0, $fach);
            $this->assertLessThan(Wortmerkmale::FAECHER, $fach);
        }
        $this->assertSame($merkmale, Wortmerkmale::aus("RECHNUNG\niban 99 betrag eur"), 'gleich unabhängig von Schreibweise und Zahlen');
        $this->assertSame([], Wortmerkmale::aus('12,50 € 2027 a b'));

        // Mit einem anderen APP_KEY landen dieselben Wörter in anderen Fächern
        $kennung = Wortmerkmale::kennung();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        $this->assertNotSame($kennung, Wortmerkmale::kennung());
        $this->assertNotSame($merkmale, Wortmerkmale::aus("Rechnung\nIBAN Betrag EUR"));
    }

    #[Test]
    public function schlagwoerter_aus_den_erkennungsregeln_wirken_vom_ersten_tag_an(): void
    {
        $this->assertSame(0, (int) DB::table('stapelanalyse_merkmal')->count(), 'kein Lernmaterial in der leeren Datenbank');

        $vorschlag = $this->vorschlag("Beitrittserklärung\nHiermit erkläre ich meinen Beitritt zum Förderverein");

        $this->assertSame('beitrittserklaerung', $vorschlag['klasse'] ?? null);
        $this->assertGreaterThanOrEqual(80, $vorschlag['sicherheit'] ?? 0);
        $this->assertNull($vorschlag['beginnt'] ?? null, 'den Beginn lernt sie nur aus echten Einordnungen');
        $this->assertSame([], app(LernendeErkennung::class)->vorschlagen([1 => []]), 'eine Seite ohne Wörter bekommt nichts');
        $this->assertNull($this->vorschlag("Einladung zum Sommerfest\nim Garten hinter der Turnhalle"), 'unbekannte Wörter sagen nichts');
    }

    #[Test]
    public function sie_lernt_aus_eingeordneten_dokumenten_und_nicht_aus_offenen(): void
    {
        $lieferung = "Papierhaus Beispiel\nDruckerpapier Toner Ordner Klammern\nLieferung frei Haus, zahlbar ohne Abzug";
        $this->assertNotSame('rechnung', $this->vorschlag($lieferung)['klasse'] ?? null, 'ohne Beispiele kennt sie den Händler nicht');

        // Noch nicht eingeordnete Eingänge zählen nicht
        foreach (range(1, 3) as $i) {
            $this->eingang([$lieferung], null);
        }
        $this->assertNotSame('rechnung', $this->vorschlag($lieferung)['klasse'] ?? null);

        foreach (range(1, 3) as $i) {
            $this->eingang(["Papierhaus Beispiel\nDruckerpapier Toner Kopierpapier\nZahlbar ohne Abzug"], 'rechnung');
        }
        $vorschlag = $this->vorschlag($lieferung);
        $this->assertSame('rechnung', $vorschlag['klasse'] ?? null);
        $this->assertGreaterThanOrEqual(80, $vorschlag['sicherheit'] ?? 0);

        // Ausgeschaltet schlägt sie nichts vor (der Lesevorgang fragt eingeschaltet() vorher)
        app(Vereinsparameter::class)->festlegen('dokumente.lernende_erkennung', '2027-01-01', false, heute: '2027-03-02');
        $this->assertFalse(app(LernendeErkennung::class)->eingeschaltet());
    }

    #[Test]
    public function den_beginn_eines_schriftstuecks_lernt_sie_aus_aufgeteilten_seiten(): void
    {
        $anschreiben = "Förderverein Musterstadt\nSehr geehrte Damen und Herren\nmit freundlichen Grüßen";
        $anlage = "Anlage Aufstellung\nPosition Menge Einzelpreis Summe\nFortsetzung der Tabelle";
        foreach (range(1, LernendeErkennung::MINDESTENS_SEITEN / 2) as $i) {
            $this->eingang([$anschreiben, $anlage], 'sonstiges');
        }

        $this->assertTrue($this->vorschlag($anschreiben)['beginnt'] ?? null);
        $this->assertFalse($this->vorschlag($anlage)['beginnt'] ?? null);
    }

    #[Test]
    public function der_stand_zaehlt_beispielseiten_und_richtige_vorschlaege(): void
    {
        $text = "Papierhaus Beispiel\nDruckerpapier Toner";
        $this->eingang([$text], 'rechnung', gelernt: 'rechnung');
        $this->eingang([$text], 'rechnung', gelernt: 'kuendigung');
        $versionen = [2 => $this->eingang([$text], 'rechnung')];
        // Merkmale mit einem früheren Schlüssel (anderer APP_KEY) zählen nicht
        $alt = DB::table('stapelanalyse_merkmal')->where('dokument_version_id', $versionen[2])->sole();
        DB::table('stapelanalyse_merkmal')->where('dokument_version_id', $versionen[2])->delete();
        DB::table('stapelanalyse_merkmal')->insert(['dokument_version_id' => $versionen[2], 'seite' => 1, 'merkmale' => $alt->merkmale, 'schluessel' => 'veraltet']);

        $stand = app(LernendeErkennung::class)->stand();

        $this->assertSame([2, 0, 1, 2], [$stand['seiten'], $stand['klassen'], $stand['richtig'], $stand['vorschlaege']]);
        $this->assertGreaterThanOrEqual(2, $stand['schlagwortklassen']);
        $this->assertTrue($stand['bereit']);
    }
}
