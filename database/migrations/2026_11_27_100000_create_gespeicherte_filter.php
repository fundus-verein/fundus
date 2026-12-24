<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gespeicherte Filter und regelbasierte Gruppen (Fachkonzept 6.4, 5.4.1).
 *
 *   gespeicherter_filter (+ _zustand)  Anker: Liste, für die der Filter gilt (vorerst nur „mitglieder“).
 *                                      Zustand: Bezeichnung, Beschreibung, Definition (jsonb mit festen
 *                                      Kriterien, siehe App\Mitglieder\Mitgliederfilter; kein SQL).
 *                                      Eine geänderte Regel gilt ab einem Datum, die alte bleibt im Verlauf.
 *   gruppe_zustand.filter_id           Regelbasierte Gruppe: Mitglieder werden zum Stichtag mit der Regel
 *                                      berechnet, die an diesem Tag galt; keine gespeicherte Zugehörigkeit.
 *
 * Gespeicherte Filter sind vereinsweit. Anlegen und ändern: „Freie Merkmale und Gruppen definieren“
 * (Rechtematrix 4.3), nutzen: wer die Liste sieht. Darum kein neues Recht.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->filter();
        $this->regelbasierteGruppen();
    }

    private function filter(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE gespeicherter_filter (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                liste       text        NOT NULL CHECK (liste IN ('mitglieder')),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE gespeicherter_filter_zustand (
                id                      bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                gespeicherter_filter_id bigint    NOT NULL REFERENCES gespeicherter_filter (id),
                gueltig                 daterange NOT NULL,
                bezeichnung             text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                beschreibung            text,
                definition              jsonb     NOT NULL CHECK (jsonb_typeof(definition) = 'object'),
                CONSTRAINT gespeicherter_filter_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT gespeicherter_filter_zustand_ohne_ueberschneidung UNIQUE (gespeicherter_filter_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT gespeicherter_filter_bezeichnung_eindeutig UNIQUE (bezeichnung, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('gespeicherter_filter');
        Protokoll::fuehren('gespeicherter_filter_zustand');
        Rechte::anfuegen('gespeicherter_filter');
        Rechte::schreiben('gespeicherter_filter_zustand');
    }

    private function regelbasierteGruppen(): void
    {
        // Rechte und Protokoll von gruppe_zustand gelten schon; die neue Spalte erbt sie.
        DB::statement('ALTER TABLE gruppe_zustand DROP CONSTRAINT gruppe_zustand_art_check');
        DB::statement(<<<'SQL'
            ALTER TABLE gruppe_zustand
                ADD COLUMN filter_id bigint REFERENCES gespeicherter_filter (id),
                ADD CONSTRAINT gruppe_zustand_art_check CHECK (art IN ('manuell', 'regelbasiert')),
                ADD CONSTRAINT gruppe_regel_nur_bei_regelbasiert CHECK ((art = 'regelbasiert') = (filter_id IS NOT NULL))
        SQL);

        // Die Art einer Gruppe ändert sich nie (sonst hingen gespeicherte Zugehörigkeiten an einer
        // Regel), und eine regelbasierte Gruppe hat keine gespeicherte Zugehörigkeit (5.4.1).
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION gruppe_art_fest() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM gruppe_zustand
                            WHERE gruppe_id = NEW.gruppe_id AND id <> NEW.id AND art <> NEW.art) THEN
                    RAISE EXCEPTION 'Die Art einer Gruppe (manuell oder regelbasiert) lässt sich nicht ändern.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER gruppe_art_fest
                BEFORE INSERT OR UPDATE OF art, gruppe_id ON gruppe_zustand
                FOR EACH ROW EXECUTE FUNCTION gruppe_art_fest();

            CREATE FUNCTION gruppenzugehoerigkeit_nur_manuell() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM gruppe_zustand WHERE gruppe_id = NEW.gruppe_id AND art = 'regelbasiert') THEN
                    RAISE EXCEPTION 'Eine regelbasierte Gruppe berechnet ihre Mitglieder; aufnehmen geht nur bei manuellen Gruppen.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER gruppenzugehoerigkeit_nur_manuell
                BEFORE INSERT OR UPDATE OF gruppe_id ON gruppenzugehoerigkeit
                FOR EACH ROW EXECUTE FUNCTION gruppenzugehoerigkeit_nur_manuell();
        SQL);
    }
};
