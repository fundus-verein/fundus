<?php

declare(strict_types=1);

namespace App\Listen;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/** Persönliche Exportvorlagen: gemerkte Spaltenauswahl je Liste (Fachkonzept 5.4.10, 18.3). */
final class Exportvorlagen
{
    /** @return array<int, string> */
    public function auswahl(int $userId, string $liste): array
    {
        return DB::table('exportvorlage')->where(['user_id' => $userId, 'liste' => class_basename($liste)])->orderBy('bezeichnung')->pluck('bezeichnung', 'id')->all();
    }

    /** @return list<string>|null */
    public function spalten(int $userId, int $id): ?array
    {
        $json = DB::table('exportvorlage')->where(['user_id' => $userId, 'id' => $id])->value('spalten');

        return $json === null ? null : array_values(array_filter((array) json_decode((string) $json, true), is_string(...)));
    }

    /** @param  list<string>  $spalten */
    public function speichern(int $userId, string $liste, string $bezeichnung, array $spalten): void
    {
        DB::transaction(function () use ($userId, $liste, $bezeichnung, $spalten): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Exportvorlage speichern');
            DB::table('exportvorlage')->updateOrInsert(['user_id' => $userId, 'liste' => class_basename($liste), 'bezeichnung' => trim($bezeichnung)],
                ['spalten' => json_encode($spalten, JSON_THROW_ON_ERROR)]);
        });
    }
}
