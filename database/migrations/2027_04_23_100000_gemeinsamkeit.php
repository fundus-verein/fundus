<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * „So lassen“ für Gruppen mit gleicher E-Mail-Adresse oder gleicher IBAN (Fachkonzept 6.4; 30.11.2026, Stammdatenpflege).
 *
 * Eine Familie mit einer gemeinsamen Adresse oder einem gemeinsamen Konto ist normal. Wer das geprüft hat, blendet die Gruppe
 * aus. Gespeichert ist nicht die Adresse oder IBAN selbst, sondern ihr Suchwert (HMAC wie bankverbindung_zustand.iban_suchwert,
 * App\Support\Suchwert), dazu die Partner, die damals dazugehörten. Kommt ein weiterer Partner dazu, erscheint die Gruppe
 * wieder. Unveränderlich bis auf das einmalige „Wieder zeigen“ (aufgehoben_am, E-37).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE gemeinsamkeit (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art             text        NOT NULL CHECK (art IN ('email', 'iban')),
                suchwert        text        NOT NULL CHECK (suchwert ~ '^[0-9a-f]{64}$'),
                partner_ids     bigint[]    NOT NULL CHECK (cardinality(partner_ids) >= 2),
                entschieden_von bigint      NOT NULL REFERENCES users (id),
                entschieden_am  timestamptz NOT NULL DEFAULT now(),
                aufgehoben_am   timestamptz,
                aufgehoben_von  bigint      REFERENCES users (id),
                CONSTRAINT gemeinsamkeit_aufhebung CHECK ((aufgehoben_am IS NULL) = (aufgehoben_von IS NULL))
            );
            COMMENT ON TABLE gemeinsamkeit IS 'Mitglieder: Gruppen mit gleicher E-Mail-Adresse oder IBAN, die als in Ordnung geprüft sind („So lassen“)';
        SQL);
        Protokoll::fuehren('gemeinsamkeit', geschuetzt: ['suchwert']);
        Rechte::anfuegen('gemeinsamkeit');
        Abschluss::spalten('gemeinsamkeit', ['aufgehoben_am', 'aufgehoben_von']);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE gemeinsamkeit');
    }
};
