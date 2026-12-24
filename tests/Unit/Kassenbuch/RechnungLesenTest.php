<?php

declare(strict_types=1);

namespace Tests\Unit\Kassenbuch;

use App\Kassenbuch\Erkennung\Erechnung;
use App\Kassenbuch\Erkennung\Girocode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Erechnungsbeispiel;

/** E-Rechnung und GiroCode lesen (Fachkonzept 10.6.1, Stufen 1 und 2), ohne Datenbank; alle Angaben erfunden */
final class RechnungLesenTest extends TestCase
{
    #[Test]
    public function eine_xrechnung_in_ubl_wird_gelesen(): void
    {
        $rechnung = Erechnung::lesen(Erechnungsbeispiel::ubl());

        $this->assertNotNull($rechnung);
        $this->assertSame('ubl', $rechnung->syntax);
        $this->assertSame('RE-2027-0042', $rechnung->felder['rechnungsnummer']);
        $this->assertSame('2027-01-15', $rechnung->felder['belegdatum']);
        $this->assertSame('2027-01-29', $rechnung->felder['faellig_am']);
        $this->assertSame('Papierhaus Beispiel GmbH', $rechnung->felder['aussteller']);
        $this->assertSame(Erechnungsbeispiel::IBAN, $rechnung->felder['iban']);
        $this->assertSame('119.00', $rechnung->felder['betrag']);
        $this->assertSame('Bastelpapier für das Schulfest', $rechnung->felder['leistung']);
        $this->assertSame([], $rechnung->hinweise);
    }

    #[Test]
    public function zugferd_cii_wird_gelesen(): void
    {
        $rechnung = Erechnung::lesen(Erechnungsbeispiel::cii());

        $this->assertNotNull($rechnung);
        $this->assertSame('cii', $rechnung->syntax);
        $this->assertSame('2027-117', $rechnung->felder['rechnungsnummer']);
        $this->assertSame('2027-02-03', $rechnung->felder['belegdatum']);
        $this->assertSame('Spielverleih Muster', $rechnung->felder['aussteller']);
        $this->assertSame('DE987654321', $rechnung->felder['ust_id']);
        $this->assertSame('249.90', $rechnung->felder['betrag']);
        $this->assertSame('KD 4711 / 2027-117', $rechnung->felder['zahlungsreferenz']);
    }

    #[Test]
    public function positionen_und_summen_fuer_die_lesbare_ansicht(): void
    {
        // 4.12.2026 (B3): Die Vorschau zeigt Positionen und Summen statt „keine Vorschau“
        $ubl = Erechnung::lesen(Erechnungsbeispiel::ubl());
        $this->assertSame([['bezeichnung' => 'Bastelpapier für das Schulfest', 'menge' => '20', 'einheit' => 'H87', 'betrag' => '100.00']], $ubl?->positionen);
        $this->assertSame(['netto' => '100.00', 'steuer' => '19.00', 'brutto' => '119.00'], $ubl->summen);
        $this->assertFalse($ubl->gutschrift);

        $cii = Erechnung::lesen(Erechnungsbeispiel::cii());
        $this->assertSame([['bezeichnung' => 'Hüpfburg Miete', 'menge' => '2', 'einheit' => 'DAY', 'betrag' => '210.00']], $cii?->positionen);
        $this->assertSame('249.90', $cii->summen['brutto']);
    }

    #[Test]
    public function falsche_summen_und_falsche_iban_werden_gemeldet(): void
    {
        $rechnung = Erechnung::lesen(Erechnungsbeispiel::ubl(brutto: '120.00', iban: 'DE89370400440532013001'));

        $this->assertNotNull($rechnung);
        $this->assertNull($rechnung->felder['iban']);
        $this->assertStringContainsString('Summen der E-Rechnung gehen nicht auf', implode(' ', $rechnung->hinweise));
        $this->assertStringContainsString('falsche Prüfziffer', implode(' ', $rechnung->hinweise));
    }

    #[Test]
    public function anderes_xml_ist_keine_e_rechnung_und_laedt_nichts_nach(): void
    {
        $this->assertNull(Erechnung::lesen('<Document><BkToCstmrStmt/></Document>'));
        $this->assertNull(Erechnung::lesen('kein XML'));
        // Externe Entitäten werden nicht aufgelöst
        $boese = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><Invoice><ID>&e;</ID></Invoice>';
        $rechnung = Erechnung::lesen($boese);
        $this->assertStringNotContainsString('root:', (string) ($rechnung?->felder['rechnungsnummer'] ?? ''));
    }

    #[Test]
    public function ein_girocode_wird_gelesen(): void
    {
        $code = Girocode::lesen("BCD\n002\n1\nSCT\n\nPapierhaus Beispiel GmbH\nDE89 3704 0044 0532 0130 00\nEUR84.5\n\n\nRechnung RE-2027-0042\n");

        $this->assertNotNull($code);
        $this->assertSame('Papierhaus Beispiel GmbH', $code->empfaenger);
        $this->assertSame(Erechnungsbeispiel::IBAN, $code->iban);
        $this->assertNull($code->bic);
        $this->assertSame('84.50', $code->betrag);
        $this->assertSame('Rechnung RE-2027-0042', $code->zweck);
        $this->assertSame([], $code->hinweise);
    }

    #[Test]
    public function ein_girocode_mit_fehlern_meldet_sie(): void
    {
        $code = Girocode::lesen("BCD\n001\n1\nSCT\nCOBADEFFXXX\nVerein\nDE89370400440532013001\nEUR12,34");

        $this->assertNotNull($code);
        $this->assertNull($code->iban);
        $this->assertNull($code->betrag);
        $this->assertCount(2, $code->hinweise);
        $this->assertSame('COBADEFFXXX', $code->bic);
    }

    #[Test]
    public function was_kein_girocode_ist_wird_nicht_geraten(): void
    {
        $this->assertNull(Girocode::lesen('https://example.org/rechnung'));
        $this->assertNull(Girocode::lesen("BCD\n003\n1\nSCT\n\nName\nDE89370400440532013000"));
        $this->assertNull(Girocode::lesen("BCD\n002\n1\nSCT\n\n\nDE89370400440532013000"));
        $this->assertNull(Girocode::lesen('FV1|EINTRITT|neu|F-2027-0001|1/2'));
    }
}
