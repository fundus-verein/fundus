<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vereinsleben;

use App\Dokumente\Eingangsweg;
use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Vereinsleben;
use App\Filament\Betragsfeld;
use App\Filament\Concerns\HatStichtag;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Seiten\Mitglieder\Partnerformular;
use App\Filament\Tabelle\Spalte;
use App\Filament\Zwischenablage;
use App\Inventar\Inventarnummer;
use App\Inventar\Inventarverzeichnis;
use App\Inventar\Verbleib;
use App\Kassenbuch\Betrag;
use App\Models\Inventargegenstand;
use App\Models\Partner;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Reiter „Inventar“ im Bereich Vereinsleben (Fachkonzept 10.15): das Inventarverzeichnis, wie es
 * an einem Stichtag war (Vorgabe heute). Standort, Verbleib und „überlassen an“ sind zeitabhängig,
 * deshalb gilt jede Änderung „ab einem Datum“, und der Verlauf bleibt sichtbar.
 *
 * Eigene Rechte „Inventar sehen“ und „Inventar pflegen“ (Entscheidung 18.11.2026), in der
 * Rechtematrix frei vergebbar.
 */
final class Inventarliste extends Listenseite
{
    use HatStichtag;
    use ZeigtZaehler;

    protected static ?string $cluster = Vereinsleben::class;

    protected static ?string $navigationLabel = 'Inventar';

    protected static ?string $title = 'Inventar';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'inventar';

    /** @var array<string, mixed>|null Filter in der Adresse (Links der Startseite) */
    #[Url]
    public ?array $tableFilters = null;

    public static function canAccess(): bool
    {
        return (Gate::allows(Recht::InventarSehen->value) || Gate::allows(Recht::InventarPflegen->value))
            && app(Inventarverzeichnis::class)->eingeschaltet();
    }

    public function getSubheading(): string
    {
        return 'Stand '.($this->stichtag === null ? 'heute' : 'am '.Anzeige::datum($this->stichtag))
            .' · Gegenstände im Eigentum des Vereins; Geschenke an die Schule sind Sachförderung und kein Inventar.';
    }

    /** Der Gegenstand bleibt im Bestand; nur wer ihn hat, steht als „gesperrte Person“ da (Art. 18) */
    protected function zeileFaelltWegBei(): array
    {
        return [];
    }

    public function table(Table $table): Table
    {
        $pflegen = Recht::InventarPflegen;
        $nummer = app(Inventarnummer::class);

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Inventargegenstand::zumStichtag($this->tag()))
            ->defaultSort('inventarnummer')
            ->recordAction('verlauf')
            ->columns([
                Spalte::nummer('inventarnummer', 'Nr.', Inventarnummer::class, stichtag: fn (): string => $this->tag())->sortable(),
                TextColumn::make('bezeichnung')->label('Gegenstand')->sortable()->searchable()->limit(34)
                    ->tooltip(fn (Inventargegenstand $record): ?string => mb_strlen($record->bezeichnung) > 34 ? $record->bezeichnung : null),
                Spalte::datum('anschaffungsdatum', 'Angeschafft')->sortable()->toggleable(isToggledHiddenByDefault: true)
                    ->url(fn (Inventargegenstand $record): ?string => Querverweise::buchung($record->buchung_id)),
                TextColumn::make('anschaffungswert')->label('Wert')->alignEnd()->sortable()
                    ->formatStateUsing(fn (string $state): string => Anzeige::euro($state)),
                // Standort unter dem Verbleib: sonst rollte die Liste bei 1280 px seitwärts (2.12.2026)
                ...Spalte::zweizeilig(
                    Spalte::status('verbleib', 'Verbleib')
                        ->color(fn (string $state): string => Verbleib::from($state)->farbe()),
                    Spalte::kurz('standort', 'Standort')->placeholder('–'),
                ),
                Spalte::partner('partnername', 'Bei / an')->limit(24),
                Spalte::datum('rueckgabe_bis', 'Rückgabe bis')
                    ->color(fn (Inventargegenstand $record): ?string => $record->rueckgabe_bis !== null && $record->rueckgabe_bis <= now()->toDateString() ? 'danger' : null),
                TextColumn::make('leihvertrag')->label('Leihvertrag')->placeholder('–')->limit(25)->toggleable(isToggledHiddenByDefault: true)
                    ->url(fn (Inventargegenstand $record): ?string => $record->leihvertrag_id !== null ? Querverweise::dokument($record->leihvertrag_id) : null),
                Spalte::datum('seit', 'Seit')->sortable(),
            ])
            ->filters([
                SelectFilter::make('verbleib')->label('Verbleib')
                    ->options([
                        'bestand' => 'im Bestand (ohne Abgänge)',
                        'beim_partner' => 'überlassen oder verliehen',
                        'rueckgabe' => 'Rückgabe fällig',
                        ...collect(Verbleib::cases())->mapWithKeys(fn (Verbleib $v): array => [$v->value => $v->value])->all(),
                    ])
                    ->default('bestand')
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'bestand' => $query->whereNotIn('verbleib', array_map(fn (Verbleib $v): string => $v->value, Verbleib::abgaenge())),
                        'beim_partner' => $query->whereIn('verbleib', [Verbleib::Ueberlassen->value, Verbleib::Verliehen->value]),
                        'rueckgabe' => $query->whereRaw(Inventargegenstand::RUECKGABE_FAELLIG, [now()->toDateString()]),
                        default => $query->where('verbleib', $data['value']),
                    }),
            ])
            ->recordActions([
                Action::make('verlauf')->label('Verlauf')->icon('heroicon-o-clock')->iconButton()
                    ->modalHeading(fn (Inventargegenstand $record): string => $nummer->anzeigen($record->inventarnummer).' '.$record->bezeichnung)
                    ->modalContent(fn (Inventargegenstand $record): View => self::verlaufAnsicht($record->id))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Schließen'),
                Action::make('ueberlassen')->label('Überlassen …')->icon('heroicon-o-arrow-right-circle')->iconButton()
                    ->visible(fn (Inventargegenstand $record): bool => ! Verbleib::from($record->verbleib)->istAbgang())
                    ->recht($pflegen, sonst: 'Überlassen oder verleihen')
                    ->modalHeading(fn (Inventargegenstand $record): string => 'Überlassen oder verleihen: '.$record->bezeichnung)
                    ->modalDescription('Überlassen = länger, meist mit Leihvertrag (z. B. an die Schule). Verliehen = kurz, z. B. an ein Mitglied für ein Fest.')
                    ->schema(fn (Inventargegenstand $record): array => self::ueberlassenFelder(app(Inventarverzeichnis::class)->leihvertraege($record->id), $record->id))
                    ->vorbelegen(fn (Inventargegenstand $record): array => [
                        'ab' => now()->toDateString(), 'verbleib' => Verbleib::Ueberlassen->value, 'partner_id' => $record->partner_id,
                        'standort' => $record->standort, 'leihvertrag_id' => $record->leihvertrag_id, 'eingangsweg' => Eingangsweg::Upload->value,
                    ])
                    ->modalSubmitActionLabel('Speichern')
                    ->action(fn (array $data, Inventargegenstand $record) => $this->ueberlassen([$record->id], $data)),
                Action::make('zuruecknehmen')->label('Zurücknehmen …')->icon('heroicon-o-arrow-uturn-left')->iconButton()
                    ->visible(fn (Inventargegenstand $record): bool => Verbleib::from($record->verbleib)->beimPartner())
                    ->recht($pflegen, sonst: 'Zurück beim Verein')
                    ->modalHeading(fn (Inventargegenstand $record): string => 'Zurück beim Verein: '.$record->bezeichnung)
                    ->schema(fn (Inventargegenstand $record): array => [
                        Grid::make(2)->schema([
                            Gueltigkeitsfelder::ab('Zurück ab'),
                            TextInput::make('standort')->label('Standort')->maxLength(200),
                        ]),
                        self::folge($record->id),
                        Gueltigkeitsfelder::anlass(),
                    ])
                    ->vorbelegen(['ab' => now()->toDateString()])
                    ->action(fn (array $data, Inventargegenstand $record) => $this->speichern(fn () => app(Inventarverzeichnis::class)->zuruecknehmen(
                        $record->id, (string) $data['ab'], $data['standort'] ?? null, self::folgeAus($data), $data['kommentar'] ?? null,
                    ))),
                // Bearbeiten-Aktionen sichtbar an der Zeile statt im ⋯-Menü (2.12.2026: Aktionen nicht verstecken), als
                // Symbole wie die übrigen Knöpfe der Zeile, damit sie einzeilig bleibt (UI-Leitbild: kompakt); Tooltip = Beschriftung, ohne Recht der Hinweis darauf
                ...array_map(fn (Action $aktion): Action => $aktion->iconButton()->tooltip($aktion->getTooltip() ?? $aktion->getLabel()), [
                    Action::make('standort')->label('Standort ändern ab …')->icon('heroicon-o-map-pin')->link()
                        ->recht($pflegen)
                        ->schema(fn (Inventargegenstand $record): array => [
                            Grid::make(2)->schema([
                                Gueltigkeitsfelder::ab(),
                                TextInput::make('standort')->label('Standort')->maxLength(200)->erlaeuterung('z. B. „Raum 104“, „Lager Hausmeister“'),
                            ]),
                            self::folge($record->id),
                            Gueltigkeitsfelder::anlass(),
                        ])
                        ->vorbelegen(fn (Inventargegenstand $record): array => ['ab' => now()->toDateString(), 'standort' => $record->standort])
                        ->action(fn (array $data, Inventargegenstand $record) => $this->speichern(fn () => app(Inventarverzeichnis::class)->standortAendern(
                            $record->id, (string) $data['ab'], $data['standort'] ?? null, self::folgeAus($data), $data['kommentar'] ?? null,
                        ))),
                    Action::make('abgang')->label('Abgang …')->icon('heroicon-o-archive-box-x-mark')->link()->color('danger')
                        ->recht($pflegen)
                        ->modalDescription('Ausgesondert, verkauft oder verschenkt. Danach ist der Gegenstand nicht mehr im Bestand. '
                            .'Einen Verkaufserlös bitte als Einnahme mit Sphäre im Kassenbuch buchen.')
                        ->schema(fn (Inventargegenstand $record): array => [
                            Grid::make(2)->schema([
                                Gueltigkeitsfelder::ab('Abgang am')->live(),
                                Select::make('art')->label('Art')->required()->live()
                                    ->options(collect(Verbleib::abgaenge())->mapWithKeys(fn (Verbleib $v): array => [$v->value => $v->value])->all()),
                                TextInput::make('beschluss')->label('Beschluss')->maxLength(100)
                                    ->erlaeuterung('Nummer oder Datum des Vorstandsbeschlusses. Pflicht ab der Wertgrenze des Vereins (Einstellung „Abgang mit Beschluss ab“).'),
                                Auswahlfeld::partner('empfaenger_id', 'An wen (optional)')
                                    ->visible(fn (Get $get): bool => in_array($get('art'), [Verbleib::Verkauft->value, Verbleib::Verschenkt->value], true)),
                            ]),
                            Begruendungsfeld::korrektur(null)->placeholder('z. B. defekt, Reparatur lohnt nicht'),
                            self::folge($record->id),
                        ])
                        ->vorbelegen(['ab' => now()->toDateString(), 'art' => Verbleib::Ausgesondert->value])
                        ->modalSubmitActionLabel('Abgang buchen')
                        ->action(fn (array $data, Inventargegenstand $record) => $this->speichern(fn () => app(Inventarverzeichnis::class)->abgang(
                            $record->id, (string) $data['ab'], Verbleib::from((string) $data['art']), (string) $data['begruendung'],
                            $data['beschluss'] ?? null, isset($data['empfaenger_id']) ? (int) $data['empfaenger_id'] : null, self::folgeAus($data),
                        ), 'Abgang gespeichert')),
                    Action::make('berichtigen')->label('Berichtigen')->icon('heroicon-o-pencil')->link()
                        ->recht($pflegen)
                        ->modalDescription('Für Tippfehler und falsch erfasste Angaben der Anschaffung. Braucht eine Begründung; der alte Stand bleibt im Änderungsprotokoll.')
                        ->schema([
                            Grid::make(2)->schema(self::ankerfelder()),
                            Begruendungsfeld::korrektur(null),
                        ])
                        ->vorbelegen(fn (Inventargegenstand $record): array => $record->only(['bezeichnung', 'anschaffungsdatum', 'anschaffungswert', 'buchung_id']))
                        ->action(fn (array $data, Inventargegenstand $record) => $this->speichern(fn () => app(Inventarverzeichnis::class)->berichtigen(
                            $record->id, (string) $data['bezeichnung'], (string) $data['anschaffungsdatum'], self::betrag($data['anschaffungswert']),
                            isset($data['buchung_id']) ? (int) $data['buchung_id'] : null, (string) $data['begruendung'],
                        ))),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('mehrereUeberlassen')->label('Überlassen …')->icon('heroicon-o-arrow-right-circle')
                    ->recht($pflegen)
                    ->modalHeading('Mehrere Gegenstände überlassen')
                    ->modalDescription('Zum Beispiel alle Spielgeräte mit einem Leihvertrag an die Schule. Ein neuer Leihvertrag hängt danach an jedem Gegenstand.')
                    ->schema(self::ueberlassenFelder([], null))
                    ->vorbelegen(['ab' => now()->toDateString(), 'verbleib' => Verbleib::Ueberlassen->value, 'eingangsweg' => Eingangsweg::Upload->value])
                    ->modalSubmitActionLabel('Speichern')
                    ->action(fn (array $data, Collection $records) => $this->ueberlassen(array_values(array_map(fn (mixed $id): int => (int) $id, $records->modelKeys())), $data))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->headerActions([
                $this->stichtagAktion('Leer = heute. Zeigt Standort und Verbleib, wie sie an diesem Tag waren.'),
                Action::make('drucken')->label('Verzeichnis drucken')->icon('heroicon-o-printer')->color('gray')
                    ->url(fn (): string => Inventarverzeichnisdruck::getUrl(['stichtag' => $this->tag()])),
                Action::make('aufnehmen')->label('Gegenstand aufnehmen')->icon('heroicon-o-plus')
                    ->recht($pflegen)
                    ->schema([
                        Grid::make(2)->schema([
                            ...self::ankerfelder(),
                            Gueltigkeitsfelder::ab('Im Verzeichnis ab')
                                ->erlaeuterung('Meist der Tag der Anschaffung. Bei Altbestand der Tag der Erfassung.'),
                            TextInput::make('standort')->label('Standort')->maxLength(200),
                        ]),
                    ])
                    ->vorbelegen(fn (array $arguments): array => [
                        'anschaffungsdatum' => $arguments['datum'] ?? now()->toDateString(),
                        'ab' => $arguments['datum'] ?? now()->toDateString(),
                        'anschaffungswert' => $arguments['betrag'] ?? null,
                        'buchung_id' => $arguments['buchung'] ?? null,
                        'bezeichnung' => $arguments['text'] ?? null,
                    ])
                    ->modalSubmitActionLabel('Aufnehmen')
                    ->action(function (array $data): void {
                        $id = null;
                        if ($this->regelnBeachten(function () use ($data, &$id): void {
                            $id = app(Inventarverzeichnis::class)->aufnehmen(
                                (string) $data['bezeichnung'], (string) $data['anschaffungsdatum'], self::betrag($data['anschaffungswert']),
                                isset($data['buchung_id']) ? (int) $data['buchung_id'] : null, (string) $data['ab'], $data['standort'] ?? null,
                            );
                        }) && $id !== null) {
                            $nr = (int) DB::table('inventargegenstand')->where('id', $id)->value('inventarnummer');
                            Notification::make()->success()->title('Aufgenommen als '.app(Inventarnummer::class)->anzeigen($nr))->send();
                        }
                    }),
            ])
            ->emptyStateHeading('Noch kein Inventar')
            ->emptyStateDescription('Gegenstände, die dem Verein gehören: Beamer, Spielgeräte, Pavillon … Ab der Wertgrenze schlägt die Startseite Anschaffungen aus dem Kassenbuch zur Aufnahme vor.'));
    }

    /**
     * Überlassen oder verleihen, für einen oder mehrere Gegenstände. Ein hochgeladener Leihvertrag
     * wird zuerst als Dokument am Gegenstand abgelegt (DMS-Kern), dann verweist der Zustand darauf.
     *
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $data
     */
    private function ueberlassen(array $ids, array $data): void
    {
        $verzeichnis = app(Inventarverzeichnis::class);
        $schritt = function (?int $leihvertrag) use ($ids, $data, $verzeichnis): void {
            DB::transaction(function () use ($ids, $data, $verzeichnis, $leihvertrag): void {
                foreach ($ids as $id) {
                    $verzeichnis->ueberlassen(
                        $id, (string) $data['ab'], Verbleib::from((string) $data['verbleib']), (int) $data['partner_id'],
                        $data['standort'] ?? null, $leihvertrag, ($data['rueckgabe_bis'] ?? null) ?: null,
                        // Mehrere auf einmal: Der Dialog kann nicht je Gegenstand fragen; spätere Einträge bleiben (wie Massenänderungen)
                        self::folgeAus($data) ?? Folgezustaende::Erhalten, $data['kommentar'] ?? null,
                    );
                }
            });
        };

        if (($data['datei'] ?? null) !== null) {
            Zwischenablage::mitDatei($data, fn (string $pfad, string $name) => $this->speichern(function () use ($pfad, $name, $data, $ids, $verzeichnis, $schritt): void {
                DB::transaction(function () use ($pfad, $name, $data, $ids, $verzeichnis, $schritt): void {
                    $dokument = $verzeichnis->leihvertragAblegen(
                        $pfad, $name, (string) ($data['titel'] ?? 'Leihvertrag'), Eingangsweg::from((string) $data['eingangsweg']),
                        (string) $data['ab'], $ids, (int) $data['partner_id'],
                    );
                    $schritt($dokument);
                });
            }));

            return;
        }

        $this->speichern(fn () => $schritt(isset($data['leihvertrag_id']) && $data['leihvertrag_id'] !== '' ? (int) $data['leihvertrag_id'] : null));
    }

    /**
     * @param  array<int, string>  $leihvertraege  vorhandene Leihverträge am Gegenstand
     * @param  int|null  $id  der Gegenstand; null bei mehreren (dann keine Frage nach späteren Einträgen)
     * @return list<Component|Field>
     */
    private static function ueberlassenFelder(array $leihvertraege, ?int $id): array
    {
        return [
            Grid::make(2)->schema([
                Gueltigkeitsfelder::ab('Ab'),
                Select::make('verbleib')->label('Art')->required()->live()
                    ->options([Verbleib::Ueberlassen->value => 'überlassen (Leihvertrag)', Verbleib::Verliehen->value => 'verliehen (kurz)']),
                Auswahlfeld::partner('partner_id', 'An')->required(),
                TextInput::make('standort')->label('Standort dort')->maxLength(200),
                DatePicker::make('rueckgabe_bis')->label('Rückgabe bis')
                    ->erlaeuterung('Vereinbartes Ende. Ist es erreicht, erscheint der Gegenstand auf der Startseite unter „Rückgabe fällig“.'),
                Select::make('leihvertrag_id')->label('Vorhandener Leihvertrag')->options($leihvertraege)
                    ->visible($leihvertraege !== []),
            ]),
            Grid::make(2)->schema([
                Zwischenablage::feld()->label('Neuer Leihvertrag (Scan oder PDF, optional)')->live(),
                TextInput::make('titel')->label('Titel des Vertrags')->maxLength(200)->placeholder('z. B. Leihvertrag Spielgeräte Grundschule 2026')
                    ->required(fn (Get $get): bool => $get('datei') !== null && $get('datei') !== []),
                Select::make('eingangsweg')->label('Vertrag liegt vor als')
                    ->options([Eingangsweg::Upload->value => 'Datei (Upload)', Eingangsweg::Scan->value => 'Papier, gescannt']),
            ])->visible(fn (Get $get): bool => $get('verbleib') === Verbleib::Ueberlassen->value),
            self::folge($id),
            Gueltigkeitsfelder::anlass(),
        ];
    }

    /** @return list<Field> */
    private static function ankerfelder(): array
    {
        return [
            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(200)->placeholder('z. B. Beamer Epson EB-W51'),
            DatePicker::make('anschaffungsdatum')->label('Angeschafft am')->required(),
            Betragsfeld::make('anschaffungswert', 'Anschaffungswert', mindestens: '0.00')->required(),
            TextInput::make('buchung_id')->label('Buchung Nr. (optional)')->integer()->minValue(1)
                ->rule('exists:buchung,id')
                ->erlaeuterung('Die Buchung der Anschaffung im Kassenbuch („angeschafft durch“). Leer z. B. bei Altbestand.'),
        ];
    }

    /**
     * Frage nach schon eingetragenen späteren Zuständen (z. B. die Rückgabe ist schon erfasst), nur
     * wenn es sie nach dem gewählten Datum gibt (wie im Partnerformular, Fachkonzept 5.3).
     */
    private static function folge(?int $id): Radio
    {
        return Gueltigkeitsfelder::folge(fn (string $ab): array => $id === null ? [] : array_values(array_map(
            fn (\stdClass $z): array => ['ab' => $z->ab, 'text' => trim($z->verbleib.' '.($z->standort ?? ''))],
            array_filter(app(Inventarverzeichnis::class)->verlauf($id), fn (\stdClass $z): bool => $z->ab > $ab),
        )));
    }

    /** @param  array<string, mixed>  $data */
    private static function folgeAus(array $data): ?Folgezustaende
    {
        return Gueltigkeitsfelder::folgeAus(isset($data['folge']) ? (string) $data['folge'] : null);
    }

    /** „529,00“ oder „529.5“ → „529.50“ */
    private static function betrag(mixed $eingabe): string
    {
        return Betrag::pruefen((string) $eingabe);   // Betragsfeld liefert schon „529.00“
    }

    /** Inhalt des Fensters „Verlauf“: alle Zustände mit Zeitraum */
    public static function verlaufAnsicht(int $id): View
    {
        $zustaende = DB::select(
            'select z.*, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis, d.titel as leihvertrag
               from inventargegenstand_zustand z
               left join dokument d on d.id = z.leihvertrag_id
              where z.inventargegenstand_id = ?
              order by lower(z.gueltig) desc',
            [$id],
        );
        $namen = Partner::zumStichtag(now()->toDateString())
            ->whereIn('partner.id', array_filter(array_map(fn (\stdClass $z): ?int => $z->partner_id, $zustaende)))
            ->pluck('anzeigename', 'id')->all();

        return view('filament.seiten.inventar-verlauf', ['zustaende' => $zustaende, 'namen' => $namen, 'heute' => now()->toDateString()]);
    }
}
