<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Kassenbuch\Betrag;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Ausbuchung uneinbringlicher Forderungen (Fachkonzept 7.10).
 *
 * Ausgebucht wird nach der letzten Mahnstufe (Vorlage an den Vorstand, 7.7) oder jederzeit vorher,
 * wenn die Kasse es entscheidet, mit oder ohne Beschluss des Vorstands (5.12.2026: auch der
 * Kassenwart darf das, alles steht im Änderungsprotokoll). Nur nicht, solange die Forderung in einem
 * laufenden Lastschriftlauf steckt: Dann erst den Lauf abwarten oder die Position herausnehmen.
 * Ausgebucht wird der offene Betrag; die Forderung bleibt unverändert.
 *
 * Wirksam wird die Ausbuchung mit Beschluss sofort; ohne Beschluss gibt sie eine zweite Person frei,
 * solange der Vereinsparameter freigabe.ausbuchung an ist (I63). Ist er aus, gilt sie sofort und
 * trägt „ohne Zweitfreigabe“ (I64). Eine ausgebuchte Forderung wird nicht mehr gemahnt; geht doch
 * noch Geld ein, wird es ihr wie jeder Forderung zugeordnet.
 */
final class Ausbuchungen
{
    public function __construct(
        private readonly Freigaben $freigaben,
    ) {}

    /**
     * @return int die ID der Ausbuchung
     *
     * @throws \DomainException ohne Grund, ohne offenen Betrag oder solange ein Lastschriftlauf die Forderung einzieht
     */
    public function beantragen(int $userId, int $forderungId, string $grund, ?int $beschlussId = null): int
    {
        $grund = trim($grund);
        if ($grund === '') {
            throw new \DomainException('Eine Ausbuchung braucht einen Grund.');
        }

        return DB::transaction(function () use ($userId, $forderungId, $grund, $beschlussId): int {
            DB::table('forderung')->where('id', $forderungId)->exists()
                ?: throw new \DomainException("Forderung {$forderungId} gibt es nicht.");
            $stand = DB::selectOne('select offen::text as offen, laufstatus from forderung_stand where forderung_id = ?', [$forderungId]);
            $offen = Betrag::pruefen((string) $stand->offen);
            if (Betrag::cent($offen) <= 0) {
                throw new \DomainException('Diese Forderung ist nicht mehr offen.');
            }
            if ($stand->laufstatus !== null) {
                throw new \DomainException('Diese Forderung steckt in einem laufenden Lastschriftlauf. Erst den Lauf abschließen oder die Position herausnehmen, dann ausbuchen.');
            }

            $ohne = $beschlussId === null && ! $this->freigaben->verlangt(Freigabeaktion::Ausbuchung, now()->toDateString());
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Forderung ausbuchen', "Forderung {$forderungId}", $grund);

            return (int) DB::selectOne(
                'insert into ausbuchung (forderung_id, betrag, grund, beschluss_id, ohne_zweitfreigabe, beantragt_von) values (?, ?, ?, ?, ?, ?) returning id',
                [$forderungId, $offen, $grund, $beschlussId, $ohne, $userId],
            )->id;
        });
    }

    /** Freigabe oder Ablehnung durch eine andere Person (I63). Eine Ablehnung braucht einen Grund. */
    public function entscheiden(int $userId, int $ausbuchungId, bool $freigeben, ?string $bemerkung = null): void
    {
        $bemerkung = $bemerkung === null ? null : (trim($bemerkung) ?: null);
        if (! $freigeben && $bemerkung === null) {
            throw new \DomainException('Bitte kurz begründen, warum die Ausbuchung abgelehnt wird.');
        }

        DB::transaction(function () use ($userId, $ausbuchungId, $freigeben, $bemerkung): void {
            $a = DB::selectOne('select forderung_id, beantragt_von, ausbuchung_stand(id) as stand from ausbuchung where id = ?', [$ausbuchungId])
                ?? throw new \DomainException("Ausbuchung {$ausbuchungId} gibt es nicht.");
            if ($a->stand !== 'wartet') {
                throw new \DomainException('Diese Ausbuchung wartet nicht (mehr) auf eine Freigabe.');
            }
            if (! $this->freigaben->darfFreigeben((int) $a->beantragt_von, $userId)) {
                throw new \DomainException('Freigeben darf nur eine andere Person als die, die die Ausbuchung beantragt hat.');
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, $freigeben ? 'Ausbuchung freigeben' : 'Ausbuchung ablehnen', "Forderung {$a->forderung_id}", $bemerkung);
            DB::update('update ausbuchung set entschieden_am = now(), entschieden_von = ?, entscheidung = ?, entscheidung_bemerkung = ? where id = ?',
                [$userId, $freigeben ? 'freigegeben' : 'abgelehnt', $bemerkung, $ausbuchungId]);
        });
    }

    /**
     * Ausbuchungen, die auf Freigabe warten, älteste zuerst.
     *
     * @return list<\stdClass> id, forderung_id, partner_id, name, bezug, betrag, grund, beantragt_von_id, beantragt_von, beantragt_am
     */
    public function wartend(): array
    {
        $tag = now()->toDateString();

        return array_values(DB::select(
            "select a.id, a.forderung_id, f.schuldner_partner_id as partner_id, f.bezug, a.betrag::text as betrag, a.grund,
                    a.beantragt_von as beantragt_von_id, u.name as beantragt_von, a.beantragt_am,
                    coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = f.schuldner_partner_id and n.gueltig @> ?::date),
                             (select o.name from organisationsname o where o.partner_id = f.schuldner_partner_id and o.gueltig @> ?::date)) as name
               from ausbuchung a join forderung f on f.id = a.forderung_id join users u on u.id = a.beantragt_von
              where ausbuchung_stand(a.id) = 'wartet'
              order by a.beantragt_am, a.id",
            [$tag, $tag],
        ));
    }

    /**
     * Ausbuchungen, die sich auf einen Beschluss stützen, mit Schuldner (Name heute) und Entscheidung: der Rückweg
     * vom Beschluss zu den Mitgliedern (Verknüpfungen V9, 6.12.2026).
     *
     * @return list<\stdClass>
     */
    public function zumBeschluss(int $beschlussId): array
    {
        return array_values(DB::select(
            'select f.schuldner_partner_id as partner_id, pn.anzeigename as name, a.betrag::text as betrag, a.entscheidung
               from ausbuchung a join forderung f on f.id = a.forderung_id
               cross join lateral partner_name_am(f.schuldner_partner_id, current_date) pn
              where a.beschluss_id = ? order by pn.sortiername, a.id',
            [$beschlussId],
        ));
    }

    /**
     * Beschlüsse für die Auswahl, neueste zuerst.
     *
     * @return array<int, string>
     */
    public function beschluesse(int $hoechstens = 50): array
    {
        $liste = [];
        foreach (DB::select('select id, nummer, titel from beschluss order by gefasst_am desc, id desc limit ?', [$hoechstens]) as $b) {
            $liste[(int) $b->id] = $b->nummer.' '.$b->titel;
        }

        return $liste;
    }
}
