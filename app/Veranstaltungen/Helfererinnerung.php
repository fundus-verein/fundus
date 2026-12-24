<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Systemnachricht;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Erinnerung vor dem Helferdienst (Fachkonzept 14.2), je Zusage und Beginn einmal: Wird der Dienst verschoben, kommt sie neu.
 * Systemmail, weil niemand sie freigeben muss und sie sonst zu spät käme; die Person hat selbst zugesagt.
 */
final class Helfererinnerung
{
    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Kanalwahl $kanalwahl,
        private readonly Systemnachricht $mail,
        private readonly Veranstaltungen $veranstaltungen,
    ) {}

    /** @return int Zahl der verschickten Erinnerungen */
    public function lauf(): int
    {
        $heute = now()->toDateString();
        $tage = (int) $this->parameter->wert('veranstaltungen.erinnerung_tage', $heute);
        if ($tage === 0 || ! $this->veranstaltungen->eingeschaltet()) {
            return 0;
        }
        $anzahl = 0;
        foreach (DB::select(
            "select d.id, d.bezeichnung, d.beginn, d.ende, v.bezeichnung as veranstaltung, v.ort, z.partner_id
               from dienst d join veranstaltung v on v.id = d.veranstaltung_id
               join (select distinct on (dienst_id, partner_id) dienst_id, partner_id, status from dienst_zusage order by dienst_id, partner_id, id desc) z
                 on z.dienst_id = d.id and z.status = 'zugesagt'
              where not d.gestrichen and not v.abgesagt and d.beginn > ? and d.beginn <= ?
                and not exists (select 1 from dienst_erinnerung e where e.dienst_id = d.id and e.partner_id = z.partner_id and e.beginn = d.beginn)
              order by d.beginn, d.id", [now(), now()->addDays($tage)->endOfDay()]) as $d) {
            $weg = $this->kanalwahl->fuer((int) $d->partner_id, 'helfererinnerung', $heute);
            if ($weg->kanal !== 'email' || $weg->email === null) {
                continue;
            }
            DB::transaction(function () use ($d, $weg): void {
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Erinnerung an Helferdienst', bezug: 'dienst:'.$d->id);
                DB::table('dienst_erinnerung')->insert(['dienst_id' => $d->id, 'partner_id' => $d->partner_id, 'beginn' => $d->beginn]);
                $this->mail->senden((string) $weg->email, 'Erinnerung: Ihr Helferdienst bei '.$d->veranstaltung, 'portal.mail.helfererinnerung', [
                    'dienst' => (string) $d->bezeichnung, 'veranstaltung' => (string) $d->veranstaltung, 'ort' => (string) ($d->ort ?? ''),
                    'wann' => date('d.m.Y, H:i', (int) strtotime((string) $d->beginn)).' bis '.date('H:i', (int) strtotime((string) $d->ende)).' Uhr',
                ], (int) $d->partner_id);
            });
            $anzahl++;
        }

        return $anzahl;
    }
}
