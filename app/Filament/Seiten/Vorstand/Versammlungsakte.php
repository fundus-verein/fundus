<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Ablauf\Versammlungsablauf;
use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\VorstandUndAntraege;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Markdownfeld;
use App\Filament\Rechtehinweis;
use App\Filament\Tabelle\Spalte;
use App\Protokoll\Erfassung;
use App\Support\Anzeige;
use App\Vorstand\Abstimmungen;
use App\Vorstand\Aemter;
use App\Vorstand\Einladungsnachlauf;
use App\Vorstand\Versammlungen;
use App\Vorstand\Versammlungsantraege;
use App\Vorstand\Versammlungsergebnisse;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Versammlungsakte (Fachkonzept 14.1): Eckdaten und Einladung, Tagesordnung und die Teilnehmerliste mit dem
 * Abhaken der Anwesenheit am Tag. Nicht im Menü; man kommt aus der Versammlungsliste hierher (?versammlung=ID).
 */
final class Versammlungsakte extends Listenseite
{
    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $slug = 'versammlungen/akte';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    #[Url]
    public ?int $versammlung = null;

    protected static array $rechte = [Recht::BeschluesseSehen, Recht::GremienPflegen];

    public function mount(): void
    {
        abort_if($this->versammlung === null || ! DB::table('versammlung')->where('id', $this->versammlung)->exists(), 404);
    }

    public function getTitle(): string
    {
        $v = $this->dienst()->versammlung($this->versammlungId());

        return (Versammlungen::ARTEN[$v->art] ?? $v->art).' am '.Anzeige::datum((string) $v->datum);
    }

    public function getSubheading(): string
    {
        $v = $this->dienst()->versammlung($this->versammlungId());
        $z = $this->dienst()->zahlen($this->versammlungId());

        return (Versammlungen::STATUS[$v->status] ?? $v->status).' · '.substr((string) $v->beginn, 0, 5).' Uhr, '.$v->ort
            .($z['stimmberechtigt'] > 0 ? " · {$z['anwesend_stimmberechtigt']} von {$z['stimmberechtigt']} Stimmberechtigten anwesend ({$z['praesenz']} vor Ort, {$z['online']} online)" : '');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // Wo die Versammlung steht und was als Nächstes kommt (Baukasten „Ablauf“)
            Html::make(fn (): View => Versammlungsablauf::stand($this->dienst()->versammlung($this->versammlungId()),
                $this->ergebnisse()->ergebnisse($this->versammlungId()) !== [], $this->ergebnisse()->protokoll($this->versammlungId()) !== null,
                Versammlungsliste::getUrl())->ansicht()),
            Section::make('Einladung und Tagesordnung')->collapsible()->schema([
                Text::make(fn (): HtmlString => $this->kopf()),
            ]),
            Section::make('Vollmachten, Ergebnisse und Protokoll')->collapsible()->schema([
                Text::make(fn (): HtmlString => $this->durchfuehrung()),
            ])->visible(fn (): bool => $this->dienst()->versammlung($this->versammlungId())->status !== 'geplant'),
            Section::make('Anträge von Mitgliedern')->collapsible()->schema([
                Text::make(fn (): HtmlString => $this->antragsliste()),
            ])->visible(fn (): bool => $this->antraege()->liste($this->versammlungId()) !== []),
            EmbeddedTable::make(),
        ]);
    }

    private function kopf(): HtmlString
    {
        $v = $this->dienst()->versammlung($this->versammlungId());
        $teile = ['<p class="text-sm">'.e(Versammlungen::FORMEN[$v->form] ?? $v->form).($v->zugangsweg ? ' · Zugang: '.e($v->zugangsweg) : '')
            .' · Stichtag Stimmrecht: '.Anzeige::datum((string) $v->stichtag_stimmrecht).'</p>'];
        if ($v->status !== 'geplant') {
            $teile[] = '<p class="text-sm">Eingeladen am '.date('d.m.Y H:i', (int) strtotime((string) $v->eingeladen_am))
                .(($v->eingeladen_von ?? null) === null ? '' : ' von '.e((string) Erfassung::name($v->eingeladen_von)))
                .(($v->durchgefuehrt_am ?? null) === null ? '' : ', durchgeführt festgehalten am '.date('d.m.Y H:i', (int) strtotime((string) $v->durchgefuehrt_am)))
                .'. Frist: '.(int) $v->einladungsfrist_tage
                .' Tage, '.($v->einladungsfrist_beginn === 'zugang' ? 'ab Zugang' : 'ab Absendung').'. Das belegt die Absendung, nicht den Zugang.</p>';
        }
        $zurueck = $v->status === 'eingeladen' ? app(Einladungsnachlauf::class)->liste($this->versammlungId()) : [];
        if ($zurueck !== []) {
            $teile[] = '<p class="text-sm font-medium">Zurückgekommene Einladungs-Mails</p><ul class="list-disc pl-5 text-sm">'.implode('', array_map(fn (array $p): string => '<li>'.e($p['name']).': '
                .(! $p['brief'] ? 'kein Brief möglich (Anschrift oder Briefvorlage fehlt)' : ($p['brief_am'] === null ? 'Brief liegt im Briefstapel, noch nicht zur Post' : 'Brief zur Post am '.self::tag($p['brief_am'])))
                .($p['gefaehrdet'] ? ' <span class="font-medium text-danger-600">Frist gefährdet, spätestens '.self::tag($p['spaetestens']).'</span>' : '').'</li>', $zurueck)).'</ul>';
        }
        $punkte = array_map(fn (\stdClass $t): string => '<li>'.e($t->titel).($t->beschreibung ? ' <span class="text-gray-500">– '.e($t->beschreibung).'</span>' : '').'</li>',
            $this->dienst()->tagesordnung($this->versammlungId()));
        $teile[] = $punkte === [] ? '<p class="text-sm text-gray-500">Noch keine Tagesordnung.</p>' : '<ol class="list-decimal pl-5 text-sm">'.implode('', $punkte).'</ol>';

        return new HtmlString(implode('', $teile));
    }

    /** Stimmen, Vollmachten, erfasste Ergebnisse und das Protokoll (Fachkonzept 14.1) */
    private function durchfuehrung(): HtmlString
    {
        $id = $this->versammlungId();
        $e = $this->ergebnisse();
        $stimmen = $e->stimmen($id);
        $teile = ['<p class="text-sm">Stimmen: '.$stimmen['gesamt'].' insgesamt, anwesend '.$stimmen['anwesend'].' (vor Ort '.$stimmen['praesenz'].', online '.$stimmen['online']
            .($stimmen['vollmachten'] > 0 ? ', davon durch Vollmacht '.$stimmen['vollmachten'] : '').'). Mehrheit nach Vorgabe: '
            .e(Abstimmungen::MEHRHEIT[$e->regeln($id)['mehrheit']] ?? '–').'; Beschlussfähigkeit ab '.$e->regeln($id)['quorum_prozent'].' % der Stimmen.</p>'];

        $vollmachten = $e->vollmachten($id);
        $teile[] = '<p class="mt-2 text-sm font-medium">Vollmachten (höchstens '.$e->vollmachtHoechstzahl($id).' fremde Stimmen je Person)</p>';
        $teile[] = $vollmachten === [] ? '<p class="text-sm text-gray-500">Keine Vollmachten erfasst.</p>'
            : '<ul class="list-disc pl-5 text-sm">'.implode('', array_map(fn (\stdClass $v): string => '<li>'.e($v->vollmachtgeber).' → '.e($v->bevollmaechtigter)
                .($v->dokument_id === null ? ' <span class="text-warning-600">(ohne Dokument)</span>' : '')
                .($v->wirksam ? '' : ' <span class="text-gray-500">(wirkt noch nicht: Bevollmächtigter nicht anwesend oder Vollmachtgeber selbst da)</span>').'</li>', $vollmachten)).'</ul>';

        $teile[] = '<p class="mt-2 text-sm font-medium">Ergebnisse</p>';
        $ergebnisse = $e->ergebnisse($id);
        $teile[] = $ergebnisse === [] ? '<p class="text-sm text-gray-500">Noch kein Ergebnis erfasst.</p>'
            : '<ul class="list-disc pl-5 text-sm">'.implode('', array_map(fn (\stdClass $r): string => ($r->berichtigt_durch !== null ? '<li class="text-gray-500 line-through" title="berichtigt">' : '<li>').'<strong>'.e($r->titel).'</strong>'
                .($r->top_nummer !== null ? ' (TOP '.(int) $r->top_nummer.')' : '').': '
                .($r->praesenz_ja + $r->online_ja).' Ja, '.($r->praesenz_nein + $r->online_nein).' Nein, '.($r->praesenz_enthaltung + $r->online_enthaltung).' Enthaltung'
                .($r->online_ja + $r->online_nein + $r->online_enthaltung > 0 ? ' (davon online '.($r->online_ja + $r->online_nein + $r->online_enthaltung).')' : '')
                .($r->stichentscheid !== null ? ', Stichentscheid der Versammlungsleitung: '.($r->stichentscheid === 'ja' ? 'Ja' : 'Nein') : '')
                .' · '.e(Abstimmungen::MEHRHEIT[$r->mehrheit] ?? $r->mehrheit).' · '
                .($r->angenommen ? '<span class="text-success-600">angenommen, Beschluss '.e((string) $r->beschluss_nummer).'</span>'
                    : ($r->beschlussfaehig ? 'abgelehnt' : '<span class="text-danger-600">nicht beschlussfähig</span>'))
                .($r->berichtigt_id !== null ? ' · <span class="text-warning-600">Berichtigung: '.e((string) $r->begruendung).'</span>' : '')
                .'</li>', $ergebnisse)).'</ul>';

        $protokoll = $e->protokoll($id);
        $teile[] = '<p class="mt-2 text-sm font-medium">Protokoll</p>';
        $teile[] = $protokoll === null ? '<p class="text-sm text-gray-500">Noch kein Protokoll.</p>'
            : '<p class="text-sm">Fassung '.(int) $protokoll->fassung.' vom '.date('d.m.Y H:i', (int) strtotime((string) $protokoll->erstellt_am)).'.</p>'
                .'<pre class="mt-1 max-h-64 overflow-auto whitespace-pre-wrap rounded border p-2 text-xs">'.e((string) $protokoll->text).'</pre>';

        return new HtmlString(implode('', $teile));
    }

    public function table(Table $table): Table
    {
        $recht = Rechtehinweis::fehlt(Recht::GremienPflegen);
        $hinweis = Rechtehinweis::hinweis(Recht::GremienPflegen);
        $amTag = fn (): bool => $this->dienst()->versammlung($this->versammlungId())->status === 'eingeladen' && $this->dienst()->versammlung($this->versammlungId())->datum <= now()->toDateString();

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect($this->dienst()->teilnehmer($this->versammlungId()))
                ->mapWithKeys(fn (\stdClass $t): array => [(string) $t->id => (array) $t]))
            ->columns([
                Spalte::partner('name', 'Name'),
                TextColumn::make('grund')->label('Grund'),
                Spalte::janein('stimmberechtigt', 'Stimme'),
                Spalte::janein('angemeldet_am', 'Angemeldet')->tooltip('Im Portal angemeldet')
                    ->getStateUsing(fn (array $record): bool => $record['angemeldet_am'] !== null),
                Spalte::status('anwesenheit', 'Anwesend', farben: 'success')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'praesenz' => 'vor Ort', 'online' => 'online', default => '–'
                    }),
            ])
            ->recordActions([
                Action::make('praesenz')->label('vor Ort')->icon('heroicon-o-check')->link()
                    ->visible(fn (array $record): bool => $amTag() && $record['anwesenheit'] !== 'praesenz' && $this->dienst()->versammlung($this->versammlungId())->form !== 'virtuell')
                    ->disabled($recht)->tooltip($hinweis)
                    ->action(fn (array $record) => $this->speichern(fn () => $this->dienst()->anwesenheitVermerken((int) $record['id'], 'praesenz'))),
                Action::make('online')->label('online')->icon('heroicon-o-computer-desktop')->link()
                    ->visible(fn (array $record): bool => $amTag() && $record['anwesenheit'] !== 'online' && $this->dienst()->versammlung($this->versammlungId())->form !== 'praesenz')
                    ->disabled($recht)->tooltip($hinweis)
                    ->action(fn (array $record) => $this->speichern(fn () => $this->dienst()->anwesenheitVermerken((int) $record['id'], 'online'))),
                Action::make('zuruecknehmen')->label('zurücknehmen')->icon('heroicon-o-x-mark')->link()->color('gray')
                    ->visible(fn (array $record): bool => $amTag() && $record['anwesenheit'] !== null)->disabled($recht)->tooltip($hinweis)
                    ->action(fn (array $record) => $this->speichern(fn () => $this->dienst()->anwesenheitVermerken((int) $record['id'], null))),
                Action::make('gastEntfernen')->label('Entfernen')->icon('heroicon-o-trash')->link()->color('danger')
                    ->visible(fn (array $record): bool => ! $record['stimmberechtigt'] && $this->dienst()->versammlung($this->versammlungId())->status !== 'durchgefuehrt')
                    ->disabled($recht)->tooltip($hinweis)->requiresConfirmation()->modalDescription('Der Gast steht danach nicht mehr auf der Teilnehmerliste.')
                    ->action(fn (array $record) => $this->speichern(fn () => $this->dienst()->gastEntfernen((int) $record['id']))),
            ])
            ->headerActions([
                Action::make('liste')->label('Teilnehmerliste erzeugen')->icon('heroicon-o-users')
                    ->visible(fn (): bool => $this->dienst()->versammlung($this->versammlungId())->status === 'eingeladen' && $this->dienst()->zahlen($this->versammlungId())['stimmberechtigt'] === 0)
                    ->disabled($recht)->tooltip($hinweis)->requiresConfirmation()
                    ->modalDescription('Fundus hält fest, wer zum Stichtag stimmberechtigtes Mitglied ist, dazu die geborenen Stimmberechtigten (jede Person einmal). Das ist eine Momentaufnahme und lässt sich nicht wiederholen.')
                    ->action(fn () => $this->speichern(fn () => $this->dienst()->teilnehmerlisteErzeugen($this->versammlungId()))),
                Action::make('gast')->label('Gast hinzufügen')->icon('heroicon-o-user-plus')
                    ->visible(fn (): bool => $this->dienst()->versammlung($this->versammlungId())->status !== 'durchgefuehrt')
                    ->disabled($recht)->tooltip($hinweis)->modalSubmitActionLabel('Hinzufügen')
                    ->schema([
                        Auswahlfeld::partner('partner_id', 'Person')->required(),
                        TextInput::make('grund')->label('Rolle')->required()->maxLength(100)->default('Gast')
                            ->erlaeuterung('Ohne Stimme, z. B. Gast, Protokollführung, Referent.'),
                    ])
                    ->action(fn (array $data) => $this->speichern(fn () => $this->dienst()->gastHinzufuegen($this->versammlungId(), (int) $data['partner_id'], $data['grund']))),
                $this->antragAction($recht, $hinweis),
                $this->antragEntscheidenAction($recht, $hinweis),
                $this->vollmachtAction($recht, $hinweis),
                $this->ergebnisAction($recht, $hinweis),
                $this->berichtigenAction($recht, $hinweis),
                $this->protokollAction($recht, $hinweis),
                Action::make('protokollPdf')->label('Protokoll als PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->visible(fn (): bool => $this->ergebnisse()->protokoll($this->versammlungId()) !== null)
                    ->action(function () {
                        try {
                            $pdf = $this->ergebnisse()->protokollPdf($this->versammlungId());
                        } catch (\DomainException|\RuntimeException $e) {
                            Notification::make()->danger()->title('Das PDF ließ sich nicht erzeugen')->body($e->getMessage())->send();

                            return null;
                        }

                        return response()->streamDownload(function () use ($pdf): void {
                            echo $pdf['inhalt'];
                        }, $pdf['name'], ['Content-Type' => 'application/pdf']);
                    }),
                Action::make('abschliessen')->label('Versammlung abschließen')->icon('heroicon-o-lock-closed')->color('success')
                    ->visible(fn (): bool => $this->dienst()->versammlung($this->versammlungId())->status === 'eingeladen')
                    ->disabled($recht)->tooltip($hinweis)->requiresConfirmation()
                    ->endgueltig()->modalDescription('Danach ändern sich Einladung und Teilnehmerliste nicht mehr.')
                    ->action(fn () => $this->speichern(fn () => $this->dienst()->abschliessen($this->versammlungId()))),
            ])
            ->emptyStateHeading('Noch keine Teilnehmerliste')
            ->emptyStateDescription('Nach der Einladung und am oder nach dem Stichtag lässt sich die Liste der Stimmberechtigten erzeugen.'));
    }

    private function vollmachtAction(\Closure $recht, \Closure $hinweis): Action
    {
        return Action::make('vollmacht')->label('Vollmacht erfassen')->icon('heroicon-o-document-check')
            ->visible(fn (): bool => $this->laeuft() && $this->ergebnisse()->vollmachtHoechstzahl($this->versammlungId()) > 0)
            ->disabled($recht)->tooltip($hinweis)->modalSubmitActionLabel('Erfassen')->modalWidth(Dialogbreite::NORMAL)
            ->modalDescription('Die Vollmacht gilt nur für diese Versammlung. Sie wirkt, wenn der Bevollmächtigte anwesend ist und der Vollmachtgeber nicht.')
            ->schema([Grid::make(2)->schema([
                $this->stimmberechtigtAuswahl('vollmachtgeber_id', 'Vollmachtgeber'),
                $this->stimmberechtigtAuswahl('bevollmaechtigter_id', 'Bevollmächtigter'),
                Auswahlfeld::dokument('dokument_id', 'Unterschriebene Vollmacht (Dokument)')
                    ->erlaeuterung('Zuerst unter Post & Dokumente mit „Dokumente ablegen“ hochladen. Die Satzung des Beispielvereins verlangt die Schriftform.'),
            ])])
            ->action(fn (array $data) => $this->speichern(fn () => $this->ergebnisse()->vollmachtErteilen(
                $this->versammlungId(), (int) $data['vollmachtgeber_id'], (int) $data['bevollmaechtigter_id'], filled($data['dokument_id'] ?? null) ? (int) $data['dokument_id'] : null)));
    }

    private function ergebnisAction(\Closure $recht, \Closure $hinweis): Action
    {
        $zahl = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->numeric()->integer()->minValue(0)->default(0)->required();
        $online = fn (): bool => $this->dienst()->versammlung($this->versammlungId())->form !== 'praesenz';
        $vorOrt = fn (): bool => $this->dienst()->versammlung($this->versammlungId())->form !== 'virtuell';

        return Action::make('ergebnis')->label('Ergebnis erfassen')->icon('heroicon-o-hand-raised')
            ->visible(fn (): bool => $this->laeuft() && $this->amTag())
            ->disabled($recht)->tooltip($hinweis)->modalSubmitActionLabel('Festhalten')->modalWidth(Dialogbreite::NORMAL)
            ->modalDescription('Das Ergebnis wird mit den Regeln festgehalten, nach denen gezählt wurde, und lässt sich nicht ändern. Ist es angenommen, legt Fundus den Beschluss an (bei einer Wahl auch die Besetzung des Amtes).')
            ->vorbelegen(fn (): array => ['art' => 'beschluss', 'mehrheit' => $this->ergebnisse()->regeln($this->versammlungId())['mehrheit'], 'geheim' => false,
                'amtszeit_bis' => null])
            ->schema([Grid::make(3)->schema([
                Select::make('art')->label('Art')->options(Versammlungsergebnisse::ARTEN)->required()->live(),
                Select::make('top_id')->label('Tagesordnungspunkt')->options(fn (): array => collect($this->dienst()->tagesordnung($this->versammlungId()))
                    ->mapWithKeys(fn (\stdClass $t): array => [(int) $t->id => "TOP {$t->nummer}: {$t->titel}"])->all()),
                Select::make('mehrheit')->label('Erforderliche Mehrheit')->options(Abstimmungen::MEHRHEIT)->required()
                    ->erlaeuterung('Vorgabe aus den Regeln der Versammlung; für eine Satzungsänderung „zwei Drittel“ wählen.'),
                TextInput::make('titel')->label('Titel')->maxLength(200)->columnSpan(1)
                    ->required(fn (Get $get): bool => $get('art') !== 'wahl'),
                Textarea::make('wortlaut')->label('Wortlaut des Antrags')->rows(2)->columnSpan(2)
                    ->visible(fn (Get $get): bool => $get('art') !== 'wahl')->required(fn (Get $get): bool => $get('art') !== 'wahl'),
                Select::make('amt_id')->label('Amt')->options(fn (): array => app(Aemter::class)->auswahl((string) $this->dienst()->versammlung($this->versammlungId())->datum))
                    ->visible(fn (Get $get): bool => $get('art') === 'wahl')->required(fn (Get $get): bool => $get('art') === 'wahl'),
                Auswahlfeld::partner('kandidat_id', 'Kandidat')->visible(fn (Get $get): bool => $get('art') === 'wahl')->required(fn (Get $get): bool => $get('art') === 'wahl'),
                DatePicker::make('amtszeit_bis')->label('Amtszeit bis (erster Tag danach)')->visible(fn (Get $get): bool => $get('art') === 'wahl')
                    ->erlaeuterung('Leer: unbefristet. Das Amt beginnt am Tag der Versammlung.'),
                $zahl('praesenz_ja', 'Vor Ort: Ja')->visible($vorOrt),
                $zahl('praesenz_nein', 'Vor Ort: Nein')->visible($vorOrt),
                $zahl('praesenz_enthaltung', 'Vor Ort: Enthaltung')->visible($vorOrt),
                $zahl('online_ja', 'Online: Ja')->visible($online),
                $zahl('online_nein', 'Online: Nein')->visible($online),
                $zahl('online_enthaltung', 'Online: Enthaltung')->visible($online),
                Auswahlfeld::dokument('werkzeug_dokument_id', 'Ergebnisprotokoll des Werkzeugs')->visible($online)->columnSpan(2)
                    ->erlaeuterung('Pflicht, sobald Online-Stimmen eingetragen sind: Das Werkzeug liefert ein Ergebnisprotokoll, das Fundus als Dokument ablegt.'),
                Toggle::make('geheim')->label('Geheim abgestimmt')->visible($online)->inline(false),
                $this->stichentscheidAuswahl(),
            ])])
            ->action(fn (array $data) => $this->speichern(function () use ($data): void {
                $ergebnis = $this->ergebnisse()->ergebnisErfassen(
                    $this->versammlungId(), (string) $data['art'], (string) ($data['titel'] ?? ''), $data['wortlaut'] ?? null,
                    ['ja' => (int) ($data['praesenz_ja'] ?? 0), 'nein' => (int) ($data['praesenz_nein'] ?? 0), 'enthaltung' => (int) ($data['praesenz_enthaltung'] ?? 0)],
                    ['ja' => (int) ($data['online_ja'] ?? 0), 'nein' => (int) ($data['online_nein'] ?? 0), 'enthaltung' => (int) ($data['online_enthaltung'] ?? 0)],
                    filled($data['top_id'] ?? null) ? (int) $data['top_id'] : null, (string) $data['mehrheit'], (bool) ($data['geheim'] ?? false),
                    filled($data['werkzeug_dokument_id'] ?? null) ? (int) $data['werkzeug_dokument_id'] : null,
                    $data['art'] === 'wahl' ? ['amt_id' => (int) $data['amt_id'], 'kandidat_id' => (int) $data['kandidat_id'], 'amtszeit_bis' => filled($data['amtszeit_bis'] ?? null) ? (string) $data['amtszeit_bis'] : null] : null,
                    filled($data['stichentscheid'] ?? null) ? (string) $data['stichentscheid'] : null,
                );
                Notification::make()->title($ergebnis['angenommen'] ? 'Angenommen' : ($ergebnis['beschlussfaehig'] ? 'Abgelehnt' : 'Nicht beschlussfähig'))
                    ->body($ergebnis['text'])->color($ergebnis['angenommen'] ? 'success' : 'warning')->send();
            }));
    }

    /**
     * Ein falsch erfasstes Ergebnis berichtigen (Fachkonzept 14.1): Das alte bleibt stehen, die Berichtigung kommt mit
     * Begründung dazu. Antrag, Wahl und Momentaufnahme der Stimmen bleiben gleich, nur die Stimmen ändern sich.
     */
    private function berichtigenAction(\Closure $recht, \Closure $hinweis): Action
    {
        $zahl = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->numeric()->integer()->minValue(0)->default(0)->required();
        $online = fn (): bool => $this->dienst()->versammlung($this->versammlungId())->form !== 'praesenz';
        $vorOrt = fn (): bool => $this->dienst()->versammlung($this->versammlungId())->form !== 'virtuell';
        $geltende = fn (): array => collect($this->ergebnisse()->ergebnisse($this->versammlungId(), auchBerichtigte: false))
            ->mapWithKeys(fn (\stdClass $r): array => [(int) $r->id => ($r->top_nummer !== null ? "TOP {$r->top_nummer}: " : '').$r->titel
                .' ('.($r->praesenz_ja + $r->online_ja).' Ja, '.($r->praesenz_nein + $r->online_nein).' Nein, '.($r->praesenz_enthaltung + $r->online_enthaltung).' Enthaltung)'])->all();

        return Action::make('berichtigen')->label('Ergebnis berichtigen')->icon('heroicon-o-pencil-square')->color('gray')
            ->visible(fn (): bool => $this->laeuft() && $geltende() !== [])
            ->disabled($recht)->tooltip($hinweis)->modalSubmitActionLabel('Berichtigung festhalten')->modalWidth(Dialogbreite::NORMAL)
            ->modalDescription('Für ein falsch erfasstes Ergebnis, z. B. verzählt. Das alte Ergebnis bleibt sichtbar; die Berichtigung gilt und steht mit Begründung im Protokoll. Antrag und anwesende Stimmen bleiben wie bei der Abstimmung.')
            ->schema([Grid::make(3)->schema([
                Select::make('ergebnis_id')->label('Ergebnis')->options($geltende)->required()->columnSpan(2)->live()
                    ->afterStateUpdated(function (mixed $state, Set $set): void {
                        $alt = filled($state) ? DB::table('versammlung_abstimmung')->where('id', (int) $state)->first() : null;
                        if ($alt !== null) {
                            $set('mehrheit', $alt->mehrheit);
                            $set('geheim', (bool) $alt->geheim);
                        }
                    }),
                Select::make('mehrheit')->label('Erforderliche Mehrheit')->options(Abstimmungen::MEHRHEIT)->required(),
                TextInput::make('begruendung')->label('Begründung')->required()->maxLength(300)->columnSpan(3)
                    ->placeholder('z. B. Stimmen vor Ort verzählt, Nachzählung ergab 14 Ja'),
                $zahl('praesenz_ja', 'Vor Ort: Ja')->visible($vorOrt),
                $zahl('praesenz_nein', 'Vor Ort: Nein')->visible($vorOrt),
                $zahl('praesenz_enthaltung', 'Vor Ort: Enthaltung')->visible($vorOrt),
                $zahl('online_ja', 'Online: Ja')->visible($online),
                $zahl('online_nein', 'Online: Nein')->visible($online),
                $zahl('online_enthaltung', 'Online: Enthaltung')->visible($online),
                Auswahlfeld::dokument('werkzeug_dokument_id', 'Ergebnisprotokoll des Werkzeugs')->visible($online)->columnSpan(2)
                    ->erlaeuterung('Pflicht, sobald Online-Stimmen eingetragen sind.'),
                Toggle::make('geheim')->label('Geheim abgestimmt')->visible($online)->inline(false),
                $this->stichentscheidAuswahl(),
            ])])
            ->action(fn (array $data) => $this->speichern(function () use ($data): void {
                $ergebnis = $this->ergebnisse()->ergebnisBerichtigen(
                    (int) $data['ergebnis_id'], (string) $data['begruendung'],
                    ['ja' => (int) ($data['praesenz_ja'] ?? 0), 'nein' => (int) ($data['praesenz_nein'] ?? 0), 'enthaltung' => (int) ($data['praesenz_enthaltung'] ?? 0)],
                    ['ja' => (int) ($data['online_ja'] ?? 0), 'nein' => (int) ($data['online_nein'] ?? 0), 'enthaltung' => (int) ($data['online_enthaltung'] ?? 0)],
                    (string) $data['mehrheit'], (bool) ($data['geheim'] ?? false),
                    filled($data['werkzeug_dokument_id'] ?? null) ? (int) $data['werkzeug_dokument_id'] : null,
                    filled($data['stichentscheid'] ?? null) ? (string) $data['stichentscheid'] : null,
                );
                Notification::make()->title('Berichtigt: '.($ergebnis['angenommen'] ? 'angenommen' : ($ergebnis['beschlussfaehig'] ? 'abgelehnt' : 'nicht beschlussfähig')))
                    ->body($ergebnis['text'])->color($ergebnis['angenommen'] ? 'success' : 'warning')->send();
            }));
    }

    /** Nur wenn der Verein den Stichentscheid kennt (Vereinsparameter, Satzung des Beispielvereins). */
    private function stichentscheidAuswahl(): Select
    {
        return Select::make('stichentscheid')->label('Stichentscheid bei Stimmengleichheit')
            ->options(['ja' => 'Versammlungsleitung stimmt mit Ja', 'nein' => 'Versammlungsleitung stimmt mit Nein'])
            ->placeholder('keine Stimmengleichheit')
            ->visible(fn (): bool => $this->ergebnisse()->stichentscheidErlaubt($this->versammlungId()))
            ->erlaeuterung('Nur bei gleich vielen Ja- und Nein-Stimmen und einfacher Mehrheit der abgegebenen Stimmen: Dann entscheidet die Stimme der Versammlungsleitung.');
    }

    private function protokollAction(\Closure $recht, \Closure $hinweis): Action
    {
        return Action::make('protokoll')->label('Protokoll schreiben')->icon('heroicon-o-document-text')
            ->visible(fn (): bool => $this->dienst()->versammlung($this->versammlungId())->status !== 'geplant' && $this->amTag())
            ->disabled($recht)->tooltip($hinweis)->modalSubmitActionLabel('Als neue Fassung speichern')->modalWidth(Dialogbreite::NORMAL)
            ->modalDescription('Der Entwurf stammt aus den erfassten Daten; bitte Beratung und Wortbeiträge ergänzen. Jede Fassung bleibt erhalten, eine Berichtigung braucht eine Begründung. Unterschrieben wird auf Papier (Vorsitz bzw. Stellvertretung).')
            ->vorbelegen(fn (): array => ['text' => ($this->ergebnisse()->protokoll($this->versammlungId())->text ?? null) ?? $this->ergebnisse()->protokollEntwurf($this->versammlungId())])
            ->schema([
                Markdownfeld::make('text')->label('Protokoll')->rows(14)->required(),
                TextInput::make('begruendung')->label('Begründung der Berichtigung')->maxLength(300)
                    ->visible(fn (): bool => $this->ergebnisse()->protokoll($this->versammlungId()) !== null)
                    ->required(fn (): bool => $this->ergebnisse()->protokoll($this->versammlungId()) !== null),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => $this->ergebnisse()->protokollSpeichern($this->versammlungId(), (string) $data['text'], $data['begruendung'] ?? null)));
    }

    private function stimmberechtigtAuswahl(string $name, string $label): Select
    {
        return Select::make($name)->label($label)->required()->searchable()
            ->options(fn (): array => collect($this->dienst()->teilnehmer($this->versammlungId()))->where('stimmberechtigt', true)
                ->mapWithKeys(fn (\stdClass $t): array => [(int) $t->partner_id => (string) $t->name])->all());
    }

    private function antragsliste(): HtmlString
    {
        $zeilen = array_map(function (\stdClass $a): string {
            $stand = ['offen' => 'offen', 'zugelassen' => 'zugelassen', 'abgelehnt' => 'nicht zugelassen'][$a->status] ?? $a->status;

            return '<li><span class="font-medium">'.e($a->titel).'</span> von '.e($a->name).', eingegangen am '.self::tag((string) $a->eingang_am)
                .($a->eingang_am > $a->frist_bis ? ' <span class="text-danger-600">nach Fristende '.self::tag((string) $a->frist_bis).'</span>' : '').': '.$stand
                .($a->begruendung ? ' ('.e($a->begruendung).')' : '').'<br><span class="text-gray-500">'.nl2br(e($a->wortlaut)).'</span></li>';
        }, $this->antraege()->liste($this->versammlungId()));

        return new HtmlString('<ul class="list-disc space-y-1 pl-5 text-sm">'.implode('', $zeilen).'</ul>');
    }

    private function antragAction(\Closure $recht, \Closure $hinweis): Action
    {
        return Action::make('antrag')->label('Antrag erfassen')->icon('heroicon-o-inbox-arrow-down')->color('gray')
            ->visible(fn (): bool => $this->dienst()->versammlung($this->versammlungId())->status !== 'durchgefuehrt')
            ->disabled($recht)->tooltip($hinweis)->modalSubmitActionLabel('Erfassen')
            ->modalDescription(fn (): string => 'Frist für Anträge: '.self::tag($this->antraege()->frist($this->versammlungId())).'.')
            ->schema([
                Auswahlfeld::partner('partner_id', 'Antragsteller')->required(),
                DatePicker::make('eingang_am')->label('Eingegangen am')->required()->default(now()->toDateString())->maxDate(now()),
                TextInput::make('titel')->label('Betreff')->required()->maxLength(200),
                Textarea::make('wortlaut')->label('Wortlaut')->required()->rows(5)->maxLength(5000),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => $this->antraege()->stellen($this->versammlungId(), (int) $data['partner_id'], $data['titel'], $data['wortlaut'], substr((string) $data['eingang_am'], 0, 10))));
    }

    private function antragEntscheidenAction(\Closure $recht, \Closure $hinweis): Action
    {
        $offene = fn (): array => collect($this->antraege()->liste($this->versammlungId()))->where('status', 'offen')->mapWithKeys(fn (\stdClass $a): array => [(int) $a->id => $a->titel.' ('.$a->name.')'])->all();

        return Action::make('antragEntscheiden')->label('Antrag entscheiden')->icon('heroicon-o-check-circle')->color('gray')
            ->visible(fn (): bool => $offene() !== [])
            ->disabled($recht)->tooltip($hinweis)->modalSubmitActionLabel('Speichern')
            ->modalDescription('Zugelassene Anträge kommen vor der Einladung als Punkt auf die Tagesordnung. Danach ist die Tagesordnung fest; der Antrag steht dann in der Akte.')
            ->schema([
                Select::make('antrag')->label('Antrag')->options($offene)->required(),
                Select::make('zulassen')->label('Entscheidung')->options(['ja' => 'zulassen', 'nein' => 'nicht zulassen'])->required()->live(),
                Begruendungsfeld::korrektur(null)->maxLength(1000)->required(fn (Get $get): bool => $get('zulassen') === 'nein')
                    ->erlaeuterung('Nötig beim Nichtzulassen und wenn ein verspäteter Antrag zugelassen wird.'),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => $data['zulassen'] === 'ja'
                ? $this->antraege()->zulassen((int) $data['antrag'], $data['begruendung'] ?? null)
                : $this->antraege()->ablehnen((int) $data['antrag'], (string) $data['begruendung'])));
    }

    private static function tag(string $datum): string
    {
        return Anzeige::datum($datum);
    }

    private function antraege(): Versammlungsantraege
    {
        return app(Versammlungsantraege::class);
    }

    private function laeuft(): bool
    {
        return $this->dienst()->versammlung($this->versammlungId())->status === 'eingeladen';
    }

    private function amTag(): bool
    {
        return $this->dienst()->versammlung($this->versammlungId())->datum <= now()->toDateString();
    }

    private function ergebnisse(): Versammlungsergebnisse
    {
        return app(Versammlungsergebnisse::class);
    }

    private function versammlungId(): int
    {
        return (int) $this->versammlung;
    }

    private function dienst(): Versammlungen
    {
        return app(Versammlungen::class);
    }
}
