<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Dokumente\Eingang\Eingangserkennung;
use App\Kassenbuch\Erkennung\Belegerkennung;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Neue Eingänge lesen und Belegfelder vorschlagen (Fachkonzept 10.6.1, 11.7, 11.9).
 *
 *     php artisan fundus:eingang-erkennen
 *
 * Zwei Schritte je Lauf:
 *  1. Eingänge ohne Art Seite für Seite lesen (QR-Code, Leerseite, Text, auf Wunsch Sprachmodell; mit Mistral ein
 *     Bildmodell in einem Aufruf je Paket, E-43) und die Aufteilung vorschlagen ({@see Eingangserkennung}).
 *  2. Für jeden Teil mit einer Belegart (Rechnung, E-Rechnung, Quittung) die Belegfelder lesen: E-Rechnung, GiroCode,
 *     Lesung des Bildmodells aus Schritt 1 oder Sprachmodell ({@see Belegerkennung}).
 *
 * Der Zeitplan ruft das jede Minute auf (routes/console.php). Alles läuft auf dem eigenen Server; ohne KI_URL oder mit
 * ausgeschaltetem Vereinsparameter dokumente.ki_eingang fehlt nur der Beitrag des Sprachmodells.
 */
#[Signature('fundus:eingang-erkennen {--anzahl=5 : höchstens so viele Eingänge und Teile in einem Lauf}')]
#[Description('Neue Eingänge lesen, Aufteilung und Belegfelder vorschlagen')]
final class EingangErkennen extends Command
{
    public function handle(Eingangserkennung $eingang, Belegerkennung $belege): int
    {
        $anzahl = max(1, (int) $this->option('anzahl'));
        $this->info($eingang->abarbeiten($anzahl).' Eingang/Eingänge gelesen.');
        $this->info($belege->abarbeiten($anzahl).' Beleg(e) vorbelegt.');

        return self::SUCCESS;
    }
}
