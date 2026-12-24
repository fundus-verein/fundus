/*
 * Skripte der Verwaltung: Tastenkürzel (tastatur.js) und der Texteditor für Markdown (resources/views/filament/felder/markdown.blade.php):
 * schmale Werkzeugleiste, sichtbare Formatierung, gespeichert wird Markdown. „Markdown“ schaltet auf den Quelltext um.
 * Alles kommt vom eigenen Server; der Editor selbst wird erst geladen, wenn ihn eine Maske braucht.
 */
import { einzeltastenAn, einzeltastenSetzen, tastaturStarten } from './tastatur.js';
import { titelleisteStarten } from './titelleiste.js';
import { zeilenmenueStarten } from './zeilenmenue.js';

/*
 * Installierbare Verwaltung (E-54): Service Worker anmelden. Er speichert nur unveränderliche Skripte, Stile, Schriften
 * und Symbole, nie Seiten oder Daten (resources/js/service-worker.js). Browser melden ihn nur auf HTTPS (oder localhost)
 * an; sonst bleibt es eine normale Webseite.
 */
function appAnmelden() {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) {
        return;
    }
    const anmelden = () => navigator.serviceWorker.register('/verwaltung/app/sw.js', { scope: '/verwaltung/' }).catch(() => {
        // ohne Worker läuft alles wie bisher
    });
    if (document.readyState === 'complete') {
        anmelden();
    } else {
        window.addEventListener('load', anmelden, { once: true });
    }
}

tastaturStarten();
appAnmelden();
titelleisteStarten();
zeilenmenueStarten();

document.addEventListener('alpine:init', () => {
    // Schalter „Tasten ohne Strg“ in der Tastenübersicht (teile/tastenhilfe.blade.php)
    window.Alpine.data('tastenhilfe', () => ({
        an: einzeltastenAn(),
        umschalten() { einzeltastenSetzen(this.an); },
    }));

    window.Alpine.data('markdownfeld', ({ zustand, beschriftung, gesperrt }) => {
        let editor = null;   // bewusst nicht reaktiv: Alpine darf das Dokument nicht in Proxys packen
        let eigener = null;

        return {
            zustand, gesperrt, quelltext: true, bereit: false, hinweis: '', aktiv: {}, linkOffen: false, adresse: '',

            async init() {
                if (this.gesperrt) { return; }
                const modul = await import('./markdown/editor.js');
                if (!this.$refs.flaeche) { return; }
                this.bereit = true;
                this.modul = () => modul;
                this.anzeigen();
                this.$watch('zustand', (neu) => {
                    if (!editor || (neu ?? '') === eigener) { return; }
                    if (modul.istUmkehrbar(neu ?? '')) { editor.setzen(neu ?? ''); } else { this.alsQuelltext('Dieser Text enthält Formatierungen, die nur im Quelltext gehen.'); }
                });
            },

            anzeigen() {
                const { oeffnen, istUmkehrbar } = this.modul();
                if (!istUmkehrbar(this.zustand ?? '')) {
                    this.hinweis = 'Dieser Text enthält Formatierungen, die nur im Quelltext gehen.';
                    return;
                }
                this.hinweis = '';
                eigener = this.zustand ?? '';
                editor = oeffnen(this.$refs.flaeche, {
                    text: this.zustand ?? '', beschriftung,
                    geaendert: (t) => { eigener = t; this.zustand = t; },
                    gewaehlt: (a) => { this.aktiv = a; },
                });
                this.quelltext = false;
            },

            alsQuelltext(hinweis = '') {
                editor?.schliessen();
                editor = null;
                this.quelltext = true;
                this.linkOffen = false;
                this.hinweis = hinweis;
            },

            umschalten() { this.quelltext ? this.anzeigen() : this.alsQuelltext(); },
            tun(name) { editor?.befehl(name); },
            linkFragen() { this.adresse = editor?.hatLink() || 'https://'; this.linkOffen = true; this.$nextTick(() => this.$refs.adresse?.focus()); },
            linkSetzen(entfernen = false) {
                const a = this.adresse.trim();
                editor?.link(entfernen || a === 'https://' || !/^(https?:|mailto:|\{\{)/i.test(a) ? '' : a);
                this.linkOffen = false;
            },
            /** Aus der Platzhalter-Legende */
            einfuegen(t) { editor?.einfuegen(t); },
            destroy() { editor?.schliessen(); editor = null; },
        };
    });
});
