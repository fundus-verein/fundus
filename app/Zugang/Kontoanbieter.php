<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * Anmeldung gegen die Tabelle users wie Laravels EloquentUserProvider, aber mit Vorgang im Änderungsprotokoll.
 *
 * Laravel schreibt bei der Anmeldung selbst in users einen neu berechneten Kennwort-Hash, wenn sich das Verfahren
 * geändert hat. users ist protokolliert (E-05); ohne eigene Transaktion mit Kontext::vorgang() stünde dort ein Eintrag
 * ohne Änderungsart und Quelle (Prüfung 30.11.2026, Kontextpflicht E-52). Der Hash ist eine geschützte Spalte und
 * erscheint nur als „(geändert)“. Das Merk-Token („angemeldet bleiben“) braucht keinen Vorgang: Ein UPDATE nur daran
 * protokolliert die Datenbank nicht (Migration 2027_04_19_120000_protokoll_ohne_merktoken).
 *
 * Registriert in AppServiceProvider als Treiber „fundus“ (config/auth.php).
 */
final class Kontoanbieter extends EloquentUserProvider
{
    /** @param  array<string, mixed>  $credentials */
    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void
    {
        // Meistens ist nichts zu tun; dann auch keine Transaktion
        if (! $force && ! $this->hasher->needsRehash($user->getAuthPassword())) {
            return;
        }
        DB::transaction(function () use ($user, $credentials, $force): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, self::quelle(), 'Anmeldung: Kennwort-Hash erneuert', bezug: 'users:'.$user->getAuthIdentifier());
            parent::rehashPasswordIfRequired($user, $credentials, $force);
        });
    }

    /** Portal und Verwaltung teilen die Konten (config/auth.php); die Quelle folgt der Adresse der Anfrage */
    public static function quelle(): Quelle
    {
        return app()->runningInConsole() && ! app()->runningUnitTests() ? Quelle::Konsole
            : (request()->is('portal', 'portal/*') ? Quelle::Portal : Quelle::Verwaltung);
    }
}
