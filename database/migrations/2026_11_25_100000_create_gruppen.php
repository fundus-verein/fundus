<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gruppen und Gruppenzugehörigkeit (Fachkonzept 5.4.1, 6.4): benannte Personenkreise wie
 * „Helferpool“, „Klassenvertretungen“ oder „Sponsoren“, später Empfängerkreise für Aussendungen
 * und Einladungen (11, 14.2).
 *
 *   gruppe (+ _zustand)     Anker + Zustand: Bezeichnung, Zweck, Verantwortlich, Art
 *   gruppenzugehoerigkeit   Beziehung Gruppe ↔ Partner mit Gültigkeit = Zeitraum der Zugehörigkeit
 *                           und Rolle in der Gruppe. „Wer war 2025 im Helferpool?“ ist direkt
 *                           beantwortbar.
 *
 * Bewusst noch nicht: regelbasierte Gruppen (gespeicherter Filter, zum Stichtag berechnet). Sie
 * brauchen die gespeicherten Filter aus 6.4; bis dahin lässt die Datenbank nur „manuell“ zu.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rechte();
        $this->gruppe();
        $this->zugehoerigkeit();
    }

    private function rechte(): void
    {
        // Rechtematrix 4.3, Zeile „Freie Merkmale und Gruppen definieren“: Vorsitz und
        // Mitgliederverwaltung (Administrator nur technisch, darum nicht). Die Zugehörigkeit pflegt,
        // wer „Mitglied anlegen und ändern“ hat; sehen darf, wer die Mitgliederliste sieht.
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'merkmale_gruppen_definieren', 'Freie Merkmale und Gruppen definieren', 'schreiben', true,
                   'Mitglieder', '4.3, 5.4.1, 6.4', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'mitgliederverwaltung'] as $rolle) {
            DB::insert(
                "insert into rollenrecht (rolle, recht, gueltig) values (?, 'merkmale_gruppen_definieren', daterange(null, null))",
                [$rolle],
            );
        }
    }

    private function gruppe(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE gruppe (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        // Bezeichnung je Tag eindeutig, damit „Helferpool“ in Auswahllisten eindeutig ist.
        // art: nur „manuell“, bis es gespeicherte Filter gibt (siehe oben).
        DB::statement(<<<'SQL'
            CREATE TABLE gruppe_zustand (
                id                bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                gruppe_id         bigint    NOT NULL REFERENCES gruppe (id),
                gueltig           daterange NOT NULL,
                bezeichnung       text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                zweck             text,
                verantwortlich_id bigint    REFERENCES partner (id),
                art               text      NOT NULL DEFAULT 'manuell' CHECK (art IN ('manuell')),
                CONSTRAINT gruppe_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT gruppe_zustand_ohne_ueberschneidung UNIQUE (gruppe_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT gruppe_bezeichnung_eindeutig UNIQUE (bezeichnung, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('gruppe');
        Protokoll::fuehren('gruppe_zustand');
        Rechte::anfuegen('gruppe');
        Rechte::schreiben('gruppe_zustand');
    }

    private function zugehoerigkeit(): void
    {
        // Je Gruppe und Partner höchstens eine Zugehörigkeit am Tag; Wiedereintritt = neue Zeile.
        // rolle: z. B. „Sprecherin“, „Klasse 3b“; Änderung ab Datum über die Zeitreihe.
        // Gruppe und Partner sind beide Pflicht, Fremdschlüssel sichern die Ziele.
        DB::statement(<<<'SQL'
            CREATE TABLE gruppenzugehoerigkeit (
                id         bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                gruppe_id  bigint    NOT NULL REFERENCES gruppe (id),
                partner_id bigint    NOT NULL REFERENCES partner (id),
                gueltig    daterange NOT NULL,
                rolle      text      CHECK (rolle IS NULL OR btrim(rolle) <> ''),
                CONSTRAINT gruppenzugehoerigkeit_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT gruppenzugehoerigkeit_ohne_ueberschneidung UNIQUE (gruppe_id, partner_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);
        // Kein eigener Index auf partner_id: wenige hundert Zeilen je Verein (datenmodell.md › Indizes)

        Protokoll::fuehren('gruppenzugehoerigkeit');
        Rechte::schreiben('gruppenzugehoerigkeit');
    }
};
