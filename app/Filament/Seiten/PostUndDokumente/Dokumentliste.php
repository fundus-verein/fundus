<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Dokumentstatus;
use App\Dokumente\Eingang\KiAuftraege;
use App\Dokumente\Eingang\KiAuslesen;
use App\Dokumente\Eingang\KiStatus;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Sammelablage;
use App\Dokumente\Sammelergebnis;
use App\Dokumente\Sichtbarkeit;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Concerns\PrueftPdfAuszuege;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dokumentvorschau;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Rechtehinweis;
use App\Filament\Reiterzaehler;
use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Filament\Seiten\Mitglieder\Aufnahmedialog;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Tabelle\Blaettern;
use App\Filament\Tabelle\Spalte;
use App\Filament\Zwischenablage;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Kassenbuch\PdfKontoauszuege;
use App\Mitglieder\Aufnahmevorschlaege;
use App\Models\Dokument;
use App\Models\Partner;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Concerns\HasTabs;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

use function Filament\Support\original_request;

/**
 * Reiter „Dokumente“ im Bereich Post & Dokumente (Fachkonzept 11.7): ablegen, klassifizieren,
 * neue Version, Sichtkontrolle beim ersetzenden Scannen, Bezüge zu Partnern.
 *
 * Die Liste zeigt nur, was die Person sehen darf: klassifizierte Dokumente nach dem Recht ihrer
 * Klasse, noch nicht klassifizierte nur denen, die Dokumente bearbeiten dürfen (App\Dokumente\Sichtbarkeit).
 *
 * Übersicht (23.11.2026): Reiter links oben für den Eingang (noch ohne Klasse, mit dem Vorschlag der Erkennung) und je
 * Bereich der Dokumentklassen; erledigte Dokumente blendet der Filter „Erledigte“ zunächst aus (Dokument::OFFEN).
 */
final class Dokumentliste extends Listenseite
{
    use Aenderndialog;
    use Aufnahmedialog;
    use Blaettern;
    use Einordnendialog;
    use HasTabs;
    use PrueftPdfAuszuege;
    use ZeigtZaehler;

    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'Dokumente';

    protected static ?string $title = 'Dokumente';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'dokumente';

    /** Sichtbar für alle, die Dokumente bearbeiten oder irgendeine Dokumentklasse sehen dürfen */
    /**
     * Filter in der Adresse, damit Links (z. B. die Arbeitslisten der Startseite) eine
     * gefilterte Liste öffnen und sich eine Ansicht als Lesezeichen merken lässt.
     *
     * @var array<string, mixed>|null
     */
    #[Url]
    public ?array $tableFilters = null;

    /**
     * Dateiarten, die der Rahmen im Dialog zeigt. TIFF zeigt der Browser nicht selbst; DokumentHerunterladen liefert es
     * zum Ansehen als PDF (Tiffanzeige, 4.12.2026).
     */
    public const array ANZEIGBAR = ['application/pdf', 'image/png', 'image/jpeg', 'image/tiff'];

    /** Gewählter Reiter, in der Adresse für Links und Lesezeichen */
    #[Url(as: 'reiter')]
    public ?string $activeTab = null;

    /** Ohne Reiter in der Adresse beginnt die Liste mit dem Eingang: dort liegt, was zu tun ist (8.12.2026) */
    public function mount(): void
    {
        $this->loadDefaultActiveTab();
    }

    public function getDefaultActiveTab(): string
    {
        return 'eingang';
    }

    /**
     * Eingang und Ablage (18.12.2026, Entscheidung „Ja, drei Reiter“: Eingang · Ablage · Postausgang). Die
     * früheren Bereichsreiter sind weg; Bereich und Klasse filtert der Trichter. Die beiden Reiter stehen nicht auf der
     * Seite, sondern als eigene Einträge in der Reiterleiste des Bereichs ({@see getNavigationItems()}).
     * Die Zahl am Reiter: wie viele Dokumente dort offen sind.
     *
     * Posteingang und gesichtete Dokumente getrennt (Fachkonzept 11.7, 23.11.2026, Entscheidung „Reiter klarer“):
     * Der Reiter „Eingang“ steht abgesetzt vorn und zeigt nur Neues; „Alle Dokumente“ und die Bereiche zeigen nur
     * klassifizierte Dokumente, also nichts, was noch im Eingang liegt.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $offen = fn (?\Closure $einschraenken = null): ?int => (function () use ($einschraenken): ?int {
            $abfrage = Dokument::query()->whereRaw(Dokument::OFFEN);
            app(Sichtbarkeit::class)->einschraenken((int) Auth::id(), $abfrage);
            if ($einschraenken !== null) {
                $einschraenken($abfrage);
            }

            return $abfrage->count() ?: null;
        })();

        $neu = fn (Builder $query): Builder => $query->where('dokument.status', Dokumentstatus::Neu->value);
        $gesichtet = fn (Builder $query): Builder => $query->where('dokument.status', '<>', Dokumentstatus::Neu->value);

        return [
            'eingang' => Tab::make('Eingang')->icon('heroicon-o-inbox-arrow-down')
                ->badge($offen($neu))->badgeColor('warning')
                ->modifyQueryUsing($neu)->excludeQueryWhenResolvingRecord(),
            'alle' => Tab::make('Ablage')->badge($offen($gesichtet))
                ->modifyQueryUsing($gesichtet)->excludeQueryWhenResolvingRecord(),
        ];
    }

    /**
     * Bereiche der Dokumentklassen, die die Person sehen darf, in der Reihenfolge der Arten
     *
     * @return list<string>
     */
    private function bereiche(): array
    {
        $sichtbar = app(Sichtbarkeit::class)->arten((int) Auth::id());

        return array_values(DB::table('dokumentklasse')->whereIn('schluessel', $sichtbar === [] ? [''] : $sichtbar)
            ->groupBy('bereich')->orderByRaw('min(reihenfolge)')->pluck('bereich')
            ->map(fn (mixed $bereich): string => (string) $bereich)->all());
    }

    /**
     * Zwei Reiter in der Leiste des Bereichs statt einem (18.12.2026): „Eingang“ zeigt alles Neue (Scans,
     * Uploads, E-Mails samt Anhängen), „Ablage“ alles Eingeordnete. Die Seiten E-Mails, Formulare und Stapelprüfung
     * stehen nicht mehr in der Leiste; wer dort ist, sieht „Eingang“ hervorgehoben.
     *
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        $hier = fn (): bool => original_request()->routeIs(self::getRouteName());
        $reiter = fn (): string => (string) (original_request()->query('reiter') ?? 'eingang');
        $eingangsseiten = [Maileingang::getRouteName(), Formulareingangsliste::getRouteName(), Stapelpruefung::getRouteName()];
        // Die Zahl am Reiter „Eingang“: offene Arbeitslisten der Dokumente, E-Mails und Formulare, die jetzt dort hängen
        $listen = array_merge(...array_map(fn (string $url): array => Reiterzaehler::listen($url),
            [self::getUrl(), Maileingang::getUrl(), Formulareingangsliste::getUrl()]));
        $offen = array_sum(array_map(fn (string $url): int => Reiterzaehler::anzahl($url),
            [self::getUrl(), Maileingang::getUrl(), Formulareingangsliste::getUrl()]));

        return [
            NavigationItem::make('Eingang')->key(self::class.'@eingang')
                ->icon('heroicon-o-inbox-arrow-down')
                ->activeWhen(fn (): bool => ($hier() && $reiter() === 'eingang') || original_request()->routeIs(...$eingangsseiten))
                ->sort(1)
                ->badge($offen > 0 ? (string) $offen : null)
                ->badgeTooltip($listen === [] ? null : implode(', ', array_map(fn (array $l): string => $l['titel'].': '.$l['anzahl'], $listen)))
                ->url(self::getUrl(['reiter' => 'eingang'])),
            NavigationItem::make('Ablage')->key(self::class.'@ablage')
                ->icon('heroicon-o-archive-box')
                ->activeWhen(fn (): bool => $hier() && $reiter() !== 'eingang')
                ->sort(2)
                ->url(self::getUrl(['reiter' => 'alle'])),
        ];
    }

    /** Woher ein Dokument im Eingang kommt: bei einer Mail und ihren Anhängen mit dem Absender */
    private static function herkunft(Dokument $record): string
    {
        return match (true) {
            $record->ist_mail => 'E-Mail von '.$record->mail_absender,
            $record->mail_absender !== null => 'Anhang von '.$record->mail_absender,
            default => $record->eingangsweg,
        };
    }

    public function getTitle(): string
    {
        return $this->imEingang() ? 'Eingang' : 'Ablage';
    }

    private function imEingang(): bool
    {
        return $this->activeTab === 'eingang';
    }

    public static function canAccess(): bool
    {
        $userId = Auth::id();

        return is_int($userId) && (Gate::allows(Recht::DokumenteBearbeiten->value) || app(Sichtbarkeit::class)->arten($userId) !== []);
    }

    public function content(Schema $schema): Schema
    {
        // Die Reiter stehen in der Leiste des Bereichs ({@see getNavigationItems()}), nicht noch einmal auf der Seite
        return $schema->components([EmbeddedTable::make()]);
    }

    /** Ein Dokument über eine gesperrte Person steht nicht in der Liste (Art. 18) */
    protected function zeileFaelltWegBei(): array
    {
        return ['einziger_partner_id'];
    }

    public function table(Table $table): Table
    {
        $bearbeiten = Recht::DokumenteBearbeiten;

        return $this->mitSpaltenfiltern($table
            ->query(function (): Builder {
                $abfrage = Dokument::liste();
                app(Sichtbarkeit::class)->einschraenken((int) Auth::id(), $abfrage);

                return $this->imEingang() ? Dokument::mitVorschlag($abfrage) : $abfrage;
            })
            ->modifyQueryUsing($this->modifyQueryWithActiveTab(...))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('eingangsdatum')->orderByDesc('id'))
            ->recordAction('ansehen')
            // Solange ein KI-Auftrag wartet oder läuft, alle 5 Sekunden neu laden (Balken, Ergebnis); sonst Ruhe
            ->poll(fn (): ?string => app(KiAuftraege::class)->inArbeit() ? '5s' : null)
            ->columns([
                Spalte::datum('eingangsdatum', 'Eingang')->sortable(),
                // Zweizeilig, damit die Liste auf 1280 px passt (24.11.2026); unten je die Nebenangabe
                ...Spalte::zweizeilig(
                    // ⚠-Symbol, wenn dieselbe Datei schon als anderes Dokument da ist (gleicher SHA-256, 24.11.2026), egal ob per
                    // Mail, Importordner oder Upload; der Tooltip nennt es
                    // Breite nach dem Fenster: 15rem bei 1280 px, 20rem ab 1366 px, damit nichts seitwärts rollt (22.12.2026)
                    Spalte::kurz('titel', 'Titel', 'clamp(15rem, 100vw - 65rem, 20rem)')->searchable()
                        ->icon(fn (Dokument $record): ?string => $this->gleicheDatei($record) !== [] ? 'heroicon-o-document-duplicate' : null)
                        ->iconPosition(IconPosition::After)->iconColor('warning')
                        ->tooltip(fn (Dokument $record): ?string => implode("\n", array_filter([
                            mb_strlen($record->titel) > 24 ? $record->titel : null,
                            $this->gleicheDatei($record) !== [] ? 'Gleiche Datei wie '.Dokumente::nennen($this->gleicheDatei($record)) : null,
                        ])) ?: null),
                    // In der Ablage Hauptklasse und weitere Klassen als Plaketten, im Eingang die Herkunft (18.12.2026)
                    TextColumn::make('art')->label(fn (): string => $this->imEingang() ? 'Herkunft' : 'Klassen')
                        ->getStateUsing(fn (Dokument $record): string => $this->imEingang() ? self::herkunft($record) : ($record->art ?? 'noch nicht klassifiziert'))
                        ->formatStateUsing(fn (Dokument $record, string $state): string => $this->imEingang() ? e($state)
                            : view('filament.teile.klassen-plaketten', ['haupt' => $record->art, 'weitere' => $record->weitere_klassen ?? []])->render())
                        ->html(),
                ),
                // Nur im Eingang: was die Erkennung vorschlägt und wie weit sie ist (11.9)
                TextColumn::make('vorschlag')->label('Vorschlag')->visible(fn (): bool => $this->imEingang())
                    ->getStateUsing(fn (Dokument $record): ?string => match (true) {
                        ($record->stapel_teile ?? 0) > 0 => 'aufgeteilt, '.(int) $record->stapel_teile_eingeordnet.' von '.(int) $record->stapel_teile.' Teilen eingeordnet',
                        ($record->vorschlag_teile ?? 0) > 1 => 'Stapel, '.$record->vorschlag_teile.' Teile',
                        default => $record->vorschlag,
                    })
                    ->placeholder('–')->color('info'),
                // Stand der KI je Dokument in allen Reitern (11.9, 23.11.2026): wartet (Platz), läuft (geschätzter Balken),
                // Fehler mit Meldung, gelesen; Abzeichen „Vorschlag“ (nicht übernommen) und „neu“ (noch von niemandem geöffnet)
                TextColumn::make('ki')->label('KI')
                    ->getStateUsing(fn (Dokument $record): string => $this->kiStatus($record)->text === KiStatus::OHNE ? KiStatus::OHNE : $this->kiStatus($record)->zustand)
                    ->formatStateUsing(fn (Dokument $record): string => view('filament.teile.ki-status', ['ki' => $this->kiStatus($record)])->render())
                    ->html()
                    ->tooltip(fn (Dokument $record): ?string => $this->kiStatus($record)->hinweis),
                Spalte::partner('bezuege', 'Betrifft', 'einziger_partner_id')->limit(30),
                ...Spalte::zweizeilig(
                    Spalte::status('status', 'Status')->hidden(fn (): bool => $this->imEingang())
                        ->color(fn (string $state): string => $state === Dokumentstatus::Neu->value ? 'warning' : 'gray'),
                    Spalte::kurz('belegnummer', 'Beleg')
                        ->url(fn (Dokument $record): ?string => $record->beleg_id !== null ? Querverweise::beleg($record->beleg_id) : null),
                ),
                // Seiten der neuesten Version (23.11.2026); „?“ = ließ sich nicht zählen, „–“ = ohne Seiten oder noch nicht gezählt.
                ...Spalte::zweizeilig(
                    Spalte::kurz('seiten', 'Seiten')->alignEnd()
                        ->formatStateUsing(fn (int $state): string => $state === 0 ? '?' : (string) $state)
                        ->tooltip(fn (Dokument $record): ?string => $record->seiten === 0 ? 'Die Seiten ließen sich nicht zählen (beschädigt oder mit Kennwort).' : null),
                    Spalte::kurz('versionen', 'Versionen'),
                ),
                // Ausgeblendet, damit die Liste passt (22.12.2026): Eine offene Sichtkontrolle zeigt schon ihr oranges Auge bei den Knöpfen
                IconColumn::make('sichtkontrolle_offen')->label('Sichtkontrolle')->toggleable(isToggledHiddenByDefault: true)
                    ->icon(fn (bool $state): string => $state ? 'heroicon-o-eye' : 'heroicon-o-check')
                    ->color(fn (bool $state): string => $state ? 'warning' : 'gray')
                    ->tooltip(fn (bool $state): string => $state ? 'Scan noch nicht geprüft' : 'geprüft oder nicht nötig'),
            ])
            ->filters([
                // Erledigte zunächst ausblenden (23.11.2026); ein Link auf ein bestimmtes Dokument findet es trotzdem
                TernaryFilter::make('erledigt')->label('Erledigte')->default(false)
                    ->placeholder('anzeigen')->trueLabel('nur erledigte')->falseLabel('ausblenden')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereRaw('not '.Dokument::OFFEN),
                        false: fn (Builder $query): Builder => $query->whereRaw(Dokument::OFFEN),
                        blank: fn (Builder $query): Builder => $query,
                    )
                    ->excludeWhenResolvingRecord(),
                SelectFilter::make('status')->label('Status')
                    ->options(array_column(array_map(fn (Dokumentstatus $s): array => [$s->value, $s->value], Dokumentstatus::cases()), 1, 0)),
                // Findet Haupt- und weitere Klassen, auch reine Ordnungsklassen (18.12.2026)
                SelectFilter::make('dokumentklasse')->label('Klasse')->options(fn (): array => $this->arten(mitOrdnung: true))
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null) ? $query
                        : $query->where(fn (Builder $query): Builder => $query->where('dokument.dokumentklasse', $data['value'])
                            ->orWhereExists(fn (\Illuminate\Database\Query\Builder $q) => $q->from('dokument_klasse as x')
                                ->whereColumn('x.dokument_id', 'dokument.id')->where('x.dokumentklasse', $data['value'])))),
                // Ersetzt die früheren Bereichsreiter (18.12.2026)
                SelectFilter::make('bereich')->label('Bereich')
                    ->options(fn (): array => array_combine($this->bereiche(), $this->bereiche()))
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null) ? $query
                        : $query->whereIn('dokument.dokumentklasse', DB::table('dokumentklasse')->where('bereich', $data['value'])->select('schluessel'))),
                SelectFilter::make('kennwort')->label('Kennwort')
                    ->options(['noetig' => 'PDF braucht ein Kennwort'])
                    ->query(fn (Builder $query, array $data): Builder => ($data['value'] ?? null) === 'noetig'
                        ? $query->whereRaw(Dokument::KENNWORT_NOETIG) : $query),
                SelectFilter::make('sichtkontrolle')->label('Sichtkontrolle')
                    ->options(['offen' => 'Scan noch nicht geprüft'])
                    ->query(fn (Builder $query, array $data): Builder => ($data['value'] ?? null) === 'offen'
                        ? $query->whereRaw(Dokument::SICHTKONTROLLE_OFFEN) : $query),
            ])
            ->recordActions([
                // Ansehen und gleich einordnen: links die Datei, rechts Klasse und was dazugehört (Einordnendialog, 23.11.2026)
                $this->ansehenAktion(),
                Action::make('sichtkontrolle')->label('Sichtkontrolle')->icon('heroicon-o-eye')->iconButton()->color('warning')
                    ->visible(fn (Dokument $record): bool => $record->sichtkontrolle_offen)
                    ->recht($bearbeiten, sonst: 'Sichtkontrolle bestätigen')
                    ->requiresConfirmation()->modalHeading('Scan geprüft?')
                    ->modalDescription('Bitte den Scan mit dem Papier vergleichen: alle Seiten, Vorder- und Rückseite mit Inhalt, '
                        .'gut lesbar, farbgetreu, wo Farbe eine Bedeutung hat. Die Bestätigung wird mit deinem Namen vermerkt. '
                        .'Das Papier wird gesammelt und frühestens nach dem Festschreiben der zugehörigen Buchung vernichtet.')
                    ->modalSubmitActionLabel('Vollständig und lesbar')
                    ->action(fn (Dokument $record) => $this->speichern(
                        fn () => app(Dokumente::class)->sichtkontrolleBestaetigen($record->letzte_version_id), 'Sichtkontrolle vermerkt',
                    )),
                // Geschützte PDF, deren Kennwort Fundus nicht kannte (11.7): einmal eingeben, Fundus legt sie ohne Schutz ab
                Action::make('kennwort')->label('Kennwort eingeben')->icon('heroicon-o-lock-open')->iconButton()->color('warning')
                    ->visible(fn (Dokument $record): bool => $record->kennwort_noetig)
                    ->recht($bearbeiten, sonst: 'Kennwort eingeben')
                    ->modalHeading('PDF mit Kennwort')
                    ->modalDescription('Die Datei ist mit einem Öffnungskennwort geschützt. Mit dem Kennwort legt Fundus sie als neue Version ohne Schutz ab; '
                        .'die Datei, wie sie ankam, bleibt Version 1. Das Kennwort wird nicht gespeichert. Kommen solche Dateien öfter, '
                        .'kann der Betrieb das Kennwort in FUNDUS_PDF_KENNWOERTER eintragen.')
                    ->schema([TextInput::make('kennwort')->label('Kennwort')->password()->revealable()->required()->autocomplete('off')])
                    ->modalSubmitActionLabel('Entsperren')
                    ->action(fn (array $data, Dokument $record) => $this->speichern(
                        fn () => app(Dokumente::class)->kennwortEingeben($record->id, (string) $data['kennwort']), 'Kennwortschutz entfernt',
                    )),
                // Eingang bearbeiten (11.7, 21.11.2026): teilen, Klasse wählen, Belegfelder prüfen, ablegen. Für jede PDF
                // (auch ein schon eingeordneter Stapel lässt sich teilen) und für neue Bilder und XML-Dateien.
                Action::make('stapel')->label('Eingang bearbeiten')->icon('heroicon-o-scissors')->iconButton()
                    ->visible(fn (Dokument $record): bool => ($record->ist_pdf || ($record->ist_lesbar && $record->status === 'neu')) && $record->stapel_stand !== 'aufgeteilt')
                    ->disabled(Rechtehinweis::fehlt($bearbeiten))
                    ->tooltip(fn (Dokument $record): string => Rechtehinweis::hinweis($bearbeiten)() ?? 'Eingang bearbeiten: teilen, einordnen, ablegen')
                    ->url(fn (Dokument $record): ?string => Gate::allows($bearbeiten->value) ? Stapelpruefung::getUrl(['version' => $record->letzte_version_id]) : null),
                // Seltener gebraucht: im Menü, damit die Zeile auf einen Laptop-Bildschirm passt
                ActionGroup::make([
                    // Eingeordnete Dokumente nachträglich ändern: Klasse, Titel, Belegangaben (Aenderndialog, 24.11.2026)
                    $this->aendernAktion(),
                    // Rechnung, Quittung, Kontoauszug … direkt als Beleg ins Kassenbuch (10.6); einmal reicht. Seit dem
                    // Einordnen in „Ansehen“ (23.11.2026) seltener gebraucht, darum im Menü
                    Action::make('alsBeleg')->label('Als Beleg erfassen')->icon('heroicon-o-document-plus')->link()
                        ->visible(fn (Dokument $record): bool => $record->passende_belegart !== null && $record->beleg_id === null)
                        ->recht(Recht::KassenbuchBuchen, sonst: 'Als Beleg erfassen')
                        ->modalDescription('Legt einen Beleg mit diesem Dokument an. Die Belegnummer vergibt Fundus; zuordnen zur Buchung dann im Kassenbuch.')
                        // Vorbelegt mit dem Vorschlag der Belegerkennung (E-Rechnung, GiroCode, KI; 10.6.1), Quelle je Feld
                        ->schema(fn (Dokument $record): array => Belegliste::belegfelder(vorschlag: app(Belegerkennung::class)->zumDokument($record->id)))
                        ->vorbelegen(fn (Dokument $record): array => [
                            'geschaeftsjahr_id' => Belegliste::aktuellesJahr(),
                            'belegart' => $record->passende_belegart,
                            'belegdatum' => $record->eingangsdatum,
                            ...Belegliste::vorschlagWerte(app(Belegerkennung::class)->zumDokument($record->id)),
                            'beschreibung' => Belege::dateiname($record->id),
                        ])
                        ->modalSubmitActionLabel('Beleg anlegen')
                        ->action(function (array $data, Dokument $record): void {
                            $beleg = null;
                            $betrag = Belegliste::betrag($data['betrag'] ?? null);
                            if ($this->regelnBeachten(function () use ($data, $record, $betrag, &$beleg): void {
                                $beleg = app(Belege::class)->anlegen((int) $data['geschaeftsjahr_id'], (string) $data['belegart'], (string) $data['belegdatum'],
                                    $data['aussteller'] ?? null, $betrag, $record->id,
                                    rechnungsnummer: ($data['rechnungsnummer'] ?? null) ?: null, iban: ($data['iban'] ?? null) ?: null,
                                    beschreibung: $data['beschreibung'] ?? null, zahlungsreferenz: ($data['zahlungsreferenz'] ?? null) ?: null);
                            }) && $beleg !== null) {
                                // Trefferquote der Erkennung (11.9): nur welche Felder geändert wurden, keine Werte
                                $vorschlag = app(Belegerkennung::class)->zumDokument($record->id);
                                if ($vorschlag !== null) {
                                    app(Belegerkennung::class)->ergebnisVermerken($vorschlag['id'], [...$data, 'betrag' => $betrag], $beleg);
                                }
                                Notification::make()->success()->title('Beleg '.DB::table('beleg')->where('id', $beleg)->value('belegnummer').' angelegt')->send();
                            }
                        }),
                    // Beitrittserklärung, die noch niemandem gehört: Aufnahmemaske öffnen, vorbelegt mit dem KI-Vorschlag (11.9, E-15)
                    $this->aufnahmeAusDokumentAktion()->link()
                        ->visible(fn (Dokument $record): bool => $record->dokumentklasse === Aufnahmevorschlaege::DOKUMENTKLASSE && $record->bezuege === null)
                        ->recht(Recht::MitgliedAendern, sonst: 'Als Mitglied aufnehmen'),
                    // Kündigung und Stammdatenänderung aus dem Schreiben (11.8): öffnet die Person mit dem passenden Schritt
                    // PDF-Kontoauszug, der schon Beleg ist: „Ansehen“ zeigt ihn als erledigt, die Umsätze fehlen ihm noch (10.7)
                    Action::make('auszugErfassen')->label('Als Kontoauszug erfassen')->icon('heroicon-o-building-library')->link()
                        ->visible(fn (Dokument $record): bool => $record->dokumentklasse === 'kontoauszug' && PdfKontoauszuege::erfassbar($record->id))
                        ->recht(Recht::KassenbuchBuchen, sonst: 'Als Kontoauszug erfassen')
                        ->action(fn (Dokument $record) => $this->auszuegePruefen([$record->id])),
                    Action::make('kuendigungErfassen')->label('Kündigung erfassen')->icon('heroicon-o-envelope-open')->link()->recht(Recht::MitgliedAendern)
                        ->visible(fn (Dokument $record): bool => $record->dokumentklasse === 'kuendigung' && self::mitgliedZum($record->id) !== null)
                        ->url(fn (Dokument $record): ?string => self::kuendigungErfassenUrl($record->id)),
                    // Papier-Mandat, das noch an keinem Mandat hängt (28.11.2026, A8): Mandat vorbelegt erfassen
                    Action::make('mandatErfassen')->label('SEPA-Mandat erfassen')->icon('heroicon-o-document-check')->link()->recht(Recht::BankverbindungMitgliedAendern)
                        ->visible(fn (Dokument $record): bool => $record->dokumentklasse === 'sepa_mandat' && Gate::allows(Recht::BankdatenSehen->value)
                            && self::mandatErfassenUrl($record->id) !== null)
                        ->url(fn (Dokument $record): ?string => self::mandatErfassenUrl($record->id)),
                    Action::make('stammdatenAendern')->label('Stammdaten ändern')->icon('heroicon-o-user')->link()->recht(Recht::MitgliedAendern)
                        ->visible(fn (Dokument $record): bool => $record->dokumentklasse === 'stammdatenaenderung' && self::partnerZum($record->id) !== null)
                        ->url(fn (Dokument $record): string => PartnerAnsicht::getUrl(['partner' => self::partnerZum($record->id)])),
                    // Steht die Klasse fest (Beleg, Mitglied oder andere Fachdaten daraus), ausgegraut mit dem Grund
                    // Hauptklasse und weitere Klassen (18.12.2026). Steht die Hauptklasse fest (Beleg, Mitglied oder
                    // andere Fachdaten daraus), ist nur sie gesperrt, mit dem Grund; weitere Klassen gehen immer
                    Action::make('klassifizieren')->label('Klassen')->icon('heroicon-o-tag')->link()
                        ->recht($bearbeiten)
                        ->modalHeading(fn (Dokument $record): string => 'Klassen von „'.$record->titel.'“')
                        ->schema(fn (Dokument $record): array => [
                            // Jederzeit änderbar, ohne Begründung (23.11.2026); das Änderungsprotokoll hält alte und neue Art fest
                            Select::make('dokumentklasse')->label('Hauptklasse')->options($this->arten())->required()
                                ->disabled($record->klasse_fest !== null)
                                ->erlaeuterung($record->klasse_fest !== null
                                    ? 'Die Hauptklasse steht fest: '.$record->klasse_fest.($record->beleg_id !== null ? ' Mit dem Beleg zusammen ändern: „Ändern“.' : '')
                                    : 'Bestimmt, was mit dem Dokument zu tun ist. Lässt sich ändern, bis Fachdaten daraus entstanden sind.'),
                            Select::make('weitere')->label('Weitere Klassen')->multiple()
                                ->options(fn (Get $get): array => array_diff_key($this->arten(mitOrdnung: true), [(string) $get('dokumentklasse') => true]))
                                ->erlaeuterung('Auch Klassen mit Recht und Frist: Sehen darf das Dokument dann nur, wer jede seiner Klassen sehen darf, '
                                    .'aufbewahrt wird es nach der längsten Frist. Ordnungsklassen sind reine Schlagworte.'),
                        ])
                        ->vorbelegen(fn (Dokument $record): array => [
                            'dokumentklasse' => $record->dokumentklasse,
                            'weitere' => app(Dokumente::class)->weitereKlassen($record->id),
                        ])
                        ->modalSubmitActionLabel('Speichern')
                        ->action(fn (array $data, Dokument $record) => $this->speichern(function () use ($data, $record): void {
                            DB::transaction(function () use ($data, $record): void {
                                if ($record->klasse_fest === null && ($data['dokumentklasse'] ?? null) !== $record->dokumentklasse) {
                                    app(Dokumente::class)->klassifizieren($record->id, (string) $data['dokumentklasse']);
                                }
                                app(Dokumente::class)->weitereKlassenSetzen($record->id, array_values(array_map(strval(...), (array) ($data['weitere'] ?? []))), (int) Auth::id());
                            });
                        })),
                    // Woran das Dokument hängt: Partner, Mitgliedschaft, Antrag oder Buchung (11.7; 23.11.2026)
                    Action::make('bezug')->label('Bezug')->icon('heroicon-o-link')->link()
                        ->recht($bearbeiten)
                        ->modalHeading('Bezug herstellen')
                        ->schema(Bezugsziel::felder())
                        ->vorbelegen(Bezugsziel::VORBELEGUNG)
                        ->modalSubmitActionLabel('Verknüpfen')
                        ->action(fn (array $data, Dokument $record) => $this->speichern(fn () => Bezugsziel::anlegen($record->id, $data), 'Verknüpft')),
                    // Falschen Bezug lösen, mit Begründung fürs Änderungsprotokoll (G10)
                    Action::make('bezugLoesen')->label('Bezug lösen')->icon('heroicon-o-link-slash')->link()->color('gray')
                        ->visible(fn (Dokument $record): bool => $record->hat_bezug)
                        ->recht($bearbeiten)
                        ->schema(fn (Dokument $record): array => [
                            Select::make('bezug_id')->label('Bezug')->required()->options(app(Dokumente::class)->bezuegeVon($record->id)),
                            Begruendungsfeld::korrektur(),
                        ])
                        ->modalSubmitActionLabel('Lösen')
                        ->action(fn (array $data, Dokument $record) => $this->speichern(function () use ($data, $record): void {
                            if (! array_key_exists((int) $data['bezug_id'], app(Dokumente::class)->bezuegeVon($record->id))) {
                                throw new \DomainException('Diesen Bezug gibt es an diesem Dokument nicht.');
                            }
                            app(Dokumente::class)->bezugLoesen((int) $data['bezug_id'], (string) $data['begruendung']);
                        }, 'Gelöst')),
                    Action::make('version')->label('Neue Version')->icon('heroicon-o-arrow-up-tray')->link()
                        ->recht($bearbeiten)
                        ->modalDescription('Zum Beispiel, wenn beim Scannen eine Seite fehlte. Die bisherige Version bleibt erhalten.')
                        ->schema([
                            $this->dateifeld(),
                            TextInput::make('grund')->label('Grund')->required()->maxLength(200),
                        ])
                        ->modalSubmitActionLabel('Hochladen')
                        ->action(fn (array $data, Dokument $record) => $this->mitDatei($data, fn (string $pfad, string $name) => app(Dokumente::class)
                            ->neueVersion($record->id, $pfad, $name, (string) $data['grund']), 'Neue Version gespeichert')),
                    Action::make('berichtigen')->label('Berichtigen')->icon('heroicon-o-pencil')->link()
                        ->recht($bearbeiten)
                        ->modalDescription('Das Eingangsdatum bestimmt Fristen (z. B. bei Kündigungen). Eine Änderung braucht eine Begründung.')
                        ->schema([
                            TextInput::make('titel')->label('Titel')->required()->maxLength(200),
                            DatePicker::make('eingangsdatum')->label('Eingangsdatum')->required()->live(),
                            $this->begruendung()->visible(fn (Get $get, Dokument $record): bool => $get('eingangsdatum') !== $record->eingangsdatum),
                        ])
                        ->vorbelegen(fn (Dokument $record): array => $record->only(['titel', 'eingangsdatum']))
                        ->modalSubmitActionLabel('Speichern')
                        ->action(fn (array $data, Dokument $record) => $this->speichern(function () use ($data, $record): void {
                            if ($data['titel'] !== $record->titel) {
                                app(Dokumente::class)->titelAendern($record->id, (string) $data['titel']);
                            }
                            if ($data['eingangsdatum'] !== $record->eingangsdatum) {
                                app(Dokumente::class)->eingangsdatumBerichtigen($record->id, (string) $data['eingangsdatum'], (string) ($data['begruendung'] ?? ''));
                            }
                        })),
                    Action::make('kiAuslesen')->label('Mit KI auslesen')->icon('heroicon-o-sparkles')->link()
                        // Grob vorab (ohne Abfrage je Zeile); was es genau zu lesen gibt, prüft KiAuslesen beim Klick
                        ->visible(fn (Dokument $record): bool => $this->kiBereit() && KiAuslesen::kommtInFrage($record->dokumentklasse))
                        ->recht($bearbeiten)
                        ->requiresConfirmation()
                        ->modalHeading(fn (Dokument $record): string => '„'.$record->titel.'“ mit KI auslesen?')
                        ->modalDescription(self::KI_HINWEIS)
                        ->modalSubmitActionLabel('Auslesen')
                        ->action(fn (Dokument $record) => $this->kiAnfordern([$record->id])),
                    // Nur im Eingang und solange nichts zugeordnet ist (11.7, 23.11.2026); die Datenbank prüft das selbst
                    Action::make('loeschen')->label('Löschen …')->icon('heroicon-o-trash')->color('danger')->link()
                        ->visible(fn (Dokument $record): bool => $record->im_eingang_loeschbar)
                        ->recht($bearbeiten)
                        ->modalHeading(fn (Dokument $record): string => '„'.$record->titel.'“ löschen?')
                        ->modalDescription(self::LOESCHEN_HINWEIS)
                        ->schema([$this->loeschgrund()])
                        ->modalSubmitActionLabel('Löschen')
                        ->action(fn (array $data, Dokument $record) => $this->speichern(
                            fn () => app(Dokumente::class)->imEingangLoeschen($record->id, (string) $data['grund']), 'Gelöscht',
                        )),
                ])->tooltip('Bearbeiten'),
            ])
            // Häkchen in allen Reitern (23.11.2026, Entscheidung): Klasse setzen, mit KI auslesen, löschen. Was für ein
            // markiertes Dokument nicht geht (löschen nach dem Einordnen, nichts zu lesen), überspringt die Aktion und sagt es
            ->toolbarActions([
                BulkAction::make('klasseSetzen')->label('Klasse setzen …')->icon('heroicon-o-tag')
                    ->recht($bearbeiten)
                    ->modalHeading('Klasse der markierten Dokumente setzen')
                    ->modalDescription('Gilt für alle markierten Dokumente, auch für schon eingeordnete; das Änderungsprotokoll hält die bisherige Klasse fest. '
                        .'Dokumente, aus denen schon ein Beleg, ein Mitglied oder andere Fachdaten entstanden sind, bleiben, wie sie sind.')
                    ->schema([Select::make('dokumentklasse')->label('Dokumentklasse')->options(fn (): array => $this->arten())->required()])
                    ->modalSubmitActionLabel('Setzen')
                    ->action(function (array $data, Collection $records): void {
                        $zuAendern = $records->filter(fn (mixed $r): bool => $r instanceof Dokument && $r->dokumentklasse !== $data['dokumentklasse']);
                        $ids = $zuAendern->filter(fn (Dokument $r): bool => $r->dokumentklasse === null || Dokumente::klasseFest($r->id) === null)
                            ->map(fn (Dokument $r): int => $r->id)->values()->all();
                        $fest = $zuAendern->count() - count($ids);
                        if ($fest > 0) {
                            Notification::make()->warning()->title($fest === 1 ? '1 Dokument übersprungen' : $fest.' Dokumente übersprungen')
                                ->body('Die Klasse steht fest, weil schon Fachdaten daraus entstanden sind.')->send();
                        }
                        $this->speichern(function () use ($ids, $data): void {
                            // Alles oder nichts, wie beim Löschen
                            DB::transaction(function () use ($ids, $data): void {
                                foreach ($ids as $id) {
                                    app(Dokumente::class)->klassifizieren($id, (string) $data['dokumentklasse']);
                                }
                            });
                        }, count($ids) === 1 ? '1 Dokument eingeordnet' : count($ids).' Dokumente eingeordnet');
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('kiAuslesen')->label('Mit KI auslesen')->icon('heroicon-o-sparkles')->color('gray')
                    ->recht($bearbeiten)
                    ->disabled(fn (): bool => ! $this->kiBereit())
                    ->tooltip(fn (): ?string => $this->kiBereit() ? null
                        : 'Die KI ist ausgeschaltet (Vereinsparameter „KI im Posteingang“ und „KI-Vorbelegung der Aufnahme“).')
                    ->requiresConfirmation()
                    ->modalHeading('Markierte Dokumente mit KI auslesen?')
                    ->modalDescription(self::KI_HINWEIS)
                    ->modalSubmitActionLabel('Auslesen')
                    ->action(fn (Collection $records) => $this->kiAnfordern(array_values($records->map(fn (mixed $r): int => (int) $r->getKey())->all())))
                    ->deselectRecordsAfterCompletion(),
                // Schon abgelegte PDF-Auszüge nachträglich mit den Umsätzen verbinden (10.7), einen nach dem anderen
                BulkAction::make('auszuegeErfassen')->label('Kontoauszüge prüfen')->icon('heroicon-o-building-library')->color('gray')
                    ->recht(Recht::KassenbuchBuchen)
                    ->action(function (Collection $records): void {
                        $ids = array_values($records->filter(fn (mixed $r): bool => $r instanceof Dokument && $r->dokumentklasse === 'kontoauszug'
                            && PdfKontoauszuege::erfassbar($r->id))->map(fn (mixed $r): int => (int) $r->getKey())->all());
                        if (($uebrig = $records->count() - count($ids)) > 0) {
                            Notification::make()->warning()->title($uebrig === 1 ? '1 Dokument übersprungen' : $uebrig.' Dokumente übersprungen')
                                ->body('Keine PDF der Klasse „Kontoauszug“ oder schon erfasst.')->send();
                        }
                        $ids = app(PdfKontoauszuege::class)->nachZeitraum($ids);
                        if ($ids !== []) {
                            $this->auszuegePruefen($ids);
                        }
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('mehrereLoeschen')->label('Markierte löschen …')->icon('heroicon-o-trash')->color('danger')
                    ->recht($bearbeiten)
                    ->modalHeading('Markierte Dokumente löschen?')
                    ->modalDescription(self::LOESCHEN_HINWEIS)
                    ->schema([$this->loeschgrund()])
                    ->modalSubmitActionLabel('Löschen')
                    ->action(function (array $data, Collection $records): void {
                        $ids = $records->filter(fn (mixed $r): bool => $r instanceof Dokument && $r->im_eingang_loeschbar)
                            ->map(fn (Dokument $r): int => $r->id)->values()->all();
                        if ($ids === []) {
                            // Den wahren Grund nennen, nicht nur die Regel
                            $gruende = DB::table('dokument')->whereIn('id', $records->modelKeys())
                                ->selectRaw('distinct fundus.dokument_eingang_sperrgrund(id) as grund')->pluck('grund')->filter()->sort()->implode('; ');
                            Notification::make()->warning()->title('Nichts gelöscht')
                                ->body('Löschen geht nur, solange ein Dokument oder eine E-Mail im Eingang liegt und nirgends zugeordnet ist. Grund: '.$gruende.'.')->send();

                            return;
                        }
                        $uebersprungen = $records->count() - count($ids);
                        $this->speichern(function () use ($ids, $data): void {
                            // Alles oder nichts: scheitert eins, bleibt der Eingang, wie er war
                            DB::transaction(function () use ($ids, $data): void {
                                foreach ($ids as $id) {
                                    // Ein mit markierter Anhang ist schon mit seiner Mail gegangen
                                    if (! DB::table('dokument')->where('id', $id)->exists()) {
                                        continue;
                                    }
                                    app(Dokumente::class)->imEingangLoeschen($id, (string) $data['grund']);
                                }
                            });
                        }, (count($ids) === 1 ? '1 Dokument gelöscht' : count($ids).' Dokumente gelöscht')
                            .($uebersprungen > 0 ? ", {$uebersprungen} übersprungen (schon eingeordnet oder verwendet)" : ''));
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->headerActions([
                // Derselbe Knopf wie unter „E-Mails“ (Fachkonzept 11.6), im Eingang, weil Anlagen aus Mails hier landen (8.12.2026)
                Maileingang::abrufenAktion()->visible(fn (): bool => $this->imEingang()),
                // E-Mails und Formulare haben keinen eigenen Reiter mehr (18.12.2026): Mails liegen als Dokument hier im
                // Eingang, ihre Arbeitsliste (zuordnen, antworten, weiterleiten) und die Formulare sind einen Klick entfernt
                Action::make('emails')->label('E-Mails')->icon('heroicon-o-envelope')->color('gray')
                    ->visible(fn (): bool => $this->imEingang() && Maileingang::canAccess())
                    ->url(fn (): string => Maileingang::getUrl()),
                Action::make('formulare')->icon('heroicon-o-clipboard-document-list')->color('gray')
                    ->label(fn (): string => 'Formulare'.(($n = DB::table('formulareingang')->where('status', 'bestaetigt')->count()) > 0 ? ' ('.$n.' offen)' : ''))
                    ->visible(fn (): bool => $this->imEingang() && Formulareingangsliste::canAccess())
                    ->url(fn (): string => Formulareingangsliste::getUrl()),
                // Eine, mehrere, ein ganzer Ordner oder ZIP-Dateien (23.11.2026); jede Datei wird ein eigenes Dokument
                Action::make('ablegen')->label('Dokumente ablegen')->icon('heroicon-o-plus')
                    ->recht($bearbeiten)
                    ->schema(fn (array $arguments): array => [
                        Zwischenablage::mehrere()->required(),
                        TextInput::make('titel')->label('Titel (nur bei einer Datei)')->maxLength(200)
                            ->erlaeuterung('Leer lassen: Fundus nimmt den Dateinamen, bei Ordnern und ZIP-Dateien mit dem Ordner davor '
                                .'(„Rechnungen 2027 › Bäckerei Krause“). Ändern lässt er sich später über „Berichtigen“.'),
                        Select::make('eingangsweg')->label('Eingang')->required()
                            ->options([Eingangsweg::Upload->value => 'Datei (Upload)', Eingangsweg::Scan->value => 'Papier, gescannt']),
                        DatePicker::make('eingangsdatum')->label('Eingangsdatum')->required()
                            ->erlaeuterung('Bei Papier der Tag, an dem es beim Verein ankam, nicht der Tag des Scannens.'),
                        Select::make('dokumentklasse')->label('Dokumentklasse (kann auch später)')->options($this->arten())
                            ->erlaeuterung('Gilt für alle Dateien. Leer lassen, wenn es verschiedene sind: Dann landen sie im Eingang.'),
                        Select::make('rolle')->label('Bezug zum Partner')->required()
                            ->options(array_column(array_map(fn (Bezugsrolle $r): array => [$r->value, $r->value], Bezugsrolle::cases()), 1, 0))
                            ->visible(isset($arguments['partner'])),
                    ])
                    ->modalDescription(fn (array $arguments): ?string => isset($arguments['partner'])
                        ? 'Wird gleich mit „'.self::partnername((int) $arguments['partner']).'“ verknüpft.' : null)
                    ->vorbelegen(['eingangsweg' => Eingangsweg::Upload->value, 'eingangsdatum' => now()->toDateString(), 'rolle' => Bezugsrolle::Betrifft->value])
                    ->modalSubmitActionLabel('Ablegen')
                    ->action(function (array $data, array $arguments): void {
                        $ergebnis = null;
                        $this->regelnBeachten(function () use ($data, $arguments, &$ergebnis): void {
                            $ergebnis = Zwischenablage::mitDateien($data, fn (array $dateien): Sammelergebnis => app(Sammelablage::class)->ablegen(
                                $dateien, Eingangsweg::from((string) $data['eingangsweg']), (string) $data['eingangsdatum'],
                                ($data['dokumentklasse'] ?? null) ?: null,
                                isset($arguments['partner']) ? (int) $arguments['partner'] : null,
                                Bezugsrolle::from((string) ($data['rolle'] ?? Bezugsrolle::Betrifft->value)),
                                ($data['titel'] ?? null) ?: null,
                            ));
                        });
                        if ($ergebnis instanceof Sammelergebnis) {
                            $meldung = Notification::make()->title($ergebnis->titel())->body($ergebnis->bericht() === '' ? null : nl2br(e($ergebnis->bericht())));
                            ($ergebnis->doppelt === [] && $ergebnis->uebersprungen === [] ? $meldung->success() : $meldung->warning()->persistent())->send();
                        }
                    }),
            ])
            ->emptyStateHeading(fn (): string => $this->imEingang() ? 'Der Eingang ist leer' : 'Hier ist nichts offen')
            ->emptyStateDescription('Belege, Schreiben und Verträge werden hier abgelegt. Erledigte Dokumente zeigt der Filter „Erledigte“. '
                .'Du siehst nur Dokumentklassen, für die du das Recht hast.'));
    }

    private static function partnername(int $partnerId): string
    {
        return (string) (Partner::zumStichtag(now()->toDateString())->find($partnerId)->anzeigename ?? 'Partner '.$partnerId);
    }

    /**
     * Inhalt des Fensters „Ansehen“: links die neueste Version als Vorschau (PDF, Bild; 23.11.2026), rechts Angaben, Versionen und Bezüge. Ein Klick auf eine ältere Version zeigt sie im selben
     * Rahmen. Ein eingelesener Kontoauszug (camt-XML) erscheint als Tabelle seiner Umsätze, mit Link in die Kontoumsatzliste.
     */
    public static function ansicht(int $dokumentId): View
    {
        $dokument = Dokument::liste()->find($dokumentId);
        $versionen = DB::table('dokument_version as v')
            ->leftJoin('users as h', 'h.id', '=', 'v.hochgeladen_von')
            ->leftJoin('users as s', 's.id', '=', 'v.sichtkontrolle_von')
            ->where('v.dokument_id', $dokumentId)
            ->orderByDesc('v.nummer')
            ->select('v.*', 'h.name as hochgeladen_von_name', 's.name as sichtkontrolle_von_name')
            ->get();
        $neueste = $versionen->first();

        return view('filament.seiten.dokument-ansicht', [
            'dokument' => $dokument,
            'versionen' => $versionen,
            // Links dasselbe wie beim Einordnen und im Belegfenster (Dokumentvorschau): PDF und Bild im Rahmen, eine
            // E-Mail lesbar, ein Kontoauszug als Umsätze. Vorher kannte diese Ansicht keine Mail, und erledigte Mails
            // zeigten nichts (4.12.2026)
            'vorschau' => $neueste === null ? null : Dokumentvorschau::daten($dokumentId, (int) $neueste->id, $neueste->mime, ''),
            'gleich' => app(Dokumente::class)->gleicheDateien([$dokumentId], (int) Auth::id())[$dokumentId] ?? [],
        ]);
    }

    /** Adresse einer Version: zum Ansehen im Rahmen oder (herunterladen) als Datei */
    public static function dateiadresse(int $versionId, bool $herunterladen = false): string
    {
        return route('filament.verwaltung.dokument.herunterladen', ['version' => $versionId, ...($herunterladen ? ['herunterladen' => 1] : [])]);
    }

    /**
     * Dokumentklassen, die die Person sehen darf (nur in die darf sie klassifizieren, 4.3). Ordnungsklassen nur auf
     * Wunsch: Sie taugen nicht als Hauptklasse.
     *
     * @return array<string, string>
     */
    private function arten(bool $mitOrdnung = false): array
    {
        $sichtbar = app(Sichtbarkeit::class)->arten((int) Auth::id());

        return DB::table('dokumentklasse')->whereIn('schluessel', $sichtbar === [] ? [''] : $sichtbar)->where('aktiv', true)
            ->when(! $mitOrdnung, fn (\Illuminate\Database\Query\Builder $q) => $q->where('nur_ordnung', false))
            ->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')
            ->mapWithKeys(fn (mixed $bezeichnung, mixed $schluessel): array => [(string) $schluessel => (string) $bezeichnung])->all();
    }

    private function dateifeld(): FileUpload
    {
        return Zwischenablage::feld()->required();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  callable(string, string): mixed  $schritt  bekommt Pfad und ursprünglichen Dateinamen
     */
    private function mitDatei(array $data, callable $schritt, string $erfolg): void
    {
        Zwischenablage::mitDatei($data, fn (string $pfad, string $name) => $this->speichern(fn () => $schritt($pfad, $name), $erfolg));
    }

    /** Erklärung im Löschdialog: was gelöscht wird und was bleibt (11.7) */
    private const string KI_HINWEIS = 'Fundus liest im Hintergrund, was das Sprachmodell zu diesen Dokumenten vorschlagen kann: im Eingang '
        .'Teilung, Klasse und Belegfelder, bei Rechnungen und Quittungen ohne Beleg die Belegfelder, bei Beitrittserklärungen die Angaben '
        .'zur Aufnahme. Das dauert je Dokument etwa eine Minute. Vorschläge ändern nichts, bis du speicherst; was schon übernommen ist, bleibt.';

    private ?bool $kiBereit = null;

    private ?int $kiDauer = null;

    /** @var array<int, KiStatus> je Dokument einmal je Anfrage berechnet (Zustand, Text und Tooltip fragen dreimal) */
    private array $kiStatus = [];

    /** @var array<int, list<\stdClass>>|null andere Dokumente mit gleicher Datei, für alle Zeilen der Seite auf einmal */
    private ?array $gleicheDateien = null;

    /** @return list<\stdClass> */
    private function gleicheDatei(Dokument $record): array
    {
        if ($this->gleicheDateien === null) {
            $seite = $this->getTableRecords();
            $zeilen = $seite instanceof \Illuminate\Support\Collection ? $seite->all() : $seite->items();
            $this->gleicheDateien = app(Dokumente::class)->gleicheDateien(
                array_values(array_map(fn (Dokument $d): int => (int) $d->id, $zeilen)), (int) Auth::id());
        }

        return $this->gleicheDateien[$record->id] ?? [];
    }

    private function kiStatus(Dokument $record): KiStatus
    {
        $this->kiDauer ??= app(KiAuftraege::class)->typischeDauer();

        return $this->kiStatus[$record->id] ??= KiStatus::zu($record, $this->kiDauer);
    }

    private function kiBereit(): bool
    {
        return $this->kiBereit ??= app(KiAuslesen::class)->bereit();
    }

    /** @param  list<int>  $ids */
    private function kiAnfordern(array $ids): void
    {
        ['angefordert' => $angefordert, 'uebersprungen' => $uebersprungen] = app(KiAuslesen::class)->anfordern($ids);
        Notification::make()->status($angefordert > 0 ? 'success' : 'warning')
            ->title($angefordert === 0 ? 'Nichts zu lesen' : ($angefordert === 1 ? '1 Dokument wird gelesen' : "{$angefordert} Dokumente werden gelesen"))
            ->body(($uebersprungen > 0 ? "{$uebersprungen} übersprungen: Bei ihnen gibt es nichts zu lesen, oder der Vorschlag ist schon übernommen. " : '')
                .($angefordert > 0 ? 'Die Vorschläge erscheinen in etwa einer Minute je Dokument.' : ''))
            ->send();
    }

    private const string LOESCHEN_HINWEIS = 'Nur für Dokumente im Eingang, die noch nicht eingeordnet oder zugeordnet sind, z. B. Werbung, versehentlich '
        .'hochgeladen, doppelt oder das Logo aus einer Mail. Datei und Eintrag verschwinden; wer wann mit welchem Grund gelöscht hat, '
        .'bleibt im Änderungsprotokoll. Eine E-Mail geht mit ihren Anhängen; ein noch ungeprüfter Partner-Vorschlag hindert nicht. Kopien in der externen Ablage kommen auf deren Löschliste.';

    private function loeschgrund(): TextInput
    {
        return TextInput::make('grund')->label('Grund')->required()->maxLength(200)
            ->erlaeuterung('Steht im Änderungsprotokoll, z. B. „doppelt hochgeladen“ oder „Logo aus Mail-Signatur“.');
    }

    private function begruendung(): Textarea
    {
        return Begruendungsfeld::korrektur();
    }

    /** Die laufende Mitgliedschaft der Person, zu der das Dokument gehört */
    /**
     * Partneransicht mit geöffnetem „Kündigung erfassen“ zu diesem Schreiben (11.8): Eingangsdatum und Bezug aus dem
     * Dokument. Null, wenn das Schreiben keine laufende Mitgliedschaft betrifft.
     */
    public static function kuendigungErfassenUrl(int $dokumentId): ?string
    {
        $m = self::mitgliedZum($dokumentId);

        return $m === null ? null : PartnerAnsicht::getUrl(['partner' => $m->partner_id, 'reiter' => 'uebersicht', 'action' => 'schritt',
            'actionArguments' => ['mitgliedschaft' => $m->id, 'schritt' => 'kuendigen', 'dokument' => $dokumentId]]);
    }

    /**
     * Partneransicht mit geöffnetem „SEPA-Mandat erfassen“ zu diesem Papier-Mandat (28.11.2026, A8). Null, wenn es
     * keinen Partner betrifft oder schon an einem Mandat hängt.
     */
    public static function mandatErfassenUrl(int $dokumentId): ?string
    {
        $partner = self::partnerZum($dokumentId);
        if ($partner === null || DB::table('sepa_mandat')->where('dokument_id', $dokumentId)->exists()) {
            return null;
        }

        return PartnerAnsicht::getUrl(['partner' => $partner, 'action' => 'mandatErteilen', 'actionArguments' => ['dokument' => $dokumentId]]);
    }

    private static function mitgliedZum(int $dokumentId): ?\stdClass
    {
        return DB::selectOne('select m.mitgliedschaft_id as id, m.partner_id from dokument_bezug b left join mitgliedschaft bm on bm.id = b.mitgliedschaft_id
              join mitgliedschaft_am(?::date) m on m.partner_id = coalesce(b.partner_id, bm.partner_id) and m.mitglied
             where b.dokument_id = ? order by m.mitgliedschaft_id desc limit 1', [now()->toDateString(), $dokumentId]);
    }

    private static function partnerZum(int $dokumentId): ?int
    {
        $id = DB::scalar('select coalesce(b.partner_id, m.partner_id) from dokument_bezug b left join mitgliedschaft m on m.id = b.mitgliedschaft_id where b.dokument_id = ? and coalesce(b.partner_id, m.partner_id) is not null order by b.id limit 1', [$dokumentId]);

        return $id === null ? null : (int) $id;
    }
}
