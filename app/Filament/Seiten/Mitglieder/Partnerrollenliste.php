<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Bereiche\Mitglieder;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Partner\Partnerrollen;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Einstellungen › Partnerrollen im Bereich Mitglieder (18.12.2026, Entscheidung „Abgeleitet + Katalog“): die
 * Rollen, die man in der Partneransicht mit von–bis gibt (Lehrer/in, Schüler/in …). Organisation, Mitglied und
 * Vorstand stehen nur zur Information da: Sie ergeben sich aus Partnertyp, Mitgliedschaft und Amt.
 *
 * Sehen: „Mitgliederliste sehen“. Pflegen: „Freie Merkmale und Gruppen definieren“ (4.3), wie Merkmale und Gruppen.
 */
final class Partnerrollenliste extends Listenseite
{
    protected static ?string $cluster = Mitglieder::class;

    protected static ?string $navigationLabel = 'Partnerrollen';

    protected static ?string $title = 'Partnerrollen';

    protected static ?int $navigationSort = 11;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'partnerrollen';

    protected static array $rechte = [Recht::MitgliederSehen];

    /** „Gilt für“ der gepflegten Rollen */
    public const array GILT_FUER = ['person' => 'Personen', 'organisation' => 'Organisationen', 'beide' => 'Personen und Organisationen'];

    public function getSubheading(): string
    {
        return 'Ein Partner kann mehrere Rollen zugleich haben. Organisation, Mitglied und Vorstand ergeben sich von selbst; die übrigen gibt man in der Partneransicht mit von–bis.';
    }

    public function table(Table $table): Table
    {
        $pflegen = Recht::MerkmaleGruppenDefinieren;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect([
                ...array_map(fn (string $s, string $b): array => ['schluessel' => $s, 'bezeichnung' => $b, 'gilt_fuer' => null,
                    'aktiv' => true, 'heute' => null, 'abgeleitet' => true], array_keys(Partnerrollen::ABGELEITET), Partnerrollen::ABGELEITET),
                ...array_map(fn (\stdClass $r): array => [...(array) $r, 'abgeleitet' => false], app(Partnerrollen::class)->katalog()),
            ])->keyBy('schluessel'))
            ->paginated(false)
            ->columns([
                TextColumn::make('bezeichnung')->label('Rolle')->weight('medium')
                    ->description(fn (array $record): ?string => $record['abgeleitet']
                        ? ['organisation' => 'ergibt sich aus dem Partnertyp', 'mitglied' => 'ergibt sich aus der Mitgliedschaft', 'vorstand' => 'ergibt sich aus einem Amt im Vorstand'][$record['schluessel']]
                        : null),
                TextColumn::make('gilt_fuer')->label('Gilt für')->placeholder('–')
                    ->formatStateUsing(fn (?string $state): string => self::GILT_FUER[(string) $state] ?? '–'),
                TextColumn::make('heute')->label('Partner heute')->placeholder('–')->alignEnd(),
                Spalte::janein('aktiv', 'Aktiv'),
            ])
            ->recordActions([
                Action::make('aendern')->label('Ändern')->icon('heroicon-o-pencil')->link()
                    ->recht($pflegen)
                    ->hidden(fn (array $record): bool => $record['abgeleitet'])
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(60),
                            Toggle::make('aktiv')->label('aktiv (in der Partneransicht angeboten)'),
                        ]),
                        Gueltigkeitsfelder::anlass(neu: true),
                    ])
                    ->vorbelegen(fn (array $record): array => $record)
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Partnerrollen::class)->aendern(
                        (string) $record['schluessel'], (string) $data['bezeichnung'], (bool) ($data['aktiv'] ?? true), $data['kommentar'] ?? null,
                    ))),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Rolle anlegen')->icon('heroicon-o-plus')
                    ->recht($pflegen)
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(60)->placeholder('z. B. Elternvertretung'),
                        Select::make('gilt_fuer')->label('Gilt für')->options(self::GILT_FUER)->required(),
                    ])])
                    ->vorbelegen(['gilt_fuer' => 'person'])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Partnerrollen::class)->anlegen(
                        (string) $data['bezeichnung'], (string) $data['gilt_fuer'],
                    ))),
            ]));
    }
}
