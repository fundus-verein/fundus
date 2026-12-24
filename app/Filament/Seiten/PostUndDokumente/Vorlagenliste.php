<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Filament\Anhangfelder;
use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Concerns\BearbeitetWerte;
use App\Filament\Concerns\ZeigtMailvorschau;
use App\Filament\Concerns\ZeigtPdf;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Markdownfeld;
use App\Filament\Rechtehinweis;
use App\Filament\Reitergruppe;
use App\Filament\Seiten\Vorstand\Formularfassungsliste;
use App\Filament\Tabelle\Spalte;
use App\Filament\TestmailKnopf;
use App\Filament\Vorlagenfelder;
use App\Kommunikation\Anhaenge;
use App\Kommunikation\Kommunikationsvorgaben;
use App\Kommunikation\Mailanhaenge;
use App\Kommunikation\Mustertexte;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Platzhalter;
use App\Kommunikation\Testmail;
use App\Kommunikation\Textsatz;
use App\Kommunikation\Textthemen;
use App\Kommunikation\Vorlagen;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View as Ansicht;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;

/**
 * Seite „Texte“ (Fachkonzept 11.3, 5.4.8; 25.11.2026): alle Texte des Vereins nach Thema (App\Kommunikation\Textthemen).
 * Vorlagen für E-Mails und Briefe je Zweck und Kanal werden hier gepflegt, dazu die Texte aus den Vereinsparametern (Impressum,
 * Datenschutzhinweise, Mandatstext …); Formulartexte führen zu den Formularfassungen, weil sie dort freigegeben werden. Vorlagen:
 * Markdown mit Platzhaltern. Ändern heißt: neue Fassung ab einem Datum, die alte bleibt erhalten.
 * Die Vorschau zeigt die E-Mail im festen Rahmen mit Beispielwerten, einen Brief als PDF aus derselben
 * Typst-Vorlage wie der Briefstapel.
 */
final class Vorlagenliste extends Listenseite
{
    use BearbeitetWerte;
    use ZeigtMailvorschau;
    use ZeigtPdf;

    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'Vorlagen';

    protected static ?string $title = 'Vorlagen';

    protected static ?int $navigationSort = 5;

    /** Im Zahnrad-Menü rechts in der Reiterleiste (App\Filament\Reitergruppe). */
    protected static string|\UnitEnum|null $navigationGroup = Reitergruppe::Einstellungen;

    protected static ?string $slug = 'vorlagen';

    public const string ALLE = 'alle';

    /** Gewähltes Thema oder „alle“ (steht wie in der Einrichtung hinten); in der Adresse */
    #[Url]
    public string $thema = 'mitgliedschaft';

    public function mount(): void
    {
        if (! isset(Textthemen::THEMEN[$this->thema]) && $this->thema !== self::ALLE) {
            $this->thema = (string) array_key_first(Textthemen::THEMEN);
        }
        if (! in_array($this->herkunft, [Mustertexte::HERKUNFT_EIGEN, Mustertexte::HERKUNFT_GEAENDERT], true)) {
            $this->herkunft = '';
        }
    }

    /** Nur Texte, die die angemeldete Person ändern darf (25.11.2026) */
    #[Url]
    public bool $meine = false;

    /**
     * Arten von Texten, die die Person ändern darf: drei verschiedene Rechte.
     *
     * @return list<string>
     */
    private static function aenderbareArten(): array
    {
        return array_keys(array_filter([
            'vorlage' => Gate::allows(Recht::Rundmail->value),
            'wert' => Gate::allows(Recht::VereinsparameterAendern->value),
            'formular' => Gate::allows(Recht::GremienPflegen->value),
        ]));
    }

    /** Nur eigene oder geänderte Texte (Mustertexte::HERKUNFT), leer = alle (25.11.2026) */
    #[Url]
    public string $herkunft = '';

    public function updatedHerkunft(): void
    {
        $this->flushCachedTableRecords();
    }

    /** Suche in Bezeichnung, Anfang des Textes und Einsatzort */
    public string $suche = '';

    public function updatedSuche(): void
    {
        $this->flushCachedTableRecords();
    }

    public function updatedMeine(): void
    {
        $this->flushCachedTableRecords();
    }

    public function updatedThema(): void
    {
        $this->suche = '';
        $this->flushCachedTableRecords();
    }

    protected static array $rechte = [Recht::MitgliederSehen, Recht::Rundmail, Recht::VereinsparameterAendern];

    public function getSubheading(): string
    {
        return 'Alle Texte des Vereins nach Thema: was drinsteht, wo er erscheint und wann er verschickt wird.';
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            // Kein Knopf „Automatische Nachrichten“ mehr: die Seite steht nur im Zahnrad-Menü (26.11.2026, keine Dubletten)
            // Zum Nachlesen, was je Zweck gilt, und welche Vorlagen abgelöst sind (Abgleich „Daten ohne Anzeige“)
            Action::make('zwecke')->label('Zwecke und Kanäle')->icon('heroicon-o-table-cells')->color('gray')->size('sm')
                ->modalHeading('Kommunikationszwecke')->modalWidth(Dialogbreite::NORMAL)->modalSubmitAction(false)->modalCancelActionLabel('Schließen')
                ->modalDescription('Welche Nachricht Pflicht ist, wann eine Einwilligung nötig ist und über welche Kanäle sie gehen darf. Die Liste ist fest; der Kanal je Person steht in der Partneransicht.')
                ->modalContent(fn (): Ansicht => view('filament.teile.kommunikationszwecke', ['zwecke' => app(Kommunikationsvorgaben::class)->katalog()])),
            Action::make('abgeloest')->label('Abgelöste Vorlagen')->icon('heroicon-o-archive-box')->color('gray')->size('sm')
                ->visible(fn (): bool => app(Vorlagen::class)->abgeloeste() !== [])
                ->modalHeading('Abgelöste Vorlagen')->modalWidth(Dialogbreite::NORMAL)->modalSubmitAction(false)->modalCancelActionLabel('Schließen')
                ->modalDescription('Nach Trennen oder Zusammenlegen gilt eine neue Vorlage; die alte bleibt, weil verschickte Nachrichten auf sie verweisen.')
                ->modalContent(fn (): Ansicht => view('filament.teile.abgeloeste-vorlagen', ['vorlagen' => app(Vorlagen::class)->abgeloeste()])),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // Aufbau wie die Einrichtung: links Suche, Schalter und Themen, rechts die Texte (25.11.2026)
            Grid::make(1)->extraAttributes(['class' => 'texte-rahmen'])->schema([
                View::make('filament.teile.textthemen')->viewData(fn (): array => ['themen' => [...Textthemen::THEMEN, self::ALLE => 'Alle Texte'], 'thema' => trim($this->suche) === '' ? $this->thema : null, 'symbole' => Textthemen::SYMBOLE, 'herkunft' => $this->herkunft,
                    'schalterZeigen' => in_array(count(self::aenderbareArten()), [1, 2], true)]),
                EmbeddedTable::make(),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Textthemen::class)->liste(now()->toDateString(), $this->thema === self::ALLE || trim($this->suche) !== '' ? null : $this->thema))
                ->filter(fn (array $z): bool => trim($this->suche) === '' || str_contains(mb_strtolower("{$z['bezeichnung']} {$z['betreff']} {$z['wo']}"), mb_strtolower(trim($this->suche))))
                ->filter(fn (array $z): bool => $this->herkunft === '' || $z['herkunft'] === $this->herkunft)
                ->filter(fn (array $z): bool => ! $this->meine || in_array($z['art'], self::aenderbareArten(), true)))
            ->columns([
                TextColumn::make('bezeichnung')->label('Text')->description(fn (array $record): string => $record['betreff'])->wrap(),
                Spalte::text('wo', 'Wo und wann')->wrap(),
                Spalte::status('kanal', 'Art', Textthemen::ARTEN),
                Spalte::text('stand', 'Stand')->wrap()->description(fn (array $record): ?string => implode(' · ', array_filter([
                    in_array($record['herkunft'], [Mustertexte::HERKUNFT_EIGEN, Mustertexte::HERKUNFT_GEAENDERT], true) ? Mustertexte::HERKUNFT[$record['herkunft']] : null,
                    ($record['ohne_konto'] ?? false) ? Vorlagenfelder::OHNE_KONTO : null,
                ])) ?: null),
            ])
            ->recordActions([
                Action::make('vorschau')->label('Vorschau (E-Mail)')->icon('heroicon-o-eye')->iconButton()->tooltip('Vorschau (E-Mail)')
                    ->visible(fn (array $record): bool => $record['art'] === 'vorlage' && Vorlagen::passt($record['kanal'], 'email'))
                    ->modalHeading(fn (array $record): string => 'Vorschau: '.$record['bezeichnung'])->modalWidth(Dialogbreite::NORMAL)
                    ->modalSubmitAction(false)->modalCancelActionLabel('Schließen')
                    ->modalContent(fn (array $record): Ansicht => $this->vorschau((int) $record['id'])),
                // Vor dem ersten Versand im eigenen Postfach ansehen; geht nur an die eigene Adresse (19.11.2026)
                Action::make('testmail')->label('Testmail an mich')->icon('heroicon-o-paper-airplane')->iconButton()
                    ->tooltip('Testmail an mich: mit Beispielwerten, nur an die eigene Adresse')
                    ->visible(fn (array $record): bool => $record['art'] === 'vorlage' && Vorlagen::passt($record['kanal'], 'email'))
                    ->requiresConfirmation()->modalHeading('Testmail an mich')->modalIcon('heroicon-o-paper-airplane')
                    ->modalDescription(fn (): string => 'Die Vorlage geht mit Beispielwerten an deine eigene Adresse '.TestmailKnopf::ich()->email.', an niemanden sonst.')
                    ->modalSubmitActionLabel('Senden')
                    ->action(function (array $record): void {
                        $e = app(Testmail::class)->ausVorlage(TestmailKnopf::ich(), (int) $record['id']);
                        Notification::make()->title($e['ok'] ? 'Testmail' : 'Testmail fehlgeschlagen')->body($e['text'])->status($e['ok'] ? 'success' : 'danger')->send();
                    }),
                // Briefe als PDF, gesetzt wie im Briefstapel: Umbrüche und Seitenlänge sieht man nur dort
                Action::make('briefVorschau')->label('Vorschau (Brief)')->icon('heroicon-o-document-text')->iconButton()->tooltip('Vorschau (Brief)')
                    ->visible(fn (array $record): bool => $record['art'] === 'vorlage' && Vorlagen::passt($record['kanal'], 'brief'))
                    ->action(fn (array $record) => $this->briefVorschau((int) $record['id'])),
                Action::make('fassung')->label('Neue Fassung')->modalSubmitActionLabel('Neue Fassung anlegen')->icon('heroicon-o-pencil')->iconButton()->tooltip('Neue Fassung')
                    ->visible(fn (array $record): bool => $record['art'] === 'vorlage')
                    // Eigene Vorlagen pflegt, wer Personen schreibt; Standardvorlagen, wer Vorlagen pflegt (5.12.2026)
                    ->disabled(fn (array $record): bool => ! Gate::allows(self::pflegerecht($record)->value))
                    ->tooltip(fn (array $record): string => Rechtehinweis::hinweis(self::pflegerecht($record))() ?? 'Neue Fassung')
                    ->modalWidth(Dialogbreite::NORMAL)
                    ->modalDescription('Die bisherige Fassung bleibt erhalten; Nachrichten verweisen auf die Fassung, mit der sie entstanden.')
                    ->schema(fn (array $record): array => [Grid::make(3)->schema([
                        Grid::make(2)->columnSpan(2)->schema([
                            DatePicker::make('gilt_ab')->label('Gilt ab')->required(),
                            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
                            TextInput::make('betreff')->label('Betreff')->required()->maxLength(200)->columnSpanFull(),
                            Markdownfeld::make('text')->label('Text')->required()->rows(9)->columnSpanFull(),
                            TextInput::make('aenderungsgrund')->label('Was ändert sich?')->required()->maxLength(300)->columnSpanFull(),
                            Anhangfelder::felder(nurPdf: Vorlagen::passt((string) $record['kanal'], 'brief')),
                        ]),
                        self::legende(fn (): string => (string) DB::table('vorlage')->where('id', $record['id'])->value('zweck')),
                    ])])
                    ->vorbelegen(function (array $record): array {
                        $f = app(Vorlagen::class)->fassung((int) $record['id'], '9999-12-31');

                        return ['gilt_ab' => now()->toDateString(), 'bezeichnung' => $f?->bezeichnung, 'betreff' => $f?->betreff, 'text' => $f?->text,
                            'anhaenge' => $f === null ? [] : app(Anhaenge::class)->derFassung((int) $f->id)];
                    })
                    // Den geänderten Text vor dem Speichern ansehen (1.12.2026), über dem offenen Dialog
                    ->extraModalFooterActions(fn (Action $action, array $record): array => self::vorschauknoepfe($action, (string) $record['kanal']))
                    ->registerModalActions([$this->mailAnsichtAction(), $this->pdfAnsichtAction()])
                    // Vor der Prüfung der Pflichtfelder: Die Vorschau braucht noch keinen Änderungsgrund
                    ->beforeFormValidated(function (array $arguments, array $record, Action $action): void {
                        if (filled($arguments['vorschau'] ?? null)) {
                            $fassung = app(Vorlagen::class)->fassung((int) $record['id'], '9999-12-31');
                            $this->entwurfZeigen($action->getRawData(), (string) $arguments['vorschau'], (string) DB::table('vorlage')->where('id', $record['id'])->value('zweck'),
                                $fassung === null ? [] : app(Anhaenge::class)->derFassung((int) $fassung->id));
                            $action->halt();
                        }
                    })
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => Anhangfelder::mitAnhaengen($data, null, fn (array $anhaenge, array $neu): int => app(Vorlagen::class)->neueFassung(
                        (int) $record['id'], $data['gilt_ab'], (string) $data['bezeichnung'], (string) $data['betreff'], (string) $data['text'], (string) $data['aenderungsgrund'], $anhaenge, $neu,
                    )))),
                // Eine eigene Vorlage, die niemand mehr braucht (5.12.2026): abgelöst, nicht gelöscht
                Action::make('nichtMehrAnbieten')->label('Nicht mehr anbieten')->icon('heroicon-o-archive-box-x-mark')->iconButton()
                    ->visible(fn (array $record): bool => $record['art'] === 'vorlage' && (bool) ($record['eigen'] ?? false))
                    ->recht(Recht::NachrichtSchreiben, sonst: 'Nicht mehr anbieten')
                    ->requiresConfirmation()->modalHeading(fn (array $record): string => 'Nicht mehr anbieten: '.$record['bezeichnung'])
                    ->modalDescription('Die eigene Vorlage erscheint nicht mehr in der Auswahl. Gesendete Nachrichten behalten ihren Text; die Vorlage steht unter „Abgelöste Vorlagen“.')
                    ->modalSubmitActionLabel('Nicht mehr anbieten')
                    ->action(function (array $record): void {
                        $this->speichern(fn () => app(Vorlagen::class)->eigeneAbloesen((int) $record['id']));
                        $this->flushCachedTableRecords();
                    }),
                // Eine Vorlage für beide Kanäle oder je Kanal eine (25.11.2026)
                Action::make('trennen')->label('Trennen')->icon('heroicon-o-scissors')->iconButton()
                    ->visible(fn (array $record): bool => $record['art'] === 'vorlage' && $record['kanal'] === Vorlagen::BEIDE && ! ($record['eigen'] ?? false))
                    ->recht(Recht::Rundmail, sonst: 'In eine E-Mail- und eine Briefvorlage trennen')
                    ->requiresConfirmation()->modalHeading(fn (array $record): string => 'Trennen: '.$record['bezeichnung'])
                    ->modalDescription('Es entstehen eine E-Mail- und eine Briefvorlage mit allen bisherigen Fassungen. Danach ändert man sie einzeln. Für kleine Unterschiede genügt oft {{#wenn brief}} … {{#sonst}} … {{/wenn}} im Text.')
                    ->modalSubmitActionLabel('Trennen')
                    ->action(function (array $record): void {
                        $this->speichern(fn () => app(Vorlagen::class)->trennen((int) $record['id']));
                        $this->flushCachedTableRecords();
                    }),
                Action::make('zusammenlegen')->label('Zusammenlegen')->icon('heroicon-o-link')->iconButton()
                    ->visible(fn (array $record): bool => self::gegenstuecke($record) !== [])
                    ->recht(Recht::Rundmail, sonst: 'Mit der Vorlage des anderen Kanals zusammenlegen')
                    ->modalHeading(fn (array $record): string => 'Zusammenlegen: '.$record['bezeichnung'])
                    ->modalDescription('Es entsteht eine Vorlage für E-Mail und Brief mit den Fassungen der gewählten. Die beiden bisherigen werden abgelöst; Nachrichten verweisen weiter auf ihre Fassung.')
                    ->schema(fn (array $record): array => [
                        Select::make('andere')->label('Mit')->required()->selectablePlaceholder(false)->options(fn (): array => self::gegenstuecke($record))->default(array_key_first(self::gegenstuecke($record))),
                        Radio::make('text')->label('Welcher Text gilt künftig?')->required()->default('diese')
                            ->options(['diese' => 'Der Text dieser Vorlage ('.Vorlagen::ARTEN[$record['kanal']].')', 'andere' => 'Der Text der anderen Vorlage']),
                    ])
                    ->modalSubmitActionLabel('Zusammenlegen')
                    ->action(function (array $data, array $record): void {
                        $paar = [(int) $record['id'], (int) $data['andere']];
                        $this->speichern(fn () => app(Vorlagen::class)->zusammenlegen(...($data['text'] === 'diese' ? $paar : array_reverse($paar))));
                        $this->flushCachedTableRecords();
                    }),
                // Wann die Vorlage von selbst vorgeschlagen wird (Anlässe)
                $this->mehrfachaktion(Action::make('versand')->label('Versand')->icon('heroicon-o-bolt')->iconButton())
                    ->recht(Recht::VereinsparameterAendern, sonst: 'Einstellen, wann Fundus diese Nachricht vorschlägt')
                    ->visible(fn (array $record): bool => ($record['parameter'] ?? []) !== []),
                $this->einzelaktion(Action::make('wertAendern')->label('Ändern')->icon('heroicon-o-pencil')->iconButton())
                    ->recht(Recht::VereinsparameterAendern, sonst: 'Ändern')
                    ->visible(fn (array $record): bool => $record['art'] === 'wert' && $record['stand'] !== 'offener Antrag'),
                Action::make('wertAnsehen')->label('Ansehen')->icon('heroicon-o-eye')->iconButton()->tooltip('Ansehen')
                    ->visible(fn (array $record): bool => $record['kanal'] === 'seite' && ! $record['leer'])
                    ->url(fn (array $record): string => route($record['schluessel'] === 'verein.impressum' ? 'formulare.impressum' : 'formulare.datenschutz'), true),
                $this->verlaufsaktion(Action::make('verlaufZeigen')->label('Verlauf')->icon('heroicon-o-clock')->iconButton()->tooltip('Verlauf'))
                    ->visible(fn (array $record): bool => $record['art'] === 'wert'),
                Action::make('formular')->label('Formularfassungen')->icon('heroicon-o-arrow-top-right-on-square')->iconButton()->tooltip('Formularfassungen öffnen')
                    ->visible(fn (array $record): bool => $record['art'] === 'formular')
                    ->disabled(fn (): bool => ! Formularfassungsliste::canAccess())
                    ->url(fn (): ?string => Formularfassungsliste::canAccess() ? Formularfassungsliste::getUrl() : null),
            ])
            ->headerActions([
                ActionGroup::make([
                    // Mitgelieferte Mustertexte als erste Fassung übernehmen (App\Kommunikation\Mustertexte)
                    Action::make('mustertexte')->label('Übernehmen …')->modalHeading('Mustertexte übernehmen')->icon('heroicon-o-document-duplicate')->color('gray')
                        ->recht(Recht::Rundmail)
                        ->modalWidth(Dialogbreite::NORMAL)
                        ->modalDescription('Fundus bringt Mustertexte für die übliche Korrespondenz mit. Gewählte Muster werden zu Vorlagen (Fassung 1); danach passt du sie über „Neue Fassung“ an. Angeboten wird nur, wofür es noch keine Vorlage gibt.')
                        ->schema([
                            CheckboxList::make('muster')->label('Muster')->required()->columns(2)->bulkToggleable()
                                ->options(fn (): array => array_map(fn (array $m): string => $m['bezeichnung'].' · '.Vorlagen::ARTEN[$m['kanal']], app(Mustertexte::class)->fehlende()))
                                ->default(fn (): array => array_keys(app(Mustertexte::class)->fehlende())),
                            DatePicker::make('gilt_ab')->label('Gilt ab')->required()->default(now()->toDateString()),
                        ])
                        ->modalSubmitActionLabel('Übernehmen')
                        ->action(function (array $data): void {
                            $anzahl = 0;
                            if ($this->regelnBeachten(function () use ($data, &$anzahl): void {
                                $anzahl = app(Mustertexte::class)->uebernehmen(array_values((array) $data['muster']), (string) $data['gilt_ab']);
                            })) {
                                Notification::make()->success()->title("{$anzahl} Vorlagen aus Mustertexten angelegt")->send();
                            }
                        }),
                    // Nie geänderte Vorlagen gesammelt auf den heutigen Mustertext heben (25.11.2026)
                    Action::make('aktualisieren')->label('Vorlagen aktualisieren …')->modalHeading('Vorlagen auf den heutigen Mustertext heben')->icon('heroicon-o-arrow-path')->color('gray')
                        ->recht(Recht::Rundmail)
                        ->visible(fn (): bool => app(Mustertexte::class)->vergleich()['veraltet'] !== [])
                        ->modalWidth(Dialogbreite::BREIT)
                        ->modalDescription(function (): string {
                            $n = app(Mustertexte::class)->vergleich()['angepasst'];

                            return 'Diese Vorlagen stammen aus früheren Mustertexten und wurden vom Verein nie geändert. Gewählte bekommen eine neue Fassung mit dem heutigen Mustertext; Bezeichnung und feste Anhänge bleiben. Umbenannte Vorlagen sind nicht vorgewählt.'
                                .($n === 0 ? '' : ' '.($n === 1 ? 'Eine vom Verein angepasste Vorlage weicht' : "{$n} vom Verein angepasste Vorlagen weichen").' ebenfalls ab und '.($n === 1 ? 'bleibt' : 'bleiben').' unverändert.');
                        })
                        ->schema([
                            DatePicker::make('gilt_ab')->label('Gilt ab')->required(),
                            CheckboxList::make('vorlagen')->label('Vorlagen')->required()->columnSpanFull()->columns(['default' => 2, 'xl' => 3])->bulkToggleable()
                                ->options(fn (): array => array_map(fn (array $v): string => str_replace(' (Brief)', '', $v['bezeichnung']).' · '.Vorlagen::ARTEN[$v['kanal']], app(Mustertexte::class)->vergleich()['veraltet'])),
                            View::make('filament.teile.mustertext-vergleich')->columnSpanFull()->viewData(fn (): array => ['zeilen' => app(Mustertexte::class)->vergleich()['veraltet']]),
                        ])
                        ->vorbelegen(fn (): array => ['gilt_ab' => now()->toDateString(), // Umbenannte Vorlagen hat jemand bewusst angefasst: nicht vorgewählt
                            'vorlagen' => array_keys(array_filter(app(Mustertexte::class)->vergleich()['veraltet'], fn (array $v): bool => ! $v['umbenannt']))])
                        ->modalSubmitActionLabel('Neue Fassungen anlegen')
                        ->action(function (array $data): void {
                            $anzahl = 0;
                            if ($this->regelnBeachten(function () use ($data, &$anzahl): void {
                                $anzahl = app(Mustertexte::class)->aktualisieren(array_values(array_map(intval(...), (array) $data['vorlagen'])), (string) $data['gilt_ab']);
                            })) {
                                $this->flushCachedTableRecords();
                                Notification::make()->success()->title($anzahl === 1 ? '1 Vorlage aktualisiert' : "{$anzahl} Vorlagen aktualisiert")->send();
                            }
                        }),
                ])->label('Mustertexte')->icon('heroicon-o-document-duplicate')->color('gray')->button(),
                Action::make('anlegen')->label('Vorlage anlegen')->icon('heroicon-o-plus')
                    ->recht(Recht::NachrichtSchreiben)
                    ->modalWidth(Dialogbreite::NORMAL)
                    ->schema([Grid::make(3)->schema([
                        Grid::make(2)->columnSpan(2)->schema([
                            // Standard des Zwecks oder eigene Vorlage unter eigenem Namen (5.12.2026)
                            Radio::make('art')->label('Art')->required()->inline()->columnSpanFull()
                                ->options(['eigen' => 'Eigene Vorlage (nur zur Auswahl beim Schreiben)', 'standard' => 'Standardvorlage des Zwecks'])
                                ->disableOptionWhen(fn (string $value): bool => $value === 'standard' && ! Gate::allows(Recht::Rundmail->value))
                                ->erlaeuterung('Eine Standardvorlage nutzt Fundus von selbst, z. B. für die Kündigungsbestätigung, und ersetzt die bisherige des Zwecks. '
                                    .'Eine eigene Vorlage steht nur in „Mail an Person“, „Brief an Person“ und „Antworten“ zur Auswahl; anlegen darf sie jede Person, die Personen schreibt.'),
                            Select::make('zweck')->label('Zweck')->required()->live()
                                // Nicht jeder Zweck kennt beide Kanäle
                                ->afterStateUpdated(function (?string $state, Set $set): void {
                                    $kanaele = self::kanaele($state);
                                    $set('kanal', end($kanaele) ?: null);
                                })
                                ->options(fn (): array => Textthemen::zwecke()),
                            Radio::make('kanal')->label('Kanal')->required()->inline()
                                ->options(fn (Get $get): array => array_intersect_key(array_reverse(Vorlagen::ARTEN, true), array_flip(self::kanaele($get('zweck'))))),
                            DatePicker::make('gilt_ab')->label('Gilt ab')->required(),
                            TextInput::make('bezeichnung')->label('Bezeichnung')->required()->maxLength(100),
                            TextInput::make('betreff')->label('Betreff')->required()->maxLength(200)->columnSpanFull(),
                            Markdownfeld::make('text')->label('Text')->required()->rows(9)->columnSpanFull(),
                            // Feste Anhänge der Fassung, z. B. die Satzung an der Begrüßung (20.11.2026)
                            Anhangfelder::felder(),
                        ]),
                        self::legende(fn (Get $get): string => (string) $get('zweck')),
                    ])])
                    ->vorbelegen(['art' => 'eigen', 'zweck' => PersoenlicheNachrichten::ZWECK, 'gilt_ab' => now()->toDateString(), 'kanal' => Vorlagen::BEIDE, 'text' => "{{briefanrede}},\n\n…\n\nMit freundlichen Grüßen\n{{verein}}"])
                    // Der Kanal steht erst im Formular fest, darum beide Knöpfe
                    ->extraModalFooterActions(fn (Action $action): array => self::vorschauknoepfe($action, Vorlagen::BEIDE))
                    ->registerModalActions([$this->mailAnsichtAction(), $this->pdfAnsichtAction()])
                    ->beforeFormValidated(function (array $arguments, Action $action): void {
                        if (filled($arguments['vorschau'] ?? null)) {
                            $daten = $action->getRawData();
                            $this->entwurfZeigen($daten, (string) $arguments['vorschau'], (string) ($daten['zweck'] ?? ''), []);
                            $action->halt();
                        }
                    })
                    ->action(fn (array $data) => $this->speichern(fn () => Anhangfelder::mitAnhaengen($data, null, fn (array $anhaenge, array $neu): int => app(Vorlagen::class)->anlegen(
                        (string) $data['zweck'], (string) $data['kanal'], $data['gilt_ab'], (string) $data['bezeichnung'], (string) $data['betreff'], (string) $data['text'], $anhaenge, $neu,
                        eigen: ($data['art'] ?? 'eigen') === 'eigen',
                    )))),
            ])
            ->emptyStateHeading('Noch keine Vorlagen')
            ->emptyStateDescription('Eine Vorlage je Zweck und Kanal, z. B. „Rundbrief“ per E-Mail. Schneller Start: „Mustertexte übernehmen“.'));
    }

    /** @param  array<string, mixed>  $record */
    private static function pflegerecht(array $record): Recht
    {
        return ($record['eigen'] ?? false) ? Recht::NachrichtSchreiben : Recht::Rundmail;
    }

    /** Die Zeilen sind ein Array und vor der Aktion gelesen */
    protected function werteGeaendert(): void
    {
        $this->flushCachedTableRecords();
    }

    /**
     * Vorlagen des anderen Kanals zum selben Zweck, mit denen sich diese zusammenlegen lässt.
     *
     * @param  array<string, mixed>  $record
     * @return array<int, string>
     */
    private static function gegenstuecke(array $record): array
    {
        if ($record['art'] !== 'vorlage' || $record['kanal'] === Vorlagen::BEIDE) {
            return [];
        }

        return collect(app(Vorlagen::class)->liste(now()->toDateString()))
            ->filter(fn (\stdClass $v): bool => $v->zweck === $record['zweck'] && in_array($v->kanal, array_keys(Vorlagen::KANAL), true) && $v->kanal !== $record['kanal'])
            ->mapWithKeys(fn (\stdClass $v): array => [(int) $v->id => $v->bezeichnung.' ('.Vorlagen::KANAL[$v->kanal].')'])->all();
    }

    private function vorschau(int $vorlageId): Ansicht
    {
        $heute = now()->toDateString();
        $tag = max($heute, (string) DB::table('vorlage_fassung')->where('vorlage_id', $vorlageId)->min('gilt_ab'));
        $vorschau = app(Vorlagen::class)->vorschau($vorlageId, $tag);
        $fassung = app(Vorlagen::class)->fassung($vorlageId, $tag);

        return view('filament.seiten.vorlage-vorschau', [
            'betreff' => $vorschau['betreff'],
            // Im Browser gibt es kein „cid:“: das Logo als data:-Adresse (Mailanhaenge)
            'email' => Mailanhaenge::fuerBrowser(Textsatz::email($vorschau['html'], $vorschau['betreff'], $tag)),
            'text' => $vorschau['text'],
            'anhaenge' => $fassung === null ? [] : DB::table('dokument')->whereIn('id', app(Anhaenge::class)->derFassung((int) $fassung->id))->pluck('titel')->all(),
        ]);
    }

    private function briefVorschau(int $vorlageId): void
    {
        $tag = max(now()->toDateString(), (string) DB::table('vorlage_fassung')->where('vorlage_id', $vorlageId)->min('gilt_ab'));
        try {
            $pdf = app(Vorlagen::class)->briefVorschau($vorlageId, $tag);
        } catch (\DomainException|\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->pdfZeigen($pdf, 'Vorschau Brief', 'brief-vorschau.pdf');
    }

    /**
     * Knöpfe „Vorschau (E-Mail)“ und „Vorschau (Brief)“ unter dem Dialog, je nach Kanal der Vorlage
     *
     * @return list<Action>
     */
    private static function vorschauknoepfe(Action $action, string $kanal): array
    {
        $knoepfe = [];
        if (Vorlagen::passt($kanal, 'email')) {
            $knoepfe[] = $action->makeModalSubmitAction('vorschauEmail', ['vorschau' => 'email'])->label('Vorschau (E-Mail)')->color('gray')->icon('heroicon-o-eye');
        }
        if (Vorlagen::passt($kanal, 'brief')) {
            $knoepfe[] = $action->makeModalSubmitAction('vorschauBrief', ['vorschau' => 'brief'])->label('Vorschau (Brief)')->color('gray')->icon('heroicon-o-document-text');
        }

        return $knoepfe;
    }

    /**
     * Den Text aus dem Dialog mit Beispielwerten zeigen, ohne etwas zu speichern. Gültig ab dem gewählten Tag, damit
     * Vereinsparameter mit „gilt ab“ (z. B. Absenderzeile) so erscheinen, wie die Fassung sie später setzt. Die Daten
     * sind noch ungeprüft (vor der Pflichtfeldprüfung); im Dialog hochgeladene Dateien zeigt die Vorschau erst nach dem
     * Speichern, gewählte Dokumente gleich.
     *
     * @param  array<string, mixed>  $data
     * @param  list<int>  $fest  feste Anhänge der bisherigen Fassung (ohne Sichtprüfung erlaubt)
     */
    private function entwurfZeigen(array $data, string $kanal, string $zweck, array $fest): void
    {
        $tag = max(now()->toDateString(), is_string($data['gilt_ab'] ?? null) ? $data['gilt_ab'] : '');
        [$betreff, $text] = [(string) ($data['betreff'] ?? ''), (string) ($data['text'] ?? '')];
        try {
            if ($zweck === '') {
                throw new \DomainException('Bitte erst den Zweck wählen.');
            }
            if ($kanal === 'brief') {
                $anlagen = array_map(fn (\stdClass $v): int => $v->id, app(Anhaenge::class)->pruefen(Anhangfelder::gewaehlt($data), (int) auth()->id(), $fest, $tag, true));
                $this->pdfZeigen(app(Vorlagen::class)->entwurfBriefVorschau($zweck, $betreff, $text, $tag, $anlagen, titel: (string) ($data['bezeichnung'] ?? 'Entwurf')),
                    'Vorschau Brief', 'brief-vorschau.pdf', ueberDemDialog: true);
            } else {
                $v = app(Vorlagen::class)->entwurfVorschau($zweck, $betreff, $text, $tag);
                $this->mailZeigen($v['betreff'], Textsatz::email($v['html'], $v['betreff'], $tag), $v['text']);
            }
        } catch (\DomainException|\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    /** @return list<string> zulässige Kanäle des Zwecks (ohne Portal, dafür gibt es keine Vorlage) */
    private static function kanaele(?string $zweck): array
    {
        if (blank($zweck)) {
            return array_keys(Vorlagen::ARTEN);
        }
        $kanaele = DB::selectOne('select array_to_json(kanaele) as k from kommunikationszweck where schluessel = ?', [$zweck])->k ?? '[]';
        $moeglich = array_values(array_intersect(array_keys(Vorlagen::KANAL), (array) json_decode((string) $kanaele, true)));

        return count($moeglich) > 1 ? [...$moeglich, Vorlagen::BEIDE] : $moeglich;
    }

    /**
     * Sichtbare Legende neben dem Textfeld: alle Platzhalter des Zwecks mit Bedeutung und Beispielwert.
     *
     * @param  \Closure  $zweck  liefert den Zweck (im Dialog „anlegen“ reaktiv aus dem Formular)
     */
    private static function legende(\Closure $zweck): View
    {
        return View::make('filament.seiten.platzhalter-legende')->viewData(function (Get $get) use ($zweck): array {
            $z = (string) app()->call($zweck, ['get' => $get]);
            $beispiel = app(Platzhalter::class)->beispiel(now()->toDateString(), $z);
            $platzhalter = [];
            foreach (Platzhalter::fuer($z) as $name => $erklaerung) {
                $platzhalter[$name] = ['erklaerung' => $erklaerung, 'beispiel' => str_starts_with($beispiel[$name] ?? '', '[') ? '' : ($beispiel[$name] ?? '')];
            }

            return ['platzhalter' => $platzhalter, 'zweck' => $z];
        });
    }
}
