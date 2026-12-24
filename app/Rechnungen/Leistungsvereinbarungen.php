<?php

declare(strict_types=1);

namespace App\Rechnungen;

use App\Spenden\Spenden;
use App\Support\Gueltigkeit\AnkerMitZustand;
use Illuminate\Support\Facades\DB;

/** Wiederkehrende Leistung mit Jahresbetrag, z. B. ein Sponsoringvertrag (Fachkonzept 7.9). */
final class Leistungsvereinbarungen extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'leistungsvereinbarung';
    }

    protected function zustandsspalten(): array
    {
        return ['betrag', 'beschreibung', 'leitweg_id'];
    }

    protected function bezeichnung(): string
    {
        return 'Leistungsvereinbarung';
    }

    public function vereinbaren(int $partnerId, int $leistungsartId, string $ab, string $betrag, string $beschreibung, ?string $leitwegId = null): int
    {
        return $this->neu(['partner_id' => $partnerId, 'leistungsart_id' => $leistungsartId], $ab,
            ['betrag' => $betrag, 'beschreibung' => trim($beschreibung), 'leitweg_id' => blank($leitwegId) ? null : trim((string) $leitwegId)]);
    }

    /** @return list<\stdClass> */
    public function liste(string $tag): array
    {
        return array_values(DB::select(
            'select v.id, v.partner_id, v.leistungsart_id, z.betrag::text as betrag, z.beschreibung, z.leitweg_id, lower(z.gueltig)::text as ab, '.Spenden::NAME.' as name,
                    (select a.bezeichnung from leistungsart_zustand a where a.leistungsart_id = v.leistungsart_id and a.gueltig @> ?::date) as leistungsart
               from leistungsvereinbarung v join leistungsvereinbarung_zustand z on z.leistungsvereinbarung_id = v.id and z.gueltig @> ?::date order by v.id', [$tag, $tag]));
    }
}
