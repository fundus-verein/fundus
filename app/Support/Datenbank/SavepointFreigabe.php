<?php

declare(strict_types=1);

namespace App\Support\Datenbank;

use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;

/**
 * Gibt den Savepoint einer verschachtelten Transaktion frei, sobald sie endet (E-07).
 *
 * Laravel schickt für ein verschachteltes `DB::transaction()` nur `SAVEPOINT trans2`, am Ende aber nichts:
 * Es zählt bloß seinen Zähler herunter. PostgreSQL hält den Savepoint deshalb für offen, und der nächste
 * `SAVEPOINT trans2` legt sich darüber, statt ihn zu ersetzen. In einer langen Transaktion mit vielen
 * Diensten (Altdatenimport: rund 12 je Mitglied, Fachkonzept 6.5) stapeln sich so tausende offene
 * Subtransaktionen. Bei jeder Zeile, die die Transaktion selbst geschrieben hat, geht PostgreSQL diesen
 * Stapel durch, um zu klären, ob die Zeile zu ihr gehört. Das Lesen wird mit jeder Zeile langsamer.
 *
 * Gemessen am 19.11.2026 mit 1.000 erfundenen Mitgliedern im Probelauf: `select count(*) from mitgliedschaft`
 * am Ende 350 ms, mit Freigabe 7 ms; der ganze Lauf 68 s, mit Freigabe 42 s.
 *
 * Am Verhalten ändert sich nichts: Was in der inneren Transaktion geschrieben wurde, gehört danach zur
 * äußeren und wird mit ihr festgeschrieben oder zurückgerollt. Ein Fehler in der inneren Transaktion rollt
 * weiterhin nur bis zu ihrem Savepoint zurück (das macht Laravel selbst); danach wird auch dieser freigegeben.
 */
final class SavepointFreigabe
{
    public static function registrieren(): void
    {
        // Beide Ereignisse kommen, nachdem Laravel heruntergezählt hat: 0 heißt, die äußere Transaktion ist
        // zu Ende (COMMIT oder ROLLBACK), da gibt es nichts freizugeben. Bei 1 und mehr ging eben die Ebene
        // darüber zu Ende, und ihr Savepoint heißt bei Laravel „trans“ + Ebene.
        //
        // Auch nach dem Zurückrollen: `ROLLBACK TO SAVEPOINT` macht die Änderungen rückgängig, lässt den
        // Savepoint selbst aber bestehen. Ohne Freigabe bliebe je abgelehnter Zeile einer offen.
        Event::listen([TransactionCommitted::class, TransactionRolledBack::class], function (TransactionCommitted|TransactionRolledBack $ereignis): void {
            $verbindung = $ereignis->connection;
            $ebene = $verbindung->transactionLevel();
            if ($ebene >= 1 && $verbindung->getDriverName() === 'pgsql') {
                try {
                    $verbindung->getPdo()->exec('RELEASE SAVEPOINT trans'.($ebene + 1));
                } catch (\PDOException) {
                    // Ist die Transaktion schon abgebrochen (ein Fehler wurde in der inneren Ebene abgefangen),
                    // scheitert auch RELEASE. Diese zweite Ausnahme würde die eigentliche verdecken; die
                    // Transaktion bleibt ohnehin abgebrochen, und die nächste Anweisung oder das Zurückrollen
                    // der äußeren Ebene meldet den Zustand (Sicherheitsprüfung 19.11.2026, N10).
                }
            }
        });
    }
}
