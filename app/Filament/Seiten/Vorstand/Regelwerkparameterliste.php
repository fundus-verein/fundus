<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Sammelaktion;
use App\Regelwerke\Regelwerke;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Arbeitsliste „Parameter prüfen“ nach einer neuen Regelwerksfassung (Fachkonzept 12.5, I31). */
final class Regelwerkparameterliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Parameter prüfen';

    protected static ?string $slug = 'regelwerke/parameter';

    public static function canAccess(): bool
    {
        return Regelwerkliste::canAccess();
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Regelwerke::class)->parameterZuPruefen(now()->toDateString()))->mapWithKeys(fn (\stdClass $p): array => [$p->parameter_schluessel.'|'.$p->neu_id => (array) $p]))
            ->columns([
                TextColumn::make('bezeichnung')->label('Vereinsparameter')->wrap(),
                TextColumn::make('regelwerk')->label('Regelwerk'),
                TextColumn::make('fundstelle')->label('Bisherige Fundstelle')->description(fn (array $record): string => 'Fassung '.$record['alt']),
                TextColumn::make('neu')->label('Gilt jetzt')->formatStateUsing(fn (int $state): string => 'Fassung '.$state),
            ])
            ->recordActions([
                Action::make('geprueft')->label('Geprüft …')->modalSubmitActionLabel('Als geprüft vermerken')->icon('heroicon-o-check')->link()->recht(Recht::GremienPflegen)
                    ->modalDescription('Stimmt der Wert noch, oder hast du ihn unter Verwaltung › Einrichtung geändert? Dann hier die neue Fundstelle festhalten.')
                    ->schema([TextInput::make('fundstelle')->label('Fundstelle')->required()->maxLength(100)])
                    ->vorbelegen(fn (array $record): array => ['fundstelle' => $record['fundstelle']])
                    ->action(function (array $data, array $record): void {
                        $this->speichern(fn () => app(Regelwerke::class)->parameterPruefen((int) $record['neu_id'], (string) $record['parameter_schluessel'], (string) $data['fundstelle']), 'Geprüft');
                    }),
            ])
            // Nach einer neuen Fassung bleibt meist das meiste gleich: alle Unveränderten auf einmal (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleGeprueft', 'Unverändert geprüft', ['Parameter', 'Parameter'], 'geprüft',
                    fn (array $z) => app(Regelwerke::class)->parameterPruefen((int) $z['neu_id'], (string) $z['parameter_schluessel'], (string) $z['fundstelle']),
                    fn (array $z): string => (string) $z['bezeichnung'])->modalSubmitActionLabel('Als geprüft vermerken')
                    ->icon('heroicon-o-check')->recht(Recht::GremienPflegen)->requiresConfirmation()
                    ->modalDescription('Für alle markierten Parameter gelten Wert und Fundstelle unverändert weiter. Hat sich eine Fundstelle geändert, diesen Parameter einzeln prüfen.'),
            ])
            ->emptyStateHeading('Nichts zu prüfen'));
    }
}
