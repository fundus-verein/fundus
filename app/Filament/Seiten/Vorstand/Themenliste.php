<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Listenseite;
use App\Protokoll\Erfassung;
use App\Vorstand\Themen;
use App\Vorstand\Vorstandsmail;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Themen des Vorstands (Fachkonzept 12.2). */
final class Themenliste extends Listenseite
{
    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $title = 'Themen';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'themen';

    public static function canAccess(): bool
    {
        return Vorstandsmail::darf();
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (array $filters): Collection => collect(app(Themen::class)->liste(($filters['stand']['value'] ?? 'offen') === 'geschlossen'))->mapWithKeys(fn (\stdClass $t): array => [(string) $t->id => (array) $t]))
            ->filters([SelectFilter::make('stand')->label('Stand')->default('offen')->options(['offen' => 'offen', 'geschlossen' => 'geschlossen'])])
            ->recordUrl(fn (array $record): string => Themenakte::getUrl(['thema' => $record['id']]))
            ->columns([
                TextColumn::make('titel')->label('Thema')->weight('medium')->wrap(),
                TextColumn::make('von')->label('Von'),
                TextColumn::make('beitraege')->label('Beiträge')->alignEnd(),
                TextColumn::make('zuletzt')->label('Zuletzt')->formatStateUsing(fn (string $state): string => date('d.m.Y H:i', (int) strtotime($state)))
                    // Geschlossene Themen: wer und wann, mit Ergebnis (Abgleich „Daten ohne Anzeige“)
                    ->erlaeuterung(fn (array $record): ?string => $record['geschlossen_am'] === null ? null
                        : Erfassung::vermerk('Geschlossen', $record['geschlossen_von'], $record['geschlossen_am'], $record['ergebnis'])),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Neues Thema')->icon('heroicon-o-plus')->disabled(fn (): bool => ! Vorstandsmail::darf())
                    ->schema([
                        TextInput::make('titel')->label('Thema')->required()->maxLength(200),
                        Textarea::make('beschreibung')->label('Worum geht es?')->rows(4)->maxLength(5000),
                        Select::make('benachrichtigen')->label('Per E-Mail hinweisen')->multiple()->options(fn (): array => Vorstandsmail::konten())->erlaeuterung('Die E-Mail enthält nur einen Link, keinen Inhalt.'),
                    ])
                    ->modalSubmitActionLabel('Anlegen')
                    ->action(function (array $data): void {
                        $id = null;
                        if ($this->regelnBeachten(function () use ($data, &$id): void {
                            $id = app(Themen::class)->anlegen((string) $data['titel'], $data['beschreibung'] ?? null, null, array_values(array_map(intval(...), $data['benachrichtigen'] ?? [])));
                        })) {
                            $this->redirect(Themenakte::getUrl(['thema' => $id]));
                        }
                    }),
            ])
            ->emptyStateHeading('Keine Themen'));
    }
}
