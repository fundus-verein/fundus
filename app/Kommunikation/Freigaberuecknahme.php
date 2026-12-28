<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;

/**
 * Freigabe eines Briefs zurücknehmen (Fachkonzept 11.3; 28.12.2026, E-57): Der Brief liegt danach wieder offen im
 * Ausgang und lässt sich bearbeiten. Das geht, bis er gedruckt ist. Liegt er schon in einem Briefstapel, wird der
 * Stapel ohne ihn neu gesetzt (Briefstapel::ohneBrief), der alte bleibt als Nachweis.
 *
 * Nicht bei E-Mails: Sie gehen Minuten nach der Freigabe hinaus. Nicht bei Aussendungen: Sie haben eine eigene
 * Freigabe für alle Empfänger. Nicht, wenn schon etwas auf der Freigabe aufbaut, nämlich eine Lastschriftdatei auf der
 * Vorabankündigung oder eine höhere Mahnstufe auf der Mahnung.
 */
final class Freigaberuecknahme
{
    public function __construct(
        private readonly Ausgang $ausgang,
        private readonly Briefstapel $briefstapel,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /**
     * Darf dieser Benutzer die Freigabe zurücknehmen, und geht es noch?
     *
     * @return array{hindernis: ?string, stapel: ?int, weitere: int} „stapel“: der Briefstapel, der dafür neu gesetzt
     *                                                               wird; „weitere“: wie viele andere Briefe er hat
     */
    public function moeglich(int $userId, int $nachrichtId): array
    {
        $n = $this->lesen($nachrichtId);

        return ['hindernis' => $this->hindernis($userId, $n), 'stapel' => $n?->stapel_id === null ? null : (int) $n->stapel_id,
            'weitere' => $n?->stapel_id === null ? 0 : (int) $n->briefe - 1];
    }

    /** @return int|null der neu gesetzte Briefstapel mit den übrigen Briefen, sonst null */
    public function zuruecknehmen(int $userId, int $nachrichtId, ?string $grund = null): ?int
    {
        $grund = $grund !== null && trim($grund) !== '' ? trim($grund) : null;

        return DB::transaction(function () use ($userId, $nachrichtId, $grund): ?int {
            // Dieselben Sperren wie beim Stapeln der Einzelbriefe und beim Entscheiden im Ausgang, in dieser Reihenfolge
            DB::select('select pg_advisory_xact_lock(hashtext(?), ?)', ['briefstapel', 0]);
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['nachricht_ausgang']);
            $n = $this->lesen($nachrichtId);
            $hindernis = $this->hindernis($userId, $n);
            if ($n === null || $hindernis !== null) {
                throw new \DomainException((string) $hindernis);
            }

            $neu = $n->stapel_id === null ? null : $this->briefstapel->ohneBrief((int) $n->stapel_id, $nachrichtId);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Freigabe eines Briefs zurücknehmen', kommentar: $grund, bezug: 'nachricht:'.$nachrichtId);
            DB::insert(
                'insert into nachricht_ruecknahme (nachricht_id, freigegeben_am, freigegeben_von, zurueckgenommen_von, grund)
                 select nachricht_id, entschieden_am, entschieden_von, ?, ? from nachricht_ausgang where nachricht_id = ?',
                [$userId, $grund, $nachrichtId],
            );
            DB::table('nachricht_ausgang')->where('nachricht_id', $nachrichtId)
                ->update(['entschieden_am' => null, 'entschieden_von' => null, 'entscheidung' => null]);

            return $neu;
        });
    }

    /**
     * Zurückgenommene Freigaben einer Nachricht, älteste zuerst.
     *
     * @return list<\stdClass> freigegeben_am, freigegeben_von_name, zurueckgenommen_am, name, grund
     */
    public function verlauf(int $nachrichtId): array
    {
        return array_values(DB::table('nachricht_ruecknahme as r')->join('users as u', 'u.id', '=', 'r.zurueckgenommen_von')
            ->join('users as f', 'f.id', '=', 'r.freigegeben_von')->where('r.nachricht_id', $nachrichtId)->orderBy('r.id')
            ->get(['r.freigegeben_am', 'f.name as freigegeben_von_name', 'r.zurueckgenommen_am', 'u.name', 'r.grund'])->all());
    }

    private function lesen(int $nachrichtId): ?\stdClass
    {
        return DB::selectOne(
            "select n.id, n.kanal, a.erstellt_von, a.entscheidung, s.id as stapel_id, s.gedruckt_am::text as gedruckt_am, s.zur_post_am::text as zur_post_am,
                    (select count(*) from briefstapel_brief x where x.briefstapel_id = s.id) as briefe,
                    exists (select 1 from nachricht_neufassung f where f.nachricht_id = n.id and f.freigegeben_am is null) as neu_gefasst,
                    -- Eine Lastschriftdatei beruht auf dieser Ankündigung: dieselbe Lastschrift oder, bei einer dauerhaften, eine spätere
                    exists (select 1 from vorabankuendigung v
                              join lastschriftlauf_position p on p.sepa_mandat_id = v.sepa_mandat_id
                              join lastschriftlauf l on l.id = p.lastschriftlauf_id
                             where v.nachricht_id = n.id and l.faelligkeit >= v.termin
                               and lastschriftlauf_status(l.id) in ('datei_erzeugt', 'eingereicht', 'gutgeschrieben', 'abgeschlossen')) as eingezogen,
                    exists (select 1 from mahnung m
                              join mahnung_forderung mf on mf.mahnung_id = m.id
                              join mahnung_forderung hf on hf.forderung_id = mf.forderung_id and hf.reihenfolge > mf.reihenfolge
                              join mahnung hm on hm.id = hf.mahnung_id
                             where m.nachricht_id = n.id and (hm.nachricht_id is null or not nachricht_verworfen(hm.nachricht_id))) as hoeher_gemahnt
               from nachricht n
               join nachricht_ausgang a on a.nachricht_id = n.id
               left join briefstapel_brief b on b.nachricht_id = n.id
                    and exists (select 1 from briefstapel g where g.id = b.briefstapel_id and g.ersetzt_am is null)
               left join briefstapel s on s.id = b.briefstapel_id
              where n.id = ?",
            [$nachrichtId],
        );
    }

    private function hindernis(int $userId, ?\stdClass $n): ?string
    {
        if ($n === null) {
            return 'Dieser Brief gehört zu einer Aussendung; sie hat ihre eigene Freigabe.';
        }

        return match (true) {
            $n->entscheidung !== 'freigegeben' => 'Diese Nachricht ist nicht freigegeben.',
            $n->kanal !== 'brief' => 'Eine freigegebene E-Mail geht gleich hinaus; ihre Freigabe lässt sich nicht zurücknehmen.',
            $n->zur_post_am !== null => 'Der Brief ist schon zur Post gegeben.',
            $n->gedruckt_am !== null => 'Der Brief ist schon gedruckt (am '.Anzeige::datum((string) $n->gedruckt_am).').',
            (bool) $n->neu_gefasst => 'Der Brief ist neu aus der Vorlage gefasst und wartet im Briefstapel auf die Freigabe.',
            (bool) $n->eingezogen => 'Der angekündigte Einzug steht schon in einer Lastschriftdatei.',
            (bool) $n->hoeher_gemahnt => 'Es gibt schon eine Mahnung der nächsten Stufe.',
            // Der Stapel ändert sich mit: Dafür gilt dasselbe Recht wie für „Neu setzen“
            $n->stapel_id !== null && ! $this->berechtigungen->darf($userId, Recht::NachrichtSchreiben, now()->toDateString()) => 'Der Brief liegt in einem Briefstapel. Den ändert nur, wer Nachrichten an einzelne Personen schreiben und Briefe drucken darf.',
            default => $this->ausgang->hindernis($userId, (int) $n->erstellt_von, 'verworfen'),
        };
    }
}
