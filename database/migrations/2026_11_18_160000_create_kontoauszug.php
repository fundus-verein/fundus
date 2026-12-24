<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kontoauszug-Import (Fachkonzept 10.7, Schritt 1): Die Datei aus dem Online-Banking (camt.053)
 * wird eingelesen, jeder gebuchte Posten wird ein Kontoumsatz mit Herkunft „Import“.
 *
 *   kontoauszug        ein eingelesener Auszug: Konto, Zeitraum, Salden laut Bank und die
 *                      Datei im DMS (Dokumentart Kontoauszug). Unveränderlich.
 *   importschluessel   je Umsatz; daran erkennt Fundus einen schon eingelesenen Umsatz, wenn
 *                      derselbe Zeitraum noch einmal heruntergeladen wird (5.4.11 „Dublettenerkennung
 *                      über Bankreferenz“). Die Sperre steht in der Datenbank: UNIQUE je Geldkonto.
 *
 * Ein eingelesener Umsatz gehört immer zu einem Auszug, ein von Hand erfasster nie.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE kontoauszug (
                id               bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                geldkonto_id     bigint        NOT NULL REFERENCES geldkonto (id),
                dokument_id      bigint        NOT NULL REFERENCES dokument (id),
                kennung          text,         -- Auszugs-ID der Bank (Stmt/Id)
                auszugsnummer    text,         -- laufende Nummer der Bank (ElctrncSeqNb)
                von              date          NOT NULL,
                bis              date          NOT NULL,
                anfangssaldo     numeric(14,2),
                endsaldo         numeric(14,2),
                eingelesen_am    timestamptz   NOT NULL DEFAULT now(),
                CONSTRAINT kontoauszug_zeitraum CHECK (von <= bis)
            )
        SQL);
        Protokoll::fuehren('kontoauszug');
        // Ein Auszug ist eine Tatsache von außen und ändert sich nie (10.3).
        Rechte::anfuegen('kontoauszug');

        DB::statement(<<<'SQL'
            ALTER TABLE kontoumsatz
                ADD COLUMN kontoauszug_id   bigint REFERENCES kontoauszug (id),
                ADD COLUMN importschluessel text,
                ADD CONSTRAINT kontoumsatz_import_mit_auszug CHECK (
                    (herkunft = 'Import') = (kontoauszug_id IS NOT NULL AND importschluessel IS NOT NULL)
                    AND (herkunft = 'Import' OR (kontoauszug_id IS NULL AND importschluessel IS NULL))
                ),
                -- Derselbe Bankumsatz wird nie zweimal angelegt (10.7 Schritt 1)
                ADD CONSTRAINT kontoumsatz_einmal_eingelesen UNIQUE (geldkonto_id, importschluessel)
        SQL);
    }
};
