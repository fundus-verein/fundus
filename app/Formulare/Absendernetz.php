<?php

declare(strict_types=1);

namespace App\Formulare;

/**
 * Schlüssel für die Drossel der öffentlichen Formulare (Fachkonzept 15.4, Fuzzing 30.11.2026, F13).
 *
 * Ein Internetanschluss bekommt bei IPv6 meist ein ganzes /64-Netz, also Trillionen Adressen. Zählte die Drossel je
 * Adresse, könnte ein einzelner Anschluss mit wechselnden Adressen die Grenze aller unbestätigten Eingänge
 * (Formulareingaenge::GESAMT_UNBESTAETIGT) füllen und die Formulare für alle still sperren. Darum zählt bei IPv6 das
 * /64-Netz; IPv4-Adressen zählen einzeln, weil sich dort oft viele Menschen eine Adresse teilen (Schule, Mobilfunk).
 */
final class Absendernetz
{
    public static function schluessel(?string $ip): string
    {
        $binaer = $ip === null ? false : @inet_pton($ip);
        if ($binaer === false) {
            return (string) $ip;
        }
        if (strlen($binaer) === 16 && ! str_starts_with($binaer, str_repeat("\0", 10)."\xFF\xFF")) {
            return (string) inet_ntop(substr($binaer, 0, 8).str_repeat("\0", 8)).'/64';
        }

        // IPv4, auch als IPv6-Schreibweise ::ffff:a.b.c.d
        return (string) inet_ntop(strlen($binaer) === 16 ? substr($binaer, 12) : $binaer);
    }
}
