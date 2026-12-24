<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zwei Indizes nach Messung mit Daten in Vereinsgröße (Audit 20.11.2026, Befund B-11; Messung und Werte in
 * docs/technik/datenmodell.md › Indizes › Messung vom 20.11.2026).
 *
 *   - forderung (mitgliedschaft_id): Die Klärungsliste „Beitrag geändert“ (Fachkonzept 7.6,
 *     App\Beitraege\Beitragskorrekturen) rechnet je Beitragsjahr das Ist jeder Mitgliedschaft und las dafür je
 *     Mitgliedschaft alle Forderungen (Seq Scan). Sie läuft auf der Startseite (Arbeitsliste), im Reiter „Beitrag
 *     geändert“ und in den Prüfpunkten des Beitragslaufs, dort je Jahr. Mit 1.000 Mitgliedern und fünf
 *     Beitragsjahren: 820 ms je Jahr ohne Index, 8 ms mit.
 *   - buchungszeile (buchung_id): Das Kassenbuch liest je angezeigter Buchung ihre Zeilen (Summe, Sphären), dazu
 *     Storno, Festschreiben und Buchungsauskunft. Erste Seite mit 3.400 Buchungen: 12 ms ohne Index, 1 ms mit;
 *     ohne Index wächst die Zeit mit jedem Jahr Kassenbuch.
 *
 * Keine neuen Tabellen, darum keine Änderung an Rechten (E-23) oder Protokoll.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX forderung_mitgliedschaft_index ON forderung (mitgliedschaft_id)');
        DB::statement('CREATE INDEX buchungszeile_buchung_index ON buchungszeile (buchung_id)');
    }
};
