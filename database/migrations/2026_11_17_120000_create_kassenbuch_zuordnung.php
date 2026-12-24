<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zuordnung alt → neu beim Einlesen des Kassenbuch-Tabellenformats (Fachkonzept 18.3).
 *
 * Steht in einer eingelesenen Tabelle ein Wert, den Fundus am Buchungsdatum nicht kennt
 * (umbenannt, ersetzt oder in der Übergangszeit frei eingetragen), legt die Kasse einmal fest,
 * worauf er zeigt. Die Zuordnung gilt für alle Zeilen der Datei und wird gespeichert, damit
 * eine spätere Datei mit denselben Werten ohne neue Rückfrage eingelesen werden kann.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE kassenbuch_zuordnung (
                id                       bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art                      text        NOT NULL CHECK (art IN ('geldkonto', 'kategorie', 'sphaere', 'aufteilungsschluessel')),
                alter_wert               text        NOT NULL CHECK (btrim(alter_wert) <> ''),  -- genau so, wie er in der Tabelle stand
                geldkonto_id             bigint      REFERENCES geldkonto (id),
                buchungskategorie_id     bigint      REFERENCES buchungskategorie (id),
                sphaere                  text        REFERENCES sphaere (schluessel),
                aufteilungsschluessel_id bigint      REFERENCES aufteilungsschluessel (id),
                festgelegt_am            timestamptz NOT NULL DEFAULT now(),
                -- je Art und altem Wert genau eine Zuordnung
                CONSTRAINT kassenbuch_zuordnung_eindeutig UNIQUE (art, alter_wert),
                -- das Ziel passt zur Art, und es gibt genau eins
                CONSTRAINT kassenbuch_zuordnung_ziel CHECK (
                    num_nonnulls(geldkonto_id, buchungskategorie_id, sphaere, aufteilungsschluessel_id) = 1
                    AND (art <> 'geldkonto' OR geldkonto_id IS NOT NULL)
                    AND (art <> 'kategorie' OR buchungskategorie_id IS NOT NULL)
                    AND (art <> 'sphaere' OR sphaere IS NOT NULL)
                    AND (art <> 'aufteilungsschluessel' OR aufteilungsschluessel_id IS NOT NULL)
                )
            )
        SQL);

        Protokoll::fuehren('kassenbuch_zuordnung');
        Rechte::schreiben('kassenbuch_zuordnung');
    }
};
