<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Ablehnung;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;

/**
 * Regeln (Vier-Augen, I62, Pflichtgruppen …) prüft der Dienst und zur Sicherheit noch einmal die
 * Datenbank. Beides soll in der Oberfläche als verständliche Meldung ankommen, nicht als Fehlerseite.
 *
 * Kommt die Ablehnung aus einem Dialog, bleibt der Dialog offen und behält alle Eingaben: Man
 * korrigiert den einen Wert und speichert noch einmal, statt alles neu einzugeben (Wunsch
 * 17.11.2026). Technisch: Filament bricht die Aktion bei Halt ab, ohne den Dialog zu schließen.
 */
trait MeldetRegelverstoesse
{
    /** @return bool true, wenn der Schritt geklappt hat */
    protected function regelnBeachten(callable $schritt): bool
    {
        try {
            $schritt();

            return true;
        } catch (\Throwable $e) {
            // Fachliche Ablehnung eines Dienstes oder eine Regel der Datenbank, als lesbarer Satz (Ablehnung)
            $this->nichtMoeglich(Ablehnung::text($e) ?? throw $e);
        }

        return false;
    }

    /**
     * Schritt ausführen und das Ergebnis melden: Ablehnungen wie bei regelnBeachten(), sonst
     * „Gespeichert“ (oder $erfolg; null = keine Meldung). Danach liest die Tabelle ihre Zeilen
     * neu, Filter und Seite bleiben stehen. Stand vorher in gut 40 Seiten als eigene Kopie.
     *
     * @return bool true, wenn der Schritt geklappt hat
     */
    protected function speichern(callable $schritt, ?string $erfolg = 'Gespeichert'): bool
    {
        if (! $this->regelnBeachten($schritt)) {
            return false;
        }
        if ($erfolg !== null) {
            Notification::make()->success()->title($erfolg)->send();
        }
        if (method_exists($this, 'flushCachedTableRecords')) {
            $this->flushCachedTableRecords();
        }

        return true;
    }

    private function nichtMoeglich(string $text): void
    {
        Notification::make()->danger()->title('Nicht möglich')->body($text)->send();

        if ($this->imOffenenDialog()) {
            throw new Halt()->rollBackDatabaseTransaction();
        }
    }

    /** Läuft gerade die Aktion eines Dialogs (Formular oder Rückfrage)? Ohne Dialog gibt es nichts offen zu halten. */
    private function imOffenenDialog(): bool
    {
        return $this->getMountedAction() !== null
            && $this->mountedActionShouldOpenModal();
    }
}
