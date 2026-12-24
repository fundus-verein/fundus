<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Rechte;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eine Vorlage für E-Mail und Brief (Fachkonzept 11.3, 5.4.8; 25.11.2026). Neben „email“ und „brief“ gibt es den Kanal
 * „beide“. Zusammengelegt oder getrennt wird, indem neue Vorlagen mit allen Fassungen der bisherigen entstehen und die
 * bisherigen einmal als abgelöst gekennzeichnet werden (E-37): Fassungen ändern sich nie, versandte Nachrichten verweisen weiter
 * auf ihre. Die Sicht vorlage_je_kanal nennt die Vorlagen, die heute für einen Kanal wählbar sind.
 *
 * Bestehende Paare mit gleichem Betreff, Text und gleichen Anhängen werden hier zusammengelegt.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE vorlage DROP CONSTRAINT vorlage_kanal_check;
            ALTER TABLE vorlage ADD CONSTRAINT vorlage_kanal_check CHECK (kanal IN ('email', 'brief', 'beide')),
                ADD COLUMN abgeloest_am timestamptz;

            CREATE VIEW vorlage_je_kanal AS
                SELECT v.id, v.zweck, k.kanal, v.kanal = 'beide' AS fuer_beide
                  FROM vorlage v CROSS JOIN (VALUES ('email'), ('brief')) AS k (kanal)
                 WHERE v.abgeloest_am IS NULL AND v.kanal IN (k.kanal, 'beide');
            COMMENT ON VIEW vorlage_je_kanal IS 'Kommunikation: Vorlagen, die heute für einen Kanal wählbar sind';

            CREATE OR REPLACE FUNCTION pruefe_vorlage_kanal() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                -- „alle“ ist nur die allgemeine Kommunikationsvorgabe, kein Zweck einer Nachricht
                IF NEW.zweck = 'alle' OR NOT EXISTS (
                    SELECT 1 FROM kommunikationszweck WHERE schluessel = NEW.zweck
                       AND CASE WHEN NEW.kanal = 'beide' THEN kanaele @> ARRAY['email', 'brief'] ELSE NEW.kanal = ANY (kanaele) END) THEN
                    RAISE EXCEPTION 'Für diesen Zweck ist der Kanal „%“ nicht vorgesehen.', NEW.kanal USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE OR REPLACE FUNCTION pruefe_vorlage_fassung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                letzte integer;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('vorlage_fassung'), NEW.vorlage_id::int);
                IF EXISTS (SELECT 1 FROM vorlage WHERE id = NEW.vorlage_id AND abgeloest_am IS NOT NULL) THEN
                    RAISE EXCEPTION 'Diese Vorlage ist abgelöst und bekommt keine neue Fassung.' USING ERRCODE = 'check_violation';
                END IF;
                SELECT coalesce(max(version), 0) INTO letzte FROM vorlage_fassung WHERE vorlage_id = NEW.vorlage_id;
                IF NEW.version <> letzte + 1 THEN
                    RAISE EXCEPTION 'Die nächste Fassung hat die Nummer %.', letzte + 1 USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE OR REPLACE FUNCTION pruefe_aussendung_vorlage() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.fassung_email_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM vorlage_fassung f JOIN vorlage v ON v.id = f.vorlage_id
                     WHERE f.id = NEW.fassung_email_id AND v.zweck = NEW.zweck AND v.kanal IN ('email', 'beide')) THEN
                    RAISE EXCEPTION 'Die E-Mail-Vorlage passt nicht zu Zweck und Kanal der Aussendung.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.fassung_brief_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM vorlage_fassung f JOIN vorlage v ON v.id = f.vorlage_id
                     WHERE f.id = NEW.fassung_brief_id AND v.zweck = NEW.zweck AND v.kanal IN ('brief', 'beide')) THEN
                    RAISE EXCEPTION 'Die Briefvorlage passt nicht zu Zweck und Kanal der Aussendung.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
        Abschluss::spalten('vorlage', ['abgeloest_am']);
        Rechte::lesen('vorlage_je_kanal');

        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Gleiche Vorlagen für E-Mail und Brief zusammengelegt');
            foreach ($this->paare() as $p) {
                $this->zusammenlegen((int) $p->email, (int) $p->brief, (string) $p->zweck);
            }
        });
    }

    /** @return list<stdClass> E-Mail- und Briefvorlage eines Zwecks mit gleicher neuester Fassung; jede Vorlage höchstens einmal */
    private function paare(): array
    {
        return array_values(DB::select(<<<'SQL'
            WITH neu AS (
                SELECT v.id, v.zweck, v.kanal, f.betreff, f.text, regexp_replace(f.bezeichnung, ' \(Brief\)$', '') AS name,
                       coalesce((SELECT array_agg(a.dokument_id ORDER BY a.reihenfolge) FROM vorlage_fassung_anlage a WHERE a.vorlage_fassung_id = f.id), '{}') AS anlagen
                  FROM vorlage v JOIN LATERAL (SELECT * FROM vorlage_fassung x WHERE x.vorlage_id = v.id ORDER BY x.version DESC LIMIT 1) f ON true
            ), nr AS (
                SELECT *, row_number() OVER (PARTITION BY zweck, kanal, name, betreff, text, anlagen ORDER BY id) AS platz FROM neu
            )
            SELECT e.id AS email, b.id AS brief, e.zweck FROM nr e
              JOIN nr b ON b.zweck = e.zweck AND b.name = e.name AND b.betreff = e.betreff AND b.text = e.text AND b.anlagen = e.anlagen AND b.platz = e.platz
             WHERE e.kanal = 'email' AND b.kanal = 'brief' ORDER BY e.id
            SQL));
    }

    private function zusammenlegen(int $email, int $brief, string $zweck): void
    {
        $neu = (int) DB::table('vorlage')->insertGetId(['zweck' => $zweck, 'kanal' => 'beide']);
        foreach (DB::table('vorlage_fassung')->where('vorlage_id', $email)->orderBy('version')->get() as $f) {
            $fassung = (int) DB::table('vorlage_fassung')->insertGetId(['vorlage_id' => $neu] + array_diff_key((array) $f, ['id' => 1, 'vorlage_id' => 1]));
            foreach (DB::table('vorlage_fassung_anlage')->where('vorlage_fassung_id', $f->id)->get() as $a) {
                DB::table('vorlage_fassung_anlage')->insert(['vorlage_fassung_id' => $fassung, 'dokument_id' => $a->dokument_id, 'reihenfolge' => $a->reihenfolge]);
            }
        }
        DB::table('vorlage')->whereIn('id', [$email, $brief])->update(['abgeloest_am' => DB::raw('now()')]);
    }
};
