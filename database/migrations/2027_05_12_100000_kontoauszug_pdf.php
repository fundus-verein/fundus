<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PDF-Kontoauszüge neben den eingelesenen camt-Dateien (Fachkonzept 10.7, 2.1.2027).
 *
 * Der monatliche Auszug der Bank als PDF ist der Nachweis zu den Umsätzen, liefert aber selbst keine: Umsätze kommen
 * weiter nur aus camt. Darum dieselbe Tabelle mit einer Art statt einer zweiten: Erledigt-Regel der Dokumentliste,
 * Löschsperre und Kassenprüfungspaket fragen nach `kontoauszug` und gelten damit für beide.
 *
 *   auszugsjahr   Jahr zur Nummer, wie es auf dem PDF steht („Kontoauszug 3/2027“). Eigene Spalte, weil der Zeitraum
 *                 über den Jahreswechsel reichen kann und das Jahr der Bank dann nicht daraus folgt.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE kontoauszug
                ADD COLUMN art         text     NOT NULL DEFAULT 'camt',
                ADD COLUMN auszugsjahr smallint,
                ADD CONSTRAINT kontoauszug_art CHECK (art IN ('camt', 'pdf')),
                -- Beim PDF gibt ein Mensch die Angaben frei, darum sind sie vollständig; camt liefert, was die Bank schreibt
                ADD CONSTRAINT kontoauszug_pdf_vollstaendig CHECK (
                    CASE WHEN art = 'pdf'
                         THEN auszugsnummer IS NOT NULL AND auszugsnummer ~ '^[1-9][0-9]{0,3}$'
                              AND auszugsjahr IS NOT NULL AND auszugsjahr BETWEEN 2000 AND 2100
                              AND endsaldo IS NOT NULL
                         ELSE auszugsjahr IS NULL END
                )
        SQL);
        // Jede Auszugsnummer je Konto und Jahr nur einmal, und jede PDF gehört zu höchstens einem Auszug
        DB::statement("CREATE UNIQUE INDEX kontoauszug_pdf_nummer ON kontoauszug (geldkonto_id, auszugsjahr, auszugsnummer) WHERE art = 'pdf'");
        DB::statement("CREATE UNIQUE INDEX kontoauszug_pdf_dokument ON kontoauszug (dokument_id) WHERE art = 'pdf'");
        DB::statement("COMMENT ON COLUMN kontoauszug.art IS 'camt = eingelesene Bankdatei mit Umsätzen, pdf = Auszug der Bank als Nachweis'");
        DB::statement("COMMENT ON COLUMN kontoauszug.auszugsjahr IS 'Jahr zur Auszugsnummer laut PDF, nur bei art = pdf'");
    }
};
