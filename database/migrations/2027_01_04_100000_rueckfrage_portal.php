<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Antragstellerzugang für Rückfragen (Fachkonzept 13.3, 13.5, 15.3): Stellt der Vorstand eine Rückfrage, bekommt die
 * antragstellende Person eine E-Mail mit einem persönlichen Link. Dort liest sie die Frage, antwortet und hängt
 * Anlagen an, auch als Nichtmitglied und ohne Konto.
 *
 *   rueckfrage_zugang          Zu welcher Rückfrage welcher Link an welche Adresse ging (nur der Hash des Links, die
 *                              Adresse als Nachweis, wohin die Frage zugestellt wurde). Ereignis: nur anfügen.
 *   rueckfrage_antwort         Neue Spalte `ueber_portal`: Die Antwort kam vom Antragsteller selbst, nicht von der
 *                              Verwaltung, die sie nach einem Anruf oder Brief erfasst.
 *   rueckfrage_antwort_anlage  Welche Dokumente (Anlagen) zu einer Antwort gehören. Die Dokumente liegen wie alle im
 *                              DMS-Kern; zusätzlich hängen sie als „Anlage zu“ am Antrag (`dokumentbezug.antrag_id`).
 *                              Ereignis: nur anfügen.
 *
 * Der Link gilt für genau eine Rückfrage und eine Antwort; danach zeigt er sie nur noch an. Hart in der Datenbank:
 * eine Zugangszeile je Rückfrage, Hash als 64 Hexzeichen, ein Dokument gehört zu höchstens einer Antwort.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE rueckfrage_zugang (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                rueckfrage_id bigint      NOT NULL UNIQUE REFERENCES rueckfrage (id),
                email         text        NOT NULL CHECK (btrim(email) <> '' AND email = lower(email)),
                -- SHA-256 des Links; der Link selbst steht nur in der E-Mail
                zugang_hash   text        NOT NULL UNIQUE CHECK (zugang_hash ~ '^[0-9a-f]{64}$'),
                gueltig_bis   timestamptz NOT NULL,
                versendet_am  timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT rueckfrage_zugang_gueltig_nach_versand CHECK (gueltig_bis > versendet_am)
            )
        SQL);
        Protokoll::fuehren('rueckfrage_zugang', 'id', ['zugang_hash']);
        Rechte::anfuegen('rueckfrage_zugang');

        DB::statement('ALTER TABLE rueckfrage_antwort ADD COLUMN ueber_portal boolean NOT NULL DEFAULT false');
        DB::statement('ALTER TABLE rueckfrage_antwort ADD CONSTRAINT rueckfrage_antwort_portal_ohne_benutzer CHECK (NOT ueber_portal OR erfasst_von IS NULL)');

        DB::statement(<<<'SQL'
            CREATE TABLE rueckfrage_antwort_anlage (
                id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                antwort_id  bigint NOT NULL REFERENCES rueckfrage_antwort (id),
                dokument_id bigint NOT NULL UNIQUE REFERENCES dokument (id)
            )
        SQL);
        // Die Anlagen einer Antwort werden mit der Antwort gelesen (Antragsakte, Antragstellerseite)
        DB::statement('CREATE INDEX rueckfrage_antwort_anlage_antwort_index ON rueckfrage_antwort_anlage (antwort_id)');
        Protokoll::fuehren('rueckfrage_antwort_anlage');
        Rechte::anfuegen('rueckfrage_antwort_anlage');
    }
};
