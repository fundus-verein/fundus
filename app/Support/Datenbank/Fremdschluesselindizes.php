<?php

declare(strict_types=1);

namespace App\Support\Datenbank;

use Illuminate\Support\Facades\DB;

/**
 * Indizes für Fremdschlüssel (Audit 20.11.2026, B-11; E-47).
 *
 * PostgreSQL legt für einen Fremdschlüssel keinen Index an. Ohne ihn liest jede Abfrage „alle Zeilen zu diesem
 * Partner/Dokument/Antrag“ die ganze Kindtabelle, und jedes Löschen oder Ändern einer Elternzeile prüft die Kinder per
 * Seq Scan. Darum hat jeder Fremdschlüssel einen Index, dessen erste Spalten die Spalten des Fremdschlüssels sind.
 *
 * Ausgenommen sind Verweise auf die Ziele in OHNE_INDEX: Benutzerkonten (reine Herkunftsangaben wie `erstellt_von`;
 * Konten werden nie gelöscht und nie „alle Zeilen dieser Person“ gesucht) und Kataloge, die der Verein einmal pflegt
 * (Arten, Klassen, Zwecke, Stufen, Rechte, Geldkonten …). Dort hilft ein Index nur beim Löschen eines Katalogeintrags,
 * und das kommt praktisch nicht vor; jeder Index kostet dagegen bei jedem Schreiben.
 *
 * Eine neue Migration mit Fremdschlüssel legt den Index selbst an (oder ruft anlegen() auf). Der Test
 * SchemaInvariantenTest::jeder_fremdschluessel_hat_einen_index meldet jeden, der fehlt.
 */
final class Fremdschluesselindizes
{
    /** Zieltabellen, auf die ein Fremdschlüssel ohne Index zeigen darf */
    public const array OHNE_INDEX = [
        'users',
        // Kataloge
        'antragsart', 'aufbewahrungsklasse', 'aufteilungsschluessel', 'beitragsart', 'belegart', 'betriebsphase',
        'buchungskategorie', 'dokumentklasse', 'einwilligungszweck', 'foerderstufe', 'geldkonto', 'kommunikationszweck',
        'leistungsart', 'mahnstufe', 'merkmalsdefinition', 'mitgliedsart', 'parameter_definition', 'recht', 'rolle',
        'sphaere', 'gremium', 'amt', 'partnerrolle',
    ];

    /**
     * Fremdschlüssel im Schema fundus ohne passenden Index, außer auf die Ziele in OHNE_INDEX.
     *
     * @return list<array{tabelle: string, spalten: list<string>, ziel: string}>
     */
    public static function fehlende(): array
    {
        $zeilen = DB::select(<<<'SQL'
            SELECT c.conrelid::regclass::text AS tabelle, c.confrelid::regclass::text AS ziel,
                   (SELECT string_agg(a.attname, ',' ORDER BY k.n)
                      FROM unnest(c.conkey) WITH ORDINALITY k(attnum, n)
                      JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum) AS spalten
              FROM pg_constraint c
              JOIN pg_namespace ns ON ns.oid = c.connamespace
             WHERE c.contype = 'f' AND ns.nspname = 'fundus'
               AND NOT EXISTS (
                   SELECT 1 FROM pg_index i
                    WHERE i.indrelid = c.conrelid
                      AND (i.indkey::int2[])[0:cardinality(c.conkey) - 1] @> c.conkey
                      AND (i.indkey::int2[])[0] = c.conkey[1])
             ORDER BY 1, 3
            SQL);

        $fehlend = [];
        foreach ($zeilen as $z) {
            $ziel = (string) $z->ziel;
            if (in_array($ziel, self::OHNE_INDEX, true)) {
                continue;
            }
            $fehlend[] = ['tabelle' => (string) $z->tabelle, 'spalten' => explode(',', (string) $z->spalten), 'ziel' => $ziel];
        }

        return $fehlend;
    }

    /**
     * Legt für jeden fehlenden Fremdschlüssel einen Index an (nur in Migrationen, läuft als Eigentümer).
     *
     * @return int Anzahl angelegter Indizes
     */
    public static function anlegen(): int
    {
        $anzahl = 0;
        foreach (self::fehlende() as $fk) {
            // Name wie die übrigen Indizes, höchstens 63 Zeichen (Grenze von PostgreSQL)
            $name = mb_substr($fk['tabelle'].'_'.implode('_', $fk['spalten']), 0, 57).'_index';
            $spalten = implode(', ', array_map(fn (string $s): string => '"'.$s.'"', $fk['spalten']));
            DB::statement(sprintf('CREATE INDEX IF NOT EXISTS "%s" ON "%s" (%s)', $name, $fk['tabelle'], $spalten));
            $anzahl++;
        }

        return $anzahl;
    }
}
