<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Regelwerke und Formularfassungen (Fachkonzept 12.5, I56 bis I61). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE regelwerk (
                id           bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art          text        NOT NULL CHECK (art IN ('satzung', 'beitragsordnung', 'foerderrichtlinie', 'erstattungsordnung', 'datenschutzordnung', 'geschaeftsordnung', 'datenschutzhinweise', 'impressum', 'sonstige')),
                bezeichnung  text        NOT NULL UNIQUE CHECK (btrim(bezeichnung) <> ''),
                organ        text        NOT NULL CHECK (organ IN ('mitgliederversammlung', 'vorstand')),
                oeffentlich  boolean     NOT NULL DEFAULT false,
                angelegt_am  timestamptz NOT NULL DEFAULT now()
            );
            COMMENT ON TABLE regelwerk IS 'Vorstand: Satzung, Ordnung, Richtlinie oder Pflichttext des Vereins';
            CREATE UNIQUE INDEX regelwerk_art_einmal ON regelwerk (art) WHERE art NOT IN ('geschaeftsordnung', 'sonstige');

            CREATE TABLE regelwerk_fassung (
                id                bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                regelwerk_id      bigint      NOT NULL REFERENCES regelwerk (id),
                nummer            int         NOT NULL CHECK (nummer > 0),
                dokument_id       bigint      NOT NULL REFERENCES dokument (id),
                aenderungen       text        CHECK (btrim(aenderungen) <> ''),
                angelegt_am       timestamptz NOT NULL DEFAULT now(),
                angelegt_von      bigint      NOT NULL REFERENCES users (id),
                gilt_ab           date,
                beschluss_id      bigint      REFERENCES beschluss (id),
                beschluss_hinweis text        CHECK (btrim(beschluss_hinweis) <> ''),
                beschlossen_am    date,
                eingetragen_am    date,
                eingetragen_von   bigint      REFERENCES users (id),
                CONSTRAINT regelwerk_fassung_nummer UNIQUE (regelwerk_id, nummer),
                CONSTRAINT regelwerk_fassung_gilt_ab_einmal UNIQUE (regelwerk_id, gilt_ab),
                -- I58: nur mit Beschluss. Der Hinweis steht für Beschlüsse aus der Zeit vor Fundus, nur bei der ersten Fassung
                CONSTRAINT regelwerk_fassung_beschluss CHECK ((gilt_ab IS NULL) = (beschlossen_am IS NULL) AND num_nonnulls(beschluss_id, beschluss_hinweis) = (gilt_ab IS NOT NULL)::int
                    AND (beschluss_hinweis IS NULL OR nummer = 1) AND (beschlossen_am IS NULL OR beschlossen_am <= gilt_ab)),
                CONSTRAINT regelwerk_fassung_eintragung CHECK ((eingetragen_am IS NULL) = (eingetragen_von IS NULL) AND (eingetragen_am IS NULL OR gilt_ab IS NOT NULL))
            );
            COMMENT ON TABLE regelwerk_fassung IS 'Vorstand: Fassung eines Regelwerks mit Wortlaut, Beschluss und Gültigkeit';

            -- Wirksam ab: bei der Satzung frühestens mit der Eintragung (§ 71 BGB, I56); sonst mit „gilt ab“. Das Ende ergibt
            -- sich aus der nächsten Fassung, darum gibt es keine Lücken und keine Überschneidungen (I57).
            CREATE FUNCTION regelwerk_fassung_wirksam(f regelwerk_fassung) RETURNS date LANGUAGE sql STABLE AS $$
                SELECT CASE WHEN f.gilt_ab IS NULL THEN NULL
                            WHEN (SELECT art FROM regelwerk r WHERE r.id = f.regelwerk_id) = 'satzung' THEN CASE WHEN f.eingetragen_am IS NULL THEN NULL ELSE greatest(f.gilt_ab, f.eingetragen_am) END
                            ELSE f.gilt_ab END
            $$;
            CREATE FUNCTION regelwerk_fassung_am(regelwerk bigint, tag date) RETURNS bigint LANGUAGE sql STABLE AS $$
                SELECT f.id FROM regelwerk_fassung f WHERE f.regelwerk_id = regelwerk AND regelwerk_fassung_wirksam(f) <= tag ORDER BY f.nummer DESC LIMIT 1
            $$;

            CREATE FUNCTION regelwerk_fassung_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.eingetragen_am IS NOT NULL AND (SELECT art FROM regelwerk WHERE id = NEW.regelwerk_id) <> 'satzung' THEN
                    RAISE EXCEPTION 'Eingetragen wird nur die Satzung (§ 71 BGB).';
                END IF;
                IF NEW.gilt_ab IS NOT NULL AND EXISTS (SELECT 1 FROM regelwerk_fassung f WHERE f.regelwerk_id = NEW.regelwerk_id AND f.id <> NEW.id
                       AND ((f.nummer < NEW.nummer AND f.gilt_ab >= NEW.gilt_ab) OR (f.nummer > NEW.nummer AND f.gilt_ab <= NEW.gilt_ab))) THEN
                    RAISE EXCEPTION 'Eine spätere Fassung gilt auch später.';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER regelwerk_fassung_pruefen BEFORE INSERT OR UPDATE ON regelwerk_fassung FOR EACH ROW EXECUTE FUNCTION regelwerk_fassung_pruefen();

            CREATE TABLE regelwerk_fassung_parameter (
                id                   bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                regelwerk_fassung_id bigint      NOT NULL REFERENCES regelwerk_fassung (id),
                parameter_schluessel text        NOT NULL REFERENCES parameter_definition (schluessel),
                fundstelle           text        NOT NULL CHECK (btrim(fundstelle) <> ''),
                geprueft_am          timestamptz NOT NULL DEFAULT now(),
                geprueft_von         bigint      NOT NULL REFERENCES users (id)
            );
            COMMENT ON TABLE regelwerk_fassung_parameter IS 'Vorstand: auf welcher Fassung und Fundstelle ein Vereinsparameter beruht';

            CREATE TABLE formular_fassung (
                id             bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art            text        NOT NULL CHECK (art IN ('mitgliedsantrag', 'foerderantrag', 'spende', 'kontakt', 'veranstaltung')),
                nummer         int         NOT NULL CHECK (nummer > 0),
                einleitung     text        CHECK (btrim(einleitung) <> ''),
                erklaerung     text        CHECK (btrim(erklaerung) <> ''),
                angelegt_am    timestamptz NOT NULL DEFAULT now(),
                angelegt_von   bigint      NOT NULL REFERENCES users (id),
                gilt_ab        date,
                freigegeben_am timestamptz,
                freigegeben_von bigint     REFERENCES users (id),
                zweite_am      timestamptz,
                zweite_von     bigint      REFERENCES users (id),
                CONSTRAINT formular_fassung_nummer UNIQUE (art, nummer),
                CONSTRAINT formular_fassung_text CHECK (num_nonnulls(einleitung, erklaerung) > 0),
                CONSTRAINT formular_fassung_freigabe CHECK ((freigegeben_am IS NULL) = (freigegeben_von IS NULL) AND (freigegeben_am IS NULL) = (gilt_ab IS NULL)),
                CONSTRAINT formular_fassung_zweite CHECK ((zweite_am IS NULL) = (zweite_von IS NULL) AND (zweite_am IS NULL OR freigegeben_am IS NOT NULL) AND zweite_von IS DISTINCT FROM freigegeben_von OR zweite_von IS NULL)
            );
            COMMENT ON TABLE formular_fassung IS 'Formulare: Fassung der Texte eines öffentlichen Formulars';
            CREATE TABLE formular_fassung_grundlage (
                formular_fassung_id  bigint NOT NULL REFERENCES formular_fassung (id),
                regelwerk_fassung_id bigint NOT NULL REFERENCES regelwerk_fassung (id),
                PRIMARY KEY (formular_fassung_id, regelwerk_fassung_id)
            );
            COMMENT ON TABLE formular_fassung_grundlage IS 'Formulare: Regelwerksfassungen, auf denen eine Formularfassung beruht';

            -- Vorgänge merken sich ihre Grundlage (G6, I60): Die Datenbank schreibt sie beim Entstehen, kein Dienst kann es vergessen
            CREATE TABLE vorgang_grundlage (
                id                   bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                regelwerk_fassung_id bigint NOT NULL REFERENCES regelwerk_fassung (id),
                stichtag             date   NOT NULL,
                mitgliedschaft_id    bigint REFERENCES mitgliedschaft (id),
                antrag_id            bigint REFERENCES antrag (id),
                sepa_mandat_id       bigint REFERENCES sepa_mandat (id),
                auslagenantrag_id    bigint REFERENCES auslagenantrag (id),
                beitragslauf_id      bigint REFERENCES beitragslauf (id),
                abstimmung_id        bigint REFERENCES abstimmung (id),
                CONSTRAINT vorgang_grundlage_ein_vorgang CHECK (num_nonnulls(mitgliedschaft_id, antrag_id, sepa_mandat_id, auslagenantrag_id, beitragslauf_id, abstimmung_id) = 1),
                CONSTRAINT vorgang_grundlage_einmal UNIQUE NULLS NOT DISTINCT (regelwerk_fassung_id, mitgliedschaft_id, antrag_id, sepa_mandat_id, auslagenantrag_id, beitragslauf_id, abstimmung_id)
            );
            COMMENT ON TABLE vorgang_grundlage IS 'Vorstand: Regelwerksfassungen, die am Stichtag eines Vorgangs galten';

            CREATE FUNCTION vorgang_grundlage_merken() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                spalte text := TG_ARGV[0];
                arten  text[] := string_to_array(TG_ARGV[1], ',');
                vorgang bigint;
                tag     date;
            BEGIN
                vorgang := CASE TG_TABLE_NAME WHEN 'mitgliedschaft_status' THEN (to_jsonb(NEW)->>'mitgliedschaft_id')::bigint WHEN 'auslagenantrag_position' THEN (to_jsonb(NEW)->>'auslagenantrag_id')::bigint ELSE (to_jsonb(NEW)->>'id')::bigint END;
                tag := CASE TG_TABLE_NAME
                    WHEN 'mitgliedschaft_status' THEN lower((to_jsonb(NEW)->>'gueltig')::daterange)
                    WHEN 'antrag' THEN (to_jsonb(NEW)->>'eingang_am')::date
                    WHEN 'sepa_mandat' THEN (to_jsonb(NEW)->>'erteilt_am')::date
                    WHEN 'auslagenantrag_position' THEN (to_jsonb(NEW)->>'datum')::date
                    WHEN 'beitragslauf' THEN lower((to_jsonb(NEW)->>'zeitraum')::daterange)
                    ELSE (to_jsonb(NEW)->>'eroeffnet_am')::date END;
                -- Beitritt: nur der erste Zustand zählt
                IF TG_TABLE_NAME = 'mitgliedschaft_status' AND EXISTS (SELECT 1 FROM vorgang_grundlage g WHERE g.mitgliedschaft_id = vorgang) THEN
                    RETURN NULL;
                END IF;
                EXECUTE format('INSERT INTO vorgang_grundlage (regelwerk_fassung_id, stichtag, %I)
                                SELECT f, $1, $2 FROM (SELECT regelwerk_fassung_am(r.id, $1) AS f FROM regelwerk r WHERE r.art = ANY ($3)) x WHERE f IS NOT NULL ON CONFLICT DO NOTHING', spalte)
                    USING tag, vorgang, arten;
                RETURN NULL;
            END
            $$;
            CREATE TRIGGER vorgang_grundlage AFTER INSERT ON mitgliedschaft_status FOR EACH ROW EXECUTE FUNCTION vorgang_grundlage_merken('mitgliedschaft_id', 'satzung,beitragsordnung,datenschutzhinweise');
            CREATE TRIGGER vorgang_grundlage AFTER INSERT ON antrag FOR EACH ROW EXECUTE FUNCTION vorgang_grundlage_merken('antrag_id', 'foerderrichtlinie');
            CREATE TRIGGER vorgang_grundlage AFTER INSERT ON sepa_mandat FOR EACH ROW EXECUTE FUNCTION vorgang_grundlage_merken('sepa_mandat_id', 'datenschutzhinweise');
            CREATE TRIGGER vorgang_grundlage AFTER INSERT ON auslagenantrag_position FOR EACH ROW EXECUTE FUNCTION vorgang_grundlage_merken('auslagenantrag_id', 'erstattungsordnung');
            CREATE TRIGGER vorgang_grundlage AFTER INSERT ON beitragslauf FOR EACH ROW EXECUTE FUNCTION vorgang_grundlage_merken('beitragslauf_id', 'beitragsordnung');
            CREATE TRIGGER vorgang_grundlage AFTER INSERT ON abstimmung FOR EACH ROW EXECUTE FUNCTION vorgang_grundlage_merken('abstimmung_id', 'satzung,geschaeftsordnung');
        SQL);
        Abschluss::gruppen('regelwerk_fassung', [['gilt_ab', 'beschluss_id', 'beschluss_hinweis', 'beschlossen_am'], ['eingetragen_am', 'eingetragen_von']]);
        Abschluss::gruppen('formular_fassung', [['freigegeben_am', 'freigegeben_von', 'gilt_ab'], ['zweite_am', 'zweite_von']]);
        foreach (['regelwerk', 'regelwerk_fassung', 'regelwerk_fassung_parameter', 'formular_fassung'] as $tabelle) {
            Protokoll::fuehren($tabelle);
        }
        Protokoll::fuehren('formular_fassung_grundlage', 'formular_fassung_id');
        Protokoll::fuehren('vorgang_grundlage');
        Rechte::fortfuehren('regelwerk');
        Rechte::anfuegen('regelwerk_fassung', 'regelwerk_fassung_parameter', 'formular_fassung', 'formular_fassung_grundlage', 'vorgang_grundlage');
    }
};
