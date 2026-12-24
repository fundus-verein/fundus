<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use Filament\Actions\Action;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Klick auf eine Zeile macht in jeder Liste dasselbe wie ihr Knopf „Ansehen“ oder „Öffnen“ (Audit 22.12.2026, N15).
 *
 * Vorher hatten 14 Listen ein Klickziel und andere mit demselben Knopf nicht. Jetzt setzt es
 * Spaltenfiltern::mitSpaltenfiltern() für alle: Gibt es eine Aktion aus AKTIONEN, klickt die Zeile genau diese,
 * sonst bleibt die Zeile, wie die Liste sie einrichtet. Ist der Knopf in einer Zeile ausgeblendet oder ausgegraut,
 * tut auch der Klick nichts.
 */
final class Zeilenklick
{
    /** „ansehen“ öffnet ein Fenster, „akte“ (Beschriftung „Öffnen“) eine eigene Seite */
    private const array AKTIONEN = ['ansehen', 'akte'];

    public static function einrichten(Table $table): void
    {
        $name = array_find(self::AKTIONEN, fn (string $a): bool => $table->hasAction($a));
        // Kacheln (Stapelprüfung) wären sonst ein <button> um ihre eigenen Knöpfe, und das Raster fiele auseinander
        if ($name === null || $table->hasCustomRecordUrl() || $table->getContentGrid() !== null) {
            return;
        }
        $table
            ->recordUrl(fn (mixed $record): ?string => self::ziel($table, $name, $record)?->getUrl())
            ->recordAction(fn (mixed $record): ?string => self::ziel($table, $name, $record) === null ? null : $name);
    }

    /**
     * Die Aktion für diese Zeile, oder null, wenn ihr Knopf dort fehlt oder ausgegraut ist
     *
     * @param  Model|array<string, mixed>  $record
     */
    private static function ziel(Table $table, string $name, Model|array $record): ?Action
    {
        $aktion = $table->getAction($name)?->getClone()->record($record);

        return $aktion === null || $aktion->isHidden() || $aktion->isDisabled() ? null : $aktion;
    }
}
