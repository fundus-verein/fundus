<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Start;

use App\Filament\Concerns\ZeigtWiedervorlagen;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Seiten\Start;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Livewire\Attributes\Url;

/**
 * Start › Wiedervorlagen (Fachkonzept 6.4; 1.12.2026: die volle Liste steht unter Start, weil Wiedervorlagen an
 * allen Bereichen hängen). Neben „Übersicht“ als zweiter Unterreiter der Startseite; ohne eigenen Eintrag in der
 * Seitenleiste, dort bleibt „Start“ markiert.
 */
final class Wiedervorlagenliste extends Listenseite
{
    use ZeigtWiedervorlagen;
    use ZeigtZaehler;

    protected static ?string $title = 'Wiedervorlagen';

    protected static ?string $slug = 'start/wiedervorlagen';

    protected static bool $shouldRegisterNavigation = false;

    /** Bezug aus der Adresse (Dialog einer Akte, „in der Liste“) */
    #[Url]
    public ?string $bezug = null;

    #[Url]
    public ?int $bezugId = null;

    public static function canAccess(): bool
    {
        return Start::canAccess();
    }

    /** @return null alle, auch Vorstandssachen (für Personen mit Vorstandsrechten) */
    protected static function nurVorstand(): null
    {
        return null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn (): string => Start::unterreiter(self::class)),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $this->wiedervorlagenTabelle($table);
    }
}
