<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Förderantrag online: Entwurf speichern und Anlagen hochladen (Fachkonzept 13.3, 15.4).
 *
 * Ein Entwurf ist eine Arbeitskopie, kein Ereignis: Die Person kann ihn beliebig oft ändern und weitermachen,
 * bis sie ihn einreicht. Erst das Einreichen erzeugt einen Formulareingang (unveränderlich, wie bisher).
 *
 *   formularentwurf   Angaben der Person, noch nicht eingereicht. Zugang nur über einen Link in der E-Mail
 *                     (nur der Hash steht hier). Wer den Link hat, hat die Adresse bestätigt; deshalb braucht
 *                     das Einreichen aus einem Entwurf keinen zweiten Bestätigungslink. Läuft nach
 *                     `formulare.entwurf_tage` ab und wird mit den Dateien gelöscht (Datensparsamkeit).
 *   formularanlage    Hochgeladene Datei zu einem Entwurf. Bis zum Einreichen liegt sie in der privaten Ablage
 *                     `formularanlagen` und ist löschbar; beim Einreichen geht sie als Dokument in den DMS-Kern
 *                     (unveränderlich, Prüfsumme) und die Zeile zeigt dann auf Eingang und Dokument. So landet nie
 *                     eine Datei ungeprüfter Absender im DMS, die niemand eingereicht hat.
 *   dokumentbezug.antrag_id   Anlagen und Antragsdokumente hängen am Antrag (Rolle „Anlage zu“).
 *
 * Hart in der Datenbank: Eine Anlage gehört entweder zu einem Entwurf oder zu einem Eingang (mit Dokument);
 * eine eingereichte Anlage wird nie gelöscht oder geändert; Art, Adresse und Zugangs-Hash eines Entwurfs ändern
 * sich nie. `angaben` und `zugang_hash` stehen nicht im Änderungsprotokoll (wie bei `formulareingang`).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE formularentwurf (
                id               bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art              text        NOT NULL CHECK (art IN ('foerderantrag')),
                email            text        NOT NULL CHECK (btrim(email) <> '' AND email = lower(email)),
                formularfassung  text        NOT NULL CHECK (btrim(formularfassung) <> ''),
                angaben          jsonb       NOT NULL,
                -- SHA-256 des Zugangslinks; der Link selbst steht nur in der E-Mail
                zugang_hash      text        NOT NULL UNIQUE CHECK (zugang_hash ~ '^[0-9a-f]{64}$'),
                angelegt_am      timestamptz NOT NULL DEFAULT now(),
                geaendert_am     timestamptz NOT NULL DEFAULT now(),
                gueltig_bis      timestamptz NOT NULL,
                CONSTRAINT formularentwurf_gueltig_nach_anlage CHECK (gueltig_bis > angelegt_am)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION formularentwurf_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.art IS DISTINCT FROM OLD.art OR NEW.email IS DISTINCT FROM OLD.email
                   OR NEW.zugang_hash IS DISTINCT FROM OLD.zugang_hash OR NEW.angelegt_am IS DISTINCT FROM OLD.angelegt_am THEN
                    RAISE EXCEPTION 'Art, Adresse und Zugang eines Entwurfs ändern sich nie.';
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER formularentwurf_pruefen BEFORE UPDATE ON formularentwurf
                       FOR EACH ROW EXECUTE FUNCTION formularentwurf_pruefen()');
        // Je Adresse wird gezählt (höchstens drei offene Entwürfe), ein Index lohnt bei wenigen Dutzend Zeilen nicht
        Protokoll::fuehren('formularentwurf', 'id', ['angaben', 'zugang_hash']);
        Rechte::schreiben('formularentwurf');

        DB::statement(<<<'SQL'
            CREATE TABLE formularanlage (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                entwurf_id      bigint      REFERENCES formularentwurf (id) ON DELETE CASCADE,
                eingang_id      bigint      REFERENCES formulareingang (id),
                dokument_id     bigint      UNIQUE REFERENCES dokument (id),
                dateiname       text        NOT NULL CHECK (btrim(dateiname) <> ''),
                mime            text        NOT NULL CHECK (btrim(mime) <> ''),
                groesse         bigint      NOT NULL CHECK (groesse > 0),
                hochgeladen_am  timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT formularanlage_entwurf_oder_eingang CHECK ((entwurf_id IS NOT NULL) <> (eingang_id IS NOT NULL)),
                CONSTRAINT formularanlage_dokument_nach_einreichen CHECK ((eingang_id IS NOT NULL) = (dokument_id IS NOT NULL))
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION formularanlage_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    -- Beim Löschen eines Entwurfs (ON DELETE CASCADE) und beim Entfernen einer Anlage nur Entwurfsdateien
                    IF OLD.eingang_id IS NOT NULL THEN
                        RAISE EXCEPTION 'Eine eingereichte Anlage wird nie gelöscht (Fachkonzept 15.4, G5).';
                    END IF;
                    RETURN OLD;
                END IF;
                -- Erlaubt ist nur der Schritt vom Entwurf zum Eingang; danach bleibt die Zeile, wie sie ist
                IF OLD.eingang_id IS NOT NULL THEN
                    RAISE EXCEPTION 'Eine eingereichte Anlage wird nicht mehr geändert.';
                END IF;
                IF NEW.dateiname IS DISTINCT FROM OLD.dateiname OR NEW.mime IS DISTINCT FROM OLD.mime
                   OR NEW.groesse IS DISTINCT FROM OLD.groesse OR NEW.hochgeladen_am IS DISTINCT FROM OLD.hochgeladen_am THEN
                    RAISE EXCEPTION 'Name, Typ und Größe einer Anlage ändern sich nicht.';
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER formularanlage_pruefen BEFORE UPDATE OR DELETE ON formularanlage
                       FOR EACH ROW EXECUTE FUNCTION formularanlage_pruefen()');
        // Die Anlagen eines Entwurfs bzw. eines Eingangs werden zusammen gelesen und beim Aufräumen gelöscht
        DB::statement('CREATE INDEX formularanlage_entwurf_id_index ON formularanlage (entwurf_id)');
        DB::statement('CREATE INDEX formularanlage_eingang_id_index ON formularanlage (eingang_id)');
        Protokoll::fuehren('formularanlage');
        Rechte::schreiben('formularanlage');

        $this->dokumentbezugZumAntrag();
    }

    /**
     * Neues Ziel von `dokumentbezug`: der Antrag. Die Regel „genau ein Ziel“ wird aus der bestehenden Definition
     * umgeschrieben, damit Ziele erhalten bleiben, die andere Migrationen ergänzt haben.
     */
    private function dokumentbezugZumAntrag(): void
    {
        DB::statement('ALTER TABLE dokumentbezug ADD COLUMN antrag_id bigint REFERENCES antrag (id)');
        DB::statement('ALTER TABLE dokumentbezug ADD CONSTRAINT dokumentbezug_dokument_id_antrag_id_key UNIQUE (dokument_id, antrag_id)');
        // „Am Objekt sichtbar“ (11.7): Die Antragsakte sucht die Anlagen eines Antrags
        DB::statement('CREATE INDEX dokumentbezug_antrag_id_index ON dokumentbezug (antrag_id)');

        $bisher = (string) DB::scalar(
            "select pg_get_constraintdef(oid) from pg_constraint where conname = 'dokumentbezug_genau_ein_ziel' and conrelid = 'dokumentbezug'::regclass",
        );
        $neu = preg_replace('/num_nonnulls\((.*?)\)\s*=\s*1/', 'num_nonnulls($1, antrag_id) = 1', $bisher, 1, $anzahl);
        if ($anzahl !== 1) {
            throw new RuntimeException("Regel dokumentbezug_genau_ein_ziel hat eine unerwartete Form: {$bisher}");
        }
        DB::statement('ALTER TABLE dokumentbezug DROP CONSTRAINT dokumentbezug_genau_ein_ziel');
        DB::statement("ALTER TABLE dokumentbezug ADD CONSTRAINT dokumentbezug_genau_ein_ziel {$neu}");
    }
};
