<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Portal\Portaladresse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fundus antwortet nur unter dem Hostnamen aus APP_URL (Sicherheitsprüfung 19.11.2026, H1) und, wenn eingerichtet,
 * unter dem eigenen Hostnamen des Mitgliederportals aus PORTAL_URL (App\Portal\Portaladresse).
 *
 * Ohne diese Grenze entstünden Links in E-Mails (Kennwort zurücksetzen, Anmeldelink, Bestätigungen)
 * aus dem Host der Anfrage. Wer eine Anfrage mit fremdem `Host` oder `X-Forwarded-Host` an Fundus
 * bringt, könnte einem Mitglied so eine echte Fundus-Mail mit einem Link auf seinen eigenen Server
 * schicken und den Einmal-Token abgreifen. Fundus verlässt sich dafür nicht auf den Vorderproxy.
 * Auch mit PORTAL_URL entstehen Links nur aus der Konfiguration: Portallinks aus PORTAL_URL (Domain der
 * Portalrouten), alle anderen aus APP_URL.
 *
 * Zusätzlich erlaubt: `localhost` und `127.0.0.1` für die Gesundheitsprüfung des Containers
 * (Dockerfile, ./fundus aktualisieren). Ein Link auf localhost hilft keinem Angreifer; die Links in E-Mails
 * entstehen außerhalb der Entwicklung ohnehin aus APP_URL (AppServiceProvider, URL::forceRootUrl).
 *
 * Unter der Portaladresse gibt es nur das Portal (mit dem Kurzweg /p für Briefe, und /up): Die Verwaltung bleibt so unter APP_URL, auch wenn der
 * Reverse-Proxy den Portalhost ganz an Fundus weiterreicht und die Verwaltung nach außen sperrt.
 *
 * In der Entwicklung (APP_ENV=local) gilt die Grenze nicht: Codespaces und Devcontainer haben
 * wechselnde Adressen.
 */
final class VertrauteHosts
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('local')) {
            Request::setTrustedHosts(self::muster());
            // Löst die Prüfung sofort aus: Ein fremder Host endet hier mit 400, nicht erst beim
            // ersten erzeugten Link
            $host = $request->getHost();

            if ($host === Portaladresse::host()) {
                // /p: Kurzweg von Briefen zur Seite „E-Mail statt Brief“ (routes/portal.php)
                abort_unless($request->is('/', 'up', 'portal', 'portal/*', 'p', 'p/*'), 404);
                // CSS und Symbole von der Portaladresse: Die Content-Security-Policy erlaubt nur die eigene Herkunft
                URL::useAssetOrigin(Portaladresse::url());
            }
        }

        return $next($request);
    }

    /** @return list<string> reguläre Ausdrücke im Format von Symfony (Request::setTrustedHosts) */
    public static function muster(): array
    {
        $muster = ['^localhost$', '^127\.0\.0\.1$'];
        $portal = Portaladresse::host();
        if ($portal !== null) {
            array_unshift($muster, '^'.preg_quote($portal, '/').'$');
        }
        $host = Portaladresse::verwaltungshost();
        if ($host !== '') {
            array_unshift($muster, '^'.preg_quote($host, '/').'$');
        }

        return $muster;
    }
}
