<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Vereinsleben;

use App\Filament\Bereiche\Vereinsleben;
use App\Models\Dienst;
use App\Models\Veranstaltung;
use App\Models\VeranstaltungAnmeldung;
use App\Vereinsparameter\Vereinsparameter;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/**
 * Listen zum Ausdrucken (Fachkonzept 14.2): Teilnehmerliste zum Abhaken am Tag und Helferliste
 * mit allen Diensten. Gedruckt wird mit der Druckfunktion des Browsers; Seitenleiste und Kopf
 * blendet das Druck-CSS aus. Nichts wird von fremden Servern geladen. Kein eigener Reiter.
 */
final class Veranstaltungsdruck extends Page
{
    protected static ?string $cluster = Vereinsleben::class;

    protected static ?string $title = 'Liste drucken';

    protected static ?string $slug = 'veranstaltungen/druck';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.seiten.veranstaltungsdruck';

    #[Url]
    public ?int $veranstaltung = null;

    /** teilnehmer oder helfer */
    #[Url]
    public string $liste = 'teilnehmer';

    public static function canAccess(): bool
    {
        return Veranstaltungsliste::canAccess();
    }

    public function getTitle(): string
    {
        return $this->liste === 'helfer' ? 'Helferliste' : 'Teilnehmerliste';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $heute = now()->toDateString();
        $v = $this->veranstaltung === null ? null : Veranstaltung::zumStichtag($heute)->find($this->veranstaltung);
        abort_if($v === null, 404);

        return [
            'verein' => (string) (app(Vereinsparameter::class)->wert('verein.name', $heute) ?? ''),
            'v' => $v,
            'zeitraum' => Veranstaltungsliste::zeitraum($v->beginn, $v->ende),
            'liste' => $this->liste === 'helfer' ? 'helfer' : 'teilnehmer',
            'stand' => now()->format('d.m.Y H:i'),
            'anmeldungen' => $this->liste === 'helfer' ? [] : VeranstaltungAnmeldung::zurVeranstaltung($v->id)
                ->whereIn('status', ['angemeldet', 'teilgenommen'])->orderBy('name')->get()->all(),
            'warteliste' => $this->liste === 'helfer' ? [] : VeranstaltungAnmeldung::zurVeranstaltung($v->id)
                ->where('status', 'warteliste')->orderBy('angemeldet_am')->get()->all(),
            'dienste' => $this->liste === 'helfer' ? Dienst::zurVeranstaltung($v->id, $heute)->orderBy('beginn')->orderBy('bezeichnung')->get()->all() : [],
        ];
    }
}
