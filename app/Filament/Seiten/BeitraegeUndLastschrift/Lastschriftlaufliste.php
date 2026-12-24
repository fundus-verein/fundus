<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Filterbausteine;
use App\Filament\Tabelle\Spalte;
use App\Lastschrift\Lastschriftlaeufe;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * „Alle Läufe“ (Fachkonzept 8.3; 6.12.2026): je Lastschriftlauf eine Zeile mit Lastschriften, Summe und
 * Rücklastschriften, nach Jahr der Fälligkeit filterbar. Ziel der Zeile „Lastschrift“ in der Statistik; ein Klick
 * öffnet den Lauf auf der Seite „Lastschrift“. Kein eigener Reiter: Die Seite erreicht man über „Alle Läufe“ dort.
 */
final class Lastschriftlaufliste extends Listenseite
{
    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $title = 'Alle Lastschriftläufe';

    protected static ?string $slug = 'lastschriftlaeufe';

    protected static bool $shouldRegisterNavigation = false;

    protected static array $rechte = [Recht::LastschriftSehen];

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect(app(Lastschriftlaeufe::class)->uebersicht(
                is_numeric($filters['jahr']['value'] ?? null) ? (int) $filters['jahr']['value'] : null,
                array_values(array_map('strval', (array) ($filters['status']['values'] ?? []))),
            ))->mapWithKeys(fn (\stdClass $l): array => [(string) $l->id => (array) $l]))
            ->recordUrl(fn (array $record): string => Lastschriftseite::getUrl(['lauf' => $record['id']]))
            ->columns([
                Spalte::datum('faelligkeit', 'Einzug am')->sortable(),
                Spalte::status('status', 'Stand', Lastschriftlaeufe::STATUS),
                Spalte::kurz('lastschriften', 'Lastschriften')->alignEnd(),
                Spalte::geld('summe', 'Summe'),
                Spalte::kurz('rueck', 'Rücklastschriften')->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('jahr')->label('Fällig im Jahr')->options(fn (): array => Filterbausteine::jahre('lastschriftlauf', 'faelligkeit')),
                SelectFilter::make('status')->label('Stand')->multiple()->options(Lastschriftlaeufe::STATUS),
            ])
            ->headerActions([
                Action::make('zurueck')->label('Zur Lastschrift')->icon('heroicon-o-arrow-left')->color('gray')->url(Lastschriftseite::getUrl()),
            ])
            ->emptyStateHeading('Keine Lastschriftläufe'));
    }
}
