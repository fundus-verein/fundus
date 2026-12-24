<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Suchwert: HMAC-SHA-256 mit FUNDUS_SUCHWERT_KEY über einen Text (64 Hex-Zeichen). Gleiche Werte finden, ohne sie im Klartext
 * zu speichern oder zu entschlüsseln: IBAN (App\Support\Iban), E-Mail-Adresse im „So lassen“ gleicher Gruppen (gemeinsamkeit).
 */
final class Suchwert
{
    public static function von(string $text): string
    {
        return hash_hmac('sha256', $text, self::schluessel());
    }

    private static function schluessel(): string
    {
        $schluessel = (string) config('app.suchwert_key');
        if (str_starts_with($schluessel, 'base64:')) {
            $schluessel = (string) base64_decode(substr($schluessel, 7), true);
        }
        if (strlen($schluessel) < 32) {
            throw new \RuntimeException('FUNDUS_SUCHWERT_KEY fehlt oder ist kürzer als 32 Byte. Erzeugen: echo "FUNDUS_SUCHWERT_KEY=base64:$(head -c 32 /dev/urandom | base64)" >> .env (docs/technik/installation.md).');
        }

        return $schluessel;
    }
}
