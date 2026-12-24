{{--
    Seitenpanel für Partner (30.11.2026; seit 5.12.2026 an
    jeder Seite, damit es auch aus Dialogen heraus geht). Ein einfacher Klick auf einen Link zur Partneransicht in einem Dialog,
    in einer Tabelle (seit 6.12.2026 alle Listen) oder in einem Bereich mit data-partnerpanel-liste öffnet sie rechts in einem Rahmen (?eingebettet=1, PartnerEinbetten), Seite und Dialog darunter bleiben stehen. Strg-,
    Umschalt- oder Mittelklick öffnen wie gewohnt eine ganze Seite bzw. einen neuen Tab.

    Abläufe (5.12.2026): Die Seite kann das Panel mit einer Adresse öffnen, die gleich einen
    Schritt der Partneransicht zeigt, z. B. „Kündigung erfassen“ nach dem Einordnen einer Kündigung (Livewire-Ereignis
    fu-partnerpanel mit url und ablauf). Ist der Ablauf in der Partneransicht zu Ende (kein Dialog mehr offen), meldet sie das
    per postMessage, und das Panel schließt sich von selbst.

    Schließen: ×, Esc oder Klick daneben; danach zeichnet die Seite neu (Livewire-Ereignis partnerpanel-geschlossen), falls im
    Panel etwas geändert wurde. Kein <script>: alles in Alpine, damit es im SPA-Modus (E-54) nicht doppelt läuft. Das Zuhören
    auf Klicks und Esc geschieht in der Einfangphase am Fenster, damit es vor Seitenwechsel und Dialog greift.
--}}
<div x-data="{
        adresse: null,
        zeigen(url, ablauf = false) {
            url.searchParams.set('eingebettet', '1');
            if (ablauf) url.searchParams.set('ablauf', '1');
            this.adresse = url.toString();
        },
        oeffnen(event) {
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const link = event.target.closest('a[href]');
            if (! link || link.closest('[data-partnerpanel]') || link.target === '_blank') return;
            // Aus Dialogen, aus jeder Tabelle (6.12.2026) und aus Bereichen, die es wollen
            // (data-partnerpanel-liste, z. B. Stammdatenpflege, Kontoansicht). Navigation, Titelleiste und Schnellsuche
            // wechseln weiter die Seite; data-partnerpanel-nie schließt einzelne Links aus.
            if (link.closest('[data-partnerpanel-nie], .fi-sidebar, .fi-topbar, .fu-schnellsuche')) return;
            if (! link.closest('.fi-modal, .fi-ta-ctn, [data-partnerpanel-liste]') && ! document.querySelector('[data-partnerpanel-liste]:not([data-partnerpanel-bereich])')) return;
            const url = new URL(link.href, window.location.href);
            if (url.origin !== window.location.origin || ! url.pathname.endsWith('/partner/ansicht')) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            this.zeigen(url);
        },
        ganz() {
            const url = new URL(this.adresse);
            url.searchParams.delete('eingebettet');
            url.searchParams.delete('ablauf');
            return url.toString();
        },
        esc(event) {
            if (this.adresse === null) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            this.schliessen();
        },
        schliessen() {
            if (this.adresse === null) return;
            this.adresse = null;
            const seite = document.querySelector('.fi-main [wire\\:id]');
            if (seite && window.Livewire) window.Livewire.find(seite.getAttribute('wire:id'))?.$refresh();
            window.Livewire?.dispatch('partnerpanel-geschlossen');
        },
    }"
    x-on:click.window.capture="oeffnen($event)"
    x-on:keydown.escape.window.capture="esc($event)"
    x-on:fu-partnerpanel.window="zeigen(new URL($event.detail.url, window.location.href), $event.detail.ablauf ?? false)"
    x-on:message.window="if ($event.origin === window.location.origin && $event.data?.fundus === 'ablauf-fertig') schliessen()"
    data-partnerpanel>
    <template x-if="adresse !== null">
        {{-- Über Filament-Dialogen (z-index 40), damit ein Partner auch aus einem offenen Dialog heraus aufgeht --}}
        <div style="position: fixed; inset: 0; z-index: 60;">
            <div x-on:click="schliessen()" style="position: absolute; inset: 0; background: rgb(0 0 0 / .3);"></div>
            <div role="dialog" aria-label="Partner" style="position: absolute; top: 0; right: 0; bottom: 0; width: min(72rem, 100vw); display: flex; flex-direction: column; background: var(--gray-50, #fafafa); box-shadow: -8px 0 24px rgb(0 0 0 / .15);">
                <div style="display: flex; align-items: center; justify-content: flex-end; gap: 1rem; padding: .4rem .75rem; border-bottom: 1px solid rgb(127 127 127 / .25); font-size: .8125rem;">
                    <a x-bind:href="ganz()" style="text-decoration: underline;">Ganze Ansicht öffnen</a>
                    <button type="button" x-on:click="schliessen()" aria-label="Schließen" style="font-size: 1.25rem; line-height: 1;">×</button>
                </div>
                <iframe x-bind:src="adresse" title="Partner" style="flex: 1; width: 100%; border: 0; background: var(--gray-50, #fafafa);"></iframe>
            </div>
        </div>
    </template>
</div>
