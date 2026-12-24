<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Externe Ablage (Fachkonzept 18.5, E-17 in der Fassung vom 21.11.2026): Fundus schreibt Dokumente und den
 * monatlichen Vereins-Export in eine Nextcloud (oder ein anderes rclone-Ziel) und holt Dateien aus einem
 * Import-Ordner in den Posteingang.
 *
 *   ablage_datei          welche Datei Fundus wohin geschrieben hat (Dokumentversion oder Export)
 *   ablage_lauf           jeder Lauf von Spiegel, Export und Import, Erfolg wie Fehler (Betriebsprotokoll)
 *   ablage_loeschung      die Löschliste: Dateien, die auf dem Ziel von Hand gelöscht werden müssen
 *   vereinsexport         jeder monatliche Vereins-Export (18.4) mit Ordner, Umfang und Prüfsumme
 *   import_datei          jede Datei, die Fundus im Import-Ordner gesehen hat, mit Ergebnis
 *   dokument_pdfschutz    PDF-Versionen mit Kennwort, die Fundus nicht öffnen konnte
 *
 * Fundus darf auf dem Ziel nur schreiben (21.11.2026): kein Umbenennen, kein Überschreiben, kein Löschen.
 * Darum bekommt jede Datei ihren Namen einmal, und was weg muss, steht auf der Löschliste, die ein Mensch abhakt.
 *
 * Betriebstabellen ohne Änderungsprotokoll wie sicherungslauf: Sie enthalten Dateipfade, in denen Namen stehen
 * können. Im Protokoll blieben diese Pfade nach einer Löschung stehen; so verschwinden sie mit der Zeile.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Neuer Eingangsweg für Dateien aus dem Import-Ordner
        DB::statement('ALTER TABLE dokument DROP CONSTRAINT dokument_eingangsweg_check');
        DB::statement("ALTER TABLE dokument ADD CONSTRAINT dokument_eingangsweg_check
            CHECK (eingangsweg IN ('Upload', 'Scan', 'E-Mail', 'Portal', 'System', 'Import-Ordner'))");

        DB::statement(<<<'SQL'
            CREATE TABLE vereinsexport (
                id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                stichtag     date        NOT NULL,
                ordner       text        NOT NULL UNIQUE CHECK (ordner ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}( \([0-9]+\))?$'),
                dateien      integer     NOT NULL CHECK (dateien > 0),
                groesse      bigint      NOT NULL CHECK (groesse >= 0),
                -- SHA-256 über die Prüfsummenliste im Export (pruefsummen.sha256)
                pruefsumme   text        NOT NULL CHECK (pruefsumme ~ '^[0-9a-f]{64}$'),
                erstellt_am  timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        Rechte::anfuegen('vereinsexport');

        DB::statement(<<<'SQL'
            CREATE TABLE ablage_datei (
                id                 bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                ziel               text        NOT NULL CHECK (ziel IN ('dokumente', 'export')),
                -- relativ zum Ziel, mit Endung; nie überschrieben, darum je Ziel eindeutig
                pfad               text        NOT NULL CHECK (btrim(pfad) <> '' AND pfad !~ '(^|/)\.\.(/|$)'),
                -- ohne Fremdschlüssel: Beim Löschen eines Dokuments wandert die Zeile auf die Löschliste
                dokumentversion_id bigint      UNIQUE,
                vereinsexport_id   bigint      REFERENCES vereinsexport (id),
                sha256             text        NOT NULL CHECK (sha256 ~ '^[0-9a-f]{64}$'),
                groesse            bigint      NOT NULL CHECK (groesse >= 0),
                uebertragen_am     timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT ablage_datei_pfad_eindeutig UNIQUE (ziel, pfad),
                CONSTRAINT ablage_datei_herkunft CHECK (
                    (ziel = 'dokumente' AND dokumentversion_id IS NOT NULL AND vereinsexport_id IS NULL)
                 OR (ziel = 'export' AND vereinsexport_id IS NOT NULL AND dokumentversion_id IS NULL))
            )
        SQL);
        // Anfügen und löschen (beim Löschen eines Dokuments), nie ändern: Eine geschriebene Datei bleibt, wie sie ist
        Rechte::verknuepfen('ablage_datei');

        DB::statement(<<<'SQL'
            CREATE TABLE ablage_lauf (
                id       bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art      text        NOT NULL CHECK (art IN ('dokumente', 'export', 'import')),
                beginn   timestamptz NOT NULL,
                ende     timestamptz NOT NULL,
                erfolg   boolean     NOT NULL,
                dateien  integer     NOT NULL DEFAULT 0 CHECK (dateien >= 0),
                meldung  text,
                CONSTRAINT ablage_lauf_zeit CHECK (ende >= beginn),
                CONSTRAINT ablage_lauf_fehler_mit_meldung CHECK (erfolg OR meldung IS NOT NULL)
            )
        SQL);
        Rechte::anfuegen('ablage_lauf');

        DB::statement(<<<'SQL'
            CREATE TABLE ablage_loeschung (
                id               bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                ziel             text        NOT NULL CHECK (ziel IN ('dokumente', 'export')),
                -- Datei oder (beim Export) Ordner; nach dem Abhaken geleert, weil Namen darin stehen können
                pfad             text,
                dokument_id      bigint,
                vereinsexport_id bigint      REFERENCES vereinsexport (id),
                grund            text        NOT NULL CHECK (btrim(grund) <> ''),
                angefordert_am   timestamptz NOT NULL DEFAULT now(),
                erledigt_am      timestamptz,
                erledigt_von     bigint      REFERENCES users (id),
                CONSTRAINT ablage_loeschung_offen_mit_pfad CHECK (erledigt_am IS NOT NULL OR pfad IS NOT NULL),
                CONSTRAINT ablage_loeschung_erledigt_vollstaendig CHECK ((erledigt_am IS NULL) = (erledigt_von IS NULL))
            )
        SQL);
        DB::statement('CREATE UNIQUE INDEX ablage_loeschung_offen_eindeutig ON ablage_loeschung (ziel, pfad) WHERE erledigt_am IS NULL');
        Rechte::schreiben('ablage_loeschung');
        // Einmal abhaken, sonst nichts ändern; löschen nie (Nachweis, dass gelöscht wurde)
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION ablage_loeschung_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Ein Eintrag der Löschliste bleibt als Nachweis stehen.' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.erledigt_am IS NOT NULL THEN
                    RAISE EXCEPTION 'Dieser Eintrag der Löschliste ist schon abgehakt.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.erledigt_am IS NULL OR NEW.pfad IS NOT NULL
                   OR (NEW.id, NEW.ziel, NEW.dokument_id, NEW.vereinsexport_id, NEW.grund, NEW.angefordert_am)
                      IS DISTINCT FROM (OLD.id, OLD.ziel, OLD.dokument_id, OLD.vereinsexport_id, OLD.grund, OLD.angefordert_am) THEN
                    RAISE EXCEPTION 'Ein Eintrag der Löschliste wird nur abgehakt (erledigt, Pfad geleert).' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER ablage_loeschung_schuetzen BEFORE UPDATE OR DELETE ON ablage_loeschung
                FOR EACH ROW EXECUTE FUNCTION ablage_loeschung_schuetzen();
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE import_datei (
                id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                dateiname    text        NOT NULL CHECK (btrim(dateiname) <> ''),
                sha256       text        NOT NULL CHECK (sha256 ~ '^[0-9a-f]{64}$'),
                groesse      bigint      NOT NULL CHECK (groesse >= 0),
                gefunden_am  timestamptz NOT NULL DEFAULT now(),
                ergebnis     text        NOT NULL CHECK (ergebnis IN ('übernommen', 'doppelt', 'abgewiesen')),
                -- ohne Fremdschlüssel, damit das Dokument nach Frist gelöscht werden kann
                dokument_id  bigint,
                grund        text,
                CONSTRAINT import_datei_uebernommen_mit_dokument CHECK ((ergebnis = 'übernommen') = (dokument_id IS NOT NULL)),
                CONSTRAINT import_datei_abgewiesen_mit_grund CHECK (ergebnis <> 'abgewiesen' OR grund IS NOT NULL)
            )
        SQL);
        Rechte::anfuegen('import_datei');

        DB::statement(<<<'SQL'
            CREATE TABLE dokument_pdfschutz (
                dokumentversion_id bigint      PRIMARY KEY,
                festgestellt_am    timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        // Löschen, wenn das Dokument gelöscht wird (Dokumentloeschung räumt mit auf)
        Rechte::verknuepfen('dokument_pdfschutz');
    }
};
