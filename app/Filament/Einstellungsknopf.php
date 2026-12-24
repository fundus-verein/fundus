<?php

declare(strict_types=1);

namespace App\Filament;

use App\Filament\Concerns\BearbeitetWerte;
use App\Filament\Seiten\Verwaltung\Einrichtung;
use App\Vereinsparameter\Themen;
use App\Vereinsparameter\Themenseiten;
use App\Vereinsparameter\Werteliste;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Clusters\Cluster;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Das Zahnrad-Menü eines Bereichs, immer rechts am Ende der Reiterleiste (26.11.2026, Mockup
 * „v2-zahnrad-je-bereich“). Es ersetzt den früheren Menü-Reiter „Einstellungen“ und das Zahnrad in der
 * Aktionsleiste der Seite; vorher gab es zwei Zahnräder mit ähnlichem Namen und verschiedenem Inhalt.
 *
 * Inhalt:
 *  - „Listen in <Bereich>“: die Seiten der Reitergruppe Einstellungen dieses Bereichs (Mitgliedsarten, Geldkonten …),
 *    vom Reiterleisten-Template übergeben, so wie Filament sie für die Person sichtbar zusammengestellt hat.
 *  - „Werte für diese Seite“: die Einrichtungswerte, die hier wirken (App\Vereinsparameter\Themenseiten), im selben
 *    Dialog wie Verwaltung › Einrichtung. Ohne Recht „Vereinsparameter ändern“ ausgegraut; Werte ausgeschalteter
 *    Funktionen bleiben weg.
 *  - „Alle Einstellungen des Vereins …“ führt zu Verwaltung › Einrichtung.
 *
 * Eingebunden wird es von resources/views/vendor/filament-panels/components/page/sub-navigation/tabs.blade.php
 * (Reiterleiste ab 768 px) und über den Render-Hook PAGE_SUB_NAVIGATION_MOBILE_MENU_AFTER neben der Auswahlliste,
 * die Filament auf dem Handy statt der Reiter zeigt.
 */
final class Einstellungsknopf extends Component implements HasActions, HasSchemas
{
    use BearbeitetWerte;
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** Klasse der Seite; sie bestimmt Bereich und Werte, nicht der Browser */
    #[Locked]
    public string $seite = '';

    /** @var list<array{label: string, url: string, aktiv: bool}> Einstellungsseiten des Bereichs, für die Person sichtbar */
    #[Locked]
    public array $listen = [];

    public function einstellungenAction(): Action
    {
        return $this->mehrfachaktion(Action::make('einstellungen')->label('Werte für diese Seite')->icon('heroicon-o-adjustments-horizontal'))
            ->modalHeading('Werte für diese Seite')
            ->modalDescription('Dieselben Werte wie unter Verwaltung › Einrichtung.')
            ->arguments(['gruppen' => $this->gruppen()]);
    }

    /** Darf die angemeldete Person die Werte dieser Seite ändern? Ohne Werte gibt es nichts zu ändern. */
    public static function werteAenderbar(?string $seite): bool
    {
        return Themenseiten::gruppen($seite) !== [] && Gate::allows(Recht::VereinsparameterAendern->value);
    }

    /** Bezeichnung des Bereichs (Cluster) der Seite, z. B. „Kassenbuch“ */
    public static function bereich(string $seite): ?string
    {
        if (! is_subclass_of($seite, Page::class)) {
            return null;
        }
        $cluster = $seite::getCluster();

        if ($cluster === null || ! is_subclass_of($cluster, Cluster::class)) {
            return null;
        }
        $label = $cluster::getNavigationLabel();

        return is_string($label) ? $label : $label->toHtml();
    }

    public function render(): View
    {
        $gruppen = $this->gruppen();
        $werte = $gruppen !== [];
        $einrichtung = $this->seite !== Einrichtung::class && Einrichtung::canAccess() ? Einrichtung::getUrl(panel: 'verwaltung') : null;

        return view('filament.teile.einstellungsknopf', [
            'zeigen' => $this->listen !== [] || $werte || $einrichtung !== null,
            'bereich' => self::bereich($this->seite),
            'werte' => $werte,
            'werteTitel' => implode(' · ', array_map(fn (string $g): string => (string) (Themen::THEMEN[(string) Themen::themaVon($g)]['gruppen'][$g]['titel'] ?? $g), $gruppen)),
            'darf' => Gate::allows(Recht::VereinsparameterAendern->value),
            'hinweis' => 'Dafür fehlt dir das Recht „'.Rechtehinweis::bezeichnung(Recht::VereinsparameterAendern).'“.',
            'einrichtung' => $einrichtung,
            'aktiv' => in_array(true, array_column($this->listen, 'aktiv'), true),
        ]);
    }

    /** Die Seite neu laden, damit sie mit den neuen Werten rechnet */
    protected function werteGeaendert(): void
    {
        $this->js('window.setTimeout(() => window.location.reload(), 1200)');
    }

    /** @return list<string> */
    private function gruppen(): array
    {
        $werte = app(Werteliste::class);

        return array_values(array_filter(Themenseiten::gruppen($this->seite), function (string $gruppe) use ($werte): bool {
            $schalter = Themen::THEMEN[(string) Themen::themaVon($gruppe)]['gruppen'][$gruppe]['schalter'] ?? null;

            return $schalter === null || ($werte->zeile($schalter)['wert_roh'] ?? null) !== false;
        }));
    }
}
