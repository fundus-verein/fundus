<?php

declare(strict_types=1);

namespace App\Filament;

use Closure;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Icon;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

/**
 * Erläuterungen als i-Symbol mit Tooltip statt als grauer Text unter dem Feld (17.11.2026).
 *
 * Für alle Masken an einer Stelle:
 *   TextInput::make('ab')->erlaeuterung('Erster Tag, an dem das gilt.')
 *   TextColumn::make('bezeichnung')->erlaeuterung(fn (array $record) => $record['erklaerung'])
 *
 * Der Text darf eine Closure sein; sie bekommt dieselben Werte wie jede Filament-Closure
 * ($get, $record …). Ist er leer, erscheint kein Symbol. Wer das Aussehen ändern will,
 * ändert es hier für die ganze Oberfläche.
 *
 * Technisch sind das Filament-Makros; PHPStan kennt sie über stubs/phpstan/erlaeuterung.stub.
 */
final class Erlaeuterung
{
    public const Heroicon SYMBOL = Heroicon::OutlinedInformationCircle;

    public static function registrieren(): void
    {
        // Formularfeld: Symbol neben der Beschriftung, Text beim Darüberfahren oder Antippen
        Field::macro('erlaeuterung', function (string|Closure|null $text): Field {
            return $this
                ->hintIcon(fn (Field $component): ?Heroicon => blank($component->evaluate($text)) ? null : Erlaeuterung::SYMBOL)
                ->hintIconTooltip($text)
                ->hintColor('gray');
        });

        // Symbole in Formularen (i-Symbol der Erläuterung, auch ein direktes hintIcon) nie per Tab anspringen
        // (20.11.2026): Tab soll von Feld zu Feld gehen. Chrome nimmt sonst das SVG mit Tooltip in die
        // Tab-Reihenfolge auf; ein ausdrückliches tabindex="-1" nimmt es heraus, der Tooltip beim Darüberfahren bleibt.
        Icon::configureUsing(fn (Icon $icon): Icon => $icon->extraAttributes(['tabindex' => '-1'], merge: true));

        // Tabellenspalte: Symbol hinter dem Inhalt, Tooltip über der Zelle
        TextColumn::macro('erlaeuterung', function (string|Closure|null $text): TextColumn {
            return $this
                ->icon(fn (TextColumn $column): ?Heroicon => blank($column->evaluate($text)) ? null : Erlaeuterung::SYMBOL)
                ->iconPosition(IconPosition::After)
                ->iconColor('gray')
                ->tooltip($text);
        });
    }
}
