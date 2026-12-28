<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Begruendungsfeld;
use App\Filament\Dialogbreite;
use App\Kommunikation\Briefnachsendung;
use App\Kommunikation\Korrespondenz;
use App\Postfach\Mailinhalt;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;

/**
 * Mails ansehen (Fachkonzept 11.3, 11.6; 21.11.2026): eine gesendete Nachricht von Fundus und
 * eine Mail aus dem Vereinspostfach, jeweils in einem Dialog fester Größe. Der Mailtext steht in einem
 * Rahmen mit eigener Bildlaufleiste, der Dialog selbst rollt nicht (UI-Leitbild 14"-Laptop).
 *
 * Die Seite braucht ZeigtPdf (Brief als PDF) und gibt mit korrespondenzPartner() an, zu welchem Partner
 * gesendete Nachrichten gehören dürfen. Eine hinausgegangene E-Mail lässt sich von hier als Brief nachsenden
 * (Briefnachsendung, 10.12.2026). Seiten ohne Partner (Maileingang) nehmen nur ZeigtEingangsmail.
 */
trait ZeigtKorrespondenz
{
    use ZeigtDokument;
    use ZeigtEingangsmail;

    /**
     * Je Anfrage einmal lesen (wie ZeigtEingangsmail).
     *
     * @var array<int, ?array{nachricht: \stdClass, bearbeitungen: list<\stdClass>, ruecknahmen: list<\stdClass>, ereignisse: list<\stdClass>, anlagen: list<\stdClass>, ruecklaeufer: list<int>, html: ?string}>
     */
    private array $nachrichtGelesen = [];

    /** Der Partner, dessen Nachrichten diese Seite zeigen darf */
    abstract protected function korrespondenzPartner(): int;

    /**
     * Zu welchem Partner die Nachricht gehören muss, damit diese Seite sie zeigt. Auf der Partneransicht der Partner
     * der Seite; der Postausgang zeigt Nachrichten aller Partner und nennt hier den Partner der Nachricht selbst, auch
     * keinen (Weiterleitung an Benutzer oder freie Adresse, Kontaktantwort).
     */
    protected function nachrichtPartner(int $nachrichtId): ?int
    {
        return $this->korrespondenzPartner();
    }

    /** @return ?array{nachricht: \stdClass, bearbeitungen: list<\stdClass>, ruecknahmen: list<\stdClass>, ereignisse: list<\stdClass>, anlagen: list<\stdClass>, ruecklaeufer: list<int>, html: ?string} */
    protected function nachrichtDaten(int $id): ?array
    {
        return $this->nachrichtGelesen[$id] ??= app(Korrespondenz::class)->nachricht($id, $this->nachrichtPartner($id), (int) auth()->id());
    }

    public function nachrichtAnsehenAction(): Action
    {
        $daten = fn (array $arguments): ?array => $this->nachrichtDaten((int) ($arguments['id'] ?? 0));

        return Action::make('nachrichtAnsehen')->label('Ansehen')->icon('heroicon-o-eye')->iconButton()->color('gray')
            ->modalHeading(fn (array $arguments): string => (string) ($daten($arguments)['nachricht']->betreff ?? 'Nachricht'))
            ->modalWidth(Dialogbreite::BREIT)
            ->modalContent(fn (array $arguments) => view('filament.teile.nachricht-ansicht', ['daten' => $daten($arguments)]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Schließen')
            // Anhänge öffnen über dem Fenster im Fundus-Betrachter (ZeigtDokument); ein Fenster in einem Fenster muss Filament
            // als Aktion dieses Fensters kennen
            ->registerModalActions([$this->dokumentFensterAction()])
            ->extraModalFooterActions(fn (array $arguments): array => $this->nachrichtKnoepfe($daten($arguments)));
    }

    /**
     * Knöpfe im Fenster einer gesendeten Nachricht: Brief als PDF und die Rückläufer dazu.
     *
     * @param  ?array{nachricht: \stdClass, bearbeitungen: list<\stdClass>, ruecknahmen: list<\stdClass>, ereignisse: list<\stdClass>, anlagen: list<\stdClass>, ruecklaeufer: list<int>, html: ?string}  $d
     * @return list<Action>
     */
    protected function nachrichtKnoepfe(?array $d): array
    {
        if ($d === null) {
            return [];
        }
        $knoepfe = [];
        if ($d['nachricht']->kanal === 'brief' && $d['nachricht']->inhalt_satz !== null) {
            $knoepfe[] = Action::make('briefPdf')->label('Brief als PDF')->icon('heroicon-o-document-text')->color('gray')
                ->action(function () use ($d): void {
                    try {
                        $id = (int) $d['nachricht']->id;
                        $this->pdfZeigen(app(Korrespondenz::class)->briefPdf($id, (int) $this->nachrichtPartner($id)),
                            'Brief: '.$d['nachricht']->betreff, 'brief-'.$id.'.pdf');
                    } catch (\DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                });
        }
        // Gesendete E-Mail noch einmal als Brief (10.12.2026); der Dialog nennt Anschrift oder Hindernis
        $nachsendung = app(Briefnachsendung::class);
        if ($d['nachricht']->kanal === 'email' && $nachsendung->darf((int) auth()->id()) && $nachsendung->inFrage((int) $d['nachricht']->id)) {
            $knoepfe[] = Action::make('alsBriefNachsenden')->label('Als Brief nachsenden …')->icon('heroicon-o-envelope')->color('gray')
                ->recht(Recht::NachrichtSchreiben)
                ->action(fn () => $this->replaceMountedAction('briefNachsenden', ['id' => (int) $d['nachricht']->id]));
        }
        foreach ($d['ruecklaeufer'] as $i => $mailId) {
            $knoepfe[] = Action::make('ruecklaeufer'.$i)->label(count($d['ruecklaeufer']) > 1 ? 'Rückläufer '.($i + 1).' ansehen' : 'Rückläufer ansehen')
                ->icon('heroicon-o-exclamation-triangle')->color('danger')
                ->action(fn () => $this->replaceMountedAction('eingangsmailAnsehen', ['id' => $mailId]));
        }

        return $knoepfe;
    }

    /**
     * Eine gesendete E-Mail als Brief nachsenden (Fachkonzept 11.3; 10.12.2026). Argument: id. Der Brief liegt danach
     * im Ausgang und geht nach der Freigabe in den Briefstapel; die E-Mail bleibt, wie sie ist.
     */
    public function briefNachsendenAction(): Action
    {
        $moeglich = function (array $arguments): ?array {
            $id = (int) ($arguments['id'] ?? 0);

            return $this->nachrichtDaten($id) === null ? null : app(Briefnachsendung::class)->moeglich($id);
        };

        return Action::make('briefNachsenden')->label('Als Brief nachsenden')->recht(Recht::NachrichtSchreiben)
            ->modalHeading('Als Brief nachsenden')
            ->modalWidth(Dialogbreite::NORMAL)
            ->schema(fn (array $arguments): array => ($m = $moeglich($arguments)) === null ? [Text::make('Die Nachricht gibt es nicht oder sie gehört nicht hierher.')] : array_values(array_filter([
                $m['hindernis'] !== null ? Text::make($m['hindernis'])->color('danger')
                    : Text::make('Der Brief geht an: '.str_replace("\n", ', ', (string) $m['ziel']).'. Er entsteht neu aus der Briefvorlage (ein bearbeiteter Text bleibt), PDF-Anhänge gehen mit. Er liegt danach im Ausgang; die E-Mail bleibt unverändert.'),
                $m['schon'] === [] ? null : Text::make('Schon als Brief nachgesandt am '.implode(', ', $m['schon']).'.')->color('warning'),
                $m['hindernis'] !== null ? null : Checkbox::make('hinweis')->label('Hinweis auf die E-Mail über der Anrede')
                    // Bei einer unzustellbaren Mail wusste die Person nichts davon; sonst hat sie sie vermutlich gelesen
                    ->default($m['unzustellbar'])
                    ->hintIcon('heroicon-o-information-circle', 'Text: Vereinsparameter „Hinweis im nachgesandten Brief“ (Einstellungen › Texte › Briefe).'),
                $m['hindernis'] !== null ? null : Begruendungsfeld::kommentar(),
            ])))
            // Ohne Hindernis „In den Ausgang legen“, sonst nur Schließen
            ->modalSubmitAction(function (Action $action, array $arguments) use ($moeglich): Action|false {
                $m = $moeglich($arguments);

                return $m !== null && $m['hindernis'] === null ? $action->label('In den Ausgang legen') : false;
            })
            ->action(function (array $data, array $arguments): void {
                $id = (int) ($arguments['id'] ?? 0);
                if ($this->nachrichtDaten($id) === null) {
                    return;
                }
                try {
                    app(Briefnachsendung::class)->nachsenden((int) auth()->id(), $id, (bool) ($data['hinweis'] ?? false), $data['kommentar'] ?? null);
                    Notification::make()->success()->title('Brief liegt im Ausgang')->body('Nach der Freigabe kommt er in den nächsten Briefstapel.')->send();
                } catch (\DomainException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                }
            });
    }

    /** Eine Systemmail an den Partner ansehen (23.11.2026, Backlog 17). Argument: id */
    public function systemmailAnsehenAction(): Action
    {
        $daten = fn (array $arguments): ?array => app(Korrespondenz::class)->systemmail((int) ($arguments['id'] ?? 0), $this->korrespondenzPartner());

        return Action::make('systemmailAnsehen')->label('Ansehen')->icon('heroicon-o-eye')->iconButton()->color('gray')
            ->modalHeading(fn (array $arguments): string => (string) ($daten($arguments)['mail']->betreff ?? 'Systemmail'))
            ->modalWidth(Dialogbreite::BREIT)
            ->modalContent(fn (array $arguments) => view('filament.teile.systemmail-ansicht', ['daten' => $daten($arguments)]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Schließen');
    }

    /**
     * Vom Rückläufer zurück zur eigenen Nachricht, wenn sie zum Partner dieser Seite gehört.
     *
     * @param  ?array{mail: \stdClass, inhalt: Mailinhalt, nachricht: ?\stdClass, abgelegt: array<string, int>}  $daten
     * @return list<Action>
     */
    protected function eingangsmailKnoepfe(?array $daten): array
    {
        $nachricht = $daten['nachricht'] ?? null;
        if ($nachricht === null || ($nachricht->partner_id === null ? null : (int) $nachricht->partner_id) !== $this->nachrichtPartner((int) $nachricht->id)) {
            return [];
        }

        return [Action::make('zurNachricht')->label('Gesendete Nachricht ansehen')->icon('heroicon-o-arrow-uturn-left')->color('gray')
            ->action(fn () => $this->replaceMountedAction('nachrichtAnsehen', ['id' => (int) $nachricht->id]))];
    }
}
