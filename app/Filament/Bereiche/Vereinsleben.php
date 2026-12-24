<?php

declare(strict_types=1);

namespace App\Filament\Bereiche;

use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/**
 * Hauptbereich „Vereinsleben“ (Mockup-Navigation). Seiten melden sich mit
 * `protected static ?string $cluster = Vereinsleben::class;` an und erscheinen als Reiter.
 * Ohne sichtbare Seite blendet Filament den Bereich aus.
 */
final class Vereinsleben extends Cluster
{
    protected static ?string $navigationLabel = 'Vereinsleben';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 7;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static ?string $slug = 'verein';
}
