<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Kassenbuch\Eigenbelegdruck;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Setzt für jeden Eigenbeleg ohne Datei das PDF und legt es ab (Fachkonzept 10.6, Migration eigenbeleg_pdf).
 *
 *     php artisan fundus:eigenbelege-nacherstellen
 *
 * Der Zeitplan ruft das stündlich auf (routes/console.php). Nach dem Update auf diese Fassung holt der erste
 * Lauf alle alten Eigenbelege nach; danach findet er nichts mehr, weil neue Eigenbelege ihr PDF beim Anlegen
 * bekommen. Ein Fehlschlag (z. B. Typst nicht erreichbar) wird beim nächsten Lauf wiederholt.
 */
#[Signature('fundus:eigenbelege-nacherstellen')]
#[Description('Eigenbelege ohne PDF nachträglich als Systembeleg ablegen')]
final class EigenbelegeNacherstellen extends Command
{
    public function handle(Eigenbelegdruck $druck): int
    {
        ['erstellt' => $erstellt, 'fehler' => $fehler] = $druck->nacherstellen();
        $this->info("{$erstellt} Eigenbeleg(e) als PDF abgelegt.");
        foreach ($fehler as $zeile) {
            $this->error($zeile);
        }

        return $fehler === [] ? self::SUCCESS : self::FAILURE;
    }
}
