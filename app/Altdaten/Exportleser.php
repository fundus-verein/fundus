<?php

declare(strict_types=1);

namespace App\Altdaten;

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Liest den Export aus FIRMA&VEREIN (XLSX, ODS oder CSV) Zeile für Zeile, ohne fachliche Prüfung.
 *
 * Bewusst tolerant, denn es gibt nur einen Musterexport mit einer Zeile:
 *   - Spalten werden an der Überschrift erkannt, nicht an der Position; Groß-/Kleinschreibung,
 *     Umlaute („Beträge“ = „Betraege“) und einige Schreibvarianten sind egal.
 *   - Excel-Zellen kommen roh an (Zahlen als Zahlen, Datumszellen als Seriennummer). Bereinigung
 *     macht daraus später Postleitzahlen, Hausnummern und Daten.
 *   - CSV in UTF-8 oder Windows-1252, getrennt durch Semikolon, Komma oder Tabulator.
 *   - Leere Zeilen werden übersprungen, die Zeilennummer bleibt die der Datei (für den Prüfbericht).
 */
final class Exportleser
{
    /** Die 24 Spalten des Musterexports (Fachkonzept 6.5), unter ihrem Schlüssel. */
    public const array SPALTEN = [
        'persnr', 'name', 'vorname', 'titel', 'land', 'plz', 'ort', 'strasse', 'hausnr', 'strassehausnr',
        'lieferantennr', 'hinweis', 'briefanrede', 'email', 'kontoinhaber', 'zahlmerkmal', 'iban', 'bic',
        'mandatsref', 'mandatsdat', 'betraege', 'eintritt', 'kuendigung', 'austritt',
    ];

    /** Spalten, ohne die eine Zeile nicht ausgewertet werden kann. */
    public const array PFLICHT = ['persnr', 'name', 'eintritt'];

    /** Andere Schreibweisen einer Überschrift (nach schluessel() normalisiert). */
    private const array ALIAS = [
        'personennummer' => 'persnr', 'persnummer' => 'persnr', 'mitgliedsnummer' => 'persnr', 'mitgliedsnr' => 'persnr', 'nr' => 'persnr',
        'nachname' => 'name', 'familienname' => 'name',
        'mandatsreferenz' => 'mandatsref', 'mandatsdatum' => 'mandatsdat', 'unterschriftsdatum' => 'mandatsdat',
        'betrag' => 'betraege', 'beitrag' => 'betraege', 'beitraege' => 'betraege',
        'mail' => 'email', 'emailadresse' => 'email', 'strassenr' => 'strassehausnr',
        'kuendigungseingang' => 'kuendigung', 'kundigung' => 'kuendigung',
        'hausnummer' => 'hausnr', 'postleitzahl' => 'plz', 'kontoinh' => 'kontoinhaber',
    ];

    /**
     * @return array{zeilen: list<array{zeile: int, werte: array<string, mixed>}>, fehlend: list<string>, unbekannt: list<string>}
     *
     * @throws \RuntimeException wenn die Datei fehlt oder nicht lesbar ist
     */
    public function lesen(string $pfad): array
    {
        if (! is_file($pfad)) {
            throw new \RuntimeException("Datei {$pfad} nicht gefunden.");
        }
        $tabelle = $this->rohtabelle($pfad);
        if ($tabelle === []) {
            throw new \RuntimeException('Die Datei enthält keine Zeilen.');
        }

        $kopf = array_shift($tabelle);
        $spalten = [];   // Index → Schlüssel
        $unbekannt = [];
        foreach ($kopf as $i => $ueberschrift) {
            $text = Bereinigung::text($ueberschrift);
            if ($text === null) {
                continue;
            }
            $schluessel = self::schluessel($text);
            $schluessel = self::ALIAS[$schluessel] ?? $schluessel;
            if (in_array($schluessel, self::SPALTEN, true) && ! in_array($schluessel, $spalten, true)) {
                $spalten[$i] = $schluessel;
            } else {
                $unbekannt[] = $text;
            }
        }
        $fehlend = array_values(array_diff(self::SPALTEN, $spalten));

        $zeilen = [];
        foreach ($tabelle as $nr => $zellen) {
            $werte = [];
            foreach ($spalten as $i => $schluessel) {
                $werte[$schluessel] = $zellen[$i] ?? null;
            }
            // Zeile 1 ist die Überschrift
            if (array_filter($werte, fn (mixed $w): bool => Bereinigung::text($w) !== null) !== []) {
                $zeilen[] = ['zeile' => $nr + 2, 'werte' => $werte];
            }
        }

        return ['zeilen' => $zeilen, 'fehlend' => $fehlend, 'unbekannt' => $unbekannt];
    }

    /**
     * Die erste Tabelle der Datei als Zeilen mit Rohwerten, ohne Auswertung der Überschrift. Auch der allgemeine
     * Listen-Import liest so (App\Import\Listenimport).
     *
     * Mit $hoechstensZeilen hört das Lesen auf, sobald die Datei mehr Zeilen hat, statt erst alles in den Speicher zu
     * holen: Eine CSV mit 300.000 Zeilen (4 MB) sprengte sonst die 256 MB des Containers, bevor die Zeilengrenze des
     * Listen-Imports greifen konnte (Fuzzing 30.11.2026, F8).
     *
     * @return list<list<mixed>>
     *
     * @throws \DomainException wenn die Datei mehr als $hoechstensZeilen Zeilen hat
     */
    public function rohtabelle(string $pfad, ?int $hoechstensZeilen = null): array
    {
        if (! is_file($pfad)) {
            throw new \RuntimeException('Datei nicht gefunden.');
        }

        return in_array(strtolower(pathinfo($pfad, PATHINFO_EXTENSION)), ['csv', 'txt'], true)
            ? $this->csv($pfad, $hoechstensZeilen) : $this->mappe($pfad, $hoechstensZeilen);
    }

    private static function zuViele(int $hoechstens): \DomainException
    {
        return new \DomainException("Die Datei hat mehr als {$hoechstens} Zeilen.");
    }

    /** Überschrift in den Schlüssel: klein, Umlaute aufgelöst, nur Buchstaben und Ziffern. */
    public static function schluessel(string $ueberschrift): string
    {
        $t = mb_strtolower($ueberschrift);
        $t = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $t);

        return (string) preg_replace('/[^a-z0-9]/', '', $t);
    }

    /** @return list<list<mixed>> */
    private function mappe(string $pfad, ?int $hoechstensZeilen): array
    {
        try {
            $leser = IOFactory::createReaderForFile($pfad);
            $leser->setReadDataOnly(true);
            if ($hoechstensZeilen !== null
                && (int) ($leser->listWorksheetInfo($pfad)[0]['totalRows'] ?? 0) > $hoechstensZeilen) {
                throw self::zuViele($hoechstensZeilen);
            }
            $mappe = $leser->load($pfad);
        } catch (\DomainException $fehler) {
            throw $fehler;
        } catch (\Throwable $fehler) {
            throw new \RuntimeException('Die Datei lässt sich nicht lesen: '.$fehler->getMessage(), 0, $fehler);
        }
        try {
            // Rohwerte: Zahlen bleiben Zahlen, Datumszellen Seriennummern (formatData = false)
            return array_map(fn (array $zeile): array => array_values($zeile), array_values($mappe->getSheet(0)->toArray(null, false, false, false)));
        } finally {
            $mappe->disconnectWorksheets();
        }
    }

    /** @return list<list<mixed>> */
    private function csv(string $pfad, ?int $hoechstensZeilen): array
    {
        $inhalt = (string) file_get_contents($pfad);
        $inhalt = preg_replace('/^\xEF\xBB\xBF/', '', $inhalt) ?? $inhalt;
        if (! mb_check_encoding($inhalt, 'UTF-8')) {
            $inhalt = mb_convert_encoding($inhalt, 'UTF-8', 'Windows-1252');
        }
        $ersteZeile = strtok($inhalt, "\n") ?: '';
        $trenner = ';';
        $beste = 0;
        foreach ([';', ',', "\t"] as $kandidat) {
            $anzahl = substr_count($ersteZeile, $kandidat);
            if ($anzahl > $beste) {
                [$beste, $trenner] = [$anzahl, $kandidat];
            }
        }

        $strom = fopen('php://temp', 'r+');
        if ($strom === false) {
            throw new \RuntimeException('Zwischenspeicher nicht verfügbar.');
        }
        fwrite($strom, $inhalt);
        rewind($strom);
        $zeilen = [];
        while (($zeile = fgetcsv($strom, null, $trenner, '"', '')) !== false) {
            if ($hoechstensZeilen !== null && count($zeilen) >= $hoechstensZeilen) {
                fclose($strom);

                throw self::zuViele($hoechstensZeilen);
            }
            $zeilen[] = $zeile;
        }
        fclose($strom);

        return $zeilen;
    }
}
