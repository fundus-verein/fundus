/*
 * Service Worker der installierbaren Verwaltung (App\Http\Controllers\Verwaltung\ServiceWorker, E-54, 30.11.2026).
 *
 * Er macht genau zwei Dinge:
 *  1. Unveränderliche statische Dateien (Skripte, Stile, Schriften, Symbole) aus dem Zwischenspeicher liefern, damit
 *     Fenster und Seitenwechsel schneller sind. Diese Dateien tragen ihre Version im Namen (Vite-Hash) oder in der
 *     Adresse (?v=), enthalten keine Daten des Vereins und sind für jede Person gleich.
 *  2. Fällt beim Öffnen einer Seite das Netz aus, die Seite „Keine Verbindung“ zeigen.
 *
 * Alles andere geht immer an den Server und wird NIE gespeichert: Seiten, Livewire-Anfragen, Dateien, PDFs, Exporte.
 * Grund: Personenbezogene Daten dürfen nicht auf dem Gerät liegen bleiben (TOMs, docs/vvt/toms.md), und Fundus
 * arbeitet nicht offline (Gültigkeitszeit, Änderungsprotokoll und Rechte prüft der Server).
 *
 * Der Server setzt beim Ausliefern __CACHE__ (Name mit Stand von Code und Oberfläche) und __OFFLINE__ ein. Ein neuer
 * Stand heißt neuer Name; beim Aktivieren löscht der Worker alle älteren Zwischenspeicher.
 */
const CACHE = '__CACHE__';
const OFFLINE = '__OFFLINE__';

// Nur diese Pfade, nur GET, nur vom eigenen Server
const STATISCH = [/^\/build\/assets\//, /^\/js\/filament\//, /^\/css\/filament\//, /^\/fonts\//, /^\/app-symbole\//, /^\/favicon\.(svg|ico)$/];

self.addEventListener('install', (ereignis) => {
    ereignis.waitUntil(caches.open(CACHE).then((c) => c.add(new Request(OFFLINE, { cache: 'reload' }))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (ereignis) => {
    ereignis.waitUntil(
        caches.keys()
            .then((namen) => Promise.all(namen.filter((n) => n.startsWith('fundus-') && n !== CACHE).map((n) => caches.delete(n))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (ereignis) => {
    const anfrage = ereignis.request;
    if (anfrage.method !== 'GET') {
        return;
    }
    const adresse = new URL(anfrage.url);
    if (adresse.origin !== self.location.origin) {
        return;
    }

    if (STATISCH.some((muster) => muster.test(adresse.pathname))) {
        ereignis.respondWith(
            caches.open(CACHE).then((c) => c.match(anfrage).then((gespeichert) => gespeichert ?? fetch(anfrage).then((antwort) => {
                // Nur vollständige, erfolgreiche Antworten
                if (antwort.ok && antwort.status === 200 && antwort.type === 'basic') {
                    c.put(anfrage, antwort.clone());
                }

                return antwort;
            }))),
        );

        return;
    }

    // Seitenaufruf (auch der erste nach dem Öffnen der App): immer vom Server, nichts speichern. Nur ohne Netz die
    // gespeicherte Seite „Keine Verbindung“, die keine Daten enthält.
    if (anfrage.mode === 'navigate') {
        ereignis.respondWith(fetch(anfrage).catch(() => caches.open(CACHE).then((c) => c.match(OFFLINE)).then((s) => s ?? Response.error())));
    }
    // alles andere (Livewire, Dateien, wire:navigate-Abrufe): der Worker mischt sich nicht ein
});
