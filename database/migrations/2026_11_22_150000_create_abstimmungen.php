<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Abstimmungen in Gremien (Fachkonzept 12.3, 13.6), in der Sitzung oder im Umlauf. Jede Person
 * stimmt selbst mit ihrem Konto ab (Entscheidung 18.11.2026, Konto ↔ Partner über
 * konto_partner).
 *
 *   abstimmung                  Gegenstand im Wortlaut, Gremium, Verfahren, Frist; die Regeln
 *                               (Mehrheit, Beschlussfähigkeit, Umlauf, Befangene) werden bei der
 *                               Eröffnung aus den Vereinsparametern übernommen und bleiben fest
 *   abstimmung_stimmberechtigt  wer bei Eröffnung stimmberechtigt war (aus der Gremienbesetzung)
 *   abstimmung_befangenheit     freiwillige Erklärung oder Ausschluss nach § 34 BGB (I44)
 *   abstimmung_stimme           jede abgegebene Stimme; bis zum Schluss änderbar, es zählt die
 *                               letzte, frühere bleiben als Verlauf stehen
 *   abstimmung_schluss          Ergebnis, berechnet und vom Vorsitz bestätigt, mit dem Beschluss
 *
 * Alles ist Ereignis: Die Anwendung darf nur anfügen. Nach dem Schluss ist nichts mehr möglich.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE abstimmung (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                gremium_id         bigint      NOT NULL REFERENCES gremium (id),
                verfahren          text        NOT NULL CHECK (verfahren IN ('sitzung', 'umlauf')),
                titel              text        NOT NULL CHECK (btrim(titel) <> ''),
                wortlaut           text        NOT NULL CHECK (btrim(wortlaut) <> ''),
                eroeffnet_am       date        NOT NULL,
                frist              date        NOT NULL,
                mehrheit           text        NOT NULL CHECK (mehrheit IN ('abgegeben', 'mitglieder', 'zwei_drittel', 'einstimmig')),
                quorum_prozent     integer     NOT NULL CHECK (quorum_prozent BETWEEN 0 AND 100),
                umlauf_alle        boolean     NOT NULL,
                befangene_anwesend boolean     NOT NULL,
                antrag_id          bigint      REFERENCES antrag (id),
                eroeffnet_von      bigint      REFERENCES users (id),
                eroeffnet_um       timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT abstimmung_frist_nach_eroeffnung CHECK (frist >= eroeffnet_am)
            )
        SQL);
        DB::statement('CREATE INDEX abstimmung_antrag_index ON abstimmung (antrag_id) WHERE antrag_id IS NOT NULL');

        DB::statement(<<<'SQL'
            CREATE TABLE abstimmung_stimmberechtigt (
                abstimmung_id bigint NOT NULL REFERENCES abstimmung (id),
                partner_id    bigint NOT NULL REFERENCES partner (id),
                PRIMARY KEY (abstimmung_id, partner_id)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE abstimmung_befangenheit (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                abstimmung_id bigint      NOT NULL,
                partner_id    bigint      NOT NULL,
                art           text        NOT NULL CHECK (art IN ('freiwillig', 'ausschluss')),
                begruendung   text        NOT NULL CHECK (btrim(begruendung) <> ''),
                erfasst_von   bigint      REFERENCES users (id),
                erfasst_um    timestamptz NOT NULL DEFAULT now(),
                UNIQUE (abstimmung_id, partner_id),
                FOREIGN KEY (abstimmung_id, partner_id) REFERENCES abstimmung_stimmberechtigt (abstimmung_id, partner_id)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE abstimmung_stimme (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                abstimmung_id bigint      NOT NULL,
                partner_id    bigint      NOT NULL,
                stimme        text        NOT NULL CHECK (stimme IN ('ja', 'nein', 'enthaltung')),
                abgegeben_von bigint      NOT NULL REFERENCES users (id),
                abgegeben_um  timestamptz NOT NULL DEFAULT now(),
                FOREIGN KEY (abstimmung_id, partner_id) REFERENCES abstimmung_stimmberechtigt (abstimmung_id, partner_id)
            )
        SQL);
        DB::statement('CREATE INDEX abstimmung_stimme_index ON abstimmung_stimme (abstimmung_id, partner_id, id)');

        DB::statement(<<<'SQL'
            CREATE TABLE abstimmung_schluss (
                abstimmung_id  bigint      PRIMARY KEY REFERENCES abstimmung (id),
                ja             integer     NOT NULL CHECK (ja >= 0),
                nein           integer     NOT NULL CHECK (nein >= 0),
                enthaltung     integer     NOT NULL CHECK (enthaltung >= 0),
                befangen       integer     NOT NULL CHECK (befangen >= 0),
                beschlussfaehig boolean    NOT NULL,
                angenommen     boolean     NOT NULL,
                beschluss_id   bigint      UNIQUE REFERENCES beschluss (id),
                bestaetigt_von bigint      NOT NULL REFERENCES users (id),
                bestaetigt_um  timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT abstimmung_schluss_angenommen_nur_beschlussfaehig CHECK (beschlussfaehig OR NOT angenommen)
            )
        SQL);

        // Eine Stimme nur vom eigenen Konto, nicht von Befangenen und nicht nach dem Schluss; eine
        // Befangenheit ebenfalls nur vor dem Schluss. Die Sperre je Abstimmung ordnet Stimme und Schluss.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_abstimmung_offen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('abstimmung'), NEW.abstimmung_id::int);
                IF EXISTS (SELECT 1 FROM abstimmung_schluss WHERE abstimmung_id = NEW.abstimmung_id) THEN
                    RAISE EXCEPTION 'Die Abstimmung ist geschlossen.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_TABLE_NAME = 'abstimmung_stimme' THEN
                    IF EXISTS (SELECT 1 FROM abstimmung_befangenheit WHERE abstimmung_id = NEW.abstimmung_id AND partner_id = NEW.partner_id) THEN
                        RAISE EXCEPTION 'Wer befangen ist, stimmt nicht mit ab.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NOT EXISTS (SELECT 1 FROM konto_partner k JOIN abstimmung a ON a.id = NEW.abstimmung_id
                                    WHERE k.user_id = NEW.abgegeben_von AND k.partner_id = NEW.partner_id AND k.gueltig @> a.eroeffnet_am) THEN
                        RAISE EXCEPTION 'Abstimmen kann nur die stimmberechtigte Person selbst.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER abstimmung_stimme_pruefen BEFORE INSERT ON abstimmung_stimme
                FOR EACH ROW EXECUTE FUNCTION pruefe_abstimmung_offen();
            CREATE TRIGGER abstimmung_befangenheit_pruefen BEFORE INSERT ON abstimmung_befangenheit
                FOR EACH ROW EXECUTE FUNCTION pruefe_abstimmung_offen();

            CREATE FUNCTION sperre_abstimmung_schluss() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('abstimmung'), NEW.abstimmung_id::int);
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER abstimmung_schluss_sperren BEFORE INSERT ON abstimmung_schluss
                FOR EACH ROW EXECUTE FUNCTION sperre_abstimmung_schluss();
        SQL);

        foreach (['abstimmung' => 'id', 'abstimmung_stimmberechtigt' => 'abstimmung_id', 'abstimmung_befangenheit' => 'id',
            'abstimmung_stimme' => 'id', 'abstimmung_schluss' => 'abstimmung_id'] as $tabelle => $schluessel) {
            Protokoll::fuehren($tabelle, $schluessel);
            Rechte::anfuegen($tabelle);
        }
    }
};
