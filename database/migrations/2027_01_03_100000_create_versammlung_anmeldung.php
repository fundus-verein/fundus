<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Anmeldung zur Mitgliederversammlung im Portal (Fachkonzept 14.1, 15.2).
 *
 * Die Teilnehmerliste (versammlung_teilnahme) ist eine Momentaufnahme zum Stichtag des Stimmrechts und entsteht
 * erst dann. Angemeldet wird aber schon nach der Einladung. Darum ist die Anmeldung eine eigene Tabelle: Wer sich
 * meldet, sagt nur „ich komme, vor Ort oder online“. Das Stimmrecht verleiht sie nicht; das legt allein die
 * Teilnehmerliste fest (I71). Beim Erzeugen der Liste wird die Anmeldung übernommen (angemeldet_am).
 *
 * Hart in der Datenbank (nie nur in PHP):
 *  - Eine Person meldet sich je Versammlung höchstens einmal an (UNIQUE); Abmelden setzt abgemeldet_am, erneutes
 *    Anmelden nimmt es zurück. Die Vorgeschichte steht im Änderungsprotokoll. Zeilen werden nie gelöscht.
 *  - Anmelden und Abmelden gehen nur, solange die Versammlung eingeladen ist und noch nicht stattgefunden hat.
 *  - Vor Ort gibt es nicht bei einer virtuellen, online nicht bei einer Präsenzversammlung (wie die Anwesenheit).
 *  - Quelle „Portal“: nur die eigene Anmeldung (Konto aus dem Kontext, heute dem Partner zugeordnet).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE versammlung_anmeldung (
                id             bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                versammlung_id bigint      NOT NULL REFERENCES versammlung (id),
                partner_id     bigint      NOT NULL REFERENCES partner (id),
                teilnahme      text        NOT NULL CHECK (teilnahme IN ('praesenz', 'online')),
                angemeldet_am  timestamptz NOT NULL DEFAULT now(),
                abgemeldet_am  timestamptz,
                UNIQUE (versammlung_id, partner_id),
                CONSTRAINT versammlung_anmeldung_reihenfolge CHECK (abgemeldet_am IS NULL OR abgemeldet_am >= angemeldet_am)
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION versammlung_anmeldung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v versammlung;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Eine Anmeldung wird nie gelöscht; man meldet sich ab.';
                END IF;
                SELECT * INTO v FROM versammlung WHERE id = NEW.versammlung_id;
                IF TG_OP = 'UPDATE' AND (NEW.versammlung_id IS DISTINCT FROM OLD.versammlung_id OR NEW.partner_id IS DISTINCT FROM OLD.partner_id) THEN
                    RAISE EXCEPTION 'Eine Anmeldung wechselt weder die Versammlung noch die Person.';
                END IF;
                IF v.status <> 'eingeladen' OR v.datum < current_date THEN
                    RAISE EXCEPTION 'Anmelden und Abmelden geht nur nach der Einladung und bis zum Tag der Versammlung.';
                END IF;
                IF (NEW.teilnahme = 'online' AND v.form = 'praesenz') OR (NEW.teilnahme = 'praesenz' AND v.form = 'virtuell') THEN
                    RAISE EXCEPTION 'Diese Art der Teilnahme gibt es bei dieser Versammlung nicht.';
                END IF;
                IF fundus_kontext('quelle') = 'Portal' AND NOT EXISTS (
                       SELECT 1 FROM konto_partner k WHERE k.user_id = fundus_kontext('benutzer_id')::bigint
                          AND k.partner_id = NEW.partner_id AND k.gueltig @> current_date) THEN
                    RAISE EXCEPTION 'Im Portal meldet man nur sich selbst an.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
        DB::statement('CREATE TRIGGER versammlung_anmeldung_pruefen BEFORE INSERT OR UPDATE OR DELETE ON versammlung_anmeldung
                       FOR EACH ROW EXECUTE FUNCTION versammlung_anmeldung_pruefen()');

        // Bewusst kein Index außer der Eindeutigkeit: wenige Versammlungen, höchstens einige Hundert Zeilen je Versammlung
        Protokoll::fuehren('versammlung_anmeldung');
        Rechte::schreiben('versammlung_anmeldung');
    }
};
