<?php

declare(strict_types=1);

namespace App\Kassenbuch\Tabellenformat;

/**
 * Setzt Datenprüfungen (Auswahllisten, Datums- und Betragsprüfung) in eine ODS-Datei ein.
 *
 * Warum? Der ODS-Schreiber von PhpSpreadsheet übergeht Datenprüfungen. Das Fachkonzept (18.3)
 * verlangt die Auswahllisten aber in jeder Variante. Eine ODS-Datei ist ein ZIP-Archiv; die
 * Tabellen stehen in content.xml. Dort braucht es zwei Dinge (OpenDocument 1.3, Teil 3, 9.4):
 *
 *   1. einmal je Regel ein <table:content-validation> mit Bedingung und Fehlermeldung,
 *      gesammelt in <table:content-validations> vor der ersten Tabelle;
 *   2. an jeder betroffenen Zelle das Attribut table:content-validation-name.
 *
 * Zellen mit table:number-columns-repeated (mehrere gleiche Zellen in einer) werden dafür
 * bei Bedarf aufgeteilt.
 */
final class OdsPruefungen
{
    private const string TABLE = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';

    private const string TEXT = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';

    private const string OFFICE = 'urn:oasis:names:tc:opendocument:xmlns:office:1.0';

    /**
     * @param  array<string, array{art: 'liste'|'datum'|'betrag', liste?: string, von?: float, bis?: float, titel: string, text: string, nurWarnung: bool}>  $regeln  Spaltenkennung => Regel
     * @param  int  $bisZeile  letzte Zeile (1-basiert), ab Zeile 2
     */
    public function einsetzen(string $pfad, string $blattname, array $regeln, int $bisZeile): void
    {
        $zip = new \ZipArchive;
        if ($zip->open($pfad) !== true) {
            throw new \RuntimeException("ODS-Datei {$pfad} lässt sich nicht öffnen.");
        }
        $xml = $zip->getFromName('content.xml');
        if ($xml === false) {
            throw new \RuntimeException('content.xml fehlt in der ODS-Datei.');
        }

        $dom = new \DOMDocument;
        $dom->loadXML($xml, LIBXML_PARSEHUGE);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('table', self::TABLE);
        $xpath->registerNamespace('office', self::OFFICE);

        // 1. Die Regeln selbst
        $spreadsheet = $this->erstes($xpath, '//office:spreadsheet');
        $ersteTabelle = $this->erstes($xpath, '//office:spreadsheet/table:table');
        if ($spreadsheet === null || $ersteTabelle === null) {
            throw new \RuntimeException('Keine Tabelle in der ODS-Datei.');
        }
        $sammlung = $dom->createElementNS(self::TABLE, 'table:content-validations');
        $namen = [];   // Spaltenindex (0-basiert) => Name der Regel
        $nr = 0;
        foreach ($regeln as $spalte => $regel) {
            $name = 'fundus'.++$nr;
            $index = ord(Tabellenformat::buchstabe($spalte)) - ord('A');
            $namen[$index] = $name;
            $sammlung->appendChild($this->regel($dom, $name, $regel, $blattname.'.'.Tabellenformat::buchstabe($spalte).'2'));
        }
        $spreadsheet->insertBefore($sammlung, $ersteTabelle);

        // 2. Die Zellen im Blatt
        $zeilen = $xpath->query("//table:table[@table:name='{$blattname}']/table:table-row");
        if ($zeilen === false || $zeilen->length === 0) {
            throw new \RuntimeException("Blatt {$blattname} fehlt in der ODS-Datei.");
        }
        $zeilennummer = 0;
        foreach ($zeilen as $zeile) {
            if (! $zeile instanceof \DOMElement) {
                continue;
            }
            $wiederholt = max(1, (int) $zeile->getAttributeNS(self::TABLE, 'number-rows-repeated'));
            $zeilennummer += $wiederholt;
            // Kopfzeile auslassen; eine wiederholte Zeile bekommt die Prüfung für alle ihre Wiederholungen
            if ($zeilennummer - $wiederholt + 1 < 2 || $zeilennummer - $wiederholt + 1 > $bisZeile) {
                continue;
            }
            $this->zellenMarkieren($zeile, $namen);
        }

        $zip->addFromString('content.xml', (string) $dom->saveXML());
        $zip->close();
    }

    /** @param  array{art: 'liste'|'datum'|'betrag', liste?: string, von?: float, bis?: float, titel: string, text: string, nurWarnung: bool}  $regel */
    private function regel(\DOMDocument $dom, string $name, array $regel, string $basis): \DOMElement
    {
        $bedingung = match ($regel['art']) {
            'liste' => 'of:cell-content-is-in-list('.($regel['liste'] ?? '').')',
            'datum' => sprintf('of:cell-content-is-date() and cell-content-is-between(%s,%s)', $this->zahl($regel['von'] ?? 0), $this->zahl($regel['bis'] ?? 0)),
            'betrag' => sprintf('of:cell-content-is-decimal-number() and cell-content-is-between(%s,%s)', $this->zahl($regel['von'] ?? 0), $this->zahl($regel['bis'] ?? 0)),
        };

        $element = $dom->createElementNS(self::TABLE, 'table:content-validation');
        $element->setAttributeNS(self::TABLE, 'table:name', $name);
        $element->setAttributeNS(self::TABLE, 'table:condition', $bedingung);
        $element->setAttributeNS(self::TABLE, 'table:allow-empty-cell', 'true');
        $element->setAttributeNS(self::TABLE, 'table:base-cell-address', $basis);
        if ($regel['art'] === 'liste') {
            $element->setAttributeNS(self::TABLE, 'table:display-list', 'unsorted');
        }

        $meldung = $dom->createElementNS(self::TABLE, 'table:error-message');
        $meldung->setAttributeNS(self::TABLE, 'table:message-type', $regel['nurWarnung'] ? 'warning' : 'stop');
        $meldung->setAttributeNS(self::TABLE, 'table:title', $regel['titel']);
        $meldung->setAttributeNS(self::TABLE, 'table:display', 'true');
        $absatz = $dom->createElementNS(self::TEXT, 'text:p');
        $absatz->appendChild($dom->createTextNode($regel['text']));
        $meldung->appendChild($absatz);
        $element->appendChild($meldung);

        return $element;
    }

    /** @param  array<int, string>  $namen  Spaltenindex => Regelname */
    private function zellenMarkieren(\DOMElement $zeile, array $namen): void
    {
        $spalte = 0;
        $zelle = $zeile->firstChild;
        while ($zelle !== null) {
            $naechste = $zelle->nextSibling;
            if (! $zelle instanceof \DOMElement || ! in_array($zelle->localName, ['table-cell', 'covered-table-cell'], true)) {
                $zelle = $naechste;

                continue;
            }

            $anzahl = max(1, (int) $zelle->getAttributeNS(self::TABLE, 'number-columns-repeated'));
            // Liegt eine Zielspalte in einer wiederholten Zelle, wird sie in drei Teile zerlegt:
            // davor, die Zielspalte, danach.
            foreach ($namen as $index => $name) {
                if ($index >= $spalte && $index < $spalte + $anzahl && $anzahl > 1) {
                    $vorher = $index - $spalte;
                    $nachher = $anzahl - $vorher - 1;
                    if ($vorher > 0) {
                        $teil = $this->kopie($zelle, $vorher);
                        $zeile->insertBefore($teil, $zelle);
                    }
                    if ($nachher > 0) {
                        $teil = $this->kopie($zelle, $nachher);
                        $zeile->insertBefore($teil, $zelle->nextSibling);
                        $naechste = $teil;
                    }
                    $zelle->removeAttributeNS(self::TABLE, 'number-columns-repeated');
                    $spalte += $vorher;
                    $anzahl = 1;
                    break;
                }
            }

            if ($anzahl === 1 && isset($namen[$spalte])) {
                $zelle->setAttributeNS(self::TABLE, 'table:content-validation-name', $namen[$spalte]);
            }
            $spalte += $anzahl;
            $zelle = $naechste;
        }
    }

    private function kopie(\DOMElement $zelle, int $anzahl): \DOMElement
    {
        $kopie = $zelle->cloneNode(true);
        if (! $kopie instanceof \DOMElement) {
            throw new \LogicException('Zelle konnte nicht kopiert werden.');
        }
        if ($anzahl > 1) {
            $kopie->setAttributeNS(self::TABLE, 'table:number-columns-repeated', (string) $anzahl);
        } else {
            $kopie->removeAttributeNS(self::TABLE, 'number-columns-repeated');
        }

        return $kopie;
    }

    private function erstes(\DOMXPath $xpath, string $ausdruck): ?\DOMElement
    {
        $treffer = $xpath->query($ausdruck);
        $knoten = $treffer === false ? null : $treffer->item(0);

        return $knoten instanceof \DOMElement ? $knoten : null;
    }

    private function zahl(float $wert): string
    {
        return rtrim(rtrim(sprintf('%.2F', $wert), '0'), '.');
    }
}
