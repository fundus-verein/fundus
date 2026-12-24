#!/usr/bin/env bash
# Bei jedem Start des Devcontainers (postStartCommand): Webserver im Hintergrund.
# Bringt vorher die Datenbank auf den Stand (datenbank-aktualisieren.sh).
# Ausgabe in storage/logs/server.log. Nach git pull oder zum Neustart: bash .devcontainer/starten.sh
#
# Wartet, bis die Anmeldeseite fehlerfrei antwortet, und meldet dann deutlich
# „Fundus ist bereit“ mit der Adresse. Das ist das Signal, dass der Aufbau fertig ist.
# Bewusst nicht /up: Das antwortet auch ohne Datenbank, die Anmeldeseite braucht sie
# (Sitzungen liegen in der Datenbank).
set -euo pipefail
cd "$(dirname "$0")/.."

# Zuerst die Datenbank auf den Stand des Codes bringen: Nach "git pull" auf einen Zweig
# mit neuen Tabellen fehlen sonst Tabellen (Fehler 42P01 "relation … does not exist").
if ! bash .devcontainer/datenbank-aktualisieren.sh; then
    echo "Fundus ist NICHT bereit: Die Datenbank ließ sich nicht aktualisieren (Fehler steht direkt darüber)." >&2
    exit 1
fi

# Alten Server beenden, auch seinen Kindprozess (php -S), der sonst Port 8000 belegt
pkill -f 'artisan serve' 2>/dev/null || true
pkill -f 'php[0-9.]* -S 0.0.0.0:8000' 2>/dev/null || true
sleep 1
# --tries=1: nicht still auf Port 8001 ausweichen, wenn 8000 belegt ist
nohup php artisan serve --host=0.0.0.0 --port=8000 --tries=1 > storage/logs/server.log 2>&1 &

echo "Fundus startet auf Port 8000 …"
for _ in $(seq 1 60); do
    if curl -fs -o /dev/null http://localhost:8000/verwaltung/login; then
        url="$(grep -E '^APP_URL=' .env | cut -d= -f2-)"
        cat <<MELDUNG

==============================================================
  Fundus ist bereit.

  Anmeldung:     ${url}/verwaltung
  Anmelden:      admin/admin, vorsitz/vorsitz, kasse/kasse,
                 schrift/schrift (ohne zweiten Faktor)
  Anleitung:     docs/technik/devcontainer.md
==============================================================

MELDUNG
        exit 0
    fi
    sleep 1
done

# Nicht bereit: sagen, woran es liegt
{
    echo
    echo "Fundus ist NICHT bereit: Die Anmeldeseite antwortet nach 60 Sekunden nicht fehlerfrei."
    echo "HTTP-Status: $(curl -s -o /dev/null -w '%{http_code}' http://localhost:8000/verwaltung/login || true)"
    if pg_isready -h datenbank -q 2>/dev/null; then
        echo "Datenbank: erreichbar"
    else
        echo "Datenbank: NICHT erreichbar (läuft der Dienst „datenbank“? Ist das ein Wiederherstellungs-Container?)"
    fi
    echo "Letzter Fehler aus storage/logs/laravel.log:"
    grep -E '^\[[0-9]{4}-' storage/logs/laravel.log 2>/dev/null | tail -1 | cut -c1-300 || true
    echo "Webserver-Log: storage/logs/server.log"
} >&2
exit 1
