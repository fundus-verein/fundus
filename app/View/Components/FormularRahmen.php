<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\View\View;

/**
 * Rahmen der öffentlichen Formulare (Fachkonzept 15.4): Name des Vereins oben, Impressum und
 * Datenschutzhinweise unten auf jeder Seite. Keine Fremdressourcen, keine Cookies über das Nötige hinaus.
 */
final class FormularRahmen extends Vereinsrahmen
{
    public function render(): View
    {
        return view('components.formular-rahmen');
    }
}
