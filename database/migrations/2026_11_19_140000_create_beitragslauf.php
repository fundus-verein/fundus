<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Beitragslauf und Forderungen (Fachkonzept 5.4.3, 7.4): die Sollstellung.
 *
 *   beitragslauf           ein ausgeführter Lauf je Beitragsart und Beitragsjahr: wer, wann, mit
 *                          welchen Vereinsparametern, Abstimmsumme (I66) und Summe
 *   beitragslauf_position  Momentaufnahme je Mitgliedschaft (G6): Gruppe der Soll-Liste und alle
 *                          Werte, mit denen gerechnet wurde (Mitgliedsart, vereinbarter Betrag,
 *                          Mindestbetrag, Zahlweise, Rhythmus, Zahler, Mandat, Hinweise)
 *   forderung              das Soll: Schuldner, Leistungszeitraum, Betrag, Fälligkeit, Entstehungsgrund
 *
 * Die Vorschau wird nicht gespeichert; sie lässt sich beliebig oft neu rechnen. Gespeichert wird
 * erst die Bestätigung, und dann unveränderlich (Trigger unveraenderlich, Rechte nur anfügen).
 * Korrekturen laufen später als Gutschrift bzw. Storno des ganzen Laufs (7.10), nie als Änderung.
 *
 * Eine Forderung aus einer Leistungsart (Rechnung, Weiterbelastung, 7.9) kommt mit diesem Modul
 * als weitere Spalte; bis dahin hat jede Forderung eine Beitragsart (I23).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE beitragslauf (
                id                      bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                beitragsart_id          bigint        NOT NULL REFERENCES beitragsart (id),
                beitragsjahr            integer       NOT NULL CHECK (beitragsjahr BETWEEN 2000 AND 2999),
                zeitraum                daterange     NOT NULL CHECK (NOT lower_inf(zeitraum) AND NOT upper_inf(zeitraum) AND NOT isempty(zeitraum)),
                ausgefuehrt_von         bigint        NOT NULL REFERENCES users (id),
                ausgefuehrt_am          timestamptz   NOT NULL DEFAULT now(),
                -- die Vereinsparameter, mit denen gerechnet wurde (Beitragsmodell, anteilig, Fälligkeit)
                parameter               jsonb         NOT NULL,
                -- Abstimmsumme (I66): alle aktiven Mitgliedschaften, jede genau einmal
                anzahl_mitgliedschaften integer       NOT NULL CHECK (anzahl_mitgliedschaften >= 0),
                anzahl_forderungen      integer       NOT NULL CHECK (anzahl_forderungen >= 0),
                summe                   numeric(12,2) NOT NULL CHECK (summe >= 0),
                -- Ein Beitragsjahr wird je Beitragsart einmal erhoben; der Storno (7.10) kommt später
                CONSTRAINT beitragslauf_einmal_je_jahr UNIQUE (beitragsart_id, beitragsjahr)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE beitragslauf_position (
                id                      bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                beitragslauf_id         bigint        NOT NULL REFERENCES beitragslauf (id),
                mitgliedschaft_id       bigint        NOT NULL REFERENCES mitgliedschaft (id),
                gruppe                  text          NOT NULL CHECK (gruppe IN ('lastschrift', 'ueberweisung', 'bar', 'beitragsfrei', 'abweichender_zahler', 'problemfall')),
                stichtag                date          NOT NULL,
                mitgliedsart_id         bigint        REFERENCES mitgliedsart (id),
                beitragsvereinbarung_id bigint        REFERENCES beitragsvereinbarung (id),
                vereinbarter_betrag     numeric(10,2),
                mindestbetrag           numeric(10,2),
                jahresbetrag            numeric(10,2) CHECK (jahresbetrag >= 0),
                rhythmus                text,
                zahlweise               text,
                schuldner_partner_id    bigint        REFERENCES partner (id),
                sepa_mandat_id          bigint        REFERENCES sepa_mandat (id),
                befreiungsgrund         text,
                hinweise                text[]        NOT NULL DEFAULT '{}',
                CONSTRAINT beitragslauf_position_einmal UNIQUE (beitragslauf_id, mitgliedschaft_id)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE forderung (
                id                   bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                schuldner_partner_id bigint        NOT NULL REFERENCES partner (id),
                mitgliedschaft_id    bigint        REFERENCES mitgliedschaft (id),
                beitragsart_id       bigint        NOT NULL REFERENCES beitragsart (id),
                leistungszeitraum    daterange     NOT NULL CHECK (NOT lower_inf(leistungszeitraum) AND NOT upper_inf(leistungszeitraum) AND NOT isempty(leistungszeitraum)),
                betrag               numeric(10,2) NOT NULL CHECK (betrag > 0),
                faellig_am           date          NOT NULL,
                entstehungsgrund     text          NOT NULL CHECK (entstehungsgrund IN ('beitragslauf', 'aufnahme', 'umlage', 'korrektur', 'ruecklastschriftgebuehr', 'rechnung')),
                beitragslauf_id      bigint        REFERENCES beitragslauf (id),
                -- vorgesehene Zahlweise und Mandat zur Zeit der Sollstellung (Grundlage für den Lastschriftlauf, 8.3)
                zahlweise            text          CHECK (zahlweise IN ('lastschrift', 'ueberweisung', 'bar')),
                sepa_mandat_id       bigint        REFERENCES sepa_mandat (id),
                bezug                text,
                angelegt_am          timestamptz   NOT NULL DEFAULT now(),
                CONSTRAINT forderung_lauf_nur_bei_beitragslauf CHECK ((entstehungsgrund = 'beitragslauf') = (beitragslauf_id IS NOT NULL)),
                CONSTRAINT forderung_mandat_nur_bei_lastschrift CHECK (sepa_mandat_id IS NULL OR zahlweise = 'lastschrift')
            )
        SQL);
        // Mitgliedskonto und Lastschriftlauf suchen Forderungen je Schuldner bzw. je Lauf
        DB::statement('CREATE INDEX forderung_schuldner_index ON forderung (schuldner_partner_id)');
        DB::statement('CREATE INDEX forderung_beitragslauf_index ON forderung (beitragslauf_id)');

        foreach (['beitragslauf', 'beitragslauf_position', 'forderung'] as $tabelle) {
            // TRUNCATE sperrt schon Protokoll::fuehren
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
            Protokoll::fuehren($tabelle);
            Rechte::anfuegen($tabelle);
        }
    }
};
