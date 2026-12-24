<?php

declare(strict_types=1);

namespace App\Adressen;

/** Die Ergebnisgruppen des Adressabgleichs (Fachkonzept 18.7, Tabelle „Massenabgleich“) */
enum Abgleichergebnis: string
{
    /** stimmt mit den Kartendaten überein */
    case Bestaetigt = 'bestaetigt';
    /** eindeutiger Treffer mit anderer Schreibweise oder anderer Postleitzahl */
    case SicherAbweichend = 'sicher_abweichend';
    /** mehrere mögliche Treffer oder schwache Übereinstimmung */
    case Unsicher = 'unsicher';
    /** kein Treffer im Kartenauszug (außerhalb der Region, Neubaugebiet …) */
    case NichtGefunden = 'nicht_gefunden';
    /** Anschrift im Ausland: wird nicht geprüft */
    case NichtGeprueft = 'nicht_geprueft';
    /** nur alte Läufe mit Photon: der Dienst hat die Anfrage abgelehnt; von Hand prüfen */
    case NichtPruefbar = 'nicht_pruefbar';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Bestaetigt => 'bestätigt',
            self::SicherAbweichend => 'sicher abweichend',
            self::Unsicher => 'unsicher',
            self::NichtGefunden => 'nicht gefunden',
            self::NichtGeprueft => 'nicht geprüft (Ausland)',
            self::NichtPruefbar => 'nicht prüfbar',
        };
    }
}
