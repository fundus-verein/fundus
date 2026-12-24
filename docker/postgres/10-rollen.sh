#!/bin/sh
# Wird vom offiziellen PostgreSQL-Image beim allerersten Start ausgeführt
# (alles in /docker-entrypoint-initdb.d/). Die Kennwörter der Eigentümer-Rollen kommen aus
# .env.owner, das der Anwendung aus .env (beides über compose.yaml). Bei späteren Starts passiert
# hier nichts mehr.
set -eu

psql -v ON_ERROR_STOP=1 \
     --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" \
     -v owner_kennwort="$DB_OWNER_PASSWORD" \
     -v app_kennwort="$DB_PASSWORD" \
     -v sicherung_kennwort="$DB_SICHERUNG_PASSWORD" \
     -f /fundus/rollen.sql
