<?php

declare(strict_types=1);

namespace App\Support\Datenbank;

use Illuminate\Support\Facades\DB;

/**
 * Einmal setzbare Abschluss-Spalten an einer sonst unveränderlichen Tabelle (in Migrationen, E-37).
 *
 *     Abschluss::spalten('zahlung', ['aufgehoben_am', 'aufgehoben_von', 'aufhebungsgrund']);
 *
 * Manche Vorgänge enden genau einmal: eine Zahlung wird aufgehoben, ein Beitragslauf storniert, eine
 * Abstimmung geschlossen. Statt einer eigenen 1:1-Folgetabelle stehen diese Angaben als Spalten in
 * der Haupttabelle (Vorbild: storniert_* am Beleg). Die Datenbank sorgt dafür, dass das so sicher ist
 * wie eine angefügte Zeile:
 *
 *   - Trigger einmal_setzen: Ändern darf ein UPDATE nur die Spalten der Gruppe, und nur solange die
 *     erste Spalte (die Kennspalte, z. B. aufgehoben_am) noch leer ist. Danach ist die Zeile fest.
 *   - Trigger unveraenderlich: Löschen bleibt verboten.
 *   - GRANT UPDATE nur auf die Spalten der Gruppe; sonst darf die Anwendung nur lesen und anfügen.
 *   - Das Änderungsprotokoll schreibt das UPDATE mit (wer, wann, alt und neu).
 *
 * Dass die Spalten der Gruppe nur gemeinsam gesetzt werden („alle oder keine“), regelt ein CHECK in
 * der Migration, weil manche Spalten der Gruppe fachlich leer bleiben dürfen (z. B. eine Bemerkung).
 */
final class Abschluss
{
    /**
     * @param  non-empty-list<string>  $spalten  Kennspalte zuerst; sie ist gesetzt, sobald der Abschluss gesetzt ist
     */
    public static function spalten(string $tabelle, array $spalten): void
    {
        foreach ([$tabelle, ...$spalten] as $name) {
            if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) !== 1) {
                throw new \InvalidArgumentException("Ungültiger Name: {$name}");
            }
        }
        $argumente = "'".implode("', '", $spalten)."'";

        DB::statement("DROP TRIGGER IF EXISTS unveraenderlich ON {$tabelle}");
        DB::statement("CREATE TRIGGER unveraenderlich BEFORE DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
        DB::statement("CREATE TRIGGER einmal_setzen BEFORE UPDATE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION einmal_setzen({$argumente})");
        DB::statement(sprintf('GRANT UPDATE (%s) ON TABLE fundus.%s TO %s', implode(', ', $spalten), $tabelle, Rechte::ANWENDUNG));
    }

    /**
     * Mehrere Abschlüsse an einer Tabelle, die nacheinander geschehen (z. B. gedruckt, dann zur Post):
     *
     *     Abschluss::gruppen('briefstapel', [['gedruckt_am', 'gedruckt_von'], ['zur_post_am', 'zur_post_von', 'porto_cent']]);
     *
     * Jede Gruppe lässt sich für sich genau einmal setzen (Trigger einmal_setzen_gruppen); sonst gilt
     * dasselbe wie bei spalten(). Die Reihenfolge der Gruppen untereinander regelt ein CHECK.
     *
     * @param  non-empty-list<non-empty-list<string>>  $gruppen  je Gruppe die Kennspalte zuerst
     */
    public static function gruppen(string $tabelle, array $gruppen): void
    {
        $spalten = array_merge(...$gruppen);
        foreach ([$tabelle, ...$spalten] as $name) {
            if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) !== 1) {
                throw new \InvalidArgumentException("Ungültiger Name: {$name}");
            }
        }
        $argumente = "'".implode("', '", array_map(fn (array $gruppe): string => implode(',', $gruppe), $gruppen))."'";

        DB::statement("DROP TRIGGER IF EXISTS unveraenderlich ON {$tabelle}");
        DB::statement("CREATE TRIGGER unveraenderlich BEFORE DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
        DB::statement("CREATE TRIGGER einmal_setzen BEFORE UPDATE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION einmal_setzen_gruppen({$argumente})");
        DB::statement(sprintf('GRANT UPDATE (%s) ON TABLE fundus.%s TO %s', implode(', ', $spalten), $tabelle, Rechte::ANWENDUNG));
    }
}
