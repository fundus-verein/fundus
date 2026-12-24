<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ausgang mit Freigabe für Einzelnachrichten (Fachkonzept 11.3; 21.11.2026).
 *
 * Persönliche Mails und Briefe, Antworten aus dem Postfach, die Begrüßung bei der Aufnahme und die Mitteilungen
 * aus dem Altdatenimport gehen nicht mehr sofort hinaus. Sie liegen im Ausgang, bis jemand sie freigibt oder
 * verwirft. Erst dann versendet der Versandlauf die Mail bzw. kommt der Brief in den nächsten Briefstapel.
 * Aussendungen haben ihre eigene Freigabe (aussendung_ereignis), Vorabankündigungen und Mahnungen ihren
 * Erzeugen-Schritt je Lauf; Systemmails (Kennwort, Anmeldelink) sind keine Nachrichten und bleiben sofort.
 *
 *   nachricht_ausgang              Ereignis: die Nachricht liegt im Ausgang, wer sie erstellt hat
 *   nachricht_freigabe             Ereignis: freigegeben oder verworfen, von wem, wann (je Nachricht einmal)
 *   nachricht_ausgang_erinnerung   Ereignis: der Ersteller wurde an die noch offene Nachricht erinnert
 *                                  (Vereinsparameter kommunikation.ausgang_erinnerung_stunden), je Nachricht einmal
 *
 * Hart in der Datenbank:
 *  - Eine Nachricht kommt nur in den Ausgang, solange sie weder versendet noch gestapelt ist, und nie eine
 *    Nachricht einer Aussendung.
 *  - nachricht_freigegeben(id): Ohne Ausgang-Eintrag ist eine Nachricht frei (alle älteren Nachrichten),
 *    mit Eintrag erst nach „freigegeben“. Zustellereignisse (Mail) und Briefstapel prüfen das, damit nichts
 *    am Ausgang vorbei hinausgeht, auch nicht über einen fehlerhaften Aufruf.
 *
 * Ob eine zweite Person freigeben muss, ist ein Vereinsparameter (kommunikation.ausgang_zweite_person) und
 * wird im Dienst geprüft (App\Kommunikation\Ausgang). Das ist keine Vier-Augen-Freigabe nach 4.2 mit
 * Nachkontrolle, sondern ein Gegenlesen vor dem Versand.
 *
 * Alle drei Tabellen nur anfügen und lesen, protokolliert. Kein Index außer den Primärschlüsseln: Der Ausgang
 * enthält nur wenige offene Nachrichten, die Liste liest ihn ganz (datenmodell.md › Indizes).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE nachricht_ausgang (
                nachricht_id bigint      PRIMARY KEY REFERENCES nachricht (id),
                erstellt_von bigint      NOT NULL REFERENCES users (id),
                abgelegt_am  timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE nachricht_freigabe (
                nachricht_id bigint      PRIMARY KEY REFERENCES nachricht_ausgang (nachricht_id),
                ereignis     text        NOT NULL CHECK (ereignis IN ('freigegeben', 'verworfen')),
                durch        bigint      NOT NULL REFERENCES users (id),
                zeitpunkt    timestamptz NOT NULL DEFAULT now(),
                grund        text
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE nachricht_ausgang_erinnerung (
                nachricht_id bigint      PRIMARY KEY REFERENCES nachricht_ausgang (nachricht_id),
                erinnert_am  timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::unprepared(<<<'SQL'
            -- Frei zum Versand: ohne Ausgang (ältere Nachrichten, Aussendungen, Läufe) oder freigegeben
            CREATE FUNCTION nachricht_freigegeben(p_nachricht bigint) RETURNS boolean
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT NOT EXISTS (SELECT 1 FROM nachricht_ausgang a WHERE a.nachricht_id = p_nachricht)
                    OR EXISTS (SELECT 1 FROM nachricht_freigabe f WHERE f.nachricht_id = p_nachricht AND f.ereignis = 'freigegeben')
            $$;

            CREATE FUNCTION pruefe_nachricht_ausgang() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM nachricht WHERE id = NEW.nachricht_id AND aussendung_id IS NOT NULL) THEN
                    RAISE EXCEPTION 'Nachrichten einer Aussendung haben ihre eigene Freigabe.' USING ERRCODE = 'check_violation';
                END IF;
                IF EXISTS (SELECT 1 FROM nachricht_zustellung WHERE nachricht_id = NEW.nachricht_id)
                   OR EXISTS (SELECT 1 FROM briefstapel_brief WHERE nachricht_id = NEW.nachricht_id) THEN
                    RAISE EXCEPTION 'Die Nachricht ist schon unterwegs und kann nicht mehr in den Ausgang.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER nachricht_ausgang_pruefen BEFORE INSERT ON nachricht_ausgang
                FOR EACH ROW EXECUTE FUNCTION pruefe_nachricht_ausgang();

            -- Verwerfen braucht keinen Grund (eine Einzelnachricht, die man nicht schicken will), Freigeben keinen Text
            CREATE FUNCTION pruefe_nachricht_freigabe() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.ereignis = 'freigegeben' AND NEW.grund IS NOT NULL THEN
                    RAISE EXCEPTION 'Eine Freigabe trägt keinen Grund.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER nachricht_freigabe_pruefen BEFORE INSERT ON nachricht_freigabe
                FOR EACH ROW EXECUTE FUNCTION pruefe_nachricht_freigabe();

            -- Erinnert wird nur an Nachrichten, die noch auf die Entscheidung warten
            CREATE FUNCTION pruefe_nachricht_ausgang_erinnerung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM nachricht_freigabe WHERE nachricht_id = NEW.nachricht_id) THEN
                    RAISE EXCEPTION 'Die Nachricht ist schon entschieden.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER nachricht_ausgang_erinnerung_pruefen BEFORE INSERT ON nachricht_ausgang_erinnerung
                FOR EACH ROW EXECUTE FUNCTION pruefe_nachricht_ausgang_erinnerung();

            -- Zustellereignisse nur an E-Mails (wie bisher) und nur an freigegebene
            CREATE OR REPLACE FUNCTION pruefe_nachricht_zustellung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM nachricht WHERE id = NEW.nachricht_id AND kanal = 'email') THEN
                    RAISE EXCEPTION 'Zustellereignisse gibt es nur für E-Mail-Nachrichten.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT nachricht_freigegeben(NEW.nachricht_id) THEN
                    RAISE EXCEPTION 'Die Nachricht liegt im Ausgang und ist nicht freigegeben.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            -- Briefe in einen Stapel nur, wenn freigegeben (die bisherige Prüfung bleibt in briefstapel_brief_pruefen)
            CREATE FUNCTION pruefe_briefstapel_brief_freigabe() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT nachricht_freigegeben(NEW.nachricht_id) THEN
                    RAISE EXCEPTION 'Der Brief liegt im Ausgang und ist nicht freigegeben.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER briefstapel_brief_freigabe_pruefen BEFORE INSERT ON briefstapel_brief
                FOR EACH ROW EXECUTE FUNCTION pruefe_briefstapel_brief_freigabe();
        SQL);

        foreach (['nachricht_ausgang', 'nachricht_freigabe', 'nachricht_ausgang_erinnerung'] as $tabelle) {
            Protokoll::fuehren($tabelle, 'nachricht_id');
            Rechte::anfuegen($tabelle);
        }
        DB::statement('GRANT EXECUTE ON FUNCTION nachricht_freigegeben(bigint) TO '.Rechte::ANWENDUNG);

        // Mitteilung aus dem Altdatenimport (Dubletten zusammengefasst, Mandat ergänzt): Pflichtkommunikation
        // aus dem Mitgliedschaftsverhältnis, keine Einwilligung nötig, wie die Mandatsbestätigung
        DB::insert(
            'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal)
             values (?, ?, ?, ?, ?, ?::text[], ?)',
            ['uebernahme_mitteilung', 'Mitteilung zur Übernahme aus dem Altsystem', true, 'nie', null, '{email,brief}', 'email'],
        );
    }
};
