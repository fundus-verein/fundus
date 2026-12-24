<?php

declare(strict_types=1);

namespace App\Datenschutz;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Beendete Werte freier Merkmale nach der Aufbewahrungsklasse ihrer Definition löschen (Fachkonzept
 * 5.4.1, 17.4: „Kind in Klasse 3b“ darf nicht ewig liegen bleiben). Ein Wert, der am Stichtag noch gilt
 * oder später gilt, bleibt; ein beendeter Zustand ist fällig, wenn die Frist ab dem Ende des Jahres, in
 * dem er endete, abgelaufen ist (bei Klassen mit Beginn „Eingang“ oder „Ereignis“ ab seinem Ende).
 * Dauerhaft aufzubewahrende Klassen werden nie fällig. Die Protokolleinträge der gelöschten Zustände
 * werden je Person geschwärzt (E-35).
 */
final class Merkmalsloeschung
{
    /**
     * @return list<\stdClass> zustand_id, partner_id, merkmal, wert, bis, faellig_ab
     */
    public function faellig(string $heute): array
    {
        return array_values(DB::select(
            "select * from (
                select z.id as zustand_id, coalesce(w.partner_id, m.partner_id) as partner_id,
                       dz.bezeichnung as merkmal, z.wert, upper(z.gueltig)::text as bis,
                       case when k.frist_monate is null then null
                            when k.beginn = 'Ende des Kalenderjahres'
                            then (make_date(extract(year from upper(z.gueltig) - 1)::int + 1, 1, 1) + make_interval(months => k.frist_monate))::date
                            else (upper(z.gueltig) + make_interval(months => k.frist_monate))::date end::text as faellig_ab
                  from merkmalswert_zustand z
                  join merkmalswert w on w.id = z.merkmalswert_id
                  left join mitgliedschaft m on m.id = w.mitgliedschaft_id
                  -- Klasse und Bezeichnung der Definition, wie sie am letzten Tag des Werts galten
                  join merkmalsdefinition_zustand dz on dz.merkmalsdefinition_id = w.merkmalsdefinition_id
                                                    and dz.gueltig @> (upper(z.gueltig) - 1)
                  join aufbewahrungsklasse k on k.schluessel = dz.aufbewahrungsklasse
                 where not upper_inf(z.gueltig) and upper(z.gueltig) <= ?::date
             ) f
             where faellig_ab <= ?
             order by faellig_ab, zustand_id",
            [$heute, $heute],
        ));
    }

    /**
     * Alle fälligen Werte löschen, oder nur die genannten, soweit sie noch fällig sind (Massenlöschung mit Freigabe,
     * App\Datenschutz\Massenloeschungen). Läuft auch in der Transaktion des Aufrufers.
     *
     * @param  list<int>|null  $nur  merkmalswert_zustand.id
     * @return int Zahl der gelöschten Werte
     */
    public function loeschen(string $heute, ?array $nur = null): int
    {
        $faellig = array_values(array_filter($this->faellig($heute), fn (\stdClass $f): bool => $nur === null || in_array((int) $f->zustand_id, $nur, true)));
        if ($faellig === []) {
            return 0;
        }

        DB::transaction(function () use ($faellig): void {
            Kontext::vorgang(Aenderungsart::Anonymisierung, Quelle::Verwaltung, 'Merkmalswerte löschen',
                kommentar: 'Aufbewahrungsfrist abgelaufen');
            $jePartner = [];
            foreach ($faellig as $f) {
                $jePartner[(int) $f->partner_id][] = (int) $f->zustand_id;
            }
            foreach ($jePartner as $partner => $ids) {
                DB::table('merkmalswert_zustand')->whereIn('id', $ids)->delete();
                $nrn = DB::table('aenderungsprotokoll')->where('tabelle', 'merkmalswert_zustand')
                    ->whereIn('datensatz', array_map('strval', $ids))->pluck('lfd_nr')->all();
                DB::scalar('select protokoll_schwaerzen_merkmale(?, ?, ?::bigint[])',
                    [$partner, 'Aufbewahrungsfrist freier Merkmale abgelaufen', '{'.implode(',', $nrn).'}']);
            }
        });

        return count($faellig);
    }
}
