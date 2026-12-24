<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Verarbeitungssperre am Partner (Fachkonzept 5.4.10, 17.3; Art. 18 und 21 DSGVO): Zeitreihe je Partner.
 *
 *   alles          Daten bleiben gespeichert, erscheinen aber nicht mehr in Listen, Suche und freiwilligen Aussendungen
 *   kommunikation  nur keine freiwilligen Aussendungen (Widerspruch gegen Werbung)
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE partner_verarbeitungssperre (
                id                    bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id            bigint    NOT NULL REFERENCES partner (id),
                gueltig               daterange NOT NULL,
                umfang                text      NOT NULL CHECK (umfang IN ('alles', 'kommunikation')),
                grund                 text      NOT NULL CHECK (grund IN ('einschraenkung', 'widerspruch', 'aufbewahrung')),
                betroffenenanfrage_id bigint    REFERENCES betroffenenanfrage (id),
                CONSTRAINT partner_verarbeitungssperre_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT partner_verarbeitungssperre_ohne_ueberschneidung UNIQUE (partner_id, gueltig WITHOUT OVERLAPS)
            );
            COMMENT ON TABLE partner_verarbeitungssperre IS 'Mitglieder: Verarbeitungssperre je Person (Art. 18 und 21 DSGVO)';
        SQL);
        Protokoll::fuehren('partner_verarbeitungssperre');
        Rechte::schreiben('partner_verarbeitungssperre');
    }
};
