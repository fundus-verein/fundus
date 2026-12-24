<?php

declare(strict_types=1);

namespace App\Filament\Bereiche;

use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/**
 * Hauptbereich „Vorstand & Anträge“ (Mockup-Navigation). Seiten melden sich mit
 * `protected static ?string $cluster = VorstandUndAntraege::class;` an und erscheinen als Reiter.
 * Ohne sichtbare Seite blendet Filament den Bereich aus.
 */
final class VorstandUndAntraege extends Cluster
{
    protected static ?string $navigationLabel = 'Vorstand & Anträge';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = 6;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static ?string $slug = 'vorstand';

    protected static ?string $clusterBreadcrumb = 'Vorstand & Anträge';
}
