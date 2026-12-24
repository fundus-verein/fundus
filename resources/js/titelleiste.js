/*
 * Titelleiste der installierten Verwaltung (Window Controls Overlay, 30.11.2026, E-54).
 *
 * Installiert in Chrome oder Edge am Rechner stellt der Browser die Fensterknöpfe (Minimieren, Schließen …) über die
 * Seite, statt eine eigene Titelleiste zu zeichnen. Dann rücken Marke, Reiter und „Person suchen“ in diese Zeile
 * (Stil: resources/views/filament/teile/titelleiste.blade.php). Im Browser-Reiter, in Safari und in Firefox ist
 * das Overlay aus; dort bleibt alles wie bisher.
 *
 * Die Geometrie liefert der Browser auch als CSS-Umgebungsvariablen (env(titlebar-area-…)). Wir setzen sie zusätzlich
 * als eigene Variablen auf <html> und schalten die Klasse fu-titelleiste. So greift der Stil nur, wenn das Overlay
 * wirklich sichtbar ist (man kann es mit dem Pfeil in der Titelleiste ein- und ausklappen), und lässt sich ohne
 * installierte App prüfen.
 */
const KLASSE = 'fu-titelleiste';

export function titelleisteAn() {
    return document.documentElement.classList.contains(KLASSE);
}

function anpassen(overlay) {
    const html = document.documentElement;
    if (!overlay.visible) {
        html.classList.remove(KLASSE);

        return;
    }
    const r = overlay.getTitlebarAreaRect();
    html.style.setProperty('--fu-tl-x', `${r.x}px`);
    html.style.setProperty('--fu-tl-breite', `${r.width}px`);
    html.style.setProperty('--fu-tl-hoehe', `${r.height}px`);
    // Platz rechts für die Fensterknöpfe (Windows, Linux); auf dem Mac stehen sie links (r.x > 0)
    html.style.setProperty('--fu-tl-rechts', `${Math.max(0, window.innerWidth - r.x - r.width)}px`);
    html.classList.add(KLASSE);
}

export function titelleisteStarten() {
    const overlay = navigator.windowControlsOverlay;
    if (!overlay) {
        return;
    }
    anpassen(overlay);
    overlay.addEventListener('geometrychange', () => anpassen(overlay));
    // Ein Seitenwechsel ohne Neuladen (wire:navigate) übernimmt die Attribute von <html> aus der neuen Seite und
    // nähme Klasse und Variablen wieder weg
    document.addEventListener('livewire:navigated', () => anpassen(overlay));
}
