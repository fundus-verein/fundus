<?php

declare(strict_types=1);

namespace Tests\Unit\Altdaten;

use App\Altdaten\Anonymisierung;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Formerhaltende Anonymisierung der teilbaren Fassung (Fachkonzept 6.5, Schritt 2). Alle Werte erfunden.
 */
final class AnonymisierungTest extends TestCase
{
    #[Test]
    public function maske_erhaelt_die_form(): void
    {
        $this->assertSame('X 9, 99', Anonymisierung::maske('Q 7, 24'));
        $this->assertSame('Xxxxxxxx. 99x', Anonymisierung::maske('Hauptstr. 12a'));
        $this->assertSame('xxx@xxxxxxx.xxx', Anonymisierung::maske('max@example.org'));
        $this->assertSame('Xxxxxxxxx', Anonymisierung::maske('Großmüßä'.'x'));
    }

    #[Test]
    public function spalten_werden_je_art_behandelt(): void
    {
        $a = new Anonymisierung(versatz: 4);

        // Klartext ohne Personenbezug
        $this->assertSame('Abwicklung über Konto', $a->spalte('zahlmerkmal', 'Abwicklung über Konto'));
        $this->assertSame('60,00; 30,00', $a->spalte('betraege', '60,00; 30,00'));
        $this->assertSame('25 (Zahl)', $a->spalte('betraege', 25));
        // Postleitzahl als Zahl: Form und Typ bleiben sichtbar
        $this->assertSame('9999 (Zahl)', $a->spalte('plz', 1067));
        $this->assertSame('(Text, 24 Zeichen)', $a->spalte('hinweis', 'verstorben? Witwe fragen'));
        // Ersatznummern fortlaufend und stabil
        $this->assertSame('E1', $a->spalte('persnr', '4711'));
        $this->assertSame('E2 (Zahl)', $a->spalte('persnr', 815));
        $this->assertSame('E1', $a->spalte('persnr', 4711.0) === 'E1 (Zahl)' ? 'E1' : 'falsch');
        // Anrede: Anredewörter bleiben, Namen nicht
        $this->assertSame('Sehr geehrte Frau Dr. Xxxxx', $a->spalte('briefanrede', 'Sehr geehrte Frau Dr. Weber'));
        $this->assertSame('XXxx 9999 9999', $a->spalte('iban', 'DEab 1234 5678'));
        $this->assertNull($a->spalte('name', '  '));
    }

    #[Test]
    public function daten_behalten_format_und_reihenfolge(): void
    {
        $a = new Anonymisierung(versatz: -4);

        // Ganze Jahre: Tag und Monat bleiben, auch ein 29.02.
        $this->assertSame('31.12.2022', $a->spalte('austritt', '31.12.2026'));
        $this->assertSame('29.02.2020', $a->spalte('austritt', '29.02.2024'));
        $this->assertSame('1.3.17', $a->spalte('eintritt', '1.3.21'));
        $this->assertSame('2022-01-01', $a->spalte('eintritt', '2026-01-01'));
        // Excel-Datumszahl 45658 = 01.01.2025: verschoben und lesbar als TT.MM.JJJJ, ohne Zusatz (Probelauf 19.11.2026)
        $this->assertSame('01.01.2021', $a->spalte('eintritt', 45658));
        $this->assertSame('01.01.2021', $a->spalte('eintritt', '45658'));
        $this->assertSame('01.01.2021', $a->spalte('eintritt', new \DateTimeImmutable('2025-01-01')));
        // Kein Datum: maskiert, damit das Formatproblem sichtbar bleibt
        $this->assertSame('99.99.9999', $a->spalte('austritt', '31.02.2024'));
        $this->assertSame('xxxxxxxxx', $a->spalte('kuendigung', 'unbekannt'));
    }

    #[Test]
    public function meldungen_verlieren_alle_werte_der_person(): void
    {
        $a = new Anonymisierung(versatz: 8, festeDaten: ['2027-01-01']);
        $werte = ['persnr' => 4711, 'name' => 'Weber', 'vorname' => 'Anna', 'iban' => 'DE00 1234 5678 0000 0000 00', 'email' => 'Anna.Weber@example.org',
            'plz' => 1067, 'mandatsref' => 'M-4711', 'kontoinhaber' => 'Weber, Klaus', 'zahlmerkmal' => 'Seltsam', 'betraege' => '60,00; 30,00'];

        $this->assertSame('IBAN „XX99999999999999999999“ besteht die Prüfziffernkontrolle nicht; keine Bankverbindung und kein Mandat angelegt',
            $a->meldung('IBAN „DE00123456780000000000“ besteht die Prüfziffernkontrolle nicht; keine Bankverbindung und kein Mandat angelegt', $werte));
        // Klartext-Spalte bleibt, auch im Befehlsvorschlag
        $this->assertSame('Zahlmerkmal „Seltsam“ ist in der Wertetabelle nicht enthalten (Zuordnung mit --zahlmerkmal="Seltsam=…")',
            $a->meldung('Zahlmerkmal „Seltsam“ ist in der Wertetabelle nicht enthalten (Zuordnung mit --zahlmerkmal="Seltsam=…")', $werte));
        $this->assertSame('Betrag „30,00“ ist keine Zahl', $a->meldung('Betrag „30,00“ ist keine Zahl', $werte));
        // Mitgliedsnummer → Ersatznummer, Mandatsreferenz und Namen ohne Anführungszeichen maskiert
        $this->assertSame('PersNr E1 steht schon in Zeile 12', $a->meldung('PersNr 4711 steht schon in Zeile 12', $werte));
        $this->assertSame('Mandatsreferenz X-9999 steht schon in Zeile 3: kein zweites Mandat angelegt',
            $a->meldung('Mandatsreferenz M-4711 steht schon in Zeile 3: kein zweites Mandat angelegt', $werte));
        // Postleitzahl in beiden Schreibweisen
        $this->assertSame('Postleitzahl „9999“ auf 5 Stellen aufgefüllt (99999)', $a->meldung('Postleitzahl „1067“ auf 5 Stellen aufgefüllt (01067)', $werte));
        // Datenbankfehler: Werte ohne Anführungszeichen
        $this->assertSame('duplicate key: (iban)=(XX99999999999999999999), xxxx.xxxxx@xxxxxxx.xxx',
            $a->meldung('duplicate key: (iban)=(DE00123456780000000000), anna.weber@example.org', $werte));
        // Daten verschoben, Einstellungen (Beitragsstart) nicht
        $this->assertSame('Austritt 01.01.2034 liegt nicht nach dem Eintritt 02.02.2034', $a->meldung('Austritt 01.01.2026 liegt nicht nach dem Eintritt 02.02.2026', $werte));
        $this->assertSame('Beendigungsgrund „unbekannt (Übernahme)“', $a->meldung('Beendigungsgrund „unbekannt (Übernahme)“', $werte));
        $this->assertSame('Mitgliedschaft endet vor dem Beitragsstart 01.01.2027', $a->meldung('Mitgliedschaft endet vor dem Beitragsstart 01.01.2027', $werte));
        $this->assertSame('Kontoinhaber „Xxxxx, Xxxxx“ weicht ab', $a->meldung('Kontoinhaber „Weber, Klaus“ weicht ab', $werte));
    }

    #[Test]
    public function anredewoerter_bleiben_in_meldungen_stehen(): void
    {
        // Probelauf 19.11.2026: Weil die Briefanrede „Frau“ und „Herr“ enthielt, war der Meldungstext selbst maskiert
        $a = new Anonymisierung(versatz: 8);
        $werte = ['name' => 'Weber', 'vorname' => 'Anna', 'briefanrede' => 'Sehr geehrte Frau Weber, sehr geehrter Herr Weber,'];

        $this->assertSame('Aus der Briefanrede „Sehr geehrte Frau Xxxxx, sehr geehrter Herr Xxxxx,“ lässt sich Frau oder Herr nicht ableiten',
            $a->meldung('Aus der Briefanrede „Sehr geehrte Frau Weber, sehr geehrter Herr Weber,“ lässt sich Frau oder Herr nicht ableiten', $werte));
        $this->assertSame('Familieneintrag: „Xxxx & Xxx Xxxxx“ als eine Mitgliedschaft übernommen, Vorname unverändert, die Briefanrede bleibt',
            $a->meldung('Familieneintrag: „Anna & Ben Weber“ als eine Mitgliedschaft übernommen, Vorname unverändert, die Briefanrede bleibt',
                ['vorname' => 'Anna & Ben', 'briefanrede' => 'Sehr geehrte Familie Weber'] + $werte));
        $this->assertSame('Sehr geehrte Damen und Herren', $a->spalte('briefanrede', 'Sehr geehrte Damen und Herren'));
    }

    #[Test]
    public function zufaelliger_versatz_ist_nie_null_und_ein_vielfaches_von_vier_jahren(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $versatz = (new Anonymisierung)->versatz;
            $this->assertContains(abs($versatz), [4, 8, 12, 16, 20]);
        }
    }
}
