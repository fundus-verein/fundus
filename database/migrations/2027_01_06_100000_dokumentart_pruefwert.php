<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dokumentart „Prüfwert des Änderungsprotokolls“ (Fachkonzept 5.3, 11.7; E-05).
 *
 * Ist im Vereinsparameter `protokoll.pruefwert_weg` die Ablage im Dokumentenarchiv gewählt, legt
 * `fundus:protokoll-pruefen --melden` den Prüfwert als PDF unter dieser Art ab. Sehen darf ihn, wer das
 * Änderungsprotokoll sieht. Aufbewahrung wie Bücher und Aufzeichnungen (10 Jahre, § 147 AO): Der Prüfwert
 * belegt den Stand des Protokolls, das selbst so lange aufbewahrt wird.
 *
 * Wie bei „Erscheinungsbild“ bewusst nicht `fest`: Der Trigger `dokumentart_pflegen` lässt beim Einfügen
 * keine feste Art zu. Schaltet der Verein die Art ab, schlägt die Ablage fehl und der Befehl meldet das;
 * die E-Mail geht trotzdem raus.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(
            'insert into dokumentart (schluessel, bezeichnung, bereich, recht_sehen, aufbewahrungsklasse, extern_ausgeschlossen, reihenfolge)
             values (?, ?, ?, ?, ?, ?, (select max(reihenfolge) + 1 from dokumentart))',
            ['pruefwert', 'Prüfwert des Änderungsprotokolls', 'Verwaltung', 'protokoll_sehen', 'buecher', true],
        );
    }
};
