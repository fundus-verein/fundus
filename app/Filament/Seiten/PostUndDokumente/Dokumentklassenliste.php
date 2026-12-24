<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Dokumente\Dokumentklassen;
use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Reitergruppe;
use App\Filament\Tabelle\Spalte;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reiter „Dokumentklassen“ (Fachkonzept 11.7, 5.4.13): Klassifizierungskatalog des Vereins.
 *
 * Die Klasse bestimmt, wer ein Dokument sieht und wie lange es aufbewahrt wird. Darum ändert sie nur,
 * wer Vereinsparameter ändern darf (5.12). Die Aufbewahrung kann nur länger werden; das prüft die
 * Datenbank, damit die Löschliste nie Unterlagen vor Ablauf der gesetzlichen Frist freigibt.
 */
final class Dokumentklassenliste extends Listenseite
{
    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'Dokumentklassen';

    protected static ?string $title = 'Dokumentklassen';

    protected static ?int $navigationSort = 9;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'dokumentklassen';

    protected static array $rechte = [Recht::DokumenteBearbeiten, Recht::VereinsparameterAendern];

    public function table(Table $table): Table
    {
        $pflegen = Recht::VereinsparameterAendern;

        return $this->mitSpaltenfiltern($table
            ->records(function (): Collection {
                $stichwoerter = app(Dokumentklassen::class)->stichwoerter();

                return collect(app(Dokumentklassen::class)->alle())
                    ->mapWithKeys(fn (\stdClass $d): array => [$d->schluessel => [...(array) $d, 'stichwoerter' => $stichwoerter[$d->schluessel] ?? []]]);
            })
            ->columns([
                TextColumn::make('bezeichnung')->label('Bezeichnung')->wrap()
                    ->description(fn (array $record): ?string => match (true) {
                        (bool) $record['fest'] => 'von Fundus genutzt',
                        (bool) $record['nur_ordnung'] => 'Ordnungsklasse (Schlagwort)',
                        default => null,
                    }),
                TextColumn::make('bereich')->label('Bereich'),
                TextColumn::make('recht_bezeichnung')->label('Sehen mit Recht')->wrap(),
                TextColumn::make('klasse_bezeichnung')->label('Aufbewahrung')->wrap()
                    ->description(fn (array $record): string => self::frist($record)),
                TextColumn::make('stichwortliste')->label('Stichwörter')->wrap()
                    ->state(fn (array $record): string => self::stichwortliste($record))
                    ->tooltip('Steht eines dieser Wörter oben im gelesenen Text, schlägt Fundus beim Einordnen die Klasse vor. Die lernende Erkennung nimmt sie als Beispiele.'),
                Spalte::janein('extern_ausgeschlossen', 'Nicht extern'),
                Spalte::janein('aktiv', 'Aktiv'),
            ])
            ->recordActions([
                Action::make('aendern')->label('Ändern')->icon('heroicon-o-pencil')->link()
                    ->recht($pflegen)
                    ->modalDescription('Gilt für alle Dokumente dieser Klasse, auch die schon abgelegten. Frühere Stände zeigt das Änderungsprotokoll.')
                    ->schema(fn (array $record): array => [
                        // Eine Ordnungsklasse hat weder Recht noch Frist (18.12.2026)
                        ...($record['nur_ordnung'] ? [Grid::make(2)->schema([
                            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
                            TextInput::make('bereich')->label('Bereich')->required()->maxLength(50),
                        ])] : $this->felder($record)),
                        Toggle::make('aktiv')->label('aktiv (beim Einordnen angeboten)')
                            ->disabled((bool) $record['fest'])
                            ->erlaeuterung($record['fest'] ? 'Fundus legt selbst Dokumente dieser Klasse an; sie bleibt aktiv.' : null),
                        Gueltigkeitsfelder::anlass(),
                    ])
                    ->vorbelegen(fn (array $record): array => $record)
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Dokumentklassen::class)->aendern(
                        (string) $record['schluessel'],
                        [...($record['nur_ordnung'] ? ['bezeichnung' => (string) $data['bezeichnung'], 'bereich' => (string) $data['bereich']] : self::werte($data)),
                            ...($record['fest'] ? [] : ['aktiv' => (bool) ($data['aktiv'] ?? true)])],
                        $data['kommentar'] ?? null,
                    ))),
                Action::make('stichwoerter')->label('Stichwörter')->modalSubmitActionLabel('Speichern')->icon('heroicon-o-key')->link()
                    ->recht($pflegen)
                    // Die Erkennung schlägt nur Hauptklassen vor; Ordnungsklassen setzt ein Mensch
                    ->hidden(fn (array $record): bool => (bool) $record['nur_ordnung'])
                    ->modalHeading(fn (array $record): string => 'Stichwörter: '.$record['bezeichnung'])
                    ->modalDescription('Groß- und Kleinschreibung, Leerzeichen und Satzzeichen spielen keine Rolle. Abgeschaltete Stichwörter bleiben erhalten und lassen sich wieder einschalten.')
                    ->schema(fn (array $record): array => [
                        CheckboxList::make('aktiv')->label('Vorhandene Stichwörter (angehakt = aktiv)')->columns(2)
                            ->options(array_column($record['stichwoerter'], 'stichwort', 'id'))
                            ->visible($record['stichwoerter'] !== []),
                        TagsInput::make('neu')->label('Neue Stichwörter')->placeholder('Wort oder Wendung, Eingabe mit ↵')
                            ->erlaeuterung('Wie es auf dem Vordruck steht, z. B. „Antrag auf Mitgliedschaft“. Mindestens vier Buchstaben oder Ziffern.'),
                        Gueltigkeitsfelder::anlass(),
                    ])
                    ->vorbelegen(fn (array $record): array => ['aktiv' => array_values(array_map(fn (array $w): int => $w['id'],
                        array_filter($record['stichwoerter'], fn (array $w): bool => $w['aktiv']))), 'neu' => []])
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => app(Dokumentklassen::class)->stichwoerterPflegen(
                        (string) $record['schluessel'],
                        array_map(intval(...), array_values((array) ($data['aktiv'] ?? []))),
                        array_map(strval(...), array_values((array) ($data['neu'] ?? []))),
                        $data['kommentar'] ?? null,
                    ))),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Dokumentklasse anlegen')->icon('heroicon-o-plus')
                    ->recht($pflegen)
                    ->schema(fn (): array => $this->felder(null))
                    ->vorbelegen(['recht_sehen' => Recht::DokumenteBearbeiten->value, 'aufbewahrungsklasse' => 'geschaeftsbrief', 'extern_ausgeschlossen' => false])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Dokumentklassen::class)->anlegen(
                        (string) $data['bezeichnung'], (string) $data['bereich'], (string) $data['recht_sehen'],
                        (string) $data['aufbewahrungsklasse'], (bool) ($data['extern_ausgeschlossen'] ?? false),
                    ))),
                // Reines Schlagwort ohne Recht und Frist, z. B. eine Klasse 5a oder „Schulfest 2027“ (18.12.2026,
                // Entscheidung „Mehrere Klassen je Dokument“): Es ordnet nur und ändert nichts an Sehen und Aufbewahren
                Action::make('ordnungsklasse')->label('Ordnungsklasse anlegen')->icon('heroicon-o-hashtag')->color('gray')
                    ->recht($pflegen)
                    ->modalDescription('Ein Schlagwort zum Ordnen und Filtern, ohne Recht und Aufbewahrungsfrist. Es kommt nur als weitere Klasse an ein Dokument, nie als Hauptklasse.')
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
                        TextInput::make('bereich')->label('Bereich')->required()->maxLength(50)->default('Ordnung'),
                    ])])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Dokumentklassen::class)->ordnungsklasseAnlegen(
                        (string) $data['bezeichnung'], (string) $data['bereich'],
                    ))),
            ])
            ->paginated(false));
    }

    /**
     * @param  array<string, mixed>|null  $record  beim Ändern die Klasse, damit nur gleich lange oder längere Klassen zur Wahl stehen
     * @return list<Component|Field>
     */
    private function felder(?array $record): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
                TextInput::make('bereich')->label('Bereich')->required()->maxLength(50)
                    ->datalist(fn (): array => DB::table('dokumentklasse')->distinct()->orderBy('bereich')->pluck('bereich')->all()),
                Select::make('recht_sehen')->label('Sehen darf, wer dieses Recht hat')->required()
                    ->options(fn (): array => DB::table('recht')->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')->all()),
                Select::make('aufbewahrungsklasse')->label('Aufbewahrung')->required()
                    ->options(fn (): array => self::klassen($record === null ? null : (string) $record['aufbewahrungsklasse']))
                    ->erlaeuterung('Nur gleich lange oder längere Fristen; die gesetzliche Frist darf nie unterschritten werden.'),
            ]),
            Toggle::make('extern_ausgeschlossen')->label('nicht auf die externe Ablage spiegeln (z. B. Bankunterlagen)'),
        ];
    }

    /**
     * @param  string|null  $bisher  beim Ändern die bisherige Klasse
     * @return array<string, string>
     */
    private static function klassen(?string $bisher): array
    {
        $zeilen = DB::select(
            'select k.schluessel, k.bezeichnung, k.frist_monate, k.beginn from aufbewahrungsklasse k
              where ?::text is null or aufbewahrung_nicht_kuerzer(?::text, k.schluessel)
              order by k.frist_monate nulls last, k.bezeichnung',
            [$bisher, $bisher],
        );

        $klassen = [];
        foreach ($zeilen as $k) {
            $klassen[(string) $k->schluessel] = $k->bezeichnung.' ('.self::frist((array) $k).')';
        }

        return $klassen;
    }

    /**
     * Aktive Stichwörter, abgeschaltete nur gezählt, damit die Spalte schmal bleibt.
     *
     * @param  array<string, mixed>  $record
     */
    private static function stichwortliste(array $record): string
    {
        /** @var list<array{id: int, stichwort: string, aktiv: bool}> $woerter */
        $woerter = $record['stichwoerter'] ?? [];
        $aktiv = array_column(array_filter($woerter, fn (array $w): bool => $w['aktiv']), 'stichwort');
        $aus = count($woerter) - count($aktiv);

        return trim(implode(', ', $aktiv).($aus > 0 ? " (+{$aus} abgeschaltet)" : ''));
    }

    /** @param  array<string, mixed>  $record */
    private static function frist(array $record): string
    {
        if ($record['frist_monate'] === null) {
            return 'dauerhaft';
        }
        $monate = (int) $record['frist_monate'];
        $dauer = $monate % 12 === 0 ? ($monate / 12).' Jahre' : $monate.' Monate';

        return $dauer.' ab '.($record['beginn'] === 'Eingang' ? 'Eingang' : 'Jahresende');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function werte(array $data): array
    {
        return [
            'bezeichnung' => (string) $data['bezeichnung'],
            'bereich' => (string) $data['bereich'],
            'recht_sehen' => (string) $data['recht_sehen'],
            'aufbewahrungsklasse' => (string) $data['aufbewahrungsklasse'],
            'extern_ausgeschlossen' => (bool) ($data['extern_ausgeschlossen'] ?? false),
        ];
    }
}
