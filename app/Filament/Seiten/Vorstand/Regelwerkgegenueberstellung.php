<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vorstand;

use App\Filament\Bereiche\VorstandUndAntraege;
use App\Regelwerke\Synopse;
use App\Vereinsparameter\Vereinsparameter;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/**
 * Gegenüberstellung alt/neu zweier Fassungen eines Regelwerks zum Drucken (Fachkonzept 12.5, 14.1): Anlage zur
 * Einladung der Mitgliederversammlung bei einer Satzungsänderung. Geöffnet aus der Regelwerkakte; gedruckt bzw. als
 * PDF gespeichert wird mit der Druckfunktion des Browsers (wie Bestandsliste und Teilnehmerliste).
 */
final class Regelwerkgegenueberstellung extends Page
{
    protected static ?string $cluster = VorstandUndAntraege::class;

    protected static ?string $slug = 'regelwerke/gegenueberstellung';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.seiten.regelwerkgegenueberstellung';

    #[Url]
    public ?int $alt = null;

    #[Url]
    public ?int $neu = null;

    /** @var array{alt: \stdClass, neu: \stdClass, zeilen: list<array{art: string, alt: ?string, neu: ?string}>, fehler: ?string, geaendert: int}|null */
    private ?array $ergebnis = null;

    public static function canAccess(): bool
    {
        return Regelwerkliste::canAccess();
    }

    public function getTitle(): string
    {
        $e = $this->ergebnis();

        return 'Gegenüberstellung '.$e['alt']->bezeichnung;
    }

    /** @return array{alt: \stdClass, neu: \stdClass, zeilen: list<array{art: string, alt: ?string, neu: ?string}>, fehler: ?string, geaendert: int} */
    private function ergebnis(): array
    {
        abort_if($this->alt === null || $this->neu === null, 404);
        try {
            return $this->ergebnis ??= app(Synopse::class)->vergleichen($this->alt, $this->neu);
        } catch (\DomainException) {
            abort(404);
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'verein' => (string) (app(Vereinsparameter::class)->wert('verein.name', now()->toDateString()) ?? ''),
            // Eigene Namen: $alt und $neu sind schon die Nummern aus der Adresse
            'fassungAlt' => ($e = $this->ergebnis())['alt'],
            'fassungNeu' => $e['neu'],
            'zeilen' => $e['zeilen'],
            'fehler' => $e['fehler'],
            'geaendert' => $e['geaendert'],
        ];
    }
}
