<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Kommunikation\Anhaenge;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Nachrichten;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ist eine Einladungs-Mail zur Mitgliederversammlung unzustellbar, geht sofort ein Brief hinterher (Fachkonzept 14.1).
 * Der Brief braucht keine zweite Freigabe: Inhalt und Empfängerkreis hat die Aussendung schon freigegeben. Er liegt dann
 * im Briefstapel und verweist auf die Mail (`nachricht.nachgesandt_von`, wie „Als Brief nachsenden …“, Briefnachsendung).
 * Ob die Frist für die Person noch reicht, rechnet fristgefaehrdet().
 */
final class Einladungsnachlauf
{
    public function __construct(
        private readonly Anhaenge $anhaenge,
        private readonly Nachrichten $nachrichten,
        private readonly Kanalwahl $kanalwahl,
        private readonly Versammlungen $versammlungen,
        private readonly Vereinsparameter $parameter,
    ) {}

    /** @return int Zahl der neuen Briefe; mehrfach aufrufbar */
    public function lauf(): int
    {
        $anzahl = 0;
        foreach ($this->unzustellbar() as $u) {
            $anzahl += DB::transaction(function () use ($u): int {
                DB::select("select pg_advisory_xact_lock(hashtext('einladungsnachlauf'))");
                if ($this->briefZu((int) $u->partner_id, (int) $u->nachricht_id) !== null || $u->vorlage_brief === null) {
                    return 0;
                }
                $heute = now()->toDateString();
                $weg = $this->kanalwahl->fuerKanal((int) $u->partner_id, 'einladung_mv', $heute, 'brief');
                if (! $weg->wirdVersendet()) {
                    return 0;
                }
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Einladung zur Versammlung per Brief nachgesandt', bezug: 'versammlung:'.$u->versammlung_id);

                return $this->nachrichten->erzeugen((int) $u->partner_id, 'einladung_mv', ['brief' => (int) $u->vorlage_brief], $heute, $this->versammlungen->platzhalter((int) $u->versammlung_id), $weg,
                    anhaenge: array_map(intval(...), $this->anhaenge->derAussendung((int) $u->aussendung_id)),
                    nachgesandtVon: (int) $u->nachricht_id) === null ? 0 : 1;
            });
        }

        return $anzahl;
    }

    /**
     * Personen, deren Einladungs-Mail zurückkam: mit Brief und ob die Frist für sie noch reicht.
     *
     * @return list<array{partner_id: int, name: string, brief: bool, brief_am: ?string, zugang: ?string, spaetestens: string, gefaehrdet: bool}>
     */
    public function liste(int $versammlungId): array
    {
        $v = $this->versammlungen->versammlung($versammlungId);
        $spaetestens = CarbonImmutable::parse((string) $v->datum)->subDays((int) $v->einladungsfrist_tage)->toDateString();
        $postlauf = (int) $this->parameter->wert('versammlung.postlaufzeit_tage', (string) $v->datum);
        $liste = [];
        foreach ($this->unzustellbar($versammlungId) as $u) {
            $brief = $this->briefZu((int) $u->partner_id, (int) $u->nachricht_id);
            $zugang = $brief === null ? null : CarbonImmutable::parse((string) $brief->tag)->addDays($v->einladungsfrist_beginn === 'zugang' ? $postlauf : 0)->toDateString();
            $liste[] = ['partner_id' => (int) $u->partner_id, 'name' => (string) $u->name, 'brief' => $brief !== null, 'brief_am' => $brief?->zur_post, 'zugang' => $zugang, 'spaetestens' => $spaetestens, 'gefaehrdet' => $zugang === null || $zugang > $spaetestens];
        }

        return $liste;
    }

    /** Arbeitsliste: Personen mit gefährdeter Frist in anstehenden Versammlungen */
    public function fristgefaehrdet(): int
    {
        $anzahl = 0;
        foreach (DB::table('versammlung')->where('status', 'eingeladen')->where('datum', '>=', now()->toDateString())->pluck('id') as $id) {
            $anzahl += count(array_filter($this->liste((int) $id), fn (array $p): bool => $p['gefaehrdet']));
        }

        return $anzahl;
    }

    /** @return list<\stdClass> */
    private function unzustellbar(?int $versammlungId = null): array
    {
        return array_values(DB::select(
            "select v.id as versammlung_id, n.partner_id, n.id as nachricht_id, a.id as aussendung_id,
                    coalesce((select f.vorlage_id from vorlage_fassung f where f.id = a.fassung_brief_id),
                             (select max(w.id) from vorlage_je_kanal w where w.zweck = 'einladung_mv' and w.kanal = 'brief')) as vorlage_brief,
                    (select pn.anzeigename from partner_name_am(n.partner_id, current_date) pn) as name
               from versammlung v join aussendung a on a.id = v.aussendung_id join nachricht n on n.aussendung_id = a.id and n.kanal = 'email'
              where v.status = 'eingeladen' and v.datum >= ?::date and (?::bigint is null or v.id = ?)
                and exists (select 1 from nachricht_zustellung z where z.nachricht_id = n.id and z.ereignis = 'unzustellbar')
              order by n.id", [now()->toDateString(), $versammlungId, $versammlungId]));
    }

    /** Späterer Einladungsbrief an dieselbe Person: Tag, an dem er zur Post ging oder (liegt er noch im Stapel) frühestens geht */
    private function briefZu(int $partnerId, int $nachrichtId): ?\stdClass
    {
        // Nur der gültige Stapel zählt; ein ersetzter ging nie zur Post (E-51)
        $brief = DB::selectOne("select n.id, (select s.zur_post_am::text from briefstapel_brief b join briefstapel s on s.id = b.briefstapel_id
                                     where b.nachricht_id = n.id and s.ersetzt_am is null) as zur_post from nachricht n
             where n.partner_id = ? and n.zweck = 'einladung_mv' and n.kanal = 'brief' and n.id > ? order by n.id limit 1", [$partnerId, $nachrichtId]);
        if ($brief !== null) {
            $brief->tag = $brief->zur_post ?? now()->toDateString();
        }

        return $brief;
    }
}
