<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Öffentliches Formular „Mitgliedsantrag“ (Fachkonzept 15.1, 15.4, 8.1): erweitert `formulareingang`
 * (Migration 2026_12_28_100000).
 *
 *   mandat_dokument_id  Wer im Antrag ein SEPA-Lastschriftmandat erteilt, hat damit ein eigenes Dokument:
 *                       Kontoinhaber, IBAN, der Mandatstext in der Fassung, die er vor sich hatte, und die
 *                       Gläubiger-ID (Dokumentart „SEPA-Mandat“, sehen nur mit „Bankdaten sehen“). Die
 *                       Beitrittserklärung selbst enthält keine Bankdaten: Wer Mitgliederdaten sieht, soll
 *                       nicht automatisch IBANs sehen.
 *   partner_id          Der Partner, der bei der Übernahme angelegt oder verknüpft wurde.
 *   mitgliedschaft_id   Die Mitgliedschaft (Status „beantragt“), die aus dem Eingang entstand.
 *
 * Hart in der Datenbank: Eine Übernahme als Mitglied hat Partner und Mitgliedschaft; ein Ziel passt
 * zur Art des Formulars (Antrag nur beim Förderantrag, Mitgliedschaft nur beim Mitgliedsantrag); das
 * Mandat-Dokument gibt es nur beim Mitgliedsantrag und erst mit der Bestätigung; es bleibt danach, wie es war.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE formulareingang DROP CONSTRAINT formulareingang_art_check');
        DB::statement("ALTER TABLE formulareingang ADD CONSTRAINT formulareingang_art_check CHECK (art IN ('foerderantrag', 'mitgliedsantrag'))");
        DB::statement('ALTER TABLE formulareingang
            ADD COLUMN mandat_dokument_id bigint UNIQUE REFERENCES dokument (id),
            ADD COLUMN partner_id         bigint REFERENCES partner (id),
            ADD COLUMN mitgliedschaft_id  bigint UNIQUE REFERENCES mitgliedschaft (id)');

        DB::statement('ALTER TABLE formulareingang DROP CONSTRAINT formulareingang_uebernommen_mit_ziel');
        DB::statement('ALTER TABLE formulareingang DROP CONSTRAINT formulareingang_ziel_nur_uebernommen');
        DB::statement(<<<'SQL'
            ALTER TABLE formulareingang
                ADD CONSTRAINT formulareingang_uebernommen_mit_ziel CHECK (status <> 'uebernommen' OR
                    (art = 'foerderantrag' AND antrag_id IS NOT NULL)
                    OR (art = 'mitgliedsantrag' AND mitgliedschaft_id IS NOT NULL AND partner_id IS NOT NULL)),
                ADD CONSTRAINT formulareingang_ziel_nur_uebernommen CHECK (
                    (antrag_id IS NULL AND mitgliedschaft_id IS NULL AND partner_id IS NULL) OR status = 'uebernommen'),
                ADD CONSTRAINT formulareingang_ziel_passt_zur_art CHECK (
                    (antrag_id IS NULL OR art = 'foerderantrag') AND ((mitgliedschaft_id IS NULL AND partner_id IS NULL) OR art = 'mitgliedsantrag')),
                ADD CONSTRAINT formulareingang_mandat_nur_mitgliedsantrag CHECK (
                    mandat_dokument_id IS NULL OR (art = 'mitgliedsantrag' AND status <> 'unbestaetigt'))
        SQL);

        // Die Prüffunktion kennt jetzt auch das Mandat-Dokument: Es bleibt nach der Bestätigung, wie es war
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION formulareingang_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF OLD.status <> 'unbestaetigt' THEN
                        RAISE EXCEPTION 'Ein bestätigter Formulareingang wird nie gelöscht (Fachkonzept 15.4, G5).';
                    END IF;
                    RETURN OLD;
                END IF;

                -- Was der Absender eingereicht hat, bleibt, wie es war
                IF NEW.art IS DISTINCT FROM OLD.art OR NEW.email IS DISTINCT FROM OLD.email
                   OR NEW.formularfassung IS DISTINCT FROM OLD.formularfassung
                   OR NEW.bestaetigung_hash IS DISTINCT FROM OLD.bestaetigung_hash
                   OR NEW.eingegangen_am IS DISTINCT FROM OLD.eingegangen_am
                   OR NEW.gueltig_bis IS DISTINCT FROM OLD.gueltig_bis THEN
                    RAISE EXCEPTION 'Ein Formulareingang wird nicht nachträglich geändert.';
                END IF;
                IF NEW.angaben IS NOT NULL AND NEW.angaben IS DISTINCT FROM OLD.angaben THEN
                    RAISE EXCEPTION 'Die Angaben eines Formulareingangs werden nicht nachträglich geändert.';
                END IF;

                -- Der Verlauf geht nur vorwärts: unbestätigt → bestätigt → übernommen oder abgelehnt
                IF NEW.status IS DISTINCT FROM OLD.status AND NOT (
                       (OLD.status = 'unbestaetigt' AND NEW.status = 'bestaetigt')
                    OR (OLD.status = 'bestaetigt' AND NEW.status IN ('uebernommen', 'abgelehnt'))) THEN
                    RAISE EXCEPTION 'Ein Formulareingang geht von „%“ nicht nach „%“.', OLD.status, NEW.status;
                END IF;
                IF OLD.status IN ('uebernommen', 'abgelehnt') THEN
                    RAISE EXCEPTION 'Ein erledigter Formulareingang wird nicht mehr geändert.';
                END IF;
                IF OLD.status = 'bestaetigt' AND (NEW.bestaetigt_am IS DISTINCT FROM OLD.bestaetigt_am
                   OR NEW.dokument_id IS DISTINCT FROM OLD.dokument_id
                   OR NEW.mandat_dokument_id IS DISTINCT FROM OLD.mandat_dokument_id) THEN
                    RAISE EXCEPTION 'Bestätigung und Dokumente eines Formulareingangs bleiben, wie sie waren.';
                END IF;
                RETURN NEW;
            END
            $$
        SQL);

        // Neue Spalten brauchen keine neuen Rechte: Die Tabelle ist schon freigegeben und protokolliert
        Rechte::schreiben('formulareingang');
    }
};
