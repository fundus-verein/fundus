<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bestätigung eines SEPA-Mandats, das in der Partneransicht erfasst wird (Fachkonzept 8.2, 8.3 Schritt 4; 21.11.2026).
 *
 * Bisher bekam nur ein neues Mitglied aus der Aufnahmemaske eine Mandatsbestätigung (Zweck „mandatsbestaetigung“,
 * eine Begrüßung). Wer bei einem bestehenden Mitglied ein Mandat erfasst, kann jetzt ebenfalls eine Bestätigung in
 * den Ausgang legen. Sie nennt Referenz, Gläubiger-ID und Konto. Zahlt schon eine Beitragsvereinbarung jährlich über
 * das Mandat, nennt sie auch Betrag und Termin und zählt wie die Begrüßung als Dauerankündigung (vorabankuendigung
 * ohne Lauf); dafür reicht die bestehende Tabelle samt Prüfung.
 *
 *   kommunikationszweck „mandat_bestaetigung“   eigener Zweck (kein Willkommenstext), Pflichtkommunikation aus dem
 *                                               Mitgliedschaftsverhältnis, keine Einwilligung nötig
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(
            'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal)
             values (?, ?, ?, ?, ?, ?::text[], ?)',
            ['mandat_bestaetigung', 'Bestätigung eines SEPA-Mandats', true, 'nie', null, '{email,brief}', 'email'],
        );
    }
};
