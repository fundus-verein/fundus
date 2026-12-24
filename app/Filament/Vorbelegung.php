<?php

declare(strict_types=1);

namespace App\Filament;

use Closure;
use Filament\Actions\Action;
use Filament\Schemas\Schema;

/**
 * Dialoge mit Vorschlägen füllen, ohne die Vorschläge der Felder zu verlieren.
 *
 *     Action::make('beenden')->schema([...])->vorbelegen(fn (): array => ['ab' => $this->tag()])
 *
 * Filaments ->fillForm([...]) füllt das Formular mit genau diesen Werten: Jedes Feld, das darin fehlt,
 * bleibt leer, auch wenn es ein ->default() hat. So zeigten etwa „Kündigung erfassen“ und „Ruhen lassen“
 * kein Datum (gefunden beim Handbuch, 20.11.2026). ->vorbelegen() füllt erst mit allen ->default()-Werten
 * und setzt danach nur die übergebenen Felder. Ein Schlüssel mit null leert sein Feld bewusst.
 *
 * Die Werte werden wie bei ->fillForm() ausgewertet: Eine Closure bekommt $arguments, $record usw. über
 * den Parameternamen. ->vorbelegen() ist ein Filament-Makro (PHPStan kennt es über
 * stubs/phpstan/erlaeuterung.stub). VorbelegungTest verbietet ->fillForm() in app/.
 */
final class Vorbelegung
{
    public static function registrieren(): void
    {
        Action::macro('vorbelegen', function (array|Closure $werte): Action {
            return $this->mountUsing(static function (Action $action, ?Schema $schema) use ($werte): void {
                if ($schema === null) {
                    return;
                }
                $schema->fill();
                /** @var array<string, mixed> $daten */
                $daten = $action->evaluate($werte) ?? [];
                if ($daten !== []) {
                    $schema->fillPartially($daten, array_keys($daten));
                }
            });
        });
    }
}
