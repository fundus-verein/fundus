<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Geborene Stimmberechtigte der Mitgliederversammlung (Fachkonzept 14.1, 5.12, I71).
 *
 * Manche Satzungen geben bestimmten Funktionen das Stimmrecht ohne Mitgliedschaft; beim Beispielverein
 * die Schulleitung und ihre Stellvertretung. Die Regelliste hält je Funktion,
 * wer sie wann innehat (Verweis auf einen Partner, „gilt ab“). Eine Funktion hat zu einem Zeitpunkt
 * höchstens eine Person; ob eine Person zugleich Mitglied ist, spielt hier keine Rolle, denn wer
 * mehrfach stimmberechtigt wäre, hat trotzdem eine eigene Stimme (I71, im Dienst).
 *
 * Eine Zeile wird nie überschrieben: Ein Wechsel beendet die alte Zeile (Ende von gueltig) und legt
 * eine neue an. Deshalb steht „wer war am Tag X stimmberechtigt?“ auch später noch in der Tabelle.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE mv_geborene_stimmberechtigte (
                id         bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                funktion   text      NOT NULL CHECK (btrim(funktion) <> ''),
                partner_id bigint    NOT NULL REFERENCES partner (id),
                gueltig    daterange NOT NULL,
                bezug      text,
                CONSTRAINT mv_geborene_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT mv_geborene_ohne_ueberschneidung UNIQUE (funktion, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('mv_geborene_stimmberechtigte');
        Rechte::schreiben('mv_geborene_stimmberechtigte');
    }
};
