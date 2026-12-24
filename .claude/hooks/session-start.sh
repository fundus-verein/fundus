#!/bin/bash
# SessionStart-Hook (nur Cloud-Umgebung von Claude Code): PostgreSQL starten und nachholen,
# was sich seit dem Abbild der Umgebung geändert hat. Ohne Änderung wenige Sekunden.
# Hintergrund: docs/technik/cloud-umgebung.md
set -uo pipefail
if [ "${CLAUDE_CODE_REMOTE:-}" != "true" ]; then
  exit 0
fi
cd "${CLAUDE_PROJECT_DIR:-.}"
# Ausführliche Ausgabe ins Log, dem Agenten nur die Schlusszeile zeigen
bash scripts/cloud-umgebung.sh --sitzung 2>>/tmp/fundus-cloud-sitzung.log | tail -n 1
exit 0
