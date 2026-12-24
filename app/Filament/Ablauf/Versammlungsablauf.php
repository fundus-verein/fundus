<?php

declare(strict_types=1);

namespace App\Filament\Ablauf;

use App\Support\Anzeige;

/**
 * Die Versammlung als Ablauf (Fachkonzept 14.1, Baukasten „Ablauf“): planen, einladen, durchführen,
 * Ergebnisse und Protokoll, abschließen. Der Status kommt aus der Versammlung (geplant, eingeladen,
 * durchgeführt); ob Ergebnisse oder ein Protokoll da sind, unterscheidet die Schritte am Tag.
 */
final class Versammlungsablauf
{
    public const array SCHRITTE = ['Planen', 'Einladen', 'Durchführen', 'Ergebnisse und Protokoll', 'Abschließen'];

    public static function stand(\stdClass $versammlung, bool $ergebnisse, bool $protokoll, ?string $listeUrl = null): Ablaufstand
    {
        $heute = now()->toDateString();
        $datum = (string) $versammlung->datum;

        return match (true) {
            $versammlung->status === 'durchgefuehrt' => Ablaufstand::linear(self::SCHRITTE, count(self::SCHRITTE)),
            $versammlung->status === 'geplant' => Ablaufstand::linear(self::SCHRITTE, 1,
                naechster: 'Tagesordnung fertigstellen, die Einladung als Aussendung verschicken und in der Versammlungsliste „Einladung festhalten“.',
                extras: $listeUrl === null ? [] : [1 => ['url' => $listeUrl]]),
            $datum > $heute => Ablaufstand::linear(self::SCHRITTE, 2,
                naechster: 'Am '.Anzeige::datum($datum).': „Teilnehmerliste erzeugen“ und die Anwesenheit abhaken, Vollmachten erfassen.'),
            ! $ergebnisse && ! $protokoll => Ablaufstand::linear(self::SCHRITTE, 2,
                naechster: 'Anwesenheit abhaken, Vollmachten erfassen, dann je Tagesordnungspunkt „Ergebnis erfassen“.'),
            ! $protokoll => Ablaufstand::linear(self::SCHRITTE, 3,
                naechster: 'Die übrigen Ergebnisse erfassen und „Protokoll schreiben“.'),
            default => Ablaufstand::linear(self::SCHRITTE, 4,
                naechster: 'Protokoll prüfen und „Versammlung abschließen“.'),
        };
    }
}
