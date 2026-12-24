<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

/**
 * Für Tabellen mit records() (Zeilen aus einem Dienst statt aus einer Abfrage): Filament merkt sich
 * die Zeilen, sobald eine Aktion ihren Datensatz sucht (HasRecords::getTableRecords), und zeichnet
 * nach dem Speichern sonst den Stand von vor dem Dialog, z. B. ein vorverlegtes „gilt ab“. Der
 * Livewire-Hook leert diesen Zwischenspeicher vor jedem Zeichnen. Abfrage-Tabellen lesen ohnehin
 * neu; für sie ändert sich nichts.
 */
trait FrischeZeilen
{
    public function renderingFrischeZeilen(): void
    {
        $this->flushCachedTableRecords();
    }
}
