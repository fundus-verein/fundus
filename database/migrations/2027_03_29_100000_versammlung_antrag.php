<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Anträge von Mitgliedern zur Mitgliederversammlung mit Einreichungsfrist (Fachkonzept 14.1). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE versammlung_antrag (
                id             bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                versammlung_id bigint      NOT NULL REFERENCES versammlung (id),
                partner_id     bigint      NOT NULL REFERENCES partner (id),
                titel          text        NOT NULL CHECK (btrim(titel) <> ''),
                wortlaut       text        NOT NULL CHECK (btrim(wortlaut) <> ''),
                eingang_am     date        NOT NULL,
                frist_bis      date        NOT NULL,
                status         text        NOT NULL DEFAULT 'offen' CHECK (status IN ('offen', 'zugelassen', 'abgelehnt')),
                begruendung    text        CHECK (btrim(begruendung) <> ''),
                entschieden_am timestamptz,
                entschieden_von bigint     REFERENCES users (id),
                erfasst_am     timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT versammlung_antrag_entschieden CHECK ((status = 'offen') = (entschieden_am IS NULL)),
                -- Ablehnen und verspätet zulassen nur mit Begründung
                CONSTRAINT versammlung_antrag_begruendet CHECK (status = 'offen' OR (status = 'zugelassen' AND eingang_am <= frist_bis) OR begruendung IS NOT NULL)
            );
            COMMENT ON TABLE versammlung_antrag IS 'Vorstand: Anträge von Mitgliedern zur Mitgliederversammlung';
            CREATE INDEX versammlung_antrag_versammlung_index ON versammlung_antrag (versammlung_id);
        SQL);
        Protokoll::fuehren('versammlung_antrag');
        Rechte::fortfuehren('versammlung_antrag');
    }
};
