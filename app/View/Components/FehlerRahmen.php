<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Portal\Portaladresse;
use Illuminate\View\View;

/**
 * Rahmen der Fehlerseiten 403, 404 und 429 (22.12.2026): Logo, verständlicher Text und ein Weg zurück.
 *
 * Eigener Rahmen, weil eine unbekannte Adresse ohne Sitzung ankommt: Portal- und Formularrahmen brauchen eine. Die Seite
 * sagt nicht, wer angemeldet ist und welche Akte gemeint war.
 */
final class FehlerRahmen extends Vereinsrahmen
{
    /** @return 'portal'|'verwaltung'|'formulare' */
    public static function bereich(): string
    {
        return match (true) {
            Portaladresse::host() === request()->getHost(), request()->is('portal', 'portal/*', 'p', 'p/*') => 'portal',
            request()->is('verwaltung', 'verwaltung/*', 'livewire*') => 'verwaltung',
            default => 'formulare',
        };
    }

    public function render(): View
    {
        return view('components.fehler-rahmen', ['wo' => self::bereich()]);
    }
}
