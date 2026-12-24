<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Einzelne Empfänger aus einer vorbereiteten Aussendung herausnehmen (Fachkonzept 11.3; 27.11.2026). Etwa wer schon bar bezahlt hat, bekommt die Beitragsinformation nicht.
 *
 *   aussendung_empfaenger.herausgenommen_grund  Begründung; gesetzt = bekommt bei der Freigabe keine Nachricht. Die
 *                                               Zeile bleibt mit Kanal und Ziel stehen, damit „wieder aufnehmen“ den
 *                                               festgehaltenen Weg zurückgibt. Wer und wann steht im Änderungsprotokoll.
 *                                               Ändern nur, solange die Aussendung nicht entschieden ist (Trigger
 *                                               pruefe_aussendung_empfaenger_text, wie beim eigenen Text).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE aussendung_empfaenger
                ADD COLUMN herausgenommen_grund text CHECK (btrim(herausgenommen_grund) <> '')
        SQL);
        $this->trigger(['eigener_betreff', 'eigener_text', 'herausgenommen_grund'], 'An einem Empfänger ändern sich nur der eigene Text und ob er herausgenommen ist.');
        DB::statement('GRANT UPDATE (herausgenommen_grund) ON TABLE fundus.aussendung_empfaenger TO '.Rechte::ANWENDUNG);
    }

    public function down(): void
    {
        DB::statement('REVOKE UPDATE (herausgenommen_grund) ON TABLE fundus.aussendung_empfaenger FROM '.Rechte::ANWENDUNG);
        $this->trigger(['eigener_betreff', 'eigener_text'], 'An einem Empfänger ändert sich nur der eigene Text.');
        DB::statement('ALTER TABLE aussendung_empfaenger DROP COLUMN herausgenommen_grund');
    }

    /** @param  list<string>  $erlaubt */
    private function trigger(array $erlaubt, string $meldung): void
    {
        $spalten = "ARRAY['".implode("', '", $erlaubt)."']";
        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION pruefe_aussendung_empfaenger_text() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS \$\$
            DECLARE
                v_erlaubt text[] := {$spalten};
            BEGIN
                IF to_jsonb(NEW) - v_erlaubt IS DISTINCT FROM to_jsonb(OLD) - v_erlaubt THEN
                    RAISE EXCEPTION '{$meldung}' USING ERRCODE = 'check_violation';
                END IF;
                PERFORM 1 FROM aussendung WHERE id = OLD.aussendung_id AND entschieden_am IS NULL FOR SHARE;
                IF NOT FOUND THEN
                    RAISE EXCEPTION 'Die Aussendung ist schon entschieden, die Empfänger bleiben unverändert.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            \$\$
        SQL);
    }
};
