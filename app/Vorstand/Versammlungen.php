<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Mitgliederversammlung vorbereiten und die Teilnehmerliste führen (Fachkonzept 14.1, 5.4.9, I71).
 *
 * Eine Versammlung durchläuft geplant → eingeladen → durchgeführt (Migration 2026_12_29_100000). Die
 * Einladung ist eine Aussendung des Zwecks „einladung_mv“, die den Versand je Mitglied nachweist; Fundus
 * prüft vor der Freigabe der Versammlung, dass Termin, Tagesordnung und Frist stimmen. Das belegt die
 * Absendung, nicht den Zugang (14.1).
 *
 * Fristen, Beginn der Frist und Postlaufzeit sind Vereinsparameter (E-24, 5.12); Fundus hält die Frist bei der
 * Einladung fest, damit spätere Änderungen eine alte Einladung nicht rückwirkend ungültig machen.
 *
 * Die Teilnehmerliste ist eine Momentaufnahme zum Stichtag des Stimmrechts: stimmberechtigte Mitglieder und
 * geborene Stimmberechtigte, jede Person einmal (I71, Klasse GeboreneStimmberechtigte). Wer die Versammlung
 * bearbeitet, braucht das Recht „Gremien pflegen“ (Oberfläche).
 */
final class Versammlungen
{
    public const ARTEN = ['ordentlich' => 'ordentliche Versammlung', 'ausserordentlich' => 'außerordentliche Versammlung'];

    public const FORMEN = ['praesenz' => 'Präsenz', 'hybrid' => 'hybrid (Präsenz und online)', 'virtuell' => 'virtuell (nur online)'];

    private const WOCHENTAGE = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];

    public const STATUS = ['geplant' => 'geplant', 'eingeladen' => 'eingeladen', 'durchgefuehrt' => 'durchgeführt'];

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly GeboreneStimmberechtigte $stimmberechtigte,
    ) {}

    /** @return int die ID der neuen Versammlung */
    public function anlegen(string $art, string $datum, string $beginn, string $ort, string $form, ?string $zugangsweg, string $stichtagStimmrecht): int
    {
        $this->felderPruefen($art, $datum, $ort, $form, $stichtagStimmrecht);

        return DB::transaction(function () use ($art, $datum, $beginn, $ort, $form, $zugangsweg, $stichtagStimmrecht): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Versammlung anlegen');

            return (int) DB::table('versammlung')->insertGetId([
                'art' => $art, 'datum' => $datum, 'beginn' => $beginn, 'ort' => trim($ort), 'form' => $form,
                'zugangsweg' => self::leerAlsNull($zugangsweg), 'stichtag_stimmrecht' => $stichtagStimmrecht,
            ]);
        });
    }

    /** Solange nicht eingeladen ist, lässt sich alles ändern; danach lässt es die Datenbank nicht mehr zu. */
    public function aendern(int $id, string $art, string $datum, string $beginn, string $ort, string $form, ?string $zugangsweg, string $stichtagStimmrecht): void
    {
        $this->geplante($id);
        $this->felderPruefen($art, $datum, $ort, $form, $stichtagStimmrecht);

        DB::transaction(function () use ($id, $art, $datum, $beginn, $ort, $form, $zugangsweg, $stichtagStimmrecht): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Versammlung ändern', bezug: "versammlung:{$id}");
            DB::table('versammlung')->where('id', $id)->update([
                'art' => $art, 'datum' => $datum, 'beginn' => $beginn, 'ort' => trim($ort), 'form' => $form,
                'zugangsweg' => self::leerAlsNull($zugangsweg), 'stichtag_stimmrecht' => $stichtagStimmrecht,
            ]);
        });
    }

    /** Eine Versammlung ohne Einladung darf weg; jede mit Einladung bleibt (Trigger). */
    public function loeschen(int $id): void
    {
        $this->geplante($id);
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Geplante Versammlung löschen', bezug: "versammlung:{$id}");
            DB::table('versammlung_top')->where('versammlung_id', $id)->delete();
            DB::table('versammlung')->where('id', $id)->delete();
        });
    }

    /** @return int die ID des neuen Tagesordnungspunkts; er kommt ans Ende */
    public function topHinzufuegen(int $versammlungId, string $titel, ?string $beschreibung = null): int
    {
        $this->geplante($versammlungId);
        if (trim($titel) === '') {
            throw new \DomainException('Bitte einen Titel für den Tagesordnungspunkt angeben.');
        }

        return DB::transaction(function () use ($versammlungId, $titel, $beschreibung): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Tagesordnungspunkt hinzufügen', bezug: "versammlung:{$versammlungId}");
            // Gleichzeitiges Hinzufügen: die Zeile der Versammlung sperren, sonst bekämen zwei Punkte dieselbe Nummer
            DB::table('versammlung')->where('id', $versammlungId)->lockForUpdate()->value('id');
            $nummer = (int) DB::table('versammlung_top')->where('versammlung_id', $versammlungId)->max('nummer') + 1;

            return (int) DB::table('versammlung_top')->insertGetId([
                'versammlung_id' => $versammlungId, 'nummer' => $nummer, 'titel' => trim($titel), 'beschreibung' => self::leerAlsNull($beschreibung),
            ]);
        });
    }

    public function topAendern(int $topId, string $titel, ?string $beschreibung): void
    {
        if (trim($titel) === '') {
            throw new \DomainException('Bitte einen Titel für den Tagesordnungspunkt angeben.');
        }
        $top = DB::table('versammlung_top')->where('id', $topId)->first() ?? throw new \DomainException('Diesen Tagesordnungspunkt gibt es nicht.');
        $this->geplante((int) $top->versammlung_id);

        DB::transaction(function () use ($topId, $titel, $beschreibung, $top): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Tagesordnungspunkt ändern', bezug: "versammlung:{$top->versammlung_id}");
            DB::table('versammlung_top')->where('id', $topId)->update(['titel' => trim($titel), 'beschreibung' => self::leerAlsNull($beschreibung)]);
        });
    }

    /** Punkt entfernen; die folgenden rücken auf, damit die Nummern lückenlos bleiben. */
    public function topEntfernen(int $topId): void
    {
        $top = DB::table('versammlung_top')->where('id', $topId)->first() ?? throw new \DomainException('Diesen Tagesordnungspunkt gibt es nicht.');
        $this->geplante((int) $top->versammlung_id);

        DB::transaction(function () use ($topId, $top): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Tagesordnungspunkt entfernen', bezug: "versammlung:{$top->versammlung_id}");
            DB::table('versammlung_top')->where('id', $topId)->delete();
            // Zweistufig, weil die Nummer je Versammlung eindeutig ist und eine Zeile nach der anderen geprüft wird
            DB::update('update versammlung_top set nummer = nummer + 100000 where versammlung_id = ? and nummer > ?', [$top->versammlung_id, $top->nummer]);
            DB::update('update versammlung_top set nummer = nummer - 100001 where versammlung_id = ? and nummer > 100000', [$top->versammlung_id]);
        });
    }

    /**
     * Die ganze Tagesordnung auf einmal setzen (Reihenfolge = Nummer). Das ersetzt die bisherige, solange nicht
     * eingeladen ist; so genügt in der Oberfläche eine Liste, die man bearbeitet.
     *
     * @param  list<array{titel: string, beschreibung?: string|null}>  $punkte
     */
    public function tagesordnungSetzen(int $versammlungId, array $punkte): void
    {
        $this->geplante($versammlungId);
        foreach ($punkte as $punkt) {
            if (trim($punkt['titel']) === '') {
                throw new \DomainException('Jeder Tagesordnungspunkt braucht einen Titel.');
            }
        }

        DB::transaction(function () use ($versammlungId, $punkte): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Tagesordnung setzen', bezug: "versammlung:{$versammlungId}");
            DB::table('versammlung_top')->where('versammlung_id', $versammlungId)->delete();
            foreach ($punkte as $i => $punkt) {
                DB::table('versammlung_top')->insert([
                    'versammlung_id' => $versammlungId, 'nummer' => $i + 1, 'titel' => trim($punkt['titel']),
                    'beschreibung' => self::leerAlsNull($punkt['beschreibung'] ?? null),
                ]);
            }
        });
    }

    /**
     * Prüft, ob die Einladung freigegeben werden kann. Fehler verhindern die Freigabe, Hinweise nicht.
     *
     * @return array{fehler: list<string>, hinweise: list<string>, spaetestens_am: ?string}
     */
    public function pruefen(int $id, ?int $aussendungId): array
    {
        $v = $this->versammlung($id);
        $fehler = [];
        $hinweise = [];
        $spaetestens = null;

        if ($v->status !== 'geplant') {
            $fehler[] = 'Zu dieser Versammlung ist schon eingeladen.';
        }
        if (! DB::table('versammlung_top')->where('versammlung_id', $id)->exists()) {
            $fehler[] = 'Ohne Tagesordnung kann die Einladung nicht freigegeben werden (laut Satzung).';
        }
        if ($v->form !== 'praesenz' && trim((string) $v->zugangsweg) === '') {
            $fehler[] = 'Bei hybrider oder virtueller Teilnahme gehört der Zugangsweg in die Einladung.';
        }
        if ($aussendungId === null) {
            $fehler[] = 'Bitte die Aussendung der Einladung wählen.';

            return ['fehler' => $fehler, 'hinweise' => $hinweise, 'spaetestens_am' => null];
        }

        $a = DB::table('aussendung')->where('id', $aussendungId)->first();
        if ($a === null || $a->zweck !== 'einladung_mv') {
            $fehler[] = 'Die Aussendung gibt es nicht oder hat nicht den Zweck „Einladung zur Mitgliederversammlung“.';

            return ['fehler' => $fehler, 'hinweise' => $hinweise, 'spaetestens_am' => null];
        }
        if (! DB::table('aussendung')->where('id', $aussendungId)->where('entscheidung', 'freigegeben')->exists()) {
            $fehler[] = 'Die Aussendung ist noch nicht freigegeben; ohne Freigabe ist nichts versendet.';
        }
        if ($a->versammlung_id !== null && (int) $a->versammlung_id !== $id) {
            $fehler[] = 'Die Aussendung bezieht sich auf eine andere Versammlung; ihre Platzhalter (Ort, Zeit, Tagesordnung) stimmen nicht mit dieser überein.';
        }
        if (DB::table('versammlung')->where('aussendung_id', $aussendungId)->where('id', '<>', $id)->exists()) {
            $fehler[] = 'Diese Aussendung gehört schon zu einer anderen Versammlung.';
        }

        [$tage, $beginn, $postlauf] = $this->fristwerte((string) $a->versandtag);
        $briefe = (int) DB::table('aussendung_empfaenger')->where('aussendung_id', $aussendungId)->where('kanal', 'brief')->whereNull('herausgenommen_grund')->count();
        // Läuft die Frist ab Zugang, kommt bei Briefen die Postlaufzeit dazu (14.1)
        $zugang = CarbonImmutable::parse((string) $a->versandtag)->addDays($beginn === 'zugang' && $briefe > 0 ? $postlauf : 0);
        $spaetestens = CarbonImmutable::parse((string) $v->datum)->subDays($tage)->toDateString();
        if ($zugang->toDateString() > $spaetestens) {
            $fehler[] = sprintf(
                'Die Frist von %d Tagen ist nicht eingehalten: Versandtag %s%s, die Einladung hätte spätestens am %s zugehen müssen.',
                $tage, Anzeige::datum((string) $a->versandtag),
                $zugang->toDateString() !== (string) $a->versandtag ? ' plus Postlaufzeit' : '',
                Anzeige::datum($spaetestens),
            );
        }

        // Alle stimmberechtigten Mitglieder sollen die Einladung bekommen (14.1)
        $ohne = $this->ohneEinladung($aussendungId, (string) $v->stichtag_stimmrecht);
        if ($ohne !== []) {
            $hinweise[] = count($ohne).' stimmberechtigte Person(en) stehen nicht oder ohne Versandweg in der Aussendung: '.implode(', ', array_slice($ohne, 0, 5)).(count($ohne) > 5 ? ' …' : '').'. Bitte einzeln prüfen, zum Beispiel per Brief nachladen.';
        }

        return ['fehler' => $fehler, 'hinweise' => $hinweise, 'spaetestens_am' => $spaetestens];
    }

    /** Einladung festhalten: ab jetzt ändert sich ihr Inhalt nicht mehr. */
    public function einladen(int $id, int $aussendungId): void
    {
        $ergebnis = $this->pruefen($id, $aussendungId);
        if ($ergebnis['fehler'] !== []) {
            throw new \DomainException(implode(' ', $ergebnis['fehler']));
        }
        $versandtag = (string) DB::table('aussendung')->where('id', $aussendungId)->value('versandtag');
        [$tage, $beginn] = $this->fristwerte($versandtag);

        DB::transaction(function () use ($id, $aussendungId, $tage, $beginn): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Einladung zur Versammlung festhalten', bezug: "versammlung:{$id}");
            DB::table('versammlung')->where('id', $id)->update([
                'status' => 'eingeladen', 'aussendung_id' => $aussendungId, 'einladungsfrist_tage' => $tage,
                'einladungsfrist_beginn' => $beginn, 'eingeladen_am' => now(), 'eingeladen_von' => Auth::id(),
            ]);
        });
    }

    /**
     * Teilnehmerliste als Momentaufnahme zum Stichtag erzeugen. Das geht einmal, wenn der Stichtag erreicht ist.
     *
     * @return int Zahl der Personen auf der Liste
     */
    public function teilnehmerlisteErzeugen(int $id): int
    {
        $v = $this->versammlung($id);
        if ($v->status !== 'eingeladen') {
            throw new \DomainException('Die Teilnehmerliste gibt es erst nach der Einladung.');
        }
        if ($v->stichtag_stimmrecht > now()->toDateString()) {
            throw new \DomainException('Der Stichtag des Stimmrechts ('.Anzeige::datum((string) $v->stichtag_stimmrecht).') ist noch nicht erreicht.');
        }
        if (DB::table('versammlung_teilnahme')->where('versammlung_id', $id)->where('stimmberechtigt', true)->exists()) {
            throw new \DomainException('Die Teilnehmerliste ist schon erzeugt und bleibt als Momentaufnahme bestehen.');
        }
        $personen = $this->stimmberechtigte->stimmberechtigte((string) $v->stichtag_stimmrecht);
        if ($personen === []) {
            throw new \DomainException('Am Stichtag ist niemand stimmberechtigt.');
        }

        return DB::transaction(function () use ($id, $personen): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Teilnehmerliste erzeugen', bezug: "versammlung:{$id}");
            $vorhanden = DB::table('versammlung_teilnahme')->where('versammlung_id', $id)->pluck('partner_id')->map(fn ($p): int => (int) $p)->all();
            // Wer sich im Portal angemeldet hat (und nicht wieder abgemeldet), behält den Zeitpunkt der Anmeldung
            $angemeldet = DB::table('versammlung_anmeldung')->where('versammlung_id', $id)->whereNull('abgemeldet_am')->pluck('angemeldet_am', 'partner_id');
            $zeilen = [];
            foreach ($personen as $p) {
                // Wer schon als Gast auf der Liste steht, bekommt sein Stimmrecht nicht nachträglich: Man löscht den Gast und erzeugt neu
                if (in_array($p['partner_id'], $vorhanden, true)) {
                    throw new \DomainException("{$p['name']} steht schon als Gast auf der Liste. Bitte den Gast entfernen und die Liste neu erzeugen.");
                }
                $zeilen[] = ['versammlung_id' => $id, 'partner_id' => $p['partner_id'], 'stimmberechtigt' => true, 'grund' => implode(', ', $p['gruende']),
                    'angemeldet_am' => $angemeldet[$p['partner_id']] ?? null];
            }
            foreach (array_chunk($zeilen, 500) as $teil) {
                DB::table('versammlung_teilnahme')->insert($teil);
            }

            return count($zeilen);
        });
    }

    /** Gast ohne Stimme (Gäste, Protokollführung, Referenten). */
    public function gastHinzufuegen(int $id, int $partnerId, string $grund): void
    {
        $v = $this->versammlung($id);
        if ($v->status === 'durchgefuehrt') {
            throw new \DomainException('Die Versammlung ist durchgeführt; die Liste ändert sich nicht mehr.');
        }
        if (trim($grund) === '') {
            throw new \DomainException('Bitte angeben, in welcher Rolle die Person teilnimmt, zum Beispiel „Gast“.');
        }
        if (! DB::table('partner')->where('id', $partnerId)->exists()) {
            throw new \DomainException('Diesen Partner gibt es nicht.');
        }
        if (DB::table('versammlung_teilnahme')->where('versammlung_id', $id)->where('partner_id', $partnerId)->exists()) {
            throw new \DomainException('Die Person steht schon auf der Teilnehmerliste.');
        }

        DB::transaction(function () use ($id, $partnerId, $grund): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Gast zur Teilnehmerliste', bezug: "versammlung:{$id}");
            DB::table('versammlung_teilnahme')->insert(['versammlung_id' => $id, 'partner_id' => $partnerId, 'stimmberechtigt' => false, 'grund' => trim($grund)]);
        });
    }

    public function gastEntfernen(int $teilnahmeId): void
    {
        $zeile = DB::table('versammlung_teilnahme')->where('id', $teilnahmeId)->first() ?? throw new \DomainException('Diesen Eintrag gibt es nicht.');
        if ($zeile->stimmberechtigt) {
            throw new \DomainException('Eine stimmberechtigte Person bleibt auf der Liste (Momentaufnahme zum Stichtag).');
        }
        DB::transaction(function () use ($teilnahmeId, $zeile): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Gast von der Teilnehmerliste entfernen', bezug: "versammlung:{$zeile->versammlung_id}");
            DB::table('versammlung_teilnahme')->where('id', $teilnahmeId)->delete();
        });
    }

    /**
     * Anwesenheit am Tag vermerken (Liste zum Abhaken). null nimmt den Vermerk zurück.
     */
    public function anwesenheitVermerken(int $teilnahmeId, ?string $anwesenheit): void
    {
        $zeile = DB::table('versammlung_teilnahme')->where('id', $teilnahmeId)->first() ?? throw new \DomainException('Diesen Eintrag gibt es nicht.');
        $v = $this->versammlung((int) $zeile->versammlung_id);
        if ($v->status !== 'eingeladen') {
            throw new \DomainException('Anwesenheit lässt sich nur bei einer Versammlung vermerken, zu der eingeladen wurde und die noch nicht abgeschlossen ist.');
        }
        if ($v->datum > now()->toDateString()) {
            throw new \DomainException('Die Anwesenheit wird am Tag der Versammlung vermerkt, nicht vorher.');
        }
        if ($anwesenheit !== null && ! in_array($anwesenheit, ['praesenz', 'online'], true)) {
            throw new \InvalidArgumentException("Unbekannte Anwesenheit: {$anwesenheit}");
        }
        if ($anwesenheit === 'online' && $v->form === 'praesenz') {
            throw new \DomainException('Diese Versammlung hat keine Online-Teilnahme.');
        }
        if ($anwesenheit === 'praesenz' && $v->form === 'virtuell') {
            throw new \DomainException('Diese Versammlung findet nur online statt.');
        }

        DB::transaction(function () use ($teilnahmeId, $anwesenheit, $zeile): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Anwesenheit vermerken', bezug: "versammlung:{$zeile->versammlung_id}");
            DB::table('versammlung_teilnahme')->where('id', $teilnahmeId)->update(['anwesenheit' => $anwesenheit, 'vermerkt_von' => $anwesenheit === null ? null : Auth::id()]);
        });
    }

    /** Die Versammlung ist vorbei: Liste und Einladung bleiben, wie sie waren. */
    public function abschliessen(int $id): void
    {
        $v = $this->versammlung($id);
        if ($v->status !== 'eingeladen') {
            throw new \DomainException('Nur eine Versammlung, zu der eingeladen wurde, lässt sich abschließen.');
        }
        if ($v->datum > now()->toDateString()) {
            throw new \DomainException('Die Versammlung hat noch nicht stattgefunden.');
        }
        if (! DB::table('versammlung_teilnahme')->where('versammlung_id', $id)->exists()) {
            throw new \DomainException('Ohne Teilnehmerliste lässt sich die Versammlung nicht abschließen.');
        }
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Versammlung abschließen', bezug: "versammlung:{$id}");
            DB::table('versammlung')->where('id', $id)->update(['status' => 'durchgefuehrt', 'durchgefuehrt_am' => now()]);
        });
    }

    /**
     * Zahlen zur Teilnehmerliste.
     *
     * @return array{stimmberechtigt: int, anwesend_stimmberechtigt: int, praesenz: int, online: int, gaeste: int}
     */
    public function zahlen(int $id): array
    {
        $z = DB::selectOne(
            "select count(*) filter (where stimmberechtigt) as stimm,
                    count(*) filter (where stimmberechtigt and anwesenheit is not null) as stimm_da,
                    count(*) filter (where stimmberechtigt and anwesenheit = 'praesenz') as praesenz,
                    count(*) filter (where stimmberechtigt and anwesenheit = 'online') as online,
                    count(*) filter (where not stimmberechtigt) as gaeste
               from versammlung_teilnahme where versammlung_id = ?",
            [$id],
        );

        return [
            'stimmberechtigt' => (int) $z->stimm, 'anwesend_stimmberechtigt' => (int) $z->stimm_da,
            'praesenz' => (int) $z->praesenz, 'online' => (int) $z->online, 'gaeste' => (int) $z->gaeste,
        ];
    }

    /**
     * Versammlungen, auf die sich eine Einladung beziehen kann (noch nicht durchgeführt), für eine Auswahlliste.
     *
     * @return array<int, string> ID => „ordentliche Versammlung am 30.06.2026, Aula“
     */
    public function fuerEinladung(): array
    {
        $auswahl = [];
        foreach (DB::table('versammlung')->where('status', '<>', 'durchgefuehrt')->orderBy('datum')->get() as $v) {
            $auswahl[(int) $v->id] = (self::ARTEN[$v->art] ?? $v->art).' am '.Anzeige::datum((string) $v->datum).', '.$v->ort;
        }

        return $auswahl;
    }

    /**
     * Werte der Platzhalter der Einladung (Platzhalter::JE_ZWECK['einladung_mv']): Ort, Zeit, Form, Zugangsweg
     * und Tagesordnung dieser Versammlung.
     *
     * @return array<string, string>
     */
    public function platzhalter(int $id): array
    {
        $v = $this->versammlung($id);
        $punkte = array_map(
            fn (\stdClass $t): string => "TOP {$t->nummer}: {$t->titel}".($t->beschreibung === null ? '' : " – {$t->beschreibung}"),
            $this->tagesordnung($id),
        );

        return [
            'versammlung_art' => self::ARTEN[$v->art] ?? (string) $v->art,
            'versammlung_datum' => self::WOCHENTAGE[CarbonImmutable::parse((string) $v->datum)->dayOfWeekIso - 1].', '.Anzeige::datum((string) $v->datum),
            'versammlung_beginn' => substr((string) $v->beginn, 0, 5).' Uhr',
            'versammlung_ort' => (string) $v->ort,
            'versammlung_form' => self::FORMEN[$v->form] ?? (string) $v->form,
            'versammlung_zugang' => (string) ($v->zugangsweg ?? ''),
            'tagesordnung' => implode("\n", $punkte),
        ];
    }

    public function versammlung(int $id): \stdClass
    {
        return DB::table('versammlung')->where('id', $id)->first() ?? throw new \DomainException('Diese Versammlung gibt es nicht.');
    }

    /**
     * Teilnehmerliste mit Namen zum Tag der Versammlung.
     *
     * @return list<\stdClass> id, partner_id, name, stimmberechtigt, grund, anwesenheit, angemeldet_am
     */
    public function teilnehmer(int $id): array
    {
        $v = $this->versammlung($id);

        return array_values(DB::select(
            "select t.id, t.partner_id, t.stimmberechtigt, t.grund, t.anwesenheit, t.angemeldet_am,
                    coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = t.partner_id and n.gueltig @> ?::date),
                             (select o.name from organisationsname o where o.partner_id = t.partner_id and o.gueltig @> ?::date)) as name
               from versammlung_teilnahme t where t.versammlung_id = ?
              order by not t.stimmberechtigt, name",
            [$v->datum, $v->datum, $id],
        ));
    }

    /** @return list<\stdClass> */
    public function tagesordnung(int $id): array
    {
        return array_values(DB::table('versammlung_top')->where('versammlung_id', $id)->orderBy('nummer')->get()->all());
    }

    /**
     * Aussendungen, die für eine Einladung in Frage kommen: Zweck „Einladung zur Mitgliederversammlung“,
     * noch keiner Versammlung zugeordnet.
     *
     * @return array<int, string> ID => Titel mit Versandtag
     */
    public function einladungsaussendungen(): array
    {
        $auswahl = [];
        foreach (DB::select(
            "select a.id, a.titel, a.versandtag from aussendung a
              where a.zweck = 'einladung_mv' and not exists (select 1 from versammlung v where v.aussendung_id = a.id)
              order by a.versandtag desc, a.id desc",
        ) as $a) {
            $auswahl[(int) $a->id] = $a->titel.' (Versand '.Anzeige::datum((string) $a->versandtag).')';
        }

        return $auswahl;
    }

    /**
     * Wer am Stichtag stimmberechtigtes Mitglied ist, aber keinen Versandweg in der Aussendung hat.
     *
     * @return list<string> Namen
     */
    private function ohneEinladung(int $aussendungId, string $stichtag): array
    {
        $ohne = [];
        // Herausgenommene (11.3) sind nicht eingeladen
        $versandweg = DB::table('aussendung_empfaenger')->where('aussendung_id', $aussendungId)->whereNotNull('kanal')->whereNull('herausgenommen_grund')->pluck('partner_id')->map(fn ($p): int => (int) $p)->flip();
        foreach ($this->stimmberechtigte->stimmberechtigte($stichtag) as $p) {
            if (! in_array('Mitglied', $p['gruende'], true) || $versandweg->has($p['partner_id'])) {
                continue;
            }
            $ohne[] = $p['name'];
        }

        return $ohne;
    }

    /** @return array{0: int, 1: string, 2: int} Frist in Tagen, Beginn (absendung|zugang), Postlaufzeit in Tagen */
    private function fristwerte(string $stichtag): array
    {
        $beginn = (string) $this->parameter->wert('versammlung.einladungsfrist_beginn', $stichtag) === 'ab Zugang' ? 'zugang' : 'absendung';

        return [
            (int) $this->parameter->wert('versammlung.einladungsfrist_tage', $stichtag),
            $beginn,
            (int) $this->parameter->wert('versammlung.postlaufzeit_tage', $stichtag),
        ];
    }

    private function felderPruefen(string $art, string $datum, string $ort, string $form, string $stichtag): void
    {
        if (! array_key_exists($art, self::ARTEN)) {
            throw new \InvalidArgumentException("Unbekannte Art: {$art}");
        }
        if (! array_key_exists($form, self::FORMEN)) {
            throw new \InvalidArgumentException("Unbekannte Form: {$form}");
        }
        if (trim($ort) === '') {
            throw new \DomainException('Bitte den Ort angeben.');
        }
        if ($form === 'virtuell' && ! $this->parameter->wert('versammlung.virtuell_zulaessig', now()->toDateString())) {
            throw new \DomainException('Eine rein virtuelle Versammlung braucht eine Grundlage in der Satzung oder einen Beschluss; sie ist in den Vereinsparametern nicht freigeschaltet (§ 32 Abs. 2 BGB).');
        }
        if ($datum < now()->toDateString()) {
            throw new \DomainException('Der Termin liegt in der Vergangenheit.');
        }
        if ($stichtag > $datum) {
            throw new \DomainException('Der Stichtag des Stimmrechts liegt nach dem Termin der Versammlung.');
        }
    }

    private function geplante(int $id): \stdClass
    {
        $v = $this->versammlung($id);
        if ($v->status !== 'geplant') {
            throw new \DomainException('Nach der Einladung ändert sich die Versammlung nicht mehr; eine Änderung braucht eine neue Einladung.');
        }
        // Ist die Einladung mit Platzhaltern schon freigegeben, stehen Ort, Zeit und Tagesordnung in den Nachrichten
        if (DB::table('aussendung as a')->where('a.versammlung_id', $id)->where('a.entscheidung', 'freigegeben')->exists()) {
            throw new \DomainException('Die Einladung zu dieser Versammlung ist schon freigegeben; Ort, Zeit und Tagesordnung stehen in den Nachrichten und ändern sich nicht mehr. Bitte die Versammlung bestätigen oder eine neue anlegen.');
        }

        return $v;
    }

    private static function leerAlsNull(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : trim($text);
    }
}
