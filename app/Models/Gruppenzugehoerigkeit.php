<?php

declare(strict_types=1);

namespace App\Models;

use App\Datenschutz\Verarbeitungssperren;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Nur zum Lesen: wer am Stichtag zu einer Gruppe gehört, mit Name und Ort.
 * Geschrieben wird über App\Gruppen\Gruppen.
 *
 * @property int $id
 * @property int $gruppe_id
 * @property int $partner_id
 * @property string|null $name
 * @property string|null $sortiername
 * @property string|null $ort
 * @property string|null $rolle
 * @property string|null $ab null bei regelbasierten Gruppen
 * @property string|null $bis
 */
final class Gruppenzugehoerigkeit extends Model
{
    protected $table = 'gruppe_partner';

    public $timestamps = false;

    /** @return Builder<self> */
    public static function zurGruppe(int $gruppeId, string $stichtag): Builder
    {
        $innen = DB::table('gruppe_partner as z')
            ->select('z.id', 'z.gruppe_id', 'z.partner_id', 'z.rolle')
            ->selectRaw('lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis, p.anzeigename as name, p.sortiername, p.ort')
            ->leftJoinSub(Partner::zumStichtag($stichtag), 'p', 'p.id', '=', 'z.partner_id')
            ->where('z.gruppe_id', $gruppeId)
            ->whereRaw('z.gueltig @> ?::date', [$stichtag]);
        Verarbeitungssperren::ausblenden($innen, 'z.partner_id');

        return self::query()->fromSub($innen, 'gruppe_partner');
    }

    /**
     * Mitglieder einer regelbasierten Gruppe am Stichtag (berechnet, ohne Rolle und von–bis). Gleiche
     * Spalten wie zurGruppe, damit die Seite beide Arten gleich zeigt.
     *
     * @param  list<int>  $partnerIds  aus Gruppen::mitgliederAm
     * @return Builder<self>
     */
    public static function berechnet(int $gruppeId, array $partnerIds, string $stichtag): Builder
    {
        $innen = DB::query()->fromSub(Partner::zumStichtag($stichtag), 'p')
            ->selectRaw('p.id, ?::bigint as gruppe_id, p.id as partner_id, null::text as rolle, null::text as ab, null::text as bis,
                         p.anzeigename as name, p.sortiername, p.ort', [$gruppeId])
            ->whereIn('p.id', $partnerIds);
        Verarbeitungssperren::ausblenden($innen, 'p.id');

        return self::query()->fromSub($innen, 'gruppe_partner');
    }

    protected function casts(): array
    {
        return ['gruppe_id' => 'integer', 'partner_id' => 'integer'];
    }
}
