<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

/** Eine Seite, die als Unterreiter der Stammdatenpflege erscheint (Stammdatenpflege::seiten) */
interface Unterreiter
{
    /** Kurzer Titel in der Unterreiter-Leiste */
    public static function unterreiterTitel(): string;
}
