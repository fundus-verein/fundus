#!/usr/bin/env node
/*
 * Prüft bei 1280 und 1366 × 768 (14-Zoll-Laptop, Leitbild der Oberfläche), ob eine Seite seitwärts rollt
 * oder eine Reiterleiste in zwei Zeilen umbricht (Backlog 8, 22.11.2026). 1280 px gibt Reserve für
 * Windows-Skalierung und ein nicht ganz maximiertes Fenster (24.11.2026). Bei 1600 px kommen auf breiten
 * Seiten mehr Kacheln nebeneinander; dort lief Text aus Kacheln (2.12.2026).
 *
 * Außerdem: Text, der über den Rand seines Rahmens läuft (Zelle, Knopf, Abzeichen), und Tabellen oder Zellen, die aus
 * ihrer Kachel ragen. Gewollt gekürzter Text („…“ mit overflow: hidden) zählt nicht.
 *
 *   node scripts/handbuch/breite-pruefen.cjs                 # alle Seiten für alle Demo-Konten
 *   KONTEN=kasse node scripts/handbuch/breite-pruefen.cjs    # nur ein Konto
 *   BASIS_URL=http://localhost:8000 node scripts/handbuch/breite-pruefen.cjs
 *   BREITEN=1280 node scripts/handbuch/breite-pruefen.cjs    # nur eine Fensterbreite
 *
 * Voraussetzungen wie bei den Handbuch-Screenshots (docs/handbuch/screenshots.md): Fundus läuft mit den
 * Handbuch-Daten und der Demo-Anmeldung, Playwright ist installiert. Es werden nur Seiten ohne
 * Adressparameter besucht (die Liste kommt aus `php artisan route:list`). Gibt es Funde, endet das
 * Skript mit Exit-Code 1; sonst gibt es nur die Zusammenfassung aus.
 */
'use strict';

const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const BASIS_URL = (process.env.BASIS_URL || 'http://localhost:8000').replace(/\/$/, '');
const KONTEN = (process.env.KONTEN || 'schrift,kasse,vorsitz,admin').split(',');
const BREITEN = (process.env.BREITEN || '1280,1366,1600').split(',').map(Number);

function seiten() {
    const json = execFileSync('php', ['artisan', 'route:list', '--json', '--path=verwaltung'], {
        cwd: path.resolve(__dirname, '../..'), encoding: 'utf8',
    });
    return [...new Set(JSON.parse(json)
        .filter((r) => r.method.includes('GET') && !r.uri.includes('{'))
        .map((r) => r.uri))]
        .filter((u) => !/login|password-reset|multi-factor|profile|handbuch/.test(u))
        .sort();
}

/** Im Browser: Überstand der Seite, Tabellen mit Querscroller und umbrechende oder scrollende Reiterleisten. */
function messen() {
    const funde = [];
    const dok = document.documentElement;
    if (dok.scrollWidth - dok.clientWidth > 1) {
        funde.push(`Seite rollt seitwärts (${dok.scrollWidth} > ${dok.clientWidth})`);
    }
    for (const e of document.querySelectorAll('*')) {
        const stil = getComputedStyle(e);
        if (/(auto|scroll)/.test(stil.overflowX) && e.scrollWidth > e.clientWidth + 1 && e.clientWidth > 200) {
            funde.push(`rollt seitwärts: ${String(e.className || e.tagName).slice(0, 50)} (${e.scrollWidth} > ${e.clientWidth})`);
        }
    }
    for (const leiste of document.querySelectorAll('.fi-tabs, [role=tablist]')) {
        const reiter = [...leiste.children].filter((c) => c.offsetParent);
        const zeilen = new Set(reiter.map((c) => Math.round(c.getBoundingClientRect().top)));
        if (zeilen.size > 1) {
            funde.push(`Reiterleiste mit ${reiter.length} Reitern bricht in ${zeilen.size} Zeilen um`);
        }
    }
    funde.push(...ueberRand());
    return funde;

    /** Ein Rahmen: sichtbarer Rand oder Schatten, Tabellenzelle, Knopf oder Filament-Kachel. */
    function istRahmen(e) {
        const stil = getComputedStyle(e);
        return ['TD', 'TH', 'BUTTON'].includes(e.tagName)
            || (stil.borderLeftStyle !== 'none' && stil.borderLeftWidth !== '0px' && stil.borderRightWidth !== '0px')
            || (stil.boxShadow !== 'none' && e.getBoundingClientRect().height > 12)
            || e.matches('.fi-section, .fi-badge, .fi-btn');
    }

    function name(e) {
        const titel = e.querySelector?.('h1, h2, h3, h4, legend, .fi-section-header-heading');
        return (titel || e).textContent.trim().replace(/\s+/g, ' ').slice(0, 50);
    }

    function ueberRand() {
        const ergebnis = new Set();
        // 1. Text gegen seinen nächsten Rahmen; ein Vorfahr mit overflow ≠ visible dazwischen kürzt oder rollt gewollt
        const gang = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        for (let knoten = gang.nextNode(); knoten; knoten = gang.nextNode()) {
            const eltern = knoten.parentElement;
            if (!knoten.textContent.trim() || !eltern?.offsetParent || eltern.closest('.sr-only, .fi-sr-only, [aria-hidden=true]')) {
                continue;
            }
            const bereich = document.createRange();
            bereich.selectNodeContents(knoten);
            const r = [...bereich.getClientRects()].filter((x) => x.width > 0);
            if (!r.length) {
                continue;
            }
            const links = Math.min(...r.map((x) => x.left));
            const rechts = Math.max(...r.map((x) => x.right));
            for (let e = eltern; e && e !== document.body; e = e.parentElement) {
                if (getComputedStyle(e).overflowX !== 'visible') {
                    break;
                }
                if (istRahmen(e)) {
                    const b = e.getBoundingClientRect();
                    if (rechts - b.right > 2 || b.left - links > 2) {
                        ergebnis.add(`Text läuft aus dem Rahmen: „${knoten.textContent.trim().slice(0, 40)}“`);
                    }
                    break;
                }
            }
        }
        // 2. Zellen, Tabellen und Knöpfe gegen die Kachel, in der sie stehen (Zeilen und Zellen zählen nicht als Kachel)
        for (const el of document.querySelectorAll('td, th, table, button, .fi-btn')) {
            if (!el.offsetParent || el.closest('.fi-icon-btn')) {
                continue; // Zählerabzeichen ragen an Symbolknöpfen gewollt über den Rand
            }
            const r = el.getBoundingClientRect();
            let kachel = el.parentElement;
            while (kachel && kachel !== document.body) {
                if (getComputedStyle(kachel).overflowX !== 'visible') {
                    kachel = null;
                    break;
                }
                if (!['TD', 'TH', 'TR', 'TBODY', 'THEAD', 'TABLE'].includes(kachel.tagName) && istRahmen(kachel)) {
                    break;
                }
                kachel = kachel.parentElement;
            }
            if (kachel && kachel !== document.body) {
                const b = kachel.getBoundingClientRect();
                if (r.right - b.right > 2 || b.left - r.left > 2) {
                    ergebnis.add(`Inhalt ragt aus der Kachel „${name(kachel)}“`);
                }
            }
        }
        return [...ergebnis];
    }
}

async function main() {
    const browser = await chromium.launch();
    let funde = 0;
    let geprueft = 0;
    for (const konto of KONTEN) {
        const kontext = await browser.newContext({ viewport: { width: BREITEN[0], height: 768 }, locale: 'de-DE', timezoneId: 'Europe/Berlin' });
        const seite = await kontext.newPage();
        await seite.goto(`${BASIS_URL}/verwaltung/login`);
        await seite.fill('input[id$="email"]', konto);
        await seite.fill('input[type=password]', konto);
        await seite.click('button[type=submit]');
        await seite.waitForLoadState('networkidle');
        for (const uri of seiten()) {
            const antwort = await seite.goto(`${BASIS_URL}/${uri}`, { waitUntil: 'networkidle' });
            if (!antwort || antwort.status() >= 400) {
                continue; // das Konto darf die Seite nicht sehen
            }
            for (const breite of BREITEN) {
                await seite.setViewportSize({ width: breite, height: 768 });
                await seite.waitForTimeout(300);
                geprueft++;
                for (const fund of await seite.evaluate(messen)) {
                    funde++;
                    console.log(`${konto}  ${breite}  /${uri}  ${fund}`);
                }
            }
        }
        await kontext.close();
    }
    await browser.close();
    console.log(`${geprueft} Seitenaufrufe geprüft, ${funde} Funde.`);
    process.exit(funde > 0 ? 1 : 0);
}

main();
