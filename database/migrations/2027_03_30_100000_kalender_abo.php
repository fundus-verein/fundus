<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Kalender-Abo (ICS) mit geheimem Link (Fachkonzept 14.2; 25.11.2026). Gespeichert ist nur der Hash des Schlüssels. */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE kalender_abo (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                user_id     bigint      NOT NULL REFERENCES users (id),
                umfang      text        NOT NULL CHECK (umfang IN ('portal', 'verwaltung')),
                token_hash  text        NOT NULL UNIQUE CHECK (token_hash ~ '^[0-9a-f]{64}$'),
                angelegt_am timestamptz NOT NULL DEFAULT now(),
                beendet_am  timestamptz
            );
            COMMENT ON TABLE kalender_abo IS 'Veranstaltungen: geheimer Link, über den ein Konto seine Termine als Kalender abonniert';
            CREATE UNIQUE INDEX kalender_abo_eines_je_konto ON kalender_abo (user_id, umfang) WHERE beendet_am IS NULL;
        SQL);
        Protokoll::fuehren('kalender_abo', geschuetzt: ['token_hash']);
        Rechte::fortfuehren('kalender_abo');
    }
};
