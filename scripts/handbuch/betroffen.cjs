/*
 * Welche Handbuch-Aufnahmen betrifft eine Änderung? (screenshots.cjs --geaendert)
 *
 * Warum: Alle 130 Bilder neu aufzunehmen dauert Minuten und erzeugt große Diffs, obwohl ein PR
 * meist nur eine oder zwei Masken ändert (23.11.2026: nur betroffene Masken neu erzeugen).
 *
 * Vorgehen, bewusst lieber zu viel als zu wenig:
 *   1. Geänderte Dateien gegenüber der Basis (Vorgabe origin/main) plus nicht Committetes.
 *   2. Dateien, die jede Seite betreffen (Stil, gemeinsame Bausteine, Handbuch-Daten): alle Bilder.
 *   3. Filament-Seiten (app/Filament/Seiten/…) und ihre Blade-Ansichten: über die Routen von Laravel
 *      (`php artisan route:list --json`) zur Adresse, dann alle Aufnahmen, die dort beginnen oder
 *      dorthin weitergehen. Eine Ansicht oder ein Baustein ohne eigene Route zählt für jede Seite,
 *      die ihn nennt (eine Stufe tief).
 *   4. Portal und öffentliche Formulare nach Ordner.
 *   5. Handbuch-Daten (HandbuchDatenSeeder) und neue Einträge in screenshots.cjs lösen nichts aus:
 *      die neue Aufnahme mit ihrem Namen aufnehmen (node scripts/handbuch/screenshots.cjs <name>).
 *   6. Fachlogik ohne Oberfläche (Modelle, Dienste) löst nichts aus; das Skript nennt sie, damit
 *      man selbst entscheidet, ob sich eine Anzeige ändert.
 */
'use strict';

const { execFileSync } = require('node:child_process');

// Wurzel des Repositorys, in dem man das Skript aufruft (so lässt es sich auch in einem Worktree prüfen)
const WURZEL = execFileSync('git', ['rev-parse', '--show-toplevel'], { encoding: 'utf8' }).trim();

// Änderungen hieran betreffen jede Seite
const UEBERALL = [
    /^resources\/(css|js)\//,
    /^vite\.config\./,
    /^tailwind\.config\./,
    /^lang\//,
    /^app\/Filament\/[^/]+\.php$/,          // gemeinsame Bausteine (Erlaeuterung, Betragsfeld …)
    /^app\/Filament\/(Tabelle|Spaltenfilter|Concerns|Bereiche)\//,
    /^app\/Providers\/Filament\//,
    /^resources\/views\/filament\/teile\/(kompakt|version|spaltenfilter-[a-z]+|handbuchhilfe|einstellungsknopf)\.blade\.php$/,
    /^resources\/views\/components\//,
];
// Bewusst NICHT in der Liste: HandbuchDatenSeeder und screenshots.cjs. Fast jeder PR ergänzt dort
// Daten oder eine Aufnahme für seine neue Maske; die Maske selbst steht dann ohnehin im Diff, und
// eine neue Aufnahme nimmt man mit ihrem Namen auf.

function git(...args) {
    return execFileSync('git', args, { cwd: WURZEL, encoding: 'utf8' }).split('\n').filter(Boolean);
}

function geaenderteDateien(basis) {
    const dateien = new Set([
        ...git('diff', '--name-only', `${basis}...HEAD`),
        ...git('diff', '--name-only', 'HEAD'),
        ...git('ls-files', '--others', '--exclude-standard'),
    ]);
    return [...dateien];
}

/** Klasse → Adresse aus den Laravel-Routen, z. B. App\Filament\Seiten\Mitglieder\Partnerliste → /verwaltung/mitglieder/partner */
function routen() {
    const liste = JSON.parse(execFileSync('php', ['artisan', 'route:list', '--json'], { cwd: WURZEL, encoding: 'utf8' }));
    const karte = new Map();
    for (const r of liste) {
        const klasse = String(r.action).split('@')[0];
        if (klasse.startsWith('App\\') && !karte.has(klasse)) {
            karte.set(klasse, '/' + r.uri.replace(/\{.*$/, '').replace(/\/$/, ''));
        }
    }
    return karte;
}

function klasseAusPfad(datei) {
    return 'App\\' + datei.replace(/^app\//, '').replace(/\.php$/, '').split('/').join('\\');
}

function fundstellen(text) {
    try {
        return git('grep', '-l', '-F', text, '--', 'app/', 'resources/views/');
    } catch {
        return []; // git grep endet mit 1, wenn nichts gefunden wird
    }
}

/**
 * Klassen, die einen Text nennen (für Ansichten und Bausteine ohne eigene Route). Nennt eine andere
 * Ansicht den Text (@include), zählt, wer diese Ansicht nennt; höchstens drei Stufen.
 */
function nennendeKlassen(text, tiefe = 0) {
    const klassen = [];
    for (const datei of fundstellen(text)) {
        if (datei.endsWith('.php') && datei.startsWith('app/')) {
            klassen.push(klasseAusPfad(datei));
        } else if (tiefe < 3 && datei.endsWith('.blade.php')) {
            klassen.push(...nennendeKlassen(ansichtsname(datei), tiefe + 1));
        }
    }
    return klassen;
}

function ansichtsname(datei) {
    return datei.replace(/^resources\/views\//, '').replace(/\.blade\.php$/, '').split('/').join('.');
}

/**
 * @param {Array<{datei: string, pfad: string, schritte?: Function}>} aufnahmen
 * @returns {{auswahl: string[], grund: string[], ohneOberflaeche: string[]}}
 */
function betroffeneAufnahmen(aufnahmen, basis = 'origin/main') {
    const dateien = geaenderteDateien(basis);
    const grund = [];
    const ohneOberflaeche = [];
    const adressen = new Set();
    const praefixe = new Set();
    let alle = false;
    let karte = null;
    const adresseVon = (klasse) => (karte ??= routen()).get(klasse);

    for (const d of dateien) {
        if (UEBERALL.some((m) => m.test(d))) {
            alle = true;
            grund.push(`${d}: betrifft jede Seite`);
            continue;
        }
        if (/^(app\/Http\/Controllers\/Portal|resources\/views\/portal)\//.test(d)) {
            praefixe.add('portal-');
            grund.push(`${d}: Portal`);
            continue;
        }
        if (/^(app\/Http\/Controllers\/Formulare|resources\/views\/formulare)\//.test(d)) {
            adressen.add('/formulare');
            grund.push(`${d}: öffentliche Formulare`);
            continue;
        }
        let klassen = [];
        if (/^app\/Filament\/.+\.php$/.test(d)) {
            const klasse = klasseAusPfad(d);
            klassen = adresseVon(klasse) ? [klasse] : nennendeKlassen(klasse.split('\\').pop());
        } else if (/^resources\/views\/.+\.blade\.php$/.test(d)) {
            klassen = nennendeKlassen(ansichtsname(d));
        } else {
            if (/^(app|resources|database\/migrations)\//.test(d)) ohneOberflaeche.push(d);
            continue;
        }
        const gefunden = [...new Set(klassen.map(adresseVon).filter(Boolean))];
        if (gefunden.length === 0) {
            // Oberfläche, aber keiner Seite zuzuordnen: sicherheitshalber alles
            alle = true;
            grund.push(`${d}: keiner Seite zuzuordnen, darum alle`);
        } else {
            gefunden.forEach((a) => adressen.add(a));
            grund.push(`${d}: ${gefunden.join(', ')}`);
        }
    }

    const auswahl = aufnahmen.filter((a) => {
        if (alle) return true;
        if ([...praefixe].some((p) => a.datei.startsWith(p))) return true;
        const pfad = a.pfad.split(/[?#]/)[0].replace(/\/$/, '');
        const schritte = a.schritte ? a.schritte.toString() : '';
        return [...adressen].some((adr) =>
            pfad === adr || pfad.startsWith(adr + '/')
            // Die Aufnahme beginnt auf einer Liste und geht zur geänderten Seite weiter (z. B. partner/ansicht)
            || (adr.startsWith(pfad + '/') && schritte.includes(adr.slice(pfad.lastIndexOf('/') + 1))));
    }).map((a) => a.datei);

    return { auswahl, grund, ohneOberflaeche };
}

module.exports = { betroffeneAufnahmen };
