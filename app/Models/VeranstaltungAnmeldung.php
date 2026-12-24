<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Nur zum Lesen: Anmeldungen einer Veranstaltung mit dem Status des letzten Ereignisses.
 * Geschrieben wird über App\Veranstaltungen\Anmeldungen.
 *
 * @property int $id
 * @property int $veranstaltung_id
 * @property int $partner_id
 * @property string|null $name
 * @property string|null $ort
 * @property string $status
 * @property int $personen
 * @property string $zeitpunkt des letzten Ereignisses
 * @property string $angemeldet_am erstes Ereignis
 * @property string|null $bemerkung
 */
final class VeranstaltungAnmeldung extends Model
{
    protected $table = 'veranstaltung_anmeldung';

    public $timestamps = false;

    /** @return Builder<self> */
    public static function zurVeranstaltung(int $veranstaltungId): Builder
    {
        $letztes = DB::table('veranstaltung_anmeldung_ereignis')
            ->select('status', 'personen', 'zeitpunkt', 'bemerkung')
            ->whereColumn('anmeldung_id', 'a.id')->orderByDesc('id')->limit(1);
        $innen = DB::table('veranstaltung_anmeldung as a')
            ->select('a.id', 'a.veranstaltung_id', 'a.partner_id', 'e.status', 'e.personen', 'e.bemerkung')
            ->selectRaw('p.anzeigename as name, p.ort, e.zeitpunkt::text as zeitpunkt')
            ->selectRaw('(select min(zeitpunkt) from veranstaltung_anmeldung_ereignis where anmeldung_id = a.id)::text as angemeldet_am')
            ->joinLateral($letztes, 'e')
            ->leftJoinSub(Partner::zumStichtag(now()->toDateString()), 'p', 'p.id', '=', 'a.partner_id')
            ->where('a.veranstaltung_id', $veranstaltungId);

        return self::query()->fromSub($innen, 'veranstaltung_anmeldung');
    }

    protected function casts(): array
    {
        return ['partner_id' => 'integer', 'personen' => 'integer', 'veranstaltung_id' => 'integer'];
    }
}
