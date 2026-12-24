<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Berichte;

use App\Filament\Bereiche\Berichte;
use App\Handbuch\Pruefunterlagen;
use App\Vereinsparameter\Vereinsparameter;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Reiter „Unterlagen“ unter Berichte (Fachkonzept 19.1 Regel 5): Verfahrensdokumentation, VVT und TOMs in der Fassung
 * der laufenden Installation, zum Lesen und als PDF über die Druckfunktion des Browsers. Ohne Auswahl die Übersicht
 * der Unterlagen, die man sehen darf ({@see Pruefunterlagen}).
 */
final class Pruefunterlagenseite extends Page
{
    protected static ?string $cluster = Berichte::class;

    protected static ?string $navigationLabel = 'Unterlagen';

    protected static ?string $title = 'Unterlagen für Prüfung und Datenschutz';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'unterlagen';

    protected string $view = 'filament.seiten.berichte.pruefunterlagen';

    #[Locked]
    #[Url]
    public ?string $art = null;

    public static function canAccess(): bool
    {
        return Pruefunterlagen::erlaubt() !== [];
    }

    public function mount(): void
    {
        abort_if($this->art !== null && ! Pruefunterlagen::darf($this->art), 404);
    }

    public function getTitle(): string
    {
        return $this->art === null ? (string) self::$title : Pruefunterlagen::UNTERLAGEN[$this->art]['titel'];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'verein' => (string) (app(Vereinsparameter::class)->wert('verein.name', now()->toDateString()) ?? ''),
            'stand' => Pruefunterlagen::stand(),
            'unterlagen' => array_intersect_key(Pruefunterlagen::UNTERLAGEN, array_flip(Pruefunterlagen::erlaubt())),
            'html' => $this->art === null ? null : app(Pruefunterlagen::class)->html($this->art, fn (string $art): string => self::getUrl(['art' => $art])),
        ];
    }
}
