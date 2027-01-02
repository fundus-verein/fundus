<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Dialogbreite;
use App\Filament\Dokumentvorschau;
use App\Filament\Seiten\Kassenbuch\Auszugsfelder;
use App\Kassenbuch\PdfKontoauszuege;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;

/**
 * Der Dialog „Kontoauszug prüfen“ für PDF-Auszüge der Bank (Fachkonzept 10.7), einen nach dem anderen: nach dem Hochladen
 * unter Kontoumsätze und für schon abgelegte PDFs in der Dokumentliste, auch wenn sie längst Beleg sind. Die Seite
 * braucht regelnBeachten() (MeldetRegelverstoesse) und eine Tabelle.
 */
trait PrueftPdfAuszuege
{
    /**
     * Einen PDF-Kontoauszug prüfen und speichern (10.7): links die PDF, rechts die erkannten Angaben. Bei
     * mehreren folgt danach der nächste. Wer abbricht, findet die übrigen unter Dokumente als offen und macht dort weiter.
     */
    public function auszugPruefenAction(): Action
    {
        $eintrag = fn (array $arguments): ?\stdClass => Dokumentvorschau::eintrag((int) ($arguments['dokument'] ?? 0));

        return Action::make('auszugPruefen')
            ->recht(Recht::KassenbuchBuchen)
            ->modalHeading(fn (array $arguments): string => 'Kontoauszug prüfen: '.($eintrag($arguments)->titel ?? 'Dokument'))
            ->modalDescription(fn (array $arguments): string => 'Bitte die Angaben mit der PDF vergleichen; nach dem Speichern sind sie unveränderlich.'
                .(($rest = count((array) ($arguments['rest'] ?? []))) === 0 ? '' : ($rest === 1 ? ' Danach folgt noch 1 Auszug.' : " Danach folgen noch {$rest} Auszüge."))
                .' „Später“ lässt den Auszug unter Dokumente offen.')
            ->modalWidth(Dialogbreite::BREIT)->modalSubmitActionLabel('Speichern')->modalCancelActionLabel('Später')
            ->schema(fn (array $arguments): array => ($d = $eintrag($arguments)) === null ? [] : [
                Grid::make(['default' => 1, 'lg' => 9])->columnSpanFull()->schema([
                    View::make('filament.teile.dokument-vorschau')->columnSpan(['lg' => 5])
                        ->viewData(Dokumentvorschau::daten((int) $d->id, (int) $d->version_id, $d->mime, Dokumentvorschau::OHNE_VORSCHAU)),
                    Grid::make(['default' => 1, 'md' => 2])->columnSpan(['lg' => 4])->schema(Auszugsfelder::felder()),
                ]),
            ])
            ->vorbelegen(fn (array $arguments): array => ($d = $eintrag($arguments)) === null ? [] : Auszugsfelder::werte((int) $d->id))
            ->action(function (array $data, array $arguments) use ($eintrag): void {
                $d = $eintrag($arguments) ?? abort(404);
                $angaben = Auszugsfelder::angaben($data);
                // Den Titel, den Fundus beim Hochladen vergab, mit den geprüften Angaben erneuern; einen eigenen nicht anfassen
                $vonFundus = preg_match('/^Kontoauszug .*\(PDF\)$/u', (string) $d->titel) === 1;
                if (! $this->regelnBeachten(fn () => app(PdfKontoauszuege::class)->speichern((int) $d->id, ...$angaben, titelSetzen: $vonFundus))) {
                    return;
                }
                Auszugsfelder::melden($angaben);
                $this->flushCachedTableRecords();
                $rest = array_values(array_map(intval(...), (array) ($arguments['rest'] ?? [])));
                if ($rest !== []) {
                    $this->auszuegePruefen($rest);
                }
            });
    }

    /**
     * Den Prüfdialog für das erste Dokument öffnen, die übrigen folgen nach dem Speichern.
     *
     * @param  non-empty-list<int>  $dokumente
     */
    protected function auszuegePruefen(array $dokumente): void
    {
        // Das Dokument steht auch im Kontext: Filament vergleicht nach dem Speichern nur Name und Kontext und hielte den
        // nächsten Auszug sonst für denselben Dialog und schlösse ihn
        $this->replaceMountedAction('auszugPruefen', ['dokument' => $dokumente[0], 'rest' => array_slice($dokumente, 1)], ['dokument' => $dokumente[0]]);
    }
}
