<?php

declare(strict_types=1);

namespace App\Schnittstellen;

/** Ein Aufruf der Schnittstelle wird abgewiesen, mit HTTP-Status und einer Meldung für den Betreiber der fremden Anwendung. */
final class Zugriffsfehler extends \RuntimeException
{
    public function __construct(public readonly int $status, string $meldung)
    {
        parent::__construct($meldung);
    }
}
