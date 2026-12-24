<?php

declare(strict_types=1);

namespace App\Adressen;

/**
 * Eine Zeile des Adressverzeichnisses: eine Straße in einer Postleitzahl, einem Ort und Ortsteil, mit allen
 * Hausnummern, die OpenStreetMap dort kennt (Fachkonzept 18.7, E-55).
 */
final readonly class Verzeichnisstrasse
{
    /**
     * @param  list<string>  $hausnummern  klein und ohne Leerzeichen („5a“, „38/1“); leer = keine bekannt
     * @param  list<string>  $schreibweisen  alle Namen, unter denen OpenStreetMap diese Straße führt (mit $name)
     */
    public function __construct(
        public string $plz,
        public string $ort,
        public ?string $ortsteil,
        public string $name,
        public array $hausnummern,
        public array $schreibweisen = [],
    ) {}

    /** @return non-empty-list<string> */
    public function namen(): array
    {
        return $this->schreibweisen === [] ? [$this->name] : $this->schreibweisen;
    }

    /**
     * Kennt das Verzeichnis dieses Haus? Ohne bekannte Hausnummern ist die Frage offen (null).
     *
     * Großzügig, weil OpenStreetMap nicht jedes Haus kennt: „5a“ passt auch zu einem bekannten „5“, „12-14“ zu „12“,
     * und „5“ zu „5a“. Nur wenn es die Zahl gar nicht gibt, ist das Haus unbekannt.
     */
    public function kenntHaus(?string $hausnummer): ?bool
    {
        if ($this->hausnummern === [] || $hausnummer === null || trim($hausnummer) === '') {
            return null;
        }
        $nummer = (string) preg_replace('/\s+/u', '', mb_strtolower($hausnummer));
        if (in_array($nummer, $this->hausnummern, true)) {
            return true;
        }
        if (preg_match('/^(\d+)/', $nummer, $zahl) !== 1) {
            return false;
        }
        foreach ($this->hausnummern as $bekannt) {
            if (preg_match('/^(\d+)/', $bekannt, $b) === 1 && $b[1] === $zahl[1]) {
                return true;
            }
        }

        return false;
    }

    /** Für den Vergleich und die Vorschläge, mit der Hausnummer nur, wenn das Verzeichnis sie kennt */
    public function kartenanschrift(?string $hausnummer = null): Kartenanschrift
    {
        return new Kartenanschrift($this->name, $this->kenntHaus($hausnummer) === true ? $hausnummer : null,
            $this->plz, $this->ort, $this->ortsteil, 'DE');
    }
}
