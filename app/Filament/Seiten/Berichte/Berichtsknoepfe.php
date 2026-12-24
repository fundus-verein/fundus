<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Berichte;

use App\Berichte\Bericht;
use App\Berichte\Berichtsausgabe;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Knöpfe „PDF“, „Excel“ und „ODS“ für die Seiten im Bereich Berichte (Fachkonzept 10.14, 18.3). Jede erzeugte Datei
 * steht im Exportprotokoll (bericht_export) mit Prüfsumme.
 */
trait Berichtsknoepfe
{
    /** Der Bericht, wie er gerade angezeigt wird */
    abstract protected function bericht(): Bericht;

    protected function heute(): string
    {
        return now()->toDateString();
    }

    protected function ausgabeKnoepfe(Recht $recht): ActionGroup
    {
        return ActionGroup::make([
            Action::make('pdf')->label('PDF')->icon('heroicon-o-document')->recht($recht)
                ->action(fn (): ?StreamedResponse => $this->herunterladen('pdf')),
            Action::make('xlsx')->label('Excel (XLSX)')->icon('heroicon-o-table-cells')->recht($recht)
                ->action(fn (): ?StreamedResponse => $this->herunterladen('xlsx')),
            Action::make('ods')->label('OpenDocument (ODS)')->icon('heroicon-o-table-cells')->recht($recht)
                ->action(fn (): ?StreamedResponse => $this->herunterladen('ods')),
        ])->label('Herunterladen')->icon('heroicon-o-arrow-down-tray')->button()->color('gray');
    }

    protected function herunterladen(string $format): ?StreamedResponse
    {
        $ausgabe = app(Berichtsausgabe::class);
        try {
            $bericht = $this->bericht();
            $inhalt = $format === 'pdf' ? $ausgabe->pdf($bericht, $this->heute()) : $ausgabe->tabelle($bericht, $format, $this->heute());
        } catch (\DomainException|\RuntimeException $e) {
            Notification::make()->danger()->title('Der Bericht ließ sich nicht erzeugen')->body($e->getMessage())->send();

            return null;
        }
        $name = $bericht->dateiname().'.'.$format;
        $ausgabe->protokollieren($bericht->art, $bericht->zeitraum, $format, $name, $inhalt);

        return response()->streamDownload(function () use ($inhalt): void {
            echo $inhalt;
        }, $name, ['Content-Type' => match ($format) {
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => 'application/vnd.oasis.opendocument.spreadsheet',
        }]);
    }
}
