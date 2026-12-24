<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * partner_namensantrag heißt partner_name_aenderung (Namensschema E-46; Durchsicht Datenmodell 1.12.2026, 2.12.2026). Eine beantragte Änderung aus dem Portal endet auf `_aenderung` wie bankverbindung_aenderung;
 * „Antrag“ ist in Fundus der Förderantrag. Die Tabelle kam nach der großen Umbenennung (#301) dazu.
 *
 * Vorgehen wie 2027_03_19_100000_tabellen_einheitlich_benennen:
 *   1. Tabelle umbenennen (Fremdschlüssel, Rechte, Trigger gehen mit; keine Zeile ändert sich, kein Protokolleintrag).
 *   2. Constraints, Indizes und Sequenz auf den neuen Präfix.
 *   3. Die beiden Funktionen, die die Tabelle im Quelltext nennen, neu anlegen: Wo sie Protokolleinträge nach
 *      Tabellennamen auswählen (Anonymisieren, Schwärzen), nennen sie alten und neuen Namen, denn ältere Einträge
 *      tragen weiter den alten (E-05); wo sie die Tabelle selbst lesen, den neuen.
 *   4. protokoll_tabellenname: alt → neu, damit App\Protokoll\FruehereTabellennamen beide findet.
 */
return new class extends Migration
{
    private const string ALT = 'partner_namensantrag';

    private const string NEU = 'partner_name_aenderung';

    public function up(): void
    {
        DB::statement('ALTER TABLE '.self::ALT.' RENAME TO '.self::NEU);

        foreach (DB::select('select conname from pg_constraint where conrelid = ?::regclass and conname like ?', [self::NEU, self::ALT.'\_%']) as $c) {
            DB::statement(sprintf('ALTER TABLE %s RENAME CONSTRAINT %s TO %s', self::NEU, $c->conname, self::NEU.substr($c->conname, strlen(self::ALT))));
        }
        foreach (DB::select("select indexname from pg_indexes where schemaname = 'fundus' and tablename = ? and indexname like ?", [self::NEU, self::ALT.'\_%']) as $i) {
            DB::statement(sprintf('ALTER INDEX %s RENAME TO %s', $i->indexname, self::NEU.substr($i->indexname, strlen(self::ALT))));
        }
        DB::statement('ALTER SEQUENCE '.self::ALT.'_id_seq RENAME TO '.self::NEU.'_id_seq');

        $this->funktion('protokoll_inhalt_partner', [
            "'betroffenenanfrage', 'partner_namensantrag', 'wiedervorlage')" => "'betroffenenanfrage', 'partner_name_aenderung', 'partner_namensantrag', 'wiedervorlage')",
        ]);
        $this->funktion('protokoll_schwaerzen_kern', [
            "'betroffenenanfrage', 'partner_namensantrag', 'wiedervorlage'," => "'betroffenenanfrage', 'partner_name_aenderung', 'partner_namensantrag', 'wiedervorlage',",
            'SELECT 1 FROM partner_namensantrag WHERE' => 'SELECT 1 FROM partner_name_aenderung WHERE',
        ]);

        DB::table('protokoll_tabellenname')->insert(['alt' => self::ALT, 'neu' => self::NEU, 'umbenannt_am' => DB::raw('current_date')]);
    }

    /** @param  array<string, string>  $ersetzungen  jede Stelle genau einmal */
    private function funktion(string $name, array $ersetzungen): void
    {
        $def = (string) DB::scalar("select pg_get_functiondef(p.oid) from pg_proc p where p.proname = ? and p.pronamespace = 'fundus'::regnamespace", [$name]);
        foreach ($ersetzungen as $vorher => $nachher) {
            if (substr_count($def, $vorher) !== 1) {
                throw new RuntimeException("{$name}: erwartete Stelle „{$vorher}“ nicht genau einmal gefunden.");
            }
            $def = str_replace($vorher, $nachher, $def);
        }
        if (substr_count($def, self::ALT) !== 1) {
            throw new RuntimeException("{$name}: der alte Name steht noch an unerwarteter Stelle.");
        }
        // Quelltext aus pg_get_functiondef, darum ohne Vorbereitung (ein Fragezeichen im Rumpf wäre sonst ein Platzhalter)
        DB::getPdo()->exec($def);
    }
};
