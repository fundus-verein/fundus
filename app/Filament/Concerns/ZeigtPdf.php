<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Dialogbreite;
use App\Support\Pdf\Vorschau;
use Filament\Actions\Action;

/**
 * PDFs im Browser ansehen statt herunterladen (Wunsch 20.11.2026): Eine Aktion erzeugt das PDF und ruft
 * pdfZeigen(); dann öffnet sich ein großer Dialog mit dem PDF-Betrachter des Browsers, daneben „Herunterladen“
 * und „In neuem Tab öffnen“. Die Seite muss Livewire-Aktionen haben (jede Filament-Seite hat sie).
 */
trait ZeigtPdf
{
    /**
     * @param  bool  $ueberDemDialog  true: das PDF öffnet sich über dem offenen Dialog, der danach weiter offen ist
     *                                (Vorschau beim Schreiben); die aufrufende Aktion hält dann selbst an (halt)
     */
    protected function pdfZeigen(string $pdf, string $titel, string $dateiname, bool $ueberDemDialog = false): void
    {
        $argumente = ['schluessel' => Vorschau::ablegen($pdf, $dateiname, (int) auth()->id()), 'titel' => $titel];
        $ueberDemDialog ? $this->mountAction('pdfAnsicht', $argumente) : $this->replaceMountedAction('pdfAnsicht', $argumente);
    }

    public function pdfAnsichtAction(): Action
    {
        $adresse = fn (array $arguments, bool $herunterladen = false): string => route('filament.verwaltung.pdf.vorschau',
            ['schluessel' => (string) ($arguments['schluessel'] ?? ''), ...($herunterladen ? ['herunterladen' => 1] : [])]);

        return Action::make('pdfAnsicht')
            ->modalHeading(fn (array $arguments): string => (string) ($arguments['titel'] ?? 'PDF'))
            ->modalWidth(Dialogbreite::BREIT)
            ->modalContent(fn (array $arguments) => view('filament.teile.pdf-ansicht', ['adresse' => $adresse($arguments)]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Schließen')
            ->extraModalFooterActions(fn (array $arguments): array => [
                Action::make('pdfHerunterladen')->label('Herunterladen')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->url($adresse($arguments, true)),
                Action::make('pdfTab')->label('In neuem Tab öffnen')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url($adresse($arguments), shouldOpenInNewTab: true),
            ]);
    }
}
