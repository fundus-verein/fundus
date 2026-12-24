<?php

declare(strict_types=1);

namespace App\Betrieb;

/**
 * Prüft, ob Fundus die echte Adresse des Browsers sieht (Audit 20.11.2026, B-03).
 *
 * Fundus steht hinter einem Reverse-Proxy. Die Adresse des Browsers kommt deshalb aus der Kopfzeile
 * `X-Forwarded-For`, und Fundus glaubt ihr nur von den Proxys aus `TRUSTED_PROXIES`. Fehlt dort ein
 * Proxy der Kette (bei rootless Docker auch die Adresse der Docker-Brücke), sieht Fundus für alle
 * Besucher dieselbe interne Adresse. Dann zählen die Drosseln für Anmeldung, Portal und Formulare alle
 * Besucher zusammen, und das Anmeldeprotokoll taugt nicht als Nachweis.
 *
 * Erkennen lässt sich nur dieser eine Fall: Die Installation ist unter einem öffentlichen Namen
 * erreichbar, die Anfrage scheint aber aus einem privaten Netz zu kommen. Den umgekehrten Fehler (zu
 * vielen Proxys vertraut, Adresse fälschbar) sieht die Anwendung nicht; dagegen hilft nur, den Port per
 * Firewall auf den Proxy zu begrenzen (docs/technik/installation.md).
 */
final class Absenderadresse
{
    /** Namen, die nur im eigenen Netz gelten: Dort ist eine private Absenderadresse richtig. */
    private const array INTERNE_ENDUNGEN = ['.local', '.lan', '.internal', '.intern', '.test', '.home.arpa', '.fritz.box', '.localhost'];

    /** Hinweistext, wenn die Adresse der Anfrage nicht die des Browsers sein kann; sonst null. */
    public static function hinweis(?string $ip, string $appUrl, bool $entwicklung = false): ?string
    {
        if ($entwicklung || $ip === null || ! self::oeffentlicherName($appUrl) || ! self::privat($ip)) {
            return null;
        }

        return "Fundus sieht für diese Anfrage die interne Adresse {$ip} statt der Adresse deines Browsers. "
            .'Vermutlich fehlt ein Reverse-Proxy in TRUSTED_PROXIES (.env). Solange das so ist, zählen die Drosseln alle '
            .'Besucher zusammen, und die Spalte „IP-Adresse“ sagt nichts aus (Anleitung: installation.md, „Proxy“).';
    }

    private static function oeffentlicherName(string $appUrl): bool
    {
        $host = strtolower((string) parse_url($appUrl, PHP_URL_HOST));
        if ($host === '' || $host === 'localhost' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false || ! str_contains($host, '.')) {
            return false;
        }

        return array_all(self::INTERNE_ENDUNGEN, fn (string $endung): bool => ! str_ends_with($host, $endung));
    }

    /** Private, lokale und reservierte Adressen (RFC 1918, Loopback, Link-Local, ULA) */
    private static function privat(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
