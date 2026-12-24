<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Kassenbuch\Betrag;
use App\Models\Partner;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use App\Zugang\Rechtspruefung;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Beitragslauf mit Sollstellung (Fachkonzept 7.4): erzeugt für ein Beitragsjahr und eine
 * Beitragsart die Forderungen aller aktiven Mitgliedschaften.
 *
 * Die Vorschau ist eine vollständige Soll-Liste: Jede Mitgliedschaft, die im Beitragsjahr an
 * mindestens einem Tag aktiv ist, steht genau einmal in genau einer Gruppe (Lastschrift,
 * Überweisung, bar, beitragsfrei, zahlt über anderes Mitglied, Problemfall). Die Gruppen ergeben
 * zusammen die Abstimmsumme (I66). Die Vorschau speichert nichts und lässt sich beliebig oft neu
 * rechnen; erst ausfuehren() schreibt den Lauf, die Momentaufnahme je Mitglied und die
 * Forderungen, alles unveränderlich.
 *
 * Gerechnet wird mit den Daten, die am Stichtag gelten: am Beginn des Beitragsjahres oder, bei
 * Eintritt im Jahr, am ersten aktiven Tag. Eine Änderung der Vereinbarung im laufenden Jahr wirkt
 * also ab dem nächsten Beitragsjahr (7.2). Ausnahme: Zahlweise und Mandat gelten am (ersten)
 * Fälligkeitstag, damit ein im Laufe des Jahres erteiltes Mandat den Beitrag dieses Jahres einzieht.
 *
 * Regeln, in dieser Reihenfolge:
 *   - Mitgliedsart nicht beitragspflichtig, oder Befreiung mit Grund: beitragsfrei.
 *   - Keine Mitgliedsart, keine Vereinbarung oder kein Beitragssatz: Problemfall ohne Forderung.
 *   - Vereinbarter Betrag unter dem Mindestbeitrag (I28), Lastschrift ohne aktives Mandat am
 *     Fälligkeitstag (I6): Problemfall, die Forderung entsteht trotzdem. Die Vereinbarung gilt,
 *     und die Schuld besteht auch ohne Mandat; geklärt wird der Zahlweg.
 *   - Zahlt ein anderer Partner (Familie, Firma): eigene Gruppe, er ist der Schuldner.
 *   - Eintritt im Jahr: anteilig laut Vereinsparameter (voll, monatsanteilig, ab Folgequartal).
 *   - Rhythmus: Der Jahresbetrag wird auf die Zeiträume verteilt, auf den Cent; ein Rest geht an
 *     den letzten Zeitraum. Zeiträume, die vor dem Eintritt enden, entfallen.
 *   - Fälligkeit: Beginn des Zeitraums plus die Monate laut Vereinsparameter, höchstens bis in den
 *     letzten Monat des Zeitraums und nie vor dem Eintritt.
 *
 * @phpstan-type Plan array{von: string, bis: string, betrag: string, faellig_am: string, bezeichnung: string}
 * @phpstan-type Position array{mitgliedschaft_id: int, mitgliedsnummer: int, partner_id: int, name: string|null, gruppe: string,
 *     stichtag: string, mitgliedsart_id: int|null, mitgliedsart: string|null, beitragsvereinbarung_id: int|null,
 *     vereinbarter_betrag: string|null, mindestbetrag: string|null, jahresbetrag: string|null, rhythmus: string|null,
 *     zahlweise: string|null, schuldner_partner_id: int|null, schuldner: string|null, sepa_mandat_id: int|null,
 *     mandatsreferenz: string|null, mandatsstand: string|null, befreiungsgrund: string|null, hinweise: list<string>, probleme: list<string>, forderungen: list<Plan>}
 * @phpstan-type Vorschau array{beitragsart_id: int, beitragsjahr: int, von: string, bis: string, parameter: array{'beitrag.modell': mixed, 'beitrag.anteilig_bei_eintritt': mixed, 'beitrag.faelligkeit_monate': int, 'verein.geschaeftsjahr_beginn': string, 'beitrag.stichtag': string},
 *     positionen: list<Position>, gruppen: array<string, array{anzahl: int, forderungen: int, summe: string}>,
 *     anzahl: int, anzahl_forderungen: int, summe: string, bereits_ausgefuehrt: int|null}
 */
final class Beitragslauf
{
    public const array GRUPPEN = [
        'lastschrift' => 'Lastschrift',
        'ueberweisung' => 'Überweisung',
        'bar' => 'bar',
        'beitragsfrei' => 'beitragsfrei',
        'problemfall' => 'Problemfall',
    ];

    /**
     * Warum eine Position ein Problemfall ist, als Schlüssel. Der Assistent (Beitragslaufpruefung)
     * zählt danach die Prüfpunkte und bietet je Art den passenden Weg zum Beheben an.
     */
    public const array PROBLEME = [
        'mitgliedsart' => 'keine Mitgliedsart',
        'vereinbarung' => 'keine Beitragsvereinbarung',
        'beitragssatz' => 'kein Beitragssatz für die Mitgliedsart',
        'mindestbeitrag' => 'vereinbarter Betrag unter dem Mindestbeitrag',
        'ohne_mandat' => 'Lastschrift, aber kein Mandat in der Beitragsvereinbarung',
        'mandat_inaktiv' => 'Mandat am Fälligkeitstag nicht aktiv',
        'mandat_verfaellt' => 'Mandat verfällt bis zur Fälligkeit',
    ];

    /** Monate je Zeitraum (7.3) */
    private const array MONATE = ['jaehrlich' => 12, 'halbjaehrlich' => 6, 'vierteljaehrlich' => 3, 'monatlich' => 1];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * Das Beitragsjahr: zwölf Monate ab dem Beginn des Geschäftsjahres, das im Kalenderjahr beginnt.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} [von, bis) – bis ausschließlich
     */
    public function zeitraum(int $jahr): array
    {
        /** @var string $monatstag */
        $monatstag = $this->parameter->wert('verein.geschaeftsjahr_beginn', sprintf('%04d-01-01', $jahr));
        $von = CarbonImmutable::createFromFormat('!Y-m-d', sprintf('%04d-%s', $jahr, $monatstag))
            ?: throw new \DomainException("Ungültiger Beginn des Geschäftsjahres: {$monatstag}");

        return [$von, $von->addYear()];
    }

    /**
     * Soll-Liste für ein Beitragsjahr, ohne etwas zu speichern.
     *
     * @return Vorschau
     */
    public function vorschau(int $beitragsartId, int $jahr, bool $mitNamen = true): array
    {
        [$von, $bis] = $this->zeitraum($jahr);
        $parameter = [
            'beitrag.modell' => $this->parameter->wert('beitrag.modell', $von->toDateString()),
            'beitrag.anteilig_bei_eintritt' => $this->parameter->wert('beitrag.anteilig_bei_eintritt', $von->toDateString()) ?? 'voll',
            'beitrag.faelligkeit_monate' => (int) ($this->parameter->wert('beitrag.faelligkeit_monate', $von->toDateString()) ?? 0),
            'beitrag.stichtag' => (string) ($this->parameter->wert('beitrag.stichtag', $von->toDateString()) ?? 'jahresbeginn'),
            'verein.geschaeftsjahr_beginn' => $von->format('m-d'),
        ];
        // Stichtag der Werte (beitrag.stichtag, 27.11.2026): Jahresbeginn oder der (erste) Fälligkeitstag des Jahresbeitrags
        $wertetag = $parameter['beitrag.stichtag'] === 'faelligkeit' ? $von->addMonths(min($parameter['beitrag.faelligkeit_monate'], 11)) : null;

        $positionen = [];
        $zahlweisen = $this->zahlweisenImJahr($beitragsartId, $von, $bis);
        foreach ($this->grundlagen($beitragsartId, $von, $bis, $wertetag) as $g) {
            $positionen[] = $this->position($g, $von, $bis, $parameter, $zahlweisen[(int) $g->beitragsvereinbarung_id] ?? []);
        }
        $this->mandatePruefen($positionen);
        if ($mitNamen) {
            $this->namenErgaenzen($positionen, $von->toDateString());
        }

        /** @var array<string, array{anzahl: int, forderungen: int, summe: int}> $gruppen */
        $gruppen = array_map(fn (): array => ['anzahl' => 0, 'forderungen' => 0, 'summe' => 0], self::GRUPPEN);
        foreach ($positionen as $p) {
            $g = $gruppen[$p['gruppe']];
            $gruppen[$p['gruppe']] = [
                'anzahl' => $g['anzahl'] + 1,
                'forderungen' => $g['forderungen'] + count($p['forderungen']),
                'summe' => $g['summe'] + array_sum(array_map(fn (array $f): int => Betrag::cent($f['betrag']), $p['forderungen'])),
            ];
        }
        $summe = array_sum(array_column($gruppen, 'summe'));

        return [
            'beitragsart_id' => $beitragsartId,
            'beitragsjahr' => $jahr,
            'von' => $von->toDateString(),
            'bis' => $bis->toDateString(),
            'parameter' => $parameter,
            'positionen' => $positionen,
            'gruppen' => array_map(fn (array $g): array => [...$g, 'summe' => Betrag::euro($g['summe'])], $gruppen),
            'anzahl' => count($positionen),
            'anzahl_forderungen' => array_sum(array_column($gruppen, 'forderungen')),
            'summe' => Betrag::euro($summe),
            'bereits_ausgefuehrt' => $this->ausgefuehrt($beitragsartId, $jahr),
        ];
    }

    /**
     * Bestätigt die Vorschau: Lauf, Momentaufnahme und Forderungen werden geschrieben.
     * Gerechnet wird in derselben Transaktion neu, damit genau das gespeichert wird, was gilt.
     *
     * @return int die ID des Laufs
     *
     * @throws \DomainException wenn das Jahr schon erhoben ist oder die Beitragsart nicht passt
     */
    public function ausfuehren(int $userId, int $beitragsartId, int $jahr, ?string $kommentar = null): int
    {
        Rechtspruefung::verlangen(Recht::KassenbuchBuchen, 'Dafür fehlt das Recht „Kassenbuch buchen“.');

        return DB::transaction(function () use ($userId, $beitragsartId, $jahr, $kommentar): int {
            // Zwei gleichzeitige Läufe derselben Art warten aufeinander; der zweite scheitert sauber
            DB::select("select pg_advisory_xact_lock(hashtext('beitragslauf'), (?::bigint % 2147483647)::integer)", [$beitragsartId]);
            if ($this->ausgefuehrt($beitragsartId, $jahr) !== null) {
                throw new \DomainException("Für das Beitragsjahr {$jahr} gibt es schon einen Beitragslauf dieser Beitragsart. Ein Lauf wird nicht wiederholt; ist er fehlerhaft, erst den ganzen Lauf stornieren.");
            }
            $art = DB::selectOne('select bezeichnung, kategorie from beitragsart_zustand where beitragsart_id = ? and gueltig @> ?::date', [$beitragsartId, $this->zeitraum($jahr)[0]->toDateString()]);
            if ($art === null || $art->kategorie !== 'regelmaessig') {
                throw new \DomainException('Ein Beitragslauf ist nur für eine regelmäßige Beitragsart möglich, die zu Beginn des Beitragsjahres gilt.');
            }

            $v = $this->vorschau($beitragsartId, $jahr);
            $this->abstimmen($v);

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Beitragslauf {$art->bezeichnung} {$jahr}", "Beitragsjahr {$jahr}", $kommentar);
            $lauf = (int) DB::selectOne(
                'insert into beitragslauf (beitragsart_id, beitragsjahr, zeitraum, ausgefuehrt_von, parameter, anzahl_mitgliedschaften, anzahl_forderungen, summe)
                 values (?, ?, daterange(?::date, ?::date), ?, ?::jsonb, ?, ?, ?) returning id',
                [$beitragsartId, $jahr, $v['von'], $v['bis'], $userId, json_encode($v['parameter'], JSON_THROW_ON_ERROR), $v['anzahl'], $v['anzahl_forderungen'], $v['summe']],
            )->id;

            foreach ($v['positionen'] as $p) {
                DB::insert(
                    'insert into beitragslauf_position (beitragslauf_id, mitgliedschaft_id, gruppe, stichtag, mitgliedsart_id, beitragsvereinbarung_id,
                         vereinbarter_betrag, mindestbetrag, jahresbetrag, rhythmus, zahlweise, schuldner_partner_id, sepa_mandat_id, befreiungsgrund, hinweise)
                     values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?::text[])',
                    [$lauf, $p['mitgliedschaft_id'], $p['gruppe'], $p['stichtag'], $p['mitgliedsart_id'], $p['beitragsvereinbarung_id'],
                        $p['vereinbarter_betrag'], $p['mindestbetrag'], $p['jahresbetrag'], $p['rhythmus'], $p['zahlweise'],
                        $p['schuldner_partner_id'], $p['sepa_mandat_id'], $p['befreiungsgrund'], self::textArray($p['hinweise'])],
                );
                foreach ($p['forderungen'] as $f) {
                    DB::insert(
                        "insert into forderung (schuldner_partner_id, mitgliedschaft_id, beitragsart_id, leistungszeitraum, betrag, faellig_am,
                             entstehungsgrund, beitragslauf_id, zahlweise, sepa_mandat_id, bezug)
                         values (?, ?, ?, daterange(?::date, ?::date), ?, ?, 'beitragslauf', ?, ?, ?, ?)",
                        [$p['schuldner_partner_id'], $p['mitgliedschaft_id'], $beitragsartId, $f['von'], $f['bis'], $f['betrag'], $f['faellig_am'],
                            $lauf, $p['zahlweise'], $p['sepa_mandat_id'], "{$art->bezeichnung} {$f['bezeichnung']}"],
                    );
                }
            }

            return $lauf;
        });
    }

    /**
     * Das Beitragsjahr des nächsten Laufs: das laufende, solange es noch nicht erhoben ist, sonst das folgende.
     */
    public function naechstesJahr(int $beitragsartId, ?int $heute = null): int
    {
        $jahr = $heute ?? (int) now()->format('Y');

        return $this->ausgefuehrt($beitragsartId, $jahr) === null ? $jahr : $jahr + 1;
    }

    /**
     * Prüfliste „Beitrag nicht erhebbar“ (Fachkonzept 7.4): wie viele Mitgliedschaften im
     * nächsten Lauf Problemfälle wären. Gerechnet wird mit derselben Vorschau wie im Lauf,
     * damit Liste und Lauf nie auseinanderlaufen.
     */
    public function problemfaelle(int $beitragsartId, int $jahr): int
    {
        return $this->vorschau($beitragsartId, $jahr, mitNamen: false)['gruppen']['problemfall']['anzahl'];
    }

    /** ID des ausgeführten, nicht stornierten Laufs für Art und Jahr, oder null. */
    public function ausgefuehrt(int $beitragsartId, int $jahr): ?int
    {
        $id = DB::table('beitragslauf as l')->where(['l.beitragsart_id' => $beitragsartId, 'l.beitragsjahr' => $jahr])
            ->whereNull('l.storniert_am')
            ->value('l.id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Storno eines ganzen Laufs (Fachkonzept 7.10): je Forderung eine Gutschrift über den vollen
     * Betrag mit Grund „Storno Beitragslauf“. Danach darf für das Jahr neu gerechnet werden.
     * Lauf, Momentaufnahme und Forderungen bleiben unverändert sichtbar.
     *
     * Kein Storno, sobald eine Forderung in einem Lastschriftlauf steht oder ihr eine Zahlung
     * zugeordnet ist; dann wird je Mitglied korrigiert (Beitragskorrekturen, 7.6).
     *
     * @return int Anzahl der Gutschriften
     *
     * @throws \DomainException wenn der Lauf schon storniert ist oder der Grund fehlt
     */
    public function stornieren(int $userId, int $laufId, string $grund): int
    {
        Rechtspruefung::verlangen(Recht::KassenbuchBuchen, 'Dafür fehlt das Recht „Kassenbuch buchen“.');
        $grund = trim($grund);
        if ($grund === '') {
            throw new \DomainException('Ein Storno braucht einen Grund, z. B. „falscher Mindestbeitrag“.');
        }

        return DB::transaction(function () use ($userId, $laufId, $grund): int {
            $lauf = DB::selectOne('select l.beitragsjahr, l.storniert_am as storno from beitragslauf l where l.id = ?', [$laufId])
                ?? throw new \DomainException("Beitragslauf {$laufId} gibt es nicht.");
            if ($lauf->storno !== null) {
                throw new \DomainException('Dieser Beitragslauf ist schon storniert.');
            }
            // Forderungen in einem offenen Lastschriftlauf würden sonst trotz Gutschrift eingezogen (8.3)
            $offen = DB::selectOne('select count(*) as n from forderung f where f.beitragslauf_id = ?
                and exists (select from lastschriftlauf_position p where p.forderung_id = f.id and lastschriftposition_bindet(p.id))', [$laufId]);
            if ((int) $offen?->n > 0) {
                throw new \DomainException("{$offen->n} Forderungen dieses Laufs stehen in einem Lastschriftlauf. Bitte den Lastschriftlauf zuerst verwerfen (Beiträge & Lastschrift › Lastschrift).");
            }

            // Ist schon Geld geflossen, wird je Forderung korrigiert (7.10, 7.6)
            $bezahlt = DB::selectOne('select count(distinct f.id) as n from forderung f join zahlung z on z.forderung_id = f.id
                where f.beitragslauf_id = ? and z.aufgehoben_am is null', [$laufId]);
            if ((int) $bezahlt?->n > 0) {
                throw new \DomainException("{$bezahlt->n} Forderungen dieses Laufs sind schon (teilweise) bezahlt. Dann wird nicht der ganze Lauf storniert, sondern je Mitglied korrigiert (Klärungsfälle).");
            }

            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, "Beitragslauf {$lauf->beitragsjahr} stornieren", "Beitragslauf {$laufId}", $grund);
            DB::update('update beitragslauf set storniert_am = now(), storniert_von = ?, storno_grund = ? where id = ?', [$userId, $grund, $laufId]);

            return DB::affectingStatement(
                "insert into gutschrift (forderung_id, betrag, grund, storno_beitragslauf_id, erstellt_von)
                 select id, betrag, 'Storno Beitragslauf: ' || ?, ?, ? from forderung where beitragslauf_id = ? order by id",
                [$grund, $laufId, $userId, $laufId],
            );
        });
    }

    /**
     * Ausgeführte Läufe, neueste zuerst, mit Storno.
     *
     * @return list<\stdClass>
     */
    public function laeufe(): array
    {
        return array_values(DB::select(
            "select l.id, l.beitragsjahr, lower(l.zeitraum)::text as von, (upper(l.zeitraum) - 1)::text as bis,
                    l.ausgefuehrt_am, u.name as ausgefuehrt_von, l.anzahl_mitgliedschaften, l.anzahl_forderungen, l.summe::text as summe,
                    (select z.bezeichnung from beitragsart_zustand z where z.beitragsart_id = l.beitragsart_id and z.gueltig @> lower(l.zeitraum)) as beitragsart,
                    l.beitragsart_id, l.storniert_am, su.name as storniert_von, l.storno_grund,
                    exists (select from geschaeftsjahr j where j.status = 'abgeschlossen' and j.zeitraum @> lower(l.zeitraum)) as jahr_abgeschlossen
               from beitragslauf l join users u on u.id = l.ausgefuehrt_von
               left join users su on su.id = l.storniert_von
              order by l.beitragsjahr desc, l.id desc",
        ));
    }

    /**
     * Die gespeicherte Momentaufnahme eines ausgeführten Laufs, in derselben Form wie die
     * Vorschau: So zeigt die Seite nach der Ausführung, womit gerechnet wurde (G6), und nicht
     * eine Neuberechnung mit heutigen Daten.
     *
     * @return list<Position>
     */
    public function momentaufnahme(int $laufId): array
    {
        $tag = (string) DB::scalar('select lower(zeitraum)::text from beitragslauf where id = ?', [$laufId]);
        $forderungen = [];
        foreach (DB::select('select mitgliedschaft_id, lower(leistungszeitraum)::text as von, upper(leistungszeitraum)::text as bis,
                                    betrag::text as betrag, faellig_am::text as faellig_am, bezug
                               from forderung where beitragslauf_id = ? order by lower(leistungszeitraum)', [$laufId]) as $f) {
            $forderungen[(int) $f->mitgliedschaft_id][] = ['von' => (string) $f->von, 'bis' => (string) $f->bis, 'betrag' => (string) $f->betrag,
                'faellig_am' => (string) $f->faellig_am, 'bezeichnung' => (string) $f->bezug];
        }

        $positionen = [];
        foreach (DB::select('select p.*, p.stichtag::text as stichtag, m.mitgliedsnummer, m.partner_id, sm.mandatsreferenz, array_to_json(p.hinweise)::text as hinweise_json,
                                    p.vereinbarter_betrag::text as vereinbarter_betrag, p.mindestbetrag::text as mindestbetrag, p.jahresbetrag::text as jahresbetrag,
                                    (select z.bezeichnung from mitgliedsart_zustand z where z.mitgliedsart_id = p.mitgliedsart_id and z.gueltig @> p.stichtag) as mitgliedsart
                               from beitragslauf_position p join mitgliedschaft m on m.id = p.mitgliedschaft_id
                               left join sepa_mandat sm on sm.id = p.sepa_mandat_id
                              where p.beitragslauf_id = ? order by m.mitgliedsnummer', [$laufId]) as $p) {
            /** @var list<string> $hinweise */
            $hinweise = json_decode((string) $p->hinweise_json, true, flags: JSON_THROW_ON_ERROR);
            $positionen[] = [
                'mitgliedschaft_id' => (int) $p->mitgliedschaft_id,
                'mitgliedsnummer' => (int) $p->mitgliedsnummer,
                'partner_id' => (int) $p->partner_id,
                'name' => null,
                'gruppe' => (string) $p->gruppe,
                'stichtag' => (string) $p->stichtag,
                'mitgliedsart_id' => $p->mitgliedsart_id === null ? null : (int) $p->mitgliedsart_id,
                'mitgliedsart' => $p->mitgliedsart,
                'beitragsvereinbarung_id' => $p->beitragsvereinbarung_id === null ? null : (int) $p->beitragsvereinbarung_id,
                'vereinbarter_betrag' => $p->vereinbarter_betrag,
                'mindestbetrag' => $p->mindestbetrag,
                'jahresbetrag' => $p->jahresbetrag,
                'rhythmus' => $p->rhythmus,
                'zahlweise' => $p->zahlweise,
                'schuldner_partner_id' => $p->schuldner_partner_id === null ? null : (int) $p->schuldner_partner_id,
                'schuldner' => null,
                'sepa_mandat_id' => $p->sepa_mandat_id === null ? null : (int) $p->sepa_mandat_id,
                'mandatsreferenz' => $p->mandatsreferenz,
                'mandatsstand' => null,
                'befreiungsgrund' => $p->befreiungsgrund,
                'hinweise' => $hinweise,
                // Die Momentaufnahme hält nur die Hinweise fest; geprüft wird vor dem Lauf
                'probleme' => [],
                'forderungen' => $forderungen[(int) $p->mitgliedschaft_id] ?? [],
            ];
        }
        $this->namenErgaenzen($positionen, $tag);

        return $positionen;
    }

    /**
     * Alles, was die Rechnung braucht, in einer Abfrage: je Mitgliedschaft, die im Zeitraum an
     * mindestens einem Tag aktiv ist, die Werte am Stichtag. Stichtag ist der erste aktive Tag im Jahr, oder mit
     * $wertetag (beitrag.stichtag „faelligkeit“) dieser Tag, begrenzt auf die aktiven Tage im Jahr. erster_tag ist
     * immer der erste aktive Tag: Ab ihm zählen Zeiträume und Fälligkeit.
     *
     * @return list<\stdClass>
     */
    private function grundlagen(int $beitragsartId, CarbonImmutable $von, CarbonImmutable $bis, ?CarbonImmutable $wertetag = null): array
    {
        return array_values(DB::select(
            "with aktiv as (
                select m.id, m.mitgliedsnummer, m.partner_id,
                       min(greatest(lower(s.gueltig), ?::date)) as erster_tag,
                       max(least(coalesce(upper(s.gueltig), ?::date), ?::date)) - 1 as letzter_tag
                  from mitgliedschaft m
                  join mitgliedschaft_status s on s.mitgliedschaft_id = m.id and s.status = 'aktiv' and s.gueltig && daterange(?::date, ?::date)
                 group by m.id
             ), ms as (
                select a.*, coalesce(least(greatest(?::date, a.erster_tag), a.letzter_tag), a.erster_tag) as stichtag from aktiv a
             )
             select ms.id as mitgliedschaft_id, ms.mitgliedsnummer, ms.partner_id, ms.stichtag::text as stichtag, ms.erster_tag::text as erster_tag,
                    mitgliedschaft_eintritt(ms.id)::text as eintritt,
                    (select min(lower(s.gueltig)) from mitgliedschaft_status s where s.mitgliedschaft_id = ms.id and s.status = 'beendet'
                        and lower(s.gueltig) > ms.erster_tag and lower(s.gueltig) < ?::date)::text as austritt,
                    za.mitgliedsart_id, maz.bezeichnung as mitgliedsart, maz.beitragspflichtig,
                    v.id as beitragsvereinbarung_id, vz.jahresbetrag::text as jahresbetrag, vz.rhythmus, vz.zahlweise,
                    vz.befreiungsgrund, vz.sepa_mandat_id,
                    bs.mindestbetrag::text as mindestbetrag
               from ms
               left join mitgliedschaft_mitgliedsart za on za.mitgliedschaft_id = ms.id and za.gueltig @> ms.stichtag
               left join mitgliedsart_zustand maz on maz.mitgliedsart_id = za.mitgliedsart_id and maz.gueltig @> ms.stichtag
               left join beitragsvereinbarung v on v.mitgliedschaft_id = ms.id and v.beitragsart_id = ?
               left join beitragsvereinbarung_zustand vz on vz.beitragsvereinbarung_id = v.id and vz.gueltig @> ms.stichtag
               left join beitragssatz bs on bs.beitragsart_id = ? and bs.mitgliedsart_id = za.mitgliedsart_id and bs.gueltig @> ms.stichtag
              order by ms.mitgliedsnummer",
            [$von->toDateString(), $bis->toDateString(), $bis->toDateString(), $von->toDateString(), $bis->toDateString(), $wertetag?->toDateString(),
                $bis->toDateString(), $beitragsartId, $beitragsartId],
        ));
    }

    /**
     * Zahlweise und Mandat je Vereinbarung für alle Zustände, die im Zeitraum gelten, in einer Abfrage.
     * Befreite Zustände fehlen: Eine Befreiung entscheidet der Stichtag.
     *
     * @return array<int, list<array{von: string, bis: string|null, zahlweise: string, sepa_mandat_id: int|null}>>
     */
    private function zahlweisenImJahr(int $beitragsartId, CarbonImmutable $von, CarbonImmutable $bis): array
    {
        $ergebnis = [];
        foreach (DB::select(
            'select v.id, lower(z.gueltig)::text as von, upper(z.gueltig)::text as bis, z.zahlweise, z.sepa_mandat_id
               from beitragsvereinbarung v
               join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id
              where v.beitragsart_id = ? and z.befreiungsgrund is null and z.zahlweise is not null
                and z.gueltig && daterange(?::date, ?::date)
              order by v.id, lower(z.gueltig)',
            [$beitragsartId, $von->toDateString(), $bis->toDateString()],
        ) as $z) {
            $ergebnis[(int) $z->id][] = [
                'von' => (string) $z->von,
                'bis' => $z->bis === null ? null : (string) $z->bis,
                'zahlweise' => (string) $z->zahlweise,
                'sepa_mandat_id' => $z->sepa_mandat_id === null ? null : (int) $z->sepa_mandat_id,
            ];
        }

        return $ergebnis;
    }

    /**
     * Gruppe, Betrag und Forderungen einer Mitgliedschaft.
     *
     * @param  array{'beitrag.anteilig_bei_eintritt': mixed, 'beitrag.faelligkeit_monate': int}  $parameter
     * @param  list<array{von: string, bis: string|null, zahlweise: string, sepa_mandat_id: int|null}>  $zahlweisen  Zustände der Vereinbarung im Jahr (ohne Befreiung)
     * @return Position
     */
    private function position(\stdClass $g, CarbonImmutable $von, CarbonImmutable $bis, array $parameter, array $zahlweisen = []): array
    {
        // Zeiträume und Fälligkeit zählen ab dem ersten aktiven Tag, die Werte gelten am Stichtag (beitrag.stichtag)
        $stichtag = CarbonImmutable::parse($g->erster_tag ?? $g->stichtag);
        $p = [
            'mitgliedschaft_id' => (int) $g->mitgliedschaft_id,
            'mitgliedsnummer' => (int) $g->mitgliedsnummer,
            'partner_id' => (int) $g->partner_id,
            'name' => null,
            'gruppe' => '',
            'stichtag' => $g->stichtag,
            'mitgliedsart_id' => $g->mitgliedsart_id === null ? null : (int) $g->mitgliedsart_id,
            'mitgliedsart' => $g->mitgliedsart,
            'beitragsvereinbarung_id' => $g->rhythmus === null && $g->befreiungsgrund === null ? null : (int) $g->beitragsvereinbarung_id,
            'vereinbarter_betrag' => $g->jahresbetrag,
            'mindestbetrag' => $g->mindestbetrag,
            'jahresbetrag' => null,
            'rhythmus' => $g->rhythmus,
            'zahlweise' => $g->zahlweise,
            'schuldner_partner_id' => (int) $g->partner_id,
            'schuldner' => null,
            'sepa_mandat_id' => $g->sepa_mandat_id === null ? null : (int) $g->sepa_mandat_id,
            'mandatsreferenz' => null,
            'mandatsstand' => null,
            'befreiungsgrund' => $g->befreiungsgrund,
            'hinweise' => [],
            'probleme' => [],
            'forderungen' => [],
        ];
        $eintrittImJahr = $g->eintritt !== null && $g->eintritt > $von->toDateString();
        if ($eintrittImJahr) {
            $p['hinweise'][] = 'Eintritt am '.Anzeige::datum($g->eintritt);
        }
        if ($g->austritt !== null) {
            $p['hinweise'][] = 'Austritt am '.Anzeige::datum($g->austritt).'; der Beitrag für das Jahr bleibt';
        }

        if ($g->mitgliedsart_id === null) {
            return [...$p, 'gruppe' => 'problemfall', 'probleme' => ['mitgliedsart'], 'hinweise' => [...$p['hinweise'], 'keine Mitgliedsart am '.Anzeige::datum($g->stichtag)]];
        }
        if ($g->beitragspflichtig === false) {
            return [...$p, 'gruppe' => 'beitragsfrei', 'befreiungsgrund' => "Mitgliedsart „{$g->mitgliedsart}“ ist beitragsfrei", 'schuldner_partner_id' => null, 'zahlweise' => null, 'sepa_mandat_id' => null];
        }
        if ($g->befreiungsgrund !== null) {
            return [...$p, 'gruppe' => 'beitragsfrei', 'schuldner_partner_id' => null];
        }
        if ($p['beitragsvereinbarung_id'] === null) {
            return [...$p, 'gruppe' => 'problemfall', 'schuldner_partner_id' => null, 'probleme' => ['vereinbarung'], 'hinweise' => [...$p['hinweise'], 'keine Beitragsvereinbarung am '.Anzeige::datum($g->stichtag)]];
        }
        if ($g->mindestbetrag === null) {
            return [...$p, 'gruppe' => 'problemfall', 'schuldner_partner_id' => null, 'probleme' => ['beitragssatz'], 'hinweise' => [...$p['hinweise'], "kein Beitragssatz für „{$g->mitgliedsart}“ am ".Anzeige::datum($g->stichtag)]];
        }

        $jahresbetrag = $g->jahresbetrag ?? $g->mindestbetrag;
        $problem = false;
        if (Betrag::cent($jahresbetrag) < Betrag::cent($g->mindestbetrag)) {
            $problem = true;
            $p['probleme'][] = 'mindestbeitrag';
            $p['hinweise'][] = 'vereinbarter Betrag '.Anzeige::euro($jahresbetrag).' unter dem Mindestbeitrag '.Anzeige::euro($g->mindestbetrag).'';
        }

        // Anteil im Eintrittsjahr (7.3), in Zwölfteln bzw. Vierteln
        [$zaehler, $nenner] = [1, 1];
        if ($eintrittImJahr) {
            $eintritt = CarbonImmutable::parse($g->eintritt);
            $monat = (int) $von->diffInMonths($eintritt->startOfMonth()->max($von));
            [$zaehler, $nenner] = match ($parameter['beitrag.anteilig_bei_eintritt']) {
                'monatsanteilig' => [12 - $monat, 12],
                'ab_folgequartal' => [4 - intdiv($monat, 3) - ($von->addMonths(intdiv($monat, 3) * 3)->equalTo($eintritt) ? 0 : 1), 4],
                default => [1, 1],
            };
            if ($nenner > 1) {
                $p['hinweise'][] = "anteilig {$zaehler}/{$nenner}";
            }
        }
        $soll = intdiv(Betrag::cent($jahresbetrag) * $zaehler * 2 + $nenner, 2 * $nenner);
        $p['jahresbetrag'] = Betrag::euro($soll);

        // Zeiträume des Rhythmus; die vor dem Eintritt enden, entfallen
        $monate = self::MONATE[(string) $g->rhythmus];
        $zeitraeume = [];
        for ($beginn = $von; $beginn < $bis; $beginn = $beginn->addMonths($monate)) {
            $ende = $beginn->addMonths($monate);
            if ($ende > $stichtag) {
                $zeitraeume[] = [$beginn, $ende];
            }
        }
        if ($soll > 0) {
            $anteil = intdiv($soll, count($zeitraeume));
            foreach ($zeitraeume as $i => [$beginn, $ende]) {
                $betrag = $i === array_key_last($zeitraeume) ? $soll - $anteil * $i : $anteil;
                $faellig = $beginn->addMonths(min($parameter['beitrag.faelligkeit_monate'], $monate - 1))->max($stichtag);
                $p['forderungen'][] = [
                    'von' => $beginn->toDateString(),
                    'bis' => $ende->toDateString(),
                    'betrag' => Betrag::euro($betrag),
                    'faellig_am' => $faellig->toDateString(),
                    'bezeichnung' => self::bezeichnung($beginn, $ende, $monate),
                ];
            }
        } else {
            $p['hinweise'][] = 'kein Beitrag in diesem Jahr (Eintritt im letzten Quartal)';
        }

        // Wie bezahlt wird, entscheidet der Tag der Fälligkeit, nicht der Stichtag: Wer im Laufe des
        // Jahres ein Mandat erteilt (die Vereinbarung wechselt dann ab dem Erteilungstag auf Lastschrift),
        // zahlt den Beitrag dieses Jahres schon per Lastschrift. Betrag und Rhythmus bleiben vom Stichtag.
        if ($p['forderungen'] !== []) {
            $zahltag = $p['forderungen'][0]['faellig_am'];
            foreach ($zahlweisen as $z) {
                if ($z['von'] <= $zahltag && ($z['bis'] === null || $zahltag < $z['bis'])
                    && ($z['zahlweise'] !== $g->zahlweise || $z['sepa_mandat_id'] !== $p['sepa_mandat_id'])) {
                    $p['hinweise'][] = 'Zahlweise am Fälligkeitstag '.Anzeige::datum($zahltag).': '.$z['zahlweise'];
                    $p['zahlweise'] = $z['zahlweise'];
                    $p['sepa_mandat_id'] = $z['sepa_mandat_id'];
                }
            }
        }

        $p['gruppe'] = match (true) {
            $problem => 'problemfall',
            default => (string) $p['zahlweise'],
        };

        return $p;
    }

    /**
     * Lastschrift braucht ein Mandat, das an jedem Fälligkeitstag nutzbar ist (I6): aktiv und nicht verfallen
     * (sepa_mandat_am, E-53). Fehlt es, bleibt die Forderung, aber die Position wird ein Problemfall. Der Stand des
     * Mandats (ohne, gesperrt, widerrufen, verfallen, verfällt bis zur Fälligkeit) steht in mandatsstand, damit der
     * Prüfschritt danach filtern und den passenden Weg anbieten kann.
     *
     * @param  list<Position>  $positionen
     */
    private function mandatePruefen(array &$positionen): void
    {
        $ids = array_values(array_unique(array_filter(array_column($positionen, 'sepa_mandat_id'))));
        $tage = [];
        foreach ($positionen as $p) {
            foreach ($p['forderungen'] as $f) {
                $tage[$f['faellig_am']] = true;
            }
        }
        // Stand je Mandat und Fälligkeitstag, eine Abfrage je Tag (höchstens zwölf im Jahr)
        $stand = [];
        $referenzen = [];
        if ($ids !== []) {
            $liste = '{'.implode(',', $ids).'}';
            foreach (array_keys($tage) as $tag) {
                foreach (DB::select('select sepa_mandat_id, mandatsreferenz, status, verfaellt_am::text as verfaellt_am, nutzbar
                                       from sepa_mandat_am(?::date) where sepa_mandat_id = any(?::bigint[])', [$tag, $liste]) as $z) {
                    $stand[(int) $z->sepa_mandat_id][$tag] = $z;
                    $referenzen[(int) $z->sepa_mandat_id] = (string) $z->mandatsreferenz;
                }
            }
            foreach (DB::select('select id, mandatsreferenz from sepa_mandat where id = any(?::bigint[])', [$liste]) as $m) {
                $referenzen[(int) $m->id] ??= (string) $m->mandatsreferenz;
            }
        }

        foreach ($positionen as &$p) {
            if ($p['zahlweise'] !== 'lastschrift' || $p['forderungen'] === []) {
                continue;
            }
            if ($p['sepa_mandat_id'] === null) {
                // Das Mandat liest der Lauf aus der Vereinbarung, nicht beim Partner; das soll die Meldung sagen
                $p['hinweise'][] = 'Lastschrift, aber in der Beitragsvereinbarung ist am '.Anzeige::datum($p['stichtag']).' kein Mandat eingetragen';
                $p['probleme'][] = 'ohne_mandat';
                $p['mandatsstand'] = 'ohne';
                $p['gruppe'] = 'problemfall';

                continue;
            }
            $p['mandatsreferenz'] = $referenzen[$p['sepa_mandat_id']] ?? null;
            foreach ($p['forderungen'] as $f) {
                $z = $stand[$p['sepa_mandat_id']][$f['faellig_am']] ?? null;
                if ($z !== null && $z->nutzbar === true) {
                    continue;
                }
                $p['gruppe'] = 'problemfall';
                if ($z !== null && $z->status === 'aktiv') {
                    // Aktiv, aber bis zur Fälligkeit 36 Monate ohne Lastschrift: Der Einzug scheitert (8.2; Prüfliste 7.4)
                    $p['hinweise'][] = "Mandat {$p['mandatsreferenz']} verfällt am ".Anzeige::datum((string) $z->verfaellt_am).' (36 Monate ohne Lastschrift)';
                    $p['probleme'][] = 'mandat_verfaellt';
                    $p['mandatsstand'] = 'verfaellt';
                } else {
                    $status = $z->status ?? 'ohne Zustand';
                    $p['hinweise'][] = "Mandat {$p['mandatsreferenz']} am ".Anzeige::datum($f['faellig_am'])." nicht aktiv ({$status})";
                    $p['probleme'][] = 'mandat_inaktiv';
                    $p['mandatsstand'] = $status;
                }
                break;
            }
        }
    }

    /**
     * Namen von Mitglied und Schuldner zum Beginn des Beitragsjahres, für die Anzeige.
     *
     * @param  list<Position>  $positionen
     */
    private function namenErgaenzen(array &$positionen, string $stichtag): void
    {
        $ids = array_values(array_unique(array_filter([...array_column($positionen, 'partner_id'), ...array_column($positionen, 'schuldner_partner_id')])));
        $namen = $this->namenAm($stichtag, $ids);
        // Wer erst im Lauf des Jahres eintritt, ist zum Jahresbeginn oft noch nicht erfasst: dann der
        // Name am Stichtag der Position (Eintritt), sonst bliebe die Zeile in der Sollliste ohne Namen.
        $fehlend = [];
        foreach ($positionen as $p) {
            foreach ([$p['partner_id'], $p['schuldner_partner_id']] as $id) {
                if ($id !== null && ! isset($namen[$id])) {
                    $fehlend[$p['stichtag']][] = $id;
                }
            }
        }
        foreach ($fehlend as $tag => $teil) {
            $namen += $this->namenAm((string) $tag, array_values(array_unique($teil)));
        }
        // Rückwirkend erfasst (Partner erst nach dem Eintritt angelegt): der heutige Name
        $rest = array_values(array_diff(array_unique(array_merge([], ...array_values($fehlend))), array_keys($namen)));
        if ($rest !== []) {
            $namen += $this->namenAm(CarbonImmutable::today()->toDateString(), $rest);
        }
        foreach ($positionen as &$p) {
            $p['name'] = $namen[$p['partner_id']] ?? null;
            $p['schuldner'] = $p['schuldner_partner_id'] === null ? null : ($namen[$p['schuldner_partner_id']] ?? null);
        }
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function namenAm(string $stichtag, array $ids): array
    {
        $namen = [];
        foreach (array_chunk($ids, 1000) as $teil) {
            $namen += Partner::zumStichtag($stichtag)->whereIn('partner.id', $teil)->get()
                ->mapWithKeys(fn (Partner $p): array => [(int) $p->id => (string) $p->getAttribute('anzeigename')])->all();
        }

        // zumStichtag liefert auch Partner, die es an dem Tag noch nicht gab (ohne Namen): die fehlen hier
        return array_filter($namen, fn (string $name): bool => $name !== '');
    }

    /**
     * I66: Jede aktive Mitgliedschaft genau einmal, und die Gruppen ergeben zusammen die Summe.
     * Unabhängig von der Rechnung oben gezählt, damit niemand unbemerkt herausfällt.
     *
     * @param  Vorschau  $v
     */
    private function abstimmen(array $v): void
    {
        $aktiv = (int) DB::scalar(
            "select count(distinct mitgliedschaft_id) from mitgliedschaft_status where status = 'aktiv' and gueltig && daterange(?::date, ?::date)",
            [$v['von'], $v['bis']],
        );
        $ids = array_column($v['positionen'], 'mitgliedschaft_id');
        $gruppensumme = array_sum(array_map(fn (array $g): int => Betrag::cent($g['summe']), $v['gruppen']));
        if ($aktiv !== $v['anzahl'] || count(array_unique($ids)) !== $v['anzahl']
            || array_sum(array_column($v['gruppen'], 'anzahl')) !== $v['anzahl'] || $gruppensumme !== Betrag::cent($v['summe'])) {
            throw new \LogicException("Abstimmsumme stimmt nicht: {$aktiv} aktive Mitgliedschaften, {$v['anzahl']} in der Soll-Liste. Der Lauf wurde nicht ausgeführt.");
        }
    }

    private static function bezeichnung(CarbonImmutable $beginn, CarbonImmutable $ende, int $monate): string
    {
        $jahr = $beginn->format('m-d') === '01-01' ? $beginn->format('Y') : $beginn->format('Y').'/'.$ende->subDay()->format('y');

        return match ($monate) {
            12 => $jahr,
            1 => $beginn->format('m/Y'),
            default => $beginn->format('m/Y').'–'.$ende->subDay()->format('m/Y'),
        };
    }

    /** @param  list<string>  $werte */
    private static function textArray(array $werte): string
    {
        return '{'.implode(',', array_map(fn (string $w): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $w).'"', $werte)).'}';
    }
}
