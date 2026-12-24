<?php

declare(strict_types=1);

namespace App\Filament\Spaltenfilter;

use Filament\Tables\Columns\Column;
use Filament\Tables\Contracts\HasTable;

/**
 * Seite mit Spaltenfiltern im Tabellenkopf (Trait Spaltenfiltern). Daran erkennt die Kopfzelle
 * (SpaltenfilterKopf), dass sie den Trichter zeigen soll.
 */
interface MitSpaltenfiltern extends HasTable
{
    /** @return array<string, Spaltenfilter> Spaltenname => Filter */
    public function spaltenfilter(): array;

    /**
     * Zustand für die Kopfzelle: aktiv, dazu je nach Art werte, text und leer oder ab und bis.
     *
     * @return array<string, mixed>
     */
    public function spaltenfilterZustand(string $spalte): array;

    /** Zeigt die Kopfzelle einen Sortierknopf? */
    public function spalteSortierbar(Column $column): bool;
}
