#!/bin/sh
# =============================================================================
# Fundus: Sicherung zurückspielen (E-13, betrieb-sicherheit.md 7.4, Fachkonzept 18.2/18.6)
# =============================================================================
# Für den quartalsweisen Wiederherstellungstest und den Notfall. Läuft in einem LEEREN Ordner auf einer
# Test-VM oder neuen Maschine, auf der nur Docker installiert sein muss: age und rclone laufen im Fundus-Image
# (FUNDUS_WERKZEUG_IMAGE, Vorgabe ghcr.io/fundus-verein/fundus:main). Nur wenn die Registry nicht erreichbar ist, braucht
# es age auf dem Rechner (die monatliche Image-Sicherung ist verschlüsselt).
#
# Liegt das Bündel in der Cloud, braucht das Skript den Zugang dazu, bevor es die .env.owner aus dem Bündel kennt:
# die Zeilen RCLONE_CONFIG_<NAME>_… aus der .env.owner des Servers (bzw. vom Notfallblatt) vorher exportieren,
# oder ein rclone mit eigener Konfiguration auf dem Rechner. Einfacher: das Bündel über die Weboberfläche der
# Cloud herunterladen und als Datei angeben. Die Dokumente holt das Skript dann mit dem Zugang aus dem Bündel.
#
#   ./fundus wiederherstellen <bündel> <schlüsseldatei> [<sicherungsordner>]
#
#   <bündel>            fundus-JJJJ-MM-TT.tar.age, als Datei oder als rclone-Pfad
#                       (z. B. fundus-cloud:fundus-sicherung/taeglich/fundus-2027-03-01.tar.age)
#   <schlüsseldatei>    privater age-Schlüssel aus dem Umschlag (abgetippt oder per QR-Code eingelesen).
#                       Nur auf der Wiederherstellungsmaschine, danach löschen.
#   <sicherungsordner>  wo die Dokumente liegen (Ordner mit dokumente/ und monatlich/, lokal oder rclone);
#                       Vorgabe: der Ordner über dem Bündel
#
#   FUNDUS_IMAGE_ZIEL=ghcr.io/fundus-verein/fundus:<tag> ./fundus wiederherstellen …
#                       spielt in eine andere (neuere) Fundus-Version zurück; fehlende Migrationen holt der Start
#                       nach. Ohne Angabe nimmt das Skript das Image, das zur Zeit der Sicherung lief.
#
#   BUENDEL_PRUEFSUMME=<sha256> ./fundus wiederherstellen …
#                       bricht ab, wenn das Bündel nicht genau diese Prüfsumme hat. Die Prüfsumme jedes Bündels
#                       schreibt die Sicherung auf dem Server in sicherung-pruefsummen.txt (nicht in die Cloud).
#
# Das Bündel ist verschlüsselt, aber nicht signiert: Wer den öffentlichen Schlüssel kennt, könnte ein eigenes
# Bündel in die Cloud legen. Darum prüft das Skript, was es aus dem Bündel übernimmt (nur gewöhnliche Dateien,
# Dokumentpfade nur unterhalb des Speichers, Image nur aus ghcr.io/fundus-verein/fundus), und zeigt die Prüfsumme
# zum Vergleich mit dem Server (Sicherheitsprüfung 19.11.2026, N7).
#
# Ablauf: entschlüsseln → Prüfsummen → .env, compose.yaml → Image (aus der Registry oder aus der
# monatlichen Image-Sicherung) → Migrationsstand der Sicherung gegen das Image prüfen → leere Datenbank starten → Dump einspielen → Dokumente zurück →
# Anwendung starten → Prüfungen (Prüfkette des Änderungsprotokolls, jede IBAN entschlüsselbar).
# Danach von Hand (7.4): letzten Prüfwert mit der Mail des Vortags vergleichen, Zählwerte mit dem Original,
# Löschliste seit dem Sicherungszeitpunkt erneut ausführen, Ergebnis in Fundus festhalten.
# Anleitung: docs/technik/sicherung.md, Abschnitt 5
set -eu

[ $# -ge 2 ] || { sed -n '15,30p' "$0" >&2; exit 2; }
BUENDEL="$1"
SCHLUESSEL="$2"
QUELLE="${3:-}"

for programm in docker sha256sum tar; do
    command -v "$programm" > /dev/null || { echo "$programm fehlt." >&2; exit 2; }
done
[ -f "$SCHLUESSEL" ] || { echo "Schlüsseldatei $SCHLUESSEL gibt es nicht." >&2; exit 2; }
if [ -e .env ] || [ -e .env.owner ] || [ -e compose.yaml ]; then
    echo "Hier liegt schon eine Installation (.env, .env.owner oder compose.yaml). Bitte in einem leeren Ordner starten." >&2
    exit 2
fi

umask 077
ARBEIT=$(mktemp -d ./.wiederherstellung.XXXXXX)
trap 'rm -rf "$ARBEIT"' EXIT
SCHLUESSEL=$(cd "$(dirname "$SCHLUESSEL")" && pwd)/$(basename "$SCHLUESSEL")

# --- Werkzeuge: age und rclone aus dem Fundus-Image (wie sichern.sh) --------------------------------
WERKZEUG_IMAGE="${FUNDUS_WERKZEUG_IMAGE:-ghcr.io/fundus-verein/fundus:main}"
# Bei rootless Docker ist root im Container der Benutzer dieses Rechners, sonst dieselbe Nummer wie hier
if docker info --format '{{.SecurityOptions}}' 2>/dev/null | grep -q rootless; then BENUTZER=0:0; else BENUTZER="$(id -u):$(id -g)"; fi
WERKZEUG_DA=""
werkzeug_da() {   # Image mit age vorhanden? (einmal ziehen; ohne Registry bleibt nur age auf dem Rechner)
    if [ -z "$WERKZEUG_DA" ]; then
        if docker image inspect "$WERKZEUG_IMAGE" > /dev/null 2>&1 || docker pull "$WERKZEUG_IMAGE" > /dev/null 2>&1; then
            WERKZEUG_DA=ja
        else
            WERKZEUG_DA=nein
        fi
    fi
    [ "$WERKZEUG_DA" = ja ]
}
entschluesseln() {   # entschluesseln <datei.age> → Klartext auf stdout
    if command -v age > /dev/null; then
        age -d -i "$SCHLUESSEL" "$1"
    elif werkzeug_da; then
        docker run --rm -i --network none --user "$BENUTZER" -e HOME=/tmp -v "$SCHLUESSEL:/schluessel:ro" \
            --entrypoint "" "$WERKZEUG_IMAGE" age -d -i /schluessel < "$1"
    else
        echo "Weder age auf diesem Rechner noch das Image $WERKZEUG_IMAGE erreichbar." >&2; return 1
    fi
}
alle_entschluesseln() {   # alle_entschluesseln <ordner mit *.age> <zielordner>: in einem Durchgang
    if command -v age > /dev/null; then
        for datei in "$1"/*.age; do
            [ -e "$datei" ] || continue
            age -d -i "$SCHLUESSEL" -o "$2/$(basename "$datei" .age)" "$datei"
        done
    elif werkzeug_da; then
        docker run --rm --network none --user "$BENUTZER" -e HOME=/tmp -v "$SCHLUESSEL:/schluessel:ro" \
            -v "$(cd "$1" && pwd):/ein:ro" -v "$(cd "$2" && pwd):/aus" --entrypoint "" "$WERKZEUG_IMAGE" \
            sh -c 'for d in /ein/*.age; do [ -e "$d" ] || continue; age -d -i /schluessel -o "/aus/$(basename "$d" .age)" "$d" || exit 1; done'
    else
        echo "Weder age auf diesem Rechner noch das Image $WERKZEUG_IMAGE erreichbar." >&2; return 1
    fi
}
# Cloud-Zugang: RCLONE_CONFIG_<NAME>_…-Zeilen aus der Umgebung, nach dem Entschlüsseln auch aus der
# .env.owner des Bündels. rclone kennt solche Ziele nur in Kleinbuchstaben mit _ (fundus-cloud: → fundus_cloud:).
env | grep '^RCLONE_CONFIG_' > "$ARBEIT/rclone.env" || true
rclone_name() { printf '%s' "$1" | tr 'A-Z-' 'a-z_'; }
rclone_aufruf() {   # rclone_aufruf <remote:pfad> <ordner, beschreibbar als /arbeit, oder -> <rclone-argumente…>
    ziel="$1"; ordner="$2"; shift 2
    remote="${ziel%%:*}"
    name=$(rclone_name "$remote" | tr 'a-z' 'A-Z')
    if grep -q "^RCLONE_CONFIG_${name}_TYPE=" "$ARBEIT/rclone.env" && werkzeug_da; then
        # Im Image: Ziel unter dem Umgebungsnamen ansprechen
        for arg; do
            shift
            case "$arg" in "$remote":*) arg="$(rclone_name "$remote"):${arg#*:}" ;; esac
            set -- "$@" "$arg"
        done
        set -- "$WERKZEUG_IMAGE" rclone "$@"
        [ "$ordner" = - ] || set -- -v "$(cd "$ordner" && pwd):/arbeit" "$@"
        docker run --rm -i --env-file "$ARBEIT/rclone.env" --user "$BENUTZER" -e HOME=/tmp -e RCLONE_CONFIG=/dev/null \
            --entrypoint "" "$@"
    elif command -v rclone > /dev/null; then
        # rclone dieses Rechners mit eigener Konfiguration: Pfade dort statt /arbeit
        for arg; do shift; [ "$arg" = /arbeit ] && arg="$ordner"; set -- "$@" "$arg"; done
        rclone "$@"
    else
        echo "Kein Zugang zu ${ziel%%:*}: RCLONE_CONFIG_${name}_…-Zeilen exportieren oder die Datei herunterladen." >&2
        return 1
    fi
}
holen() {   # holen <quelle> <ziel>: Datei oder rclone-Pfad
    case "$1" in
        *:*) rclone_aufruf "$1" - cat "$1" > "$2" ;;
        *)   cp "$1" "$2" ;;
    esac
}

# --- 1. Bündel holen, entschlüsseln, prüfen -------------------------------------------
echo "==> Bündel $BUENDEL"
holen "$BUENDEL" "$ARBEIT/buendel.tar.age"
SUMME=$(sha256sum "$ARBEIT/buendel.tar.age" | cut -d' ' -f1)
if [ -n "${BUENDEL_PRUEFSUMME:-}" ]; then
    [ "$SUMME" = "$BUENDEL_PRUEFSUMME" ] || { echo "Das Bündel hat die Prüfsumme $SUMME, erwartet war $BUENDEL_PRUEFSUMME. Abbruch." >&2; exit 1; }
    echo "==> Prüfsumme des Bündels stimmt mit der Angabe überein"
else
    echo "==> Prüfsumme des Bündels: $SUMME"
    echo "    Mit sicherung-pruefsummen.txt auf dem Server vergleichen (oder beim nächsten Mal BUENDEL_PRUEFSUMME setzen)."
fi
mkdir "$ARBEIT/buendel"
entschluesseln "$ARBEIT/buendel.tar.age" | tar -C "$ARBEIT/buendel" --no-same-owner -xf -
# Nur gewöhnliche Dateien direkt im Bündel: kein Verweis, der beim Kopieren auf Dateien dieser Maschine zeigt
if find "$ARBEIT/buendel" -mindepth 1 \( ! -type f -o -path "$ARBEIT/buendel/*/*" \) | grep -q .; then
    echo "Das Bündel enthält Verzeichnisse oder Verweise; so legt sichern.sh keines an. Abbruch." >&2
    exit 1
fi
( cd "$ARBEIT/buendel" && sha256sum -c --quiet pruefsummen.sha256 ) || { echo "Prüfsummen stimmen nicht: Bündel beschädigt." >&2; exit 1; }
echo "==> Prüfsummen stimmen"
cat "$ARBEIT/buendel/version.txt"

# --- 2. Konfiguration und Image ----------------------------------------------------------
cp "$ARBEIT/buendel/env" .env
chmod 600 .env
# Eigentümer-Kennwörter (E-06, Sicherheitsprüfung H3). Sicherungen von vor dem 19.11.2026 haben sie noch in der .env
# und eine compose.yaml, die sie dort erwartet: Die nur in ihr eigenes Image zurückspielen (ohne FUNDUS_IMAGE_ZIEL).
if [ -f "$ARBEIT/buendel/env.owner" ]; then
    ( umask 077 && cp "$ARBEIT/buendel/env.owner" .env.owner && chmod 600 .env.owner )
    # Zugang zum Sicherungsziel steht seit dem 4.12.2026 in .env.owner: damit die Dokumente holen
    grep '^RCLONE_' .env.owner | sed -e 's/="\(.*\)"$/=\1/' >> "$ARBEIT/rclone.env" || true
fi
cp "$ARBEIT/buendel/compose.yaml" compose.yaml
[ -f "$ARBEIT/buendel/compose.override.yaml" ] && cp "$ARBEIT/buendel/compose.override.yaml" compose.override.yaml.gesichert \
    && echo "Hinweis: compose.override.yaml der Sicherung liegt als compose.override.yaml.gesichert daneben (nicht aktiv)."
IMAGE=$(grep '^image=' "$ARBEIT/buendel/version.txt" | cut -d= -f2-)
DIGEST=$(grep '^image_digest=' "$ARBEIT/buendel/version.txt" | cut -d= -f2- || true)
[ -n "$DIGEST" ] && IMAGE="$DIGEST"
# In eine neuere Fundus-Version zurückspielen (z. B. nach einem Update, das die Daten beschädigt hat): Das Image
# gibt dann der Aufruf vor; die fehlenden Migrationen holt der Start nach (Abschnitt 3a).
if [ -n "${FUNDUS_IMAGE_ZIEL:-}" ]; then
    IMAGE="$FUNDUS_IMAGE_ZIEL"
    echo "==> Image laut FUNDUS_IMAGE_ZIEL: $IMAGE (statt des gesicherten Stands)"
fi
# Nur das Fundus-Image, nie ein beliebiges aus dem Bündel (N7)
case "$IMAGE" in
    ghcr.io/fundus-verein/fundus:*|ghcr.io/fundus-verein/fundus@sha256:*) ;;
    *) echo "Das Bündel nennt das Image „$IMAGE“; erlaubt ist nur ghcr.io/fundus-verein/fundus. Abbruch." >&2; exit 1 ;;
esac
case "$IMAGE" in *[!A-Za-z0-9./:@_-]*) echo "Ungültiger Image-Name „$IMAGE“. Abbruch." >&2; exit 1 ;; esac
# Ziehen scheitert, das Image liegt aber schon hier (offline, oder nach docker load): das nehmen
if ! docker pull "$IMAGE" > /dev/null 2>&1 && ! docker image inspect "$IMAGE" > /dev/null 2>&1; then
    # Ohne Registry (z. B. GitHub-Konto weg, 18.6): monatliche Image-Sicherung aus dem Sicherungsordner
    QUELLE="${QUELLE:-$(dirname "$(dirname "$BUENDEL")")}"
    echo "==> $IMAGE nicht erreichbar, lade die jüngste Image-Sicherung aus $QUELLE/monatlich"
    case "$QUELLE" in
        *:*) LETZTES=$(rclone_aufruf "$QUELLE" - lsf "$QUELLE/monatlich" --include 'image-*.tar.gz.age' | sort | tail -n 1) ;;
        *)   LETZTES=$(ls -1 "$QUELLE/monatlich" | grep '^image-' | sort | tail -n 1) ;;
    esac
    [ -n "$LETZTES" ] || { echo "Keine Image-Sicherung gefunden." >&2; exit 1; }
    holen "$QUELLE/monatlich/$LETZTES" "$ARBEIT/image.tar.gz.age"
    command -v age > /dev/null || { echo "Ohne Registry braucht das Entschlüsseln der Image-Sicherung age auf diesem Rechner." >&2; exit 2; }
    age -d -i "$SCHLUESSEL" "$ARBEIT/image.tar.gz.age" | gunzip | docker load
    rm -f "$ARBEIT/image.tar.gz.age"
fi
sed -i "s#^FUNDUS_IMAGE=.*#FUNDUS_IMAGE=$IMAGE#" .env
grep -q '^FUNDUS_IMAGE=' .env || echo "FUNDUS_IMAGE=$IMAGE" >> .env
BEHAELTER=$(docker create "$IMAGE")
mkdir -p import
# docker/postgres nennt nur die compose.yaml von vor dem 4.12.2026 (Rollen beim ersten Start des Containers)
if grep -q '10-rollen.sh' compose.yaml; then mkdir -p docker && docker cp "$BEHAELTER:/app/docker/postgres" docker/postgres; fi
# Das Werkzeug für den Betrieb (Update, Sicherung, KI-Modell); umbenennen statt überschreiben, falls es gerade läuft
if docker cp "$BEHAELTER:/app/scripts/betrieb/fundus" fundus.neu 2> /dev/null; then
    chmod 755 fundus.neu && mv fundus.neu fundus
else
    # Image von vor dem 4.12.2026: dessen Skripte wie damals ablegen
    docker cp "$BEHAELTER:/app/scripts/deploy/fundus-aktualisieren.sh" aktualisieren.sh
    docker cp "$BEHAELTER:/app/scripts/sicherung/fundus-sichern.sh" sichern.sh
    docker cp "$BEHAELTER:/app/scripts/sicherung/fundus-wiederherstellen.sh" wiederherstellen.sh
    mkdir -p docker && docker cp "$BEHAELTER:/app/docker/ki" docker/ki
fi
docker cp "$BEHAELTER:/app/database/migrations" "$ARBEIT/image-migrationen"
docker rm -f "$BEHAELTER" > /dev/null

# --- 3a. Migrationsstand: passt das Image zur Sicherung? ---------------------------------------
# sichern.sh hält fest, welche Migrationen in der gesicherten Datenbank gelaufen sind (19.11.2026).
# Kennt das Image eine davon nicht, ist die Sicherung neuer als die Anwendung (etwa weil nur ein älteres
# Monats-Image greifbar war): Die Anwendung liefe dann auf einem Schema, das sie nicht kennt. Abbruch, bevor
# etwas eingespielt ist. Hat das Image mehr Migrationen, holt der Start sie nach (Dienst „migration“).
ls -1 "$ARBEIT/image-migrationen" | sed -n 's/\.php$//p' | sort > "$ARBEIT/migrationen-image.txt"
if [ -f "$ARBEIT/buendel/migrationen.txt" ]; then
    sort "$ARBEIT/buendel/migrationen.txt" > "$ARBEIT/migrationen-sicherung.txt"
    UNBEKANNT=$(comm -23 "$ARBEIT/migrationen-sicherung.txt" "$ARBEIT/migrationen-image.txt")
    NACHZUHOLEN=$(comm -13 "$ARBEIT/migrationen-sicherung.txt" "$ARBEIT/migrationen-image.txt" | wc -l | tr -d ' ')
    if [ -n "$UNBEKANNT" ]; then
        echo "Die Sicherung stammt von einer neueren Fundus-Version als das Image $IMAGE." >&2
        echo "Diese Migrationen kennt das Image nicht:" >&2
        echo "$UNBEKANNT" | sed 's/^/    /' >&2
        echo "Abbruch. Ein passendes Image angeben: FUNDUS_IMAGE_ZIEL=ghcr.io/fundus-verein/fundus@sha256:… ./fundus wiederherstellen …" >&2
        exit 1
    fi
    echo "==> Migrationsstand: $(wc -l < "$ARBEIT/migrationen-sicherung.txt" | tr -d ' ') in der Sicherung, $NACHZUHOLEN holt der Start nach"
else
    echo "Hinweis: Die Sicherung ist älter als die Aufzeichnung des Migrationsstands; die Prüfung entfällt."
fi

# --- 3. Datenbank ---------------------------------------------------------------------------
# Rollen und ein leeres Schema anlegen, mit den Kennwörtern der gesicherten .env und .env.owner: seit 4.12.2026 über den
# Dienst migration (fundus:datenbankrollen), vorher beim ersten Start des Containers (docker/postgres/10-rollen.sh).
# --clean ersetzt danach das leere Schema durch das gesicherte, mit Eigentümern und Rechten.
docker compose up -d datenbank
for i in $(seq 1 60); do
    docker compose exec -T datenbank pg_isready -U postgres -d fundus > /dev/null 2>&1 && break
    sleep 2
done
if ! grep -q '10-rollen.sh' compose.yaml; then
    docker compose run --rm --no-deps migration php artisan fundus:datenbankrollen
fi
docker compose exec -T datenbank pg_restore -U postgres -d fundus --clean --if-exists --exit-on-error < "$ARBEIT/buendel/datenbank.dump"
echo "==> Datenbank eingespielt"

# --- 4. Dokumente -------------------------------------------------------------------------------
QUELLE="${QUELLE:-$(dirname "$(dirname "$BUENDEL")")}"
mkdir "$ARBEIT/speicher" "$ARBEIT/verschluesselt" "$ARBEIT/klar"
FEHLT=0
# Erst prüfen und alle Dokumente auf einmal holen und entschlüsseln (ein Container statt einer je Datei)
while IFS="$(printf '\t')" read -r summe pfad; do
    # Pfade nur unterhalb des Speichers, Prüfsumme nur als Hex (N7): sonst schriebe ein untergeschobenes
    # Bündel Dateien an beliebige Stellen dieser Maschine
    case "$summe" in *[!0-9a-f]*|'') echo "Ungültige Prüfsumme in dokumente.tsv. Abbruch." >&2; exit 1 ;; esac
    [ "${#summe}" -eq 64 ] || { echo "Ungültige Prüfsumme in dokumente.tsv. Abbruch." >&2; exit 1; }
    case "/$pfad/" in
        //|*/../*|*/./*|///*) echo "Ungültiger Pfad in dokumente.tsv: $pfad. Abbruch." >&2; exit 1 ;;
    esac
    case "$pfad" in /*|-*) echo "Ungültiger Pfad in dokumente.tsv: $pfad. Abbruch." >&2; exit 1 ;; esac
    echo "$summe.age"
done < "$ARBEIT/buendel/dokumente.tsv" | sort -u > "$ARBEIT/dokumentliste.txt"
case "$QUELLE" in
    *:*) rclone_aufruf "$QUELLE" "$ARBEIT/verschluesselt" copy "$QUELLE/dokumente" /arbeit \
             --files-from-raw - --no-traverse < "$ARBEIT/dokumentliste.txt" 2>/dev/null || true ;;
    *)   while read -r datei; do
             [ -f "$QUELLE/dokumente/$datei" ] && cp "$QUELLE/dokumente/$datei" "$ARBEIT/verschluesselt/"
         done < "$ARBEIT/dokumentliste.txt" ;;
esac
alle_entschluesseln "$ARBEIT/verschluesselt" "$ARBEIT/klar"
while IFS="$(printf '\t')" read -r summe pfad; do
    mkdir -p "$ARBEIT/speicher/$(dirname "$pfad")"
    if [ -f "$ARBEIT/klar/$summe" ]; then
        cp "$ARBEIT/klar/$summe" "$ARBEIT/speicher/$pfad"
        [ "$(sha256sum "$ARBEIT/speicher/$pfad" | cut -d' ' -f1)" = "$summe" ] || { echo "Prüfsumme falsch: $pfad" >&2; FEHLT=$((FEHLT + 1)); }
    else
        echo "Fehlt in der Sicherung: $pfad" >&2
        FEHLT=$((FEHLT + 1))
    fi
done < "$ARBEIT/buendel/dokumente.tsv"
rm -rf "$ARBEIT/verschluesselt" "$ARBEIT/klar"
# Als Benutzer des Images entpacken, nicht als root: root hat dort keine Sonderrechte (cap_drop: ALL) und dürfte die
# Dateien des Speichers weder überschreiben noch ihren Besitzer ändern. Besitz, Rechte und Zeiten nicht übernehmen.
tar -C "$ARBEIT/speicher" -cf - . | docker compose run --rm -T --no-deps app \
    tar -C /app/storage/app --no-same-owner --no-same-permissions -m -xf -
echo "==> Dokumente: $(wc -l < "$ARBEIT/buendel/dokumente.tsv") zurückgelegt, $FEHLT fehlen oder sind beschädigt"

# --- 5. Starten und prüfen -------------------------------------------------------------------------
docker compose up -d
# Der Start führt ausstehende Migrationen aus; danach darf keine mehr offen sein
if grep -q '^  migration:' compose.yaml \
    && docker compose run --rm -T migration php artisan migrate:status --pending 2>/dev/null | grep -q 'Pending'; then
    echo "ACHTUNG: Nach dem Start sind noch Migrationen offen (docker compose logs migration)." >&2
    exit 1
fi
echo "==> Prüfkette des Änderungsprotokolls"
docker compose exec -T app php artisan fundus:protokoll-pruefen
echo "==> Alle verschlüsselten Felder lesbar? (APP_KEY und Suchwert-Schlüssel aus der Sicherung)"
# Als Eigentümer: mit Migrationsdienst über ihn (H3), bei einer älteren compose.yaml noch über app
if grep -q '^  migration:' compose.yaml; then
    docker compose run --rm -T migration php artisan fundus:neu-verschluesseln --trocken
else
    docker compose exec -T app php artisan fundus:neu-verschluesseln --trocken
fi
[ "$FEHLT" -eq 0 ] || { echo "ACHTUNG: $FEHLT Dokumente fehlen oder sind beschädigt." >&2; exit 1; }
echo "==> Wiederherstellung fertig. Jetzt die Schlüsseldatei löschen: shred -u $SCHLUESSEL"
