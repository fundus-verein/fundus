<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Beitraege\Beitragskorrekturen;
use App\Beitraege\NachAustritt;
use App\Filament\Anlassfelder;
use App\Filament\Begruendungsfeld;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Rechtehinweis;
use App\Kommunikation\AndererWeg;
use App\Kommunikation\Anlaesse;
use App\Kommunikation\Anlassnachrichten;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Merkmale\Merkmalswerte;
use App\Mitglieder\Ausschlussverfahren;
use App\Mitglieder\Beendigungsgrund;
use App\Mitglieder\Kuendigungsbestaetigungen;
use App\Mitglieder\Kuendigungseingang;
use App\Mitglieder\Kuendigungsrechner;
use App\Mitglieder\Mitgliederauskunft;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Status;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Gremienart;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Mitgliedschaft in der Partneransicht: aufnehmen und die Schritte des Lebenszyklus
 * (Fachkonzept 6.2). Ein Schritt ist eine Action mit dem Argument `schritt`; welche Schritte
 * angeboten werden, hängt vom heutigen Status ab. Ob ein Schritt fachlich geht, entscheidet
 * trotzdem Mitgliederverwaltung (z. B. bei Daten in der Zukunft) und meldet es verständlich.
 *
 * Erwartet in der Seite: $partner, regelnBeachten() über speichern(). Ohne Recht sind die Knöpfe ausgegraut (App\Filament\Rechtehinweis).
 */
trait Mitgliedschaftsschritte
{
    /** Schritt => [Beschriftung, Symbol, Farbe, erlaubt bei diesen Status (heute)] */
    private const SCHRITTE = [
        'annehmen' => ['Annehmen', 'heroicon-o-check', 'success', ['beantragt']],
        'ablehnen' => ['Ablehnen', 'heroicon-o-x-mark', 'danger', ['beantragt']],
        'ruhen' => ['Ruhen lassen', 'heroicon-o-pause', 'gray', ['aktiv']],
        'reaktivieren' => ['Wieder aktiv', 'heroicon-o-play', 'success', ['ruhend']],
        'art' => ['Mitgliedsart wechseln', 'heroicon-o-arrows-right-left', 'gray', ['beantragt', 'aktiv', 'ruhend']],
        'eintritt' => ['Eintritt ändern', 'heroicon-o-calendar', 'gray', ['aktiv', 'ruhend', 'beendet']],
        'kuendigen' => ['Kündigung erfassen', 'heroicon-o-envelope-open', 'danger', ['aktiv', 'ruhend']],
        'kuendigen_gj' => ['Kündigen zum GJ-Ende', 'heroicon-o-calendar-days', 'danger', ['aktiv', 'ruhend']],
        'verstorben' => ['Tod erfassen', 'heroicon-o-minus-circle', 'danger', ['beantragt', 'aktiv', 'ruhend']],
        'streichen' => ['Streichen', 'heroicon-o-no-symbol', 'danger', ['aktiv', 'ruhend']],
        // Ausschlussverfahren (6.2, I54): welcher Schritt dran ist, sagt ausschlussSchritt()
        'ausschluss_einleiten' => ['Ausschluss einleiten', 'heroicon-o-scale', 'gray', ['aktiv', 'ruhend']],
        'ausschluss_anhoeren' => ['Anhörung festhalten', 'heroicon-o-chat-bubble-left-right', 'gray', ['aktiv', 'ruhend']],
        'ausschluss_beschliessen' => ['Ausschluss beschließen', 'heroicon-o-scale', 'danger', ['aktiv', 'ruhend']],
        'ausschluss_einstellen' => ['Verfahren einstellen', 'heroicon-o-x-mark', 'gray', ['aktiv', 'ruhend', 'beendet']],
        'berufung_einlegen' => ['Berufung erfassen', 'heroicon-o-arrow-up-circle', 'gray', ['aktiv', 'ruhend', 'beendet']],
        'berufung_entscheiden' => ['Berufung entscheiden', 'heroicon-o-scale', 'gray', ['aktiv', 'ruhend', 'beendet']],
        // Nur mit erfasster Kündigung (23.11.2026); welche Mitgliedschaft das betrifft, sagt schrittSichtbar()
        'zuruecknehmen' => ['Kündigung zurücknehmen', 'heroicon-o-arrow-uturn-left', 'gray', ['aktiv', 'ruhend', 'beendet']],
        'bestaetigt' => ['Bestätigung anders erledigt', 'heroicon-o-check-circle', 'gray', ['aktiv', 'ruhend']],
    ];

    /** Schritte, die bei einer Beendigung Beitrag und Mandat gleich mit beenden können (23.11.2026) */
    private const array BEENDEN = ['kuendigen', 'kuendigen_gj', 'verstorben', 'streichen', 'ausschluss_beschliessen'];

    /**
     * Daten für den Abschnitt „Mitgliedschaften“ der Ansicht.
     *
     * @return list<array<string, mixed>>
     */
    protected function mitgliedschaften(): array
    {
        $liste = app(Mitgliederauskunft::class)->mitgliedschaften((int) $this->partner);
        foreach ($liste as &$m) {
            $heute = app(Mitgliederauskunft::class)->statusAm($m['id'], now()->toDateString());
            $m['heute'] = $heute;
            // Für Kopfzeile und Abschnitt: „aktiv/gekündigt“ statt grün „aktiv“ (6.2)
            $m['anzeige'] = app(Mitgliederauskunft::class)->statusanzeigeAm($m['id'], now()->toDateString());
            // Freie Merkmale „für Mitgliedschaften“ (5.4.1), nur die, deren Recht die Person hat
            $m['merkmale'] = app(Merkmalswerte::class)->fuerMitgliedschaft($m['id'], $this->tag());
            // Ausschlussverfahren mit Begründung, Einstellung und Berufung (6.2)
            $m['ausschluss'] = app(Ausschlussverfahren::class)->verlauf($m['id']);
            $m['schritte'] = array_values(array_filter(array_keys(self::SCHRITTE), fn (string $schritt): bool => $this->schrittSichtbar($m['id'], $schritt)));
        }

        return $liste;
    }

    /**
     * Wird der Schritt bei dieser Mitgliedschaft angezeigt? Die meisten nur bei passendem Status heute. Die beiden
     * Kündigen-Knöpfe stehen immer da und sind ausgegraut, wenn sie nicht gehen (23.11.2026), damit man sieht,
     * warum: schon gekündigt, beendet, noch beantragt.
     */
    private function schrittSichtbar(int $mitgliedschaftId, string $schritt): bool
    {
        $heute = app(Mitgliederauskunft::class)->statusAm($mitgliedschaftId, now()->toDateString());

        return match ($schritt) {
            'kuendigen', 'kuendigen_gj' => $heute !== null,
            'zuruecknehmen' => app(Mitgliederverwaltung::class)->kuendigung($mitgliedschaftId) !== null,
            'bestaetigt' => app(Mitgliederauskunft::class)->statusanzeigeAm($mitgliedschaftId, now()->toDateString())?->gekuendigt() === true,
            'streichen' => $heute !== null && in_array($heute->value, self::SCHRITTE[$schritt][3], true)
                && app(Vereinsparameter::class)->wert('mitgliedschaft.streichung_erlaubt', now()->toDateString()) === true,
            'ausschluss_einleiten', 'ausschluss_anhoeren', 'ausschluss_beschliessen', 'ausschluss_einstellen', 'berufung_einlegen', 'berufung_entscheiden' => $heute !== null
                && in_array($heute->value, self::SCHRITTE[$schritt][3], true) && $this->ausschlussSchritt($mitgliedschaftId, $schritt),
            default => $heute !== null && in_array($heute->value, self::SCHRITTE[$schritt][3], true),
        };
    }

    /** Ist dieser Schritt des Ausschlussverfahrens dran? */
    private function ausschlussSchritt(int $mitgliedschaftId, string $schritt): bool
    {
        $v = app(Ausschlussverfahren::class)->aktuell($mitgliedschaftId);
        $laeuft = $v !== null && $v->beschluss_id === null;

        return match ($schritt) {
            'ausschluss_einleiten' => ! $laeuft,
            'ausschluss_anhoeren' => $laeuft && $v->anhoerung_am === null,
            'ausschluss_beschliessen' => $laeuft && $v->anhoerung_am !== null,
            'ausschluss_einstellen' => $laeuft,
            'berufung_einlegen' => $v !== null && ! $laeuft && $v->berufung_am === null && app(Ausschlussverfahren::class)->berufungsfrist($v) !== null,
            'berufung_entscheiden' => $v !== null && $v->berufung_am !== null && $v->berufung_ergebnis === null,
            default => false,
        };
    }

    /**
     * Warum ein angezeigter Schritt gerade nicht geht (Knopf ausgegraut, Grund im Tooltip), oder null. Fachlich prüft
     * trotzdem Mitgliederverwaltung; das hier verhindert nur den Klick, der sicher scheitert.
     */
    private function schrittGesperrt(int $mitgliedschaftId, string $schritt): ?string
    {
        $tag = now()->toDateString();
        $auskunft = app(Mitgliederauskunft::class);
        if (in_array($schritt, ['kuendigen', 'kuendigen_gj'], true)) {
            $heute = $auskunft->statusAm($mitgliedschaftId, $tag);
            if ($heute === null || ! in_array($heute, [Status::Aktiv, Status::Ruhend], true)) {
                return 'Die Mitgliedschaft ist heute '.($heute?->bezeichnung() ?? 'noch nicht begonnen').'.';
            }
            $kuendigung = app(Mitgliederverwaltung::class)->kuendigung($mitgliedschaftId);
            if ($auskunft->statusanzeigeAm($mitgliedschaftId, $tag)?->gekuendigt() === true && $kuendigung !== null) {
                return 'Schon gekündigt: Mitglied bis einschließlich '.Anzeige::datum($kuendigung->ab.' -1 day')
                    .'. Ein anderes Datum: erst „Kündigung zurücknehmen“.';
            }
        }
        if ($schritt === 'bestaetigt' && ($v = app(Kuendigungsbestaetigungen::class)->vermerk($mitgliedschaftId)) !== null) {
            return 'Schon vermerkt: '.AndererWeg::from($v->weg)->bezeichnung().' am '.Anzeige::datum($v->am).'.';
        }

        return null;
    }

    public function mitgliedschaftAufnehmenAction(): Action
    {
        return Action::make('mitgliedschaftAufnehmen')->label('Mitgliedschaft aufnehmen')->icon('heroicon-o-identification')
            ->recht(Recht::MitgliedAendern)
            // Höchstens eine laufende Mitgliedschaft je Partner (Backlog 13, die Datenbank prüft es ohnehin): ausgegraut mit Grund
            ->disabled(fn (): bool => Rechtehinweis::fehlt(Recht::MitgliedAendern)() || $this->laufendeMitgliedschaft() !== null)
            ->tooltip(fn (): ?string => Rechtehinweis::hinweis(Recht::MitgliedAendern)()
                ?? ($this->laufendeMitgliedschaft() === null ? null : 'Schon Mitglied (Nr. '.$this->laufendeMitgliedschaft().'). Je Partner gibt es nur eine laufende Mitgliedschaft.'))
            ->modalDescription('Aufnahmedatum = Beginn der Mitgliedschaft. Die Mitgliedsnummer vergibt Fundus.')
            ->schema([
                Gueltigkeitsfelder::ab('Aufnahme ab')->default(now()->toDateString()),
                Select::make('mitgliedsart')->label('Mitgliedsart')->required()
                    ->options(fn (): array => app(Mitgliedsarten::class)->auswahl(now()->toDateString()))
                    ->default(fn (): ?int => count($a = app(Mitgliedsarten::class)->auswahl(now()->toDateString())) === 1 ? array_key_first($a) : null)
                    ->erlaeuterung('Neue Arten im Reiter „Mitgliedsarten“.'),
                Toggle::make('nur_beantragt')->label('Erst als Antrag erfassen (später annehmen oder ablehnen)'),
                TextInput::make('bezug')->label('Bezug (optional)')->placeholder('z. B. Aufnahmeantrag vom 12.03.2026')->maxLength(200),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => app(Mitgliederverwaltung::class)->aufnehmen(
                (int) $this->partner, $data['ab'], (int) $data['mitgliedsart'], (bool) ($data['nur_beantragt'] ?? false), bezug: $data['bezug'] ?? null,
            )));
    }

    /** Nummer der Mitgliedschaft, die heute läuft oder später beginnt (beantragt, aktiv, ruhend), oder null */
    private function laufendeMitgliedschaft(): ?string
    {
        foreach (app(Mitgliederauskunft::class)->mitgliedschaften((int) $this->partner) as $m) {
            $letzte = $m['status'][count($m['status']) - 1] ?? null;
            if ($letzte !== null && Status::from($letzte->status)->laufend()) {
                return $m['nummer'];
            }
            $heute = app(Mitgliederauskunft::class)->statusAm($m['id'], now()->toDateString());
            if ($heute?->laufend() === true) {
                return $m['nummer'];
            }
        }

        return null;
    }

    /** Kommunikationszweck der Bestätigung nach einer Kündigung */
    private const string BESTAETIGUNG = 'kuendigungsbestaetigung';

    /** Ein Schritt im Lebenszyklus. Argumente: mitgliedschaft (ID), schritt (Schlüssel aus SCHRITTE) */
    public function schrittAction(): Action
    {
        return Action::make('schritt')->button()->size('sm')
            ->label(fn (array $arguments): string => self::SCHRITTE[$arguments['schritt']][0])
            ->icon(fn (array $arguments): string => self::SCHRITTE[$arguments['schritt']][1])
            ->color(fn (array $arguments): string => self::SCHRITTE[$arguments['schritt']][2])
            ->recht(Recht::MitgliedAendern)
            ->disabled(fn (array $arguments): bool => Rechtehinweis::fehlt(Recht::MitgliedAendern)()
                || $this->schrittGesperrt((int) $arguments['mitgliedschaft'], (string) $arguments['schritt']) !== null)
            ->tooltip(fn (array $arguments): ?string => Rechtehinweis::hinweis(Recht::MitgliedAendern)()
                ?? $this->schrittGesperrt((int) $arguments['mitgliedschaft'], (string) $arguments['schritt']))
            ->modalHeading(fn (array $arguments): string => self::SCHRITTE[$arguments['schritt']][0])
            ->modalDescription(fn (array $arguments): ?string => match ($arguments['schritt']) {
                'kuendigen' => 'Laut Satzung: '.app(Kuendigungsrechner::class)->regel(now()->toDateString())
                    .'. Fundus schlägt das Austrittsdatum aus dem Eingangsdatum vor.',
                'verstorben' => 'Die Mitgliedschaft endet mit dem Todestag. Das Sterbedatum bitte auch beim Partner unter „Personendaten“ eintragen.',
                'streichen' => 'Nur wie in der Satzung vorgesehen, z. B. nach Mahnung. Der Bezug ist Pflicht.',
                'ausschluss_einleiten' => 'Erster Schritt: Begründung und Frist zur Anhörung. Die Mitgliedschaft läuft weiter. Das Mitglied bitte schriftlich anhören.',
                'ausschluss_beschliessen' => 'Braucht einen Beschluss nach der Anhörung. Die Mitgliedschaft endet, Berufung bleibt möglich, wenn die Satzung sie vorsieht.',
                'ausschluss_anhoeren' => ($v = app(Ausschlussverfahren::class)->aktuell((int) $arguments['mitgliedschaft'])) === null ? null
                    : 'Frist bis '.Anzeige::datum((string) $v->anhoerung_bis).'. Ohne Stellungnahme erst danach.',
                'berufung_einlegen' => 'Die Mitgliedschaft bleibt beendet und trägt den Vermerk „Berufung offen“, bis die Mitgliederversammlung entschieden hat.',
                'kuendigen_gj' => self::kuendigungZumJahresende(now()->toDateString())['hinweis'],
                'zuruecknehmen' => 'Für eine Kündigung, die das Mitglied zurücknimmt oder die beim falschen Mitglied erfasst wurde. Die Mitgliedschaft läuft dann weiter, '
                    .'als wäre nie gekündigt worden; das Änderungsprotokoll behält beides. Beitrag und Mandat, die mit der Kündigung beendet wurden, laufen wieder.',
                'bestaetigt' => 'Die Kündigungsbestätigung ging nicht über Fundus hinaus, sondern auf anderem Weg. Danach fällt die Kündigung aus „Kündigung ohne Bestätigung“.',
                'eintritt' => 'Für ein falsch erfasstes Eintrittsdatum, auch rückwirkend nach vorne. Der bisherige Zeitraum bleibt im Änderungsprotokoll. '
                    .'Ändern sich dadurch schon erhobene Beiträge, erscheint das unter „Beitrag geändert“.',
                default => null,
            })
            ->schema(fn (array $arguments): array => [...$this->schrittFormular($arguments['schritt'], (int) $arguments['mitgliedschaft']), ...$this->folgenFeld($arguments)])
            ->vorbelegen(fn (array $arguments): array => $arguments['schritt'] === 'eintritt'
                ? ['ab' => app(Mitgliederauskunft::class)->eintritt((int) $arguments['mitgliedschaft']) ?? now()->toDateString()]
                // Ein vorgegebener Tag kommt z. B. aus dem Beitragslauf-Assistenten (Mitgliedsart fehlt ab Jahresbeginn)
                : array_filter(['ab' => $arguments['ab'] ?? null]) + match ($arguments['schritt']) {
                    'kuendigen', 'kuendigen_gj' => (isset($arguments['dokument']) ? self::ausDokument((int) $arguments['dokument']) : []) + ['bestaetigung' => self::bestaetigungMoeglich() && app(Anlaesse::class)->vorbelegt('kuendigung')],
                    'annehmen' => ['nachricht' => app(Anlaesse::class)->vorbelegt('antrag_angenommen')],
                    'ablehnen' => ['nachricht' => app(Anlaesse::class)->vorbelegt('antrag_abgelehnt')],
                    'streichen' => Anlassfelder::vorbelegt('streichung'),
                    'ausschluss_beschliessen' => Anlassfelder::vorbelegt('ausschluss'),
                    default => [],
                })
            ->action(function (array $data, array $arguments): void {
                $id = (int) $arguments['mitgliedschaft'];
                $v = app(Mitgliederverwaltung::class);
                $kommentar = $data['kommentar'] ?? null;
                if ($arguments['schritt'] === 'kuendigen' && ! $this->regelnBeachten(fn () => self::eingangPruefen($arguments, (string) $data['eingang_am'], $kommentar))) {
                    return;
                }
                $gespeichert = $this->regelnBeachten(fn () => match ($arguments['schritt']) {
                    'annehmen' => $v->annehmen($id, $data['ab'], $kommentar),
                    'ablehnen' => $v->ablehnen($id, $data['ab'], $data['bezug'] ?? null, $kommentar),
                    'ruhen' => $v->ruhenLassen($id, $data['ab'], $data['bezug'] ?? null, $kommentar),
                    'reaktivieren' => $v->reaktivieren($id, $data['ab'], $kommentar),
                    'art' => $v->artWechseln($id, $data['ab'], (int) $data['mitgliedsart'], kommentar: $kommentar),
                    'eintritt' => $v->eintrittVerlegen($id, $data['ab'], (string) $kommentar),
                    'kuendigen' => $v->kuendigen($id, $data['eingang_am'], $data['beendet_ab'] ?? null, $data['bezug'] ?? null, $kommentar, (bool) ($data['folgen'] ?? false)),
                    'verstorben' => $v->verstorben($id, $data['sterbedatum'], $data['bezug'] ?? null, $kommentar, (bool) ($data['folgen'] ?? false)),
                    'streichen' => $v->streichen($id, $data['ab'], (string) ($data['bezug'] ?? ''), $kommentar, (bool) ($data['folgen'] ?? false)),
                    'kuendigen_gj' => $v->kuendigenZumGeschaeftsjahresende($id, now()->toDateString(), $data['bezug'] ?? null, $kommentar, (bool) ($data['folgen'] ?? false)),
                    'ausschluss_einleiten' => app(Ausschlussverfahren::class)->einleiten($id, $data['ab'], (string) $data['begruendung'], $data['anhoerung_bis']),
                    'ausschluss_anhoeren' => app(Ausschlussverfahren::class)->anhoeren($id, $data['am'], $data['stellungnahme'] ?? null),
                    'ausschluss_beschliessen' => app(Ausschlussverfahren::class)->beschliessen($id, (int) $data['beschluss'], $data['ab'], $kommentar, (bool) ($data['folgen'] ?? false)),
                    'ausschluss_einstellen' => app(Ausschlussverfahren::class)->einstellen($id, $data['am'], (string) $data['grund']),
                    'berufung_einlegen' => app(Ausschlussverfahren::class)->berufungEinlegen($id, $data['am'], $kommentar),
                    'berufung_entscheiden' => app(Ausschlussverfahren::class)->berufungEntscheiden($id, $data['ergebnis'] === 'aufgehoben', (int) $data['beschluss'], (string) $kommentar),
                    'zuruecknehmen' => $v->kuendigungZuruecknehmen($id, (string) $kommentar),
                    'bestaetigt' => app(Kuendigungsbestaetigungen::class)->andersErledigt($id, AndererWeg::from((string) $data['weg']), (string) $data['am'], $kommentar),
                    default => throw new \InvalidArgumentException('Unbekannter Schritt: '.$arguments['schritt']),
                });
                if (! $gespeichert) {
                    return;
                }
                Notification::make()->success()->title('Gespeichert')->send();
                if (in_array($arguments['schritt'], ['zuruecknehmen', 'bestaetigt'], true)) {
                    return;
                }
                if ($arguments['schritt'] === 'streichen') {
                    Anlassfelder::nachSpeichern('streichung', $data, fn (): array => app(Anlassnachrichten::class)->streichung((int) auth()->id(), (int) $this->partner),
                        'Die Mitteilung über die Streichung liegt im Ausgang.');

                    return;
                }
                if ($arguments['schritt'] === 'ausschluss_beschliessen') {
                    Anlassfelder::nachSpeichern('ausschluss', $data, fn (): array => app(Anlassnachrichten::class)->ausschluss((int) auth()->id(), (int) $this->partner),
                        'Die Mitteilung über den Ausschluss liegt im Ausgang.');

                    return;
                }
                // Schon erhobener Beitrag, der nach der Kündigung nicht mehr geschuldet ist (5.12.2026): gleich hier
                // klären, danach weiter mit der Bestätigung. Ohne Recht für die Beitragsklärung bleibt der Fall in der Liste.
                if (in_array($arguments['schritt'], ['kuendigen', 'kuendigen_gj'], true) && ($fall = $this->beitragsfall($id)) !== null) {
                    $this->replaceMountedAction('beitragKlaeren', ['mitgliedschaft' => $id, 'beitragsart' => $fall['beitragsart_id'], 'jahr' => $fall['beitragsjahr'],
                        'bestaetigung' => (bool) ($data['bestaetigung'] ?? false), 'dokument' => $arguments['dokument'] ?? null]);

                    return;
                }
                $this->anlassNachricht($arguments['schritt'], $data, isset($arguments['dokument']) ? (int) $arguments['dokument'] : null);
            });
    }

    /**
     * Erster Klärungsfall des Beitrags dieser Mitgliedschaft mit niedrigerem neuem Betrag (Fachkonzept 7.6), wenn die
     * angemeldete Person Beiträge klären darf
     *
     * @return array{beitragsart_id: int, beitragsjahr: int, ist: string, soll: string, differenz: string, beitragsart: string}|null
     */
    private function beitragsfall(int $mitgliedschaftId): ?array
    {
        if (! Gate::allows(Recht::KassenbuchBuchen->value)) {
            return null;
        }

        return app(Kuendigungseingang::class)->beitragsfall($mitgliedschaftId);
    }

    /**
     * Beitrag nach der Kündigung klären (5.12.2026): Erstattung oder Verzicht wie in „Beitrag geändert“, danach die
     * Kündigungsbestätigung. „Später“ lässt den Fall in der Liste. Argumente: mitgliedschaft, beitragsart, jahr, bestaetigung, dokument.
     */
    public function beitragKlaerenAction(): Action
    {
        $fall = fn (array $arguments): ?array => app(Beitragskorrekturen::class)->fall((int) $arguments['mitgliedschaft'], (int) $arguments['beitragsart'], (int) $arguments['jahr']);

        return Action::make('beitragKlaeren')->recht(Recht::KassenbuchBuchen)
            ->modalHeading(fn (array $arguments): string => 'Beitrag '.$arguments['jahr'].' schon erhoben')
            ->modalDescription(fn (array $arguments): string => ($f = $fall($arguments)) === null ? 'Der Fall ist inzwischen geklärt.'
                : 'Erhoben '.Anzeige::euro($f['ist']).', nach der Kündigung geschuldet '.Anzeige::euro($f['soll']).'. Eine Erstattung schreibt den Unterschied gut; '
                    .'was schon bezahlt ist, steht danach als Guthaben bereit (Beiträge › Guthaben, Rückzahlung).')
            ->schema(fn (array $arguments): array => [
                Radio::make('entscheidung')->label('Entscheidung')->required()
                    ->options(['erstattung' => 'Erstatten'.(($f = $fall($arguments)) === null ? '' : ' ('.Anzeige::euro(ltrim($f['differenz'], '-')).')'),
                        'verzicht' => 'Verzicht, es bleibt beim erhobenen Betrag', 'spaeter' => 'Später klären (bleibt unter „Beitrag geändert“)']),
                Begruendungsfeld::korrektur(null, 'grund')->required(fn (Get $get): bool => $get('entscheidung') !== 'spaeter')
                    ->visible(fn (Get $get): bool => $get('entscheidung') !== 'spaeter'),
            ])
            ->vorbelegen(['entscheidung' => 'erstattung', 'grund' => 'Kündigung'])
            ->modalSubmitActionLabel('Weiter')
            ->action(function (array $data, array $arguments) use ($fall): void {
                $f = $fall($arguments);
                if ($f !== null && $data['entscheidung'] !== 'spaeter') {
                    $ok = $this->regelnBeachten(fn () => app(Beitragskorrekturen::class)->entscheiden((int) auth()->id(), (int) $arguments['mitgliedschaft'],
                        (int) $arguments['beitragsart'], (int) $arguments['jahr'], (string) $data['entscheidung'], (string) $data['grund'], $f['differenz']));
                    if (! $ok) {
                        return;
                    }
                    Notification::make()->success()->title(Beitragskorrekturen::ENTSCHEIDUNGEN[(string) $data['entscheidung']].' vermerkt')->send();
                }
                $this->anlassNachricht('kuendigen', ['bestaetigung' => $arguments['bestaetigung'] ?? false],
                    isset($arguments['dokument']) ? (int) $arguments['dokument'] : null);
            });
    }

    /**
     * Nachricht zum Schritt laut Anlass (Vereinsparameter, 23.11.2026, Backlog 17): Begrüßung beim Annehmen,
     * Mitteilung beim Ablehnen, Kündigungsbestätigung beim Kündigen. Alles landet im Ausgang; nur die Kündigung mit
     * Häkchen öffnet wie bisher den Dialog zum Bearbeiten.
     *
     * @param  array<string, mixed>  $data
     */
    private function anlassNachricht(string $schritt, array $data, ?int $dokument = null): void
    {
        $anlaesse = app(Anlaesse::class);
        $nachrichten = app(Anlassnachrichten::class);
        $userId = (int) auth()->id();
        $ergebnis = match (true) {
            $schritt === 'annehmen' && $anlaesse->gewuenscht('antrag_angenommen', (bool) ($data['nachricht'] ?? false)) => $nachrichten->begruessung($userId, (int) $this->partner),
            $schritt === 'ablehnen' && $anlaesse->gewuenscht('antrag_abgelehnt', (bool) ($data['nachricht'] ?? false)) => $nachrichten->ablehnung($userId, (int) $this->partner),
            in_array($schritt, ['kuendigen', 'kuendigen_gj'], true) && $anlaesse->automatisch('kuendigung') => $nachrichten->kuendigungsbestaetigung($userId, (int) $this->partner,
                eingangsmailId: $dokument === null ? null : $this->beantwortbareMail($dokument, (int) $this->partner)),
            default => null,
        };
        if (in_array($schritt, ['kuendigen', 'kuendigen_gj'], true) && $anlaesse->haekchen('kuendigung') && ($data['bestaetigung'] ?? false)) {
            $this->kuendigungBestaetigen($dokument);

            return;
        }
        if ($ergebnis === null) {
            return;
        }
        if ($ergebnis['hinweis'] !== null) {
            Notification::make()->warning()->title($ergebnis['hinweis'])->persistent()->send();
        } else {
            Notification::make()->success()->title(match ($schritt) {
                'annehmen' => 'Die Begrüßung liegt im Ausgang'.($ergebnis['angekuendigt'] ? ' und gilt nach der Freigabe als Vorabankündigung.' : '.'),
                'ablehnen' => 'Die Mitteilung über die Ablehnung liegt im Ausgang.',
                default => 'Die Kündigungsbestätigung liegt im Ausgang.',
            })->send();
        }
    }

    /**
     * Nach dem Erfassen der Kündigung gleich die Bestätigung schreiben (20.11.2026): Der Mail- oder
     * Brief-Dialog öffnet sich mit der Vorlage „Kündigungsbestätigung“; {{mitglied_bis}} nennt jetzt den
     * gerade erfassten letzten Tag. Den Kanal wählt Fundus wie bei jeder Nachricht dieses Zwecks (Kanalwahl);
     * gibt es dafür keine Vorlage oder keinen Weg, nimmt es den anderen Kanal.
     */
    private function kuendigungBestaetigen(?int $dokument = null): void
    {
        $partner = (int) $this->partner;
        $heute = now()->toDateString();
        $dienst = app(PersoenlicheNachrichten::class);
        // Kam die Kündigung per Mail, antwortet die Bestätigung darauf (5.12.2026): „Re: …“ im selben Faden
        $mail = $dokument === null ? null : $this->beantwortbareMail($dokument, $partner);
        if ($mail !== null && $dienst->vorlageFuer('email', self::BESTAETIGUNG) !== null
            && $dienst->weg($partner, 'email', $heute, self::BESTAETIGUNG)->wirdVersendet()) {
            $this->replaceMountedAction('mailBeantworten', ['mail' => $mail, 'zweck' => self::BESTAETIGUNG]);

            return;
        }
        $bevorzugt = app(Kanalwahl::class)->fuer($partner, self::BESTAETIGUNG, $heute)->kanal;
        $grund = null;
        foreach (array_unique(array_filter([$bevorzugt === 'portal' ? null : $bevorzugt, 'email', 'brief'])) as $kanal) {
            if ($dienst->vorlageFuer($kanal, self::BESTAETIGUNG) === null) {
                $grund ??= 'Es gibt keine Vorlage „Kündigungsbestätigung“ (Post & Dokumente › Texte › Mustertexte)';

                continue;
            }
            $weg = $dienst->weg($partner, $kanal, $heute, self::BESTAETIGUNG);
            if ($weg->wirdVersendet()) {
                $this->replaceMountedAction($kanal === 'email' ? 'mailSchreiben' : 'briefSchreiben', ['zweck' => self::BESTAETIGUNG]);

                return;
            }
            $grund = 'Kein Weg für die Bestätigung: '.$weg->ausgeschlossen;
        }
        Notification::make()->warning()->title('Kündigungsbestätigung nicht geöffnet')->body($grund.'.')->send();
    }

    /**
     * Häkchen „Beitrag und Mandat zum Austritt beenden“ bei Kündigung, Tod und Streichung (23.11.2026, 6.2):
     * vorbelegt; nennt, was betroffen ist. Ohne Beitragsvereinbarung und Mandat gibt es nichts zu beenden, dann fehlt es.
     *
     * @param  array<string, mixed>  $arguments
     * @return list<Field>
     */
    private function folgenFeld(array $arguments): array
    {
        if (! in_array($arguments['schritt'], self::BEENDEN, true)) {
            return [];
        }
        $vorschau = app(NachAustritt::class)->folgenVorschau((int) $arguments['mitgliedschaft'], now()->toDateString());
        if ($vorschau['vereinbarungen'] === [] && $vorschau['mandate'] === []) {
            return [];
        }
        $teile = array_filter([
            $vorschau['vereinbarungen'] === [] ? null : 'Beitrag „'.implode('“, „', $vorschau['vereinbarungen']).'“ endet zum Austritt',
            $vorschau['mandate'] === [] ? null : 'Lastschriftmandat '.implode(', ', $vorschau['mandate']).' wird ab dem Austritt widerrufen',
        ]);

        return [Toggle::make('folgen')->label('Beitrag und Lastschriftmandat zum Austritt beenden')->default(true)
            ->erlaeuterung(implode('; ', $teile).'. Ein Mandat, das noch ein anderes laufendes Mitglied braucht, bleibt. Ohne Häkchen erscheint es später in „Nach Austritt noch aktiv“.')];
    }

    /** Die Eingangsmail zu einem .eml-Dokument, wenn sie diesem Partner bestätigt zugeordnet und noch nicht beantwortet ist */
    private function beantwortbareMail(int $dokumentId, int $partnerId): ?int
    {
        return Kuendigungseingang::beantwortbareMail($dokumentId, $partnerId);
    }

    /**
     * Vorbelegung aus dem Kündigungsschreiben (11.8): Für die Frist zählt sein Eingangsdatum (I37).
     *
     * @return array<string, string>
     */
    private static function ausDokument(int $dokumentId): array
    {
        $d = DB::table('dokument')->where('id', $dokumentId)->where('dokumentklasse', 'kuendigung')->first();
        if ($d === null) {
            return [];
        }
        $eingang = substr((string) $d->eingangsdatum, 0, 10);

        // beendet_ab ist der erste Tag ohne Mitgliedschaft: Das Feld zeigt beim Füllen selbst den Vortag an
        // (Gueltigkeitsfelder::letzterTag). Vorher einmal mehr verschoben, stand dort ein Tag zu früh, und „Absenden“
        // scheiterte an der Satzungsfrist (gefunden 5.12.2026).
        return ['eingang_am' => $eingang, 'bezug' => mb_substr((string) $d->titel, 0, 200), 'beendet_ab' => app(Kuendigungsrechner::class)->beendetAb($eingang)];
    }

    /**
     * Ein anderes Eingangsdatum als das des Dokuments nur mit Begründung (I37)
     *
     * @param  array<string, mixed>  $arguments
     */
    private static function eingangPruefen(array $arguments, string $eingang, ?string $kommentar): void
    {
        $soll = isset($arguments['dokument']) ? (self::ausDokument((int) $arguments['dokument'])['eingang_am'] ?? null) : null;
        if ($soll !== null && $soll !== substr($eingang, 0, 10) && blank($kommentar)) {
            throw new \DomainException('Das Schreiben ging am '.Anzeige::datum($soll).' ein. Ein anderes Eingangsdatum bitte begründen.');
        }
    }

    /** @return list<Field|Html> */
    private function schrittFormular(string $schritt, int $mitgliedschaftId): array
    {
        $heute = now()->toDateString();
        $ab = Gueltigkeitsfelder::ab('Ab')->default($heute);
        $bezug = TextInput::make('bezug')->label('Bezug (optional)')->maxLength(200);
        $kommentar = Gueltigkeitsfelder::anlass();

        return match ($schritt) {
            'annehmen' => [$ab->label('Aufgenommen ab'), $kommentar, ...Anlassfelder::felder('antrag_angenommen', 'nachricht', 'Begrüßung erzeugen',
                'Begrüßung nach der Vorlage „Begrüßung“; nennt ein vorhandenes SEPA-Mandat und, wenn schon ein Jahresbeitrag darüber läuft, Betrag und Termin.',
                app(Anlassnachrichten::class)->nichtMoeglich(Anlassnachrichten::BEGRUESSUNG))],
            'ablehnen' => [$ab, $bezug, $kommentar, ...Anlassfelder::felder('antrag_abgelehnt', 'nachricht', 'Mitteilung an den Antragsteller erzeugen',
                'Mitteilung nach der Vorlage „Ablehnung des Aufnahmeantrags“.', app(Anlassnachrichten::class)->nichtMoeglich(Anlassnachrichten::ABLEHNUNG))],
            'eintritt' => [
                $ab->label('Eintritt am')->erlaeuterung('Erster Tag als aktives Mitglied. Früher oder später als bisher erfasst.'),
                $kommentar->label('Begründung')->required()->placeholder('z. B. laut Aufnahmeantrag vom 01.03.2026'),
            ],
            'ruhen' => [$ab, $bezug, $kommentar],
            'reaktivieren' => [$ab, $kommentar],
            'art' => [
                $ab,
                Select::make('mitgliedsart')->label('Neue Mitgliedsart')->required()
                    ->options(fn (): array => app(Mitgliedsarten::class)->auswahl($heute)),
                $kommentar,
            ],
            'kuendigen' => [
                DatePicker::make('eingang_am')->label('Kündigung eingegangen am')->required()->default($heute)->live()
                    ->afterStateUpdated(fn (?string $state, Set $set) => $set('beendet_ab', $state === null ? null
                        : Gueltigkeitsfelder::verschoben(app(Kuendigungsrechner::class)->beendetAb($state), -1))),
                // Eingabe wie überall beim Beenden: letzter Tag mit Mitgliedschaft; in $data['beendet_ab'] steht der erste Tag ohne
                Gueltigkeitsfelder::letzterTag('Mitglied bis einschließlich', 'beendet_ab')
                    ->default(fn (): string => app(Kuendigungsrechner::class)->beendetAb($heute))
                    ->erlaeuterung(fn (Get $get): string => 'Vorschlag laut Satzung'.(
                        $get('eingang_am') ? ': bis einschließlich '.Anzeige::datum(app(Kuendigungsrechner::class)->beendetAb($get('eingang_am')).' -1 day') : ''
                    ).'. Ein früheres Datum braucht einen Kommentar.'),
                $bezug->placeholder('z. B. Brief vom 10.09.2026'),
                Gueltigkeitsfelder::anlass(beenden: true, feld: 'beendet_ab'),
                ...self::bestaetigungSchreiben(),
            ],
            'verstorben' => [
                DatePicker::make('sterbedatum')->label('Sterbedatum')->required()->maxDate($heute)->live(onBlur: true),
                $bezug->placeholder('z. B. Mitteilung der Tochter vom …'),
                Gueltigkeitsfelder::anlass(beenden: true, feld: 'sterbedatum'),
            ],
            'streichen' => [$ab, $bezug->label('Bezug')->required()->placeholder('z. B. Mahnung vom 01.03.2026'), $kommentar,
                ...Anlassfelder::fuerZweck('streichung', Anlassnachrichten::STREICHUNG, 'Mitteilung an das Mitglied erzeugen',
                    'Mitteilung nach der Vorlage „Mitteilung über die Streichung“ mit dem letzten Tag der Mitgliedschaft.')],
            'ausschluss_einleiten' => [
                $ab->label('Eingeleitet am'),
                Begruendungsfeld::grund(null, 'begruendung', 'Begründung')->rows(4)->maxLength(4000),
                DatePicker::make('anhoerung_bis')->label('Anhörung bis')->required()->default(app(Ausschlussverfahren::class)->anhoerungsfrist($heute)),
            ],
            'ausschluss_anhoeren' => [
                DatePicker::make('am')->label('Am')->required()->default($heute)->maxDate($heute),
                Textarea::make('stellungnahme')->label('Stellungnahme des Mitglieds')->rows(4)->maxLength(4000)
                    ->erlaeuterung('Leer lassen, wenn sich das Mitglied bis zum Fristende nicht geäußert hat.'),
            ],
            'ausschluss_beschliessen' => [
                $this->ausschlussBeschluss($mitgliedschaftId),
                $ab->label('Erster Tag ohne Mitgliedschaft'), $kommentar,
                ...Anlassfelder::fuerZweck('ausschluss', Anlassnachrichten::AUSSCHLUSS, 'Mitteilung an das Mitglied erzeugen',
                    'Mitteilung nach der Vorlage „Mitteilung über den Ausschluss“ mit der Begründung.')],
            'ausschluss_einstellen' => [
                DatePicker::make('am')->label('Eingestellt am')->required()->default($heute)->maxDate($heute),
                TextInput::make('grund')->label('Grund')->required()->maxLength(500),
            ],
            'berufung_einlegen' => [
                DatePicker::make('am')->label('Berufung eingegangen am')->required()->default($heute)->maxDate($heute), $kommentar,
            ],
            'berufung_entscheiden' => [
                Select::make('ergebnis')->label('Entscheidung')->required()->options(['bestaetigt' => 'Ausschluss bestätigt', 'aufgehoben' => 'Ausschluss aufgehoben, Mitgliedschaft läuft weiter']),
                $this->ausschlussBeschluss($mitgliedschaftId),
                $kommentar->label('Begründung')->required(),
            ],
            // Eingang heute, Austritt zum GJ-Ende, immer ohne Pflichtkommentar (9.12.2026); reicht die Frist nicht,
            // vermerkt Mitgliederverwaltung::kuendigen() das selbst im Protokoll
            'kuendigen_gj' => [
                $bezug->placeholder('z. B. E-Mail vom '.date('d.m.Y')),
                $kommentar->label('Kommentar (optional)'),
                ...self::bestaetigungSchreiben(),
            ],
            'zuruecknehmen' => [$kommentar->label('Begründung')->required()->placeholder('z. B. Mitglied nimmt die Kündigung per Mail vom 23.11.2026 zurück')],
            'bestaetigt' => [
                Select::make('weg')->label('Bestätigt')->required()->options(AndererWeg::auswahl()),
                DatePicker::make('am')->label('Am')->required()->default($heute)->maxDate($heute),
                $kommentar,
            ],
            default => throw new \InvalidArgumentException("Unbekannter Schritt: {$schritt}"),
        };
    }

    /** Beschlüsse, die zum Schritt passen: des zuständigen Organs nach der Anhörung, bei einer Berufung der Mitgliederversammlung */
    private function ausschlussBeschluss(int $mitgliedschaftId): Select
    {
        $dienst = app(Ausschlussverfahren::class);
        $v = $dienst->aktuell($mitgliedschaftId);
        $optionen = match (true) {
            $v === null => [],
            $v->beschluss_id === null => $v->anhoerung_am === null ? [] : $dienst->beschlussauswahl($dienst->organ((string) $v->eingeleitet_am), (string) $v->anhoerung_am),
            default => $v->berufung_am === null ? [] : $dienst->beschlussauswahl(Gremienart::Mitgliederversammlung, (string) $v->berufung_am),
        };

        return Select::make('beschluss')->label('Beschluss')->required()->options($optionen)->searchable()
            ->erlaeuterung($optionen === [] ? 'Noch kein passender Beschluss. Erst unter Vorstand › Beschlüsse erfassen.' : 'Beschluss des zuständigen Organs.');
    }

    private static function bestaetigungMoeglich(): bool
    {
        return DB::table('vorlage_je_kanal')->where('zweck', self::BESTAETIGUNG)->exists();
    }

    /**
     * Kündigungsbestätigung laut Anlass „kuendigung“ (23.11.2026): bei „anbieten“/„vorschlagen“ der Haken
     * „Danach Kündigungsbestätigung schreiben“, bei „automatisch“ ein Hinweis, bei „aus“ nichts.
     *
     * @return list<Field|Html>
     */
    private static function bestaetigungSchreiben(): array
    {
        $vorlage = self::bestaetigungMoeglich();
        $anlaesse = app(Anlaesse::class);
        if ($anlaesse->automatisch('kuendigung')) {
            return [Html::make('<div class="fu-hinweis">'.e($vorlage
                ? 'Die Kündigungsbestätigung kommt nach dem Speichern aus der Vorlage automatisch in den Ausgang; dort lässt sie sich vor der Freigabe ansehen oder verwerfen.'
                : 'Keine automatische Kündigungsbestätigung: Es fehlt die Vorlage „Kündigungsbestätigung“ (Post & Dokumente › Texte › Mustertexte übernehmen).').'</div>')];
        }
        if (! $anlaesse->haekchen('kuendigung')) {
            return [];
        }

        return [Toggle::make('bestaetigung')->label('Danach Kündigungsbestätigung schreiben')
            ->disabled(! $vorlage)
            ->erlaeuterung($vorlage
                ? 'Öffnet nach dem Speichern Mail oder Brief mit der Vorlage „Kündigungsbestätigung“, zum Prüfen und Ändern vor dem Senden.'
                : 'Dafür fehlt die Vorlage „Kündigungsbestätigung“ (Post & Dokumente › Texte › Mustertexte übernehmen).')];
    }

    /** Für die Ansicht: Statuszeile lesbar machen */
    public static function statusText(\stdClass $z): string
    {
        $text = Status::from($z->status)->bezeichnung();
        if ($z->beendigungsgrund !== null) {
            $text .= ' ('.Beendigungsgrund::from($z->beendigungsgrund)->bezeichnung()
                .($z->eingang_am === null ? '' : ', eingegangen am '.Anzeige::datum($z->eingang_am))
                .($z->berufung_offen ? ', Berufung offen' : '').')';
        }

        return $text;
    }

    /**
     * Was „Kündigen zum GJ-Ende“ heute bedeutet: Austritt zum Ende des laufenden Geschäftsjahres,
     * und ob die Kündigungsfrist laut Satzung dafür reicht. Reicht sie nicht, sagt der Hinweis das
     * offen, statt den Austritt still ins nächste Jahr zu schieben.
     *
     * @return array{beendetAb: string, fristReicht: bool, hinweis: string}
     */
    private static function kuendigungZumJahresende(string $heute): array
    {
        $rechner = app(Kuendigungsrechner::class);
        $beendetAb = $rechner->geschaeftsjahresende($heute);
        $laut = $rechner->beendetAb($heute);
        $bis = fn (string $erster): string => Anzeige::datum($erster.' -1 day');
        $fristReicht = $laut <= $beendetAb;

        $hinweis = 'Kündigung mit Eingang heute ('.Anzeige::datum($heute).'). Mitglied bis einschließlich '.$bis($beendetAb).'.';
        if (! $fristReicht) {
            $hinweis .= ' Achtung: Laut Satzung ('.$rechner->regel($heute).') wäre das erst zum '.$bis($laut)
                .' möglich. Der Austritt gilt trotzdem zum '.$bis($beendetAb).'; Fundus vermerkt das im Änderungsprotokoll.';
        }

        return ['beendetAb' => $beendetAb, 'fristReicht' => $fristReicht, 'hinweis' => $hinweis];
    }
}
