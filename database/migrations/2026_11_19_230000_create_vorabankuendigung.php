<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Vorabankündigung der Lastschrift (Fachkonzept 8.3 Schritt 4, 5.4.4).
 *
 *   vorabankuendigung   je Lauf und Mandat höchstens eine; hält fest, was wem auf welchem Weg
 *                       angekündigt wurde (Betrag, Termin, Bankverbindung, Kanal, Ziel, Text als
 *                       Momentaufnahme). Art „dauer“ nennt alle künftigen Termine (jährlich am selben
 *                       Tag) und gilt für spätere Läufe weiter, solange Betrag, Termin, Mandat und
 *                       Bankverbindung gleich bleiben; das prüft der Dienst, nicht die Datenbank.
 *
 * Hart in der Datenbank: angekündigt wird erst nach der Freigabe und vor der Einreichung (8.3:
 * „Freigabe vor der Vorabankündigung“), der Betrag ist genau die Summe der Positionen dieses Mandats
 * im Lauf, die Bankverbindung ist die des Mandats am Einzugstermin, und der Tag liegt nicht nach dem
 * Termin. Unveränderlich (Trigger unveraenderlich, Rechte anfügen) und protokolliert. Den Verweis auf
 * eine allgemeine Nachricht (5.4.8) ergänzt der Kommunikations-Kern später als eigene Spalte.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE vorabankuendigung (
                id                 bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                lastschriftlauf_id bigint        NOT NULL REFERENCES lastschriftlauf (id),
                sepa_mandat_id     bigint        NOT NULL REFERENCES sepa_mandat (id),
                bankverbindung_id  bigint        NOT NULL REFERENCES bankverbindung (id),
                art                text          NOT NULL CHECK (art IN ('einzeln', 'dauer')),
                betrag             numeric(10,2) NOT NULL CHECK (betrag > 0),
                termin             date          NOT NULL,
                angekuendigt_am    date          NOT NULL,
                kanal              text          NOT NULL CHECK (kanal IN ('email', 'brief', 'portal')),
                ziel               text,
                nachricht          text          NOT NULL CHECK (btrim(nachricht) <> ''),
                vermerkt_von       bigint        NOT NULL REFERENCES users (id),
                vermerkt_am        timestamptz   NOT NULL DEFAULT now(),
                CONSTRAINT vorabankuendigung_einmal_je_lauf_und_mandat UNIQUE (lastschriftlauf_id, sepa_mandat_id),
                CONSTRAINT vorabankuendigung_ziel_ausser_portal CHECK ((kanal = 'portal') = (ziel IS NULL)),
                CONSTRAINT vorabankuendigung_vor_dem_termin CHECK (angekuendigt_am <= termin)
            )
        SQL);
        // Die Prüfung „gilt eine Dauerankündigung?“ liest je Mandat die letzte Ankündigung
        DB::statement('CREATE INDEX vorabankuendigung_mandat_index ON vorabankuendigung (sepa_mandat_id)');

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION vorabankuendigung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_status text := lastschriftlauf_status(NEW.lastschriftlauf_id);
                v_faelligkeit date;
                v_summe numeric;
            BEGIN
                IF v_status NOT IN ('freigegeben', 'datei_erzeugt') THEN
                    RAISE EXCEPTION 'Lastschriftlauf %: Vorabankündigung nur nach der Freigabe und vor der Einreichung (Status %).', NEW.lastschriftlauf_id, v_status
                        USING ERRCODE = 'check_violation';
                END IF;
                SELECT faelligkeit INTO v_faelligkeit FROM lastschriftlauf WHERE id = NEW.lastschriftlauf_id;
                IF NEW.termin <> v_faelligkeit THEN
                    RAISE EXCEPTION 'Vorabankündigung: Termin % ist nicht der Einzugstermin des Laufs (%).', NEW.termin, v_faelligkeit
                        USING ERRCODE = 'check_violation';
                END IF;
                SELECT sum(p.betrag) INTO v_summe FROM lastschriftposition p
                 WHERE p.lastschriftlauf_id = NEW.lastschriftlauf_id AND p.sepa_mandat_id = NEW.sepa_mandat_id
                   AND lastschriftposition_bindet(p.id);
                IF v_summe IS NULL OR v_summe <> NEW.betrag THEN
                    RAISE EXCEPTION 'Vorabankündigung: Betrag % passt nicht zu den Positionen des Mandats im Lauf (%).', NEW.betrag, coalesce(v_summe, 0)
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT FROM sepa_mandat_zustand z WHERE z.sepa_mandat_id = NEW.sepa_mandat_id
                                 AND z.gueltig @> NEW.termin AND z.bankverbindung_id = NEW.bankverbindung_id) THEN
                    RAISE EXCEPTION 'Vorabankündigung: Die Bankverbindung ist am Einzugstermin nicht die des Mandats.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER vorabankuendigung_pruefen BEFORE INSERT ON vorabankuendigung
                FOR EACH ROW EXECUTE FUNCTION vorabankuendigung_pruefen();
        SQL);

        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON vorabankuendigung FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        Protokoll::fuehren('vorabankuendigung');
        Rechte::anfuegen('vorabankuendigung');
    }
};
