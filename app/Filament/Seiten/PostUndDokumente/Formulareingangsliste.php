<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Antraege\Antraege;
use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Concerns\SchreibtNachrichten;
use App\Filament\Concerns\ZeigtDokument;
use App\Filament\Concerns\ZeigtMailvorschau;
use App\Filament\Concerns\ZeigtPdf;
use App\Filament\Dialogbreite;
use App\Filament\Dokumentvorschau;
use App\Filament\Listenseite;
use App\Filament\Rechtehinweis;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\Vorstand\Antragsakte;
use App\Filament\Tabelle\Blaettern;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Formulare\Anfrageformulare;
use App\Formulare\Foerderantragsformular;
use App\Formulare\Formulareingaenge;
use App\Formulare\Kontaktantworten;
use App\Formulare\Mitgliedsantragsformular;
use App\Kommunikation\Ausgang;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Partner;
use App\Partner\Dublettensuche;
use App\Protokoll\Erfassung;
use App\Schnittstellen\Beschlussuebernahme;
use App\Schnittstellen\Foerderantragsformat;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Suche\Suchmuster;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Formulare“ (Fachkonzept 11.6, 13.3, 15.1): was Besucher über die öffentlichen Formulare
 * eingereicht und per Link bestätigt haben. Ein Eingang ändert nie von selbst Fachdaten: Hier entscheidet
 * ein Mensch, ob daraus ein Antrag wird oder ob der Eingang abgelehnt wird. Unbestätigte Eingänge stehen
 * nicht hier, denn für den Verein sind sie noch nicht eingegangen.
 */
final class Formulareingangsliste extends Listenseite
{
    use Blaettern;
    use SchreibtNachrichten;
    use ZeigtDokument;
    use ZeigtMailvorschau;
    use ZeigtPdf;

    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'Formulare';

    protected static ?string $title = 'Eingänge aus den öffentlichen Formularen';

    protected static ?int $navigationSort = 4;

    /** Nicht mehr in der Reiterleiste (18.12.2026: Eingang · Ablage · Postausgang); erreichbar über „Eingang“ */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'formulare';

    public static function canAccess(): bool
    {
        return self::sichtbareArten() !== [];
    }

    /**
     * Welche Formulare diese Person sehen darf: Förderanträge mit „Anträge bearbeiten“, Mitgliedsanträge mit
     * „Mitglied anlegen und ändern“. Die Angaben sind personenbezogen und stehen nur den Zuständigen offen.
     *
     * @return list<string>
     */
    private static function sichtbareArten(): array
    {
        return array_values(array_filter([
            Gate::allows(Recht::AntraegeBearbeiten->value) ? Foerderantragsformular::ART : null,
            Gate::allows(Recht::MitgliedAendern->value) ? Mitgliedsantragsformular::ART : null,
            Gate::allows(Recht::DokumenteBearbeiten->value) ? Anfrageformulare::KONTAKT : null,
            Gate::allows(Recht::KassenbuchBuchen->value) ? Anfrageformulare::SPENDE : null,
            Gate::allows(Recht::VeranstaltungenPlanen->value) ? Anfrageformulare::VERANSTALTUNG : null,
        ]));
    }

    public function table(Table $table): Table
    {
        $bearbeiten = Recht::AntraegeBearbeiten;

        return $this->mitSpaltenfiltern($table
            ->records(fn (?string $search, array $filters): Collection => collect($this->eingaenge($search, $filters))
                ->mapWithKeys(fn (\stdClass $e): array => [(string) $e->id => (array) $e]))
            ->searchable()
            ->searchPlaceholder('Titel, Name, E-Mail …')
            ->filters([
                SelectFilter::make('ansicht')->label('Ansicht')->default('offen')
                    ->options(['offen' => 'Offen (noch nicht entschieden)', 'erledigt' => 'Übernommen oder abgelehnt']),
            ])
            ->columns([
                TextColumn::make('bestaetigt_am')->label('Eingang')
                    ->formatStateUsing(fn (string $state): string => date('d.m.Y H:i', (int) strtotime($state))),
                TextColumn::make('art')->label('Formular')->formatStateUsing(fn (string $state): string => Formulareingaenge::bezeichnung($state))
                    // Bewilligte Förderanträge der Förderideen-Plattform (13.3, 2.12.2026)
                    ->description(fn (array $record): ?string => $record['quelle'] === null ? null : 'bewilligt, über „'.$record['quelle'].'“ (Nr. '.$record['externe_id'].')'),
                TextColumn::make('titel')->label('Titel')->wrap()->placeholder('–')
                    ->description(fn (array $record): string => $record['dokument_titel']
                        .((int) $record['anlagen_anzahl'] > 0 ? ' · '.$record['anlagen_anzahl'].' '.((int) $record['anlagen_anzahl'] === 1 ? 'Anlage' : 'Anlagen') : '')),
                TextColumn::make('email')->label('E-Mail')
                    // Antworten über Fundus mit ihrem Stand (1.12.2026)
                    ->description(fn (array $record): ?string => $record['art'] !== Anfrageformulare::KONTAKT ? null : self::antwortstand((int) $record['id'])),
                Spalte::status('status', 'Stand')
                    ->formatStateUsing(fn (string $state): string => ['bestaetigt' => 'offen', 'uebernommen' => 'übernommen', 'abgelehnt' => 'abgelehnt'][$state] ?? $state)
                    ->color(fn (string $state): string => ['bestaetigt' => 'warning', 'uebernommen' => 'success', 'abgelehnt' => 'gray'][$state] ?? 'gray')
                    // Wer entschieden hat und warum abgelehnt (Abgleich „Daten ohne Anzeige“)
                    ->erlaeuterung(fn (array $record): ?string => $record['status'] === 'bestaetigt' ? null : Erfassung::vermerk(
                        $record['status'] === 'abgelehnt' ? 'Abgelehnt' : 'Übernommen', $record['erledigt_von'], $record['erledigt_am'], $record['abgelehnt_grund'])),
            ])
            ->recordActions([
                $this->mitBlaettern(Action::make('ansehen')->label('Angaben ansehen')->icon('heroicon-o-eye')->iconButton()
                    ->visible(fn (array $record): bool => $record['angaben'] !== null)
                    ->modalWidth(Dialogbreite::SCHMAL)->modalSubmitAction(false)->modalCancelActionLabel('Schließen')
                    ->modalContent(fn (array $record): HtmlString => self::angabenAnzeige((array) json_decode((string) $record['angaben'], true)))),
                Action::make('anlagen')->label('Anlagen ansehen')->icon('heroicon-o-paper-clip')->iconButton()
                    ->visible(fn (array $record): bool => (int) $record['anlagen_anzahl'] > 0)
                    ->modalWidth(Dialogbreite::SCHMAL)->modalSubmitAction(false)->modalCancelActionLabel('Schließen')
                    ->modalContent(fn (array $record): HtmlString => self::anlagenAnzeige((int) $record['id']))
                    // Eine Anlage öffnet über diesem Fenster im Fundus-Betrachter (ZeigtDokument)
                    ->registerModalActions([$this->dokumentFensterAction()]),
                Action::make('herunterladen')->label('Dokument herunterladen (XML)')->icon('heroicon-o-arrow-down-tray')->iconButton()
                    ->visible(fn (array $record): bool => $record['version_id'] !== null)
                    ->url(fn (array $record): string => route('filament.verwaltung.dokument.herunterladen', ['version' => $record['version_id']])),
                Action::make('antrag')->label('Als Antrag übernehmen')->icon('heroicon-o-document-plus')->iconButton()->color('success')
                    ->visible(fn (array $record): bool => $record['status'] === 'bestaetigt' && $record['art'] === Foerderantragsformular::ART && $record['quelle'] === null)
                    ->recht($bearbeiten, sonst: 'Antrag anlegen; der Eingang ändert von selbst nichts')
                    ->modalWidth(Dialogbreite::SCHMAL)->modalSubmitActionLabel('Antrag anlegen')
                    ->modalDescription('Der Antragsteller wird aus den Angaben neu angelegt oder mit einem Partner verknüpft, den es schon gibt. Prüfe vorher, ob es ihn schon gibt (Dublette).')
                    ->schema(fn (array $record): array => self::uebernahmeFormular($record))
                    ->vorbelegen(fn (array $record): array => self::uebernahmeVorgaben($record))
                    ->action(function (array $data, array $record): void {
                        $antragId = null;
                        if ($this->regelnBeachten(function () use ($data, $record, &$antragId): void {
                            $antragId = app(Formulareingaenge::class)->alsAntragUebernehmen(
                                (int) $record['id'],
                                $data['antragsteller_art'] === 'vorhanden' ? (int) $data['partner_id'] : null,
                                (string) $data['empfaengerart'],
                            );
                        })) {
                            Notification::make()->success()->title('Antrag angelegt')->send();
                            $this->redirect(Antragsakte::getUrl(['antrag' => $antragId]));
                        }
                    }),
                // Bewilligter Antrag der Förderideen-Plattform: Antrag mit Beschluss in einem Schritt (13.3, 13.6; 2.12.2026)
                Action::make('beschluss')->label('Mit Beschluss übernehmen')->icon('heroicon-o-document-check')->iconButton()->color('success')
                    ->visible(fn (array $record): bool => $record['status'] === 'bestaetigt' && $record['quelle'] !== null)
                    ->recht($bearbeiten, sonst: 'Antrag und Beschluss anlegen; der Eingang ändert von selbst nichts')
                    ->modalHeading('Bewilligten Förderantrag übernehmen')->modalWidth(Dialogbreite::NORMAL)->modalSubmitActionLabel('Antrag mit Beschluss anlegen')
                    ->modalDescription('Der Vorstand hat auf der Plattform schon entschieden. Fundus legt Antragsteller, Antrag und Beschluss an; danach geht es wie gewohnt mit Zusage und Auszahlung weiter.')
                    ->schema(fn (array $record): array => self::beschlussFormular($record))
                    ->vorbelegen(fn (array $record): array => self::beschlussVorgaben($record))
                    ->action(function (array $data, array $record): void {
                        $antragId = null;
                        if ($this->regelnBeachten(function () use ($data, $record, &$antragId): void {
                            $antragId = app(Beschlussuebernahme::class)->uebernehmen(
                                (int) $record['id'],
                                $data['antragsteller_art'] === 'vorhanden' ? (int) $data['partner_id'] : null,
                                (string) $data['empfaengerart'],
                                ($data['empfaenger'] ?? 'antragsteller') === 'anderer' ? (int) $data['zahlungsempfaenger_id'] : null,
                                (bool) ($data['bankverbindung'] ?? false),
                                (bool) ($data['regel'] ?? false),
                            );
                        })) {
                            Notification::make()->success()->title('Antrag mit Beschluss angelegt')->send();
                            $this->redirect(Antragsakte::getUrl(['antrag' => $antragId]));
                        }
                    }),
                Action::make('mitglied')->label('Als Aufnahmeantrag übernehmen')->icon('heroicon-o-user-plus')->iconButton()->color('success')
                    ->visible(fn (array $record): bool => $record['status'] === 'bestaetigt' && $record['art'] === Mitgliedsantragsformular::ART)
                    ->recht(Recht::MitgliedAendern, sonst: 'Mitgliedschaft mit Status „beantragt“ anlegen; angenommen wird danach wie immer')
                    ->modalWidth(Dialogbreite::SCHMAL)->modalSubmitActionLabel('Aufnahmeantrag anlegen')
                    ->modalDescription('Die Person wird als Partner angelegt oder mit einem vorhandenen Partner verknüpft; die Mitgliedschaft steht danach auf „beantragt“. Prüfe vorher, ob es die Person schon gibt (Dublette). Danach öffnet Fundus die Person; unter „Beitrag & Bank“ vereinbarst du dort den Beitrag, der Wunsch aus dem Antrag ist vorbelegt.')
                    ->schema(fn (array $record): array => self::mitgliedFormular($record))
                    ->vorbelegen(fn (array $record): array => self::mitgliedVorgaben($record))
                    ->action(function (array $data, array $record): void {
                        $mitgliedschaft = null;
                        if ($this->regelnBeachten(function () use ($data, $record, &$mitgliedschaft): void {
                            $mitgliedschaft = app(Formulareingaenge::class)->alsMitgliedUebernehmen(
                                (int) $record['id'],
                                $data['person'] === 'vorhanden' ? (int) $data['partner_id'] : null,
                                (bool) ($data['mandat'] ?? false),
                            );
                        })) {
                            $angaben = (array) json_decode((string) $record['angaben'], true);
                            $wartet = ($angaben['mandat'] ?? null) === '1' && ! ($data['mandat'] ?? false);
                            Notification::make()->success()->title('Aufnahmeantrag angelegt')
                                ->body($wartet ? 'Das SEPA-Mandat aus dem Antrag wartet bei der Kasse unter Beiträge & Lastschrift › Kontoänderungen.' : null)->send();
                            $this->redirect(PartnerAnsicht::getUrl(['partner' => DB::table('mitgliedschaft')->where('id', $mitgliedschaft)->value('partner_id')]));
                        }
                    }),
                Action::make('person')->label('Übernehmen')->icon('heroicon-o-user-plus')->iconButton()->color('success')
                    ->visible(fn (array $record): bool => $record['status'] === 'bestaetigt' && in_array($record['art'], [Anfrageformulare::SPENDE, Anfrageformulare::VERANSTALTUNG], true))
                    ->disabled(fn (array $record): bool => ! in_array($record['art'], self::sichtbareArten(), true))
                    ->modalSubmitActionLabel('Übernehmen')
                    ->modalDescription(fn (array $record): string => $record['art'] === Anfrageformulare::SPENDE
                        ? 'Legt die Person an oder verknüpft sie, damit die Spende beim Zahlungseingang zugeordnet werden kann. Gebucht wird hier nichts.'
                        : 'Meldet die Person an, bei vollen Plätzen auf die Warteliste. Sie bekommt das Ergebnis per E-Mail mit einem Link zum Abmelden.')
                    ->schema(fn (array $record): array => self::mitgliedFormular($record))
                    ->vorbelegen(fn (array $record): array => self::mitgliedVorgaben($record))
                    ->action(function (array $data, array $record): void {
                        $partner = $data['person'] === 'vorhanden' ? (int) $data['partner_id'] : null;
                        $this->speichern(fn () => $record['art'] === Anfrageformulare::SPENDE
                            ? app(Formulareingaenge::class)->alsSpendeUebernehmen((int) $record['id'], $partner)
                            : app(Formulareingaenge::class)->alsAnmeldungUebernehmen((int) $record['id'], $partner), 'Übernommen');
                    }),
                // Antwort über Fundus statt mailto (1.12.2026): an die Adresse des
                // Formulars, mit Vorschau, erst nach der Freigabe im Ausgang; Betreff und Text wie in jedem Schreib-Dialog
                Action::make('antworten')->label('Antworten')->icon('heroicon-o-envelope')->iconButton()
                    ->visible(fn (array $record): bool => $record['status'] !== 'abgelehnt' && $record['art'] === Anfrageformulare::KONTAKT)
                    ->recht(Recht::DokumenteBearbeiten)
                    ->modalHeading(fn (array $record): string => 'Antwort an '.$record['email'])->modalWidth(Dialogbreite::NORMAL)
                    ->modalSubmitActionLabel('Antwort erstellen')
                    ->vorbelegen(fn (array $record): array => app(Kontaktantworten::class)->entwurf((int) $record['id'])
                        + ['erledigt' => $record['status'] === 'bestaetigt'])
                    ->schema(fn (array $record): array => [
                        ...self::betreffUndText(11),
                        Grid::make(2)->schema([
                            Checkbox::make('sofort')->label('Sofort versenden')
                                ->disabled(fn (): bool => ! app(Ausgang::class)->sofortMoeglich())
                                ->erlaeuterung(app(Ausgang::class)->sofortMoeglich()
                                    ? 'Ohne Haken liegt die Antwort im Ausgang (Post & Dokumente › Postausgang) und geht erst nach der Freigabe hinaus.'
                                    : 'Eine zweite Person gibt Nachrichten im Ausgang frei (Vereinsparameter „Ausgang: Freigabe durch eine zweite Person“).'),
                            Checkbox::make('erledigt')->label('Anfrage damit erledigt')->visible($record['status'] === 'bestaetigt')
                                ->erlaeuterung('Die Anfrage verschwindet aus den offenen Eingängen. Das Dokument bleibt im Archiv.'),
                        ]),
                    ])
                    ->extraModalFooterActions(fn (Action $action): array => [self::vorschauKnopf($action)])
                    ->registerModalActions([$this->mailAnsichtAction()])
                    ->action(function (array $data, array $arguments, array $record, Action $action): void {
                        $antworten = app(Kontaktantworten::class);
                        [$id, $betreff, $text] = [(int) $record['id'], (string) $data['betreff'], (string) $data['text']];
                        $this->vorschauZeigen($arguments, $action, fn (): array => $antworten->vorschau($id, $betreff, $text));
                        $sofort = (bool) ($data['sofort'] ?? false);
                        $this->speichern(function () use ($antworten, $id, $betreff, $text, $sofort, $data, $record): void {
                            DB::transaction(function () use ($antworten, $id, $betreff, $text, $sofort, $data, $record): void {
                                $antworten->anlegen($id, $betreff, $text, (int) Auth::id(), $sofort);
                                if (($data['erledigt'] ?? false) && $record['status'] === 'bestaetigt') {
                                    app(Formulareingaenge::class)->kontaktErledigen($id);
                                }
                            });
                        }, $sofort ? 'Antwort wird gesendet' : 'Antwort liegt im Ausgang und wartet auf die Freigabe');
                    }),
                Action::make('erledigt')->label('Erledigt')->modalSubmitActionLabel('Als erledigt vermerken')->icon('heroicon-o-check')->iconButton()->color('success')
                    ->visible(fn (array $record): bool => $record['status'] === 'bestaetigt' && $record['art'] === Anfrageformulare::KONTAKT)
                    ->recht(Recht::DokumenteBearbeiten)->requiresConfirmation()->modalDescription('Die Anfrage ist beantwortet oder weitergegeben. Das Dokument bleibt im Archiv.')
                    ->action(function (array $record): void {
                        $this->speichern(fn () => app(Formulareingaenge::class)->kontaktErledigen((int) $record['id']), 'Erledigt');
                    }),
                Action::make('ablehnen')->label('Ablehnen')->icon('heroicon-o-x-mark')->iconButton()->color('danger')
                    ->visible(fn (array $record): bool => $record['status'] === 'bestaetigt')
                    ->disabled(fn (array $record): bool => ! in_array($record['art'], self::sichtbareArten(), true))
                    ->tooltip('Spam, Irrtum oder nicht zuständig')
                    ->schema([
                        Begruendungsfeld::grund('Der Grund steht im Änderungsprotokoll. Das Dokument bleibt erhalten; die Kopie der Angaben in dieser Liste wird gelöscht.'),
                    ])
                    ->modalSubmitActionLabel('Ablehnen')
                    ->action(function (array $data, array $record): void {
                        $this->speichern(fn () => app(Formulareingaenge::class)->ablehnen((int) $record['id'], (string) $data['grund']), 'Abgelehnt');
                    }),
            ])
            // Mehrere auf einmal erledigen oder als Spam ablehnen (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleErledigt', 'Erledigt', ['Anfrage', 'Anfragen'], 'erledigt', fn (array $z) => match (true) {
                    $z['status'] !== 'bestaetigt' => Sammelaktion::ueberspringen('nicht mehr offen'),
                    $z['art'] !== Anfrageformulare::KONTAKT => Sammelaktion::ueberspringen('keine Kontaktanfrage; bitte einzeln bearbeiten'),
                    default => app(Formulareingaenge::class)->kontaktErledigen((int) $z['id']),
                }, fn (array $z): string => 'Nr. '.$z['id'])->modalSubmitActionLabel('Als erledigt vermerken')->icon('heroicon-o-check')->color('success')->recht(Recht::DokumenteBearbeiten)
                    ->requiresConfirmation()->modalDescription('Nur Kontaktanfragen: Sie sind beantwortet oder weitergegeben. Die Dokumente bleiben im Archiv.'),
                Sammelaktion::jeZeile('alleAblehnen', 'Ablehnen …', ['Eingang', 'Eingänge'], 'abgelehnt', fn (array $z, array $data) => match (true) {
                    $z['status'] !== 'bestaetigt' => Sammelaktion::ueberspringen('nicht mehr offen'),
                    ! in_array($z['art'], self::sichtbareArten(), true) => Sammelaktion::ueberspringen('diese Art darfst du nicht bearbeiten'),
                    default => app(Formulareingaenge::class)->ablehnen((int) $z['id'], (string) $data['grund']),
                }, fn (array $z): string => 'Nr. '.$z['id'])->icon('heroicon-o-x-mark')->color('danger')->recht(Recht::DokumenteBearbeiten)
                    ->modalDescription('Spam, Irrtum oder nicht zuständig, für alle markierten Eingänge mit demselben Grund.')
                    ->schema([Begruendungsfeld::grund('Der Grund steht im Änderungsprotokoll. Die Dokumente bleiben erhalten; die Kopie der Angaben in dieser Liste wird gelöscht.')])
                    ->modalSubmitActionLabel('Ablehnen'),
            ])
            ->emptyStateHeading('Keine Eingänge')
            ->emptyStateDescription('Hier erscheinen Formulare, die Besucher abgeschickt und per Link bestätigt haben.'));
    }

    /** „Antwort versendet“, „Antwort im Ausgang“ … zu den Antworten auf eine Kontaktanfrage, oder null */
    private static function antwortstand(int $eingangId): ?string
    {
        $stand = ['offen' => 'im Ausgang', 'freigegeben' => 'freigegeben', 'verworfen' => 'verworfen', 'versendet' => 'versendet'];
        $teile = array_map(fn (\stdClass $a): string => 'Antwort '.($stand[$a->stand] ?? $a->stand).' am '.Anzeige::datum(substr((string) $a->erstellt_am, 0, 10)),
            app(Kontaktantworten::class)->zumEingang($eingangId));

        return $teile === [] ? null : implode(' · ', $teile);
    }

    /**
     * @param  array<string, mixed>  $record
     * @return list<Component|Field>
     */
    private static function uebernahmeFormular(array $record): array
    {
        return [
            Radio::make('antragsteller_art')->label('Antragsteller')->inline()->live()->required()
                ->options(['neu' => 'neu anlegen', 'vorhanden' => 'schon in Fundus']),
            Auswahlfeld::partner('partner_id', 'Antragsteller suchen')
                ->required(fn (Get $get): bool => $get('antragsteller_art') === 'vorhanden')
                ->visible(fn (Get $get): bool => $get('antragsteller_art') === 'vorhanden'),
            Select::make('empfaengerart')->label('Empfängerart')->required()->options(Antraege::EMPFAENGERART)
                ->erlaeuterung('Wohin Geld fließen darf, regelt das Gemeinnützigkeitsrecht. Die Vorprüfung kann das korrigieren.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return list<Component|Field>
     */
    private static function mitgliedFormular(array $record): array
    {
        $angaben = (array) json_decode((string) $record['angaben'], true);
        $vorhanden = fn (Get $get): bool => $get('person') === 'vorhanden';

        return [
            Html::make(fn (): HtmlString => self::aehnliche($angaben)),
            Radio::make('person')->label('Person')->inline()->live()->required()->options(['neu' => 'neu anlegen', 'vorhanden' => 'schon in Fundus']),
            Auswahlfeld::partner('partner_id', 'Person suchen')->required($vorhanden)->visible($vorhanden),
            ...(($angaben['mandat'] ?? null) === '1' ? [
                Toggle::make('mandat')->label('Bankverbindung und SEPA-Mandat anlegen (Erteilungsweg „online“)')
                    ->disabled(Rechtehinweis::fehlt(Recht::BankverbindungMitgliedAendern))
                    ->erlaeuterung('Der Antrag enthält ein Lastschriftmandat. Das Mandat-Dokument mit Wortlaut und Bankdaten hängt am Mandat. Dafür braucht es das Recht „Bankverbindung eines Mitglieds ändern“. Ohne Haken bekommt die Kasse eine Aufgabe und legt das Mandat unter Beiträge & Lastschrift › Kontoänderungen an.'),
            ] : []),
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private static function mitgliedVorgaben(array $record): array
    {
        $angaben = (array) json_decode((string) $record['angaben'], true);
        $partner = self::partnerZurAdresse((string) $record['email']);

        return [
            'person' => $partner->count() === 1 ? 'vorhanden' : 'neu',
            'partner_id' => $partner->count() === 1 ? $partner->first() : null,
            'mandat' => ($angaben['mandat'] ?? null) === '1' && Gate::allows(Recht::BankverbindungMitgliedAendern->value),
        ];
    }

    /**
     * Dublettenprüfung zur Übernahme (6.4)
     *
     * @param  array<string, mixed>  $a
     */
    private static function aehnliche(array $a): HtmlString
    {
        $text = fn (string $feld): ?string => filled($a[$feld] ?? null) ? (string) $a[$feld] : null;
        $treffer = $text('nachname') === null ? [] : app(Dublettensuche::class)->aehnliche((string) $text('vorname'), (string) $text('nachname'), $text('email'), $text('plz'),
            $text('strasse'), $text('hausnummer'), $text('geburtsdatum'), now()->toDateString());
        if ($treffer === []) {
            return new HtmlString('<p class="text-sm">Keine ähnliche Person gefunden.</p>');
        }

        return new HtmlString('<div class="fu-dublette" role="status"><div class="fu-dublette-titel">Vielleicht gibt es die Person schon:</div><ul>'.implode('', array_map(
            fn (array $t): string => '<li>'.e($t['anzeige']).': '.e($t['gruende']).'</li>', $treffer)).'</ul></div>');
    }

    /** @return Collection<int, mixed> */
    private static function partnerZurAdresse(string $email): Collection
    {
        return collect(DB::select('select distinct partner_id from partner_zur_email(?, ?::date)', [$email, now()->toDateString()]))->pluck('partner_id');
    }

    /**
     * Vorbelegung: Gibt es zur E-Mail-Adresse genau einen Partner, schlägt Fundus ihn vor (der Mensch prüft).
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private static function uebernahmeVorgaben(array $record): array
    {
        $angaben = (array) json_decode((string) $record['angaben'], true);
        $partner = self::partnerZurAdresse((string) $record['email']);

        return [
            'antragsteller_art' => $partner->count() === 1 ? 'vorhanden' : 'neu',
            'partner_id' => $partner->count() === 1 ? $partner->first() : null,
            'empfaengerart' => ($angaben['antragsteller_art'] ?? '') === 'organisation' ? 'koerperschaft' : 'einzelperson_gruppe',
        ];
    }

    /**
     * Übernahme eines bewilligten Antrags aus der Schnittstelle: oben, was beschlossen ist und wohin das Geld geht,
     * mit den Hinweisen; darunter Antragsteller, Empfängerart, Zahlungsempfänger und die Bankverbindung.
     *
     * @param  array<string, mixed>  $record
     * @return list<Component|Field>
     */
    private static function beschlussFormular(array $record): array
    {
        $uebernahme = app(Beschlussuebernahme::class);
        $a = $uebernahme->angaben((int) $record['id']);
        $regel = $uebernahme->regelVerletzt($a);
        $ueberweisung = ($a['auszahlung_weg'] ?? '') === 'ueberweisung';
        $vorhanden = fn (Get $get): bool => $get('antragsteller_art') === 'vorhanden';
        $anderer = fn (Get $get): bool => $get('empfaenger') === 'anderer';

        return [
            Html::make(fn (): HtmlString => self::beschlussZusammenfassung($a, $uebernahme->hinweise($a)))->columnSpanFull(),
            Grid::make(2)->schema([
                Radio::make('antragsteller_art')->label('Antragsteller (Schule, Fachschaft)')->inline()->live()->required()
                    ->options(['neu' => 'neu anlegen', 'vorhanden' => 'schon in Fundus']),
                Select::make('empfaengerart')->label('Empfängerart')->required()->options(Antraege::EMPFAENGERART)
                    ->erlaeuterung('Wohin Geld fließen darf, regelt das Gemeinnützigkeitsrecht.'),
                Auswahlfeld::partner('partner_id', 'Antragsteller suchen')->required($vorhanden)->visible($vorhanden),
            ]),
            ...($ueberweisung ? [
                Grid::make(2)->schema([
                    Radio::make('empfaenger')->label('Das Geld bekommt')->inline()->live()->required()
                        ->options(['antragsteller' => 'der Antragsteller', 'anderer' => 'ein anderer Partner']),
                    Auswahlfeld::partner('zahlungsempfaenger_id', 'Zahlungsempfänger suchen (z. B. Schulträger)')->required($anderer)->visible($anderer),
                ]),
                Toggle::make('bankverbindung')->label('Konto '.Iban::gekuerzt($a['iban'] ?? '').' ('.($a['kontoinhaber'] ?? '').') als Bankverbindung des Empfängers anlegen')
                    ->disabled(Rechtehinweis::fehlt(Recht::BankverbindungMitgliedAendern))
                    ->erlaeuterung('Bitte vorher prüfen, ob das Konto wirklich dem Empfänger gehört: Eine untergeschobene IBAN ist der übliche Betrugsweg. Gibt es das Konto beim Empfänger schon, legt Fundus nichts doppelt an. Dafür braucht es das Recht „Bankverbindung eines Mitglieds ändern“; ohne legt die Kasse es bei der Auszahlung an.'),
            ] : []),
            ...($regel === null ? [] : [
                Checkbox::make('regel')->label('Der Beschluss gilt trotzdem (z. B. weil die Satzung es erlaubt)')->accepted()
                    ->erlaeuterung('Der Hinweis und diese Bestätigung stehen im Beschluss.'),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private static function beschlussVorgaben(array $record): array
    {
        $a = app(Beschlussuebernahme::class)->angaben((int) $record['id']);
        // Gibt es die Organisation unter genau diesem Namen schon, schlägt Fundus sie vor (der Mensch prüft)
        $partner = DB::table('organisationsname')->whereRaw('lower(name) = lower(?)', [$a['organisation']])
            ->whereRaw('gueltig @> current_date')->distinct()->pluck('partner_id');

        return [
            'antragsteller_art' => $partner->count() === 1 ? 'vorhanden' : 'neu',
            'partner_id' => $partner->count() === 1 ? $partner->first() : null,
            'empfaengerart' => $a['empfaengerart'],
            'empfaenger' => 'antragsteller',
            'bankverbindung' => false,
        ];
    }

    /**
     * @param  array<string, string>  $a
     * @param  list<string>  $hinweise
     */
    private static function beschlussZusammenfassung(array $a, array $hinweise): HtmlString
    {
        $zeilen = [
            'Vorhaben' => $a['titel'].' ('.$a['organisation'].')',
            'Ansprechperson' => $a['vorname'].' '.$a['nachname'].', '.(Foerderantragsformat::ROLLE[$a['rolle']] ?? $a['rolle']).', '.$a['email'],
            'Beschluss' => ($a['beschluss_ergebnis'] === 'teilbewilligt' ? 'teilbewilligt: ' : 'bewilligt: ').Anzeige::euro($a['beschluss_betrag'])
                .' (beantragt '.Anzeige::euro($a['betrag']).'), '.(Foerderantragsformat::VERFAHREN[$a['beschluss_verfahren']] ?? '').' am '.Anzeige::datum($a['beschluss_am']),
            'Stimmen' => "{$a['stimmen_ja']} Ja, {$a['stimmen_nein']} Nein, {$a['stimmen_enthaltung']} Enthaltung von {$a['stimmberechtigt']}",
            'Auszahlung' => ($a['auszahlung_weg'] === 'ueberweisung'
                ? 'Überweisung an '.($a['kontoinhaber'] ?? '?').', '.Iban::gekuerzt($a['iban'] ?? '').(isset($a['verwendungszweck']) ? ', Zweck: '.$a['verwendungszweck'] : '')
                : Foerderantragsformat::AUSZAHLUNG['sachfoerderung']),
        ];
        if (isset($a['auflagen'])) {
            $zeilen['Auflagen'] = $a['auflagen'];
        }
        $html = '<dl class="grid grid-cols-[10rem_1fr] gap-x-3 gap-y-1 text-sm">';
        foreach ($zeilen as $name => $wert) {
            $html .= '<dt class="font-medium">'.e($name).'</dt><dd class="whitespace-pre-line">'.e($wert).'</dd>';
        }
        $html .= '</dl>';
        if ($hinweise !== []) {
            $html .= '<div class="fu-dublette mt-3" role="status"><div class="fu-dublette-titel">Bitte prüfen:</div><ul>'
                .implode('', array_map(fn (string $h): string => '<li>'.e($h).'</li>', $hinweise)).'</ul></div>';
        }

        return new HtmlString($html);
    }

    /** @param  array<string, mixed>  $angaben */
    private static function angabenAnzeige(array $angaben): HtmlString
    {
        $namen = ['antragsteller_art' => 'Antragsteller', 'organisation' => 'Organisation', 'vorname' => 'Vorname', 'nachname' => 'Nachname',
            'strasse' => 'Straße', 'hausnummer' => 'Hausnummer', 'plz' => 'PLZ', 'ort' => 'Ort', 'email' => 'E-Mail', 'telefon' => 'Telefon',
            'antragsart_id' => 'Antragsart', 'titel' => 'Titel', 'beschreibung' => 'Beschreibung', 'zielgruppe' => 'Zielgruppe',
            'zeitraum_ab' => 'Vorhaben von', 'zeitraum_bis' => 'Vorhaben bis', 'betrag' => 'Betrag (€)', 'finanzierungsplan' => 'Finanzierungsplan',
            'geburtsdatum' => 'Geburtsdatum', 'mitgliedsart_id' => 'Mitgliedsart', 'jahresbeitrag' => 'Gewünschter Jahresbeitrag (€)', 'mandat' => 'SEPA-Mandat erteilt',
            'erklaerung' => 'Bestätigte Erklärung', 'spendenzweck' => 'Wofür', 'bescheinigung' => 'Zuwendungsbestätigung gewünscht', 'personen' => 'Personen', 'veranstaltung_id' => 'Veranstaltung',
            // Schnittstelle für bewilligte Förderanträge (13.3)
            'externe_id' => 'Nummer der Plattform', 'rolle' => 'Rolle', 'empfaengerart' => 'Empfängerart', 'eingegangen_am' => 'Eingegangen am', 'kosten_gesamt' => 'Gesamtkosten (€)',
            'beschluss_ergebnis' => 'Beschluss', 'beschluss_betrag' => 'Bewilligt (€)', 'beschluss_am' => 'Beschlossen am', 'beschluss_verfahren' => 'Verfahren',
            'stimmen_ja' => 'Ja', 'stimmen_nein' => 'Nein', 'stimmen_enthaltung' => 'Enthaltung', 'stimmberechtigt' => 'Stimmberechtigt',
            'auflagen' => 'Auflagen', 'frist_verwendungsnachweis' => 'Verwendungsnachweis bis', 'auszahlung_weg' => 'Auszahlung', 'kontoinhaber' => 'Kontoinhaber',
            'iban' => 'IBAN', 'bic' => 'BIC', 'verwendungszweck' => 'Verwendungszweck', 'link' => 'Link zur Plattform'];
        $html = '<dl class="grid grid-cols-[10rem_1fr] gap-x-3 gap-y-1 text-sm">';
        foreach ($namen as $feld => $name) {
            if (isset($angaben[$feld])) {
                $wert = (string) $angaben[$feld];
                if ($feld === 'iban') {
                    // Gekürzt wie in jeder Liste; die volle IBAN braucht nur die Übernahme
                    $wert = Iban::gekuerzt(Iban::entschluesseln($wert));
                }
                if ($feld === 'auszahlung_weg') {
                    $wert = Foerderantragsformat::AUSZAHLUNG[$wert] ?? $wert;
                }
                if ($feld === 'bescheinigung') {
                    $wert = 'ja';
                }
                if ($feld === 'veranstaltung_id') {
                    $wert = (string) (DB::table('veranstaltung')->where('id', (int) $wert)->value('bezeichnung') ?? $wert);
                }
                if ($feld === 'mandat') {
                    $wert = 'ja (Bankdaten im Mandat-Dokument)';
                }
                if ($feld === 'mitgliedsart_id') {
                    $wert = (string) (app(Mitgliedsarten::class)->auswahl(now()->toDateString())[(int) $wert] ?? $wert);
                }
                if ($feld === 'antragsart_id') {
                    $wert = (string) (DB::table('antragsart_zustand')->where('antragsart_id', (int) $wert)->whereRaw('gueltig @> current_date')->value('bezeichnung') ?? $wert);
                }
                $html .= '<dt class="font-medium">'.e($name).'</dt><dd class="whitespace-pre-line">'.e($wert).'</dd>';
            }
        }

        return new HtmlString($html.'</dl>');
    }

    /** Die Anlagen eines Eingangs als Links; der Download prüft die Sichtbarkeit der Dokumentklasse („Förderantrag“). */
    private static function anlagenAnzeige(int $eingangId): HtmlString
    {
        $html = '<ul class="space-y-1 text-sm">';
        foreach (DB::select(
            'select d.id, d.titel, (select max(v.id) from dokument_version v where v.dokument_id = d.id) as version_id
               from formulareingang_anlage a join dokument d on d.id = a.dokument_id where a.eingang_id = ? order by a.id', [$eingangId],
        ) as $anlage) {
            // Öffnet über diesem Dialog im Fundus-Betrachter (4.12.2026, B1)
            $html .= '<li><a class="underline" href="'.e(route('filament.verwaltung.dokument.herunterladen', ['version' => $anlage->version_id])).'" '
                .Dokumentvorschau::klick((int) $anlage->id).'>'.e($anlage->titel).'</a></li>';
        }

        return new HtmlString($html.'</ul>');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<\stdClass>
     */
    private function eingaenge(?string $search, array $filters): array
    {
        $erledigt = ($filters['ansicht']['value'] ?? 'offen') === 'erledigt';
        $arten = self::sichtbareArten();
        if ($arten === []) {
            return [];
        }
        $bedingungen = [$erledigt ? "e.status in ('uebernommen', 'abgelehnt')" : "e.status = 'bestaetigt'",
            'e.art in ('.implode(', ', array_fill(0, count($arten), '?')).')'];
        $werte = $arten;
        // Suchsprache (V14); früher überschrieb die Suche hier die Bindungen der Formulararten
        if (($muster = Suchmuster::aus($search)) !== null) {
            [$sql, $b] = $muster->sql(['e.email', 'd.titel', 'e.externe_id', "concat_ws(' ', e.angaben->>'vorname', e.angaben->>'nachname')"]);
            $bedingungen[] = $sql;
            array_push($werte, ...$b);
        }

        return array_values(DB::select(
            "select e.id, e.art, e.email, e.status, e.externe_id, s.bezeichnung as quelle, e.bestaetigt_am::text as bestaetigt_am, e.erledigt_am, e.erledigt_von, e.abgelehnt_grund, e.angaben::text as angaben, e.antrag_id,
                    d.titel as dokument_titel, coalesce(e.angaben->>'titel', nullif(concat_ws(' ', e.angaben->>'vorname', e.angaben->>'nachname'), '')) as titel,
                    (select max(v.id) from dokument_version v where v.dokument_id = e.dokument_id) as version_id,
                    (select count(*) from formulareingang_anlage a where a.eingang_id = e.id) as anlagen_anzahl
               from formulareingang e left join dokument d on d.id = e.dokument_id left join schnittstelle s on s.id = e.schnittstelle_id
              where ".implode(' and ', $bedingungen).'
              order by e.bestaetigt_am desc, e.id desc',
            $werte,
        ));
    }
}
