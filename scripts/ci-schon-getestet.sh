#!/bin/sh
# =============================================================================
# NUR FÜR DIE CI: War ein Job für diesen Commit in einem PR-Lauf schon grün?
# =============================================================================
# Aufruf: scripts/ci-schon-getestet.sh <Commit-SHA> [<Jobname>]
#   Jobname: Voreinstellung "Tests (PostgreSQL 18)"; für die Prüfungen
#            "Prüfungen (Stil, Analyse, Abhängigkeiten, Doku)" (seit 26.11.2026)
#            Der Name gilt als Anfang: Die Tests laufen seit 30.11.2026 in Teilen
#            ("Tests (PostgreSQL 18) 1/2", "… 2/2"), und ALLE Teile müssen grün sein.
# Endet mit 0, wenn ein abgeschlossener CI-Lauf (Ereignis pull_request) für genau diesen Commit
# Jobs mit diesem Namen hat und alle davon erfolgreich waren, sonst mit 1. Fragt die GitHub-API mit dem
# Token des Laufs (GH_TOKEN, Recht actions: read). Aufgerufen von scripts/ci-aenderungen.sh.
set -eu

sha="${1:?Commit fehlt}"
job="${2:-Tests (PostgreSQL 18)}"
: "${GITHUB_REPOSITORY:?}"

laeufe=$(gh api "repos/$GITHUB_REPOSITORY/actions/runs?head_sha=$sha&event=pull_request&status=completed&per_page=20" \
    --jq '.workflow_runs[] | select(.name == "CI") | .id') || exit 1

for lauf in $laeufe; do
    if JOB="$job" gh api "repos/$GITHUB_REPOSITORY/actions/runs/$lauf/jobs" \
        --jq '[.jobs[] | select(.name == env.JOB or (.name | startswith(env.JOB + " ")))]
              | length > 0 and all(.conclusion == "success")' | grep -qx true; then
        echo "„$job“ im PR grün: https://github.com/$GITHUB_REPOSITORY/actions/runs/$lauf"
        exit 0
    fi
done
echo "Kein grüner Lauf von „$job“ im PR für $sha gefunden."
exit 1
