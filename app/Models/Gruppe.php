<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Lesen für Mitglieder › Gruppen. Geschrieben wird über App\Gruppen\Gruppen.
 *
 * @property int $id
 * @property string $bezeichnung
 * @property string|null $zweck
 * @property int|null $verantwortlich_id
 * @property string|null $verantwortlich
 * @property string $art manuell oder regelbasiert
 * @property int|null $filter_id gespeicherter Filter (regelbasiert)
 * @property string|null $filter Bezeichnung des Filters am Stichtag
 * @property string $seit
 * @property int $mitglieder am Stichtag (nur manuelle; regelbasierte zählt Gruppen::mitgliederAm)
 */
final class Gruppe extends Model
{
    protected $table = 'gruppe';

    public $timestamps = false;

    /** @return Builder<self> */
    public static function zumStichtag(string $stichtag): Builder
    {
        $innen = self::query()
            ->select('gruppe.id', 'z.bezeichnung', 'z.zweck', 'z.verantwortlich_id', 'z.art', 'z.filter_id')
            ->selectRaw('lower(z.gueltig)::text as seit, p.anzeigename as verantwortlich')
            ->selectRaw('(select count(*) from gruppe_partner m where m.gruppe_id = gruppe.id and m.gueltig @> ?::date)::integer as mitglieder', [$stichtag])
            ->join('gruppe_zustand as z', function ($join) use ($stichtag): void {
                $join->on('z.gruppe_id', '=', 'gruppe.id')->whereRaw('z.gueltig @> ?::date', [$stichtag]);
            })
            ->selectRaw('(select f.bezeichnung from gespeicherter_filter_zustand f
                            where f.gespeicherter_filter_id = z.filter_id and f.gueltig @> ?::date) as filter', [$stichtag])
            ->leftJoinSub(Partner::zumStichtag($stichtag), 'p', 'p.id', '=', 'z.verantwortlich_id');

        return self::query()->fromSub($innen, 'gruppe');
    }

    protected function casts(): array
    {
        return ['verantwortlich_id' => 'integer', 'filter_id' => 'integer', 'mitglieder' => 'integer'];
    }
}
