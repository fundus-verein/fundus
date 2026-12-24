<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Drei Aufräumarbeiten am Datenmodell (Durchsicht der Tabellenstruktur, 24.11.2026):
 *
 * 1. Domäne „betrag“: Geldbeträge standen als numeric(10,2), numeric(12,2) und numeric(14,2) in 40
 *    Spalten, je nachdem, wer die Migration schrieb. Jetzt haben alle den einen Typ betrag
 *    (numeric(14,2)). Die Breite ändert an gespeicherten Werten nichts; Regeln wie „größer null“
 *    bleiben CHECKs der jeweiligen Tabelle, weil sie je Spalte verschieden sind (ein Saldo darf
 *    negativ sein, eine Forderung nicht).
 *
 * 2. Der Auftragsstand des KI-Entwurfs zum Jahresbericht (fünf ki_*-Spalten am Jahresbericht) zieht
 *    nach ki_auftrag um, wo der Stand der KI-Aufträge zu Dokumenten schon steht: ein Muster statt
 *    zwei (wartet → läuft → fertig | fehler). Am Jahresbericht bleibt das Ergebnis: ki_entwurf und
 *    ki_verfahren. Ein Auftrag gehört damit entweder zu einem Dokument oder zu einem Jahresbericht.
 *
 * 3. Zwei Spalten, die seit dem Wegfall der QR-Deckblätter nie mehr gefüllt oder gelesen werden,
 *    entfallen: dokumentklasse.qr_kennung und stapelseite.kennung.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->betrag();
        $this->kiAuftrag();
        $this->toteSpalten();
    }

    private function betrag(): void
    {
        DB::statement('CREATE DOMAIN betrag AS numeric(14,2)');
        DB::statement("COMMENT ON DOMAIN betrag IS 'Geldbetrag in Euro mit zwei Nachkommastellen; Vorzeichen und Grenzen regelt die Tabelle'");

        // Die Sicht nachkontrolle liest Beträge; PostgreSQL ändert keinen Spaltentyp unter einer Sicht.
        // Darum: Definition und Leserechte merken, Sicht lösen, nach dem Umstellen unverändert neu anlegen.
        $sicht = (string) DB::scalar("select pg_get_viewdef('nachkontrolle'::regclass)");
        $leser = array_column(DB::select(
            "select grantee from information_schema.role_table_grants
              where table_schema = 'fundus' and table_name = 'nachkontrolle' and privilege_type = 'SELECT' and grantee <> current_user",
        ), 'grantee');
        DB::statement('DROP VIEW nachkontrolle');

        // Die berechnete Spalte hängt an den beiden Salden und wird danach gleich wieder angelegt
        DB::statement('ALTER TABLE kontoabgleich DROP COLUMN differenz');

        $spalten = DB::select(
            "select c.relname as tabelle, a.attname as spalte
               from pg_attribute a join pg_class c on c.oid = a.attrelid join pg_namespace n on n.oid = c.relnamespace
              where n.nspname = 'fundus' and c.relkind = 'r' and a.attnum > 0 and not a.attisdropped
                and a.atttypid = 'numeric'::regtype
              order by 1, a.attnum",
        );
        foreach ($spalten as $s) {
            DB::statement(sprintf('ALTER TABLE %s ALTER COLUMN %s TYPE betrag', $s->tabelle, $s->spalte));
        }

        DB::statement('ALTER TABLE kontoabgleich ADD COLUMN differenz betrag GENERATED ALWAYS AS (saldo_ist - saldo_system) STORED');
        DB::statement("CREATE VIEW nachkontrolle AS {$sicht}");
        foreach ($leser as $rolle) {
            DB::statement("GRANT SELECT ON nachkontrolle TO {$rolle}");
        }
    }

    private function kiAuftrag(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE ki_auftrag
                ALTER COLUMN dokument_id DROP NOT NULL,
                ADD COLUMN jahresbericht_id bigint REFERENCES jahresbericht (id) ON DELETE CASCADE,
                -- wer den Knopf gedrückt hat; leer beim Zeitplan
                ADD COLUMN angefordert_von  bigint REFERENCES users (id),
                ADD CONSTRAINT ki_auftrag_gegenstand CHECK (num_nonnulls(dokument_id, jahresbericht_id) = 1)
        SQL);

        // Den letzten Stand je Jahresbericht als Auftrag übernehmen („angefordert“ heißt dort „wartet“)
        DB::statement(<<<'SQL'
            INSERT INTO ki_auftrag (jahresbericht_id, anlass, status, angefordert_am, angefordert_von, begonnen_am, beendet_am, fehler)
            SELECT id, 'knopf', CASE ki_status WHEN 'angefordert' THEN 'wartet' ELSE ki_status END, ki_angefordert_am, ki_angefordert_von,
                   CASE WHEN ki_status <> 'angefordert' THEN ki_angefordert_am END,
                   CASE WHEN ki_status <> 'angefordert' THEN coalesce(ki_fertig_am, ki_angefordert_am) END,
                   CASE WHEN ki_status = 'fehler' THEN ki_meldung END
              FROM jahresbericht WHERE ki_status IS NOT NULL ORDER BY id
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE jahresbericht
                DROP CONSTRAINT jahresbericht_ki_vollstaendig,
                DROP COLUMN ki_status,
                DROP COLUMN ki_meldung,
                DROP COLUMN ki_angefordert_am,
                DROP COLUMN ki_angefordert_von,
                DROP COLUMN ki_fertig_am
        SQL);
        // Rechte::anfuegen von ki_auftrag deckt die neuen Spalten beim Anfügen; geändert wird weiter nur der Stand
        DB::statement('GRANT SELECT, INSERT ON ki_auftrag TO '.Rechte::ANWENDUNG);
    }

    private function toteSpalten(): void
    {
        DB::statement('ALTER TABLE dokumentklasse DROP COLUMN qr_kennung');
        DB::statement('ALTER TABLE stapelseite DROP COLUMN kennung');
    }
};
