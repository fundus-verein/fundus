<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliedsnummer;
use App\Support\Anzeige;
use Illuminate\Support\Facades\DB;

/**
 * Prüfliste „Beitrag nicht erhebbar“, umgekehrte Richtung (Fachkonzept 7.4): Die Mitgliedschaft
 * ist beendet (oder die Beendigung ist schon erfasst), aber eine Beitragsvereinbarung oder ein
 * Beitragsmandat läuft weiter.
 *
 *   - Vereinbarung: gilt über den letzten Tag der Mitgliedschaft hinaus. Vorschlag: ab dem
 *     Austritt beenden.
 *   - Mandat: Zweck Beitrag, aktiv und offen, war in einer Vereinbarung der beendeten
 *     Mitgliedschaft hinterlegt und wird von keiner Vereinbarung einer laufenden Mitgliedschaft
 *     mehr gebraucht (eine Familie kann es für ein weiteres Kind nutzen). Vorschlag: widerrufen
 *     mit Grund ab dem Austritt; sonst verfällt es erst nach 36 Monaten (8.2).
 *
 * Die Liste schlägt nur vor; die Kasse entscheidet je Fall (G10). Ein Beitragslauf erhebt nach
 * dem Austritt ohnehin nichts mehr; die Liste hält die Daten sauber und verhindert, dass ein
 * Mandat ungewollt für einen anderen Zweck weiterläuft.
 */
final class NachAustritt
{
    public function __construct(
        private readonly Beitragsvereinbarungen $vereinbarungen,
        private readonly Mandate $mandate,
        private readonly Mitgliedsnummer $nummer,
    ) {}

    /**
     * @return list<array{art: 'vereinbarung'|'mandat', id: int, partner_id: int, mitgliedschaft_id: int, mitgliedsnummer: string, name: string|null, text: string, beendet_ab: string}>
     */
    public function faelle(): array
    {
        $heute = now()->toDateString();
        $faelle = [];

        foreach (DB::select(
            "select v.id, ms.id as mitgliedschaft_id, ms.partner_id, ms.mitgliedsnummer, b.ab::text as beendet_ab,
                    (select a.bezeichnung from beitragsart_zustand a where a.beitragsart_id = v.beitragsart_id
                      order by a.gueltig @> least(b.ab - 1, ?::date) desc, lower(a.gueltig) desc limit 1) as beitragsart,
                    (select case when bool_or(upper_inf(z.gueltig)) then null else max(upper(z.gueltig)) end::text
                       from beitragsvereinbarung_zustand z where z.beitragsvereinbarung_id = v.id) as bis
               from beitragsvereinbarung v
               join mitgliedschaft ms on ms.id = v.mitgliedschaft_id
               join lateral (select lower(s.gueltig) as ab from mitgliedschaft_status s
                              where s.mitgliedschaft_id = ms.id and s.status = 'beendet') b on true
              where exists (select from beitragsvereinbarung_zustand z where z.beitragsvereinbarung_id = v.id
                              and (upper_inf(z.gueltig) or upper(z.gueltig) > b.ab))
              order by b.ab, ms.mitgliedsnummer",
            [$heute],
        ) as $v) {
            $faelle[] = [
                'art' => 'vereinbarung', 'id' => (int) $v->id, 'partner_id' => (int) $v->partner_id, 'mitgliedschaft_id' => (int) $v->mitgliedschaft_id,
                'mitgliedsnummer' => $this->nummer->anzeigen((int) $v->mitgliedsnummer), 'name' => null,
                'text' => sprintf('Beitragsvereinbarung „%s“ läuft %s weiter', $v->beitragsart, $v->bis === null ? 'unbefristet' : 'bis '.Anzeige::datum((string) $v->bis)),
                'beendet_ab' => (string) $v->beendet_ab,
            ];
        }

        foreach (DB::select(
            "select distinct on (m.id) m.id, m.mandatsreferenz, m.partner_id, ms.id as mitgliedschaft_id, ms.mitgliedsnummer, b.ab::text as beendet_ab
               from sepa_mandat m
               join sepa_mandat_zustand mz on mz.sepa_mandat_id = m.id and mz.status = 'aktiv' and upper_inf(mz.gueltig)
               join beitragsvereinbarung_zustand z on z.sepa_mandat_id = m.id
               join beitragsvereinbarung v on v.id = z.beitragsvereinbarung_id
               join mitgliedschaft ms on ms.id = v.mitgliedschaft_id
               join lateral (select lower(s.gueltig) as ab from mitgliedschaft_status s
                              where s.mitgliedschaft_id = ms.id and s.status = 'beendet') b on true
              where m.zweck = 'beitrag'
                -- keine Vereinbarung einer Mitgliedschaft ohne Austritt braucht das Mandat noch
                and not exists (select from beitragsvereinbarung_zustand z2
                                  join beitragsvereinbarung v2 on v2.id = z2.beitragsvereinbarung_id
                                 where z2.sepa_mandat_id = m.id and (upper_inf(z2.gueltig) or upper(z2.gueltig) > ?::date)
                                   and not exists (select from mitgliedschaft_status s2 where s2.mitgliedschaft_id = v2.mitgliedschaft_id
                                                    and s2.status = 'beendet' and lower(s2.gueltig) <= coalesce(upper(z2.gueltig), 'infinity'::date)))
              order by m.id, b.ab desc",
            [$heute],
        ) as $m) {
            $faelle[] = [
                'art' => 'mandat', 'id' => (int) $m->id, 'partner_id' => (int) $m->partner_id, 'mitgliedschaft_id' => (int) $m->mitgliedschaft_id,
                'mitgliedsnummer' => $this->nummer->anzeigen((int) $m->mitgliedsnummer), 'name' => null,
                'text' => "Beitragsmandat {$m->mandatsreferenz} ist weiter aktiv",
                'beendet_ab' => (string) $m->beendet_ab,
            ];
        }

        $namen = $this->namen(array_values(array_unique(array_map(fn (array $f): int => $f['partner_id'], $faelle))), $heute);
        foreach ($faelle as $i => $f) {
            $faelle[$i]['name'] = $namen[$f['partner_id']] ?? null;
        }

        return $faelle;
    }

    /** Vereinbarung ab dem Austritt beenden. */
    public function vereinbarungBeenden(int $id, ?string $kommentar = null): void
    {
        $ab = $this->austritt('select lower(s.gueltig)::text as ab from beitragsvereinbarung v
            join mitgliedschaft_status s on s.mitgliedschaft_id = v.mitgliedschaft_id and s.status = \'beendet\' where v.id = ?', $id);
        $this->vereinbarungen->beenden($id, $ab, $kommentar ?? 'Mitgliedschaft beendet (Prüfliste nach Austritt)');
    }

    /** Mandat ab dem Austritt widerrufen, mit Grund. */
    public function mandatWiderrufen(int $id, string $grund, ?string $kommentar = null): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        $fall = collect($this->faelle())->first(fn (array $f): bool => $f['art'] === 'mandat' && $f['id'] === $id)
            ?? throw new \DomainException('Dieses Mandat wird noch gebraucht oder ist nicht mehr aktiv.');
        $this->mandate->widerrufen($id, $fall['beendet_ab'], trim($grund), $kommentar ?? 'Mitgliedschaft beendet (Prüfliste nach Austritt)');
    }

    /**
     * Folgen einer Beendigung gleich mit erledigen (23.11.2026): Kündigung, Tod und Streichung beenden die
     * Beitragsvereinbarungen der Mitgliedschaft zum Austritt und widerrufen ihre Beitragsmandate ab dem Austritt,
     * genau die Fälle, die diese Prüfliste sonst danach vorschlüge. Ein Mandat, das noch eine laufende Mitgliedschaft
     * braucht (Familie, weiteres Kind), bleibt. Läuft in derselben Transaktion wie die Beendigung.
     *
     * @return array{vereinbarungen: int, mandate: list<string>} was beendet bzw. widerrufen wurde (Mandatsreferenzen)
     */
    public function folgenErledigen(int $mitgliedschaftId, string $grund, ?string $kommentar = null): array
    {
        $vereinbarungen = 0;
        foreach ($this->faelle() as $f) {
            if ($f['art'] === 'vereinbarung' && $f['mitgliedschaft_id'] === $mitgliedschaftId) {
                $this->vereinbarungBeenden($f['id'], $kommentar ?? $grund);
                $vereinbarungen++;
            }
        }
        $mandate = [];
        foreach ($this->faelle() as $f) {
            if ($f['art'] === 'mandat' && $this->gehoertZu($f['id'], $mitgliedschaftId)) {
                $this->mandatWiderrufen($f['id'], $grund, $kommentar ?? $grund);
                $mandate[] = (string) DB::scalar('select mandatsreferenz from sepa_mandat where id = ?', [$f['id']]);
            }
        }

        return ['vereinbarungen' => $vereinbarungen, 'mandate' => $mandate];
    }

    /**
     * Vorschau für den Dialog, bevor die Beendigung gespeichert ist: Beitragsvereinbarungen der Mitgliedschaft,
     * die über $ab hinaus laufen, und ihre aktiven Beitragsmandate, die keine andere laufende Mitgliedschaft
     * braucht.
     *
     * @return array{vereinbarungen: list<string>, mandate: list<string>} Bezeichnungen der Beitragsarten, Mandatsreferenzen
     */
    public function folgenVorschau(int $mitgliedschaftId, string $ab): array
    {
        $vereinbarungen = array_map(fn (\stdClass $r): string => (string) $r->bezeichnung, array_values(DB::select(
            'select distinct (select a.bezeichnung from beitragsart_zustand a where a.beitragsart_id = v.beitragsart_id
                               order by lower(a.gueltig) desc limit 1) as bezeichnung
               from beitragsvereinbarung v join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id
              where v.mitgliedschaft_id = ? and (upper_inf(z.gueltig) or upper(z.gueltig) > ?::date)',
            [$mitgliedschaftId, $ab],
        )));
        $mandate = array_map(fn (\stdClass $r): string => (string) $r->mandatsreferenz, array_values(DB::select(
            "select distinct m.mandatsreferenz
               from sepa_mandat m
               join sepa_mandat_zustand mz on mz.sepa_mandat_id = m.id and mz.status = 'aktiv' and upper_inf(mz.gueltig)
               join beitragsvereinbarung_zustand z on z.sepa_mandat_id = m.id
               join beitragsvereinbarung v on v.id = z.beitragsvereinbarung_id and v.mitgliedschaft_id = ?
              where m.zweck = 'beitrag'
                and not exists (select from beitragsvereinbarung_zustand z2
                                  join beitragsvereinbarung v2 on v2.id = z2.beitragsvereinbarung_id
                                 where z2.sepa_mandat_id = m.id and v2.mitgliedschaft_id <> ?
                                   and (upper_inf(z2.gueltig) or upper(z2.gueltig) > ?::date)
                                   and not exists (select from mitgliedschaft_status s2 where s2.mitgliedschaft_id = v2.mitgliedschaft_id
                                                    and s2.status = 'beendet' and lower(s2.gueltig) <= coalesce(upper(z2.gueltig), 'infinity'::date)))",
            [$mitgliedschaftId, $mitgliedschaftId, now()->toDateString()],
        )));

        return ['vereinbarungen' => $vereinbarungen, 'mandate' => $mandate];
    }

    /** Steht das Mandat in einer Beitragsvereinbarung dieser Mitgliedschaft? */
    private function gehoertZu(int $mandatId, int $mitgliedschaftId): bool
    {
        return DB::table('beitragsvereinbarung_zustand as z')->join('beitragsvereinbarung as v', 'v.id', '=', 'z.beitragsvereinbarung_id')
            ->where('z.sepa_mandat_id', $mandatId)->where('v.mitgliedschaft_id', $mitgliedschaftId)->exists();
    }

    private function austritt(string $sql, int $id): string
    {
        $ab = DB::selectOne($sql, [$id])?->ab;
        if ($ab === null) {
            throw new \DomainException('Für diese Mitgliedschaft ist kein Austritt erfasst.');
        }

        return (string) $ab;
    }

    /**
     * @param  list<int>  $partner
     * @return array<int, string>
     */
    private function namen(array $partner, string $tag): array
    {
        if ($partner === []) {
            return [];
        }
        $namen = [];
        foreach (DB::table('personenname')->whereIn('partner_id', $partner)->whereRaw('gueltig @> ?::date', [$tag])
            ->get(['partner_id', 'vorname', 'nachname']) as $n) {
            $namen[(int) $n->partner_id] = trim($n->vorname.' '.$n->nachname);
        }
        foreach (DB::table('organisationsname')->whereIn('partner_id', $partner)->whereRaw('gueltig @> ?::date', [$tag])
            ->get(['partner_id', 'name']) as $o) {
            $namen[(int) $o->partner_id] ??= (string) $o->name;
        }

        return $namen;
    }
}
