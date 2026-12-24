/*
 * Tastenkürzel der Verwaltung (26.11.2026, Fachkonzept 19.2, Handbuch „Grundlagen › Tastatur“).
 *
 * Grundsatz: Eine Taste klickt einen sichtbaren Knopf, den PHP mit data-fundus-taste markiert hat
 * (App\Filament\Tastatur). Rechte, ausgegraute Knöpfe und Rückfragen gelten also genau wie mit der Maus.
 *
 *   ← / →          im Fenster bzw. auf der Partneransicht: voriger / nächster Eintrag der Liste
 *   ↑ / ↓          in einer Liste: Zeile markieren (sie bekommt den Fokus), Enter öffnet sie
 *   /              ins Suchfeld der Liste
 *   n              „… anlegen“ der Seite
 *   ?              Tastenübersicht
 *   Strg+Enter, Strg+S   Formular speichern (im Fenster oder auf der Seite)
 *   Strg+Enter     im Fenster mit „… und nächste“ diesen Hauptschritt (data-fundus-taste="weiter"), sonst speichern
 *   Strg+K         Schnellsuche „Person suchen“ oben in der Seitenleiste bzw. in der Titelleiste der App (App\Filament\Schnellsuche)
 *   Alt+1 … Alt+9  n-ter Reiter des Bereichs (Reiterleiste markiert ihn mit data-fundus-reiter)
 *   Alt halten     zeigt an jedem dieser Reiter „Alt+n“ (30.11.2026, altHinweiseStarten unten)
 *
 * Tasten ohne Strg/Alt wirken nie in Eingabefeldern und lassen sich in der Tastenübersicht abschalten
 * (WCAG 2.1.4: Einzeltasten stören sonst Spracheingabe). Alt+Ziffer schaltet derselbe Schalter ab (28.11.2026).
 * Strg+Enter / Strg+S / Strg+K bleiben immer an.
 *
 * Warum Alt+Ziffer und nicht Strg+Ziffer: Strg+1 … 9 wechselt in Chrome, Edge und Firefox unter Windows und Linux die
 * Browser-Reiter; eine Seite kann das nicht verlässlich abfangen. Alt+Ziffer ist unter Windows und auf
 * dem Mac frei. Unter Linux nehmen manche Browser sie für ihre Reiter; dort gewinnt der Browser, wenn er sie nicht
 * hergibt. Gemessen wird e.code („Digit1“), weil Option+Ziffer auf dem Mac ein Sonderzeichen als e.key
 * liefert („¡“). AltGr (= Strg+Alt unter Windows) zählt nicht.
 */

import { titelleisteAn } from './titelleiste.js';

const AUS = 'fundus.tastenkuerzel';

/** Einzeltasten an? Gemerkt im Browser; ohne Speicher (privates Fenster) einfach an. */
export function einzeltastenAn() {
    try {
        return window.localStorage.getItem(AUS) !== 'aus';
    } catch {
        return true;
    }
}

export function einzeltastenSetzen(an) {
    try {
        if (an) {
            window.localStorage.removeItem(AUS);
        } else {
            window.localStorage.setItem(AUS, 'aus');
        }
    } catch {
        // ohne Speicher bleibt es beim Standard
    }
}

function sichtbar(el) {
    return el !== null && el.offsetParent !== null && !el.closest('[aria-hidden="true"]');
}

/** Oberstes offenes Fenster (Filament-Modal) oder null; Tasten wirken dann nur darin */
function offenesFenster() {
    const fenster = [...document.querySelectorAll('[aria-modal="true"].fi-modal-open')].filter((f) => getComputedStyle(f).display !== 'none');

    return fenster.at(-1) ?? null;
}

function istEingabe(el) {
    if (!(el instanceof HTMLElement)) {
        return false;
    }

    return ['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName) || el.isContentEditable;
}

/** Ersten sichtbaren, nicht ausgegrauten Knopf mit dieser Rolle im Bereich klicken */
function knopfKlicken(bereich, rolle, attribut = 'data-fundus-taste') {
    const knopf = [...bereich.querySelectorAll(`[${attribut}="${rolle}"]`)]
        .find((k) => sichtbar(k) && !k.disabled && k.getAttribute('aria-disabled') !== 'true' && !(bereich === document && k.closest('[aria-modal="true"]')));
    if (!knopf) {
        return false;
    }
    knopf.click();

    return true;
}

// ---------------------------------------------------------------- Zeilen einer Liste

const ZEILE = 'tr.fi-ta-row:not(.fi-ta-group-header-row):not(.fi-ta-individual-search-row)';

function zeilenVon(tabelle) {
    return tabelle ? [...tabelle.querySelectorAll(ZEILE)].filter(sichtbar) : [];
}

/** Die Tabelle, in der man gerade ist, sonst die erste sichtbare der Seite */
function aktuelleTabelle(ziel) {
    const eigene = ziel instanceof Element ? ziel.closest('.fi-ta') : null;

    return eigene ?? [...document.querySelectorAll('.fi-main .fi-ta, .fi-ta')].find(sichtbar) ?? null;
}

let gemerkt = null; // wire:key der zuletzt markierten Zeile, damit die Markierung ein Neuzeichnen übersteht

function zeileMarkieren(zeile) {
    zeile.setAttribute('tabindex', '-1');
    zeile.classList.add('fu-zeile-markiert');
    zeile.focus({ preventScroll: true });
    zeile.scrollIntoView({ block: 'nearest' });
    gemerkt = zeile.getAttribute('wire:key');
    zeile.addEventListener('blur', () => zeile.classList.remove('fu-zeile-markiert'), { once: true });
}

function zeileWechseln(ziel, richtung) {
    const tabelle = aktuelleTabelle(ziel);
    const zeilen = zeilenVon(tabelle);
    if (zeilen.length === 0) {
        return false;
    }
    const jetzt = ziel instanceof Element ? ziel.closest(ZEILE) : null;
    let stelle = jetzt ? zeilen.indexOf(jetzt) : -1;
    if (stelle < 0 && gemerkt) {
        stelle = zeilen.findIndex((z) => z.getAttribute('wire:key') === gemerkt);
    }
    const neu = stelle < 0 ? (richtung > 0 ? 0 : zeilen.length - 1) : stelle + richtung;
    if (neu < 0 || neu >= zeilen.length) {
        return true; // am Rand bleiben, die Seite nicht scrollen
    }
    zeileMarkieren(zeilen[neu]);

    return true;
}

/** Enter auf einer markierten Zeile: ihr Fenster „Ansehen“, sonst der Link bzw. Klick der Zeile */
function zeileOeffnen(zeile) {
    const ziel = zeile.querySelector('[data-fundus-taste="oeffnen"]:not([disabled])')
        ?? zeile.querySelector('a.fi-ta-col:not(.fi-ta-col-has-column-url), button.fi-ta-col');
    if (!ziel) {
        return false;
    }
    ziel.click();

    return true;
}

// ---------------------------------------------------------------- Speichern

function speichern(bereich, ziel) {
    const formular = (ziel instanceof Element ? ziel.closest('form') : null) ?? [...bereich.querySelectorAll('form')].find(sichtbar);
    if (!formular || (bereich !== document && !bereich.contains(formular))) {
        return false;
    }
    // Nur wo es einen Knopf zum Speichern gibt: Ein Fenster „Ansehen“ ist technisch auch ein Formular,
    // Absenden würde es nur schließen
    const knopf = [...formular.querySelectorAll('button[type="submit"]')].find((k) => sichtbar(k) && !k.disabled);
    if (!knopf) {
        return false;
    }
    formular.requestSubmit(knopf);

    return true;
}

// ---------------------------------------------------------------- Schnellsuche

/**
 * Strg+K: ins Feld „Person suchen“. Ist die Seitenleiste eingeklappt (oder auf dem Handy zu), erst aufklappen;
 * bis Alpine sie sichtbar gemacht hat (x-show, „inert“), nimmt das Feld keinen Fokus. Was man in dieser Zeit schon
 * tippt, sammeln wir und setzen es danach ein, damit kein Buchstabe verloren geht.
 */
function schnellsucheOeffnen() {
    // In der installierten App mit Titelleiste steht das Feld oben (resources/js/titelleiste.js, E-54)
    const oben = titelleisteAn() ? document.getElementById('fu-schnellsuche-titel') : null;
    const feld = oben && sichtbar(oben) ? oben : document.getElementById('fu-schnellsuche');
    if (!feld) {
        return false; // ohne Recht „Mitglieder sehen“ gibt es das Feld nicht; dann bleibt die Taste beim Browser
    }
    const leiste = window.Alpine?.store('sidebar');
    if (feld !== oben && leiste && !leiste.isOpen) {
        leiste.open();
    }
    feld.focus();
    if (document.activeElement === feld) {
        feld.select(); // vorige Suche markiert: Weitertippen ersetzt sie

        return true;
    }
    let puffer = '';
    const sammeln = (e) => {
        if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
            puffer += e.key;
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    };
    document.addEventListener('keydown', sammeln, true);
    let versuche = 0;
    const warten = () => {
        feld.focus();
        if (document.activeElement !== feld && ++versuche < 30) {
            window.requestAnimationFrame(warten);

            return;
        }
        document.removeEventListener('keydown', sammeln, true);
        if (puffer !== '') {
            feld.value = puffer;
            feld.dispatchEvent(new Event('input', { bubbles: true }));
        } else {
            feld.select();
        }
    };
    window.requestAnimationFrame(warten);

    return true;
}

// ---------------------------------------------------------------- Tastendruck

function tasteGedrueckt(e) {
    if (e.defaultPrevented || e.isComposing) {
        return;
    }
    const fenster = offenesFenster();
    const bereich = fenster ?? document;
    const ziel = e.target;

    // Strg+K (Cmd+K auf dem Mac): Person suchen, auch aus einem Eingabefeld heraus; nicht hinter einem offenen Fenster
    if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && e.key.toLowerCase() === 'k') {
        if (!fenster && schnellsucheOeffnen()) {
            e.preventDefault();
        }

        return;
    }

    // Strg+Enter / Strg+S (Cmd auf dem Mac): speichern, auch aus einem Eingabefeld heraus
    if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && (e.key === 'Enter' || e.key.toLowerCase() === 's')) {
        // Strg+Enter im Fenster mit „Festschreiben und nächste“, „Buchen und nächster“, „Freigeben und nächste“: dieser
        // Hauptschritt, damit man eine Liste ohne Maus abarbeitet (28.11.2026). Strg+S speichert immer nur.
        if (e.key === 'Enter' && fenster && knopfKlicken(fenster, 'weiter')) {
            e.preventDefault();

            return;
        }
        if (speichern(bereich, ziel)) {
            e.preventDefault();
        }

        return;
    }
    // Alt+1 … Alt+9: Reiter des Bereichs, auch aus einem Eingabefeld (die Taste tippt dort nichts); nicht im Fenster
    const ziffer = /^(?:Digit|Numpad)([1-9])$/.exec(e.code);
    if (ziffer && e.altKey && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
        if (!fenster && einzeltastenAn() && knopfKlicken(document, ziffer[1], 'data-fundus-reiter')) {
            e.preventDefault();
        }

        return;
    }
    if (e.ctrlKey || e.metaKey || e.altKey || istEingabe(ziel) || !einzeltastenAn()) {
        return;
    }
    let erledigt = false;
    switch (e.key) {
        case 'ArrowLeft':
            erledigt = knopfKlicken(bereich, 'vorige');
            break;
        case 'ArrowRight':
            erledigt = knopfKlicken(bereich, 'naechste');
            break;
        case 'ArrowDown':
        case 'ArrowUp':
            // Im Fenster scrollen die Pfeile den Inhalt; Knöpfe und Menüs behalten ihre eigene Pfeilsteuerung
            if (!fenster && !(ziel instanceof Element && ziel.closest('[role="menu"], [role="listbox"], .fi-dropdown-panel'))) {
                erledigt = zeileWechseln(ziel, e.key === 'ArrowDown' ? 1 : -1);
            }
            break;
        case 'Enter':
            if (!fenster && ziel instanceof Element && ziel.matches(ZEILE)) {
                erledigt = zeileOeffnen(ziel);
            }
            break;
        case '/': {
            const suche = fenster ? null : [...document.querySelectorAll('.fi-ta-search-field input')].find(sichtbar);
            if (suche) {
                suche.focus();
                suche.select();
                erledigt = true;
            }
            break;
        }
        case 'n':
        case 'N':
            erledigt = !fenster && !e.shiftKey && knopfKlicken(document, 'neu');
            break;
        case '?':
            window.dispatchEvent(new CustomEvent('open-modal', { detail: { id: 'fundus-tastenhilfe' } }));
            erledigt = true;
            break;
        case 'Escape':
            if (!fenster && ziel instanceof Element && ziel.matches(ZEILE)) {
                ziel.blur();
                gemerkt = null;
                erledigt = true;
            }
            break;
    }
    if (erledigt) {
        e.preventDefault();
    }
}

/*
 * Alt gedrückt halten: An den Reitern erscheint „Alt+1“ … „Alt+9“ (30.11.2026). Die Klasse fu-alt-hinweise am
 * <html> schaltet die Abzeichen (CSS in teile/kompakt.blade.php, Text aus data-fundus-reiter).
 *
 * - Erst nach kurzer Zeit, damit Alt+Tab und Alt+Ziffer nicht flackern.
 * - Weg beim Loslassen, bei jeder anderen Taste, beim Klicken, beim Fensterwechsel (blur, visibilitychange) und beim
 *   Seitenwechsel ohne Neuladen (SPA-Modus, E-54). Ohne das bliebe sie stehen, wenn das Loslassen in einem anderen
 *   Fenster passiert und die Seite es nie erfährt.
 * - Nicht bei AltGr (unter Windows Strg+Alt, e.key „AltGraph“) und nicht mit Strg, Umschalt oder Meta dazu.
 * - Abgeschaltet mit „Tasten ohne Strg“ wie Alt+Ziffer selbst, und nicht, solange ein Fenster offen ist.
 * - Unter Windows springen Browser beim Loslassen von Alt allein in ihr Menü. War der Hinweis zu sehen, unterdrückt
 *   Fundus das (preventDefault beim Loslassen), damit man danach nicht erst mit Esc ins Fenster zurück muss; ein kurzes
 *   Antippen von Alt bleibt beim Browser. Die Listener hängen am Dokument und werden nur einmal angemeldet (die
 *   Skripte im Kopf laufen beim Seitenwechsel nicht erneut).
 */
const ALT_HINWEISE = 'fu-alt-hinweise';
const ALT_WARTEN_MS = 300;
let altZeitgeber = null;

function altHinweiseAus() {
    window.clearTimeout(altZeitgeber);
    altZeitgeber = null;
    const warSichtbar = document.documentElement.classList.contains(ALT_HINWEISE);
    document.documentElement.classList.remove(ALT_HINWEISE);

    return warSichtbar;
}

function altHinweiseStarten() {
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Alt' || e.ctrlKey || e.metaKey || e.shiftKey) {
            altHinweiseAus();

            return;
        }
        if (e.repeat || altZeitgeber !== null || !einzeltastenAn() || offenesFenster()) {
            return;
        }
        altZeitgeber = window.setTimeout(() => {
            if (document.querySelector('[data-fundus-reiter]')) {
                document.documentElement.classList.add(ALT_HINWEISE);
            }
        }, ALT_WARTEN_MS);
    });
    document.addEventListener('keyup', (e) => {
        if (e.key === 'Alt' && altHinweiseAus()) {
            e.preventDefault();
        }
    });
    document.addEventListener('pointerdown', altHinweiseAus);
    window.addEventListener('blur', altHinweiseAus);
    document.addEventListener('visibilitychange', altHinweiseAus);
    document.addEventListener('livewire:navigating', altHinweiseAus);
}

export function tastaturStarten() {
    document.addEventListener('keydown', tasteGedrueckt);
    altHinweiseStarten();
}
