<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Förder-Auszahlungen in die Überweisungsdatei und ins Kassenbuch (Fachkonzept 13.7, 10.13; Abkürzung A9, 28.11.2026).
 *
 *   antrag_auszahlung.bankverbindung_id  Konto des Empfängers: eine Bankverbindung des Antragstellers oder eines anderen
 *                                        Partners (z. B. der Schule). Leer = Überweisung von Hand im Online-Banking wie
 *                                        bisher. Bewusst ein Verweis und keine IBAN-Kopie: Die Auszahlung ist
 *                                        unveränderlich, die Bankverbindung dagegen folgt den Löschregeln der Bankdaten
 *                                        (17, Bankdatenloeschung) und lässt sich überschreiben.
 *   antrag_auszahlung.buchung_id         Buchung des Kontoumsatzes zur Auszahlung. Zweite Abschlussgruppe neben der
 *                                        Freigabe (E-37): einmal gesetzt, danach fest; nur nach der Freigabe.
 *   ueberweisungsdatei_position.antrag_auszahlung_id  dritte Art Auszahlung in der Datei neben Auslagen und Guthaben;
 *                                        dieselbe Sperre gegen eine Auszahlung in zwei geltenden Dateien.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE antrag_auszahlung
                ADD COLUMN bankverbindung_id bigint REFERENCES bankverbindung (id),
                ADD COLUMN buchung_id        bigint UNIQUE REFERENCES buchung (id),
                ADD CONSTRAINT antrag_auszahlung_buchung CHECK (buchung_id IS NULL OR freigabe_ergebnis = 'freigegeben');
            CREATE INDEX antrag_auszahlung_bankverbindung_id_index ON antrag_auszahlung (bankverbindung_id);

            ALTER TABLE ueberweisungsdatei_position
                ADD COLUMN antrag_auszahlung_id bigint REFERENCES antrag_auszahlung (id),
                DROP CONSTRAINT ueberweisungsdatei_position_wofuer,
                ADD CONSTRAINT ueberweisungsdatei_position_wofuer CHECK (num_nonnulls(auslagenantrag_id, guthaben_rueckzahlung_id, antrag_auszahlung_id) = 1);
            CREATE INDEX ueberweisungsdatei_position_antrag_auszahlung_id_index ON ueberweisungsdatei_position (antrag_auszahlung_id);

            -- Keine Auszahlung in zwei geltenden Dateien: sonst überweist die Bank doppelt
            CREATE OR REPLACE FUNCTION ueberweisungsdatei_position_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('ueberweisungsdatei'));
                IF EXISTS (SELECT 1 FROM ueberweisungsdatei_position p JOIN ueberweisungsdatei d ON d.id = p.ueberweisungsdatei_id AND d.verworfen_am IS NULL
                            WHERE (p.auslagenantrag_id = NEW.auslagenantrag_id OR p.guthaben_rueckzahlung_id = NEW.guthaben_rueckzahlung_id
                                   OR p.antrag_auszahlung_id = NEW.antrag_auszahlung_id)) THEN
                    RAISE EXCEPTION 'Diese Auszahlung steht schon in einer Überweisungsdatei.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);

        // Gebucht ist eine zweite Abschlussgruppe neben der Freigabe (E-37)
        DB::statement('DROP TRIGGER einmal_setzen ON antrag_auszahlung');
        Abschluss::gruppen('antrag_auszahlung', [['freigabe_am', 'freigabe_von', 'freigabe_ergebnis', 'freigabe_grund'], ['buchung_id']]);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER einmal_setzen ON antrag_auszahlung');
        DB::statement('REVOKE UPDATE (buchung_id) ON TABLE fundus.antrag_auszahlung FROM '.Rechte::ANWENDUNG);
        Abschluss::spalten('antrag_auszahlung', ['freigabe_am', 'freigabe_von', 'freigabe_ergebnis', 'freigabe_grund']);
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ueberweisungsdatei_position_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('ueberweisungsdatei'));
                IF EXISTS (SELECT 1 FROM ueberweisungsdatei_position p JOIN ueberweisungsdatei d ON d.id = p.ueberweisungsdatei_id AND d.verworfen_am IS NULL
                            WHERE (p.auslagenantrag_id = NEW.auslagenantrag_id OR p.guthaben_rueckzahlung_id = NEW.guthaben_rueckzahlung_id)) THEN
                    RAISE EXCEPTION 'Diese Auszahlung steht schon in einer Überweisungsdatei.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            ALTER TABLE ueberweisungsdatei_position
                DROP CONSTRAINT ueberweisungsdatei_position_wofuer,
                DROP COLUMN antrag_auszahlung_id,
                ADD CONSTRAINT ueberweisungsdatei_position_wofuer CHECK (num_nonnulls(auslagenantrag_id, guthaben_rueckzahlung_id) = 1);
            ALTER TABLE antrag_auszahlung DROP CONSTRAINT antrag_auszahlung_buchung, DROP COLUMN buchung_id, DROP COLUMN bankverbindung_id;
        SQL);
    }
};
