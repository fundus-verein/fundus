<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Spenden;

use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\Spenden;
use App\Filament\Betragsfeld;
use App\Filament\Concerns\HatStichtag;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Seiten\Mitglieder\PartnerAnlegen;
use App\Filament\Tabelle\Spalte;
use App\Projekte\Projekte;
use App\Spenden\Dauerspenden;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Reiter „Dauerspenden“ (Fachkonzept 9.1): per Dauerauftrag, ohne Mahnung. */
final class Dauerspendenliste extends Listenseite
{
    use HatStichtag;
    use ZeigtZaehler;

    protected static ?string $cluster = Spenden::class;

    protected static ?string $navigationLabel = 'Dauerspenden';

    protected static ?string $title = 'Dauerspenden';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'dauerspenden';

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen];

    protected function getHeaderActions(): array
    {
        return [Action::make('anlegen')->label('Dauerspende anlegen')->icon('heroicon-o-plus')->recht(Recht::KassenbuchBuchen)
            ->schema([
                PartnerAnlegen::an(Auswahlfeld::partner('partner', 'Spender')->required(), Recht::KassenbuchBuchen),
                Gueltigkeitsfelder::ab('Ab')->default(now()->toDateString()),
                Betragsfeld::make('betrag', 'Betrag je Rate')->required(),
                Select::make('rhythmus')->label('Rhythmus')->required()->options(Dauerspenden::RHYTHMEN)->default('monatlich'),
                Select::make('projekt')->label('Zweckbindung (Projekt)')->searchable()->options(fn (): array => app(Projekte::class)->auswahl()),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => app(Dauerspenden::class)->vereinbaren((int) $data['partner'], (string) $data['ab'], (string) $data['betrag'], (string) $data['rhythmus'], filled($data['projekt'] ?? null) ? (int) $data['projekt'] : null)))];
    }

    public function table(Table $table): Table
    {
        // Stichtag (Link „Dauerspenden am Jahresende“ aus der Statistik, 6.12.2026), leer = heute
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Dauerspenden::class)->liste($this->tag()))->mapWithKeys(fn (\stdClass $v): array => [(string) $v->id => ['stand' => $v->ausgeblieben ? 'Rate ausgeblieben' : $v->status] + (array) $v]))
            ->columns([
                Spalte::partner('name', 'Spender'),
                Spalte::geld('betrag', 'Rate'),
                TextColumn::make('rhythmus')->label('Rhythmus')->formatStateUsing(fn (string $state): string => Dauerspenden::RHYTHMEN[$state]),
                Spalte::datum('ab', 'Gilt ab'),
                Spalte::datum('letzte', 'Letzte Rate'),
                Spalte::status('stand', 'Stand')->color(fn (string $state): string => match ($state) {
                    'aktiv' => 'success', 'pausiert' => 'gray', default => 'warning',
                }),
            ])
            ->recordActions([
                $this->aendernAbAktion(app(Dauerspenden::class), [
                    Gueltigkeitsfelder::ab(),
                    Betragsfeld::make('betrag', 'Betrag je Rate')->required(),
                    Select::make('rhythmus')->label('Rhythmus')->required()->options(Dauerspenden::RHYTHMEN),
                    Select::make('status')->label('Stand')->required()->options(['aktiv' => 'aktiv', 'pausiert' => 'pausiert']),
                ],
                    fn (array $record, string $ab, array $data, ?Folgezustaende $folge, ?string $kommentar) => app(Dauerspenden::class)->fortschreiben((int) $record['id'], $ab,
                        ['betrag' => $data['betrag'], 'rhythmus' => $data['rhythmus'], 'status' => $data['status']], $folge, $kommentar),
                    werte: fn (array $record): array => ['betrag' => $record['betrag'], 'rhythmus' => $record['rhythmus'], 'status' => $record['status']],
                    folgeText: fn (\stdClass $z): string => Anzeige::euro($z->betrag).' '.(Dauerspenden::RHYTHMEN[$z->rhythmus] ?? $z->rhythmus))
                    ->recht(Recht::KassenbuchBuchen),
                $this->beendenAktion(fn (array $record, string $ab, ?string $kommentar) => app(Dauerspenden::class)->beenden((int) $record['id'], $ab, $kommentar))
                    ->recht(Recht::KassenbuchBuchen),
            ])
            ->headerActions([$this->stichtagAktion()])
            ->emptyStateHeading('Keine Dauerspenden'));
    }
}
