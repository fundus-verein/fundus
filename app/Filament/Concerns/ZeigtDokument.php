<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Dialogbreite;
use App\Filament\Dokumentvorschau;
use Filament\Actions\Action;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

/**
 * Ein Dokument im Fundus-Betrachter über der aktuellen Seite ansehen (4.12.2026, Befund B1): dieselbe Vorschau wie
 * unter Dokumente › Ansehen (PDF, Bild, E-Mail lesbar, Kontoauszug, E-Rechnung), statt die rohe Datei in einem neuen Tab
 * zu öffnen. Dort kam eine .eml oder XML nur als Download, und der Zusammenhang (Antrag, Nachricht, Beleg) war weg.
 *
 * Aufruf aus einer Aktion: $this->dokumentZeigen($id); aus Blade: <a … {{ Dokumentvorschau::klick($id) }}>. Sichtbar ist
 * nur, was die Person nach Dokumentklasse sehen darf (Dokumentvorschau::eintrag); die Datei prüft DokumentHerunterladen
 * noch einmal. Die Seite muss Livewire-Aktionen haben (jede Filament-Seite hat sie).
 *
 * Aus einem offenen Fenster heraus (Link im Inhalt eines Dialogs) sucht Filament die Aktion unter den Aktionen dieses
 * Fensters: Der Dialog meldet sie darum mit ->registerModalActions([$this->dokumentFensterAction()]) an.
 */
trait ZeigtDokument
{
    /**
     * @param  bool  $ueberDemDialog  true: über einem offenen Dialog, der danach weiter offen ist (der Dialog muss die
     *                                Aktion anmelden, siehe oben); false: aus einer Listenaktion ohne eigenen Dialog
     */
    public function dokumentZeigen(int $dokumentId, bool $ueberDemDialog = true): void
    {
        $ueberDemDialog
            ? $this->mountAction('dokumentFenster', ['dokument' => $dokumentId])
            : $this->replaceMountedAction('dokumentFenster', ['dokument' => $dokumentId]);
    }

    public function dokumentFensterAction(): Action
    {
        $eintrag = fn (array $arguments): ?\stdClass => Dokumentvorschau::eintrag((int) ($arguments['dokument'] ?? 0));

        return Action::make('dokumentFenster')
            ->modalHeading(fn (array $arguments): string => ($d = $eintrag($arguments)) === null ? 'Dokument'
                : ($d->belegnummer !== null ? 'Beleg '.$d->belegnummer.' · ' : '').$d->titel)
            ->modalWidth(Dialogbreite::BREIT)
            ->modalAutofocus(false)
            ->modalContent(function (array $arguments) use ($eintrag): View|HtmlString {
                $d = $eintrag($arguments);

                return $d === null
                    ? new HtmlString('<p>Dieses Dokument gibt es nicht oder es ist nicht sichtbar.</p>')
                    : view('filament.teile.dokument-vorschau', Dokumentvorschau::daten((int) $d->id, (int) $d->version_id, $d->mime, Dokumentvorschau::OHNE_VORSCHAU));
            })
            ->modalSubmitAction(false)->modalCancelActionLabel('Schließen')
            ->extraModalFooterActions(fn (array $arguments): array => ($d = $eintrag($arguments)) === null ? [] : Dokumentvorschau::fussknoepfe($d));
    }
}
