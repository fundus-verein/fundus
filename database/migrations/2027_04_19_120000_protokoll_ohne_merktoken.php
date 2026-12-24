<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Das Merk-Token („angemeldet bleiben“) nicht mehr ins Änderungsprotokoll (30.11.2026).
 *
 * Laravel schreibt `users.remember_token` bei jeder Anmeldung mit „angemeldet bleiben“ und bei jeder Abmeldung neu.
 * Jedes Mal entstand ein Protokolleintrag, der nur „(geändert)“ zeigt (geschützte Spalte) und nie wieder gelöscht
 * werden darf. Wer sich wann an- und abgemeldet hat, steht schon im `anmeldeprotokoll` (mit Frist). Gleiches
 * Vorgehen wie bei `postfach_lauf` (E-45): Betriebsrauschen gehört nicht ins unveränderliche Protokoll.
 *
 * Umsetzung: Der Protokoll-Trigger an `users` wird geteilt. Anlegen und Löschen protokolliert `protokoll` wie bisher,
 * ein UPDATE `protokoll_aenderung`, aber nur, wenn sich außer `remember_token` und `updated_at` etwas ändert.
 * Ändert ein UPDATE das Token zusammen mit anderen Spalten, steht es weiter als „(geändert)“ im Eintrag.
 * Geschützte Spalten bleiben dieselben. Bisherige Einträge bleiben, wie sie sind (E-05).
 */
return new class extends Migration
{
    private const string GESCHUETZT = 'password,remember_token,app_authentication_secret,app_authentication_recovery_codes';

    public function up(): void
    {
        DB::statement('DROP TRIGGER protokoll ON users');
        DB::statement("CREATE TRIGGER protokoll AFTER INSERT OR DELETE ON users
                       FOR EACH ROW EXECUTE FUNCTION protokolliere('id', '".self::GESCHUETZT."')");
        DB::statement("CREATE TRIGGER protokoll_aenderung AFTER UPDATE ON users
                       FOR EACH ROW
                       WHEN ((to_jsonb(OLD) - 'remember_token' - 'updated_at') IS DISTINCT FROM (to_jsonb(NEW) - 'remember_token' - 'updated_at'))
                       EXECUTE FUNCTION protokolliere('id', '".self::GESCHUETZT."')");
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER protokoll_aenderung ON users');
        DB::statement('DROP TRIGGER protokoll ON users');
        DB::statement("CREATE TRIGGER protokoll AFTER INSERT OR UPDATE OR DELETE ON users
                       FOR EACH ROW EXECUTE FUNCTION protokolliere('id', '".self::GESCHUETZT."')");
    }
};
