<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mitgliederversammlung vorbereiten (Fachkonzept 14.1, 5.4.9, I71): Versammlung, Tagesordnung und
 * Teilnehmerliste. Abstimmungsergebnisse, Vollmachten und Protokoll folgen mit dem nächsten Baustein.
 *
 * Ablauf einer Versammlung:
 *
 *   geplant       Termin, Ort, Form und Tagesordnung werden vorbereitet und dürfen sich ändern.
 *   eingeladen    Die Einladung ist freigegeben (verknüpft mit einer Aussendung, die den Versand je Mitglied
 *                 nachweist). Was in der Einladung stand, ändert sich nicht mehr: Termin, Ort, Form,
 *                 Zugangsweg, Stichtag, Frist und Tagesordnung. Eine Änderung wäre eine neue Einladung.
 *   durchgefuehrt Die Versammlung hat stattgefunden; nur noch die Anwesenheit der Teilnehmerliste ist
 *                 bis dahin vermerkt, danach bleibt alles, wie es war.
 *
 * Hart in der Datenbank (nie nur in PHP):
 *  - Der Statusverlauf geht nur vorwärts und hat Pflichtangaben je Stufe (CHECK, Trigger).
 *  - Nach der Einladung ändert sich ihr Inhalt nicht mehr; die Tagesordnung ändert sich nur vor der Einladung.
 *  - Die Teilnehmerliste ist eine Momentaufnahme: Wer stimmberechtigt war und warum, ändert sich nie;
 *    nach der Versammlung ändert sich nichts mehr.
 *  - Eine Person steht je Versammlung höchstens einmal auf der Liste (I71: eine eigene Stimme).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE versammlung (
                id                   bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art                  text        NOT NULL CHECK (art IN ('ordentlich', 'ausserordentlich')),
                datum                date        NOT NULL,
                beginn               time        NOT NULL,
                ort                  text        NOT NULL CHECK (btrim(ort) <> ''),
                -- Präsenz, hybrid (§ 32 Abs. 2 BGB: auch Online-Teilnehmer müssen abstimmen können) oder virtuell
                form                 text        NOT NULL DEFAULT 'praesenz' CHECK (form IN ('praesenz', 'hybrid', 'virtuell')),
                zugangsweg           text        CHECK (zugangsweg IS NULL OR btrim(zugangsweg) <> ''),
                -- Wer zu diesem Tag Mitglied mit Stimmrecht ist, steht auf der Teilnehmerliste
                stichtag_stimmrecht  date        NOT NULL,
                status               text        NOT NULL DEFAULT 'geplant' CHECK (status IN ('geplant', 'eingeladen', 'durchgefuehrt')),
                -- bei der Einladung festgehalten: die Frist, gegen die geprüft wurde (Vereinsparameter ändern sich später)
                einladungsfrist_tage integer     CHECK (einladungsfrist_tage > 0),
                einladungsfrist_beginn text      CHECK (einladungsfrist_beginn IN ('absendung', 'zugang')),
                aussendung_id        bigint      UNIQUE REFERENCES aussendung (id),
                eingeladen_am        timestamptz,
                eingeladen_von       bigint      REFERENCES users (id),
                durchgefuehrt_am     timestamptz,
                CONSTRAINT versammlung_stichtag_vor_termin CHECK (stichtag_stimmrecht <= datum),
                CONSTRAINT versammlung_einladung_komplett CHECK (
                    (status = 'geplant') = (aussendung_id IS NULL AND eingeladen_am IS NULL AND eingeladen_von IS NULL
                                            AND einladungsfrist_tage IS NULL AND einladungsfrist_beginn IS NULL)),
                -- Der Zugangsweg gehört bei hybrider oder virtueller Teilnahme in die Einladung (14.1)
                CONSTRAINT versammlung_zugangsweg_bei_online CHECK (status = 'geplant' OR form = 'praesenz' OR zugangsweg IS NOT NULL),
                CONSTRAINT versammlung_durchgefuehrt_mit_zeit CHECK ((status = 'durchgefuehrt') = (durchgefuehrt_am IS NOT NULL))
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE versammlung_top (
                id             bigint  GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                versammlung_id bigint  NOT NULL REFERENCES versammlung (id),
                nummer         integer NOT NULL CHECK (nummer > 0),
                titel          text    NOT NULL CHECK (btrim(titel) <> ''),
                beschreibung   text    CHECK (beschreibung IS NULL OR btrim(beschreibung) <> ''),
                UNIQUE (versammlung_id, nummer)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE versammlung_teilnahme (
                id               bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                versammlung_id   bigint      NOT NULL REFERENCES versammlung (id),
                partner_id       bigint      NOT NULL REFERENCES partner (id),
                -- Momentaufnahme zum Stichtag: hat die Person eine eigene Stimme, und aus welchem Grund
                stimmberechtigt  boolean     NOT NULL,
                grund            text        NOT NULL CHECK (btrim(grund) <> ''),
                angemeldet_am    timestamptz,
                anwesenheit      text        CHECK (anwesenheit IN ('praesenz', 'online')),
                vermerkt_von     bigint      REFERENCES users (id),
                UNIQUE (versammlung_id, partner_id)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION versammlung_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF OLD.status <> 'geplant' THEN
                        RAISE EXCEPTION 'Eine Versammlung, zu der eingeladen wurde, wird nie gelöscht (Fachkonzept 14.1).';
                    END IF;
                    RETURN OLD;
                END IF;

                IF NEW.status IS DISTINCT FROM OLD.status AND NOT (
                       (OLD.status = 'geplant' AND NEW.status = 'eingeladen')
                    OR (OLD.status = 'eingeladen' AND NEW.status = 'durchgefuehrt')) THEN
                    RAISE EXCEPTION 'Eine Versammlung geht von „%“ nicht nach „%“.', OLD.status, NEW.status;
                END IF;
                IF OLD.status = 'durchgefuehrt' THEN
                    RAISE EXCEPTION 'Eine durchgeführte Versammlung wird nicht mehr geändert.';
                END IF;
                -- Was in der Einladung stand, bleibt (die Teilnehmer haben sich darauf verlassen)
                IF OLD.status = 'eingeladen' AND (NEW.art IS DISTINCT FROM OLD.art OR NEW.datum IS DISTINCT FROM OLD.datum
                   OR NEW.beginn IS DISTINCT FROM OLD.beginn OR NEW.ort IS DISTINCT FROM OLD.ort OR NEW.form IS DISTINCT FROM OLD.form
                   OR NEW.zugangsweg IS DISTINCT FROM OLD.zugangsweg OR NEW.stichtag_stimmrecht IS DISTINCT FROM OLD.stichtag_stimmrecht
                   OR NEW.aussendung_id IS DISTINCT FROM OLD.aussendung_id OR NEW.eingeladen_am IS DISTINCT FROM OLD.eingeladen_am
                   OR NEW.eingeladen_von IS DISTINCT FROM OLD.eingeladen_von
                   OR NEW.einladungsfrist_tage IS DISTINCT FROM OLD.einladungsfrist_tage
                   OR NEW.einladungsfrist_beginn IS DISTINCT FROM OLD.einladungsfrist_beginn) THEN
                    RAISE EXCEPTION 'Nach der Einladung ändert sich ihr Inhalt nicht mehr; eine Änderung braucht eine neue Einladung.';
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER versammlung_pruefen BEFORE UPDATE OR DELETE ON versammlung
                       FOR EACH ROW EXECUTE FUNCTION versammlung_pruefen()');

        DB::statement(<<<'SQL'
            CREATE FUNCTION versammlung_top_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                v bigint := CASE WHEN TG_OP = 'INSERT' THEN NEW.versammlung_id ELSE OLD.versammlung_id END;
            BEGIN
                IF (SELECT status FROM versammlung WHERE id = v) <> 'geplant' THEN
                    RAISE EXCEPTION 'Die Tagesordnung ändert sich nach der Einladung nicht mehr.';
                END IF;
                IF TG_OP = 'UPDATE' AND NEW.versammlung_id IS DISTINCT FROM OLD.versammlung_id THEN
                    RAISE EXCEPTION 'Ein Tagesordnungspunkt wechselt nicht in eine andere Versammlung.';
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER versammlung_top_pruefen BEFORE INSERT OR UPDATE OR DELETE ON versammlung_top
                       FOR EACH ROW EXECUTE FUNCTION versammlung_top_pruefen()');

        DB::statement(<<<'SQL'
            CREATE FUNCTION versammlung_teilnahme_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                v bigint := CASE WHEN TG_OP = 'INSERT' THEN NEW.versammlung_id ELSE OLD.versammlung_id END;
            BEGIN
                IF (SELECT status FROM versammlung WHERE id = v) = 'durchgefuehrt' THEN
                    RAISE EXCEPTION 'Die Teilnehmerliste einer durchgeführten Versammlung ändert sich nicht mehr.';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    RETURN NEW;
                END IF;
                IF TG_OP = 'DELETE' THEN
                    IF OLD.stimmberechtigt THEN
                        RAISE EXCEPTION 'Eine stimmberechtigte Person bleibt auf der Liste (Momentaufnahme zum Stichtag).';
                    END IF;
                    RETURN OLD;
                END IF;
                IF NEW.versammlung_id IS DISTINCT FROM OLD.versammlung_id OR NEW.partner_id IS DISTINCT FROM OLD.partner_id
                   OR NEW.stimmberechtigt IS DISTINCT FROM OLD.stimmberechtigt OR NEW.grund IS DISTINCT FROM OLD.grund THEN
                    RAISE EXCEPTION 'Stimmrecht und Grund stehen als Momentaufnahme fest und ändern sich nicht.';
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER versammlung_teilnahme_pruefen BEFORE INSERT OR UPDATE OR DELETE ON versammlung_teilnahme
                       FOR EACH ROW EXECUTE FUNCTION versammlung_teilnahme_pruefen()');

        // Bewusst keine Indizes außer denen der Eindeutigkeit: wenige Versammlungen, einige Hundert Zeilen je Liste
        // (datenmodell.md › Indizes).
        foreach (['versammlung', 'versammlung_top', 'versammlung_teilnahme'] as $tabelle) {
            Protokoll::fuehren($tabelle);
            Rechte::schreiben($tabelle);
        }
    }
};
