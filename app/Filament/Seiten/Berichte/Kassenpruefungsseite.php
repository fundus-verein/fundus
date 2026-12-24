<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Berichte;

use App\Berichte\Berichtsausgabe;
use App\Berichte\Kassenpruefungspaket;
use App\Berichte\Pruefzeitraum;
use App\Berichte\Steuerdatenexport;
use App\Filament\Bereiche\Berichte;
use App\Protokoll\Zugriffe;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reiter „Kassenprüfung“ (Fachkonzept 10.14, 16; Karte vom 23.11.2026: nur das Prüfungspaket, kein eigener
 * Prüfungsablauf). Die Seite zeigt die Prüfpunkte eines Geschäftsjahres und gibt das Paket als ZIP aus.
 * Kassenprüfer sehen nur Geschäftsjahre ihres Prüfungszeitraums.
 */
final class Kassenpruefungsseite extends Page
{
    protected static ?string $cluster = Berichte::class;

    protected static ?string $navigationLabel = 'Kassenprüfung';

    protected static ?string $title = 'Kassenprüfung';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'kassenpruefung';

    protected string $view = 'filament.seiten.berichte.kassenpruefung';

    /** ID des Geschäftsjahres */
    #[Url]
    public ?int $jahr = null;

    public static function canAccess(): bool
    {
        return Gate::allows(Recht::KassenbuchEinzelnSehen->value);
    }

    /** @return list<\stdClass> erlaubte Geschäftsjahre, das jüngste zuerst */
    public function jahre(): array
    {
        return app(Pruefzeitraum::class)->geschaeftsjahre((int) Auth::id(), Recht::KassenbuchEinzelnSehen, now()->toDateString());
    }

    /**
     * Gewähltes Geschäftsjahr und das erlaubte Vorjahr davor (für den Vergleich im Finanzbericht).
     *
     * @return array{0: ?\stdClass, 1: ?\stdClass}
     */
    public function gewaehlt(): array
    {
        $jahre = $this->jahre();
        $gewaehlt = array_find($jahre, fn (\stdClass $j): bool => (int) $j->id === $this->jahr) ?? Pruefzeitraum::vorgabe($jahre, now()->toDateString());
        $index = (int) array_search($gewaehlt, $jahre, true);

        return [$jahre[$index] ?? null, $jahre[$index + 1] ?? null];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        [$jahr] = $this->gewaehlt();

        return [
            'geschaeftsjahr' => $jahr,
            'pruefpunkte' => $jahr === null ? [] : app(Kassenpruefungspaket::class)->uebersicht($jahr),
            'mitBeschluessen' => Gate::allows(Recht::BeschluesseSehen->value),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('jahr')->label(fn (): string => 'Geschäftsjahr: '.($this->gewaehlt()[0]->bezeichnung ?? '–'))->icon('heroicon-o-calendar')->color('gray')
                ->schema([Select::make('jahr')->label('Geschäftsjahr')->required()
                    ->options(fn (): array => array_column(array_map(fn (\stdClass $j): array => (array) $j, $this->jahre()), 'bezeichnung', 'id'))])
                ->vorbelegen(fn (): array => ['jahr' => $this->gewaehlt()[0]?->id])
                ->action(function (array $data): void {
                    $this->jahr = (int) $data['jahr'];
                }),
            Action::make('paket')->label('Prüfungspaket herunterladen (ZIP)')->icon('heroicon-o-arrow-down-tray')
                ->recht(Recht::KassenbuchEinzelnSehen)
                ->hidden(fn (): bool => $this->gewaehlt()[0] === null)
                ->action(fn (): ?StreamedResponse => $this->paket()),
            Action::make('steuerdaten')->label('Steuerdaten (§ 147 Abs. 6 AO)')->modalSubmitActionLabel('Steuerdaten herunterladen')->icon('heroicon-o-circle-stack')->color('gray')
                ->recht(Recht::KassenbuchEinzelnSehen)->hidden(fn (): bool => $this->gewaehlt()[0] === null)
                ->requiresConfirmation()->modalDescription('Alle steuerlich relevanten Daten des Geschäftsjahres als CSV mit Datenwörterbuch, für eine Außenprüfung der Finanzverwaltung. Enthält Namen und IBANs. Der Export wird protokolliert.')
                ->action(fn (): ?StreamedResponse => $this->steuerdaten()),
        ];
    }

    private function steuerdaten(): ?StreamedResponse
    {
        [$jahr] = $this->gewaehlt();
        if ($jahr === null) {
            return null;
        }
        $pfad = app(Steuerdatenexport::class)->erzeugen($jahr);
        try {
            $inhalt = (string) file_get_contents($pfad);
        } finally {
            @unlink($pfad);
        }
        $name = "steuerdaten-{$jahr->bezeichnung}.zip";
        Zugriffe::export((int) auth()->id(), 'Steuerdaten nach § 147 Abs. 6 AO', null, 1, 'Geschäftsjahr '.$jahr->bezeichnung);

        return response()->streamDownload(function () use ($inhalt): void {
            echo $inhalt;
        }, $name, ['Content-Type' => 'application/zip']);
    }

    private function paket(): ?StreamedResponse
    {
        [$jahr, $vorjahr] = $this->gewaehlt();
        if ($jahr === null) {
            return null;
        }
        $heute = now()->toDateString();
        try {
            $pfad = app(Kassenpruefungspaket::class)->erzeugen($jahr, $vorjahr, Gate::allows(Recht::BeschluesseSehen->value), $heute);
        } catch (\DomainException|\RuntimeException $e) {
            Notification::make()->danger()->title('Das Paket ließ sich nicht erzeugen')->body($e->getMessage())->send();

            return null;
        }
        try {
            $inhalt = (string) file_get_contents($pfad);
        } finally {
            @unlink($pfad);
        }
        $name = "kassenpruefung-{$jahr->bezeichnung}.zip";
        app(Berichtsausgabe::class)->protokollieren('kassenpruefung', (string) $jahr->bezeichnung, 'zip', $name, $inhalt);

        return response()->streamDownload(function () use ($inhalt): void {
            echo $inhalt;
        }, $name, ['Content-Type' => 'application/zip']);
    }
}
