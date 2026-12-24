<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gremien, Ämter, Besetzungen und Wahl-Beschlüsse (Fachkonzept 5.4.6, 12.1, 12.4 soweit nötig).
 *
 *   gremium (+ _zustand)      Anker: Art (Vorstand, Mitgliederversammlung, Kassenprüfung …), unveränderlich.
 *                             Zustand: Bezeichnung und Kürzel für Beschlussnummern, mit „gilt ab“
 *   amt (+ _zustand)          Anker: Gremium, unveränderlich. Zustand: Bezeichnung, vertretungsberechtigt
 *                             nach § 26 BGB, stimmberechtigt, höchstens eine Person, Reihenfolge
 *   amtsbesetzung             Beziehung Amt ↔ Partner; Gültigkeit = tatsächliche Amtsführung
 *                             (Beginn = Annahme der Wahl), dazu das reguläre Ende der Amtszeit
 *   beschluss                 Ereignis, unveränderlich: Nummer, Gremium, Datum, Verfahren, Wortlaut.
 *                             Hier nur, soweit die Wahl einen Beschluss braucht; Status, Beschlussketten
 *                             und Gültigkeit der Regelung kommen mit der Entscheidungsdatenbank (12.4)
 *   amtswechsel_aufgabe       Checkliste nach der Wahl (12.1) als Arbeitsliste, ohne Workflow-Engine
 *
 * Amtsfortführung (12.1): Sieht die Satzung vor, dass der Vorstand bis zur Neuwahl im Amt bleibt
 * (Vereinsparameter vorstand.amtsfortfuehrung), bleibt die Besetzung über amtszeit_bis hinaus offen,
 * bis die Nachfolge beginnt. Darum ist die Gültigkeit die TATSÄCHLICHE Amtsführung und amtszeit_bis
 * nur das reguläre Ende: „Wer war am Tag X im Vorstand?“ ist so eine einfache Abfrage auf gueltig,
 * und Abstimmungen (12.3) bekommen dieselbe Antwort.
 *
 * Bewusst nicht hier: Amt → Rollen in Fundus (Rollenzuweisung „abgeleitet aus Amtsbesetzung“, 5.4.6).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->gremium();
        $this->amt();
        $this->beschluss();
        $this->amtsbesetzung();
        $this->aufgabe();
        $this->pruefungen();
    }

    private function gremium(): void
    {
        // Art im Anker: Ein Vorstand wird nicht zum Arbeitskreis. Vorstand und Mitgliederversammlung
        // gibt es je Verein nur einmal (Satzungsorgane, §§ 26, 32 BGB).
        DB::statement(<<<'SQL'
            CREATE TABLE gremium (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art         text        NOT NULL CHECK (art IN ('vorstand', 'mitgliederversammlung', 'kassenpruefung', 'beirat', 'arbeitskreis', 'sonstiges')),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        // Index sichert Integrität: je Verein ein Vorstand und eine Mitgliederversammlung
        DB::statement("CREATE UNIQUE INDEX gremium_organ_einmal ON gremium (art) WHERE art IN ('vorstand', 'mitgliederversammlung')");

        // kuerzel: Präfix der Beschlussnummer, z. B. „V“ (V-2026-017) oder „M“ (12.4)
        DB::statement(<<<'SQL'
            CREATE TABLE gremium_zustand (
                id          bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                gremium_id  bigint    NOT NULL REFERENCES gremium (id),
                gueltig     daterange NOT NULL,
                bezeichnung text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                kuerzel     text      NOT NULL CHECK (kuerzel ~ '^[A-Z0-9]{1,5}$'),
                CONSTRAINT gremium_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT gremium_zustand_ohne_ueberschneidung UNIQUE (gremium_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT gremium_bezeichnung_eindeutig UNIQUE (bezeichnung, gueltig WITHOUT OVERLAPS),
                CONSTRAINT gremium_kuerzel_eindeutig UNIQUE (kuerzel, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('gremium');
        Protokoll::fuehren('gremium_zustand');
        Rechte::anfuegen('gremium');
        Rechte::schreiben('gremium_zustand');
    }

    private function amt(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE amt (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                gremium_id  bigint      NOT NULL REFERENCES gremium (id),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        // Kein eigener Index auf gremium_id: wenige Ämter je Verein (datenmodell.md › Indizes)

        //   vertretungsberechtigt  Vorstand im Sinne des § 26 BGB: vertritt den Verein, steht im Register
        //   stimmberechtigt        zählt bei Abstimmungen des Gremiums (12.3)
        //   einzeln                höchstens eine Person zur selben Zeit (I7), z. B. Vorsitz; Beisitz nicht
        DB::statement(<<<'SQL'
            CREATE TABLE amt_zustand (
                id                    bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                amt_id                bigint    NOT NULL REFERENCES amt (id),
                gueltig               daterange NOT NULL,
                bezeichnung           text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                vertretungsberechtigt boolean   NOT NULL,
                stimmberechtigt       boolean   NOT NULL,
                einzeln               boolean   NOT NULL,
                reihenfolge           integer   NOT NULL DEFAULT 0,
                CONSTRAINT amt_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT amt_zustand_ohne_ueberschneidung UNIQUE (amt_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('amt');
        Protokoll::fuehren('amt_zustand');
        Rechte::anfuegen('amt');
        Rechte::schreiben('amt_zustand');
    }

    private function beschluss(): void
    {
        // Ein Beschluss wird nie geändert, sondern durch einen neuen ersetzt (12.4). Darum darf die
        // Anwendung nur anfügen. nummer ist die Momentaufnahme nach dem Format am Beschlusstag
        // (Vereinsparameter beschluss.nummer_format); jahr und lfd sichern die Lückenlosigkeit je Gremium.
        DB::statement(<<<'SQL'
            CREATE TABLE beschluss (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nummer      text        NOT NULL UNIQUE CHECK (btrim(nummer) <> ''),
                gremium_id  bigint      NOT NULL REFERENCES gremium (id),
                jahr        integer     NOT NULL,
                lfd         integer     NOT NULL CHECK (lfd > 0),
                gefasst_am  date        NOT NULL,
                verfahren   text        NOT NULL CHECK (verfahren IN ('sitzung', 'umlauf', 'einzelentscheidung')),
                titel       text        NOT NULL CHECK (btrim(titel) <> ''),
                wortlaut    text        NOT NULL CHECK (btrim(wortlaut) <> ''),
                ergebnis    text,
                begruendung text,
                angelegt_von bigint     REFERENCES users (id),
                angelegt_am timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT beschluss_jahr_passt CHECK (jahr = extract(year FROM gefasst_am)),
                CONSTRAINT beschluss_lfd_eindeutig UNIQUE (gremium_id, jahr, lfd)
            )
        SQL);

        Protokoll::fuehren('beschluss');
        Rechte::anfuegen('beschluss');
    }

    private function amtsbesetzung(): void
    {
        //   gueltig        tatsächliche Amtsführung: ab Annahme der Wahl bis zum Ende (offen = im Amt)
        //   amtszeit_bis   reguläres Ende der Amtszeit laut Wahl (exklusiv, wie gueltig); danach und
        //                  solange gueltig noch läuft: „im Amt bis zur Neuwahl“
        //   kommissarisch  ohne Wahl eingesetzt (5.4.6)
        //   beschluss_id   Wahl-Beschluss, falls in Fundus erfasst; sonst bezug (z. B. Altdaten)
        //   ende_grund     warum die Amtsführung endet; nur, wenn ein Ende feststeht
        DB::statement(<<<'SQL'
            CREATE TABLE amtsbesetzung (
                id            bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                amt_id        bigint    NOT NULL REFERENCES amt (id),
                partner_id    bigint    NOT NULL REFERENCES partner (id),
                gueltig       daterange NOT NULL,
                amtszeit_bis  date,
                kommissarisch boolean   NOT NULL DEFAULT false,
                beschluss_id  bigint    REFERENCES beschluss (id),
                bezug         text,
                ende_grund    text      CHECK (ende_grund IN ('amtszeit', 'nachfolge', 'ruecktritt', 'abberufung', 'tod', 'sonstiges')),
                CONSTRAINT amtsbesetzung_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT amtsbesetzung_amtszeit_nach_beginn CHECK (amtszeit_bis IS NULL OR amtszeit_bis > lower(gueltig)),
                CONSTRAINT amtsbesetzung_grund_nur_mit_ende CHECK (ende_grund IS NULL OR NOT upper_inf(gueltig)),
                CONSTRAINT amtsbesetzung_ohne_ueberschneidung UNIQUE (amt_id, partner_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);
        // amt_id ist durch den zeitlichen Schlüssel schon indiziert. Kein Index auf partner_id:
        // „Ämter eines Partners“ ist bei wenigen Dutzend Besetzungen kein Messfall.

        Protokoll::fuehren('amtsbesetzung');
        Rechte::schreiben('amtsbesetzung');
    }

    private function aufgabe(): void
    {
        // Checkliste nach der Wahl (12.1). art = welche Pflicht; „sonstige“ trägt der Vorstand selbst ein.
        // Wird abgehakt (erledigt) oder als „entfällt“ markiert, nie gelöscht.
        DB::statement(<<<'SQL'
            CREATE TABLE amtswechsel_aufgabe (
                id               bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                amtsbesetzung_id bigint      NOT NULL REFERENCES amtsbesetzung (id),
                art              text        NOT NULL CHECK (art IN ('registeranmeldung', 'registereintragung', 'bankvollmachten', 'zugaenge', 'unterlagen', 'uebergabe_betrieb', 'sonstige')),
                titel            text        NOT NULL CHECK (btrim(titel) <> ''),
                faellig_am       date,
                status           text        NOT NULL DEFAULT 'offen' CHECK (status IN ('offen', 'erledigt', 'entfaellt')),
                erledigt_am      date,
                vermerk          text,
                angelegt_am      timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT amtswechsel_aufgabe_erledigt_mit_datum CHECK ((status = 'offen') = (erledigt_am IS NULL))
            )
        SQL);
        // Index für die Arbeitsliste „offene Punkte nach der Wahl“ und die Besetzungsansicht
        DB::statement('CREATE INDEX amtswechsel_aufgabe_besetzung_index ON amtswechsel_aufgabe (amtsbesetzung_id)');

        Protokoll::fuehren('amtswechsel_aufgabe');
        Rechte::schreiben('amtswechsel_aufgabe');
    }

    /**
     * Zeitliche Regeln über Tabellen hinweg (I7). Ein UNIQUE … WITHOUT OVERLAPS reicht nicht, weil
     * Amt und Gremium in eigenen Zeitreihen stehen. Die Trigger sind verzögert (DEFERRABLE), weil
     * Zeitreihe::fortschreiben einen Zustand löscht und neu einfügt: Dazwischen wäre die Regel kurz
     * verletzt. Die Dienste prüfen am Ende ihrer Transaktion mit Gremienregeln::jetztPruefen().
     *
     *  1. Ein Amt gilt nur, solange sein Gremium besteht.
     *  2. Eine Besetzung gilt nur, solange ihr Amt besteht (I7).
     *  3. Ein Amt „höchstens eine Person“ hat zur selben Zeit nur eine Besetzung (I7).
     *
     * Geprüft wird in beide Richtungen: beim Schreiben des Untergeordneten und beim Kürzen oder
     * Löschen des Übergeordneten. Fehlercode exclusion_violation (23P01), damit die Oberfläche
     * die Meldung als Regelverstoß anzeigt.
     */
    private function pruefungen(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_amt_im_gremium(amt bigint) RETURNS void
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                gremium bigint;
                zeiten  datemultirange;
            BEGIN
                SELECT a.gremium_id INTO gremium FROM amt a WHERE a.id = amt;
                SELECT range_agg(g.gueltig) INTO zeiten FROM gremium_zustand g WHERE g.gremium_id = gremium;
                IF EXISTS (SELECT 1 FROM amt_zustand z WHERE z.amt_id = amt
                             AND NOT (z.gueltig <@ coalesce(zeiten, '{}'::datemultirange))) THEN
                    RAISE EXCEPTION 'Das Amt gilt länger als sein Gremium. Ein Amt besteht nur, solange das Gremium besteht.'
                        USING ERRCODE = 'exclusion_violation';
                END IF;
            END
            $$;

            CREATE FUNCTION pruefe_besetzungen_im_amt(amt bigint) RETURNS void
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                zeiten datemultirange;
                doppelt text;
            BEGIN
                SELECT range_agg(z.gueltig) INTO zeiten FROM amt_zustand z WHERE z.amt_id = amt;
                IF EXISTS (SELECT 1 FROM amtsbesetzung b WHERE b.amt_id = amt
                             AND NOT (b.gueltig <@ coalesce(zeiten, '{}'::datemultirange))) THEN
                    RAISE EXCEPTION 'Die Besetzung gilt länger als das Amt besteht (I7). Bitte zuerst die Besetzung beenden.'
                        USING ERRCODE = 'exclusion_violation';
                END IF;

                -- I7: zwei Besetzungen überschneiden sich in einer Zeit, in der das Amt „einzeln“ ist
                SELECT lower(b1.gueltig * b2.gueltig * z.gueltig)::text INTO doppelt
                  FROM amtsbesetzung b1
                  JOIN amtsbesetzung b2 ON b2.amt_id = b1.amt_id AND b2.id > b1.id AND b2.gueltig && b1.gueltig
                  JOIN amt_zustand z ON z.amt_id = b1.amt_id AND z.einzeln AND z.gueltig && (b1.gueltig * b2.gueltig)
                 WHERE b1.amt_id = amt
                 LIMIT 1;
                IF doppelt IS NOT NULL THEN
                    RAISE EXCEPTION 'Das Amt ist ab dem % schon besetzt und darf nur eine Person haben (I7). Bitte zuerst die bisherige Besetzung beenden.',
                        to_char(doppelt::date, 'DD.MM.YYYY')
                        USING ERRCODE = 'exclusion_violation';
                END IF;
            END
            $$;

            CREATE FUNCTION pruefe_gremienregeln() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                zeile record;
            BEGIN
                zeile := CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
                IF TG_TABLE_NAME = 'gremium_zustand' THEN
                    PERFORM pruefe_amt_im_gremium(a.id) FROM amt a WHERE a.gremium_id = zeile.gremium_id;
                ELSIF TG_TABLE_NAME = 'amt_zustand' THEN
                    PERFORM pruefe_amt_im_gremium(zeile.amt_id);
                    PERFORM pruefe_besetzungen_im_amt(zeile.amt_id);
                ELSE
                    PERFORM pruefe_besetzungen_im_amt(zeile.amt_id);
                END IF;
                RETURN NULL;
            END
            $$;

            CREATE CONSTRAINT TRIGGER gremienregeln AFTER INSERT OR UPDATE OR DELETE ON gremium_zustand
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION pruefe_gremienregeln();
            CREATE CONSTRAINT TRIGGER gremienregeln AFTER INSERT OR UPDATE OR DELETE ON amt_zustand
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION pruefe_gremienregeln();
            CREATE CONSTRAINT TRIGGER gremienregeln AFTER INSERT OR UPDATE ON amtsbesetzung
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION pruefe_gremienregeln();
        SQL);
    }
};
