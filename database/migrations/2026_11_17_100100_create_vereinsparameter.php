<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Vereinsparameter: Vereinsspezifisches ist Einstellung, nicht Programm (Fachkonzept 5.12, G13).
 *
 * Zwei Tabellen:
 *  - parameter_definition: WAS es einzustellen gibt (Schlüssel, Typ, Leitplanken, Plattform-Vorgabe,
 *    Erklärtext). Kommt mit der Software (resources/katalog/vereinsparameter.json) und wird mit
 *    `php artisan fundus:katalog-abgleichen` eingespielt. Die Anwendung darf sie nur lesen.
 *  - parameter_wert: WELCHEN Wert der Verein ab WANN gewählt hat. Zeitabhängig (Gültigkeitszeit),
 *    je Parameter keine Überschneidungen (I2). Gibt es keinen Wert, gilt die Plattform-Vorgabe.
 *
 * Beide Tabellen hängen am Änderungsprotokoll.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE parameter_definition (
                schluessel             text    PRIMARY KEY,   -- unveränderlich, z. B. "kassenbuch.festschreibungsfrist_monate"
                bereich                text    NOT NULL,      -- Gruppe in der Oberfläche, z. B. "Kassenbuch"
                bezeichnung            text    NOT NULL,
                erklaerung             text    NOT NULL,      -- was der Wert bewirkt, für Laien
                werttyp                text    NOT NULL,      -- siehe App\Vereinsparameter\Werttyp
                leitplanken            jsonb   NOT NULL DEFAULT '{}',  -- erlaubte Spanne bzw. Auswahl
                vorgabe                jsonb,                 -- Plattform-Vorgabe (NULL = keine, Verein muss festlegen)
                herkunft_vorgabe       text    NOT NULL CHECK (herkunft_vorgabe IN ('Gesetz', 'Regelwerk', 'übliche Praxis', 'Annahme', 'keine')),
                stichtagsregel         text    NOT NULL,      -- welches Datum eines Vorgangs entscheidet
                grundlage_erforderlich text    NOT NULL CHECK (grundlage_erforderlich IN ('keine', 'Beschluss', 'Satzung oder Ordnung')),
                pflicht                boolean NOT NULL,      -- muss bei der Einrichtung bestätigt werden
                finanziell             boolean NOT NULL,      -- Änderung unterliegt der Freigabe "finanzielle Parameter"
                kapitel                text    NOT NULL       -- Fundstelle im Fachkonzept
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE parameter_wert (
                id          bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                schluessel  text      NOT NULL REFERENCES parameter_definition (schluessel),
                gueltig     daterange NOT NULL,                -- [ab, bis), bis leer = offen
                wert        jsonb     NOT NULL,
                herkunft    text      NOT NULL CHECK (herkunft IN ('Vorgabe übernommen', 'vom Verein bestätigt', 'vom Verein festgelegt')),
                grundlage   text,                              -- z. B. "Satzung Fassung 3, § 5 Abs. 2" oder Beschluss B-2026-14
                kommentar   text,
                -- Jeder Zustand hat einen Anfang (kein "seit Ewigkeit") und ist nicht leer
                CONSTRAINT parameter_wert_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                -- Kerninvariante (5.3): je Parameter an jedem Tag höchstens ein Wert
                CONSTRAINT parameter_wert_ohne_ueberschneidung UNIQUE (schluessel, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('parameter_definition', 'schluessel');
        Protokoll::fuehren('parameter_wert');

        Rechte::lesen('parameter_definition');
        Rechte::schreiben('parameter_wert');
    }
};
