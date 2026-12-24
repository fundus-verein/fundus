<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bereich „Berichte“ (Fachkonzept 16, 10.10, 10.14; Backlog 15, 23.11.2026).
 *
 *   bericht_export  Exportprotokoll: jede erzeugte Datei eines Berichts (PDF, XLSX, ODS, ZIP) mit Art, Zeitraum,
 *                   Größe und SHA-256. Nur angefügt, nie geändert: So lässt sich später belegen, welcher Stand an
 *                   Finanzamt, Kassenprüfung oder Mitgliederversammlung ging (10.14: „Jeder Bericht ist ein
 *                   protokollierter Exportvorgang“), auch wenn der Bericht nicht als Dokument abgelegt wurde.
 *   jahresbericht   Arbeitsstand des Jahresberichts (Tätigkeitsbericht, 10.14) je Jahr: der bearbeitbare Text und daneben
 *                   der zuletzt angeforderte KI-Entwurf. Der Entwurf überschreibt den Text nie; die Person übernimmt ihn
 *                   bewusst (Fachkonzept 11.9: KI nur als Vorschlag). Die fertige Fassung wird als Dokument abgelegt
 *                   und ist dort unveränderlich; der Arbeitsstand bleibt bearbeitbar.
 *
 * Dazu zwei Dokumentarten für abgelegte Berichte (Aufbewahrung wie Bücher, § 147 AO: Grundlage der Steuererklärung)
 * und das Recht „Jahresberichte erstellen und ablegen“.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE bericht_export (
                id           bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art          text        NOT NULL CHECK (art IN ('statistik', 'steuer', 'kassenpruefung', 'jahresbericht')),
                zeitraum     text        NOT NULL CHECK (btrim(zeitraum) <> ''),     -- Jahr oder Geschäftsjahr, z. B. „2027“ oder „2027/28“
                format       text        NOT NULL CHECK (format IN ('pdf', 'xlsx', 'ods', 'zip')),
                dateiname    text        NOT NULL CHECK (btrim(dateiname) <> ''),
                groesse      bigint      NOT NULL CHECK (groesse > 0),
                sha256       text        NOT NULL CHECK (sha256 ~ '^[0-9a-f]{64}$'),
                dokument_id  bigint      REFERENCES dokument (id),                  -- falls als Dokument abgelegt
                erstellt_von bigint      NOT NULL REFERENCES users (id),
                erstellt_am  timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE TRIGGER bericht_export_unveraenderlich BEFORE UPDATE OR DELETE ON bericht_export FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        Protokoll::fuehren('bericht_export');
        Rechte::anfuegen('bericht_export');

        DB::statement(<<<'SQL'
            CREATE TABLE jahresbericht (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                jahr               integer     NOT NULL UNIQUE CHECK (jahr BETWEEN 2000 AND 2200),
                text               text        NOT NULL DEFAULT '',
                -- KI-Entwurf (11.9): angefordert → fertig oder fehler; der Hintergrund schreibt ihn
                ki_status          text        CHECK (ki_status IN ('angefordert', 'fertig', 'fehler')),
                ki_entwurf         text,
                ki_verfahren       text,                    -- z. B. „mistral:mistral-small-latest“ oder „ollama:qwen3:4b“
                ki_meldung         text,                    -- Fehlermeldung bei „fehler“
                ki_angefordert_am  timestamptz,
                ki_angefordert_von bigint      REFERENCES users (id),
                ki_fertig_am       timestamptz,
                CONSTRAINT jahresbericht_ki_vollstaendig CHECK (
                    (ki_status IS NULL) = (ki_angefordert_am IS NULL)
                    AND (ki_status <> 'fertig' OR ki_entwurf IS NOT NULL)
                    AND (ki_status <> 'fehler' OR btrim(coalesce(ki_meldung, '')) <> ''))
            )
        SQL);
        Protokoll::fuehren('jahresbericht');
        Rechte::schreiben('jahresbericht');

        foreach ([
            ['finanzbericht', 'Finanzbericht (Steuer, Kassenprüfung)', 'Finanzen', 'finanzen_summen_sehen'],
            ['jahresbericht', 'Jahresbericht', 'Vorstand', 'finanzen_summen_sehen'],
        ] as [$schluessel, $bezeichnung, $bereich, $sehen]) {
            DB::insert(
                'insert into dokumentart (schluessel, bezeichnung, bereich, recht_sehen, aufbewahrungsklasse, extern_ausgeschlossen, reihenfolge)
                 values (?, ?, ?, ?, ?, ?, (select max(reihenfolge) + 1 from dokumentart))',
                [$schluessel, $bezeichnung, $bereich, $sehen, 'buecher', false],
            );
        }

        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'jahresbericht_erstellen', 'Jahresberichte erstellen und ablegen', 'schreiben', true,
                   'Berichte', '10.14, 16', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'stellv_vorsitz', 'kasse', 'schriftfuehrung'] as $rolle) {
            DB::insert("insert into rollenrecht (rolle, recht, gueltig) values (?, 'jahresbericht_erstellen', daterange(null, null))", [$rolle]);
        }
    }
};
