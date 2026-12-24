<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Actions\Action;
use Filament\Support\Enums\Alignment;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Knöpfe unter jedem Dialog (22.12.2026, Audit N12): Der Hauptknopf sagt, was passiert, und heißt darum wie die Aktion
 * („Freigeben“, „Rolle anlegen“) statt „Absenden“ oder „Bestätigen“. Danach kommt „Abbrechen“, bei Rückfragen wie bei Formularen.
 *
 *   ->modalSubmitActionLabel('…')  wenn der Name der Aktion kein Tun nennt („Anwesenheit“ → „Speichern“)
 *   ->endgueltig()                 wenn sich der Schritt nicht zurücknehmen lässt: Hauptknopf rot, der Knopf in der Liste bleibt.
 *                                  Nie neben ->modalSubmitAction(…): Filament behält nur den letzten Aufruf; dort ->color('danger')
 *
 * Jede Rückfrage (requiresConfirmation) braucht eine modalDescription mit der Folge (DialogknopfTest).
 */
final class Dialogknopf
{
    public static function registrieren(): void
    {
        Action::configureUsing(fn (Action $action): Action => $action
            ->modalSubmitActionLabel(fn (Action $action): string => self::wort($action->getLabel()))
            // Filament stellt Rückfragen zentriert und dreht dabei die Reihenfolge um
            ->modalFooterActionsAlignment(Alignment::Start));

        Action::macro('endgueltig', function (): Action {
            /** @var Action $this */
            return $this->modalSubmitAction(fn (Action $action): Action => $action->color('danger'));
        });
    }

    /** „Ändern ab …“ → „Ändern“; „Geschäftsjahr: 2026“ wählt nur aus, was die Seite zeigt → „Anzeigen“ */
    public static function wort(string|Htmlable|null $name): string
    {
        $name = trim($name instanceof Htmlable ? strip_tags($name->toHtml()) : (string) $name);
        if (str_contains($name, ': ')) {
            return 'Anzeigen';
        }
        $wort = (string) preg_replace('/(?: ab)?\s*(?:…|\.\.\.)$/u', '', $name);

        return $wort === '' ? 'Speichern' : mb_strtoupper(mb_substr($wort, 0, 1)).mb_substr($wort, 1);
    }
}
