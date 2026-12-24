<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Ein Feld für CSV-Dateien, die Menschen in Excel oder LibreOffice öffnen.
 *
 * Beide Programme führen einen Text, der mit „=“, „+“, „-“ oder „@“ beginnt, als Formel aus. Namen, Zwecke und Mails kommen
 * aber auch von außen (öffentliche Formulare, Kontoauszug, Postfach). Ein Hochkomma davor macht daraus Text.
 */
final class Csv
{
    public const string HINWEIS = 'Texte, die wie eine Formel beginnen (=, +, -, @), haben ein vorangestelltes Hochkomma, damit Excel sie nicht ausführt.';

    public static function feld(string $wert): string
    {
        // Zahlen („-12.00“) und Telefonnummern („+49 621 …“) bleiben: ohne Buchstaben gibt es keinen Funktionsaufruf
        if (preg_match('~^[+-][\d .,()/-]*$~D', $wert) === 1) {
            return $wert;
        }

        return preg_match('/^[=+\-@\t\r]/', $wert) === 1 ? "'".$wert : $wert;
    }
}
