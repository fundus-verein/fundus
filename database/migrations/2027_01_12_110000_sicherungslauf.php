<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sicherungsläufe (Fachkonzept 18.2, betrieb-sicherheit.md 7, 19.11.2026): Jeder Lauf von sichern.sh
 * trägt sich hier ein, Erfolg wie Fehler. Die Seite Verwaltung › Sicherung zeigt daraus, wann zuletzt gesichert
 * wurde und mit welchem Migrationsstand, und warnt, wenn die letzte erfolgreiche Sicherung zu alt ist.
 *
 * Betriebsprotokoll wie das Anmeldeprotokoll, keine Fachdaten: kein Änderungsprotokoll, keine Personendaten
 * (Bündelname, Größe, Zähler, Migrationsname, Fehlermeldung des Skripts). Die Anwendung darf nur anfügen,
 * damit ein Eintrag nachträglich nicht geschönt wird.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE sicherungslauf (
                id               bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                zeitpunkt        timestamptz NOT NULL DEFAULT now(),
                erfolg           boolean NOT NULL,
                buendel          text,
                groesse          bigint CHECK (groesse >= 0),
                dokumente        integer CHECK (dokumente >= 0),
                migrationen      integer CHECK (migrationen >= 0),
                letzte_migration text,
                ausser_haus      text,
                meldung          text,
                -- Ein Erfolg nennt sein Bündel und den Migrationsstand, ein Fehler seine Meldung
                CONSTRAINT sicherungslauf_erfolg_vollstaendig CHECK (NOT erfolg OR (buendel IS NOT NULL AND migrationen IS NOT NULL)),
                CONSTRAINT sicherungslauf_fehler_mit_meldung CHECK (erfolg OR meldung IS NOT NULL)
            )
        SQL);
        Rechte::anfuegen('sicherungslauf');
    }
};
