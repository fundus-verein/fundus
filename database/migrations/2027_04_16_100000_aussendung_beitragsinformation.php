<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Beitragsinformation an Selbstzahler als eigene Auswahl einer Aussendung (Fachkonzept 7.4, 11.3; 27.11.2026):
 * Nach dem Beitragslauf brauchen alle, die ihren Beitrag überweisen, ein Schreiben mit Betrag, Konto und
 * Verwendungszweck. Ein gespeicherter Filter wählt nur nach der vereinbarten Zahlweise; wer schon bezahlt hat, bekäme
 * dann einen Brief ohne Zahlungsaufforderung, und Zahler ohne eigene Mitgliedschaft fehlten.
 *
 *   aussendung.auswahl_art „beitrag_offen“  Empfänger sind die Schuldner offener Beitragsforderungen zur Überweisung,
 *                                          die seit dem Entstehen der Forderung noch keine Beitragsinformation
 *                                          bekommen haben (App\Beitraege\Beitragsinformationen). Weder Gruppe noch
 *                                          Filter; nur beim Zweck „beitragsinformation“ (CHECK).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE aussendung DROP CONSTRAINT aussendung_auswahl_art_check');
        DB::statement("ALTER TABLE aussendung ADD CONSTRAINT aussendung_auswahl_art_check CHECK (auswahl_art IN ('gruppe', 'filter', 'beitrag_offen'))");
        DB::statement("ALTER TABLE aussendung ADD CONSTRAINT aussendung_beitrag_offen_nur_beitragsinformation CHECK (auswahl_art <> 'beitrag_offen' OR zweck = 'beitragsinformation')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE aussendung DROP CONSTRAINT aussendung_beitrag_offen_nur_beitragsinformation');
        DB::statement('ALTER TABLE aussendung DROP CONSTRAINT aussendung_auswahl_art_check');
        DB::statement("ALTER TABLE aussendung ADD CONSTRAINT aussendung_auswahl_art_check CHECK (auswahl_art IN ('gruppe', 'filter'))");
    }
};
