<?php

declare(strict_types=1);

namespace Tests\Unit\Altdaten;

use App\Altdaten\Bereinigung;
use App\Altdaten\Exportleser;
use App\Altdaten\Zeilenpruefung;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Bereinigung der Werte aus FIRMA&VEREIN (Fachkonzept 6.5): reine Textregeln, ohne Datenbank. */
final class BereinigungTest extends TestCase
{
    /** @return array<string, array{?string, ?string, ?string, ?string, ?string}> */
    public static function strassen(): array
    {
        return [
            'getrennte Felder gelten' => ['Hauptstr.', '12a', null, 'Hauptstr.', '12a'],
            'Zusatz mit Leerzeichen' => ['Hauptstr.', '12 a', null, 'Hauptstr.', '12a'],
            'Quadrat mit Komma' => [null, null, 'Q 7, 24', 'Q 7', '24'],
            'Quadrat ohne Komma' => [null, null, 'N 3 15', 'N 3', '15'],
            'Quadrat zusammengeschrieben' => [null, null, 'Q7,24', 'Q 7', '24'],
            'Quadrat in Strasse, Nummer getrennt' => ['Q7', '24', null, 'Q 7', '24'],
            'Quadrat mit Bereich' => [null, null, 'R 4, 1-3', 'R 4', '1-3'],
            'nur kombiniert' => [null, null, 'Am Berg 3 - 5', 'Am Berg', '3-5'],
            'Bruch' => [null, null, 'Lange Rötterstraße 21/1', 'Lange Rötterstraße', '21/1'],
            'Zahl vorne bleibt Straße' => [null, null, '3. Gartenstraße', '3. Gartenstraße', null],
            'Postfach hat keine Hausnummer' => [null, null, 'Postfach 123', 'Postfach 123', null],
            'Strasse mit Nummer, HausNr leer' => ['Hauptstr. 12a', null, null, 'Hauptstr.', '12a'],
            // Probelauf 19.11.2026: Hausnummer im Feld „Strasse“, kombiniertes Feld gleich, HausNr leer
            'Nummer in Strasse und StrasseHausNr' => ['Lange Rötterstr. 120', null, 'Lange Rötterstr. 120', 'Lange Rötterstr.', '120'],
            'Nummer in Strasse und dieselbe in HausNr' => ['Hauptstr. 12', '12', 'Hauptstr. 12', 'Hauptstr.', '12'],
        ];
    }

    #[Test]
    #[DataProvider('strassen')]
    public function strasse_und_hausnummer(?string $strasse, ?string $hausnr, ?string $kombi, ?string $erwartetStrasse, ?string $erwartetNr): void
    {
        $ergebnis = Bereinigung::strasse($strasse, $hausnr, $kombi);

        $this->assertSame([$erwartetStrasse, $erwartetNr], [$ergebnis['strasse'], $ergebnis['hausnummer']]);
    }

    /** „Hinweis“ wird Notiz: Zeilenumbrüche bleiben, Leerzeichen in der Zeile werden zusammengefasst */
    #[Test]
    public function freitext_behaelt_zeilen(): void
    {
        $this->assertSame("zahlt für Tochter\nnur Brief", Bereinigung::freitext("  zahlt  für\u{00A0}Tochter \r\n nur Brief\n\n"));
        $this->assertNull(Bereinigung::freitext("  \n "));
        $this->assertNull(Bereinigung::freitext(null));
        $this->assertSame('42', Bereinigung::freitext(42.0));
    }

    #[Test]
    public function widerspruch_zwischen_den_darstellungen_wird_gemeldet(): void
    {
        $e = Bereinigung::strasse('Hauptstr.', '12', 'Bahnhofstr. 5');

        $this->assertSame(['Hauptstr.', '12'], [$e['strasse'], $e['hausnummer']], 'Strasse/HausNr gelten');
        $this->assertCount(1, $e['meldungen']);
        $this->assertSame([], Bereinigung::strasse('Hauptstraße', '12', 'Hauptstr. 12')['meldungen'], 'str. = straße ist kein Widerspruch');
        $this->assertSame([], Bereinigung::strasse('Lange Rötterstr. 120', null, 'Lange Rötterstr. 120')['meldungen'], 'Nummer im Feld Strasse ist kein Widerspruch');
        $this->assertCount(1, Bereinigung::strasse('Hauptstr. 12', '14', 'Hauptstr. 14')['meldungen'], 'andere Nummer in HausNr bleibt ein Widerspruch');
    }

    #[Test]
    public function postleitzahl_als_zahl(): void
    {
        $this->assertSame('68775', Bereinigung::plz('68775', 'DE')['wert']);
        $this->assertSame('01067', Bereinigung::plz('1067', 'DE')['wert']);
        $this->assertNotNull(Bereinigung::plz('1067', 'DE')['meldung'], 'Auffüllen wird gemeldet');
        $this->assertSame('68161', Bereinigung::plz('D-68161', 'DE')['wert']);
        $this->assertNull(Bereinigung::plz('1234567', 'DE')['wert']);
        $this->assertSame('8001', Bereinigung::plz('8001', 'CH')['wert'], 'Ausland: unverändert');
    }

    #[Test]
    public function laender_aus_der_einstellbaren_liste(): void
    {
        // Die Vorgabe des Vereinsparameters „altdaten.laender“, wie sie ohne Festlegung gilt
        $katalog = json_decode((string) file_get_contents(__DIR__.'/../../../resources/katalog/vereinsparameter.json'), true, flags: JSON_THROW_ON_ERROR);
        $vorgabe = array_values(array_filter($katalog['parameter'] ?? $katalog, fn (array $p): bool => ($p['schluessel'] ?? '') === 'altdaten.laender'))[0]['vorgabe'];
        $liste = Bereinigung::schreibweisen($vorgabe);

        $this->assertSame('DE', Bereinigung::land(null, $liste)['wert']);
        foreach (['D', 'de', 'Deutschland', 'GERMANY', 'D.'] as $roh) {
            $this->assertSame('DE', Bereinigung::land($roh, $liste)['wert'], $roh);
        }
        $this->assertSame('AT', Bereinigung::land('Österreich', $liste)['wert']);
        $this->assertSame('CH', Bereinigung::land('Schweiz', $liste)['wert']);
        // Schreibweisen aus dem Probelauf 19.11.2026
        foreach (['Grossbritanien', 'Großbritannien', 'grossbritannien', 'UK'] as $roh) {
            $this->assertSame('GB', Bereinigung::land($roh, $liste)['wert'], $roh);
        }
        $this->assertNull(Bereinigung::land('Atlantis', $liste)['wert']);
        $this->assertNull(Bereinigung::land('Deutschland')['wert'], 'ohne Liste nur zweibuchstabige Codes');
        $this->assertSame('DE', Bereinigung::land('DE')['wert']);
        $this->assertSame(['ATLANTIS' => 'AQ'], Bereinigung::schreibweisen('Atlantis = aq; kaputt; X=ABC'), 'Einträge ohne zweibuchstabigen Code fallen weg');
    }

    #[Test]
    public function betraege_als_text(): void
    {
        $this->assertSame(['60.00'], Bereinigung::betraege('60,00')['betraege']);
        $this->assertSame(['1234.56'], Bereinigung::betraege('1.234,56 €')['betraege']);
        $this->assertSame(['25.00'], Bereinigung::betraege('25')['betraege']);
        $this->assertSame(['60.00'], Bereinigung::betraege(60)['betraege']);
        $this->assertSame(['60.00', '30.00'], Bereinigung::betraege('60,00; 30,00')['betraege']);
        $this->assertSame(['abc'], Bereinigung::betraege('abc')['rest']);
        $this->assertSame(['60.50', '-12.30'], [Bereinigung::betraege(60.5)['betraege'][0], Bereinigung::betraege('-12,3')['betraege'][0]]);
        $this->assertSame(['999999999999.99', '60.00'], [Bereinigung::betraege('999.999.999.999,99')['betraege'][0], Bereinigung::betraege('0060,00')['betraege'][0]]);
    }

    #[Test]
    public function zu_grosse_betraege_kommen_als_rest(): void
    {
        // Fuzzing 30.11.2026, F11: vorher still über float gerundet und erst von der Datenbank abgelehnt
        $this->assertSame(['betraege' => [], 'rest' => ['99999999999999999999']], Bereinigung::betraege('99999999999999999999'));
        $this->assertSame([], Bereinigung::betraege(1e308)['betraege']);
        $this->assertSame([], Bereinigung::betraege(INF)['betraege']);
        $this->assertSame([], Bereinigung::betraege(1_000_000_000_000)['betraege']);
        $this->assertSame(['20.00'], Bereinigung::betraege('1.000.000.000.000,00; 20')['betraege']);
    }

    #[Test]
    public function daten(): void
    {
        foreach ([45605, 45605.0, '45605', '09.11.2024', '9.11.24', '2024-11-09', '09/11/2024'] as $roh) {
            $this->assertSame('2024-11-09', Bereinigung::datum($roh)['wert'], var_export($roh, true));
        }
        $this->assertNull(Bereinigung::datum('31.02.2025')['wert']);
        $this->assertNotNull(Bereinigung::datum('gestern')['meldung']);
        $this->assertNull(Bereinigung::datum(null)['meldung']);
    }

    #[Test]
    public function emails_mehrere_und_ungueltige(): void
    {
        $e = Bereinigung::emails('a@example.org; B@example.org, kaputt  a@EXAMPLE.org');

        $this->assertSame(['a@example.org', 'B@example.org'], $e['gueltig']);
        $this->assertSame(['kaputt'], $e['ungueltig']);
    }

    #[Test]
    public function anrede_und_briefanrede(): void
    {
        $this->assertSame('Frau', Bereinigung::anrede('Sehr geehrte Frau Weber'));
        $this->assertSame('Herr', Bereinigung::anrede('Sehr geehrter Herr Dr. Weber'));
        $this->assertNull(Bereinigung::anrede('Liebe Familie Weber ... Frau und Herr'));
        $this->assertNull(Bereinigung::anrede('Sehr geehrte Damen und Herren'));

        $this->assertTrue(Bereinigung::briefanredeIstStandard('Sehr geehrte Frau Dr. Weber', 'Frau', 'Dr.', 'Anna', 'Weber'));
        $this->assertFalse(Bereinigung::briefanredeIstStandard('Liebe Frau Weber, lieber Herr Weber', 'Frau', null, 'Anna', 'Weber'));
    }

    #[Test]
    public function organisation_oder_person(): void
    {
        foreach (['Krause GmbH', 'Förderverein Grundschule e. V.', 'Stadt Mannheim', 'Müller & Söhne KG', 'Bäckerei Krause'] as $name) {
            $this->assertTrue(Bereinigung::istOrganisation($name), $name);
        }
        $this->assertFalse(Bereinigung::istOrganisation('Müller'));
        $this->assertTrue(Bereinigung::nenntMehrerePersonen('Hans und Anna Müller'));
        $this->assertTrue(Bereinigung::nenntMehrerePersonen('Familie Müller'));
        $this->assertFalse(Bereinigung::nenntMehrerePersonen('Müller'));
    }

    #[Test]
    public function kontoinhaber_gehoert_zum_mitglied(): void
    {
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('Müller, Hans', 'Hans', 'Müller'));
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('Hans und Anna Müller', 'Hans', 'Müller'));
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('Dr. Hans Müller', 'Hans', 'Müller'));
        $this->assertFalse(Bereinigung::kontoinhaberIstMitglied('Anna Müller', 'Hans', 'Müller'));
        // Probelauf 19.11.2026: oft steht nur der Nachname im Kontoinhaber
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('Müller', 'Hans', 'Müller'));
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('MÜLLER', 'Hans', 'Müller'));
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('Müller, H.', 'Hans', 'Müller'));
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('Müller-Weber', 'Hans', 'Müller-Weber'));
        $this->assertFalse(Bereinigung::kontoinhaberIstMitglied('Müller, A.', 'Hans', 'Müller'), 'andere Initiale');
        $this->assertFalse(Bereinigung::kontoinhaberIstMitglied('Weber', 'Hans', 'Müller-Weber'), 'nur ein Teil des Doppelnamens');
        $this->assertFalse(Bereinigung::kontoinhaberIstMitglied('Schmidt, Peter', 'Lea', 'Schmidt'), 'Eltern zahlen');
        $this->assertFalse(Bereinigung::kontoinhaberIstMitglied('Hans', 'Hans', 'Müller'), 'nur der Vorname');
        // „Nachname“, „Nachname, Vorname“, „Vorname Nachname“ sind dieselbe Person, auch bei mehreren Vornamen (19.11.2026)
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('Hans Müller', 'Hans', 'Müller'));
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('Renate Muster', 'Renate & Wolf', 'Muster'));
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('Wolf Muster', 'Renate & Wolf', 'Muster'));
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('Muster, Renate', 'Renate & Wolf', 'Muster'));
        $this->assertTrue(Bereinigung::kontoinhaberIstMitglied('Renate und Wolf Muster', 'Renate & Wolf', 'Muster'));
        $this->assertFalse(Bereinigung::kontoinhaberIstMitglied('Lea Muster', 'Renate & Wolf', 'Muster'), 'Kind zahlt nicht');
    }

    #[Test]
    public function familienwort_faellt_weg_sonst_bleibt_der_name(): void
    {
        $this->assertSame('Muster', Bereinigung::ohneFamilienwort('Familie Muster'));
        $this->assertSame('Muster', Bereinigung::ohneFamilienwort('Fam. Muster'));
        $this->assertSame('Muster', Bereinigung::ohneFamilienwort('Eheleute Muster'));
        $this->assertSame('Muster u. Beispiel', Bereinigung::ohneFamilienwort('Muster u. Beispiel'), 'nichts aufteilen');
    }

    #[Test]
    public function zeilenpruefung_zum_musterexport_ohne_datenbank(): void
    {
        // Die eine Zeile aus dem Musterexport (24 Spalten): erfundene Werte, IBAN mit falscher Prüfziffer
        $roh = ['persnr' => 679, 'name' => 'abc', 'vorname' => 'vorname', 'plz' => 68775, 'ort' => 'Ketsch', 'strasse' => 'Wichernweg', 'hausnr' => 15,
            'strassehausnr' => 'Wichernweg 15', 'briefanrede' => 'Sehr geehrter Herr abc', 'email' => 'abc@example.org', 'kontoinhaber' => 'abc, vorname',
            'zahlmerkmal' => 'Abwicklung über Konto', 'iban' => 'DE14 1234 2345 3333 5555 85', 'bic' => 'GENO DE 61 WNM', 'mandatsref' => 679,
            'mandatsdat' => 45605, 'betraege' => '60,00', 'eintritt' => 45605];

        $satz = (new Zeilenpruefung)->pruefen($roh, 2);

        $this->assertSame(679, $satz->nummer);
        $this->assertSame('person', $satz->typ);
        $this->assertSame(['Wichernweg', '15', '68775', 'Ketsch', 'DE'], array_values((array) $satz->anschrift));
        $this->assertSame('Herr', $satz->anrede);
        $this->assertNull($satz->briefanrede, 'entspricht der Standardanrede');
        $this->assertSame('GENODE61WNM', $satz->bic);
        $this->assertSame('2024-11-09', $satz->eintritt);
        $this->assertSame('60.00', $satz->betrag);
        $this->assertSame('lastschrift', $satz->zahlweise);
        $codes = array_map(fn ($m): string => $m->code, $satz->meldungen);
        $this->assertContains('iban_ungueltig', $codes, 'Die Prüfziffer des Musterexports stimmt nicht (anonymisiert)');
    }

    #[Test]
    public function familieneintrag_wird_eine_mitgliedschaft_mit_vorname_1_zu_1(): void
    {
        $codes = fn ($satz): array => array_map(fn ($m): string => $m->stufe.':'.$m->code, $satz->meldungen);
        $basis = ['persnr' => 1, 'eintritt' => '01.01.2020', 'zahlmerkmal' => 'Abwicklung über Konto', 'betraege' => '20,00'];

        // Fachkonzept 21.1 Nr. 54: genannte Person ist Mitglied, „Familie“ bleibt Briefanrede
        $satz = (new Zeilenpruefung)->pruefen($basis + ['name' => 'Muster', 'vorname' => 'Anna', 'briefanrede' => 'Sehr geehrte Familie Muster'], 2);
        $this->assertSame(['person', 'Anna', 'Muster', null, 'Sehr geehrte Familie Muster'], [$satz->typ, $satz->vorname, $satz->name, $satz->anrede, $satz->briefanrede]);
        $this->assertContains('hinweis:familie', $codes($satz));
        $this->assertNotContains('klaerung:anrede_unklar', $codes($satz));

        // Mehrere Personen im Vornamen: Vorname 1:1, eine Mitgliedschaft, nichts aufgeteilt (19.11.2026)
        $satz = (new Zeilenpruefung)->pruefen($basis + ['name' => 'Muster', 'vorname' => 'Renate & Wolf', 'briefanrede' => 'Liebe Renate, lieber Wolf'], 2);
        $this->assertSame(['person', 'Renate & Wolf', 'Muster', 'Liebe Renate, lieber Wolf'], [$satz->typ, $satz->vorname, $satz->name, $satz->briefanrede]);
        $this->assertContains('hinweis:familie', $codes($satz));
        $this->assertNotContains('klaerung:familie_weitere_person', $codes($satz));
        $satz = (new Zeilenpruefung)->pruefen($basis + ['name' => 'Familie Muster u. Beispiel', 'vorname' => 'Anna u. Ben'], 2);
        $this->assertSame(['Anna u. Ben', 'Muster u. Beispiel'], [$satz->vorname, $satz->name]);
        $satz = (new Zeilenpruefung)->pruefen($basis + ['name' => 'Muster', 'vorname' => 'Renate&Wolf'], 2);
        $this->assertSame(['person', 'Renate&Wolf'], [$satz->typ, $satz->vorname]);

        // Ohne Vorname wird nicht geraten, aber übernommen: als Familie mit dem Namen, nur ein Hinweis (19.11.2026)
        $satz = (new Zeilenpruefung)->pruefen($basis + ['name' => 'Muster', 'briefanrede' => 'Sehr geehrte Familie Muster'], 2);
        $this->assertFalse($satz->hatFehler());
        $this->assertSame(['familie', null, 'Muster', null, null], [$satz->typ, $satz->vorname, $satz->name, $satz->anrede, $satz->briefanrede]);
        $this->assertContains('hinweis:familie_ohne_vorname', $codes($satz));
        $satz = (new Zeilenpruefung)->pruefen($basis + ['name' => 'Familie Muster', 'briefanrede' => 'Liebe Familie Muster'], 2);
        $this->assertSame(['familie', 'Familie Muster', 'Liebe Familie Muster'], [$satz->typ, $satz->name, $satz->briefanrede]);
        // Paar nur im Namensfeld: auch hier wird nicht aufgeteilt, sondern der Name 1:1 als Familie übernommen
        $satz = (new Zeilenpruefung)->pruefen($basis + ['name' => 'Karl u. Lisa Beispiel'], 2);
        $this->assertSame(['familie', null, 'Karl u. Lisa Beispiel'], [$satz->typ, $satz->vorname, $satz->name]);
    }

    #[Test]
    public function restfaelle_werden_uebernommen_statt_abgelehnt(): void
    {
        $codes = fn ($satz): array => array_map(fn ($m): string => $m->stufe.':'.$m->code, $satz->meldungen);
        $basis = ['persnr' => 1, 'name' => 'Muster', 'vorname' => 'Kim', 'plz' => '68159', 'ort' => 'Mannheim', 'zahlmerkmal' => 'Rechnung', 'betraege' => '20,00'];

        // Fehlender oder unlesbarer Eintritt: Ersatzdatum aus dem Vereinsparameter, Prüfliste
        foreach ([null, 'irgendwann'] as $eintritt) {
            $satz = (new Zeilenpruefung(eintrittErsatz: '2025-01-01'))->pruefen($basis + ['strasse' => 'Weg', 'hausnr' => '1', 'eintritt' => $eintritt], 2);
            $this->assertFalse($satz->hatFehler());
            $this->assertSame('2025-01-01', $satz->eintritt);
            $this->assertContains('klaerung:eintritt_ersatz', $codes($satz));
        }

        // Unklare Briefanrede: Anrede „Person“, nur ein Hinweis; die Briefanrede bleibt als abweichende
        $satz = (new Zeilenpruefung)->pruefen($basis + ['strasse' => 'Weg', 'hausnr' => '1', 'eintritt' => '01.01.2020', 'briefanrede' => 'Hallo Kim'], 2);
        $this->assertSame(['Person', 'Hallo Kim'], [$satz->anrede, $satz->briefanrede]);
        $this->assertContains('hinweis:anrede_unklar', $codes($satz));
        // „Guten Tag Vorname Nachname“ bildet Fundus bei „Person“ selbst: dann bleibt das Feld leer
        $satz = (new Zeilenpruefung)->pruefen($basis + ['strasse' => 'Weg', 'hausnr' => '1', 'eintritt' => '01.01.2020', 'briefanrede' => 'Guten Tag Kim Muster'], 2);
        $this->assertSame(['Person', null], [$satz->anrede, $satz->briefanrede]);

        // Straße ohne Hausnummer: Anschrift übernommen, eigener Prüfgrund
        $satz = (new Zeilenpruefung)->pruefen($basis + ['strasse' => 'Am Anger', 'eintritt' => '01.01.2020'], 2);
        $this->assertNotNull($satz->anschrift);
        $this->assertSame(['Am Anger', null], [$satz->anschrift['strasse'], $satz->anschrift['hausnummer']]);
        $this->assertContains('klaerung:hausnummer_fehlt', $codes($satz));
        $this->assertNotContains('klaerung:strasse', $codes($satz));
    }

    #[Test]
    public function austritt_letzter_tag_oder_folgetag(): void
    {
        $roh = ['persnr' => 1, 'name' => 'X', 'vorname' => 'Y', 'eintritt' => '01.01.2020', 'austritt' => '31.12.2026', 'kuendigung' => '15.11.2026'];

        $this->assertSame('2027-01-01', (new Zeilenpruefung(true))->pruefen($roh, 2)->beendetAb);
        $this->assertSame('2026-12-31', (new Zeilenpruefung(false))->pruefen($roh, 2)->beendetAb);
    }

    #[Test]
    public function exportleser_liest_excel_zellen_roh_und_erkennt_spalten_an_der_ueberschrift(): void
    {
        $mappe = new Spreadsheet;
        $blatt = $mappe->getActiveSheet();
        // Andere Reihenfolge, andere Schreibweise („Beträge“, „PERSNR“), eine unbekannte Spalte
        foreach (['PERSNR', 'Name', 'Vorname', 'PLZ', 'Beträge', 'Eintritt', 'Sonstiges'] as $i => $kopf) {
            $blatt->setCellValue([$i + 1, 1], $kopf);
        }
        $blatt->setCellValue([1, 2], 12)->setCellValue([2, 2], 'Muster')->setCellValue([3, 2], 'Eva')->setCellValue([4, 2], 1067)
            ->setCellValue([5, 2], '60,00')->setCellValue([6, 2], 45605)->setCellValue([7, 2], 'egal');
        $blatt->setCellValue([2, 4], 'Zeile nach einer Leerzeile');   // Zeile 3 ist leer und wird übersprungen
        $pfad = tempnam(sys_get_temp_dir(), 'fv').'.xlsx';
        (new Xlsx($mappe))->save($pfad);

        try {
            $export = (new Exportleser)->lesen($pfad);
        } finally {
            unlink($pfad);
        }

        $this->assertSame(['Sonstiges'], $export['unbekannt']);
        $this->assertContains('iban', $export['fehlend']);
        $this->assertCount(2, $export['zeilen']);
        $this->assertSame(2, $export['zeilen'][0]['zeile']);
        $this->assertSame(4, $export['zeilen'][1]['zeile'], 'Zeilennummern bleiben die der Datei');
        $this->assertEquals(1067, $export['zeilen'][0]['werte']['plz']);
        $this->assertSame('60,00', $export['zeilen'][0]['werte']['betraege']);
    }

    #[Test]
    public function exportleser_liest_csv_in_windows_1252_mit_semikolon(): void
    {
        $inhalt = mb_convert_encoding("PersNr;Name;Vorname;Strasse;Beträge;Eintritt\n5;Müller;Jörg;Q 7, 24;\"60,00\";01.02.2020\n", 'Windows-1252', 'UTF-8');
        $pfad = tempnam(sys_get_temp_dir(), 'fv').'.csv';
        file_put_contents($pfad, $inhalt);

        try {
            $export = (new Exportleser)->lesen($pfad);
        } finally {
            unlink($pfad);
        }

        $this->assertSame('Müller', $export['zeilen'][0]['werte']['name']);
        $this->assertSame('Jörg', $export['zeilen'][0]['werte']['vorname']);
        $this->assertSame('60,00', $export['zeilen'][0]['werte']['betraege']);
    }
}
