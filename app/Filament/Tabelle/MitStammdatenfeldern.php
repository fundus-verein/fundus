<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use App\Listen\Stammdatenfeld;
use App\Listen\Stammdatenfelder;

/**
 * Für Listen mit den Feldern des Feldkatalogs (Mitglieder- und Partnerliste, Stammdatenfelder). Abgefragt werden nur die
 * Felder, die gerade gebraucht werden: eingeblendet, gefiltert, sortiert oder zum Export gewählt. Alle 47 Felder für
 * 1.000 Mitglieder kosten sonst bei jedem Zeichnen rund 2 Sekunden (gemessen 30.11.2026), weil die Liste für das Blättern
 * in der Partneransicht alle Zeilen liest (Blaetterliste).
 */
trait MitStammdatenfeldern
{
    /** @var list<string> Spalten, die der laufende Export braucht (Listenexport::exportVorbereiten) */
    private array $stammdatenFuerExport = [];

    abstract private function tag(): string;

    /** Mit den Feldern der Mitgliedschaft (Mitgliederliste) oder nur denen des Partners (Partnerliste) */
    abstract protected function stammdatenMitMitgliedschaft(): bool;

    /**
     * Felder, die diese Person sieht (Spalten der Liste)
     *
     * @return array<string, Stammdatenfeld>
     */
    protected function stammdatenfelder(): array
    {
        return app(Stammdatenfelder::class)->sichtbar($this->tag(), $this->stammdatenMitMitgliedschaft());
    }

    /**
     * Felder, die die Abfrage gerade braucht
     *
     * @return array<string, Stammdatenfeld>
     */
    protected function stammdatenfelderFuerAbfrage(): array
    {
        $sortiert = $this->getTableSortColumn();

        return array_filter($this->stammdatenfelder(), fn (Stammdatenfeld $f, string $schluessel): bool => ! $this->isTableColumnToggledHidden($schluessel)
            || isset($this->spaltenauswahl[$schluessel])
            || $sortiert === $schluessel
            || in_array($schluessel, $this->stammdatenFuerExport, true), ARRAY_FILTER_USE_BOTH);
    }

    /** @param  list<string>  $spalten */
    protected function exportVorbereiten(array $spalten): void
    {
        $this->stammdatenFuerExport = $spalten;
    }

    /** @return list<string> */
    protected function ohneSpaltenfilter(): array
    {
        // Verschlüsselt gespeichert: ließe sich nur in PHP und nur entschlüsselt filtern
        return [Stammdatenspalten::IBAN];
    }
}
