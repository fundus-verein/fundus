<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Neue Bankverbindung aus dem Mitgliederportal (Fachkonzept 15.2, 8.1, 8.2): Ein Mitglied meldet eine neue IBAN
 * und erteilt dafür ein neues Online-Mandat. Je nach Vereinsparameter (`freigabe.portal_bankverbindung`) prüft
 * die Verwaltung den Antrag zuerst; sonst übernimmt Fundus ihn sofort.
 *
 *   offen          Der Antrag liegt vor. Das Mandat-Dokument (Kontoinhaber, IBAN, Wortlaut in der Fassung, die das
 *                  Mitglied vor sich hatte, Gläubiger-ID; Dokumentart „SEPA-Mandat“, sehen nur mit „Bankdaten
 *                  sehen“) ist abgelegt; `angaben` hält dieselben Werte für die Übernahme.
 *   uebernommen    Bankverbindung und Mandat sind angelegt, die alte Verbindung ist beendet. `angaben` ist
 *                  gelöscht: Die IBAN steht jetzt in der Bankverbindung und im Dokument, nicht doppelt hier.
 *   abgelehnt      Die Verwaltung hat den Antrag abgelehnt, mit Grund. Auch dann bleibt nur das Dokument.
 *
 * Hart in der Datenbank (nie nur in PHP):
 *   - Je Person höchstens ein offener Antrag.
 *   - Der Verlauf geht nur vorwärts (offen → übernommen oder abgelehnt); was das Mitglied eingereicht hat,
 *     ändert sich nie; ein erledigter Antrag wird nicht mehr geändert, nie gelöscht.
 *   - Eine Übernahme nennt Bankverbindung und Mandat, eine Ablehnung einen Grund. `erledigt_von` fehlt nur
 *     bei der automatischen Übernahme ohne Freigabe.
 *   - `angaben` steht nicht im Änderungsprotokoll: Das Protokoll ist unveränderlich und dürfte die IBAN nie
 *     wieder hergeben.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE kontoaenderung (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id         bigint      NOT NULL REFERENCES partner (id),
                -- das Portalkonto, mit dem der Antrag gestellt wurde
                konto_id           bigint      NOT NULL REFERENCES users (id),
                gilt_ab            date        NOT NULL,
                eingegangen_am     timestamptz NOT NULL DEFAULT now(),
                angaben            jsonb,
                dokument_id        bigint      NOT NULL UNIQUE REFERENCES dokument (id),
                status             text        NOT NULL DEFAULT 'offen' CHECK (status IN ('offen', 'uebernommen', 'abgelehnt')),
                erledigt_am        timestamptz,
                erledigt_von       bigint      REFERENCES users (id),
                abgelehnt_grund    text        CHECK (abgelehnt_grund IS NULL OR btrim(abgelehnt_grund) <> ''),
                bankverbindung_id  bigint      UNIQUE REFERENCES bankverbindung (id),
                sepa_mandat_id     bigint      UNIQUE REFERENCES sepa_mandat (id),
                CONSTRAINT kontoaenderung_offen_mit_angaben CHECK ((status = 'offen') = (angaben IS NOT NULL)),
                CONSTRAINT kontoaenderung_erledigt_mit_zeit CHECK ((status = 'offen') = (erledigt_am IS NULL)),
                CONSTRAINT kontoaenderung_uebernommen_mit_ziel CHECK (
                    (status = 'uebernommen') = (bankverbindung_id IS NOT NULL AND sepa_mandat_id IS NOT NULL)),
                CONSTRAINT kontoaenderung_ablehnung_mit_grund CHECK ((status = 'abgelehnt') = (abgelehnt_grund IS NOT NULL)),
                CONSTRAINT kontoaenderung_abgelehnt_von_mensch CHECK (status <> 'abgelehnt' OR erledigt_von IS NOT NULL)
            )
        SQL);
        DB::statement("CREATE UNIQUE INDEX kontoaenderung_ein_offener_antrag ON kontoaenderung (partner_id) WHERE status = 'offen'");

        DB::statement(<<<'SQL'
            CREATE FUNCTION kontoaenderung_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Ein Antrag auf eine neue Bankverbindung wird nie gelöscht (Fachkonzept 15.2, G5).';
                END IF;

                IF NEW.partner_id IS DISTINCT FROM OLD.partner_id OR NEW.konto_id IS DISTINCT FROM OLD.konto_id
                   OR NEW.gilt_ab IS DISTINCT FROM OLD.gilt_ab OR NEW.eingegangen_am IS DISTINCT FROM OLD.eingegangen_am
                   OR NEW.dokument_id IS DISTINCT FROM OLD.dokument_id THEN
                    RAISE EXCEPTION 'Ein Antrag auf eine neue Bankverbindung wird nicht nachträglich geändert.';
                END IF;
                IF NEW.angaben IS NOT NULL AND NEW.angaben IS DISTINCT FROM OLD.angaben THEN
                    RAISE EXCEPTION 'Die Angaben eines Antrags werden nicht nachträglich geändert.';
                END IF;
                IF OLD.status <> 'offen' THEN
                    RAISE EXCEPTION 'Ein erledigter Antrag wird nicht mehr geändert.';
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER kontoaenderung_pruefen BEFORE UPDATE OR DELETE ON kontoaenderung
                       FOR EACH ROW EXECUTE FUNCTION kontoaenderung_pruefen()');

        // Bewusst keine weiteren Indizes: Ein Verein bekommt einige Anträge im Jahr (datenmodell.md › Indizes).
        Protokoll::fuehren('kontoaenderung', 'id', ['angaben']);
        Rechte::schreiben('kontoaenderung');
    }
};
