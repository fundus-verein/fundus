<?php

declare(strict_types=1);

namespace App\Kassenbuch\Kontoauszug;

/**
 * Ergebnis der Vorschau für einen Auszug: was beim Einlesen passieren würde.
 * Mit einem Fehler wird nichts eingelesen, auch nicht die anderen Auszüge der Datei.
 */
final readonly class Pruefung
{
    /**
     * @param  list<Posten>  $neu  Posten, die als Kontoumsatz angelegt werden
     * @param  list<string>  $fehler  verhindern das Einlesen
     * @param  list<string>  $hinweise  zum Nachsehen, verhindern nichts
     */
    public function __construct(
        public string $datei,
        public Auszug $auszug,
        public ?int $geldkontoId,
        public ?string $geldkonto,
        public array $neu,
        public int $doppelt,
        public array $fehler,
        public array $hinweise,
    ) {}
}
