#!/bin/sh
# =============================================================================
# NUR FÜR DIE CI: Was hat sich im Pull Request geändert?
# =============================================================================
# Schreibt "pakete", "image", "code", "tests" und auf main "im_pr_geprueft" (true/false) nach
# $GITHUB_OUTPUT. Der Job "pruefungen" nutzt sie für Stückliste und Image und lässt bei reinen
# Doku-PRs (code=false) die Code-Prüfungen weg, auf main bei schon im PR geprüftem Stand alle außer
# PHPStan; der Job "tests" fragt "tests", ob er laufen muss. Die Tests starten damit
# gleichzeitig mit den Prüfungen und warten nicht mehr auf sie.
#
# Aufruf: scripts/ci-aenderungen.sh <Ereignis> <Zielzweig>
#   Ereignis:   github.event_name (pull_request, push, ...)
#   Zielzweig:  github.base_ref (nur bei pull_request)
set -eu

ereignis="${1:?Ereignis fehlt}"
zielzweig="${2:-}"
ausgabe="${GITHUB_OUTPUT:-/dev/stdout}"

# Bei Push auf main und bei Tags: Stückliste immer. Das Image baut dort der Job "bauen"; ein
# zweiter Bau im Job "image" kostete nur Minuten.
# Tests auf main entfallen, wenn der Merge- oder Squash-Commit genau den Stand des PR-Kopfs hat (gleicher
# Git-Baum) und die Tests für diesen Kopf im PR grün waren (23.11.2026). Dann prüfte der PR
# denselben Code; ein zweiter Lauf kostete 5 Minuten und hielt das Image 4 Minuten auf.
# Ebenso die Prüfungen außer PHPStan ("im_pr_geprueft", 26.11.2026): Pint, Audits, Lizenzen
# und Stückliste im Repository kosteten auf main gut eine Minute und hielten das Image auf. PHPStan
# läuft weiter, weil nur main seinen Ergebnis-Cache für die PRs schreibt (mit Cache 10–20 s).
# Bei jedem Zweifel (PR nicht erkennbar, anderer Baum, API nicht erreichbar) läuft alles.
if [ "$ereignis" != "pull_request" ]; then
    { echo "pakete=true"; echo "image=false"; echo "code=true"; echo "langsam=true"; } >> "$ausgabe"
    pr_kopf=""
    if [ "$ereignis" = "push" ] && [ "${GITHUB_REF:-}" = "refs/heads/main" ]; then
        if ! kopf=$(git rev-parse -q --verify HEAD^2); then
            # Squash-Merge (24.12.2026): ein einzelner Commit ohne zweiten Elternteil. Die PR-Nummer hängt GitHub
            # an den Titel an, „… (#412)“; darüber kommt der PR-Kopf. Stimmt die Nummer nicht, passt der Baum nicht.
            kopf=""
            nummer=$(git log -1 --format=%s | sed -n 's/.*(#\([0-9][0-9]*\))$/\1/p')
            if [ -n "$nummer" ] && git fetch --quiet origin "refs/pull/$nummer/head"; then
                kopf=$(git rev-parse FETCH_HEAD)
            fi
        fi
        if [ -n "$kopf" ] && [ "$(git rev-parse 'HEAD^{tree}')" = "$(git rev-parse "$kopf^{tree}")" ]; then
            pr_kopf="$kopf"
        fi
    fi
    if [ -n "$pr_kopf" ] && scripts/ci-schon-getestet.sh "$pr_kopf"; then
        echo "Stand von $pr_kopf ist im PR schon grün getestet: Tests entfallen."
        echo "tests=false" >> "$ausgabe"
    else
        echo "tests=true" >> "$ausgabe"
    fi
    if [ -n "$pr_kopf" ] && scripts/ci-schon-getestet.sh "$pr_kopf" "Prüfungen (Stil, Analyse, Abhängigkeiten, Doku)"; then
        echo "Stand von $pr_kopf ist im PR schon grün geprüft: nur PHPStan läuft (für den Cache)."
        echo "im_pr_geprueft=true" >> "$ausgabe"
    else
        echo "im_pr_geprueft=false" >> "$ausgabe"
    fi
    exit 0
fi

git diff --name-only "origin/${zielzweig}...HEAD" > /tmp/geaendert.txt
cat /tmp/geaendert.txt
treffer() { grep -qE "$1" /tmp/geaendert.txt && echo true || echo false; }

# Stückliste: nur wenn sich Pakete ändern (Grype prüft die Pakete, nicht den eigenen Code)
echo "pakete=$(treffer '^(composer\.(json|lock)|package(-lock)?\.json|\.github/workflows/ci\.yml|\.github/actions/stueckliste/.*)$')" >> "$ausgabe"
# Image: nur wenn sich etwas ändert, das den Bau scheitern lassen kann
echo "image=$(treffer '^(Dockerfile|\.dockerignore|docker/|composer\.(json|lock)|package(-lock)?\.json|vite\.config\.|resources/(css|js)/|\.github/workflows/ci\.yml)')" >> "$ausgabe"
# Gruppe "langsam" (30.11.2026): im PR nur, wenn sich etwas ändert, das sie prüft: Dokumente
# und Texterkennung, Kassenbuch-Vorlage, QR-Leser, Handbuch-Daten (Seeder, Migrationen, Kataloge),
# die Testdateien selbst, Pakete oder die CI. Auf main und bei Tags läuft sie immer, wenn Tests laufen.
echo "langsam=$(treffer '^(app/(Dokumente|Kassenbuch|Handbuch)/|database/|resources/katalog/|tests/(Support/|TestCase\.php|(Unit|Feature)/(Dokumente|Kassenbuch|Betrieb)/)|composer\.(json|lock)|phpunit\.xml|\.github/workflows/ci\.yml|scripts/tests-aufteilen\.php)')" >> "$ausgabe"
# Tests: nicht, wenn nur Doku geändert ist (docs/, changelog.d/, Markdown im Hauptordner,
# PR-Vorlage). Die Doku-Prüfung läuft trotzdem. Ausnahme: datenmodell.md und
# datenmodell-diagramme.md samt Ordner datenmodell-diagramme/; die ER-Diagramme prüft der Test-Job gegen das Schema.
if grep -vqE '^(docs/|changelog\.d/|[^/]+\.md$|\.github/pull_request_template\.md$)' /tmp/geaendert.txt \
   || grep -qE '^docs/technik/datenmodell(-diagramme)?(\.md$|/)' /tmp/geaendert.txt; then
    { echo "code=true"; echo "tests=true"; } >> "$ausgabe"
else
    { echo "code=false"; echo "tests=false"; } >> "$ausgabe"
    echo "Nur Doku geändert: Tests und Code-Prüfungen entfallen."
fi
