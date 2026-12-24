<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Nur zum Anzeigen; geschrieben wird über App\Protokoll\Zugriffe. */
final class Zugriff extends Model
{
    protected $table = 'zugriffsprotokoll';

    public $timestamps = false;

    /** @return Builder<self> */
    public static function liste(): Builder
    {
        return self::query()->fromSub(DB::table('zugriffsprotokoll as z')->leftJoin('users as u', 'u.id', '=', 'z.user_id')->leftJoin('partner as p', 'p.id', '=', 'z.partner_id')
            ->select('z.id', 'z.zeitpunkt', 'z.art', 'z.gegenstand', 'z.anzahl', 'z.zweck', 'z.empfaenger', 'u.name as wer', 'p.partnernummer', 'p.id as partner_id'), 'zugriffsprotokoll');
    }

    protected function casts(): array
    {
        return ['zeitpunkt' => 'datetime'];
    }
}
