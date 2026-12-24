<?php

declare(strict_types=1);

namespace App\Kassenbuch;

/**
 * Geldbeträge im Kassenbuch: immer als Dezimaltext mit Punkt ("-22.13") oder in ganzen Cent,
 * nie als Gleitkommazahl. 0,1 + 0,2 ergibt als float nicht 0,3, und ein Kassenbuch muss auf den
 * Cent stimmen (I15).
 */
final class Betrag
{
    /** Höchstens zwölf Stellen vor dem Komma, wie numeric(14,2) in der Datenbank. */
    private const MUSTER = '/^(-?)(\d{1,12})(?:\.(\d{1,2}))?$/';

    /**
     * Prüft einen Betrag und gibt ihn einheitlich mit zwei Nachkommastellen zurück.
     *
     * @throws \InvalidArgumentException bei allem, was kein Betrag ist
     */
    public static function pruefen(string $betrag): string
    {
        return self::euro(self::cent($betrag));
    }

    public static function cent(string $betrag): int
    {
        if (preg_match(self::MUSTER, trim($betrag), $teile) !== 1) {
            throw new \InvalidArgumentException("Betrag „{$betrag}“: bitte als Dezimalzahl mit Punkt angeben, z. B. -22.13.");
        }
        $cent = (int) $teile[2] * 100 + (int) str_pad($teile[3] ?? '', 2, '0');

        return $teile[1] === '-' ? -$cent : $cent;
    }

    public static function euro(int $cent): string
    {
        return ($cent < 0 ? '-' : '').intdiv(abs($cent), 100).'.'.str_pad((string) (abs($cent) % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Verteilt einen Betrag nach Prozentanteilen auf Cent genau. Rundungsreste gehen an den
     * größten Anteil (bei Gleichstand an die alphabetisch erste Sphäre), damit die Summe immer
     * exakt dem Betrag entspricht (I15) und das Ergebnis immer gleich ausfällt.
     *
     * @param  array<string, float|int>  $anteile  Sphäre => Prozent
     * @return array<string, string> Sphäre => Betrag
     */
    public static function verteilen(string $betrag, array $anteile): array
    {
        $gesamt = self::cent($betrag);
        uksort($anteile, fn (string $a, string $b): int => [$anteile[$b], $a] <=> [$anteile[$a], $b]);
        $teile = [];
        foreach ($anteile as $sphaere => $prozent) {
            $teile[$sphaere] = intdiv($gesamt * (int) round($prozent * 100), 10000);
        }
        $teile[array_key_first($teile)] += $gesamt - array_sum($teile);

        return array_map(self::euro(...), $teile);
    }
}
