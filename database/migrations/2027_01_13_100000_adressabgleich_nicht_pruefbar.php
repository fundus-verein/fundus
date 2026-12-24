<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adressabgleich: neue Ergebnisgruppe „nicht prüfbar“ (Fachkonzept 18.7; 19.11.2026).
 *
 * Lehnt der Adressdienst eine einzelne Anschrift ab (HTTP 4xx, etwa wegen einer Schreibweise aus den
 * Altdaten), hielt der Massenabgleich bisher ganz an. Jetzt merkt er die Anschrift als „nicht prüfbar“
 * und macht weiter. Wer die Liste durchgeht, prüft sie von Hand oder sagt „so lassen“.
 *
 * Die Tabelle besteht schon: Protokoll und Rechte (schreiben) gelten weiter.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE adressabgleich_ergebnis DROP CONSTRAINT adressabgleich_ergebnis_ergebnis_check');
        DB::statement(<<<'SQL'
            ALTER TABLE adressabgleich_ergebnis ADD CONSTRAINT adressabgleich_ergebnis_ergebnis_check
                CHECK (ergebnis IN ('bestaetigt', 'sicher_abweichend', 'unsicher', 'nicht_gefunden', 'nicht_geprueft', 'nicht_pruefbar'))
            SQL);
    }
};
