<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dokumentart „Erscheinungsbild“ für das Vereinslogo (Fachkonzept 5.4.0, 11.3).
 *
 * Das Logo liegt als Dokument in der Ablage; der Vereinsparameter `verein.logo` verweist darauf. Es
 * bekommt eine eigene Art mit dauerhafter Aufbewahrung (Klasse „Protokolle, Beschlüsse, Satzung“):
 * Unter „Sonstiges“ (6 Jahre) käme das Logo nach Fristablauf auf die Löschliste, obwohl ältere Briefe
 * und der Briefkopf es noch brauchen. Die Art ist bewusst nicht `fest`: Der Trigger `dokumentart_pflegen` lässt
 * beim Einfügen keine feste Art zu, und den Pflege-Trigger schaltet keine Migration ab. Die Aufbewahrung kann der
 * Verein ohnehin nie kürzen (Trigger), und schaltet er die Art ab, lehnt das Hochladen des Logos sie mit Meldung ab.
 * Sehen darf sie, wer Dokumente bearbeitet; das Logo selbst ist nicht vertraulich.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(
            'insert into dokumentart (schluessel, bezeichnung, bereich, recht_sehen, aufbewahrungsklasse, extern_ausgeschlossen, reihenfolge)
             values (?, ?, ?, ?, ?, ?, (select max(reihenfolge) + 1 from dokumentart))',
            ['erscheinungsbild', 'Erscheinungsbild (Logo)', 'Allgemein', 'dokumente_bearbeiten', 'vereinsgedaechtnis', false],
        );
    }
};
