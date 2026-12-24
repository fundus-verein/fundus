<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zusammenführen mit doppelter Mitgliedschaft (Fachkonzept 5.4.1, 6.4; 26.11.2026).
 *
 * Waren beide Einträge Mitglied, beendet das Zusammenführen die Mitgliedschaft des übernommenen Eintrags. Das ist
 * kein Austritt der Person; darum ein eigener Beendigungsgrund „zusammenfuehrung“, den die Austrittsstatistik nicht
 * mitzählt. Dazu der Kommunikationszweck der Mitteilung an die Person (Anlass „zusammenfuehrung“, über den Ausgang),
 * Pflichtkommunikation aus der Mitgliedschaft ohne Einwilligung, E-Mail oder Brief.
 *
 * Nur eine erweiterte Auswahl an einer vorhandenen Spalte und eine Katalogzeile: keine neue Tabelle, darum kein neuer
 * Protokoll- oder Rechte-Eintrag (E-23).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->tauschen("('kuendigung', 'ausschluss', 'tod', 'streichung', 'unbekannt', 'zusammenfuehrung')");
        DB::insert(
            'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal)
             values (?, ?, ?, ?, ?, ?::text[], ?)',
            ['zusammenfuehrung_mitteilung', 'Mitteilung zur Zusammenführung', true, 'nie', null, '{email,brief}', 'email'],
        );
    }

    public function down(): void
    {
        DB::delete("delete from kommunikationszweck where schluessel = 'zusammenfuehrung_mitteilung'");
        $this->tauschen("('kuendigung', 'ausschluss', 'tod', 'streichung', 'unbekannt')");
    }

    private function tauschen(string $werte): void
    {
        DB::statement('ALTER TABLE mitgliedschaft_status DROP CONSTRAINT mitgliedschaft_status_beendigungsgrund_check');
        DB::statement("ALTER TABLE mitgliedschaft_status ADD CONSTRAINT mitgliedschaft_status_beendigungsgrund_check CHECK (beendigungsgrund IN {$werte})");
    }
};
