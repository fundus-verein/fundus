<?php

declare(strict_types=1);

namespace App\Support\Gueltigkeit;

use App\Support\Anzeige;

/**
 * Es gibt Zustände nach dem Stichtag, und niemand hat gesagt, was mit ihnen geschehen soll.
 * Die Oberfläche fängt das ab und fragt nach (Erhalten oder Ersetzen).
 */
final class FolgezustaendeVorhanden extends \RuntimeException
{
    /** @param  list<string>  $beginne  Beginn („ab“) jedes Folgezustands, JJJJ-MM-TT */
    public function __construct(public readonly array $beginne)
    {
        parent::__construct('Es gibt schon spätere Einträge ab '.implode(', ', array_map(Anzeige::datum(...), $beginne)).'.');
    }
}
