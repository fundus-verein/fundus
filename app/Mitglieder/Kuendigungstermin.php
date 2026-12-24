<?php

declare(strict_types=1);

namespace App\Mitglieder;

/** Werte des Vereinsparameters mitgliedschaft.kuendigungstermin (laut Satzung). */
enum Kuendigungstermin: string
{
    case Jederzeit = 'jederzeit';
    case Monatsende = 'monatsende';
    case Quartalsende = 'quartalsende';
    case Geschaeftsjahresende = 'geschaeftsjahresende';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Jederzeit => 'jederzeit',
            self::Monatsende => 'zum Monatsende',
            self::Quartalsende => 'zum Quartalsende',
            self::Geschaeftsjahresende => 'zum Ende des Geschäftsjahres',
        };
    }
}
