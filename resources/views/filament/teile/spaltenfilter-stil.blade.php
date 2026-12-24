{{--
    Stil und Alpine-Komponente der Spaltenfilter (App\Filament\Spaltenfilter, Kopfzelle in
    filament.teile.spaltenfilter-kopf). Wie filament.teile.kompakt als <style>/<script> im Kopf statt
    eines eigenen Themes: kein zusätzlicher Tailwind-Bau, nichts von fremden Servern.
    Farben über Filaments CSS-Variablen (--gray-…, --primary-…), damit hell und dunkel passen.
--}}
<style>
    /* Der Trichter sitzt im rechten Innenabstand der Kopfzelle statt neben der Beschriftung: so wird
       die Spalte kaum breiter und Tabellen passen weiter auf den 14"-Laptop (1366 px) */
    .fu-spaltenfilter-zelle { position: relative; padding-inline-end: 1.25rem !important; }
    .fu-spaltenfilter-kopf { display: inline-flex; align-items: center; }
    .fu-trichter {
        position: absolute; inset-inline-end: 0.125rem; top: 50%; transform: translateY(-50%);
        display: inline-flex; align-items: center; justify-content: center; width: 1rem; height: 1rem;
        border-radius: 0.25rem; color: var(--gray-400);
    }
    .fu-trichter svg { width: 0.75rem; height: 0.75rem; }
    .fu-trichter:hover { background: var(--gray-100); color: var(--gray-700); }
    .dark .fu-trichter:hover { background: var(--gray-800); color: var(--gray-200); }
    .fu-trichter-aktiv, .fu-trichter-aktiv:hover { background: var(--primary-600); color: #fff; }
    .dark .fu-trichter-aktiv, .dark .fu-trichter-aktiv:hover { background: var(--primary-500); color: var(--gray-950); }

    .fu-spaltenfilter {
        position: fixed; z-index: 40; width: 16rem; max-height: calc(100vh - 2rem); overflow: auto;
        padding: 0.375rem 0; border-radius: 0.5rem; font-size: 0.8125rem; line-height: 1.25rem;
        background: #fff; color: var(--gray-950);
        border: 1px solid var(--gray-200); box-shadow: 0 10px 25px rgb(0 0 0 / 0.15);
    }
    .dark .fu-spaltenfilter { background: var(--gray-900); color: #fff; border-color: var(--gray-700); }
    .fu-spaltenfilter .fu-zeile {
        display: flex; width: 100%; align-items: center; gap: 0.5rem; padding: 0.1875rem 0.75rem; text-align: start;
        cursor: pointer;
    }
    .fu-spaltenfilter .fu-zeile:hover { background: var(--gray-100); }
    .dark .fu-spaltenfilter .fu-zeile:hover { background: var(--gray-800); }
    .fu-spaltenfilter .fu-anzahl { margin-inline-start: auto; color: var(--gray-500); font-variant-numeric: tabular-nums; }
    .fu-spaltenfilter .fu-grau { color: var(--gray-500); cursor: default; }
    .fu-spaltenfilter .fu-trenner { height: 1px; margin: 0.3125rem 0; background: var(--gray-200); }
    .dark .fu-spaltenfilter .fu-trenner { background: var(--gray-700); }
    .fu-spaltenfilter .fu-feld { padding: 0.125rem 0.75rem 0.25rem; }
    .fu-spaltenfilter input[type=search], .fu-spaltenfilter select {
        width: 100%; padding: 0.1875rem 0.5rem; border-radius: 0.375rem; font-size: 0.8125rem;
        border: 1px solid var(--gray-300); background: transparent; color: inherit;
    }
    .fu-spaltenfilter .fu-jahre { display: flex; gap: 0.5rem; }
    .fu-spaltenfilter .fu-jahre label { display: flex; flex: 1; align-items: center; gap: 0.25rem; }
    .fu-spaltenfilter .fu-liste { max-height: 16rem; overflow: auto; }
    .fu-spaltenfilter input[type=checkbox] { width: 0.875rem; height: 0.875rem; border-radius: 0.1875rem; accent-color: var(--primary-600); }
    .fu-spaltenfilter .fu-fuss { display: flex; justify-content: flex-end; gap: 0.375rem; padding: 0.25rem 0.75rem 0.125rem; }
    .fu-spaltenfilter .fu-knopf { padding: 0.125rem 0.625rem; border-radius: 0.375rem; border: 1px solid var(--gray-300); font-size: 0.75rem; }
    .fu-spaltenfilter .fu-knopf-ok { background: var(--primary-600); border-color: var(--primary-600); color: #fff; }
    .fu-spaltenfilter .fu-knopf:disabled { opacity: 0.5; cursor: not-allowed; }
</style>
<script>
    // Menü eines Spaltenfilters. Werte lädt es beim Öffnen vom Server (Spaltenfiltern::spaltenfilterWerte),
    // die Auswahl schickt „OK“ zurück (spaltenfilterSetzen); danach zeichnet Livewire die Tabelle neu.
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('fundusSpaltenfilter', (cfg) => ({
            spalte: cfg.spalte,
            // „automatisch“: Die Art (werte/text/jahre) bestimmt der Server beim ersten Laden
            automatisch: cfg.art === 'automatisch',
            art: cfg.art === 'automatisch' ? (cfg.zustand.art ?? 'automatisch') : cfg.art,
            sortierbar: cfg.sortierbar,
            zustand: cfg.zustand,
            offen: false,
            laedt: false,
            links: 0,
            oben: 0,
            werte: [],
            suche: '',
            // Häkchen: leerer Filter heißt „alle“; beim Öffnen werden dann alle angehakt
            auswahl: [...(cfg.zustand.werte ?? [])],
            text: cfg.zustand.text ?? '',
            leer: cfg.zustand.leer ?? false,
            leerAnzahl: 0,
            weitere: 0,
            ab: cfg.zustand.ab ?? '',
            bis: cfg.zustand.bis ?? '',

            async umschalten() {
                if (this.offen) {
                    this.offen = false;
                    return;
                }
                const r = this.$refs.knopf.getBoundingClientRect();
                this.links = Math.max(8, Math.min(r.left, window.innerWidth - 272));
                this.oben = r.bottom + 4;
                this.offen = true;
                await this.laden();
            },
            async laden() {
                this.laedt = true;
                // Überholte Antworten verwerfen: Es zählt nur die letzte Anfrage
                const nr = (this.anfrage = (this.anfrage ?? 0) + 1);
                const e = await this.$wire.spaltenfilterWerte(this.spalte, this.art === 'text' ? this.text : '');
                if (nr !== this.anfrage) {
                    return;
                }
                if (this.art === 'automatisch') {
                    this.art = e.art;
                }
                this.werte = e.werte;
                this.leerAnzahl = e.leer ?? 0;
                this.weitere = e.weitere ?? 0;
                if (this.art === 'werte' && ! this.zustand.aktiv) {
                    this.auswahl = this.werte.map((w) => w.wert);
                }
                this.laedt = false;
            },
            sichtbar() {
                const s = this.suche.toLowerCase();
                return s === '' ? this.werte : this.werte.filter((w) => w.text.toLowerCase().includes(s));
            },
            alleSichtbarenAn() {
                const s = this.sichtbar();
                return s.length > 0 && s.every((w) => this.auswahl.includes(w.wert));
            },
            alleSichtbaren(an) {
                const s = this.sichtbar().map((w) => w.wert);
                this.auswahl = an ? [...new Set([...this.auswahl, ...s])] : this.auswahl.filter((w) => ! s.includes(w));
            },
            sortieren(richtung) {
                this.offen = false;
                this.$wire.sortTable(this.spalte, richtung);
            },
            entfernen() {
                this.offen = false;
                this.$wire.spaltenfilterSetzen(this.spalte, { art: this.art, ...(this.art === 'werte' ? { werte: [] } : (this.art === 'text' ? { text: '', leer: false } : { ab: null, bis: null })) });
            },
            anwenden() {
                this.offen = false;
                let auswahl;
                if (this.art === 'werte') {
                    // Alles angehakt heißt: nicht filtern (wie Excel)
                    const alle = this.werte.every((w) => this.auswahl.includes(w.wert));
                    auswahl = { werte: alle ? [] : this.auswahl };
                } else if (this.art === 'text') {
                    auswahl = { text: this.text, leer: this.leer };
                } else {
                    auswahl = { ab: this.ab === '' ? null : Number(this.ab), bis: this.bis === '' ? null : Number(this.bis) };
                }
                this.$wire.spaltenfilterSetzen(this.spalte, { art: this.art, ...auswahl });
            },
        }));
    });
</script>
