<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eine eingegangene Mail weiterleiten (Fachkonzept 11.6; 24.11.2026, Entscheidung „Auch freie Adresse“).
 *
 * Weitergeleitet wird an einen Benutzer, einen Partner oder eine frei eingetippte Adresse (etwa den Steuerberater).
 * Darum ist eine Weiterleitung keine `nachricht`: Die gehört immer zu einem Partner, folgt der Kanalwahl und steht im
 * Kommunikationsverlauf. Eine Weiterleitung schickt dagegen eine fremde Mail unverändert als Anlage (.eml) weiter,
 * mit einem kurzen Begleittext. Sie geht wie jede Einzelnachricht erst nach der Freigabe hinaus (Ausgang, 11.3).
 *
 *   mailweiterleitung            Ereignis: wer welche Mail an wen mit welchem Begleittext weiterleiten will
 *   mailweiterleitung_ereignis   Ereignis: freigegeben, verworfen, versendet, fehlgeschlagen
 *
 * Hart in der Datenbank:
 *  - Die Zieladresse ist eine E-Mail-Adresse; Benutzer und Partner schließen einander aus.
 *  - Je Weiterleitung höchstens eine Entscheidung (freigegeben oder verworfen) und höchstens ein „versendet“.
 *  - „versendet“ und „fehlgeschlagen“ nur nach „freigegeben“: Nichts geht am Ausgang vorbei hinaus.
 *
 * Ob eine zweite Person freigeben muss, ist wie beim Ausgang der Vereinsparameter kommunikation.ausgang_zweite_person
 * (App\Kommunikation\Ausgang::hindernis). Beide Tabellen nur anfügen, protokolliert. Kein Index außer den
 * Schlüsseln: Es gibt wenige Weiterleitungen, der Ausgang liest die offenen ganz.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE mailweiterleitung (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                eingangsmail_id bigint      NOT NULL REFERENCES eingangsmail (id),
                ziel            text        NOT NULL CHECK (ziel ~ '^[^@\s<>]+@[^@\s<>]+\.[^@\s<>]+$'),
                partner_id      bigint      REFERENCES partner (id),
                user_id         bigint      REFERENCES users (id),
                begleittext     text        CHECK (begleittext IS NULL OR btrim(begleittext) <> ''),
                erstellt_von    bigint      NOT NULL REFERENCES users (id),
                erstellt_am     timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT mailweiterleitung_ein_empfaenger CHECK (partner_id IS NULL OR user_id IS NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE mailweiterleitung_ereignis (
                id                   bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mailweiterleitung_id bigint      NOT NULL REFERENCES mailweiterleitung (id),
                ereignis             text        NOT NULL CHECK (ereignis IN ('freigegeben', 'verworfen', 'versendet', 'fehlgeschlagen')),
                durch                bigint      REFERENCES users (id),
                zeitpunkt            timestamptz NOT NULL DEFAULT now(),
                detail               text,
                message_id           text,
                CONSTRAINT mailweiterleitung_entscheidung_durch CHECK ((ereignis IN ('freigegeben', 'verworfen')) = (durch IS NOT NULL))
            )
        SQL);
        DB::statement("CREATE UNIQUE INDEX mailweiterleitung_eine_entscheidung ON mailweiterleitung_ereignis (mailweiterleitung_id) WHERE ereignis IN ('freigegeben', 'verworfen')");
        DB::statement("CREATE UNIQUE INDEX mailweiterleitung_einmal_versendet ON mailweiterleitung_ereignis (mailweiterleitung_id) WHERE ereignis = 'versendet'");

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_mailweiterleitung_ereignis() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.ereignis IN ('versendet', 'fehlgeschlagen') AND NOT EXISTS (
                    SELECT 1 FROM mailweiterleitung_ereignis
                     WHERE mailweiterleitung_id = NEW.mailweiterleitung_id AND ereignis = 'freigegeben') THEN
                    RAISE EXCEPTION 'Die Weiterleitung ist nicht freigegeben.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.ereignis = 'verworfen' AND NEW.detail IS NOT NULL AND btrim(NEW.detail) = '' THEN
                    RAISE EXCEPTION 'Ein leerer Grund ist kein Grund.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER mailweiterleitung_ereignis_pruefen BEFORE INSERT ON mailweiterleitung_ereignis
                FOR EACH ROW EXECUTE FUNCTION pruefe_mailweiterleitung_ereignis();
        SQL);

        foreach (['mailweiterleitung', 'mailweiterleitung_ereignis'] as $tabelle) {
            Protokoll::fuehren($tabelle);
            Rechte::anfuegen($tabelle);
        }
    }
};
