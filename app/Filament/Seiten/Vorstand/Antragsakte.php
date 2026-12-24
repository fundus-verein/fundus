<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Antraege\Antraege;
use App\Antraege\Antragsstatus;
use App\Antraege\Antragstellerzugang;
use App\Antraege\Auszahlungen;
use App\Antraege\Foerderrichtlinie;
use App\Antraege\Foerderstufen;
use App\Antraege\Rueckfragezugang;
use App\Antraege\Verwendungsnachweise;
use App\Filament\Ablauf\Antragsablauf;
use App\Filament\Auswahlfeld;
use App\Filament\Bankfelder;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Betragsfeld;
use App\Filament\Concerns\MeldetRegelverstoesse;
use App\Filament\Concerns\ZeigtDokument;
use App\Filament\Dialogbreite;
use App\Filament\Rechtehinweis;
use App\Filament\Seiten\Kassenbuch\Kassenbuchformular;
use App\Filament\Seiten\Kassenbuch\Projektliste;
use App\Filament\Wiedervorlagedialog;
use App\Lastschrift\Bankverbindungen;
use App\Models\Partner;
use App\Projekte\Projekte;
use App\Support\Anzeige;
use App\Vorstand\Abstimmungen;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Wiedervorlagen\Bezug;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Antragsakte (Fachkonzept 13.4 bis 13.7): Kopf, Hinweise zur Nähe zum Verein, aktuelle Version und
 * frühere Versionen, Rückfragen mit Antworten, Statusverlauf, Entscheidungen, Auszahlung und
 * Verwendungsnachweis und, deutlich abgesetzt, die internen Notizen. Alles, was hier geschrieben wird, ist unveränderlich (Ereignisse); korrigiert
 * wird durch einen neuen Eintrag.
 *
 * Nicht im Menü; man kommt aus der Antragsliste hierher (?antrag=ID).
 */
final class Antragsakte extends Page
{
    use MeldetRegelverstoesse;
    use ZeigtDokument;

    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $slug = 'antraege/akte';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.seiten.antragsakte';

    #[Locked]
    #[Url]
    public ?int $antrag = null;

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::AntraegeSehen->value);
    }

    public function mount(): void
    {
        abort_if($this->antrag === null || ! DB::table('antrag')->where('id', $this->antrag)->exists(), 404);
    }

    public function getTitle(): string
    {
        $a = $this->dienst()->antrag($this->antragId());

        return "{$a->nummer} {$this->dienst()->aktuelleVersion($this->antragId())->titel}";
    }

    public function getSubheading(): string
    {
        $a = $this->dienst()->antrag($this->antragId());

        return $a->antragsart.' · eingegangen am '.self::datum($a->eingang_am).' · '.$this->dienst()->status($this->antragId())->bezeichnung();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $id = $this->antragId();
        $antrag = $this->dienst()->antrag($id);
        $heute = now()->toDateString();
        $name = fn (?int $partnerId): ?string => $partnerId === null ? null : Partner::zumStichtag($heute)->find($partnerId)?->anzeigename;
        $benutzer = DB::table('users')->pluck('name', 'id')->all();

        return [
            'antrag' => $antrag,
            'antragsteller' => $name((int) $antrag->antragsteller_id),
            'betreuer' => $name($antrag->betreuer_id === null ? null : (int) $antrag->betreuer_id),
            'empfaengerart' => Antraege::EMPFAENGERART[$antrag->empfaengerart] ?? '–',
            'status' => $this->dienst()->status($id),
            'ablauf' => Antragsablauf::fuer($id),
            'hinweise' => $this->dienst()->hinweise($id),
            'versionen' => DB::select(
                'select v.*, lower(v.zeitraum)::text as zeitraum_ab, (upper(v.zeitraum) - 1)::text as zeitraum_bis
                   from antrag_version v where v.antrag_id = ? order by v.version desc', [$id]),
            // Zuletzt verschickter Zugang des Antragstellers (13.3)
            'zugang' => DB::table('antrag_zugang')->where('antrag_id', $id)->orderByDesc('id')->first(['versendet_am', 'versendet_von', 'gueltig_bis']),
            'rueckfragen' => DB::select(
                'select r.*, r.gestellt_am::text as gestellt_am, r.frist::text as frist, w.id as antwort_id, w.antwort, w.eingegangen_am::text as eingegangen_am,
                        w.ueber_portal,
                        (r.zugang_versendet_am is not null) as zugestellt
                   from rueckfrage r left join rueckfrage_antwort w on w.rueckfrage_id = r.id
                  where r.antrag_id = ? order by r.id', [$id]),
            // Anlagen der Antworten je Antwort (Antwort-ID => Dokumente), mit der Version für den Download
            'antwortAnlagen' => collect(DB::select(
                'select x.antwort_id, d.id, d.titel, (select max(v.id) from dokument_version v where v.dokument_id = d.id) as version_id
                   from rueckfrage_antwort_anlage x join dokument d on d.id = x.dokument_id
                   join rueckfrage_antwort w on w.id = x.antwort_id join rueckfrage r on r.id = w.rueckfrage_id
                  where r.antrag_id = ? order by x.id', [$id]))->groupBy('antwort_id')->all(),
            'verlauf' => DB::select('select * from antrag_status where antrag_id = ? order by id desc', [$id]),
            'entscheidungen' => DB::select(
                'select e.*, b.nummer as beschluss, b.gefasst_am::text as gefasst_am, v.version, fz.bezeichnung as foerderstufe
                   from antrag_entscheidung e join beschluss b on b.id = e.beschluss_id
                   join antrag_version v on v.id = e.antrag_version_id
                   join antrag a on a.id = e.antrag_id
                   left join foerderstufe_zustand fz on fz.foerderstufe_id = e.foerderstufe_id and fz.gueltig @> a.eingang_am
                  where e.antrag_id = ? order by e.id', [$id]),
            // Angaben-Datei und Anlagen, die der Antragsteller hochgeladen hat (13.3); Download prüft die Sichtbarkeit der Dokumentklasse
            'anlagen' => DB::select(
                'select d.id, d.titel, b.rolle, (select max(v.id) from dokument_version v where v.dokument_id = d.id) as version_id
                   from dokument_bezug b join dokument d on d.id = b.dokument_id where b.antrag_id = ? order by b.id', [$id]),
            'notizen' => DB::select('select * from antrag_notiz where antrag_id = ? order by id desc', [$id]),
            'abstimmungen' => collect(DB::table('abstimmung')->where('antrag_id', $id)->orderBy('id')->pluck('id'))
                ->map(fn (mixed $a): array => ['abstimmung' => app(Abstimmungen::class)->abstimmung((int) $a),
                    'stand' => app(Abstimmungen::class)->stand((int) $a)])->all(),
            'abstimmungenUrl' => Abstimmungsliste::getUrl(),
            'auszahlungen' => app(Auszahlungen::class)->liste($id),
            'foerdermittel' => ['bewilligt' => app(Auszahlungen::class)->bewilligt($id), 'ausgezahlt' => app(Auszahlungen::class)->ausgezahlt($id),
                'offen' => app(Auszahlungen::class)->offen($id)],
            'nachweise' => app(Verwendungsnachweise::class)->eingaenge($id),
            'pruefung' => app(Verwendungsnachweise::class)->pruefung($id),
            'nachZusage' => in_array($this->dienst()->status($id), [Antragsstatus::ZusageVersandt, Antragsstatus::Ausgezahlt,
                Antragsstatus::NachweisOffen, Antragsstatus::NachweisGeprueft, Antragsstatus::Abgeschlossen], true),
            'userId' => (int) auth()->id(),
            'benutzer' => $benutzer,
            'heute' => $heute,
        ];
    }

    protected function getHeaderActions(): array
    {
        $status = fn (): Antragsstatus => $this->dienst()->status($this->antragId());

        return [
            $this->statusAction(),
            $this->rueckfrageAction()->visible(fn (): bool => in_array($status(), [Antragsstatus::InVorpruefung, Antragsstatus::InBeratung,
                Antragsstatus::Unvollstaendig, Antragsstatus::RueckfrageOffen], true)),
            // Eine Kleinförderung entscheidet die berechtigte Person sofort, ohne Beratung (13.9)
            $this->entscheidenAction()->visible(fn (): bool => in_array($status(), [Antragsstatus::InBeratung, Antragsstatus::InAbstimmung], true)
                || (Gate::allows(Recht::KleinfoerderungEntscheiden->value) && in_array($status(), [Antragsstatus::Eingereicht, Antragsstatus::InVorpruefung], true))),
            $this->abstimmungAction()->visible(fn (): bool => $status() === Antragsstatus::InBeratung
                || ($status() === Antragsstatus::InAbstimmung && ! app(Abstimmungen::class)->laeuftUeberAntrag($this->antragId()))),
            // Nach der Zusage (13.7): auszahlen, Verwendungsnachweis erfassen und prüfen
            $this->auszahlungAction()->visible(fn (): bool => in_array($status(), [Antragsstatus::ZusageVersandt, Antragsstatus::Ausgezahlt], true)
                && Foerderrichtlinie::cent(app(Auszahlungen::class)->offen($this->antragId())) > 0),
            $this->nachweisAction()->visible(fn (): bool => in_array($status(), [Antragsstatus::Ausgezahlt, Antragsstatus::NachweisOffen], true)),
            $this->pruefenAction()->visible(fn (): bool => in_array($status(), [Antragsstatus::Ausgezahlt, Antragsstatus::NachweisOffen], true)
                && app(Verwendungsnachweise::class)->eingaenge($this->antragId()) !== []),
            Wiedervorlagedialog::aktion(Bezug::Antrag, fn (): int => $this->antragId(), fn (callable $schritt, string $erfolg): bool => $this->speichern($schritt, $erfolg)),
            ActionGroup::make([
                $this->versionAction()->visible(fn (): bool => $status()->offen()),
                $this->zuordnenAction(),
                $this->notizAction(),
                // Link zu Stand und Unterlagen für den Antragsteller (13.3, 15.3)
                Action::make('zugang')->label('Zugang an Antragsteller schicken')->icon('heroicon-o-link')->recht(Recht::AntraegeBearbeiten)->requiresConfirmation()
                    ->modalDescription('Der Antragsteller bekommt per E-Mail einen persönlichen Link. Er sieht den Stand, reicht Unterlagen nach und liest die Förderrichtlinie. Interne Notizen und Beratungen sieht er nicht.')
                    ->action(function (): void {
                        $geschickt = null;
                        if ($this->regelnBeachten(function () use (&$geschickt): void {
                            $geschickt = app(Antragstellerzugang::class)->versenden($this->antragId());
                        })) {
                            $geschickt ? Notification::make()->success()->title('Link verschickt')->send() : Notification::make()->warning()->title('Der Antragsteller hat keine E-Mail-Adresse')->send();
                        }
                    }),
            ])->label('Weitere')->button()->color('gray')->icon('heroicon-o-ellipsis-horizontal'),
        ];
    }

    private function statusAction(): Action
    {
        return Action::make('status')->label('Status ändern')->icon('heroicon-o-arrow-right-circle')
            ->disabled(fn (): bool => ! Gate::allows(Recht::AntraegeBearbeiten->value) || $this->dienst()->naechsteStatus($this->antragId()) === [])
            ->tooltip(Rechtehinweis::hinweis(Recht::AntraegeBearbeiten))
            ->schema([
                Select::make('status')->label('Neuer Status')->required()->live()
                    ->options(fn (): array => collect($this->dienst()->naechsteStatus($this->antragId()))
                        ->mapWithKeys(fn (Antragsstatus $s): array => [$s->value => $s->bezeichnung()])->all()),
                TextInput::make('kommentar')->label('Kommentar')->maxLength(500)
                    ->required(fn (Get $get): bool => filled($get('status')) && Antragsstatus::from($get('status'))->begruendungPflicht())
                    ->placeholder('Pflicht bei „formal abgelehnt“ und „zurückgezogen“'),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => $this->dienst()->statusWechseln(
                $this->antragId(), Antragsstatus::from($data['status']), $data['kommentar'] ?? null,
            )));
    }

    private function rueckfrageAction(): Action
    {
        return Action::make('rueckfrage')->label('Rückfrage stellen')->icon('heroicon-o-question-mark-circle')->color('warning')
            ->recht(Recht::AntraegeBearbeiten)
            ->modalDescription('Die Rückfrage geht per E-Mail mit einem persönlichen Antwortlink an den Antragsteller (auch Nichtmitglieder). Hat er keine Adresse, fragst du per Brief oder Telefon und erfasst die Antwort selbst. Bis sie beantwortet ist, kann der Antrag nicht in die Abstimmung.')
            ->schema([
                Textarea::make('frage')->label('Frage')->required()->rows(3)->columnSpanFull(),
                DatePicker::make('gestellt_am')->label('Gestellt am')->required(),
                DatePicker::make('frist')->label('Antwort bis')->afterOrEqual('gestellt_am')
                    ->erlaeuterung('Leer = Vorgabe aus dem Vereinsparameter „Antwortfrist für Rückfragen“.'),
            ])
            ->vorbelegen(['gestellt_am' => now()->toDateString()])
            ->action(function (array $data): void {
                $rueckfrageId = null;
                if (! $this->regelnBeachten(function () use ($data, &$rueckfrageId): void {
                    $rueckfrageId = $this->dienst()->rueckfrageStellen($this->antragId(), (string) $data['frage'], $data['gestellt_am'], $data['frist'] ?? null);
                })) {
                    return;
                }
                // Der Link an den Antragsteller (15.3): Scheitert die Mail, bleibt die Rückfrage gestellt und die Verwaltung erfährt es
                try {
                    $verschickt = app(Rueckfragezugang::class)->versenden((int) $rueckfrageId);
                } catch (\Throwable $e) {
                    report($e);
                    $verschickt = null;
                }
                match ($verschickt) {
                    true => Notification::make()->success()->title('Rückfrage gestellt')->body('Der Antragsteller hat einen Link zum Antworten per E-Mail bekommen.')->send(),
                    false => Notification::make()->warning()->title('Rückfrage gestellt, aber nicht zugestellt')
                        ->body('Zum Antragsteller ist keine E-Mail-Adresse hinterlegt. Bitte per Brief oder Telefon fragen und die Antwort hier erfassen.')->persistent()->send(),
                    null => Notification::make()->warning()->title('Rückfrage gestellt, E-Mail fehlgeschlagen')
                        ->body('Die E-Mail mit dem Antwortlink ließ sich nicht verschicken. Bitte den Antragsteller anders erreichen und die Antwort hier erfassen.')->persistent()->send(),
                };
            });
    }

    /** Antwort auf eine bestimmte Rückfrage; die Ansicht ruft sie mit ['rueckfrage' => ID] auf. */
    public function antwortAction(): Action
    {
        return Action::make('antwort')->label('Antwort erfassen')->icon('heroicon-o-chat-bubble-left-ellipsis')->link()->size('sm')
            ->recht(Recht::AntraegeBearbeiten)
            ->modalHeading('Antwort des Antragstellers erfassen')
            ->schema([
                Textarea::make('antwort')->label('Antwort')->required()->rows(4)->columnSpanFull(),
                DatePicker::make('eingegangen_am')->label('Eingegangen am')->required(),
            ])
            ->vorbelegen(['eingegangen_am' => now()->toDateString()])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => $this->dienst()->antwortErfassen(
                (int) $arguments['rueckfrage'], (string) $data['antwort'], $data['eingegangen_am'],
            )));
    }

    private function versionAction(): Action
    {
        return Action::make('version')->label('Neue Version erfassen')->icon('heroicon-o-document-duplicate')
            ->recht(Recht::AntraegeBearbeiten)
            ->modalWidth(Dialogbreite::NORMAL)
            ->modalDescription('Der Antragsteller hat Inhalte geändert (z. B. einen neuen Betrag). Die bisherige Version bleibt sichtbar; eine Entscheidung bezieht sich immer auf die aktuelle Version.')
            ->schema([
                TextInput::make('titel')->label('Titel des Vorhabens')->required()->maxLength(200),
                Betragsfeld::make('betrag', 'Beantragter Betrag'),
                Textarea::make('beschreibung')->label('Beschreibung')->required()->rows(3)->columnSpanFull(),
                TextInput::make('zielgruppe')->label('Zielgruppe (optional)')->maxLength(200),
                DatePicker::make('eingereicht_am')->label('Eingegangen am')->required(),
                DatePicker::make('zeitraum_ab')->label('Vorhaben von'),
                DatePicker::make('zeitraum_bis')->label('Vorhaben bis einschließlich')->afterOrEqual('zeitraum_ab'),
                Textarea::make('finanzierungsplan')->label('Kosten- und Finanzierungsplan (optional)')->rows(2),
                TextInput::make('aenderungsgrund')->label('Was hat sich geändert?')->required()->maxLength(300),
            ])
            ->vorbelegen(function (): array {
                $v = $this->dienst()->aktuelleVersion($this->antragId());

                return ['titel' => $v->titel, 'betrag' => $v->betrag, 'beschreibung' => $v->beschreibung, 'zielgruppe' => $v->zielgruppe,
                    'zeitraum_ab' => $v->zeitraum_ab, 'zeitraum_bis' => $v->zeitraum_bis, 'finanzierungsplan' => $v->finanzierungsplan,
                    'eingereicht_am' => now()->toDateString()];
            })
            ->action(fn (array $data) => $this->speichern(fn () => $this->dienst()->neueVersion(
                $this->antragId(), $data['eingereicht_am'], (string) $data['aenderungsgrund'], (string) $data['titel'], (string) $data['beschreibung'],
                filled($data['betrag'] ?? null) ? (string) $data['betrag'] : null, $data['zielgruppe'] ?? null,
                $data['zeitraum_ab'] ?? null, $data['zeitraum_bis'] ?? null, $data['finanzierungsplan'] ?? null,
            )));
    }

    private function zuordnenAction(): Action
    {
        return Action::make('zuordnen')->label('Betreuer und Empfängerart')->modalSubmitActionLabel('Speichern')->icon('heroicon-o-user-circle')
            ->recht(Recht::AntraegeBearbeiten)
            ->schema([
                Select::make('betreuer_id')->label('Antragsbetreuer')->searchable()->options(fn (): array => Antragsliste::vorstandsmitglieder()),
                Select::make('empfaengerart')->label('Empfängerart')->required()->options(Antraege::EMPFAENGERART),
                TextInput::make('kommentar')->label('Kommentar (optional)')->maxLength(300),
            ])
            ->vorbelegen(function (): array {
                $a = $this->dienst()->antrag($this->antragId());

                return ['betreuer_id' => $a->betreuer_id, 'empfaengerart' => $a->empfaengerart];
            })
            ->action(fn (array $data) => $this->speichern(fn () => $this->dienst()->zuordnen(
                $this->antragId(), filled($data['betreuer_id'] ?? null) ? (int) $data['betreuer_id'] : null,
                $data['empfaengerart'], $data['kommentar'] ?? null,
            )));
    }

    private function notizAction(): Action
    {
        return Action::make('notiz')->label('Interne Notiz')->modalSubmitActionLabel('Notiz speichern')->icon('heroicon-o-lock-closed')
            ->recht(Recht::AntraegeBearbeiten)
            ->modalDescription('Nur für den Vorstand. Der Antragsteller sieht interne Notizen nie.')
            ->schema([Textarea::make('text')->label('Notiz')->required()->rows(4)->columnSpanFull()])
            ->action(fn (array $data) => $this->speichern(fn () => $this->dienst()->notiz($this->antragId(), (string) $data['text'])));
    }

    /** Abstimmung des Vorstands über diesen Antrag (13.6, 12.3); das Ergebnis trägt der Schluss als Entscheidung ein */
    private function abstimmungAction(): Action
    {
        return Action::make('abstimmung')->label('Abstimmung eröffnen')->icon('heroicon-o-hand-raised')->color('success')
            ->recht(Recht::GremienPflegen)
            ->modalDescription('Der Vorstand stimmt in Fundus ab, jede Person mit ihrem Konto. Ist der Antragsteller stimmberechtigt, trägt Fundus seinen Ausschluss ein (§ 34 BGB). Beim Schließen der Abstimmung entsteht die Entscheidung: angenommen = bewilligt (unter dem beantragten Betrag teilbewilligt), nicht beschlussfähig = vertagt, sonst abgelehnt.')
            ->schema([
                Radio::make('verfahren')->label('Verfahren')->options(Abstimmungen::VERFAHREN)->inline()->required(),
                Betragsfeld::make('betrag', 'Zu bewilligender Betrag')
                    ->placeholder(fn (): string => ($b = $this->dienst()->aktuelleVersion($this->antragId())->betrag) === null ? '' : 'beantragt: '.Anzeige::euro((string) $b)),
                DatePicker::make('eroeffnet_am')->label('Eröffnet am')->required(),
                DatePicker::make('frist')->label('Abstimmen bis')->afterOrEqual('eroeffnet_am')
                    ->erlaeuterung('Leer: Sitzung am selben Tag, Umlauf nach dem Vereinsparameter „Frist für Abstimmungen im Umlauf“.'),
            ])
            ->vorbelegen(fn (): array => ['verfahren' => 'umlauf', 'eroeffnet_am' => now()->toDateString()])
            ->action(fn (array $data) => $this->speichern(fn () => app(Abstimmungen::class)->ueberAntragEroeffnen(
                $this->antragId(), (string) $data['verfahren'], $data['eroeffnet_am'],
                filled($data['betrag'] ?? null) ? (string) $data['betrag'] : null, $data['frist'] ?? null,
            )));
    }

    private function entscheidenAction(): Action
    {
        $mitBetrag = fn (Get $get): bool => in_array($get('ergebnis'), ['bewilligt', 'teilbewilligt'], true);

        // Entscheiden darf, wer Anträge bearbeitet, und für Kleinförderungen auch, wer sie allein entscheiden darf
        $darf = fn (): bool => Gate::allows(Recht::AntraegeBearbeiten->value) || Gate::allows(Recht::KleinfoerderungEntscheiden->value);

        return Action::make('entscheiden')->label('Entscheidung eintragen')->icon('heroicon-o-scale')->color('success')
            ->disabled(fn (): bool => ! $darf())
            ->tooltip(fn (): ?string => $darf() ? null : 'Dafür fehlt dir das Recht „'.Rechtehinweis::bezeichnung(Recht::AntraegeBearbeiten).'“.')
            ->modalWidth(Dialogbreite::NORMAL)
            ->modalDescription(fn (): string => 'Fundus legt dazu den Beschluss in der Entscheidungsdatenbank an. Die Entscheidung bezieht sich auf die aktuelle Version des Antrags. '
                .$this->richtlinienhinweis())
            ->schema([
                Select::make('ergebnis')->label('Ergebnis')->required()->live()->options(Antraege::ERGEBNIS),
                Betragsfeld::make('betrag', 'Bewilligter Betrag')->visible($mitBetrag)
                    ->required(fn (Get $get): bool => $get('ergebnis') === 'teilbewilligt')
                    ->placeholder(fn (): string => ($b = $this->dienst()->aktuelleVersion($this->antragId())->betrag) === null ? '' : 'beantragt: '.Anzeige::euro((string) $b)),
                Select::make('gremium_id')->label('Beschlossen von')->required()
                    ->options(fn (): array => app(Gremien::class)->auswahl(now()->toDateString())),
                DatePicker::make('gefasst_am')->label('Beschlossen am')->required(),
                Select::make('verfahren')->label('Verfahren')->required()->options(Beschluesse::VERFAHREN),
                TextInput::make('abstimmungsergebnis')->label('Abstimmung')->maxLength(200)->placeholder('z. B. 5 Ja, 0 Nein, 1 Enthaltung'),
                Textarea::make('auflagen')->label('Auflagen (optional)')->rows(2)->visible($mitBetrag),
                DatePicker::make('frist_verwendungsnachweis')->label('Verwendungsnachweis bis')->visible($mitBetrag)
                    ->erlaeuterung('Leer = Ende des Vorhabens (ohne Zeitraum: Beschlusstag) plus Vereinsparameter „Frist für den Verwendungsnachweis“.'),
                Begruendungsfeld::korrektur(null)->columnSpanFull()
                    ->required(fn (Get $get): bool => $get('ergebnis') === 'abgelehnt'),
            ])
            ->vorbelegen(fn (): array => ['gefasst_am' => now()->toDateString(),
                'verfahren' => Gate::allows(Recht::AntraegeBearbeiten->value) && ! in_array($this->dienst()->status($this->antragId()),
                    [Antragsstatus::Eingereicht, Antragsstatus::InVorpruefung], true) ? 'sitzung' : 'einzelentscheidung',
                'gremium_id' => app(Gremien::class)->organ(Gremienart::Vorstand)])
            ->action(fn (array $data) => $this->speichern(fn () => $this->dienst()->entscheiden(
                $this->antragId(), $data['ergebnis'], (int) $data['gremium_id'], $data['gefasst_am'], $data['verfahren'],
                filled($data['betrag'] ?? null) ? (string) $data['betrag'] : null, $data['auflagen'] ?? null,
                $data['frist_verwendungsnachweis'] ?? null, $data['begruendung'] ?? null, $data['abstimmungsergebnis'] ?? null,
            )));
    }

    /**
     * Auszahlung erfassen (13.7). Mit Konto des Empfängers kommt sie nach der Freigabe in die Überweisungsdatei der Kasse
     * (wie Auslagen und Guthaben, A9); ohne überweist die Kasse von Hand im Online-Banking wie bisher. Fehlt das Konto,
     * legt das „+“ es als Bankverbindung des Empfängers an (gekürzte IBAN in der Auswahl, ausgegraut ohne Recht).
     */
    private function auszahlungAction(): Action
    {
        $darf = fn (): bool => Gate::allows(Recht::AntraegeBearbeiten->value) || Gate::allows(Recht::KassenbuchBuchen->value);
        $dienst = fn (): Auszahlungen => app(Auszahlungen::class);
        $perDatei = fn (Get $get): bool => $get('weg') === 'datei';

        return Action::make('auszahlung')->label('Auszahlung erfassen')->icon('heroicon-o-banknotes')->color('success')
            ->disabled(fn (): bool => ! $darf())
            ->tooltip(fn (): ?string => $darf() ? null : 'Dafür fehlt dir das Recht „'.Rechtehinweis::bezeichnung(Recht::AntraegeBearbeiten).'“.')
            ->modalWidth(Dialogbreite::NORMAL)
            ->modalDescription(fn (): string => 'Bewilligt '.Anzeige::euro($dienst()->bewilligt($this->antragId()))
                .', noch offen '.Anzeige::euro($dienst()->offen($this->antragId())).'. Eine zweite Person gibt die Auszahlung frei, '
                .'sofern der Verein das nicht abgeschaltet hat (Vereinsparameter „Freigabe: Auszahlungen“, bei Kleinförderungen „Freigabe: Auszahlung einer Kleinförderung“).')
            ->schema([
                Grid::make(3)->schema([
                    Betragsfeld::make('betrag', 'Betrag')->required(),
                    DatePicker::make('ausgezahlt_am')->label('Auszahlung am')->required(),
                    TextInput::make('kommentar')->label('Kommentar (optional)')->maxLength(300)->placeholder('z. B. 1. Rate'),
                    Radio::make('weg')->label('Überweisung')->required()->live()->columnSpanFull()->inline()
                        ->options(['datei' => 'per Überweisungsdatei der Kasse', 'hand' => 'von Hand im Online-Banking']),
                    Auswahlfeld::partner('empfaenger_id', 'Empfänger')->columnSpan(1)->visible($perDatei)->required($perDatei)->live()
                        ->afterStateUpdated(fn (Set $set) => $set('bankverbindung_id', null)),
                    Select::make('bankverbindung_id')->label('Konto')->columnSpan(2)->visible($perDatei)->required($perDatei)
                        ->options(fn (Get $get): array => filled($get('empfaenger_id')) ? $dienst()->konten((int) $get('empfaenger_id')) : [])
                        ->createOptionModalHeading('Konto des Empfängers anlegen')
                        ->createOptionForm([
                            Bankfelder::iban()->required(),
                            Bankfelder::kontoinhaber('leer = der Empfänger selbst'),
                        ])
                        ->createOptionAction(fn (Action $action): Action => $action->label('Konto anlegen')
                            ->recht(Recht::BankverbindungMitgliedAendern, 'Konto anlegen')->modalWidth(Dialogbreite::SCHMAL)->modalSubmitActionLabel('Anlegen'))
                        ->createOptionUsing(fn (array $data, Get $get): int => app(Bankverbindungen::class)->anlegen(
                            (int) $get('empfaenger_id'), now()->toDateString(), filled($data['kontoinhaber'] ?? null) ? (string) $data['kontoinhaber'] : null,
                            (string) $data['iban'], kommentar: 'Konto für Förder-Auszahlung zu Antrag '.$this->dienst()->antrag($this->antragId())->nummer,
                        ))
                        ->erlaeuterung('Bankverbindung des Empfängers, z. B. des Schulträgers. Die Auszahlung merkt sich nur den Verweis; in der Datei steht das Konto, wie es am Tag der Datei gilt.'),
                ]),
            ])
            ->vorbelegen(function () use ($dienst): array {
                $antragsteller = $dienst()->antragsteller($this->antragId());
                $konten = $dienst()->konten($antragsteller);

                // Per Datei, sobald der Antragsteller ein Konto hat; sonst wie bisher von Hand (oder Empfänger wählen)
                return ['betrag' => $dienst()->offen($this->antragId()), 'ausgezahlt_am' => now()->toDateString(), 'weg' => $konten === [] ? 'hand' : 'datei',
                    'empfaenger_id' => $antragsteller, 'bankverbindung_id' => count($konten) === 1 ? array_key_first($konten) : null];
            })
            ->action(fn (array $data) => $this->speichern(fn () => $dienst()->erfassen(
                $this->antragId(), (string) $data['betrag'], $data['ausgezahlt_am'], $data['kommentar'] ?? null,
                ($data['weg'] ?? null) === 'datei' ? (int) $data['bankverbindung_id'] : null,
            )));
    }

    /**
     * Kontoumsatz einer freigegebenen Auszahlung buchen (Muster: Auslagen „Buchen“): Partner, Projekt aus dem Beschluss
     * und Text kommen aus dem Antrag, die Kategorie von der letzten gebuchten Förderung. Die Ansicht ruft sie mit
     * ['auszahlung' => ID] auf.
     */
    public function buchenAction(): Action
    {
        $dienst = fn (): Auszahlungen => app(Auszahlungen::class);

        return Action::make('buchen')->label('Buchen …')->icon('heroicon-o-book-open')->link()->size('sm')
            ->recht(Recht::KassenbuchBuchen)
            ->modalHeading('Auszahlung buchen')->modalSubmitActionLabel('Buchen')
            ->modalDescription(fn (array $arguments): string => $dienst()->buchungstext((int) $arguments['auszahlung']))
            ->schema(fn (array $arguments): array => [
                Select::make('umsatz')->label('Kontoumsatz')->required()->options($dienst()->passendeUmsaetze((int) $arguments['auszahlung'])),
                Select::make('kategorie')->label('Kategorie')->required()->searchable()->options(Kassenbuchformular::kategorien()),
                Projektliste::mitAnlegen(Select::make('projekt')->label('Projekt')->placeholder('–')->searchable()
                    ->options(fn (): array => app(Projekte::class)->auswahl(now()->toDateString())), fn (): string => now()->toDateString()),
            ])
            ->vorbelegen(function (array $arguments) use ($dienst): array {
                $umsaetze = $dienst()->passendeUmsaetze((int) $arguments['auszahlung']);

                return ['umsatz' => count($umsaetze) >= 1 ? array_key_first($umsaetze) : null, 'kategorie' => $dienst()->letzteKategorie(),
                    'projekt' => $dienst()->projekt($this->antragId())];
            })
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => $dienst()->buchen(
                (int) $arguments['auszahlung'], (int) $data['umsatz'], (int) $data['kategorie'], filled($data['projekt'] ?? null) ? (int) $data['projekt'] : null,
            )));
    }

    /** Freigabe einer Auszahlung durch eine zweite Person; die Ansicht ruft sie mit ['auszahlung' => ID] auf. */
    public function freigebenAction(): Action
    {
        return Action::make('freigeben')->label('Freigeben')->icon('heroicon-o-check')->link()->size('sm')->color('success')
            ->recht(Recht::AuslagenFreigeben)
            ->requiresConfirmation()->modalHeading('Auszahlung freigeben')
            ->modalDescription('Bitte vorher prüfen, ob Betrag und Empfänger zur Bewilligung passen. Erst mit der Freigabe zählt die Auszahlung.')
            ->action(fn (array $arguments) => $this->speichern(fn () => app(Auszahlungen::class)->freigeben((int) $arguments['auszahlung'])));
    }

    public function ablehnenAction(): Action
    {
        return Action::make('ablehnen')->label('Ablehnen')->icon('heroicon-o-x-mark')->link()->size('sm')->color('danger')
            ->recht(Recht::AuslagenFreigeben)
            ->modalHeading('Auszahlung ablehnen')
            ->schema([TextInput::make('grund')->label('Grund')->required()->maxLength(300)])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Auszahlungen::class)->ablehnen(
                (int) $arguments['auszahlung'], (string) $data['grund'],
            )));
    }

    private function nachweisAction(): Action
    {
        return Action::make('nachweis')->label('Verwendungsnachweis erfassen')->icon('heroicon-o-document-check')
            ->recht(Recht::AntraegeBearbeiten)
            ->modalDescription('Was der Antragsteller eingereicht hat (Bericht, Belege). Nachgereichtes wird ein weiterer Eintrag.')
            ->schema([
                Textarea::make('inhalt')->label('Eingegangen')->required()->rows(3)->columnSpanFull()
                    ->placeholder('z. B. Kurzbericht mit Fotos, 3 Rechnungen über zusammen 812,40 €'),
                DatePicker::make('eingegangen_am')->label('Eingegangen am')->required(),
            ])
            ->vorbelegen(['eingegangen_am' => now()->toDateString()])
            ->action(fn (array $data) => $this->speichern(fn () => app(Verwendungsnachweise::class)->eingangErfassen(
                $this->antragId(), $data['eingegangen_am'], (string) $data['inhalt'],
            )));
    }

    private function pruefenAction(): Action
    {
        return Action::make('pruefen')->label('Nachweis prüfen')->icon('heroicon-o-clipboard-document-check')->color('success')
            ->recht(Recht::AntraegeBearbeiten)
            ->modalDescription('Danach steht der Antrag auf „Verwendungsnachweis geprüft“ und kann abgeschlossen werden. Eine Rückforderung zahlt der Antragsteller zurück; gebucht wird sie im Kassenbuch.')
            ->schema([
                Radio::make('ergebnis')->label('Ergebnis')->options(Verwendungsnachweise::ERGEBNIS)->inline()->required()->live(),
                Betragsfeld::make('rueckforderung', 'Rückforderung')
                    ->visible(fn (Get $get): bool => $get('ergebnis') === 'rueckforderung')->required(fn (Get $get): bool => $get('ergebnis') === 'rueckforderung'),
                DatePicker::make('geprueft_am')->label('Geprüft am')->required(),
                Textarea::make('bemerkung')->label('Bemerkung')->rows(2)->columnSpanFull()
                    ->required(fn (Get $get): bool => $get('ergebnis') === 'rueckforderung'),
            ])
            ->vorbelegen(['ergebnis' => 'in_ordnung', 'geprueft_am' => now()->toDateString()])
            ->action(fn (array $data) => $this->speichern(fn () => app(Verwendungsnachweise::class)->pruefen(
                $this->antragId(), $data['geprueft_am'], (string) $data['ergebnis'],
                filled($data['rueckforderung'] ?? null) ? (string) $data['rueckforderung'] : null, $data['bemerkung'] ?? null,
            )));
    }

    /** Förderstufen und Fördervolumen für den Entscheidungsdialog (13.8: „bei jeder Abstimmung“) */
    private function richtlinienhinweis(): string
    {
        $richtlinie = app(Foerderrichtlinie::class);
        $eingang = $this->dienst()->antrag($this->antragId())->eingang_am;
        $heute = now()->toDateString();
        $stufen = collect(app(Foerderstufen::class)->liste($eingang))
            ->map(fn (\stdClass $s): string => $s->bezeichnung.($s->bis_betrag === null ? '' : ' bis '.Anzeige::euro((string) $s->bis_betrag))
                .($s->einzelentscheidung ? ' (allein entscheidbar)' : ''))->implode(', ');
        $text = 'Förderstufen: '.($stufen === '' ? 'keine' : $stufen).'.';
        $volumen = $richtlinie->volumen($heute);

        return $text.($volumen === null ? ' Für '.now()->year.' ist kein Fördervolumen festgelegt.'
            : ' Fördervolumen '.now()->year.': '.Anzeige::euro($volumen).', noch verfügbar '.Anzeige::euro((string) $richtlinie->verfuegbar($heute)).'.');
    }

    private function dienst(): Antraege
    {
        return app(Antraege::class);
    }

    private function antragId(): int
    {
        return (int) $this->antrag;
    }

    public static function datum(string $iso): string
    {
        return Anzeige::datum($iso);
    }
}
