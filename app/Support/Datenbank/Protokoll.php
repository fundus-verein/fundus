<?php

declare(strict_types=1);

namespace App\Support\Datenbank;

use Illuminate\Support\Facades\DB;

/**
 * Eine Tabelle an das Änderungsprotokoll anschließen (in Migrationen).
 *
 *     Protokoll::fuehren('geldkonto');                    // Schlüsselspalte "id"
 *     Protokoll::fuehren('parameter_definition', 'schluessel');
 *
 * Danach schreibt die Datenbank jede Änderung an der Tabelle ins Protokoll
 * (Fachkonzept G12). TRUNCATE wird gesperrt, weil es keine Zeilentrigger auslöst
 * und damit am Protokoll vorbei alle Zeilen löschen würde.
 */
final class Protokoll
{
    /** @param  list<string>  $geschuetzt  Spalten, deren Wert nicht ins Protokoll darf */
    public static function fuehren(string $tabelle, string $schluesselspalte = 'id', array $geschuetzt = []): void
    {
        foreach ([$tabelle, $schluesselspalte, ...$geschuetzt] as $name) {
            if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) !== 1) {
                throw new \InvalidArgumentException("Ungültiger Name: {$name}");
            }
        }

        DB::statement("CREATE TRIGGER protokoll AFTER INSERT OR UPDATE OR DELETE ON {$tabelle}
                       FOR EACH ROW EXECUTE FUNCTION protokolliere('{$schluesselspalte}', '".implode(',', $geschuetzt)."')");
        DB::statement("CREATE TRIGGER kein_truncate BEFORE TRUNCATE ON {$tabelle}
                       FOR EACH STATEMENT EXECUTE FUNCTION unveraenderlich()");
    }
}
