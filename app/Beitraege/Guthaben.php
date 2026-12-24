<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Kassenbuch\Betrag;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Support\Suche\Suchmuster;
use Illuminate\Support\Facades\DB;

/**
 * Guthaben aus Überzahlungen (Fachkonzept 7.10).
 *
 * Zahlt jemand mehr, als offen ist, vermerkt die Kasse den Rest des Eingangs als Guthaben des
 * Zahlers. Es steht im Mitgliedskonto und wird mit seinen nächsten offenen Forderungen
 * verrechnet: Fundus schlägt je Guthaben die älteste offene Forderung vor, verrechnet wird auf
 * Bestätigung. Eine Verrechnung ist eine Zahlung aus demselben Eingang (E-34), sie lässt sich
 * wie jede Zahlung mit Grund aufheben. Ein falsch vermerktes Guthaben wird mit Grund aufgehoben,
 * solange nichts davon verrechnet ist. Rückzahlung und Umwidmung als Spende folgen mit Auszahlung
 * und Spenden.
 *
 * Die Grenzen (höchstens der Rest des Eingangs, höchstens das Guthaben, nur Forderungen desselben
 * Partners) prüft die Datenbank (Trigger guthaben_pruefen, zahlung_pruefen).
 */
final class Guthaben
{
    /** @return int die ID des Guthabens */
    public function vermerken(int $userId, int $kontoumsatzId, int $partnerId, string $betrag, ?string $bemerkung = null): int
    {
        $betrag = Betrag::pruefen($betrag);
        if (Betrag::cent($betrag) <= 0) {
            throw new \DomainException('Der Betrag ist größer als null.');
        }

        return DB::transaction(function () use ($userId, $kontoumsatzId, $partnerId, $betrag, $bemerkung): int {
            $gebucht = DB::selectOne('select exists (select from buchung_kontoumsatz_gueltig b where b.kontoumsatz_id = ?) as ja', [$kontoumsatzId])?->ja;
            if ($gebucht !== true) {
                throw new \DomainException('Den Eingang zuerst im Kassenbuch buchen, dann das Guthaben vermerken.');
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Guthaben vermerken', "Kontoumsatz {$kontoumsatzId}", $bemerkung);

            return (int) DB::selectOne(
                'insert into guthaben (partner_id, kontoumsatz_id, betrag, bemerkung, angelegt_von) values (?, ?, ?, ?, ?) returning id',
                [$partnerId, $kontoumsatzId, $betrag, $bemerkung, $userId],
            )->id;
        });
    }

    /** @return int die ID der Zahlung */
    public function verrechnen(int $userId, int $guthabenId, int $forderungId, string $betrag, ?string $kommentar = null): int
    {
        $betrag = Betrag::pruefen($betrag);

        return DB::transaction(function () use ($userId, $guthabenId, $forderungId, $betrag, $kommentar): int {
            $g = DB::selectOne(
                'select g.kontoumsatz_id, k.kontoart from guthaben g join kontoumsatz u on u.id = g.kontoumsatz_id
                   join geldkonto k on k.id = u.geldkonto_id where g.id = ?',
                [$guthabenId],
            ) ?? throw new \DomainException("Das Guthaben {$guthabenId} gibt es nicht.");
            if (self::imLastschriftlauf($forderungId)) {
                throw new \DomainException('Diese Forderung steht in einem offenen Lastschriftlauf.');
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Guthaben verrechnen', "Guthaben {$guthabenId}", $kommentar);

            return (int) DB::selectOne(
                'insert into zahlung (forderung_id, kontoumsatz_id, betrag, zahlweg, guthaben_id, zugeordnet_von) values (?, ?, ?, ?, ?, ?) returning id',
                [$forderungId, $g->kontoumsatz_id, $betrag, $g->kontoart === 'Barkasse' ? 'bar' : 'ueberweisung', $guthabenId, $userId],
            )->id;
        });
    }

    /**
     * Je Guthaben mit Rest die älteste offene Forderung desselben Partners, die nicht im Lastschrifteinzug steht.
     *
     * @return list<array{guthaben_id: int, forderung_id: int, partner_id: int, name: string|null, bezug: string, faellig_am: string, betrag: string}>
     */
    public function vorschlaege(): array
    {
        $liste = [];
        foreach (DB::select(
            "select g.id as guthaben_id, g.partner_id, guthaben_rest(g.id)::text as rest, f.id as forderung_id, f.bezug, f.faellig_am::text as faellig_am,
                    f.offen::text as offen,
                    coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = g.partner_id and n.gueltig @> current_date),
                             (select o.name from organisationsname o where o.partner_id = g.partner_id and o.gueltig @> current_date)) as name
               from guthaben g
               cross join lateral (
                   select f.*, s.offen from forderung f join forderung_stand s on s.forderung_id = f.id
                    where f.schuldner_partner_id = g.partner_id and s.offen > 0 and s.laufstatus is null
                    order by f.faellig_am, f.id limit 1
               ) f
              where guthaben_rest(g.id) > 0
              order by g.id",
        ) as $v) {
            $liste[] = [
                'guthaben_id' => (int) $v->guthaben_id, 'forderung_id' => (int) $v->forderung_id, 'partner_id' => (int) $v->partner_id,
                'name' => $v->name, 'bezug' => (string) $v->bezug, 'faellig_am' => (string) $v->faellig_am,
                'betrag' => Betrag::euro(min(Betrag::cent((string) $v->rest), Betrag::cent((string) $v->offen))),
            ];
        }

        return $liste;
    }

    /**
     * Verrechnet die gewählten Guthaben mit ihren Vorschlägen, so lange Guthaben und offene Forderungen reichen.
     *
     * @param  list<int>  $guthaben
     * @return int Anzahl der Verrechnungen
     */
    public function verrechnenNachVorschlag(int $userId, array $guthaben): int
    {
        return DB::transaction(function () use ($userId, $guthaben): int {
            $anzahl = 0;
            // Ein Guthaben kann mehrere Forderungen begleichen: so lange vorschlagen, bis nichts mehr passt
            for ($runde = 0; $runde < 50; $runde++) {
                $passend = array_values(array_filter($this->vorschlaege(), fn (array $v): bool => in_array($v['guthaben_id'], $guthaben, true)));
                if ($passend === []) {
                    break;
                }
                foreach ($passend as $v) {
                    $this->verrechnen($userId, $v['guthaben_id'], $v['forderung_id'], $v['betrag'], 'Verrechnung mit Guthaben (Vorschlag)');
                    $anzahl++;
                }
            }

            return $anzahl;
        });
    }

    public function aufheben(int $userId, int $guthabenId, string $grund): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        DB::transaction(function () use ($userId, $guthabenId, $grund): void {
            if (DB::table('guthaben')->where('id', $guthabenId)->whereNotNull('aufgehoben_am')->exists()) {
                throw new \DomainException('Dieses Guthaben ist schon aufgehoben.');
            }
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Guthaben aufheben', "Guthaben {$guthabenId}", trim($grund));
            DB::table('guthaben')->where('id', $guthabenId)
                ->update(['aufgehoben_am' => DB::raw('now()'), 'aufgehoben_von' => $userId, 'aufhebungsgrund' => trim($grund)]);
        });
    }

    /**
     * Guthaben eines Partners mit Rest, ältestes zuerst.
     *
     * @return list<\stdClass> id, kontoumsatz_id, buchungstag, betrag, rest, aufgehoben
     */
    public function fuerPartner(int $partnerId): array
    {
        return array_values(DB::select(
            'select g.id, g.kontoumsatz_id, u.buchungstag::text as buchungstag, g.betrag::text as betrag, guthaben_rest(g.id)::text as rest,
                    g.aufgehoben_am is not null as aufgehoben
               from guthaben g join kontoumsatz u on u.id = g.kontoumsatz_id where g.partner_id = ? order by g.id',
            [$partnerId],
        ));
    }

    /**
     * Partner zur Auswahl, gefiltert nach Name.
     *
     * @return array<int, string>
     */
    public function partnerSuchen(string $suche, int $hoechstens = 30): array
    {
        // Suchsprache (V14), genaue Treffer vor ähnlichen
        $muster = Suchmuster::aus($suche);
        if ($muster === null) {
            return [];
        }
        [$sql, $b] = $muster->sql('p.name');
        [$exakt, $eb] = $muster->sql('p.name', aehnliche: false);
        $liste = [];
        foreach (DB::select(
            "select partner_id, name from (
                select n.partner_id, concat_ws(' ', n.vorname, n.nachname) as name from personenname n where n.gueltig @> current_date
                union all
                select o.partner_id, o.name from organisationsname o where o.gueltig @> current_date
             ) p where {$sql} order by case when {$exakt} then 0 else 1 end, p.name limit ?",
            [...$b, ...$eb, $hoechstens],
        ) as $p) {
            $liste[(int) $p->partner_id] = (string) $p->name;
        }

        return $liste;
    }

    public function name(int $partnerId): ?string
    {
        $n = DB::selectOne(
            "select coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = ? and n.gueltig @> current_date),
                             (select o.name from organisationsname o where o.partner_id = ? and o.gueltig @> current_date)) as name",
            [$partnerId, $partnerId],
        );

        return $n?->name === null ? null : (string) $n->name;
    }

    private static function imLastschriftlauf(int $forderungId): bool
    {
        return DB::table('forderung_stand')->where('forderung_id', $forderungId)->whereNotNull('laufstatus')->exists();
    }
}
