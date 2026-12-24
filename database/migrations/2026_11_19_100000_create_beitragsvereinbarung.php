<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Beitragsvereinbarung (Fachkonzept 5.4.3, 7.1 bis 7.3): was dieses Mitglied zahlt.
 *
 *   beitragsvereinbarung           Anker: Mitgliedschaft und Beitragsart, je Paar genau eine
 *                                  Vereinbarung. Eine neue Höhe ist eine Fortschreibung, kein
 *                                  neuer Anker.
 *   beitragsvereinbarung_zustand   mit „gilt ab“: Jahresbetrag, Rhythmus, Zahlweise, abweichender
 *                                  Zahler oder Befreiung mit Grund
 *
 * Jahresbetrag leer heißt „laut Beitragssatz“ (festes Beitragsmodell, 7.2): Der Betrag folgt dann
 * jeder Änderung des Beitragssatzes, ohne dass jede Vereinbarung fortgeschrieben werden muss.
 *
 * Der Mindestbeitrag wird beim Erfassen geprüft (App\Beitraege\Beitragsvereinbarungen), nicht hier:
 * Steigt er später, darf eine bestehende Vereinbarung nicht ungültig werden. Das erkennt der
 * Beitragslauf in der Vorschau (I28). Ebenso ist „liegt innerhalb der Mitgliedschaft“ (I4) laut
 * Fachkonzept 5.7 eine Warnung mit Klärungsfall, keine harte Regel.
 *
 * Das SEPA-Mandat (bei Lastschrift) kommt mit der Mandatsverwaltung (8.2) als weitere Spalte dazu.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Der Eindeutigkeitsindex beginnt mit mitgliedschaft_id und dient zugleich dem Fremdschlüssel
        DB::statement(<<<'SQL'
            CREATE TABLE beitragsvereinbarung (
                id                bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mitgliedschaft_id bigint      NOT NULL REFERENCES mitgliedschaft (id),
                beitragsart_id    bigint      NOT NULL REFERENCES beitragsart (id),
                angelegt_am       timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT beitragsvereinbarung_einmal_je_art UNIQUE (mitgliedschaft_id, beitragsart_id)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE beitragsvereinbarung_zustand (
                id                      bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                beitragsvereinbarung_id bigint        NOT NULL REFERENCES beitragsvereinbarung (id),
                gueltig                 daterange     NOT NULL,
                jahresbetrag            numeric(10,2) CHECK (jahresbetrag > 0),
                rhythmus                text          CHECK (rhythmus IN ('jaehrlich', 'halbjaehrlich', 'vierteljaehrlich', 'monatlich')),
                zahlweise               text          CHECK (zahlweise IN ('lastschrift', 'ueberweisung', 'bar')),
                zahler_partner_id       bigint        REFERENCES partner (id),
                befreiungsgrund         text          CHECK (btrim(befreiungsgrund) <> ''),
                -- Entweder zahlend (Rhythmus und Zahlweise) oder befreit (nur der Grund)
                CONSTRAINT beitragsvereinbarung_zahlend_oder_befreit CHECK (
                    (befreiungsgrund IS NULL AND rhythmus IS NOT NULL AND zahlweise IS NOT NULL)
                    OR (befreiungsgrund IS NOT NULL AND jahresbetrag IS NULL AND rhythmus IS NULL
                        AND zahlweise IS NULL AND zahler_partner_id IS NULL)),
                CONSTRAINT beitragsvereinbarung_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT beitragsvereinbarung_zustand_ohne_ueberschneidung UNIQUE (beitragsvereinbarung_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('beitragsvereinbarung');
        Protokoll::fuehren('beitragsvereinbarung_zustand');
        // Der Anker ändert sich nie (anfügen); der Zustand wird fortgeschrieben (schreiben)
        Rechte::anfuegen('beitragsvereinbarung');
        Rechte::schreiben('beitragsvereinbarung_zustand');
    }
};
