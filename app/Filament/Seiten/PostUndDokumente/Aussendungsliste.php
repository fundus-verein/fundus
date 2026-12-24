<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Beitraege\Beitragsinformationen;
use App\Filament\Ablauf\Ablaufstand;
use App\Filament\Anhangfelder;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Concerns\SchreibtNachrichten;
use App\Filament\Concerns\ZeigtMailvorschau;
use App\Filament\Concerns\ZeigtPdf;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Spalte;
use App\Filament\TestmailKnopf;
use App\Filament\Vorlagenfelder;
use App\Gruppen\Gruppen;
use App\Kommunikation\Anhaenge;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Briefsatz;
use App\Kommunikation\Briefstapel;
use App\Kommunikation\Mailanhaenge;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Platzhalter;
use App\Kommunikation\Testmail;
use App\Kommunikation\Versand;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\GespeicherteFilter;
use App\Protokoll\Erfassung;
use App\Vorstand\Versammlungen;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View as Teil;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Aussendungen“ (Fachkonzept 11.3, I69): Rundmail oder Serienbrief an eine Gruppe oder einen
 * gespeicherten Filter. Vorbereiten hält Auswahl und Kanal je Empfänger fest; die Vorschau zeigt die
 * Aufteilung nach Kanal. Freigeben erzeugt die Nachrichten, Verwerfen braucht einen Grund.
 */
final class Aussendungsliste extends Listenseite
{
    use SchreibtNachrichten;
    use ZeigtMailvorschau;
    use ZeigtPdf;

    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'Aussendungen';

    protected static ?string $title = 'Aussendungen';

    protected static ?int $navigationSort = 6;

    /** Nicht mehr in der Reiterleiste (18.12.2026: Eingang · Ablage · Postausgang); erreichbar über „Postausgang“ */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'aussendungen';

    private const STATUS = ['vorbereitet' => 'vorbereitet', 'freigegeben' => 'freigegeben', 'verworfen' => 'verworfen'];

    protected static array $rechte = [Recht::MitgliederSehen, Recht::Rundmail];

    public function getSubheading(): string
    {
        return 'Erst vorbereiten (Auswahl und Kanal je Empfänger werden festgehalten), dann prüfen und freigeben. Eine falsche Aussendung wird verworfen und neu vorbereitet.';
    }

    public function table(Table $table): Table
    {
        $aussendungen = app(Aussendungen::class);

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($aussendungen->liste())->mapWithKeys(fn (\stdClass $a): array => [(string) $a->id => (array) $a]))
            ->columns([
                // Titel bricht um und die Anhänge stehen unter dem Versandtag: sonst rollte die Liste bei 1280 px seitwärts
                // (Breitenprüfung 2.12.2026, Fachkonzept 19.2)
                TextColumn::make('titel')->label('Aussendung')->wrap()->description(fn (array $record): string => $record['zweck_bezeichnung']),
                Spalte::text('auswahl_klartext', 'Auswahl'),
                ...Spalte::zweizeilig(
                    Spalte::datum('versandtag', 'Versandtag'),
                    Spalte::kurz('anhaenge', 'Anhänge'),
                ),
                TextColumn::make('aufteilung')->label('Kanäle')->wrap()
                    ->state(fn (array $record): string => $aussendungen->aufteilungKlartext((int) $record['id']))
                    ->description(fn (array $record): ?string => $record['status'] === 'freigegeben' ? self::versandstand((int) $record['id']) : null),
                Spalte::status('status', 'Status', self::STATUS)
                    ->color(fn (string $state): string => match ($state) {
                        'freigegeben' => 'success',
                        'verworfen' => 'gray',
                        default => 'warning',
                    })
                    ->description(fn (array $record): ?string => $record['status'] === 'verworfen' ? $record['grund'] : null)
                    // Wer vorbereitet und wer entschieden hat (Abgleich „Daten ohne Anzeige“)
                    ->erlaeuterung(fn (array $record): string => implode("\n", array_filter([
                        Erfassung::vermerk('Vorbereitet', $record['vorbereitet_von'], $record['vorbereitet_am']),
                        $record['status'] === 'vorbereitet' ? null
                            : Erfassung::vermerk($record['status'] === 'verworfen' ? 'Verworfen' : 'Freigegeben', $record['entschieden_von'], $record['entschieden_am'], $record['grund']),
                    ]))),
                // Dieselbe Schrittleiste wie bei allen Abläufen, klein in der Zeile (Baukasten „Ablauf“)
                TextColumn::make('schritte')->label('Ablauf')
                    ->state(fn (array $record): HtmlString => self::ablauf((string) $record['status'], (int) $record['id'])->kurz()),
            ])
            ->recordActions([
                // Vor der Freigabe lassen sich Empfänger per Häkchen herausnehmen und wieder aufnehmen, mit Begründung
                // (11.3; 27.11.2026); danach nur ansehen
                Action::make('empfaenger')->label('Empfänger')->icon('heroicon-o-users')->link()
                    ->modalHeading(fn (array $record): string => 'Empfänger: '.$record['titel'])->modalWidth(Dialogbreite::BREIT)
                    ->modalDescription(fn (array $record): ?string => self::empfaengerAenderbar($record)
                        ? 'Markierte Empfänger herausnehmen: Sie bekommen bei der Freigabe nichts. Nichts wird gelöscht; Grund, wer und wann bleiben festgehalten. Bis zur Freigabe lassen sie sich wieder aufnehmen.' : null)
                    // $action ist hier der Absende-Knopf des Dialogs
                    ->modalSubmitAction(fn (Action $action, array $record): Action|false => self::empfaengerAenderbar($record) ? $action : false)
                    ->modalSubmitActionLabel('Markierte herausnehmen')
                    ->modalCancelActionLabel('Schließen')
                    ->extraModalFooterActions(fn (Action $action, array $record): array => self::empfaengerAenderbar($record) ? [
                        $action->makeModalSubmitAction('wiederAufnehmen', ['wieder' => true])->label('Markierte wieder aufnehmen')->color('gray'),
                    ] : [])
                    ->modalContent(fn (array $record): View => view('filament.seiten.aussendung-empfaenger', [
                        'aufteilung' => $aussendungen->aufteilungKlartext((int) $record['id']),
                        'empfaenger' => self::empfaengerAenderbar($record) ? [] : $aussendungen->empfaenger((int) $record['id']),
                        'hinweis' => self::empfaengerAenderbar($record) && $record['zweck'] === Aussendungen::BEITRAGSINFORMATION ? self::HINWEIS_BEITRAGSINFORMATION : null,
                    ]))
                    ->schema(fn (array $record): array => ! self::empfaengerAenderbar($record) ? [] : [
                        CheckboxList::make('partner')->hiddenLabel()->searchable()->bulkToggleable()->columns(2)->allowHtml()
                            ->options(fn (): array => collect($aussendungen->empfaenger((int) $record['id']))->mapWithKeys(fn (\stdClass $e): array => [
                                (int) $e->partner_id => $e->herausgenommen_grund === null ? e((string) $e->name) : '<s>'.e((string) $e->name).'</s>',
                            ])->all())
                            ->descriptions(fn (): array => collect($aussendungen->empfaenger((int) $record['id']))->mapWithKeys(fn (\stdClass $e): array => [
                                (int) $e->partner_id => $e->herausgenommen_grund !== null ? 'herausgenommen: '.$e->herausgenommen_grund
                                    : implode(' · ', array_filter([Vorlagen::KANAL[$e->kanal] ?? 'kein Versand', $e->ziel ?? $e->ausgeschlossen, $e->eigener_text !== null ? 'Text bearbeitet' : null])),
                            ])->all()),
                        Begruendungsfeld::kommentar(null, 'grund', 'Begründung zum Herausnehmen')->maxLength(300)
                            ->placeholder('z. B. hat schon bar bezahlt'),
                    ])
                    ->action(function (array $data, array $arguments, array $record, Action $action) use ($aussendungen): void {
                        $markiert = array_values(array_map('intval', (array) ($data['partner'] ?? [])));
                        $wieder = (bool) ($arguments['wieder'] ?? false);
                        $anzahl = 0;
                        $ok = $this->regelnBeachten(function () use ($aussendungen, $record, $markiert, $wieder, $data, &$anzahl): void {
                            $anzahl = $wieder ? $aussendungen->wiederAufnehmen((int) $record['id'], $markiert)
                                : $aussendungen->herausnehmen((int) $record['id'], $markiert, (string) ($data['grund'] ?? ''));
                        });
                        if (! $ok) {
                            $action->halt();
                        }
                        $this->flushCachedTableRecords();
                        $meldung = Notification::make()->title(($anzahl === 1 ? '1 Empfänger' : $anzahl.' Empfänger').($wieder ? ' wieder aufgenommen' : ' herausgenommen'));
                        // Bei der Beitragsinformation deutlich sagen, dass die Herausgenommenen offen bleiben (1.12.2026)
                        if (! $wieder && $anzahl > 0 && $record['zweck'] === Aussendungen::BEITRAGSINFORMATION) {
                            $meldung->warning()->body(($anzahl === 1 ? 'Er steht' : 'Sie stehen').' weiter auf der Startseite unter „Beitragsinformation offen“.')->persistent();
                        } else {
                            $meldung->success();
                        }
                        $meldung->send();
                    }),
                // Vorschau für einen echten Empfänger (11.3, 11.5), ein Dialog für beide Wege wie in der Partneransicht
                // (Analyse Dialoge 1.12.2026): die Mail im Rahmen, der Brief als PDF wie im Briefstapel über dem Dialog.
                // „Testmail an mich“ schickt die Mail des gewählten Empfängers an die eigene Adresse (19.11.2026);
                // der Dialog bleibt offen, gesendet wird an niemanden sonst
                Action::make('vorschau')->label('Vorschau')->icon('heroicon-o-eye')->link()
                    ->visible(fn (array $record): bool => self::alleEmpfaenger($aussendungen, (int) $record['id']) !== [])
                    ->modalHeading(fn (array $record): string => 'Vorschau: '.$record['titel'])->modalWidth(Dialogbreite::NORMAL)
                    ->modalDescription(fn (): string => 'Mit „Testmail an mich“ geht die Mail des gewählten Empfängers an deine eigene Adresse '.TestmailKnopf::ich()->email.', an niemanden sonst.')
                    ->modalSubmitActionLabel('Testmail an mich')->modalCancelActionLabel('Schließen')
                    ->extraModalFooterActions(fn (Action $action): array => [
                        $action->makeModalSubmitAction('vorschauBrief', ['brief' => true])->label('Brief (PDF)')->color('gray')->icon('heroicon-o-document-text'),
                    ])
                    ->registerModalActions([$this->pdfAnsichtAction()])
                    ->vorbelegen(fn (array $record): array => ['partner_id' => array_key_first(self::empfaengerAuswahl($aussendungen, (int) $record['id'], 'email'))
                        ?? array_key_first(self::alleEmpfaenger($aussendungen, (int) $record['id']))])
                    ->action(function (array $data, array $arguments, array $record, Action $action) use ($aussendungen): void {
                        $partner = (int) ($data['partner_id'] ?? 0);
                        if ($arguments['brief'] ?? false) {
                            $this->briefVorschau($aussendungen, (int) $record['id'], $partner);
                            $action->halt();
                        }
                        try {
                            $v = $aussendungen->vorschau((int) $record['id'], $partner);
                            $anhaenge = app(Anhaenge::class);
                            $e = $v['email'] === null ? ['ok' => false, 'text' => 'Dieser Empfänger bekommt keine E-Mail.']
                                : app(Testmail::class)->senden(TestmailKnopf::ich(), $v['betreff'], $v['email'], $v['text'],
                                    $anhaenge->dateien($anhaenge->derAussendung((int) $record['id'])));
                        } catch (\DomainException $ex) {
                            $e = ['ok' => false, 'text' => $ex->getMessage()];
                        }
                        TestmailKnopf::melden($e, $action);
                    })
                    ->schema(fn (array $record): array => [
                        Select::make('partner_id')->label('Empfänger')->live()->searchable()->required()
                            ->options(self::alleEmpfaenger($aussendungen, (int) $record['id'])),
                        Teil::make('filament.seiten.vorlage-vorschau')
                            ->visible(fn (Get $get): bool => isset(self::empfaengerAuswahl($aussendungen, (int) $record['id'], 'email')[(int) $get('partner_id')]))
                            ->viewData(function (Get $get) use ($aussendungen, $record): array {
                                $v = $aussendungen->vorschau((int) $record['id'], (int) $get('partner_id'));

                                $anhaenge = app(Anhaenge::class);

                                return ['betreff' => $v['betreff'], 'email' => Mailanhaenge::fuerBrowser((string) $v['email']), 'text' => $v['text'],
                                    'anhaenge' => array_map(fn (\stdClass $a): string => (string) $a->dateiname, $anhaenge->beschreibung($anhaenge->derAussendung((int) $record['id'])))];
                            }),
                        Text::make('Dieser Empfänger bekommt einen Brief. „Brief (PDF)“ zeigt ihn mit den Anhängen, wie er gedruckt wird.')
                            ->visible(fn (Get $get): bool => isset(self::empfaengerAuswahl($aussendungen, (int) $record['id'], 'brief')[(int) $get('partner_id')])),
                    ]),
                // Eigener Text für einzelne Empfänger, bis entschieden ist (11.3; 25.11.2026)
                Action::make('bearbeiten')->label('Texte bearbeiten')->icon('heroicon-o-pencil-square')->link()
                    ->visible(fn (array $record): bool => $record['status'] === 'vorbereitet')
                    ->disabled(fn (array $record): bool => ! self::darf((string) $record['zweck']))
                    ->tooltip(fn (array $record): ?string => self::darf((string) $record['zweck']) ? null : self::OHNE_RECHT)
                    ->modalHeading(fn (array $record): string => 'Text für einen Empfänger: '.$record['titel'])
                    ->modalWidth(Dialogbreite::BREIT)
                    ->schema(fn (array $record): array => [
                        Select::make('partner_id')->label('Empfänger')->required()->live()->searchable()
                            ->options(fn (): array => self::alleEmpfaenger($aussendungen, (int) $record['id']))
                            ->afterStateUpdated(function (mixed $state, Set $set) use ($aussendungen, $record): void {
                                $entwurf = filled($state) ? $aussendungen->entwurf((int) $record['id'], (int) $state) : ['betreff' => '', 'text' => ''];
                                $set('betreff', $entwurf['betreff']);
                                $set('text', $entwurf['text']);
                            })
                            ->erlaeuterung('Nur dieser Empfänger bekommt den geänderten Text, alle anderen die Vorlage.'),
                        ...self::betreffUndText(),
                    ])
                    ->modalSubmitActionLabel('Speichern')
                    ->extraModalFooterActions(fn (Action $action): array => [
                        self::vorschauKnopf($action),
                        $action->makeModalSubmitAction('wiederVorlage', ['vorlage' => true])->label('Text der Vorlage nehmen')->color('gray')->icon('heroicon-o-arrow-uturn-left'),
                    ])
                    ->registerModalActions([$this->pdfAnsichtAction(), $this->mailAnsichtAction()])
                    ->action(function (array $data, array $arguments, array $record, Action $action) use ($aussendungen): void {
                        [$id, $partner] = [(int) $record['id'], (int) $data['partner_id']];
                        $entwurf = ['betreff' => (string) $data['betreff'], 'text' => (string) $data['text']];
                        $this->vorschauZeigen($arguments, $action, function () use ($aussendungen, $record, $id, $partner, $entwurf): array {
                            Vorlagen::pruefen($entwurf['betreff'], $entwurf['text'], (string) $record['zweck']);
                            $v = $aussendungen->vorschau($id, $partner, $entwurf);

                            return $v['satz'] !== null
                                ? ['pdf' => Briefsatz::pdf($v['satz'], 'Vorschau: '.$v['betreff'], now()->toDateString(), app(Anhaenge::class)->derAussendung($id))]
                                : ['betreff' => $v['betreff'], 'html' => (string) $v['email'], 'text' => $v['text']];
                        });
                        $this->speichern(fn () => $aussendungen->textSetzen($id, $partner, ($arguments['vorlage'] ?? false) ? null : $entwurf),
                            ($arguments['vorlage'] ?? false) ? 'Text der Vorlage gilt wieder' : 'Gespeichert');
                    }),
                Action::make('freigeben')->label('Freigeben')->icon('heroicon-o-check')->link()->color('success')
                    ->visible(fn (array $record): bool => $record['status'] === 'vorbereitet')
                    ->disabled(fn (array $record): bool => ! self::darf((string) $record['zweck']))
                    ->tooltip(fn (array $record): ?string => self::darf((string) $record['zweck']) ? null : self::OHNE_RECHT)
                    ->requiresConfirmation()->modalHeading('Aussendung freigeben?')
                    ->modalDescription(fn (array $record): string => $aussendungen->aufteilungKlartext((int) $record['id'])
                        .'. Mit der Freigabe entstehen die Nachrichten; sie lassen sich danach nicht mehr ändern. Vorher prüfen: „Vorschau“ zeigt Mail oder Brief eines Empfängers und schickt dir eine Testmail.')
                    ->action(fn (array $record) => $this->ausfuehren(fn () => $aussendungen->freigeben((int) $record['id']), 'Freigegeben')),
                Action::make('verwerfen')->label('Verwerfen')->icon('heroicon-o-x-mark')->link()->color('danger')
                    ->visible(fn (array $record): bool => $record['status'] === 'vorbereitet')
                    ->disabled(fn (array $record): bool => ! self::darf((string) $record['zweck']))
                    ->tooltip(fn (array $record): ?string => self::darf((string) $record['zweck']) ? null : self::OHNE_RECHT)
                    ->schema([TextInput::make('grund')->label('Grund')->required()->maxLength(300)])
                    ->action(fn (array $data, array $record) => $this->ausfuehren(fn () => $aussendungen->verwerfen((int) $record['id'], (string) $data['grund']), 'Verworfen')),
            ])
            ->headerActions([
                // Einzelbriefe sind keine Aussendung; wer sie hier sucht, findet den Weg (25.11.2026)
                Action::make('einzelbriefe')->label(fn (): string => 'Einzelbriefe drucken ('.count(app(Briefstapel::class)->wartend()).')')->icon('heroicon-o-printer')->color('gray')
                    ->visible(fn (): bool => Briefstapelliste::canAccess() && app(Briefstapel::class)->wartend() !== [])
                    ->url(fn (): string => Briefstapelliste::getUrl()),
                // Mit „Kassenbuch buchen“ statt „Rundmail“ nur die Beitragsinformation (27.11.2026)
                Action::make('vorbereiten')->label('Aussendung vorbereiten')->icon('heroicon-o-plus')
                    ->disabled(fn (): bool => ! self::darf(Aussendungen::BEITRAGSINFORMATION))
                    ->tooltip(fn (): ?string => self::darf(Aussendungen::BEITRAGSINFORMATION) ? null : self::OHNE_RECHT)
                    ->modalWidth(Dialogbreite::NORMAL)
                    ->schema([Grid::make(2)->schema([
                        Select::make('zweck')->label('Zweck')->required()->live()->options(fn (): array => self::zwecke())
                            ->afterStateUpdated(function (Get $get, Set $set): void {
                                if ($get('auswahl_art') === 'beitrag_offen' && $get('zweck') !== 'beitragsinformation') {
                                    $set('auswahl_art', 'gruppe');
                                }
                                // Je Versandweg die einzige passende Vorlage vorwählen (27.11.2026)
                                foreach (self::vorlagenVorbelegt($get('zweck')) as $feld => $wert) {
                                    $set($feld, $wert);
                                }
                            }),
                        TextInput::make('titel')->label('Titel')->required()->maxLength(150),
                        // „offener Beitrag“ nur bei der Beitragsinformation (Fachkonzept 7.4 Schritt 5, 27.11.2026)
                        Radio::make('auswahl_art')->label('Empfänger')->required()->inline()->live()
                            ->options(fn (Get $get): array => ['gruppe' => 'Gruppe', 'filter' => 'Gespeicherter Filter']
                                + ($get('zweck') === 'beitragsinformation' ? ['beitrag_offen' => 'Offener Beitrag ohne Beitragsinformation ('.app(Beitragsinformationen::class)->anzahl().')'] : []))
                            ->erlaeuterung('„Offener Beitrag ohne Beitragsinformation“: alle, die einen offenen Beitrag überweisen und seit seinem Entstehen weder Beitragsinformation noch Mahnung bekommen haben, auch Zahler ohne eigene Mitgliedschaft.'),
                        Select::make('gruppe')->label('Gruppe')->searchable()
                            ->visible(fn (Get $get): bool => $get('auswahl_art') === 'gruppe')->required(fn (Get $get): bool => $get('auswahl_art') === 'gruppe')
                            ->options(fn (Get $get): array => app(Gruppen::class)->auswahl((string) ($get('stichtag') ?: now()->toDateString()))),
                        Select::make('filter')->label('Filter')->searchable()
                            ->visible(fn (Get $get): bool => $get('auswahl_art') === 'filter')->required(fn (Get $get): bool => $get('auswahl_art') === 'filter')
                            ->options(fn (Get $get): array => app(GespeicherteFilter::class)->auswahl((string) ($get('stichtag') ?: now()->toDateString()), (int) Auth::id())),
                        Select::make('vorlage_email')->label('Vorlage E-Mail')->options(fn (Get $get): array => Vorlagenfelder::auswahl($get('zweck'), 'email'))
                            ->live()->afterStateUpdated(fn (Get $get, Set $set) => $set('anhaenge', self::festeAnhaenge($get))),
                        Select::make('vorlage_brief')->label('Vorlage Brief')->options(fn (Get $get): array => Vorlagenfelder::auswahl($get('zweck'), 'brief'))
                            ->live()->afterStateUpdated(fn (Get $get, Set $set) => $set('anhaenge', self::festeAnhaenge($get))),
                        Select::make('versammlung_id')->label('Versammlung')
                            ->visible(fn (Get $get): bool => $get('zweck') === 'einladung_mv')
                            ->options(fn (): array => app(Versammlungen::class)->fuerEinladung())
                            ->erlaeuterung('Ort, Zeit und Tagesordnung dieser Versammlung setzt Fundus für die Platzhalter {{versammlung_ort}}, {{versammlung_datum}}, {{versammlung_beginn}}, {{versammlung_form}}, {{versammlung_zugang}} und {{tagesordnung}} ein. Ohne Auswahl darf die Vorlage sie nicht verwenden.'),
                        DatePicker::make('stichtag')->label('Stichtag der Auswahl')->required()->live(),
                        DatePicker::make('versandtag')->label('Versandtag')->required()
                            ->erlaeuterung('An diesem Tag gelten Kanalwahl, Adressen, Anrede und Vorlagenfassung.'),
                        // Anhänge für alle Empfänger (20.11.2026); vorbelegt mit den festen Anhängen der Vorlagen
                        Anhangfelder::felder(),
                    ])])
                    // Aus dem Beitragslauf und der Arbeitsliste kommt man mit zweck=beitragsinformation (?action=vorbereiten&actionArguments[zweck]=…)
                    ->vorbelegen(fn (array $arguments): array => (($arguments['zweck'] ?? null) === 'beitragsinformation' ? self::beitragsinformationVorbelegt() : [])
                        + ['auswahl_art' => 'gruppe', 'stichtag' => now()->toDateString(), 'versandtag' => now()->toDateString()])
                    // Hier geht noch nichts hinaus: Vorschau und Freigabe folgen (25.11.2026)
                    ->modalSubmitActionLabel('Vorbereiten')
                    ->modalDescription('Verschickt wird noch nichts. Danach kommen Vorschau und Freigabe.')
                    ->action(fn (array $data) => $this->ausfuehren(fn () => Anhangfelder::mitAnhaengen($data, null, fn (array $anhaenge, array $neu): int => $aussendungen->vorbereiten(
                        (string) $data['zweck'], (string) $data['titel'],
                        match ($data['auswahl_art']) {
                            'gruppe' => ['gruppe' => (int) $data['gruppe']],
                            'beitrag_offen' => ['beitrag_offen' => true],
                            default => ['filter' => (int) $data['filter']],
                        },
                        Vorlagenfelder::gewaehlt($data, 'vorlage_email', 'vorlage_brief'),
                        (string) $data['stichtag'], (string) $data['versandtag'],
                        filled($data['versammlung_id'] ?? null) && $data['zweck'] === 'einladung_mv' ? (int) $data['versammlung_id'] : null,
                        $anhaenge, $neu,
                    )), 'Vorbereitet')),
            ])
            ->emptyStateHeading('Noch keine Aussendungen')
            ->emptyStateDescription('Zuerst unter „Vorlagen“ einen Text anlegen, dann hier die Empfänger wählen.'));
    }

    /**
     * Empfänger herausnehmen geht nur vor der Freigabe und mit dem Recht, freizugeben (11.3)
     *
     * @param  array<string, mixed>  $record
     */
    private static function empfaengerAenderbar(array $record): bool
    {
        return $record['status'] === 'vorbereitet' && self::darf((string) $record['zweck']);
    }

    /**
     * Wer aus einer Beitragsinformation herausgenommen wird, bekommt kein Schreiben und bleibt deshalb in der Arbeitsliste
     * „Beitragsinformation offen“ (App\Beitraege\Beitragsinformationen). Das ist gewollt: bewusst zurückgestellt,
     * aber nicht vergessen. Darum sagt der Dialog es vorher deutlich (1.12.2026).
     */
    private const string HINWEIS_BEITRAGSINFORMATION = 'Herausgenommene bekommen keine Beitragsinformation. Sie bleiben auf der Startseite unter „Beitragsinformation offen“, bis sie bezahlt haben oder ein Schreiben (Beitragsinformation oder Mahnung) bekommen.';

    private const string OHNE_RECHT = 'Dafür fehlt dir das Recht „Rundmail an alle“ (bei der Beitragsinformation genügt „Kassenbuch buchen“).';

    /** Darf die angemeldete Person Aussendungen dieses Zwecks vorbereiten und freigeben? (Aussendungen::darfZweck) */
    private static function darf(string $zweck): bool
    {
        return Aussendungen::darfZweck((int) Auth::id(), $zweck);
    }

    /** @return array<string, string> Zwecke, die als Aussendung laufen (ohne „alle“ und ohne Zwecke, deren Platzhalter ein anderer Bereich liefert) */
    private static function zwecke(): array
    {
        return DB::table('kommunikationszweck')->where('schluessel', '<>', 'alle')
            // Wer nur „Kassenbuch buchen“ hat, sieht nur die Beitragsinformation
            ->when(! Gate::allows(Recht::Rundmail->value), fn ($q) => $q->where('schluessel', Aussendungen::BEITRAGSINFORMATION))
            ->whereNotIn('schluessel', array_diff(array_keys(Platzhalter::JE_ZWECK), Platzhalter::MIT_BEZUG))
            ->whereNotIn('schluessel', Nachrichten::OHNE_VORLAGE)
            ->orderBy('bezeichnung')->pluck('bezeichnung', 'schluessel')->all();
    }

    /**
     * Dialog „Aussendung vorbereiten“ für die Beitragsinformation an Selbstzahler (Fachkonzept 7.4 Schritt 5): Zweck,
     * Titel mit dem Jahr, Empfänger „offener Beitrag“ und die Vorlagen wie beim Wählen des Zwecks.
     *
     * @return array<string, mixed>
     */
    private static function beitragsinformationVorbelegt(): array
    {
        return ['zweck' => 'beitragsinformation', 'titel' => 'Beitragsinformation '.now()->year, 'auswahl_art' => 'beitrag_offen']
            + self::vorlagenVorbelegt('beitragsinformation');
    }

    /**
     * Vorlagen zum Zweck: je Versandweg die Vorlage, wenn es genau eine passende gibt, sonst leer (auch eine Vorlage des
     * vorher gewählten Zwecks fällt weg). Dazu, wie beim Wählen von Hand, die festen Anhänge dieser Vorlagen.
     *
     * @return array{vorlage_email: ?int, vorlage_brief: ?int, anhaenge: list<int>}
     */
    private static function vorlagenVorbelegt(?string $zweck): array
    {
        $werte = [];
        $anhaenge = [];
        foreach (['email' => 'vorlage_email', 'brief' => 'vorlage_brief'] as $kanal => $feld) {
            $vorlagen = Vorlagenfelder::auswahl($zweck, $kanal);
            $werte[$feld] = count($vorlagen) === 1 ? (int) array_key_first($vorlagen) : null;
            $fassung = $werte[$feld] === null ? null : app(Vorlagen::class)->fassung($werte[$feld], now()->toDateString());
            $anhaenge = [...$anhaenge, ...($fassung === null ? [] : app(Anhaenge::class)->derFassung((int) $fassung->id))];
        }

        return $werte + ['anhaenge' => array_values(array_unique($anhaenge))];
    }

    /** @return list<string> Die Schrittleiste ist kein Wert zum Filtern; gefiltert wird über „Status“ */
    protected function ohneSpaltenfilter(): array
    {
        return ['schritte'];
    }

    /** Vorbereiten › Freigeben › Versenden; beim Versand mit der Zahl der offenen und fehlgeschlagenen Mails. */
    private static function ablauf(string $status, int $aussendungId): Ablaufstand
    {
        $schritte = ['Vorbereiten', 'Freigeben', 'Versenden'];
        if ($status === 'verworfen') {
            return Ablaufstand::linear($schritte, 1, ende: 'Verworfen');
        }
        if ($status === 'vorbereitet') {
            return Ablaufstand::linear($schritte, 1);
        }
        $stand = app(Versand::class)->stand($aussendungId);
        $zusatz = match (true) {
            $stand['fehlgeschlagen'] > 0 => ['zusatz' => '('.$stand['fehlgeschlagen'].' fehlgeschlagen)', 'ton' => 'gefahr'],
            $stand['offen'] > 0 => ['zusatz' => '('.$stand['offen'].' offen)'],
            default => [],
        };

        return Ablaufstand::linear($schritte, $stand['offen'] > 0 || $stand['fehlgeschlagen'] > 0 ? 2 : 3, extras: [2 => $zusatz]);
    }

    /** „E-Mail: 950 versendet, 2 fehlgeschlagen, 5 offen“ */
    private static function versandstand(int $aussendungId): ?string
    {
        $stand = app(Versand::class)->stand($aussendungId);
        $teile = array_filter([
            $stand['versendet'] > 0 ? $stand['versendet'].' versendet' : null,
            $stand['fehlgeschlagen'] > 0 ? $stand['fehlgeschlagen'].' fehlgeschlagen' : null,
            $stand['offen'] > 0 ? $stand['offen'].' offen' : null,
        ]);

        return $teile === [] ? null : 'E-Mail: '.implode(', ', $teile);
    }

    /** @return array<int, string> Empfänger der Aussendung auf einem Kanal, Partner-ID => Name */
    private static function empfaengerAuswahl(Aussendungen $aussendungen, int $aussendungId, string $kanal): array
    {
        $auswahl = [];
        foreach ($aussendungen->empfaenger($aussendungId) as $e) {
            if ($e->kanal === $kanal && $e->herausgenommen_grund === null) {
                $auswahl[(int) $e->partner_id] = (string) $e->name;
            }
        }

        return $auswahl;
    }

    /** @return array<int, string> alle Empfänger mit Kanal, bearbeitete gekennzeichnet */
    private static function alleEmpfaenger(Aussendungen $aussendungen, int $aussendungId): array
    {
        $auswahl = [];
        foreach ($aussendungen->empfaenger($aussendungId) as $e) {
            if (isset(Vorlagen::KANAL[$e->kanal]) && $e->herausgenommen_grund === null) {
                $auswahl[(int) $e->partner_id] = $e->name.' ('.Vorlagen::KANAL[$e->kanal].($e->eigener_text === null ? '' : ', bearbeitet').')';
            }
        }

        return $auswahl;
    }

    /**
     * Feste Anhänge der gewählten Vorlagen (Dokument-IDs) am Versandtag, als Vorschlag im Feld „Anhänge“
     *
     * @return list<int>
     */
    private static function festeAnhaenge(Get $get): array
    {
        $tag = (string) ($get('versandtag') ?: now()->toDateString());
        $ids = [];
        foreach (['vorlage_email', 'vorlage_brief'] as $feld) {
            $fassung = filled($get($feld)) ? app(Vorlagen::class)->fassung((int) $get($feld), $tag) : null;
            $ids = [...$ids, ...($fassung === null ? [] : app(Anhaenge::class)->derFassung((int) $fassung->id))];
        }

        return array_values(array_unique($ids));
    }

    private function briefVorschau(Aussendungen $aussendungen, int $aussendungId, int $partnerId): void
    {
        try {
            $v = $aussendungen->vorschau($aussendungId, $partnerId);
            // Mit den PDF-Anhängen dahinter, wie im Briefstapel
            $pdf = Briefsatz::pdf($v['satz'] ?? throw new \DomainException('Dieser Empfänger bekommt keinen Brief.'), 'Vorschau: '.$v['betreff'], now()->toDateString(),
                app(Anhaenge::class)->derAussendung($aussendungId));
        } catch (\DomainException|\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->pdfZeigen($pdf, 'Vorschau: '.$v['betreff'], 'brief-vorschau.pdf', ueberDemDialog: true);
    }

    private function ausfuehren(callable $schritt, string $meldung): void
    {
        if ($this->regelnBeachten($schritt)) {
            Notification::make()->success()->title($meldung)->send();
        }
    }
}
