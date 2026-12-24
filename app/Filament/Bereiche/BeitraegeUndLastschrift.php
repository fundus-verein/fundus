<?php

declare(strict_types=1);

namespace App\Filament\Bereiche;

use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

/**
 * Hauptbereich „Beiträge & Lastschrift“: der Jahreszyklus der Kasse an einem Ort
 * (Navigationskonzept, 18.11.2026): Beitrag vereinbaren, Beitragslauf, Einzug, Zahlung
 * zuordnen, mahnen. Vorher verteilt auf Mitglieder und Finanzen.
 *
 * Reihenfolge der Reiter nach Arbeitsablauf, über navigationSort der Seiten:
 *   0–1  Grundlage:  Vereinbarungen & Mandate, Beitragslauf
 *   2–3  Einzug:     Lastschrift, Zahlungseingänge
 *   4–5  Nachlauf:   Mahnungen, Beitrag geändert
 *   9    Einstellungen: Beitragssätze
 * Die Einstellungen stehen im Menü-Reiter „Einstellungen“ rechts (App\Filament\Reitergruppe).
 */
final class BeitraegeUndLastschrift extends Cluster
{
    protected static ?string $navigationLabel = 'Beiträge & Lastschrift';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 4;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected static ?string $slug = 'beitraege-lastschrift';
}
