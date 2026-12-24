<?php

declare(strict_types=1);

namespace App\Postfach;

use Illuminate\Support\Facades\DB;

/**
 * Die Absenderadresse einer Mail mit den E-Mail-Adressen der Partner vergleichen (Fachkonzept 11.6:
 * „Ein Treffer ist ein Vorschlag“). Gilt am Tag des Eingangs genau einem Partner, schlägt Fundus ihn
 * vor. Teilen sich mehrere Partner die Adresse (Familie mit gemeinsamer Adresse), schlägt Fundus
 * keinen vor: Ein Mensch entscheidet, wer geschrieben hat, statt dass Fundus rät.
 *
 * Das ist ein Vorschlag und keine Feststellung: Absender lassen sich fälschen. Darum bleibt die
 * Zuordnung „ungeprüft“, bis jemand sie angesehen hat ({@see Eingangsmails::partnerBestaetigen}).
 */
final class Absenderzuordnung
{
    public function partnerFuer(?string $adresse, string $tag): ?int
    {
        if ($adresse === null || $adresse === '') {
            return null;
        }

        $partner = collect(DB::select('select distinct partner_id from partner_zur_email(?, ?::date)', [$adresse, $tag]))->pluck('partner_id');

        return $partner->count() === 1 ? (int) $partner->first() : null;
    }
}
