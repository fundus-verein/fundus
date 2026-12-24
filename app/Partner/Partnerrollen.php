<?php

declare(strict_types=1);

namespace App\Partner;

use App\Support\Datenbank\Katalogschluessel;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Rollen eines Partners (Fachkonzept 5.2; 18.12.2026, Entscheidung „Abgeleitet + Katalog“). Ein Partner kann
 * mehrere Rollen gleichzeitig haben.
 *
 *  - Abgeleitet und nie gepflegt: Organisation (Partnertyp), Mitglied (mitgliedschaft_am), Vorstand (Amt im Gremium
 *    „Vorstand“). So gibt es keine zweite Wahrheit neben Mitgliedschaft und Ämtern.
 *  - Gepflegt mit von–bis: die Rollen aus dem Katalog `partnerrolle` (Lehrer/in, Schüler/in, vom Verein erweiterbar),
 *    als Zeitreihe in `partner_rolle`.
 *
 * Lesen zum Stichtag nur über die Tabellenfunktion partner_rollen_am (E-53).
 */
final class Partnerrollen
{
    /** Abgeleitete Rollen: Schlüssel => Bezeichnung (Reihenfolge wie in partner_rollen_am) */
    public const array ABGELEITET = ['organisation' => 'Organisation', 'mitglied' => 'Mitglied', 'vorstand' => 'Vorstand'];

    /**
     * Rollen eines Partners am Stichtag, abgeleitete zuerst.
     *
     * @return list<\stdClass> mit rolle, bezeichnung, abgeleitet, ab, bis (ab/bis nur bei gepflegten)
     */
    public function am(int $partnerId, string $stichtag): array
    {
        return array_values(DB::select(
            'select r.rolle, r.bezeichnung, r.abgeleitet, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis
               from partner_rollen_am(?::date) r
               left join partner_rolle z on not r.abgeleitet and z.partner_id = r.partner_id and z.partnerrolle = r.rolle and z.gueltig @> ?::date
              where r.partner_id = ?
              order by r.reihenfolge, r.bezeichnung',
            [$stichtag, $stichtag, $partnerId],
        ));
    }

    /**
     * Alle Rollen zur Auswahl (Filter, Plaketten): abgeleitete und aktive gepflegte.
     *
     * @return array<string, string> Schlüssel => Bezeichnung
     */
    public function auswahl(bool $nurGepflegte = false): array
    {
        $gepflegt = DB::table('partnerrolle')->where('aktiv', true)->orderBy('reihenfolge')->orderBy('bezeichnung')
            ->pluck('bezeichnung', 'schluessel')->mapWithKeys(fn (mixed $b, mixed $s): array => [(string) $s => (string) $b])->all();

        return $nurGepflegte ? $gepflegt : [...self::ABGELEITET, ...$gepflegt];
    }

    /** @return list<\stdClass> der Katalog, auch abgeschaltete, in Anzeigereihenfolge */
    public function katalog(): array
    {
        return array_values(DB::select(
            'select k.*, (select count(distinct r.partner_id) from partner_rolle r where r.partnerrolle = k.schluessel and r.gueltig @> current_date) as heute
               from partnerrolle k order by k.reihenfolge, k.bezeichnung',
        ));
    }

    /** Neue gepflegte Rolle im Katalog; gibt den Schlüssel zurück */
    public function anlegen(string $bezeichnung, string $giltFuer = 'person'): string
    {
        $bezeichnung = trim($bezeichnung);
        if (in_array(mb_strtolower($bezeichnung), array_map(mb_strtolower(...), self::ABGELEITET), true)) {
            throw new \DomainException('„'.$bezeichnung.'“ ergibt sich schon aus den Daten in Fundus und wird nicht gepflegt.');
        }

        return DB::transaction(function () use ($bezeichnung, $giltFuer): string {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Partnerrolle anlegen');
            $schluessel = Katalogschluessel::neu('partnerrolle', $bezeichnung);
            if (array_key_exists($schluessel, self::ABGELEITET)) {
                $schluessel .= '_rolle';
            }
            DB::table('partnerrolle')->insert([
                'schluessel' => $schluessel,
                'bezeichnung' => $bezeichnung,
                'gilt_fuer' => $giltFuer,
                'reihenfolge' => (int) DB::table('partnerrolle')->max('reihenfolge') + 10,
            ]);

            return $schluessel;
        });
    }

    /** Bezeichnung, „gilt für“ oder aktiv ändern; das Änderungsprotokoll hält den alten Stand fest */
    public function aendern(string $schluessel, string $bezeichnung, bool $aktiv, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($schluessel, $bezeichnung, $aktiv, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Partnerrolle ändern', kommentar: $kommentar);
            if (DB::table('partnerrolle')->where('schluessel', $schluessel)->update(['bezeichnung' => trim($bezeichnung), 'aktiv' => $aktiv]) !== 1) {
                throw new \DomainException("Die Rolle „{$schluessel}“ gibt es nicht.");
            }
        });
    }

    /**
     * Rolle ab einem Datum geben, auf Wunsch mit Ende (erster Tag ohne Rolle). Hat der Partner sie an dem Tag schon,
     * ändert sich nichts.
     */
    public function geben(int $partnerId, string $rolle, string $ab, ?string $bis = null, ?string $kommentar = null): void
    {
        if ($bis !== null && $bis <= $ab) {
            throw new \DomainException('„Bis“ muss nach „ab“ liegen.');
        }
        if (array_key_exists($rolle, self::ABGELEITET)) {
            throw new \DomainException('Diese Rolle ergibt sich aus Partnertyp, Mitgliedschaft oder Amt.');
        }

        DB::transaction(function () use ($partnerId, $rolle, $ab, $bis, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Partnerrolle geben', kommentar: $kommentar);
            if (! DB::table('partnerrolle')->where('schluessel', $rolle)->where('aktiv', true)->exists()) {
                throw new \DomainException('Diese Rolle ist abgeschaltet.');
            }
            $reihe = $this->reihe($partnerId, $rolle);
            if ($reihe->am($ab) !== null) {
                return;
            }
            // Beginnt schon ein späterer Zeitraum, endet der neue davor (Folgezustände erhalten)
            $reihe->fortschreiben($ab, [], Folgezustaende::Erhalten);
            if ($bis !== null) {
                $reihe->beenden($bis);
            }
        });
    }

    /** Rolle ab einem Datum beenden ($ab = erster Tag ohne die Rolle, halboffen E-01) */
    public function beenden(int $partnerId, string $rolle, string $ab, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($partnerId, $rolle, $ab, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Partnerrolle beenden', kommentar: $kommentar);
            $reihe = $this->reihe($partnerId, $rolle);
            $vortag = date('Y-m-d', (int) strtotime($ab.' -1 day'));
            if ($reihe->am($vortag) === null) {
                throw new \DomainException('Der Partner hat diese Rolle am Tag davor nicht.');
            }
            $reihe->beenden($ab);
        });
    }

    private function reihe(int $partnerId, string $rolle): Zeitreihe
    {
        return new Zeitreihe('partner_rolle', ['partner_id' => $partnerId, 'partnerrolle' => $rolle]);
    }
}
