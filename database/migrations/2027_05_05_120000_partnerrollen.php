<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rollen eines Partners (Fachkonzept 5.2; 18.12.2026: „Partner sollen verschiedene Rollen haben können
 * (Organisation, Mitglied, Lehrer, Schüler, Vorstand). Ein Partner kann mehrere Rollen auf sich vereinen.“
 * Entscheidung „Abgeleitet + Katalog“).
 *
 *   abgeleitet          Organisation (Partnertyp), Mitglied (mitgliedschaft_am) und Vorstand (Amt im Gremium
 *                       „vorstand“) stehen schon in Fundus. Sie werden nie gepflegt, sondern zum Stichtag berechnet,
 *                       damit es keine zweite Wahrheit gibt.
 *   partnerrolle        Katalog der gepflegten Rollen (Lehrer/in, Schüler/in …), vom Verein erweiterbar.
 *   partner_rolle       Zeitreihe je Partner und Rolle mit Gültigkeit = von–bis. „Wer war 2026 Lehrer/in?“ ist direkt
 *                       beantwortbar. Mehrere Rollen gleichzeitig sind die Regel.
 *   partner_rollen_am   Tabellenfunktion: alle Rollen aller Partner an einem Stichtag, abgeleitete und gepflegte (E-53).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->katalog();
        $this->zeitreihe();
        $this->funktion();
    }

    private function katalog(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE partnerrolle (
                schluessel  text    PRIMARY KEY CHECK (schluessel ~ '^[a-z0-9_]+$'),
                bezeichnung text    NOT NULL UNIQUE CHECK (btrim(bezeichnung) <> ''),
                gilt_fuer   text    NOT NULL DEFAULT 'person' CHECK (gilt_fuer IN ('person', 'organisation', 'beide')),
                reihenfolge integer NOT NULL DEFAULT 0,
                aktiv       boolean NOT NULL DEFAULT true
            );
            COMMENT ON TABLE partnerrolle IS 'Mitglieder: Katalog der gepflegten Rollen (Lehrer/in, Schüler/in …); Organisation, Mitglied, Vorstand sind abgeleitet';

            -- Die abgeleiteten Schlüssel sind vergeben: eine gepflegte Rolle darf nie so heißen
            ALTER TABLE partnerrolle ADD CONSTRAINT partnerrolle_nicht_abgeleitet
                CHECK (schluessel NOT IN ('organisation', 'mitglied', 'vorstand'));

            INSERT INTO partnerrolle (schluessel, bezeichnung, gilt_fuer, reihenfolge) VALUES
                ('lehrkraft', 'Lehrer/in', 'person', 10),
                ('schueler', 'Schüler/in', 'person', 20);
        SQL);

        Protokoll::fuehren('partnerrolle', 'schluessel');
        Rechte::schreiben('partnerrolle');
    }

    private function zeitreihe(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE partner_rolle (
                id           bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id   bigint    NOT NULL REFERENCES partner (id),
                partnerrolle text      NOT NULL REFERENCES partnerrolle (schluessel),
                gueltig      daterange NOT NULL,
                CONSTRAINT partner_rolle_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT partner_rolle_ohne_ueberschneidung UNIQUE (partner_id, partnerrolle, gueltig WITHOUT OVERLAPS)
            );
            COMMENT ON TABLE partner_rolle IS 'Mitglieder: gepflegte Rolle eines Partners mit Gültigkeit (von–bis)';

            -- Partnertyp passt zur Rolle (Schüler/in nur an einer Person); Familien haben keine gepflegten Rollen
            CREATE FUNCTION partner_rolle_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_typ text;
                v_gilt text;
            BEGIN
                SELECT typ INTO v_typ FROM partner WHERE id = NEW.partner_id;
                SELECT gilt_fuer INTO v_gilt FROM partnerrolle WHERE schluessel = NEW.partnerrolle;
                IF NOT (v_gilt = 'beide' AND v_typ IN ('person', 'organisation') OR v_gilt = v_typ) THEN
                    RAISE EXCEPTION 'Die Rolle „%“ passt nicht zu diesem Partner.', NEW.partnerrolle
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER partner_rolle_pruefen BEFORE INSERT OR UPDATE ON partner_rolle
                FOR EACH ROW EXECUTE FUNCTION partner_rolle_pruefen();
        SQL);
        // Der zeitliche Schlüssel beginnt mit partner_id und dient als Index des Fremdschlüssels (E-47)

        Protokoll::fuehren('partner_rolle');
        Rechte::schreiben('partner_rolle');
    }

    private function funktion(): void
    {
        // Tabellenfunktion statt skalarer Funktion, damit PostgreSQL sie einbettet (E-53)
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION partner_rollen_am(p_stichtag date)
            RETURNS TABLE (partner_id bigint, rolle text, bezeichnung text, abgeleitet boolean, reihenfolge integer)
            LANGUAGE sql STABLE
            AS $$
                SELECT p.id, 'organisation', 'Organisation', true, 1
                  FROM fundus.partner p WHERE p.typ = 'organisation'
                UNION ALL
                SELECT m.partner_id, 'mitglied', 'Mitglied', true, 2
                  FROM fundus.mitgliedschaft_am(p_stichtag) m WHERE m.mitglied
                UNION ALL
                SELECT DISTINCT b.partner_id, 'vorstand', 'Vorstand', true, 3
                  FROM fundus.amt_besetzung b
                  JOIN fundus.amt a ON a.id = b.amt_id
                  JOIN fundus.gremium g ON g.id = a.gremium_id AND g.art = 'vorstand'
                 WHERE b.gueltig @> p_stichtag
                UNION ALL
                SELECT r.partner_id, k.schluessel, k.bezeichnung, false, 100 + k.reihenfolge
                  FROM fundus.partner_rolle r
                  JOIN fundus.partnerrolle k ON k.schluessel = r.partnerrolle
                 WHERE r.gueltig @> p_stichtag
            $$;
            COMMENT ON FUNCTION partner_rollen_am(date) IS 'Alle Rollen aller Partner am Stichtag: abgeleitet (Organisation, Mitglied, Vorstand) und gepflegt (partner_rolle)';
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION partner_rollen_am(date) TO '.Rechte::ANWENDUNG);
    }
};
