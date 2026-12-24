<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Concerns\ZeigtWiedervorlagen;
use App\Filament\Listenseite;
use App\Vorstand\Vorstandsmail;
use Filament\Tables\Table;
use Livewire\Attributes\Url;

/**
 * Aufgaben des Vorstands (Fachkonzept 12.2): seit 1.12.2026 die Wiedervorlagen mit „nur Vorstand“ (Aufgaben
 * und Wiedervorlagen zusammenlegen). Dieselbe Tabelle wie Start › Wiedervorlagen, nur auf Vorstandssachen gefiltert.
 */
final class Aufgabenliste extends Listenseite
{
    use ZeigtWiedervorlagen;

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $title = 'Aufgaben';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'aufgaben';

    #[Url]
    public ?string $bezug = null;

    #[Url]
    public ?int $bezugId = null;

    public static function canAccess(): bool
    {
        return Vorstandsmail::darf();
    }

    protected static function nurVorstand(): bool
    {
        return true;
    }

    /** Im Vorstand wie bisher alle offenen, nicht nur die eigenen */
    protected static function standardAuswahl(): string
    {
        return 'alle';
    }

    public function table(Table $table): Table
    {
        return $this->wiedervorlagenTabelle($table);
    }
}
