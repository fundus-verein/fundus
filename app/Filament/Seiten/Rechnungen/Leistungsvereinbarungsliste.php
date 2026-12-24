<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Rechnungen;

use App\Filament\Auswahlfeld;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Betragsfeld;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Rechnungen\Leistungsarten;
use App\Rechnungen\Leistungsvereinbarungen;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Reiter „Leistungen“ (Fachkonzept 7.9): wiederkehrende Leistungen. */
final class Leistungsvereinbarungsliste extends Listenseite
{
    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Leistungsvereinbarungen';

    protected static ?string $title = 'Leistungsvereinbarungen';

    protected static ?int $navigationSort = 21;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'leistungsvereinbarungen';

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen];

    protected function getHeaderActions(): array
    {
        return [Action::make('anlegen')->label('Vereinbarung anlegen')->icon('heroicon-o-plus')->recht(Recht::KassenbuchBuchen)
            ->schema([
                Auswahlfeld::partner('partner', 'Empfänger')->required(),
                Select::make('leistungsart')->label('Leistungsart')->required()->options(fn (): array => app(Leistungsarten::class)->auswahl(now()->toDateString())),
                Gueltigkeitsfelder::ab('Ab')->default(now()->toDateString()),
                Betragsfeld::make('betrag', 'Betrag je Geschäftsjahr (netto)')->required(),
                TextInput::make('beschreibung')->label('Text auf der Rechnung')->required()->maxLength(200),
                TextInput::make('leitweg')->label('Leitweg-ID (öffentliche Auftraggeber)')->maxLength(60),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => app(Leistungsvereinbarungen::class)->vereinbaren((int) $data['partner'], (int) $data['leistungsart'], (string) $data['ab'], (string) $data['betrag'], (string) $data['beschreibung'], $data['leitweg'] ?? null)))];
    }

    public function table(Table $table): Table
    {
        $heute = now()->toDateString();

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Leistungsvereinbarungen::class)->liste($heute))->mapWithKeys(fn (\stdClass $v): array => [(string) $v->id => (array) $v]))
            ->columns([
                Spalte::partner('name', 'Empfänger'),
                TextColumn::make('leistungsart')->label('Leistungsart'),
                Spalte::text('beschreibung', 'Text'),
                Spalte::geld('betrag', 'Je Jahr (netto)'),
                Spalte::datum('ab', 'Gilt ab'),
                // Bisher nur im Dialog zu sehen (Stammdatenfelder::ABDECKUNG, 30.11.2026)
                Spalte::kurz('leitweg_id', 'Leitweg-ID')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                $this->aendernAbAktion(app(Leistungsvereinbarungen::class), [
                    Gueltigkeitsfelder::ab(),
                    Betragsfeld::make('betrag', 'Betrag je Geschäftsjahr (netto)')->required(),
                    TextInput::make('beschreibung')->label('Text auf der Rechnung')->required()->maxLength(200),
                    TextInput::make('leitweg')->label('Leitweg-ID')->maxLength(60),
                ],
                    fn (array $record, string $ab, array $data, ?Folgezustaende $folge, ?string $kommentar) => app(Leistungsvereinbarungen::class)->fortschreiben((int) $record['id'], $ab,
                        ['betrag' => $data['betrag'], 'beschreibung' => $data['beschreibung'], 'leitweg_id' => filled($data['leitweg'] ?? null) ? $data['leitweg'] : null], $folge, $kommentar),
                    werte: fn (array $record): array => ['betrag' => $record['betrag'], 'beschreibung' => $record['beschreibung'], 'leitweg' => $record['leitweg_id']],
                    folgeText: fn (\stdClass $z): string => (string) $z->beschreibung)
                    ->recht(Recht::KassenbuchBuchen),
                $this->beendenAktion(fn (array $record, string $ab, ?string $kommentar) => app(Leistungsvereinbarungen::class)->beenden((int) $record['id'], $ab, $kommentar))
                    ->recht(Recht::KassenbuchBuchen),
            ])
            ->emptyStateHeading('Keine Leistungsvereinbarungen'));
    }
}
