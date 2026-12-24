<?php

declare(strict_types=1);

namespace App\Portal;

/**
 * Eigene Adresse des Mitgliederportals (PORTAL_URL, z. B. https://portal.example.org), getrennt von der Verwaltung
 * unter APP_URL. Ohne PORTAL_URL liegt das Portal wie bisher unter APP_URL/portal.
 *
 * Die Portalrouten bekommen den Host als Domain (routes/portal.php). Laravel baut Links auf eine Route mit Domain aus
 * dieser Domain statt aus APP_URL; so entstehen Portallinks, auch in E-Mails aus Hintergrundjobs, immer mit der
 * Portaladresse und nie aus dem Host der Anfrage (Sicherheitsprüfung 19.11.2026, H1). Das Schema kommt dabei wie
 * bei allen Links aus APP_URL (URL::forceScheme), darum haben beide Adressen dasselbe Schema.
 *
 * In der Entwicklung (APP_ENV=local) gilt die eigene Adresse nicht, so wie dort auch APP_URL nicht erzwungen wird:
 * Codespaces und Devcontainer haben wechselnde Adressen.
 */
final class Portaladresse
{
    /** Hostname des Portals in Kleinbuchstaben; null, wenn das Portal unter APP_URL liegt */
    public static function host(): ?string
    {
        if (app()->environment('local')) {
            return null;
        }
        $host = parse_url(trim((string) config('app.portal_url')), PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }
        $host = strtolower($host);

        // Derselbe Host wie die Verwaltung: nichts zu trennen (und keine Umleitung im Kreis)
        return $host === self::verwaltungshost() ? null : $host;
    }

    /** Schema und Host, z. B. https://portal.example.org; null, wenn das Portal unter APP_URL liegt */
    public static function url(): ?string
    {
        $host = self::host();
        if ($host === null) {
            return null;
        }
        $schema = parse_url((string) config('app.url'), PHP_URL_SCHEME);

        return (is_string($schema) && $schema !== '' ? strtolower($schema) : 'https').'://'.$host;
    }

    /** Hostname aus APP_URL in Kleinbuchstaben, leer ohne APP_URL */
    public static function verwaltungshost(): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) ? strtolower($host) : '';
    }
}
