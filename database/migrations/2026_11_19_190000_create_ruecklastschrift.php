<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rücklastschriften (Fachkonzept 8.4).
 *
 *   ruecklastschrift   je zurückgegebener Lastschriftposition: Rückgabegrund (SEPA-Code und
 *                      Klartext), Tag, die Rückbuchung auf dem Konto (falls schon erfasst), ob das
 *                      Mandat gesperrt wurde, und die Aufhebung der Zahlung, durch die die
 *                      Forderung wieder offen ist.
 *
 * Erfasst wird nur, was gutgeschrieben war: Die Zahlung der Position wird mit Grund aufgehoben
 * (E-34), die Position hält ihre Forderung nicht mehr (lastschriftposition_bindet), und die
 * Forderung kann geklärt und erneut eingezogen werden. Unveränderlich, Rechte nur anfügen.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE ruecklastschrift (
                id                     bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                lastschriftposition_id bigint      NOT NULL UNIQUE REFERENCES lastschriftposition (id),
                zahlung_aufhebung_id   bigint      NOT NULL UNIQUE REFERENCES zahlung_aufhebung (id),
                grund_code             text        NOT NULL CHECK (grund_code ~ '^[A-Z]{2}[0-9]{2}$'),
                grund                  text        NOT NULL CHECK (btrim(grund) <> ''),
                rueckgabetag           date        NOT NULL,
                kontoumsatz_id         bigint      UNIQUE REFERENCES kontoumsatz (id),
                mandat_gesperrt        boolean     NOT NULL,
                bemerkung              text,
                erfasst_von            bigint      NOT NULL REFERENCES users (id),
                erfasst_am             timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::unprepared(<<<'SQL'
            -- Die Aufhebung gehört zur Zahlung genau dieser Position; die Rückbuchung ist eine Abbuchung
            CREATE FUNCTION ruecklastschrift_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT FROM zahlung_aufhebung a JOIN zahlung z ON z.id = a.zahlung_id
                                WHERE a.id = NEW.zahlung_aufhebung_id AND z.lastschriftposition_id = NEW.lastschriftposition_id) THEN
                    RAISE EXCEPTION 'Die Rücklastschrift hebt die Zahlung ihrer eigenen Position auf.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.kontoumsatz_id IS NOT NULL AND (SELECT betrag FROM kontoumsatz WHERE id = NEW.kontoumsatz_id) >= 0 THEN
                    RAISE EXCEPTION 'Eine Rückbuchung ist eine Abbuchung vom Vereinskonto.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER ruecklastschrift_pruefen
                BEFORE INSERT ON ruecklastschrift
                FOR EACH ROW EXECUTE FUNCTION ruecklastschrift_pruefen();
        SQL);

        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON ruecklastschrift FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        Protokoll::fuehren('ruecklastschrift');
        Rechte::anfuegen('ruecklastschrift');
    }
};
