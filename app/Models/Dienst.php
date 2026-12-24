<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Nur zum Lesen: Helferdienste einer Veranstaltung (ohne gestrichene) mit Besetzung und den Namen
 * der Helfer, wie sie am Stichtag heißen. Geschrieben wird über App\Veranstaltungen\Dienste.
 *
 * @property int $id
 * @property int $veranstaltung_id
 * @property string $bezeichnung
 * @property string $beginn
 * @property string $ende
 * @property int $benoetigt
 * @property int $besetzt
 * @property string|null $helfer Namen, durch Komma getrennt
 * @property string|null $erinnert wer wann erinnert wurde, durch Komma getrennt
 */
final class Dienst extends Model
{
    protected $table = 'dienst';

    public $timestamps = false;

    /** @return Builder<self> */
    public static function zurVeranstaltung(int $veranstaltungId, string $stichtag): Builder
    {
        $letzte = DB::table('dienst_zusage')->selectRaw('distinct on (partner_id) partner_id, status')
            ->whereColumn('dienst_id', 'd.id')->orderBy('partner_id')->orderByDesc('id');
        $helfer = DB::query()->fromSub($letzte, 'l')
            ->leftJoinSub(Partner::zumStichtag($stichtag), 'p', 'p.id', '=', 'l.partner_id')
            ->where('l.status', '<>', 'abgesagt')
            ->selectRaw("string_agg(coalesce(p.anzeigename, 'Partner ' || l.partner_id)
                         || case when l.status = 'erschienen' then ' ✓' else '' end, ', ' order by p.sortiername)");
        // Wann wer an diesen Dienst erinnert wurde (Helfererinnerung); bisher nur gespeichert (Abgleich „Daten ohne Anzeige“)
        $erinnert = DB::table('dienst_erinnerung as e')
            ->leftJoinSub(Partner::zumStichtag($stichtag), 'p', 'p.id', '=', 'e.partner_id')
            ->whereColumn('e.dienst_id', 'd.id')
            ->selectRaw("string_agg(coalesce(p.anzeigename, 'Partner ' || e.partner_id) || ' am ' || to_char(e.gesendet_am, 'DD.MM.YYYY HH24:MI'), ', ' order by e.gesendet_am)");
        $innen = DB::table('dienst as d')
            ->select('d.id', 'd.veranstaltung_id', 'd.bezeichnung', 'd.benoetigt')
            ->selectRaw('d.beginn::text as beginn, d.ende::text as ende, '.Veranstaltung::BESETZT.'::integer as besetzt')
            ->selectSub($helfer, 'helfer')
            ->selectSub($erinnert, 'erinnert')
            ->where('d.veranstaltung_id', $veranstaltungId)
            ->where('d.gestrichen', false);

        return self::query()->fromSub($innen, 'dienst');
    }

    /**
     * Helfer eines Dienstes mit ihrem aktuellen Status (ohne Absagen), für Auswahlfelder.
     *
     * @return array<int, string> Partner-ID => Name
     */
    public static function helfer(int $dienstId): array
    {
        return Partner::zumStichtag(now()->toDateString())
            ->joinSub(
                fn ($q) => $q->from('dienst_zusage')->selectRaw('distinct on (partner_id) partner_id, status')
                    ->where('dienst_id', $dienstId)->orderBy('partner_id')->orderByDesc('id'),
                'l', 'l.partner_id', '=', 'partner.id',
            )
            ->where('l.status', '<>', 'abgesagt')
            ->pluck('anzeigename', 'partner.id')
            ->mapWithKeys(fn (mixed $name, mixed $id): array => [(int) $id => (string) ($name ?? 'Partner '.$id)])
            ->all();
    }

    protected function casts(): array
    {
        return ['benoetigt' => 'integer', 'besetzt' => 'integer', 'veranstaltung_id' => 'integer'];
    }
}
