<?php

declare(strict_types=1);

namespace App\Filament;

use App\Filament\Seiten\Handbuch as Handbuchseite;
use App\Handbuch\Handbuch;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Das (?) neben dem Seitentitel (26.11.2026, Mockup „v3-handbuch-seitenpanel“): öffnet rechts ein Seitenpanel mit dem
 * Handbuch-Abschnitt dieser Seite (Handbuch::ZIELE). Es ersetzt den Knopf „Handbuch“ in der Aktionsleiste, der das
 * Handbuch in einem neuen Browser-Reiter öffnete; die Maske bleibt jetzt sichtbar daneben.
 *
 * - Der Abschnitt wird erst beim Öffnen geladen ($geladen), damit nicht jede Seite das Handbuch rendert und Bilder lädt.
 * - Kein Tab-Stopp (tabindex -1): Wer mit der Tab-Taste durch eine Maske geht, soll zuerst in die Arbeitsfelder kommen.
 *   Mit der Tastatur öffnet F1 das Panel.
 * - Fuß: „Ganzes Kapitel“ zeigt das Kapitel im Panel (beim Abschnitt), „Im eigenen Fenster“ öffnet die Handbuchseite
 *   in einem neuen Browser-Reiter wie der frühere Knopf. Esc schließt.
 *
 * Eingebunden über den Render-Hook PAGE_HEADER_HEADING_AFTER (VerwaltungPanelProvider), nicht auf der Handbuchseite.
 */
final class Handbuchhilfe extends Component
{
    /** Klasse der Seite; sie bestimmt den Abschnitt */
    #[Locked]
    public string $seite = '';

    public bool $geladen = false;

    public bool $ganz = false;

    public static function sichtbar(?string $seite): bool
    {
        return $seite !== null && $seite !== Handbuchseite::class;
    }

    public function laden(): void
    {
        $this->geladen = true;
    }

    public function ganzesKapitel(bool $ganz = true): void
    {
        $this->ganz = $ganz;
        [, $anker] = Handbuch::ziel($this->seite);
        if ($ganz && $anker !== '') {
            // Nach dem Neuzeichnen zum Abschnitt im Kapitel springen
            $this->js('window.setTimeout(() => document.getElementById('.json_encode($anker).')?.scrollIntoView({ block: "start" }), 50)');
        }
    }

    public function render(): View
    {
        [$kapitel, $anker] = Handbuch::ziel($this->seite);
        $handbuch = app(Handbuch::class);
        $html = '';
        if ($this->geladen) {
            $html = $this->ganz ? $handbuch->kapitel($kapitel)['html'] : $handbuch->abschnittHtml($kapitel, $anker);
            // Verweise auf andere Kapitel öffnen einen neuen Reiter, damit die Maske offen bleibt; Sprünge im Kapitel bleiben
            $html = (string) preg_replace('/<a href="(?!#)/', '<a target="_blank" rel="noopener" href="', $html);
        }

        return view('filament.teile.handbuchhilfe', [
            'zeigen' => self::sichtbar($this->seite),
            // Titel erst nach dem Laden: Sonst rendert jede Seite ein Handbuchkapitel, nur für den Kopf des Panels
            'kapiteltitel' => $this->geladen ? $handbuch->kapitel($kapitel)['titel'] : 'Handbuch',
            'abschnitt' => $this->geladen && $anker !== '' ? $handbuch->abschnittTitel($kapitel, $anker) : '',
            'html' => $html,
            'fenster' => Handbuchseite::getUrl(['kapitel' => $kapitel]).($anker !== '' ? '#'.$anker : ''),
        ]);
    }
}
