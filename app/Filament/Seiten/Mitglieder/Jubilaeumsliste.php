<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Bereiche\Mitglieder;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Sammelnachricht;
use App\Filament\Tabelle\Spalte;
use App\Filament\Wiedervorlagedialog;
use App\Mitglieder\Anlaesse;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Vorstandsmail;
use App\Wiedervorlagen\Bezug;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/** Jubiläen und Geburtstage für den Vorstand (Fachkonzept 6.4); Geburtstage nur mit Einwilligung. */
final class Jubilaeumsliste extends Listenseite
{
    protected static ?string $cluster = Mitglieder::class;

    protected static ?string $title = 'Jubiläen und Geburtstage';

    protected static ?string $navigationLabel = 'Jubiläen';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'jubilaeen';

    #[Url]
    public ?int $jahr = null;

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::MitgliederSehen->value) && Vorstandsmail::darf();
    }

    public function getSubheading(): string
    {
        return 'Jahr '.$this->jahr().'. Geburtstage stehen hier nur mit der Einwilligung „Geburtstag in der Liste für den Vorstand“.';
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Anlaesse::class)->anlaesse($this->jahr(), self::jahre()))->values()->mapWithKeys(fn (array $a, int $i): array => [(string) $i => $a]))
            ->columns([
                TextColumn::make('tag')->label('Tag')->formatStateUsing(fn (string $state): string => substr($state, 3).'.'.substr($state, 0, 2).'.'),
                Spalte::partner('name', 'Person'),
                TextColumn::make('anlass')->label('Anlass'),
            ])
            ->headerActions([
                Action::make('jahr')->label(fn (): string => 'Jahr: '.$this->jahr())->icon('heroicon-o-calendar')->color('gray')
                    ->schema([TextInput::make('jahr')->label('Jahr')->integer()->required()->minValue(1950)->maxValue(2100)])->vorbelegen(fn (): array => ['jahr' => $this->jahr()])
                    ->action(function (array $data): void {
                        $this->jahr = (int) $data['jahr'];
                        $this->flushCachedTableRecords();
                    }),
            ])
            // Glückwünsche an mehrere auf einmal, als persönliche Nachricht über den Ausgang (8.12.2026)
            ->toolbarActions([
                Sammelnachricht::aktion(fn (Collection $zeilen): array => $zeilen->mapWithKeys(fn (array $z): array => [(int) $z['partner_id'] => (string) $z['name']])->all(),
                    label: 'Glückwunsch schreiben …'),
                Wiedervorlagedialog::sammelaktion(Bezug::Partner, fn (array $z): int => (int) $z['partner_id']),
            ])
            ->emptyStateHeading('In diesem Jahr niemand'));
    }

    private function jahr(): int
    {
        return $this->jahr ?? (int) now()->format('Y');
    }

    /** @return list<int> */
    private static function jahre(): array
    {
        return array_values(array_filter(array_map(intval(...), explode(',', (string) app(Vereinsparameter::class)->wert('mitgliedschaft.jubilaeen_jahre', now()->toDateString())))));
    }
}
