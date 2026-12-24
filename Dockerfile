# syntax=docker/dockerfile:1
# =============================================================================
# Fundus: Container-Image (FrankenPHP = Caddy-Webserver mit eingebautem PHP)
# =============================================================================
# Mehrstufiger Bau ("multi-stage build"): Jede Stufe hat eine Aufgabe, ins
# fertige Image kommt nur, was zur Laufzeit gebraucht wird. Werkzeuge wie
# Node.js oder Composer bleiben draußen, das hält das Image klein und die
# Angriffsfläche gering.
#
#   basis          PHP 8.4 mit den nötigen Erweiterungen
#   php-pakete     Composer-Abhängigkeiten ohne Entwicklungswerkzeuge
#   oberflaeche    CSS und JavaScript mit Vite bauen
#   typst          Satzprogramm für Briefe (offizielles Image, nur das Programm wird kopiert)
#   rclone         externe Ablage und Sicherung (offizielles Image, nur das Programm wird kopiert)
#   age            Verschlüsselung der Sicherung, aus dem Quelltext mit aktuellem Go gebaut
#   produktion     das fertige Image
#
# Bauen:  docker build -t fundus .
# =============================================================================

# Basisimages mit Tag und Digest (Sicherheitsprüfung 19.11.2026, M9): Ein Tag kann auf ein anderes Image
# umgebogen werden, der Digest nicht. Dependabot (docker, monatlich) zieht Tag und Digest gemeinsam nach.
# Stand des FrankenPHP-Digests: FrankenPHP 1.14.2 mit PHP 8.4.29 (nachgezogen am 21.12.2026, Grype-Befund GO-2026-7051).
# Kritische PHP-Updates nicht auf Dependabot (monatlich) warten lassen, sondern den Digest von Hand nachziehen.
# PHP 8.4 und Node 26 müssen zu PHP_VERSION und NODE_VERSION in .github/workflows/ci.yml passen.

# -----------------------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.4@sha256:50b1f31c3e88c9e5fb76e7e3892fe0bb2e40fc5262fbb45de81d678b865a5e6b AS basis

# PHP-Erweiterungen: pdo_pgsql (Datenbank), intl (deutsche Formate),
# zip (XLSX/ODS-Dateien), gd (Bilder, Logo), bcmath (exakte Beträge),
# opcache (Geschwindigkeit), pcntl (Warteschlange sauber beenden).
RUN install-php-extensions pdo_pgsql intl zip gd bcmath opcache pcntl

WORKDIR /app

# -----------------------------------------------------------------------------
# Composer nur als Werkzeug beim Bauen: Die Stufen unten binden das Programm für einen Befehl ein
# (RUN --mount), es landet in keiner Schicht des fertigen Images (Audit 20.11.2026, B-14).
FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer

# -----------------------------------------------------------------------------
FROM basis AS php-pakete

COPY composer.json composer.lock ./
# --no-dev: keine Test- und Analysewerkzeuge im Produktions-Image
# --no-scripts: Laravel-Skripte laufen erst, wenn der ganze Code da ist
RUN --mount=type=bind,from=composer,source=/usr/bin/composer,target=/usr/bin/composer \
    composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

# -----------------------------------------------------------------------------
FROM node:26-slim@sha256:a74d637856659a6f5bb7e8e815a0c9c0be1901711ae0d0279c1e8a53e8d0c27e AS oberflaeche

WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
# Das Filament-Theme (resources/css/filament/verwaltung/theme.css) baut Filaments CSS aus vendor/filament
# und sucht die Tailwind-Klassen in app/ und in den Blade-Ansichten (docs/technik/architektur.md › Oberfläche)
COPY --from=php-pakete /app/vendor/filament ./vendor/filament
COPY app ./app
RUN npm run build

# -----------------------------------------------------------------------------
# Typst setzt Briefe und Briefstapel als PDF/A (E-14). Fest gepinnt (Tag und Digest), weil sich die
# Syntax zwischen Versionen ändert; ein Update nur mit Testlauf aller Vorlagen (resources/typst).
FROM ghcr.io/typst/typst:0.15.1@sha256:032e292249bcd378480cc7c142cfa324b63ef8aadeb88d7e7230320c4c9c422f AS typst

# -----------------------------------------------------------------------------
# rclone und age sind Go-Programme. Die Debian-Pakete sind mit dem Go-Stand von Debian gebaut (go1.23/1.24)
# und werden bei Lücken in der Go-Standardbibliothek nicht neu gebaut; der wöchentliche Grype-Scan
# (.github/workflows/image-pruefen.yml) bliebe dauerhaft rot. Darum kommen beide aus Quellen mit aktuellem Go,
# gepinnt mit Tag und Digest, Dependabot (docker) zieht nach (CI-Befund 7.12.2026).
# rclone: offizielles Image, das Programm ist statisch gelinkt und läuft so auch auf Debian.
FROM rclone/rclone:1.76.1@sha256:62dae32d3bf7a5d665b6bdb184ae8a154f94a4ef3481de0172d9f25768166134 AS rclone

# age: Es gibt kein offizielles Image. Gebaut mit dem aktuellen Go-Image; go install prüft das Modul gegen
# die Prüfsummendatenbank (sum.golang.org). age-keygen braucht das Image nicht: Das Schlüsselpaar entsteht
# auf einem Rechner ohne Netz (docs/technik/sicherung.md). Neue age-Version: AGE_VERSION von Hand anheben.
FROM golang:1.27-trixie@sha256:9e90ede802d84ae4c908cea5ebd9751386bd5c925d94e51c45b38844341e4e50 AS age
ARG AGE_VERSION=v1.4.0
RUN CGO_ENABLED=0 GOBIN=/out go install -trimpath -ldflags='-s -w' filippo.io/age/cmd/age@${AGE_VERSION}

# -----------------------------------------------------------------------------
FROM basis AS produktion

# Poppler: PDF-Seiten als Bild und als Auszug (Stapel aufteilen, Fachkonzept 11.7)
# Tesseract mit deutschen Sprachdaten: Texterkennung für Anträge ohne QR-Code (11.9), läuft lokal
# qpdf: Kennwortschutz von PDF-Dateien entfernen (Mail, Import, Upload; 11.7)
# zstd: OpenStreetMap-Auszug für das Adressverzeichnis beim Laden entpacken (18.7, E-55)
# libtiff-tools: tiff2pdf zeigt TIFF-Dokumente im PDF-Betrachter des Browsers an (Fachkonzept 11.7, 4.12.2026)
# apt-get upgrade: Sicherheitsupdates von Debian (z. B. OpenSSL) kommen mit, nicht erst, wenn Dependabot den Digest
# des Basisimages nachzieht (Grype-Befund 7.12.2026). Die CI nimmt diese Schicht sonst aus dem Docker-Cache, solange
# sich davor nichts ändert, und holt keine neuen Updates (Grype-Befund 21.12.2026, shadow). Darum gibt die CI die
# Kalenderwoche als DEBIAN_STAND mit: Der erste Bau jeder Woche führt apt-get upgrade neu aus, die weiteren nehmen den Cache.
ARG DEBIAN_STAND=""
RUN echo "Debian-Stand: ${DEBIAN_STAND}" \
 && apt-get update && apt-get upgrade -y \
 && apt-get install -y --no-install-recommends poppler-utils tesseract-ocr tesseract-ocr-deu qpdf zstd libtiff-tools \
 && rm -rf /var/lib/apt/lists/*

# rclone: externe Ablage in Nextcloud, auf einem NAS oder per SFTP (18.5, docs/technik/ablage.md)
# age: Sicherung verschlüsseln (E-13). Wie rclone ruft sichern.sh es aus diesem Image auf, damit der Server nur Docker braucht
COPY --from=rclone /usr/local/bin/rclone /usr/local/bin/rclone
COPY --from=age /out/age /usr/local/bin/age
RUN rclone version && age --version

COPY --from=typst /bin/typst /usr/local/bin/typst
RUN typst --version

# PHP-Einstellungen für den Betrieb (keine Fehlermeldungen an Besucher usw.)
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/frankenphp/fundus.ini "$PHP_INI_DIR/conf.d/fundus.ini"
COPY docker/frankenphp/Caddyfile /etc/frankenphp/Caddyfile

COPY --from=php-pakete /app/vendor ./vendor
COPY . .
COPY --from=oberflaeche /app/public/build ./public/build

RUN --mount=type=bind,from=composer,source=/usr/bin/composer,target=/usr/bin/composer \
    composer dump-autoload --optimize --classmap-authoritative --no-dev \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/bankabruf bootstrap/cache \
 # Eigener, unprivilegierter Benutzer: Der Webserver läuft nicht als root.
 && useradd --system --uid 1000 --home /app fundus \
 && chown -R fundus:fundus storage bootstrap/cache /data /config \
 # Fundus lauscht auf Port 8080 und braucht kein Sonderrecht für Ports unter 1024. Das Basisimage gibt
 # dem Programm dieses Recht als Datei-Capability mit; sie muss weg, sonst startet es nicht mehr, sobald
 # compose.yaml dem Container alle Capabilities nimmt (cap_drop: ALL; Audit 20.11.2026, B-05).
 && setcap -r /usr/local/bin/frankenphp

COPY docker/frankenphp/start.sh /usr/local/bin/fundus-start
COPY docker/frankenphp/hintergrund.sh /usr/local/bin/fundus-hintergrund
RUN chmod +x /usr/local/bin/fundus-start /usr/local/bin/fundus-hintergrund

# Stand des Codes für die Anzeige in der Oberfläche (App\Support\Version). Das Image hat kein
# .git, deshalb gibt die CI Commit und Release als Build-Args mit. Erst hier unten, damit ein
# neuer Commit nicht die teuren Schichten oben neu baut.
ARG FUNDUS_COMMIT=""
ARG FUNDUS_VERSION=""
ENV FUNDUS_COMMIT=${FUNDUS_COMMIT} \
    FUNDUS_VERSION=${FUNDUS_VERSION}

# Technische Logs nach stderr, dort sammelt Docker sie ein (docker compose logs app). Ohne diese Vorgabe
# schriebe Laravel in storage/logs im Container: unsichtbar für "docker logs" und nach jedem Update weg
# (Audit 20.11.2026, B-02). Die .env kann den Kanal weiter überschreiben. Wie viel Docker aufbewahrt,
# begrenzt compose.yaml (logging).
ENV LOG_CHANNEL=stderr

USER fundus

# Laravel liefert unter /up eine einfache "lebt"-Antwort.
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8080/up || exit 1

EXPOSE 8080
CMD ["fundus-start"]
