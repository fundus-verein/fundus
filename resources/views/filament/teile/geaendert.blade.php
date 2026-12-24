{{--
    Geänderte Felder in Dialogen gelb hinterlegen (App\Filament\Aenderungsmarkierung).

    Ablauf im Browser:
      1. Jedes Formularfeld trägt  data-fu-pfad="mountedActions.0.data.vorname"  (aus PHP).
      2. Sobald ein Feld in einem Dialog (.fi-modal) zum ersten Mal auftaucht, merkt sich das Skript
         seinen Wert aus Livewire ($wire.get(pfad)) als Ausgangswert.
      3. Nach jeder Eingabe und jeder Antwort des Servers wird verglichen. Weicht der Wert ab,
         bekommt der Feldrahmen die Klasse fu-geaendert. Zurück auf den alten Wert: Klasse weg.
      4. Wird der Dialog geschlossen, verschwinden seine Felder aus der Seite und mit ihnen die
         gemerkten Ausgangswerte. Beim nächsten Öffnen beginnt es von vorn.

    Verglichen wird der Wert, den Livewire führt, nicht der Text im Eingabefeld. So funktioniert
    es für jede Feldart gleich (Text, Auswahl, Schalter, Datum, Datei …). Leer, null und „aus“
    gelten als gleich, ebenso 10 und "10": Wer ein leeres Feld anklickt und wieder verlässt,
    hat nichts geändert.

    Farbe: ein dezentes Blau (18.11.2026).
    Blau, weil es sich von der Hauptfarbe (Teal) und von Fehlern (rot) abhebt. Felder, die die
    Adressprüfung aus einem Vorschlag füllt, sind ebenfalls geändert und sehen genauso aus.
    Auch in „Neu anlegen“-Dialogen bleibt die Markierung an: So sieht man, was schon ausgefüllt ist.

    Rückfrage vor dem Verwerfen: Hat der oberste offene Dialog markierte Felder, fragt das Skript, bevor er per
    Klick daneben, X, Abbrechen oder Esc schließt, und bevor die Seite verlassen wird (auch beim Seitenwechsel im
    SPA-Modus). Ausnahme: kurz nach „Speichern“ im Dialog, wenn die Aktion selbst zur nächsten Seite weiterleitet.
    Filaments unsavedChangesAlerts() ist bewusst nicht eingeschaltet: Es kennt bei Dialogen nur das
    Verlassen der Seite und warnt dort bei jedem offenen Dialog, auch ohne Änderung.

    Inline statt im Vite-Bau wie filament.teile.kompakt: kein zusätzlicher Bau, nichts von fremden Servern.
--}}
<style>
    /* Eingabefelder mit Rahmen (Text, Zahl, Datum, Auswahl): zartblauer Hintergrund, blauer Rand */
    .fi-body .fu-geaendert .fi-input-wrp {
        background-color: #f0f9ff;                      /* sky-50 */
        box-shadow: 0 0 0 1px #7dd3fc;                  /* sky-300 */
    }
    .fi-body .fu-geaendert .fi-input-wrp .fi-input,
    .fi-body .fu-geaendert .fi-input-wrp .fi-select-input {
        background-color: transparent;
    }
    /* Felder ohne Eingaberahmen (Schalter, Kästchen, Optionsknöpfe, Datei): ganzer Feldbereich */
    .fi-body .fu-geaendert:not(:has(.fi-input-wrp)) {
        background-color: #f0f9ff;
        outline: 1px solid #7dd3fc;
        outline-offset: 2px;
        border-radius: 0.375rem;
    }
    /* Beschriftung mit Punkt davor: auch ohne Farbsehen erkennbar */
    .fi-body .fu-geaendert .fi-fo-field-label-content::before {
        content: '● ';
        color: #38bdf8;                                 /* sky-400 */
    }

    /* Dunkelmodus: nur ein Hauch Blau, damit die Schrift gut lesbar bleibt */
    .dark .fi-body .fu-geaendert .fi-input-wrp,
    .dark .fi-body .fu-geaendert:not(:has(.fi-input-wrp)) {
        background-color: rgb(56 189 248 / 0.10);       /* sky-400, durchscheinend */
    }
    .dark .fi-body .fu-geaendert .fi-input-wrp { box-shadow: 0 0 0 1px rgb(56 189 248 / 0.55); }
    .dark .fi-body .fu-geaendert:not(:has(.fi-input-wrp)) { outline-color: rgb(56 189 248 / 0.55); }
</style>
<script>
    (() => {
        // Nur einmal je Dokument: Im SPA-Modus (wire:navigate) laufen Skripte am Seitenende bei jedem Seitenwechsel
        // erneut; die Handler hängen aber am Dokument, das bleibt.
        if (window.fuAenderungsmarkierung) return
        window.fuAenderungsmarkierung = true

        // Ausgangswerte: "Livewire-Komponente|Feldpfad" -> Wert als Text
        let ausgang = new Map()
        let geplant = false

        // Werte vergleichbar machen: leer/null/false/[] sind "nichts", Zahlen als Text,
        // Objekte mit sortierten Schlüsseln (Reihenfolge ist kein Unterschied)
        let normal = (wert) => {
            if (wert === null || wert === undefined || wert === '' || wert === false) return null
            if (Array.isArray(wert)) {
                let liste = wert.map(normal)
                return liste.length ? liste : null
            }
            if (typeof wert === 'object') {
                let schluessel = Object.keys(wert).sort()
                if (! schluessel.length) return null
                let ergebnis = {}
                schluessel.forEach((s) => { ergebnis[s] = normal(wert[s]) })
                return ergebnis
            }
            return String(wert)
        }
        let alsText = (wert) => JSON.stringify(normal(wert))

        let feldInfo = (feld) => {
            let wurzel = feld.closest('[wire\\:id]')
            if (! wurzel || ! window.Livewire) return null
            let wireId = wurzel.getAttribute('wire:id')
            let komponente = window.Livewire.find(wireId)
            if (! komponente) return null
            let pfad = feld.dataset.fuPfad
            return { komponente, pfad, schluessel: wireId + '|' + pfad }
        }

        let pruefen = () => {
            geplant = false
            let gesehen = new Set()

            document.querySelectorAll('.fi-modal [data-fu-pfad]').forEach((feld) => {
                if (feld.closest('[data-fu-ohne-markierung]')) return
                // Tabellenfilter im Dialog sind keine Daten, die geändert werden
                if (feld.dataset.fuPfad.startsWith('table')) return

                let info = feldInfo(feld)
                if (! info) return
                gesehen.add(info.schluessel)

                let jetzt = alsText(info.komponente.get(info.pfad))
                if (! ausgang.has(info.schluessel)) {
                    ausgang.set(info.schluessel, jetzt)
                }

                feld.classList.toggle('fu-geaendert', ausgang.get(info.schluessel) !== jetzt)
            })

            // Felder, die nicht mehr da sind (Dialog geschlossen): Ausgangswert vergessen
            for (let schluessel of [...ausgang.keys()]) {
                if (! gesehen.has(schluessel)) ausgang.delete(schluessel)
            }
        }

        // Höchstens einmal je Bildaufbau prüfen, auch wenn viele Ereignisse kommen
        let planen = () => {
            if (geplant) return
            geplant = true
            requestAnimationFrame(pruefen)
        }

        // Eingaben (Tippen, Auswählen, Ankreuzen)
        document.addEventListener('input', planen, true)
        document.addEventListener('change', planen, true)

        // Änderungen am Aufbau: Antwort des Servers (Livewire setzt dabei die Klassen der
        // Feldrahmen zurück), aufklappende Felder, Auswahllisten, Schalter
        new MutationObserver(planen).observe(document.documentElement, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['class'],
        })

        // Ein Dialog öffnet sich (auch, wenn Filament einen offenen Dialog mit neuem Datensatz
        // wiederverwendet): Ausgangswerte seiner Felder neu nehmen
        document.addEventListener('open-modal', (ereignis) => {
            let id = ereignis.detail?.id
            if (! id) return
            let dialog = document.getElementById(id)
            dialog?.querySelectorAll('[data-fu-pfad]').forEach((feld) => {
                let info = feldInfo(feld)
                if (info) ausgang.delete(info.schluessel)
            })
            planen()
        })

        // ── Rückfrage vor dem Verwerfen (30.11.2026) ──────────────────────────────────────────
        // Ein Dialog mit markierten (geänderten) Feldern schließt nicht mehr still. Gefragt wird nur, wenn
        // wirklich etwas geändert ist; ein Dialog zum Nachsehen schließt wie bisher sofort.
        let FRAGE = 'Die Änderungen in diesem Fenster sind nicht gespeichert. Verwerfen?'

        // Der oberste offene Dialog, wie Filament ihn bestimmt (modal.js, isTopmost)
        let obersterDialog = () => [...document.querySelectorAll('.fi-modal.fi-modal-open')].at(-1) ?? null
        let hatAenderungen = (dialog) => dialog !== null && dialog.querySelector('.fu-geaendert') !== null

        // true: weitermachen (nichts geändert oder Verwerfen bestätigt); false: Ereignis anhalten
        let verwerfenErlaubt = (dialog, ereignis) => {
            if (! hatAenderungen(dialog) || window.confirm(FRAGE)) return true
            ereignis.preventDefault()
            ereignis.stopImmediatePropagation()
            return false
        }

        // Klick daneben, auf das X oder auf „Abbrechen“/„Schließen“. In der Einfangphase, also bevor
        // Filaments eigener Klick-Handler den Dialog schließt. „Abbrechen“ trägt data-fu-schliessen
        // (App\Filament\Aenderungsmarkierung), sein Name „cancel“ steht sonst nirgends im HTML.
        document.addEventListener('click', (ereignis) => {
            let ziel = ereignis.target
            if (! (ziel instanceof Element)) return
            let schliesst = ziel.classList.contains('fi-modal-window-ctn')
                || ziel.closest('.fi-modal-close-btn, [data-fu-schliessen]') !== null
            if (schliesst) verwerfenErlaubt(ziel.closest('.fi-modal'), ereignis)
        }, true)

        // Esc. Bewusst nicht in der Einfangphase: Ein offenes Auswahlfeld schließt mit Esc zuerst sich selbst
        // und hält das Ereignis an; dann darf hier keine Frage kommen. Dieses Skript läuft vor dem Start von
        // Alpine, sein Handler am Fenster also vor dem von Filament.
        window.addEventListener('keydown', (ereignis) => {
            if (ereignis.key === 'Escape') verwerfenErlaubt(obersterDialog(), ereignis)
        })

        // Seite verlassen: Neu laden, Tab schließen, fremder Link
        window.addEventListener('beforeunload', (ereignis) => {
            if (geradeGespeichert() || ! hatAenderungen(obersterDialog())) return
            ereignis.preventDefault()
            ereignis.returnValue = true
        })

        // Gerade gespeichert: Ein Dialog, der nach „Speichern“ zur nächsten Seite weiterleitet (z. B. Einordnen › Kündigung
        // erfassen), ist in dem Moment noch offen und hat markierte Felder. Das ist kein Verwerfen; ohne diese Ausnahme kam
        // die Rückfrage, und „Abbrechen“ hielt den Ablauf an (5.12.2026). Gilt nur kurz nach dem Absenden.
        let abgesendetUm = 0
        let absenden = () => { abgesendetUm = Date.now() }
        let geradeGespeichert = () => Date.now() - abgesendetUm < 15000
        document.addEventListener('submit', (ereignis) => {
            if (ereignis.target instanceof Element && ereignis.target.closest('.fi-modal')) absenden()
        }, true)
        document.addEventListener('click', (ereignis) => {
            let knopf = ereignis.target instanceof Element ? ereignis.target.closest('.fi-modal .fi-modal-footer button') : null
            if (knopf && ! knopf.matches('[data-fu-schliessen]')) absenden()
        }, true)

        // Seitenwechsel im SPA-Modus (wire:navigate) lädt die Seite nicht neu; beforeunload kommt dann nicht
        document.addEventListener('livewire:navigate', (ereignis) => {
            if (geradeGespeichert()) return
            verwerfenErlaubt(obersterDialog(), ereignis)
        })
    })()
</script>
