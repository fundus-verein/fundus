<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zurücksetzen nur für die Anwendungsrolle (Audit 20.11.2026, B-15).
 *
 * PostgreSQL erlaubt das Ausführen einer neuen Funktion zunächst jeder Rolle (PUBLIC). Bei
 * einrichtung_zuruecksetzen() fehlte der Entzug: Die Funktion läuft als Eigentümer (SECURITY DEFINER) und
 * leert Tabellen samt Änderungsprotokoll (E-38). Sie prüft zwar selbst, dass der Verein in Einrichtung
 * ist, aber aufrufen soll sie nur fundus_app, nicht etwa die Leserolle der Sicherung. Die anderen
 * Funktionen dieser Art hatten den Entzug schon; ein Test hält das jetzt für alle fest.
 *
 * Keine neue Tabelle, keine geänderten Daten.
 */
return new class extends Migration
{
    private const string FUNKTION = 'einrichtung_zuruecksetzen(text, text[], text[], bigint)';

    public function up(): void
    {
        DB::statement('REVOKE ALL ON FUNCTION '.self::FUNKTION.' FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION '.self::FUNKTION.' TO '.Rechte::ANWENDUNG);
    }

    public function down(): void
    {
        DB::statement('GRANT EXECUTE ON FUNCTION '.self::FUNKTION.' TO PUBLIC');
    }
};
