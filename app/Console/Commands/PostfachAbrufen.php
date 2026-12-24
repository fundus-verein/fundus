<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\PostfachAbrufen as PostfachAbrufenJob;
use App\Postfach\Postfachabruf;
use App\Postfach\Postfachtreiber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Das Vereinspostfach sofort abrufen, ohne auf den Takt von fünf Minuten zu warten, z. B. nach dem
 * Einrichten des Zugangs oder zum Ausprobieren gegen Mailpit bzw. einen Test-Mailserver:
 *
 *     php artisan fundus:postfach-abrufen
 */
#[Signature('fundus:postfach-abrufen')]
#[Description('Neue Mails aus dem Vereinspostfach abrufen und ins DMS übernehmen')]
final class PostfachAbrufen extends Command
{
    public function handle(Postfachabruf $abruf): int
    {
        if (! PostfachAbrufenJob::eingerichtet()) {
            $this->warn('Das Postfach ist nicht eingerichtet: POSTFACH_HOST fehlt in der .env.');

            return self::SUCCESS;
        }

        $ergebnis = $abruf->abrufen(app(Postfachtreiber::class), (string) config('postfach.name'));
        if ($ergebnis === null) {
            $this->warn('Ein anderer Abruf läuft gerade; dieser tut nichts.');

            return self::SUCCESS;
        }
        if ($ergebnis->fehler !== null) {
            $this->error('Abruf fehlgeschlagen: '.$ergebnis->fehler);

            return self::FAILURE;
        }

        $this->info("{$ergebnis->neu} neu, {$ergebnis->doppelt} schon bekannt, {$ergebnis->fehlgeschlagen} fehlgeschlagen, {$ergebnis->aufgeraeumt} aufgeräumt.");

        return $ergebnis->fehlgeschlagen > 0 ? self::FAILURE : self::SUCCESS;
    }
}
