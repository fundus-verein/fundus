<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Gruppen in der Reiterleiste eines Bereichs (Backlog „Navigation aufräumen“, 24.11.2026).
 *
 * Seiten, die nur Stammeinstellungen pflegen (Mitgliedsarten, Geldkonten, Vorlagen …), melden sich mit
 * `protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;` an. Sie stehen nicht
 * als Reiter da, sondern im Zahnrad-Menü ganz rechts in der Reiterleiste (App\Filament\Einstellungsknopf, eigene
 * Ansicht der Reiterleiste in resources/views/vendor/filament-panels/components/page/sub-navigation/tabs.blade.php,
 * 26.11.2026). Andere Gruppen (Datenschutz, Zugang) zeigt Filament als Reiter mit Aufklappmenü hinter den
 * Arbeitsreitern. So stehen links nur die Arbeitsreiter in Ablaufreihenfolge, und die Reiterleiste bleibt einzeilig.
 */
enum Reitergruppe: string implements HasIcon, HasLabel
{
    /** Löschlisten, Betroffenenanfragen und Datenschutzvorfälle in Verwaltung (25.11.2026) */
    case Datenschutz = 'datenschutz';

    /** Benutzer, Rollen und Rechte in Verwaltung (26.11.2026) */
    case Zugang = 'zugang';

    case Einstellungen = 'einstellungen';

    public function getLabel(): string
    {
        return match ($this) {
            self::Datenschutz => 'Datenschutz',
            self::Zugang => 'Zugang',
            self::Einstellungen => 'Einstellungen',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Datenschutz => Heroicon::OutlinedShieldCheck,
            self::Zugang => Heroicon::OutlinedUsers,
            self::Einstellungen => Heroicon::OutlinedCog6Tooth,
        };
    }
}
