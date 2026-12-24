<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Beendigungsgrund „unbekannt (Übernahme)“ (Fachkonzept 6.5): Im Altsystem steht bei manchen
 * Ehemaligen nur ein Austrittsdatum, aber keine Kündigung. Ob sie gekündigt haben, verstorben oder
 * ausgeschlossen worden sind, weiß Fundus dann nicht. Statt einen Grund zu erfinden, kommt dieser
 * Wert in die Datenbank; der Import-Prüfbericht listet alle Fälle zum Nachpflegen.
 *
 * Nur eine erweiterte Auswahl an einer vorhandenen Spalte: keine neue Tabelle, darum kein neuer
 * Protokoll- oder Rechte-Eintrag (E-23).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->tauschen("('kuendigung', 'ausschluss', 'tod', 'streichung', 'unbekannt')");
    }

    public function down(): void
    {
        $this->tauschen("('kuendigung', 'ausschluss', 'tod', 'streichung')");
    }

    private function tauschen(string $werte): void
    {
        DB::statement('ALTER TABLE mitgliedschaftsstatus DROP CONSTRAINT mitgliedschaftsstatus_beendigungsgrund_check');
        DB::statement("ALTER TABLE mitgliedschaftsstatus ADD CONSTRAINT mitgliedschaftsstatus_beendigungsgrund_check CHECK (beendigungsgrund IN {$werte})");
    }
};
