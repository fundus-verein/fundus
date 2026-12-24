<?php

declare(strict_types=1);

namespace Tests\Feature\Datenbank;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Verschachtelte Transaktionen geben ihren Savepoint frei (App\Support\Datenbank\SavepointFreigabe).
 *
 * Der Test läuft selbst in einer Transaktion (DatabaseTransactions, Ebene 1); ein `DB::transaction()`
 * darin ist also schon verschachtelt und bekommt den Savepoint „trans2“.
 */
final class SavepointFreigabeTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Die Anwendungsrolle darf keine Tabellen anlegen (E-23). Als Zustand dient deshalb eine Einstellung der
     * Sitzung: PostgreSQL nimmt sie beim Zurückrollen eines Savepoints genauso zurück wie eine Zeile.
     */
    private function merken(string $wert): void
    {
        DB::select("select set_config('fundus.savepoint_probe', ?, true)", [$wert]);
    }

    private function gemerkt(): string
    {
        return (string) DB::scalar("select current_setting('fundus.savepoint_probe', true)");
    }

    /** Gibt es den Savepoint noch? Der Versuch darf die Transaktion des Tests nicht mitreißen. */
    private function savepointOffen(string $name): bool
    {
        DB::statement('SAVEPOINT pruefung');
        try {
            DB::statement("ROLLBACK TO SAVEPOINT {$name}");
        } catch (QueryException) {
            DB::statement('ROLLBACK TO SAVEPOINT pruefung');
            DB::statement('RELEASE SAVEPOINT pruefung');

            return false;
        }

        return true;
    }

    #[Test]
    public function nach_dem_ende_einer_verschachtelten_transaktion_ist_ihr_savepoint_frei(): void
    {
        DB::transaction(fn () => $this->merken('innen'));

        $this->assertFalse($this->savepointOffen('trans2'));
        $this->assertSame('innen', $this->gemerkt(), 'Was die innere Transaktion geschrieben hat, bleibt.');
        $this->assertSame(1, DB::transactionLevel());
    }

    #[Test]
    public function auch_tiefer_verschachtelt_bleibt_kein_savepoint_offen(): void
    {
        DB::transaction(function (): void {
            DB::transaction(function (): void {
                DB::transaction(fn () => $this->merken('ebene 4'));
            });
            // Ebene 3 und 4 sind frei, die eigene Ebene 2 ist noch offen
            $this->assertFalse($this->savepointOffen('trans3'));
            $this->assertSame('ebene 4', $this->gemerkt());
        });

        $this->assertFalse($this->savepointOffen('trans2'));
        $this->assertSame('ebene 4', $this->gemerkt());
    }

    #[Test]
    public function ein_abgefangener_fehler_wird_nicht_von_der_freigabe_verdeckt(): void
    {
        // Fängt Code einen Datenbankfehler innerhalb der Transaktion ab, ist sie danach abgebrochen, und auch
        // RELEASE scheitert. Diese zweite Ausnahme darf nicht aus dem Ende der Transaktion fliegen (N10).
        $fehler = null;
        try {
            DB::transaction(function (): void {
                try {
                    DB::select('select 1/0');
                } catch (QueryException) {
                }
            });
        } catch (\Throwable $e) {
            $fehler = $e;
        }

        $this->assertNull($fehler);
    }

    #[Test]
    public function ein_fehler_innen_rollt_weiter_nur_die_innere_transaktion_zurueck(): void
    {
        $this->merken('aussen');

        try {
            DB::transaction(function (): void {
                $this->merken('ebene 2');
                DB::transaction(fn () => $this->merken('ebene 3'));
                throw new \DomainException('Regel verletzt');
            });
        } catch (\DomainException) {
            // gewollt: der Dienst lehnt ab, der Aufrufer fängt es (wie der Altdatenimport je Zeile)
        }

        // Ebene 2 und die schon freigegebene Ebene 3 sind zurückgerollt, der Stand von außen gilt wieder
        $this->assertSame('aussen', $this->gemerkt());
        // ROLLBACK TO SAVEPOINT lässt den Savepoint stehen; auch er muss frei sein
        $this->assertFalse($this->savepointOffen('trans2'));

        // und die äußere Transaktion arbeitet normal weiter
        DB::transaction(fn () => $this->merken('danach'));
        $this->assertSame('danach', $this->gemerkt());
        $this->assertFalse($this->savepointOffen('trans2'));
    }
}
