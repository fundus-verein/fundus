<?php

declare(strict_types=1);

namespace App\Adressen;

/**
 * Warum eine Anschrift „nicht gefunden“ ist (Fachkonzept 18.7; 30.11.2026).
 *
 * Das Adressverzeichnis (E-55) ist bundesweit: Jeder Grund sagt, was an der Anschrift nicht stimmt. „Rand“ und
 * „außerhalb“ stammen aus der Zeit von Photon mit eingespieltem Umkreis; sie stehen nur noch in alten Läufen.
 */
enum Fundgrund: string
{
    /** Ort oder Postleitzahl sind bekannt, die Straße gibt es dort aber nicht: wahrscheinlich falsch erfasst */
    case StrasseFehlt = 'strasse_fehlt';
    /**
     * Straße, Postleitzahl und Ort stimmen, das Haus kennt das Verzeichnis in dieser Straße aber nicht. OpenStreetMap ist
     * bei Hausnummern lückenhaft: eigene Gruppe, nicht „zu klären“ (30.11.2026)
     */
    case HausnummerFehlt = 'hausnummer_fehlt';
    /** Straße stimmt, die Hausnummer kann es so nicht geben („46028“ aus einem Excel-Datum): zu klären */
    case HausnummerUnplausibel = 'hausnummer_unplausibel';
    /** Den Ort gibt es nicht, die Postleitzahl gehört zu einem anderen Ort, und die Straße gibt es dort nicht */
    case PlzPasstNicht = 'plz_passt_nicht';
    /** Weder Ort noch Postleitzahl stehen im Verzeichnis */
    case OrtUnbekannt = 'ort_unbekannt';
    /** Straße oder Ort fehlen */
    case Unvollstaendig = 'unvollstaendig';
    /** Nur alte Läufe mit Photon: Ort am Rand des eingespielten Umkreises */
    case Rand = 'rand';
    /** Nur alte Läufe mit Photon: Ort außerhalb des eingespielten Umkreises */
    case Ausserhalb = 'ausserhalb';

    /** Für die Liste: „Straße gibt es in Mannheim nicht“ */
    public function bezeichnung(?string $ort): string
    {
        $in = $ort !== null && trim($ort) !== '' ? ' in '.trim($ort) : '';

        return match ($this) {
            self::StrasseFehlt => "Straße gibt es{$in} nicht",
            self::HausnummerFehlt => 'Hausnummer in OpenStreetMap unbekannt, Straße stimmt',
            self::HausnummerUnplausibel => 'Hausnummer unplausibel, Straße stimmt',
            self::PlzPasstNicht => 'Postleitzahl passt nicht zum Ort, Straße dort unbekannt',
            self::Rand => 'Ort am Rand des Kartenauszugs, Straße vielleicht nur nicht eingespielt',
            self::Ausserhalb => 'Ort außerhalb des Kartenauszugs',
            self::OrtUnbekannt => 'Ort und Postleitzahl unbekannt',
            self::Unvollstaendig => 'Anschrift unvollständig',
        };
    }

    /**
     * Gehört die Anschrift zu „nicht gefunden, bitte prüfen“? Nicht „außerhalb“ (alte Läufe) und nicht „Hausnummer in
     * OpenStreetMap unbekannt“ (30.11.2026: eigene Gruppe): Meist stimmt die Anschrift, nur die Karte ist
     * lückenhaft, und sie soll die Arbeitsliste nicht dauerhaft füllen.
     */
    public function bittePruefen(): bool
    {
        return ! in_array($this, [self::Ausserhalb, self::HausnummerFehlt], true);
    }

    /** @return list<string> */
    public static function bittePruefenWerte(): array
    {
        return array_values(array_map(fn (self $g): string => $g->value, array_filter(self::cases(), fn (self $g): bool => $g->bittePruefen())));
    }
}
