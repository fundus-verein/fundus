<?php

declare(strict_types=1);

namespace App\Kassenbuch\Tabellenformat;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Liest eine Datei im Kassenbuch-Tabellenformat (XLSX oder ODS) ein, ohne fachliche Prüfung.
 *
 * Bewusst tolerant, weil die Tabelle von Menschen in Excel oder LibreOffice weitergeführt wird:
 *  - Spalten werden über ihre Überschrift gefunden, nicht über die Position.
 *  - Ein Datum darf eine echte Datumszelle sein oder Text wie "15.01.2027" bzw. "2027-01-15".
 *  - Ein Betrag darf eine Zahl sein oder Text wie "1.234,56" bzw. "-12,50 €".
 *  - Leere Zeilen werden übersprungen.
 * Was sich nicht lesen lässt, steht als Lesefehler an der Zeile; die Prüfung entscheidet dann.
 */
final class KassenbuchTabelleLesen
{
    /** @throws TabelleUngueltig wenn die Datei nicht im Kassenbuch-Tabellenformat ist */
    public function lesen(string $pfad): GeleseneTabelle
    {
        if (! is_file($pfad)) {
            throw new TabelleUngueltig("Datei {$pfad} nicht gefunden.");
        }
        $leser = IOFactory::createReaderForFile($pfad);
        $leser->setReadDataOnly(true);   // Formate und Prüfungen werden nicht gebraucht
        $mappe = $leser->load($pfad);

        try {
            $info = $this->info($mappe);
            $version = (int) ($info['Formatversion'] ?? 0);
            if ($version < 1 || $version > Tabellenformat::VERSION) {
                throw new TabelleUngueltig('Unbekannte Formatversion „'.($info['Formatversion'] ?? '').'“. Diese Fundus-Version liest Formatversion 1 bis '.Tabellenformat::VERSION.'.');
            }

            return new GeleseneTabelle(
                formatversion: $version,
                geschaeftsjahr: $info['Geschäftsjahr'] ?? '',
                info: $info,
                zeilen: $this->buchungen($this->blatt($mappe, Tabellenformat::BLATT_BUCHUNGEN)),
            );
        } finally {
            $mappe->disconnectWorksheets();
        }
    }

    /** @return array<string, string> */
    private function info(Spreadsheet $mappe): array
    {
        $blatt = $this->blatt($mappe, Tabellenformat::BLATT_INFO);
        $werte = [];
        foreach ($blatt->rangeToArray('A1:B20', null, false, false) as [$beschriftung, $wert]) {
            if (is_string($beschriftung) && $beschriftung !== '' && $wert !== null) {
                $werte[trim($beschriftung)] = trim((string) $wert);
            }
        }

        return $werte;
    }

    /** @return list<array{zeile: int, werte: array<string, string|null>, fehler: list<string>}> */
    private function buchungen(Worksheet $blatt): array
    {
        // Spalten über die Überschrift finden
        $titelZuSpalte = [];
        foreach (Tabellenformat::SPALTEN as $schluessel => $spalte) {
            $titelZuSpalte[$spalte['titel']] = $schluessel;
        }
        $hoechsteSpalte = $blatt->getHighestDataColumn();
        $kopf = $blatt->rangeToArray("A1:{$hoechsteSpalte}1", null, false, false)[0];
        $position = [];   // Spaltenkennung => Index in der Zeile
        foreach ($kopf as $index => $titel) {
            if (is_string($titel) && isset($titelZuSpalte[trim($titel)])) {
                $position[$titelZuSpalte[trim($titel)]] = $index;
            }
        }
        $fehlend = array_diff(array_keys(Tabellenformat::SPALTEN), array_keys($position));
        if ($fehlend !== []) {
            $namen = array_map(fn (string $s): string => Tabellenformat::SPALTEN[$s]['titel'], $fehlend);
            throw new TabelleUngueltig('Im Blatt „Buchungen“ fehlen die Spalten: '.implode(', ', $namen).'.');
        }

        $zeilen = [];
        $hoechsteZeile = $blatt->getHighestDataRow();
        foreach ($blatt->rangeToArray("A2:{$hoechsteSpalte}{$hoechsteZeile}", null, false, false) as $i => $roh) {
            $werte = [];
            $fehler = [];
            foreach ($position as $schluessel => $index) {
                $zelle = $roh[$index] ?? null;
                $typ = Tabellenformat::SPALTEN[$schluessel]['typ'];
                try {
                    $werte[$schluessel] = match ($typ) {
                        'datum' => self::datum($zelle),
                        'betrag' => self::betrag($zelle),
                        'text' => self::text($zelle),
                    };
                } catch (\InvalidArgumentException $e) {
                    $werte[$schluessel] = self::text($zelle);
                    $fehler[] = Tabellenformat::SPALTEN[$schluessel]['titel'].': '.$e->getMessage();
                }
            }
            if (array_filter($werte, fn (?string $w): bool => $w !== null) === []) {
                continue;   // leere Zeile
            }
            $zeilen[] = ['zeile' => $i + 2, 'werte' => $werte, 'fehler' => $fehler];
        }

        return $zeilen;
    }

    private function blatt(Spreadsheet $mappe, string $name): Worksheet
    {
        $blatt = $mappe->getSheetByName($name);
        if ($blatt === null) {
            throw new TabelleUngueltig("Blatt „{$name}“ fehlt. Ist das eine Datei im Kassenbuch-Tabellenformat?");
        }

        return $blatt;
    }

    public static function text(mixed $zelle): ?string
    {
        if ($zelle === null) {
            return null;
        }
        $text = trim(is_scalar($zelle) ? (string) $zelle : '');

        return $text === '' ? null : $text;
    }

    /** Datumszelle (Seriennummer) oder Text "TT.MM.JJJJ" bzw. "JJJJ-MM-TT" → "JJJJ-MM-TT". */
    public static function datum(mixed $zelle): ?string
    {
        if ($zelle === null || $zelle === '') {
            return null;
        }
        if (is_int($zelle) || is_float($zelle)) {
            return Date::excelToDateTimeObject($zelle)->format('Y-m-d');
        }
        $text = trim(is_scalar($zelle) ? (string) $zelle : '');
        if (is_numeric($text)) {
            return Date::excelToDateTimeObject((float) $text)->format('Y-m-d');
        }
        foreach (['!d.m.Y', '!j.n.Y', '!Y-m-d', '!d.m.y'] as $format) {
            $datum = \DateTimeImmutable::createFromFormat($format, $text);
            if ($datum !== false && $datum->format(ltrim($format, '!')) === $text) {
                return $datum->format('Y-m-d');
            }
        }

        throw new \InvalidArgumentException("„{$text}“ ist kein Datum");
    }

    /** Zahl oder Text "1.234,56", "-12,50 €", "12.5" → "1234.56" (immer zwei Nachkommastellen). */
    public static function betrag(mixed $zelle): ?string
    {
        if ($zelle === null || $zelle === '') {
            return null;
        }
        if (is_int($zelle) || is_float($zelle)) {
            return number_format(round((float) $zelle, 2), 2, '.', '');
        }
        $text = str_replace(['€', ' ', "\u{a0}"], '', trim(is_scalar($zelle) ? (string) $zelle : ''));
        if (preg_match('/^-?\d{1,3}(\.\d{3})*(,\d{1,2})?$|^-?\d+(,\d{1,2})?$/', $text) === 1) {
            $text = str_replace(['.', ','], ['', '.'], $text);   // deutsch: Punkt = Tausender, Komma = Dezimal
        } elseif (preg_match('/^-?\d+(\.\d{1,2})?$/', $text) !== 1) {
            throw new \InvalidArgumentException("„{$text}“ ist kein Betrag");
        }

        return number_format(round((float) $text, 2), 2, '.', '');
    }
}
