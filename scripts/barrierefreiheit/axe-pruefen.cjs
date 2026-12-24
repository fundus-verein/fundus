#!/usr/bin/env node
/*
 * Barrierefreiheit der öffentlichen Seiten und des Portals mit axe-core prüfen (WCAG 2.1 A und AA; Fachkonzept 15.4, 19).
 * Anleitung und letztes Ergebnis: docs/technik/barrierefreiheit.md
 *
 *   BASIS_URL=http://localhost:8000 node scripts/barrierefreiheit/axe-pruefen.cjs
 *
 * Voraussetzungen:
 *   - Fundus läuft unter BASIS_URL mit den Handbuch-Daten (scripts/handbuch/daten-aufsetzen.sh); das Portal-Konto
 *     kommt aus dem HandbuchDatenSeeder. Mit `php -S` aus dem Ordner public und dem Router von Laravel starten, sonst
 *     kommt das CSS als HTML an und die Kontrastprüfung läuft ins Leere.
 *   - Playwright und axe-core lokal, keine Abhängigkeiten des Projekts:
 *     `npm install --no-save playwright axe-core`. Nichts wird von fremden Servern in die Seite geladen.
 *
 * Prüft je Seite die axe-Regeln für WCAG 2.1 A/AA, schickt drei Formulare leer ab (Fehlerzustand, nach der
 * Mindestwartezeit des Spamschutzes) und misst, ob die Seiten bei 320 px Breite (400 % Zoom) ohne Querscrollen
 * auskommen. Endet mit Code 1, wenn etwas gefunden wurde.
 */
'use strict';

const fs = require('node:fs');
const { chromium } = require('playwright');

const BASIS_URL = (process.env.BASIS_URL || 'http://localhost:8000').replace(/\/$/, '');
const AXE = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const PORTAL = { email: 'sabine.hoffmann@example.org', kennwort: 'handbuch-portal' };

const OEFFENTLICH = [
    '/formulare/kontakt', '/formulare/spende', '/formulare/mitgliedsantrag', '/formulare/foerderantrag',
    '/formulare/impressum', '/formulare/datenschutz', '/formulare/regelwerke', '/formulare/gesendet',
    '/portal/anmelden', '/portal/registrieren', '/portal/email-statt-brief/K7M2Q-9XRTB',
];
const ANGEMELDET = [
    '/portal', '/portal/beitraege', '/portal/kontaktdaten', '/portal/mitgliedschaft', '/portal/veranstaltungen',
    '/portal/spenden', '/portal/dateien', '/portal/auslagen', '/portal/versammlung',
];
const LEER_ABSCHICKEN = ['/formulare/kontakt', '/formulare/spende', '/formulare/mitgliedsantrag'];

let funde = 0;

async function pruefe(seite, name) {
    await seite.addScriptTag({ content: AXE });
    const verstoesse = await seite.evaluate(async () => (await axe.run(document, {
        runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'],
    })).violations.map((v) => ({ id: v.id, hilfe: v.help, ziele: v.nodes.slice(0, 5).map((n) => n.target.join(' ')) })));
    console.log(`${verstoesse.length === 0 ? 'ok  ' : 'FUND'} ${name}`);
    for (const v of verstoesse) {
        funde++;
        console.log(`     ${v.id}: ${v.hilfe}`);
        v.ziele.forEach((z) => console.log(`       ${z}`));
    }
}

async function aufrufen(seite, pfad) {
    const antwort = await seite.goto(BASIS_URL + pfad);
    if (antwort.status() >= 400) {
        funde++;
        console.log(`FUND ${pfad}: HTTP ${antwort.status()}`);
        return false;
    }
    return true;
}

(async () => {
    const browser = await chromium.launch();
    const kontext = await browser.newContext({ locale: 'de-DE', viewport: { width: 1280, height: 800 } });
    const seite = await kontext.newPage();

    for (const pfad of OEFFENTLICH) {
        if (await aufrufen(seite, pfad)) await pruefe(seite, pfad);
    }
    for (const pfad of LEER_ABSCHICKEN) {
        await aufrufen(seite, pfad);
        await seite.evaluate(() => document.querySelectorAll('[required]').forEach((e) => e.removeAttribute('required')));
        await seite.waitForTimeout(4500); // Formularschutz::MINDESTSEKUNDEN
        await Promise.all([seite.waitForNavigation(), seite.locator('form button[type=submit]').last().click()]);
        const markiert = await seite.evaluate(() => document.querySelectorAll('#fehlerliste[role=alert]').length === 1
            && document.querySelectorAll('[aria-invalid=true]').length > 0);
        if (!markiert) {
            funde++;
            console.log(`FUND ${pfad} (leer): keine Fehlerliste oder keine markierten Felder`);
        }
        await pruefe(seite, `${pfad} (leer abgeschickt)`);
    }

    await seite.goto(`${BASIS_URL}/portal/anmelden`);
    await seite.fill('input[name=email]', PORTAL.email);
    await seite.fill('input[name=password]', PORTAL.kennwort);
    await seite.locator('form button[type=submit]').first().click();
    await seite.waitForLoadState('networkidle');
    for (const pfad of ANGEMELDET) {
        if (await aufrufen(seite, pfad)) await pruefe(seite, pfad);
    }

    const schmal = await (await browser.newContext({ locale: 'de-DE', viewport: { width: 320, height: 640 } })).newPage();
    for (const pfad of OEFFENTLICH) {
        await schmal.goto(BASIS_URL + pfad);
        const breite = await schmal.evaluate(() => document.documentElement.scrollWidth);
        if (breite > 320) {
            funde++;
            console.log(`FUND ${pfad}: bei 320 px Breite ${breite} px breit (1.4.10)`);
        }
    }

    await browser.close();
    console.log(funde === 0 ? '\nKeine Funde.' : `\n${funde} Funde.`);
    process.exit(funde === 0 ? 0 : 1);
})();
