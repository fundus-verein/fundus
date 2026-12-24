{{--
    Kompakteres Layout für kleine Bildschirme (14-Zoll-Laptop, 1366×768).

    Filament rechnet fast alle Abstände als Vielfaches von --spacing (Tailwind 4, Vorgabe 0.25rem).
    Ein etwas kleinerer Wert macht alles gleichmäßig dichter, ohne die Schrift zu verkleinern.
    Dazu gezielt: weniger Luft über der Überschrift, zwischen den Blöcken und in Tabellenzeilen.

    Als <style> im Kopf, weil die Klassen (fi-…) Filaments dokumentierte CSS-Haken sind und die Regeln
    so an einer Stelle stehen. Tailwind-Hilfsklassen in Blade und PHP baut dagegen das eigene Theme
    resources/css/filament/verwaltung/theme.css (seit 23.11.2026).
--}}
<style>
    .fi-body {
        --spacing: 0.2rem;          /* statt 0.25rem: alle Abstände 20 % kleiner */
        --topbar-height: 3.25rem;   /* statt 4rem */
    }
    /* Überschrift: weniger Luft darüber und darunter */
    .fi-body .fi-page-header-main-ctn { padding-block: calc(var(--spacing) * 4); row-gap: calc(var(--spacing) * 4); }
    .fi-body .fi-page-content { row-gap: calc(var(--spacing) * 4); }
    .fi-body .fi-header-heading { font-size: 1.5rem; line-height: 2rem; }
    /* Kopfknöpfe rechts oben neben Überschrift und Erklärung statt darunter (20.11.2026) */
    @media (min-width: 40rem) {
        .fi-body .fi-header { flex-wrap: nowrap; align-items: flex-start; }
        .fi-body .fi-header > div:first-child { flex: 1 1 14rem; min-width: min(14rem, 40%); }
        .fi-body .fi-header-actions-ctn { align-self: flex-start; flex: 0 1 auto; min-width: 0; }
        /* Seiten mit langem Erklärtext und breiten Knöpfen (getPageClasses: fu-kopf-umbrechen): Der Text behält
           mindestens 28rem, sonst rutschen die Knöpfe darunter. Vorher drückten sie ihn bei 1024 px in eine
           schmale Spalte (Löschliste, Abnahme 27.11.2026). */
        .fi-body .fu-kopf-umbrechen .fi-header { flex-wrap: wrap; }
        .fi-body .fu-kopf-umbrechen .fi-header > div:first-child { flex: 1 1 28rem; }
    }
    .fi-body .fi-header-subheading { font-size: 0.9375rem; line-height: 1.375rem; max-width: none; margin-top: 0.25rem; }
    /*
     * Tabellen dicht wie eine Tabellenkalkulation („im Prinzip eine bessere Excel-Übersicht“):
     * niedrige Zeilen, etwas kleinere Schrift, Kopfzeile in derselben Größe.
     */
    .fi-body .fi-ta-text,
    .fi-body .fi-ta-icon,
    .fi-body .fi-ta-col > a,
    .fi-body .fi-ta-cell .fi-ta-actions { padding-block: calc(var(--spacing) * 1.25); }
    .fi-body .fi-ta-header-cell { padding-block: calc(var(--spacing) * 1.5); font-size: 0.8125rem; }
    /*
     * Zellen mit Aktionen (⋮, Links) und mit dem Auswahlkästchen hat Filament mit eigenem
     * Innenabstand; sie bestimmten sonst die Zeilenhöhe (rund 50 statt 30 Pixel). Spaltenzellen
     * heißen fi-ta-cell-<spalte> und haben ohnehin keinen.
     */
    .fi-body td.fi-ta-cell:not([class*="fi-ta-cell-"]) { padding-block: calc(var(--spacing) * 0.75); }
    .fi-body .fi-ta-cell,
    .fi-body .fi-ta-text-item,
    .fi-body .fi-ta-text-item-label { font-size: 0.8125rem; line-height: 1.25rem; }
    .fi-body .fi-ta-text-description { font-size: 0.75rem; line-height: 1rem; }
    .fi-body .fi-ta-header-toolbar { padding-block: calc(var(--spacing) * 2); }
    /*
     * Tabellen ohne Querscrollen bei 1366 px (22.11.2026): Zellen mit wenig Innenabstand, Zeilenknöpfe
     * brechen um statt die Tabelle zu verbreitern. Ausgenommen sind die Zellen mit
     * Auswahlkästchen. Geprüft mit der Messung aus docs/technik/architektur.md › Oberfläche bei 1366 × 768.
     */
    .fi-body .fi-ta-cell:not(.fi-ta-selection-cell):not(.fi-ta-reorder-handle-cell),
    .fi-body .fi-ta-header-cell:not(.fi-ta-selection-cell) { padding-inline: .4rem !important; }
    /* Rechts Platz für den Trichter der Spaltenfilter (spaltenfilter-stil): Die Regel darüber ist spezifischer und nahm
       ihn weg, darum lag der Trichter über der Beschriftung, wo sie die Spalte bestimmt (z. B. „Rücklage“, 2.12.2026). */
    .fi-body .fi-ta-header-cell.fu-spaltenfilter-zelle:not(.fi-ta-selection-cell, [aria-sort]) { padding-inline-end: 1.25rem !important; }
    .fi-body .fi-ta-cell .fi-ta-text,
    .fi-body .fi-ta-cell .fi-ta-col > a,
    .fi-body .fi-ta-cell .fi-ta-text-item { padding-inline: 0 !important; }
    /*
     * Nur Zeilenknöpfe (in der Zelle): Die Kopfknöpfe einer Tabelle haben dieselbe Klasse fi-ta-actions
     * und standen mit der Breitengrenze untereinander und links über den Tabellenrand (23.11.2026).
     */
    .fi-body .fi-ta-cell .fi-ta-actions { flex-wrap: wrap; gap: .1rem .5rem; justify-content: flex-end; max-width: 11rem; }
    /*
     * Nur Symbolknöpfe (und das ⋮-Menü): immer in einer Zeile. Mit dem Umbruch oben gab der Browser der Spalte nur
     * die Breite eines Symbols, und die Knöpfe standen untereinander (Dokumentliste, 23.11.2026). Symbole sind
     * schmal genug, dass die Tabelle bei 1366 px trotzdem nicht breiter wird.
     */
    .fi-body .fi-ta-cell .fi-ta-actions:not(:has(> :not(.fi-icon-btn, .fi-dropdown))) { flex-wrap: nowrap; max-width: none; }
    /*
     * Zweizeilige Zellen (App\Filament\Tabelle\Spalte::zweizeilig, 24.11.2026): Die untere Spalte steht
     * klein und grau als zweite Zeile in der Zelle der oberen. Ihre eigene Zelle und Kopfzelle bleiben im
     * Tabellenaufbau (Suche, Sortierung, Spaltenfilter), sind aber ausgeblendet. So passen breite Listen auf
     * 1280 px; die Zeile wird gut 36 statt 30 px hoch.
     */
    .fi-body .fu-unten-spalte { display: none !important; }
    .fi-body .fu-zweizeilig .fi-ta-text { padding-block: .125rem; }
    .fi-body .fu-zweizeilig .fi-ta-text > .fi-ta-text-item { line-height: 1.125rem; }
    .fi-body .fu-zweizeilig .fi-ta-text.fi-ta-text-has-descriptions { gap: 0; }
    .fi-body .fu-zweizeilig .fi-ta-text-description { margin: 0; font-size: .75rem; line-height: 1rem; }
    .fi-body .fu-untere-zeile { display: block; max-width: var(--fu-hoechstbreite, 15rem); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .fi-body .fu-untere-zeile .fi-ta-text,
    .fi-body .fu-untere-zeile .fi-ta-text-item,
    .fi-body .fu-untere-zeile .fi-ta-text-item-label { display: inline; padding: 0 !important; font-size: .75rem; line-height: 1rem; }
    /* grau wie die Beschreibung, außer die Spalte hat eine eigene Farbe (z. B. Beleg fehlt: gelb) */
    .fi-body .fu-untere-zeile .fi-ta-text-item:not(.fi-color) { color: inherit; }
    .fi-body .fu-untere-zeile .fi-badge { padding-block: 0; font-size: .6875rem; line-height: .9375rem; }
    /* Untere Zeile als eigener Link oder Knopf (z. B. Beleg „fehlt“); der Rest der Zelle klickt wie die Zeile */
    .fi-body .fu-klickzelle { cursor: pointer; }
    .fi-body button.fu-untere-zeile-link { cursor: pointer; text-decoration: underline; text-underline-offset: 2px; }
    /* Jede Zeile im Kopf trägt ihren Trichter selbst, rechts in der Zeile und innerhalb der Kopfzelle */
    .fi-body .fu-kopf-zweizeilig .fu-spaltenfilter-kopf { display: flex; position: relative; width: 100%; padding-inline-end: 1.125rem; }
    .fi-body .fu-kopf-zweizeilig.fi-align-end .fu-spaltenfilter-kopf { justify-content: flex-end; }
    .fi-body .fu-kopf-zweizeilig .fu-kopf-unten { font-weight: 400; font-size: .75rem; line-height: 1rem; color: var(--gray-500); }
    .fi-body .fu-kopf-zweizeilig .fu-kopf-unten .fi-ta-header-cell-sort-btn { font-weight: 400; color: inherit; }
    .fi-body .fu-kopf-zweizeilig .fu-trichter { inset-inline-end: 0; }
    /* Höchstbreite kurzer Texte (Spalte::kurz, Spalte::partner): Pixel statt Zeichen, „…“ am Ende, Tooltip mit allem */
    .fi-body .fu-hoechstbreite .fi-ta-text-item { display: block; max-width: var(--fu-hoechstbreite, 15rem); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .fi-body .fu-hoechstbreite .fi-ta-text-item-label { white-space: nowrap; }
    /* Rechte-Matrix (Verwaltung › Rechte): Rollennamen senkrecht, damit zwölf Rollen nebeneinander passen */
    .fi-body th.fu-matrix-kopf { padding-inline: .2rem !important; width: 2.6rem; }
    .fi-body th.fu-matrix-kopf .fu-spaltenfilter-kopf { flex-direction: column-reverse; align-items: center; gap: .15rem; }
    .fi-body th.fu-matrix-kopf .fi-ta-header-cell-sort-btn { writing-mode: vertical-rl; transform: rotate(180deg); white-space: nowrap; }
    /*
     * Kopf der Tabelle in einer Zeile: Suche und Filter links, Knöpfe (z. B. „Beleg erfassen“)
     * rechts daneben statt in einer eigenen Zeile darüber. Spart eine Zeile je Tabelle.
     */
    @media (min-width: 768px) {
        .fi-body .fi-ta-header-ctn { display: flex; flex-wrap: wrap; align-items: center; }
        .fi-body .fi-ta-header-ctn:has(> .fi-ta-header-toolbar) { padding: calc(var(--spacing) * 2) calc(var(--spacing) * 4); column-gap: calc(var(--spacing) * 3); row-gap: calc(var(--spacing) * 2); }
        /* „contents“: Suche, Filter und Export ordnen sich mit den Knöpfen der Liste in einer Reihe, Export ganz rechts */
        .fi-body .fi-ta-header-ctn > .fi-ta-header-toolbar { display: contents; }
        .fi-body .fi-ta-header-ctn > .fi-ta-header { order: 5; flex: 0 1 auto; padding: 0; border-bottom: 0; }
        .fi-body .fi-ta-header-ctn > .fi-ta-header:has(.fi-ta-header-heading) { order: 0; flex-basis: 100%; }
        .fi-body .fi-ta-header-ctn:not(:has(> .fi-ta-header-toolbar)) > .fi-ta-header { padding: calc(var(--spacing) * 2) calc(var(--spacing) * 4); }
    }
    /*
     * Leiste überall gleich (25.11.2026): links Stichtag und Freitextsuche, rechts Filter, Spalten, Export.
     * Filament hat zwei Gruppen (Knöpfe; Suche und Filter); „contents“ löst sie auf, damit „order“ über beide wirkt.
     */
    .fi-body .fi-ta-header-toolbar { justify-content: flex-start; column-gap: calc(var(--spacing) * 3); }
    .fi-body .fi-ta-header-toolbar > .fi-ta-actions, .fi-body .fi-ta-header-toolbar > .fi-ta-actions + div { display: contents; }
    .fi-body .fi-ta-header-toolbar .fu-leiste-stichtag { order: 1; }
    .fi-body .fi-ta-header-toolbar .fi-ta-search-field { order: 2; }
    /* (i) zur Suchsprache direkt hinter dem Suchfeld (V14) */
    .fi-body .fi-ta-header-toolbar > .fi-ta-actions > .fu-leiste-suchhilfe { order: 2; margin-inline-start: calc(var(--spacing) * -2); cursor: help; }
    .fi-body .fi-ta-header-toolbar > .fi-ta-actions > * { order: 3; }
    .fi-body .fi-ta-header-toolbar > .fi-ta-actions > .fu-leiste-stichtag { order: 1; }
    .fi-body .fi-ta-header-toolbar > .fi-ta-actions + div > :not(.fi-ta-search-field) { order: 6; }
    /* Ein unsichtbares Füllstück schiebt Filter, Spalten und Export nach rechts, Export ganz außen (25.11.2026) */
    .fi-body .fi-ta-header-toolbar::after { content: ''; order: 4; flex: 1 1 0; }
    .fi-body .fi-ta-header-toolbar > .fi-ta-actions > .fu-leiste-export { order: 7; margin-inline-start: auto; }
    /* Schmale Fenster (Beitragslauf bei 1100 px): Text und Knöpfe im Tabellenkopf brechen um statt rechts hinauszulaufen */
    .fi-body .fi-ta-header { flex-wrap: wrap; min-width: 0; }
    .fi-body .fi-ta-header > * { min-width: 0; }
    .fi-body .fi-ta-header-actions-ctn { flex-wrap: wrap; }
    .fi-body .fi-pagination { padding-block: calc(var(--spacing) * 2); }
    .fi-body .fi-badge { padding-block: 0; }

    /*
     * Formulare und Dialoge: kein Scrollen auf einem 14-Zoll-Laptop (1366×768).
     * Dialoge sind breit genug für zwei Felder nebeneinander; Filament legt jedes Feld in eine
     * eigene Zelle (.fi-grid-col) eines einspaltigen Rasters. Hier wird das Raster des Dialogs
     * zweispaltig. Lange Felder (Textfeld, Datei, Auswahl per Optionsknöpfen, Gruppen) gehen
     * über die ganze Breite. !important, weil Filament die Spaltenzahl als Inline-Stil setzt.
     * Auf dem Handy bleibt es einspaltig.
     */
    @media (min-width: 768px) {
        .fi-body .fi-modal-content > .fi-sc.fi-grid { --cols-default: repeat(2, minmax(0, 1fr)) !important; }
        .fi-body .fi-modal-content > .fi-sc.fi-grid > .fi-grid-col:has(textarea, .fi-fo-file-upload, .fi-fo-radio, fieldset, .fi-sc-section, .fi-fo-repeater, .fi-fo-checkbox-list, .fi-sc-text, .fi-fo-key-value) {
            --col-span-default: 1 / -1 !important;
        }
        /* Gruppen im Dialog (z. B. Anschrift): vier Felder je Zeile */
        .fi-body .fi-modal-content fieldset .fi-sc.fi-grid { --cols-default: repeat(4, minmax(0, 1fr)) !important; --cols-sm: repeat(4, minmax(0, 1fr)) !important; --cols-md: repeat(4, minmax(0, 1fr)) !important; --cols-lg: repeat(4, minmax(0, 1fr)) !important; gap: calc(var(--spacing) * 3) calc(var(--spacing) * 4); }
    }
    /* Weniger Luft zwischen den Feldern und im Rahmen des Dialogs */
    /*
     * Breite Dialoge dürfen auf großen Bildschirmen breiter als 1024 px werden (25.11.2026), je nach Fenster und nur bei
     * Formularen mit mehreren Spalten, Tabellen oder dem Texteditor; einzelne Felder quer über den Bildschirm liest niemand
     * gern. Bei 1024 px Fensterbreite bleibt alles, wie es ist, und füllt den Platz mit Rand.
     */
    @media (min-width: 1200px) {
        .fi-body .fi-modal-window.fi-width-3xl:has(table, .md-feld) { max-width: min(64rem, 92vw); }
        .fi-body .fi-modal-window.fi-width-4xl:has(table, .md-feld, [style*="repeat(2"], [style*="repeat(3"], [style*="repeat(4"]) { max-width: min(72rem, 92vw); }
        .fi-body .fi-modal-window.fi-width-5xl { max-width: min(84rem, 92vw); }
        .fi-body .fi-modal-window:is(.fi-width-6xl, .fi-width-7xl) { max-width: min(100rem, 94vw); }
    }
    .fi-body .fi-modal-content > .fi-sc-has-gap { gap: calc(var(--spacing) * 3) calc(var(--spacing) * 4); }
    .fi-body .fi-modal-header { padding-block: calc(var(--spacing) * 4) calc(var(--spacing) * 2); }
    .fi-body .fi-modal-content { padding-block: calc(var(--spacing) * 2); }
    .fi-body .fi-modal-footer { padding-block: calc(var(--spacing) * 3) calc(var(--spacing) * 4); }
    .fi-body .fi-modal-description { font-size: 0.8125rem; }
    .fi-body fieldset.fi-fieldset { padding: calc(var(--spacing) * 3) calc(var(--spacing) * 4) calc(var(--spacing) * 4); }
    /* Feld: Beschriftung klein und dicht über dem Eingabefeld, niedrige Eingabefelder */
    .fi-body .fi-fo-field { row-gap: calc(var(--spacing) * 1); }
    .fi-body .fi-fo-field-label-content { font-size: 0.8125rem; line-height: 1.125rem; }
    .fi-body .fi-input-wrp .fi-input,
    .fi-body .fi-input-wrp .fi-select-input { padding-block: calc(var(--spacing) * 1.25); font-size: 0.875rem; line-height: 1.25rem; }
    .fi-body .fi-fo-file-upload .filepond--root { min-height: 2.5rem; margin-bottom: 0; }
    .fi-body .fi-fo-file-upload .filepond--drop-label { min-height: 2.5rem; }
    .fi-body .fi-fo-radio { gap: calc(var(--spacing) * 1.5); }
    .fi-body .fi-fo-radio.fi-inline { column-gap: calc(var(--spacing) * 5); }
    /* Abschnitte (z. B. Partneransicht): schmaler Kopf, wenig Innenabstand */
    .fi-body .fi-section-header { padding-block: calc(var(--spacing) * 2.5); }
    .fi-body .fi-section-header-heading { font-size: 0.9375rem; }
    .fi-body .fi-section-content-ctn > .fi-section-content { padding: calc(var(--spacing) * 2.5) calc(var(--spacing) * 4); }
    /* Reiter (Unterseiten eines Bereichs) linksbündig statt mittig, wie der übrige Inhalt */
    .fi-body .fi-tabs:not(.fi-contained) { margin-inline: 0; width: fit-content; }
    /*
     * Reiter über Überschrift und Aktionsknöpfen statt darunter: Die Reiter wählen die Seite,
     * die Knöpfe gehören zur gewählten Seite. Filament setzt die Reiter in .fi-page-main nach
     * dem Seitenkopf; display: contents hebt diesen Rahmen auf, so dass die Reiter im selben
     * Flex-Container wie der Kopf stehen und mit order nach oben rücken. Auf dem Handy zeigt
     * Filament statt der Reiter ohnehin eine Auswahlliste oben.
     */
    .fi-body .fi-page-has-sub-navigation-top .fi-page-main { display: contents; }
    .fi-body .fi-page-has-sub-navigation-top .fi-page-sub-navigation-tabs { order: -1; }
    /* Ausgegraute Knöpfe (fehlendes Recht, App\Filament\Rechtehinweis): deutlich als „nicht verfügbar“ */
    .fi-body .fi-disabled:not(.fi-force-enabled) { opacity: 0.5; filter: grayscale(1); cursor: not-allowed; }
    /*
     * Reiter eines Bereichs (z. B. zwölf unter „Mitglieder“): enger und notfalls umbrechen statt
     * waagerecht zu scrollen, damit auf 1366 px alle sichtbar sind (18.11.2026).
     */
    .fi-body .fi-page-sub-navigation-tabs.fi-tabs { flex-wrap: wrap; overflow-x: visible; }
    .fi-body .fi-page-sub-navigation-tabs .fi-tabs-item { white-space: nowrap; }
    /* Ab neun Einträgen (mit Menü) bei 1280 px noch etwas enger, damit die Leiste einzeilig bleibt */
    @media (max-width: 1340px) {
        .fi-body .fi-page-sub-navigation-tabs.fi-tabs:has(> :nth-child(9)) .fi-tabs-item { padding-inline: .18rem !important; }
    }
    /*
     * Alle Reiterleisten in einer Einheitsgröße, enger und etwas kleiner als Filaments Vorgabe (24.11.2026):
     * Früher schrumpften nur Leisten mit vielen Reitern, das Kassenbuch sah dadurch anders aus als die übrigen
     * Bereiche. In normaler Größe brechen Verwaltung und Beiträge auf 1280 px in zwei Zeilen um (gemessen mit
     * scripts/handbuch/breite-pruefen.cjs), darum gilt die kompakte Größe überall.
     */
    .fi-body .fi-page-sub-navigation-tabs.fi-tabs { gap: 0; }
    .fi-body .fi-page-sub-navigation-tabs .fi-tabs-item { padding-inline: .3rem; font-size: .8125rem; }
    /*
     * Alt gedrückt halten: „Alt+n“ über jedem der ersten neun Reiter (resources/js/tastatur.js, 30.11.2026).
     * Als Schild über dem Reiter statt im Text, damit die Leiste beim Drücken nicht breiter wird und umbricht.
     */
    .fu-alt-hinweise .fi-page-sub-navigation-tabs [data-fundus-reiter] { position: relative; }
    .fu-alt-hinweise .fi-page-sub-navigation-tabs [data-fundus-reiter]::after {
        content: 'Alt+' attr(data-fundus-reiter);
        position: absolute; top: -.6rem; left: 50%; transform: translateX(-50%); z-index: 30; pointer-events: none;
        padding: 0 .3rem; border-radius: .25rem; white-space: nowrap;
        font-size: .6875rem; font-weight: 600; line-height: 1.05rem; letter-spacing: 0;
        color: #fff; background: var(--primary-600); box-shadow: 0 1px 2px rgb(0 0 0 / .25);
    }
    /* Zähler am Reiter (19.2): schmal, damit die Leiste einzeilig bleibt */
    .fi-body .fi-page-sub-navigation-tabs .fi-tabs-item { gap: .2rem; }
    .fi-body .fi-page-sub-navigation-tabs .fi-tabs-item .fi-badge { min-width: 0; padding: 0 .25rem; font-size: .6875rem; line-height: 1rem; }
    @media (max-width: 1365px) {
        .fi-body .fi-page-sub-navigation-tabs .fi-tabs-item { gap: .1rem; }
        .fi-body .fi-page-sub-navigation-tabs .fi-tabs-item .fi-badge { padding: 0 .1rem; font-size: .625rem; box-shadow: none; }
        .fi-body .fi-page-sub-navigation-tabs.fi-tabs:has(> :nth-child(9)):has(.fi-badge) .fi-tabs-item { padding-inline: .24rem !important; font-size: .78rem; letter-spacing: -.005em; }
    }
    /*
     * Dokumente: Der Reiter „Eingang“ (ungesichtete Post) steht durch einen Strich abgesetzt vor den Reitern mit
     * klassifizierten Dokumenten (Fachkonzept 11.7, 23.11.2026).
     */
    .fi-body .fi-tabs-item.fundus-reiter-eingang { margin-inline-end: calc(var(--spacing) * 3); }
    .fi-body .fi-tabs-item.fundus-reiter-eingang::after { content: ''; position: absolute; inset-block: 20%; inset-inline-end: calc(var(--spacing) * -1.5); border-inline-end: 1px solid var(--gray-300); }
    .fi-body .fi-tabs-item.fundus-reiter-eingang { position: relative; }
    /*
     * Zahnrad-Menü des Bereichs (App\Filament\Einstellungsknopf, 26.11.2026): immer ganz rechts in der Reiterleiste,
     * davor die Menü-Reiter „Datenschutz“ und „Zugang“ (Verwaltung). Die Leiste ist dafür so breit wie der Inhalt. Die
     * Menü-Reiter sind grau hinterlegt, damit Arbeit und Einstellungen getrennt aussehen. Bei 1024 px steht am Zahnrad
     * nur das Symbol. Achtung: Das Zahnrad ist ein Kind der Leiste und zählt bei :nth-child(9) oben mit.
     */
    .fi-body .fi-page-sub-navigation-tabs.fi-tabs { width: 100%; }
    .fi-body .fi-page-sub-navigation-tabs > .fi-dropdown { margin-inline-start: auto; }
    .fi-body .fi-page-sub-navigation-tabs > .fi-dropdown ~ .fi-dropdown { margin-inline-start: calc(var(--spacing) * 1); }
    .fi-body .fi-page-sub-navigation-tabs > .fu-zahnrad { margin-inline-start: auto; }
    .fi-body .fi-page-sub-navigation-tabs > .fi-dropdown ~ .fu-zahnrad { margin-inline-start: calc(var(--spacing) * 1); }
    .fi-body .fi-page-sub-navigation-tabs > :is(.fi-dropdown, .fu-zahnrad) .fi-tabs-item { background-color: var(--gray-100); }
    .fi-body .fi-page-sub-navigation-tabs > :is(.fi-dropdown, .fu-zahnrad) .fi-tabs-item.fi-active,
    .fi-body .fi-page-sub-navigation-tabs > :is(.fi-dropdown, .fu-zahnrad) .fi-tabs-item:hover { background-color: var(--gray-200); }
    .dark .fi-body .fi-page-sub-navigation-tabs > :is(.fi-dropdown, .fu-zahnrad) .fi-tabs-item { background-color: var(--gray-800); }
    @media (max-width: 1199px) {
        .fi-body .fu-zahnrad-text { display: none; }
    }
    /* Auf dem Handy: Zahnrad rechts neben der Auswahlliste der Seiten, die dafür Platz lässt */
    @media (max-width: 767px) {
        .fi-body .fi-page-has-sub-navigation .fi-page-header-main-ctn { position: relative; }
        .fi-body .fi-page-has-sub-navigation .fi-page-sub-navigation-dropdown:has(~ .fi-page-main-sub-navigation-mobile-menu-render-hook-ctn > .fu-zahnrad) { margin-inline-end: 2.75rem; }
        .fi-body .fi-page-main-sub-navigation-mobile-menu-render-hook-ctn > .fu-zahnrad { position: absolute; inset-inline-end: 0; top: calc(var(--spacing) * 4); }
    }
    .fi-body .fu-zahnrad-kopf { padding-block: calc(var(--spacing) * 2); font-size: .75rem; font-weight: 600; color: var(--gray-500); }
    .fi-body .fu-zahnrad-aktiv { font-weight: 600; }

    /*
     * Ohne Kopfzeile (26.11.2026): Marke oben in der Seitenleiste, der Einklapp-Pfeil rechts daneben statt davor.
     * Eingeklappt bleibt nur der Pfeil zum Aufklappen.
     */
    .fi-body .fi-sidebar-header { gap: calc(var(--spacing) * 2); }
    .fi-body .fi-sidebar-close-collapse-sidebar-btn { order: 2; }

    /*
     * (?) neben dem Seitentitel (App\Filament\Handbuchhilfe, 26.11.2026): klein und grau, damit es die Überschrift
     * nicht stört; das Panel rechts ist schmal genug, dass die Maske daneben lesbar bleibt (28 rem, bei 1024 px 44 %).
     */
    .fi-body .fi-header-heading { display: inline; }
    .fi-body .fu-hilfe { display: inline-flex; vertical-align: .2em; margin-inline-start: .4rem; }
    .fi-body .fu-hilfe-knopf { display: inline-flex; color: var(--gray-400); border-radius: 9999px; }
    .fi-body .fu-hilfe-knopf:hover { color: var(--primary-600); }
    .fi-body .fu-hilfe-knopf svg { width: 1.25rem; height: 1.25rem; }
    .fi-body .fu-handbuch-panel .fi-modal-window { max-width: min(28rem, 100vw); }
    /* Nur leicht abgedunkelt: Die Maske soll neben der Hilfe lesbar bleiben */
    .fi-body .fu-handbuch-panel .fi-modal-close-overlay { background-color: rgb(3 7 18 / .12); }
    .fi-body .fu-handbuch-panel .hb-text { border: 0; padding: 0; max-width: none; font-size: .875rem; background: transparent; }
    /* Die Überschrift des Abschnitts steht schon im Kopf des Panels */
    .fi-body .fu-handbuch-panel .hb-text > :is(h2, h3):first-child { display: none; }
    .fi-body .fu-hilfe-laden { align-items: center; gap: .5rem; font-size: .875rem; color: var(--gray-500); }
    .fi-body .fu-hilfe-fuss { display: flex; flex-wrap: wrap; gap: .5rem; justify-content: space-between; width: 100%; }
    /* Seitenleiste: weniger Rand oben; seitlich 4 px weniger, damit „Beiträge & Lastschrift“ bei 14 rem ungekürzt
       passt. Eine breitere Seitenleiste nähme den Listen die Breite, die sie bei 1280 px brauchen (Prüfung 2.12.2026). */
    .fi-body .fi-sidebar-nav { padding-block: calc(var(--spacing) * 5); padding-inline: .95rem; }

    /*
     * Handbuchtext (.hb-text): auf der Seite Handbuch und im Seitenpanel hinter dem (?) neben dem Seitentitel
     * (App\Filament\Handbuchhilfe, 26.11.2026). Immer hell, weil die Screenshots hell sind.
     */
    .hb-text { background: #fff; color: #1f2937; border: 1px solid #e5e7eb; border-radius: .5rem; padding: 1rem 1.5rem; line-height: 1.55; max-width: 60rem; }
    .hb-text h1 { font-size: 1.5rem; font-weight: 700; margin: 0 0 .75rem; }
    .hb-text h2 { font-size: 1.2rem; font-weight: 700; margin: 1.5rem 0 .5rem; padding-top: .25rem; border-top: 1px solid #e5e7eb; scroll-margin-top: 4.5rem; }
    .hb-text h3 { font-size: 1.02rem; font-weight: 700; margin: 1.1rem 0 .4rem; scroll-margin-top: 4.5rem; }
    .hb-text h2:target, .hb-text h3:target { background: #ccfbf1; border-radius: .25rem; }
    .hb-text p, .hb-text ul, .hb-text ol, .hb-text table, .hb-text pre, .hb-text blockquote, .hb-text picture { margin: 0 0 .75rem; }
    .hb-text ul { list-style: disc; padding-left: 1.4rem; }
    .hb-text ol { list-style: decimal; padding-left: 1.4rem; }
    .hb-text li { margin-bottom: .2rem; }
    .hb-text a { color: #0f766e; text-decoration: underline; }
    .hb-text code { font-size: .85em; background: #f3f4f6; padding: .05rem .25rem; border-radius: .2rem; }
    .hb-text pre { background: #f3f4f6; padding: .6rem .8rem; border-radius: .35rem; overflow-x: auto; font-size: .8rem; line-height: 1.35; }
    .hb-text pre code { background: none; padding: 0; }
    .hb-text blockquote { border-left: 3px solid #14b8a6; padding: .25rem .75rem; background: #f0fdfa; }
    /* Breite Tabellen scrollen waagerecht statt rechts abgeschnitten zu werden (Handy, Seitenpanel) */
    .hb-text table { border-collapse: collapse; font-size: .875rem; display: block; max-width: 100%; overflow-x: auto; }
    .hb-text th, .hb-text td { border: 1px solid #e5e7eb; padding: .25rem .5rem; text-align: left; vertical-align: top; }
    .hb-text th { background: #f9fafb; }
    .hb-text img { max-width: 100%; height: auto; border: 1px solid #e5e7eb; border-radius: .35rem; display: block; }
    .hb-text { overflow-wrap: break-word; }
    @media (max-width: 640px) { .hb-text { padding: .75rem .85rem; } }

    /*
     * Anmeldecodes (App\Filament\Codeeingabe, 19.11.2026): Kästchen, Beschriftung und Ziffern zentriert,
     * beim Kennwort-Abfragen, Einrichten und beim Wiederherstellungscode.
     */
    .fu-code .fi-fo-field-label-ctn,
    .fu-code .fi-fo-field-label-col { justify-content: center; text-align: center; }
    .fu-code .fi-one-time-code-input-ctn { justify-content: center; margin-inline: auto; }
    .fu-code .fi-one-time-code-input-digit { text-align: center; }
    .fu-code .fi-input-wrp { max-width: 18rem; margin-inline: auto; }
    .fu-code input.fi-input { text-align: center; letter-spacing: .15em; font-variant-numeric: tabular-nums; }
    .fu-code .fi-fo-field-content-col { align-items: center; text-align: center; }
    .fu-code .fi-fo-field-content-col > .fi-sc { justify-content: center; }

    /*
     * Aufnahmemaske „Neues Mitglied“ (App\Filament\Seiten\Mitglieder\Aufnahmedialog, 20.11.2026): Abschnitte als
     * schmale Zwischenüberschrift statt Fieldset, Dublettenhinweis als gelber Kasten, Häkchen auf Höhe der Felder.
     */
    .fu-abschnitt { font-size: .75rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--gray-500);
        border-top: 1px solid var(--gray-200); padding-top: .35rem; margin-bottom: -.5rem; }
    .dark .fu-abschnitt { border-top-color: var(--gray-700); color: var(--gray-400); }
    .fu-dublette { border: 1px solid var(--warning-400); background: var(--warning-50); color: var(--warning-900); border-radius: .5rem;
        padding: .35rem .75rem; font-size: .8125rem; line-height: 1.35; }
    .dark .fu-dublette { background: color-mix(in oklab, var(--warning-500) 12%, transparent); color: var(--warning-200); border-color: var(--warning-600); }
    .fu-dublette-titel { font-weight: 600; }
    .fu-dublette ul { margin: .15rem 0 0; }
    .fu-dublette li { display: flex; gap: .75rem; align-items: center; padding: 1px 0; }
    .fu-dublette li > span { flex: 1; }
    .fu-dublette-mitglied { font-weight: 600; }
    .fu-dublette-knopf { color: var(--primary-700); font-weight: 600; white-space: nowrap; cursor: pointer; }
    .dark .fu-dublette-knopf { color: var(--primary-400); }
    /* KI-Vorbelegung (11.9): vom Sprachmodell gelesene Felder violett umrandet, bis ein Mensch sie geprüft und gespeichert hat */
    .fu-ki input, .fu-ki select, .fu-ki .fi-input-wrp { background-color: color-mix(in oklab, #7c3aed 7%, transparent); }
    .fu-ki .fi-input-wrp { box-shadow: 0 0 0 1.5px #8b5cf6; }
    /* KI unsicher (Sicherheit unter dokumente.ki_sicherheit_schwelle, 23.11.2026): gelb statt violett */
    .fu-ki-unsicher input, .fu-ki-unsicher select, .fu-ki-unsicher .fi-input-wrp { background-color: color-mix(in oklab, #f59e0b 14%, transparent); }
    .fu-ki-unsicher .fi-input-wrp { box-shadow: 0 0 0 1.5px #f59e0b; }
    .fu-ki-kopf { border-color: #8b5cf6; background: color-mix(in oklab, #7c3aed 6%, white); color: var(--gray-800); }
    .dark .fu-ki-kopf { background: color-mix(in oklab, #7c3aed 14%, transparent); color: var(--gray-100); border-color: #7c3aed; }
    .fu-ki-kopf ul { list-style: disc; padding-left: 1.1rem; }
    .fu-dublette-knopf:hover, .fu-dublette-link:hover { text-decoration: underline; }
    .fu-dublette-link { white-space: nowrap; color: inherit; opacity: .8; }
    .fu-dublette-gewaehlt { border-color: var(--primary-400); background: var(--primary-50); color: inherit; }
    .dark .fu-dublette-gewaehlt { background: color-mix(in oklab, var(--primary-500) 12%, transparent); border-color: var(--primary-600); }
    .fu-hinweis { font-size: .8125rem; color: var(--gray-500); }
    .fu-checkbox-in-zeile { padding-top: 1.9rem; }

    /*
     * Adressabgleich (20.11.2026): in „Anschrift jetzt“ falsche oder fehlende Teile fett rot, im Vorschlag
     * die neuen Teile fett blau. Eigene Klassen, weil Filament nur die Farbvariablen mitbringt, nicht text-danger-600.
     */
    .fu-abgleich-falsch { color: var(--danger-600); font-weight: 700; }
    .dark .fu-abgleich-falsch { color: var(--danger-400); }
    .fu-abgleich-neu { color: var(--info-600); font-weight: 700; }
    .dark .fu-abgleich-neu { color: var(--info-400); }

    /*
     * Tabellen in Ansichten und Fenstern (Blade, nicht Filament-Tabelle), überall gleich (Vereinheitlichen V15 B1,
     * 6.12.2026). Vorher setzte jede Ansicht ihre Zellen selbst, in fünf Varianten. Nur direkte Zellen, damit
     * eine Tabelle in einer Zelle nicht doppelt Rahmen bekommt. Druckansichten (Bestandsliste, Inventarverzeichnis,
     * Teilnehmerliste) behalten ihr schwarzes Raster fürs Papier.
     */
    .fu-tabelle { width: 100%; border-collapse: collapse; font-size: .8125rem; line-height: 1.25rem; }
    .fu-tabelle > * > tr > th { text-align: left; padding: .2rem .5rem; font-weight: 600; vertical-align: bottom;
        border-bottom: 1px solid color-mix(in srgb, currentColor 30%, transparent); }
    .fu-tabelle > * > tr > td { padding: .2rem .5rem; vertical-align: top;
        border-bottom: 1px solid color-mix(in srgb, currentColor 12%, transparent); }
    .fu-tabelle > * > tr > .fu-zahl { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
</style>
