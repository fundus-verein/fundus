<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Begruendungsfeld;
use App\Kassenbuch\Sammelueberweisungen;
use App\Protokoll\Erfassung;
use App\Protokoll\Zugriffe;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Knöpfe für die Überweisungsdatei, in Auslagen und Rückzahlungen gleich (Fachkonzept 10.13, 7.10); sie enthält auch Förder-Auszahlungen (13.7). */
final class Ueberweisungsaktionen
{
    /** @return list<Action> */
    public static function aktionen(): array
    {
        $dienst = fn (): Sammelueberweisungen => app(Sammelueberweisungen::class);

        return [
            Action::make('ueberweisungsdatei')->label('Überweisungsdatei')->icon('heroicon-o-arrow-down-tray')->color('gray')->recht(Recht::KassenbuchBuchen)
                ->visible(fn (): bool => $dienst()->offene() !== [])
                ->modalDescription('SEPA-Datei (pain.001) mit freigegebenen Auslagen, Rückzahlungen und Förder-Auszahlungen zum Hochladen im Online-Banking. Jede Auszahlung steht höchstens in einer Datei; nach der Überweisung bitte wie gewohnt den Kontoumsatz zuordnen.')
                ->schema([CheckboxList::make('auszahlungen')->label('Auszahlungen')->required()->bulkToggleable()->options(fn (): array => array_map(fn (array $z): string => $z['text'], $dienst()->offene()))])
                ->modalSubmitActionLabel('Erzeugen')
                ->action(function (array $data) use ($dienst): ?StreamedResponse {
                    try {
                        $datei = $dienst()->erzeugen(array_values(array_map(strval(...), (array) $data['auszahlungen'])));
                    } catch (\DomainException $e) {
                        Notification::make()->danger()->title('Nicht möglich')->body($e->getMessage())->send();

                        return null;
                    }
                    Zugriffe::export((int) auth()->id(), 'Überweisungsdatei '.$datei['name'], null, count((array) $data['auszahlungen']), 'Auszahlung');

                    return response()->streamDownload(function () use ($datei): void {
                        echo $datei['xml'];
                    }, $datei['name'], ['Content-Type' => 'application/xml']);
                }),
            // Erzeugte und verworfene Dateien mit Person und Grund; bisher nur in der Datenbank (Abgleich „Daten ohne Anzeige“)
            Action::make('ueberweisungsdateien')->label('Erzeugte Dateien')->icon('heroicon-o-document-text')->color('gray')->recht(Recht::KassenbuchBuchen)
                ->visible(fn (): bool => $dienst()->verlauf(1) !== [])
                ->modalHeading('Überweisungsdateien')->modalSubmitAction(false)->modalCancelActionLabel('Schließen')
                ->modalContent(fn (): HtmlString => self::verlauf($dienst()->verlauf())),
            Action::make('dateiVerwerfen')->label('Datei verwerfen …')->icon('heroicon-o-x-mark')->color('gray')->recht(Recht::KassenbuchBuchen)
                ->visible(fn (): bool => $dienst()->dateien() !== [])
                ->modalDescription('Nur, wenn die Datei nicht bei der Bank eingereicht wurde. Danach lassen sich ihre Auszahlungen neu aufnehmen.')
                ->schema([Select::make('datei')->label('Datei')->required()->options(fn (): array => $dienst()->dateien()), Begruendungsfeld::grund()])
                ->action(function (array $data) use ($dienst): void {
                    try {
                        $dienst()->verwerfen((int) $data['datei'], (string) $data['grund']);
                        Notification::make()->success()->title('Verworfen')->send();
                    } catch (\DomainException $e) {
                        Notification::make()->danger()->title('Nicht möglich')->body($e->getMessage())->send();
                    }
                }),
        ];
    }

    /** @param  list<\stdClass>  $dateien */
    private static function verlauf(array $dateien): HtmlString
    {
        $zeilen = '';
        foreach ($dateien as $d) {
            $stand = $d->verworfen_am === null ? 'gilt' : 'verworfen';
            $vermerk = implode(' · ', array_filter([
                Erfassung::vermerk('erzeugt', $d->erzeugt_von, $d->erzeugt_am, uhrzeit: true),
                $d->verworfen_am === null ? null : Erfassung::vermerk('verworfen', $d->verworfen_von, $d->verworfen_am, $d->verwerfungsgrund, uhrzeit: true),
            ]));
            $zeilen .= '<tr><td style="padding: .2rem .5rem .2rem 0;">'.e((string) $d->nachricht_id).'</td>'
                .'<td style="padding: .2rem .5rem; text-align: right;">'.(int) $d->anzahl.'</td>'
                .'<td style="padding: .2rem .5rem; text-align: right;">'.e(Anzeige::euro((string) $d->summe)).'</td>'
                .'<td style="padding: .2rem .5rem;">'.$stand.'</td>'
                .'<td style="padding: .2rem 0 .2rem .5rem;">'.e($vermerk).'</td></tr>';
        }

        return new HtmlString('<table class="text-sm" style="width: 100%;"><thead><tr style="text-align: left; opacity: .7;"><th>Datei</th><th style="text-align: right;">Anzahl</th>'
            .'<th style="text-align: right;">Summe</th><th>Stand</th><th>Wer und wann</th></tr></thead><tbody>'.$zeilen.'</tbody></table>');
    }
}
