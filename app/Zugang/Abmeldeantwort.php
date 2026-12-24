<?php

declare(strict_types=1);

namespace App\Zugang;

use Filament\Auth\Http\Responses\LogoutResponse;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * Abmelden aus der Verwaltung: wie bei Filament zurück zur Anmeldung, dazu „Clear-Site-Data: "cache"“ (E-54, TOMs).
 *
 * Der Browser verwirft damit seinen Zwischenspeicher für Fundus, etwa Seiten im Zurück-Speicher oder eine heruntergeladene
 * Datei, die er sich gemerkt hat. Der Service Worker der installierten App speichert ohnehin keine Seiten
 * (resources/js/service-worker.js). Bewusst nicht "storage": Das löschte auch den Schalter „Tasten ohne Strg“ und
 * den hellen oder dunklen Modus, die nichts Personenbezogenes enthalten.
 */
final class Abmeldeantwort extends LogoutResponse
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        $antwort = parent::toResponse($request);
        if ($antwort instanceof RedirectResponse) {
            $antwort->headers->set('Clear-Site-Data', '"cache"');
        }

        return $antwort;
    }
}
