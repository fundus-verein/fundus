<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Dialogbreite;
use App\Kommunikation\Mailanhaenge;
use App\Postfach\Mailansicht;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Vorschau einer noch nicht gespeicherten E-Mail über dem offenen Dialog (Bearbeiten im Ausgang und in Aussendungen).
 * Der Inhalt liegt kurz im Zwischenspeicher, damit er nicht durch den Zustand der Seite wandert; der Schlüssel gilt nur
 * für den angemeldeten Benutzer. Die Seite meldet mailAnsichtAction() mit registerModalActions am Dialog an.
 */
trait ZeigtMailvorschau
{
    protected function mailZeigen(string $betreff, string $html, string $text): void
    {
        $schluessel = Str::random(40);
        Cache::put($this->mailvorschauSchluessel($schluessel), ['html' => Mailansicht::rahmen(Mailanhaenge::fuerBrowser($html)), 'text' => $text], now()->addMinutes(15));
        $this->mountAction('mailAnsicht', ['schluessel' => $schluessel, 'titel' => $betreff]);
    }

    public function mailAnsichtAction(): Action
    {
        return Action::make('mailAnsicht')
            ->modalHeading(fn (array $arguments): string => 'Vorschau: '.($arguments['titel'] ?? 'E-Mail'))
            ->modalWidth(Dialogbreite::BREIT)
            ->modalContent(function (array $arguments) {
                $v = Cache::get($this->mailvorschauSchluessel((string) ($arguments['schluessel'] ?? '')));

                return view('filament.teile.mail-rahmen', ['html' => $v['html'] ?? null, 'text' => (string) ($v['text'] ?? 'Die Vorschau ist abgelaufen. Bitte neu öffnen.'),
                    'hoehe' => 'calc(100vh - 16rem)']);
            })
            ->modalSubmitAction(false)->modalCancelActionLabel('Schließen');
    }

    private function mailvorschauSchluessel(string $schluessel): string
    {
        return 'mailvorschau:'.auth()->id().':'.$schluessel;
    }
}
