<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vereinsleben;

use App\Dokumente\Eingangsweg;
use App\Filament\Bereiche\Vereinsleben;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Tabelle\Spalte;
use App\Filament\Zwischenablage;
use App\Inventar\Bestandsbestaetigungen;
use App\Inventar\Inventarnummer;
use App\Models\Partner;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * Reiter „Bestandsbestätigung“ im Bereich Vereinsleben (Fachkonzept 10.15): je Leihnehmer die
 * Liste der überlassenen Gegenstände zum Drucken und der Rücklauf als Dokument. Nur sichtbar,
 * wenn der Verein die jährliche Bestandsbestätigung eingeschaltet hat (Vereinsparameter).
 */
final class Bestandsbestaetigungsliste extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = Vereinsleben::class;

    protected static ?string $navigationLabel = 'Bestandsbestätigung';

    protected static ?string $title = 'Bestandsbestätigung';

    protected static ?int $navigationSort = 22;

    protected static ?string $slug = 'inventar/bestandsbestaetigung';

    #[Url]
    public ?int $jahr = null;

    public static function canAccess(): bool
    {
        return Inventarliste::canAccess() && app(Bestandsbestaetigungen::class)->eingeschaltet(now()->toDateString());
    }

    public function getSubheading(): string
    {
        return 'Jahr '.$this->jahr().' · Leihnehmer mit überlassenen Gegenständen (Stand heute). Liste drucken, unterschreiben lassen, Rücklauf hier ablegen.';
    }

    public function table(Table $table): Table
    {
        $pflegen = Recht::InventarPflegen;
        $heute = now()->toDateString();

        return $this->mitSpaltenfiltern($table
            ->records(function () use ($heute): Collection {
                $leihnehmer = app(Bestandsbestaetigungen::class)->leihnehmer($heute, $this->jahr());
                $namen = Partner::zumStichtag($heute)->whereIn('partner.id', array_map(fn (\stdClass $l): int => (int) $l->partner_id, $leihnehmer))
                    ->pluck('anzeigename', 'id');

                return collect($leihnehmer)->mapWithKeys(fn (\stdClass $l): array => [(string) $l->partner_id => [
                    ...(array) $l, 'name' => $namen[$l->partner_id] ?? 'Partner '.$l->partner_id,
                ]]);
            })
            ->paginated(false)
            ->columns([
                Spalte::partner('name', 'Leihnehmer'),
                TextColumn::make('anzahl')->label('Gegenstände')->alignEnd(),
                Spalte::datum('bestaetigt_am', 'Bestätigt am')->placeholder('offen')
                    ->url(fn (array $record): ?string => $record['dokument_id'] !== null ? Querverweise::dokument((int) $record['dokument_id']) : null),
                TextColumn::make('fehlend')->label('Fehlend')->alignEnd()->placeholder('–')
                    ->formatStateUsing(fn (int|string $state, array $record): string => $record['bestaetigung_id'] === null ? '–' : (string) $state)
                    ->color(fn (int|string $state): ?string => (int) $state > 0 ? 'danger' : null),
                TextColumn::make('bemerkung')->label('Bemerkung')->placeholder('–')->limit(40),
            ])
            ->recordActions([
                Action::make('drucken')->label('Liste drucken')->icon('heroicon-o-printer')->link()
                    ->url(fn (array $record): string => Bestandsliste::getUrl(['partner' => $record['partner_id'], 'jahr' => $this->jahr()]))
                    ->openUrlInNewTab(),
                Action::make('ruecklauf')->label('Rücklauf erfassen …')->icon('heroicon-o-arrow-down-tray')->button()
                    ->visible(fn (array $record): bool => $record['bestaetigung_id'] === null)
                    ->recht($pflegen)
                    ->modalHeading(fn (array $record): string => 'Bestandsbestätigung '.$this->jahr().': '.$record['name'])
                    ->schema(fn (array $record): array => [
                        Zwischenablage::feld()->label('Unterschriebene Liste (Scan oder PDF)')->required(),
                        Grid::make(2)->schema([
                            DatePicker::make('bestaetigt_am')->label('Bestätigt am')->required()
                                ->erlaeuterung('Datum der Unterschrift. Bestätigt wird, was an diesem Tag überlassen war.'),
                            Select::make('eingangsweg')->label('Liegt vor als')->required()
                                ->options([Eingangsweg::Scan->value => 'Papier, gescannt', Eingangsweg::Upload->value => 'Datei (Upload)']),
                        ]),
                        CheckboxList::make('fehlend')->label('Nicht bestätigt (fehlt)')->columns(2)
                            ->options(self::gegenstaende((int) $record['partner_id'])),
                        Textarea::make('bemerkung')->label('Bemerkung')->rows(2)
                            ->erlaeuterung('Pflicht, wenn ein Gegenstand fehlt: was der Leihnehmer dazu sagt.'),
                    ])
                    ->vorbelegen(['bestaetigt_am' => now()->toDateString(), 'eingangsweg' => Eingangsweg::Scan->value, 'fehlend' => []])
                    ->modalSubmitActionLabel('Ablegen')
                    ->action(fn (array $data, array $record) => Zwischenablage::mitDatei($data, function (string $pfad, string $name) use ($data, $record): void {
                        $this->speichern(fn () => app(Bestandsbestaetigungen::class)->erfassen(
                            (int) $record['partner_id'], $this->jahr(), (string) $data['bestaetigt_am'], $pfad, $name,
                            Eingangsweg::from((string) $data['eingangsweg']), array_values(array_map('intval', $data['fehlend'] ?? [])), $data['bemerkung'] ?? null,
                        ), 'Bestandsbestätigung abgelegt');
                    })),
            ])
            ->headerActions([
                Action::make('jahr')->label(fn (): string => 'Jahr: '.$this->jahr())->icon('heroicon-o-calendar')->color('gray')
                    ->schema([Select::make('jahr')->label('Jahr')->required()
                        ->options(collect(range((int) date('Y') + 1, 2026))->mapWithKeys(fn (int $j): array => [$j => (string) $j])->all())])
                    ->vorbelegen(fn (): array => ['jahr' => $this->jahr()])
                    ->action(function (array $data): void {
                        $this->jahr = (int) $data['jahr'];
                        $this->flushCachedTableRecords();
                    }),
            ])
            ->emptyStateHeading('Niemandem ist etwas überlassen')
            ->emptyStateDescription('Überlassen wird im Reiter Inventar („Überlassen …“).'));
    }

    /** @return array<int, string> Gegenstände, die dem Partner heute überlassen sind */
    private static function gegenstaende(int $partnerId): array
    {
        $nummer = app(Inventarnummer::class);

        return collect(app(Bestandsbestaetigungen::class)->gegenstaende($partnerId, now()->toDateString()))
            ->mapWithKeys(fn (\stdClass $g): array => [(int) $g->id => $nummer->anzeigen((int) $g->inventarnummer).' '.$g->bezeichnung])
            ->all();
    }

    private function jahr(): int
    {
        return $this->jahr ?? (int) now()->format('Y');
    }
}
