<?php

declare(strict_types=1);

namespace App\Partner;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Notizen zur Person (Fachkonzept 5.4.10, 6.4): freier Text am Partner mit Datum und Sichtbarkeitsstufe.
 *
 * Notizen sind Ereignisdaten und werden nie geändert (die Anwendung hat kein UPDATE-Recht, Migration notiz).
 * Ein Irrtum wird mit einer weiteren Notiz richtiggestellt. Entfernt werden Notizen nur mit der
 * Anonymisierung der Person (App\Datenschutz\Anonymisierung, 17.4).
 */
final class Notizen
{
    /**
     * Notiz anlegen.
     *
     * @param  string  $datum  Tag, auf den sich die Notiz bezieht (Vorgabe in der Oberfläche: heute)
     * @return int die ID der Notiz
     */
    public function anlegen(int $partnerId, string $datum, string $text, Quelle $quelle = Quelle::Verwaltung, ?string $kommentar = null): int
    {
        $text = trim($text);
        if ($text === '') {
            throw new \DomainException('Bitte einen Text eingeben.');
        }

        return DB::transaction(function () use ($partnerId, $datum, $text, $quelle, $kommentar): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, $quelle, 'Notiz anlegen', kommentar: $kommentar);

            return (int) DB::table('notiz')->insertGetId(['partner_id' => $partnerId, 'datum' => $datum, 'text' => $text, 'sichtbarkeit' => 'intern']);
        });
    }

    /**
     * Alle Notizen des Partners, neueste zuerst.
     *
     * @return list<\stdClass> id, datum, text, sichtbarkeit
     */
    public function fuerPartner(int $partnerId): array
    {
        return array_values(DB::select(
            'select id, datum::text as datum, text, sichtbarkeit from notiz where partner_id = ? order by datum desc, id desc',
            [$partnerId],
        ));
    }
}
