<?php

declare(strict_types=1);

namespace App\Filament\Bereiche;

use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/**
 * Hauptbereich „Mitglieder“ (Mockup-Navigation). Seiten melden sich mit
 * `protected static ?string $cluster = Mitglieder::class;` an und erscheinen als Reiter.
 * Ohne sichtbare Seite blendet Filament den Bereich aus.
 *
 * Reihenfolge der Reiter nach Arbeitsablauf (18.11.2026), über navigationSort der Seiten:
 *   0–2  Bestand:       Mitglieder, Partner, Gruppen
 *   3–4  Prüflisten:    Nach Austritt, Adressabgleich
 *   9–10 Einstellungen: Mitgliedsarten, Merkmale
 * Die Einstellungen stehen im Menü-Reiter „Einstellungen“ rechts (App\Filament\Reitergruppe).
 * Beiträge, Beitragslauf, Mahnungen und Beitragssätze liegen im Bereich „Beiträge & Lastschrift“.
 * Neue Seiten bitte in die passende Gruppe einsortieren statt hinten anzuhängen.
 */
final class Mitglieder extends Cluster
{
    protected static ?string $navigationLabel = 'Mitglieder';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 3;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static ?string $slug = 'mitglieder';
}
