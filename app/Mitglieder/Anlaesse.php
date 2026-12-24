<?php

declare(strict_types=1);

namespace App\Mitglieder;

use Illuminate\Support\Facades\DB;

/** Jubiläen und Geburtstage als Liste für den Vorstand (Fachkonzept 6.4). Früher Teil der Wiedervorlagen. */
final class Anlaesse
{
    /**
     * Jubiläen eines Jahres aus dem ersten Eintritt der laufenden Mitgliedschaft, Geburtstage nur mit Einwilligung „geburtstag“.
     *
     * @param  list<int>  $jahre  Jubiläumsjahre
     * @return list<array{partner_id: int, name: string, tag: string, anlass: string}>
     */
    public function anlaesse(int $jahr, array $jahre): array
    {
        $heute = now()->toDateString();
        $liste = [];
        // Jubiläen auch für Familien und Organisationen (E-39): der Name aus partner_name_am, nicht nur personenname
        foreach (DB::select('select m.partner_id, (select pn.anzeigename from partner_name_am(m.partner_id, ?::date) pn) as name, mitgliedschaft_eintritt(m.mitgliedschaft_id)::text as eintritt
              from mitgliedschaft_am(?::date) m
             where m.mitglied', [$heute, $heute]) as $m) {
            $dauer = $jahr - (int) substr((string) $m->eintritt, 0, 4);
            if (in_array($dauer, $jahre, true)) {
                $liste[] = ['partner_id' => (int) $m->partner_id, 'name' => (string) $m->name, 'tag' => substr((string) $m->eintritt, 5), 'anlass' => $dauer.' Jahre Mitglied'];
            }
        }
        foreach (DB::select("select distinct m.partner_id, concat_ws(' ', n.vorname, n.nachname) as name, d.geburtsdatum::text as geburtsdatum
              from mitgliedschaft_am(?::date) m
              join personenname n on n.partner_id = m.partner_id and n.gueltig @> ?::date
              join personendaten d on d.partner_id = m.partner_id and d.gueltig @> ?::date and d.geburtsdatum is not null and d.sterbedatum is null
              join einwilligung e on e.partner_id = m.partner_id and e.einwilligungszweck = 'geburtstag' and e.erteilt and e.gueltig @> ?::date
             where m.mitglied", [$heute, $heute, $heute, $heute]) as $p) {
            $liste[] = ['partner_id' => (int) $p->partner_id, 'name' => (string) $p->name, 'tag' => substr((string) $p->geburtsdatum, 5), 'anlass' => ($jahr - (int) substr((string) $p->geburtsdatum, 0, 4)).'. Geburtstag'];
        }
        usort($liste, fn (array $a, array $b): int => [$a['tag'], $a['name']] <=> [$b['tag'], $b['name']]);

        return $liste;
    }
}
