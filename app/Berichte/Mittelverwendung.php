<?php

declare(strict_types=1);

namespace App\Berichte;

use App\Partner\Darstellung;

/**
 * Mittelverwendungsrechnung (Fachkonzept 10.9, § 55 Abs. 1 Nr. 5 AO; 24.11.2026). Reine Rechnung ohne Datenbank, damit sie sich ohne Kassenbuch prüfen lässt.
 *
 * Je Geschäftsjahr:
 *   Mittelvortrag aus dem Vorjahr
 *   + zeitnah zu verwendende Mittel: Einnahmen des ideellen Bereichs, Ergebnis der Vermögensverwaltung, des
 *     Zweckbetriebs und des wirtschaftlichen Geschäftsbetriebs (Verluste mindern)
 *   − satzungsgemäße Verwendung: Ausgaben des ideellen Bereichs
 *   − Zuführung zu Rücklagen, + Auflösung von Rücklagen (§ 62 AO)
 *   = Mittelvortrag ins Folgejahr.
 *
 * Frist: Mittel eines Jahres müssen bis zum Ende des zweiten Folgejahres verwendet sein (§ 55 Abs. 1 Nr. 5 Satz 3 AO).
 * Verbraucht werden die ältesten Mittel zuerst. Aufgelöste Rücklagen zählen wie Mittel des Jahres der Auflösung.
 * Was danach aus Jahren vor dem Vorvorjahr übrig ist, ist nicht fristgerecht verwendet.
 *
 * Vereinfachungen, die der Bericht nennt: Mittel aus der Zeit vor Fundus sind nicht enthalten (Vortrag beginnt bei 0),
 * Investitionen in satzungsgemäß genutztes Vermögen stehen nur drin, soweit sie im ideellen Bereich gebucht sind.
 */
final class Mittelverwendung
{
    /**
     * @param  list<\stdClass>  $alleJahre  alle Geschäftsjahre bis zum berichteten, das älteste zuerst (id, bezeichnung, ende)
     * @param  list<\stdClass>  $summen  aus Steuerauswertung::summen() für alle diese Jahre
     * @param  array<int, array{zufuehrung: float, aufloesung: float}>  $ruecklagen  je Geschäftsjahr-ID, Auflösung negativ
     * @return array<int, array{vortrag: float, ideell: float, vermoegensverwaltung: float, zweckbetrieb: float, wirtschaftlich: float,
     *                          zufluss: float, verwendung: float, zufuehrung: float, aufloesung: float, ende: float, faellig: float, abgelaufen: float}>
     *                          je Geschäftsjahr-ID; „faellig“ = bis Ende des Folgejahres zu verwenden, „abgelaufen“ = Frist verpasst
     */
    public static function rechnen(array $alleJahre, array $summen, array $ruecklagen): array
    {
        $ergebnis = [];
        $vortrag = 0.0;
        $toepfe = [];
        foreach ($alleJahre as $i => $j) {
            $id = (int) $j->id;
            $ergebnisVon = fn (string $sphaere): float => round(Steuerauswertung::einnahmen($summen, $id, [$sphaere]) + Steuerauswertung::ausgaben($summen, $id, $sphaere), 2);
            $ideell = Steuerauswertung::einnahmen($summen, $id, ['ideell']);
            $vv = $ergebnisVon('vermoegensverwaltung');
            $zb = $ergebnisVon('zweckbetrieb');
            $wgb = $ergebnisVon('wirtschaftlich');
            $zufluss = round($ideell + $vv + $zb + $wgb, 2);
            $verwendung = Steuerauswertung::ausgaben($summen, $id, 'ideell');
            $zufuehrung = -($ruecklagen[$id]['zufuehrung'] ?? 0.0);
            $aufloesung = -($ruecklagen[$id]['aufloesung'] ?? 0.0);
            $ende = round($vortrag + $zufluss + $verwendung + $zufuehrung + $aufloesung, 2);

            // Frist: ältestes zuerst verbrauchen; was zufließt (auch aus aufgelösten Rücklagen), ist ein neuer Topf
            $toepfe[$i] = max(0.0, $zufluss + $aufloesung);
            $verbrauch = -($verwendung + $zufuehrung);
            foreach (array_keys($toepfe) as $k) {
                $weg = min($toepfe[$k], max(0.0, $verbrauch));
                $toepfe[$k] -= $weg;
                $verbrauch -= $weg;
            }
            $abgelaufen = 0.0;
            $faellig = 0.0;
            foreach ($toepfe as $k => $rest) {
                if ($k <= $i - 2) {
                    $abgelaufen += $rest;
                } elseif ($k === $i - 1) {
                    $faellig += $rest;
                }
            }

            $ergebnis[$id] = [
                'vortrag' => $vortrag, 'ideell' => $ideell, 'vermoegensverwaltung' => $vv, 'zweckbetrieb' => $zb, 'wirtschaftlich' => $wgb,
                'zufluss' => $zufluss, 'verwendung' => $verwendung, 'zufuehrung' => $zufuehrung, 'aufloesung' => $aufloesung,
                'ende' => $ende, 'faellig' => round(min($faellig, max(0.0, $ende)), 2), 'abgelaufen' => round(min($abgelaufen, max(0.0, $ende)), 2),
            ];
            $vortrag = $ende;
        }

        return $ergebnis;
    }

    /**
     * Die Tabelle für den Bericht, mit den gezeigten Jahren als Spalten.
     *
     * @param  non-empty-list<\stdClass>  $jahre  gezeigte Jahre, das berichtete zuletzt
     * @param  array<int, array<string, float>>  $werte  aus rechnen()
     */
    public static function tabelle(array $jahre, array $werte, bool $pflicht): Tabelle
    {
        $jahr = $jahre[array_key_last($jahre)];
        $folgejahr = (string) ((int) substr((string) $jahr->ende, 0, 4) + 1);
        $zeilen = [
            ['Mittelvortrag aus dem Vorjahr', 'vortrag'],
            ['Einnahmen ideeller Bereich', 'ideell'],
            ['Ergebnis Vermögensverwaltung', 'vermoegensverwaltung'],
            ['Ergebnis Zweckbetrieb', 'zweckbetrieb'],
            ['Ergebnis wirtschaftlicher Geschäftsbetrieb', 'wirtschaftlich'],
            ['Zufluss zeitnah zu verwendender Mittel', 'zufluss'],
            ['Satzungsgemäße Verwendung (Ausgaben ideeller Bereich)', 'verwendung'],
            ['Zuführung zu Rücklagen (§ 62 AO)', 'zufuehrung'],
            ['Auflösung von Rücklagen', 'aufloesung'],
            ['Mittelvortrag ins Folgejahr', 'ende'],
            ['davon bis Ende des Folgejahres zu verwenden', 'faellig'],
            ['davon Frist abgelaufen', 'abgelaufen'],
        ];

        return new Tabelle(
            "Mittelverwendungsrechnung {$jahr->bezeichnung}",
            [['', Tabelle::TEXT], ...array_map(fn (\stdClass $j): array => [(string) $j->bezeichnung, Tabelle::EURO], $jahre)],
            array_map(fn (array $z): array => [$z[0], ...array_map(fn (\stdClass $j): float => (float) ($werte[(int) $j->id][$z[1]] ?? 0.0), $jahre)], $zeilen),
            [5, 9],
            ($pflicht ? 'Die Einnahmen liegen über der Grenze: Die zeitnahe Mittelverwendung ist nachzuweisen. '
                : 'Die Einnahmen liegen unter der Grenze: Ein Nachweis ist nicht nötig, die Rechnung dient der Übersicht. ')
                .'Mittel eines Jahres sind bis zum Ende des zweiten Folgejahres zu verwenden (§ 55 Abs. 1 Nr. 5 AO), die ältesten zuerst; '
                ."„bis Ende des Folgejahres“ heißt bis {$folgejahr}. Mittel aus der Zeit vor Fundus sind nicht enthalten. Stand ".Darstellung::datum((string) $jahr->ende).'.',
        );
    }
}
