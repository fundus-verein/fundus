<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Vorstand\Abstimmungen;
use App\Vorstand\Aemter;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reiter „Gremien & Ämter“ (Fachkonzept 12.1): je Zeile ein Amt mit seinem Gremium, Stand heute.
 * Ein Gremium ohne Amt (z. B. Mitgliederversammlung) steht mit leerem Amt da, damit man es sieht.
 * Änderungen gelten ab einem Datum; was vorher galt, bleibt im Verlauf.
 */
final class Gremienliste extends Listenseite
{
    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $navigationLabel = 'Gremien & Ämter';

    protected static ?string $title = 'Gremien & Ämter';

    protected static ?int $navigationSort = 2;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'gremien';

    protected static array $rechte = [Recht::BeschluesseSehen, Recht::GremienPflegen];

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($this->zeilen())->mapWithKeys(fn (array $z): array => [$z['schluessel'] => $z]))
            ->columns([
                TextColumn::make('gremium')->label('Gremium')
                    ->description(fn (array $record): string => ($record['art'] === $record['gremium'] ? '' : $record['art'].', ').'Kürzel '.$record['kuerzel']
                        .(($record['mehrheit'] ?? null) === null ? '' : ', Mehrheit: '.Abstimmungen::MEHRHEIT[$record['mehrheit']])
                        .(($record['beschlussfaehigkeit_prozent'] ?? null) === null ? '' : ', beschlussfähig ab '.$record['beschlussfaehigkeit_prozent'].' %')),
                TextColumn::make('amt')->label('Amt')->placeholder('– keine Ämter –'),
                Spalte::janein('vertretungsberechtigt', '§ 26 BGB')->tooltip('vertritt den Verein (Vorstand im Sinne des § 26 BGB)'),
                Spalte::janein('stimmberechtigt', 'Stimmrecht'),
                Spalte::janein('einzeln', 'nur 1 Person'),
                Spalte::datum('ab', 'Gilt seit'),
            ])
            ->recordActions([
                Action::make('amtAendern')->label('Ändern ab …')->icon('heroicon-o-pencil')->link()
                    ->visible(fn (array $record): bool => $record['amt_id'] !== null)
                    ->recht(Recht::GremienPflegen)
                    ->schema(fn (array $record): array => [Gueltigkeitsfelder::ab(), ...self::amtFelder(),
                        Gueltigkeitsfelder::folgeImVerlauf(app(Aemter::class), (int) $record['amt_id']), Gueltigkeitsfelder::anlass()])
                    ->vorbelegen(fn (array $record): array => [...$record, 'bezeichnung' => $record['amt'], 'ab' => now()->toDateString()])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Aemter::class)->fortschreiben(
                        (int) $record['amt_id'], $data['ab'], self::amtWerte($data), Gueltigkeitsfelder::folgeAus($data), $data['kommentar'] ?? null,
                    ))),
                $this->beendenAktion(fn (array $record, string $ab, ?string $kommentar) => app(Aemter::class)->beenden((int) $record['amt_id'], $ab, $kommentar),
                    'Das Amt gibt es nach diesem Tag nicht mehr (z. B. nach einer Satzungsänderung). Laufende Besetzungen vorher beenden.', name: 'amtBeenden')
                    ->visible(fn (array $record): bool => $record['amt_id'] !== null)
                    ->recht(Recht::GremienPflegen),
            ])
            ->headerActions([
                Action::make('amtAnlegen')->label('Amt anlegen')->icon('heroicon-o-plus')
                    ->recht(Recht::GremienPflegen)
                    ->schema([
                        Select::make('gremium_id')->label('Gremium')->required()->options(fn (): array => app(Gremien::class)->auswahl(now()->toDateString())),
                        Gueltigkeitsfelder::ab(),
                        ...self::amtFelder(),
                    ])
                    ->vorbelegen(['ab' => now()->toDateString(), 'stimmberechtigt' => true, 'einzeln' => true, 'reihenfolge' => 0])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Aemter::class)->anlegen(
                        (int) $data['gremium_id'], $data['ab'], (string) $data['bezeichnung'], (bool) $data['vertretungsberechtigt'],
                        (bool) $data['stimmberechtigt'], (bool) $data['einzeln'], (int) ($data['reihenfolge'] ?? 0),
                    ))),
                Action::make('gremiumAnlegen')->label('Gremium anlegen')->icon('heroicon-o-user-group')->color('gray')
                    ->recht(Recht::GremienPflegen)
                    ->schema([
                        Select::make('art')->label('Art')->required()->options(Gremienart::auswahl()),
                        Gueltigkeitsfelder::ab('Besteht ab'),
                        TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
                        self::kuerzelFeld(),
                    ])
                    ->vorbelegen(['ab' => now()->toDateString()])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Gremien::class)->anlegen(
                        Gremienart::from($data['art']), $data['ab'], (string) $data['bezeichnung'], (string) $data['kuerzel'],
                    ))),
                Action::make('gremiumAendern')->label('Gremium ändern ab …')->icon('heroicon-o-pencil')->color('gray')
                    ->recht(Recht::GremienPflegen)
                    ->schema([
                        Select::make('gremium_id')->label('Gremium')->required()->live()
                            ->options(fn (): array => app(Gremien::class)->auswahl(now()->toDateString()))
                            ->afterStateUpdated(function (mixed $state, Set $set): void {
                                $gremium = $state === null ? null : app(Gremien::class)->am((int) $state, now()->toDateString());
                                $set('bezeichnung', $gremium?->bezeichnung);
                                $set('kuerzel', $gremium?->kuerzel);
                                $set('mehrheit', $gremium?->mehrheit);
                                $set('beschlussfaehigkeit_prozent', $gremium?->beschlussfaehigkeit_prozent);
                            }),
                        Gueltigkeitsfelder::ab(),
                        TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
                        self::kuerzelFeld(),
                        ...self::regelFelder(),
                        Gueltigkeitsfelder::folgeImVerlauf(app(Gremien::class), fn (Get $get): ?int => filled($get('gremium_id')) ? (int) $get('gremium_id') : null),
                        Gueltigkeitsfelder::anlass(),
                    ])
                    ->vorbelegen(['ab' => now()->toDateString()])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Gremien::class)->fortschreiben(
                        (int) $data['gremium_id'], $data['ab'],
                        ['bezeichnung' => trim((string) $data['bezeichnung']), 'kuerzel' => (string) $data['kuerzel'],
                            'mehrheit' => filled($data['mehrheit'] ?? null) ? (string) $data['mehrheit'] : null,
                            'beschlussfaehigkeit_prozent' => filled($data['beschlussfaehigkeit_prozent'] ?? null) ? (int) $data['beschlussfaehigkeit_prozent'] : null],
                        kommentar: $data['kommentar'] ?? null,
                    ))),
            ])
            ->emptyStateHeading('Noch keine Gremien')
            ->emptyStateDescription('Zuerst den Vorstand und die Mitgliederversammlung anlegen, dann die Ämter laut Satzung.'));
    }

    /**
     * Ein Amt je Zeile, Gremien ohne Amt mit einer leeren Zeile.
     *
     * @return list<array<string, mixed>>
     */
    private function zeilen(): array
    {
        $heute = now()->toDateString();
        $zeilen = DB::select(
            'select g.id as gremium_id, g.art, gz.bezeichnung as gremium, gz.kuerzel, gz.mehrheit, gz.beschlussfaehigkeit_prozent, a.id as amt_id, az.bezeichnung as amt,
                    az.vertretungsberechtigt, az.stimmberechtigt, az.einzeln, az.reihenfolge,
                    coalesce(lower(az.gueltig), lower(gz.gueltig))::text as ab
               from gremium g
               join gremium_zustand gz on gz.gremium_id = g.id and gz.gueltig @> ?::date
               left join amt a on a.gremium_id = g.id
                    and exists (select 1 from amt_zustand x where x.amt_id = a.id and x.gueltig @> ?::date)
               left join amt_zustand az on az.amt_id = a.id and az.gueltig @> ?::date
              order by array_position(array[\'vorstand\', \'mitgliederversammlung\', \'kassenpruefung\'], g.art) nulls last,
                       gz.bezeichnung, az.reihenfolge, az.bezeichnung',
            [$heute, $heute, $heute],
        );

        return array_values(array_map(fn (\stdClass $z): array => [
            ...(array) $z,
            'schluessel' => $z->gremium_id.'-'.($z->amt_id ?? 0),
            'art' => Gremienart::from($z->art)->bezeichnung(),
        ], $zeilen));
    }

    /** @return list<Field> */
    private static function amtFelder(): array
    {
        return [
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
            TextInput::make('reihenfolge')->label('Reihenfolge')->integer()->minValue(0)->erlaeuterung('Sortierung wie in der Satzung, kleine Zahl zuerst'),
            Toggle::make('vertretungsberechtigt')->label('vertritt den Verein (§ 26 BGB)')
                ->erlaeuterung('Vorstand im Sinne des § 26 BGB: steht im Vereinsregister und darf für den Verein unterschreiben.'),
            Toggle::make('stimmberechtigt')->label('stimmberechtigt im Gremium'),
            Toggle::make('einzeln')->label('höchstens eine Person')->erlaeuterung('z. B. Vorsitz. Beisitz darf mehrere Personen haben.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function amtWerte(array $data): array
    {
        return [
            'bezeichnung' => trim((string) $data['bezeichnung']),
            'vertretungsberechtigt' => (bool) $data['vertretungsberechtigt'],
            'stimmberechtigt' => (bool) $data['stimmberechtigt'],
            'einzeln' => (bool) $data['einzeln'],
            'reihenfolge' => (int) ($data['reihenfolge'] ?? 0),
        ];
    }

    /**
     * Eigene Abstimmungsregeln laut Satzung oder Geschäftsordnung (12.3); leer = Vereinsparameter.
     *
     * @return list<Field>
     */
    private static function regelFelder(): array
    {
        return [
            Select::make('mehrheit')->label('Mehrheit')->options(Abstimmungen::MEHRHEIT)->placeholder('wie Vereinsparameter')
                ->erlaeuterung('Nur ausfüllen, wenn Satzung oder Geschäftsordnung für dieses Gremium etwas anderes vorsehen als der Vereinsparameter „Mehrheit bei Abstimmungen“.'),
            TextInput::make('beschlussfaehigkeit_prozent')->label('Beschlussfähig ab (% der Stimmberechtigten)')->integer()->minValue(1)->maxValue(100)
                ->placeholder('wie Vereinsparameter'),
        ];
    }

    private static function kuerzelFeld(): TextInput
    {
        return TextInput::make('kuerzel')->label('Kürzel')->required()->maxLength(5)->regex('/^[A-Za-z0-9]{1,5}$/')
            ->erlaeuterung('Steht vor der Beschlussnummer, z. B. V für Vorstand (V-2026-017), M für Mitgliederversammlung.');
    }
}
