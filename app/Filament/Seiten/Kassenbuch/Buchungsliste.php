<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Beitraege\Zahlungseingaenge;
use App\Berichte\Steuerauswertung;
use App\Dokumente\Dokumente;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\Kassenbuch;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\NachPartner;
use App\Filament\Tabelle\Spalte;
use App\Filament\Tastatur;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Festschreibungsfrist;
use App\Models\Buchung;
use App\Models\Partner;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Reiter „Kassenbuch“ im Bereich Beiträge & Lastschrift: alle Buchungen (Fachkonzept 10.3 bis 10.8).
 *
 * Bis zum Festschreiben sind die Zeilen änderbar und die Buchung verwerfbar (einzeln, markiert oder
 * per „Korrigieren“ mit sofortigem Neubuchen); ihre Umsätze stehen dann wieder auf der Klärungsliste. Was immer stimmen muss (Summen I15, Sphären I17,
 * Geschäftsjahr I12), prüft die Datenbank; Verstöße erscheinen als Meldung.
 *
 * Belege (10.7 Schritt 4): vorhandenen Beleg zuordnen oder direkt hochladen. Festschreiben
 * (Schritt 5) geht nur mit gültigem Beleg (I18); der Filter „Beleg fehlt“ ist die Arbeitsliste
 * „Buchungen ohne Beleg“ aus 10.6. Eine festgeschriebene Buchung wird storniert (Gegenbuchung,
 * 10.8); ihre Umsätze stehen dann wieder auf der Klärungsliste und werden neu gebucht.
 */
final class Buchungsliste extends Listenseite implements FiltertNachPartner
{
    use Buchungsaktionen;
    use NachPartner;
    use ZeigtZaehler;

    /**
     * Buchungen mit einer Zeile für diesen Partner (Spende, Beitrag, Auslage …); Kassenprüfung „Was hat X bekommen?“ (V4)
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    protected function partnerEinschraenken(Builder $query, int $partnerId): Builder
    {
        // Zeile für den Partner, Spende von ihm, oder Zahlung auf eine seiner Forderungen über einen Kontoumsatz der Buchung
        return $query->whereRaw('(exists (select 1 from buchung_zeile pz where pz.buchung_id = buchung.id
                    and (pz.partner_id = ? or exists (select 1 from spende ps where ps.buchung_zeile_id = pz.id and ps.partner_id = ?)))
                or exists (select 1 from buchung_kontoumsatz pk join zahlung pza on pza.kontoumsatz_id = pk.kontoumsatz_id and pza.aufgehoben_am is null
                    join forderung pf on pf.id = pza.forderung_id where pk.buchung_id = buchung.id and pf.schuldner_partner_id = ?))', [$partnerId, $partnerId, $partnerId]);
    }

    protected static ?string $cluster = Kassenbuch::class;

    protected static ?string $navigationLabel = 'Kassenbuch';

    protected static ?string $title = 'Kassenbuch';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'kassenbuch';

    /**
     * Filter in der Adresse, damit Links (z. B. die Arbeitslisten der Startseite) eine
     * gefilterte Liste öffnen und sich eine Ansicht als Lesezeichen merken lässt.
     *
     * @var array<string, mixed>|null
     */
    #[Url]
    public ?array $tableFilters = null;

    protected static array $rechte = [Recht::KassenbuchEinzelnSehen];

    /**
     * Markierte Buchungen, denen ein gültiger Beleg fehlt (I18)
     *
     * @param  Collection<int, Model>  $records
     * @return list<int>
     */
    private static function ohneBeleg(Collection $records): array
    {
        $fehlt = [];
        foreach ($records as $b) {
            if ($b instanceof Buchung && $b->status === 'erfasst' && $b->beleg_fehlt) {
                $fehlt[] = $b->id;
            }
        }
        sort($fehlt);

        return $fehlt;
    }

    public function table(Table $table): Table
    {
        $buchen = Recht::KassenbuchBuchen;

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Buchung::liste())
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('buchungsdatum')->orderByDesc('id'))
            ->columns([
                // Laufende Nummer in der Reihenfolge der Erfassung (Journal, GoBD 3.4), nicht nach Buchungsdatum;
                // Lücken sind zulässig (verworfene Buchung, im Protokoll). Lückenlos je Jahr ist die Belegnummer (I20).
                TextColumn::make('id')->label('Lfd. Nr.')
                    ->tooltip('Laufende Nummer in der Reihenfolge der Erfassung, nicht nach Datum. Lücken entstehen durch verworfene Buchungen. Lückenlos je Geschäftsjahr ist die Belegnummer.'),
                // Zweizeilig, damit das Kassenbuch auf 1280 px passt (24.11.2026); unten je die Nebenangabe
                ...Spalte::zweizeilig(
                    Spalte::datum('buchungsdatum', 'Datum')->sortable(),
                    Spalte::status('buchungsart', 'Art')
                        ->color(fn (string $state): string => match ($state) {
                            Buchungsart::Geldtransfer->value => 'gray',
                            Buchungsart::Verrechnung->value => 'warning',
                            Buchungsart::Storno->value => 'danger',
                            default => 'info',
                        }),
                ),
                ...Spalte::zweizeilig(
                    // Mit Informationen zur Buchung (10.7, 24.11.2026): Sprechblase, Text im Tooltip, die Suche findet ihn mit
                    Spalte::kurz('buchungstext', 'Text', '20rem')->searchable(['buchungstext', 'beschreibung'])
                        ->icon(fn (Buchung $record): ?string => $record->beschreibung !== null ? 'heroicon-o-chat-bubble-bottom-center-text' : null)
                        ->iconPosition(IconPosition::After)->iconColor('info')
                        ->tooltip(fn (Buchung $record): ?string => implode("\n\n", array_filter([
                            mb_strlen($record->buchungstext) > 24 ? $record->buchungstext : null,
                            $record->beschreibung !== null ? 'Informationen: '.$record->beschreibung : null,
                        ])) ?: null),
                    Spalte::kurz('sphaeren', 'Sphäre'),
                ),
                ...Spalte::zweizeilig(
                    Spalte::geld('betrag', 'Betrag')
                        ->color(fn (?string $state): string => str_starts_with((string) $state, '-') ? 'danger' : 'success'),
                    Spalte::kurz('konten', 'Konto'),
                ),
                // Erfasst und Frist abgelaufen (I50): gelb markiert, im Tooltip bis wann es fällig war
                ...Spalte::zweizeilig(
                    Spalte::status('status', 'Stand')
                        ->url(fn (Buchung $record): ?string => Querverweise::buchung($record->storniert_durch))
                        ->formatStateUsing(fn (string $state, Buchung $record): string => match (true) {
                            $record->storniert_durch !== null => 'storniert durch Nr. '.$record->storniert_durch,
                            $this->ueberfaellig($record) => 'erfasst, überfällig',
                            default => $state,
                        })
                        ->tooltip(fn (Buchung $record): ?string => $record->status === 'erfasst'
                            ? 'Festschreiben bis '.Anzeige::datum($this->frist()->ablauf($record->buchungsdatum)).'' : null)
                        ->color(fn (string $state, Buchung $record): string => match (true) {
                            $record->storniert_durch !== null => 'danger',
                            $state === 'festgeschrieben' => 'success',
                            $this->ueberfaellig($record) => 'warning',
                            default => 'gray',
                        }),
                    TextColumn::make('belege')->label('Beleg')
                        // ⚠: Belegbeträge weichen von der Buchung ab, nur ein Hinweis (23.11.2026)
                        // ⚠ auch, wenn zwei Belege dieselbe Datei haben (24.11.2026)
                        ->state(fn (Buchung $record): string => ($record->belege ?? 'fehlt')
                            .($record->belegabweichung() !== null || $record->gleicheBelegdatei() !== null ? ' ⚠' : ''))
                        ->color(fn (Buchung $record): ?string => $record->beleg_fehlt || $record->belegabweichung() !== null || $record->gleicheBelegdatei() !== null ? 'warning' : null)
                        // Im Tooltip jeder Beleg mit Art, Aussteller, Datum, Betrag (23.11.2026)
                        ->tooltip(fn (Buchung $record): ?string => $record->belege === null ? null
                            : ($record->beleg_fehlt ? "Der Eigenbeleg ist noch nicht bestätigt.\n" : '')
                            .($record->belegabweichung() !== null ? $record->belegabweichung()."\n" : '')
                            .($record->gleicheBelegdatei() !== null ? $record->gleicheBelegdatei()."\n" : '').$record->beleg_anzeige)
                        ->url(fn (Buchung $record): ?string => $record->einziger_beleg_id !== null ? Querverweise::beleg($record->einziger_beleg_id) : null)
                        // „fehlt“ ist ein Knopf: Beleg zuordnen oder hochladen (22.12.2026)
                        ->action($this->belegErgaenzenAktion()),
                ),
                // Storno und stornierte Buchung verweisen aufeinander (10.8). Ausgeblendet, damit die Knöpfe bei 1366 px
                // ganz sichtbar sind (23.11.2026 fand „Verwerfen“ nicht); den Verweis zeigen auch Stand und Buchungstext
                TextColumn::make('storno_von')->label('Storno zu')->placeholder('–')->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn (int $state): string => 'Nr. '.$state)
                    ->url(fn (Buchung $record): ?string => Querverweise::buchung($record->storno_von)),
            ])
            ->filters([
                Querverweise::nurEintrag('beleg', 'Beleg (interne Nr.)', 'beleg', self::zumBelegText(...),
                    fn (Builder $query, int $nr): Builder => $query->whereExists(fn ($unter) => $unter->selectRaw('1')->from('belegverknuepfung as v')
                        ->whereColumn('v.buchung_id', 'buchung.id')->where('v.beleg_id', $nr))),
                SelectFilter::make('buchungsart')->label('Art')
                    ->options(array_column(array_map(fn (Buchungsart $a): array => [$a->value, $a->value], Buchungsart::cases()), 1, 0)),
                SelectFilter::make('geschaeftsjahr_id')->label('Geschäftsjahr')
                    ->options(fn (): array => DB::table('geschaeftsjahr')->orderByDesc('zeitraum')->pluck('bezeichnung', 'id')->all()),
                // Prüfpfad rückwärts (10.14, 24.11.2026): Buchungen mit einer Zeile dieser Art, genau wie eine Zelle im
                // Bericht „Steuer und Finanzen“ zählt; die Summe der passenden Zeilen steht über der Tabelle (pruefsumme())
                Filter::make('zeilen')
                    ->schema([
                        Select::make('kategorien')->label('Kategorie')->multiple()->searchable()->options(fn (): array => self::kategorieauswahl()),
                        Select::make('sphaeren')->label('Sphäre')->multiple()
                            ->options(fn (): array => DB::table('sphaere')->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')->all()),
                        Select::make('seite')->label('Einnahme/Ausgabe')->options(['einnahme' => 'Einnahmen', 'ausgabe' => 'Ausgaben']),
                        // Projekt und Zeitraum: Prüfpfad aus der Vermögensstatistik (Fachkonzept 16, 24.11.2026)
                        Select::make('projekte')->label('Projekt')->multiple()->searchable()->options(fn (): array => self::projektauswahl()),
                        DatePicker::make('von')->label('Buchungsdatum von'),
                        DatePicker::make('bis')->label('Buchungsdatum bis'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $f = self::zeilenfilter($data);
                        if (self::zeilenfilterLeer($f)) {
                            return $query;
                        }

                        return $query->whereExists(fn ($unter) => Steuerauswertung::zeilenEinschraenken(
                            $unter->selectRaw('1')->from('buchung_zeile as z')->join('buchung as b', 'b.id', '=', 'z.buchung_id')
                                ->whereColumn('z.buchung_id', 'buchung.id'),
                            ...$f));
                    })
                    ->indicateUsing(fn (array $data): array => self::zeilenhinweise($data)),
                // Vorbelegt „zu erledigen“ (24.11.2026): Beim Öffnen nur Buchungen, die noch nicht festgeschrieben sind; das × am
                // Chip zeigt alle. Links mit eigenen Filtern (Arbeitslisten, Prüfpfad) setzen die Vorgabe außer Kraft; „Ansehen“ findet jede.
                SelectFilter::make('beleg')->label('Stand')
                    ->options(['offen' => 'zu erledigen (nicht festgeschrieben)', 'fehlt' => 'Beleg fehlt', 'ueberfaellig' => 'Festschreibung überfällig'])
                    ->default('offen')->excludeWhenResolvingRecord()
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'fehlt' => $query->whereRaw(Buchung::BELEG_FEHLT),
                        'offen' => $query->where('buchung.status', 'erfasst'),
                        'ueberfaellig' => $query->whereIn('buchung.id', app(Festschreibungsfrist::class)->ueberfaellig(now()->toDateString())),
                        default => $query,
                    }),
            ])
            // Klick auf eine Zeile öffnet „Ansehen“ (auch für Prüfrollen, die nichts ändern dürfen)
            ->recordAction('ansehen')
            ->recordActions([
                // Eine Zeile hoch (23.11.2026, 1366×768): nur Symbole. Alles Weitere im Menü ⋯ und im Fenster „Ansehen“
                Tastatur::markieren(Action::make('ansehen'), 'oeffnen')->label('Ansehen')->icon('heroicon-o-eye')->iconButton()->tooltip('Ansehen und bearbeiten')
                    ->modalHeading(fn (Buchung $record): string => 'Buchung Nr. '.$record->id)
                    ->modalWidth(Dialogbreite::BREIT)
                    // Sonst bekäme „‹“ den Fokus und zeigte beim Öffnen seinen Tooltip
                    ->modalAutofocus(false)
                    ->modalContent(fn (Action $action, Buchung $record): View => self::ansicht($record->id, $action))
                    ->registerModalActions($this->detailaktionen())
                    ->modalSubmitAction(false)->modalCancelActionLabel('Schließen'),
                $this->festschreibenAktion()->iconButton(),
                ActionGroup::make([
                    ActionGroup::make([
                        $this->belegZuordnenAktion(),
                        $this->belegHochladenAktion(),
                        $this->eigenbelegAktion(),
                        $this->belegLoesenAktion(),
                        $this->anhaengenAktion(),
                        $this->anlageLoesenAktion(),
                    ])->dropdown(false),
                    ActionGroup::make([
                        $this->beschreibenAktion(),
                        $this->korrigierenAktion(),
                        $this->zeilenAktion(),
                        $this->verwerfenAktion(),
                        $this->stornierenAktion(),
                    ])->dropdown(false),
                ])->label('Weitere Aktionen')->tooltip('Weitere Aktionen'),
            ])
            ->toolbarActions([
                BulkAction::make('festschreiben')->label('Festschreiben')->icon('heroicon-o-lock-closed')
                    ->recht($buchen)
                    ->requiresConfirmation()
                    // Fehlt ein Beleg, steht das vor dem Klick da, mit allen betroffenen Buchungen (Audit 22.12.2026, N11)
                    ->modalDescription(function (Collection $records): string {
                        $fehlt = self::ohneBeleg($records);

                        return $fehlt === [] ? 'Alle markierten Buchungen werden festgeschrieben, oder keine. Danach lassen sie sich nur noch stornieren.'
                            : 'Ohne gültigen Beleg lässt sich nicht festschreiben. Er fehlt bei Buchung Nr. '.implode(', ', $fehlt).'. Bitte erst zuordnen oder diese Zeilen abwählen.';
                    })
                    ->modalSubmitAction(fn (Action $action, Collection $records): Action|false => self::ohneBeleg($records) === [] ? $action->color('danger') : false)
                    ->action(fn (Collection $records) => $this->speichern(function () use ($records): void {
                        $anzahl = app(Buchungen::class)->festschreiben(array_map(intval(...), array_values($records->modelKeys())));
                        Notification::make()->success()->title($anzahl === 1 ? '1 Buchung festgeschrieben' : "{$anzahl} Buchungen festgeschrieben")->send();
                    }, null))
                    ->deselectRecordsAfterCompletion()->modalSubmitActionLabel('Festschreiben'),
                // Mehrere falsch erfasste Buchungen auf einmal (23.11.2026): alle oder keine, eine Begründung für alle
                BulkAction::make('verwerfen')->label('Verwerfen')->icon('heroicon-o-trash')->color('danger')
                    ->recht($buchen)
                    ->modalDescription('Alle markierten Buchungen werden verworfen, oder keine: Ist eine festgeschrieben, bleibt alles, wie es ist; sie wird storniert. '
                        .'Die Umsätze stehen danach wieder unter Kontoumsätze › offen. Der alte Stand bleibt im Änderungsprotokoll.')
                    ->schema([
                        Begruendungsfeld::korrektur('Pflicht bei einer Korrektur, gilt für alle markierten Buchungen.'),
                    ])
                    ->action(fn (array $data, Collection $records) => $this->speichern(function () use ($data, $records): void {
                        $ids = array_map(intval(...), array_values($records->modelKeys()));
                        app(Buchungen::class)->verwerfenAlle($ids, $data['begruendung']);
                        Notification::make()->success()->title(count($ids) === 1 ? '1 Buchung verworfen' : count($ids).' Buchungen verworfen')->send();
                    }, null))
                    ->deselectRecordsAfterCompletion()->modalSubmitActionLabel('Verwerfen'),
                // Ein Beleg für viele Buchungen, z. B. der Kontoauszug als PDF (10.7 Schritt 4)
                BulkAction::make('beleg')->label('Beleg zuordnen')->icon('heroicon-o-paper-clip')
                    ->recht($buchen)
                    ->modalDescription('Die gewählten Belege werden mit allen markierten Buchungen verknüpft, z. B. ein Kontoauszug mit allen Buchungen seines Zeitraums. Schon bestehende Verknüpfungen bleiben, wie sie sind.')
                    ->schema([
                        Select::make('beleg_ids')->label('Belege')->required()->multiple()->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => self::belegsuche($search))
                            ->getOptionLabelsUsing(fn (array $values): array => self::belegsuche('', nur: $values))
                            ->options(fn (): array => self::belegsuche('')),
                    ])
                    ->action(fn (array $data, Collection $records) => $this->speichern(function () use ($data, $records): void {
                        $neu = app(Belege::class)->verknuepfenAlle(array_map(intval(...), $data['beleg_ids']), array_map(intval(...), array_values($records->modelKeys())));
                        Notification::make()->success()->title($neu === 1 ? '1 Verknüpfung angelegt' : "{$neu} Verknüpfungen angelegt")->send();
                    }, null))
                    ->deselectRecordsAfterCompletion()->modalSubmitActionLabel('Zuordnen'),
            ])
            ->headerActions([
                Nacherfassungsdialog::aktion(),
                Action::make('verrechnung')->label('Verrechnung erfassen')->icon('heroicon-o-scale')->color('gray')
                    ->recht($buchen)
                    ->modalWidth(Dialogbreite::BREIT)
                    ->modalDescription('Ohne Geldfluss, z. B. eine Sachspende: mindestens zwei Zeilen, die zusammen 0 ergeben.')
                    ->schema([
                        DatePicker::make('buchungsdatum')->label('Buchungsdatum')->required()->live(),
                        TextInput::make('buchungstext')->label('Buchungstext')->required()->maxLength(200),
                        Kassenbuchformular::zeilen()->minItems(2),
                    ])
                    ->vorbelegen(['buchungsdatum' => now()->toDateString()])
                    ->action(fn (array $data) => $this->speichern(fn () => app(Buchungen::class)->erfassen(
                        Buchungsart::Verrechnung, $data['buchungsdatum'], $data['buchungstext'], [],
                        Kassenbuchformular::ausFormular($data['zeilen'] ?? []),
                    ), 'Gebucht'))->modalSubmitActionLabel('Buchen'),
            ])
            // Summe der Zeilen zum Filter „Buchungszeilen“, wie sie im Bericht steht (Prüfpfad, 10.14)
            ->description(fn (): ?string => $this->pruefsumme())
            ->emptyStateHeading('Noch keine Buchungen')
            ->emptyStateDescription('Gebucht wird im Reiter Kontoumsätze: Umsatz auswählen und „Buchen“.'));
    }

    /**
     * Gesetzter Filter „Buchungszeilen“ als [Sphären, Einnahme ja/nein/egal, Kategorie-IDs, Projekt-IDs (0 = ohne), von, bis],
     * in der Reihenfolge der Parameter von {@see Steuerauswertung::zeilenEinschraenken()}.
     *
     * @param  array<string, mixed>|null  $data
     * @return array{0: list<string>, 1: ?bool, 2: list<int>, 3: list<int>, 4: ?string, 5: ?string}
     */
    private static function zeilenfilter(?array $data): array
    {
        $seite = $data['seite'] ?? null;
        $datum = fn (mixed $wert): ?string => is_string($wert) && $wert !== '' ? substr($wert, 0, 10) : null;

        return [
            array_values(array_map(strval(...), (array) ($data['sphaeren'] ?? []))),
            $seite === 'einnahme' ? true : ($seite === 'ausgabe' ? false : null),
            array_values(array_map(intval(...), (array) ($data['kategorien'] ?? []))),
            array_values(array_map(intval(...), (array) ($data['projekte'] ?? []))),
            $datum($data['von'] ?? null),
            $datum($data['bis'] ?? null),
        ];
    }

    /** @param  array{0: list<string>, 1: ?bool, 2: list<int>, 3: list<int>, 4: ?string, 5: ?string}  $f */
    private static function zeilenfilterLeer(array $f): bool
    {
        return $f[0] === [] && $f[1] === null && $f[2] === [] && $f[3] === [] && $f[4] === null && $f[5] === null;
    }

    /**
     * Hinweise über der Tabelle zum Filter „Buchungszeilen“.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private static function zeilenhinweise(array $data): array
    {
        [$sphaeren, $einnahme, $kategorien, $projekte, $von, $bis] = self::zeilenfilter($data);
        $hinweise = [];
        if ($kategorien !== []) {
            $namen = self::kategorieauswahl();
            $hinweise[] = 'Kategorie: '.implode(', ', array_map(fn (int $id): string => $namen[$id] ?? 'Kategorie '.$id, $kategorien));
        }
        if ($sphaeren !== []) {
            $namen = DB::table('sphaere')->pluck('bezeichnung', 'schluessel')->all();
            $hinweise[] = 'Sphäre: '.implode(', ', array_map(fn (string $s): string => (string) ($namen[$s] ?? $s), $sphaeren));
        }
        if ($einnahme !== null) {
            $hinweise[] = $einnahme ? 'nur Einnahmen' : 'nur Ausgaben';
        }
        if ($projekte !== []) {
            $namen = self::projektauswahl();
            $hinweise[] = 'Projekt: '.implode(', ', array_map(fn (int $id): string => $namen[$id] ?? 'Projekt '.$id, $projekte));
        }
        if ($von !== null || $bis !== null) {
            $hinweise[] = 'Buchungsdatum '.($von !== null ? 'ab '.Anzeige::datum($von) : '').($von !== null && $bis !== null ? ' ' : '')
                .($bis !== null ? 'bis '.Anzeige::datum($bis) : '');
        }

        return $hinweise;
    }

    /**
     * Alle Projekte mit ihrer jüngsten Bezeichnung und „ohne Projekt“ (0) für den Filter „Buchungszeilen“.
     *
     * @return array<int, string>
     */
    private static function projektauswahl(): array
    {
        return [0 => 'ohne Projekt'] + collect(DB::select(
            'select distinct on (projekt_id) projekt_id as id, bezeichnung
               from projekt_zustand order by projekt_id, upper(gueltig) desc nulls first',
        ))->sortBy('bezeichnung')->mapWithKeys(fn (\stdClass $p): array => [(int) $p->id => (string) $p->bezeichnung])->all();
    }

    /**
     * Alle Kategorien mit ihrer jüngsten Bezeichnung, auch beendete: Ein Prüfer sucht auch in früheren Jahren.
     *
     * @return array<int, string>
     */
    private static function kategorieauswahl(): array
    {
        return collect(DB::select(
            'select distinct on (buchungskategorie_id) buchungskategorie_id as id, bezeichnung
               from buchungskategorie_zustand order by buchungskategorie_id, upper(gueltig) desc nulls first',
        ))->sortBy('bezeichnung')->mapWithKeys(fn (\stdClass $k): array => [(int) $k->id => (string) $k->bezeichnung])->all();
    }

    /**
     * Ist der Filter „Buchungszeilen“ gesetzt: die Summe der passenden Zeilen im gewählten Geschäftsjahr. Sie ist die Zahl, die im
     * Bericht „Steuer und Finanzen“ in der Zelle steht, von der aus die Liste geöffnet wurde. Die Spalte „Betrag“ zeigt dagegen
     * die ganze Buchung, die auch Zeilen anderer Kategorien haben kann.
     */
    private function pruefsumme(): ?string
    {
        $f = self::zeilenfilter($this->tableFilters['zeilen'] ?? null);
        if (self::zeilenfilterLeer($f)) {
            return null;
        }
        $jahr = $this->tableFilters['geschaeftsjahr_id']['value'] ?? null;
        $jahrId = is_numeric($jahr) ? (int) $jahr : null;
        $summe = Steuerauswertung::zeilensumme($jahrId, ...$f);
        $bezeichnung = match (true) {
            $jahrId !== null => 'im Geschäftsjahr '.DB::table('geschaeftsjahr')->where('id', $jahrId)->value('bezeichnung'),
            $f[4] !== null || $f[5] !== null => 'im gewählten Zeitraum',
            default => 'über alle Geschäftsjahre',
        };

        return 'Summe der passenden Buchungszeilen '.$bezeichnung.': '.Anzeige::euro($summe)
            .'. So steht sie in den Berichten „Steuer und Finanzen“ und „Vermögen“. Die Spalte „Betrag“ zeigt die ganze Buchung.';
    }

    private static function zumBelegText(int $belegId): string
    {
        return 'Zu Beleg '.(DB::table('beleg')->where('id', $belegId)->value('belegnummer') ?? $belegId);
    }

    /**
     * Inhalt des Fensters „Ansehen“: Umsätze, Zeilen, Belege mit Summe, Anlagen und Änderungen einer Buchung.
     * Mit $action (das Fenster der Liste) stehen darin auch die Knöpfe; ohne ist es reine Anzeige.
     */
    public static function ansicht(int $buchungId, ?Action $action = null): View
    {
        $buchung = DB::table('buchung')->where('id', $buchungId)->value('buchungsdatum');

        $belege = app(Belege::class)->zurBuchung($buchungId);

        return view('filament.seiten.buchung-ansicht', [
            'action' => $action,
            // „gleiche Datei wie Beleg …“ je Beleg (24.11.2026), nur mit Dokumenten, die die Person sehen darf
            'gleicheDateien' => app(Dokumente::class)->gleicheDateien(
                array_values(array_filter(array_map(fn (\stdClass $g): int => (int) $g->dokument_id, $belege))), (int) Auth::id()),
            'zeile' => Buchung::liste()->whereKey($buchungId)->first(),
            'auskunft' => $auskunft = app(Buchungen::class)->auskunft($buchungId),
            // Wem ein Eingang zugeordnet ist (Beitrag, Guthaben) und was noch offen ist (27.11.2026); Namen nur mit dem Recht dazu
            'zahlungsstand' => Gate::allows(Recht::MitgliederSehen->value) ? collect($auskunft['kontoumsaetze'] ?? [])
                ->mapWithKeys(fn (\stdClass $u): array => [(int) $u->id => app(Zahlungseingaenge::class)->stand((int) $u->id)])->filter()->all() : [],
            'belege' => $belege,
            'anlagen' => app(Dokumente::class)->anlagenZurBuchung($buchungId, (int) Auth::id()),
            'verlauf' => app(Buchungen::class)->verlauf($buchungId),
            'sphaeren' => DB::table('sphaere')->pluck('bezeichnung', 'schluessel')->all(),
            // Bezeichnung der Kategorie, wie sie am Buchungsdatum hieß
            'kategorien' => DB::table('buchungskategorie_zustand')->whereRaw('gueltig @> ?::date', [$buchung ?? now()->toDateString()])
                ->pluck('bezeichnung', 'buchungskategorie_id')->all(),
            // Partner der Zeilen, mit dem Namen am Buchungsdatum
            'partner' => Partner::zumStichtag($buchung ?? now()->toDateString())
                ->whereIn('partner.id', DB::table('buchung_zeile')->where('buchung_id', $buchungId)->whereNotNull('partner_id')->select('partner_id'))
                ->pluck('anzeigename', 'id')->all(),
        ]);
    }

    /**
     * Belege für die Auswahl „Beleg zuordnen“: nicht storniert, neueste zuerst. Mit $nur die Texte der gewählten
     * Belege, damit die Auswahl auch Treffer aus der Suche annimmt (getOptionLabelsUsing).
     *
     * @param  array<int|string>  $nur
     * @return array<int, string>
     */
    public static function belegsuche(string $suche, ?int $geschaeftsjahrId = null, array $nur = []): array
    {
        return DB::table('beleg as g')->join('belegart as a', 'a.schluessel', '=', 'g.belegart')
            ->whereNull('g.storniert_am')
            ->when($nur !== [], fn ($query) => $query->whereIn('g.id', $nur))
            ->when($geschaeftsjahrId !== null, fn ($query) => $query->where('g.geschaeftsjahr_id', $geschaeftsjahrId))
            // Alle Angaben durchsuchen, Wort für Wort (23.11.2026)
            ->when(trim($suche) !== '', fn ($query) => Belege::suchen($query, $suche))
            ->orderByDesc('g.id')->limit(50)
            ->selectRaw('g.id, '.Belege::ANZEIGE_SQL.' as text')
            ->pluck('text', 'id')
            ->mapWithKeys(fn (mixed $text, mixed $id): array => [(int) $id => (string) $text])->all();
    }

    private ?Festschreibungsfrist $frist = null;

    private function frist(): Festschreibungsfrist
    {
        return $this->frist ??= app(Festschreibungsfrist::class);
    }

    private function ueberfaellig(Buchung $record): bool
    {
        return $this->frist()->istUeberfaellig($record->buchungsdatum, $record->status, now()->toDateString());
    }
}
