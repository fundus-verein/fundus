<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

/** Ein vorgeschlagenes (noch nicht angelegtes) Teildokument eines Stapels. */
final readonly class Stapelteil
{
    /**
     * @param  list<int>  $seiten  Seiten des Stapels, aufsteigend (Lücken, wenn leere Seiten fehlen)
     * @param  'gewaehlt'|'regel'|'ki'|'gelernt'|null  $artQuelle  woher die Art kommt: vom Menschen gewählt, Erkennungsregel (oder E-Rechnung), Sprachmodell, lernende Erkennung
     */
    public function __construct(
        public int $nummer,
        public array $seiten,
        public ?string $dokumentklasse,
        public ?string $artQuelle = null,
    ) {}

    /** An der ersten Seite hängt die gewählte Art des Teils (stapelanalyse_seite.art_gewaehlt) */
    public function ersteSeite(): int
    {
        return $this->seiten[0];
    }

    /** „1–2, 4“ statt „1, 2, 4“ */
    public function seitenText(): string
    {
        $bereiche = [];
        $anfang = $ende = null;
        foreach ($this->seiten as $seite) {
            if ($anfang === null) {
                $anfang = $ende = $seite;
            } elseif ($seite === $ende + 1) {
                $ende = $seite;
            } else {
                $bereiche[] = $anfang === $ende ? (string) $anfang : "{$anfang}–{$ende}";
                $anfang = $ende = $seite;
            }
        }
        if ($anfang !== null) {
            $bereiche[] = $anfang === $ende ? (string) $anfang : "{$anfang}–{$ende}";
        }

        return implode(', ', $bereiche);
    }
}
