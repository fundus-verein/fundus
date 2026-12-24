<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Support\Enums\Width;

/**
 * Drei Dialogbreiten statt zehn (Vereinheitlichen V15, 6.12.2026). Vorher stand an jedem Dialog eine eigene Breite
 * zwischen lg und 7xl, mal als Text, mal als Width.
 *
 *  - SCHMAL (2xl, bisher lg/xl/2xl): Rückfrage, Begründung, ein, zwei Felder
 *  - NORMAL (4xl, bisher 3xl/4xl): Formular, muss bei 1024 px ohne Scrollen passen (UI-Leitbild)
 *  - BREIT  (7xl, bisher 5xl/6xl/7xl): Vorschau, Tabelle, Dokument, Brief
 *
 * DialogbreiteTest meldet Dialoge mit eigener Breite.
 */
final class Dialogbreite
{
    public const Width SCHMAL = Width::TwoExtraLarge;

    public const Width NORMAL = Width::FourExtraLarge;

    public const Width BREIT = Width::SevenExtraLarge;
}
