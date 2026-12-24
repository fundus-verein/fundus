<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * QR-Code auf jedem Brief: „Post lieber per E-Mail?“ (Fachkonzept 11.4, 15.2; 24.11.2026, Backlog 1).
 *
 * Jeder gedruckte Brief an eine Person, die nicht schon allgemein E-Mail gewählt hat, trägt einen persönlichen
 * Einmal-Code. Mit ihm kann die Person ohne Anmeldung eine E-Mail-Adresse angeben; nach der Bestätigung per Link
 * gilt ab dem Tag die allgemeine Kommunikationsvorgabe „E-Mail“ (Entscheidungen: sofort nach Mail-Bestätigung,
 * alle Briefe außer schon E-Mail gewählt, unten rechts auf Seite 1).
 *
 *   umstellcode             Ereignis: für welchen Brief (Nachricht) und welche Person ein Code entstand, bis wann er gilt
 *   umstellcode_einloesung  Ereignis: der Code wurde eingelöst, mit welcher E-Mail-Adresse
 *
 * Gespeichert wird nur der SHA-256-Hash des Codes, nie der Code selbst: Er steht allein im gedruckten Brief (und in
 * der Druckdatei des Briefstapels). Wer die Datenbank liest, kann damit nicht umstellen.
 *
 * Hart in der Datenbank:
 *  - Je Brief höchstens ein Code (ein neuer Stapel desselben Briefs gibt es nicht, 11.5).
 *  - Ein Code wird höchstens einmal eingelöst.
 *  - Der Hash hat die Form eines SHA-256 (64 Hex-Zeichen); Partner des Codes und der Nachricht stimmen überein.
 *  - Die E-Mail-Adresse der Einlösung gehört zur Person des Codes.
 *
 * Beide Tabellen nur anfügen, protokolliert. Der eindeutige Index auf dem Hash sichert die Eindeutigkeit und ist
 * zugleich der Weg, über den das Portal einen Code findet.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE umstellcode (
                id           bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nachricht_id bigint      NOT NULL UNIQUE REFERENCES nachricht (id),
                partner_id   bigint      NOT NULL REFERENCES partner (id),
                code_hash    text        NOT NULL UNIQUE CHECK (code_hash ~ '^[0-9a-f]{64}$'),
                gueltig_bis  date        NOT NULL,
                erzeugt_am   timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE umstellcode_einloesung (
                id               bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                umstellcode_id   bigint      NOT NULL UNIQUE REFERENCES umstellcode (id),
                email_adresse_id bigint      NOT NULL REFERENCES email_adresse (id),
                zeitpunkt        timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_umstellcode() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM nachricht WHERE id = NEW.nachricht_id AND partner_id = NEW.partner_id AND kanal = 'brief') THEN
                    RAISE EXCEPTION 'Ein Umstellcode gehört zu einem Brief an dieselbe Person.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER umstellcode_pruefen BEFORE INSERT ON umstellcode
                FOR EACH ROW EXECUTE FUNCTION pruefe_umstellcode();

            CREATE FUNCTION pruefe_umstellcode_einloesung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM umstellcode c JOIN email_adresse a ON a.partner_id = c.partner_id
                                WHERE c.id = NEW.umstellcode_id AND a.id = NEW.email_adresse_id) THEN
                    RAISE EXCEPTION 'Die E-Mail-Adresse gehört nicht zur Person des Codes.' USING ERRCODE = 'check_violation';
                END IF;
                IF EXISTS (SELECT 1 FROM umstellcode WHERE id = NEW.umstellcode_id AND gueltig_bis < current_date) THEN
                    RAISE EXCEPTION 'Der Code ist abgelaufen.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER umstellcode_einloesung_pruefen BEFORE INSERT ON umstellcode_einloesung
                FOR EACH ROW EXECUTE FUNCTION pruefe_umstellcode_einloesung();
        SQL);

        foreach (['umstellcode', 'umstellcode_einloesung'] as $tabelle) {
            Protokoll::fuehren($tabelle);
            Rechte::anfuegen($tabelle);
        }
    }
};
