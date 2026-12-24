<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Themen, Aufgaben und Sitzungen des Vorstands (Fachkonzept 12.2, 5.4.6). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE thema (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                titel         text        NOT NULL CHECK (btrim(titel) <> ''),
                beschreibung  text        CHECK (btrim(beschreibung) <> ''),
                antrag_id     bigint      REFERENCES antrag (id),
                angelegt_am   timestamptz NOT NULL DEFAULT now(),
                angelegt_von  bigint      NOT NULL REFERENCES users (id),
                geschlossen_am timestamptz,
                geschlossen_von bigint    REFERENCES users (id),
                ergebnis      text        CHECK (btrim(ergebnis) <> ''),
                CONSTRAINT thema_geschlossen CHECK ((geschlossen_am IS NULL) = (geschlossen_von IS NULL) AND (ergebnis IS NULL OR geschlossen_am IS NOT NULL))
            );
            COMMENT ON TABLE thema IS 'Vorstand: internes Thema zur Diskussion';
            CREATE TABLE thema_beitrag (
                id           bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                thema_id     bigint      NOT NULL REFERENCES thema (id),
                text         text        NOT NULL CHECK (btrim(text) <> ''),
                dokument_id  bigint      REFERENCES dokument (id),
                verfasst_am  timestamptz NOT NULL DEFAULT now(),
                verfasst_von bigint      NOT NULL REFERENCES users (id)
            );
            COMMENT ON TABLE thema_beitrag IS 'Vorstand: Beitrag zu einem Thema, unveränderlich';
            CREATE INDEX thema_beitrag_thema_index ON thema_beitrag (thema_id);

            CREATE TABLE sitzung (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                gremium_id    bigint      NOT NULL REFERENCES gremium (id),
                beginn        timestamp(0) NOT NULL,
                ort           text        NOT NULL CHECK (btrim(ort) <> ''),
                angelegt_am   timestamptz NOT NULL DEFAULT now(),
                angelegt_von  bigint      NOT NULL REFERENCES users (id),
                abgesagt_grund text       CHECK (btrim(abgesagt_grund) <> ''),
                protokoll     text        CHECK (btrim(protokoll) <> ''),
                abgeschlossen_am timestamptz,
                abgeschlossen_von bigint  REFERENCES users (id),
                CONSTRAINT sitzung_abschluss CHECK ((abgeschlossen_am IS NULL) = (abgeschlossen_von IS NULL) AND (abgeschlossen_am IS NULL OR (protokoll IS NOT NULL AND abgesagt_grund IS NULL)))
            );
            COMMENT ON TABLE sitzung IS 'Vorstand: Sitzung eines Gremiums mit Protokoll';
            CREATE TABLE sitzung_punkt (
                id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                sitzung_id   bigint NOT NULL REFERENCES sitzung (id),
                nummer       int    NOT NULL CHECK (nummer > 0),
                titel        text   NOT NULL CHECK (btrim(titel) <> ''),
                thema_id     bigint REFERENCES thema (id),
                antrag_id    bigint REFERENCES antrag (id),
                niederschrift text  CHECK (btrim(niederschrift) <> ''),
                beschluss_id bigint REFERENCES beschluss (id),
                CONSTRAINT sitzung_punkt_nummer UNIQUE (sitzung_id, nummer) DEFERRABLE INITIALLY DEFERRED
            );
            COMMENT ON TABLE sitzung_punkt IS 'Vorstand: Tagesordnungspunkt einer Sitzung';
            CREATE TABLE sitzung_teilnahme (
                sitzung_id bigint NOT NULL REFERENCES sitzung (id),
                partner_id bigint NOT NULL REFERENCES partner (id),
                status     text   NOT NULL CHECK (status IN ('anwesend', 'entschuldigt', 'fehlt', 'gast')),
                PRIMARY KEY (sitzung_id, partner_id)
            );
            COMMENT ON TABLE sitzung_teilnahme IS 'Vorstand: Anwesenheit bei einer Sitzung';

            CREATE TABLE aufgabe (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                titel         text        NOT NULL CHECK (btrim(titel) <> ''),
                beschreibung  text        CHECK (btrim(beschreibung) <> ''),
                verantwortlich bigint     NOT NULL REFERENCES users (id),
                termin        date,
                status        text        NOT NULL DEFAULT 'offen' CHECK (status IN ('offen', 'erledigt', 'entfallen')),
                thema_id      bigint      REFERENCES thema (id),
                beschluss_id  bigint      REFERENCES beschluss (id),
                antrag_id     bigint      REFERENCES antrag (id),
                sitzung_id    bigint      REFERENCES sitzung (id),
                angelegt_am   timestamptz NOT NULL DEFAULT now(),
                angelegt_von  bigint      NOT NULL REFERENCES users (id)
            );
            COMMENT ON TABLE aufgabe IS 'Vorstand: Aufgabe mit Verantwortlichem und Termin';

            CREATE FUNCTION sitzung_fest() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE sitzung_nr bigint := CASE WHEN TG_TABLE_NAME = 'sitzung' THEN (to_jsonb(OLD)->>'id')::bigint ELSE coalesce((CASE WHEN TG_OP = 'DELETE' THEN to_jsonb(OLD) ELSE to_jsonb(NEW) END)->>'sitzung_id', '0')::bigint END;
            BEGIN
                IF (SELECT abgeschlossen_am FROM sitzung WHERE id = sitzung_nr) IS NOT NULL THEN
                    RAISE EXCEPTION 'Das Protokoll dieser Sitzung ist abgeschlossen; es ändert sich nicht mehr.';
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END
            $$;
            CREATE TRIGGER sitzung_fest BEFORE UPDATE ON sitzung FOR EACH ROW EXECUTE FUNCTION sitzung_fest();
            CREATE TRIGGER sitzung_fest BEFORE INSERT OR UPDATE OR DELETE ON sitzung_punkt FOR EACH ROW EXECUTE FUNCTION sitzung_fest();
            CREATE TRIGGER sitzung_fest BEFORE INSERT OR UPDATE OR DELETE ON sitzung_teilnahme FOR EACH ROW EXECUTE FUNCTION sitzung_fest();
        SQL);
        Abschluss::spalten('thema', ['geschlossen_am', 'geschlossen_von', 'ergebnis']);
        foreach (['thema', 'thema_beitrag', 'sitzung', 'sitzung_punkt', 'aufgabe'] as $tabelle) {
            Protokoll::fuehren($tabelle);
        }
        Protokoll::fuehren('sitzung_teilnahme', 'sitzung_id');
        Rechte::anfuegen('thema', 'thema_beitrag');
        Rechte::fortfuehren('sitzung', 'aufgabe');
        Rechte::schreiben('sitzung_punkt', 'sitzung_teilnahme');
    }
};
