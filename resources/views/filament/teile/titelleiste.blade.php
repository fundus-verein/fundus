{{--
    Titelleiste der installierten Verwaltung (Window Controls Overlay, 30.11.2026, E-54).

    Nur sichtbar, wenn resources/js/titelleiste.js auf <html> die Klasse fu-titelleiste setzt: installiert in Chrome oder
    Edge am Rechner, Overlay eingeblendet, Fenster ab 1024 px breit. Dann
     - liegt oben über die ganze Breite eine Leiste in der Höhe der Fensterknöpfe (--fu-tl-hoehe). Sie ist zum
       Verschieben des Fensters da (app-region: drag) und trägt in der Mitte „Person suchen“ (zweite Schnellsuche,
       App\Filament\Schnellsuche mit ort „titel“). Das Feld in der Seitenleiste ist dann ausgeblendet; Strg+K springt
       oben hinein.
     - rücken Seitenleiste und Inhalt um diese Höhe nach unten. Marke und Einklapp-Pfeil der Seitenleiste bleiben
       links oben; auf dem Mac (Fensterknöpfe links) rücken sie um deren Breite nach rechts.
    Die Reiter bleiben direkt unter der Leiste: Sie brechen auf schmalen Bildschirmen um und tragen Zähler und das
    Zahnrad, das passt nicht in die feste Höhe der Fensterknöpfe.
    Ohne Overlay (Browser-Reiter, Safari, Firefox, Handy) ist die Leiste nicht da und alles bleibt wie bisher.
--}}
<div class="fu-titelleiste-leiste" aria-label="Titelleiste">
    @if (\App\Filament\Schnellsuche::sichtbar())
        <div class="fu-titelleiste-suche">
            @livewire('schnellsuche', ['ort' => 'titel'], key('schnellsuche-titel'))
        </div>
    @endif
    @if (\App\Filament\Ausgangshinweis::sichtbar())
        <div class="fu-titelleiste-ausgang" style="margin-left: .75rem;">
            @livewire('ausgangshinweis', ['ort' => 'titel'], key('ausgangshinweis-titel'))
        </div>
    @endif
</div>
<style>
    .fu-titelleiste-leiste { display: none; }
    @media (min-width: 64rem) {
        html.fu-titelleiste .fu-titelleiste-leiste {
            display: flex; justify-content: center; align-items: center;
            position: fixed; top: 0; left: 0; right: 0; height: var(--fu-tl-hoehe, 2.25rem); z-index: 25;
            padding-left: calc(var(--sidebar-width) + .5rem); padding-right: calc(var(--fu-tl-rechts, 0px) + .5rem);
            background: var(--gray-50); border-bottom: 1px solid var(--gray-200);
            app-region: drag; -webkit-app-region: drag;
        }
        html.fu-titelleiste.dark .fu-titelleiste-leiste { background: var(--gray-950); border-color: var(--gray-800); }
        /* Bedienbares darf nicht das Fenster ziehen */
        html.fu-titelleiste .fu-titelleiste-suche,
        html.fu-titelleiste .fu-titelleiste-ausgang,
        html.fu-titelleiste .fi-sidebar-header a,
        html.fu-titelleiste .fi-sidebar-header button { app-region: no-drag; -webkit-app-region: no-drag; }
        html.fu-titelleiste .fu-titelleiste-suche { position: relative; width: min(24rem, 100%); }
        html.fu-titelleiste .fu-titelleiste-suche .fu-schnellsuche { padding: 0; }
        html.fu-titelleiste .fu-titelleiste-suche .fi-input-wrp { min-height: 0; }
        html.fu-titelleiste .fu-titelleiste-suche input { padding-block: .2rem; font-size: .8125rem; }
        /* Treffer schweben unter dem Feld (in der Seitenleiste stehen sie im Fluss) */
        html.fu-titelleiste .fu-titelleiste-suche .fu-schnellsuche-treffer {
            position: absolute; left: 0; right: 0; top: calc(100% + .25rem); z-index: 50; box-shadow: 0 10px 25px rgb(0 0 0 / .15);
        }
        html.fu-titelleiste .fi-sidebar .fu-schnellsuche-leiste { display: none !important; }

        /* Seitenleiste: Kopf (Marke, Pfeil) in die Titelzeile, Rest darunter; Platz für Mac-Fensterknöpfe links */
        html.fu-titelleiste .fi-sidebar { z-index: 30; }
        html.fu-titelleiste .fi-sidebar-header {
            height: var(--fu-tl-hoehe, 2.25rem); padding-left: var(--fu-tl-x, 0px);
            app-region: drag; -webkit-app-region: drag;
        }
        html.fu-titelleiste .fi-sidebar-header .fi-logo { height: calc(var(--fu-tl-hoehe, 2.25rem) - .5rem) !important; }
        html.fu-titelleiste .fi-sidebar-nav { padding-top: .75rem; }
        /* Inhalt beginnt unter der Leiste */
        html.fu-titelleiste .fi-main-ctn { padding-top: var(--fu-tl-hoehe, 2.25rem); }
    }
</style>
