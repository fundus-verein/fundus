<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Crypt;

/**
 * IBANs von Personen verschlüsselt speichern (E-08, betrieb-sicherheit.md 6).
 *
 *   verschluesseln()  AES-256-CBC mit dem APP_KEY (Laravel Crypt, mit Zufalls-IV und MAC). In der
 *                     Datenbank, im Änderungsprotokoll und in jedem Datenbank-Dump steht nur Chiffretext.
 *   suchwert()        HMAC-SHA256 der IBAN mit eigenem Schlüssel FUNDUS_SUCHWERT_KEY. Weil derselbe
 *                     Klartext jedes Mal einen anderen Chiffretext ergibt, lassen sich verschlüsselte
 *                     Werte nicht vergleichen; der Suchwert ist immer gleich und taugt für Dubletten,
 *                     Gleichheit und Zuordnung (Kontoauszug ↔ Bankverbindung). Getrennt vom APP_KEY,
 *                     damit ein Wechsel des einen nicht den anderen erzwingt (fundus:neu-verschluesseln).
 *
 * Die Konten des Vereins (Geldkonto) bleiben im Klartext: Sie sind keine personenbezogenen Daten,
 * stehen auf jedem Briefkopf und ordnen eingelesene Kontoauszüge per UNIQUE-Schlüssel zu.
 */
final class Iban
{
    public static function verschluesseln(string $iban): string
    {
        return Crypt::encryptString(self::normalisiert($iban));
    }

    /** Liest auch Werte, die noch mit einem Schlüssel aus APP_PREVIOUS_KEYS verschlüsselt sind. */
    public static function entschluesseln(?string $chiffre): ?string
    {
        return $chiffre === null ? null : Crypt::decryptString($chiffre);
    }

    /** 64 Hex-Zeichen; die Datenbank prüft das Format per CHECK. */
    public static function suchwert(string $iban): string
    {
        return Suchwert::von(self::normalisiert($iban));
    }

    /** Für Listen und Mitteilungen: „DE89 … 3000“. */
    public static function gekuerzt(?string $iban): string
    {
        if ($iban === null || $iban === '') {
            return '';
        }

        return strlen($iban) <= 8 ? $iban : substr($iban, 0, 4).' … '.substr($iban, -4);
    }

    /**
     * Angaben eines Formular- oder Portalantrags (JSON-Spalte `angaben`), bevor sie gespeichert werden:
     * Die IBAN wird verschlüsselt, alles andere bleibt. Leere Angaben bleiben leer.
     *
     * @param  array<string, mixed>  $angaben
     * @return array<string, mixed>
     */
    public static function inAngabenVerschluesseln(array $angaben): array
    {
        if (isset($angaben['iban']) && is_string($angaben['iban']) && $angaben['iban'] !== '') {
            $angaben['iban'] = self::verschluesseln($angaben['iban']);
        }

        return $angaben;
    }

    /**
     * Gegenstück zu inAngabenVerschluesseln() nach dem Lesen.
     *
     * @param  array<string, mixed>  $angaben
     * @return array<string, mixed>
     */
    public static function inAngabenEntschluesseln(array $angaben): array
    {
        if (isset($angaben['iban']) && is_string($angaben['iban']) && $angaben['iban'] !== '') {
            $angaben['iban'] = Crypt::decryptString($angaben['iban']);
        }

        return $angaben;
    }

    private static function normalisiert(string $iban): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $iban));
    }
}
