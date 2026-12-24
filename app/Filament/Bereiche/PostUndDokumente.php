<?php

declare(strict_types=1);

namespace App\Filament\Bereiche;

use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/**
 * Hauptbereich „Post & Dokumente“ (Mockup-Navigation). Seiten melden sich mit
 * `protected static ?string $cluster = PostUndDokumente::class;` an und erscheinen als Reiter.
 * Ohne sichtbare Seite blendet Filament den Bereich aus.
 */
final class PostUndDokumente extends Cluster
{
    protected static ?string $navigationLabel = 'Post & Dokumente';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static ?int $navigationSort = 2;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static ?string $slug = 'post';
}
