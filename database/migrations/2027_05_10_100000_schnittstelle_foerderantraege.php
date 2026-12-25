<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schnittstelle für bewilligte Förderanträge (Fachkonzept 13.3, 15.1; 2.12.2026).
 * Eine Förderideen-Plattform, die der Verein betreibt, schickt Anträge,
 * über die der Vorstand dort schon im Umlauf entschieden hat. Sie landen im Eingangskorb der Formulare und werden erst
 * durch einen Menschen zum Antrag mit Beschluss (11.6: Ein Eingang ändert nie von selbst Fachdaten).
 *
 *   schnittstelle     Anker je Quelle mit Sicherheitstoken. Das Token ist verschlüsselt gespeichert, damit die
 *                     Verwaltung es jederzeit wieder anzeigen kann (2.12.2026); gesucht wird über den SHA-256.
 *                     Beim Ersetzen gilt das vorige Token noch bis `vorheriges_bis`, damit die Plattform ohne Ausfall
 *                     wechseln kann.
 *   formulareingang   + schnittstelle_id, externe_id (Nummer der Plattform), inhalt_hash (Wiederholungen erkennen).
 *                     Ein Eingang über die Schnittstelle ist sofort „bestätigt“: Statt Bestätigungslink gilt das Token.
 *
 * Hart in der Datenbank:
 *  - Je Quelle ist die externe Nummer eindeutig, außer bei abgelehnten Eingängen: Nach einer Ablehnung (z. B. falsche
 *    IBAN) darf die Plattform den Antrag berichtigt neu schicken.
 *  - Herkunft und Inhaltsprüfsumme eines Eingangs ändern sich nie.
 *  - Token, Suchwerte und „zuletzt benutzt“ stehen nicht im Änderungsprotokoll: Token und Suchwerte sind Geheimnisse,
 *    „zuletzt benutzt“ ändert sich bei jedem Aufruf und wäre nur Rauschen (wie remember_token, 2027_04_19_120000).
 */
return new class extends Migration
{
    private const string GESCHUETZT = 'token,token_hash,vorheriges_hash';

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE schnittstelle (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                bezeichnung        text        NOT NULL UNIQUE CHECK (btrim(bezeichnung) <> ''),
                -- wofür das Token gilt; heute nur das Einreichen bewilligter Förderanträge
                zweck              text        NOT NULL CHECK (zweck IN ('foerderantraege')),
                -- Laravel Crypt (APP_KEY), damit die Verwaltung das Token wieder anzeigen kann
                token              text        NOT NULL,
                token_hash         text        NOT NULL UNIQUE CHECK (token_hash ~ '^[0-9a-f]{64}$'),
                vorheriges_hash    text        UNIQUE CHECK (vorheriges_hash ~ '^[0-9a-f]{64}$'),
                vorheriges_bis     timestamptz,
                -- leer = jede Adresse; sonst nur Aufrufe aus diesen Netzen
                erlaubte_adressen  cidr[],
                gesperrt_am        timestamptz,
                zuletzt_am         timestamptz,
                zuletzt_ip         inet,
                CONSTRAINT schnittstelle_vorheriges_mit_frist CHECK ((vorheriges_hash IS NULL) = (vorheriges_bis IS NULL)),
                CONSTRAINT schnittstelle_vorheriges_nicht_aktuell CHECK (vorheriges_hash IS DISTINCT FROM token_hash)
            )
        SQL);
        DB::statement("COMMENT ON TABLE schnittstelle IS 'Verwaltung: Zugang einer fremden Anwendung (Förderideen-Plattform) mit Sicherheitstoken'");

        DB::statement('CREATE TRIGGER protokoll AFTER INSERT OR DELETE ON schnittstelle
                       FOR EACH ROW EXECUTE FUNCTION protokolliere(\'id\', \''.self::GESCHUETZT.'\')');
        DB::statement("CREATE TRIGGER protokoll_aenderung AFTER UPDATE ON schnittstelle
                       FOR EACH ROW
                       WHEN ((to_jsonb(OLD) - 'zuletzt_am' - 'zuletzt_ip') IS DISTINCT FROM (to_jsonb(NEW) - 'zuletzt_am' - 'zuletzt_ip'))
                       EXECUTE FUNCTION protokolliere('id', '".self::GESCHUETZT."')");
        DB::statement('CREATE TRIGGER kein_truncate BEFORE TRUNCATE ON schnittstelle FOR EACH STATEMENT EXECUTE FUNCTION unveraenderlich()');
        Rechte::schreiben('schnittstelle');

        // Eingänge über die Schnittstelle haben keinen Bestätigungslink
        DB::statement('ALTER TABLE formulareingang ALTER COLUMN bestaetigung_hash DROP NOT NULL, ALTER COLUMN gueltig_bis DROP NOT NULL');
        DB::statement(<<<'SQL'
            ALTER TABLE formulareingang
                ADD COLUMN schnittstelle_id bigint REFERENCES schnittstelle (id),
                ADD COLUMN externe_id       text   CHECK (externe_id ~ '^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$'),
                ADD COLUMN inhalt_hash      text   CHECK (inhalt_hash ~ '^[0-9a-f]{64}$'),
                ADD CONSTRAINT formulareingang_herkunft_vollstaendig CHECK (
                    (schnittstelle_id IS NULL) = (externe_id IS NULL) AND (schnittstelle_id IS NULL) = (inhalt_hash IS NULL)),
                ADD CONSTRAINT formulareingang_schnittstelle_nur_foerderantrag CHECK (schnittstelle_id IS NULL OR art = 'foerderantrag'),
                ADD CONSTRAINT formulareingang_link_oder_schnittstelle CHECK (
                    (schnittstelle_id IS NULL) = (bestaetigung_hash IS NOT NULL AND gueltig_bis IS NOT NULL))
        SQL);
        DB::statement('CREATE INDEX formulareingang_schnittstelle_index ON formulareingang (schnittstelle_id)');
        DB::statement("CREATE UNIQUE INDEX formulareingang_externe_id_eindeutig ON formulareingang (schnittstelle_id, externe_id) WHERE status <> 'abgelehnt'");

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION formulareingang_herkunft_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.schnittstelle_id IS DISTINCT FROM OLD.schnittstelle_id OR NEW.externe_id IS DISTINCT FROM OLD.externe_id
                   OR NEW.inhalt_hash IS DISTINCT FROM OLD.inhalt_hash THEN
                    RAISE EXCEPTION 'Herkunft und Inhalt eines Formulareingangs bleiben, wie sie waren.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER formulareingang_herkunft_pruefen BEFORE UPDATE ON formulareingang
                FOR EACH ROW EXECUTE FUNCTION formulareingang_herkunft_pruefen();
        SQL);

        // Dokumente, die über die Schnittstelle kamen (die Angaben als JSON und die Anlagen)
        DB::statement('ALTER TABLE dokument DROP CONSTRAINT dokument_eingangsweg_check');
        DB::statement("ALTER TABLE dokument ADD CONSTRAINT dokument_eingangsweg_check
                       CHECK (eingangsweg IN ('Upload', 'Scan', 'E-Mail', 'Portal', 'System', 'Import-Ordner', 'Schnittstelle'))");
    }
};
