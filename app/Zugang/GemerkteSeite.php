<?php

declare(strict_types=1);

namespace App\Zugang;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Die Seite, die jemand vor der Anmeldung aufrufen wollte („intended URL“), nur behalten, wenn das angemeldete Konto
 * sie auch sehen darf (21.11.2026).
 *
 * Filament schickt nach der Anmeldung und nach dem Einrichten des zweiten Faktors dorthin zurück. War das ein altes
 * Lesezeichen oder ein fremder Link auf eine Seite ohne Recht (etwa Post › Vorlagen für den Administrator, E-40),
 * landete man auf einem 403. Jetzt geht es dann auf die Startseite. Die Rechte prüft weiter jede Seite selbst; das hier
 * ist nur die Wahl des Ziels.
 */
final class GemerkteSeite
{
    public static function bereinigen(): void
    {
        $url = Session::get('url.intended');
        if (! is_string($url) || self::erlaubt($url)) {
            return;
        }
        Session::forget('url.intended');
    }

    /** Darf das angemeldete Konto die Seite hinter der Adresse öffnen? Unbekannte Adressen: nein. */
    public static function erlaubt(string $url): bool
    {
        try {
            $route = Route::getRoutes()->match(Request::create($url));
        } catch (HttpException) {
            return false;
        }
        $klasse = $route->getAction('controller');
        // Nur Filament-Seiten kennen canAccess(); andere Ziele (z. B. ein Download) prüfen ihre Rechte selbst
        if (! is_string($klasse) || ! class_exists($klasse) || ! method_exists($klasse, 'canAccess')) {
            return true;
        }

        return (bool) $klasse::canAccess();
    }
}
