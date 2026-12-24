<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Kommunikation\AndererWeg;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Vermerk „Kündigungsbestätigung anders erledigt“ (23.11.2026, Fachkonzept 6.2, 11.3).
 *
 * Ob eine Kündigung bestätigt ist, leitet Fundus aus seinen Nachrichten ab (Arbeitsliste „Kündigung ohne
 * Bestätigung“, Mitgliederfilter::OHNE_KUENDIGUNGSBESTAETIGUNG). Ging die Bestätigung persönlich, per eigener
 * E-Mail oder schon im Altsystem hinaus, hält dieser Vermerk das fest. Er gilt für genau eine Kündigung
 * (ihr Eingangsdatum) und wird nie geändert (Ereignis, 6.4).
 */
final class Kuendigungsbestaetigungen
{
    /**
     * Vermerk für die erfasste Kündigung der Mitgliedschaft.
     *
     * @return bool false, wenn diese Kündigung schon einen Vermerk hat (nichts zu tun)
     */
    public function andersErledigt(int $mitgliedschaftId, AndererWeg $weg, string $am, ?string $kommentar = null): bool
    {
        return DB::transaction(function () use ($mitgliedschaftId, $weg, $am, $kommentar): bool {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Kündigungsbestätigung anders erledigt', kommentar: $kommentar);
            $eingang = self::eingang($mitgliedschaftId)
                ?? throw new MitgliedschaftNichtMoeglich('Für diese Mitgliedschaft ist keine Kündigung erfasst.');
            if (DB::table('kuendigungsbestaetigung_vermerk')->where('mitgliedschaft_id', $mitgliedschaftId)->where('eingang_am', $eingang)->exists()) {
                return false;
            }
            DB::table('kuendigungsbestaetigung_vermerk')->insert([
                'mitgliedschaft_id' => $mitgliedschaftId, 'eingang_am' => $eingang, 'weg' => $weg->value, 'am' => $am,
            ]);

            return true;
        });
    }

    /** Gekündigt (Austritt noch nicht erreicht) und noch ohne Vermerk? Für die Sammelaktion, die Markierte ohne Kündigung überspringt. */
    public function offen(int $mitgliedschaftId): bool
    {
        $gekuendigt = app(Mitgliederauskunft::class)->statusanzeigeAm($mitgliedschaftId, now()->toDateString())?->gekuendigt() === true;

        return $gekuendigt && $this->vermerk($mitgliedschaftId) === null;
    }

    /** Der Vermerk zur erfassten Kündigung, oder null. */
    public function vermerk(int $mitgliedschaftId): ?\stdClass
    {
        $eingang = self::eingang($mitgliedschaftId);

        return $eingang === null ? null
            : DB::table('kuendigungsbestaetigung_vermerk')->where('mitgliedschaft_id', $mitgliedschaftId)->where('eingang_am', $eingang)->first();
    }

    /** Eingang der zuletzt erfassten Kündigung (Status „beendet“, Grund Kündigung), oder null. */
    private static function eingang(int $mitgliedschaftId): ?string
    {
        $tag = DB::scalar("select eingang_am::text from mitgliedschaft_status where mitgliedschaft_id = ? and status = 'beendet'
            and beendigungsgrund = 'kuendigung' and eingang_am is not null order by lower(gueltig) desc limit 1", [$mitgliedschaftId]);

        return $tag === null ? null : (string) $tag;
    }
}
