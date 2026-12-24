<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Kassenbuch\Bankabruf;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * Knopf „Umsätze abrufen“ mit Fortschritt (Fachkonzept 10.7, 8.12.2026): in den Kontoumsätzen und auf der
 * Startseite in der Kachel „Kontenstände“ (11.12.2026), ohne Rückfrage. Der Knopf legt nur eine Anforderung für den Bank-Container ab (App\Kassenbuch\Bankabruf); die Seite
 * fragt danach per wire:poll, ob er fertig ist, holt die Dateien sofort ab und meldet das Ergebnis.
 * Die Seite bindet bankabrufStand() in ihren Inhalt ein, sonst läuft kein wire:poll.
 */
trait RuftBankAb
{
    /** Zeitpunkt des Knopfdrucks, solange die Seite auf das Ergebnis wartet (wire:poll); sonst null */
    public ?string $bankabrufSeit = null;

    /** Nur sichtbar mit eingerichtetem Bank-Container; ohne Recht „Kassenbuch buchen“ ausgegraut */
    protected function bankabrufAktion(): Action
    {
        // Ohne Rückfrage (11.12.2026): Der Knopf legt nur eine Anforderung ab und ändert nichts. Was sonst im
        // Dialog stand, steht im Tooltip; die Bitte um Freigabe in der TAN-App zeigt die Fortschrittszeile.
        return Action::make('umsaetzeAbrufen')->label('Umsätze abrufen')->icon('heroicon-o-arrow-path')
            ->recht(Recht::KassenbuchBuchen, 'Fundus fragt die Bank nach den Umsätzen der letzten '
                .app(Vereinsparameter::class)->wert('kassenbuch.bankabruf_tage', now()->toDateString()).' Tage. Schon eingelesene werden übersprungen. '
                .'Verlangt die Bank eine Freigabe, kommt sie in die TAN-App (z. B. S-pushTAN).')
            ->visible(fn (): bool => app(Bankabruf::class)->eingerichtet())
            // recht() setzt disabled() schon; ein zweites disabled() ersetzt es, darum hier beides zusammen
            ->disabled(fn (): bool => ! Gate::allows(Recht::KassenbuchBuchen->value) || $this->bankabrufSeit !== null)
            ->action(fn () => $this->bankabrufAnfordern());
    }

    /** Nach dem Abholen; die Kontoumsätze lesen hier ihre Tabelle neu */
    protected function nachBankabruf(): void {}

    protected function bankabrufAnfordern(): void
    {
        if (! Gate::allows(Recht::KassenbuchBuchen->value)) {
            return;
        }
        $bankabruf = app(Bankabruf::class);
        if (! $bankabruf->lebt()) {
            Notification::make()->danger()->title('Der Bankabruf antwortet nicht')
                ->body('Der Bank-Container meldet sich nicht. Bitte die Administration informieren.')->send();

            return;
        }
        $bankabruf->anfordern('Knopf: '.(auth()->user()->name ?? 'unbekannt'));
        $this->bankabrufSeit = now()->toIso8601String();
    }

    /**
     * wire:poll, solange auf den Abruf gewartet wird: Ist der Container fertig, sofort abholen und das Ergebnis melden.
     * Spätestens nach zehn Minuten gibt die Seite auf; den Rest holt der Zeitplan ab.
     */
    public function bankabrufPruefen(): void
    {
        if ($this->bankabrufSeit === null) {
            return;
        }
        $bankabruf = app(Bankabruf::class);
        $status = $bankabruf->status();
        $fertig = ! $bankabruf->angefordert() && in_array($status['zustand'] ?? '', ['fertig', 'fehler'], true)
            && $status['ende'] !== null && Carbon::parse($status['ende'])->greaterThanOrEqualTo(Carbon::parse($this->bankabrufSeit));
        if (! $fertig || $status === null) {
            if (Carbon::parse($this->bankabrufSeit)->addMinutes(10)->isFuture()) {
                return;
            }
            $this->bankabrufSeit = null;
            Notification::make()->warning()->title('Der Abruf dauert ungewöhnlich lange')
                ->body('Die Umsätze erscheinen, sobald der Bank-Container fertig ist.')->send();

            return;
        }
        $this->bankabrufSeit = null;
        $ergebnis = $bankabruf->abholen();
        $this->nachBankabruf();
        $zustand = $status['zustand'];
        $hinweise = array_filter([
            $zustand === 'fehler' ? $status['meldung'] : null,
            ...array_map(fn (array $k): ?string => $k['ergebnis'] === 'fehler' ? 'Konto '.$k['konto'].': '.$k['meldung'] : null, $status['konten']),
            ...$ergebnis['fehler'],
            $ergebnis['doppelt'] > 0 ? $ergebnis['doppelt'].' schon vorhandene übersprungen.' : null,
        ]);
        Notification::make()->status($ergebnis['fehler'] === [] && $zustand === 'fertig' ? 'success' : 'warning')
            ->title($ergebnis['neu'] === 1 ? '1 neuer Umsatz' : $ergebnis['neu'].' neue Umsätze')
            ->body($hinweise === [] ? null : implode(' ', $hinweise))->send();
    }

    /**
     * Zeile über der Liste bzw. in der Kachel „Kontenstände“ der Startseite: Stand des Bankabrufs, nur mit
     * eingerichtetem Bank-Container; beim Warten mit wire:poll.
     */
    protected function bankabrufStand(): string
    {
        $bankabruf = app(Bankabruf::class);
        if (! $bankabruf->eingerichtet()) {
            return '';
        }
        $status = $bankabruf->status();
        if ($this->bankabrufSeit !== null) {
            $text = ($status['zustand'] ?? '') === 'freigabe'
                ? '<strong>Bitte den Abruf in der TAN-App der Bank freigeben.</strong> Danach geht es von selbst weiter.'
                : 'Umsätze werden von der Bank abgerufen …';

            return '<p class="text-sm" wire:poll.3s="bankabrufPruefen">'.$text.'</p>';
        }
        if (! $bankabruf->lebt()) {
            return '<p class="text-sm text-danger-600">Der Bankabruf meldet sich nicht. Bitte die Administration informieren.</p>';
        }
        $teile = [];
        if (($letztes = $bankabruf->letztesAbholen()) !== null) {
            $wann = Anzeige::datum(substr($letztes['abgeholt'], 0, 10)).' '.substr($letztes['abgeholt'], 11, 5).' Uhr';
            $teile[] = 'Zuletzt von der Bank abgerufen am '.$wann.': '.$letztes['ergebnis']['neu'].' neue Umsätze.';
        }
        if ($status !== null && $status['zustand'] === 'freigabe') {
            $teile[] = '<strong>Die Bank wartet auf eine Freigabe in der TAN-App.</strong>';
        } elseif ($status !== null && $status['zustand'] === 'fehler') {
            $teile[] = '<span class="text-danger-600">Letzter Abruf gescheitert: '.e($status['meldung']).'</span>';
        }
        foreach ($letztes['ergebnis']['fehler'] ?? [] as $fehler) {
            $teile[] = '<span class="text-danger-600">'.e($fehler).'</span>';
        }

        return $teile === [] ? '' : '<p class="text-sm text-gray-500">'.implode(' ', $teile).'</p>';
    }
}
