<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Veranstaltung und Dienst ohne Zustandstabelle (E-37, E-01).
 *
 * Bei Veranstaltung und Helferdienst war „gilt ab“ der Tag der Planung: Wer heute ein Fest
 * verschiebt, schrieb den Zustand ab heute fort. Das ist keine fachliche Gültigkeit (wie eine
 * Anschrift, die ab dem 1. eines Monats gilt), sondern Erfassungszeit, und die steht nach E-01 im
 * Änderungsprotokoll. Die Angaben stehen deshalb jetzt direkt in `veranstaltung` und `dienst`; jede
 * Änderung (auch Verschiebung und Absage) protokolliert die Datenbank wie bisher, der Verlauf in der
 * Oberfläche liest das Protokoll.
 *
 *   veranstaltung_zustand  → Spalten von veranstaltung (Titel, Art, Beginn, Ende, Ort, Verantwortlich,
 *                            Zielgruppe, Gruppe, Anmeldung, Teilnehmergrenze, Absage, Projekt)
 *   dienst_zustand         → Spalten von dienst (Bezeichnung, Beginn, Ende, Bedarf) und neu
 *                            dienst.gestrichen statt „Zustand beendet“
 *
 * Übernommen wird je Veranstaltung und Dienst der zuletzt begonnene Zustand. Recht der Anwendung:
 * schreiben (wie bisher auf den Zustandstabellen).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->veranstaltung();
        $this->dienst();
    }

    private function veranstaltung(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE veranstaltung
                ADD COLUMN bezeichnung            text,
                ADD COLUMN art                    text,
                ADD COLUMN beginn                 timestamp(0),
                ADD COLUMN ende                   timestamp(0),
                ADD COLUMN ort                    text,
                ADD COLUMN verantwortlich_id      bigint REFERENCES partner (id),
                ADD COLUMN zielgruppe             text,
                ADD COLUMN gruppe_id              bigint REFERENCES gruppe (id),
                ADD COLUMN anmeldung_erforderlich boolean,
                ADD COLUMN teilnehmergrenze       integer,
                ADD COLUMN abgesagt               boolean NOT NULL DEFAULT false,
                ADD COLUMN absagegrund            text,
                ADD COLUMN projekt_id             bigint REFERENCES projekt (id)
        SQL);

        DB::update(<<<'SQL'
            UPDATE veranstaltung v
               SET bezeichnung = z.bezeichnung, art = z.art, beginn = z.beginn, ende = z.ende, ort = z.ort,
                   verantwortlich_id = z.verantwortlich_id, zielgruppe = z.zielgruppe, gruppe_id = z.gruppe_id,
                   anmeldung_erforderlich = z.anmeldung_erforderlich, teilnehmergrenze = z.teilnehmergrenze,
                   abgesagt = z.abgesagt, absagegrund = z.absagegrund, projekt_id = z.projekt_id
              FROM (SELECT DISTINCT ON (veranstaltung_id) * FROM veranstaltung_zustand
                     ORDER BY veranstaltung_id, lower(gueltig) DESC) z
             WHERE z.veranstaltung_id = v.id
        SQL);

        // Eine Veranstaltung ohne Zustand gab es nur, wenn sie nie fertig angelegt wurde
        DB::statement('DROP TABLE veranstaltung_zustand');

        DB::statement(<<<'SQL'
            ALTER TABLE veranstaltung
                ALTER COLUMN bezeichnung SET NOT NULL,
                ALTER COLUMN art SET NOT NULL,
                ALTER COLUMN beginn SET NOT NULL,
                ALTER COLUMN ende SET NOT NULL,
                ALTER COLUMN zielgruppe SET NOT NULL,
                ALTER COLUMN anmeldung_erforderlich SET NOT NULL,
                ADD CONSTRAINT veranstaltung_bezeichnung_check CHECK (btrim(bezeichnung) <> ''),
                ADD CONSTRAINT veranstaltung_art_check CHECK (art IN ('fest', 'benefiz', 'infoabend', 'arbeitseinsatz', 'sonstiges')),
                ADD CONSTRAINT veranstaltung_zielgruppe_check CHECK (zielgruppe IN ('oeffentlich', 'mitglieder', 'gruppe')),
                ADD CONSTRAINT veranstaltung_teilnehmergrenze_check CHECK (teilnehmergrenze > 0),
                ADD CONSTRAINT veranstaltung_ende_nach_beginn CHECK (ende >= beginn),
                ADD CONSTRAINT veranstaltung_grenze_nur_mit_anmeldung CHECK (teilnehmergrenze IS NULL OR anmeldung_erforderlich),
                ADD CONSTRAINT veranstaltung_absage_begruendet CHECK (NOT abgesagt OR btrim(coalesce(absagegrund, '')) <> ''),
                ADD CONSTRAINT veranstaltung_grund_nur_bei_absage CHECK (abgesagt OR absagegrund IS NULL),
                ADD CONSTRAINT veranstaltung_gruppe_nur_bei_zielgruppe_gruppe CHECK ((zielgruppe = 'gruppe') = (gruppe_id IS NOT NULL))
        SQL);

        // Bisher nur anfügen (Anker); jetzt ändert die Anwendung die Zeile selbst. Gelöscht wird
        // nicht: eine Absage ist ein Status mit Grund (5.4.12), Anmeldungen hängen daran.
        Rechte::schreiben('veranstaltung');
    }

    private function dienst(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE dienst
                ADD COLUMN bezeichnung text,
                ADD COLUMN beginn      timestamp(0),
                ADD COLUMN ende        timestamp(0),
                ADD COLUMN benoetigt   integer,
                ADD COLUMN gestrichen  boolean NOT NULL DEFAULT false
        SQL);

        DB::update(<<<'SQL'
            UPDATE dienst d
               SET bezeichnung = z.bezeichnung, beginn = z.beginn, ende = z.ende, benoetigt = z.benoetigt,
                   gestrichen = NOT upper_inf(z.gueltig)
              FROM (SELECT DISTINCT ON (dienst_id) * FROM dienst_zustand ORDER BY dienst_id, lower(gueltig) DESC) z
             WHERE z.dienst_id = d.id
        SQL);

        DB::statement('DROP TABLE dienst_zustand');

        DB::statement(<<<'SQL'
            ALTER TABLE dienst
                ALTER COLUMN bezeichnung SET NOT NULL,
                ALTER COLUMN beginn SET NOT NULL,
                ALTER COLUMN ende SET NOT NULL,
                ALTER COLUMN benoetigt SET NOT NULL,
                ADD CONSTRAINT dienst_bezeichnung_check CHECK (btrim(bezeichnung) <> ''),
                ADD CONSTRAINT dienst_benoetigt_check CHECK (benoetigt BETWEEN 1 AND 999),
                ADD CONSTRAINT dienst_ende_nach_beginn CHECK (ende > beginn)
        SQL);

        Rechte::schreiben('dienst');
    }
};
