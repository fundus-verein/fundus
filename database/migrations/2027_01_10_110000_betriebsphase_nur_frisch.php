<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Betriebsphase: „Einrichtung begonnen“ nur bei einer frischen Installation (Sicherheitsprüfung 19.11.2026, M8).
 *
 * Hat eine Bestandsinstallation keinen Eintrag in `betriebsphase`, gilt sie als aktiv. Bisher durfte fundus_app
 * dort trotzdem `einrichtung_begonnen` einfügen und danach `einrichtung_zuruecksetzen('alles')` aufrufen, das
 * alles samt Änderungsprotokoll löscht (E-38). Jetzt lehnt der Trigger den Beginn ab, sobald es Personen, Rollen,
 * Mitgliedschaften, Kontoumsätze oder Buchungen aus einer früheren Transaktion gibt (am Änderungsprotokoll
 * erkennbar). Die Ersteinrichtung selbst legt Personen und Rollen in derselben Transaktion an und bleibt möglich.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION betriebsphase_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v betriebsphase;
                letzte_vorlage bigint;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtextextended('fundus:betriebsphase', 0));

                IF NEW.art = 'einrichtung_begonnen' THEN
                    IF EXISTS (SELECT FROM betriebsphase) THEN
                        RAISE EXCEPTION 'Die Einrichtung ist schon begonnen oder abgeschlossen.' USING ERRCODE = 'check_violation';
                    END IF;
                    -- Nur eine frische Installation beginnt die Einrichtung (M8): Gibt es schon Personen, Rollen oder
                    -- Kassenbuch aus früheren Transaktionen, ist der Verein in Betrieb, und „in Einrichtung“ würde das
                    -- Zurücksetzen samt Protokoll erlauben. Die Ersteinrichtung legt Personen und Rollen in derselben
                    -- Transaktion an, die zählen nicht.
                    IF EXISTS (SELECT FROM aenderungsprotokoll
                                WHERE tabelle IN ('partner', 'rollenzuweisung', 'mitgliedschaft', 'kontoumsatz', 'buchung')
                                  AND transaktion <> txid_current()) THEN
                        RAISE EXCEPTION 'Diese Installation hat schon Daten; die Einrichtung lässt sich nicht nachträglich beginnen.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                IF betriebsphase() <> 'in_einrichtung' THEN
                    RAISE EXCEPTION 'Der Verein ist nicht in Einrichtung.' USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.art IN ('abgenommen', 'abnahme_abgelehnt') THEN
                    SELECT * INTO v FROM betriebsphase WHERE id = NEW.vorlage_id AND art = 'zur_abnahme_vorgelegt';
                    IF NOT FOUND THEN
                        RAISE EXCEPTION 'Es gibt keine Vorlage zur Abnahme.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.durch = v.durch THEN
                        RAISE EXCEPTION 'Abnehmen oder ablehnen muss eine andere Person als die, die vorgelegt hat (I63).' USING ERRCODE = 'check_violation';
                    END IF;
                    IF EXISTS (SELECT FROM betriebsphase WHERE id > v.id AND (art IN ('abgenommen', 'abnahme_abgelehnt', 'zurueckgesetzt', 'zur_abnahme_vorgelegt'))) THEN
                        RAISE EXCEPTION 'Die Vorlage ist nicht mehr aktuell; bitte neu vorlegen.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.art = 'abgenommen' AND NEW.stand_hash IS DISTINCT FROM v.stand_hash THEN
                        RAISE EXCEPTION 'Der Stand hat sich seit der Vorlage geändert; bitte neu vorlegen.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
    }
};
