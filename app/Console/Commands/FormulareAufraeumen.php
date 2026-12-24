<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Formulare\Foerderantragsentwuerfe;
use App\Formulare\Formulareingaenge;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Unbestätigte Formulareingänge löschen, deren Bestätigungslink abgelaufen ist (Fachkonzept 15.4,
 * Datensparsamkeit): Solange die E-Mail-Adresse nicht bestätigt ist, ist nichts beim Verein eingegangen,
 * und die Angaben sollen nicht liegen bleiben. Dasselbe gilt für abgelaufene Entwürfe samt hochgeladener Anlagen.
 * Läuft täglich im Zeitplan.
 */
#[Signature('fundus:formulare-aufraeumen')]
#[Description('Abgelaufene, unbestätigte Eingänge und Entwürfe der öffentlichen Formulare löschen')]
final class FormulareAufraeumen extends Command
{
    public function handle(Formulareingaenge $eingaenge, Foerderantragsentwuerfe $entwuerfe): int
    {
        $this->info($eingaenge->aufraeumen().' abgelaufene Eingänge gelöscht.');
        $this->info($entwuerfe->aufraeumen().' abgelaufene Entwürfe gelöscht.');

        return self::SUCCESS;
    }
}
