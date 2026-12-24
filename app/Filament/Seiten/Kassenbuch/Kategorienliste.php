<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Kassenbuch\Aufteilungsschluessel;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reiter „Kategorien“: Buchungskategorien des Vereins (Fachkonzept 5.4.11, 10.5), heute gültig.
 *
 * Jede Kategorie schlägt beim Buchen eine Sphäre oder einen Aufteilungsschlüssel vor; der Vorschlag
 * wird als Momentaufnahme in die Buchungszeile übernommen. Darum wirkt eine Änderung nur ab ihrem
 * „gilt ab“ und nie auf gebuchte Zeilen. Kategorien sind auch in der Übergangszeit frei änderbar
 * (Fachkonzept 21.2 E8, E9); gepflegt werden sie von der Kasse (Recht „Kassenbuch buchen“).
 */
final class Kategorienliste extends Listenseite
{
    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Kategorien';

    protected static ?string $title = 'Buchungskategorien';

    protected static ?int $navigationSort = 10;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'kategorien';

    protected static array $rechte = [Recht::FinanzenSummenSehen, Recht::KassenbuchBuchen];

    public function table(Table $table): Table
    {
        $pflegen = Recht::KassenbuchBuchen;

        // Kein Eloquent-Modell: Stand heute aus dem Dienst, Schlüsselnamen dazu aus dem Katalog
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Buchungskategorien::class)->gueltigAm(now()->toDateString()))
                ->mapWithKeys(fn (\stdClass $k): array => [(string) $k->id => (array) $k]))
            ->columns([
                TextColumn::make('bezeichnung')->label('Bezeichnung'),
                TextColumn::make('richtung')->label('Richtung')
                    ->formatStateUsing(fn (string $state): string => self::richtungen()[$state] ?? $state),
                TextColumn::make('vorschlag')->label('Vorschlag beim Buchen')
                    ->state(fn (array $record): string => self::vorschlag($record)),
                Spalte::datum('ab', 'Gilt seit'),
                Spalte::bis('bis', 'Gilt bis', '–'),
            ])
            ->recordActions([
                $this->aendernAbAktion(app(Buchungskategorien::class), $this->felder(),
                    fn (array $record, string $ab, array $data, ?Folgezustaende $folge, ?string $kommentar) => app(Buchungskategorien::class)
                        ->fortschreiben((int) $record['id'], $ab, self::werte($data), $folge, $kommentar),
                    werte: fn (array $record): array => [...$record, 'vorschlagsart' => $record['standard_sphaere'] !== null ? 'sphaere' : 'schluessel'],
                    beschreibung: 'Gebuchte Zeilen behalten ihre Sphäre. Die Änderung gilt für Buchungen ab dem gewählten Tag.')
                    ->recht($pflegen),
                // Kein Löschen: Gebuchte Zeilen verweisen auf die Kategorie (Gültigkeitszeit, E-01).
                $this->beendenAktion(fn (array $record, string $ab, ?string $kommentar) => app(Buchungskategorien::class)->beenden((int) $record['id'], $ab, $kommentar),
                    'Die Kategorie wird nach diesem Tag beim Buchen nicht mehr angeboten. Gebuchte Zeilen behalten sie.')
                    ->recht($pflegen),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Kategorie anlegen')->icon('heroicon-o-plus')
                    ->recht($pflegen)
                    ->schema($this->felder())
                    ->vorbelegen(['ab' => now()->toDateString(), 'richtung' => Richtung::Beides->value, 'vorschlagsart' => 'sphaere'])
                    ->action(fn (array $data) => $this->speichern(fn () => $this->anlegen($data))),
            ])
            ->paginated(false)
            ->emptyStateHeading('Noch keine Buchungskategorien')
            ->emptyStateDescription('Ohne Kategorie lässt sich nicht buchen. Startwerte genügen; sie bleiben jederzeit änderbar.'));
    }

    /** @return list<Component|Field> */
    private function felder(): array
    {
        return [
            Gueltigkeitsfelder::ab(),
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
            Radio::make('richtung')->label('Richtung')->options(self::richtungen())->required()->inline(),
            Radio::make('vorschlagsart')->label('Schlägt vor')->options(['sphaere' => 'eine Sphäre', 'schluessel' => 'einen Aufteilungsschlüssel'])
                ->required()->inline()->live(),
            Select::make('standard_sphaere')->label('Sphäre')->options(self::sphaeren())
                ->visible(fn (Get $get): bool => $get('vorschlagsart') === 'sphaere')->required(fn (Get $get): bool => $get('vorschlagsart') === 'sphaere'),
            Select::make('standard_aufteilungsschluessel_id')->label('Aufteilungsschlüssel')
                ->options(fn (Get $get): array => self::schluessel((string) ($get('ab') ?: now()->toDateString())))
                ->visible(fn (Get $get): bool => $get('vorschlagsart') === 'schluessel')->required(fn (Get $get): bool => $get('vorschlagsart') === 'schluessel')
                ->erlaeuterung('Nur Schlüssel, die am „Gilt ab“-Tag gelten.'),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function anlegen(array $data): int
    {
        $dienst = app(Buchungskategorien::class);
        $werte = self::werte($data);

        return $werte['standard_sphaere'] !== null
            ? $dienst->mitSphaere((string) $data['ab'], $werte['bezeichnung'], Richtung::from($werte['richtung']), Sphaere::from($werte['standard_sphaere']))
            : $dienst->mitSchluessel((string) $data['ab'], $werte['bezeichnung'], Richtung::from($werte['richtung']), (int) $werte['standard_aufteilungsschluessel_id']);
    }

    /**
     * Genau eins von Sphäre und Schlüssel (die Datenbank verlangt das ebenfalls).
     *
     * @param  array<string, mixed>  $data
     * @return array{bezeichnung: string, richtung: string, standard_sphaere: ?string, standard_aufteilungsschluessel_id: ?int}
     */
    private static function werte(array $data): array
    {
        $sphaere = ($data['vorschlagsart'] ?? null) === 'sphaere';

        return [
            'bezeichnung' => trim((string) $data['bezeichnung']),
            'richtung' => (string) $data['richtung'],
            'standard_sphaere' => $sphaere ? (string) $data['standard_sphaere'] : null,
            'standard_aufteilungsschluessel_id' => $sphaere ? null : (int) $data['standard_aufteilungsschluessel_id'],
        ];
    }

    /** @param  array<string, mixed>  $record */
    private static function vorschlag(array $record): string
    {
        if ($record['standard_sphaere'] !== null) {
            return self::sphaeren()[$record['standard_sphaere']] ?? (string) $record['standard_sphaere'];
        }
        $schluessel = self::schluessel(now()->toDateString());

        return 'Schlüssel „'.($schluessel[(int) $record['standard_aufteilungsschluessel_id']] ?? '?').'“';
    }

    /** @return array<string, string> */
    private static function richtungen(): array
    {
        return [Richtung::Einnahme->value => 'Einnahme', Richtung::Ausgabe->value => 'Ausgabe', Richtung::Beides->value => 'beides'];
    }

    /** @return array<string, string> Sphäre => Bezeichnung aus dem festen Katalog */
    private static function sphaeren(): array
    {
        return once(fn (): array => DB::table('sphaere')->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')->all());
    }

    /** @return array<int, string> */
    private static function schluessel(string $stichtag): array
    {
        return collect(app(Aufteilungsschluessel::class)->gueltigAm($stichtag))
            ->mapWithKeys(fn (\stdClass $s): array => [(int) $s->id => (string) $s->bezeichnung])->all();
    }
}
