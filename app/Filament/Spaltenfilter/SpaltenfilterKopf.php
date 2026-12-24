<?php

declare(strict_types=1);

namespace App\Filament\Spaltenfilter;

use App\Filament\Tabelle\Spalte;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Columns\Column;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;

/**
 * Kopfzelle mit Trichter (Render-Hook TablesRenderHook::HEADER_CELL).
 * Liefert für Spalten ohne Spaltenfilter nichts; dann zeichnet Filament seine eigene Kopfzelle.
 */
final class SpaltenfilterKopf
{
    /** Im AppServiceProvider: für alle Tabellen; Seiten ohne MitSpaltenfiltern bleiben unverändert. */
    public static function registrieren(): void
    {
        FilamentView::registerRenderHook(TablesRenderHook::HEADER_CELL,
            fn (array $data): string => self::zelle($data['column'], (bool) ($data['isReordering'] ?? false)));
        // Stil und Menü (Alpine) einmal im Kopf jeder Seite
        FilamentView::registerRenderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.teile.spaltenfilter-stil')->render());
    }

    public static function zelle(Column $column, bool $isReordering): string
    {
        $seite = $column->getTable()->getLivewire();
        if (! $seite instanceof MitSpaltenfiltern || $isReordering) {
            return '';
        }
        // Untere Spalte einer zweizeiligen Zelle: Beschriftung und Trichter stehen im Kopf der oberen,
        // hier nur eine leere, ausgeblendete Zelle, damit die Spalten im Kopf und in den Zeilen gleich zählen
        if (Spalte::istUnten($column)) {
            return '<th class="fi-ta-header-cell fu-unten-spalte" aria-hidden="true"></th>';
        }
        $daten = self::daten($seite, $column);
        if ($daten === null) {
            return '';
        }
        $unten = Spalte::untenVon($column);

        return view('filament.teile.spaltenfilter-kopf', [
            ...$daten,
            // Untere Spalte ohne Spaltenfilter: nur die Beschriftung, ohne Trichter
            'untere' => $unten === null ? null : (self::daten($seite, $unten)
                ?? ['column' => $unten, 'filter' => null, 'zustand' => ['aktiv' => false], 'sortierbar' => $seite->spalteSortierbar($unten)]),
            'sortiertNach' => $seite->getTableSortColumn(),
            'richtung' => $seite->getTableSortDirection(),
        ])->render();
    }

    /** @return array{column: Column, filter: Spaltenfilter, zustand: array<string, mixed>, sortierbar: bool}|null */
    private static function daten(MitSpaltenfiltern $seite, Column $column): ?array
    {
        $filter = $seite->spaltenfilter()[$column->getName()] ?? null;
        if ($filter === null) {
            return null;
        }

        return [
            'column' => $column,
            'filter' => $filter,
            'zustand' => $seite->spaltenfilterZustand($column->getName()),
            'sortierbar' => $seite->spalteSortierbar($column),
        ];
    }
}
