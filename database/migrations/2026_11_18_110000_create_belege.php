<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Belege und Festschreiben (Fachkonzept 5.4.11, 10.6, 10.8).
 *
 *   Belegart          Katalog (Rechnung, Quittung, Kontoauszug, Eigenbeleg …)
 *   Beleg             Nachweis mit Belegnummer; die Datei ist ein Dokument aus dem DMS (11.7)
 *   Belegverknüpfung  Beleg ↔ Buchung, n:m (ein Kontoauszug belegt viele Buchungen,
 *                     eine Buchung kann Rechnung und Zahlungsnachweis haben)
 *
 * Die Integritätsregeln prüft die Datenbank selbst:
 *   I14/I20  Belegnummern sind je Geschäftsjahr eindeutig, ein Beleg wird nie gelöscht;
 *            ein stornierter Beleg behält seine Nummer
 *   I18      Festschreiben nur mit mindestens einem gültigen Beleg (bei einem Eigenbeleg: bestätigt
 *            oder ausdrücklich ohne Zweitfreigabe)
 *   I19      Belege einer festgeschriebenen Buchung bleiben, wie sie sind
 *   I63      Einen Eigenbeleg bestätigt eine andere Person als die, die ihn angelegt hat
 *
 * Storno von Buchungen folgt in einer eigenen Migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->belegart();
        $this->beleg();
        $this->verknuepfung();
        $this->festschreiben();
    }

    /**
     * Belegarten aus 10.6. Jede Art (außer dem Eigenbeleg, der keine Datei braucht) schlägt eine
     * Dokumentart vor: Wer eine Rechnung als Beleg hochlädt, legt damit ein Dokument der Art
     * „Rechnung“ ab, und die Sichtbarkeit folgt wie bei jedem Dokument der Dokumentart (11.7).
     */
    private function belegart(): void
    {
        // Zwei Dokumentarten fehlen bisher, weil es sie erst mit dem Kassenbuch gibt
        foreach ([
            ['kassenzaehlprotokoll', 'Kassenzählprotokoll'],
            ['systembeleg',          'Systembeleg'],
        ] as [$schluessel, $bezeichnung]) {
            DB::insert(
                "insert into dokumentart (schluessel, bezeichnung, bereich, recht_sehen, aufbewahrungsklasse, extern_ausgeschlossen, reihenfolge)
                 select ?, ?, 'Finanzen', 'kassenbuch_einzeln_sehen', 'buchungsbeleg', false, max(reihenfolge) + 1 from dokumentart",
                [$schluessel, $bezeichnung],
            );
        }

        DB::statement(<<<'SQL'
            CREATE TABLE belegart (
                schluessel   text    PRIMARY KEY CHECK (schluessel ~ '^[a-z][a-z0-9_]*$'),
                bezeichnung  text    NOT NULL UNIQUE,
                dokumentart  text    REFERENCES dokumentart (schluessel),
                aktiv        boolean NOT NULL DEFAULT true,
                reihenfolge  integer NOT NULL UNIQUE
            )
        SQL);

        //   schlüssel               bezeichnung              Dokumentart
        $arten = [
            ['rechnung',             'Rechnung',              'rechnung'],
            ['e_rechnung',           'E-Rechnung',            'e_rechnung'],
            ['quittung',             'Quittung',              'quittung'],
            ['kontoauszug',          'Kontoauszug',           'kontoauszug'],
            ['bankmitteilung',       'Bankmitteilung',        'bankmitteilung'],
            ['vertrag',              'Vertrag',               'vertrag'],
            ['bescheid',             'Bescheid',              'bescheid'],
            ['eigenbeleg',           'Eigenbeleg',            null],
            ['kassenzaehlprotokoll', 'Kassenzählprotokoll',   'kassenzaehlprotokoll'],
            ['systembeleg',          'Systembeleg',           'systembeleg'],
        ];
        foreach ($arten as $i => [$schluessel, $bezeichnung, $dokumentart]) {
            DB::insert(
                'insert into belegart (schluessel, bezeichnung, dokumentart, reihenfolge) values (?, ?, ?, ?)',
                [$schluessel, $bezeichnung, $dokumentart, $i + 1],
            );
        }

        Protokoll::fuehren('belegart', 'schluessel');
        Rechte::lesen('belegart');
    }

    /**
     * Ein Beleg ist nachgewiesen durch eine Datei (Dokument), einen physischen Ablageort (Ordner,
     * Fach, wie die Excel-Spalte „abgelegt“) oder, beim Eigenbeleg, durch Begründung und
     * Bestätigung. Ein Dokument ist höchstens ein Beleg: Sonst bekäme dasselbe Papier zwei Nummern.
     *
     * Ein Beleg wird nie gelöscht (I20). Ein irrtümlich angelegter wird storniert und behält seine
     * Nummer, damit die Nummernfolge lückenlos bleibt.
     */
    private function beleg(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE beleg (
                id                     bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                geschaeftsjahr_id      bigint        NOT NULL REFERENCES geschaeftsjahr (id),
                belegnummer            text          NOT NULL CHECK (btrim(belegnummer) <> ''),
                belegart               text          NOT NULL REFERENCES belegart (schluessel),
                belegdatum             date          NOT NULL,
                aussteller             text,
                betrag                 numeric(14,2) CHECK (betrag <> 0),
                dokument_id            bigint        UNIQUE REFERENCES dokument (id),
                ablageort              text,
                -- Eigenbeleg (10.6): warum es keinen Fremdbeleg gibt
                eigenbeleg_begruendung text,
                -- Freigabe „Eigenbeleg“ war ausgeschaltet: keine Bestätigung nötig, Nachkontrolle (I64)
                ohne_zweitfreigabe     boolean       NOT NULL DEFAULT false,
                bestaetigt_von         bigint        REFERENCES users (id),
                bestaetigt_am          timestamptz,
                storniert_von          bigint        REFERENCES users (id),
                storniert_am           timestamptz,
                storno_grund           text,
                angelegt_von           bigint        REFERENCES users (id),
                angelegt_am            timestamptz   NOT NULL DEFAULT now(),
                UNIQUE (geschaeftsjahr_id, belegnummer),
                CONSTRAINT beleg_nachweis CHECK (
                    dokument_id IS NOT NULL OR btrim(coalesce(ablageort, '')) <> '' OR belegart = 'eigenbeleg'),
                -- Ein Eigenbeleg nennt Begründung, Betrag, Datum und Aussteller (10.6)
                CONSTRAINT beleg_eigenbeleg CHECK (
                    (belegart = 'eigenbeleg') = (eigenbeleg_begruendung IS NOT NULL)
                    AND (belegart <> 'eigenbeleg' OR (btrim(eigenbeleg_begruendung) <> '' AND betrag IS NOT NULL
                                                      AND btrim(coalesce(aussteller, '')) <> ''))),
                CONSTRAINT beleg_bestaetigung CHECK (
                    (bestaetigt_von IS NULL) = (bestaetigt_am IS NULL)
                    AND (bestaetigt_von IS NULL OR (belegart = 'eigenbeleg' AND NOT ohne_zweitfreigabe))
                    AND (NOT ohne_zweitfreigabe OR belegart = 'eigenbeleg')),
                -- I63: nicht die Person, die den Eigenbeleg angelegt hat
                CONSTRAINT beleg_vier_augen CHECK (bestaetigt_von IS DISTINCT FROM angelegt_von OR bestaetigt_von IS NULL),
                CONSTRAINT beleg_storno CHECK (
                    (storniert_am IS NULL) = (storno_grund IS NULL)
                    AND (storniert_von IS NULL OR storniert_am IS NOT NULL)
                    AND (storno_grund IS NULL OR btrim(storno_grund) <> ''))
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION beleg_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                jahr record;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Belege werden nicht gelöscht; ein irrtümlicher Beleg wird storniert und behält seine Nummer (I20).'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF TG_OP = 'INSERT' THEN
                    SELECT bezeichnung, status INTO jahr FROM geschaeftsjahr WHERE id = NEW.geschaeftsjahr_id;
                    IF jahr.status = 'abgeschlossen' THEN
                        RAISE EXCEPTION 'Geschäftsjahr % ist abgeschlossen (I12).', jahr.bezeichnung
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.bestaetigt_von IS NOT NULL OR NEW.storniert_am IS NOT NULL THEN
                        RAISE EXCEPTION 'Bestätigung und Storno kommen nach dem Anlegen.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                -- Nummer, Jahr, Art und Herkunft ändern sich nie
                IF (NEW.id, NEW.geschaeftsjahr_id, NEW.belegnummer, NEW.belegart, NEW.eigenbeleg_begruendung,
                    NEW.ohne_zweitfreigabe, NEW.angelegt_von, NEW.angelegt_am)
                   IS DISTINCT FROM
                   (OLD.id, OLD.geschaeftsjahr_id, OLD.belegnummer, OLD.belegart, OLD.eigenbeleg_begruendung,
                    OLD.ohne_zweitfreigabe, OLD.angelegt_von, OLD.angelegt_am) THEN
                    RAISE EXCEPTION 'Nummer, Geschäftsjahr und Art eines Belegs ändern sich nicht (I20).'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF OLD.storniert_am IS NOT NULL THEN
                    RAISE EXCEPTION 'Beleg % ist storniert und ändert sich nicht mehr.', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.bestaetigt_von IS NOT NULL AND (NEW.bestaetigt_von, NEW.bestaetigt_am) IS DISTINCT FROM (OLD.bestaetigt_von, OLD.bestaetigt_am) THEN
                    RAISE EXCEPTION 'Der Eigenbeleg ist schon bestätigt.'
                        USING ERRCODE = 'check_violation';
                END IF;

                -- Was eine zweite Person bestätigt hat, bleibt so (I63)
                IF OLD.bestaetigt_von IS NOT NULL
                   AND (NEW.belegdatum, NEW.aussteller, NEW.betrag) IS DISTINCT FROM (OLD.belegdatum, OLD.aussteller, OLD.betrag) THEN
                    RAISE EXCEPTION 'Ein bestätigter Eigenbeleg ändert sich nicht mehr.'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.storniert_am IS NOT NULL AND EXISTS (SELECT 1 FROM belegverknuepfung WHERE beleg_id = OLD.id) THEN
                    RAISE EXCEPTION 'Beleg % ist noch mit einer Buchung verknüpft; erst die Verknüpfung lösen.', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;

                -- I19: Der Beleg einer festgeschriebenen Buchung bleibt, wie er ist. Nur der
                -- physische Ablageort darf sich ändern (der Ordner zieht um).
                IF (NEW.belegdatum, NEW.aussteller, NEW.betrag, NEW.dokument_id, NEW.bestaetigt_von)
                   IS DISTINCT FROM (OLD.belegdatum, OLD.aussteller, OLD.betrag, OLD.dokument_id, OLD.bestaetigt_von)
                   AND EXISTS (SELECT 1 FROM belegverknuepfung v JOIN buchung b ON b.id = v.buchung_id
                                WHERE v.beleg_id = OLD.id AND b.status = 'festgeschrieben') THEN
                    RAISE EXCEPTION 'Beleg % gehört zu einer festgeschriebenen Buchung und ändert sich nicht mehr (I19).', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER beleg_schuetzen
                BEFORE INSERT OR UPDATE OR DELETE ON beleg
                FOR EACH ROW EXECUTE FUNCTION beleg_schuetzen();
        SQL);

        Protokoll::fuehren('beleg');
        Rechte::anfuegen('beleg');
        DB::statement('GRANT UPDATE (belegdatum, aussteller, betrag, dokument_id, ablageort, bestaetigt_von, bestaetigt_am,
            storniert_von, storniert_am, storno_grund) ON beleg TO '.Rechte::ANWENDUNG);
    }

    /**
     * Verknüpfung Beleg ↔ Buchung. Eine falsche Verknüpfung wird gelöst (Zeile löschen, mit
     * Begründung im Protokoll: das Gegenereignis aus 5.4.11), aber nicht an einer
     * festgeschriebenen Buchung (I19). Dort darf nur noch ein weiterer Beleg dazukommen, etwa
     * der Kontoauszug, der erst später eintrifft.
     */
    private function verknuepfung(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE belegverknuepfung (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                beleg_id        bigint      NOT NULL REFERENCES beleg (id),
                buchung_id      bigint      NOT NULL REFERENCES buchung (id),
                verknuepft_von  bigint      REFERENCES users (id),
                verknuepft_am   timestamptz NOT NULL DEFAULT now(),
                UNIQUE (beleg_id, buchung_id)
            )
        SQL);

        // Festschreiben (I18) und die Liste „Buchungen ohne Beleg“ suchen nach der Buchung
        DB::statement('CREATE INDEX belegverknuepfung_buchung_id_index ON belegverknuepfung (buchung_id)');

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION belegverknuepfung_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF EXISTS (SELECT 1 FROM beleg WHERE id = NEW.beleg_id AND storniert_am IS NOT NULL) THEN
                        RAISE EXCEPTION 'Ein stornierter Beleg belegt keine Buchung mehr.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                IF EXISTS (SELECT 1 FROM buchung WHERE id = OLD.buchung_id AND status = 'festgeschrieben') THEN
                    RAISE EXCEPTION 'Die Buchung ist festgeschrieben; ihre Belege bleiben (I19).'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN OLD;
            END
            $$;

            CREATE TRIGGER belegverknuepfung_schuetzen
                BEFORE INSERT OR DELETE ON belegverknuepfung
                FOR EACH ROW EXECUTE FUNCTION belegverknuepfung_schuetzen();
        SQL);

        Protokoll::fuehren('belegverknuepfung');
        Rechte::verknuepfen('belegverknuepfung');
    }

    /**
     * Festschreiben (10.8): wer und wann. Danach ist die Buchung unveränderlich; das prüft schon
     * buchung_schuetzen (I19). Hier kommt I18 dazu: Ohne gültigen Beleg geht es nicht.
     */
    private function festschreiben(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE buchung
                ADD COLUMN festgeschrieben_von bigint REFERENCES users (id),
                ADD COLUMN festgeschrieben_am  timestamptz,
                ADD CONSTRAINT buchung_festgeschrieben CHECK (
                    (status = 'festgeschrieben') = (festgeschrieben_am IS NOT NULL)
                    AND (festgeschrieben_von IS NULL OR festgeschrieben_am IS NOT NULL))
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION buchung_belegpflicht() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM belegverknuepfung v JOIN beleg g ON g.id = v.beleg_id
                     WHERE v.buchung_id = NEW.id
                       AND g.storniert_am IS NULL
                       AND (g.belegart <> 'eigenbeleg' OR g.ohne_zweitfreigabe OR g.bestaetigt_von IS NOT NULL)
                ) THEN
                    RAISE EXCEPTION 'Buchung „%“ hat keinen Beleg und lässt sich darum nicht festschreiben (I18).', NEW.buchungstext
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER buchung_belegpflicht
                BEFORE INSERT OR UPDATE OF status ON buchung
                FOR EACH ROW
                WHEN (NEW.status = 'festgeschrieben')
                EXECUTE FUNCTION buchung_belegpflicht();
        SQL);
    }
};
