<?php

declare(strict_types=1);

namespace App\Filament\Bereiche;

use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/**
 * Hauptbereich „Berichte“ (Fachkonzept 16, 10.14; Backlog 15, 23.11.2026): Auswertungen zum Jahresende für
 * Vorstand, Mitgliederversammlung, Finanzamt und Kassenprüfung. Seiten melden sich mit
 * `protected static ?string $cluster = Berichte::class;` an und erscheinen als Reiter:
 *   1 Statistik, 2 Steuer, 3 Kassenprüfung, 4 Jahresbericht.
 * Ohne sichtbare Seite blendet Filament den Bereich aus.
 */
final class Berichte extends Cluster
{
    protected static ?string $navigationLabel = 'Berichte';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 8;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static ?string $slug = 'berichte';
}
