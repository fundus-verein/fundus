#!/bin/sh
# =============================================================================
# Bank-Container für den Bankabruf holen und einrichten (Fachkonzept 10.7, 8.12.2026)
# =============================================================================
# Aufruf im Serverordner (neben compose.yaml) über das Werkzeug ./fundus:
#
#     ./fundus bank                  # Image des Bank-Containers holen und, falls er läuft, neu starten
#     ./fundus bank einrichten       # holen, dann Zugang einrichten (Anmeldename und PIN tippen), dann starten
#
# Das Image baut seit 13.12.2026 die CI (ghcr.io/fundus-verein/fundus-bank, dieselben Tags wie das Fundus-Image). Vorher baute
# dieses Skript es auf dem Server; nach einem „docker system prune“ fehlte es dann, und „docker compose up“ scheiterte
# (13.12.2026). Jetzt holt „docker compose pull“ es wie jedes andere Image. Zugang und PIN liegen im Volume
# „bankdaten“, nicht im Image; ein neues Image ändert daran nichts.
# Anleitung: docs/technik/installation.md, Abschnitt 6b.
set -eu

cd "${FUNDUS_ORDNER:-.}"

if ! grep -Eq '^COMPOSE_PROFILES=.*\bbank\b' .env 2>/dev/null; then
    echo "Abbruch: In der .env fehlt COMPOSE_PROFILES=bank (mehrere Profile mit Komma: ki,bank)." >&2
    exit 2
fi
case "${1:-}" in
    ''|einrichten) ;;
    *) echo "Unbekannter Zusatz „$1“ (nur: einrichten)." >&2; exit 2 ;;
esac

echo "==> Hole das Image des Bank-Containers"
docker compose pull bank

if [ "${1:-}" = "einrichten" ]; then
    echo "==> Zugang einrichten (Anmeldename und PIN des Online-Bankings; die PIN bleibt im Bank-Container)"
    docker compose run --rm bank einrichten
    echo "==> Bank-Container starten"
    docker compose up -d bank
    echo "Fertig. In Fundus unter Kassenbuch › Kontoumsätze „Umsätze abrufen“ probieren."
elif docker compose ps --services 2>/dev/null | grep -qx bank; then
    # Läuft der Container schon, mit dem neuen Image neu starten
    docker compose up -d bank
fi

# Bis 13.12.2026 baute der Server das Image selbst unter dem Namen fundus-bank; das braucht niemand mehr
docker image rm fundus-bank > /dev/null 2>&1 || true
