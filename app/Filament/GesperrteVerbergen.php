<?php

declare(strict_types=1);

namespace App\Filament;

use App\Datenschutz\GesperrtePersonen;
use Filament\Pages\Page;

use function Livewire\on;

/**
 * Letzte Stufe der Verarbeitungssperre (Art. 18, Fachkonzept 17.3) für jede Seite der Verwaltung: ersetzt im fertigen HTML
 * die Namen gesperrter Personen durch „gesperrte Person“. Listen lassen solche Zeilen schon vorher weg (Spaltenfiltern);
 * diese Stufe trifft, was keine Listenzeile ist: Akten, Kacheln, Druckansichten, Auswahlfelder und Dialoge.
 *
 * Den Zustand der Livewire-Komponenten (wire:snapshot) lässt sie unberührt, sonst passte dessen Prüfsumme nicht mehr.
 */
final class GesperrteVerbergen
{
    public static function registrieren(): void
    {
        on('render', function (object $komponente): ?\Closure {
            if (! $komponente instanceof Page || app(GesperrtePersonen::class)->ids() === []) {
                return null;
            }

            return function (string $html, callable $ersetzen): void {
                $neu = self::ersetzen($html, app(GesperrtePersonen::class)->eindeutigeNamen());
                if ($neu !== $html) {
                    $ersetzen($neu);
                }
            };
        });
    }

    /** @param  list<string>  $namen */
    public static function ersetzen(string $html, array $namen): string
    {
        $suche = [];
        foreach ($namen as $name) {
            // So steht der Name im HTML: maskiert für HTML und, in Skriptwerten (Js::from), als JSON mit \u00fc statt ü
            $json = substr((string) json_encode($name, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), 1, -1);
            array_push($suche, e($name), $name, $json, addslashes($json));
        }
        $suche = array_values(array_unique($suche));
        if ($suche === []) {
            return $html;
        }
        $teile = preg_split('/(\swire:(?:snapshot|effects)="[^"]*")/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        return implode('', array_map(
            fn (string $teil, int $i): string => $i % 2 === 1 ? $teil : str_ireplace($suche, GesperrtePersonen::PLATZHALTER, $teil),
            $teile === false ? [$html] : $teile, array_keys($teile === false ? [$html] : $teile),
        ));
    }
}
