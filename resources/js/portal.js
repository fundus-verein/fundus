// Skripte des Mitgliederportals und der öffentlichen Seiten (Fachkonzept 15.2, 15.4). Das Portal ist schlichtes Blade ohne Livewire und ohne
// Fremdressourcen (15.4). Alles hier ist Zusatz: Ohne JavaScript funktioniert jede Seite genauso.

/**
 * Suchfeld „Anschrift suchen“ in „Meine Kontaktdaten“ (Fachkonzept 18.7, „Vorschläge beim Eingeben“).
 *
 * Ablauf:
 *   1. Nach kurzer Tipp-Pause (200 ms wie überall in Fundus) fragt das Feld Fundus nach Vorschlägen. Das
 *      Adressverzeichnis fragt nur der Server, nie der Browser (18.7).
 *   2. Kommt inzwischen eine neuere Eingabe, wird die ältere Antwort verworfen.
 *   3. Pfeiltasten wählen in der Liste, Enter oder Klick übernimmt, Escape schließt.
 *   4. Übernehmen füllt Straße, Hausnummer (nur wenn das Adressverzeichnis sie kennt), PLZ, Ort und Land im
 *      selben Formular. Gespeichert wird erst mit „Anschrift speichern“; die Prüfung danach bleibt.
 */
const MINDESTLAENGE = 3;
const PAUSE_MS = 200;

function adresssuche(bereich) {
    const url = bereich.dataset.adresssuche;
    const feld = bereich.querySelector('input[role="combobox"]');
    const liste = bereich.querySelector('[role="listbox"]');
    const status = bereich.querySelector('[data-adresssuche-status]');
    const formular = bereich.closest('form');
    if (!url || !feld || !liste || !formular) return;

    let treffer = [];
    let markiert = -1;
    let anfrage = 0;
    let zeitgeber = null;

    const schliessen = () => {
        liste.hidden = true;
        feld.setAttribute('aria-expanded', 'false');
        feld.removeAttribute('aria-activedescendant');
    };

    const markieren = (i) => {
        markiert = i;
        liste.querySelectorAll('[role="option"]').forEach((eintrag, j) => {
            eintrag.setAttribute('aria-selected', String(j === i));
            eintrag.classList.toggle('bg-zinc-100', j === i);
        });
        if (i >= 0) feld.setAttribute('aria-activedescendant', `${liste.id}-${i}`);
        else feld.removeAttribute('aria-activedescendant');
    };

    const zeichnen = () => {
        liste.replaceChildren();
        if (treffer.length === 0) {
            const leer = document.createElement('li');
            leer.className = 'px-3 py-1 text-zinc-500';
            leer.textContent = 'Kein Treffer. Die Anschrift kann trotzdem frei eingegeben werden.';
            liste.append(leer);
        }
        treffer.forEach((vorschlag, i) => {
            const eintrag = document.createElement('li');
            eintrag.id = `${liste.id}-${i}`;
            eintrag.setAttribute('role', 'option');
            eintrag.className = 'cursor-pointer px-3 py-1';
            eintrag.textContent = vorschlag.text;
            // Nur die Markierung umsetzen, die Liste nicht neu bauen: sonst verschwände das Element unter der Maus
            eintrag.addEventListener('mouseenter', () => markieren(i));
            // mousedown statt click: sonst verliert das Feld vorher den Fokus und die Liste schließt
            eintrag.addEventListener('mousedown', (e) => { e.preventDefault(); waehlen(i); });
            liste.append(eintrag);
        });
        liste.hidden = false;
        feld.setAttribute('aria-expanded', 'true');
        markieren(markiert);
        if (status) status.textContent = treffer.length === 1 ? '1 Vorschlag' : `${treffer.length} Vorschläge`;
    };

    const suchen = async () => {
        const suche = feld.value.trim();
        const nummer = ++anfrage;
        if (suche.length < MINDESTLAENGE) {
            treffer = [];
            schliessen();
            return;
        }
        try {
            const antwort = await fetch(`${url}?suche=${encodeURIComponent(suche)}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (nummer !== anfrage) return;
            const daten = antwort.ok ? await antwort.json() : [];
            if (nummer !== anfrage) return;
            treffer = Array.isArray(daten) ? daten : [];
        } catch {
            // Dienst gestört oder offline: einfach keine Vorschläge, frei eingeben geht immer
            if (nummer !== anfrage) return;
            treffer = [];
        }
        markiert = treffer.length ? 0 : -1;
        zeichnen();
    };

    const waehlen = (i) => {
        const vorschlag = treffer[i];
        if (!vorschlag) return;
        anfrage++;
        feld.value = vorschlag.text;
        schliessen();
        const felder = vorschlag.felder ?? {};
        for (const name of ['strasse', 'hausnummer', 'plz', 'ort', 'land']) {
            const ziel = formular.querySelector(`input[name="${name}"]`);
            if (ziel && felder[name]) ziel.value = felder[name];
        }
        // Ohne Hausnummer aus der Karte dorthin springen, sonst zum Adresszusatz
        const weiter = formular.querySelector(felder.hausnummer ? 'input[name="adresszusatz"]' : 'input[name="hausnummer"]');
        weiter?.focus();
        if (status) status.textContent = `Übernommen: ${vorschlag.text}`;
    };

    feld.addEventListener('input', () => {
        clearTimeout(zeitgeber);
        zeitgeber = setTimeout(suchen, PAUSE_MS);
    });
    feld.addEventListener('keydown', (e) => {
        const offen = !liste.hidden && treffer.length > 0;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (!offen) return;
            e.preventDefault();
            markieren((markiert + (e.key === 'ArrowDown' ? 1 : -1) + treffer.length) % treffer.length);
        } else if (e.key === 'Enter') {
            // Enter im Suchfeld sendet nie das Formular ab
            e.preventDefault();
            if (offen && markiert >= 0) waehlen(markiert);
        } else if (e.key === 'Escape' && !liste.hidden) {
            e.preventDefault();
            schliessen();
        }
    });
    feld.addEventListener('blur', schliessen);

    bereich.hidden = false;
}

document.querySelectorAll('[data-adresssuche]').forEach(adresssuche);

/**
 * E-Mail-Adressen auf Impressum und Datenschutzhinweisen (App\Formulare\Emailschutz): Im HTML stehen sie nur umgedreht
 * und Base64-kodiert; erst hier im Browser werden sie zu einem anklickbaren mailto-Link. Ohne JavaScript bleibt die
 * lesbare Umschreibung („name [at] verein [punkt] de“) stehen.
 */
document.querySelectorAll('[data-emailschutz]').forEach((stelle) => {
    let adresse;
    try {
        adresse = [...atob(stelle.dataset.emailschutz)].reverse().join('');
    } catch {
        return;
    }
    const link = document.createElement('a');
    link.href = `mailto:${adresse}`;
    link.className = 'underline';
    link.textContent = stelle.dataset.text ? stelle.textContent : adresse;
    stelle.replaceWith(link);
});
