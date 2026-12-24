<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Dokumente\Sichtbarkeit;
use App\Filament\Auswahlfeld;
use App\Filament\Bankfelder;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Concerns\ZeigtDokument;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Dokumentvorschau;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Rechtehinweis;
use App\Filament\Tabelle\Spalte;
use App\Filament\Tastatur;
use App\Filament\Zwischenablage;
use App\Kassenbuch\Belegabgleich;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Belegzuordnung;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Rechnungszahlung;
use App\Models\Beleg;
use App\Models\Dokument;
use App\Protokoll\Zugriffe;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/**
 * Reiter „Belege“ im Bereich Beiträge & Lastschrift (Fachkonzept 10.6): alle Belege mit Nummer, Art und
 * Zustand, als Arbeitsliste „ohne Buchung“ und „Bestätigung fehlt“.
 *
 * Die Kasse legt Belege an (mit Datei oder nur mit Ablageort) und verknüpft sie im Reiter
 * Kassenbuch mit Buchungen. Einen Eigenbeleg bestätigt eine zweite Person mit dem Recht
 * „Eigenbeleg bestätigen“ (I63); wer nur dieses Recht hat, sieht hier nur Eigenbelege.
 */
final class Belegliste extends Listenseite
{
    use ZeigtDokument;
    use ZeigtZaehler;

    /** Filterwert „zu erledigen“: ohne Buchung oder Bestätigung fehlt (Vorgabe beim Öffnen) */
    private const ZU_ERLEDIGEN = 'zu_erledigen';

    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Belege';

    protected static ?string $title = 'Belege';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'belege';

    /**
     * Filter in der Adresse, damit Links (z. B. die Arbeitslisten der Startseite) eine
     * gefilterte Liste öffnen und sich eine Ansicht als Lesezeichen merken lässt.
     *
     * @var array<string, mixed>|null
     */
    #[Url]
    public ?array $tableFilters = null;

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen, Recht::EigenbelegBestaetigen];

    public function table(Table $table): Table
    {
        $buchen = Recht::KassenbuchBuchen;
        $bestaetigen = Recht::EigenbelegBestaetigen;
        $aenderbar = fn (Beleg $record): bool => ! in_array($record->zustand, [Beleg::STORNIERT, Beleg::ERSETZT], true);

        return $this->mitSpaltenfiltern($table
            ->query(function (): Builder {
                $query = Beleg::liste();
                if (! Gate::allows(Recht::KassenbuchEinzelnSehen->value)) {
                    $query->where('beleg.belegart', Belege::EIGENBELEG);
                }

                return $query;
            })
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('beleg.geschaeftsjahr_id')->orderByDesc('beleg.belegnummer'))
            // Die Suche oben geht über alle Angaben, Wort für Wort, wie die Belegauswahl (23.11.2026)
            ->searchUsing(fn (Builder $query, string $search) => Belege::suchen($query, $search, 'beleg'))
            ->columns([
                // Zweizeilig, damit die Belegliste auf 1280 px passt (24.11.2026); unten je die Nebenangabe
                ...Spalte::zweizeilig(
                    TextColumn::make('belegnummer')->label('Nr.')->searchable()->sortable(),
                    Spalte::datum('belegdatum', 'Datum')->sortable(),
                ),
                ...Spalte::zweizeilig(
                    Spalte::kurz('art', 'Art'),
                    TextColumn::make('ablage')->label('Ablage')
                        ->state(fn (Beleg $record): string => implode(', ', array_filter([
                            $record->version_id !== null ? 'Datei' : null, $record->ablageort,
                        ])) ?: '–')
                        // „Datei“ öffnet im Fundus-Betrachter statt roh im neuen Tab (4.12.2026, B1). Als Link im Text, weil die
                        // untere Zeile einer zweizeiligen Spalte keine Aktion tragen kann (Spalte::zweizeilig)
                        ->formatStateUsing(fn (string $state, Beleg $record): HtmlString => new HtmlString($record->version_id === null || $record->dokument_id === null
                            ? e($state)
                            : (string) preg_replace('/^Datei/', '<a href="'.e(route('filament.verwaltung.dokument.herunterladen', ['version' => $record->version_id])).'" '
                                .Dokumentvorschau::klick($record->dokument_id).' style="text-decoration: underline;">Datei</a>', e($state))))
                        ->html(),
                ),
                ...Spalte::zweizeilig(
                    Spalte::kurz('aussteller', 'Aussteller', '20rem')->searchable(),
                    Spalte::kurz('beschreibung', 'Informationen')->searchable(),
                ),
                Spalte::geld('betrag', 'Betrag'),
                ...Spalte::zweizeilig(
                    Spalte::status('zustand', 'Stand')
                        ->color(fn (string $state): string => match ($state) {
                            Beleg::VERKNUEPFT => 'success',
                            Beleg::UEBERWIESEN => 'info',
                            Beleg::UNBESTAETIGT => 'warning',
                            Beleg::STORNIERT => 'danger',
                            default => 'gray',
                        })
                        ->tooltip(fn (Beleg $record): ?string => ($record->ersetzt_durch_nummer !== null ? 'ersetzt durch Beleg '.$record->ersetzt_durch_nummer : null)
                            ?? $record->storno_grund
                            ?? ($record->ohne_zweitfreigabe ? 'ohne Zweitfreigabe (Nachkontrolle)' : $record->eigenbeleg_begruendung)),
                    TextColumn::make('buchungen')->label('Buchungen')->placeholder('–')
                        ->url(fn (Beleg $record): ?string => match (true) {
                            $record->buchungen === null => null,
                            $record->einzige_buchung_id !== null => Querverweise::buchung($record->einzige_buchung_id),
                            default => Querverweise::buchungenZumBeleg($record->id),
                        }),
                ),
            ])
            ->filters([
                Querverweise::nurEintrag('nr', 'Beleg (interne Nr.)', 'beleg.id',
                    fn (int $nr): string => 'Nur Beleg '.(DB::table('beleg')->where('id', $nr)->value('belegnummer') ?? $nr)),
                // Vorbelegt „zu erledigen“ (24.11.2026): ohne Buchung oder Bestätigung fehlt, nicht storniert; das × am Chip
                // zeigt alle. Links mit eigenen Filtern setzen die Vorgabe außer Kraft; „Ansehen“ findet jeden Beleg.
                SelectFilter::make('zustand')->label('Stand')
                    ->options([self::ZU_ERLEDIGEN => 'zu erledigen', Beleg::OFFEN => 'ohne Buchung', Beleg::UEBERWIESEN => 'überwiesen', Beleg::UNBESTAETIGT => 'Bestätigung fehlt',
                        Beleg::STORNIERT => 'storniert', Beleg::ERSETZT => 'ersetzt'])
                    ->default(self::ZU_ERLEDIGEN)->excludeWhenResolvingRecord()
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        self::ZU_ERLEDIGEN => $query->whereNull('beleg.storniert_am')->where(fn (Builder $query): Builder => $query
                            ->where(fn (Builder $query): Builder => self::ohneBuchung($query))
                            ->orWhere(fn (Builder $query): Builder => self::unbestaetigt($query))),
                        Beleg::OFFEN => self::ohneBuchung($query->whereNull('beleg.storniert_am')),
                        Beleg::UEBERWIESEN => self::ohneBuchung($query->whereNull('beleg.storniert_am')->whereNotNull('beleg.bezahlt_am')),
                        Beleg::UNBESTAETIGT => self::unbestaetigt($query->whereNull('beleg.storniert_am')),
                        Beleg::STORNIERT => $query->whereNotNull('beleg.storniert_am'),
                        Beleg::ERSETZT => $query->whereNotNull('beleg.ersetzt_durch'),
                        default => $query,
                    }),
                SelectFilter::make('belegart')->label('Art')
                    ->options(fn (): array => self::belegarten(mitEigenbeleg: true)),
                SelectFilter::make('geschaeftsjahr_id')->label('Geschäftsjahr')
                    ->options(fn (): array => DB::table('geschaeftsjahr')->orderByDesc('zeitraum')->pluck('bezeichnung', 'id')->all()),
            ])
            ->recordActions([
                // Passenden Kontoumsatz finden und gleich buchen oder mit seiner Buchung verknüpfen (10.6.1).
                // Ohne Fenster „Ansehen“ öffnet Enter auf der markierten Zeile den nächsten Schritt: zuordnen bzw. bestätigen (Tastatur)
                Tastatur::markieren(Action::make('umsatz'), 'oeffnen')->label('Umsatz zuordnen')->icon('heroicon-o-link')->iconButton()
                    ->visible(fn (Beleg $record): bool => in_array($record->zustand, [Beleg::OFFEN, Beleg::UEBERWIESEN], true) && $record->betrag !== null)
                    ->recht($buchen, sonst: 'Umsatz zuordnen')
                    ->modalDescription(fn (Beleg $record): string => 'Beleg '.$record->belegnummer.': '.Anzeige::euro($record->betrag)
                        .'. Ist der Umsatz schon gebucht, wird der Beleg mit dieser Buchung verknüpft; sonst entsteht eine Buchung mit der gewählten Kategorie.')
                    ->schema(fn (Beleg $record): array => [
                        Select::make('umsatz_id')->label('Kontoumsatz')->required()
                            ->options(self::trefferauswahl(app(Belegabgleich::class)->umsaetzeZumBeleg($record->id)))
                            ->erlaeuterung('Gesucht wird nach Betrag und Zeitraum; Rechnungsnummer, IBAN und Name im Umsatz zählen dazu.'),
                        Select::make('kategorie_id')->label('Kategorie (nur bei offenem Umsatz)')
                            ->options(fn (): array => Kassenbuchformular::kategorien($record->belegdatum))->searchable()
                            ->hint(fn (Get $get): ?string => $get('kategorie_id') !== null && (int) $get('kategorie_id') === $this->kategorieVorschlag($record) ? Belegerkennung::QUELLEN['vorgeschichte'] : null),
                    ])
                    ->vorbelegen(fn (Beleg $record): array => [
                        'umsatz_id' => app(Belegabgleich::class)->umsaetzeZumBeleg($record->id)[0]['id'] ?? null,
                        'kategorie_id' => $this->kategorieVorschlag($record),
                    ])
                    ->modalSubmitActionLabel('Zuordnen')
                    ->action(fn (array $data, Beleg $record) => $this->speichern(fn () => app(Belegzuordnung::class)->zuordnen(
                        $record->id, (int) $data['umsatz_id'], ($data['kategorie_id'] ?? null) === null ? null : (int) $data['kategorie_id'],
                    ), 'Zugeordnet')),
                // Ein Beleg für viele Buchungen, vor allem der Kontoauszug als PDF (10.7 Schritt 4, 23.11.2026)
                Action::make('buchungen')->label('Buchungen zuordnen')->icon('heroicon-o-queue-list')->iconButton()
                    ->visible($aenderbar)
                    ->recht($buchen, sonst: 'Buchungen zuordnen')
                    ->modalWidth(Dialogbreite::NORMAL)
                    ->modalDescription(fn (Beleg $record): string => 'Beleg '.$record->belegnummer.' ('.$record->art.'). '
                        .($record->belegart === 'kontoauszug'
                            ? 'Vorausgewählt sind alle Buchungen des Kontos im Zeitraum des Auszugs, die ihn noch nicht haben.'
                            : 'Konto und Zeitraum eingrenzen, dann die Buchungen anhaken.'))
                    ->schema(fn (Beleg $record): array => [
                        Grid::make(3)->schema([
                            Select::make('geldkonto_id')->label('Konto')->placeholder('alle Konten')
                                ->options(fn (): array => Kassenbuchformular::geldkonten())
                                ->live()->afterStateUpdated(fn (Get $get, Set $set) => self::auswahlErneuern($record, $get, $set)),
                            DatePicker::make('von')->label('Von')->required()
                                ->live()->afterStateUpdated(fn (Get $get, Set $set) => self::auswahlErneuern($record, $get, $set)),
                            DatePicker::make('bis')->label('Bis')->required()
                                ->live()->afterStateUpdated(fn (Get $get, Set $set) => self::auswahlErneuern($record, $get, $set)),
                        ]),
                        CheckboxList::make('buchung_ids')->label('Buchungen')->required()->bulkToggleable()
                            ->options(fn (Get $get): array => self::buchungsauswahl($record, $get))
                            // Die Liste rollt, nicht der Dialog (1366×768)
                            ->extraAttributes(['style' => 'max-height: 22rem; overflow-y: auto; padding: 0.25rem'])
                            ->hidden(fn (Get $get): bool => self::buchungsauswahl($record, $get) === []),
                        Text::make('Im Zeitraum gibt es keine Buchung mehr, die diesen Beleg noch nicht hat.')
                            ->visible(fn (Get $get): bool => self::buchungsauswahl($record, $get) === []),
                    ])
                    ->vorbelegen(fn (Beleg $record): array => self::buchungsvorbelegung($record))
                    ->modalSubmitActionLabel('Zuordnen')
                    ->action(fn (array $data, Beleg $record) => $this->speichern(function () use ($data, $record): void {
                        if (($data['buchung_ids'] ?? []) === []) {
                            Notification::make()->warning()->title('Keine Buchung gewählt')->send();

                            return;
                        }
                        $neu = app(Belege::class)->verknuepfenAlle([$record->id], array_map(intval(...), $data['buchung_ids']));
                        Notification::make()->success()->title($neu === 1 ? '1 Buchung zugeordnet' : "{$neu} Buchungen zugeordnet")->send();
                    }, null)),
                // Als Symbol, damit die Knöpfe in einer Zeile bleiben (1280 px, 24.11.2026)
                Tastatur::markieren(Action::make('bestaetigen'), 'oeffnen')->label('Bestätigen')->icon('heroicon-o-check-badge')->iconButton()->color('warning')
                    ->visible(fn (Beleg $record): bool => $record->zustand === Beleg::UNBESTAETIGT)
                    ->disabled(fn (Beleg $record): bool => ! Gate::allows($bestaetigen->value) || $record->angelegt_von === auth()->id())
                    ->tooltip(fn (Beleg $record): ?string => $record->angelegt_von === auth()->id()
                        ? 'Den eigenen Eigenbeleg bestätigt eine zweite Person.'
                        : Rechtehinweis::hinweis($bestaetigen)())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Beleg $record): string => 'Eigenbeleg '.$record->belegnummer.' bestätigen')
                    ->modalDescription(fn (Beleg $record): string => sprintf(
                        '%s, %s, %s. Begründung: %s',
                        $record->aussteller, Anzeige::datum($record->belegdatum),
                        Anzeige::euro($record->betrag), $record->eigenbeleg_begruendung,
                    ))
                    ->action(fn (Beleg $record) => $this->speichern(fn () => app(Belege::class)->eigenbelegBestaetigen($record->id), 'Bestätigt'))
                    ->modalSubmitActionLabel('Bestätigen'),
                // Rechnung per GiroCode bezahlen (10.6.2, 2.12.2026); ohne Vier-Augen-Freigabe, die Bank fragt ihre TAN
                Action::make('bezahlen')->label('Bezahlen')->icon('heroicon-o-qr-code')->iconButton()
                    ->visible(fn (Beleg $record): bool => in_array($record->zustand, [Beleg::OFFEN, Beleg::UEBERWIESEN], true) && $record->iban_verschluesselt !== null)
                    ->recht($buchen, sonst: 'Bezahlen')
                    ->modalHeading(fn (Beleg $record): string => 'Beleg '.$record->belegnummer.' bezahlen')
                    ->modalWidth(Dialogbreite::SCHMAL)
                    ->modalContent(function (Beleg $record): View {
                        Zugriffe::ansicht((int) auth()->id(), 'GiroCode zu Beleg '.$record->belegnummer);

                        return view('filament.teile.girocode-zahlung', ['zahlung' => app(Rechnungszahlung::class)->fuerBeleg($record->id)]);
                    })
                    ->modalSubmitAction(fn (Action $action, Beleg $record) => $record->bezahlt_am === null ? $action->label('Als bezahlt kennzeichnen') : false)
                    ->modalCancelActionLabel('Schließen')
                    ->action(fn (Beleg $record) => $this->speichern(fn () => app(Belege::class)->bezahltKennzeichnen($record->id), 'Als bezahlt gekennzeichnet')),
                ActionGroup::make([
                    Action::make('berichtigen')->label('Berichtigen')->icon('heroicon-o-pencil')->link()
                        ->visible($aenderbar)
                        ->recht($buchen)
                        ->modalDescription('Nach dem Festschreiben der Buchung lassen sich nur noch Ablageort und Informationen ändern.')
                        ->schema(fn (Beleg $record): array => [
                            DatePicker::make('belegdatum')->label('Belegdatum')->required(),
                            TextInput::make('aussteller')->label('Aussteller')->maxLength(200),
                            Kassenbuchformular::betragFeld('betrag', 'Betrag in €', nullErlaubt: false)->required(false),
                            TextInput::make('ablageort')->label('Ablageort (Papier)')->maxLength(200),
                            // Zum Bezahlen per GiroCode nachtragen (10.6.2, 2.12.2026)
                            TextInput::make('rechnungsnummer')->label('Rechnungsnummer')->maxLength(100),
                            TextInput::make('zahlungsreferenz')->label('Zahlungsreferenz')->maxLength(140),
                            Bankfelder::iban(label: 'IBAN des Empfängers'),
                            self::beschreibungFeld(),
                            // Nur die Informationen zum Beleg ändern braucht keine Begründung (23.11.2026)
                            Begruendungsfeld::korrektur(null)
                                ->required(fn (Get $get): bool => self::berichtigungsangaben([
                                    'belegdatum' => $get('belegdatum'), 'aussteller' => $get('aussteller'),
                                    'betrag' => $get('betrag'), 'ablageort' => $get('ablageort'), 'rechnungsnummer' => $get('rechnungsnummer'),
                                    'zahlungsreferenz' => $get('zahlungsreferenz'), 'iban' => $get('iban'),
                                ], $record) !== [])
                                ->erlaeuterung('Pflicht bei jeder Korrektur außer an den Informationen zum Beleg.'),
                        ])
                        ->vorbelegen(fn (Beleg $record): array => [
                            'belegdatum' => $record->belegdatum,
                            'aussteller' => $record->aussteller,
                            'betrag' => $record->betrag,
                            'ablageort' => $record->ablageort,
                            'rechnungsnummer' => $record->rechnungsnummer,
                            'zahlungsreferenz' => $record->zahlungsreferenz,
                            'iban' => Iban::entschluesseln($record->iban_verschluesselt),
                            'beschreibung' => $record->beschreibung,
                        ])
                        ->action(function (array $data, Beleg $record): void {
                            $angaben = self::berichtigungsangaben($data, $record);
                            $this->speichern(fn () => DB::transaction(function () use ($angaben, $data, $record): void {
                                if ($angaben !== []) {
                                    app(Belege::class)->berichtigen($record->id, $angaben, (string) $data['begruendung']);
                                }
                                // schreibt nur, wenn sich der Text geändert hat
                                app(Belege::class)->beschreiben($record->id, $data['beschreibung'] ?? null);
                            }));
                        })->modalSubmitActionLabel('Speichern'),
                    Action::make('bezahltZuruecknehmen')->label('„Bezahlt“ zurücknehmen')->icon('heroicon-o-arrow-uturn-left')->link()
                        ->visible(fn (Beleg $record): bool => $record->zustand === Beleg::UEBERWIESEN)
                        ->recht($buchen)
                        ->modalDescription('Zum Beispiel, wenn die Überweisung im Banking abgebrochen wurde. Danach gilt die Rechnung wieder als offen.')
                        ->schema([Begruendungsfeld::korrektur()])
                        ->action(fn (array $data, Beleg $record) => $this->speichern(
                            fn () => app(Belege::class)->bezahltZuruecknehmen($record->id, $data['begruendung']), 'Zurückgenommen',
                        ))->modalSubmitActionLabel('Zurücknehmen'),
                    Action::make('stornieren')->label('Stornieren')->icon('heroicon-o-x-circle')->link()->color('danger')
                        ->visible(fn (Beleg $record): bool => $aenderbar($record) && $record->buchungen === null)
                        ->recht($buchen)
                        ->modalDescription('Für einen irrtümlich angelegten Beleg. Er behält seine Nummer, damit die Folge lückenlos bleibt, und belegt keine Buchung mehr.')
                        ->schema([Begruendungsfeld::korrektur()])
                        ->action(fn (array $data, Beleg $record) => $this->speichern(
                            fn () => app(Belege::class)->stornieren($record->id, $data['begruendung']), 'Storniert',
                        ))->modalSubmitActionLabel('Stornieren'),
                ])->tooltip('Ändern'),
            ])
            ->headerActions([
                Action::make('anlegen')->label('Beleg erfassen')->icon('heroicon-o-document-plus')
                    ->recht($buchen)
                    ->modalDescription('Mit einem Dokument, das schon in Fundus liegt, mit neuer Datei (wird als Dokument abgelegt) oder nur mit '
                        .'dem Ablageort des Papiers. Die Belegnummer vergibt Fundus.')
                    ->schema([
                        ...self::belegfelder(),
                        // Vorhandenes Dokument, z. B. aus dem Eingang oder einer ZIP-Datei (23.11.2026); füllt die Belegfelder
                        // mit dem Vorschlag der Belegerkennung (10.6.1), soweit sie schon etwas gelesen hat
                        Auswahlfeld::dokument('dokument_id', 'Vorhandenes Dokument', nur: self::nochOhneBeleg())->live()
                            ->afterStateUpdated(function (mixed $state, Set $set): void {
                                if ($state !== null && $state !== '') {
                                    foreach (self::vorschlagWerte(app(Belegerkennung::class)->zumDokument((int) $state)) as $feld => $wert) {
                                        $set($feld, $wert);
                                    }
                                    $set('beschreibung', Belege::dateiname((int) $state));
                                }
                            })
                            ->erlaeuterung('Titel oder Nummer eingeben. Nur Dokumente ohne Beleg, die du sehen darfst. Ein Dokument aus dem Eingang bekommt dabei die Art der Belegart.'),
                        Zwischenablage::feld()->label('oder neue Datei')->requiredWithoutAll('ablageort,dokument_id')
                            ->hidden(fn (Get $get): bool => filled($get('dokument_id'))),
                        TextInput::make('ablageort')->label('Ablageort (Papier)')->maxLength(200)
                            ->erlaeuterung('Ordner oder Fach, z. B. „Ordner 2027, Fach 3“. Pflicht ohne Datei.'),
                    ])
                    ->vorbelegen(fn (): array => ['geschaeftsjahr_id' => self::aktuellesJahr(), 'belegdatum' => now()->toDateString()])
                    ->action(function (array $data): void {
                        $belege = app(Belege::class);
                        $anlegen = fn (?string $pfad = null, ?string $name = null) => $pfad === null
                            ? $belege->anlegen((int) $data['geschaeftsjahr_id'], $data['belegart'], $data['belegdatum'],
                                $data['aussteller'] ?? null, self::betrag($data['betrag'] ?? null), ablageort: $data['ablageort'] ?? null,
                                rechnungsnummer: ($data['rechnungsnummer'] ?? null) ?: null, iban: ($data['iban'] ?? null) ?: null,
                                zahlungsreferenz: ($data['zahlungsreferenz'] ?? null) ?: null,
                                beschreibung: $data['beschreibung'] ?? null)
                            : $belege->mitDateiAnlegen((int) $data['geschaeftsjahr_id'], $data['belegart'], $data['belegdatum'], $pfad, (string) $name,
                                aussteller: $data['aussteller'] ?? null, betrag: self::betrag($data['betrag'] ?? null), ablageort: $data['ablageort'] ?? null,
                                rechnungsnummer: ($data['rechnungsnummer'] ?? null) ?: null, iban: ($data['iban'] ?? null) ?: null,
                                zahlungsreferenz: ($data['zahlungsreferenz'] ?? null) ?: null,
                                beschreibung: $data['beschreibung'] ?? null);

                        if (($data['dokument_id'] ?? null) !== null && $data['dokument_id'] !== '') {
                            $this->speichern(function () use ($belege, $data): void {
                                // Dieselben Regeln wie die Suche: Die Auswahl im Browser ließe sich manipulieren
                                if (! Auswahlfeld::dokumentWaehlbar((int) $data['dokument_id'], self::nochOhneBeleg())) {
                                    throw new \DomainException('Dieses Dokument lässt sich nicht als Beleg nehmen.');
                                }
                                $belege->ausDokumentAnlegen((int) $data['geschaeftsjahr_id'], $data['belegart'], $data['belegdatum'],
                                    (int) $data['dokument_id'], $data['aussteller'] ?? null, self::betrag($data['betrag'] ?? null), $data['ablageort'] ?? null,
                                    ($data['rechnungsnummer'] ?? null) ?: null, ($data['iban'] ?? null) ?: null, $data['beschreibung'] ?? null,
                                    ($data['zahlungsreferenz'] ?? null) ?: null);
                            }, 'Beleg angelegt');
                        } elseif (($data['datei'] ?? null) !== null) {
                            Zwischenablage::mitDatei($data, fn (string $pfad, string $name) => Buchungsliste::gleicheDateiMelden($pfad,
                                fn (): bool => $this->speichern(fn () => $anlegen($pfad, $name), 'Beleg angelegt')));
                        } else {
                            $this->speichern(fn () => $anlegen(), 'Beleg angelegt');
                        }
                    })->modalSubmitActionLabel('Anlegen'),
                Action::make('eigenbeleg')->label('Eigenbeleg')->icon('heroicon-o-pencil-square')->color('gray')
                    ->recht($buchen)
                    ->modalDescription('Nur wenn es keinen Fremdbeleg gibt, z. B. eine verlorene Quittung. Ist die Freigabe „Eigenbeleg“ eingeschaltet, bestätigt ihn eine zweite Person, bevor die Buchung festgeschrieben werden kann.')
                    ->schema(self::eigenbelegfelder())
                    ->vorbelegen(fn (): array => ['geschaeftsjahr_id' => self::aktuellesJahr(), 'belegdatum' => now()->toDateString()])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Belege::class)->eigenbelegAnlegen(
                        (int) $data['geschaeftsjahr_id'], $data['belegdatum'], $data['aussteller'],
                        self::betrag($data['betrag'] ?? null), $data['begruendung'], $data['ablageort'] ?? null, $data['beschreibung'] ?? null,
                    ), 'Eigenbeleg angelegt'))->modalSubmitActionLabel('Anlegen'),
            ])
            ->emptyStateHeading('Noch keine Belege')
            ->emptyStateDescription('„Beleg erfassen“ legt einen Beleg mit Datei oder Ablageort an.'));
    }

    /** Für die Dokumentauswahl: nur Dokumente, die noch keinen gültigen Beleg tragen */
    private static function nochOhneBeleg(): \Closure
    {
        return fn (QueryBuilder $q) => $q->whereNotExists(fn (QueryBuilder $b) => $b->selectRaw('1')
            ->from('beleg')->whereColumn('beleg.dokument_id', 'dokument.id')->whereNull('beleg.storniert_am'));
    }

    /**
     * Was „Berichtigen“ an Datum, Aussteller, Betrag und Ablageort ändert, nur die geänderten Angaben: So geht
     * „Ablageort ändern“ auch an festgeschriebenen Buchungen (I19 prüft jede geänderte Spalte), und wer nur die
     * Informationen zum Beleg ändert, braucht keine Begründung.
     *
     * @param  array<string, mixed>  $werte
     * @return array{belegdatum?: string, aussteller?: string|null, betrag?: string|null, ablageort?: string|null, rechnungsnummer?: string|null, zahlungsreferenz?: string|null, iban?: string|null}
     */
    private static function berichtigungsangaben(array $werte, Beleg $record): array
    {
        $neu = [
            'belegdatum' => (string) ($werte['belegdatum'] ?? ''),
            'aussteller' => $werte['aussteller'] ?? null,
            'betrag' => self::betrag($werte['betrag'] ?? null),
            'ablageort' => $werte['ablageort'] ?? null,
            'rechnungsnummer' => $werte['rechnungsnummer'] ?? null,
            'zahlungsreferenz' => $werte['zahlungsreferenz'] ?? null,
            // IBAN ohne Leerzeichen vergleichen: „DE12 3456 …“ ist dieselbe wie „DE123456…“
            'iban' => filled($werte['iban'] ?? null) ? Geldkonten::ibanOhneLeerzeichen((string) $werte['iban']) : null,
        ];
        $vorher = ['belegdatum' => $record->belegdatum, 'aussteller' => $record->aussteller,
            'betrag' => $record->betrag, 'ablageort' => $record->ablageort, 'rechnungsnummer' => $record->rechnungsnummer,
            'zahlungsreferenz' => $record->zahlungsreferenz, 'iban' => Iban::entschluesseln($record->iban_verschluesselt)];

        return array_filter($neu, fn (mixed $wert, string $feld): bool => trim((string) $wert) !== trim((string) $vorher[$feld]), ARRAY_FILTER_USE_BOTH);
    }

    /** Freitext „Informationen zum Beleg“ (10.6, 23.11.2026), überall gleich. */
    /**
     * Felder des Eigenbelegs (10.6), hier und in der Buchungsansicht (27.11.2026). Dort steht das
     * Geschäftsjahr fest (das der Buchung), darum ohne Auswahl.
     *
     * @return list<Field>
     */
    public static function eigenbelegfelder(bool $mitJahr = true): array
    {
        return array_values(array_filter([
            $mitJahr ? Select::make('geschaeftsjahr_id')->label('Geschäftsjahr der Nummer')->options(fn (): array => self::offeneJahre())->required() : null,
            DatePicker::make('belegdatum')->label('Datum des Vorgangs')->required(),
            TextInput::make('aussteller')->label('Wer hat gezahlt oder bekommen?')->required()->maxLength(200),
            // Leer: Vorgang ohne Geldfluss, z. B. Ausgleich eines falschen Umsatzes auf 0 (10.6)
            Kassenbuchformular::betragFeld('betrag', 'Betrag in €', nullErlaubt: false)->required(false)
                ->erlaeuterung('Leer lassen, wenn kein Geld geflossen ist, z. B. wenn ein irrtümlich erfasster Umsatz mit einem Gegenumsatz auf 0 ausgeglichen wird.'),
            Begruendungsfeld::korrektur(null, label: 'Warum gibt es keinen Fremdbeleg?'),
            TextInput::make('ablageort')->label('Ablageort (Papier, optional)')->maxLength(200),
            self::beschreibungFeld(),
        ]));
    }

    public static function beschreibungFeld(): Textarea
    {
        return Textarea::make('beschreibung')->label('Informationen zum Beleg')->rows(2)->maxLength(1000)->columnSpanFull()
            ->erlaeuterung('Woran man den Beleg wiedererkennt, z. B. wofür gekauft wurde. Ohne Eingabe nimmt Fundus beim Anlegen '
                .'den Dateinamen. Die Belegsuche findet auch diesen Text; ändern lässt er sich jederzeit.');
    }

    /**
     * Felder, die jeder Fremdbeleg hat (auch im Kassenbuch beim Hochladen zu einer Buchung).
     *
     * Mit einem Vorschlag der Belegerkennung (10.6.1) steht neben jedem vorbelegten Feld, woher der Wert kommt
     * (E-Rechnung, GiroCode, KI-Vorschlag), und darüber, was beim Lesen auffiel (doppelte Rechnung, geänderte IBAN).
     * Vorbelegt wird nur; gespeichert wird, was im Formular steht (I35).
     *
     * Mit $nachAenderung melden Belegdatum, Aussteller, Betrag, Rechnungsnummer und IBAN jede Änderung (Datum sofort, die
     * Textfelder beim Verlassen, damit nicht jeder Tastendruck den Server fragt). Der Einordnen-Dialog sucht damit den
     * passenden Kontoumsatz neu (umsatzNeuWaehlen).
     *
     * @param  array{felder: array<string, string>, quellen: array<string, string>, hinweise: list<string>, sicherheit?: array<string, int>}|null  $vorschlag
     * @param  (\Closure(Get, Set): void)|null  $nachAenderung
     * @return list<Component|Field>
     */
    public static function belegfelder(bool $mitJahr = true, ?array $vorschlag = null, ?\Closure $nachAenderung = null): array
    {
        // Bei einem KI-Wert die Sicherheit dazu (23.11.2026); unter der Schwelle gelb mit Warnzeichen
        $sicherheit = fn (string $feld): ?int => ($vorschlag['quellen'][$feld] ?? null) === 'ki' && isset($vorschlag['sicherheit'][$feld])
            ? (int) $vorschlag['sicherheit'][$feld] : null;
        $schwelle = (int) app(Vereinsparameter::class)->wert('dokumente.ki_sicherheit_schwelle', now()->toDateString());
        $quelle = fn (string $feld): ?string => isset($vorschlag['quellen'][$feld])
            ? (Belegerkennung::QUELLEN[$vorschlag['quellen'][$feld]] ?? null).($sicherheit($feld) !== null ? ', '.$sicherheit($feld).' % sicher' : '') : null;
        $unsicher = fn (string $feld): bool => $sicherheit($feld) !== null && $sicherheit($feld) < $schwelle;
        // Nach ->erlaeuterung() anwenden: Die setzt Symbol und Farbe des Hinweises selbst und würde die Markierung überschreiben
        $markieren = function (Field $feld, string $name) use ($unsicher, $quelle, $schwelle, $nachAenderung): Field {
            if ($nachAenderung !== null) {
                $feld->live(onBlur: ! $feld instanceof DatePicker)->afterStateUpdated($nachAenderung);
            }

            return $unsicher($name)
                ? $feld->hint($quelle($name))->hintColor('warning')->hintIcon('heroicon-m-exclamation-triangle')
                    ->hintIconTooltip('Unter '.$schwelle.' %: bitte besonders genau mit dem Dokument vergleichen.')
                : $feld->hint($quelle($name));
        };

        return array_values(array_filter([
            $vorschlag !== null && $vorschlag['hinweise'] !== []
                ? Text::make(implode(' ', $vorschlag['hinweise']))->color('warning')->columnSpanFull() : null,
            $mitJahr ? Select::make('geschaeftsjahr_id')->label('Geschäftsjahr der Nummer')->options(fn (): array => self::offeneJahre())->required()
                ->erlaeuterung('In der Regel das Jahr der Buchung, die der Beleg nachweist.') : null,
            Select::make('belegart')->label('Belegart')->options(fn (): array => self::belegarten())->required(),
            $markieren(DatePicker::make('belegdatum')->label('Belegdatum')->required(), 'belegdatum'),
            $markieren(TextInput::make('aussteller')->label('Aussteller')->maxLength(200), 'aussteller'),
            $markieren(Kassenbuchformular::betragFeld('betrag', 'Betrag in €', nullErlaubt: false)->required(false)
                ->erlaeuterung(fn (Get $get): ?string => $get('belegart') === 'kontoauszug' ? 'Bei Kontoauszügen meist leer.' : null), 'betrag'),
            $markieren(TextInput::make('rechnungsnummer')->label('Rechnungsnummer')->maxLength(100)
                ->erlaeuterung('Daran erkennt Fundus den passenden Kontoumsatz und eine doppelt eingereichte Rechnung.'), 'rechnungsnummer'),
            $markieren(TextInput::make('zahlungsreferenz')->label('Zahlungsreferenz')->maxLength(140)
                ->erlaeuterung('Kundennummer oder Verwendungszweck laut Rechnung. Fundus setzt sie in den GiroCode zum Bezahlen.'), 'zahlungsreferenz'),
            $markieren(Bankfelder::iban(label: 'IBAN des Empfängers')
                ->erlaeuterung('Wohin die Rechnung bezahlt werden soll. Ändert sie sich bei einem bekannten Aussteller, warnt Fundus (Schutz vor Rechnungsbetrug).'), 'iban'),
            self::beschreibungFeld(),
        ]));
    }

    /**
     * Woher die vorgeschlagene Kategorie kommt, bei der KI mit ihrer Sicherheit (23.11.2026).
     *
     * @param  array{kategorie: ?array{id: int, quelle: string}, sicherheit: array<string, int>}|null  $vorschlag
     */
    public static function kategorieQuelle(?array $vorschlag): ?string
    {
        $kategorie = $vorschlag['kategorie'] ?? null;
        if ($kategorie === null) {
            return null;
        }
        $sicherheit = $kategorie['quelle'] === 'ki' ? ($vorschlag['sicherheit']['kategorie'] ?? null) : null;

        return (Belegerkennung::QUELLEN[$kategorie['quelle']] ?? null).($sicherheit !== null ? ', '.$sicherheit.' % sicher' : '');
    }

    /**
     * Formularwerte aus einem Vorschlag der Belegerkennung (Betrag mit Komma wie im Betragsfeld).
     *
     * @param  array{felder: array<string, string>}|null  $vorschlag
     * @return array<string, string>
     */
    public static function vorschlagWerte(?array $vorschlag): array
    {
        $werte = [];
        foreach (['belegdatum', 'aussteller', 'betrag', 'rechnungsnummer', 'zahlungsreferenz', 'iban'] as $feld) {
            $wert = $vorschlag['felder'][$feld] ?? null;
            if (is_string($wert) && $wert !== '') {
                $werte[$feld] = $feld === 'betrag' ? str_replace('.', ',', $wert) : $wert;
            }
        }

        return $werte;
    }

    /**
     * Vorbelegung für „Buchungen zuordnen“: Beim Kontoauszug der Monat bis zum Belegdatum, das einzige Konto und alle
     * Buchungen darin angehakt; sonst ein Fenster um das Belegdatum ohne Häkchen. Nur ein Vorschlag (I35).
     *
     * @return array<string, mixed>
     */
    private static function buchungsvorbelegung(Beleg $record): array
    {
        $tag = Carbon::parse($record->belegdatum);
        $auszug = $record->belegart === 'kontoauszug';
        $werte = [
            'geldkonto_id' => $auszug ? self::kontoDesAuszugs($record->id) : null,
            'von' => ($auszug ? $tag->copy()->startOfMonth() : $tag->copy()->subDays(30))->toDateString(),
            'bis' => ($auszug ? $tag->copy() : $tag->copy()->addDays(60))->toDateString(),
        ];
        $werte['buchung_ids'] = $auszug
            ? array_keys(app(Belegabgleich::class)->buchungenZumBeleg($record->id, $werte['geldkonto_id'], $werte['von'], $werte['bis']))
            : [];

        return $werte;
    }

    /**
     * Konto eines Kontoauszugs: das Konto der Buchungen, die er schon belegt, sonst das einzige Girokonto.
     * Gibt es mehrere, bleibt die Wahl offen.
     */
    private static function kontoDesAuszugs(int $belegId): ?int
    {
        $konten = DB::table('belegverknuepfung as v')
            ->join('buchung_kontoumsatz as bk', 'bk.buchung_id', '=', 'v.buchung_id')
            ->join('kontoumsatz as u', 'u.id', '=', 'bk.kontoumsatz_id')
            ->where('v.beleg_id', $belegId)->distinct()->pluck('u.geldkonto_id')->all();
        if (count($konten) !== 1) {
            $konten = DB::table('geldkonto')->where('kontoart', Kontoart::Girokonto->value)->pluck('id')->all();
        }

        return count($konten) === 1 ? (int) $konten[0] : null;
    }

    /** @return array<int, string> */
    private static function buchungsauswahl(Beleg $record, Get $get): array
    {
        $von = $get('von');
        $bis = $get('bis');
        if (! is_string($von) || ! is_string($bis) || $von === '' || $bis === '' || $von > $bis) {
            return [];
        }
        $konto = $get('geldkonto_id');

        return app(Belegabgleich::class)->buchungenZumBeleg($record->id, filled($konto) ? (int) $konto : null, $von, $bis);
    }

    /** Konto oder Zeitraum geändert: Beim Kontoauszug wieder alles anhaken, sonst nur behalten, was noch angeboten wird */
    private static function auswahlErneuern(Beleg $record, Get $get, Set $set): void
    {
        $angeboten = array_keys(self::buchungsauswahl($record, $get));
        $set('buchung_ids', $record->belegart === 'kontoauszug'
            ? $angeboten
            : array_values(array_intersect(array_map(intval(...), (array) $get('buchung_ids')), $angeboten)));
    }

    /**
     * Auswahl passender Kontoumsätze oder Belege (Belegabgleich) für ein Formular: Text mit den Gründen, warum er passt.
     *
     * @param  list<array{id: int, buchung_id: ?int, text: string, punkte: int, gruende: list<string>}>  $treffer
     * @return array<int, string>
     */
    public static function trefferauswahl(array $treffer): array
    {
        $auswahl = [];
        foreach ($treffer as $u) {
            $auswahl[$u['id']] = $u['text'].($u['gruende'] === [] ? '' : ' ('.implode(', ', $u['gruende']).')');
        }

        return $auswahl;
    }

    /**
     * Suche nach Kontoumsätzen zu dem, was gerade im Belegformular steht (10.6.1), bester zuerst. Bewusst nicht zum
     * KI-Vorschlag beim Öffnen: Korrigiert jemand den Betrag, passt ein anderer Umsatz (23.11.2026).
     *
     * Gibt eine Funktion zurück, die sich die Ergebnisse merkt: Auswahl, Sichtbarkeit und Pflicht der Kategorie fragen
     * bei jedem Neuaufbau dieselben Angaben ab, gesucht werden soll aber nur einmal. Die Funktion entsteht mit dem
     * Formular neu, das Gemerkte gilt also nur für eine Anfrage. $suffix für die flach benannten Felder in
     * „Eingang bearbeiten“ (betrag_1 …).
     *
     * @return \Closure(Get): list<array{id: int, buchung_id: ?int, text: string, punkte: int, gruende: list<string>}>
     */
    public static function umsatzsuche(string $suffix = ''): \Closure
    {
        $gemerkt = [];

        return function (Get $get) use ($suffix, &$gemerkt): array {
            $text = fn (string $feld): ?string => filled($get($feld.$suffix)) ? trim((string) $get($feld.$suffix)) : null;
            try {
                $betrag = self::betrag($get('betrag'.$suffix));
            } catch (\InvalidArgumentException) {
                // Noch unfertige Eingabe („12,“): dann eben (noch) kein Treffer, die Prüfung des Felds meldet sich beim Speichern
                $betrag = null;
            }
            $angaben = ['betrag' => $betrag, 'belegdatum' => $text('belegdatum'), 'aussteller' => $text('aussteller'),
                'rechnungsnummer' => $text('rechnungsnummer'), 'zahlungsreferenz' => $text('zahlungsreferenz'), 'iban' => $text('iban')];

            return $gemerkt[serialize($angaben)] ??= app(Belegabgleich::class)->umsaetze($angaben);
        };
    }

    /**
     * Nach einer Änderung an Betrag, Datum, Aussteller, Rechnungsnummer oder IBAN: Passt der gewählte Umsatz nicht mehr,
     * steht der jetzt beste Treffer im Feld (oder keiner). Ein noch passender bleibt gewählt, auch wenn er nicht mehr der
     * beste ist: Den hat vielleicht jemand bewusst ausgesucht. War keiner gewählt, bleibt es so; die neuen Treffer
     * stehen dann zur Auswahl (zuordnen ist freiwillig, I35).
     *
     * @param  \Closure(Get): list<array{id: int, buchung_id: ?int, text: string, punkte: int, gruende: list<string>}>  $suche
     */
    public static function umsatzNeuWaehlen(\Closure $suche, Get $get, Set $set): void
    {
        if (blank($get('umsatz_id'))) {
            return;
        }
        $treffer = $suche($get);
        if (! in_array((int) $get('umsatz_id'), array_column($treffer, 'id'), true)) {
            $set('umsatz_id', $treffer[0]['id'] ?? null);
        }
    }

    /**
     * Ist der gewählte Umsatz noch nicht gebucht? Dann entsteht beim Speichern eine Buchung und braucht eine Kategorie.
     *
     * @param  \Closure(Get): list<array{id: int, buchung_id: ?int, text: string, punkte: int, gruende: list<string>}>  $suche
     */
    public static function offenerUmsatzGewaehlt(\Closure $suche, Get $get): bool
    {
        $offen = array_column(array_filter($suche($get), fn (array $u): bool => $u['buchung_id'] === null), 'id');

        return in_array((int) $get('umsatz_id'), $offen, true);
    }

    /** @return array<string, string> */
    public static function belegarten(bool $mitEigenbeleg = false): array
    {
        return DB::table('belegart')->where('aktiv', true)
            ->when(! $mitEigenbeleg, fn ($query) => $query->where('schluessel', '<>', Belege::EIGENBELEG))
            ->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')
            ->mapWithKeys(fn (mixed $bezeichnung, mixed $schluessel): array => [(string) $schluessel => (string) $bezeichnung])->all();
    }

    /** Betrag aus dem Formular („84,50“) als Dezimaltext mit Punkt (nie float), leer als null */
    public static function betrag(mixed $eingabe): ?string
    {
        return trim((string) $eingabe) === '' ? null : Kassenbuchformular::betragLesen($eingabe);
    }

    /**
     * Noch mit keiner Buchung verknüpft (10.6.1)
     *
     * @param  Builder<Beleg>  $query
     * @return Builder<Beleg>
     */
    private static function ohneBuchung(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('belegverknuepfung as v')->whereColumn('v.beleg_id', 'beleg.id'));
    }

    /**
     * Eigenbeleg, den noch eine zweite Person bestätigen muss (I63)
     *
     * @param  Builder<Beleg>  $query
     * @return Builder<Beleg>
     */
    private static function unbestaetigt(Builder $query): Builder
    {
        return $query->where('beleg.belegart', Belege::EIGENBELEG)->where('beleg.ohne_zweitfreigabe', false)->whereNull('beleg.bestaetigt_von');
    }

    /** @return array<int, string> */
    private static function offeneJahre(): array
    {
        return DB::table('geschaeftsjahr')->where('status', '<>', 'abgeschlossen')->orderByDesc('zeitraum')
            ->pluck('bezeichnung', 'id')->mapWithKeys(fn (mixed $b, mixed $id): array => [(int) $id => (string) $b])->all();
    }

    public static function aktuellesJahr(): ?int
    {
        $id = DB::table('geschaeftsjahr')->whereRaw('zeitraum @> current_date')->value('id')
            ?? DB::table('geschaeftsjahr')->where('status', '<>', 'abgeschlossen')->orderByDesc('zeitraum')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Kategorie früherer Buchungen mit derselben IBAN oder demselben Aussteller (21.11.2026) */
    private function kategorieVorschlag(Beleg $record): ?int
    {
        $iban = $record->iban_verschluesselt === null ? null : Iban::entschluesseln($record->iban_verschluesselt);

        return app(Belegabgleich::class)->kategorieAusVorgeschichte($iban, $record->aussteller, $record->belegdatum);
    }

    /** @param  string|null  $erfolg  null: Der Schritt meldet seinen Erfolg selbst (z. B. mit einer Anzahl) */
}
