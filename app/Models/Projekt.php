<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Nur zum Lesen für Kassenbuch › Projekte: jedes Projekt mit seinem letzten Stand, der Laufzeit
 * und den Summen aus den Buchungszeilen
 * (Stornozeilen in der Spalte der stornierten Zeile, wie Projekte::abrechnung). Geschrieben wird über App\Projekte\Projekte.
 *
 * @property int $id
 * @property int $projektnummer
 * @property string $bezeichnung letzter Stand
 * @property string $art
 * @property int|null $verantwortlich_id
 * @property string|null $verantwortlich
 * @property int|null $beschluss_id
 * @property string|null $beschluss Nummer des Beschlusses
 * @property string $ab Beginn der Laufzeit
 * @property string|null $bis erster Tag nach der Laufzeit, null = offen
 * @property string $einnahmen
 * @property string $ausgaben
 * @property string $ergebnis
 * @property string|null $ruecklage heute für das Projekt gebunden (Rücklagen, 10.9)
 */
final class Projekt extends Model
{
    protected $table = 'projekt';

    public $timestamps = false;

    /** @return Builder<self> */
    public static function uebersicht(): Builder
    {
        $letzter = DB::table('projekt_zustand')
            ->select('bezeichnung', 'art', 'verantwortlich_id', 'beschluss_id')
            ->whereColumn('projekt_id', 'projekt.id')->orderByDesc(DB::raw('lower(gueltig)'))->limit(1);
        $innen = DB::table('projekt')
            ->select('projekt.id', 'projekt.projektnummer', 'l.bezeichnung', 'l.art', 'l.verantwortlich_id', 'l.beschluss_id')
            ->selectRaw('p.anzeigename as verantwortlich, bs.nummer as beschluss')
            ->selectRaw('(select min(lower(gueltig)) from projekt_zustand where projekt_id = projekt.id)::text as ab')
            ->selectRaw('(select case when bool_or(upper_inf(gueltig)) then null else max(upper(gueltig)) end
                            from projekt_zustand where projekt_id = projekt.id)::text as bis')
            ->selectRaw('(select coalesce(sum(z.betrag) filter (where z.betrag * (case when b.storno_von is null then 1 else -1 end) > 0), 0)
                            from buchung_zeile z join buchung b on b.id = z.buchung_id where z.projekt_id = projekt.id)::text as einnahmen')
            ->selectRaw('(select coalesce(sum(z.betrag) filter (where z.betrag * (case when b.storno_von is null then 1 else -1 end) < 0), 0)
                            from buchung_zeile z join buchung b on b.id = z.buchung_id where z.projekt_id = projekt.id)::text as ausgaben')
            ->selectRaw('(select coalesce(sum(betrag), 0) from buchung_zeile where projekt_id = projekt.id)::text as ergebnis')
            // Rücklagen (10.9), deren aktueller Stand dem Projekt zugeordnet ist: was heute dafür gebunden ist
            ->selectRaw('(select sum(ruecklage_stand(r.ruecklage_id, ?::date)) from ruecklage_zustand r
                            where r.projekt_id = projekt.id and r.gueltig @> ?::date)::text as ruecklage', [now()->toDateString(), now()->toDateString()])
            ->joinLateral($letzter, 'l')
            ->leftJoinSub(Partner::zumStichtag(now()->toDateString()), 'p', 'p.id', '=', 'l.verantwortlich_id')
            ->leftJoin('beschluss as bs', 'bs.id', '=', 'l.beschluss_id');

        return self::query()->fromSub($innen, 'projekt');
    }

    protected function casts(): array
    {
        return ['projektnummer' => 'integer', 'verantwortlich_id' => 'integer', 'beschluss_id' => 'integer'];
    }
}
