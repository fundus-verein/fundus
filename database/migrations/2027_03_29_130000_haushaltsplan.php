<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Haushaltsplan mit Versionen und Planansätzen (Fachkonzept 5.4.11, 10.12, I25). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE haushaltsplan (
                id                bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                geschaeftsjahr_id bigint      NOT NULL REFERENCES geschaeftsjahr (id),
                version           int         NOT NULL CHECK (version > 0),
                bemerkung         text        CHECK (btrim(bemerkung) <> ''),
                angelegt_am       timestamptz NOT NULL DEFAULT now(),
                angelegt_von      bigint      NOT NULL REFERENCES users (id),
                status            text        NOT NULL DEFAULT 'entwurf' CHECK (status IN ('entwurf', 'beschlossen', 'ersetzt', 'verworfen')),
                beschluss_id      bigint      REFERENCES beschluss (id),
                beschlossen_am    timestamptz,
                beschlossen_von   bigint      REFERENCES users (id),
                CONSTRAINT haushaltsplan_version_einmal UNIQUE (geschaeftsjahr_id, version),
                CONSTRAINT haushaltsplan_beschluss CHECK ((status IN ('beschlossen', 'ersetzt')) = (beschluss_id IS NOT NULL)
                    AND (beschluss_id IS NULL) = (beschlossen_am IS NULL) AND (beschluss_id IS NULL) = (beschlossen_von IS NULL))
            );
            COMMENT ON TABLE haushaltsplan IS 'Kassenbuch: Haushaltsplan eines Geschäftsjahres je Version';
            -- I25: höchstens eine beschlossene, nicht ersetzte Version; und nur ein Entwurf
            CREATE UNIQUE INDEX haushaltsplan_ein_geltender ON haushaltsplan (geschaeftsjahr_id) WHERE status = 'beschlossen';
            CREATE UNIQUE INDEX haushaltsplan_ein_entwurf ON haushaltsplan (geschaeftsjahr_id) WHERE status = 'entwurf';

            CREATE TABLE haushaltsplan_ansatz (
                id                   bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                haushaltsplan_id     bigint NOT NULL REFERENCES haushaltsplan (id),
                buchungskategorie_id bigint REFERENCES buchungskategorie (id),
                projekt_id           bigint REFERENCES projekt (id),
                einnahmen            betrag NOT NULL DEFAULT 0 CHECK (einnahmen >= 0),
                ausgaben             betrag NOT NULL DEFAULT 0 CHECK (ausgaben >= 0),
                foerdervolumen       boolean NOT NULL DEFAULT false,
                bemerkung            text CHECK (btrim(bemerkung) <> ''),
                CONSTRAINT haushaltsplan_ansatz_wofuer CHECK (num_nonnulls(buchungskategorie_id, projekt_id) > 0),
                CONSTRAINT haushaltsplan_ansatz_einmal UNIQUE NULLS NOT DISTINCT (haushaltsplan_id, buchungskategorie_id, projekt_id)
            );
            COMMENT ON TABLE haushaltsplan_ansatz IS 'Kassenbuch: Planbetrag je Kategorie und/oder Projekt einer Haushaltsplan-Version';
            CREATE UNIQUE INDEX haushaltsplan_ansatz_ein_foerdervolumen ON haushaltsplan_ansatz (haushaltsplan_id) WHERE foerdervolumen;

            CREATE FUNCTION haushaltsplan_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.geschaeftsjahr_id <> OLD.geschaeftsjahr_id OR NEW.version <> OLD.version OR NEW.angelegt_von <> OLD.angelegt_von OR NEW.angelegt_am <> OLD.angelegt_am
                   OR (OLD.beschluss_id IS NOT NULL AND (NEW.beschluss_id, NEW.beschlossen_am, NEW.beschlossen_von, NEW.bemerkung) IS DISTINCT FROM (OLD.beschluss_id, OLD.beschlossen_am, OLD.beschlossen_von, OLD.bemerkung))
                   OR (OLD.status, NEW.status) NOT IN (('entwurf', 'entwurf'), ('entwurf', 'beschlossen'), ('entwurf', 'verworfen'), ('beschlossen', 'ersetzt')) THEN
                    RAISE EXCEPTION 'Ein beschlossener oder verworfener Haushaltsplan bleibt, wie er ist; ein Nachtrag ist eine neue Version (10.12).';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER haushaltsplan_pruefen BEFORE UPDATE ON haushaltsplan FOR EACH ROW EXECUTE FUNCTION haushaltsplan_pruefen();

            CREATE FUNCTION haushaltsplan_ansatz_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE plan bigint := CASE WHEN TG_OP = 'DELETE' THEN OLD.haushaltsplan_id ELSE NEW.haushaltsplan_id END;
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.haushaltsplan_id <> OLD.haushaltsplan_id THEN
                    RAISE EXCEPTION 'Ein Planansatz wechselt die Version nicht.';
                END IF;
                IF (SELECT status FROM haushaltsplan WHERE id = plan FOR UPDATE) <> 'entwurf' THEN
                    RAISE EXCEPTION 'Planansätze ändern sich nur im Entwurf (10.12).';
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END
            $$;
            CREATE TRIGGER haushaltsplan_ansatz_pruefen BEFORE INSERT OR UPDATE OR DELETE ON haushaltsplan_ansatz FOR EACH ROW EXECUTE FUNCTION haushaltsplan_ansatz_pruefen();
        SQL);
        Protokoll::fuehren('haushaltsplan');
        Protokoll::fuehren('haushaltsplan_ansatz');
        Rechte::fortfuehren('haushaltsplan');
        Rechte::schreiben('haushaltsplan_ansatz');
    }
};
