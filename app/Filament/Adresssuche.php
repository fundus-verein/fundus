<?php

declare(strict_types=1);

namespace App\Filament;

use App\Adressen\Adressverzeichnis;
use Filament\Forms\Components\Concerns\HasPlaceholder;
use Filament\Forms\Components\Field;
use Filament\Support\Components\Attributes\Exposed;
use Livewire\Attributes\Renderless;

/**
 * Suchfeld für Anschriften mit Vorschlägen direkt beim Tippen (Fachkonzept 18.7, „Vorschläge
 * beim Eingeben“; 18.11.2026).
 *
 * Warum ein eigenes Feld statt Filaments Select: Das Select fragt erst nach einer Sekunde
 * Tipp-Pause und schickt jedes Mal das ganze Formular hin und her. Hier fragt das Feld nach
 * kurzer Pause nur eine Methode auf dem Server ab (#[Renderless], kein Neuaufbau des Dialogs).
 * Die Abfrage läuft über den Server gegen das Adressverzeichnis in der Datenbank (18.7, E-55).
 *
 * Wer einen Vorschlag wählt, behält dessen Text im Feld; die Felder des Vorschlags gehen als
 * JSON an ein verstecktes Nachbarfeld (wahlFeld()), dessen afterStateUpdated() sie auf
 * Straße, PLZ, Ort … verteilt.
 */
final class Adresssuche extends Field
{
    use HasPlaceholder;

    /** Vorschläge erst ab so vielen Zeichen; weniger findet zu viel Unpassendes. */
    public const MINDESTLAENGE = 3;

    protected string $view = 'filament.formulare.adresssuche';

    protected string $wahlFeld = 'adresswahl';

    /** Name des versteckten Feldes im selben Formular, das die Wahl entgegennimmt. */
    public function wahlFeld(string $name): static
    {
        $this->wahlFeld = $name;

        return $this;
    }

    public function getWahlFeld(): string
    {
        return $this->wahlFeld;
    }

    /**
     * Vom Browser aus aufrufbar (Filament prüft das Attribut). Ohne geladenes Verzeichnis gibt es keine
     * Vorschläge statt eines Fehlers; frei eingeben geht immer.
     *
     * @return list<array{text: string, felder: array<string, string|null>}>
     */
    #[Exposed]
    #[Renderless]
    public function vorschlaegeFuerJs(string $suche): array
    {
        $treffer = app(Adressverzeichnis::class)->vorschlaege(mb_substr($suche, 0, 200), now()->toDateString());

        return array_map(
            fn ($karte): array => ['text' => $karte->text(), 'felder' => $karte->felder()],
            $treffer,
        );
    }
}
