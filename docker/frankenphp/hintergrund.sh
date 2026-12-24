#!/bin/bash
# Dienst "hintergrund": Warteschlange (queue:work) und Zeitplan (schedule:work) in einem Container.
#
# Warum ein Container: beide brauchen dasselbe Image und dieselbe .env, und auf kleinen VMs spart
# jeder PHP-Prozess Arbeitsspeicher. Laravel verlangt ohnehin zwei Prozesse, darum startet dieses
# Skript beide und hält sie zusammen.
#
# - queue:work endet planmäßig nach --max-time (Speicher freigeben); das Skript startet ihn dann
#   neu, ohne den Zeitplan zu stören.
# - Endet schedule:work, endet der ganze Container mit Fehler; Docker startet ihn neu.
# - Ein zweiter, schlanker Arbeiter holt nur die Warteschlange „eilig“ ab (Anmelde- und Bestätigungslinks,
#   App\Kommunikation\Systemnachricht::eilig). So wartet ein Link, der nur Minuten gilt, nie hinter einer
#   Versandwelle, KI-Lesung oder einem Export. Der Hauptarbeiter nimmt „eilig“ ebenfalls zuerst (27.11.2026).
# - SIGTERM (docker compose stop/down) geht an beide Prozesse, damit ein laufender Auftrag sauber
#   zu Ende kommt (Laravel beendet queue:work nach dem aktuellen Auftrag).
set -u
cd /app

# Arbeitsordner auf dem flüchtigen tmpfs anlegen (read_only in compose.yaml, wie in start.sh)
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

plan=""
arbeit=""
eilig=""

beenden() {
    trap - TERM INT
    [ -n "$plan" ] && kill -TERM "$plan" 2>/dev/null
    [ -n "$arbeit" ] && kill -TERM "$arbeit" 2>/dev/null
    [ -n "$eilig" ] && kill -TERM "$eilig" 2>/dev/null
    wait
    exit 0
}
trap beenden TERM INT

php artisan schedule:work &
plan=$!

# Eiliger Arbeiter in eigener Schleife; die Untershell beendet ihren laufenden queue:work bei SIGTERM mit
(
    trap 'kill -TERM $kind 2>/dev/null; wait; exit 0' TERM
    kind=""
    while true; do
        php artisan queue:work --queue=eilig --sleep=1 --tries=3 --max-time=3600 &
        kind=$!
        wait "$kind"
    done
) &
eilig=$!

while kill -0 "$plan" 2>/dev/null; do
    php artisan queue:work --queue=eilig,default --sleep=3 --tries=3 --max-time=3600 &
    arbeit=$!
    wait "$arbeit"
done

echo "schedule:work ist beendet, der Dienst startet neu." >&2
exit 1
