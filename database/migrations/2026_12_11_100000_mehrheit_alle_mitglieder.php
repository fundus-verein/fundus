<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mehrheitsregel „alle Mitglieder“ (Fachkonzept 12.3, Satzung des Beispielvereins): Ein Beschluss
 * gilt nur, wenn jede stimmberechtigte Person des Gremiums mit Ja stimmt; eine fehlende Stimme oder
 * eine Enthaltung zählt wie ein Nein. Das ist die Regel für Umläufe im Vorstand (6 von 6).
 *
 * Die Regel steht an zwei Stellen als Auswahl in der Datenbank (Regel des Gremiums und die bei der
 * Eröffnung festgehaltene Regel der Abstimmung); beide Prüfungen werden um den neuen Wert erweitert.
 * Keine neue Tabelle, darum kein neuer Protokoll- oder Rechte-Eintrag (E-23).
 */
return new class extends Migration
{
    private const NEU = "('abgegeben', 'mitglieder', 'zwei_drittel', 'einstimmig', 'alle')";

    private const ALT = "('abgegeben', 'mitglieder', 'zwei_drittel', 'einstimmig')";

    public function up(): void
    {
        $this->tauschen(self::NEU);
    }

    public function down(): void
    {
        $this->tauschen(self::ALT);
    }

    private function tauschen(string $werte): void
    {
        foreach (['abstimmung', 'gremium_zustand'] as $tabelle) {
            DB::statement("ALTER TABLE {$tabelle} DROP CONSTRAINT {$tabelle}_mehrheit_check");
            DB::statement("ALTER TABLE {$tabelle} ADD CONSTRAINT {$tabelle}_mehrheit_check CHECK (mehrheit IN {$werte})");
        }
    }
};
