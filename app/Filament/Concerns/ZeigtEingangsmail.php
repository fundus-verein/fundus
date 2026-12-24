<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Dialogbreite;
use App\Kommunikation\Korrespondenz;
use App\Postfach\Mailinhalt;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Eine Mail aus dem Vereinspostfach in Fundus ansehen (Fachkonzept 11.6, 21.11.2026), gesichert
 * wie in App\Postfach\Mailansicht beschrieben: Kopf, Zustellbericht und Original bei Rückläufern, Anhänge,
 * Text und HTML im sandbox-Rahmen. Der Dialog hat eine feste Größe; nur der Mailtext rollt in seinem Rahmen.
 */
trait ZeigtEingangsmail
{
    /**
     * Je Anfrage einmal lesen: Überschrift, Inhalt und Knöpfe fragen dieselben Daten ab.
     *
     * @var array<int, ?array{mail: \stdClass, inhalt: Mailinhalt, nachricht: ?\stdClass, abgelegt: array<string, int>}>
     */
    private array $eingangsmailGelesen = [];

    public function eingangsmailAnsehenAction(): Action
    {
        return $this->eingangsmailFenster(Action::make('eingangsmailAnsehen'), fn (array $arguments): int => (int) ($arguments['id'] ?? 0))
            ->extraModalFooterActions(fn (array $arguments): array => $this->eingangsmailKnoepfe($this->eingangsmailDaten($arguments)));
    }

    /**
     * Das Fenster selbst, für eine Mail, deren Nummer $id liefert. Die Liste im Maileingang nimmt es als Fenster ihrer
     * Zeile, damit ←/→ darin blättern (Blaettern, 28.11.2026); andere Seiten öffnen es mit Argument „id“.
     */
    protected function eingangsmailFenster(Action $action, \Closure $id): Action
    {
        return $action->label('Ansehen')->icon('heroicon-o-eye')->iconButton()->color('gray')
            ->modalHeading(fn (Action $action): string => (string) ($this->eingangsmailDaten(['id' => $action->evaluate($id)])['inhalt']->kopf['Betreff'] ?? 'E-Mail'))
            ->modalWidth(Dialogbreite::BREIT)
            ->modalContent(fn (Action $action) => view('filament.teile.eingangsmail-ansicht', [
                'daten' => $this->eingangsmailDaten(['id' => $action->evaluate($id)]), 'id' => (int) $action->evaluate($id)]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Schließen');
    }

    /**
     * Zusätzliche Knöpfe im Dialog; ZeigtKorrespondenz ergänzt den Weg zurück zur gesendeten Nachricht.
     *
     * @param  ?array{mail: \stdClass, inhalt: Mailinhalt, nachricht: ?\stdClass, abgelegt: array<string, int>}  $daten
     * @return list<Action>
     */
    protected function eingangsmailKnoepfe(?array $daten): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return ?array{mail: \stdClass, inhalt: Mailinhalt, nachricht: ?\stdClass, abgelegt: array<string, int>}
     */
    private function eingangsmailDaten(array $arguments): ?array
    {
        $id = (int) ($arguments['id'] ?? 0);
        try {
            return $this->eingangsmailGelesen[$id] ??= app(Korrespondenz::class)->eingangsmail($id, (int) auth()->id());
        } catch (\DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return null;
        }
    }
}
