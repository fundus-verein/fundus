#!/usr/bin/env bash
# =============================================================================
# NUR FÜR DIE CLOUD-UMGEBUNG von Claude Code: Container für Fundus vorbereiten
# =============================================================================
# Zwei Aufrufe (docs/technik/cloud-umgebung.md):
#
#   cloud-umgebung.sh             Voller Aufbau. Das Setup-Skript der Umgebung „fundus“ ruft das
#                                 als root auf, wenn das Abbild der Umgebung neu gebaut wird. Das
#                                 Ergebnis (Dateisystem) wird als Abbild aufbewahrt und für jeden
#                                 neuen Thread wiederverwendet.
#   cloud-umgebung.sh --sitzung   Schneller Nachzug. Der SessionStart-Hook in .claude/settings.json
#                                 ruft das bei jedem Thread-Start auf: Dienste laufen im Abbild nicht
#                                 mehr (PostgreSQL starten), und seit dem Abbild kann sich main
#                                 geändert haben. Nachgeholt wird nur, was sich laut Fingerabdruck
#                                 geändert hat (Composer, Datenbanken, Oberfläche).
#
# Nie für eine echte Installation: fsync ist aus, Kennwörter sind feste Testwerte.
# Darf mehrfach laufen. Einzelne Schritte, die scheitern, brechen den Rest nicht ab.
set -uo pipefail
cd "$(dirname "$0")/.."

modus="${1:-voll}"
schritt() { echo "==> $*"; }

# --- Fingerabdrücke -------------------------------------------------------------------------
# Je Schritt ein Hash über die Dateien, von denen er abhängt: Inhalt im Arbeitsverzeichnis,
# auch noch nicht committete und neue Dateien (eine eben angelegte Migration zählt). Kostet
# Sekundenbruchteile. Liegt außerhalb des Repositorys, damit er im Abbild bleibt, aber nie
# committet wird.
stand=/var/lib/fundus-cloud
fingerabdruck() { git ls-files -co --exclude-standard -z -- "$@" | sort -z | xargs -0 sha256sum 2>/dev/null | sha256sum | cut -c1-16; }
veraltet() { local name=$1; shift; [ "$(cat "$stand/$name" 2>/dev/null)" != "$(fingerabdruck "$@")" ]; }
merken() { local name=$1; shift; mkdir -p "$stand" && fingerabdruck "$@" > "$stand/$name"; }
# Vor jedem Schritt vergessen: Scheitert er halb (z. B. Testdatenbanken schon gelöscht), läuft
# er beim nächsten Start wieder, statt mit altem Fingerabdruck als erledigt zu gelten.
vergessen() { rm -f "$stand/$1"; }

# Wovon die Schritte abhängen
composer_dateien=(composer.json composer.lock)
datenbank_dateien=(database/migrations docker/postgres resources/katalog scripts/datenbank-neu-aufsetzen.sh scripts/testdatenbanken-parallel.sh)
oberflaeche_dateien=(package.json package-lock.json vite.config.js resources/css resources/js resources/views)

# --- PHP 8.4 wie im Dockerfile und in der CI ----------------------------------------------
# Das Abbild bringt PHP 8.3 mit; composer.lock braucht 8.4 (symfony/html-sanitizer 8, Dom\HTMLDocument).
# Mit 8.3 ließ sich nichts installieren, und Post & Dokumente lieferten Fehler (24.11.2026).
# Paketarchiv ondrej/php; dafür sind ppa.launchpadcontent.net und api.launchpad.net freigegeben.
php84() {
    schritt "PHP 8.4"
    if ! command -v php8.4 >/dev/null; then
        add-apt-repository -y ppa:ondrej/php >/dev/null
        DEBIAN_FRONTEND=noninteractive apt-get install -y -qq --no-install-recommends \
            php8.4-cli php8.4-pgsql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-intl \
            php8.4-gd php8.4-bcmath php8.4-gmp >/dev/null
    fi
    update-alternatives --set php /usr/bin/php8.4 >/dev/null 2>&1 || true
}

# --- Composer ---------------------------------------------------------------
# phpstan/phpstan gibt es nur als Zip über api.github.com, das hier 403 liefert:
# den Stand flach per git holen und composer.lock kurz auf die lokale Datei zeigen lassen.
composer_pakete() {
    schritt "Composer-Pakete"
    vergessen composer
    local sha
    sha=$(php -r '$l=json_decode(file_get_contents("composer.lock"),true);foreach($l["packages-dev"] as $p){if($p["name"]==="phpstan/phpstan"){echo $p["dist"]["reference"];}}')
    if [ -n "$sha" ] && [ "$(cat /tmp/phpstan.sha 2>/dev/null)" != "$sha" ]; then
        rm -rf /tmp/phpstan-src && git init -q /tmp/phpstan-src
        git -C /tmp/phpstan-src fetch -q --depth 1 https://github.com/phpstan/phpstan "$sha"
        git -C /tmp/phpstan-src archive --format=zip -o /tmp/phpstan.zip FETCH_HEAD && echo "$sha" > /tmp/phpstan.sha
    fi
    sed -i "s#https://api.github.com/repos/phpstan/phpstan/zipball/$sha#file:///tmp/phpstan.zip#" composer.lock
    local ok=0
    # Composer macht die Befehle eines Pakets ausführbar (chmod). Bei Paketen aus Git gilt das als „uncommitted
    # changes“, und das nächste Update bricht ab; darum verwerfen (22.12.2026, nesbot/carbon)
    COMPOSER_DISCARD_CHANGES=true COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_MAX_PARALLEL_HTTP=4 composer install --no-interaction --prefer-source -q || ok=$?
    git checkout -- composer.lock
    # Erst nach dem Zurücksetzen merken, sonst stimmt der Fingerabdruck nie
    [ "$ok" -eq 0 ] && merken composer "${composer_dateien[@]}"
}

# --- PostgreSQL 18 aus dem offiziellen Paketarchiv (apt.postgresql.org) ------------------
# Docker Hub antwortet in der Cloud oft mit „429 Too Many Requests“, darum kein Container.
systempakete() {
    schritt "PostgreSQL 18 und Werkzeuge der Tests"
    if ! command -v /usr/lib/postgresql/18/bin/postgres >/dev/null; then
        install -d /usr/share/postgresql-common/pgdg
        curl -fsSL -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc
        echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt $(. /etc/os-release && echo "$VERSION_CODENAME")-pgdg main" \
            > /etc/apt/sources.list.d/pgdg.list
    fi
    apt-get update -qq
    # Werkzeuge der Tests wie in der CI: Poppler, qpdf, Tesseract (deutsch), Schrift, zstd (Adressverzeichnis), tiff2pdf
    DEBIAN_FRONTEND=noninteractive apt-get install -y -qq --no-install-recommends \
        postgresql-18 poppler-utils qpdf tesseract-ocr tesseract-ocr-deu fonts-dejavu-core zstd libtiff-tools locales >/dev/null
    cluster_anlegen
}

# Sortierung und JIT wie im Image postgres:18 (CI, Server): Mit C.UTF-8 stand „=Formel“ vor „Export“ und Umlaute hinter z,
# und ListenexportTest war nur in der Cloud rot (25.12.2026)
cluster_anlegen() {
    locale -a | grep -qix 'en_US.utf8' || locale-gen en_US.UTF-8 >/dev/null
    # Ein vorinstallierter, leerer Cluster einer älteren Version belegt sonst Port 5432
    for alt in $(pg_lsclusters -h | awk '$1 != 18 {print $1"/"$2}'); do
        pg_dropcluster --stop "${alt%/*}" "${alt#*/}"
    done
    if ! pg_lsclusters -h | grep -q '^18 main'; then
        pg_createcluster 18 main --port 5432 --encoding UTF8 --locale en_US.UTF-8 -- --auth-local=trust --auth-host=scram-sha-256 >/dev/null
        printf 'fsync = off\nsynchronous_commit = off\nfull_page_writes = off\njit = off\n' > /etc/postgresql/18/main/conf.d/fundus-test.conf
    fi
}

# Dienste laufen in einem wiederverwendeten Abbild nicht mehr: bei jedem Start nötig.
postgres_starten() {
    pg_ctlcluster 18 main start 2>/dev/null || true
    su postgres -c "psql -q -c \"ALTER USER postgres PASSWORD 'postgres'\""
    su postgres -c "psql -tAc \"SELECT 1 FROM pg_database WHERE datname = 'fundus'\"" | grep -q 1 \
        || su postgres -c "psql -q -c 'CREATE DATABASE fundus'"
}

# Ältere Abbilder haben noch einen Cluster mit C.UTF-8. Die Sortierung lässt sich nicht umstellen, nur neu anlegen; darin
# liegen ausschließlich Testdaten. Ist der Cluster nicht erreichbar (leere Antwort), bleibt er stehen.
sortierung_nachziehen() {
    local sortierung
    sortierung=$(su postgres -c "psql -tAc \"SELECT datcollate FROM pg_database WHERE datname = 'template1'\"" 2>/dev/null)
    case "$sortierung" in ''|en_US.*) return 1 ;; esac
    pg_dropcluster --stop 18 main && cluster_anlegen && postgres_starten
    vergessen datenbank
}

# --- Typst (Briefe, E-14) ---------------------------------------------------
# Dieselbe Version wie im Dockerfile. ghcr.io ist hier gesperrt, darum das Release von GitHub,
# geprüft gegen die Prüfsumme, die am 23.11.2026 festgehalten wurde.
typst_installieren() {
    schritt "Typst"
    local typst_version=0.15.1
    local typst_sha256=a6d077d0a95eed5a2eba715b2dae06be954f624ccbf85758a03f389ded33118c
    if ! typst --version 2>/dev/null | grep -q "$typst_version"; then
        curl -fsSL -o /tmp/typst.tar.xz "https://github.com/typst/typst/releases/download/v$typst_version/typst-x86_64-unknown-linux-musl.tar.xz"
        echo "$typst_sha256  /tmp/typst.tar.xz" | sha256sum -c --quiet \
            && tar -xJf /tmp/typst.tar.xz -C /tmp \
            && install /tmp/typst-x86_64-unknown-linux-musl/typst /usr/local/bin/typst
    fi
}

# --- .env, Datenbank, Testdatenbanken, Oberfläche -----------------------------
env_datei() {
    schritt ".env"
    [ -f .env ] || cp .env.example .env
    sed -i -e 's/^DB_PASSWORD=.*/DB_PASSWORD=app-dev/' -e 's/^DB_OWNER_PASSWORD=.*/DB_OWNER_PASSWORD=owner-dev/' \
           -e 's/^DB_SICHERUNG_PASSWORD=.*/DB_SICHERUNG_PASSWORD=sicherung-dev/' .env
    grep -q '^APP_KEY=base64' .env || php artisan key:generate --force -q
    grep -q '^FUNDUS_SUCHWERT_KEY=base64' .env \
        || { sed -i '/^FUNDUS_SUCHWERT_KEY=/d' .env; echo "FUNDUS_SUCHWERT_KEY=base64:$(head -c 32 /dev/urandom | base64)" >> .env; }
}

datenbanken() {
    schritt "Datenbank und Testdatenbanken (leer, wie für composer pruefen)"
    vergessen datenbank
    (
        export PGHOST=127.0.0.1 PGUSER=postgres PGPASSWORD=postgres PGDATABASE=fundus
        export DB_PASSWORD=app-dev DB_OWNER_PASSWORD=owner-dev DB_SICHERUNG_PASSWORD=sicherung-dev
        bash scripts/datenbank-neu-aufsetzen.sh >/dev/null 2>&1 \
            && bash scripts/testdatenbanken-parallel.sh "$(nproc)" >/dev/null 2>&1
    ) && merken datenbank "${datenbank_dateien[@]}"
}

oberflaeche() {
    schritt "Oberfläche bauen (die Testseiten brauchen das Vite-Manifest)"
    vergessen oberflaeche
    npm ci --no-audit --no-fund >/dev/null 2>&1 && npm run build >/dev/null 2>&1 \
        && merken oberflaeche "${oberflaeche_dateien[@]}"
}

if [ "$modus" = "--sitzung" ]; then
    # Schneller Nachzug beim Thread-Start; Ausgabe für den Agenten kurz halten
    nachgeholt=()
    ergebnis() { [ -f "$stand/$1" ] || echo " (GESCHEITERT, siehe /tmp/fundus-cloud-sitzung.log)"; }
    command -v php8.4 >/dev/null || { php84; nachgeholt+=("PHP 8.4"); }
    postgres_starten >/dev/null 2>&1
    sortierung_nachziehen >/dev/null 2>&1 && nachgeholt+=("Sortierung der Datenbank")
    # tiff2pdf kam am 4.12.2026 dazu; ältere Abbilder haben es noch nicht
    command -v tiff2pdf >/dev/null || { DEBIAN_FRONTEND=noninteractive apt-get install -y -qq --no-install-recommends libtiff-tools >/dev/null 2>&1; nachgeholt+=("tiff2pdf"); }
    [ -f .env ] || { env_datei; nachgeholt+=(".env"); }
    if [ ! -f vendor/autoload.php ] || veraltet composer "${composer_dateien[@]}"; then
        composer_pakete; nachgeholt+=("Composer$(ergebnis composer)")
    fi
    if veraltet datenbank "${datenbank_dateien[@]}"; then
        datenbanken; nachgeholt+=("Datenbanken$(ergebnis datenbank)")
    fi
    if [ ! -f public/build/manifest.json ] || veraltet oberflaeche "${oberflaeche_dateien[@]}"; then
        oberflaeche; nachgeholt+=("Oberfläche$(ergebnis oberflaeche)")
    fi
    [ -n "${SUDO_USER:-}" ] && chown -R "$SUDO_USER" vendor node_modules public/build .env 2>/dev/null
    echo "Cloud-Umgebung Fundus: PostgreSQL 18 läuft, nachgeholt: ${nachgeholt[*]:-nichts}."
    exit 0
fi

php84
composer_pakete
systempakete
postgres_starten
typst_installieren
env_datei
datenbanken
oberflaeche

# Der Agent arbeitet nicht als root weiter, wenn die Sitzung einen anderen Benutzer hat
[ -n "${SUDO_USER:-}" ] && chown -R "$SUDO_USER" vendor node_modules public/build .env 2>/dev/null
schritt "Fertig. Tests: PGHOST=127.0.0.1 PGUSER=postgres PGPASSWORD=postgres php artisan test --parallel --without-databases --processes=\$(nproc)"
exit 0
