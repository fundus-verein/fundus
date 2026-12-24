<?php

declare(strict_types=1);

namespace App\Datenschutz;

use App\Beitraege\Mitgliedskonto;
use App\Kassenbuch\Betrag;
use App\Kommunikation\Einwilligungen;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Löschliste (Fachkonzept 17.4 Nr. 2, I68; FuVWin-Idee I6): Personen, deren Aufbewahrungsfrist
 * abgelaufen ist, mit „jetzt löschbar“ oder „gesperrt, weil …“. Liest nur; gelöscht wird hier nichts.
 * Gesperrte Personen erscheinen von selbst wieder als löschbar, sobald der Grund entfällt, weil die
 * Gründe bei jedem Aufruf neu ermittelt werden. Wer schon anonymisiert ist (Anonymisierung), steht nicht mehr darauf.
 *
 * Erfasst sind bisher:
 *   ehemalige Mitglieder     Frist „mitgliedsunterlage“ ab Ende des Austrittsjahres (letzte Mitgliedschaft);
 *                            mit dem Parameter datenschutz.verzeichnisdaten_loeschen = „mit Austritt“ schon
 *                            am Tag, an dem der Austritt wirksam wird (Satzung des Beispielvereins)
 *   abgelehnte Anträge       Frist „aufnahmeantrag“ ab der Ablehnung (nur wer nie Mitglied war)
 *   Gäste                    Parameter veranstaltungen.gaeste_loeschen_tage nach der letzten Veranstaltung
 *   Personen, die nie Mitglied waren (nichtmitglieder()); je Bezug eine Frist, es gilt die späteste:
 *     Spender                Frist „spender“ ab Ende des Jahres der letzten Spende; mit gültiger
 *                            Zuwendungsbestätigung „buecher“ ab Ende des Jahres der letzten Bestätigung
 *     Helfer                 Frist „helfer“ ab Ende des Jahres des letzten Dienstes
 *     Förderantrag           bewilligt: „foerderantrag“ ab Ende des Jahres der letzten Auszahlung bzw. Entscheidung;
 *                            abgelehnt oder zurückgezogen: „foerderantrag_abgelehnt“; offen: noch nicht fällig
 *     Interessenten          ohne jeden dieser Bezüge: Frist „aufnahmeantrag“ ab der letzten Aktivität
 * Geschäftspartner (Rechnungen, Verträge, Mandate, Inventar) und Verantwortliche bleiben außen vor: Für sie nennt 17.4
 * keine Frist, ihre Unterlagen folgen den Fristen für Buchungsbelege und Geschäftsbriefe.
 */
final class Loeschliste
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** Tabellen, in denen jemand steht, der mehr ist als ein Gast */
    private const array NICHT_NUR_GAST = [
        'mitgliedschaft' => ['partner_id'], 'antrag' => ['antragsteller_id'], 'spende' => ['partner_id'],
        'spendenvereinbarung' => ['partner_id'], 'rechnung' => ['partner_id'], 'leistungsvereinbarung' => ['partner_id'], 'forderung' => ['schuldner_partner_id'],
        'buchung_zeile' => ['partner_id'], 'sepa_mandat' => ['partner_id'], 'bankverbindung' => ['partner_id'], 'auslagenantrag' => ['partner_id'], 'amt_besetzung' => ['partner_id'],
        'dienst_zusage' => ['partner_id'], 'gruppe_partner' => ['partner_id'], 'veranstaltung' => ['verantwortlich_id'], 'projekt_zustand' => ['verantwortlich_id'],
        'gruppe_zustand' => ['verantwortlich_id'], 'inventargegenstand_zustand' => ['partner_id'], 'versammlung_teilnahme' => ['partner_id'],
        'versammlung_geborene_stimmberechtigte' => ['partner_id'], 'eingangsmail' => ['partner_id'], 'notiz' => ['partner_id'],
    ];

    /** Bezüge, für die 17.4 keine Frist für die Stammdaten nennt: Wer hier steht, kommt über nichtmitglieder() nicht auf die Liste */
    private const array GESCHAEFTSPARTNER = [
        'rechnung' => 'partner_id', 'leistungsvereinbarung' => 'partner_id', 'sepa_mandat' => 'partner_id', 'inventargegenstand_zustand' => 'partner_id',
        'veranstaltung' => 'verantwortlich_id', 'projekt_zustand' => 'verantwortlich_id', 'gruppe_zustand' => 'verantwortlich_id',
        'versammlung_geborene_stimmberechtigte' => 'partner_id',
    ];

    /** Antragsstatus, mit denen ein Förderantrag ohne Bewilligung endet */
    private const array ANTRAG_ENDE_OHNE = ['abgelehnt', 'formal_abgelehnt', 'zurueckgezogen'];

    /** Status, in denen eine Mitgliedschaft noch läuft */
    private const array LAUFEND = ['beantragt', 'aktiv', 'ruhend'];

    /**
     * @return list<\stdClass> mit partner_id, name, anlass, frist_ab (Beginn der Frist), faellig_ab, gruende (list<string>)
     */
    public function am(string $heute): array
    {
        $fristen = DB::table('aufbewahrungsklasse')->whereIn('schluessel', ['mitgliedsunterlage', 'aufnahmeantrag'])
            ->pluck('frist_monate', 'schluessel');

        $kandidaten = DB::select(
            "with ende as (
                select m.partner_id,
                       max(lower(s.gueltig)) filter (where s.status = 'beendet') as beendet_ab,
                       max(lower(s.gueltig)) filter (where s.status = 'abgelehnt') as abgelehnt_ab
                  from mitgliedschaft m
                  join mitgliedschaft_status s on s.mitgliedschaft_id = m.id
                 where not exists (select 1 from protokoll_schwaerzung ps where ps.anlass = 'anonymisierung' and ps.partner_id = m.partner_id)
                 group by m.partner_id
                -- Keine Mitgliedschaft läuft heute oder beginnt noch
                having not bool_or(s.status = any (?::text[]) and (upper_inf(s.gueltig) or upper(s.gueltig) > ?::date))
            )
            select e.partner_id, e.beendet_ab::text as beendet_ab,
                   case when e.beendet_ab is not null then 'ehemaliges Mitglied' else 'abgelehnter Aufnahmeantrag' end as anlass,
                   -- Ende des Austrittsjahres: der letzte Tag der Mitgliedschaft ist der Vortag von beendet_ab
                   case when e.beendet_ab is not null
                        then make_date(extract(year from e.beendet_ab - 1)::int + 1, 1, 1)
                        else e.abgelehnt_ab end::text as frist_ab,
                   case when e.beendet_ab is not null
                        then make_date(extract(year from e.beendet_ab - 1)::int + 1, 1, 1) + make_interval(months => ?)
                        else e.abgelehnt_ab + make_interval(months => ?) end::date::text as faellig_ab
              from ende e",
            ['{'.implode(',', self::LAUFEND).'}', $heute, (int) $fristen['mitgliedsunterlage'], (int) $fristen['aufnahmeantrag']],
        );

        array_push($kandidaten, ...$this->gaeste($heute), ...$this->nichtmitglieder($heute));

        $liste = [];
        foreach ($kandidaten as $k) {
            // Satzung des Beispielvereins: Mit dem Austritt sofort löschen. Der Parameter wirkt ab
            // dem Tag, an dem der Austritt wirksam wird; vorher erfasste Austritte folgen der Regel von damals.
            if ($k->beendet_ab !== null
                && $this->parameter->wert('datenschutz.verzeichnisdaten_loeschen', $k->beendet_ab) === 'mit Austritt') {
                $k->faellig_ab = $k->beendet_ab;
                $k->frist_ab = $k->beendet_ab;
            }
            if ($k->faellig_ab > $heute) {
                continue;
            }
            $k->partner_id = (int) $k->partner_id;
            $liste[] = $k;
        }

        // Namen und Gründe für alle zusammen: je Person wären es rund 17 Abfragen (Audit 22.12.2026, P6)
        $ids = array_column($liste, 'partner_id');
        $namen = $this->namen($ids);
        $gruende = $this->sperrgruendeFuer($ids, $heute);
        $weitere = $this->sperrgruendeNichtmitglieder(array_column(array_filter($liste, fn (\stdClass $k): bool => $k->nichtmitglied ?? false), 'partner_id'), $heute);
        foreach ($liste as $k) {
            $k->name = $namen[$k->partner_id] ?? 'Partner '.$k->partner_id;
            $k->gruende = [...$gruende[$k->partner_id], ...(($k->nichtmitglied ?? false) ? $weitere[$k->partner_id] : [])];
            unset($k->nichtmitglied);
        }
        usort($liste, fn (\stdClass $a, \stdClass $b): int => [$a->faellig_ab, $a->name] <=> [$b->faellig_ab, $b->name]);

        return $liste;
    }

    /**
     * Gäste von Veranstaltungen (14.2): Personen, die Fundus nur wegen einer Anmeldung kennt, nach kurzer Frist.
     * Wer sonst irgendwie mit dem Verein zu tun hat (Mitgliedschaft, Spende, Antrag, Dienst, Gruppe …), steht hier nicht.
     *
     * @return list<\stdClass>
     */
    private function gaeste(string $heute): array
    {
        $tage = (int) $this->parameter->wert('veranstaltungen.gaeste_loeschen_tage', $heute);
        $sonst = '';
        foreach (self::NICHT_NUR_GAST as $tabelle => $spalten) {
            foreach ($spalten as $spalte) {
                $sonst .= " and not exists (select 1 from {$tabelle} x where x.{$spalte} = p.id)";
            }
        }

        return array_values(DB::select(
            "select g.partner_id, null as beendet_ab, 'Gast einer Veranstaltung' as anlass, g.ende::text as frist_ab, (g.ende + ?::int)::text as faellig_ab
               from (select a.partner_id, max(v.ende)::date as ende from veranstaltung_anmeldung a join veranstaltung v on v.id = a.veranstaltung_id group by a.partner_id) g
               join partner p on p.id = g.partner_id and p.typ = 'person'
              where not exists (select 1 from protokoll_schwaerzung ps where ps.anlass = 'anonymisierung' and ps.partner_id = p.id)".$sonst, [$tage]));
    }

    /**
     * Personen, die nie Mitglied waren und keine Gäste sind (17.4): Spender, Helfer, Antragsteller, Interessenten. Je Bezug
     * eine Fälligkeit; es gilt die späteste, weil die längste Frist für die Stammdaten maßgeblich ist (17.4 Nr. 1).
     * Ein offener Förderantrag macht die Person nie fällig. Personen, die nur als Gast bekannt sind, stehen in gaeste().
     *
     * @return list<\stdClass>
     */
    private function nichtmitglieder(string $heute): array
    {
        $monate = DB::table('aufbewahrungsklasse')->whereIn('schluessel', ['spender', 'helfer', 'foerderantrag', 'foerderantrag_abgelehnt', 'buecher', 'aufnahmeantrag'])
            ->pluck('frist_monate', 'schluessel')->map(fn (mixed $m): int => (int) $m)->all();
        $ohne = '';
        foreach (self::GESCHAEFTSPARTNER as $tabelle => $spalte) {
            $ohne .= " and not exists (select 1 from {$tabelle} x where x.{$spalte} = p.id)";
        }
        $nachJahr = fn (string $datum, string $klasse): string => "(make_date(extract(year from {$datum})::int + 1, 1, 1) + make_interval(months => ".($monate[$klasse] ?? 0).'))::date';

        $zeilen = DB::select(
            "with p as (
                select p.id from partner p
                 where p.typ = 'person'
                   and not exists (select 1 from mitgliedschaft m where m.partner_id = p.id)
                   and not exists (select 1 from protokoll_schwaerzung ps where ps.anlass = 'anonymisierung' and ps.partner_id = p.id){$ohne}
            ), bezug as (
                select p.id,
                       (select max(s.datum) from spende s where s.partner_id = p.id) as spende,
                       (select max(b.ausgestellt_am) from zuwendungsbestaetigung b where b.partner_id = p.id and b.storniert_am is null) as bestaetigung,
                       (select max(dz.ende)::date from dienst_zusage z join dienst dz on dz.id = z.dienst_id where z.partner_id = p.id) as dienst,
                       (select max(coalesce((select max(au.ausgezahlt_am) from antrag_auszahlung au where au.antrag_id = a.id), st.zeitpunkt::date))
                          from antrag a join lateral (select s.status, s.zeitpunkt from antrag_status s where s.antrag_id = a.id order by s.id desc limit 1) st on true
                         where a.antragsteller_id = p.id
                           and exists (select 1 from antrag_entscheidung e where e.antrag_id = a.id and e.ergebnis in ('bewilligt', 'teilbewilligt'))) as antrag_bewilligt,
                       (select max(st.zeitpunkt)::date
                          from antrag a join lateral (select s.status, s.zeitpunkt from antrag_status s where s.antrag_id = a.id order by s.id desc limit 1) st on true
                         where a.antragsteller_id = p.id and st.status = any (?::text[])
                           and not exists (select 1 from antrag_entscheidung e where e.antrag_id = a.id and e.ergebnis in ('bewilligt', 'teilbewilligt'))) as antrag_ohne,
                       exists (select 1 from antrag a join lateral (select s.status from antrag_status s where s.antrag_id = a.id order by s.id desc limit 1) st on true
                                where a.antragsteller_id = p.id and st.status <> all (?::text[])
                                  and not exists (select 1 from antrag_entscheidung e where e.antrag_id = a.id and e.ergebnis in ('bewilligt', 'teilbewilligt'))) as antrag_offen,
                       exists (select 1 from veranstaltung_anmeldung va where va.partner_id = p.id) as gast,
                       greatest((select angelegt_am::date from partner x where x.id = p.id),
                                (select max(n.datum) from notiz n where n.partner_id = p.id),
                                (select max(em.empfangen_am)::date from eingangsmail em where em.partner_id = p.id),
                                (select max(lower(e.gueltig)) from einwilligung e where e.partner_id = p.id)) as aktivitaet
                  from p
            )
            select id as partner_id, spende::text, bestaetigung::text, dienst::text, antrag_bewilligt::text, antrag_ohne::text, antrag_offen, gast, aktivitaet::text,
                   case when spende is not null then {$nachJahr('spende', 'spender')} end::text as f_spende,
                   case when bestaetigung is not null then {$nachJahr('bestaetigung', 'buecher')} end::text as f_bestaetigung,
                   case when dienst is not null then {$nachJahr('dienst', 'helfer')} end::text as f_dienst,
                   case when antrag_bewilligt is not null then {$nachJahr('antrag_bewilligt', 'foerderantrag')} end::text as f_antrag_bewilligt,
                   case when antrag_ohne is not null then {$nachJahr('antrag_ohne', 'foerderantrag_abgelehnt')} end::text as f_antrag_ohne,
                   (aktivitaet + make_interval(months => ".($monate['aufnahmeantrag'] ?? 6).'))::date::text as f_interessent
              from bezug',
            ['{'.implode(',', self::ANTRAG_ENDE_OHNE).'}', '{'.implode(',', self::ANTRAG_ENDE_OHNE).'}'],
        );

        $liste = [];
        foreach ($zeilen as $z) {
            if ($z->antrag_offen) {
                continue;
            }
            // Diese Fristen beginnen mit dem Ende des Kalenderjahres (17.4): „Frist ab“ zeigt den 1. Januar danach,
            // nicht den Tag der Spende oder des Dienstes (Abnahme auf develop, 27.11.2026)
            $jahresende = fn (?string $tag): ?string => $tag === null ? null : ((int) substr($tag, 0, 4) + 1).'-01-01';
            /** @var array<string, array{0: string, 1: string|null}> $bezuege Anlass => [Fälligkeit, Beginn der Frist] */
            $bezuege = array_filter([
                'Spender' => [$z->f_bestaetigung ?? $z->f_spende, $jahresende($z->bestaetigung ?? $z->spende)],
                'Helfer' => [$z->f_dienst, $jahresende($z->dienst)],
                'Förderantrag bewilligt' => [$z->f_antrag_bewilligt, $jahresende($z->antrag_bewilligt)],
                'Förderantrag abgelehnt oder zurückgezogen' => [$z->f_antrag_ohne, $jahresende($z->antrag_ohne)],
            ], fn (array $b): bool => $b[0] !== null);
            if ($z->f_spende !== null && $z->f_bestaetigung !== null && $z->f_spende > $z->f_bestaetigung) {
                $bezuege['Spender'] = [$z->f_spende, $jahresende($z->spende)];
            }
            if ($bezuege === []) {
                // Nur als Gast bekannt: das regelt gaeste(); sonst Interessent
                if ($z->gast) {
                    continue;
                }
                $bezuege = ['Interessent ohne Mitgliedschaft' => [$z->f_interessent, $z->aktivitaet]];
            }
            $faellig = max(array_column($bezuege, 0));
            $liste[] = (object) [
                'partner_id' => $z->partner_id, 'beendet_ab' => null, 'anlass' => implode(', ', array_keys($bezuege)),
                'frist_ab' => (string) max(array_column($bezuege, 1)), 'faellig_ab' => (string) $faellig, 'nichtmitglied' => true,
            ];
        }

        return $liste;
    }

    /**
     * Zusätzliche Hinderungsgründe für Personen ohne Mitgliedschaft: Was noch läuft, braucht die Daten weiter.
     *
     * @param  list<int>  $partnerIds
     * @return array<int, list<string>> je Person, leer = kein weiterer Grund
     */
    private function sperrgruendeNichtmitglieder(array $partnerIds, string $heute): array
    {
        $gruende = array_fill_keys($partnerIds, []);
        if ($partnerIds === []) {
            return [];
        }
        $dauerspender = DB::table('spendenvereinbarung as v')->join('spendenvereinbarung_zustand as z', 'z.spendenvereinbarung_id', '=', 'v.id')
            ->whereIn('v.partner_id', $partnerIds)->whereRaw('z.gueltig @> ?::date', [$heute])->distinct()->pluck('v.partner_id');
        foreach ($dauerspender as $id) {
            $gruende[(int) $id][] = 'laufende Dauerspende';
        }
        foreach (app(Einwilligungen::class)->wirksameFuer($partnerIds, $heute) as $id => $zwecke) {
            foreach ($zwecke as $zweck) {
                $gruende[$id][] = 'Einwilligung „'.$zweck.'“ erteilt';
            }
        }
        $gruppen = DB::table('gruppe_partner as g')->join('gruppe_zustand as z', 'z.gruppe_id', '=', 'g.gruppe_id')
            ->whereIn('g.partner_id', $partnerIds)->whereRaw('(upper_inf(g.gueltig) or upper(g.gueltig) > ?::date)', [$heute])
            ->whereRaw('z.gueltig @> ?::date', [$heute])->distinct()->orderBy('z.bezeichnung')->get(['g.partner_id', 'z.bezeichnung']);
        foreach ($gruppen as $gruppe) {
            $gruende[(int) $gruppe->partner_id][] = 'gehört zur Gruppe „'.$gruppe->bezeichnung.'“';
        }

        return $gruende;
    }

    /**
     * Hinderungsgründe nach I68, soweit es die Bereiche schon gibt. Leer = jetzt löschbar.
     * Offene Klärungsfälle und Betroffenenanfragen kommen mit ihren Bereichen dazu.
     *
     * @return list<string>
     */
    public function sperrgruende(int $partnerId, string $heute): array
    {
        return $this->sperrgruendeFuer([$partnerId], $heute)[$partnerId];
    }

    /**
     * Wie sperrgruende() für viele Personen, mit einer Abfrage je Bereich
     *
     * @param  list<int>  $partnerIds
     * @return array<int, list<string>> je Person, leer = jetzt löschbar
     */
    private function sperrgruendeFuer(array $partnerIds, string $heute): array
    {
        if ($partnerIds === []) {
            return [];
        }
        $gruende = array_fill_keys($partnerIds, []);

        foreach (app(Mitgliedskonto::class)->salden($partnerIds) as $id => $saldo) {
            if ($saldo > 0) {
                $gruende[$id][] = 'offene Forderung ('.Betrag::euro($saldo).' €)';
            } elseif ($saldo < 0) {
                $gruende[$id][] = 'Guthaben oder Rückforderung ('.Betrag::euro(-$saldo).' €)';
            }
        }

        // Ein Mandat oder eine Bankverbindung für ein anderes Mitglied gibt es nicht mehr: Wer für andere zahlt, steht nur als
        // Text „Kontoinhaber“ an deren Bankverbindung und ist kein Partner (18.11.2026)

        // Bankverbindung mit SEPA-Mandat: eigene Frist, 14 Monate nach der letzten Lastschrift (17.4)
        foreach (app(Bankdatenloeschung::class)->derPersonen($partnerIds) as $id => $verbindungen) {
            foreach ($verbindungen as $b) {
                if (! $b->mit_mandat) {
                    continue;
                }
                if ($b->ab === null) {
                    $gruende[$id][] = 'SEPA-Mandat noch aktiv oder gesperrt';
                    break;
                }
                if ($b->ab > $heute) {
                    $gruende[$id][] = 'Bankverbindung mit SEPA-Mandat noch in Frist (bis '.Anzeige::datum((string) $b->ab).')';
                    break;
                }
            }
        }

        $grund = function (iterable $ids, string $text) use (&$gruende): void {
            foreach ($ids as $id) {
                $gruende[(int) $id][] = $text;
            }
        };
        $grund(DB::table('amt_besetzung')->whereIn('partner_id', $partnerIds)->whereRaw('(upper_inf(gueltig) or upper(gueltig) > ?::date)', [$heute])
            ->distinct()->pluck('partner_id'), 'hat ein Amt im Verein');
        // Reine Portalkonten halten nicht auf (25.11.2026); Anonymisierung sperrt und leert sie. Wer je eine Rolle in der
        // Verwaltung hatte, steht als handelnde Person in Buchungen und Entscheidungen und hält auf, bis die Zuordnung zum Konto beendet ist.
        $grund(DB::table('benutzer_partner as b')->whereIn('b.partner_id', $partnerIds)->whereRaw('(upper_inf(b.gueltig) or upper(b.gueltig) > ?::date)', [$heute])
            ->where(fn ($q) => $q->whereExists(fn ($r) => $r->selectRaw('1')->from('rolle_zuweisung as r')->whereColumn('r.user_id', 'b.user_id'))->orWhere('b.zweitkonto', true))
            ->distinct()->pluck('b.partner_id'), 'hat ein Benutzerkonto mit (früherer) Rolle in der Verwaltung');
        $grund(DB::table('auslagenantrag')->whereIn('partner_id', $partnerIds)
            ->whereRaw("ergebnis is distinct from 'abgelehnt' and buchung_id is null and not (art = 'verzicht' and ergebnis is not null)")
            ->distinct()->pluck('partner_id'), 'offener Auslagenantrag');
        $grund(app(Betroffenenanfragen::class)->laufendeFuer($partnerIds), 'laufende Betroffenenanfrage');

        return $gruende;
    }

    /**
     * @param  list<int>  $partnerIds
     * @return array<int, string>
     */
    private function namen(array $partnerIds): array
    {
        $namen = [];
        foreach (DB::select('select p.id, n.anzeigename from unnest(?::bigint[]) as p(id) cross join lateral partner_name_am(p.id, current_date) n',
            ['{'.implode(',', $partnerIds).'}']) as $z) {
            $namen[(int) $z->id] = (string) $z->anzeigename;
        }

        return $namen;
    }
}
