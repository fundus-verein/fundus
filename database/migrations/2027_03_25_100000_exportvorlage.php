<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Persönliche Exportvorlagen für Listen (Fachkonzept 5.4.10, 18.3). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE exportvorlage (
                id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                user_id     bigint NOT NULL REFERENCES users (id),
                liste       text   NOT NULL CHECK (btrim(liste) <> ''),
                bezeichnung text   NOT NULL CHECK (btrim(bezeichnung) <> ''),
                spalten     jsonb  NOT NULL CHECK (jsonb_typeof(spalten) = 'array'),
                CONSTRAINT exportvorlage_eindeutig UNIQUE (user_id, liste, bezeichnung)
            );
            COMMENT ON TABLE exportvorlage IS 'Verwaltung: gemerkte Spaltenauswahl je Liste und Konto für den Export';
        SQL);
        Protokoll::fuehren('exportvorlage');
        Rechte::schreiben('exportvorlage');
    }
};
