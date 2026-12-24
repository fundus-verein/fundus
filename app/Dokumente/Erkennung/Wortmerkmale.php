<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

/**
 * Aus dem gelesenen Text einer Seite die Merkmale für die lernende Erkennung machen ({@see LernendeErkennung}; Fachkonzept
 * 11.9; 26.11.2026, Entscheidung „Nur Wortmerkmale (gehasht)“).
 *
 * Ein Merkmal ist ein Fach (0 bis 2^18 − 1) mit einer Anzahl. So entsteht es:
 *  1. Text klein schreiben, in Wörter aus Buchstaben zerlegen. Wörter mit Ziffern (Beträge, IBAN, Datum, Mitgliedsnummer)
 *     fallen ganz weg, ebenso Wörter unter 3 und über 30 Buchstaben.
 *  2. Wörter in den ersten Zeilen der Seite zählen zusätzlich als „Kopfwort“ (Briefkopf, Titel „Rechnung“,
 *     „Beitrittserklärung“): Daran erkennt man am besten, wo ein Schriftstück beginnt und was es ist.
 *  3. Jedes Wort wird mit einem geheimen Schlüssel gehasht (HMAC-SHA-256, abgeleitet aus APP_KEY) und auf 2^18 Fächer
 *     verteilt. Ohne den Schlüssel lässt sich nicht prüfen, ob ein bestimmtes Wort (etwa ein Name) vorkam; mit ihm nur
 *     ungenau, weil sich viele Wörter ein Fach teilen.
 *
 * Gespeichert werden nur die Fächer mit ihren Anzahlen, nie der Text (Tabelle stapelanalyse_merkmal).
 */
final class Wortmerkmale
{
    /** Zahl der Fächer: 2^18. Groß genug, dass sich die Wörter eines Vereins kaum ins Gehege kommen, klein genug als Zahl */
    public const int FAECHER = 262_144;

    /** So viele Zeilen mit Text gelten als Kopf der Seite */
    private const int KOPFZEILEN = 8;

    /**
     * @return array<int, int> Fach => Anzahl, aufsteigend nach Fach; leer, wenn kein Wort übrig blieb
     */
    public static function aus(string $text): array
    {
        $schluessel = self::schluessel();
        $merkmale = [];
        $kopf = 0;
        foreach (preg_split('/\R/u', $text) ?: [] as $zeile) {
            $woerter = self::woerter($zeile);
            if ($woerter === []) {
                continue;
            }
            $imKopf = $kopf < self::KOPFZEILEN;
            $kopf++;
            foreach ($woerter as $wort) {
                $fach = self::fach($wort, $schluessel);
                $merkmale[$fach] = ($merkmale[$fach] ?? 0) + 1;
                if ($imKopf) {
                    $fach = self::fach('^'.$wort, $schluessel);
                    $merkmale[$fach] = ($merkmale[$fach] ?? 0) + 1;
                }
            }
        }
        ksort($merkmale);

        return $merkmale;
    }

    /**
     * Kennung des Schlüssels, mit dem gehasht wurde. Ändert sich APP_KEY, passen alte Merkmale nicht mehr zu neuen; die
     * lernende Erkennung nimmt dann nur noch Merkmale mit der aktuellen Kennung und lernt neu.
     */
    public static function kennung(): string
    {
        return substr(hash('sha256', self::schluessel()), 0, 12);
    }

    /** @return list<string> */
    private static function woerter(string $zeile): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($zeile), $treffer);
        $woerter = [];
        foreach ($treffer[0] as $wort) {
            $laenge = mb_strlen($wort);
            if ($laenge >= 3 && $laenge <= 30 && preg_match('/\p{N}/u', $wort) !== 1) {
                $woerter[] = $wort;
            }
        }

        return $woerter;
    }

    private static function fach(string $wort, string $schluessel): int
    {
        return (int) (hexdec(substr(hash_hmac('sha256', $wort, $schluessel), 0, 8)) % self::FAECHER);
    }

    private static function schluessel(): string
    {
        return hash_hmac('sha256', 'fundus-lernende-erkennung', (string) config('app.key'));
    }
}
