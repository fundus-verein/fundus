#!/usr/bin/env node
/*
 * Screenshots für das Benutzerhandbuch (docs/handbuch/) neu erzeugen.
 *
 *   node scripts/handbuch/screenshots.cjs                 # alle
 *   node scripts/handbuch/screenshots.cjs mitglieder      # nur Aufnahmen, deren Name so beginnt
 *   node scripts/handbuch/screenshots.cjs --geaendert     # nur Aufnahmen der Masken, die der Zweig
 *                                                         # gegenüber origin/main ändert (betroffen.cjs)
 *   node scripts/handbuch/screenshots.cjs --geaendert --nur-liste   # nur anzeigen, nichts aufnehmen
 *   BASIS_URL=http://localhost:8000 node scripts/handbuch/screenshots.cjs
 *
 * Voraussetzungen (Anleitung in docs/handbuch/screenshots.md):
 *   - Fundus läuft unter BASIS_URL mit den Handbuch-Daten (scripts/handbuch/daten-aufsetzen.sh)
 *     und der vereinfachten Demo-Anmeldung (AUTH_DEMO_ANMELDUNG=true, FUNDUS_DEVCONTAINER=1).
 *   - Playwright mit Chromium ist installiert. Es ist keine Abhängigkeit des Projekts, weil nur
 *     dieses Skript es braucht: `npm install --no-save playwright && npx playwright install chromium`.
 *   - Optional pngquant und optipng: Dann werden die Bilder verlustarm verkleinert.
 *
 * Einheitlich für alle Bilder: Fenster 1366 × 768 (14-Zoll-Laptop, Leitbild der Oberfläche),
 * Maßstab 1, Sprache Deutsch, Zeitzone Berlin, immer heller Modus (25.11.2026).
 * Der Commit-Stand unten in der Seitenleiste wird ausgeblendet, damit sich Bilder nur ändern,
 * wenn sich die Oberfläche ändert.
 */
'use strict';

const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const BASIS_URL = (process.env.BASIS_URL || 'http://localhost:8000').replace(/\/$/, '');
const ZIEL = path.resolve(__dirname, '../../docs/handbuch/bilder');

/** Dateien des Bank-Containers für die Aufnahme „kassenbuch-bankabruf“ anlegen (an = true) oder wieder entfernen */
function bankabrufDateien(an) {
    const ordner = path.resolve(__dirname, '../../storage/bankabruf');
    const dateien = ['bank.lebt', 'status.json', 'fundus.json'];
    if (!an) {
        for (const d of dateien) fs.rmSync(path.join(ordner, d), { force: true });
        return;
    }
    fs.mkdirSync(ordner, { recursive: true });
    // Ortszeit wie in der Anwendung (Europe/Berlin), ISO mit Versatz
    const jetzt = new Date();
    const iso = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Berlin', dateStyle: 'short', timeStyle: 'medium' })
        .format(jetzt).replace(' ', 'T') + '+01:00';
    fs.writeFileSync(path.join(ordner, 'bank.lebt'), '');
    fs.writeFileSync(path.join(ordner, 'status.json'), JSON.stringify({
        zustand: 'fertig', meldung: '3 Dateien', beginn: iso, ende: iso, konten: [],
    }));
    fs.writeFileSync(path.join(ordner, 'fundus.json'), JSON.stringify({
        abgeholt: iso, ergebnis: { dateien: 3, neu: 4, doppelt: 7, fehler: [] },
    }));
}
const FENSTER = { width: 1366, height: 768 };

/**
 * Eine Aufnahme: Dateiname (ohne .png), Konto (Kurzname, null = abgemeldet), Pfad und optional
 * Schritte, die vor dem Bild ausgeführt werden (Knopf drücken, Menü öffnen …). `ganz: true` nimmt
 * die ganze Seite auf statt nur das Fenster. Reihenfolge wie im Handbuch.
 *
 * @type {Array<{datei: string, konto: string|null, pfad: string, schritte?: (seite: import('playwright').Page) => Promise<void>, ganz?: boolean}>}
 */
const AUFNAHMEN = [
    // Grundlagen
    { datei: 'grundlagen-anmeldung', konto: null, pfad: '/verwaltung/login' },
    { datei: 'grundlagen-start', konto: 'vorsitz', pfad: '/verwaltung' },
    // Profil mit der Zusammenfassung „Zu erledigen“ per E-Mail (24.11.2026)
    { datei: 'grundlagen-profil', konto: 'kasse', pfad: '/verwaltung/profile' },
    // Zahnrad-Menü des Bereichs rechts in der Reiterleiste (App\Filament\Einstellungsknopf, 26.11.2026)
    {
        datei: 'grundlagen-einstellungen', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kassenbuch',
        schritte: async (s) => {
            await s.locator('.fi-page-sub-navigation-tabs .fu-zahnrad .fi-tabs-item').click();
            await s.getByRole('menuitem', { name: 'Aufteilungsschlüssel' }).waitFor({ state: 'visible' });
        },
    },
    // Zahnrad › Werte für diese Seite: Einrichtungswerte der Seite im Dialog (25./26.11.2026)
    {
        datei: 'grundlagen-zahnrad', konto: 'vorsitz', pfad: '/verwaltung/mitglieder/mitgliedschaften',
        schritte: async (s) => {
            await s.locator('.fi-page-sub-navigation-tabs .fu-zahnrad .fi-tabs-item').click();
            await s.locator('.fi-dropdown-list-item:visible', { hasText: 'Mitgliedschaft' }).click();
            await s.locator('.fi-modal-window:visible').waitFor(); await s.waitForTimeout(600);
        },
    },
    // (?) neben dem Seitentitel: Handbuch-Abschnitt im Seitenpanel (App\Filament\Handbuchhilfe, 26.11.2026)
    {
        datei: 'grundlagen-hilfe', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kassenbuch',
        schritte: async (s) => {
            await s.locator('.fu-hilfe-knopf').click();
            await s.locator('.fu-handbuch-panel .hb-text h2').first().waitFor({ state: 'attached' });
            await s.waitForLoadState('networkidle'); await s.waitForTimeout(600);
        },
    },
    // Handbuch in Fundus, so wie „Im eigenen Fenster“ im Seitenpanel der Seite Aussendungen es öffnet
    { datei: 'grundlagen-handbuch', konto: 'schrift', pfad: '/verwaltung/handbuch?kapitel=post-und-dokumente#aussendungen' },
    {
        datei: 'grundlagen-spaltenfilter', konto: 'schrift', pfad: '/verwaltung/mitglieder/mitgliedschaften',
        schritte: async (s) => { await spaltenfilterOeffnen(s, 'Ort'); },
    },
    // Mehrfachauswahl: zwei Zeilen markiert, die Sammelaktionen stehen in der Leiste (8.12.2026)
    {
        datei: 'grundlagen-mehrfachauswahl', konto: 'schrift', pfad: '/verwaltung/mitglieder/mitgliedschaften',
        schritte: async (s) => {
            const zeilen = s.locator('table tbody tr input[type="checkbox"]');
            await zeilen.nth(0).check();
            await zeilen.nth(1).check();
            await ruhe(s);
        },
    },
    {
        datei: 'grundlagen-stichtag', konto: 'schrift', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => { await knopf(s, 'Stichtag'); },
    },
    // Tastenübersicht (Taste „?“, resources/js/tastatur.js, 26.11.2026)
    {
        datei: 'grundlagen-tastatur', konto: 'schrift', pfad: '/verwaltung/mitglieder/mitgliedschaften',
        schritte: async (s) => {
            await s.keyboard.press('Shift+?');
            await s.locator('.fi-modal-open .fi-modal-window', { hasText: 'Tastenkürzel' }).waitFor({ state: 'visible' });
            await s.waitForTimeout(400);
        },
    },

    // Alt gedrückt halten: Tasten über den Reitern (resources/js/tastatur.js, 30.11.2026)
    {
        datei: 'grundlagen-alt-hinweise', konto: 'schrift', pfad: '/verwaltung/mitglieder/mitgliedschaften',
        schritte: async (s) => {
            await s.keyboard.down('Alt');
            await s.locator('html.fu-alt-hinweise').waitFor({ state: 'attached' });
            await s.waitForTimeout(200);
        },
    },

    // Schnellsuche oben in der Seitenleiste, Strg+K (App\Filament\Schnellsuche, 28.11.2026)
    {
        datei: 'grundlagen-schnellsuche', konto: 'schrift', pfad: '/verwaltung/mitglieder/mitgliedschaften',
        schritte: async (s) => {
            await s.keyboard.press('Control+K');
            await s.locator('#fu-schnellsuche').pressSequentially('Zeller', { delay: 30 });
            await s.locator('#fu-schnellsuche-treffer [data-fu-treffer]').nth(1).waitFor({ state: 'visible' });
            await s.keyboard.press('ArrowDown');
            await s.waitForTimeout(300);
        },
    },

    // Titelleiste der installierten App (Window Controls Overlay, resources/js/titelleiste.js, 30.11.2026). Headless
    // gibt es kein Overlay: Klasse und Maße setzt das Skript wie titelleiste.js, die Fensterknöpfe rechts sind angedeutet.
    {
        datei: 'grundlagen-titelleiste', konto: 'schrift', pfad: '/verwaltung/mitglieder/mitgliedschaften',
        schritte: async (s) => {
            await s.evaluate(() => {
                const h = document.documentElement;
                h.classList.add('fu-titelleiste');
                h.style.setProperty('--fu-tl-x', '0px');
                h.style.setProperty('--fu-tl-hoehe', '33px');
                h.style.setProperty('--fu-tl-rechts', '138px');
                const k = document.createElement('div');
                k.style.cssText = 'position:fixed;top:0;right:0;width:138px;height:33px;z-index:60;display:flex;font:16px system-ui;color:#374151';
                for (const z of ['–', '☐', '✕']) {
                    const t = document.createElement('span');
                    t.textContent = z;
                    t.style.cssText = 'flex:1;display:grid;place-items:center';
                    k.append(t);
                }
                document.body.append(k);
            });
            await s.keyboard.press('Control+K');
            await s.locator('#fu-schnellsuche-titel').pressSequentially('Zeller', { delay: 30 });
            await s.locator('#fu-schnellsuche-titel-treffer [data-fu-treffer]').nth(1).waitFor({ state: 'visible' });
            await s.waitForTimeout(300);
        },
    },

    // Mitglieder
    { datei: 'mitglieder-liste', konto: 'schrift', pfad: '/verwaltung/mitglieder/mitgliedschaften' },
    { datei: 'mitglieder-partner', konto: 'schrift', pfad: '/verwaltung/mitglieder/partner' },
    {
        datei: 'mitglieder-partneransicht', konto: 'kasse', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => { await zeileLink(s, 'Sabine Hoffmann', 'partner/ansicht'); },
    },
    {
        datei: 'mitglieder-partneransicht-beitraege', konto: 'kasse', pfad: '/verwaltung/mitglieder/partner',
        // Übersicht bis zu Beitrag & Bank und Mitgliedskonto gescrollt (seit 26.11.2026 ein Reiter)
        schritte: async (s) => {
            await zeileLink(s, 'Sabine Hoffmann', 'partner/ansicht');
            await s.getByRole('heading', { name: 'Mitgliedskonto' }).scrollIntoViewIfNeeded();
            await ruhe(s);
        },
    },
    // Beitragsfrei stellen direkt am Partner, z. B. Härtefall nach Rücklastschrift (5.12.2026)
    {
        datei: 'mitglieder-beitragsfrei', konto: 'schrift', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => { await zeileLink(s, 'Sabine Hoffmann', 'partner/ansicht'); await knopf(s, 'Beitragsfrei stellen …'); },
    },
    // SEPA-Mandat mit Stand der Vorabankündigung (21.11.2026)
    {
        datei: 'mitglieder-partneransicht-mandat', konto: 'kasse', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => {
            await zeileLink(s, 'Sabine Hoffmann', 'partner/ansicht');
            await s.locator('td', { hasText: /^\s*SEPA-Mandat/ }).first().scrollIntoViewIfNeeded();
            await s.mouse.wheel(0, 150);
            await ruhe(s);
        },
    },
    {
        datei: 'mitglieder-mandat-erfassen', konto: 'kasse', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => { await zeileLink(s, 'Sabine Hoffmann', 'partner/ansicht'); await knopf(s, 'SEPA-Mandat erfassen'); },
    },
    {
        datei: 'mitglieder-partneransicht-verlauf', konto: 'schrift', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => {
            await zeileLink(s, 'Anna Weber-Schmidt', 'partner/ansicht');
            // Name und Anschrift: jeden „Verlauf (n)“ aufklappen
            for (const knopf of await s.getByText(/^Verlauf \(\d+\)$/).all()) {
                await knopf.click();
            }
            await ruhe(s);
        },
    },
    // Reiter Änderungen (Backlog 3, 23.11.2026)
    {
        datei: 'mitglieder-partneransicht-aenderungen', konto: 'kasse', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => { await zeileLink(s, 'Anna Weber-Schmidt', 'partner/ansicht'); await reiter(s, 'aenderungen'); },
    },
    {
        datei: 'mitglieder-partneransicht-mitgliedschaft', konto: 'schrift', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => { await zeileLink(s, 'Paul Wagner', 'partner/ansicht'); },
    },
    {
        datei: 'mitglieder-kuendigung', konto: 'schrift', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => {
            await zeileLink(s, 'Lukas Richter', 'partner/ansicht');
            await knopf(s, 'Kündigung erfassen');
            // Eingangsdatum eintragen; Fundus rechnet daraus das Austrittsdatum laut Satzung
            await s.getByLabel('Kündigung eingegangen am').fill(new Date().toISOString().slice(0, 10));
            await s.getByLabel('Bezug (optional)').click();
            await ruhe(s);
        },
    },
    {
        datei: 'mitglieder-mail', konto: 'schrift', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => { await zeileLink(s, 'Sabine Hoffmann', 'partner/ansicht'); await knopf(s, 'Mail'); },
    },
    {
        // Korrespondenz am Partner: gesendet, Antwort mit Anlage, Rückläufer (HandbuchDatenSeeder::korrespondenz)
        datei: 'mitglieder-korrespondenz', konto: 'schrift', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => {
            await zeileLink(s, 'Elif Demir', 'partner/ansicht');
            await reiter(s, 'kommunikation');
            await s.locator('th', { hasText: 'Korrespondenz' }).first().evaluate((th) => th.scrollIntoView({ block: 'center' }));
            await ruhe(s);
        },
    },
    {
        datei: 'mitglieder-korrespondenz-nachricht', konto: 'schrift', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => {
            await zeileLink(s, 'Elif Demir', 'partner/ansicht');
            await reiter(s, 'kommunikation');
            await s.locator('tr', { hasText: 'Ihre Zuwendungsbestätigung' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
        },
    },
    {
        // Gesendete Mail als Brief nachsenden (10.12.2026); die Zuwendungsbestätigung kam zurück, der Hinweis ist vorbelegt
        datei: 'mitglieder-als-brief-nachsenden', konto: 'schrift', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => {
            await zeileLink(s, 'Elif Demir', 'partner/ansicht');
            await reiter(s, 'kommunikation');
            await s.locator('tr', { hasText: 'Ihre Zuwendungsbestätigung' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await knopf(s, 'Als Brief nachsenden …');
        },
    },
    {
        datei: 'mitglieder-aufnahme', konto: 'schrift', pfad: '/verwaltung/mitglieder/mitgliedschaften',
        schritte: async (s) => { await knopf(s, 'Neues Mitglied'); },
    },
    { datei: 'mitglieder-gruppen', konto: 'schrift', pfad: '/verwaltung/mitglieder/gruppen' },
    { datei: 'mitglieder-merkmale', konto: 'schrift', pfad: '/verwaltung/mitglieder/merkmale' },
    // Partnerrollen: abgeleitete und gepflegte (18.12.2026)
    { datei: 'mitglieder-partnerrollen', konto: 'schrift', pfad: '/verwaltung/mitglieder/partnerrollen' },
    { datei: 'mitglieder-nach-austritt', konto: 'schrift', pfad: '/verwaltung/mitglieder/nach-austritt' },
    // Adressabgleich mit Abweichung und Grund für „nicht gefunden“ (Fachkonzept 18.7, 30.11.2026); der Lauf ist fertig
    { datei: 'mitglieder-adressabgleich', konto: 'schrift', pfad: '/verwaltung/mitglieder/adressabgleich_lauf' },
    // Partner im Seitenpanel über der Liste (Stammdatenpflege, 30.11.2026)
    {
        datei: 'mitglieder-partnerpanel', konto: 'schrift', pfad: '/verwaltung/mitglieder/adressabgleich_lauf',
        schritte: async (s) => {
            await s.locator('table a', { hasText: 'Paul Wagner' }).first().click();
            await s.frameLocator('[data-partnerpanel] iframe').getByText('Partnernummer').first().waitFor();
            await ruhe(s);
        },
    },
    { datei: 'mitglieder-gleiche-email', konto: 'schrift', pfad: '/verwaltung/mitglieder/gleiche-email' },
    { datei: 'mitglieder-mitgliedsarten', konto: 'schrift', pfad: '/verwaltung/mitglieder/mitgliedsarten' },

    // Beiträge & Lastschrift
    { datei: 'beitraege-vereinbarungen', konto: 'kasse', pfad: '/verwaltung/beitraege-lastschrift/beitraege' },
    { datei: 'beitraege-beitragssaetze', konto: 'kasse', pfad: '/verwaltung/beitraege-lastschrift/beitragssaetze' },
    { datei: 'beitraege-beitragslauf', konto: 'kasse', pfad: '/verwaltung/beitraege-lastschrift/beitragslauf' },
    // Prüfschritt des nächsten Beitragsjahres: Mandat gesperrt nach Rücklastschrift, verfallen (Handbuch-Daten)
    { datei: 'beitraege-beitragslauf-pruefen', konto: 'kasse', pfad: '/verwaltung/beitraege-lastschrift/beitragslauf?jahr=2027&schritt=pruefen' },
    { datei: 'beitraege-lastschrift', konto: 'kasse', pfad: '/verwaltung/beitraege-lastschrift/lastschrift' },
    { datei: 'beitraege-forderungen', konto: 'kasse', pfad: '/verwaltung/beitraege-lastschrift/forderungen' },
    { datei: 'beitraege-lastschriftlaeufe', konto: 'kasse', pfad: '/verwaltung/beitraege-lastschrift/lastschriftlaeufe' },
    { datei: 'beitraege-mahnungen', konto: 'kasse', pfad: '/verwaltung/beitraege-lastschrift/mahnungen' },
    { datei: 'beitraege-mahnstufen', konto: 'kasse', pfad: '/verwaltung/beitraege-lastschrift/mahnstufen' },

    // Kassenbuch
    { datei: 'kassenbuch-kontoumsaetze', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kontoumsaetze' },
    // Bankabruf (App\Kassenbuch\Bankabruf, 8.12.2026): Den Bank-Container gibt es beim Aufnehmen nicht. Das Skript
    // legt darum die Dateien, die er sonst schreibt, in storage/bankabruf (Herzschlag, Stand, letztes Abholen), lädt
    // neu und räumt danach wieder auf, damit die anderen Aufnahmen dieser Seite ohne Knopf bleiben.
    {
        datei: 'kassenbuch-bankabruf', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kontoumsaetze',
        schritte: async (s) => {
            bankabrufDateien(true);
            await s.reload();
            await ruhe(s);
            await s.getByText('Zuletzt von der Bank abgerufen').waitFor({ state: 'visible' });
        },
        nachher: () => bankabrufDateien(false),
    },
    {
        datei: 'kassenbuch-umsatz-buchen', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kontoumsaetze',
        // Die Spende über 50 € teilweise gebucht: darunter die Restzeile mit dem noch nicht verteilten Betrag
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Familie Beispiel' }).first().getByRole('button', { name: 'Buchen' }).click();
            await ruhe(s);
            await s.locator('.fi-modal-window input[id*="zeilen"][id$="betrag"]').first().fill('30,00');
            await s.locator('.fi-modal-window input[id$="buchungstext"]').click();
            await ruhe(s);
        },
    },
    {
        // Beitragseingang: Der Dialog schlägt die passende Forderung vor, angehakt, Kategorie vorbelegt (28.11.2026)
        datei: 'kassenbuch-umsatz-beitrag', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kontoumsaetze',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Karl Altmann' }).first().getByRole('button', { name: 'Buchen' }).click();
            await ruhe(s);
        },
    },
    {
        // Rücklastschrift mit Entgelt der Bank (10.12.2026): zwei Zeilen, Betrag ohne Entgelt und Bankgebühr
        datei: 'kassenbuch-umsatz-ruecklastschrift', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kontoumsaetze',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'RUECKLASTSCHRIFT' }).first().getByRole('button', { name: 'Buchen' }).click();
            await ruhe(s);
        },
    },
    {
        // Geldspende mit dem Buchen (28.11.2026): Kategorie Spenden, darunter Spender und Zweckbindung
        datei: 'kassenbuch-umsatz-spende', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kontoumsaetze',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Familie Beispiel' }).first().getByRole('button', { name: 'Buchen' }).click();
            await ruhe(s);
            const fenster = s.locator('.fi-modal-window:visible');
            await fenster.locator('.fi-select-input-btn').first().click();
            await s.getByRole('option', { name: 'Spenden', exact: true }).click();
            await ruhe(s);
        },
    },
    {
        // Zwei Teilüberweisungen einer Förderung (Überweisungslimit) markiert und gemeinsam gebucht (24.11.2026)
        datei: 'kassenbuch-gemeinsam-buchen', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kontoumsaetze',
        schritte: async (s) => {
            for (const teil of ['Förderung Schulgarten Teil 1', 'Förderung Schulgarten Teil 2']) {
                await s.locator('table tbody tr', { hasText: teil }).first().locator('input[type=checkbox]').check();
            }
            await ruhe(s);
            await knopf(s, 'Gemeinsam buchen');
            await ruhe(s);
        },
    },
    {
        // Projekt beim Buchen anlegen (24.11.2026): das „+“ am Projektfeld der ersten Buchungszeile
        datei: 'kassenbuch-projekt-anlegen', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kontoumsaetze',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Familie Beispiel' }).first().getByRole('button', { name: 'Buchen' }).click();
            await ruhe(s);
            await s.locator('.fi-modal-window').getByRole('button', { name: 'Projekt anlegen' }).first().click();
            await ruhe(s);
            await s.locator('.fi-modal-window input[id$="bezeichnung"]').last().fill('Spenden Schulgarten');
        },
    },
    { datei: 'kassenbuch-kassenbuch', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kassenbuch' },
    {
        // Partner im Dialog anlegen (Abkürzung A5, 28.11.2026): „+“ am Spender-Feld mit Dublettenhinweis
        datei: 'partner-anlegen', konto: 'kasse', pfad: '/verwaltung/spenden/dauerspenden',
        schritte: async (s) => {
            await knopf(s, 'Dauerspende anlegen');
            await s.locator('.fi-modal-window').getByRole('button', { name: 'Partner anlegen' }).first().click();
            await ruhe(s);
            await s.locator('.fi-modal-window input[id$="vorname"]').last().fill('Sabine');
            await s.locator('.fi-modal-window input[id$="nachname"]').last().fill('Hoffmann');
            await s.locator('.fi-modal-window input[id$="email"]').last().click();
            await ruhe(s);
        },
    },
    {
        // Fenster einer Buchung als Arbeitsplatz (23.11.2026): Knopfleiste, links Umsätze und Zeilen,
        // rechts Belege mit Summe und „Weitere Dokumente“ (11.7)
        datei: 'kassenbuch-buchung-ansehen', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kassenbuch',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Kuchenverkauf Elternabend' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
        },
    },
    {
        // Eigenbeleg direkt aus der Buchung (27.11.2026): vorbelegt mit Datum, fehlendem Betrag, Gegenpartei und Buchungstext
        datei: 'kassenbuch-buchung-eigenbeleg', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kassenbuch',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Stromabschlag Vereinsheim' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await s.locator('.fi-modal-window:visible').getByRole('button', { name: 'Eigenbeleg', exact: true }).first().click();
            await ruhe(s);
        },
    },
    {
        // Informationen zur Buchung und „gleiche Datei wie Beleg …“ (24.11.2026): dieselbe Entgeltaufstellung zweimal
        datei: 'kassenbuch-buchung-informationen', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kassenbuch',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Kontoführung Januar' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
        },
    },
    {
        // Kontoumsatz als Fenster über der Buchung (24.11.2026): Bankangaben und der Auszug, der eigene hervorgehoben
        datei: 'kassenbuch-buchung-umsatz', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kassenbuch',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Kontoführung März' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await s.locator('.fi-modal-window:visible').getByRole('button', { name: 'ansehen', exact: true }).first().click();
            await ruhe(s);
        },
    },
    {
        // Beleg-PDF in der Fundus-Vorschau über der Buchung statt im Browser-Tab (24.11.2026)
        datei: 'kassenbuch-buchung-beleg', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kassenbuch',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Kontoführung März' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await s.locator('.fi-modal-window:visible').getByRole('button', { name: 'Datei', exact: true }).first().click();
            await ruhe(s);
            await pdfImRahmenZeigen(s, 'iframe[name="dokumentvorschau"]');
        },
    },
    {
        // Menü ⋯ › „Dokument anhängen“: vorhandenes Dokument oder neue Datei, als Anlage ohne Belegnummer
        datei: 'kassenbuch-dokument-anhaengen', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kassenbuch',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Kontoführung Januar' }).first()
                .getByRole('button', { name: 'Weitere Aktionen' }).click();
            await ruhe(s);
            await s.locator('.fi-dropdown-panel:visible').getByText('Dokument anhängen').first().click();
            await ruhe(s);
        },
    },
    {
        // „Korrigieren“ im Fenster der Buchung: falsch erfasste Buchung verwerfen und gleich neu buchen (23.11.2026)
        datei: 'kassenbuch-korrigieren', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kassenbuch',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Kontoführung Januar' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await s.locator('.fi-modal-window:visible').getByRole('button', { name: 'Korrigieren' }).first().click();
            await ruhe(s);
        },
    },
    { datei: 'kassenbuch-belege', konto: 'kasse', pfad: '/verwaltung/kassenbuch/belege' },
    {
        datei: 'kassenbuch-belege-buchungen-zuordnen', konto: 'kasse', pfad: '/verwaltung/kassenbuch/belege',
        // Die Demo-Rechnung ohne Buchung: die Liste zeigt die Buchungen um ihr Datum, eine davon angehakt
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Bäckerei Krause' }).first().getByRole('button', { name: 'Buchungen zuordnen' }).click();
            await ruhe(s);
            await s.locator('.fi-modal-window label', { hasText: 'Kontoführung Januar' }).first().click();
            await ruhe(s);
        },
    },
    {
        // Rechnung per GiroCode bezahlen (10.6.2): die Demo-Rechnung mit Beispiel-IBAN, Code und Warnung zur ersten Zahlung
        datei: 'kassenbuch-beleg-bezahlen', konto: 'kasse', pfad: '/verwaltung/kassenbuch/belege',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Bäckerei Krause' }).first().getByRole('button', { name: 'Bezahlen' }).click();
            await ruhe(s);
        },
    },
    { datei: 'kassenbuch-geldkonten', konto: 'kasse', pfad: '/verwaltung/kassenbuch/geldkonten' },
    { datei: 'kassenbuch-projekte', konto: 'kasse', pfad: '/verwaltung/kassenbuch/projekte' },
    // Rücklagen (10.9): Liste mit überfälliger Zweckrücklage, dazu „Bilden …“ an der freien Rücklage mit der Empfehlung
    { datei: 'kassenbuch-ruecklagen', konto: 'kasse', pfad: '/verwaltung/kassenbuch/ruecklagen' },
    {
        datei: 'kassenbuch-ruecklage-bilden', konto: 'kasse', pfad: '/verwaltung/kassenbuch/ruecklagen',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Freie Rücklage' }).first().getByRole('button', { name: /Bilden/ }).click();
            await ruhe(s);
        },
    },
    { datei: 'kassenbuch-abschluss', konto: 'kasse', pfad: '/verwaltung/kassenbuch/geschaeftsjahre' },

    // Vorstand
    { datei: 'vorstand-besetzung', konto: 'vorsitz', pfad: '/verwaltung/vorstand/besetzung' },
    { datei: 'vorstand-gremien', konto: 'vorsitz', pfad: '/verwaltung/vorstand/gremien' },
    { datei: 'vorstand-nach-der-wahl', konto: 'vorsitz', pfad: '/verwaltung/vorstand/nach-der-wahl' },
    { datei: 'vorstand-beschluesse', konto: 'vorsitz', pfad: '/verwaltung/vorstand/beschluesse' },
    { datei: 'vorstand-abstimmungen', konto: 'vorsitz', pfad: '/verwaltung/vorstand/abstimmungen' },

    // Anträge
    { datei: 'antraege-liste', konto: 'vorsitz', pfad: '/verwaltung/vorstand/antraege' },
    {
        datei: 'antraege-akte', konto: 'vorsitz', pfad: '/verwaltung/vorstand/antraege',
        schritte: async (s) => { await zeileOeffnen(s, 'A-2026-001'); },
    },
    // Auszahlung erfassen (13.7, A9): per Überweisungsdatei an das Konto der Schule vorbelegt
    {
        datei: 'antraege-auszahlung', konto: 'vorsitz', pfad: '/verwaltung/vorstand/antraege/akte?antrag=3',
        schritte: async (s) => {
            await s.getByRole('button', { name: 'Auszahlung erfassen' }).click();
            await ruhe(s);
        },
    },
    { datei: 'antraege-foerderstufen', konto: 'vorsitz', pfad: '/verwaltung/vorstand/foerderstufen' },
    { datei: 'antraege-formular', konto: null, pfad: '/formulare/foerderantrag' },

    // Versammlungen
    { datei: 'versammlungen-liste', konto: 'vorsitz', pfad: '/verwaltung/vorstand/versammlungen' },
    {
        datei: 'versammlungen-akte', konto: 'vorsitz', pfad: '/verwaltung/vorstand/versammlungen',
        schritte: async (s) => { await zeileLink(s, 'Aula', 'versammlungen/akte'); },
    },

    // Vereinsleben
    { datei: 'vereinsleben-veranstaltungen', konto: 'schrift', pfad: '/verwaltung/verein/veranstaltungen' },
    {
        datei: 'vereinsleben-helferplan', konto: 'schrift', pfad: '/verwaltung/verein/veranstaltungen',
        schritte: async (s) => { await zeileLink(s, 'Winterbasar', 'veranstaltungen/helfer'); },
    },
    {
        datei: 'vereinsleben-anmeldungen', konto: 'schrift', pfad: '/verwaltung/verein/veranstaltungen',
        schritte: async (s) => { await zeileOeffnen(s, 'Elternabend'); },
    },
    { datei: 'vereinsleben-inventar', konto: 'kasse', pfad: '/verwaltung/verein/inventar' },

    // Post & Dokumente
    { datei: 'post-dokumente', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=alle' },
    { datei: 'post-dokumentklassen', konto: 'vorsitz', pfad: '/verwaltung/post/dokumentklassen' },
    // Eingangskorb „Formulare“ mit dem bewilligten Antrag der Förderideen-Plattform und dem Dialog „Mit Beschluss übernehmen“ (13.3, 2.12.2026)
    { datei: 'post-formulare', konto: 'vorsitz', pfad: '/verwaltung/post/formulare' },
    {
        datei: 'post-formulare-beschluss', konto: 'vorsitz', pfad: '/verwaltung/post/formulare',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Zwei Mikroskope' }).first().getByRole('button', { name: 'Mit Beschluss übernehmen' }).click();
            await s.locator('.fi-modal-window:visible').waitFor();
            await ruhe(s);
        },
    },
    // Reiter „Eingang“: noch ohne Art, mit dem Vorschlag der Erkennung und der Spalte „KI“ (wartet, läuft, Fehler; 11.7, 11.9)
    { datei: 'post-dokumente-eingang', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=eingang' },
    {
        // Mehrere Dateien, Ordner, ZIP (11.7, 23.11.2026)
        datei: 'post-dokumente-ablegen', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=alle',
        schritte: async (s) => {
            await s.getByRole('button', { name: 'Dokumente ablegen' }).click();
            await ruhe(s);
        },
    },
    {
        // Im Eingang löschen, markiert (11.7, 23.11.2026)
        datei: 'post-dokumente-loeschen', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=eingang',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Scan Posteingang' }).locator('input[type=checkbox]').check();
            await ruhe(s);
            await s.getByRole('button', { name: /Markierte löschen/ }).click();
            await ruhe(s);
            await s.getByLabel('Grund').fill('doppelt hochgeladen');
        },
    },
    {
        // ⋮ › Bezug: woran das Dokument hängt, mit Zielauswahl (11.7, 23.11.2026). Das Schreiben ist erledigt,
        // darum „Erledigte: anzeigen“
        datei: 'post-dokument-bezug', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=alle&tableFilters[erledigt][value]=',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Absprache Kuchenverkauf' }).first()
                .locator('.fi-dropdown-trigger button, .fi-dropdown-trigger').last().click();
            await ruhe(s);
            await s.locator('.fi-dropdown-panel').getByText('Bezug', { exact: true }).first().click();
            await ruhe(s);
        },
    },
    {
        // Ansehen und einordnen (11.7, 23.11.2026): links die Quittung, rechts Art und Belegfelder
        datei: 'post-dokument-einordnen', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=alle',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Quittung Getränkemarkt' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await pdfImRahmenZeigen(s, 'iframe[name="dokumentvorschau"]');
        },
    },
    {
        // Derselbe Dialog nach dem Berichtigen (10.6.1): Die KI las 64,20 statt 46,20. Nach dem Berichtigen bietet Fundus die
        // Kartenzahlung über 46,20 € an (HandbuchDatenSeeder::kartenzahlung)
        datei: 'post-dokument-einordnen-umsatz', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=alle',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Quittung Getränkemarkt' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await pdfImRahmenZeigen(s, 'iframe[name="dokumentvorschau"]');
            const betrag = s.getByLabel('Betrag in €');
            await betrag.fill('46,20');
            // Verlassen des Felds: Fundus sucht neu und bietet die Kartenzahlung an
            await betrag.blur();
            const umsatz = s.getByLabel('Kontoumsatz zuordnen (optional)');
            await umsatz.locator('option', { hasText: 'Getränkemarkt' }).waitFor({ state: 'attached' });
            await umsatz.selectOption({ index: 1 });
            await s.locator('.fi-fo-field-label-content', { hasText: 'Kategorie' }).waitFor();
            await s.waitForTimeout(400);
            await s.getByText('Kontoumsatz zuordnen (optional)').evaluate((el) => el.scrollIntoView({ block: 'center' }));
        },
    },
    {
        // ⋮ › Ändern (11.7, 24.11.2026): Quittung mit festgeschriebener Buchung, Schalter „Buchung stornieren und neu
        // erfassen“ eingeschaltet, damit Klasse und Belegfelder offen sind (HandbuchDatenSeeder::festgeschriebeneQuittung)
        datei: 'post-dokument-aendern', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=alle&tableFilters[erledigt][value]=',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Quittung Bäckerei Sommerfest' }).first()
                .locator('.fi-dropdown-trigger button, .fi-dropdown-trigger').last().click();
            await ruhe(s);
            // Jede Zeile hat ein Menü mit „Ändern“; nur das geöffnete ist sichtbar
            await s.locator('.fi-dropdown-panel:visible').getByText('Ändern', { exact: true }).first().click();
            await ruhe(s);
            await pdfImRahmenZeigen(s, 'iframe[name="dokumentvorschau"]');
            await s.getByRole('switch', { name: 'Buchung stornieren und neu erfassen' }).click();
            await s.locator('.fi-fo-field-label-content', { hasText: 'Kategorie der neuen Buchung' }).waitFor();
            await s.getByLabel('Betrag in €').fill('34,80');
            await s.getByLabel('Begründung').fill('Betrag falsch abgelesen: 34,80 statt 38,40 €');
            // Oben anfangen: Stand des Belegs und der Schalter sind das Wichtigste im Bild
            await s.getByRole('switch', { name: 'Buchung stornieren und neu erfassen' }).evaluate((el) => el.scrollIntoView({ block: 'center' }));
            await s.waitForTimeout(400);
        },
    },
    {
        // Eine hochgeladene E-Mail in der Vorschau (11.7, 24.11.2026): Kopf, Anhänge mit Link aufs
        // abgelegte PDF, Text im sandbox-Rahmen; rechts das Einordnen (HandbuchDatenSeeder::hochgeladeneMail)
        datei: 'post-dokument-eml', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=eingang',
        schritte: async (s) => {
            // Die PDF-Anlage trägt den Betreff im Titel; gemeint ist die Mail selbst
            await s.locator('table tbody tr', { hasText: 'E-Mail: Ihre Rechnung Nr. 7' }).filter({ hasNotText: 'Anlage' }).first()
                .getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await s.locator('iframe[title="Inhalt der E-Mail"]').waitFor();
            await s.waitForTimeout(400);
        },
    },
    {
        // Kündigung aus dem Posteingang in einem Schritt (9.12.2026): Mail von unbekannter Adresse, Mitglied nach dem
        // Namen vorgeschlagen, neue Adresse hinterlegen, Austritt zum Ende des Geschäftsjahres (HandbuchDatenSeeder::korrespondenz)
        datei: 'post-dokument-kuendigung', konto: 'schrift', pfad: '/verwaltung/post/dokumente?reiter=eingang',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Kündigung meiner Mitgliedschaft' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await s.getByLabel('Dokumentklasse').selectOption({ label: 'Kündigung' });
            await ruhe(s);
            // Der Vorschlag nach dem Namen steht in der Auswahl „Mitglied“
            await s.locator('.fi-fo-field').filter({ has: s.getByText('Mitglied', { exact: true }) }).first().locator('.fi-select-input-btn, button').first().click();
            await s.getByRole('option', { name: /Lukas Richter/ }).first().click();
            await s.getByText('beim Mitglied hinterlegen').waitFor();
            await ruhe(s);
        },
    },
    {
        // Ansehen eines Stapels mit mehreren Schriftstücken: nur Vorschau und Angaben, dazu „In ‚Eingang bearbeiten' teilen“
        datei: 'post-dokument-ansehen', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=eingang',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Scan Posteingang' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await pdfImRahmenZeigen(s, 'iframe[name="dokumentvorschau"]');
        },
    },
    {
        // Eingelesener Kontoauszug (camt): Umsätze statt XML, Link in die Kontoumsätze. Er ist erledigt, darum „Erledigte: anzeigen“
        datei: 'post-kontoauszug-ansehen', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=bereich-finanzen&tableFilters[erledigt][value]=',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Kontoauszug Girokonto' }).filter({ hasNotText: '(PDF)' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
        },
    },
    {
        // PDF-Kontoauszug prüfen (10.7): dieselben Felder wie nach dem Hochladen unter Kontoumsätze
        datei: 'kassenbuch-auszug-pdf', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=alle',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: '(PDF)' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await pdfImRahmenZeigen(s, 'iframe[name="dokumentvorschau"]');
        },
    },
    {
        // KI-Vorbelegung (11.9): Beitrittserklärung mit fertigem Vorschlag. Aufnehmen darf die Schriftführung; Konto und
        // Mandat sind für sie ausgegraut (kein Demo-Konto hat beide Rechte)
        datei: 'post-dokumente-aufnahme', konto: 'schrift', pfad: '/verwaltung/post/dokumente?reiter=alle',
        schritte: async (s) => {
            // Seit dem Einordnen in „Ansehen“ steht die Aktion im Menü der Zeile (⋮)
            await s.locator('table tbody tr', { hasText: 'Beitrittserklärung Sommerfeld' }).first()
                .locator('.fi-dropdown-trigger button, .fi-dropdown-trigger').last().click();
            await ruhe(s);
            await s.locator('.fi-dropdown-panel').getByText('Als Mitglied aufnehmen').first().click();
            await ruhe(s);
        },
    },
    {
        // Eingang bearbeiten (10.6.1, 11.7, 11.9): gelesener Scan mit Rechnung und Schreiben; die Kasse sieht Rechnungen
        datei: 'post-eingang', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=eingang',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Scan Posteingang' }).first()
                .getByRole('link', { name: 'Eingang bearbeiten' }).click();
            await ruhe(s);
        },
    },
    {
        // Schriftstücke im Eingang anlegen (26.11.2026: Teile bleiben im Eingang): die Rückfrage
        datei: 'post-eingang-anlegen', konto: 'kasse', pfad: '/verwaltung/post/dokumente?reiter=eingang',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Scan Posteingang' }).first()
                .getByRole('link', { name: 'Eingang bearbeiten' }).click();
            await ruhe(s);
            await s.getByRole('button', { name: /Schriftstücke anlegen/ }).first().click();
            await ruhe(s);
        },
    },
    { datei: 'post-e-mails', konto: 'schrift', pfad: '/verwaltung/post/e-mails' },
    {
        // Rückläufer ansehen: Zustellbericht und die ursprüngliche Mail
        datei: 'post-e-mail-ruecklaeufer', konto: 'schrift', pfad: '/verwaltung/post/e-mails',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Undelivered' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
        },
    },
    {
        // Mailfenster mit Partnerfeld und Absenderprüfung (5.12.2026, W5/W6)
        datei: 'post-e-mail-ansehen', konto: 'schrift', pfad: '/verwaltung/post/e-mails',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Helferabend' }).first().getByRole('button', { name: 'Ansehen' }).click();
            await ruhe(s);
            await s.getByText('beim Partner hinterlegt').waitFor();
        },
    },
    {
        // Antworten wie eine Mail am Partner: Vorlage, Anrede und Gruß, Platzhalter mit Werten (1.12.2026)
        datei: 'post-e-mail-antworten', konto: 'schrift', pfad: '/verwaltung/post/e-mails',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Frage zum Mitgliedsbeitrag' }).first().getByRole('button', { name: 'Antworten' }).click();
            await s.locator('.ProseMirror').waitFor();
            await ruhe(s);
            // Die Lücke ‹antworttext› markieren und überschreiben
            await s.locator('.ProseMirror p', { hasText: '‹antworttext›' }).click({ clickCount: 3 });
            await s.keyboard.type('vielen Dank für Ihre Frage. Den Beitrag ziehen wir am 15. März ein; vorher bekommen Sie eine Vorabankündigung.');
            await s.waitForTimeout(300);
        },
    },
    {
        // Weiterleiten an eine freie Adresse mit Begleittext (24.11.2026)
        datei: 'post-e-mail-weiterleiten', konto: 'schrift', pfad: '/verwaltung/post/e-mails',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Ihre Rechnung Nr. 7' }).first().getByRole('button', { name: 'Weiterleiten' }).click();
            await ruhe(s);
            await s.getByLabel('andere Adresse').check();
            await ruhe(s);
            await s.getByLabel('E-Mail-Adresse').fill('steuerberatung@example.net');
            await s.getByLabel('Begleittext (optional)').fill('Hallo, anbei die Rechnung der Druckerei für die Buchhaltung.\nViele Grüße');
            await s.waitForTimeout(300);
        },
    },
    { datei: 'post-vorlagen', konto: 'schrift', pfad: '/verwaltung/post/vorlagen' },
    {
        datei: 'post-texteditor', konto: 'schrift', pfad: '/verwaltung/post/vorlagen',
        schritte: async (s) => { await s.getByRole('button', { name: 'Neue Fassung' }).first().click(); await s.locator('.ProseMirror').waitFor(); await s.waitForTimeout(600); },
    },
    {
        // E-Mail-Vorschau mit Logo rechts oben und festem Anhang (Satzung)
        datei: 'post-vorlage-vorschau', konto: 'schrift', pfad: '/verwaltung/post/vorlagen',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Begrüßung mit Mandatsbestätigung' }).filter({ hasNotText: '(Brief)' }).first()
                .getByRole('button', { name: 'Vorschau (E-Mail)' }).first().click();
            await ruhe(s);
        },
    },
    { datei: 'post-aussendungen', konto: 'schrift', pfad: '/verwaltung/post/aussendungen' },
    {
        // Mit gewähltem Zweck: je Versandweg die einzige passende Vorlage ist vorausgewählt (11.3, 27.11.2026)
        datei: 'post-aussendung-vorbereiten', konto: 'schrift', pfad: '/verwaltung/post/aussendungen',
        schritte: async (s) => {
            await knopf(s, 'Aussendung vorbereiten');
            const fenster = s.locator('.fi-modal-window:visible');
            const nativ = fenster.locator('select').first();
            if (await nativ.count() > 0) {
                await nativ.selectOption({ label: 'Einladung zur Mitgliederversammlung' });
            } else {
                await fenster.locator('.fi-select-input-btn').first().click();
                await s.getByRole('option', { name: 'Einladung zur Mitgliederversammlung' }).click();
            }
            await ruhe(s);
        },
    },
    // Empfänger einer vorbereiteten Aussendung mit Häkchen zum Herausnehmen (11.3, 27.11.2026)
    {
        datei: 'post-aussendung-empfaenger', konto: 'schrift', pfad: '/verwaltung/post/aussendungen',
        schritte: async (s) => { await s.locator('table tbody tr').first().getByRole('button', { name: 'Empfänger' }).click(); await s.locator('.fi-modal-window:visible').waitFor(); await s.waitForTimeout(800); },
    },
    { datei: 'post-ausgang', konto: 'schrift', pfad: '/verwaltung/post/ausgang' },
    // Lesen und entscheiden in einem Fenster: Freigeben, Freigeben und nächste, Verwerfen unten (11.3, 28.11.2026)
    {
        datei: 'post-ausgang-ansehen', konto: 'schrift', pfad: '/verwaltung/post/ausgang',
        schritte: async (s) => { await s.locator('table tbody tr').first().getByRole('button', { name: 'Ansehen' }).click(); await s.locator('.fi-modal-window:visible').waitFor(); await s.waitForTimeout(800); },
    },
    {
        datei: 'post-ausgang-bearbeiten', konto: 'schrift', pfad: '/verwaltung/post/ausgang',
        schritte: async (s) => { await s.locator('table tbody tr').first().getByRole('button', { name: 'Bearbeiten' }).click(); await s.locator('.fi-modal-window:visible').waitFor(); await s.waitForTimeout(800); },
    },
    // Gesamtansicht aller ausgehenden Post mit Stand (11.3, 1.12.2026)
    { datei: 'post-postausgang', konto: 'schrift', pfad: '/verwaltung/post/postausgang' },
    { datei: 'post-briefstapel', konto: 'schrift', pfad: '/verwaltung/post/briefstapel' },
    { datei: 'post-automatische-nachrichten', konto: 'vorsitz', pfad: '/verwaltung/post/automatische-nachrichten' },

    // Verwaltung und Einrichtung
    { datei: 'verwaltung-einrichtung', konto: 'vorsitz', pfad: '/verwaltung/verwaltung/einrichtung' },
    {
        datei: 'verwaltung-einrichtung-gruppe', konto: 'vorsitz', pfad: '/verwaltung/verwaltung/einrichtung?reiter=post',
        schritte: async (s) => { await s.locator('.ein-bearbeiten').nth(1).click(); await s.locator('.fi-modal-window:visible').waitFor(); await s.waitForTimeout(600); },
    },
    // Thema Mitglieder & Portal mit der Gruppe „Portal: was Mitglieder selbst tun können“ (15.2, 27.11.2026)
    {
        datei: 'verwaltung-einrichtung-portal', konto: 'vorsitz', pfad: '/verwaltung/verwaltung/einrichtung?reiter=mitglieder',
        schritte: async (s) => { await s.getByText('Portal: was Mitglieder selbst tun können').evaluate((e) => e.scrollIntoView({ block: 'start' })); await s.waitForTimeout(400); },
    },
    // Thema Mitglieder & Portal mit dem Kasten „Adressverzeichnis: Stand“ (18.7, E-55, 30.11.2026)
    {
        datei: 'verwaltung-einrichtung-adressen', konto: 'vorsitz', pfad: '/verwaltung/verwaltung/einrichtung?reiter=mitglieder',
        schritte: async (s) => { await s.getByText('Adressverzeichnis: Stand').evaluate((e) => e.scrollIntoView({ block: 'start' })); await s.waitForTimeout(400); },
    },
    // Thema Dokumente & Ablage mit dem Kasten „KI-Dienst für Dokumente: Stand“ (11.9, 23.11.2026)
    { datei: 'verwaltung-einrichtung-ki', konto: 'vorsitz', pfad: '/verwaltung/verwaltung/einrichtung?reiter=dokumente' },
    { datei: 'verwaltung-benutzer', konto: 'admin', pfad: '/verwaltung/verwaltung/benutzer' },
    { datei: 'verwaltung-rollen', konto: 'vorsitz', pfad: '/verwaltung/verwaltung/rollen' },
    { datei: 'verwaltung-rechte', konto: 'admin', pfad: '/verwaltung/verwaltung/rechte' },
    // Schnittstellen im Menü „Zugang“ und das Sicherheitstoken mit Kopierknopf (13.3, 2.12.2026)
    { datei: 'verwaltung-schnittstellen', konto: 'admin', pfad: '/verwaltung/verwaltung/schnittstellen' },
    {
        datei: 'verwaltung-schnittstellen-token', konto: 'admin', pfad: '/verwaltung/verwaltung/schnittstellen',
        schritte: async (s) => {
            await s.locator('table tbody tr', { hasText: 'Förderideen-Plattform' }).first().getByRole('button', { name: 'Token anzeigen' }).click();
            await s.locator('.fi-modal-window:visible').waitFor();
            await ruhe(s);
        },
    },
    { datei: 'verwaltung-aenderungsprotokoll', konto: 'vorsitz', pfad: '/verwaltung/verwaltung/aenderungsprotokoll' },
    { datei: 'verwaltung-anmeldeprotokoll', konto: 'vorsitz', pfad: '/verwaltung/verwaltung/anmeldeprotokoll' },
    { datei: 'verwaltung-sicherung', konto: 'admin', pfad: '/verwaltung/verwaltung/sicherung', ganz: true },
    { datei: 'verwaltung-loeschliste-ablage', konto: 'vorsitz', pfad: '/verwaltung/verwaltung/loeschliste-ablage' },

    // Berichte
    { datei: 'berichte-statistik', konto: 'vorsitz', pfad: '/verwaltung/berichte/statistik' },
    { datei: 'berichte-steuer', konto: 'kasse', pfad: '/verwaltung/berichte/steuer' },
    {
        // Prüfpfad rückwärts (10.14, 24.11.2026): eine Zahl im Bericht öffnet das Kassenbuch mit den Buchungszeilen
        // dahinter und ihrer Summe. Hier die erste Einnahme-Kategorie des wirtschaftlichen Geschäftsbetriebs
        datei: 'kassenbuch-pruefpfad', konto: 'kasse', pfad: '/verwaltung/berichte/steuer',
        schritte: async (s) => {
            await s.locator('section', { has: s.locator('h3', { hasText: /^Wirtschaftlicher Geschäftsbetrieb$/ }) })
                .locator('tbody tr').first().locator('a.bericht-verweis').last().click();
            await ruhe(s);
        },
    },
    {
        // Rücklagenspiegel und Mittelverwendungsrechnung (10.9) weiter unten im Bericht
        datei: 'berichte-ruecklagenspiegel', konto: 'kasse', pfad: '/verwaltung/berichte/steuer',
        schritte: async (s) => {
            await s.locator('h3', { hasText: /^Rücklagenspiegel/ }).first().evaluate((el) => window.scrollTo(0, el.getBoundingClientRect().top + window.scrollY - 80));
            await ruhe(s);
        },
    },
    // Vermögensstatistik mit Sankey (Fachkonzept 16, 24.11.2026): oberer Teil mit Diagramm
    { datei: 'berichte-vermoegen', konto: 'kasse', pfad: '/verwaltung/berichte/vermoegen' },
    { datei: 'berichte-kassenpruefung', konto: 'kasse', pfad: '/verwaltung/berichte/kassenpruefung' },
    { datei: 'berichte-jahresbericht', konto: 'vorsitz', pfad: '/verwaltung/berichte/jahresbericht?jahr=2026' },
    { datei: 'berichte-system', konto: 'admin', pfad: '/verwaltung/berichte/system' },

    // Portal und öffentliche Formulare
    { datei: 'portal-anmeldung', konto: null, pfad: '/portal/anmelden' },
    { datei: 'portal-start', konto: 'portal', pfad: '/portal' },
    { datei: 'portal-beitraege', konto: 'portal', pfad: '/portal/beitraege' },
    { datei: 'portal-kontaktdaten', konto: 'portal', pfad: '/portal/kontaktdaten' },
    // Adresssuche im Portal (18.7, 27.11.2026). Der Server zeigt das Feld nur mit geladenem Adressverzeichnis (die
    // Handbuch-Daten legen ein kleines an); die Vorschläge fängt Playwright im Browser ab, damit die Aufnahme gleich bleibt.
    {
        datei: 'portal-adresssuche', konto: 'portal', pfad: '/portal/kontaktdaten',
        schritte: async (s) => {
            await s.route('**/portal/kontaktdaten/adressvorschlaege*', (anfrage) => anfrage.fulfill({ json: [
                { text: 'Lindenhofstraße 12, 68163 Mannheim (Lindenhof)', felder: { strasse: 'Lindenhofstraße', hausnummer: '12', plz: '68163', ort: 'Mannheim', land: 'DE' } },
                { text: 'Lindenhofplatz 12, 68163 Mannheim (Lindenhof)', felder: { strasse: 'Lindenhofplatz', hausnummer: '12', plz: '68163', ort: 'Mannheim', land: 'DE' } },
                { text: 'Lindenstraße 12, 68239 Mannheim (Seckenheim)', felder: { strasse: 'Lindenstraße', hausnummer: '12', plz: '68239', ort: 'Mannheim', land: 'DE' } },
            ] }));
            const feld = s.getByRole('combobox', { name: 'Anschrift suchen' }).first();
            if (!(await feld.isVisible())) {
                throw new Error('Suchfeld fehlt: Handbuch-Daten neu aufsetzen (sie laden ein kleines Adressverzeichnis)');
            }
            await feld.pressSequentially('Lindenhofstr 12', { delay: 20 });
            await s.getByRole('option').first().waitFor();
            await ruhe(s);
        },
    },
    { datei: 'portal-versammlung', konto: 'portal', pfad: '/portal/versammlung' },
    // Abgelaufener Link aus einer E-Mail (27.11.2026): verständliche Seite statt „403 Invalid signature“
    { datei: 'portal-link-abgelaufen', konto: null, pfad: '/portal/anmeldelink/1?expires=1&signature=abgelaufen' },
    // Lückenliste 25.11.2026: neue Masken
    { datei: 'vorstand-themen', konto: 'vorsitz', pfad: '/verwaltung/vorstand/themen/akte?thema=1' },
    { datei: 'vorstand-aufgaben', konto: 'vorsitz', pfad: '/verwaltung/vorstand/aufgaben' },
    { datei: 'vorstand-sitzung', konto: 'vorsitz', pfad: '/verwaltung/vorstand/sitzungen/akte?sitzung=1' },
    { datei: 'vorstand-regelwerke', konto: 'vorsitz', pfad: '/verwaltung/vorstand/regelwerke' },
    { datei: 'berichte-haushaltsplan', konto: 'kasse', pfad: '/verwaltung/berichte/haushaltsplan' },
    { datei: 'vereinsleben-kalender', konto: 'schrift', pfad: '/verwaltung/verein/kalender' },
    // Wiedervorlagen für alles unter Start (1.12.2026)
    { datei: 'start-wiedervorlagen', konto: 'vorsitz', pfad: '/verwaltung/start/wiedervorlagen' },
    // Pflichtenkalender: Abgabe- und Meldepflichten zum Übernehmen (3.12.2026)
    { datei: 'start-pflichtenkalender', konto: 'vorsitz', pfad: '/verwaltung/start/pflichten' },
    { datei: 'mitglieder-dubletten', konto: 'schrift', pfad: '/verwaltung/mitglieder/dubletten' },
    // Zusammenführen mit beiden Einträgen nebeneinander, gemeinsames Konto (26.11.2026)
    {
        datei: 'mitglieder-dubletten-zusammenfuehren', konto: 'schrift', pfad: '/verwaltung/mitglieder/dubletten',
        schritte: async (s) => {
            await s.locator('tr', { hasText: 'Jonas Zeller' }).first().getByRole('button', { name: 'Zusammenführen …' }).click();
            await ruhe(s);
        },
    },
    {
        datei: 'mitglieder-partneransicht-gemeinsames-konto', konto: 'kasse', pfad: '/verwaltung/mitglieder/partner',
        schritte: async (s) => {
            await zeileLink(s, 'Marie Zeller', 'partner/ansicht');
            // Der Kontohinweis steht in der Übersicht direkt unter der Bankverbindung
            await reiter(s, 'uebersicht');
            await s.getByText('Dieses Konto nutzen auch').first().scrollIntoViewIfNeeded();
            await ruhe(s);
        },
    },
    {
        datei: 'mitglieder-massenaenderung', konto: 'schrift', pfad: '/verwaltung/mitglieder/mitgliedschaften',
        schritte: async (s) => {
            await s.locator('tbody input[type=checkbox]').nth(0).check();
            await s.locator('tbody input[type=checkbox]').nth(1).check();
            await ruhe(s);
            await knopf(s, 'Markierte ändern');
        },
    },
    // Listen-Import nach „Datei lesen“ und „Zuordnen und prüfen“ mit einer erfundenen Helferliste (6.4, 18.3)
    {
        datei: 'mitglieder-listen-import', konto: 'schrift', pfad: '/verwaltung/mitglieder/listen-import',
        schritte: async (s) => {
            const ordner = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'liste-'));
            const datei = path.join(ordner, 'helferliste-sommerfest.csv');
            fs.writeFileSync(datei, 'Vorname;Nachname;E-Mail;Ort\nLina;Probefeld;lina.probefeld@example.org;Mannheim\n'
                + 'Anna;Weber-Schmidt;;\nBruno;Ausgedacht;bruno.ausgedacht@example.org;Mannheim\n');
            try {
                await knopf(s, 'Datei lesen …');
                const [auswahl] = await Promise.all([s.waitForEvent('filechooser'), s.locator('.fi-modal-window:visible .filepond--label-action').click()]);
                await auswahl.setFiles(datei);
                await s.locator('.fi-modal-window:visible .filepond--item[data-filepond-item-state*="complete"], .fi-modal-window:visible .filepond--item[data-filepond-item-state="idle"]').first().waitFor();
                await s.waitForTimeout(800);
                await s.locator('.fi-modal-window:visible .fi-modal-footer-actions button').first().click();
                await ruhe(s);
            } finally {
                fs.rmSync(ordner, { recursive: true, force: true });
            }
            await knopf(s, 'Zuordnen und prüfen …');
            await s.locator('.fi-modal-window:visible button[role=switch]').click();
            await s.locator('.fi-modal-window:visible .fi-modal-footer-actions button').first().click();
            await ruhe(s);
        },
    },
    // Rechte ändern: Rolle gewählt, ihre Rechte angehakt (17.1, F12)
    {
        datei: 'verwaltung-rechte-aendern', konto: 'admin', pfad: '/verwaltung/verwaltung/rechte',
        schritte: async (s) => {
            await knopf(s, 'Rechte ändern …');
            const fenster = s.locator('.fi-modal-window:visible');
            const nativ = fenster.locator('select').first();
            if (await nativ.count() > 0) {
                await nativ.selectOption({ label: 'Schriftführung' });
            } else {
                await fenster.locator('.fi-select-input-btn').first().click();
                await s.getByRole('option', { name: 'Schriftführung' }).click();
            }
            await ruhe(s);
            await fenster.locator('input[type=text]').last().fill('Vorstandsbeschluss vom 20.11.2026');
        },
    },
    // Gegenüberstellung der Demo-Satzung: gültige Fassung und Entwurf (12.5)
    { datei: 'vorstand-regelwerk-gegenueberstellung', konto: 'vorsitz', pfad: '/verwaltung/vorstand/regelwerke/gegenueberstellung?alt=1&neu=2' },
    { datei: 'berichte-unterlagen', konto: 'vorsitz', pfad: '/verwaltung/berichte/unterlagen' },
    { datei: 'beitraege-guthaben-zurueckzahlen', konto: 'kasse', pfad: '/verwaltung/beitraege-lastschrift/guthaben-rueckzahlung' },
    { datei: 'portal-mitgliedschaft', konto: 'portal', pfad: '/portal/mitgliedschaft', ganz: true },
    { datei: 'portal-veranstaltungen', konto: 'portal', pfad: '/portal/veranstaltungen' },
    { datei: 'portal-spenden', konto: 'portal', pfad: '/portal/spenden' },
    { datei: 'portal-spendenformular', konto: null, pfad: '/formulare/spende' },
    { datei: 'portal-mitgliedsantrag', konto: null, pfad: '/formulare/mitgliedsantrag' },
    {
        // „Post lieber per E-Mail?“ hinter dem QR-Code auf Briefen (11.4, 15.1): ohne Anmeldung, mit Beispielangaben
        datei: 'portal-email-statt-brief', konto: null, pfad: '/portal/email-statt-brief/K7M2Q-9XRTB',
        schritte: async (s) => {
            await s.getByLabel('E-Mail-Adresse').fill('lina.papier@example.org');
        },
    },
    { datei: 'portal-dateien', konto: 'portal', pfad: '/portal/dateien' },
    { datei: 'post-portal-dateien', konto: 'vorsitz', pfad: '/verwaltung/post/portal-dateien' },
];

/** Konto für das Mitgliederportal (HandbuchDatenSeeder::PORTAL_EMAIL / PORTAL_KENNWORT) */
const PORTAL = { email: 'sabine.hoffmann@example.org', kennwort: 'handbuch-portal' };

// ---------------------------------------------------------------------------
// Hilfen für die Schritte
// ---------------------------------------------------------------------------

/** Einen Knopf oder Link mit dieser Beschriftung drücken und warten, bis Livewire fertig ist. */
async function knopf(seite, text) {
    await seite.getByRole('button', { name: text }).or(seite.getByRole('link', { name: text })).first().click();
    await ruhe(seite);
}

/** Das Filtermenü einer Tabellenspalte öffnen (Excel-artiger Spaltenfilter). */
async function spaltenfilterOeffnen(seite, spalte) {
    // Über die Beschriftung des Trichters: Bei zweizeiligen Zellen stehen zwei Trichter in einer Kopfzelle
    await seite.locator(`button[aria-label="Spalte ${spalte} filtern"]`).first().click();
    await ruhe(seite);
}

/** In einer Tabellenzeile mit diesem Text dem Link folgen, dessen Adresse diesen Teil enthält. */
async function zeileLink(seite, text, adressteil) {
    const zeile = seite.locator('table tbody tr', { hasText: text }).first();
    const link = zeile.locator(`a[href*="${adressteil}"]`).first();
    if (await link.count() > 0) {
        // Ein Klick auf einen Partner öffnet seit 6.12.2026 die Seitenleiste über der Liste (Linkregel V11);
        // die Aufnahmen brauchen die ganze Ansicht, wie Strg-Klick bzw. „Ganze Ansicht öffnen“.
        await seite.goto(new URL(await link.getAttribute('href'), seite.url()).toString());
    } else {
        // Ganze Zeile als Link (recordUrl): Filament legt den Link in jede Zelle
        await zeile.locator('td').nth(1).click();
    }
    await ruhe(seite);
}

/** In der Partneransicht und ähnlichen Seiten einen Reiter über die Adresse wählen (?reiter=…). */
async function reiter(seite, name) {
    const adresse = new URL(seite.url());
    adresse.searchParams.set('reiter', name);
    await seite.goto(adresse.toString());
    await ruhe(seite);
}

/** In einer Tabelle die Zeile mit diesem Text öffnen (Klick auf den Text). */
async function zeileOeffnen(seite, text) {
    // Nur sichtbare Zellen zählen: Die untere Spalte einer zweizeiligen Zelle hat eine ausgeblendete eigene Zelle
    await seite.locator('table tbody tr', { hasText: text }).first().locator('td:visible').nth(1).click();
    await ruhe(seite);
}

/**
 * Chromium ohne Bildschirm hat keinen PDF-Betrachter: Der Rahmen bliebe im Bild leer. Darum die erste Seite des PDFs
 * mit pdftoppm (Poppler) als Bild in den Rahmen setzen, so wie sie ein Browser mit Betrachter zeigt.
 */
async function pdfImRahmenZeigen(seite, rahmen) {
    const adresse = await seite.locator(rahmen).getAttribute('src');
    const antwort = await seite.request.get(new URL(adresse, seite.url()).toString());
    const ordner = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'pdf-'));
    try {
        fs.writeFileSync(path.join(ordner, 'datei.pdf'), await antwort.body());
        execFileSync('pdftoppm', ['-png', '-r', '60', '-f', '1', '-l', '1', '-singlefile', path.join(ordner, 'datei.pdf'), path.join(ordner, 'seite')]);
        const bild = fs.readFileSync(path.join(ordner, 'seite.png')).toString('base64');
        await seite.locator(rahmen).evaluate((el, b) => {
            el.removeAttribute('src');
            el.srcdoc = `<body style="margin:0;background:#525659;text-align:center"><img src="data:image/png;base64,${b}" style="max-width:90%;margin:12px auto;box-shadow:0 0 6px #0006"></body>`;
        }, bild);
        await seite.waitForTimeout(400);
    } finally {
        fs.rmSync(ordner, { recursive: true, force: true });
    }
}

async function ruhe(seite) {
    await seite.waitForLoadState('networkidle');
    // Übergänge von Menüs und Dialogen auslaufen lassen
    await seite.waitForTimeout(400);
    // Beim Seitenwechsel ohne Neuladen (E-54) meldet networkidle sofort Ruhe, und der Ladebalken kommt erst nach
    // einem Moment. Darum danach warten, bis er weg ist und die sichtbaren Bilder geladen sind.
    await seite.waitForFunction(() => !document.querySelector('#nprogress')
        && [...document.images].every((b) => b.complete || b.getBoundingClientRect().top > window.innerHeight), null, { timeout: 15000 });
    await seite.waitForTimeout(100);
}

// ---------------------------------------------------------------------------
// Ablauf
// ---------------------------------------------------------------------------

async function anmelden(kontext, konto) {
    const seite = await kontext.newPage();
    if (konto === 'portal') {
        await seite.goto(`${BASIS_URL}/portal/anmelden`);
        await seite.fill('input[name=email]', PORTAL.email);
        await seite.fill('input[name=password]', PORTAL.kennwort);
        await seite.locator('form button[type=submit]').first().click();
    } else {
        await seite.goto(`${BASIS_URL}/verwaltung/login`);
        await seite.fill('input[id$="email"]', konto);
        await seite.fill('input[type=password]', konto);
        await seite.click('button[type=submit]');
    }
    await seite.waitForLoadState('networkidle');
    await seite.close();
}

/** Gleichbleibende Bilder: Commit-Stand ausblenden, Cursor und Animationen ruhigstellen. */
async function vereinheitlichen(seite) {
    await seite.addStyleTag({ content: '*, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }' });
    await seite.evaluate(() => {
        for (const span of document.querySelectorAll('.fi-sidebar-version [title^="Commit"]')) {
            const davor = span.previousSibling;
            if (davor && davor.nodeType === Node.TEXT_NODE) {
                davor.textContent = davor.textContent.replace(/·\s*$/, '');
            }
            span.remove();
        }
    });
}

function optimieren(datei) {
    for (const [programm, argumente] of [
        ['pngquant', ['--force', '--skip-if-larger', '--quality=70-95', '--strip', '--ext', '.png', datei]],
        ['optipng', ['-quiet', '-o2', datei]],
    ]) {
        try {
            execFileSync(programm, argumente, { stdio: 'ignore' });
        } catch (fehler) {
            // pngquant meldet 98/99, wenn sich das Verkleinern nicht lohnt; fehlt ein Programm, bleibt das Bild, wie es ist
            if (fehler.code === 'ENOENT') {
                return;
            }
        }
    }
}

async function main() {
    const argumente = process.argv.slice(2);
    const nurListe = argumente.includes('--nur-liste');
    let filter = argumente.filter((a) => !a.startsWith('--'));
    if (argumente.includes('--geaendert')) {
        // Basis wählbar mit GEAENDERT_GEGEN, z. B. GEAENDERT_GEGEN=HEAD~1
        const { betroffeneAufnahmen } = require('./betroffen.cjs');
        const ergebnis = betroffeneAufnahmen(AUFNAHMEN, process.env.GEAENDERT_GEGEN || 'origin/main');
        ergebnis.grund.forEach((g) => console.log(`  ${g}`));
        if (ergebnis.ohneOberflaeche.length > 0) {
            console.log(`  Ohne eigene Maske (selbst prüfen, ob sich eine Anzeige ändert): ${ergebnis.ohneOberflaeche.join(', ')}`);
        }
        if (ergebnis.auswahl.length === 0) {
            console.log('Keine Maske geändert: keine Aufnahme nötig.');
            return;
        }
        filter = ergebnis.auswahl;
    }
    const auswahl = AUFNAHMEN.filter((a) => filter.length === 0 || filter.some((f) => a.datei.startsWith(f)));
    if (nurListe) {
        console.log(`${auswahl.length} von ${AUFNAHMEN.length} Aufnahmen:`);
        auswahl.forEach((a) => console.log(`  ${a.datei}`));
        return;
    }
    // Erst hier laden: --nur-liste geht auch ohne Playwright
    const { chromium } = require('playwright');
    if (auswahl.length === 0) {
        console.error(`Keine Aufnahme passt zu: ${filter.join(', ')}`);
        process.exit(1);
    }
    fs.mkdirSync(ZIEL, { recursive: true });
    // Deutsche Browser-Sprache. LANG/LANGUAGE braucht es zusätzlich, sonst zeigen Datumsfelder mm/dd/yyyy statt TT.MM.JJJJ.
    const browser = await chromium.launch({ args: ['--lang=de-DE'], env: { ...process.env, LANG: 'de_DE.UTF-8', LANGUAGE: 'de' } });
    const fehler = [];
    try {
        {
            const kontexte = new Map();
            const kontextFuer = async (konto) => {
                const schluessel = konto ?? '-';
                if (!kontexte.has(schluessel)) {
                    const kontext = await browser.newContext({
                        viewport: FENSTER, deviceScaleFactor: 1, locale: 'de-DE', timezoneId: 'Europe/Berlin',
                        colorScheme: 'light',
                    });
                    // Filament merkt sich das Farbschema im Browser
                    await kontext.addInitScript((wert) => { try { localStorage.setItem('theme', wert); } catch (e) { /* egal */ } },
                        'light');
                    if (konto !== null) {
                        await anmelden(kontext, konto);
                    }
                    kontexte.set(schluessel, kontext);
                }
                return kontexte.get(schluessel);
            };

            for (const a of auswahl) {
                const datei = path.join(ZIEL, `${a.datei}.png`);
                const seite = await (await kontextFuer(a.konto)).newPage();
                try {
                    await seite.goto(BASIS_URL + a.pfad);
                    await ruhe(seite);
                    // Anmeldung nicht gelungen oder abgelaufen: lieber ein Fehler als ein Bild der Anmeldeseite
                    if (a.konto !== null && /\/(login|anmelden)$/.test(new URL(seite.url()).pathname)) {
                        throw new Error('nicht angemeldet');
                    }
                    await vereinheitlichen(seite);
                    if (a.schritte) {
                        await a.schritte(seite);
                        await vereinheitlichen(seite);
                    }
                    await seite.screenshot({ path: datei, fullPage: a.ganz === true });
                    optimieren(datei);
                    console.log(`✓ ${path.relative(process.cwd(), datei)}`);
                } catch (e) {
                    fehler.push(`${a.datei}: ${e.message.split('\n')[0]}`);
                    console.error(`✗ ${a.datei}: ${e.message.split('\n')[0]}`);
                } finally {
                    await seite.close();
                    if (a.nachher) {
                        a.nachher();
                    }
                }
            }
            for (const kontext of kontexte.values()) {
                await kontext.close();
            }
        }
    } finally {
        await browser.close();
    }
    if (fehler.length > 0) {
        console.error(`\n${fehler.length} Aufnahme(n) fehlgeschlagen.`);
        process.exit(1);
    }
}

main();
