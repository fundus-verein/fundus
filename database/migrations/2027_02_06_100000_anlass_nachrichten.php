<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nachrichten zu fachlichen Anlässen (Fachkonzept 11.3; 23.11.2026, Backlog 17).
 *
 * Bisher gab es eine Begrüßung nur mit SEPA-Mandat (Zweck „mandatsbestaetigung“) und für einen abgelehnten
 * Aufnahmeantrag gar keine Nachricht. Ob Fundus bei einem Anlass eine Nachricht vorschlägt, steht jetzt je Anlass in
 * einem Vereinsparameter (App\Kommunikation\Anlaesse). Dafür kommen zwei Zwecke dazu:
 *
 *   kommunikationszweck „begruessung“          Begrüßung ohne Mandat oder ohne laufenden Beitragseinzug; enthält bei
 *                                              einem vorhandenen Mandat einen Hinweis darauf (Platzhalter
 *                                              {{mandatshinweis}}). Pflichtkommunikation aus der Mitgliedschaft.
 *   kommunikationszweck „aufnahme_abgelehnt“   Mitteilung an den Antragsteller, dass sein Aufnahmeantrag abgelehnt
 *                                              ist. Pflichtkommunikation, keine Einwilligung nötig.
 *
 * Nur Katalogzeilen; Rechte und Protokoll hat kommunikationszweck schon (2026_12_04).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            ['begruessung', 'Begrüßung'],
            ['aufnahme_abgelehnt', 'Ablehnung des Aufnahmeantrags'],
        ] as [$schluessel, $bezeichnung]) {
            DB::insert(
                'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal)
                 values (?, ?, ?, ?, ?, ?::text[], ?)',
                [$schluessel, $bezeichnung, true, 'nie', null, '{email,brief}', 'email'],
            );
        }
    }
};
