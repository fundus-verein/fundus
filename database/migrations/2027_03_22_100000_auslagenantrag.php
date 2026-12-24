<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Auslagenerstattung (Fachkonzept 10.13, I21): einreichen, prüfen, freigeben, auszahlen, buchen.
 *
 * Ein Antrag ist ein Vorgang, keine Zeitreihe. Das Auszahlungskonto ist eine Momentaufnahme, verschlüsselt (E-08) und
 * im Änderungsprotokoll geschützt. Positionen sind nach dem Einreichen fest; nur Kategorie und Projekt setzt die Kasse.
 *
 * I21: Wer den Antrag gestellt hat, gibt ihn nie frei, auch nicht bei abgeschalteter Zweitfreigabe. Das prüft die
 * Datenbank über die Person hinter dem Konto (benutzer_partner). Bei abgeschalteter Freigabe darf die prüfende Person
 * selbst freigeben; der Vorgang steht dann in der Sicht nachkontrolle (I64).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE auslagenantrag (
                id                  bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id          bigint      NOT NULL REFERENCES partner (id),
                art                 text        NOT NULL CHECK (art IN ('erstattung', 'verzicht')),
                eingereicht_am      timestamptz NOT NULL DEFAULT now(),
                eingereicht_von     bigint      NOT NULL REFERENCES users (id),
                kontoinhaber        text,
                iban_verschluesselt text,
                beschluss_id        bigint      REFERENCES beschluss (id),
                geprueft_am         timestamptz,
                geprueft_von        bigint      REFERENCES users (id),
                entschieden_am      timestamptz,
                entschieden_von     bigint      REFERENCES users (id),
                ergebnis            text        CHECK (ergebnis IN ('freigegeben', 'abgelehnt')),
                ablehnungsgrund     text        CHECK (btrim(ablehnungsgrund) <> ''),
                ohne_zweitfreigabe  boolean     NOT NULL DEFAULT false,
                ausgezahlt_am       date,
                ausgezahlt_von      bigint      REFERENCES users (id),
                buchung_id          bigint      UNIQUE REFERENCES buchung (id),
                CONSTRAINT auslagenantrag_konto CHECK (art <> 'erstattung' OR iban_verschluesselt IS NOT NULL),
                CONSTRAINT auslagenantrag_pruefung CHECK ((geprueft_am IS NULL) = (geprueft_von IS NULL)),
                CONSTRAINT auslagenantrag_entscheidung CHECK ((entschieden_am IS NULL) = (entschieden_von IS NULL)
                    AND (entschieden_am IS NULL) = (ergebnis IS NULL)
                    AND (ergebnis = 'abgelehnt') IS NOT DISTINCT FROM (CASE WHEN ergebnis IS NULL THEN NULL ELSE ablehnungsgrund IS NOT NULL END)
                    AND (ergebnis IS DISTINCT FROM 'freigegeben' OR geprueft_am IS NOT NULL)),
                CONSTRAINT auslagenantrag_vier_augen CHECK (ergebnis IS DISTINCT FROM 'freigegeben' OR ohne_zweitfreigabe OR entschieden_von <> geprueft_von),
                CONSTRAINT auslagenantrag_verzicht_mit_regel CHECK (art <> 'verzicht' OR ergebnis IS DISTINCT FROM 'freigegeben' OR beschluss_id IS NOT NULL),
                CONSTRAINT auslagenantrag_auszahlung CHECK ((ausgezahlt_am IS NULL) = (ausgezahlt_von IS NULL)
                    AND (ausgezahlt_am IS NULL OR (art = 'erstattung' AND ergebnis = 'freigegeben'))),
                CONSTRAINT auslagenantrag_buchung CHECK (buchung_id IS NULL OR ergebnis = 'freigegeben')
            );
            COMMENT ON TABLE auslagenantrag IS 'Kassenbuch: Antrag auf Erstattung von Auslagen oder Verzicht (10.13, I21)';

            CREATE TABLE auslagenantrag_position (
                id                   bigint  GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                auslagenantrag_id    bigint  NOT NULL REFERENCES auslagenantrag (id),
                datum                date    NOT NULL,
                zweck                text    NOT NULL CHECK (btrim(zweck) <> ''),
                betrag               betrag  NOT NULL CHECK (betrag > 0),
                kilometer            integer CHECK (kilometer > 0),
                dokument_id          bigint  UNIQUE REFERENCES dokument (id),
                buchungskategorie_id bigint  REFERENCES buchungskategorie (id),
                projekt_id           bigint  REFERENCES projekt (id),
                CONSTRAINT auslagenantrag_position_nachweis CHECK (dokument_id IS NOT NULL OR kilometer IS NOT NULL)
            );
            COMMENT ON TABLE auslagenantrag_position IS 'Kassenbuch: Position eines Auslagenantrags mit Beleg oder Kilometern';
            CREATE INDEX auslagenantrag_position_antrag_index ON auslagenantrag_position (auslagenantrag_id);

            CREATE FUNCTION pruefe_auslagenantrag() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF OLD.ergebnis IS NOT NULL AND (NEW.ergebnis, NEW.entschieden_von) IS DISTINCT FROM (OLD.ergebnis, OLD.entschieden_von) THEN
                    RAISE EXCEPTION 'Über diesen Auslagenantrag ist schon entschieden.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.ergebnis = 'freigegeben' AND OLD.ergebnis IS NULL AND (NEW.entschieden_von = NEW.eingereicht_von
                    OR EXISTS (SELECT FROM benutzer_partner WHERE user_id = NEW.entschieden_von AND partner_id = NEW.partner_id)) THEN
                    RAISE EXCEPTION 'Den eigenen Auslagenantrag gibt eine andere Person frei (I21).' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER auslagenantrag_pruefen BEFORE UPDATE ON auslagenantrag FOR EACH ROW EXECUTE FUNCTION pruefe_auslagenantrag();

            CREATE FUNCTION pruefe_auslagenantrag_position() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF (NEW.auslagenantrag_id, NEW.datum, NEW.zweck, NEW.betrag, NEW.kilometer, NEW.dokument_id)
                   IS DISTINCT FROM (OLD.auslagenantrag_id, OLD.datum, OLD.zweck, OLD.betrag, OLD.kilometer, OLD.dokument_id) THEN
                    RAISE EXCEPTION 'Eingereichte Positionen sind fest; nur Kategorie und Projekt lassen sich setzen.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER auslagenantrag_position_pruefen BEFORE UPDATE ON auslagenantrag_position FOR EACH ROW EXECUTE FUNCTION pruefe_auslagenantrag_position();
        SQL);
        Protokoll::fuehren('auslagenantrag', geschuetzt: ['iban_verschluesselt']);
        Protokoll::fuehren('auslagenantrag_position');
        Rechte::fortfuehren('auslagenantrag', 'auslagenantrag_position');
        foreach (['auslagenantrag', 'auslagenantrag_position'] as $tabelle) {
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
        }

        // Die Sicht um Auslagen ergänzen (I64); die übrigen Zweige bleiben, wie sie sind
        $bisher = rtrim((string) DB::scalar("select pg_get_viewdef('nachkontrolle'::regclass, true)"), "; \n");
        DB::statement("CREATE OR REPLACE VIEW nachkontrolle AS {$bisher}
            UNION ALL
            SELECT 'auslagen'::text, a.id, a.entschieden_von, a.entschieden_am,
                   'Auslagenantrag ' || a.id || ' über '
                   || to_char((SELECT sum(p.betrag::numeric) FROM auslagenantrag_position p WHERE p.auslagenantrag_id = a.id), 'FM999G999G990D00') || ' €'
              FROM auslagenantrag a WHERE a.ohne_zweitfreigabe");
    }
};
