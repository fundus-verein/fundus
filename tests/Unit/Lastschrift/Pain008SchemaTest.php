<?php

declare(strict_types=1);

namespace Tests\Unit\Lastschrift;

use App\Lastschrift\Pain008;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Prüft erzeugte Lastschriftdateien gegen die XML-Schemas in resources/sepa/ (Fachkonzept 8.3
 * Schritt 5): pain.008.001.08 gegen die DK-Fassung GBIC_4, pain.008.001.02 gegen das ISO-Schema.
 * Die Fälle decken ab, was in echten Läufen vorkommt: nur Erst-, nur Folgelastschriften, beide
 * Sammler in einer Datei, mit und ohne BIC, Sonderzeichen und volle Feldlängen.
 *
 * Alle Daten sind erfunden; die IBANs sind die üblichen Testnummern mit gültiger Prüfziffer.
 *
 * @phpstan-import-type Kopf from Pain008
 * @phpstan-import-type Zeile from Pain008
 */
final class Pain008SchemaTest extends TestCase
{
    /** @return iterable<string, array{string, non-empty-list<Zeile>}> */
    public static function faelle(): iterable
    {
        foreach (Pain008::FORMATE as $format) {
            yield "{$format} nur Erstlastschrift" => [$format, [self::zeile(1, 'FRST')]];
            yield "{$format} nur Folgelastschriften" => [$format, [self::zeile(1, 'RCUR'), self::zeile(2, 'RCUR')]];
            yield "{$format} beide Sammler in einer Datei" => [$format, [
                self::zeile(1, 'RCUR'), self::zeile(2, 'FRST'), self::zeile(3, 'RCUR', bic: 'cobadeffxxx'), self::zeile(4, 'FRST', bic: 'INGDDEFF'),
            ]];
            yield "{$format} Sonderzeichen in Name und Verwendungszweck" => [$format, [
                self::zeile(1, 'FRST', inhaber: 'Zoë Çelik-Müller & Söhne', zweck: "Beitrag 2026 (Förderung) für Jörg O'Neil: 50% + 5/8 * 3 $ ?"),
                self::zeile(2, 'RCUR', inhaber: 'Łukasz Wójcik', zweck: 'Straße <Schule> "Nord"'),
            ]];
            yield "{$format} volle Feldlängen und großer Betrag" => [$format, [
                self::zeile(1, 'RCUR', inhaber: str_repeat('Ä', 70), zweck: str_repeat('ß', 140), betrag: '999999.99',
                    mandat: str_repeat('M', 35)),
            ]];
            yield "{$format} viele Positionen" => [$format, array_map(fn (int $i): array => self::zeile($i, $i % 3 === 0 ? 'FRST' : 'RCUR'), range(1, 60))];
        }
    }

    /** @param  non-empty-list<Zeile>  $zeilen */
    #[Test]
    #[DataProvider('faelle')]
    public function erzeugte_datei_passt_zum_schema(string $format, array $zeilen): void
    {
        $xml = Pain008::erzeugen($format, self::kopf(), $zeilen);

        $this->assertSame([], Pain008::pruefen($format, $xml));

        // Je vorkommender Sequenz genau ein Sammler, Summen stimmen (I47)
        $x = new \DOMXPath($this->dokument($xml));
        $x->registerNamespace('p', "urn:iso:std:iso:20022:tech:xsd:{$format}");
        $sequenzen = array_values(array_unique(array_column($zeilen, 'sequenz')));
        sort($sequenzen);
        $sammler = [];
        foreach ($this->knoten($x, '//p:PmtInf/p:PmtTpInf/p:SeqTp') as $knoten) {
            $sammler[] = (string) $knoten->nodeValue;
        }
        sort($sammler);
        $this->assertSame($sequenzen, $sammler);
        $this->assertSame((string) count($zeilen), $this->wert($x, '//p:GrpHdr/p:NbOfTxs'));
        $cent = array_sum(array_map(fn (array $z): int => (int) round((float) $z['betrag'] * 100), $zeilen));
        $this->assertSame(sprintf('%d.%02d', intdiv($cent, 100), $cent % 100), $this->wert($x, '//p:GrpHdr/p:CtrlSum'));
    }

    #[Test]
    public function pruefung_nimmt_die_strengere_dk_fassung(): void
    {
        // Unterstrich in der Ende-zu-Ende-Referenz: im ISO-Schema erlaubt, in GBIC_4 nicht
        $xml = Pain008::erzeugen('pain.008.001.08', self::kopf(), [self::zeile(1, 'FRST')]);
        $falsch = str_replace('<EndToEndId>FUNDUS-L7-P1</EndToEndId>', '<EndToEndId>FUNDUS_L7_P1</EndToEndId>', $xml);
        $this->assertNotSame($xml, $falsch);

        $fehler = Pain008::pruefen('pain.008.001.08', $falsch);

        $this->assertNotSame([], $fehler);
        $this->assertStringContainsString('EndToEndId', implode("\n", $fehler));
        $this->assertMatchesRegularExpression('/^Zeile \d+: /', $fehler[0]);
    }

    #[Test]
    public function pruefung_meldet_kaputte_dateien(): void
    {
        $xml = Pain008::erzeugen('pain.008.001.02', self::kopf(), [self::zeile(1, 'RCUR')]);

        $this->assertNotSame([], Pain008::pruefen('pain.008.001.02', str_replace('DE02500105170137075030', 'de02 5001', $xml)), 'IBAN');
        $this->assertNotSame([], Pain008::pruefen('pain.008.001.08', $xml), 'falscher Namensraum');
        $this->assertNotSame([], Pain008::pruefen('pain.008.001.02', '<Document>'), 'kein XML');
    }

    #[Test]
    public function datei_ausserhalb_des_schemas_wird_nicht_erzeugt(): void
    {
        // Betrag 0,00 ist nach dem Schema nicht erlaubt (mindestens 0,01): erzeugen() bricht ab,
        // statt eine Datei zu liefern, die die Bank abweist
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('entspricht nicht dem Schema pain.008.001.08');

        Pain008::erzeugen('pain.008.001.08', self::kopf(), [self::zeile(1, 'FRST', betrag: '0.00')]);
    }

    #[Test]
    public function unbekanntes_format(): void
    {
        $this->expectException(\DomainException::class);

        Pain008::pruefen('pain.008.001.99', '<Document/>');
    }

    /** @return Kopf */
    private static function kopf(): array
    {
        return [
            'nachricht_id' => 'FUNDUS-L7-D1',
            'erzeugt_am' => '2026-11-19T15:30:00',
            'termin' => '2026-12-01',
            'glaeubiger_id' => 'DE98ZZZ09999999999',
            'name' => (string) Pain008::text('Förderverein der Musterschule e.V.', 70),
            'iban' => 'DE02120300000000202051',
            'bic' => 'BYLADEM1001',
        ];
    }

    /** @return Zeile */
    private static function zeile(int $nummer, string $sequenz, ?string $bic = null, string $inhaber = 'Erika Mustermann',
        string $zweck = 'Mitgliedsbeitrag 2026', string $betrag = '10.22', ?string $mandat = null): array
    {
        return [
            'ende_zu_ende_id' => 'FUNDUS-L7-P'.$nummer,
            'betrag' => $betrag,
            'sequenz' => $sequenz,
            'mandatsreferenz' => $mandat ?? sprintf('MANDAT-%06d', $nummer),
            'mandat_erteilt_am' => '2025-03-15',
            'iban' => 'DE02500105170137075030',
            'bic' => $bic,
            // wie Lastschriftdateien: Texte vorher in den Zeichensatz der Bank bringen
            'kontoinhaber' => (string) Pain008::text($inhaber, 70),
            'verwendungszweck' => (string) Pain008::text($zweck, 140),
        ];
    }

    private function dokument(string $xml): \DOMDocument
    {
        $doc = new \DOMDocument;
        $this->assertTrue($doc->loadXML($xml));

        return $doc;
    }

    /** @return \DOMNodeList<\DOMNameSpaceNode|\DOMNode> */
    private function knoten(\DOMXPath $x, string $pfad): \DOMNodeList
    {
        $treffer = $x->query($pfad);
        $this->assertInstanceOf(\DOMNodeList::class, $treffer);

        return $treffer;
    }

    private function wert(\DOMXPath $x, string $pfad): string
    {
        return (string) $this->knoten($x, $pfad)->item(0)?->nodeValue;
    }
}
