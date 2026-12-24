<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Kassenbuch\Belegarten;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reiter „Belegarten“ (Fachkonzept 10.6): welche Arten von Belegen die Kasse wählen kann und unter
 * welcher Dokumentklasse die Datei abgelegt wird. Gepflegt von der Kasse („Kassenbuch buchen“).
 */
final class Belegartenliste extends Listenseite
{
    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Belegarten';

    protected static ?string $title = 'Belegarten';

    protected static ?int $navigationSort = 12;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'belegarten';

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen, Recht::KassenbuchBuchen];

    public function table(Table $table): Table
    {
        $pflegen = Recht::KassenbuchBuchen;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Belegarten::class)->alle())
                ->mapWithKeys(fn (\stdClass $b): array => [$b->schluessel => (array) $b]))
            ->columns([
                TextColumn::make('bezeichnung')->label('Bezeichnung')
                    ->description(fn (array $record): ?string => $record['fest'] ? 'von Fundus genutzt' : null),
                TextColumn::make('dokumentklasse_bezeichnung')->label('Datei ablegen als')->placeholder('ohne Datei'),
                Spalte::janein('aktiv', 'Aktiv'),
            ])
            ->recordActions([
                Action::make('aendern')->label('Ändern')->icon('heroicon-o-pencil')->link()
                    ->recht($pflegen)
                    ->modalDescription('Vorhandene Belege behalten ihre Art und ihre Datei. Die Änderung wirkt auf neue Belege.')
                    ->schema(fn (array $record): array => [
                        TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
                        self::dokumentklasseFeld()->disabled((bool) $record['fest']),
                        Toggle::make('aktiv')->label('aktiv (bei neuen Belegen wählbar)')->disabled((bool) $record['fest'])
                            ->erlaeuterung($record['fest'] ? 'Fundus legt selbst Belege dieser Art an; sie bleibt aktiv und behält ihre Dokumentklasse.' : null),
                        Gueltigkeitsfelder::anlass(),
                    ])
                    ->vorbelegen(fn (array $record): array => $record)
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Belegarten::class)->aendern(
                        (string) $record['schluessel'],
                        $record['fest']
                            ? ['bezeichnung' => (string) $data['bezeichnung']]
                            : ['bezeichnung' => (string) $data['bezeichnung'], 'dokumentklasse' => $data['dokumentklasse'] ?: null, 'aktiv' => (bool) ($data['aktiv'] ?? true)],
                        $data['kommentar'] ?? null,
                    ))),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Belegart anlegen')->icon('heroicon-o-plus')
                    ->recht($pflegen)
                    ->schema([
                        TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
                        self::dokumentklasseFeld(),
                    ])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Belegarten::class)->anlegen(
                        (string) $data['bezeichnung'], ($data['dokumentklasse'] ?? null) ?: null,
                    ))),
            ])
            ->paginated(false));
    }

    private static function dokumentklasseFeld(): Select
    {
        return Select::make('dokumentklasse')->label('Datei ablegen als')->placeholder('ohne Datei')
            ->options(fn (): array => DB::table('dokumentklasse')->where('aktiv', true)->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')->all())
            ->erlaeuterung('Die Dokumentklasse bestimmt, wer die Datei sehen darf und wie lange sie aufbewahrt wird.');
    }
}
