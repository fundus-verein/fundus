<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Einwilligungen je Partner und Einwilligungszweck (Fachkonzept 11.2, 5.4.1): Zeitreihe mit „erteilt
 * ja/nein“, Weg, Wortlaut und Bestätigung. Ein Widerruf ist eine Fortschreibung auf „nein“; die
 * erteilte Einwilligung bleibt als Nachweis in der Geschichte stehen.
 */
final class Einwilligungen
{
    public const array WEGE = [
        'formular' => 'Formular', 'schriftlich' => 'schriftlich', 'portal' => 'Portal',
        'email' => 'E-Mail', 'muendlich' => 'mündlich', 'import' => 'Altdatenübernahme',
    ];

    /** Einwilligung ab einem Datum. Bei Zwecken mit Double-Opt-in gilt sie erst ab $bestaetigtAm. */
    public function erteilen(int $partnerId, string $zweck, string $ab, string $weg, string $wortlaut, ?string $bestaetigtAm = null, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($partnerId, $zweck, $ab, $weg, $wortlaut, $bestaetigtAm, $folge, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Einwilligung erteilt', kommentar: $kommentar);
            if ($bestaetigtAm !== null && $bestaetigtAm < $ab) {
                throw new \DomainException('Die Bestätigung kann nicht vor der Einwilligung liegen.');
            }
            $this->reihe($partnerId, $zweck)->fortschreiben($ab, [
                'erteilt' => true, 'weg' => $weg, 'wortlaut' => trim($wortlaut), 'bestaetigt_am' => $bestaetigtAm,
            ], $folge);
        });
    }

    /** Double-Opt-in nachtragen: Die Person hat die Einwilligung am $am bestätigt. */
    public function bestaetigen(int $partnerId, string $zweck, string $am, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($partnerId, $zweck, $am, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Einwilligung bestätigt', kommentar: $kommentar);
            $stand = $this->reihe($partnerId, $zweck)->am($am);
            if ($stand === null || $stand->erteilt !== true) {
                throw new \DomainException('An diesem Tag liegt keine erteilte Einwilligung vor.');
            }
            if ($stand->bestaetigt_am !== null) {
                throw new \DomainException('Die Einwilligung ist schon bestätigt.');
            }
            DB::update('update einwilligung set bestaetigt_am = ?::date where id = ?', [$am, $stand->id]);
        });
    }

    /** Widerruf ab einem Datum (erster Tag ohne Einwilligung). */
    public function widerrufen(int $partnerId, string $zweck, string $ab, string $weg, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($partnerId, $zweck, $ab, $weg, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Einwilligung widerrufen', kommentar: $kommentar);
            if ($this->reihe($partnerId, $zweck)->am($ab)?->erteilt !== true) {
                throw new \DomainException('An diesem Tag liegt keine Einwilligung vor, die man widerrufen könnte.');
            }
            // Ein Widerruf gilt dauerhaft; eine schon eingetragene spätere Einwilligung entfällt (keine Folgefrage, 8.12.2026)
            $this->reihe($partnerId, $zweck)->fortschreiben($ab, ['erteilt' => false, 'weg' => $weg, 'wortlaut' => null, 'bestaetigt_am' => null], Folgezustaende::Ersetzen);
        });
    }

    /**
     * Widerspruch ab einem Datum (Fachkonzept 11.3 „Abmeldelink“, 17.3 Art. 21): „nein“ auch ohne vorherige Einwilligung.
     * Mitglieder bekommen Vereinsinformationen ohne Einwilligung (11.2); ein ausdrückliches „nein“ schließt sie trotzdem aus
     * (Kanalwahl). Liegt am Tag schon ein „nein“ vor, bleibt alles, wie es ist: Ein zweiter Klick auf den Link ändert nichts.
     *
     * @return bool ob ein neuer Stand entstand
     */
    public function widersprechen(int $partnerId, string $zweck, string $ab, string $weg, ?string $kommentar = null): bool
    {
        return DB::transaction(function () use ($partnerId, $zweck, $ab, $weg, $kommentar): bool {
            if ($this->widersprochen($partnerId, $zweck, $ab)) {
                return false;
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Widerspruch', kommentar: $kommentar);
            // Wie beim Widerruf: dauerhaft, ohne Rückfrage (der Abmeldelink hat kein Formular)
            $this->reihe($partnerId, $zweck)->fortschreiben($ab, ['erteilt' => false, 'weg' => $weg, 'wortlaut' => null, 'bestaetigt_am' => null], Folgezustaende::Ersetzen);

            return true;
        });
    }

    /** Liegt am Stichtag ein ausdrückliches „nein“ vor (Widerruf oder Widerspruch)? „Nie gefragt“ ist kein Widerspruch. */
    public function widersprochen(int $partnerId, string $zweck, string $stichtag): bool
    {
        return DB::table('einwilligung')->where('partner_id', $partnerId)->where('einwilligungszweck', $zweck)
            ->whereRaw('gueltig @> ?::date', [$stichtag])->where('erteilt', false)->exists();
    }

    /**
     * Gilt die Einwilligung am Stichtag? Erteilt und, wo der Zweck Double-Opt-in verlangt, spätestens
     * am Stichtag bestätigt (11.2: erst der Klick auf den Bestätigungslink macht sie wirksam).
     */
    public function liegtVor(int $partnerId, string $zweck, string $stichtag): bool
    {
        return DB::table('einwilligung as e')
            ->join('einwilligungszweck as z', 'z.schluessel', '=', 'e.einwilligungszweck')
            ->where('e.partner_id', $partnerId)->where('e.einwilligungszweck', $zweck)
            ->whereRaw('e.gueltig @> ?::date', [$stichtag])
            ->where('e.erteilt', true)
            ->whereRaw('(not z.double_opt_in or e.bestaetigt_am <= ?::date)', [$stichtag])
            ->exists();
    }

    /**
     * Alle Einwilligungszwecke mit dem Stand des Partners am Stichtag (ohne Eintrag = nie gefragt).
     *
     * @return list<\stdClass> schluessel, bezeichnung, double_opt_in, erteilt (?bool), weg, wortlaut, bestaetigt_am, ab, bis, wirksam (bool)
     */
    public function fuerPartner(int $partnerId, string $stichtag): array
    {
        $zeilen = DB::select(
            'select z.schluessel, z.bezeichnung, z.double_opt_in, e.erteilt, e.weg, e.wortlaut, e.bestaetigt_am::text as bestaetigt_am,
                    lower(e.gueltig)::text as ab, upper(e.gueltig)::text as bis,
                    coalesce(e.erteilt and (not z.double_opt_in or e.bestaetigt_am <= ?::date), false) as wirksam
               from einwilligungszweck z
               left join einwilligung e on e.einwilligungszweck = z.schluessel and e.partner_id = ? and e.gueltig @> ?::date
              order by z.bezeichnung',
            [$stichtag, $partnerId, $stichtag],
        );

        return array_values($zeilen);
    }

    /**
     * Wirksam erteilte Einwilligungen vieler Partner am Stichtag, nach derselben Regel wie fuerPartner()
     *
     * @param  list<int>  $partnerIds
     * @return array<int, list<string>> Partner-ID => Bezeichnungen; ohne wirksame Einwilligung kein Eintrag
     */
    public function wirksameFuer(array $partnerIds, string $stichtag): array
    {
        $je = [];
        foreach (DB::select(
            'select distinct e.partner_id, z.bezeichnung
               from einwilligung e join einwilligungszweck z on z.schluessel = e.einwilligungszweck
              where e.partner_id = any (?::bigint[]) and e.gueltig @> ?::date
                and e.erteilt and (not z.double_opt_in or e.bestaetigt_am <= ?::date)
              order by z.bezeichnung',
            ['{'.implode(',', $partnerIds).'}', $stichtag, $stichtag],
        ) as $e) {
            $je[(int) $e->partner_id][] = (string) $e->bezeichnung;
        }

        return $je;
    }

    /** @return array<string, string> Schlüssel => Bezeichnung */
    public function zwecke(): array
    {
        /** @var array<string, string> */
        return DB::table('einwilligungszweck')->orderBy('bezeichnung')->pluck('bezeichnung', 'schluessel')->all();
    }

    private function reihe(int $partnerId, string $zweck): Zeitreihe
    {
        return new Zeitreihe('einwilligung', ['partner_id' => $partnerId, 'einwilligungszweck' => $zweck]);
    }
}
