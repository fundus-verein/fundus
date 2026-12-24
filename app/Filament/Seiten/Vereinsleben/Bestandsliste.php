<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vereinsleben;

use App\Datenschutz\GesperrtePersonen;
use App\Filament\Bereiche\Vereinsleben;
use App\Inventar\Bestandsbestaetigungen;
use App\Inventar\Inventarnummer;
use App\Models\Partner;
use App\Vereinsparameter\Vereinsparameter;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/**
 * Liste zur jährlichen Bestandsbestätigung zum Drucken (Fachkonzept 10.15): Was ist dem
 * Leihnehmer heute überlassen? Der Leihnehmer hakt ab, unterschreibt, und der Rücklauf wird im
 * Reiter „Bestandsbestätigung“ abgelegt. Kein eigener Reiter; geöffnet über „Liste drucken“.
 *
 * Gedruckt wird mit der Druckfunktion des Browsers; Seitenleiste und Kopf blendet das Druck-CSS
 * der Ansicht aus. Nichts wird von fremden Servern geladen.
 */
final class Bestandsliste extends Page
{
    protected static ?string $cluster = Vereinsleben::class;

    protected static ?string $title = 'Bestandsliste';

    protected static ?string $slug = 'inventar/bestandsliste';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.seiten.bestandsliste';

    #[Url]
    public ?int $partner = null;

    #[Url]
    public ?int $jahr = null;

    public static function canAccess(): bool
    {
        return Inventarliste::canAccess();
    }

    public function getTitle(): string
    {
        return 'Bestandsbestätigung '.$this->jahrWert();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $heute = now()->toDateString();
        $nummer = app(Inventarnummer::class);
        $leihnehmer = $this->partner === null ? null : Partner::zumStichtag($heute)->find($this->partner);
        abort_if($leihnehmer === null, 404);
        // Bestätigungsschreiben an eine gesperrte Person (Art. 18): nur für Kasse und Datenschutz
        abort_if(app(GesperrtePersonen::class)->verborgen($this->partner), 403);

        return [
            'verein' => (string) (app(Vereinsparameter::class)->wert('verein.name', $heute) ?? ''),
            'leihnehmer' => $leihnehmer->anzeigename ?? 'Partner '.$this->partner,
            'ort' => $leihnehmer->ort,
            'jahrWert' => $this->jahrWert(),
            'stand' => $heute,
            'gegenstaende' => array_map(function (\stdClass $g) use ($nummer): \stdClass {
                $g->nummer = $nummer->anzeigen((int) $g->inventarnummer);

                return $g;
            }, app(Bestandsbestaetigungen::class)->gegenstaende((int) $this->partner, $heute)),
        ];
    }

    private function jahrWert(): int
    {
        return $this->jahr ?? (int) now()->format('Y');
    }
}
