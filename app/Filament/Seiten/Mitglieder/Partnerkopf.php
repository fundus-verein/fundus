<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

/**
 * Reiter der Partneransicht (Fachkonzept 5.3). Seit 26.11.2026 (Variante B) stehen Stammdaten, Mitgliedschaft
 * und Beiträge & Bank zusammen im Reiter „Übersicht“ als eine Tabelle mit Gruppenzeilen; der Kurzüberblick darüber
 * entfällt, weil die Übersicht dieselben Werte zeigt. Rechnet nur mit den Daten, die PartnerAnsicht::getViewData
 * schon geladen hat: keine Abfragen, keine Rechteprüfung, darum ohne Datenbank prüfbar (Audit B-13).
 */
final class Partnerkopf
{
    /** Frühere Reiter, die in Links (Beitragslauf, Dokumente, Lesezeichen) noch vorkommen; sie öffnen die Übersicht */
    public const array FRUEHERE_REITER = ['stammdaten', 'mitgliedschaft', 'beitraege'];

    /**
     * Reiter der Ansicht in fester Reihenfolge: erst die Übersicht, dann Post, Ablage, Protokoll.
     * Reiter, deren Inhalt die Person nicht sehen darf, fehlen ganz.
     *
     * @param  array<string, mixed>  $daten
     * @return array<string, array{titel: string, zusatz: ?string}>
     */
    public static function reiter(array $daten): array
    {
        $liste = [
            'uebersicht' => ['titel' => 'Übersicht', 'zusatz' => null],
            'kommunikation' => ['titel' => 'Kommunikation', 'zusatz' => null],
        ];
        if ($daten['dokumente'] !== null) {
            $liste['dokumente'] = ['titel' => 'Dokumente', 'zusatz' => $daten['dokumente'] === [] ? null : (string) count($daten['dokumente'])];
        }

        // Änderungsprotokoll (Backlog 3, Teil B): nur mit dem Recht „Protokoll sehen“, sonst ist die Liste null
        if (($daten['aenderungen'] ?? null) !== null) {
            $liste['aenderungen'] = ['titel' => 'Änderungen', 'zusatz' => null];
        }

        return $liste;
    }

    /** Reiter aus der Adresse: frühere Reiter auf die Übersicht umlenken, damit alte Links weiter passen */
    public static function reiterAusAdresse(string $reiter): string
    {
        return in_array($reiter, self::FRUEHERE_REITER, true) ? 'uebersicht' : $reiter;
    }
}
