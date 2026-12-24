<?php

declare(strict_types=1);

namespace App\Filament\Bereiche;

use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/** Hauptbereich „Spenden“ (Fachkonzept 19.2, Kapitel 9): Spenden, Dauerspenden, Bestätigungen, Bescheide. */
final class Spenden extends Cluster
{
    protected static ?string $navigationLabel = 'Spenden';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static ?int $navigationSort = 5;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static ?string $slug = 'spenden';
}
