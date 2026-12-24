<?php

declare(strict_types=1);

namespace App\Rechnungen;

/**
 * Angaben zu ZUGFeRD / Factur-X in den XMP-Metadaten des Rechnungs-PDF (Fachkonzept 7.9; 25.11.2026).
 *
 * Typst setzt das PDF/A-3 mit eingebetteter Rechnung, kann aber keine eigenen XMP-Angaben schreiben. Ohne sie gilt die Datei
 * streng genommen nicht als ZUGFeRD. Fundus hängt darum die Metadaten in neuer Fassung an (inkrementelle Änderung, ISO
 * 32000): Nur das Metadaten-Objekt wird ersetzt, der Rest der Datei bleibt Byte für Byte gleich.
 */
final class Zugferdmetadaten
{
    /** Dateiname der eingebetteten Rechnung, den die Spezifikation je Profil verlangt */
    public const string DATEI_EN16931 = 'factur-x.xml';

    public const string DATEI_XRECHNUNG = 'xrechnung.xml';

    private const string NAMENSRAUM = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';

    /** @throws \RuntimeException wenn die Datei nicht so aufgebaut ist wie erwartet (z. B. nach einem Typst-Update) */
    public static function ergaenzen(string $pdf, bool $xrechnung): string
    {
        // Katalog → Nummer des Metadaten-Objekts
        if (preg_match('/<<\/Type\/Catalog\b[^\n]*?\/Metadata (\d+) 0 R/', $pdf, $katalog) !== 1) {
            throw new \RuntimeException('Im Rechnungs-PDF fehlen die Metadaten.');
        }
        $nummer = (int) $katalog[1];
        if (preg_match("/\n{$nummer} 0 obj\n<<\/Length (\d+)\/Type\/Metadata\/Subtype\/XML>>\nstream\n/", $pdf, $kopf, PREG_OFFSET_CAPTURE) !== 1) {
            throw new \RuntimeException('Die Metadaten des Rechnungs-PDF sind nicht lesbar.');
        }
        $xmp = substr($pdf, $kopf[0][1] + strlen($kopf[0][0]), (int) $kopf[1][0]);
        if (preg_match('/trailer\n<<\/Size (\d+)(\/Root \d+ 0 R.*?)>>\nstartxref\n(\d+)\n%%EOF\s*$/s', $pdf, $ende) !== 1) {
            throw new \RuntimeException('Das Rechnungs-PDF endet anders als erwartet.');
        }

        $neu = self::xmp($xmp, $xrechnung);
        $pdf = rtrim($pdf)."\n";
        $start = strlen($pdf);
        $pdf .= "{$nummer} 0 obj\n<</Length ".strlen($neu)."/Type/Metadata/Subtype/XML>>\nstream\n{$neu}\nendstream\nendobj\n";
        $tabelle = strlen($pdf);

        return $pdf."xref\n{$nummer} 1\n".sprintf('%010d', $start)." 00000 n \ntrailer\n<</Size {$ende[1]}{$ende[2]}/Prev {$ende[3]}>>\nstartxref\n{$tabelle}\n%%EOF\n";
    }

    private static function xmp(string $xmp, bool $xrechnung): string
    {
        $eigenschaft = fn (string $name, string $was): string => '<rdf:li rdf:parseType="Resource"><pdfaProperty:name>'.$name.'</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType>'
            .'<pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>'.$was.'</pdfaProperty:description></rdf:li>';
        $schema = '<rdf:li rdf:parseType="Resource"><pdfaSchema:schema>Factur-X PDFA Extension Schema</pdfaSchema:schema><pdfaSchema:namespaceURI>'.self::NAMENSRAUM.'</pdfaSchema:namespaceURI>'
            .'<pdfaSchema:prefix>fx</pdfaSchema:prefix><pdfaSchema:property><rdf:Seq>'
            .$eigenschaft('DocumentFileName', 'name of the embedded XML invoice file').$eigenschaft('DocumentType', 'INVOICE')
            .$eigenschaft('Version', 'The actual version of the Factur-X XML schema').$eigenschaft('ConformanceLevel', 'The conformance level of the embedded Factur-X data')
            .'</rdf:Seq></pdfaSchema:property></rdf:li>';
        $angaben = '<rdf:Description rdf:about="" xmlns:fx="'.self::NAMENSRAUM.'"><fx:DocumentType>INVOICE</fx:DocumentType><fx:DocumentFileName>'
            .($xrechnung ? self::DATEI_XRECHNUNG : self::DATEI_EN16931).'</fx:DocumentFileName><fx:Version>'.($xrechnung ? '3.0' : '1.0').'</fx:Version><fx:ConformanceLevel>'
            .($xrechnung ? 'XRECHNUNG' : 'EN 16931').'</fx:ConformanceLevel></rdf:Description>';

        // Die Liste der Erweiterungen darf es je Datei nur einmal geben: in die vorhandene einfügen
        $mit = preg_replace('#<pdfaExtension:schemas><rdf:Bag>#', '$0'.$schema, $xmp, 1, $a);
        $mit = preg_replace('#</rdf:RDF>#', $angaben.'$0', (string) $mit, 1, $b);
        if ($a !== 1 || $b !== 1) {
            throw new \RuntimeException('Die Metadaten des Rechnungs-PDF haben einen unerwarteten Aufbau.');
        }

        return (string) $mit;
    }
}
