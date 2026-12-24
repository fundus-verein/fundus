<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Support\Anzeige;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Livewire\Attributes\Url;

/**
 * Stichtag einer Liste oder Ansicht (Gültigkeitszeit, Fachkonzept 3.2): „Wer war am … dabei?“
 *
 * Vorher baute jede Seite Eigenschaft, Knopf und tag() selbst, neunmal fast wortgleich. Der Stichtag steht in der
 * Adresse (?stichtag=2026-03-01), damit man eine Ansicht zu einem Tag teilen kann; leer heißt heute. Der Knopf steht
 * links in der Tabellenleiste (UI-Leitbild „links Stichtag, dann Freitextsuche“).
 */
trait HatStichtag
{
    #[Url]
    public ?string $stichtag = null;

    /** Der Tag, zu dem die Seite Daten zeigt: der gewählte Stichtag oder heute. */
    protected function tag(): string
    {
        return $this->stichtag ?? now()->toDateString();
    }

    /** „Stichtag: heute“ bzw. „Stichtag: 01.03.2026“; ein Klick öffnet die Datumswahl. */
    protected function stichtagAktion(string $erlaeuterung = 'Leer = heute', string $name = 'stichtag'): Action
    {
        return Action::make($name)
            ->label(fn (): string => $this->stichtag === null ? 'Stichtag: heute' : 'Stichtag: '.Anzeige::datum($this->stichtag))
            ->icon('heroicon-o-calendar')->color('gray')
            ->schema([DatePicker::make('stichtag')->label('Stichtag')->erlaeuterung($erlaeuterung)])
            ->vorbelegen(fn (): array => ['stichtag' => $this->stichtag])
            ->action(function (array $data): void {
                $this->stichtag = $data['stichtag'] ?? null;
                // Listen rechnen ihre Zeilen neu; eine Ansicht ohne Tabelle zeichnet sich ohnehin neu
                if (method_exists($this, 'resetTable')) {
                    $this->resetTable();
                }
            });
    }
}
