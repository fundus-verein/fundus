<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Support\Gueltigkeit\Zeitreihe;
use Illuminate\Support\Facades\DB;

/** Lesen: Mitgliedschaften eines Partners mit Verlauf von Status und Mitgliedsart. */
final class Mitgliederauskunft
{
    public function __construct(private readonly Mitgliedsnummer $nummer) {}

    /**
     * Alle Mitgliedschaften eines Partners, älteste zuerst.
     *
     * @return list<array{id: int, mitgliedsnummer: int, nummer: string, status: list<\stdClass>, arten: list<\stdClass>}>
     *                                                                                                                     arten: Zeilen der Zuordnung plus `bezeichnung` der Mitgliedsart zu Beginn der Zeile
     */
    public function mitgliedschaften(int $partnerId): array
    {
        $liste = [];
        foreach (DB::select('select id, mitgliedsnummer from mitgliedschaft where partner_id = ? order by id', [$partnerId]) as $m) {
            $liste[] = [
                'id' => (int) $m->id,
                'mitgliedsnummer' => (int) $m->mitgliedsnummer,
                'nummer' => $this->nummer->anzeigen((int) $m->mitgliedsnummer),
                'status' => $this->statusverlauf((int) $m->id),
                'arten' => $this->artverlauf((int) $m->id),
            ];
        }

        return $liste;
    }

    /** @return list<\stdClass> */
    public function statusverlauf(int $mitgliedschaftId): array
    {
        return new Zeitreihe('mitgliedschaft_status', ['mitgliedschaft_id' => $mitgliedschaftId])->verlauf();
    }

    /** @return list<\stdClass> */
    public function artverlauf(int $mitgliedschaftId): array
    {
        return array_values(DB::select(
            'select z.id, z.mitgliedsart_id, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis, a.bezeichnung
               from mitgliedschaft_mitgliedsart z
               left join mitgliedsart_zustand a on a.mitgliedsart_id = z.mitgliedsart_id and a.gueltig @> lower(z.gueltig)
              where z.mitgliedschaft_id = ?
              order by lower(z.gueltig)',
            [$mitgliedschaftId],
        ));
    }

    /** Eintritt: erster Tag „aktiv“ (wie App\Models\Mitgliedschaft), oder null, wenn nie aktiv. */
    public function eintritt(int $mitgliedschaftId): ?string
    {
        $tag = DB::scalar(
            'select mitgliedschaft_eintritt(?)::text',
            [$mitgliedschaftId],
        );

        return $tag === null ? null : (string) $tag;
    }

    /** Status am Stichtag oder null (noch nicht begonnen). */
    public function statusAm(int $mitgliedschaftId, string $stichtag): ?Status
    {
        $zeile = new Zeitreihe('mitgliedschaft_status', ['mitgliedschaft_id' => $mitgliedschaftId])->am($stichtag);

        return $zeile === null ? null : Status::from($zeile->status);
    }

    /**
     * Status am Stichtag, wie er angezeigt wird: mit „gekündigt“, wenn danach schon ein Austritt wegen
     * Kündigung erfasst ist (Statusanzeige, Fachkonzept 6.2). Null = noch nicht begonnen.
     */
    public function statusanzeigeAm(int $mitgliedschaftId, string $stichtag): ?Statusanzeige
    {
        $wert = DB::scalar(
            'select '.Statusanzeige::SQL.' from mitgliedschaft_status s where s.mitgliedschaft_id = ? and s.gueltig @> ?::date',
            [$stichtag, $mitgliedschaftId, $stichtag],
        );

        return $wert === null ? null : Statusanzeige::from((string) $wert);
    }
}
