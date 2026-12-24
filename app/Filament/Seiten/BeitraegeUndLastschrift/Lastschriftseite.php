<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Filament\Ablauf\Ablaufstand;
use App\Filament\Ablauf\Lastschriftablauf;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Betragsfeld;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Rechtehinweis;
use App\Filament\Seiten\PostUndDokumente\Ausgangliste;
use App\Filament\Tabelle\Spalte;
use App\Filament\TestmailKnopf;
use App\Filament\Vorlagenfelder;
use App\Kommunikation\AndererWeg;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Lastschriftdateien;
use App\Lastschrift\Lastschriftlaeufe;
use App\Lastschrift\Ruecklastschriften;
use App\Lastschrift\Ruecklastschriftmitteilungen;
use App\Lastschrift\Sammelgutschriften;
use App\Lastschrift\Vorabankuendigungen;
use App\Protokoll\Erfassung;
use App\Protokoll\Zugriffe;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reiter „Lastschrift“ (Fachkonzept 8.3, Schritte 1 bis 3).
 *
 * Ohne gewählten Lauf zeigt die Seite die Vorschau für Einzugstermin und „fällig bis“: einziehbare
 * Positionen und Problemfälle mit Grund. „Lauf erstellen“ speichert die einziehbaren als
 * Momentaufnahme; danach zeigt die Seite den Lauf mit Status, Freigabe und Verwerfen. Die IBAN
 * erscheint nur mit dem Recht „Bankdaten sehen“, sonst gekürzt (TOMs, Datenminimierung).
 *
 * Die Regeln stehen in App\Lastschrift\Lastschriftlaeufe.
 */
final class Lastschriftseite extends Listenseite
{
    use ZeigtZaehler;

    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Lastschrift';

    protected static ?string $title = 'Lastschrift';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'lastschrift';

    /** gewählter Lauf; null = Vorschau für einen neuen Lauf */
    #[Url]
    public ?int $lauf = null;

    /** Arbeitsliste „Rücklastschriften klären“ über alle Läufe */
    #[Url]
    public bool $ruecklaeufer = false;

    /** ausdrücklich „Neuer Lauf“ gewählt; sonst öffnet die Seite den jüngsten offenen Lauf */
    #[Url]
    public bool $neu = false;

    #[Url]
    public ?string $termin = null;

    #[Url]
    public ?string $bis = null;

    /** @var array{zeilen: list<array<string, mixed>>, kopf: string}|null je Anfrage einmal gerechnet */
    private ?array $stand = null;

    /** @var list<\stdClass>|null */
    private ?array $laeufe = null;

    private ?int $offeneRuecklaeufer = null;

    /** @var array<int, array<string, mixed>>|null offene Vorabankündigungen des Laufs je Mandat, einmal je Anfrage */
    private ?array $vorabOffen = null;

    protected static array $rechte = [Recht::LastschriftSehen];

    public function mount(): void
    {
        // Vorschlag: Einzug in einer Woche, alles bis dahin Fällige
        $this->termin ??= now()->addWeek()->toDateString();
        $this->bis ??= $this->termin;
        // Ohne Auswahl den Lauf zeigen, der noch Arbeit macht, statt der Vorschau (Backlog 24.11.2026)
        if ($this->lauf === null && ! $this->ruecklaeufer && ! $this->neu) {
            $this->lauf = app(Lastschriftablauf::class)->offenerLauf();
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Html::make(fn (): View => $this->ablauf()->ansicht())->visible(fn (): bool => ! $this->ruecklaeufer),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $bankdaten = Gate::allows(Recht::BankdatenSehen->value);

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($this->stand()['zeilen'])->keyBy('forderung_id'))
            ->defaultPaginationPageOption(100)
            ->description(fn (): HtmlString => new HtmlString($this->stand()['kopf']))
            ->columns([
                Spalte::mitgliedsnummer(),
                Spalte::partner('name', 'Name')
                    ->description(fn (array $record): string => $record['bezug']),
                Spalte::geld('betrag', 'Betrag')
                    ->description(fn (array $record): string => 'fällig '.Anzeige::datum($record['faellig_am'])),
                TextColumn::make('mandatsreferenz')->label('Mandat')->placeholder('–')
                    ->description(fn (array $record): ?string => $record['mandatsreferenz'] === null ? null : $record['sequenz'].', erteilt '.Anzeige::datum((string) $record['mandat_erteilt_am'])),
                TextColumn::make('iban')->label('IBAN')->placeholder('–')
                    ->formatStateUsing(fn (string $state): string => $bankdaten ? Bankverbindungen::ibanAnzeigen($state) : substr($state, 0, 4).' … '.substr($state, -4))
                    ->description(fn (array $record): ?string => $bankdaten ? $record['kontoinhaber'] : null),
                Spalte::text('verwendungszweck', 'Verwendungszweck'),
                TextColumn::make('gruende')->label('Problem')->wrap()->color('danger')->placeholder('')
                    ->state(fn (array $record): ?string => $record['gruende'] === [] ? null : implode('; ', $record['gruende'])),
                // Mitteilung zur Rücklastschrift (4.12.2026): wann angeschrieben, ob das Schreiben noch im Ausgang wartet
                TextColumn::make('angeschrieben')->label('Angeschrieben')->placeholder('–')
                    ->visible(fn (): bool => $this->ruecklaeufer)
                    ->state(fn (array $record): ?string => ($record['angeschrieben'] ?? null) === null ? null : Anzeige::datum($record['angeschrieben']['am']))
                    ->description(fn (array $record): ?string => ($record['angeschrieben']['im_ausgang'] ?? false) ? 'im Ausgang' : null),
            ])
            ->recordActions([
                // Diesen Zahler hat die Kasse selbst informiert (23.11.2026)
                $this->vorabAnders('vorabAndersZeile', true),
                // Von der Rücklastschrift zum Umsatz der Rückbuchung im Kassenbuch (Verknüpfungen V7)
                Action::make('rueckbuchung')->label('Rückbuchung')->icon('heroicon-o-banknotes')->link()->color('gray')
                    ->visible(fn (array $record): bool => ($record['rueckbuchung'] ?? null) !== null && Querverweise::kontoumsatz((int) $record['rueckbuchung']) !== null)
                    ->url(fn (array $record): ?string => ($record['rueckbuchung'] ?? null) === null ? null : Querverweise::kontoumsatz((int) $record['rueckbuchung'])),
                Action::make('ruecklastschrift')->label('Rücklastschrift')->icon('heroicon-o-arrow-uturn-left')->link()->color('danger')
                    ->visible(fn (array $record): bool => ! $this->ruecklaeufer && in_array($this->laufkopf()?->status, ['gutgeschrieben', 'abgeschlossen'], true)
                        && ($record['position_id'] ?? null) !== null && ($record['ruecklastschrift'] ?? null) === null)
                    ->recht(Recht::LastschriftErstellen)
                    ->modalHeading(fn (array $record): string => 'Rücklastschrift: '.($record['name'] ?? $record['bezug']))
                    ->modalDescription('Die Zahlung wird aufgehoben, die Forderung ist wieder offen und erscheint in „Rücklastschriften klären“. Die Rückbuchung der Bank (mit Gebühr) im Kassenbuch als Splittbuchung buchen.')
                    ->schema([
                        Select::make('code')->label('Rückgabegrund')->required()->live()
                            ->options(collect(Ruecklastschriften::GRUENDE)->map(fn (array $g, string $code): string => "{$code} {$g[0]}")->all())
                            ->afterStateUpdated(fn ($state, $set) => $set('sperren', (bool) (Ruecklastschriften::GRUENDE[$state][1] ?? false))),
                        DatePicker::make('tag')->label('Rückgabetag')->required()->default(now()->toDateString())->beforeOrEqual('today'),
                        Select::make('kontoumsatz')->label('Rückbuchung auf dem Konto (optional)')
                            ->options(fn (): array => app(Ruecklastschriften::class)->rueckbuchungen((int) $this->lauf))->live()
                            ->afterStateUpdated(function ($state, $set, array $record): void {
                                $set('gebuehr', filled($state) && app(Ruecklastschriften::class)->gebuehrWeiterbelasten()
                                    ? app(Ruecklastschriften::class)->gebuehrVorschlag((int) $record['position_id'], (int) $state) : null);
                            }),
                        Toggle::make('sperren')->label('Mandat sperren')
                            ->hintIcon('heroicon-o-information-circle', 'Gesperrt zieht kein Lauf mehr ein, bis das Mandat entsperrt oder ein neues erteilt ist. Vorschlag je nach Grund; bei fehlender Deckung bleibt es aktiv.'),
                        Betragsfeld::make('gebuehr', 'Gebühr der Bank weiterbelasten (optional)')->visible(fn (): bool => app(Ruecklastschriften::class)->gebuehrWeiterbelasten())->erlaeuterung('Nur die Gebühr, die die Bank berechnet hat. Nennt der Kontoauszug sie, steht sie nach der Wahl der Rückbuchung schon hier. Es entsteht eine eigene Forderung zur Überweisung.'),
                        Textarea::make('bemerkung')->label('Bemerkung (optional)')->rows(2),
                    ])
                    ->modalSubmitActionLabel('Erfassen')
                    ->action(function (array $data, array $record): void {
                        $umsatz = filled($data['kontoumsatz'] ?? null) ? (int) $data['kontoumsatz'] : null;
                        $bemerkung = filled($data['bemerkung'] ?? null) ? (string) $data['bemerkung'] : null;
                        if ($this->regelnBeachten(fn () => app(Ruecklastschriften::class)->erfassen((int) auth()->id(), (int) $record['position_id'],
                            (string) $data['code'], (string) $data['tag'], $umsatz, (bool) ($data['sperren'] ?? false), $bemerkung, filled($data['gebuehr'] ?? null) ? (string) $data['gebuehr'] : null))) {
                            Notification::make()->success()->title('Rücklastschrift erfasst')->send();
                            $this->neuLaden();
                        }
                    }),
            ])
            ->checkIfRecordIsSelectableUsing(fn (): bool => $this->ruecklaeufer)
            ->toolbarActions([$this->anschreibenAktion()])
            ->headerActions([
                // Lauf wählen und Neuer Lauf als zwei Knöpfe, wie bei allen Abläufen (Baukasten „Ablauf“)
                Action::make('waehlen')->label('Lauf wählen')->modalSubmitActionLabel('Anzeigen')->icon('heroicon-o-queue-list')->color('gray')
                    ->visible(fn (): bool => $this->laufauswahl() !== [])
                    ->schema([Select::make('lauf')->label('Lauf')->required()->options(fn (): array => $this->laufauswahl())])
                    ->vorbelegen(fn (): array => ['lauf' => $this->lauf])
                    ->action(function (array $data): void {
                        $this->ruecklaeufer = false;
                        $this->neu = false;
                        $this->lauf = (int) $data['lauf'];
                        $this->neuLaden();
                    }),
                // Alle Läufe mit Zahlen und Jahresfilter (6.12.2026, Ziel der Statistik)
                Action::make('alle')->label('Alle Läufe')->icon('heroicon-o-table-cells')->color('gray')
                    ->visible(fn (): bool => $this->laufauswahl() !== [])->url(Lastschriftlaufliste::getUrl()),
                Action::make('neu')->label('Neuer Lauf')->icon('heroicon-o-plus')->color('gray')
                    ->visible(fn (): bool => $this->lauf !== null || $this->ruecklaeufer)
                    ->action(function (): void {
                        $this->ruecklaeufer = false;
                        $this->neu = true;
                        $this->lauf = null;
                        $this->neuLaden();
                    }),
                // Die Arbeitsliste war nur über die Startseite erreichbar (4.12.2026): hier daneben, mit Zahl der offenen Fälle
                Action::make('ruecklaeufer')->label('Rücklastschriften klären')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->badge(fn (): ?int => $this->offeneRuecklaeufer() ?: null)->badgeColor('danger')
                    ->visible(fn (): bool => ! $this->ruecklaeufer && $this->offeneRuecklaeufer() > 0)
                    ->action(function (): void {
                        $this->ruecklaeufer = true;
                        $this->neu = false;
                        $this->lauf = null;
                        $this->neuLaden();
                    }),
                Action::make('termin')->label(fn (): string => 'Einzug '.Anzeige::datum((string) $this->termin).', fällig bis '.Anzeige::datum((string) $this->bis))->modalSubmitActionLabel('Anzeigen')
                    ->icon('heroicon-o-calendar')->color('gray')
                    ->visible(fn (): bool => $this->lauf === null && ! $this->ruecklaeufer)
                    ->schema([
                        DatePicker::make('termin')->label('Einzugstermin')->required()->after('today')
                            ->hintIcon('heroicon-o-information-circle', 'Tag, an dem die Bank abbucht. Die Bank braucht Vorlauf; die Vorabankündigung muss vorher beim Mitglied sein.'),
                        DatePicker::make('bis')->label('Forderungen fällig bis')->required()
                            ->hintIcon('heroicon-o-information-circle', 'Alle offenen Forderungen, die bis zu diesem Tag fällig sind, kommen in die Auswahl.'),
                    ])
                    ->vorbelegen(fn (): array => ['termin' => $this->termin, 'bis' => $this->bis])
                    ->action(function (array $data): void {
                        $this->termin = (string) $data['termin'];
                        $this->bis = (string) $data['bis'];
                        $this->neuLaden();
                    }),
                Action::make('erstellen')->label('Lauf erstellen')->icon('heroicon-o-plus')
                    ->visible(fn (): bool => $this->lauf === null && ! $this->ruecklaeufer)
                    ->recht(Recht::LastschriftErstellen)
                    ->requiresConfirmation()
                    ->modalHeading('Lastschriftlauf erstellen')
                    ->modalDescription(fn (): string => $this->erstellenText())
                    ->schema([Begruendungsfeld::kommentar()])
                    ->modalSubmitActionLabel('Erstellen')
                    ->action(function (array $data): void {
                        [$termin, $bis] = [(string) $this->termin, (string) $this->bis];
                        $kommentar = filled($data['kommentar'] ?? null) ? (string) $data['kommentar'] : null;
                        $id = null;
                        if ($this->regelnBeachten(function () use (&$id, $termin, $bis, $kommentar): void {
                            $id = app(Lastschriftlaeufe::class)->erstellen((int) auth()->id(), $termin, $bis, $kommentar);
                        })) {
                            Notification::make()->success()->title('Lastschriftlauf erstellt')->body('Jetzt muss er freigegeben werden.')->send();
                            $this->lauf = $id;
                            $this->neuLaden();
                        }
                    }),
                // Vom gutgeschriebenen Lauf zur Sammelgutschrift im Kassenbuch (Verknüpfungen V7, 6.12.2026)
                Action::make('sammelgutschrift')->label('Sammelgutschrift im Kassenbuch')->icon('heroicon-o-banknotes')->color('gray')
                    ->visible(fn (): bool => in_array($this->laufkopf()?->status, ['gutgeschrieben', 'abgeschlossen'], true) && $this->sammelgutschriftUrl() !== null)
                    ->url(fn (): ?string => $this->sammelgutschriftUrl()),
                Action::make('freigeben')->label('Freigeben')->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn (): bool => $this->laufkopf()?->status === 'erstellt')
                    // Ausgegraut statt Fehlermeldung beim Klick: wer erstellt hat, gibt nicht selbst frei (I8)
                    ->disabled(fn (): bool => (Rechtehinweis::fehlt(Recht::LastschriftFreigeben))() || ! $this->darfFreigeben())
                    ->tooltip(fn (): ?string => (Rechtehinweis::hinweis(Recht::LastschriftFreigeben))()
                        ?? ($this->darfFreigeben() ? null : 'Diesen Lauf hast du erstellt; freigeben muss eine andere Person (Vier-Augen-Prinzip).'))
                    ->requiresConfirmation()
                    ->modalHeading('Lastschriftlauf freigeben')
                    ->modalDescription(fn (): string => sprintf('%d Lastschriften über zusammen %s, Einzug am %s. Bitte Positionen und Summe vorher prüfen.',
                        (int) $this->laufkopf()?->anzahl, Anzeige::euro((string) $this->laufkopf()?->summe), Anzeige::datum((string) $this->laufkopf()?->faelligkeit)))
                    ->schema([Textarea::make('bemerkung')->label('Bemerkung (optional)')->rows(2)])
                    ->modalSubmitActionLabel('Freigeben')
                    ->action(function (array $data): void {
                        $lauf = (int) $this->lauf;
                        $bemerkung = filled($data['bemerkung'] ?? null) ? (string) $data['bemerkung'] : null;
                        if ($this->regelnBeachten(fn () => app(Lastschriftlaeufe::class)->freigeben((int) auth()->id(), $lauf, $bemerkung))) {
                            Notification::make()->success()->title('Lastschriftlauf freigegeben')->send();
                            $this->neuLaden();
                        }
                    }),
                Action::make('vorab')->label('Vorabankündigungen erzeugen')->icon('heroicon-o-envelope')
                    ->visible(fn (): bool => in_array($this->laufkopf()?->status, ['freigegeben', 'datei_erzeugt'], true)
                        && app(Vorabankuendigungen::class)->stand((int) $this->lauf)['offen'] > 0)
                    ->recht(Recht::LastschriftErstellen)
                    ->modalHeading('Vorabankündigungen erzeugen')
                    ->modalDescription(fn (): string => sprintf('%d Zahler bekommen eine Vorabankündigung, je nach Kanalwahl per E-Mail oder Brief. Sie warten im Ausgang, lassen sich dort einzeln bearbeiten und gehen erst nach der Freigabe hinaus. Spätestens am %s müssen sie beim Zahler sein. Wer nicht erreichbar ist, bleibt offen.',
                        app(Vorabankuendigungen::class)->stand((int) $this->lauf)['offen'], Anzeige::datum(app(Vorabankuendigungen::class)->stand((int) $this->lauf)['spaetestens'])))
                    ->schema([
                        ...Vorlagenfelder::paar(Vorabankuendigungen::ZWECK),
                    ])
                    ->modalSubmitActionLabel('Erzeugen')
                    // Vorher die Ankündigung des ersten Zahlers an die eigene Adresse (19.11.2026); der Dialog bleibt offen
                    ->extraModalFooterActions(fn (Action $action): array => [TestmailKnopf::fuss($action)])
                    ->action(function (array $data, array $arguments, Action $action): void {
                        $lauf = (int) $this->lauf;
                        $vorlagen = Vorlagenfelder::gewaehlt($data);
                        if (TestmailKnopf::istTest($arguments)) {
                            TestmailKnopf::melden($vorlagen['email'] === null ? ['ok' => false, 'text' => 'Bitte zuerst eine E-Mail-Vorlage wählen.']
                                : app(Vorabankuendigungen::class)->testmail(TestmailKnopf::ich(), $lauf, $vorlagen['email']), $action);

                            return;
                        }
                        $ergebnis = null;
                        if ($this->regelnBeachten(function () use (&$ergebnis, $lauf, $vorlagen): void {
                            $ergebnis = app(Vorabankuendigungen::class)->erzeugen((int) auth()->id(), $lauf, $vorlagen);
                        }) && $ergebnis !== null) {
                            $n = Notification::make()->title("{$ergebnis['erzeugt']} Vorabankündigungen erzeugt")
                                ->actions($ergebnis['erzeugt'] > 0 && Ausgangliste::canAccess() ? [Action::make('ausgang')->label('Zum Ausgang')->button()->url(Ausgangliste::getUrl())] : []);
                            if ($ergebnis['uebersprungen'] !== []) {
                                $n->warning()->body(count($ergebnis['uebersprungen']).' noch offen: '.implode('; ', array_slice($ergebnis['uebersprungen'], 0, 10))
                                    .(count($ergebnis['uebersprungen']) > 10 ? ' …' : ''))->persistent();
                            } else {
                                $n->success();
                            }
                            $n->send();
                            $this->neuLaden();
                        }
                    }),
                $this->vorabAnders('vorabAnders', false),
                Action::make('datei')->label('Datei erzeugen')->icon('heroicon-o-document-arrow-down')->color('success')
                    ->visible(fn (): bool => in_array($this->laufkopf()?->status, ['freigegeben', 'datei_erzeugt'], true))
                    ->recht(Recht::LastschriftErstellen)
                    ->modalHeading('Lastschriftdatei erzeugen')
                    ->modalDescription('Vorher prüft Fundus jede Position erneut (Mandat, Kontowechsel, Mitgliedschaft, Vereinbarung, offener Betrag). Was sich seit der Freigabe geändert hat, fällt mit Grund heraus und kommt in einen späteren Lauf.')
                    ->schema([Select::make('geldkonto')->label('Einzugskonto des Vereins')->required()
                        ->options(fn (): array => app(Lastschriftdateien::class)->einzugskonten((string) $this->laufkopf()?->faelligkeit))
                        ->default(fn (): ?int => array_key_first(app(Lastschriftdateien::class)->einzugskonten((string) $this->laufkopf()?->faelligkeit)))])
                    ->modalSubmitActionLabel('Erzeugen')
                    ->action(function (array $data): void {
                        $lauf = (int) $this->lauf;
                        $ergebnis = null;
                        if ($this->regelnBeachten(function () use (&$ergebnis, $lauf, $data): void {
                            $ergebnis = app(Lastschriftdateien::class)->erzeugen((int) auth()->id(), $lauf, (int) $data['geldkonto']);
                        }) && $ergebnis !== null) {
                            Notification::make()->success()->title('Lastschriftdatei erzeugt')
                                ->body(sprintf('%d Lastschriften über %s.%s Jetzt herunterladen und bei der Bank einreichen.', $ergebnis['anzahl'], Anzeige::euro($ergebnis['summe']),
                                    $ergebnis['ausgeschlossen'] === [] ? '' : ' '.count($ergebnis['ausgeschlossen']).' Positionen sind herausgefallen, siehe Spalte „Problem“.'))
                                ->persistent()->send();
                            $this->neuLaden();
                        }
                    }),
                Action::make('herunterladen')->label('Datei herunterladen')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->visible(fn (): bool => $this->lauf !== null && app(Lastschriftdateien::class)->letzte($this->lauf) !== null)
                    ->recht(Recht::LastschriftErstellen)
                    ->action(function (): StreamedResponse {
                        $datei = app(Lastschriftdateien::class)->letzte((int) $this->lauf) ?? throw new \DomainException('Keine Datei.');
                        $inhalt = Crypt::decryptString((string) $datei->inhalt_verschluesselt);
                        // Die Datei enthält IBAN und Namen aller Zahlungspflichtigen: jeder Abruf ins Zugriffsprotokoll (18.3)
                        Zugriffe::export((int) auth()->id(), 'Lastschriftdatei '.$datei->nachricht_id, null, (int) $datei->anzahl, 'Einreichung bei der Bank');

                        return response()->streamDownload(function () use ($inhalt): void {
                            echo $inhalt;
                        }, $datei->nachricht_id.'.xml', ['Content-Type' => 'application/xml']);
                    }),
                Action::make('eingereicht')->label('Eingereicht')->icon('heroicon-o-building-library')
                    ->visible(fn (): bool => $this->laufkopf()?->status === 'datei_erzeugt')
                    ->recht(Recht::LastschriftErstellen)
                    ->modalHeading('Einreichung bei der Bank bestätigen')
                    ->modalDescription(fn (): string => 'Danach lässt sich der Lauf nicht mehr verwerfen. Als bezahlt gelten die Forderungen erst, wenn die Sammelgutschrift im Kassenbuch gebucht ist.'
                        .(($offen = ($stand = app(Vorabankuendigungen::class)->stand((int) $this->lauf))['offen'] + $stand['im_ausgang']) > 0 ? " Achtung: {$offen} Zahler sind noch nicht vorab angekündigt." : ''))
                    ->schema([
                        DatePicker::make('tag')->label('Eingereicht am')->required()->default(now()->toDateString())->beforeOrEqual('today'),
                        Textarea::make('bemerkung')->label('Bemerkung (optional)')->rows(2),
                    ])
                    ->modalSubmitActionLabel('Bestätigen')
                    ->action(function (array $data): void {
                        $lauf = (int) $this->lauf;
                        $bemerkung = filled($data['bemerkung'] ?? null) ? (string) $data['bemerkung'] : null;
                        if ($this->regelnBeachten(fn () => app(Lastschriftdateien::class)->eingereicht((int) auth()->id(), $lauf, (string) $data['tag'], $bemerkung))) {
                            Notification::make()->success()->title('Einreichung bestätigt')->send();
                            $this->neuLaden();
                        }
                    }),
                Action::make('gutschrift')->label('Sammelgutschrift zuordnen')->icon('heroicon-o-banknotes')->color('success')
                    ->visible(fn (): bool => $this->laufkopf()?->status === 'eingereicht')
                    ->recht(Recht::LastschriftErstellen)
                    ->modalHeading('Sammelgutschrift zuordnen')
                    ->modalDescription('Zur Auswahl stehen gebuchte Eingänge auf dem Einzugskonto, deren Betrag zur Datei oder zu einem Sammelauftrag (Erst- oder Folgelastschrift) passt. Hast du im Banking einen Einzug ergänzt, ist die Gutschrift höher: Der Mehrbetrag bleibt als offener Eingang und wird unter „Zahlungseingänge“ zugeordnet. Danach gelten die Forderungen als bezahlt. Fehlt die Gutschrift hier, zuerst den Kontoumsatz im Kassenbuch buchen.')
                    ->schema([CheckboxList::make('umsaetze')->label('Kontoumsatz')->required()
                        ->options(fn (): array => collect(app(Sammelgutschriften::class)->vorschlaege((int) $this->lauf))
                            ->mapWithKeys(fn (\stdClass $u): array => [(int) $u->id => Anzeige::datum((string) $u->buchungstag).': '.Anzeige::euro((string) $u->betrag)
                                .($u->mehrbetrag === null ? '' : ' (Mehrbetrag '.Anzeige::euro((string) $u->mehrbetrag).', bleibt offener Eingang)').' '.($u->verwendungszweck ?? '')])->all())])
                    ->modalSubmitActionLabel('Zuordnen')
                    ->action(function (array $data): void {
                        $lauf = (int) $this->lauf;
                        $umsaetze = array_values(array_map('intval', (array) ($data['umsaetze'] ?? [])));
                        if ($this->regelnBeachten(fn () => app(Sammelgutschriften::class)->zuordnen((int) auth()->id(), $lauf, $umsaetze))) {
                            Notification::make()->success()->title('Sammelgutschrift zugeordnet')->body('Die Forderungen des Laufs gelten jetzt als bezahlt.')->send();
                            $this->neuLaden();
                        }
                    }),
                Action::make('kontoauszug')->label(fn (): string => 'Rückläufer aus dem Kontoauszug ('.count(app(Ruecklastschriften::class)->ausKontoauszug()).')')
                    ->icon('heroicon-o-arrow-uturn-left')->color('danger')
                    ->visible(fn (): bool => app(Ruecklastschriften::class)->ausKontoauszug() !== [])
                    ->recht(Recht::LastschriftErstellen)
                    ->modalHeading('Rückläufer aus dem Kontoauszug übernehmen')
                    ->modalDescription('Diese Abbuchungen nennen die Referenz einer Fundus-Lastschrift. Übernommen wird mit dem Grund der Bank, dem Abbuchungstag als Rückgabetag und der Abbuchung als Rückbuchung; das Mandat wird gesperrt, wo der Grund es nahelegt. Die Zahlung wird aufgehoben, die Forderung ist wieder offen.')
                    ->modalWidth(Dialogbreite::NORMAL)
                    ->schema([CheckboxList::make('umsaetze')->label('Rückläufer')->required()
                        ->options(fn (): array => collect(app(Ruecklastschriften::class)->ausKontoauszug())->mapWithKeys(fn (array $r): array => [$r['kontoumsatz_id'] => sprintf('%s: %s, %s, %s%s',
                            Anzeige::datum($r['tag']), Anzeige::euro($r['betrag']), $r['kontoinhaber'],
                            $r['grund'] === null ? 'Grund '.($r['code'] ?? 'fehlt').' unbekannt, bitte von Hand erfassen' : $r['code'].' '.$r['grund'],
                            ($r['sperren'] ? ' (Mandat sperren)' : '').($r['gebuehr'] !== null ? ', Gebühr '.Anzeige::euro($r['gebuehr']) : ''))])->all())
                        ->default(fn (): array => array_values(array_map(fn (array $r): int => $r['kontoumsatz_id'],
                            array_filter(app(Ruecklastschriften::class)->ausKontoauszug(), fn (array $r): bool => $r['grund'] !== null)))),
                        Toggle::make('gebuehren')->label('Genannte Gebühren der Bank weiterbelasten')->default(true)
                            ->visible(fn (): bool => app(Ruecklastschriften::class)->gebuehrWeiterbelasten()
                                && array_filter(array_column(app(Ruecklastschriften::class)->ausKontoauszug(), 'gebuehr')) !== [])
                            ->erlaeuterung('Je Rückläufer mit Gebühr entsteht eine eigene Forderung zur Überweisung.')])
                    // Aus den Kontoumsätzen („Als Rücklastschrift übernehmen“) nur dieser eine Umsatz vorgewählt
                    ->vorbelegen(fn (array $arguments): array => isset($arguments['umsatz']) ? ['umsaetze' => [(int) $arguments['umsatz']]] : [])
                    ->modalSubmitActionLabel('Übernehmen')
                    ->action(function (array $data): void {
                        $umsaetze = array_values(array_map('intval', (array) ($data['umsaetze'] ?? [])));
                        $anzahl = 0;
                        if ($this->regelnBeachten(function () use (&$anzahl, $umsaetze, $data): void {
                            $anzahl = app(Ruecklastschriften::class)->uebernehmen((int) auth()->id(), $umsaetze, (bool) ($data['gebuehren'] ?? false));
                        })) {
                            Notification::make()->success()->title("{$anzahl} Rücklastschriften übernommen")->body('Sie stehen jetzt unter „Rücklastschriften klären“.')->send();
                            $this->neuLaden();
                        }
                    }),
                Action::make('abschliessen')->label('Abschließen')->icon('heroicon-o-lock-closed')->color('success')
                    ->visible(fn (): bool => $this->laufkopf()?->status === 'gutgeschrieben')
                    ->disabled(fn (): bool => (Rechtehinweis::fehlt(Recht::LastschriftErstellen))() || (string) $this->laufkopf()?->abschliessbar_ab > now()->toDateString())
                    ->tooltip(fn (): ?string => (Rechtehinweis::hinweis(Recht::LastschriftErstellen))()
                        ?? ((string) $this->laufkopf()?->abschliessbar_ab > now()->toDateString() ? 'Erst nach der Widerspruchsfrist, ab '.Anzeige::datum((string) $this->laufkopf()?->abschliessbar_ab).'.' : null))
                    ->modalHeading('Lastschriftlauf abschließen')
                    ->modalDescription(fn (): HtmlString => new HtmlString($this->berichtText().'<br>Nach dem Abschluss gelten die Zahlungen nicht mehr als vorläufig. Eine Rücklastschrift wegen fehlenden Mandats (bis 13 Monate) lässt sich weiter erfassen.'))
                    ->schema([
                        DatePicker::make('tag')->label('Abschlusstag')->required()->default(now()->toDateString())->beforeOrEqual('today'),
                        Textarea::make('bemerkung')->label('Bemerkung (optional)')->rows(2),
                    ])
                    ->endgueltig()->modalSubmitActionLabel('Abschließen')
                    ->action(function (array $data): void {
                        $lauf = (int) $this->lauf;
                        $bemerkung = filled($data['bemerkung'] ?? null) ? (string) $data['bemerkung'] : null;
                        if ($this->regelnBeachten(fn () => app(Lastschriftlaeufe::class)->abschliessen((int) auth()->id(), $lauf, (string) $data['tag'], $bemerkung))) {
                            Notification::make()->success()->title('Lastschriftlauf abgeschlossen')->send();
                            $this->neuLaden();
                        }
                    }),
                Action::make('verwerfen')->label('Verwerfen')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (): bool => in_array($this->laufkopf()?->status, ['erstellt', 'freigegeben', 'datei_erzeugt'], true))
                    ->recht(Recht::LastschriftErstellen)
                    ->requiresConfirmation()
                    ->modalHeading('Lastschriftlauf verwerfen')
                    ->modalDescription('Der Lauf bleibt mit Grund sichtbar. Seine Forderungen sind danach wieder frei für einen neuen Lauf.')
                    ->schema([Begruendungsfeld::grund()->placeholder('z. B. falscher Einzugstermin')])
                    ->modalSubmitActionLabel('Verwerfen')
                    ->action(function (array $data): void {
                        $lauf = (int) $this->lauf;
                        if ($this->regelnBeachten(fn () => app(Lastschriftlaeufe::class)->verwerfen((int) auth()->id(), $lauf, (string) $data['grund']))) {
                            Notification::make()->success()->title('Lastschriftlauf verworfen')->send();
                            $this->neuLaden();
                        }
                    }),
            ])
            ->emptyStateHeading(fn (): string => $this->lauf === null ? 'Keine offene Lastschrift-Forderung bis zu diesem Tag' : 'Der Lauf hat keine Positionen')
            ->emptyStateDescription(fn (): ?string => $this->lauf === null ? 'Forderungen entstehen im Beitragslauf (Beiträge & Lastschrift › Beitragslauf).' : null));
    }

    /** Leiste und „Nächster Schritt“ (Baukasten „Ablauf“) */
    private function ablauf(): Ablaufstand
    {
        $kopf = $this->laufkopf();

        return $kopf === null ? app(Lastschriftablauf::class)->vorschau() : app(Lastschriftablauf::class)->stand($kopf, (int) auth()->id());
    }

    private function sammelgutschriftUrl(): ?string
    {
        $umsatz = $this->lauf === null ? null : app(Lastschriftlaeufe::class)->bezuege($this->lauf)['sammelgutschrift'];

        return $umsatz === null ? null : Querverweise::kontoumsatz($umsatz);
    }

    private function darfFreigeben(): bool
    {
        $kopf = $this->laufkopf();

        return $kopf !== null && app(Lastschriftablauf::class)->darfFreigeben($kopf, (int) auth()->id());
    }

    private function neuLaden(): void
    {
        $this->stand = null;
        $this->laeufe = null;
        $this->vorabOffen = null;
        $this->offeneRuecklaeufer = null;
        $this->resetTable();
    }

    /** Zahl der Rücklastschriften mit noch offener Forderung, einmal je Anfrage */
    private function offeneRuecklaeufer(): int
    {
        return $this->offeneRuecklaeufer ??= count(app(Ruecklastschriften::class)->offen());
    }

    /** @return list<\stdClass> alle Läufe, einmal je Anfrage: Knöpfe, Ablauf und Kopf fragen gut 40-mal danach */
    private function laeufe(): array
    {
        return $this->laeufe ??= app(Lastschriftlaeufe::class)->laeufe();
    }

    private function laufkopf(): ?\stdClass
    {
        if ($this->lauf === null) {
            return null;
        }

        return collect($this->laeufe())->firstWhere('id', $this->lauf);
    }

    /** @return array<int, string> */
    private function laufauswahl(): array
    {
        $liste = [];
        foreach ($this->laeufe() as $l) {
            $liste[(int) $l->id] = sprintf('Einzug %s, %d Lastschriften, %s (%s)', Anzeige::datum((string) $l->faelligkeit), (int) $l->anzahl,
                Anzeige::euro((string) $l->summe), Lastschriftlaeufe::STATUS[$l->status] ?? $l->status);
        }

        return $liste;
    }

    /**
     * Zeilen und Kopfzeile: Vorschau oder gespeicherter Lauf.
     *
     * @return array{zeilen: list<array<string, mixed>>, kopf: string}
     */
    private function stand(): array
    {
        if ($this->stand !== null) {
            return $this->stand;
        }
        $dienst = app(Lastschriftlaeufe::class);
        if ($this->ruecklaeufer) {
            return $this->stand = $this->ruecklaeuferStand();
        }
        $kopf = $this->laufkopf();

        if ($kopf === null) {
            $v = $dienst->vorschau((string) $this->termin, (string) $this->bis);
            $text = sprintf('Vorschau, gerechnet %s. Nichts ist gespeichert; nach Korrekturen (Mandat, Bankverbindung) neu laden.<br>Einziehbar: %d Lastschriften über %s. Problemfälle: %d (werden nicht eingezogen).',
                now()->format('d.m.Y H:i'), $v['anzahl'], Anzeige::euro($v['summe']), count($v['problemfaelle']));
            if ($v['fehlt'] !== []) {
                $text .= '<br><strong>Es fehlt: '.e(implode(', ', $v['fehlt'])).'</strong> (Verwaltung › Einrichtung).';
            }
            foreach ($v['hindernisse'] as $hindernis) {
                $text .= '<br><strong>'.e($hindernis).'</strong>';
            }

            return $this->stand = ['zeilen' => [...$v['einziehbar'], ...$v['problemfaelle']], 'kopf' => $text];
        }

        $zeilen = [];
        $ausschluesse = app(Lastschriftdateien::class)->ausschluesse((int) $kopf->id);
        $rueck = app(Ruecklastschriften::class)->zumLauf((int) $kopf->id);
        foreach ($dienst->positionen((int) $kopf->id) as $p) {
            $zeilen[] = [
                'forderung_id' => (int) $p->forderung_id, 'mitgliedsnummer' => $p->mitgliedsnummer, 'name' => $p->name,
                'partner_id' => $p->mitglied_partner_id !== null ? (int) $p->mitglied_partner_id : (int) $p->schuldner_partner_id, 'bezug' => (string) $p->bezug,
                'betrag' => (string) $p->betrag, 'faellig_am' => (string) $p->faellig_am, 'mandatsreferenz' => $p->mandatsreferenz,
                'mandat_erteilt_am' => $p->mandat_erteilt_am, 'sequenz' => $p->sequenz, 'iban' => $p->iban, 'kontoinhaber' => $p->kontoinhaber,
                'verwendungszweck' => $p->verwendungszweck,
                'position_id' => (int) $p->id, 'sepa_mandat_id' => $p->sepa_mandat_id === null ? null : (int) $p->sepa_mandat_id,
                'ruecklastschrift' => isset($rueck[(int) $p->id]) ? (int) $rueck[(int) $p->id]->id : null,
                'rueckbuchung' => ($rueck[(int) $p->id]->kontoumsatz_id ?? null) === null ? null : (int) $rueck[(int) $p->id]->kontoumsatz_id,
                'gruende' => array_values(array_filter([
                    // Mit Person und Zeitpunkt (Abgleich „Daten ohne Anzeige“)
                    isset($ausschluesse[(int) $p->id]) ? Erfassung::vermerk('herausgefallen', $p->ausgeschlossen_von ?? null, $p->ausgeschlossen_am ?? null, $ausschluesse[(int) $p->id]) : null,
                    isset($rueck[(int) $p->id]) ? sprintf('Rücklastschrift %s %s am %s%s', $rueck[(int) $p->id]->grund_code, $rueck[(int) $p->id]->grund,
                        Anzeige::datum((string) $rueck[(int) $p->id]->rueckgabetag), $rueck[(int) $p->id]->mandat_gesperrt ? ', Mandat gesperrt' : '') : null,
                ])),
            ];
        }
        $text = sprintf('Einzug am %s, Forderungen fällig bis %s. %d Lastschriften über %s. Erstellt am %s von %s. Status: <strong>%s</strong>',
            Anzeige::datum((string) $kopf->faelligkeit), Anzeige::datum((string) $kopf->auswahl_bis), (int) $kopf->anzahl, Anzeige::euro((string) $kopf->summe),
            date('d.m.Y H:i', (int) strtotime((string) $kopf->erstellt_am)), e((string) $kopf->ersteller), e(Lastschriftlaeufe::STATUS[$kopf->status] ?? (string) $kopf->status));
        if ($kopf->freigeber !== null) {
            $text .= '; freigegeben von '.e((string) $kopf->freigeber).($kopf->ohne_zweitfreigabe ? ' (ohne Zweitfreigabe, zur Nachkontrolle)' : '');
        }
        if ($kopf->eingereicht_am !== null) {
            $text .= '; eingereicht am '.Anzeige::datum((string) $kopf->eingereicht_am);
        }
        $datei = app(Lastschriftdateien::class)->letzte((int) $kopf->id);
        if ($datei !== null) {
            $text .= sprintf('<br>Datei %s (%s) vom %s: %d Lastschriften über %s, Einzugskonto %s, SHA-256 %s…', e((string) $datei->nachricht_id), e((string) $datei->format),
                date('d.m.Y H:i', (int) strtotime((string) $datei->erzeugt_am)), (int) $datei->anzahl, Anzeige::euro((string) $datei->summe),
                e(Bankverbindungen::ibanAnzeigen((string) $datei->iban)), substr((string) $datei->sha256, 0, 12));
            if ($ausschluesse !== []) {
                $text .= ' '.count($ausschluesse).' Positionen sind vor der Datei herausgefallen.';
            }
        }
        if (in_array($kopf->status, ['freigegeben', 'datei_erzeugt'], true)) {
            $text .= '<br>'.$this->vorabText((int) $kopf->id);
        }
        if ($kopf->status === 'verworfen') {
            $text .= ' („'.e((string) $kopf->verwerfungsgrund).'“)';
        }
        if ($kopf->status === 'gutgeschrieben') {
            $text .= '<br>Widerspruchsfrist (8 Wochen) bis '.Anzeige::datum((string) $kopf->abschliessbar_ab).'; danach abschließen. '.$this->berichtText();
        }
        if ($kopf->status === 'abgeschlossen') {
            $text .= '<br>Abgeschlossen am '.Anzeige::datum((string) $kopf->abgeschlossen_am).'. '.$this->berichtText();
        }
        // Rückweg zum Beitragslauf (Verknüpfungen V6, 6.12.2026)
        $herkunft = [];
        foreach ($dienst->bezuege((int) $kopf->id)['beitragslaeufe'] as $b) {
            $herkunft[] = Beitragslaufseite::canAccess()
                ? '<a class="underline" href="'.e(Beitragslaufseite::getUrl(['beitragsart' => $b['beitragsart_id'], 'jahr' => $b['beitragsjahr'], 'schritt' => 'liste'])).'">Beitragslauf '.$b['beitragsjahr'].'</a>'
                : 'Beitragslauf '.$b['beitragsjahr'];
        }
        if ($herkunft !== []) {
            $text .= '<br>Forderungen aus: '.implode(', ', array_unique($herkunft));
        }

        return $this->stand = ['zeilen' => $zeilen, 'kopf' => $text.'.<br>Angezeigt wird die gespeicherte Momentaufnahme.'];
    }

    /**
     * Arbeitsliste „Rücklastschriften klären“: zurückgekommene Lastschriften, deren Forderung noch offen ist.
     *
     * @return array{zeilen: list<array<string, mixed>>, kopf: string}
     */
    private function ruecklaeuferStand(): array
    {
        $offen = app(Ruecklastschriften::class)->offen();
        $angeschrieben = app(Ruecklastschriftmitteilungen::class)->stand(array_map(fn (\stdClass $r): int => (int) $r->id, $offen));
        $positionen = [];
        foreach (array_unique(array_map(fn (\stdClass $r): int => (int) $r->lastschriftlauf_id, $offen)) as $lauf) {
            foreach (app(Lastschriftlaeufe::class)->positionen($lauf) as $p) {
                $positionen[(int) $p->id] = $p;
            }
        }
        $zeilen = [];
        foreach ($offen as $r) {
            $p = $positionen[(int) $r->position_id];
            $zeilen[] = [
                'forderung_id' => (int) $r->forderung_id, 'mitgliedsnummer' => $p->mitgliedsnummer, 'name' => $p->name,
                'partner_id' => $p->mitglied_partner_id !== null ? (int) $p->mitglied_partner_id : (int) $p->schuldner_partner_id, 'bezug' => (string) $r->bezug,
                'betrag' => (string) $r->offen, 'faellig_am' => (string) $p->faellig_am, 'mandatsreferenz' => $p->mandatsreferenz,
                'mandat_erteilt_am' => $p->mandat_erteilt_am, 'sequenz' => $p->sequenz, 'iban' => $p->iban, 'kontoinhaber' => $p->kontoinhaber,
                'verwendungszweck' => $p->verwendungszweck, 'position_id' => (int) $r->position_id, 'ruecklastschrift' => (int) $r->id,
                'rueckbuchung' => $r->kontoumsatz_id === null ? null : (int) $r->kontoumsatz_id,
                'gruende' => [sprintf('Rücklastschrift %s %s am %s%s', $r->grund_code, $r->grund, Anzeige::datum((string) $r->rueckgabetag), $r->mandat_gesperrt ? ', Mandat gesperrt' : '')],
                'angeschrieben' => $angeschrieben[(int) $r->id] ?? null,
            ];
        }

        return ['zeilen' => $zeilen, 'kopf' => sprintf('Rücklastschriften klären: %d Forderungen sind nach einer Rücklastschrift noch offen. Klären mit dem Mitglied (neue Bankverbindung, Mandat entsperren oder Überweisung); danach zieht der nächste Lauf wieder ein, sofern das Mandat aktiv ist.', count($zeilen))];
    }

    /**
     * Mitteilung zur Rücklastschrift (4.12.2026, Fachkonzept 8.4): die markierten Zahler anschreiben. Je Zahler ein
     * Schreiben in den Ausgang, mit Mahnsperre; Vorlage je Kanal wie bei den Mahnungen, mit Testmail an sich selbst.
     */
    private function anschreibenAktion(): BulkAction
    {
        $ids = fn (Collection $records): array => array_values(array_map(fn (array $r): int => (int) $r['ruecklastschrift'], $records->all()));

        return BulkAction::make('anschreiben')->label('Anschreiben …')->icon('heroicon-o-envelope')
            ->visible(fn (): bool => $this->ruecklaeufer)
            ->recht(Recht::LastschriftErstellen)
            ->modalHeading('Zahler nach der Rücklastschrift anschreiben')
            ->modalDescription(fn (): HtmlString => new HtmlString('Je Zahler entsteht ein Schreiben nach der Kanalwahl. Es nennt den Grund der Bank, die offenen Beträge und, je nach Grund, die Bitte um eine neue Bankverbindung, um Überweisung oder die Ankündigung des erneuten Einzugs. Es wartet im Ausgang und geht erst nach der Freigabe hinaus.'
                .($this->mahnsperreTage() > 0 ? '<br>Zugleich setzt Fundus eine Mahnsperre für '.$this->mahnsperreTage().' Tage (Vereinsparameter).' : '')
                .'<br>Schon angeschriebene und „verstorben“ gemeldete Zahler bleiben aus.'))
            ->schema(Vorlagenfelder::paar(Ruecklastschriftmitteilungen::ZWECK))
            ->modalSubmitActionLabel('Anschreiben')
            ->extraModalFooterActions(fn (Action $action): array => [TestmailKnopf::fuss($action)])
            ->action(function (array $data, array $arguments, Collection $records, Action $action) use ($ids): void {
                $vorlagen = Vorlagenfelder::gewaehlt($data);
                if (TestmailKnopf::istTest($arguments)) {
                    TestmailKnopf::melden($vorlagen['email'] === null ? ['ok' => false, 'text' => 'Bitte zuerst eine E-Mail-Vorlage wählen.']
                        : app(Ruecklastschriftmitteilungen::class)->testmail(TestmailKnopf::ich(), $vorlagen['email'], $ids($records)), $action);

                    return;
                }
                $ergebnis = null;
                if ($this->regelnBeachten(function () use (&$ergebnis, $vorlagen, $records, $ids): void {
                    $ergebnis = app(Ruecklastschriftmitteilungen::class)->anschreiben((int) auth()->id(), $ids($records), $vorlagen);
                }) && $ergebnis !== null) {
                    $n = Notification::make()->title("{$ergebnis['erzeugt']} Schreiben erzeugt".($ergebnis['gesperrt'] > 0 ? ", {$ergebnis['gesperrt']} Mahnsperren gesetzt" : ''))
                        ->actions($ergebnis['erzeugt'] > 0 && Ausgangliste::canAccess() ? [Action::make('ausgang')->label('Zum Ausgang')->button()->url(Ausgangliste::getUrl())] : []);
                    if ($ergebnis['uebersprungen'] !== []) {
                        $n->warning()->body(count($ergebnis['uebersprungen']).' nicht angeschrieben: '.implode('; ', array_slice($ergebnis['uebersprungen'], 0, 10))
                            .(count($ergebnis['uebersprungen']) > 10 ? ' …' : ''))->persistent();
                    } else {
                        $n->success();
                    }
                    $n->send();
                    $this->neuLaden();
                }
            })
            ->deselectRecordsAfterCompletion();
    }

    private function mahnsperreTage(): int
    {
        return (int) app(Vereinsparameter::class)->wert('lastschrift.ruecklastschrift_mahnsperre_tage', now()->toDateString());
    }

    /** Bericht zum Lauf (Schritt 9): eingereicht, gutgeschrieben, zurückgekommen, verblieben. */
    /**
     * Vorabankündigung „anders erledigt“ (23.11.2026, 8.3 Schritt 4): je Zeile für den Zahler dieser Position, oder
     * oben für mehrere offene Zahler auf einmal. Nur solange der Lauf angekündigt werden kann (freigegeben, Datei erzeugt).
     */
    private function vorabAnders(string $name, bool $zeile): Action
    {
        $offen = fn (): array => in_array($this->laufkopf()?->status, ['freigegeben', 'datei_erzeugt'], true)
            ? $this->vorabOffen ??= collect(app(Vorabankuendigungen::class)->offen((int) $this->lauf))->keyBy('sepa_mandat_id')->all()
            : [];

        $aktion = Action::make($name)
            ->label($zeile ? 'Vorab anders erledigt' : 'Vorabankündigung anders erledigt …')
            ->icon('heroicon-o-check-circle')->color('gray')
            ->recht(Recht::LastschriftErstellen)
            ->modalHeading('Vorabankündigung anders erledigt')
            ->modalDescription('Die Kasse hat den Zahler selbst über Betrag und Termin informiert, nicht über Fundus. Danach gilt er als angekündigt; eine Dauerankündigung trägt wie sonst auch in die Folgejahre.')
            ->schema(fn (): array => array_values(array_filter([
                $zeile ? null : CheckboxList::make('mandate')->label('Zahler')->required()->bulkToggleable()->columns(2)
                    ->options(fn (): array => collect($offen())->map(fn (array $o): string => $o['mandatsreferenz'].', '.$o['kontoinhaber'].', '.Anzeige::euro($o['betrag']))->all()),
                Select::make('weg')->label('Angekündigt')->required()->options(AndererWeg::auswahl()),
                DatePicker::make('tag')->label('Am')->required()->default(now()->toDateString())->maxDate(now()->toDateString()),
                Begruendungsfeld::kommentar(),
            ])))
            ->modalSubmitActionLabel('Vermerken')
            ->action(function (array $data, ?array $record) use ($zeile): void {
                $mandate = $zeile ? [(int) ($record['sepa_mandat_id'] ?? 0)] : array_values(array_map('intval', (array) ($data['mandate'] ?? [])));
                $anzahl = 0;
                if ($this->regelnBeachten(function () use ($mandate, $data, &$anzahl): void {
                    $anzahl = app(Vorabankuendigungen::class)->andersVermerken((int) auth()->id(), (int) $this->lauf, $mandate,
                        AndererWeg::from((string) $data['weg']), (string) $data['tag'], filled($data['kommentar'] ?? null) ? (string) $data['kommentar'] : null);
                })) {
                    Notification::make()->success()->title($anzahl === 1 ? '1 Vorabankündigung vermerkt' : "{$anzahl} Vorabankündigungen vermerkt")->send();
                    $this->neuLaden();
                }
            });

        return $zeile
            ? $aktion->link()->visible(fn (array $record): bool => ! $this->ruecklaeufer && isset($offen()[$record['sepa_mandat_id'] ?? 0]))
            : $aktion->visible(fn (): bool => $offen() !== []);
    }

    /** Stand der Vorabankündigung (8.3 Schritt 4) */
    private function vorabText(int $laufId): string
    {
        $v = app(Vorabankuendigungen::class)->stand($laufId);
        $text = sprintf('Vorabankündigung: %d von %d Zahlern angekündigt, %d durch Dauerankündigung abgedeckt', $v['angekuendigt'], $v['mandate'], $v['durch_dauer']);
        if ($v['offen'] + $v['im_ausgang'] === 0) {
            return $text.'; nichts mehr offen';
        }
        $text .= sprintf('; <b>%s</b>, rechtzeitig bis %s', implode(', ', array_filter([
            $v['offen'] > 0 ? $v['offen'].' offen' : null, $v['im_ausgang'] > 0 ? $v['im_ausgang'].' im Ausgang' : null])), Anzeige::datum($v['spaetestens']));

        return $text.($v['zu_spaet'] ? ' <span class="text-danger-600">(Vorlauf nicht mehr einzuhalten: Termin verschieben oder Zahler einzeln informieren)</span>' : '');
    }

    private function berichtText(): string
    {
        $b = app(Lastschriftlaeufe::class)->bericht((int) $this->lauf);

        return sprintf('Bericht: %d Lastschriften über %s eingereicht%s; %d gutgeschrieben (%s), %d zurückgekommen (%s), verblieben %d über %s%s.',
            $b['eingereicht'], Anzeige::euro($b['eingereicht_summe']), $b['ausgeschlossen'] === 0 ? '' : ', '.$b['ausgeschlossen'].' vor der Datei herausgefallen',
            $b['gutgeschrieben'], Anzeige::euro($b['gutgeschrieben_summe']), $b['zurueck'], Anzeige::euro($b['zurueck_summe']),
            $b['verblieben'], Anzeige::euro($b['verblieben_summe']), $b['noch_offen'] === 0 ? '' : '; davon noch '.$b['noch_offen'].' Rücklastschriften zu klären');
    }

    private function erstellenText(): string
    {
        $v = app(Lastschriftlaeufe::class)->vorschau((string) $this->termin, (string) $this->bis);

        return sprintf('Es entsteht ein Lauf mit %d Lastschriften über zusammen %s, Einzug am %s. %sEine zweite Person prüft und gibt frei, sofern die Freigabe eingeschaltet ist.',
            $v['anzahl'], Anzeige::euro($v['summe']), Anzeige::datum((string) $this->termin),
            $v['problemfaelle'] === [] ? '' : count($v['problemfaelle']).' Problemfälle bleiben draußen. ');
    }
}
