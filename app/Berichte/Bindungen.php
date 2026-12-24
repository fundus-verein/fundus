<?php

declare(strict_types=1);

namespace App\Berichte;

use App\Ruecklagen\Ruecklagen;
use Illuminate\Support\Facades\DB;

/**
 * Welcher Teil des Geldvermögens gebunden und welcher frei verfügbar ist (Fachkonzept 10.9, 16; 10.12.2026). Gebunden sind
 *
 *   - Rücklagen (§ 62 AO) mit ihrem Stand am Stichtag, wenn das Rücklagenmodul eingeschaltet ist, und
 *   - zweckgebundene Geldspenden, die noch nicht verwendet sind: je Projekt die nicht stornierten Geldspenden bis zum
 *     Stichtag minus die Ausgaben des Projekts bis zum Stichtag, minus was eine Rücklage desselben Projekts schon
 *     bindet (sonst zählte dasselbe Geld doppelt), nie unter 0. Ein Projekt, das mehr ausgegeben hat, als an Spenden
 *     kam, bindet nichts; der Rest kam aus freien Mitteln.
 *
 * Frei verfügbar ist das Geldvermögen abzüglich beider. Sach- und Aufwandsspenden sind kein Geld und zählen nicht.
 */
final readonly class Bindungen
{
    public function __construct(private Ruecklagen $ruecklagen) {}

    public function mitRuecklagen(string $stichtag): bool
    {
        return $this->ruecklagen->eingeschaltet($stichtag);
    }

    /** Stand aller Rücklagen am Stichtag; 0, wenn das Rücklagenmodul aus ist */
    public function ruecklagen(string $stichtag): float
    {
        return $this->mitRuecklagen($stichtag) ? $this->ruecklagen->gebunden($stichtag) : 0.0;
    }

    /** Summe der noch nicht verwendeten zweckgebundenen Geldspenden am Stichtag */
    public function spenden(string $stichtag): float
    {
        return round(array_sum($this->spendenJeProjekt($stichtag)), 2);
    }

    /**
     * Noch nicht verwendete zweckgebundene Geldspenden je Projekt (nur Projekte mit Betrag > 0).
     *
     * @return array<int, float> Projekt-ID => Betrag
     */
    public function spendenJeProjekt(string $stichtag): array
    {
        $mitRuecklagen = $this->mitRuecklagen($stichtag);
        $zeilen = DB::select(
            "with spenden as (
                 select projekt_id, sum(betrag) as betrag from spende
                  where art = 'geld' and projekt_id is not null and storniert_am is null and datum <= ?::date
                  group by projekt_id),
             ausgaben as (
                 select z.projekt_id, -sum(z.betrag) as betrag
                   from buchung_zeile z join buchung b on b.id = z.buchung_id
                  where z.projekt_id in (select projekt_id from spenden) and z.sphaere = any(?::text[])
                    and b.buchungsdatum <= ?::date and not ".Steuerauswertung::EINNAHME_SQL.'
                  group by z.projekt_id),
             ruecklagen as (
                 select rz.projekt_id, sum(rb.betrag) as betrag
                   from ruecklage_bewegung rb
                   join ruecklage_zustand rz on rz.ruecklage_id = rb.ruecklage_id and rz.gueltig @> ?::date
                  where ? and rz.projekt_id is not null and rb.stichtag <= ?::date
                  group by rz.projekt_id)
             select s.projekt_id, greatest(0, s.betrag - coalesce(a.betrag, 0) - greatest(0, coalesce(r.betrag, 0)))::text as offen
               from spenden s
               left join ausgaben a on a.projekt_id = s.projekt_id
               left join ruecklagen r on r.projekt_id = s.projekt_id',
            [$stichtag, '{'.implode(',', Steuerauswertung::SPHAEREN).'}', $stichtag, $stichtag, $mitRuecklagen, $stichtag],
        );

        $ergebnis = [];
        foreach ($zeilen as $z) {
            if ((float) $z->offen > 0) {
                $ergebnis[(int) $z->projekt_id] = round((float) $z->offen, 2);
            }
        }

        return $ergebnis;
    }

    /**
     * Gebunden und frei an einem Stichtag.
     *
     * @return array{ruecklagen: float, spenden: float, frei: float}
     */
    public function stand(string $stichtag, float $geld): array
    {
        $ruecklagen = $this->ruecklagen($stichtag);
        $spenden = $this->spenden($stichtag);

        return ['ruecklagen' => $ruecklagen, 'spenden' => $spenden, 'frei' => round($geld - $ruecklagen - $spenden, 2)];
    }
}
