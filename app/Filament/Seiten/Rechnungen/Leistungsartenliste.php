<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Rechnungen;

use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Seiten\Kassenbuch\Kassenbuchformular;
use App\Filament\Tabelle\Spalte;
use App\Rechnungen\Leistungsarten;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/** Reiter „Leistungsarten“ im Menü Einstellungen (Fachkonzept 7.9). */
final class Leistungsartenliste extends Listenseite
{
    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Leistungsarten';

    protected static ?string $title = 'Leistungsarten';

    protected static ?int $navigationSort = 22;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'leistungsarten';

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen];

    protected function getHeaderActions(): array
    {
        return [Action::make('anlegen')->label('Leistungsart anlegen')->icon('heroicon-o-plus')->recht(Recht::KassenbuchBuchen)
            ->schema([
                TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
                Select::make('kategorie')->label('Kategorie')->required()->options(Leistungsarten::KATEGORIEN),
                Gueltigkeitsfelder::ab('Ab')->default(now()->toDateString()),
                Select::make('satz')->label('Umsatzsteuer')->required()->options(['19.00' => '19 %', '7.00' => '7 %', '0.00' => 'keine (befreit)'])->erlaeuterung('Für Kleinunternehmer ohne Wirkung.'),
                TextInput::make('hinweis')->label('Befreiungshinweis (bei keiner Umsatzsteuer)')->maxLength(200)->placeholder('z. B. Steuerfrei nach § 4 Nr. 22 UStG'),
                Select::make('kategorie_buchung')->label('Buchungskategorie (optional)')->searchable()->options(fn (): array => Kassenbuchformular::kategorien()),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => app(Leistungsarten::class)->anlegen((string) $data['kategorie'], (string) $data['ab'], (string) $data['bezeichnung'], (string) $data['satz'], $data['hinweis'] ?? null, filled($data['kategorie_buchung'] ?? null) ? (int) $data['kategorie_buchung'] : null)))];
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Leistungsarten::class)->gueltigAm(now()->toDateString()))->mapWithKeys(fn (\stdClass $a): array => [(string) $a->id => (array) $a]))
            ->columns([
                TextColumn::make('bezeichnung')->label('Bezeichnung'),
                TextColumn::make('kategorie')->label('Kategorie')->formatStateUsing(fn (string $state): string => Leistungsarten::KATEGORIEN[$state]),
                TextColumn::make('steuersatz')->label('USt')->formatStateUsing(fn (mixed $state): string => number_format((float) $state, 0).' %'),
                Spalte::kurz('steuerhinweis', 'Hinweis'),
            ])
            ->recordActions([
                // Wie überall: letzter Tag MIT Gültigkeit und Anlass (20.11.2026); vorher fragte der Dialog den ersten Tag ohne
                $this->beendenAktion(fn (array $record, string $ab, ?string $kommentar) => app(Leistungsarten::class)->beenden((int) $record['id'], $ab, $kommentar),
                    'Die Leistungsart wird nach diesem Tag nicht mehr angeboten. Vorhandene Vereinbarungen und Rechnungen bleiben.')
                    ->recht(Recht::KassenbuchBuchen),
            ])
            ->emptyStateHeading('Noch keine Leistungsarten'));
    }
}
