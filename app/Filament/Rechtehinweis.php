<?php

declare(strict_types=1);

namespace App\Filament;

use App\Zugang\Recht;
use Closure;
use Filament\Actions\Action;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Knöpfe für Aktionen, für die das Recht fehlt, bleiben sichtbar, sind aber ausgegraut und
 * nennen beim Darüberfahren das fehlende Recht (Wunsch 17.11.2026). So sieht jede Person,
 * dass es die Funktion gibt und warum sie gerade nicht geht, statt sie zu suchen.
 *
 *     Action::make('anlegen')->recht(Recht::MitgliedAendern)
 *
 * ->recht() ist ein Filament-Makro (registrieren(), PHPStan kennt es über
 * stubs/phpstan/erlaeuterung.stub). Es setzt ->disabled(fehlt()) und ->tooltip(hinweis()); mit
 * $sonst behält ein Symbolknopf seinen Tooltip, wenn das Recht da ist.
 *
 * Sicherheit: Filament führt eine deaktivierte Aktion nicht aus, auch nicht bei einer von Hand
 * gebauten Anfrage an Livewire (getestet in RechtehinweisTest). Für die meisten Dienste ist das die
 * einzige Stelle, an der das Recht geprüft wird: Sie prüfen fachliche Regeln, die Datenbank die
 * Integrität, beide aber nicht, wer fragt (Audit 20.11.2026, B-06). Darum verlangt AktionenMitRechtTest,
 * dass jede Aktion, die etwas ausführt, ->recht() oder eine andere Sperre trägt oder dort mit Grund als
 * Ausnahme steht. Die heiklen Dienste (Festschreiben, Beitrags- und Lastschriftlauf, Löschen, …) prüfen
 * zusätzlich selbst mit App\Zugang\Rechtspruefung.
 */
final class Rechtehinweis
{
    /** @var array<string, string> Schlüssel => Bezeichnung, je Anfrage einmal gelesen */
    private static array $bezeichnungen = [];

    public static function registrieren(): void
    {
        // $hindernis nennt, was der Aktion außer dem Recht noch fehlt, und zwar alles auf einmal (Audit 22.12.2026, N11).
        // Ausgewertet wird an der übergebenen Aktion: In Tabellen ist sie je Zeile eine Kopie, $this wäre die Vorlage ohne Zeile.
        Action::macro('recht', function (Recht $recht, ?string $sonst = null, ?Closure $hindernis = null): Action {
            if ($hindernis === null) {
                return $this->disabled(Rechtehinweis::fehlt($recht))
                    ->tooltip($sonst === null ? Rechtehinweis::hinweis($recht) : fn (): string => Rechtehinweis::hinweis($recht)() ?? $sonst);
            }

            return $this->disabled(fn (Action $action): bool => Rechtehinweis::fehlt($recht)() || filled($action->evaluate($hindernis)))
                ->tooltip(fn (Action $action): ?string => Rechtehinweis::hinweis($recht)() ?? ($action->evaluate($hindernis) ?: $sonst));
        });
    }

    /** Für ->disabled(): true, wenn der angemeldeten Person das Recht heute fehlt. */
    public static function fehlt(Recht $recht): Closure
    {
        return fn (): bool => ! Gate::allows($recht->value);
    }

    /** Für ->tooltip(): Hinweis auf das fehlende Recht, sonst kein Tooltip. */
    public static function hinweis(Recht $recht): Closure
    {
        return fn (): ?string => Gate::allows($recht->value)
            ? null
            : 'Dafür fehlt dir das Recht „'.self::bezeichnung($recht).'“.';
    }

    public static function bezeichnung(Recht $recht): string
    {
        if (self::$bezeichnungen === []) {
            /** @var array<string, string> $alle */
            $alle = DB::table('recht')->pluck('bezeichnung', 'schluessel')->all();
            self::$bezeichnungen = $alle;
        }

        return self::$bezeichnungen[$recht->value] ?? $recht->value;
    }
}
