#!/bin/sh
# Startskript des Fundus-Containers.
set -eu

cd /app

# Schreibbare Arbeitsordner anlegen: Mit read_only in compose.yaml liegen storage/framework, storage/logs
# und bootstrap/cache auf einem flüchtigen tmpfs und sind nach jedem Start leer (Audit 20.11.2026, B-05).
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# Zwischenspeicher anlegen (schneller, liest .env nur einmal): Konfiguration, Routen, Ansichten, dazu Ereignisse,
# Filament-Seiten und Symbole. Ohne die letzten beiden sucht Fundus sie bei jeder Anfrage neu in den Ordnern
# (Messung 22.12.2026: 10,5 statt 7,2 ms Grundlast je Anfrage).
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan filament:optimize

# PHP-Grenzen fürs Hochladen aus der .env (FUNDUS_HOCHLADEN_MB, POSTFACH_HOECHSTGROESSE_MB) ableiten. fundus.ini liest
# sie mit ${…}, wenn FrankenPHP startet; so steht die Grenze nur an einer Stelle (Hochladegrenzen, 30.11.2026).
FUNDUS_PHP_UPLOAD_MAX="$(php artisan fundus:hochladegrenze upload_max_filesize)"
FUNDUS_PHP_POST_MAX="$(php artisan fundus:hochladegrenze post_max_size)"
export FUNDUS_PHP_UPLOAD_MAX FUNDUS_PHP_POST_MAX

# Migrationen und Kataloge macht vorher der Einmal-Dienst "migration" (compose.yaml) mit der
# Eigentümer-Rolle. Dieser Container kennt deren Kennwort nicht (E-06, Sicherheitsprüfung
# 19.11.2026, H3) und startet erst, wenn die Migration erfolgreich war.

exec frankenphp run --config /etc/frankenphp/Caddyfile
