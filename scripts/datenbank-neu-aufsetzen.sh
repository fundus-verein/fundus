#!/bin/sh
# =============================================================================
# NUR FÜR ENTWICKLUNG UND CI: Datenbank komplett leeren und neu aufsetzen.
# =============================================================================
# Löscht das Schema "fundus" samt aller Daten und Rollen, legt Rollen und Schema
# neu an (docker/postgres/rollen.sql) und führt alle Migrationen als
# fundus_owner aus.
#
# Warum nicht einfach "php artisan migrate:fresh"? Das löscht nur Tabellen,
# aber keine Funktionen und Trigger. Die Fundus-Migrationen legen aber eigene
# Datenbankfunktionen an (Änderungsprotokoll), und Rollen soll Laravel ohnehin
# nicht anfassen dürfen.
#
# Erwartet die Umgebungsvariablen:
#   PGHOST, PGPORT, PGUSER (Superuser), PGPASSWORD (optional), PGDATABASE
#   DB_OWNER_PASSWORD, DB_PASSWORD (fundus_app), DB_SICHERUNG_PASSWORD (optional)
set -eu

: "${PGDATABASE:=fundus}"
export PGDATABASE

if [ "${APP_ENV:-}" = "production" ]; then
    echo "Abbruch: APP_ENV=production. Dieses Skript löscht alle Daten." >&2
    exit 1
fi

echo "==> Testdatenbanken der parallelen Tests löschen"
# Sie gehören denselben Rollen (scripts/testdatenbanken-parallel.sh); solange es sie gibt,
# lassen sich die Rollen unten nicht löschen ("objects in database fundus_test_1").
for db in $(psql -qtA -c "SELECT datname FROM pg_database WHERE datname LIKE '${PGDATABASE}\_test\_%'"); do
    psql -q -v ON_ERROR_STOP=1 -c "DROP DATABASE \"${db}\" WITH (FORCE)"
done

echo "==> Schema und Rollen löschen"
psql -q -v ON_ERROR_STOP=1 <<'SQL'
DROP SCHEMA IF EXISTS fundus CASCADE;
DO $$
BEGIN
  -- Rechte der Rollen auf die Datenbank entfernen, sonst lassen sie sich nicht löschen
  IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'fundus_owner') THEN
    EXECUTE 'DROP OWNED BY fundus_owner CASCADE';
  END IF;
  IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'fundus_app') THEN
    EXECUTE 'DROP OWNED BY fundus_app CASCADE';
  END IF;
  IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'fundus_sicherung') THEN
    EXECUTE 'DROP OWNED BY fundus_sicherung CASCADE';
  END IF;
END $$;
DROP ROLE IF EXISTS fundus_app;
DROP ROLE IF EXISTS fundus_sicherung;
DROP ROLE IF EXISTS fundus_owner;
SQL

echo "==> Rollen und Schema anlegen"
psql -q -v ON_ERROR_STOP=1 \
     -v owner_kennwort="${DB_OWNER_PASSWORD}" \
     -v app_kennwort="${DB_PASSWORD}" \
     -v sicherung_kennwort="${DB_SICHERUNG_PASSWORD:-nur-fuer-tests}" \
     -f "$(dirname "$0")/../docker/postgres/rollen.sql"

echo "==> Migrationen als fundus_owner"
php artisan migrate --database=pgsql_owner --force

echo "==> Plattform-Kataloge abgleichen"
php artisan fundus:katalog-abgleichen
