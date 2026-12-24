<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Reiterzaehler;

/** Zahl der offenen Arbeitslisten-Punkte am Reiter, mit den Listen im Hinweis (Fachkonzept 19.2) */
trait ZeigtZaehler
{
    public static function getNavigationBadge(): ?string
    {
        $anzahl = Reiterzaehler::anzahl(static::getUrl());

        return $anzahl > 0 ? (string) $anzahl : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        $listen = Reiterzaehler::listen(static::getUrl());

        return $listen === [] ? null : implode(', ', array_map(fn (array $l): string => $l['titel'].': '.$l['anzahl'], $listen));
    }
}
