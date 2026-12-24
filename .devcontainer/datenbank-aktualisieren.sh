#!/usr/bin/env bash
# Bringt die Datenbanken im Devcontainer auf den Stand des Codes. Läuft bei der Einrichtung
# und bei jedem Start (starten.sh), also auch nach "git pull" auf einen Zweig mit neuen
# Migrationen. Jeder Schritt ist wiederholbar: Was schon erledigt ist, bleibt, wie es ist.
set -euo pipefail
cd "$(dirname "$0")/.."

until pg_isready -h datenbank -q; do sleep 1; done

echo "==> Datenbank fundus: Migrationen und Kataloge"
php artisan migrate --database=pgsql_owner --force
php artisan fundus:katalog-abgleichen

# Die Testdatenbank legt einrichten.sh an; gibt es sie, wird sie mitgezogen
if [ -f .env.testing ]; then
    echo "==> Testdatenbank fundus_test: Migrationen und Kataloge"
    DB_DATABASE=fundus_test php artisan migrate --database=pgsql_owner --force
    DB_DATABASE=fundus_test php artisan fundus:katalog-abgleichen
fi

# Demo-Daten: legt nur an, was fehlt (z. B. Partner auf einem neuen Zweig), Passwörter
# werden auf die Kurznamen zurückgesetzt
echo "==> Demo-Daten"
php artisan db:seed --class=DemoDatenSeeder --force

# Kontrolle: Es darf keine Migration mehr ausstehen
php artisan migrate:status --database=pgsql_owner --pending=1 > /dev/null
