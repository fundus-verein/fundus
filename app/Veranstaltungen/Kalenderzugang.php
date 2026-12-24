<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

use App\Filament\Seiten\Vereinsleben\Kalender;

/** Wer den Kalender der Verwaltung sehen darf (dieselbe Regel wie die Seite) */
final class Kalenderzugang
{
    public static function darf(): bool
    {
        return Kalender::canAccess();
    }
}
