<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Kassenbuch\Betrag;
use App\Lastschrift\Lastschriftlaeufe;
use App\Protokoll\Erfassung;
use App\Support\Anzeige;
use Illuminate\Support\Facades\DB;

/**
 * Mitgliedskonto (Fachkonzept 7.8): je Partner seine Forderungen mit Gutschriften, dem offenen
 * Betrag und dem Saldo. Gezeigt wird, was der Partner schuldet (Schuldner) und was für seine
 * Mitgliedschaft ein anderer zahlt; so sieht man beim Mitglied auch, wenn die Familie zahlt.
 *
 * Offen = Betrag minus Gutschriften minus Zahlungen (7.5). Eine wirksame Ausbuchung (7.10) lässt die
 * Forderung offen, zählt aber nicht mehr im Saldo. Eine Lastschrift zählt erst als Zahlung,
 * wenn die Sammelgutschrift im Kassenbuch gebucht und zugeordnet ist (I47); bis dahin steht die
 * Forderung „im Einzug“. Eine aufgehobene Zahlung (z. B. Rücklastschrift, 8.4) zählt nicht.
 * Bis zum Ende der Widerspruchsfrist (acht Wochen ab Einzug, 8.5) und solange der Lauf nicht
 * abgeschlossen ist, ist eine Lastschriftzahlung „vorläufig“.
 *
 * Nur lesen; Beträge in Cent gerechnet (I15).
 */
final class Mitgliedskonto
{
    /**
     * @return array{
     *     forderungen: list<array{id: int, bezug: string|null, von: string, bis: string, faellig_am: string, betrag: string,
     *         gutschrift: string, bezahlt: string, offen: string, ausgebucht: string, gutschriftgruende: list<string>, schuldner_partner_id: int, schuldner: string|null,
     *         fremd: bool, zahlweise: string|null, im_einzug: bool, vorlaeufig_bis: string|null, vermerke: list<string>, im_lauf: bool, ausbuchung: string|null,
     *         wege: array{zahlungen: list<\stdClass>, lauf_id: int|null, ruecklastschriften: list<\stdClass>, mahnungen: list<\stdClass>, beschluesse: list<\stdClass>}}>,
     *     summe: string, gutschriften: string, zahlungen: string, ausgebucht: string, saldo: string, guthaben: string, mahnsperre: \stdClass|null
     * }
     */
    public function fuerPartner(int $partnerId, string $stichtag): array
    {
        $zeilen = DB::select(
            "select f.id, f.bezug, lower(f.leistungszeitraum)::text as von, (upper(f.leistungszeitraum) - 1)::text as bis,
                    f.faellig_am::text as faellig_am, f.betrag::text as betrag, f.zahlweise, f.schuldner_partner_id,
                    s.gutgeschrieben::text as gutschrift,
                    coalesce((select array_to_json(array_agg(g.grund order by g.id)) from gutschrift g where g.forderung_id = f.id), '[]')::text as gruende,
                    s.gezahlt::text as bezahlt, s.ausgebucht::text as ausgebucht, s.laufstatus is not distinct from 'eingereicht' as im_einzug, s.laufstatus, s.ausbuchung,
                    (select max(l.faelligkeit + ?::integer)::text from zahlung z
                       join lastschriftlauf_position p on p.id = z.lastschriftlauf_position_id join lastschriftlauf l on l.id = p.lastschriftlauf_id
                      where z.forderung_id = f.id and z.aufgehoben_am is null
                        and lastschriftlauf_status(l.id) <> 'abgeschlossen' and l.faelligkeit + ?::integer > ?::date) as vorlaeufig_bis,
                    coalesce(
                        (select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = f.schuldner_partner_id and n.gueltig @> ?::date),
                        (select o.name from organisationsname o where o.partner_id = f.schuldner_partner_id and o.gueltig @> ?::date)) as schuldner
               from forderung f
               join forderung_stand s on s.forderung_id = f.id
               left join mitgliedschaft m on m.id = f.mitgliedschaft_id
              where f.schuldner_partner_id = ? or m.partner_id = ?
              order by f.faellig_am, f.id",
            [Lastschriftlaeufe::WIDERSPRUCH_TAGE, Lastschriftlaeufe::WIDERSPRUCH_TAGE, now()->toDateString(), $stichtag, $stichtag, $partnerId, $partnerId],
        );

        $ids = array_values(array_map(fn (\stdClass $z): int => (int) $z->id, $zeilen));
        $vermerke = $this->vermerke($ids);
        $wege = $this->wege($ids);
        $forderungen = [];
        $summe = $gutschriften = $zahlungen = $ausbuchungen = $saldo = 0;
        foreach ($zeilen as $z) {
            $betrag = Betrag::cent((string) $z->betrag);
            $gutschrift = Betrag::cent((string) $z->gutschrift);
            $bezahlt = Betrag::cent((string) $z->bezahlt);
            // Ausgebucht zählt höchstens, was noch offen ist: Geht später doch Geld ein, mindert es die Ausbuchung (7.10)
            $ausgebucht = min(Betrag::cent((string) $z->ausgebucht), max(0, $betrag - $gutschrift - $bezahlt));
            $fremd = (int) $z->schuldner_partner_id !== $partnerId;
            /** @var list<string> $gruende */
            $gruende = json_decode((string) $z->gruende, true, flags: JSON_THROW_ON_ERROR);
            $forderungen[] = [
                'id' => (int) $z->id,
                'bezug' => $z->bezug,
                'von' => (string) $z->von,
                'bis' => (string) $z->bis,
                'faellig_am' => (string) $z->faellig_am,
                'betrag' => Betrag::euro($betrag),
                'gutschrift' => Betrag::euro($gutschrift),
                'bezahlt' => Betrag::euro($bezahlt),
                'offen' => Betrag::euro($betrag - $gutschrift - $bezahlt),
                'ausgebucht' => Betrag::euro($ausgebucht),
                'gutschriftgruende' => $gruende,
                'schuldner_partner_id' => (int) $z->schuldner_partner_id,
                'schuldner' => $z->schuldner,
                'fremd' => $fremd,
                'zahlweise' => $z->zahlweise,
                'im_einzug' => $z->im_einzug === true,
                'vorlaeufig_bis' => $z->vorlaeufig_bis,
                'vermerke' => $vermerke[(int) $z->id] ?? [],
                // Für „Ausbuchen …“ in der Partneransicht (5.12.2026): nicht, solange ein Lauf einzieht oder schon ausgebucht ist
                'im_lauf' => $z->laufstatus !== null,
                'ausbuchung' => $z->ausbuchung,
                // Woher die Zahlungen kamen und was mit der Forderung geschah, zum Weiterspringen (Verknüpfungen V3, 6.12.2026)
                'wege' => $wege[(int) $z->id] ?? ['zahlungen' => [], 'lauf_id' => null, 'ruecklastschriften' => [], 'mahnungen' => [], 'beschluesse' => []],
            ];
            // Der Saldo zählt nur, was dieser Partner selbst schuldet
            if (! $fremd) {
                $summe += $betrag;
                $gutschriften += $gutschrift;
                $zahlungen += $bezahlt;
                $ausbuchungen += $ausgebucht;
                $saldo += $betrag - $gutschrift - $bezahlt - $ausgebucht;
            }
        }

        return [
            'forderungen' => $forderungen,
            'summe' => Betrag::euro($summe),
            'gutschriften' => Betrag::euro($gutschriften),
            'zahlungen' => Betrag::euro($zahlungen),
            'ausgebucht' => Betrag::euro($ausbuchungen),
            'saldo' => Betrag::euro($saldo),
            // Überzahlungen, noch nicht verrechnet (7.10)
            'guthaben' => Betrag::pruefen((string) DB::selectOne(
                'select coalesce(sum(guthaben_rest(g.id)), 0)::text as rest from guthaben g where g.partner_id = ?', [$partnerId])?->rest),
            // Mahnsperre, die heute gilt (8.4: nach dem Anschreiben einer Rücklastschrift)
            'mahnsperre' => DB::selectOne('select (upper(gueltig) - 1)::text as bis, grund from mahnsperre
                                             where partner_id = ? and gueltig @> current_date order by lower(gueltig) desc limit 1', [$partnerId]),
        ];
    }

    /**
     * Nur die Salden vieler Partner in einer Abfrage, gerechnet wie „saldo“ in fuerPartner(): was der Partner selbst
     * schuldet, ohne Gutschriften, Zahlungen und (höchstens bis zum offenen Betrag) Ausbuchungen.
     *
     * @param  list<int>  $partnerIds
     * @return array<int, int> Partner-ID => Saldo in Cent; ohne Forderungen kein Eintrag
     */
    public function salden(array $partnerIds): array
    {
        $salden = [];
        foreach (DB::select(
            'select f.schuldner_partner_id as partner_id, sum(o.offen - least(s.ausgebucht, greatest(0, o.offen)))::numeric(12, 2)::text as saldo
               from forderung f
               join forderung_stand s on s.forderung_id = f.id
              cross join lateral (select f.betrag - s.gutgeschrieben - s.gezahlt as offen) o
              where f.schuldner_partner_id = any (?::bigint[])
              group by f.schuldner_partner_id',
            ['{'.implode(',', $partnerIds).'}'],
        ) as $z) {
            $salden[(int) $z->partner_id] = Betrag::cent((string) $z->saldo);
        }

        return $salden;
    }

    /**
     * Je Forderung: die wirksamen Zahlungen mit Kontoumsatz, Buchung und Lastschriftlauf, der Lauf, der sie gerade
     * einzieht, Rücklastschriften und Mahnungen. Damit führt jede Zeile des Mitgliedskontos weiter (Verknüpfungen V3,
     * 6.12.2026; Vorbild JVerein: Soll- und Istbuchung per Doppelklick).
     *
     * @param  list<int>  $forderungIds
     * @return array<int, array{zahlungen: list<\stdClass>, lauf_id: int|null, ruecklastschriften: list<\stdClass>, mahnungen: list<\stdClass>, beschluesse: list<\stdClass>}>
     */
    private function wege(array $forderungIds): array
    {
        if ($forderungIds === []) {
            return [];
        }
        $ids = '{'.implode(',', $forderungIds).'}';
        $zahlungen = $laeufe = $rueck = $mahnungen = [];
        foreach (DB::select('select z.forderung_id, z.betrag::text as betrag, z.zahlweg, z.kontoumsatz_id, z.guthaben_id,
                                    coalesce(u.buchungstag, l.faelligkeit, z.zugeordnet_am::date)::text as tag,
                                    bk.buchung_id, p.lastschriftlauf_id as lauf_id
                               from zahlung z
                               left join kontoumsatz u on u.id = z.kontoumsatz_id
                               left join buchung_kontoumsatz_gueltig bk on bk.kontoumsatz_id = z.kontoumsatz_id
                               left join lastschriftlauf_position p on p.id = z.lastschriftlauf_position_id
                               left join lastschriftlauf l on l.id = p.lastschriftlauf_id
                              where z.forderung_id = any (?::bigint[]) and z.aufgehoben_am is null order by tag, z.id', [$ids]) as $z) {
            $zahlungen[(int) $z->forderung_id][] = $z;
        }
        foreach (DB::select('select p.forderung_id, max(p.lastschriftlauf_id) as lauf_id from lastschriftlauf_position p
                              where p.forderung_id = any (?::bigint[]) and p.ausgeschlossen_am is null group by p.forderung_id', [$ids]) as $l) {
            $laeufe[(int) $l->forderung_id] = (int) $l->lauf_id;
        }
        foreach (DB::select('select p.forderung_id, r.grund_code, r.grund, r.rueckgabetag::text as tag, r.kontoumsatz_id, p.lastschriftlauf_id as lauf_id
                               from ruecklastschrift r join lastschriftlauf_position p on p.id = r.lastschriftlauf_position_id
                              where p.forderung_id = any (?::bigint[]) order by r.rueckgabetag, r.id', [$ids]) as $r) {
            $rueck[(int) $r->forderung_id][] = $r;
        }
        foreach (DB::select('select mf.forderung_id, m.bezeichnung, m.tag::text as tag from mahnung_forderung mf join mahnung m on m.id = mf.mahnung_id
                              where mf.forderung_id = any (?::bigint[]) order by m.tag, m.id', [$ids]) as $m) {
            $mahnungen[(int) $m->forderung_id][] = $m;
        }
        // Ausbuchung auf Beschluss (7.10): der Beschluss als Sprungziel (V9, 6.12.2026)
        $beschluesse = [];
        foreach (DB::select('select distinct a.forderung_id, b.id, b.nummer from ausbuchung a join beschluss b on b.id = a.beschluss_id
                              where a.forderung_id = any (?::bigint[]) order by b.nummer', [$ids]) as $b) {
            $beschluesse[(int) $b->forderung_id][] = $b;
        }
        $je = [];
        foreach ($forderungIds as $id) {
            $je[$id] = ['zahlungen' => $zahlungen[$id] ?? [], 'lauf_id' => $laeufe[$id] ?? null,
                'ruecklastschriften' => $rueck[$id] ?? [], 'mahnungen' => $mahnungen[$id] ?? [], 'beschluesse' => $beschluesse[$id] ?? []];
        }

        return $je;
    }

    /**
     * Ausbuchungen (beantragt, freigegeben oder abgelehnt) und aufgehobene Zahlungen je Forderung, mit Grund, Person
     * und Tag. Sie ändern den Saldo nicht (oder nicht mehr) und standen bisher nur im Protokoll (Abgleich „Daten ohne
     * Anzeige“, 26.11.2026).
     *
     * @param  list<int>  $forderungIds
     * @return array<int, list<string>>
     */
    private function vermerke(array $forderungIds): array
    {
        if ($forderungIds === []) {
            return [];
        }
        $ids = '{'.implode(',', $forderungIds).'}';
        $je = [];
        foreach (DB::select('select a.forderung_id, a.betrag::text as betrag, a.grund, a.beantragt_von, a.beantragt_am, a.ohne_zweitfreigabe,
                                    a.entscheidung, a.entschieden_von, a.entschieden_am, a.entscheidung_bemerkung, b.nummer as beschluss
                               from ausbuchung a left join beschluss b on b.id = a.beschluss_id
                              where a.forderung_id = any (?::bigint[]) order by a.id', [$ids]) as $a) {
            $teile = [Erfassung::vermerk('Ausbuchung '.Anzeige::euro((string) $a->betrag).' beantragt', $a->beantragt_von, $a->beantragt_am, $a->grund)];
            if ($a->beschluss !== null) {
                $teile[] = 'Beschluss '.$a->beschluss;
            }
            if ($a->entscheidung !== null) {
                $teile[] = Erfassung::vermerk($a->entscheidung === 'freigegeben' ? 'freigegeben' : 'abgelehnt', $a->entschieden_von, $a->entschieden_am, $a->entscheidung_bemerkung);
            } elseif ($a->ohne_zweitfreigabe) {
                $teile[] = 'ohne Zweitfreigabe';
            }
            $je[(int) $a->forderung_id][] = implode('; ', array_filter($teile));
        }
        foreach (DB::select('select z.forderung_id, z.betrag::text as betrag, z.aufgehoben_von, z.aufgehoben_am, z.aufhebungsgrund
                               from zahlung z where z.forderung_id = any (?::bigint[]) and z.aufgehoben_am is not null order by z.id', [$ids]) as $z) {
            $je[(int) $z->forderung_id][] = (string) Erfassung::vermerk('Zahlung '.Anzeige::euro((string) $z->betrag).' aufgehoben', $z->aufgehoben_von, $z->aufgehoben_am, $z->aufhebungsgrund);
        }

        return $je;
    }
}
