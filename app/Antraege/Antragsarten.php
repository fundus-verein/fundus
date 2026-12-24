<?php

declare(strict_types=1);

namespace App\Antraege;

use App\Support\Gueltigkeit\AnkerMitZustand;
use Illuminate\Support\Facades\DB;

/**
 * Katalog der Antragsarten (Fachkonzept 13.2, 5.4.7): Projektförderung, Sachförderung,
 * Kleinförderung, Sonstiges Anliegen. Der Schlüssel im Anker ändert sich nie; Bezeichnung und
 * Reihenfolge gelten ab einem Datum. Förderstufen stehen in {@see Foerderstufen}; Pflichtanlagen je
 * Antragsart kommen mit der Förderrichtlinie (13.9).
 */
final class Antragsarten extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'antragsart';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'reihenfolge'];
    }

    protected function bezeichnung(): string
    {
        return 'Antragsart';
    }

    /** @return array<int, string> ID => Bezeichnung, am Stichtag gültig, in fester Reihenfolge */
    public function auswahl(string $stichtag): array
    {
        return DB::table('antragsart_zustand')->whereRaw('gueltig @> ?::date', [$stichtag])
            ->orderBy('reihenfolge')->orderBy('bezeichnung')
            ->pluck('bezeichnung', 'antragsart_id')->mapWithKeys(fn (string $b, int|string $id): array => [(int) $id => $b])->all();
    }

    public function id(string $schluessel): int
    {
        return (int) DB::table('antragsart')->where('schluessel', $schluessel)->value('id');
    }
}
