<?php

declare(strict_types=1);

namespace App\Lastschrift;

/**
 * Gläubiger-Identifikationsnummer (Fachkonzept 8.1), in Deutschland von der Bundesbank vergeben,
 * z. B. „DE98ZZZ09999999999“: Ländercode, zwei Prüfziffern, drei Zeichen Geschäftsbereich (frei
 * wählbar, meist „ZZZ“), dann die nationale Kennung.
 *
 * Die Prüfziffern rechnen wie bei der IBAN (ISO 7064, Modulo 97), nur ohne den Geschäftsbereich:
 * nationale Kennung + Ländercode + Prüfziffern, Buchstaben als Zahlen (A = 10 … Z = 35), Rest 1.
 */
final class GlaeubigerId
{
    public const string MUSTER = '^[A-Z]{2}[0-9]{2}[A-Z0-9]{3}[A-Z0-9]{1,28}$';

    public static function gueltig(string $id): bool
    {
        if (preg_match('/'.self::MUSTER.'/', $id) !== 1) {
            return false;
        }
        $rest = 0;
        foreach (str_split(substr($id, 7).substr($id, 0, 4)) as $zeichen) {
            foreach (str_split(ctype_alpha($zeichen) ? (string) (ord($zeichen) - 55) : $zeichen) as $ziffer) {
                $rest = ($rest * 10 + (int) $ziffer) % 97;
            }
        }

        return $rest === 1;
    }
}
