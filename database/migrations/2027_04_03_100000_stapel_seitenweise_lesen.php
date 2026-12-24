<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eingang bearbeiten sofort, Vorschläge kommen Seite für Seite (Fachkonzept 11.7; 26.11.2026).
 *
 *   stapelanalyse.fertig_am      wann das Lesen fertig war. Leer: Die Seiten stehen schon da (beim Öffnen der Maske
 *                                oder zu Beginn des Lesens angelegt), die Vorschläge füllen sich noch. Aufteilen geht
 *                                erst danach.
 *   stapelanalyse_seite.lesestand wie weit die Seite gelesen ist: wartet → bild (dargestellt, leer oder nicht) → text
 *                                (Texterkennung, Regel) → fertig (Klasse vorgeschlagen). Für den Balken je Kachel.
 *   stapelanalyse_seite.von_hand der Mensch hat Beginn oder Weglassen dieser Seite selbst gesetzt; das Lesen ändert dann
 *                                nur noch den Vorschlag daneben, nie die Seite.
 *
 * Bisher schrieb das Lesen alle Seiten am Ende in einem Zug (nur anfügen). Jetzt schreibt es die Vorschlagsspalten
 * Seite für Seite fort: Dafür bekommt die Anwendung das Änderungsrecht auf genau diese Spalten. Was der Mensch gilt
 * (beginnt_dokument, ausgeschlossen, art_gewaehlt), ändert das Lesen nur bei Seiten ohne von_hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE stapelanalyse ADD COLUMN fertig_am timestamptz;
            UPDATE stapelanalyse SET fertig_am = analysiert_am;

            ALTER TABLE stapelanalyse_seite
                ADD COLUMN lesestand text NOT NULL DEFAULT 'fertig' CHECK (lesestand IN ('wartet', 'bild', 'text', 'fertig')),
                ADD COLUMN von_hand  boolean NOT NULL DEFAULT false;
        SQL);

        DB::statement('GRANT UPDATE (fertig_am, verfahren, seitenzahl) ON stapelanalyse TO '.Rechte::ANWENDUNG);
        DB::statement('GRANT UPDATE (rolle, dokumentklasse, erkannt_stichwort, beginnt_dokument_vorschlag, ausgeschlossen_vorschlag,
            ki_beginnt, ki_dokumentklasse, gelernt_dokumentklasse, gelernt_sicherheit, gelernt_beginnt, lesestand, von_hand)
            ON stapelanalyse_seite TO '.Rechte::ANWENDUNG);
    }
};
