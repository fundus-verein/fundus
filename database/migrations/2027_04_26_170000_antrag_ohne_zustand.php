<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Antrag ohne Zustandstabelle (E-37, E-01; Datenmodell-Durchsicht 1.12.2026, Befund 6).
 *
 * Antragsbetreuer (Fachkonzept 13.6) und Empfängerart (13.9) standen als Zeitreihe in `antrag_zustand`.
 * Bei beiden zählt nur der heutige Stand, ein Wechsel gilt nie rückwirkend (2.12.2026). „Gilt ab“
 * war damit Erfassungszeit, und die steht nach E-01 im Änderungsprotokoll. Die beiden Angaben stehen
 * jetzt direkt in `antrag`; jede Änderung protokolliert die Datenbank wie bisher. Vorbild:
 * veranstaltung_ohne_zustand.
 *
 * Übernommen wird je Antrag der zuletzt begonnene Zustand. Recht der Anwendung: `antrag` bleibt
 * „anfügen“ (Nummer, Antragsteller, Eingang ändern sich nie), dazu UPDATE nur auf die zwei Spalten
 * und wie bisher auf die Nachweis-Spalten.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE antrag
                ADD COLUMN betreuer_id   bigint REFERENCES partner (id),
                ADD COLUMN empfaengerart text
        SQL);

        // `antrag` trägt den Abschluss „Verwendungsnachweis geprüft“ (E-37, Abschluss::spalten): Dessen Trigger
        // lässt sonst nur die Nachweis-Spalten ändern. Betreuer und Empfängerart bleiben auch danach änderbar;
        // der Trigger prüft deshalb nur Updates, die noch etwas anderes ändern (dann wie bisher: jede andere
        // Spalte, auch diese beiden, ist dort ein Fehler, also kein Umweg über ein gemischtes Update).
        DB::statement('DROP TRIGGER einmal_setzen ON antrag');
        DB::statement(<<<'SQL'
            CREATE TRIGGER einmal_setzen BEFORE UPDATE ON antrag FOR EACH ROW
                WHEN (to_jsonb(OLD) - 'betreuer_id' - 'empfaengerart' IS DISTINCT FROM to_jsonb(NEW) - 'betreuer_id' - 'empfaengerart')
                EXECUTE FUNCTION einmal_setzen('nachweis_geprueft_von', 'nachweis_geprueft_am', 'nachweis_ergebnis', 'rueckforderung', 'nachweis_bemerkung')
        SQL);
        // Muss vor dem Übernehmen stehen: Der bisherige Trigger lehnt es ab, sobald es Anträge gibt.

        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Betreuer und Empfängerart direkt am Antrag');
            DB::update(<<<'SQL'
                UPDATE antrag a
                   SET betreuer_id = z.betreuer_id, empfaengerart = z.empfaengerart
                  FROM (SELECT DISTINCT ON (antrag_id) * FROM antrag_zustand ORDER BY antrag_id, lower(gueltig) DESC) z
                 WHERE z.antrag_id = a.id
            SQL);
        });

        // Ein Antrag ohne Zustand entstand nie: erfassen() legt beides in einer Transaktion an
        DB::statement('DROP TABLE antrag_zustand');

        DB::statement(<<<'SQL'
            ALTER TABLE antrag
                ALTER COLUMN empfaengerart SET NOT NULL,
                ADD CONSTRAINT antrag_empfaengerart_check CHECK (empfaengerart IN ('koerperschaft', 'einzelperson_gruppe'))
        SQL);
        DB::statement('CREATE INDEX antrag_betreuer_index ON antrag (betreuer_id)');
        DB::statement("COMMENT ON COLUMN antrag.betreuer_id IS 'Antragsbetreuer (13.6), in der Regel ein Vorstandsmitglied; Verlauf im Änderungsprotokoll'");
        DB::statement("COMMENT ON COLUMN antrag.empfaengerart IS 'Pflichtangabe (13.9): koerperschaft oder einzelperson_gruppe; Verlauf im Änderungsprotokoll'");
        DB::statement('GRANT UPDATE (betreuer_id, empfaengerart) ON antrag TO '.Rechte::ANWENDUNG);
    }

    public function down(): void
    {
        throw new RuntimeException('Nicht umkehrbar: antrag_zustand ist aufgelöst.');
    }
};
