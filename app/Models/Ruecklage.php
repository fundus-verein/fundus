<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Nur zum Lesen für Kassenbuch › Rücklagen: jede Rücklage mit ihrem letzten Stand (Bezeichnung, Zweck, Projekt,
 * Beschluss, Verwendung geplant bis) und dem gebundenen Betrag am Stichtag. Geschrieben wird über App\Ruecklagen\Ruecklagen.
 *
 * @property int $id
 * @property string $art
 * @property string $bezeichnung
 * @property string $zweck
 * @property int|null $projekt_id
 * @property string|null $projekt
 * @property int|null $beschluss_id
 * @property string|null $beschluss Nummer des Beschlusses an der Rücklage
 * @property string|null $verwendung_bis
 * @property string $ab erster Tag
 * @property string $stand gebunden am Stichtag
 * @property bool $ueberfaellig Zweckrücklage mit Stand über 0 nach „Verwendung geplant bis“
 */
final class Ruecklage extends Model
{
    protected $table = 'ruecklage';

    public $timestamps = false;

    /** @return Builder<self> */
    public static function uebersicht(string $stichtag): Builder
    {
        $letzter = DB::table('ruecklage_zustand')
            ->select('bezeichnung', 'zweck', 'projekt_id', 'beschluss_id', 'verwendung_bis')
            ->whereColumn('ruecklage_id', 'ruecklage.id')->orderByDesc(DB::raw('lower(gueltig)'))->limit(1);
        $innen = DB::table('ruecklage')
            ->select('ruecklage.id', 'ruecklage.art', 'l.bezeichnung', 'l.zweck', 'l.projekt_id', 'l.beschluss_id')
            ->selectRaw('l.verwendung_bis::text as verwendung_bis, bs.nummer as beschluss')
            ->selectRaw('(select pz.bezeichnung from projekt_zustand pz where pz.projekt_id = l.projekt_id
                            order by lower(pz.gueltig) desc limit 1) as projekt')
            ->selectRaw('(select min(lower(gueltig)) from ruecklage_zustand where ruecklage_id = ruecklage.id)::text as ab')
            ->selectRaw('ruecklage_stand(ruecklage.id, ?::date)::text as stand', [$stichtag])
            ->selectRaw("(ruecklage.art = 'zweck' and l.verwendung_bis < ?::date and ruecklage_stand(ruecklage.id, ?::date) > 0) as ueberfaellig", [$stichtag, $stichtag])
            ->joinLateral($letzter, 'l')
            ->leftJoin('beschluss as bs', 'bs.id', '=', 'l.beschluss_id');

        return self::query()->fromSub($innen, 'ruecklage');
    }

    protected function casts(): array
    {
        return ['projekt_id' => 'integer', 'beschluss_id' => 'integer', 'ueberfaellig' => 'boolean'];
    }
}
