<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vereinsleben;

use App\Filament\Bereiche\Vereinsleben;
use App\Inventar\Inventarnummer;
use App\Inventar\Inventarverzeichnis;
use App\Models\Inventargegenstand;
use App\Vereinsparameter\Vereinsparameter;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/**
 * Inventarverzeichnis zum Stichtag zum Drucken (Fachkonzept 10.15, Auswertung „Inventarverzeichnis“):
 * Bestand, Standort und Überlassungen für Kassenprüfung und Versicherung, dazu die Abgänge des
 * Jahres. Die Summe des Anschaffungswerts geht in die Vermögensübersicht zum 31.12.
 *
 * Kein eigener Reiter; geöffnet über „Verzeichnis drucken“ in der Inventarliste, mit deren Stichtag.
 * Gedruckt wird mit der Druckfunktion des Browsers wie bei der Bestandsliste.
 */
final class Inventarverzeichnisdruck extends Page
{
    protected static ?string $cluster = Vereinsleben::class;

    protected static ?string $title = 'Inventarverzeichnis';

    protected static ?string $slug = 'inventar/verzeichnis';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.seiten.inventarverzeichnis';

    #[Url]
    public ?string $stichtag = null;

    public static function canAccess(): bool
    {
        return Inventarliste::canAccess();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $tag = $this->tag();
        $nummer = app(Inventarnummer::class);
        $verzeichnis = app(Inventarverzeichnis::class)->verzeichnis($tag);
        $anzeigen = function (Inventargegenstand $g) use ($nummer, $tag): Inventargegenstand {
            $g->setAttribute('nummer', $nummer->anzeigen($g->inventarnummer, $tag));

            return $g;
        };

        return [
            'verein' => (string) (app(Vereinsparameter::class)->wert('verein.name', $tag) ?? ''),
            // Nicht „stichtag“: Die gleichnamige Livewire-Eigenschaft (leer ohne Adresse) würde den Wert überdecken
            'standTag' => $tag,
            'bestand' => array_map($anzeigen, $verzeichnis['bestand']),
            'abgaenge' => array_map($anzeigen, $verzeichnis['abgaenge']),
            'summeBestand' => $verzeichnis['summe_bestand'],
            'summeAbgaenge' => $verzeichnis['summe_abgaenge'],
        ];
    }

    /** Ein ungültiges Datum in der Adresse zeigt den Stand von heute statt eines Fehlers. */
    private function tag(): string
    {
        $tag = $this->stichtag;

        return $tag !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tag) === 1 && checkdate((int) substr($tag, 5, 2), (int) substr($tag, 8, 2), (int) substr($tag, 0, 4))
            ? $tag
            : now()->toDateString();
    }
}
