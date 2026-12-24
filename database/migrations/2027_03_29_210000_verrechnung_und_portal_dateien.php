<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Verrechnungsbuchung zur Sach- und Aufwandsspende (Fachkonzept 9.1, 10.3); PDF-Dateien im Portal (15.2, 25.11.2026). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE spende_verrechnung (
                buchung_id bigint NOT NULL PRIMARY KEY REFERENCES buchung (id),
                spende_id  bigint NOT NULL REFERENCES spende (id)
            );
            COMMENT ON TABLE spende_verrechnung IS 'Spenden: Verrechnungsbuchung ohne Geldfluss zu einer Sach- oder Aufwandsspende';
            CREATE INDEX spende_verrechnung_spende ON spende_verrechnung (spende_id);

            CREATE TABLE portal_datei (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                dokument_id   bigint      NOT NULL REFERENCES dokument (id),
                titel         text        NOT NULL CHECK (btrim(titel) <> ''),
                beschreibung  text        CHECK (btrim(beschreibung) <> ''),
                nur_mitglieder boolean    NOT NULL DEFAULT true,
                sichtbar      daterange   NOT NULL CHECK (NOT lower_inf(sichtbar)),
                angelegt_am   timestamptz NOT NULL DEFAULT now(),
                angelegt_von  bigint      NOT NULL REFERENCES users (id)
            );
            COMMENT ON TABLE portal_datei IS 'Portal: PDF-Datei, die Angemeldete im Mitgliederportal herunterladen können';
        SQL);
        Protokoll::fuehren('spende_verrechnung', 'buchung_id');
        Protokoll::fuehren('portal_datei');
        Rechte::verknuepfen('spende_verrechnung');
        Rechte::fortfuehren('portal_datei');
    }
};
