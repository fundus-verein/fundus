<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Förderstufen als Regelliste des Vereins (Fachkonzept 13.9, Katalog „Förderstufe“ 5.12;
 * Entscheidung 18.11.2026: frei definierbare Liste statt fester Stufen).
 *
 *   foerderstufe (+ _zustand)   je Stufe mit „gilt ab“: Bezeichnung, Obergrenze je Vorhaben
 *                               (leer = ohne Grenze), Einzelentscheidung erlaubt, Höchstzahl je
 *                               Antragsteller und Jahr (Stückelungsschutz), Frist für den
 *                               Verwendungsnachweis in Monaten
 *   antrag_entscheidung.foerderstufe_id   Stufe, nach der bewilligt wurde
 *
 * Die Stufe eines Betrags ist die mit der kleinsten Obergrenze, die ihn noch umfasst; maßgeblich ist
 * die Fassung am Eingangstag des Antrags. Die Stufe wird an der Entscheidung gespeichert, damit eine
 * spätere Änderung der Liste alte Einordnungen nicht verschiebt.
 *
 * Plattform-Vorgabe ist der Vorschlag aus 13.9 (Annahmen bis zum Beschluss des Vorstands).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE foerderstufe (
                id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                schluessel text   NOT NULL UNIQUE CHECK (schluessel ~ '^[a-z0-9_]+$')
            )
        SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE foerderstufe_zustand (
                id                    bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                foerderstufe_id       bigint        NOT NULL REFERENCES foerderstufe (id),
                gueltig               daterange     NOT NULL,
                bezeichnung           text          NOT NULL CHECK (btrim(bezeichnung) <> ''),
                bis_betrag            numeric(12,2) CHECK (bis_betrag IS NULL OR bis_betrag > 0),
                einzelentscheidung    boolean       NOT NULL DEFAULT false,
                hoechstzahl_jahr      integer       CHECK (hoechstzahl_jahr IS NULL OR hoechstzahl_jahr > 0),
                nachweis_frist_monate integer       NOT NULL CHECK (nachweis_frist_monate BETWEEN 0 AND 60),
                CONSTRAINT foerderstufe_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT foerderstufe_zustand_ohne_ueberschneidung UNIQUE (foerderstufe_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT foerderstufe_bezeichnung_eindeutig UNIQUE (bezeichnung, gueltig WITHOUT OVERLAPS),
                CONSTRAINT foerderstufe_grenze_eindeutig UNIQUE (bis_betrag, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        // Vorschlag Förderrichtlinie 13.9: Klein bis 300 € allein (höchstens 3 je Antragsteller und Jahr),
        // Regel bis 2.000 €, Groß darüber; Nachweis drei Monate nach Abschluss
        foreach ([['klein', 'Kleinförderung', '300.00', true, 3], ['regel', 'Regelförderung', '2000.00', false, null],
            ['gross', 'Großförderung', null, false, null]] as [$schluessel, $bezeichnung, $bis, $einzeln, $hoechstzahl]) {
            $id = DB::selectOne('insert into foerderstufe (schluessel) values (?) returning id', [$schluessel])->id;
            DB::insert("insert into foerderstufe_zustand (foerderstufe_id, gueltig, bezeichnung, bis_betrag, einzelentscheidung,
                                                          hoechstzahl_jahr, nachweis_frist_monate)
                        values (?, daterange('2000-01-01', null), ?, ?, ?, ?, 3)", [$id, $bezeichnung, $bis, $einzeln, $hoechstzahl]);
        }

        Protokoll::fuehren('foerderstufe');
        Protokoll::fuehren('foerderstufe_zustand');
        Rechte::anfuegen('foerderstufe');
        Rechte::schreiben('foerderstufe_zustand');

        DB::statement(<<<'SQL'
            ALTER TABLE antrag_entscheidung
              ADD COLUMN foerderstufe_id bigint REFERENCES foerderstufe (id),
              ADD CONSTRAINT antrag_entscheidung_stufe_nur_mit_betrag CHECK (foerderstufe_id IS NULL OR betrag IS NOT NULL)
        SQL);
    }
};
