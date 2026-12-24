<?php

declare(strict_types=1);

namespace App\Filament\Seiten;

use App\Kommunikation\Textsatz;
use App\Partner\Darstellung;
use App\Zugang\Vertraulichkeit as Verpflichtung;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Verpflichtung auf Vertraulichkeit bestätigen (Fachkonzept 17.7; Art. 29, 32 Abs. 4 DSGVO). Hierher leitet
 * App\Http\Middleware\VertraulichkeitBestaetigen jedes Konto, das die geltende Fassung noch nicht bestätigt hat.
 * Ohne Eintrag in der Seitenleiste; wer schon bestätigt hat, sieht hier den Text und den Tag der Bestätigung.
 */
final class Vertraulichkeit extends Page
{
    protected static ?string $title = 'Verpflichtung auf Vertraulichkeit';

    protected static ?string $slug = 'vertraulichkeit';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.seiten.vertraulichkeit';

    public bool $gelesen = false;

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function bestaetigen(): void
    {
        $this->validate(['gelesen' => ['accepted']], ['gelesen.accepted' => 'Bitte bestätige, dass du die Verpflichtung gelesen hast.']);
        app(Verpflichtung::class)->bestaetigen((int) auth()->id(), now()->toDateString());
        Notification::make()->success()->title('Danke, bestätigt')->send();
        $this->redirect(Start::getUrl());
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $dienst = app(Verpflichtung::class);
        $fassung = $dienst->fassungAm(now()->toDateString());
        $zuletzt = $dienst->zuletzt((int) auth()->id());

        return [
            'text' => $fassung === null ? null : Textsatz::seite($fassung['text']),
            'fassung' => $fassung === null ? null : Darstellung::datum($fassung['ab']),
            'offen' => $dienst->offen((int) auth()->id(), now()->toDateString()),
            'zuletzt' => $zuletzt === null ? null : Darstellung::datum(substr((string) $zuletzt->bestaetigt_am, 0, 10)),
        ];
    }
}
