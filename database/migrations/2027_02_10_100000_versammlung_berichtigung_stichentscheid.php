<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mitgliederversammlung, Ergebnisse (Fachkonzept 14.1; 23.11.2026):
 *
 *  - Stichentscheid: Bei Stimmengleichheit entscheidet die Stimme der Versammlungsleitung, wenn der Verein das
 *    eingestellt hat (Vereinsparameter versammlung.stichentscheid; Satzung des Beispielvereins). Das
 *    gilt nur für die einfache Mehrheit der abgegebenen Stimmen; bei zwei Dritteln, Einstimmigkeit usw. gibt es
 *    keinen Stichentscheid. Der CHECK sichert genau das: nur bei „abgegeben“, nur wenn beschlussfähig und nur,
 *    wenn Ja und Nein gleich viele und mindestens eine sind.
 *
 *  - Berichtigung: Ein Ergebnis bleibt unveränderlich (die Anwendung darf nur anfügen). Ist es falsch erfasst
 *    (z. B. verzählt), entsteht eine Berichtigung: eine neue Zeile mit Verweis auf die alte und einer Begründung.
 *    Sie betrifft denselben Antrag oder dieselbe Wahl (Art, Tagesordnungspunkt, Titel, Wortlaut, Amt, Kandidat,
 *    Amtszeit) und dieselbe Momentaufnahme der Stimmen; nur Stimmen, Mehrheitsregel, Stichentscheid und der
 *    Nachweis aus dem Werkzeug ändern sich. Jede Zeile wird höchstens einmal berichtigt (UNIQUE), die Kette bleibt
 *    so lesbar.
 *
 *    Bleibt das Ergebnis angenommen, behält die Berichtigung Beschluss und Besetzung der alten Zeile. Deshalb fällt
 *    die Eindeutigkeit von beschluss_id und besetzung_id weg; der Trigger lässt eine Wiederholung nur bei der
 *    Berichtigung genau dieser Zeile zu.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE versammlung_abstimmung
                ADD COLUMN stichentscheid text CHECK (stichentscheid IN ('ja', 'nein')),
                ADD COLUMN berichtigt_id  bigint UNIQUE REFERENCES versammlung_abstimmung (id),
                ADD COLUMN begruendung    text CHECK (begruendung IS NULL OR btrim(begruendung) <> ''),
                ADD CONSTRAINT versammlung_abstimmung_berichtigung CHECK ((berichtigt_id IS NULL) = (begruendung IS NULL)),
                ADD CONSTRAINT versammlung_abstimmung_nicht_sich_selbst CHECK (berichtigt_id IS NULL OR berichtigt_id <> id),
                ADD CONSTRAINT versammlung_abstimmung_stichentscheid CHECK (
                    stichentscheid IS NULL
                    OR (mehrheit = 'abgegeben' AND beschlussfaehig
                        AND praesenz_ja + online_ja = praesenz_nein + online_nein AND praesenz_ja + online_ja > 0
                        AND angenommen = (stichentscheid = 'ja'))),
                DROP CONSTRAINT versammlung_abstimmung_beschluss_id_key,
                DROP CONSTRAINT versammlung_abstimmung_besetzung_id_key
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION versammlung_abstimmung_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                alt versammlung_abstimmung;
            BEGIN
                IF (SELECT status FROM versammlung WHERE id = NEW.versammlung_id) <> 'eingeladen' THEN
                    RAISE EXCEPTION 'Ergebnisse erfasst man bei einer Versammlung, zu der eingeladen wurde und die noch nicht abgeschlossen ist.';
                END IF;
                IF NEW.top_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM versammlung_top WHERE id = NEW.top_id AND versammlung_id = NEW.versammlung_id) THEN
                    RAISE EXCEPTION 'Der Tagesordnungspunkt gehört nicht zu dieser Versammlung.';
                END IF;

                IF NEW.berichtigt_id IS NOT NULL THEN
                    SELECT * INTO alt FROM versammlung_abstimmung WHERE id = NEW.berichtigt_id;
                    IF alt.versammlung_id IS DISTINCT FROM NEW.versammlung_id
                       OR alt.art IS DISTINCT FROM NEW.art OR alt.top_id IS DISTINCT FROM NEW.top_id
                       OR alt.titel IS DISTINCT FROM NEW.titel OR alt.wortlaut IS DISTINCT FROM NEW.wortlaut
                       OR alt.amt_id IS DISTINCT FROM NEW.amt_id OR alt.kandidat_id IS DISTINCT FROM NEW.kandidat_id
                       OR alt.amtszeit_bis IS DISTINCT FROM NEW.amtszeit_bis
                       OR alt.stimmen_gesamt IS DISTINCT FROM NEW.stimmen_gesamt OR alt.stimmen_anwesend IS DISTINCT FROM NEW.stimmen_anwesend
                       OR alt.quorum_prozent IS DISTINCT FROM NEW.quorum_prozent THEN
                        RAISE EXCEPTION 'Eine Berichtigung betrifft denselben Antrag mit derselben Momentaufnahme der Stimmen; nur die Stimmen und die Mehrheitsregel ändern sich.';
                    END IF;
                END IF;

                -- Beschluss und Besetzung gehören zu genau einem geltenden Ergebnis; die Berichtigung darf sie übernehmen
                IF NEW.beschluss_id IS NOT NULL AND EXISTS (
                    SELECT 1 FROM versammlung_abstimmung a WHERE a.beschluss_id = NEW.beschluss_id
                       AND a.id IS DISTINCT FROM NEW.berichtigt_id
                       AND NOT EXISTS (SELECT 1 FROM versammlung_abstimmung b WHERE b.berichtigt_id = a.id)) THEN
                    RAISE EXCEPTION 'Dieser Beschluss gehört schon zu einem anderen Ergebnis.';
                END IF;
                IF NEW.besetzung_id IS NOT NULL AND EXISTS (
                    SELECT 1 FROM versammlung_abstimmung a WHERE a.besetzung_id = NEW.besetzung_id
                       AND a.id IS DISTINCT FROM NEW.berichtigt_id
                       AND NOT EXISTS (SELECT 1 FROM versammlung_abstimmung b WHERE b.berichtigt_id = a.id)) THEN
                    RAISE EXCEPTION 'Diese Besetzung gehört schon zu einem anderen Ergebnis.';
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
    }
};
