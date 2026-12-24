#!/bin/sh
# =============================================================================
# NUR FÜR ENTWICKLUNG UND CI: Testdatenbanken für parallele Tests anlegen.
# =============================================================================
# "php artisan test --parallel" startet mehrere Testprozesse (ParaTest). Jeder
# Prozess arbeitet in einer eigenen Datenbank "<DB_DATABASE>_test_<n>", damit
# sich die Transaktionen der Tests nicht gegenseitig sperren.
#
# Laravel würde diese Datenbanken selbst anlegen, aber nur über die Verbindung
# der Anwendung. Die Anwendungsrolle fundus_app darf das nicht (kein DDL, E-06),
# und die Migrationen sollen ohnehin als fundus_owner laufen. Darum legt dieses
# Skript die Datenbanken als Superuser vorab an, genau wie
# datenbank-neu-aufsetzen.sh die Hauptdatenbank: Rechte und Schema aus
# docker/postgres/rollen.sql, dann Migrationen und Kataloge.
#
# Voraussetzung: datenbank-neu-aufsetzen.sh ist gelaufen (die Rollen gibt es).
#
# Aufruf: scripts/testdatenbanken-parallel.sh <Anzahl Prozesse>
# Erwartet dieselben Umgebungsvariablen wie datenbank-neu-aufsetzen.sh.
set -eu

anzahl="${1:?Anzahl der Testprozesse fehlt, z. B. 4}"
basis="${DB_DATABASE:-fundus}"
: "${PGDATABASE:=fundus}"
export PGDATABASE

if [ "${APP_ENV:-}" = "production" ]; then
    echo "Abbruch: APP_ENV=production." >&2
    exit 1
fi

# Nur die erste Datenbank wird migriert (das dauert); die übrigen entstehen als Kopie davon
# (CREATE DATABASE ... TEMPLATE), das geht in Sekundenbruchteilen. Eine Vorlage darf keine
# offene Verbindung haben, darum läuft hier alles in eigenen psql-/artisan-Aufrufen, die enden.
# Rechte auf die Datenbank selbst (GRANT CONNECT) werden bei einer Kopie nicht mitgenommen,
# sie kommen darum für jede Kopie aus rollen.sql nach.
rollen="$(dirname "$0")/../docker/postgres/rollen.sql"
vorlage="${basis}_test_1"

i=1
while [ "$i" -le "$anzahl" ]; do
    db="${basis}_test_${i}"
    echo "==> ${db}"
    # Neu anlegen statt aufräumen: so startet jeder Lauf garantiert leer.
    psql -q -v ON_ERROR_STOP=1 -c "DROP DATABASE IF EXISTS \"${db}\" WITH (FORCE)"
    if [ "$i" -eq 1 ]; then
        psql -q -v ON_ERROR_STOP=1 -c "CREATE DATABASE \"${db}\""
        # Rechte und Schema wie in der Hauptdatenbank. Die Rollen gibt es schon,
        # darum ohne die CREATE-ROLE-Zeilen (wie .devcontainer/einrichten.sh).
        grep -v '^CREATE ROLE' "$rollen" | psql -q -v ON_ERROR_STOP=1 -d "$db"
        DB_DATABASE="$db" php artisan migrate --database=pgsql_owner --force --no-interaction >/dev/null
        DB_DATABASE="$db" php artisan fundus:katalog-abgleichen >/dev/null
    else
        psql -q -v ON_ERROR_STOP=1 -c "CREATE DATABASE \"${db}\" TEMPLATE \"${vorlage}\""
        grep 'ON DATABASE' "$rollen" | psql -q -v ON_ERROR_STOP=1 -d "$db"
    fi
    i=$((i + 1))
done
