<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Bereiche\Mitglieder;
use App\Filament\Concerns\HatStichtag;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Models\Merkmalsdefinition;
use App\Partner\Darstellung;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reiter „Merkmale“ im Bereich Mitglieder (Fachkonzept 5.4.1, 6.4): Zusatzangaben, die der Verein
 * selbst definiert („Kind in Klasse“, „Helferbereitschaft“, „Branche“). Fundus gibt keine vor.
 *
 * Sehen: „Mitgliederliste sehen“. Definieren: „Freie Merkmale und Gruppen definieren“ (4.3).
 * Die Werte pflegt man in der Partneransicht („Mitglied anlegen und ändern“).
 */
final class Merkmalsliste extends Listenseite
{
    use HatStichtag;

    protected static ?string $cluster = Mitglieder::class;

    protected static ?string $navigationLabel = 'Merkmale';

    protected static ?string $title = 'Freie Merkmale';

    protected static ?int $navigationSort = 10;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'merkmale';

    protected static array $rechte = [Recht::MitgliederSehen];

    public function getSubheading(): string
    {
        return 'Stand '.($this->stichtag === null ? 'heute' : 'am '.Darstellung::datum($this->stichtag))
            .' · Eigene Zusatzangaben mit Verlauf, Sichtbarkeit und Aufbewahrungsfrist. Werte pflegt man in der Partneransicht.';
    }

    public function table(Table $table): Table
    {
        $definieren = Recht::MerkmaleGruppenDefinieren;

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Merkmalsdefinition::zumStichtag($this->tag()))
            ->defaultSort('bezeichnung')
            ->paginated(false)
            ->columns([
                TextColumn::make('bezeichnung')->label('Merkmal')->searchable()->sortable()->weight('medium')
                    ->description(fn (Merkmalsdefinition $record): ?string => $record->erlaeuterung),
                Spalte::status('datentyp', 'Typ', farben: 'gray')
                    ->formatStateUsing(fn (string $state, Merkmalsdefinition $record): string => Datentyp::from($state)->bezeichnung()
                        .($record->auswahlwerte !== null ? ': '.implode(', ', Merkmale::ausArray($record->auswahlwerte)) : '')),
                TextColumn::make('gilt_fuer')->label('Gilt für')->formatStateUsing(fn (string $state): string => Merkmale::GILT_FUER[$state]),
                TextColumn::make('sichtbar_fuer')->label('Sichtbar mit Recht')->limit(30),
                TextColumn::make('aufbewahrung')->label('Aufbewahrung')->limit(24),
                TextColumn::make('im_portal')->label('Portal')->formatStateUsing(fn (bool $state): string => $state ? 'pflegbar' : '–'),
                TextColumn::make('werte')->label('Partner mit Wert')->alignEnd()->sortable(),
            ])
            ->recordActions([
                // Bearbeiten-Aktionen sichtbar an der Zeile statt im ⋯-Menü (2.12.2026: Aktionen nicht verstecken), als
                // Symbole wie die übrigen Knöpfe der Zeile, damit sie einzeilig bleibt (UI-Leitbild: kompakt); Tooltip = Beschriftung, ohne Recht der Hinweis darauf
                ...array_map(fn (Action $aktion): Action => $aktion->iconButton()->tooltip($aktion->getTooltip() ?? $aktion->getLabel()), [
                    Action::make('aendern')->label('Ändern ab …')->icon('heroicon-o-pencil')->link()
                        ->recht($definieren)
                        ->schema(fn (Merkmalsdefinition $record): array => [Grid::make(2)->schema([
                            Gueltigkeitsfelder::ab(),
                            ...self::felder(fn (): string => $record->datentyp),
                        ]), Gueltigkeitsfelder::folgeImVerlauf(app(Merkmale::class), $record->id), Gueltigkeitsfelder::anlass()])
                        ->vorbelegen(fn (Merkmalsdefinition $record): array => [
                            'ab' => now()->toDateString(),
                            'auswahlwerte' => $record->auswahlwerte !== null ? Merkmale::ausArray($record->auswahlwerte) : [],
                            ...$record->only(['bezeichnung', 'recht_sehen', 'im_portal', 'aufbewahrungsklasse', 'erlaeuterung']),
                        ])
                        ->action(fn (array $data, Merkmalsdefinition $record) => $this->speichern(fn () => app(Merkmale::class)->aendern(
                            $record->id, (string) $data['ab'], (string) $data['bezeichnung'], (string) $data['recht_sehen'], (string) $data['aufbewahrungsklasse'],
                            array_values($data['auswahlwerte'] ?? []), (bool) ($data['im_portal'] ?? false), $data['erlaeuterung'] ?? null,
                            Gueltigkeitsfelder::folgeAus($data), $data['kommentar'] ?? null,
                        ))),
                    Action::make('auslaufen')->label('Auslaufen …')->icon('heroicon-o-archive-box-x-mark')->link()->color('danger')
                        ->recht($definieren)
                        ->modalDescription('Nach diesem Tag gibt es das Merkmal nicht mehr; alle Werte enden mit ihm. Frühere Werte bleiben im Verlauf, bis ihre Aufbewahrungsfrist abläuft.')
                        ->schema([Gueltigkeitsfelder::letzterTag(), Gueltigkeitsfelder::anlass(beenden: true)])
                        ->vorbelegen(['ab' => now()->toDateString()])
                        ->modalSubmitActionLabel('Auslaufen lassen')
                        ->action(fn (array $data, Merkmalsdefinition $record) => $this->speichern(
                            fn () => app(Merkmale::class)->auslaufen($record->id, (string) $data['ab'], $data['kommentar'] ?? null), 'Ausgelaufen',
                        )),
                ]),
            ])
            ->headerActions([
                $this->stichtagAktion(),
                Action::make('anlegen')->label('Merkmal anlegen')->icon('heroicon-o-plus')
                    ->recht($definieren)
                    ->schema([Grid::make(2)->schema([
                        Gueltigkeitsfelder::ab(),
                        Select::make('datentyp')->label('Typ')->required()->options(Datentyp::auswahl())->live()
                            ->erlaeuterung('Lässt sich später nicht ändern, damit alte Werte lesbar bleiben.'),
                        Select::make('gilt_fuer')->label('Gilt für')->required()->options(Merkmale::GILT_FUER),
                        ...self::felder(fn (Get $get): ?string => $get('datentyp')),
                    ])])
                    ->vorbelegen(['ab' => now()->toDateString(), 'datentyp' => Datentyp::Text->value, 'gilt_fuer' => 'person',
                        'recht_sehen' => Recht::MitgliederSehen->value, 'aufbewahrungsklasse' => 'mitgliedsunterlage'])
                    ->modalSubmitActionLabel('Anlegen')
                    ->action(fn (array $data) => $this->speichern(fn () => app(Merkmale::class)->anlegen(
                        (string) $data['bezeichnung'], Datentyp::from((string) $data['datentyp']), (string) $data['gilt_fuer'], (string) $data['ab'],
                        (string) $data['recht_sehen'], (string) $data['aufbewahrungsklasse'], array_values($data['auswahlwerte'] ?? []),
                        (bool) ($data['im_portal'] ?? false), $data['erlaeuterung'] ?? null,
                    ), 'Angelegt')),
            ])
            ->emptyStateHeading('Noch keine Merkmale')
            ->emptyStateDescription('Zum Beispiel „Kind in Klasse“ (Auswahl), „Helferbereitschaft“ (ja/nein) oder „Branche“ (Text, für Organisationen).'));
    }

    /**
     * @param  \Closure(Get): ?string  $datentyp
     * @return list<mixed>
     */
    private static function felder(\Closure $datentyp): array
    {
        return [
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100)->placeholder('z. B. Kind in Klasse'),
            TagsInput::make('auswahlwerte')->label('Auswahlwerte')->placeholder('Wert eingeben, Enter')
                ->visible(fn (Get $get): bool => $datentyp($get) === Datentyp::Auswahl->value)->required(fn (Get $get): bool => $datentyp($get) === Datentyp::Auswahl->value),
            Select::make('recht_sehen')->label('Sichtbar für alle mit Recht')->required()
                ->options(fn (): array => DB::table('recht')->where('art', 'lesen')->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')->all())
                ->erlaeuterung('Wer dieses Recht hat, sieht das Merkmal in der Partneransicht. Für Heikles (z. B. Gesundheit) ein enges Recht wählen.'),
            Select::make('aufbewahrungsklasse')->label('Aufbewahrung')->required()
                ->options(fn (): array => DB::table('aufbewahrungsklasse')->orderBy('bezeichnung')->pluck('bezeichnung', 'schluessel')->all())
                ->erlaeuterung('Bestimmt, wann ein beendeter Wert gelöscht wird (Löschliste, 17.4).'),
            Toggle::make('im_portal')->label('Im Portal pflegbar')->inline(false)->erlaeuterung('Mitglieder können den Wert später selbst pflegen.'),
            Textarea::make('erlaeuterung')->label('Erläuterung (optional)')->rows(2)->columnSpanFull(),
        ];
    }
}
