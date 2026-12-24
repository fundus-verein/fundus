<?php

declare(strict_types=1);

namespace Tests\Feature\Adressen;

use App\Adressen\Abgleichergebnis;
use App\Adressen\Adressabgleich;
use App\Adressen\Adressverzeichnis;
use App\Adressen\Fundgrund;
use App\Adressen\Pruefergebnis;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Einordnung einer Anschrift in die Ergebnisgruppen des Abgleichs (Fachkonzept 18.7, E-55) */
final class AdressabgleichTest extends TestCase
{
    use DatabaseTransactions;
    use MitAdressverzeichnis;

    private const HEUTE = '2027-03-01';

    protected function setUp(): void
    {
        parent::setUp();
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis();
    }

    /** @param  array<string, ?string>  $anschrift */
    private function pruefen(array $anschrift): Pruefergebnis
    {
        return app(Adressabgleich::class)->pruefen($anschrift + ['land' => 'DE'], self::HEUTE);
    }

    #[Test]
    public function gleiche_schreibweise_ist_bestaetigt(): void
    {
        $e = $this->pruefen(['strasse' => 'Hauptstraße', 'hausnummer' => '5', 'plz' => '68259', 'ort' => 'Mannheim']);

        $this->assertSame(Abgleichergebnis::Bestaetigt, $e->ergebnis);
        $this->assertSame(100, $e->aehnlichkeit);
        $this->assertSame('5', $e->vorschlaege[0]->hausnummer, 'das Haus kennt das Verzeichnis');
    }

    #[Test]
    public function abgekuerzte_strasse_gilt_als_bestaetigt(): void
    {
        // Nur Schreibweise anders: keine Korrektur wert (19.11.2026)
        $e = $this->pruefen(['strasse' => 'Meerwiesenstr.', 'hausnummer' => '23', 'plz' => '68163', 'ort' => 'Mannheim']);

        $this->assertSame(Abgleichergebnis::Bestaetigt, $e->ergebnis);
    }

    #[Test]
    public function fremde_strasse_wird_nicht_vorgeschlagen(): void
    {
        // In 68163 gibt es Draisstraße und Lanzstraße, aber keine ähnliche
        $e = $this->pruefen(['strasse' => 'Gibtesnichtweg', 'hausnummer' => '23', 'plz' => '68163', 'ort' => 'Mannheim']);

        $this->assertSame(Abgleichergebnis::NichtGefunden, $e->ergebnis);
        $this->assertSame(Fundgrund::StrasseFehlt, $e->grund);
        $this->assertSame([], $e->vorschlaege);
    }

    #[Test]
    public function schwache_treffer_bleiben_fuer_den_regler_aufgehoben(): void
    {
        // 2.12.2026: Der Regler der Abgleichliste soll die Schärfe ändern. Dafür hebt der Abgleich auch Treffer unter
        // der Schwelle auf, mit einer Ähnlichkeit darunter; als Ergebnis zählen sie nicht.
        $e = $this->pruefen(['strasse' => 'Merwsnstraße', 'hausnummer' => '23', 'plz' => '68163', 'ort' => 'Mannheim']);

        $this->assertSame(Abgleichergebnis::NichtGefunden, $e->ergebnis);
        $this->assertSame([], $e->vorschlaege);
        $this->assertNotSame([], $e->kandidaten);
        $this->assertSame('Meerwiesenstraße', $e->kandidaten[0][0]->strasse);
        $this->assertLessThan(60, $e->kandidaten[0][1]);
        $this->assertGreaterThanOrEqual(Adressabgleich::UNTERGRENZE, $e->kandidaten[0][1]);
    }

    #[Test]
    public function tippfehler_in_der_strasse_ist_sicher_abweichend(): void
    {
        $anschrift = ['strasse' => 'Meerwiesnstraße', 'hausnummer' => '23', 'plz' => '68163', 'ort' => 'Mannheim'];
        $e = $this->pruefen($anschrift);

        $this->assertSame(Abgleichergebnis::SicherAbweichend, $e->ergebnis, "Ähnlichkeit {$e->aehnlichkeit}");
        $this->assertSame(['strasse' => ['Meerwiesnstraße', 'Meerwiesenstraße']], $e->abweichungen($anschrift));
    }

    #[Test]
    public function fehlender_akzent_findet_die_strasse(): void
    {
        // 30.11.2026: „Papa-Straße“ fand die Pápa-Straße in Schwetzingen nicht; jetzt ein Vorschlag mit Akzent
        $this->verzeichnis([['68723', 'Schwetzingen', null, 'Pápa-Straße', '1,2,3']]);
        $e = $this->pruefen(['strasse' => 'Papa-Straße', 'hausnummer' => '2', 'plz' => '68723', 'ort' => 'Schwetzingen']);
        $this->assertSame(Abgleichergebnis::SicherAbweichend, $e->ergebnis);
        $this->assertSame('Pápa-Straße', $e->vorschlaege[0]->strasse);
        $this->assertSame(Abgleichergebnis::Bestaetigt, $this->pruefen(['strasse' => 'Pápa-Str.', 'hausnummer' => '2', 'plz' => '68723', 'ort' => 'Schwetzingen'])->ergebnis);
    }

    #[Test]
    public function kurzer_name_mit_einem_tippfehler_ist_ein_vorschlag(): void
    {
        // 30.11.2026: Bei vier Buchstaben wiegt ein Tippfehler 25 %; trotzdem ein Vorschlag, aber nie „sicher“
        $this->verzeichnis([['68723', 'Schwetzingen', null, 'Pápa-Straße', '1,2,3']]);
        $e = $this->pruefen(['strasse' => 'Papu-Straße', 'hausnummer' => '2', 'plz' => '68723', 'ort' => 'Schwetzingen']);
        $this->assertSame(Abgleichergebnis::Unsicher, $e->ergebnis);
        $this->assertSame('Pápa-Straße', $e->vorschlaege[0]->strasse);
        $this->assertFalse(Adressabgleich::kurzMitTippfehler('Papu-Weg', 'Papa-Straße'), 'andere Endung');
        $this->assertFalse(Adressabgleich::kurzMitTippfehler('Meerwiesenstrase', 'Meerwiesenstraße'), 'lange Namen über die Schwelle');
    }

    #[Test]
    public function falsche_postleitzahl_ist_sicher_abweichend(): void
    {
        $anschrift = ['strasse' => 'Q 7', 'hausnummer' => '24', 'plz' => '68159', 'ort' => 'Mannheim'];
        $e = $this->pruefen($anschrift);

        $this->assertSame(Abgleichergebnis::SicherAbweichend, $e->ergebnis, "Ähnlichkeit {$e->aehnlichkeit}");
        $this->assertSame(['plz' => ['68159', '68161']], $e->abweichungen($anschrift));
        // Die Hausnummer schlägt der Abgleich nie um; im Verzeichnis fehlt sie hier ohnehin.
        $this->assertNull($e->vorschlaege[0]->hausnummer);
    }

    #[Test]
    public function mannheimer_quadrat_ohne_leerzeichen_gilt_als_bestaetigt(): void
    {
        $e = $this->pruefen(['strasse' => 'Q7', 'hausnummer' => '24', 'plz' => '68161', 'ort' => 'Mannheim']);

        $this->assertSame(Abgleichergebnis::Bestaetigt, $e->ergebnis, 'Q7 und Q 7 sind in vereinfachter Schreibweise gleich');
        $this->assertSame(100, $e->aehnlichkeit);
    }

    #[Test]
    public function mehrere_passende_strassen_sind_unsicher(): void
    {
        // „Hauptstraße“ ohne PLZ gibt es in zwei Mannheimer Stadtteilen; die 9 kennt keiner von beiden
        $e = $this->pruefen(['strasse' => 'Haupstraße', 'hausnummer' => '9', 'plz' => null, 'ort' => 'Mannheim']);

        $this->assertSame(Abgleichergebnis::Unsicher, $e->ergebnis);
        $this->assertCount(2, $e->vorschlaege);

        // Die 5 gibt es nur in Feudenheim: Dann entscheidet die Hausnummer
        $e = $this->pruefen(['strasse' => 'Haupstraße', 'hausnummer' => '5', 'plz' => null, 'ort' => 'Mannheim']);
        $this->assertCount(1, $e->vorschlaege);
        $this->assertSame('68259', $e->vorschlaege[0]->plz);
    }

    #[Test]
    public function unbekannte_hausnummer_ist_nicht_gefunden_mit_grund(): void
    {
        // 30.11.2026: klare Gründe statt nur „nicht gefunden“
        $e = $this->pruefen(['strasse' => 'Trützschlerstraße', 'hausnummer' => '99', 'plz' => '68199', 'ort' => 'Mannheim']);
        $this->assertSame(Abgleichergebnis::NichtGefunden, $e->ergebnis);
        $this->assertSame(Fundgrund::HausnummerFehlt, $e->grund);

        // Zusatz und Bereich zählen zur bekannten Zahl; ohne bekannte Hausnummern bleibt es bestätigt
        $this->assertSame(Abgleichergebnis::Bestaetigt, $this->pruefen(['strasse' => 'Trützschlerstraße', 'hausnummer' => '23 a', 'plz' => '68199', 'ort' => 'Mannheim'])->ergebnis);
        $this->assertSame(Abgleichergebnis::Bestaetigt, $this->pruefen(['strasse' => 'Trützschlerstraße', 'hausnummer' => '21-23', 'plz' => '68199', 'ort' => 'Mannheim'])->ergebnis);
        $this->assertSame(Abgleichergebnis::Bestaetigt, $this->pruefen(['strasse' => 'Q 7', 'hausnummer' => '99', 'plz' => '68161', 'ort' => 'Mannheim'])->ergebnis);
    }

    #[Test]
    public function gruende_fuer_nicht_gefunden(): void
    {
        $this->assertSame(Fundgrund::OrtUnbekannt, $this->pruefen(['strasse' => 'Hauptstraße', 'plz' => '20354', 'ort' => 'Hamburg'])->grund);
        $this->assertSame(Fundgrund::Unvollstaendig, $this->pruefen(['strasse' => null, 'plz' => '68199', 'ort' => 'Mannheim'])->grund);
        $this->assertSame(Fundgrund::PlzPasstNicht, $this->pruefen(['strasse' => 'Gibtesnichtweg', 'plz' => '68199', 'ort' => 'Hamburg'])->grund);
        $this->assertSame(Fundgrund::StrasseFehlt, $this->pruefen(['strasse' => 'Am Neubaugebiet', 'plz' => '68199', 'ort' => 'Mannheim'])->grund);
    }

    #[Test]
    public function ortsname_mit_tippfehler_oder_ortsteil_findet_die_strasse(): void
    {
        $tippfehler = ['strasse' => 'Trützschlerstraße', 'hausnummer' => '23', 'plz' => null, 'ort' => 'Manheim'];
        $e = $this->pruefen($tippfehler);
        $this->assertSame(Abgleichergebnis::SicherAbweichend, $e->ergebnis, "Ähnlichkeit {$e->aehnlichkeit}");
        $this->assertSame('Mannheim', $e->vorschlaege[0]->ort);

        // Ortsteil als Ort und „Mannheim-Neckarau“ finden die Straße in Mannheim
        $this->assertSame('Mannheim', $this->pruefen(['strasse' => 'Trützschlerstraße', 'plz' => '68199', 'ort' => 'Neckarau'])->vorschlaege[0]->ort ?? null);
        $this->assertSame('Mannheim', $this->pruefen(['strasse' => 'Trützschlerstraße', 'plz' => null, 'ort' => 'Mannheim-Neckarau'])->vorschlaege[0]->ort ?? null);
    }

    #[Test]
    public function ausland_wird_nicht_geprueft(): void
    {
        $e = app(Adressabgleich::class)->pruefen(['strasse' => 'Bahnhofstrasse', 'plz' => '8001', 'ort' => 'Zürich', 'land' => 'CH'], self::HEUTE);

        $this->assertSame(Abgleichergebnis::NichtGeprueft, $e->ergebnis);
    }

    #[Test]
    public function vereinfachte_schreibweise(): void
    {
        $this->assertSame('hauptstrasse', Adressabgleich::vereinfacht('Hauptstr.'));
        $this->assertSame('hauptstrasse', Adressabgleich::vereinfacht('Hauptstraße'));
        $this->assertSame('strassburgerplatz', Adressabgleich::vereinfacht('Straßburger Platz'));
        $this->assertSame('q7', Adressabgleich::vereinfacht('Q 7'));
        $this->assertSame('muehlenweg', Adressabgleich::vereinfacht('Mühlenweg'));
    }

    #[Test]
    public function getrenntschreibung_wird_gefunden_und_vorgeschlagen(): void
    {
        // 30.11.2026: „Trützschler Straße“ fand Photon nicht, richtig ist „Trützschlerstraße“
        foreach (['Trützschler Straße', 'Trützschler-Straße', 'Trützschler Str.'] as $schreibweise) {
            $anschrift = ['strasse' => $schreibweise, 'hausnummer' => '23', 'plz' => '68199', 'ort' => 'Mannheim'];
            $e = $this->pruefen($anschrift);

            $this->assertSame(Abgleichergebnis::SicherAbweichend, $e->ergebnis, "{$schreibweise}: Getrenntschreibung ist ein Vorschlag, nicht bestätigt");
            $this->assertSame(['strasse' => [$schreibweise, 'Trützschlerstraße']], $e->abweichungen($anschrift));
        }
    }

    #[Test]
    public function zusammenschreibung_der_er_form_wird_vorgeschlagen(): void
    {
        $anschrift = ['strasse' => 'Mannheimerstraße', 'hausnummer' => '5', 'plz' => '69115', 'ort' => 'Heidelberg'];
        $e = $this->pruefen($anschrift);

        $this->assertSame(Abgleichergebnis::SicherAbweichend, $e->ergebnis);
        $this->assertSame(['strasse' => ['Mannheimerstraße', 'Mannheimer Straße']], $e->abweichungen($anschrift));
    }

    #[Test]
    public function ohne_geladenes_verzeichnis_ist_die_pruefung_nicht_bereit(): void
    {
        $this->adressverzeichnisEinschalten();

        $this->assertFalse(app(Adressverzeichnis::class)->bereit(self::HEUTE));
    }

    #[Test]
    public function schreibweise_unterscheidet_nur_die_worttrennung(): void
    {
        // Gleich: Abkürzung, Groß/klein, Umlaute, Quadrate
        $this->assertSame(Adressabgleich::schreibweise('Meerwiesenstraße'), Adressabgleich::schreibweise('Meerwiesenstr.'));
        $this->assertSame(Adressabgleich::schreibweise('Mannheimer Straße'), Adressabgleich::schreibweise('Mannheimer Str.'));
        $this->assertSame(Adressabgleich::schreibweise('Carl-Goerdeler-Straße'), Adressabgleich::schreibweise('Carl-Goerdeler-Str.'));
        $this->assertSame(Adressabgleich::schreibweise('Q 7'), Adressabgleich::schreibweise('Q7'));
        // Verschieden: Zusammen-, Getrennt- und Bindestrichschreibung
        $this->assertNotSame(Adressabgleich::schreibweise('Trützschlerstraße'), Adressabgleich::schreibweise('Trützschler Straße'));
        $this->assertNotSame(Adressabgleich::schreibweise('Trützschlerstraße'), Adressabgleich::schreibweise('Trützschler-Straße'));
        $this->assertNotSame(Adressabgleich::schreibweise('Mannheimer Straße'), Adressabgleich::schreibweise('Mannheimerstraße'));
        $this->assertNotSame(Adressabgleich::schreibweise('Carl-Goerdeler-Straße'), Adressabgleich::schreibweise('Carl Goerdeler Straße'));
    }

    /**
     * Treffsicherer nach der Abgleichliste der Hauptinstallation (30.11.2026). Erfundene Straßen: eine durch zwei
     * Postleitzahlen, eine in zwei Schreibweisen, lange Namen zum Abkürzen.
     */
    private function weitereStrassen(): void
    {
        $this->verzeichnis([
            ['68163', 'Mannheim', 'Lindenhof', 'Grenzweg', '2,4,6'],
            ['68199', 'Mannheim', 'Neckarau', 'Grenzweg', '8,10,12'],
            ['68219', 'Mannheim', 'Rheinau', 'Doppelname Straße', '1,3,5,7'],
            ['68219', 'Mannheim', 'Rheinau', 'Doppelnamestraße', '9'],
            ['68723', 'Plankstadt', null, 'Bürgermeister-Anton-Muster-Straße', '1,2,3'],
            ['68723', 'Plankstadt', null, 'Friedrich-Probe-Straße', '10'],
            ['68259', 'Mannheim', 'Wallstadt', 'Erfundener Straße', '6'],
            ['68199', 'Mannheim', 'Neckarau', 'Karl-Beispiel-Straße', '9'],
            ['68775', 'Ketsch', null, 'II. Seeweg', '20'],
            ['68723', 'Oftersheim', null, 'Teilortstraße', '3'],
            ['68723', 'Schwetzingen', null, 'Teilortstraße', '1'],
        ]);
    }

    #[Test]
    public function die_hausnummer_entscheidet_zwischen_postleitzahlen(): void
    {
        $this->weitereStrassen();
        $anschrift = ['strasse' => 'Grenzweg', 'hausnummer' => '4', 'plz' => '68199', 'ort' => 'Mannheim'];
        $e = $this->pruefen($anschrift);

        $this->assertSame(Abgleichergebnis::SicherAbweichend, $e->ergebnis);
        $this->assertSame(['plz' => ['68199', '68163']], $e->abweichungen($anschrift));

        // Teilen sich Orte eine Postleitzahl, wechselt die Hausnummer allein nicht den Ort
        $e = $this->pruefen(['strasse' => 'Teilortstraße', 'hausnummer' => '3', 'plz' => '68723', 'ort' => 'Schwetzingen']);
        $this->assertSame(Fundgrund::HausnummerFehlt, $e->grund);
    }

    #[Test]
    public function eine_strasse_in_zwei_schreibweisen_ist_eine_strasse(): void
    {
        $this->weitereStrassen();

        foreach (['Doppelname Straße', 'Doppelnamestraße'] as $strasse) {
            $e = $this->pruefen(['strasse' => $strasse, 'hausnummer' => '9', 'plz' => '68219', 'ort' => 'Mannheim']);
            $this->assertSame(Abgleichergebnis::Bestaetigt, $e->ergebnis, $strasse);
        }
    }

    #[Test]
    public function abkuerzungen_und_kurzformen_finden_die_strasse(): void
    {
        $this->weitereStrassen();
        $sicher = [
            ['Bgm.-Anton-Muster-Straße', '68723', 'Plankstadt', 'Bürgermeister-Anton-Muster-Straße'],
            ['Bgm-Anton-Muster-Str.', '68723', 'Plankstadt', 'Bürgermeister-Anton-Muster-Straße'],
            ['Fr.-Probe-Straße', '68723', 'Plankstadt', 'Friedrich-Probe-Straße'],
            ['F.-Probe Straße', '68723', 'Plankstadt', 'Friedrich-Probe-Straße'],
            ['Erfundener.', '68259', 'Mannheim', 'Erfundener Straße'],
        ];
        foreach ($sicher as [$strasse, $plz, $ort, $richtig]) {
            $e = $this->pruefen(['strasse' => $strasse, 'hausnummer' => '1', 'plz' => $plz, 'ort' => $ort]);
            $this->assertSame(Abgleichergebnis::SicherAbweichend, $e->ergebnis, $strasse);
            $this->assertSame($richtig, $e->vorschlaege[0]->strasse, $strasse);
        }

        // Komma zwischen Straße und Nummer, „Str,“
        $e = $this->pruefen(['strasse' => 'Erfundener Str,', 'hausnummer' => '6', 'plz' => '68259', 'ort' => 'Mannheim']);
        $this->assertSame(Abgleichergebnis::Bestaetigt, $e->ergebnis);

        // „Zweite“ = „II.“
        $e = $this->pruefen(['strasse' => 'Zweiter Seeweg', 'hausnummer' => '20', 'plz' => '68775', 'ort' => 'Ketsch']);
        $this->assertSame('II. Seeweg', $e->vorschlaege[0]->strasse ?? null);

        // Nur ein Teil des Namens: Vorschlag, aber nie „sicher“
        foreach (['Beispielstraße', 'Karl-Beispiel'] as $strasse) {
            $e = $this->pruefen(['strasse' => $strasse, 'hausnummer' => '9', 'plz' => '68199', 'ort' => 'Mannheim']);
            $this->assertSame(Abgleichergebnis::Unsicher, $e->ergebnis, $strasse);
            $this->assertSame('Karl-Beispiel-Straße', $e->vorschlaege[0]->strasse, $strasse);
        }
        $this->assertFalse(Adressabgleich::teilname('Weg', 'Grenzweg'), 'zu kurz');
    }

    #[Test]
    public function unbekannte_hausnummer_ist_eine_eigene_gruppe_unplausible_ist_zu_klaeren(): void
    {
        $this->weitereStrassen();

        $e = $this->pruefen(['strasse' => 'Grenzweg', 'hausnummer' => '14', 'plz' => '68199', 'ort' => 'Mannheim']);
        $this->assertSame(Fundgrund::HausnummerFehlt, $e->grund);
        $this->assertFalse(Fundgrund::HausnummerFehlt->bittePruefen());

        foreach (['46028', '0.25', '0.29166666666667'] as $nummer) {
            $e = $this->pruefen(['strasse' => 'Grenzweg', 'hausnummer' => $nummer, 'plz' => '68199', 'ort' => 'Mannheim']);
            $this->assertSame(Fundgrund::HausnummerUnplausibel, $e->grund, $nummer);
        }
        $this->assertTrue(Fundgrund::HausnummerUnplausibel->bittePruefen());
        foreach (['5', '5a', '5 A', '12-14', '38/1', '1000'] as $nummer) {
            $this->assertTrue(Adressabgleich::hausnummerPlausibel($nummer), $nummer);
        }
    }
}
