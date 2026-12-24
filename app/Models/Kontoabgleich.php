<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Anzeigen (Reiter Kassenbuch › Kontoabgleich). Angelegt wird ausschließlich über
 * App\Kassenbuch\Kontoabgleiche; ändern lässt sich ein Abgleich nie (Fachkonzept 10.7).
 *
 * @property int $id
 * @property int $geldkonto_id
 * @property string $stichtag
 * @property string $saldo_ist
 * @property string $saldo_system
 * @property string $differenz
 * @property array<int, int>|null $zaehlung Stückelung in Cent => Anzahl (PHP macht aus den JSON-Schlüsseln Zahlen)
 * @property string|null $kommentar
 * @property string|null $geldkonto
 * @property string|null $durchgefuehrt
 * @property int|null $beleg_id
 * @property string|null $belegnummer
 */
final class Kontoabgleich extends Model
{
    protected $table = 'kontoabgleich';

    public $timestamps = false;

    /** @return Builder<self> mit Kontobezeichnung am Stichtag, Name der Person und Belegnummer */
    public static function liste(): Builder
    {
        return self::query()
            ->select('kontoabgleich.*')
            ->selectRaw(
                '(select z.bezeichnung from geldkonto_zustand z where z.geldkonto_id = kontoabgleich.geldkonto_id
                   order by z.gueltig @> kontoabgleich.stichtag desc, lower(z.gueltig) desc limit 1) as geldkonto',
            )
            ->selectRaw('(select u.name from users u where u.id = kontoabgleich.durchgefuehrt_von) as durchgefuehrt')
            ->selectRaw('(select b.belegnummer from beleg b where b.id = kontoabgleich.beleg_id) as belegnummer');
    }

    protected function casts(): array
    {
        return ['zaehlung' => 'array'];
    }
}
