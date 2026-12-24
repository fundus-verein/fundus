<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Freigaben\Nachkontrolle;
use App\Zugang\Recht;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Reiter „Nachkontrolle“ (Fachkonzept 4.2, I64, 10.14): alle Vorgänge, die eine Person allein ausgeführt hat,
 * weil der Verein die Zweitfreigabe dafür abgeschaltet hat, mit Eckdaten und wann wem sie gemeldet wurden.
 * Gehört zum Kassenprüfungspaket; nur lesen. Die Daten liefert App\Freigaben\Nachkontrolle.
 */
final class Nachkontrollliste extends Listenseite
{
    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Nachkontrolle';

    protected static ?string $title = 'Vorgänge ohne Zweitfreigabe';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'nachkontrolle';

    protected static array $rechte = [Recht::NachkontrolleSehen];

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(function (array $filters): Collection {
                $art = $filters['art']['value'] ?? null;

                return collect(app(Nachkontrolle::class)->alle())
                    ->filter(fn (\stdClass $z): bool => blank($art) || $z->art === $art)
                    ->mapWithKeys(fn (\stdClass $z): array => [$z->art.'-'.$z->vorgang_id => (array) $z]);
            })
            ->description('Diese Vorgänge hat eine Person allein ausgeführt, weil der Verein die Zweitfreigabe dafür abgeschaltet hat (Verwaltung › Einrichtung, Bereich „Freigaben“). Der Empfänger der Nachkontrolle bekommt je Vorgang eine E-Mail.')
            ->emptyStateHeading('Keine Vorgänge ohne Zweitfreigabe')
            ->filters([
                SelectFilter::make('art')->label('Vorgang')->options(Nachkontrolle::ARTEN),
            ])
            ->columns([
                Spalte::zeitpunkt('ausgeloest_am', 'Zeitpunkt'),
                TextColumn::make('art')->label('Vorgang')
                    ->formatStateUsing(fn (string $state): string => Nachkontrolle::ARTEN[$state] ?? $state),
                Spalte::text('eckdaten', 'Eckdaten'),
                TextColumn::make('ausgeloest_von_name')->label('Ausgeführt von')->placeholder('Mitglied im Portal'),
                Spalte::zeitpunkt('gemeldet_am', 'Gemeldet')->placeholder('noch nicht')
                    ->description(fn (array $record): ?string => $record['empfaenger'] ?? null),
            ]));
    }
}
