<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Protokoll\Erfassung;
use App\Vorstand\Gremien;
use App\Vorstand\Sitzungen;
use App\Vorstand\Vorstandsmail;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Sitzungen (Fachkonzept 12.2). */
final class Sitzungsliste extends Listenseite
{
    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $title = 'Sitzungen';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'sitzungen';

    public static function canAccess(): bool
    {
        return Vorstandsmail::darf();
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Sitzungen::class)->liste())->mapWithKeys(fn (\stdClass $s): array => [(string) $s->id => ['stand' => $s->abgesagt_grund !== null ? 'abgesagt' : ($s->abgeschlossen_am !== null ? 'abgeschlossen' : 'geplant')] + (array) $s]))
            ->recordUrl(fn (array $record): string => Sitzungsakte::getUrl(['sitzung' => $record['id']]))
            ->columns([
                TextColumn::make('beginn')->label('Termin')->formatStateUsing(fn (string $state): string => date('d.m.Y H:i', (int) strtotime($state))),
                TextColumn::make('gremium')->label('Gremium'),
                TextColumn::make('ort')->label('Ort'),
                TextColumn::make('punkte')->label('Punkte')->alignEnd(),
                TextColumn::make('beschluesse')->label('Beschlüsse')->alignEnd(),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => ['geplant' => 'info', 'abgeschlossen' => 'success'][$state] ?? 'gray')
                    // Wer angelegt und wer das Protokoll abgeschlossen hat (Abgleich „Daten ohne Anzeige“)
                    ->erlaeuterung(fn (array $record): string => implode("\n", array_filter([
                        Erfassung::vermerk('Angelegt', $record['angelegt_von'], $record['angelegt_am']),
                        $record['abgeschlossen_am'] === null ? null : Erfassung::vermerk('Protokoll abgeschlossen', $record['abgeschlossen_von'], $record['abgeschlossen_am']),
                    ]))),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Neue Sitzung')->icon('heroicon-o-plus')->recht(Recht::GremienPflegen)
                    ->schema([Grid::make(2)->schema([
                        Select::make('gremium')->label('Gremium')->required()->options(fn (): array => app(Gremien::class)->auswahl(now()->toDateString())),
                        DateTimePicker::make('beginn')->label('Beginn')->required()->seconds(false),
                        TextInput::make('ort')->label('Ort')->required()->maxLength(200),
                        Toggle::make('benachrichtigen')->label('Vorstand per E-Mail hinweisen'),
                    ])])
                    ->vorbelegen(['benachrichtigen' => true])->modalSubmitActionLabel('Anlegen')
                    ->action(function (array $data): void {
                        $id = null;
                        if ($this->regelnBeachten(function () use ($data, &$id): void {
                            $id = app(Sitzungen::class)->anlegen((int) $data['gremium'], (string) $data['beginn'], (string) $data['ort'], (bool) ($data['benachrichtigen'] ?? false));
                        })) {
                            $this->redirect(Sitzungsakte::getUrl(['sitzung' => $id]));
                        }
                    }),
            ])
            ->emptyStateHeading('Noch keine Sitzung'));
    }
}
