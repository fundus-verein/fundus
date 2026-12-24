<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Vereins-Export auf Anforderung (Fachkonzept 18.4 a). Ohne zweite Person (25.11.2026); dafür hält diese Tabelle
 * fest, wer wann welche Auswahl angefordert und geladen hat. Das Kennwort des ZIP wird nirgends gespeichert.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE vereinsexport_anforderung (
                id               bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                angefordert_von  bigint      NOT NULL REFERENCES users (id),
                angefordert_am   timestamptz NOT NULL DEFAULT now(),
                bereiche         jsonb       NOT NULL CHECK (jsonb_typeof(bereiche) = 'array'),
                jahre            jsonb       NOT NULL CHECK (jsonb_typeof(jahre) = 'array'),
                mit_dokumenten   boolean     NOT NULL,
                zweck            text        NOT NULL CHECK (btrim(zweck) <> ''),
                status           text        NOT NULL DEFAULT 'laeuft' CHECK (status IN ('laeuft', 'fertig', 'fehlgeschlagen', 'abgelaufen')),
                dateiname        text,
                groesse          bigint,
                sha256           text,
                gueltig_bis      timestamptz,
                fehler           text,
                zuletzt_geladen_am timestamptz,
                geladen          integer     NOT NULL DEFAULT 0,
                CONSTRAINT vereinsexport_anforderung_fertig CHECK (status <> 'fertig' OR (dateiname IS NOT NULL AND sha256 IS NOT NULL AND gueltig_bis IS NOT NULL))
            );
            COMMENT ON TABLE vereinsexport_anforderung IS 'Verwaltung: Vereins-Export auf Anforderung, wer, wann, welche Auswahl';
        SQL);
        Protokoll::fuehren('vereinsexport_anforderung');
        Rechte::fortfuehren('vereinsexport_anforderung');
    }
};
