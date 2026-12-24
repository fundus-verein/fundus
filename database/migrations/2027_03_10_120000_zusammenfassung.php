<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zusammenfassung „Zu erledigen“ per E-Mail (Fachkonzept 11.3; 24.11.2026).
 *
 * users.zusammenfassung_takt: die eigene Wahl auf der Profilseite. Leer heißt „wie für meine Rollen vorgesehen“
 * (Vereinsparameter kommunikation.zusammenfassung_*). Die Spalte liegt am Konto, weil sie eine Einstellung der Person
 * ist und keine Fachdaten; users führt schon das Änderungsprotokoll, die Änderung steht also dort.
 *
 * zusammenfassung_stand: je Konto die Zähler der letzten Prüfung, damit die nächste Mail „+4 seit …“ zeigen kann, und
 * wann zuletzt geprüft wurde, damit an einem Tag nur einmal geprüft und gesendet wird. Nur Titel und Anzahl der
 * Arbeitslisten, keine Personendaten. Kein Änderungsprotokoll: ein Arbeitsstand der Maschine wie ki_auftrag, der jeden
 * Tag überschrieben wird und keine Fachdaten ändert. Geht mit dem Konto.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE users
              ADD COLUMN zusammenfassung_takt text
                CONSTRAINT users_zusammenfassung_takt CHECK (zusammenfassung_takt IN ('aus', 'werktags', 'taeglich', 'woechentlich'))
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE zusammenfassung_stand (
                user_id     bigint      PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
                -- Zeitpunkt der letzten Prüfung (auch wenn nichts offen war und keine Mail ging)
                geprueft_am timestamptz NOT NULL,
                -- Zeitpunkt der letzten verschickten Mail; leer, solange noch keine ging
                gesendet_am timestamptz,
                -- { "Titel der Arbeitsliste": Anzahl, ... } aus der letzten Prüfung
                zaehler     jsonb       NOT NULL CHECK (jsonb_typeof(zaehler) = 'object')
            )
        SQL);

        // Lesen und überschreiben (eine Zeile je Konto); gelöscht wird nur mit dem Konto
        Rechte::schreiben('zusammenfassung_stand');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE zusammenfassung_stand');
        DB::statement('ALTER TABLE users DROP COLUMN zusammenfassung_takt');
    }
};
