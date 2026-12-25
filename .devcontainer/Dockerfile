# Arbeitsplatz für Codespaces: offizielles Dev-Container-Image mit PHP 8.4
# (wie im Produktions-Image) und dem PostgreSQL-Client. Node 26 (LTS) und Claude Code
# kommen als Dev-Container-"Features" dazu (devcontainer.json).
FROM mcr.microsoft.com/devcontainers/php:8.5-trixie

# Typst für Briefe (E-14), dieselbe gepinnte Version wie im Produktions-Image
COPY --from=ghcr.io/typst/typst:0.15.1@sha256:032e292249bcd378480cc7c142cfa324b63ef8aadeb88d7e7230320c4c9c422f /bin/typst /usr/local/bin/typst

# Das Basis-Image bringt eine Yarn-Paketquelle mit, deren Schlüssel abgelaufen ist;
# dann bricht apt-get update ab. Yarn brauchen wir nicht (npm reicht), also weg damit.
# Dieselben PHP-Erweiterungen wie im Produktions-Image (siehe ../Dockerfile).
# psql in Version 18 aus der PostgreSQL-Paketquelle (Debian trixie hätte nur 17,
# das bei \d gegen einen 18er-Server meckert).
RUN rm -f /etc/apt/sources.list.d/yarn.list \
 && apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev libicu-dev libzip-dev libpng-dev poppler-utils qpdf tesseract-ocr tesseract-ocr-deu fonts-dejavu-core zstd libtiff-tools postgresql-common ca-certificates \
 && /usr/share/postgresql-common/pgdg/apt.postgresql.org.sh -y \
 && apt-get install -y --no-install-recommends postgresql-client-18 \
 && docker-php-ext-install pdo_pgsql intl zip gd bcmath pcntl \
 && rm -rf /var/lib/apt/lists/*

# Das Basis-Image schaltet Xdebug für jede Anfrage und jeden artisan-Aufruf ein; ohne
# lauschenden Debugger meldet dann jeder Befehl "Could not connect to debugging client".
# "trigger": Xdebug verbindet sich nur, wenn man es ausdrücklich will, z. B.
#   XDEBUG_TRIGGER=1 php artisan …   oder im Browser mit Cookie/Parameter XDEBUG_TRIGGER.
RUN echo 'xdebug.start_with_request=trigger' > /usr/local/etc/php/conf.d/zz-fundus-xdebug.ini
