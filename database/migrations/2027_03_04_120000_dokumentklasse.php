<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * „Dokumentart“ heißt „Dokumentklasse“ (Fachkonzept 11.7; 23.11.2026, Entscheidung „alles, auch die Datenbank“:
 * passt besser zu „klassifizieren“). Dazu: Die Klasse eines Dokuments steht fest, sobald Fachdaten daraus entstanden sind
 * (23.11.2026).
 *
 * Umbenennen: Tabelle dokumentart → dokumentklasse; Spalten dokument, belegart, dokument_loeschung, stapelseite,
 * erkennungsregel: dokumentart → dokumentklasse, stapelseite.ki_dokumentart → ki_dokumentklasse; Constraints, Indizes,
 * Trigger und Funktionen mit „dokumentart“ im Namen ebenso. Rechte, Protokoll-Trigger und Fremdschlüssel wandern mit der
 * Tabelle mit. PL/pgSQL-Funktionen speichern ihren Text und nennen die alten Namen weiter; die Migration schreibt jede
 * Funktion, deren Text „dokumentart“ enthält, mit den neuen Namen neu (gleicher Inhalt, nur die Namen getauscht).
 *
 * Nicht umbenannt: Einträge im Änderungsprotokoll (unveränderlich, G12; ältere Einträge nennen Tabelle und Spalte
 * „dokumentart“) und der Platzhalter {dokumentart} im Ablageplan (Vereinsparameter, eingetragene Werte gelten weiter).
 *
 * Sperre (Trigger dokument_klasse_schuetzen, Funktion dokument_klasse_fest): Die Klasse ändert sich nicht mehr, wenn
 *   - es zum Dokument einen nicht stornierten Beleg gibt (Aufbewahrung als Buchungsbeleg, § 147 AO),
 *   - eine Beitrittserklärung einem Partner zugeordnet ist (Aufnahme erledigt),
 *   - Fachdaten darauf verweisen: Kontoauszug, SEPA-Mandat, Kontoänderung, Bestandsbestätigung, abgelegter Bericht,
 *     Vollmacht, Leihvertrag.
 * Wer sie dennoch ändern muss, storniert erst den Beleg bzw. löst den Bezug.
 */
return new class extends Migration
{
    /** Tabelle => Spalten, die umbenannt werden */
    private const SPALTEN = [
        'dokument' => ['dokumentart' => 'dokumentklasse'],
        'belegart' => ['dokumentart' => 'dokumentklasse'],
        'dokument_loeschung' => ['dokumentart' => 'dokumentklasse'],
        'stapelseite' => ['dokumentart' => 'dokumentklasse', 'ki_dokumentart' => 'ki_dokumentklasse'],
        'erkennungsregel' => ['dokumentart' => 'dokumentklasse'],
    ];

    public function up(): void
    {
        $this->umbenennen('dokumentart', 'dokumentklasse', 'Dokumentart', 'Dokumentklasse', 'Dokumentarten', 'Dokumentklassen');
        $this->sperre();
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER dokument_klasse_schuetzen ON dokument; DROP FUNCTION dokument_klasse_schuetzen(); DROP FUNCTION dokument_klasse_fest(bigint);');
        $this->umbenennen('dokumentklasse', 'dokumentart', 'Dokumentklasse', 'Dokumentart', 'Dokumentklassen', 'Dokumentarten');
    }

    private function umbenennen(string $alt, string $neu, string $altGross, string $neuGross, string $altPlural, string $neuPlural): void
    {
        DB::statement("ALTER TABLE {$alt} RENAME TO {$neu}");
        foreach (self::SPALTEN as $tabelle => $spalten) {
            foreach ($spalten as $a => $n) {
                [$von, $zu] = $alt === 'dokumentart' ? [$a, $n] : [$n, $a];
                DB::statement("ALTER TABLE {$tabelle} RENAME COLUMN {$von} TO {$zu}");
            }
        }

        // Constraints (mit ihnen die zugehörigen Indizes), übrige Indizes, Trigger und Funktionen mit dem alten Namen
        foreach (DB::select("SELECT c.conname, c.conrelid::regclass::text AS tabelle FROM pg_constraint c
                              JOIN pg_namespace n ON n.oid = c.connamespace
                             WHERE n.nspname = 'fundus' AND c.conname LIKE ?", ["%{$alt}%"]) as $c) {
            DB::statement(sprintf('ALTER TABLE %s RENAME CONSTRAINT %s TO %s', $c->tabelle, $c->conname, str_replace($alt, $neu, $c->conname)));
        }
        foreach (DB::select("SELECT indexname FROM pg_indexes WHERE schemaname = 'fundus' AND indexname LIKE ?", ["%{$alt}%"]) as $i) {
            DB::statement(sprintf('ALTER INDEX %s RENAME TO %s', $i->indexname, str_replace($alt, $neu, $i->indexname)));
        }
        foreach (DB::select('SELECT t.tgname, t.tgrelid::regclass::text AS tabelle FROM pg_trigger t
                              WHERE NOT t.tgisinternal AND t.tgname LIKE ?', ["%{$alt}%"]) as $t) {
            DB::statement(sprintf('ALTER TRIGGER %s ON %s RENAME TO %s', $t->tgname, $t->tabelle, str_replace($alt, $neu, $t->tgname)));
        }
        foreach (DB::select("SELECT p.oid::regprocedure::text AS signatur, p.proname FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
                              WHERE n.nspname = 'fundus' AND p.proname LIKE ?", ["%{$alt}%"]) as $f) {
            DB::statement(sprintf('ALTER FUNCTION %s RENAME TO %s', $f->signatur, str_replace($alt, $neu, $f->proname)));
        }

        // Funktionstexte mit den neuen Namen neu schreiben (Rechte und Trigger bleiben, CREATE OR REPLACE behält sie)
        foreach (DB::select("SELECT p.oid FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
                              WHERE n.nspname = 'fundus' AND p.prokind = 'f' AND p.prosrc ILIKE ?", ["%{$alt}%"]) as $f) {
            $text = (string) DB::selectOne('SELECT pg_get_functiondef(?) AS text', [$f->oid])->text;
            // Text aus dem Katalog statt Literal: wie in 2026_12_31_110000_partnerart_familie über PDO
            DB::connection()->getPdo()->exec(str_replace([$altPlural, $altGross, $alt], [$neuPlural, $neuGross, $neu], $text));
        }
    }

    private function sperre(): void
    {
        DB::unprepared(<<<'SQL'
            -- Warum die Klasse eines Dokuments feststeht, oder NULL. Auch für die Oberfläche (ausgegrauter Knopf mit Grund).
            CREATE FUNCTION dokument_klasse_fest(p_dokument bigint) RETURNS text
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT CASE
                    WHEN EXISTS (SELECT 1 FROM beleg WHERE dokument_id = p_dokument AND storniert_am IS NULL)
                        THEN 'Zum Dokument gibt es einen Beleg im Kassenbuch.'
                    WHEN EXISTS (SELECT 1 FROM dokument d JOIN dokumentbezug b ON b.dokument_id = d.id
                                  WHERE d.id = p_dokument AND d.dokumentklasse = 'beitrittserklaerung')
                        THEN 'Die Beitrittserklärung ist schon einem Partner zugeordnet.'
                    WHEN EXISTS (SELECT 1 FROM kontoauszug WHERE dokument_id = p_dokument)
                        THEN 'Der Kontoauszug ist eingelesen.'
                    WHEN EXISTS (SELECT 1 FROM sepa_mandat WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM formulareingang WHERE mandat_dokument_id = p_dokument)
                        THEN 'Das Dokument ist ein erfasstes SEPA-Mandat.'
                    WHEN EXISTS (SELECT 1 FROM kontoaenderung WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM bestandsbestaetigung WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM bericht_export WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM versammlung_vollmacht WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM inventargegenstand_zustand WHERE leihvertrag_id = p_dokument)
                        THEN 'Fachdaten in Fundus verweisen auf das Dokument.'
                END
            $$;

            CREATE FUNCTION dokument_klasse_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                grund text;
            BEGIN
                IF OLD.dokumentklasse IS NOT NULL AND NEW.dokumentklasse IS DISTINCT FROM OLD.dokumentklasse THEN
                    grund := dokument_klasse_fest(OLD.id);
                    IF grund IS NOT NULL THEN
                        RAISE EXCEPTION 'Die Klasse dieses Dokuments steht fest: %', grund
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER dokument_klasse_schuetzen
                BEFORE UPDATE OF dokumentklasse ON dokument
                FOR EACH ROW EXECUTE FUNCTION dokument_klasse_schuetzen();
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION dokument_klasse_fest(bigint) TO '.Rechte::ANWENDUNG);
    }
};
