<?php

declare(strict_types=1);

namespace App\Filament\Bereiche;

use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/**
 * Hauptbereich „Kassenbuch“ (früher „Finanzen“; Navigationskonzept, 18.11.2026): Zahlungen kommen
 * hier an und werden gebucht. Seiten melden sich mit
 * `protected static ?string $cluster = Kassenbuch::class;` an und erscheinen als Reiter.
 * Ohne sichtbare Seite blendet Filament den Bereich aus.
 *
 * Reihenfolge der Reiter über navigationSort der Seiten:
 *   1–3  Alltag:         Kontoumsätze, Kassenbuch, Belege
 *   4–7  Kontrolle:      Kontoabgleich, Projekte, Abschluss (Geschäftsjahre), Nachkontrolle
 *   9–12 Einstellungen:  Geldkonten, Kategorien, Aufteilungsschlüssel, Belegarten
 * Die Einstellungen stehen im Menü-Reiter „Einstellungen“ rechts (App\Filament\Reitergruppe).
 */
final class Kassenbuch extends Cluster
{
    protected static ?string $navigationLabel = 'Kassenbuch';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?int $navigationSort = 5;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static ?string $slug = 'kassenbuch';
}
