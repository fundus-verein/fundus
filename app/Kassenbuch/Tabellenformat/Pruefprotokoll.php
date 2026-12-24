<?php

declare(strict_types=1);

namespace App\Kassenbuch\Tabellenformat;

/**
 * Ergebnis der Prüfung einer eingelesenen Kassenbuch-Tabelle (Vorschau, Fachkonzept 6.5 und 18.3).
 *
 * Status je Zeile:
 *  - bereit:   alles aufgelöst, die Zeile könnte gebucht werden
 *  - klaerung: ein Wert ist unbekannt oder unklar (Klärungsliste); wird nicht gebucht
 *  - fehler:   Pflichtangabe fehlt oder ist unlesbar; muss in der Tabelle korrigiert werden
 */
final readonly class Pruefprotokoll
{
    /**
     * @param  list<array{zeile: int, status: 'bereit'|'klaerung'|'fehler', meldungen: list<string>, werte: array<string, string|null>, geldkonto_id: ?int, kategorie_id: ?int, aufteilung: array<string, string>}>  $zeilen
     * @param  array<string, list<string>>  $unbekannt  Art => unbekannte Werte (je Wert einmal), brauchen eine Zuordnung alt → neu
     * @param  array<string, string>  $summeJeGeldkonto  Bezeichnung in der Tabelle => Summe
     * @param  array<string, string>  $summeJeSphaere  Sphärenschlüssel => Summe (nur Zeilen mit Status bereit)
     * @param  list<string>  $fehlendeBelegnummern
     */
    public function __construct(
        public string $geschaeftsjahr,
        public array $zeilen,
        public array $unbekannt,
        public array $summeJeGeldkonto,
        public array $summeJeSphaere,
        public array $fehlendeBelegnummern,
    ) {}

    /** @return array{bereit: int, klaerung: int, fehler: int} */
    public function anzahl(): array
    {
        $anzahl = ['bereit' => 0, 'klaerung' => 0, 'fehler' => 0];
        foreach ($this->zeilen as $zeile) {
            $anzahl[$zeile['status']]++;
        }

        return $anzahl;
    }

    public function allesBereit(): bool
    {
        $anzahl = $this->anzahl();

        return $anzahl['klaerung'] === 0 && $anzahl['fehler'] === 0;
    }
}
