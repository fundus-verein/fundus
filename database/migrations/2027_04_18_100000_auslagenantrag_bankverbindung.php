<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Auslagen zahlen an eine Bankverbindung des Partners aus, wie die Förder-Auszahlung (Fachkonzept 10.13, A9; 28.11.2026).
 *
 *   auslagenantrag.bankverbindung_id  Konto für die Erstattung. Bewusst ein Verweis statt einer IBAN-Kopie: Die Bankverbindung
 *                                     folgt den Löschregeln der Bankdaten (17, Bankdatenloeschung) und wird bei der
 *                                     Anonymisierung überschrieben; der Antrag selbst bleibt für die Aufbewahrung (§ 147 AO).
 *
 * Bestehende Anträge behalten ihre Momentaufnahme (kontoinhaber, iban_verschluesselt) und werden lesend weitergeführt;
 * die Migration ordnet nichts zu. Gründe: Die IBAN steht dort verschlüsselt, ein Abgleich mit den Bankverbindungen
 * bräuchte den Anwendungsschlüssel in der Migration; fehlende Bankverbindungen dürfen nicht am Dienst vorbei entstehen
 * (AGENTS.md); und die Anonymisierung überschreibt die Momentaufnahme schon heute. Neue Anträge haben genau eines:
 * Verweis oder (nur Altzeilen) Momentaufnahme.
 *
 * Rechte: Die Tabelle ist schon „fortführen“ (E-23), die neue Spalte gehört dazu. Das Änderungsprotokoll läuft
 * unverändert weiter (Protokoll::fuehren mit geschützter Spalte iban_verschluesselt).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE auslagenantrag
                ADD COLUMN bankverbindung_id bigint REFERENCES bankverbindung (id),
                DROP CONSTRAINT auslagenantrag_konto,
                ADD CONSTRAINT auslagenantrag_konto CHECK (art <> 'erstattung' OR iban_verschluesselt IS NOT NULL OR bankverbindung_id IS NOT NULL),
                ADD CONSTRAINT auslagenantrag_konto_einmal CHECK (bankverbindung_id IS NULL OR (iban_verschluesselt IS NULL AND kontoinhaber IS NULL)),
                ADD CONSTRAINT auslagenantrag_konto_nur_erstattung CHECK (bankverbindung_id IS NULL OR art = 'erstattung');
            CREATE INDEX auslagenantrag_bankverbindung_id_index ON auslagenantrag (bankverbindung_id);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE auslagenantrag
                DROP CONSTRAINT auslagenantrag_konto_nur_erstattung,
                DROP CONSTRAINT auslagenantrag_konto_einmal,
                DROP CONSTRAINT auslagenantrag_konto,
                DROP COLUMN bankverbindung_id,
                ADD CONSTRAINT auslagenantrag_konto CHECK (art <> 'erstattung' OR iban_verschluesselt IS NOT NULL);
        SQL);
    }
};
