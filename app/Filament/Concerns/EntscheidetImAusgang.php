<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Dialogbreite;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Freigaberuecknahme;
use App\Kommunikation\Nachrichtbearbeitung;
use App\Kommunikation\Vorlagen;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Wartende Nachrichten bearbeiten, freigeben und verwerfen (Fachkonzept 11.3), in der Zeile und unten im Fenster
 * „Ansehen“. Ausgang und Postausgang nutzen dieselben Knöpfe mit denselben Regeln (28.12.2026): Wer im Postausgang eine
 * wartende Nachricht sieht, muss dafür nicht erst in den Ausgang wechseln. Dazu „Freigabe zurücknehmen“ für Briefe,
 * die noch nicht gedruckt sind.
 *
 * Die Seite braucht dazu Blaettern, SchreibtNachrichten, ZeigtMailvorschau, ZeigtPdf und MeldetRegelverstoesse.
 */
trait EntscheidetImAusgang
{
    /**
     * Die wartende Nachricht zu einer Zeile dieser Liste, wie Ausgang::offen sie liefert, oder null, wenn sie nicht
     * (mehr) im Ausgang liegt.
     *
     * @return array<string, mixed>|null
     */
    abstract protected function wartendeNachricht(mixed $zeile): ?array;

    /** Nach jeder Änderung: Liste und Zwischenspeicher der Seite neu lesen */
    protected function ausgangGeaendert(): void
    {
        $this->flushCachedTableRecords();
        // Bleibt das Fenster offen, zeichnet Filament nur die Dialoge neu und die Liste dahinter behielte den alten Stand
        $this->forceRender();
        // Hinweis „im Ausgang“ in der Seitenleiste gleich nachzählen (App\Filament\Ausgangshinweis)
        $this->dispatch('ausgang-geaendert');
    }

    /** Stift in der Zeile */
    protected function bearbeitenKnopf(): Action
    {
        return $this->bearbeitenDialog(Action::make('bearbeiten'), fn (mixed $record): ?array => $this->wartendeNachricht($record))->iconButton();
    }

    protected function freigebenKnopf(): Action
    {
        return Action::make('freigeben')->label('Freigeben')->icon('heroicon-o-paper-airplane')->iconButton()
            ->disabled(fn (mixed $record): bool => $this->hindernisImAusgang($this->wartendeNachricht($record), 'freigegeben') !== null)
            ->tooltip(fn (mixed $record): string => $this->hindernisImAusgang($this->wartendeNachricht($record), 'freigegeben') ?? 'Freigeben')
            ->action(fn (mixed $record): bool => $this->nachrichtFreigeben($this->wartendeNachricht($record)));
    }

    protected function verwerfenKnopf(): Action
    {
        return $this->verwerfenDialog(Action::make('verwerfen')->label('Verwerfen'), fn (mixed $record): ?array => $this->wartendeNachricht($record))->iconButton();
    }

    /**
     * Knöpfe unten im Fenster „Ansehen“ für eine wartende Nachricht. Die Zeile kommt aus dem geöffneten Fenster
     * (Blaettern::geoeffneteZeile), damit nach ←/→ die neue gemeint ist.
     *
     * @return array{freigeben: Action, bearbeiten: Action, verwerfen: Action}
     */
    protected function fensterImAusgang(): array
    {
        $offen = fn (mixed $record = null): ?array => $this->wartendeNachricht($this->geoeffneteZeile('ansehen', $record instanceof Model || is_array($record) ? $record : null));

        return [
            // Nach dem Speichern zeigt das Fenster gleich den neuen Text
            'bearbeiten' => $this->bearbeitenDialog(Action::make('fensterBearbeiten'), $offen, fn () => $this->fensterNeuZeigen()),
            'freigeben' => $this->fensterFreigebenKnopf('fensterFreigeben', 'Freigeben')
                ->action(function (Action $action) use ($offen): void {
                    if ($this->nachrichtFreigeben($offen())) {
                        $action->cancelParentActions();
                    }
                }),
            'verwerfen' => $this->verwerfenDialog(Action::make('fensterVerwerfen')->label('Verwerfen …')->outlined(), $offen,
                fn (Action $action) => $action->cancelParentActions()),
        ];
    }

    /** Freigeben-Knopf im Fenster, ausgegraut mit dem Grund; was er tut, sagt der Aufrufer */
    protected function fensterFreigebenKnopf(string $name, string $label): Action
    {
        $grund = fn (mixed $record): ?string => $this->hindernisImAusgang(
            $this->wartendeNachricht($this->geoeffneteZeile('ansehen', $record instanceof Model || is_array($record) ? $record : null)), 'freigegeben');

        return Action::make($name)->label($label)->icon('heroicon-o-paper-airplane')
            ->disabled(fn (mixed $record): bool => $grund($record) !== null)
            ->tooltip(fn (mixed $record): ?string => $grund($record));
    }

    /**
     * Freigabe eines Briefs zurücknehmen (E-57). $nachricht liefert die Nachrichtennummer der Zeile.
     *
     * @param  \Closure(mixed): ?int  $nachricht
     * @param  (\Closure(Action): mixed)|null  $danach
     */
    protected function zuruecknehmenDialog(Action $aktion, \Closure $nachricht, ?\Closure $danach = null): Action
    {
        $moeglich = fn (mixed $record): array => app(Freigaberuecknahme::class)->moeglich((int) Auth::id(), (int) $nachricht($record));

        return $aktion->label('Freigabe zurücknehmen')->icon('heroicon-o-arrow-uturn-left')->color('gray')
            ->disabled(fn (mixed $record): bool => $moeglich($record)['hindernis'] !== null)
            ->tooltip(fn (mixed $record): string => $moeglich($record)['hindernis'] ?? 'Freigabe zurücknehmen: Der Brief liegt dann wieder im Ausgang und lässt sich bearbeiten')
            ->requiresConfirmation()->modalHeading('Freigabe zurücknehmen')
            ->modalDescription(function (mixed $record) use ($moeglich): string {
                $m = $moeglich($record);

                return 'Der Brief liegt danach wieder im Ausgang. Dort lässt er sich bearbeiten, neu freigeben oder verwerfen.'
                    .($m['stapel'] === null ? '' : ' Er liegt schon in einem Briefstapel. '
                        .($m['weitere'] === 0 ? 'Der Stapel gilt dann als ersetzt.' : 'Fundus setzt den Stapel ohne ihn neu; für die übrigen Briefe gilt nur noch die neue Druckdatei.')
                        .' Ist die alte Druckdatei doch schon ausgedruckt, bitte die Blätter vernichten.');
            })
            ->schema([TextInput::make('grund')->label('Grund (freiwillig)')->maxLength(200)])
            ->modalSubmitActionLabel('Freigabe zurücknehmen')
            ->action(function (array $data, Action $action, mixed $record = null) use ($nachricht, $danach): void {
                $id = (int) $nachricht($record);
                if ($this->regelnBeachten(fn () => app(Freigaberuecknahme::class)->zuruecknehmen((int) Auth::id(), $id, $data['grund'] ?? null))) {
                    $this->ausgangGeaendert();
                    Notification::make()->success()->title('Freigabe zurückgenommen')->body('Der Brief liegt wieder im Ausgang.')->send();
                    if ($danach !== null) {
                        $danach($action);
                    }
                }
            });
    }

    /**
     * Das Fenster „Ansehen“ für dieselbe Zeile neu aufbauen: Inhalt und Knöpfe hängen an ihrem Stand. Schließt zugleich
     * den Dialog darüber.
     */
    protected function fensterNeuZeigen(): void
    {
        $schluessel = $this->blaetternGeoeffnet('ansehen');
        if ($schluessel !== null) {
            $this->blaetternOeffnen('ansehen', $schluessel);
        }
    }

    /**
     * @param  \Closure(mixed): ?array<string, mixed>  $offen
     * @param  (\Closure(): mixed)|null  $danach
     */
    private function bearbeitenDialog(Action $aktion, \Closure $offen, ?\Closure $danach = null): Action
    {
        $ausgang = app(Ausgang::class);
        $bearbeitung = app(Nachrichtbearbeitung::class);
        // Bearbeiten darf, wer auch verwerfen darf (Nachrichtbearbeitung::hindernis)
        $grund = fn (mixed $record): ?string => $this->hindernisImAusgang($offen($record), 'verworfen');

        return $aktion->label('Bearbeiten')->icon('heroicon-o-pencil-square')->color('gray')
            ->disabled(fn (mixed $record): bool => $grund($record) !== null)
            ->tooltip(fn (mixed $record): string => $grund($record) ?? 'Bearbeiten')
            ->modalHeading(function (mixed $record) use ($offen): string {
                $z = $offen($record);

                return (Vorlagen::KANAL[$z['kanal'] ?? ''] ?? 'Nachricht').' an '.($z['empfaenger'] ?? '').' bearbeiten';
            })
            ->modalWidth(Dialogbreite::BREIT)
            ->vorbelegen(function (mixed $record) use ($offen, $bearbeitung): array {
                $z = $offen($record);

                return $z === null ? [] : $bearbeitung->entwurf((int) $z['nachricht_id']);
            })
            ->schema([
                Text::make(fn (): string => 'Es ändert sich nur diese eine Nachricht. Empfänger und Anhänge bleiben.'
                    .($ausgang->zweitePersonNoetig() ? ' Wer bearbeitet, gibt danach nicht selbst frei.' : '')),
                ...self::betreffUndText(),
                TextInput::make('grund')->label('Grund der Änderung (freiwillig)')->maxLength(200),
                Hidden::make('stand'),
            ])
            ->modalSubmitActionLabel('Speichern')
            ->extraModalFooterActions(fn (Action $action): array => [self::vorschauKnopf($action)])
            ->registerModalActions([$this->pdfAnsichtAction(), $this->mailAnsichtAction()])
            ->action(function (array $data, array $arguments, Action $action, mixed $record = null) use ($bearbeitung, $offen, $danach): void {
                $z = $offen($record);
                if ($z === null) {
                    Notification::make()->danger()->title('Die Nachricht ist nicht mehr im Ausgang.')->send();

                    return;
                }
                $id = (int) $z['nachricht_id'];
                [$betreff, $text] = [(string) $data['betreff'], (string) $data['text']];
                $this->vorschauZeigen($arguments, $action, function () use ($bearbeitung, $z, $id, $betreff, $text): array {
                    if ($z['kanal'] === 'brief') {
                        return ['pdf' => $bearbeitung->briefVorschau($id, $betreff, $text)];
                    }
                    $v = $bearbeitung->inhalt($id, $betreff, $text);

                    return ['betreff' => $v['betreff'], 'html' => (string) $v['inhalt_html'], 'text' => $v['inhalt_text']];
                });
                if ($this->speichern(fn () => $bearbeitung->speichern((int) Auth::id(), $id, $betreff, $text, (string) ($data['stand'] ?? ''), $data['grund'] ?? null))) {
                    $this->ausgangGeaendert();
                    if ($danach !== null) {
                        $danach();
                    }
                }
            });
    }

    /**
     * @param  \Closure(mixed): ?array<string, mixed>  $offen
     * @param  (\Closure(Action): mixed)|null  $danach
     */
    private function verwerfenDialog(Action $aktion, \Closure $offen, ?\Closure $danach = null): Action
    {
        $grund = fn (mixed $record): ?string => $this->hindernisImAusgang($offen($record), 'verworfen');

        return $aktion->icon('heroicon-o-x-mark')->color('danger')
            ->disabled(fn (mixed $record): bool => $grund($record) !== null)
            ->tooltip(fn (mixed $record): string => $grund($record) ?? 'Verwerfen')
            ->requiresConfirmation()->modalHeading('Nachricht verwerfen')
            ->modalDescription('Die Nachricht geht nie hinaus. Sie bleibt als „verworfen“ im Kommunikationsverlauf der Person.')
            ->schema([TextInput::make('grund')->label('Grund (freiwillig)')->maxLength(200)])
            ->modalSubmitActionLabel('Verwerfen')
            ->action(function (array $data, Action $action, mixed $record = null) use ($offen, $danach): void {
                $z = $offen($record);
                if ($z !== null && $this->ausgangSchritt(fn () => app(Ausgang::class)->verwerfen((int) Auth::id(), [(int) $z['nachricht_id']], $data['grund'] ?? null), 'Verworfen') && $danach !== null) {
                    $danach($action);
                }
            });
    }

    /** @param  array<string, mixed>|null  $offen */
    protected function nachrichtFreigeben(?array $offen): bool
    {
        return $offen !== null && $this->ausgangSchritt(fn () => app(Ausgang::class)->freigeben((int) Auth::id(), [(int) $offen['nachricht_id']]),
            $offen['kanal'] === 'brief' ? 'Freigegeben. Drucken unter „Briefstapel“.' : 'Freigegeben');
    }

    /** @return bool ob es geklappt hat */
    protected function ausgangSchritt(callable $schritt, string $meldung): bool
    {
        if (! $this->regelnBeachten($schritt)) {
            return false;
        }
        $this->ausgangGeaendert();
        Notification::make()->success()->title($meldung)->send();

        return true;
    }

    /**
     * Warum die Person diese Nachricht nicht freigeben bzw. verwerfen darf, oder null. Dieselbe Regel für den Knopf in
     * der Zeile und im Fenster „Ansehen“; der Dienst prüft beim Speichern noch einmal selbst.
     *
     * @param  array<string, mixed>|null  $offen
     */
    protected function hindernisImAusgang(?array $offen, string $ereignis): ?string
    {
        if ($offen === null) {
            return 'Die Nachricht ist nicht mehr im Ausgang.';
        }

        return ($ereignis === 'freigegeben' ? $offen['ueberholt'] : null)
            ?? app(Ausgang::class)->hindernis((int) Auth::id(), (int) $offen['erstellt_von'], $ereignis === 'verworfen' ? 'verworfen' : 'freigegeben',
                bearbeiter: $offen['bearbeiter']);
    }
}
