<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Support\Anzeige;
use App\Vorstand\Besetzungen;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Reiter „Nach der Wahl“: die Checkliste nach einer Vorstandswahl (Fachkonzept 12.1) als
 * Arbeitsliste. Registeranmeldung, Bankvollmachten, Zugänge, Unterlagen; bei Bedarf eigene Punkte.
 * Ein Punkt wird abgehakt oder als „entfällt“ markiert, nie gelöscht (Änderungsprotokoll).
 */
final class Checkliste extends Listenseite
{
    use ZeigtZaehler;

    public const STATUS = ['offen' => 'offen', 'erledigt' => 'erledigt', 'entfaellt' => 'entfällt'];

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $navigationLabel = 'Nach der Wahl';

    protected static ?string $title = 'Checkliste nach der Wahl';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'nach-der-wahl';

    protected static array $rechte = [Recht::BeschluesseSehen, Recht::GremienPflegen];

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(function (array $filters): Collection {
                $status = $filters['status']['value'] ?? null;

                return collect(app(Besetzungen::class)->aufgaben())
                    ->filter(fn (\stdClass $a): bool => blank($status) || $a->status === $status)
                    ->mapWithKeys(fn (\stdClass $a): array => [(string) $a->id => (array) $a]);
            })
            ->filters([
                SelectFilter::make('status')->label('Stand')->options(self::STATUS)->default('offen'),
            ])
            ->columns([
                TextColumn::make('titel')->label('Aufgabe')->wrap()
                    ->description(fn (array $record): ?string => $record['vermerk']),
                Spalte::partner('name', 'Für')
                    ->description(fn (array $record): string => $record['amt'].' ab '.Anzeige::datum($record['beginn'])),
                Spalte::datum('faellig_am', 'Fällig')
                    ->color(fn (array $record): ?string => $record['status'] === 'offen' && $record['faellig_am'] !== null
                        && $record['faellig_am'] < now()->toDateString() ? 'danger' : null),
                Spalte::status('status', 'Stand')
                    ->formatStateUsing(fn (string $state, array $record): string => self::STATUS[$state]
                        .($record['erledigt_am'] !== null ? ' '.Anzeige::datum($record['erledigt_am']) : ''))
                    ->color(fn (string $state): string => $state === 'offen' ? 'warning' : 'success'),
            ])
            ->recordActions([
                $this->abhaken('erledigt', 'Erledigt', 'heroicon-o-check'),
                $this->abhaken('entfaellt', 'Entfällt', 'heroicon-o-minus-circle'),
            ])
            ->headerActions([
                Action::make('hinzufuegen')->label('Punkt hinzufügen')->icon('heroicon-o-plus')
                    ->recht(Recht::GremienPflegen)
                    ->schema([
                        Select::make('besetzung_id')->label('Für')->required()
                            ->options(fn (): array => collect(app(Besetzungen::class)->am(now()->toDateString()))
                                ->mapWithKeys(fn (\stdClass $b): array => [$b->id => "{$b->name} ({$b->amt})"])->all()),
                        TextInput::make('titel')->label('Aufgabe')->required()->maxLength(200),
                        DatePicker::make('faellig_am')->label('Fällig am'),
                    ])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Besetzungen::class)->aufgabeHinzufuegen(
                        (int) $data['besetzung_id'], (string) $data['titel'], $data['faellig_am'] ?? null,
                    ))),
            ])
            ->emptyStateHeading('Nichts offen')
            ->emptyStateDescription('Nach einer Wahl in den Vorstand legt Fundus hier die Punkte an, die danach zu erledigen sind.'));
    }

    private function abhaken(string $status, string $label, string $icon): Action
    {
        return Action::make($status)->label($label)->modalSubmitActionLabel($status === 'erledigt' ? 'Als erledigt vermerken' : 'Als entfallen vermerken')->icon($icon)->link()
            ->visible(fn (array $record): bool => $record['status'] === 'offen')
            ->recht(Recht::GremienPflegen)
            ->schema([
                DatePicker::make('am')->label('Am')->required(),
                TextInput::make('vermerk')->label('Vermerk (optional)')->maxLength(200),
            ])
            ->vorbelegen(['am' => now()->toDateString()])
            ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Besetzungen::class)->aufgabeErledigen(
                (int) $record['id'], $status, $data['am'], $data['vermerk'] ?? null,
            )));
    }
}
