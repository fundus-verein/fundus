<?php

declare(strict_types=1);

namespace App\Support\Datenbank;

/** Hilfen für PostgreSQL-Felder, die Laravel nicht selbst umsetzt. */
final class Feldliste
{
    /**
     * Eine Liste als PostgreSQL-Array-Literal (text[]). Jedes Element steht in Anführungszeichen mit
     * maskierten Sonderzeichen: Message-IDs enthalten @, <, > und manchmal Anführungszeichen.
     *
     * @param  list<string>  $liste
     */
    public static function text(array $liste): string
    {
        return '{'.implode(',', array_map(
            fn (string $element): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $element).'"',
            $liste,
        )).'}';
    }
}
