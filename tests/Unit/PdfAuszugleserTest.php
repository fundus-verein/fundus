<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Kassenbuch\Kontoauszug\PdfAngaben;
use App\Kassenbuch\Kontoauszug\PdfAuszugleser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Feature\Kassenbuch\ErfundenePdfAuszuege;

/** Angaben eines PDF-Kontoauszugs erkennen (Fachkonzept 10.7): lieber leer als falsch */
final class PdfAuszugleserTest extends TestCase
{
    use ErfundenePdfAuszuege;

    private const string IBAN = 'DE02120300000000202051';

    #[Test]
    public function liest_ein_echtes_pdf_mit_pdftotext(): void
    {
        $pfad = self::pdfDatei(self::pdfMitText(self::auszugszeilen()));

        $this->assertEquals(new PdfAngaben(self::IBAN, '3', 2026, '2026-02-27', '2026-03-31', '1105.32'), (new PdfAuszugleser)->lesen($pfad));

        file_put_contents($pfad, 'kein PDF');
        $this->assertEquals(new PdfAngaben, (new PdfAuszugleser)->lesen($pfad));
    }

    /** @param  list<string>  $zeilen */
    #[Test]
    #[DataProvider('auszuege')]
    public function erkennt_was_eindeutig_ist(array $zeilen, PdfAngaben $erwartet): void
    {
        $this->assertEquals($erwartet, PdfAuszugleser::ausText(implode("\n", $zeilen)));
    }

    /** @return iterable<string, array{list<string>, PdfAngaben}> */
    public static function auszuege(): iterable
    {
        yield 'ausdrücklicher Zeitraum, Minus dahinter' => [[
            'IBAN: DE02120300000000202051  BIC: TESTDE00XXX', 'Kontoauszug vom 01.03.2027 bis 31.03.2027', 'Auszug Nr. 003 / 2027',
            'Alter Kontostand vom 28.02.2027   EUR  10,00 +', 'Neuer Kontostand vom 31.03.2027   EUR  1.234,56 -',
        ], new PdfAngaben(self::IBAN, '3', 2027, '2027-03-01', '2027-03-31', '-1234.56')];

        yield 'Soll-Kennzeichen, Jahr aus dem Zeitraum' => [[
            'DE02 1203 0000 0000 2020 51', 'Auszugsnummer: 12',
            'Anfangssaldo 30.11.26   5,00 H', 'Endsaldo 31.12.26   7,50 S',
        ], new PdfAngaben(self::IBAN, '12', 2026, '2026-12-01', '2026-12-31', '-7.50')];

        yield 'IBAN nur bei einem Zahlungspartner: kein Konto' => [[
            'Kontoauszug 1/2027', 'Kontostand am 31.12.2026, Auszug Nr. 12   5,00', 'Überweisung DE02 1203 0000 0000 2020 51  -1,00',
            'Kontostand am 31.01.2027 um 20:00 Uhr   4,00',
        ], new PdfAngaben(null, '1', 2027, '2027-01-01', '2027-01-31', '4.00')];

        yield 'falsche Prüfziffer und zwei Endstände am selben Tag bleiben leer' => [[
            'Girokonto 1, DE03 1203 0000 0000 2020 51', 'Kontoauszug 2/2027', 'Kontostand am 31.01.2027, Auszug Nr. 1   4,00',
            'Kontostand am 28.02.2027   9,00', 'Kontostand am 28.02.2027   8,00',
        ], new PdfAngaben(null, '2', 2027, '2027-02-01', '2027-02-28', null)];

        yield 'Gläubiger-ID und USt-ID im Kopf sind keine IBAN' => [[
            'Gläubiger-ID: DE98ZZZ09999999999   USt-ID: DE123456789', 'BLZ: 120 300 00   BIC: TESTDE00XXX', 'Girokonto 202051, DE02 1203 0000 0000 2020 51',
            'Kontoauszug 1/2027', 'Kontostand am 31.12.2026, Auszug Nr. 12   5,00', 'Kontostand am 31.01.2027 um 20:00 Uhr   4,00',
        ], new PdfAngaben(self::IBAN, '1', 2027, '2027-01-01', '2027-01-31', '4.00')];

        yield 'nur ein Kontostand: Anfang oder Ende ist unklar' => [['Kontoauszug 2/2027', 'Kontostand am 28.02.2027   9,00'], new PdfAngaben(null, '2', 2027)];

        yield 'Hinweistexte sind keine Angaben' => [[
            'Der Kontostand kann Beträge mit späterer Wertstellung enthalten, bitte Hinweise zum Kontoauszug beachten.', 'Seite 1 von 3',
        ], new PdfAngaben];
    }
}
