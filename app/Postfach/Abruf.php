<?php

declare(strict_types=1);

namespace App\Postfach;

/** Ergebnis eines Abrufs ({@see Postfachabruf}); dasselbe steht in `postfach_lauf`. */
final readonly class Abruf
{
    public function __construct(
        public int $neu,
        public int $doppelt,
        public int $fehlgeschlagen,
        public int $aufgeraeumt,
        /** Fehler des ganzen Laufs (Verbindung, Anmeldung); null, wenn der Lauf durchging */
        public ?string $fehler,
    ) {}
}
