<?php

declare(strict_types=1);

namespace App\Zugang;

/**
 * Vereinfachte Anmeldung zum Testen im Devcontainer (AUTH_DEMO_ANMELDUNG=true in der .env).
 *
 *  - kein zweiter Faktor (sonst Pflicht, Fachkonzept 17.5),
 *  - Kurznamen: "admin" bei der Anmeldung steht für admin@demo.fundus.test.
 *
 * Wirkt nur, wenn zusätzlich FUNDUS_DEVCONTAINER gesetzt ist, und nie in Produktion (APP_ENV). Den
 * zweiten Schalter setzt .devcontainer/compose.yaml; in .env.example steht er nicht. Ein versehentlich
 * kopiertes AUTH_DEMO_ANMELDUNG reicht also nicht. Wer beide Zeilen von Hand in eine .env schreibt,
 * schaltet die Demo-Anmeldung außerhalb der Produktion aber ein (Audit 20.11.2026, B-12).
 */
final class DemoAnmeldung
{
    public const string DOMAIN = 'demo.fundus.test';

    public static function aktiv(): bool
    {
        return (bool) config('auth.demo_anmeldung')
            && (bool) config('auth.devcontainer')
            && ! app()->environment('production');
    }

    /** Ergänzt einen Kurznamen ohne @ zur Demo-Adresse, sonst bleibt die Eingabe unverändert. */
    public static function email(string $eingabe): string
    {
        $eingabe = trim($eingabe);

        return self::aktiv() && $eingabe !== '' && ! str_contains($eingabe, '@')
            ? mb_strtolower($eingabe).'@'.self::DOMAIN
            : $eingabe;
    }
}
