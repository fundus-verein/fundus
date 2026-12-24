#!/usr/bin/env bash
# Einmalige Einrichtung des Devcontainers (postCreateCommand).
# Legt .env an, installiert Abhängigkeiten, migriert die Datenbank und
# spielt Demo-Konten ein. Darf mehrfach laufen.
set -euo pipefail
cd "$(dirname "$0")/.."

echo "==> .env"
if [ ! -f .env ]; then
    cp .env.example .env
    # Datenbank im Compose-Netz, feste Testkennwörter (siehe .devcontainer/compose.yaml)
    sed -i \
        -e 's/^DB_HOST=.*/DB_HOST=datenbank/' \
        -e 's/^DB_PORT=.*/DB_PORT=5432/' \
        -e 's/^DB_PASSWORD=.*/DB_PASSWORD=app-dev/' \
        -e 's/^DB_OWNER_PASSWORD=.*/DB_OWNER_PASSWORD=owner-dev/' \
        -e 's/^DB_SICHERUNG_PASSWORD=.*/DB_SICHERUNG_PASSWORD=sicherung-dev/' \
        -e 's/^POSTGRES_PASSWORD=.*/POSTGRES_PASSWORD=postgres/' \
        -e 's/^AUTH_DEMO_ANMELDUNG=.*/AUTH_DEMO_ANMELDUNG=true/' \
        .env
    # Codespaces liefert die Seite über einen HTTPS-Proxy aus
    if [ -n "${CODESPACE_NAME:-}" ]; then
        url="https://${CODESPACE_NAME}-8000.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}"
    else
        url="http://localhost:8000"
    fi
    sed -i -e "s#^APP_URL=.*#APP_URL=${url}#" .env
    printf '\n# Devcontainer: dem Weiterleitungs-Proxy von Codespaces vertrauen\nTRUSTED_PROXIES=*\n' >> .env
fi
# Auch für ältere .env ohne den Schalter: Anmeldung zum Testen ohne zweiten Faktor, mit
# Kurznamen (admin/admin …). Eine frische .env bekommt ihn oben (aus .env.example steht dort
# =false); wer ihn später selbst auf false stellt, um den zweiten Faktor zu testen, behält das.
grep -q '^AUTH_DEMO_ANMELDUNG=' .env \
    || printf '\n# Devcontainer: ohne zweiten Faktor, Kurznamen (App\\Zugang\\DemoAnmeldung)\nAUTH_DEMO_ANMELDUNG=true\n' >> .env

echo "==> psql: Kennwörter (~/.pgpass) und Schema (~/.psqlrc)"
# Testkennwörter aus compose.yaml; psql verbindet sich standardmäßig als
# fundus_sicherung (nur lesen), siehe PGUSER in compose.yaml.
cat > ~/.pgpass <<'PGPASS'
datenbank:5432:*:fundus_sicherung:sicherung-dev
datenbank:5432:*:fundus_app:app-dev
datenbank:5432:*:fundus_owner:owner-dev
datenbank:5432:*:postgres:postgres
PGPASS
chmod 600 ~/.pgpass
cat > ~/.psqlrc <<'PSQLRC'
\set QUIET 1
SET search_path = fundus, public;
\unset QUIET
PSQLRC

echo "==> Composer"
composer install --no-interaction --prefer-dist

grep -q '^APP_KEY=base64' .env || php artisan key:generate --force
# Suchwert der IBANs (E-08)
grep -q '^FUNDUS_SUCHWERT_KEY=base64' .env || { sed -i '/^FUNDUS_SUCHWERT_KEY=/d' .env; echo "FUNDUS_SUCHWERT_KEY=base64:$(head -c 32 /dev/urandom | base64)" >> .env; }

echo "==> Oberfläche bauen"
npm ci --no-audit --no-fund
npm run build

echo "==> Datenbank"
until pg_isready -h datenbank -U postgres -q; do sleep 1; done

echo "==> Testdatenbank fundus_test (leer, damit die Tests nicht über die Demo-Daten stolpern)"
export PGHOST=datenbank PGUSER=postgres PGPASSWORD=postgres
if ! psql -Atqc "select 1 from pg_database where datname = 'fundus_test'" | grep -q 1; then
    createdb fundus_test
    # Dieselbe Einrichtung wie docker/postgres/rollen.sql, nur ohne die Rollen (gibt es schon)
    grep -v '^CREATE ROLE' docker/postgres/rollen.sql | psql -q -v ON_ERROR_STOP=1 -d fundus_test
fi
if [ ! -f .env.testing ]; then
    sed -e 's/^DB_DATABASE=.*/DB_DATABASE=fundus_test/' -e 's/^APP_ENV=.*/APP_ENV=testing/' .env > .env.testing
fi

# Migrationen, Kataloge und Demo-Daten für beide Datenbanken (läuft auch bei jedem Start)
bash .devcontainer/datenbank-aktualisieren.sh

echo
echo "Einrichtung fertig. Gleich startet der Webserver; wenn er antwortet, erscheint „Fundus ist bereit“."
