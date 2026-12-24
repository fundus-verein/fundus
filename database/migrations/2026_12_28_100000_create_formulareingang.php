<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Öffentliche Formulare (Fachkonzept 15.1, 15.4, 11.6, 13.3): Was jemand ohne Konto einreicht, landet
 * hier. Ein Eingang ändert nie selbst Fachdaten; erst ein Mensch übernimmt ihn (zum Beispiel als Antrag).
 *
 * Ablauf eines Eingangs:
 *
 *   unbestaetigt  Der Absender hat das Formular abgeschickt, aber seine E-Mail-Adresse noch nicht
 *                 bestätigt. Es ist noch kein Eingang beim Verein (kein Dokument, nichts auf dem Tisch).
 *                 Solche Zeilen werden nach Ablauf der Frist gelöscht (Datensparsamkeit, 15.4).
 *   bestaetigt    Der Absender hat den Link angeklickt. Fundus hat die Angaben als unveränderliches
 *                 Dokument abgelegt (Systemdokument im Posteingang, Eingangsweg „Portal“).
 *   uebernommen   Ein Mensch hat daraus einen Antrag gemacht. Die Angaben stehen jetzt im Dokument und
 *                 im Antrag; die Kopie in `angaben` wird gelöscht, damit sie nicht doppelt liegt.
 *   abgelehnt     Ein Mensch hat den Eingang abgelehnt (Spam, Irrtum, nicht zuständig), mit Grund.
 *                 Auch dann bleibt nur das Dokument; `angaben` wird gelöscht.
 *
 * Hart in der Datenbank (nie nur in PHP):
 *  - Der Statusverlauf geht nur vorwärts und hat die Pflichtangaben je Stufe (CHECK).
 *  - Was der Absender eingereicht hat (Art, Adresse, Angaben, Fassung), ändert sich nie; die Angaben
 *    werden nur beim Abschluss gelöscht.
 *  - Ein bestätigter Eingang wird nie gelöscht, nur ein unbestätigter (Aufräumen).
 *  - `angaben` und `bestaetigung_hash` stehen nicht im Änderungsprotokoll: Das Protokoll ist
 *    unveränderlich und dürfte die Angaben nie wieder hergeben.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE formulareingang (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art                text        NOT NULL CHECK (art IN ('foerderantrag')),
                -- Adresse des Absenders, kleingeschrieben; an sie ging der Bestätigungslink
                email              text        NOT NULL CHECK (btrim(email) <> '' AND email = lower(email)),
                -- Fassung des Formulars bei Eingang (Fachkonzept 12.5, 13.2); der Antrag merkt sie sich
                formularfassung    text        NOT NULL CHECK (btrim(formularfassung) <> ''),
                angaben            jsonb,
                -- SHA-256 des Bestätigungstokens; das Token selbst steht nur in der E-Mail
                bestaetigung_hash  text        NOT NULL UNIQUE CHECK (bestaetigung_hash ~ '^[0-9a-f]{64}$'),
                eingegangen_am     timestamptz NOT NULL DEFAULT now(),
                -- bis wann der Link gilt; danach wird der Eingang gelöscht
                gueltig_bis        timestamptz NOT NULL,
                status             text        NOT NULL DEFAULT 'unbestaetigt'
                                               CHECK (status IN ('unbestaetigt', 'bestaetigt', 'uebernommen', 'abgelehnt')),
                bestaetigt_am      timestamptz,
                dokument_id        bigint      UNIQUE REFERENCES dokument (id),
                antrag_id          bigint      UNIQUE REFERENCES antrag (id),
                erledigt_am        timestamptz,
                erledigt_von       bigint      REFERENCES users (id),
                abgelehnt_grund    text        CHECK (abgelehnt_grund IS NULL OR btrim(abgelehnt_grund) <> ''),
                CONSTRAINT formulareingang_gueltig_nach_eingang CHECK (gueltig_bis > eingegangen_am),
                CONSTRAINT formulareingang_unbestaetigt_ohne_dokument CHECK (
                    (status = 'unbestaetigt') = (bestaetigt_am IS NULL AND dokument_id IS NULL)),
                CONSTRAINT formulareingang_offen_mit_angaben CHECK (
                    (status IN ('unbestaetigt', 'bestaetigt')) = (angaben IS NOT NULL)),
                CONSTRAINT formulareingang_erledigt_mit_zeit CHECK (
                    (status IN ('uebernommen', 'abgelehnt')) = (erledigt_am IS NOT NULL)),
                CONSTRAINT formulareingang_uebernommen_mit_ziel CHECK (
                    status <> 'uebernommen' OR (art = 'foerderantrag' AND antrag_id IS NOT NULL)),
                CONSTRAINT formulareingang_ziel_nur_uebernommen CHECK (antrag_id IS NULL OR status = 'uebernommen'),
                CONSTRAINT formulareingang_ablehnung_mit_grund CHECK ((status = 'abgelehnt') = (abgelehnt_grund IS NOT NULL))
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION formulareingang_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF OLD.status <> 'unbestaetigt' THEN
                        RAISE EXCEPTION 'Ein bestätigter Formulareingang wird nie gelöscht (Fachkonzept 15.4, G5).';
                    END IF;
                    RETURN OLD;
                END IF;

                -- Was der Absender eingereicht hat, bleibt, wie es war
                IF NEW.art IS DISTINCT FROM OLD.art OR NEW.email IS DISTINCT FROM OLD.email
                   OR NEW.formularfassung IS DISTINCT FROM OLD.formularfassung
                   OR NEW.bestaetigung_hash IS DISTINCT FROM OLD.bestaetigung_hash
                   OR NEW.eingegangen_am IS DISTINCT FROM OLD.eingegangen_am
                   OR NEW.gueltig_bis IS DISTINCT FROM OLD.gueltig_bis THEN
                    RAISE EXCEPTION 'Ein Formulareingang wird nicht nachträglich geändert.';
                END IF;
                IF NEW.angaben IS NOT NULL AND NEW.angaben IS DISTINCT FROM OLD.angaben THEN
                    RAISE EXCEPTION 'Die Angaben eines Formulareingangs werden nicht nachträglich geändert.';
                END IF;

                -- Der Verlauf geht nur vorwärts: unbestätigt → bestätigt → übernommen oder abgelehnt
                IF NEW.status IS DISTINCT FROM OLD.status AND NOT (
                       (OLD.status = 'unbestaetigt' AND NEW.status = 'bestaetigt')
                    OR (OLD.status = 'bestaetigt' AND NEW.status IN ('uebernommen', 'abgelehnt'))) THEN
                    RAISE EXCEPTION 'Ein Formulareingang geht von „%“ nicht nach „%“.', OLD.status, NEW.status;
                END IF;
                IF OLD.status IN ('uebernommen', 'abgelehnt') THEN
                    RAISE EXCEPTION 'Ein erledigter Formulareingang wird nicht mehr geändert.';
                END IF;
                IF OLD.status = 'bestaetigt' AND (NEW.bestaetigt_am IS DISTINCT FROM OLD.bestaetigt_am
                   OR NEW.dokument_id IS DISTINCT FROM OLD.dokument_id) THEN
                    RAISE EXCEPTION 'Bestätigung und Dokument eines Formulareingangs bleiben, wie sie waren.';
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER formulareingang_pruefen BEFORE UPDATE OR DELETE ON formulareingang
                       FOR EACH ROW EXECUTE FUNCTION formulareingang_pruefen()');

        // Bewusst keine Indizes außer denen der Eindeutigkeit: Ein Verein bekommt einige Dutzend Eingänge
        // im Jahr (datenmodell.md › Indizes).
        Protokoll::fuehren('formulareingang', 'id', ['angaben', 'bestaetigung_hash']);
        Rechte::schreiben('formulareingang');
    }
};
