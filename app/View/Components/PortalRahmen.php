<?php

declare(strict_types=1);

namespace App\View\Components;

use Illuminate\View\View;

/** Rahmen der Portalseiten mit dem Namen des Vereins (Vereinsparameter verein.name). */
final class PortalRahmen extends Vereinsrahmen
{
    public function render(): View
    {
        return view('components.portal-rahmen');
    }
}
