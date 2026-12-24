#!/usr/bin/env bash
# =============================================================================
# NUR FÜR ENTWICKLUNG: Datenbank leeren und mit den Handbuch-Daten füllen.
# =============================================================================
# Grundlage für die Screenshots im Benutzerhandbuch (docs/handbuch/). Löscht die
# Datenbank aus der .env komplett (scripts/datenbank-neu-aufsetzen.sh), migriert,
# gleicht die Plattform-Kataloge ab und spielt die erfundenen Handbuch-Daten ein
# (database/seeders/HandbuchDatenSeeder.php, baut auf den Demo-Daten auf).
#
# Aufruf aus dem Projektordner:
#   bash scripts/handbuch/daten-aufsetzen.sh
#
# Liest die Verbindung aus der .env (DB_HOST, DB_PORT, DB_DATABASE, POSTGRES_PASSWORD
# und die Kennwörter der Rollen). Superuser ist "postgres", wie im Devcontainer.
set -euo pipefail
cd "$(dirname "$0")/../.."

if [ ! -f .env ]; then
    echo "Abbruch: Es gibt keine .env. Erst Fundus einrichten (docs/technik/devcontainer.md)." >&2
    exit 1
fi
set -a
# shellcheck disable=SC1091
. ./.env
set +a

if [ "${APP_ENV:-}" = "production" ]; then
    echo "Abbruch: APP_ENV=production. Dieses Skript löscht alle Daten." >&2
    exit 1
fi

export PGHOST="${PGHOST:-${DB_HOST:-127.0.0.1}}"
export PGPORT="${PGPORT:-${DB_PORT:-5432}}"
export PGUSER="${PGUSER_SUPER:-postgres}"
export PGPASSWORD="${POSTGRES_PASSWORD:-postgres}"
export PGDATABASE="${DB_DATABASE:-fundus}"

echo "==> Datenbank ${PGDATABASE} auf ${PGHOST}:${PGPORT} neu aufsetzen"
sh scripts/datenbank-neu-aufsetzen.sh

echo "==> Plattform-Kataloge"
php artisan fundus:katalog-abgleichen

echo "==> Handbuch-Daten"
php artisan db:seed --class=HandbuchDatenSeeder --force

echo
echo "Fertig. Anmelden mit Kurzname = Kennwort (admin, vorsitz, kasse, schrift), siehe docs/handbuch/screenshots.md."
