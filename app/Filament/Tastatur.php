<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Actions\Action;

/**
 * Tastenkürzel der Verwaltung (26.11.2026, Fachkonzept 19.2).
 *
 * Die Tasten selbst wertet resources/js/tastatur.js aus. PHP markiert nur die Knöpfe, die eine Taste
 * auslösen soll, mit data-fundus-taste. So bleibt jede Taste ein ganz normaler Klick auf einen
 * sichtbaren Knopf: Rechte, ausgegraute Knöpfe und Bestätigungsfragen gelten genauso wie mit der Maus.
 *
 * Bewusst nicht Filaments keyBindings(): Die feuern teils auch in Eingabefeldern (x-mousetrap.global),
 * und ein abgebautes Fenster löst die Taste für die ganze Seite (Mousetrap::unbind).
 */
final class Tastatur
{
    /**
     * Rollen eines Knopfs und die Taste dazu (für aria-keyshortcuts, WCAG 4.1.2).
     * Gleiche Liste in resources/js/tastatur.js und in der Tastenübersicht (teile/tastenhilfe).
     */
    public const array TASTEN = [
        'vorige' => 'ArrowLeft',
        'naechste' => 'ArrowRight',
        'oeffnen' => 'Enter',
        'neu' => 'N',
        // „… und nächste“ im Fenster: Strg+Enter löst diesen Hauptschritt aus statt nur zu speichern
        'weiter' => 'Control+Enter',
    ];

    /**
     * Knöpfe „… anlegen“ oben in Listen: Taste N. Nur diese Namen, weil sie in Fundus immer das
     * Neuanlegen in einer Liste meinen; Knöpfe auf Detailseiten heißen anders (gremiumAnlegen …).
     */
    public const array NEU = ['anlegen', 'erfassen', 'neu', 'neuesMitglied'];

    public static function registrieren(): void
    {
        Action::configureUsing(function (Action $action): void {
            if (in_array($action->getName(), self::NEU, true)) {
                self::markieren($action, 'neu');
            }
        });
    }

    /** Knopf für eine Taste markieren; die Taste klickt ihn dann (nur wenn sichtbar und nicht ausgegraut) */
    public static function markieren(Action $action, string $rolle): Action
    {
        return $action->extraAttributes([
            'data-fundus-taste' => $rolle,
            'aria-keyshortcuts' => self::TASTEN[$rolle] ?? null,
        ], merge: true);
    }
}
