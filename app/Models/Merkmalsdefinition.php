<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Lesen für Mitglieder › Merkmale. Geschrieben wird über App\Merkmale\Merkmale.
 *
 * @property int $id
 * @property string $datentyp
 * @property string $gilt_fuer
 * @property string $bezeichnung
 * @property string|null $auswahlwerte postgres-Array-Literal
 * @property string $recht_sehen
 * @property string $sichtbar_fuer Bezeichnung des Rechts
 * @property bool $im_portal
 * @property string $aufbewahrungsklasse
 * @property string $aufbewahrung Bezeichnung der Aufbewahrungsklasse
 * @property string|null $erlaeuterung
 * @property string $seit
 * @property int $werte Partner mit Wert am Stichtag
 */
final class Merkmalsdefinition extends Model
{
    protected $table = 'merkmalsdefinition';

    public $timestamps = false;

    /** @return Builder<self> */
    public static function zumStichtag(string $stichtag): Builder
    {
        $innen = self::query()
            ->select('merkmalsdefinition.id', 'merkmalsdefinition.datentyp', 'merkmalsdefinition.gilt_fuer', 'z.bezeichnung',
                'z.recht_sehen', 'z.im_portal', 'z.aufbewahrungsklasse', 'z.erlaeuterung', 'r.bezeichnung as sichtbar_fuer', 'k.bezeichnung as aufbewahrung')
            ->selectRaw('z.auswahlwerte::text as auswahlwerte, lower(z.gueltig)::text as seit')
            ->selectRaw('(select count(*) from merkmalswert w join merkmalswert_zustand v on v.merkmalswert_id = w.id
                           where w.merkmalsdefinition_id = merkmalsdefinition.id and v.gueltig @> ?::date)::integer as werte', [$stichtag])
            ->join('merkmalsdefinition_zustand as z', function ($join) use ($stichtag): void {
                $join->on('z.merkmalsdefinition_id', '=', 'merkmalsdefinition.id')->whereRaw('z.gueltig @> ?::date', [$stichtag]);
            })
            ->join('recht as r', 'r.schluessel', '=', 'z.recht_sehen')
            ->join('aufbewahrungsklasse as k', 'k.schluessel', '=', 'z.aufbewahrungsklasse');

        return self::query()->fromSub($innen, 'merkmalsdefinition');
    }

    protected function casts(): array
    {
        return ['im_portal' => 'boolean', 'werte' => 'integer'];
    }
}
