<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zwei Tabellen aus dem Änderungsprotokoll nehmen (24.11.2026, Entscheidung „Postfachläufe und Adressabgleich“).
 *
 * Anlass: Das Änderungsprotokoll wuchs auf der Hauptinstallation schneller als die Fachdaten. Gemessen:
 *
 * - `postfach_lauf` bekommt alle fünf Minuten eine Zeile, auch wenn keine Mail kam. Mit Protokoll-Trigger
 *   wären das rund 105.000 Einträge (etwa 50 MB) im Jahr, die nie gelöscht werden dürfen. Die Tabelle ist
 *   ein Betriebsprotokoll wie `anmeldeprotokoll` und `sicherungslauf`, keine Fachdaten und nicht
 *   steuerrelevant; die Mails selbst (`eingangsmail`, das .eml als Dokument) bleiben protokolliert.
 *   Technische Protokolle werden nach einer Frist gelöscht (Fachkonzept 18.1, 17.4). Darum löscht
 *   `postfach_lauf_aufraeumen` Läufe nach der Frist aus dem Vereinsparameter `postfach.lauf_aufbewahrung_tage`.
 *   Die Untergrenze von sieben Tagen steht hier fest, und der jüngste Lauf je Postfach bleibt immer stehen:
 *   Die Liste „E-Mails“ zeigt daraus den Stand des letzten Abrufs (Fachkonzept 11.6).
 *
 * - `adressabgleich_ergebnis` bekommt je Lauf eine Zeile für jede Anschrift (bei rund 1.000 Mitgliedern etwa
 *   1.000 Protokolleinträge je Lauf, mit Adressvorschlägen im Klartext). Die Tabelle schützt sich schon selbst
 *   (Trigger `adressabgleich_schuetzen`: nicht löschen, nicht umschreiben, nur einmal entscheiden), wer und
 *   wann entschieden hat, steht in der Zeile (E-37), und ein übernommener Vorschlag landet als Korrektur der
 *   Anschrift in `anschrift_zustand` und damit im Protokoll (Fachkonzept 18.7). Gleiches Muster wie die
 *   KI-Vorschläge (E-44). Der Lauf selbst (`adressabgleich`) bleibt protokolliert.
 *
 * Bisherige Protokolleinträge bleiben, wie sie sind (E-05: das Protokoll wird nie geändert). Der Schutz vor
 * TRUNCATE (`kein_truncate`) bleibt an beiden Tabellen.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP TRIGGER protokoll ON postfach_lauf');
        DB::statement('DROP TRIGGER protokoll ON adressabgleich_ergebnis');

        // Die Anwendung darf an postfach_lauf weiter nur anfügen (E-23); gelöscht wird nur hier, nach der Frist.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION postfach_lauf_aufraeumen(p_tage integer) RETURNS integer
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = fundus, public
            AS $$
            DECLARE
                anzahl integer;
            BEGIN
                IF p_tage IS NULL OR p_tage < 7 THEN
                    RAISE EXCEPTION 'Postfachläufe bleiben mindestens 7 Tage (angefragt: %).', p_tage
                        USING ERRCODE = 'check_violation';
                END IF;
                DELETE FROM postfach_lauf l
                 WHERE l.beendet_am < now() - make_interval(days => p_tage)
                   AND l.id <> (SELECT max(j.id) FROM postfach_lauf j WHERE j.postfach = l.postfach);
                GET DIAGNOSTICS anzahl = ROW_COUNT;
                RETURN anzahl;
            END
            $$;
            REVOKE ALL ON FUNCTION postfach_lauf_aufraeumen(integer) FROM PUBLIC;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION postfach_lauf_aufraeumen(integer) TO '.Rechte::ANWENDUNG);
    }
};
