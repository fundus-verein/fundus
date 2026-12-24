<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\Mitglieder;
use App\Filament\Concerns\HatStichtag;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Gruppen\Gruppen;
use App\Models\Gruppe;
use App\Models\Gruppenzugehoerigkeit;
use App\Partner\Darstellung;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;

/**
 * Mitglieder einer Gruppe am Stichtag (Fachkonzept 5.4.1: „Wer war 2025 im Helferpool?“).
 * Aufnehmen, Rolle ändern und Austragen gelten ab einem Datum; Recht „Mitglied anlegen und
 * ändern“. Kein eigener Reiter; geöffnet aus Mitglieder › Gruppen.
 */
final class Gruppenmitglieder extends Listenseite
{
    use HatStichtag;

    protected static ?string $cluster = Mitglieder::class;

    protected static ?string $title = 'Gruppe';

    protected static ?string $slug = 'gruppen/mitglieder';

    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public ?int $gruppe = null;

    public static function canAccess(): bool
    {
        return Gruppenliste::canAccess();
    }

    public function getTitle(): string
    {
        return 'Gruppe: '.$this->gruppeAmTag()->bezeichnung;
    }

    public function getSubheading(): string
    {
        $g = $this->gruppeAmTag();
        $anzahl = $g->art === 'regelbasiert' ? count($this->berechnet()) : $g->mitglieder;

        return $anzahl.' Mitglieder am '.Darstellung::datum($this->tag())
            .($g->art === 'regelbasiert' ? ' · berechnet aus dem Filter „'.$g->filter.'“' : '')
            .($g->zweck !== null ? ' · '.$g->zweck : '');
    }

    public function table(Table $table): Table
    {
        $aendern = Recht::MitgliedAendern;
        $id = (int) $this->gruppe;

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => $this->regelbasiert()
                ? Gruppenzugehoerigkeit::berechnet($id, $this->berechnet(), $this->tag())
                : Gruppenzugehoerigkeit::zurGruppe($id, $this->tag()))
            ->defaultSort('sortiername')
            ->columns([
                Spalte::partner('name', 'Name')->searchable()->sortable(),
                TextColumn::make('ort')->label('Ort')->placeholder('–')->limit(24),
                TextColumn::make('rolle')->label('Rolle')->placeholder('–')->searchable(),
                Spalte::datum('ab', 'Dabei seit')->sortable()->visible(fn (): bool => ! $this->regelbasiert()),
                Spalte::bis('bis', 'Bis')->visible(fn (): bool => ! $this->regelbasiert()),
            ])
            ->recordActions([
                Action::make('rolle')->label('Rolle ändern ab …')->icon('heroicon-o-tag')->iconButton()->hidden(fn (): bool => $this->regelbasiert())
                    ->recht($aendern, sonst: 'Rolle ändern')
                    ->schema(fn (Gruppenzugehoerigkeit $record): array => [Grid::make(2)->schema([
                        Gueltigkeitsfelder::ab(),
                        TextInput::make('rolle')->label('Rolle')->maxLength(100)->placeholder('leer = keine'),
                        // Schon eingetragene spätere Rolle: fragen statt in eine Fehlermeldung laufen (8.12.2026)
                        Gueltigkeitsfelder::folge(fn (string $ab): array => app(Gruppen::class)->spaetereRollen($id, (int) $record->partner_id, $ab))->columnSpanFull(),
                        Gueltigkeitsfelder::anlass()->columnSpanFull(),
                    ])])
                    ->vorbelegen(fn (Gruppenzugehoerigkeit $record): array => ['ab' => now()->toDateString(), 'rolle' => $record->rolle])
                    ->action(fn (array $data, Gruppenzugehoerigkeit $record) => $this->speichern(fn () => app(Gruppen::class)->rolleAendern(
                        $id, $record->partner_id, (string) $data['ab'], $data['rolle'] ?? null, Gueltigkeitsfelder::folgeAus($data), $data['kommentar'] ?? null,
                    ))),
                Action::make('austragen')->label('Austragen …')->icon('heroicon-o-user-minus')->iconButton()->color('danger')->hidden(fn (): bool => $this->regelbasiert())
                    ->recht($aendern, sonst: 'Austragen')
                    ->modalDescription('Letzter Tag, an dem die Person noch zur Gruppe gehört. Die bisherige Zugehörigkeit bleibt sichtbar.')
                    ->schema([Gueltigkeitsfelder::letzterTag(), Gueltigkeitsfelder::anlass(beenden: true)])
                    ->vorbelegen(['ab' => now()->toDateString()])
                    ->modalSubmitActionLabel('Austragen')
                    ->action(fn (array $data, Gruppenzugehoerigkeit $record) => $this->speichern(
                        fn () => app(Gruppen::class)->austragen($id, $record->partner_id, (string) $data['ab'], $data['kommentar'] ?? null), 'Ausgetragen',
                    )),
            ])
            ->toolbarActions([
                BulkAction::make('mehrereAustragen')->label('Austragen …')->icon('heroicon-o-user-minus')->color('danger')->hidden(fn (): bool => $this->regelbasiert())
                    ->recht($aendern)
                    ->schema([Gueltigkeitsfelder::letzterTag(), Gueltigkeitsfelder::anlass(beenden: true)])
                    ->vorbelegen(['ab' => now()->toDateString()])
                    ->action(function (array $data, Collection $records) use ($id): void {
                        $this->speichern(function () use ($data, $records, $id): void {
                            foreach ($records as $record) {
                                if ($record instanceof Gruppenzugehoerigkeit) {
                                    app(Gruppen::class)->austragen($id, $record->partner_id, (string) $data['ab'], $data['kommentar'] ?? null);
                                }
                            }
                        }, 'Ausgetragen');
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->headerActions([
                Action::make('zurueck')->label('Alle Gruppen')->icon('heroicon-o-arrow-left')->color('gray')
                    ->url(fn (): string => Gruppenliste::getUrl(['stichtag' => $this->stichtag])),
                $this->stichtagAktion('Leer = heute. „Wer war am … dabei?“'),
                Action::make('aufnehmen')->label('Aufnehmen')->icon('heroicon-o-user-plus')->hidden(fn (): bool => $this->regelbasiert())
                    ->recht($aendern)
                    ->schema([
                        Auswahlfeld::partner('partner', 'Wer')->multiple()->required(),
                        Grid::make(3)->schema([
                            Gueltigkeitsfelder::ab('Dabei ab'),
                            Gueltigkeitsfelder::letzterTag('Bis einschließlich (optional)', 'bis')->required(false)->afterOrEqual('ab'),
                            TextInput::make('rolle')->label('Rolle (optional)')->maxLength(100),
                        ]),
                    ])
                    ->vorbelegen(['ab' => now()->toDateString()])
                    ->modalSubmitActionLabel('Aufnehmen')
                    ->action(function (array $data) use ($id): void {
                        $neu = null;
                        if ($this->regelnBeachten(function () use ($data, $id, &$neu): void {
                            $neu = app(Gruppen::class)->aufnehmen(
                                $id, array_values(array_map(fn (mixed $p): int => (int) $p, (array) $data['partner'])), (string) $data['ab'], $data['rolle'] ?? null, $data['bis'] ?? null,
                            );
                        }) && $neu !== null) {
                            Notification::make()->success()->title($neu === 1 ? '1 aufgenommen' : $neu.' aufgenommen')
                                ->body($neu < count((array) $data['partner']) ? 'Wer am Tag schon dabei war, ist übersprungen.' : null)->send();
                            $this->resetTable();
                        }
                    }),
            ])
            ->emptyStateHeading('Niemand in der Gruppe')
            ->emptyStateDescription('Am Stichtag gehört niemand dazu. Ein früherer Stichtag zeigt, wer damals dabei war.'));
    }

    private function gruppeAmTag(): Gruppe
    {
        $g = $this->gruppe === null ? null : Gruppe::zumStichtag($this->tag())->find($this->gruppe);
        abort_if($g === null, 404);

        return $g;
    }

    private function regelbasiert(): bool
    {
        return $this->gruppeAmTag()->art === 'regelbasiert';
    }

    /** @return list<int> Partner der regelbasierten Gruppe am Stichtag */
    private function berechnet(): array
    {
        return array_map(fn (\stdClass $m): int => (int) $m->partner_id, app(Gruppen::class)->mitgliederAm((int) $this->gruppe, $this->tag()));
    }
}
