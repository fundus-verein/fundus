<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kontextpflicht im Änderungsprotokoll (E-07, Fachkonzept 3.4 und 18.1).
 *
 * Jede protokollierte Änderung soll zu einem Vorgang gehören: Änderungsart und Quelle setzt ein Dienst mit
 * Kontext::vorgang() in seiner Transaktion. Fehlt der Vorgang, schrieb der Trigger bisher still einen Eintrag ohne
 * Änderungsart und Quelle (Prüfung 30.11.2026: Kennwort setzen, Merk-Token bei der Anmeldung).
 *
 * Neu: Steht die Einstellung fundus.kontext_pflicht = 'an', lehnt der Trigger eine solche Änderung ab
 * (Fehlercode FU001). Die Tests setzen sie für ihre Verbindung (Tests\TestCase), sodass jeder neue Schreibpfad ohne
 * Vorgang dort sofort rot wird. Im Betrieb bleibt sie vorerst aus: Laravel schreibt manche Spalten von users selbst
 * (Merk-Token, Neuberechnung des Kennwort-Hashes bei der Anmeldung), und eine Lücke darf die Anmeldung nicht sperren.
 *
 * Sonst unverändert gegenüber 2026_11_17_130000 (geschützte Spalten) und 2027_01_08_100000 (enable_seqscan = off,
 * hier wieder gesetzt, weil CREATE OR REPLACE die Einstellungen der Funktion ersetzt; AenderungsprotokollTest prüft das).
 * Inhalt und Hash der Einträge ändern sich nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protokolliere() RETURNS trigger
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = fundus, public SET enable_seqscan = off
            AS $$
            DECLARE
              e          aenderungsprotokoll;
              letzter    aenderungsprotokoll;
              zeile      jsonb := to_jsonb(coalesce(NEW, OLD));
              schluessel text := coalesce(TG_ARGV[0], 'id');
              geschuetzt text[] := CASE WHEN TG_NARGS > 1 AND TG_ARGV[1] <> ''
                                        THEN string_to_array(TG_ARGV[1], ',') ELSE '{}' END;
              zeile_alt  jsonb := CASE WHEN TG_OP <> 'INSERT' THEN to_jsonb(OLD) END;
              zeile_neu  jsonb := CASE WHEN TG_OP <> 'DELETE' THEN to_jsonb(NEW) END;
              spalte     text;
            BEGIN
              -- Kontextpflicht (E-07): Jede protokollierte Änderung gehört zu einem Vorgang (Kontext::vorgang).
              -- Nur wo fundus.kontext_pflicht = 'an' gesetzt ist (heute: Tests), siehe Kopf der Migration.
              IF fundus_kontext('aenderungsart') IS NULL AND current_setting('fundus.kontext_pflicht', true) = 'an' THEN
                RAISE EXCEPTION 'Änderung an % (%) ohne Vorgang: Kontext::vorgang() fehlt (E-07).', TG_TABLE_NAME, TG_OP
                  USING ERRCODE = 'FU001';
              END IF;

              FOREACH spalte IN ARRAY geschuetzt LOOP
                IF (zeile_alt -> spalte) <> 'null'::jsonb THEN  -- fehlt der Schlüssel, ist der Vergleich NULL
                  zeile_alt := jsonb_set(zeile_alt, ARRAY[spalte], '"(geschützt)"');
                END IF;
                IF (zeile_neu -> spalte) <> 'null'::jsonb THEN
                  zeile_neu := jsonb_set(zeile_neu, ARRAY[spalte],
                    CASE WHEN TG_OP = 'UPDATE' AND to_jsonb(NEW) -> spalte IS DISTINCT FROM to_jsonb(OLD) -> spalte
                         THEN '"(geändert)"'::jsonb ELSE '"(geschützt)"'::jsonb END);
                END IF;
              END LOOP;

              PERFORM pg_advisory_xact_lock(hashtextextended('fundus:aenderungsprotokoll', 0));
              SELECT * INTO letzter FROM aenderungsprotokoll ORDER BY lfd_nr DESC LIMIT 1;

              e.lfd_nr        := coalesce(letzter.lfd_nr, 0) + 1;
              e.vorher_hash   := coalesce(letzter.hash, '\x00'::bytea);
              e.tabelle       := TG_TABLE_NAME;
              e.datensatz     := zeile ->> schluessel;
              e.aktion        := TG_OP;
              e.alt           := zeile_alt;
              e.neu           := zeile_neu;
              e.benutzer_id   := fundus_kontext('benutzer_id')::bigint;
              e.aenderungsart := fundus_kontext('aenderungsart');
              e.quelle        := fundus_kontext('quelle');
              e.vorgang       := fundus_kontext('vorgang');
              e.bezug         := fundus_kontext('bezug');
              e.kommentar     := fundus_kontext('kommentar');
              e.zeitpunkt     := date_trunc('microseconds', clock_timestamp());
              e.transaktion   := txid_current();
              e.hash          := protokoll_hash(e);

              INSERT INTO aenderungsprotokoll SELECT e.*;
              RETURN NULL;
            END
            $$
        SQL);
    }
};
