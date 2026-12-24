#!/usr/bin/env bash
# =============================================================================
# Fundus: Fachkonzept und Handbuch als PDF
# =============================================================================
#
#   bash scripts/pdf/doku-pdf.sh                # beide
#   bash scripts/pdf/doku-pdf.sh fachkonzept    # nur eines (oder: handbuch)
#
# Ergebnis: build/pdf/fundus-fachkonzept.pdf und build/pdf/fundus-handbuch.pdf (nicht im Repository).
# Anderer Ordner: DOKU_ZIEL=/pfad bash scripts/pdf/doku-pdf.sh
#
# Braucht pandoc (ab 3.1) und typst (0.15, dieselbe Fassung wie für die Briefe). Quelle bleibt das Markdown in
# docs/; Schriften kommen aus resources/schriften, nichts wird aus dem Netz geladen. Anleitung: docs/technik/doku-als-pdf.md
set -euo pipefail

cd "$(dirname "$0")/../.."
wurzel=$PWD
ziel=${DOKU_ZIEL:-build/pdf}

for programm in pandoc typst; do
    command -v "$programm" >/dev/null || { echo "Es fehlt: $programm (docs/technik/doku-als-pdf.md)" >&2; exit 1; }
done

arbeit=$(mktemp -d)
trap 'rm -rf "$arbeit"' EXIT
mkdir -p "$ziel"

# Wert aus der Tabelle in kapitel/00a-kopf.md, z. B. „Version“
kopfwert() { sed -n "s/^| \*\*$1\*\* | \(.*\) |\$/\1/p" docs/fachkonzept/kapitel/00a-kopf.md; }

# kapitel_anhaengen <ordner> <ebene> <name …>: jede Datei nach Typst übersetzen und an haupt.typ hängen
kapitel_anhaengen() {
    local ordner=$1 ebene=$2 name
    shift 2
    for name in "$@"; do
        # Sprungziel für Links auf die ganze Datei („kassenbuch.md“)
        printf '\n#pagebreak(weak: true)\n#metadata("%s") #label("%s--")\n' "$name" "$name"
        DOKU_DATEI=$name DOKU_DATEIEN="$*" DOKU_EBENE=$ebene DOKU_BILDER="/docs/handbuch/" \
            pandoc --from gfm --to typst --wrap=none --lua-filter scripts/pdf/filter.lua "$ordner/$name.md"
    done >> "$arbeit/haupt.typ"
}

setzen() {
    # --root: Bilder liegen im Repository, die Zwischendatei daneben in build/
    mkdir -p build
    cp "$arbeit/haupt.typ" "build/$1.typ"
    typst compile --root "$wurzel" --ignore-system-fonts --font-path resources/schriften/inter "build/$1.typ" "$ziel/$1.pdf"
    rm "build/$1.typ"
    echo "$ziel/$1.pdf ($(du -h "$ziel/$1.pdf" | cut -f1))"
}

fachkonzept() {
    cat > "$arbeit/haupt.typ" <<TYPST
#import "/scripts/pdf/vorlage.typ": bild, doku, tabelle
#show: doku.with(titel: "Fundus", untertitel: "Fachkonzept für die Verwaltung eines Fördervereins",
  kopf: "Fundus · Fachkonzept $(kopfwert Version)",
  angaben: (("Version", "$(kopfwert Version)"), ("Stand", "$(kopfwert Stand)"),
    ("Zeichen", [*[A]* markiert eine Annahme, *[?]* eine offene Frage.])))
TYPST
    # 00a (Titel) und 00c (Inhalt) ersetzen Titelseite und Verzeichnis der Vorlage
    local namen
    mapfile -t namen < <(cd docs/fachkonzept/kapitel && printf '%s\n' [0-9]*.md | grep -v '^00' | sed 's/\.md$//')
    kapitel_anhaengen docs/fachkonzept/kapitel 1 "${namen[@]}"
    setzen fundus-fachkonzept
}

handbuch() {
    cat > "$arbeit/haupt.typ" <<TYPST
#import "/scripts/pdf/vorlage.typ": bild, doku, tabelle
#show: doku.with(titel: "Fundus", untertitel: "Handbuch für den Verein", kopf: "Fundus · Handbuch",
  angaben: (("Stand", "$(git log -1 --format=%cd --date=format:%d.%m.%Y -- docs/handbuch)"),
    ("Bilder", "Alle Namen, Anschriften, Kontonummern und Beträge sind erfunden.")))
TYPST
    # Reihenfolge wie im Inhaltsverzeichnis des Handbuchs, damit ein neues Kapitel von selbst dazukommt
    local namen
    mapfile -t namen < <(sed -n 's/^| \[[0-9]*\. [^]]*\](\([a-z-]*\)\.md).*/\1/p' docs/handbuch/README.md)
    kapitel_anhaengen docs/handbuch 0 README "${namen[@]}"
    setzen fundus-handbuch
}

case ${1:-beide} in
    fachkonzept) fachkonzept ;;
    handbuch) handbuch ;;
    beide) fachkonzept; handbuch ;;
    *) echo "Aufruf: bash scripts/pdf/doku-pdf.sh [fachkonzept|handbuch]" >&2; exit 1 ;;
esac
