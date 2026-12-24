<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Projekte als Auswertungsdimension neben der Sphäre (Fachkonzept 5.4.11, 10.11): „Schulfest 2027“,
 * „Spendenaktion Schulgarten“, „Anschaffung Tablets“.
 *
 *   projekt (+ _zustand)     Anker: Projektnummer (fortlaufend, nie wiederverwendet).
 *                            Zustand: Bezeichnung, Art, Verantwortlich, Beschluss. Laufzeit = Gültigkeit
 *                            der Zustände (erster Beginn bis letztes Ende).
 *   buchungszeile.projekt_id Zuordnung einer Buchungszeile. Wird mit der Buchung festgeschrieben (I19),
 *                            ein Storno übernimmt sie. Zuordnung außerhalb der Laufzeit ist erlaubt,
 *                            die Oberfläche warnt (I27).
 *   veranstaltung_zustand.projekt_id  „Veranstaltung gehört zu Projekt“ (5.4.12)
 *
 * Die Sphäre hängt bewusst NICHT am Projekt: Ein Schulfest hat Verkauf (wGB) und Spenden (ideell).
 * Weitere Zuordnungen (Forderung, Spende, Auslage, Bewilligung, Inventar) kommen mit diesen Teilen.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rechte();
        $this->projekt();
        $this->zuordnungen();
    }

    private function rechte(): void
    {
        // Die Rechtematrix 4.3 nennt Projekte nicht. Startwert: Vorsitz, Stellvertretung und Kasse
        // legen Projekte an (Kasse ordnet beim Buchen zu, 10.7). Projektabrechnung sehen alle mit
        // „Finanzen in Summen sehen“ (16: Vorstand, Kasse, MV). Der Verein kann das ändern.
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'projekte_pflegen', 'Projekte anlegen und ändern', 'schreiben', true,
                   'Finanzen', '4.3, 10.11', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'stellv_vorsitz', 'kasse'] as $rolle) {
            DB::insert(
                "insert into rollenrecht (rolle, recht, gueltig) values (?, 'projekte_pflegen', daterange(null, null))",
                [$rolle],
            );
        }
    }

    private function projekt(): void
    {
        // Projektnummer: fortlaufend, nie wiederverwendet; angezeigt nach projekt.nummer_format
        DB::statement(<<<'SQL'
            CREATE TABLE projekt (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                projektnummer bigint      NOT NULL UNIQUE CHECK (projektnummer > 0),
                angelegt_am   timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE SEQUENCE projektnummer_seq OWNED BY projekt.projektnummer');
        DB::statement("ALTER TABLE projekt ALTER COLUMN projektnummer SET DEFAULT nextval('projektnummer_seq')");

        DB::statement(<<<'SQL'
            CREATE TABLE projekt_zustand (
                id                bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                projekt_id        bigint    NOT NULL REFERENCES projekt (id),
                gueltig           daterange NOT NULL,
                bezeichnung       text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                art               text      NOT NULL CHECK (art IN ('veranstaltung', 'spendenaktion', 'foerderprojekt', 'anschaffung', 'sonstiges')),
                verantwortlich_id bigint    REFERENCES partner (id),
                beschluss_id      bigint    REFERENCES beschluss (id),
                CONSTRAINT projekt_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT projekt_zustand_ohne_ueberschneidung UNIQUE (projekt_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('projekt');
        Protokoll::fuehren('projekt_zustand');
        Rechte::anfuegen('projekt');
        Rechte::schreiben('projekt_zustand');
    }

    private function zuordnungen(): void
    {
        // Rechte und Protokoll der Tabellen gelten schon (Kassenbuch, Veranstaltungen); neue Spalten
        // erben sie. Kein Index auf projekt_id: ~1.000 Buchungszeilen im Jahr (datenmodell.md › Indizes);
        // die Projektabrechnung wird gemessen, wenn mehrere Jahre zusammenkommen.
        DB::statement('ALTER TABLE buchungszeile ADD COLUMN projekt_id bigint REFERENCES projekt (id)');
        DB::statement('ALTER TABLE veranstaltung_zustand ADD COLUMN projekt_id bigint REFERENCES projekt (id)');
    }
};
