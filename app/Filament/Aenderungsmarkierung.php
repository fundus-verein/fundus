<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;

/**
 * Geänderte Felder in Dialogen blau hinterlegen (18.11.2026).
 *
 * Zwei Teile, damit es für jede Maske ohne eigenes Zutun gilt:
 *
 *  1. Hier (PHP): Jedes Formularfeld bekommt an seinem äußeren Rahmen (.fi-fo-field) das
 *     Attribut  data-fu-pfad="mountedActions.0.data.vorname", also den Pfad, unter dem Livewire
 *     den Wert des Felds führt. Ohne diesen Pfad müsste der Browser aus jeder Feldart (Textfeld,
 *     Auswahl, Schalter, Datum …) den Wert anders herauslesen.
 *  2. resources/views/filament/teile/geaendert.blade.php (Browser, hier als Render-Hook eingehängt): merkt sich beim Öffnen eines
 *     Dialogs den Wert jedes Felds und vergleicht nach jeder Eingabe. Weicht er ab, bekommt der
 *     Rahmen die Klasse  fu-geaendert  (dezentes Blau). Wer den alten Wert wiederherstellt, verliert die
 *     Markierung wieder. Gespeichert wird nichts; es ist reine Anzeige.
 *  3. Rückfrage vor dem Verwerfen (30.11.2026): Schließt man einen Dialog mit markierten Feldern
 *     (Klick daneben, X, „Abbrechen“, Esc) oder verlässt die Seite, fragt das Skript nach. Damit es
 *     „Abbrechen“ erkennt, trägt dieser Knopf hier das Attribut  data-fu-schliessen.
 *
 * Abschalten für einen einzelnen Dialog (z. B. reine Auswahl ohne Ändern):
 *   ->extraModalWindowAttributes(['data-fu-ohne-markierung' => true])
 *
 * Wichtig: Eigene Rahmenattribute (extraFieldWrapperAttributes) nur mit  merge: true  setzen, sonst
 * überschreiben sie das Attribut von hier (Test: AenderungsmarkierungTest).
 */
final class Aenderungsmarkierung
{
    public const ATTRIBUT = 'data-fu-pfad';

    public const KLASSE = 'fu-geaendert';

    /** Attribut an „Abbrechen“/„Schließen“ im Dialog (Rückfrage vor dem Verwerfen) */
    public const SCHLIESSEN = 'data-fu-schliessen';

    public static function registrieren(): void
    {
        Field::configureUsing(fn (Field $field): Field => $field->extraFieldWrapperAttributes(
            fn (Field $component): array => [self::ATTRIBUT => e($component->getStatePath())],
            merge: true,
        ));

        // „Abbrechen“/„Schließen“ unten im Dialog erkennbar machen: Das Skript fragt vor dem Verwerfen geänderter Felder
        // (30.11.2026). Filament schreibt den Namen der Aktion nicht ins HTML.
        Action::configureUsing(function (Action $action): void {
            if ($action->getName() === 'cancel') {
                $action->extraAttributes([self::SCHLIESSEN => true], merge: true);
            }
        });

        // Stil und Skript ans Ende jeder Seite der Oberfläche
        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            fn (): string => view('filament.teile.geaendert')->render(),
        );
    }
}
