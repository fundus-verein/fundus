/*
 * Menü „⋮“ einer Tabellenzeile erst beim Öffnen aufbauen (App\Filament\Tabelle\Zeilenmenue).
 *
 * Der Inhalt steht in einem <template>. Mausklick oder Taste auf dem Knopf holt ihn heraus, bevor Filament das Menü
 * aufklappt (darum in der Capture-Phase); Alpine und Livewire richten die neuen Knöpfe dann selbst ein. Zeichnet Livewire
 * die Tabelle neu, steht dort wieder das <template> mit dem neuen Stand.
 */
function aufbauen(ereignis) {
    const knopf = ereignis.target instanceof Element ? ereignis.target.closest('.fi-dropdown-trigger') : null;
    const vorlage = knopf?.parentElement.querySelector(':scope > .fi-dropdown-panel > template[data-fu-zeilenmenue]');
    vorlage?.replaceWith(vorlage.content.cloneNode(true));
}

export function zeilenmenueStarten() {
    ['mousedown', 'touchstart', 'keydown', 'click'].forEach((art) => document.addEventListener(art, aufbauen, { capture: true, passive: true }));
}
