<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mitgliederversammlung durchführen (Fachkonzept 14.1, 12.4): Vollmachten, Abstimmungs- und Wahlergebnisse
 * und das Protokoll. Die Versammlung selbst (Termin, Tagesordnung, Teilnehmerliste) steht in
 * 2026_12_29_100000_create_versammlung.php.
 *
 * Hart in der Datenbank (nie nur in PHP):
 *  - Eine Vollmacht gilt für genau eine Versammlung; ein Mitglied gibt sie höchstens einmal und gibt sie
 *    nie an sich selbst. Beide stehen als Stimmberechtigte auf der Teilnehmerliste (Trigger). Die Höchstzahl
 *    fremder Stimmen je Person ist ein Vereinsparameter (versammlung.vollmacht_hoechstzahl) und steht darum im Dienst.
 *  - Vollmachten und Ergebnisse gibt es nur bei einer Versammlung, zu der eingeladen wurde und die noch
 *    nicht abgeschlossen ist; das Protokoll auch danach.
 *  - Ein Ergebnis ist ein unveränderliches Ereignis (die Anwendung darf nur anfügen). Es hält die Stimmen
 *    getrennt nach Präsenz und online fest, dazu die Zahl der Stimmen, die zu diesem Zeitpunkt anwesend waren,
 *    und die Regeln, mit denen gezählt wurde (Mehrheit, Beschlussfähigkeit). Eine spätere Änderung des
 *    Vereinsparameters oder der Teilnehmerliste ändert ein altes Ergebnis nie.
 *  - Angenommen heißt: Es gibt einen Beschluss (Präfix des Gremiums „Mitgliederversammlung“). Eine angenommene
 *    Wahl hat außerdem die Besetzung des Amtes. Ein nicht beschlussfähiges Ergebnis ist nie angenommen.
 *  - Das Protokoll ist in Fassungen unveränderlich; eine Berichtigung ist eine neue Fassung mit Begründung.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE versammlung_vollmacht (
                id                  bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                versammlung_id      bigint      NOT NULL REFERENCES versammlung (id),
                vollmachtgeber_id   bigint      NOT NULL REFERENCES partner (id),
                bevollmaechtigter_id bigint     NOT NULL REFERENCES partner (id),
                -- die unterschriebene Vollmacht (Satzung des Beispielvereins: schriftlich)
                dokument_id         bigint      REFERENCES dokument (id),
                erfasst_am          timestamptz NOT NULL DEFAULT now(),
                erfasst_von         bigint      REFERENCES users (id),
                -- Je Versammlung gibt ein Mitglied eine Vollmacht an eine Person
                UNIQUE (versammlung_id, vollmachtgeber_id),
                CONSTRAINT versammlung_vollmacht_nicht_an_sich CHECK (vollmachtgeber_id <> bevollmaechtigter_id)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION versammlung_vollmacht_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                v bigint := CASE WHEN TG_OP = 'DELETE' THEN OLD.versammlung_id ELSE NEW.versammlung_id END;
            BEGIN
                IF (SELECT status FROM versammlung WHERE id = v) <> 'eingeladen' THEN
                    RAISE EXCEPTION 'Vollmachten gibt es nur bei einer Versammlung, zu der eingeladen wurde und die noch nicht abgeschlossen ist.';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                IF TG_OP = 'UPDATE' AND (NEW.versammlung_id IS DISTINCT FROM OLD.versammlung_id
                   OR NEW.vollmachtgeber_id IS DISTINCT FROM OLD.vollmachtgeber_id
                   OR NEW.bevollmaechtigter_id IS DISTINCT FROM OLD.bevollmaechtigter_id) THEN
                    RAISE EXCEPTION 'Eine Vollmacht wird nicht umgeschrieben; sie wird zurückgenommen und neu erteilt.';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    -- Wer eine Stimme abgeben will, hat selbst eine (Momentaufnahme der Teilnehmerliste)
                    IF NOT EXISTS (SELECT 1 FROM versammlung_teilnahme WHERE versammlung_id = v AND partner_id = NEW.vollmachtgeber_id AND stimmberechtigt) THEN
                        RAISE EXCEPTION 'Der Vollmachtgeber ist auf der Teilnehmerliste nicht stimmberechtigt.';
                    END IF;
                    IF NOT EXISTS (SELECT 1 FROM versammlung_teilnahme WHERE versammlung_id = v AND partner_id = NEW.bevollmaechtigter_id AND stimmberechtigt) THEN
                        RAISE EXCEPTION 'Der Bevollmächtigte ist auf der Teilnehmerliste nicht stimmberechtigt.';
                    END IF;
                    -- Keine Kette: Wer selbst vertreten wird, vertritt niemanden, und umgekehrt
                    IF EXISTS (SELECT 1 FROM versammlung_vollmacht WHERE versammlung_id = v
                                AND (vollmachtgeber_id = NEW.bevollmaechtigter_id OR bevollmaechtigter_id = NEW.vollmachtgeber_id)) THEN
                        RAISE EXCEPTION 'Eine Vollmacht lässt sich nicht weitergeben: Wer vertreten wird, vertritt niemanden, und wer vertritt, wird nicht selbst vertreten.';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER versammlung_vollmacht_pruefen BEFORE INSERT OR UPDATE OR DELETE ON versammlung_vollmacht
                       FOR EACH ROW EXECUTE FUNCTION versammlung_vollmacht_pruefen()');

        DB::statement(<<<'SQL'
            CREATE TABLE versammlung_abstimmung (
                id                  bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                versammlung_id      bigint      NOT NULL REFERENCES versammlung (id),
                top_id              bigint      REFERENCES versammlung_top (id),
                art                 text        NOT NULL CHECK (art IN ('beschluss', 'wahl')),
                titel               text        NOT NULL CHECK (btrim(titel) <> ''),
                wortlaut            text        NOT NULL CHECK (btrim(wortlaut) <> ''),
                -- Geheim abgestimmt: das Ergebnis steht fest, wer wie gestimmt hat, nirgends (Online nur, wenn das Werkzeug es zusichert)
                geheim              boolean     NOT NULL DEFAULT false,
                -- die Regeln, mit denen gezählt wurde (Vereinsparameter ändern sich später, 5.12 Regel 2)
                mehrheit            text        NOT NULL CHECK (mehrheit IN ('abgegeben', 'mitglieder', 'zwei_drittel', 'einstimmig', 'alle')),
                quorum_prozent      integer     NOT NULL CHECK (quorum_prozent BETWEEN 0 AND 100),
                -- Stimmen vor Ort und über das externe Abstimmungswerkzeug (14.1)
                praesenz_ja         integer     NOT NULL DEFAULT 0 CHECK (praesenz_ja >= 0),
                praesenz_nein       integer     NOT NULL DEFAULT 0 CHECK (praesenz_nein >= 0),
                praesenz_enthaltung integer     NOT NULL DEFAULT 0 CHECK (praesenz_enthaltung >= 0),
                online_ja           integer     NOT NULL DEFAULT 0 CHECK (online_ja >= 0),
                online_nein         integer     NOT NULL DEFAULT 0 CHECK (online_nein >= 0),
                online_enthaltung   integer     NOT NULL DEFAULT 0 CHECK (online_enthaltung >= 0),
                -- Momentaufnahme zum Zeitpunkt der Abstimmung: alle Stimmen, davon anwesende (mit Vollmachten)
                stimmen_gesamt      integer     NOT NULL CHECK (stimmen_gesamt > 0),
                stimmen_anwesend    integer     NOT NULL CHECK (stimmen_anwesend >= 0 AND stimmen_anwesend <= stimmen_gesamt),
                beschlussfaehig     boolean     NOT NULL,
                angenommen          boolean     NOT NULL,
                -- Ergebnisprotokoll des externen Werkzeugs
                werkzeug_dokument_id bigint     REFERENCES dokument (id),
                beschluss_id        bigint      UNIQUE REFERENCES beschluss (id),
                -- nur bei einer Wahl: wer wird für welches Amt gewählt, bis wann, und die daraus entstandene Besetzung
                amt_id              bigint      REFERENCES amt (id),
                kandidat_id         bigint      REFERENCES partner (id),
                amtszeit_bis        date,
                besetzung_id        bigint      UNIQUE REFERENCES amtsbesetzung (id),
                erfasst_am          timestamptz NOT NULL DEFAULT now(),
                erfasst_von         bigint      REFERENCES users (id),
                CONSTRAINT versammlung_abstimmung_summe CHECK (
                    praesenz_ja + praesenz_nein + praesenz_enthaltung + online_ja + online_nein + online_enthaltung <= stimmen_anwesend),
                CONSTRAINT versammlung_abstimmung_angenommen CHECK (NOT angenommen OR beschlussfaehig),
                CONSTRAINT versammlung_abstimmung_beschluss CHECK (angenommen = (beschluss_id IS NOT NULL)),
                CONSTRAINT versammlung_abstimmung_wahl CHECK (
                    (art = 'wahl') = (amt_id IS NOT NULL AND kandidat_id IS NOT NULL)
                    AND (art = 'wahl' OR (amtszeit_bis IS NULL AND besetzung_id IS NULL))
                    AND ((art = 'wahl' AND angenommen) = (besetzung_id IS NOT NULL))),
                -- Ohne Werkzeug gibt es keine Online-Stimmen; der Dienst prüft zusätzlich die Form der Versammlung
                CONSTRAINT versammlung_abstimmung_online_dokument CHECK (
                    werkzeug_dokument_id IS NULL OR online_ja + online_nein + online_enthaltung > 0)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION versammlung_abstimmung_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF (SELECT status FROM versammlung WHERE id = NEW.versammlung_id) <> 'eingeladen' THEN
                    RAISE EXCEPTION 'Ergebnisse erfasst man bei einer Versammlung, zu der eingeladen wurde und die noch nicht abgeschlossen ist.';
                END IF;
                IF NEW.top_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM versammlung_top WHERE id = NEW.top_id AND versammlung_id = NEW.versammlung_id) THEN
                    RAISE EXCEPTION 'Der Tagesordnungspunkt gehört nicht zu dieser Versammlung.';
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER versammlung_abstimmung_pruefen BEFORE INSERT ON versammlung_abstimmung
                       FOR EACH ROW EXECUTE FUNCTION versammlung_abstimmung_pruefen()');

        DB::statement(<<<'SQL'
            CREATE TABLE versammlung_protokoll (
                id             bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                versammlung_id bigint      NOT NULL REFERENCES versammlung (id),
                fassung        integer     NOT NULL CHECK (fassung > 0),
                text           text        NOT NULL CHECK (btrim(text) <> ''),
                -- ab der zweiten Fassung: warum sie die vorige ersetzt
                begruendung    text        CHECK (begruendung IS NULL OR btrim(begruendung) <> ''),
                erstellt_am    timestamptz NOT NULL DEFAULT now(),
                erstellt_von   bigint      REFERENCES users (id),
                UNIQUE (versammlung_id, fassung),
                CONSTRAINT versammlung_protokoll_begruendung CHECK ((fassung = 1) = (begruendung IS NULL))
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION versammlung_protokoll_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF (SELECT status FROM versammlung WHERE id = NEW.versammlung_id) = 'geplant' THEN
                    RAISE EXCEPTION 'Ein Protokoll gibt es erst, wenn zur Versammlung eingeladen wurde.';
                END IF;
                IF NEW.fassung <> 1 + coalesce((SELECT max(fassung) FROM versammlung_protokoll WHERE versammlung_id = NEW.versammlung_id), 0) THEN
                    RAISE EXCEPTION 'Die Fassungen des Protokolls zählen lückenlos.';
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER versammlung_protokoll_pruefen BEFORE INSERT ON versammlung_protokoll
                       FOR EACH ROW EXECUTE FUNCTION versammlung_protokoll_pruefen()');

        // Keine eigenen Indizes: je Versammlung einige Zeilen (datenmodell.md › Indizes)
        Protokoll::fuehren('versammlung_vollmacht');
        Rechte::schreiben('versammlung_vollmacht');
        foreach (['versammlung_abstimmung', 'versammlung_protokoll'] as $tabelle) {
            Protokoll::fuehren($tabelle);
            Rechte::anfuegen($tabelle);
        }
    }
};
