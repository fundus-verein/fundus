<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bankverbindungen von Partnern (Fachkonzept 5.4.4, 8.2): das Konto, von dem per Lastschrift
 * eingezogen wird. Nicht zu verwechseln mit den Konten des Vereins (geldkonto).
 *
 *   bankverbindung          Anker: der Partner, der Inhaber des Kontos ist. Ein eigener Anker,
 *                           weil mehrere Mandate dasselbe Konto nutzen können (Eltern zahlen für
 *                           mehrere Kinder). Zahlt jemand, der kein Mitglied ist, ist er Partner
 *                           „nur Zahler“.
 *   bankverbindung_zustand  mit „gilt ab“: Kontoinhaber wie bei der Bank geführt, IBAN, BIC.
 *                           Ein Kontowechsel desselben Inhabers ist eine Fortschreibung (8.2).
 *
 * Die Prüfziffer der IBAN prüft der Dienst (App\Lastschrift\Bankverbindungen); hier stehen die
 * Formate, so wie beim Geldkonto. Kein Index auf partner_id: Gelesen wird nur in der
 * Partneransicht, bei Vereinsgröße wenige hundert Zeilen (docs/technik/datenmodell.md › Indizes).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE bankverbindung (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id  bigint      NOT NULL REFERENCES partner (id),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE bankverbindung_zustand (
                id                bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                bankverbindung_id bigint    NOT NULL REFERENCES bankverbindung (id),
                gueltig           daterange NOT NULL,
                -- so, wie die Bank den Inhaber führt (Empfängerüberprüfung, Fachkonzept 8.1); höchstens 70 Zeichen im SEPA-Format
                kontoinhaber      text      NOT NULL CHECK (btrim(kontoinhaber) <> '' AND length(kontoinhaber) <= 70),
                iban              text      NOT NULL CHECK (iban ~ '^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$'),  -- ohne Leerzeichen
                bic               text      CHECK (bic ~ '^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$'),
                CONSTRAINT bankverbindung_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT bankverbindung_zustand_ohne_ueberschneidung UNIQUE (bankverbindung_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('bankverbindung');
        Protokoll::fuehren('bankverbindung_zustand');
        // Der Inhaber ändert sich nie (anfügen): Ein neuer Inhaber ist eine neue Bankverbindung und ein neues Mandat (8.2)
        Rechte::anfuegen('bankverbindung');
        Rechte::schreiben('bankverbindung_zustand');
    }
};
