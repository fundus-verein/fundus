#!/bin/sh
# =============================================================================
# Fundus: Aktualisieren von Hand (läuft AUF dem Server, im Ordner mit der compose.yaml)
# =============================================================================
# Aufruf im Serverordner über das Werkzeug ./fundus (holt dieses Skript aus dem NEUEN Image):
#
#   ./fundus aktualisieren                          # neuester Stand des in .env genannten Images
#   ./fundus aktualisieren ghcr.io/fundus-verein/fundus:1.2.0   # bestimmte Version (wird in .env eingetragen)
#
# Ablauf: Image holen → Sicherung (sichern vor-update) → compose.yaml und ./fundus aus dem Image übernehmen →
# Ordner import anlegen → Dienst migration (Eigentümer, Kataloge) → neu starten → Prüfung.
# Einziger Weg für Updates: Die CI liefert seit 21.11.2026 nicht mehr aus (E-21 aufgehoben). Eigene Anpassungen gehören in compose.override.yaml; die bleibt unberührt, die bisherige
# compose.yaml bleibt als compose.yaml.vorher.
#
# Bei einer Installation ohne ./fundus (vor dem 4.12.2026) einmalig:
#   docker run --rm --entrypoint cat ghcr.io/fundus-verein/fundus:main /app/scripts/betrieb/fundus > fundus
#   chmod 755 fundus && ./fundus aktualisieren
# Anleitung: docs/technik/installation.md, Abschnitt 3
set -eu

# FUNDUS_ORDNER setzt ./fundus: Das Skript liegt dann in einem Arbeitsordner, gearbeitet wird im Serverordner.
# Ein älteres aktualisieren.sh, das dieses Skript als aktualisieren.sh.neu übernommen hat, ruft es direkt auf.
cd "${FUNDUS_ORDNER:-$(dirname "$0")}"
[ -f compose.yaml ] && [ -f .env ] || { echo "Hier fehlt compose.yaml oder .env: bitte im Serverordner ausführen." >&2; exit 2; }

wert() { grep "^$1=" .env | tail -n 1 | cut -d= -f2- || true; }

# --- 1. Welches Image? ---------------------------------------------------------
IMAGE="${1:-$(wert FUNDUS_IMAGE)}"
IMAGE="${IMAGE:-ghcr.io/fundus-verein/fundus:main}"
case "$IMAGE" in
    ghcr.io/fundus-verein/fundus:*|ghcr.io/fundus-verein/fundus@sha256:*) ;;
    *) echo "Abgelehnt: unerwartetes Image '$IMAGE'" >&2; exit 2 ;;
esac
case "$IMAGE" in *:latest) echo "Es gibt kein Tag latest. Bitte :main oder eine Version nehmen." >&2; exit 2 ;; esac
echo "==> Aktualisieren auf $IMAGE"

# Liest Docker Compose compose.yaml zusammen mit compose.override.yaml? Häufigster Fehler ist ein Dienst oder Netz
# in der Override-Datei, den compose.yaml nicht (mehr) kennt.
compose_pruefen() {
    if ! MELDUNG=$(docker compose config --quiet 2>&1); then
        echo "FEHLER ($1): Docker Compose kann die Konfiguration nicht lesen:" >&2
        echo "$MELDUNG" >&2
        echo "Hinweis: Meist nennt compose.override.yaml einen Dienst oder ein Netz, das es nicht mehr gibt." >&2
        return 1
    fi
}

compose_pruefen "vor dem Update" || exit 3

# --- 2. Image holen (ändert an laufenden Containern noch nichts) ------------------
docker pull "$IMAGE"

# --- 3. Sicherung der Datenbank vor dem Update -----------------------------------
# Gibt es den Datenbank-Container schon, ist aber gestoppt (z. B. nach "docker compose stop"),
# wird er für die Sicherung gestartet; wegen "restart: unless-stopped" käme er sonst nicht wieder.
# Beim ersten Start gibt es ihn noch nicht, dann entfällt die Sicherung.
# Gesichert wird mit sichern.sh aus dem NEUEN Image (eine Stelle für pg_dump; seit 4.12.2026), dessen age
# auch die Verschlüsselung übernimmt.
if docker compose ps -a --services 2>/dev/null | grep -qx datenbank \
    && ! docker compose ps --status running --services 2>/dev/null | grep -qx datenbank; then
    echo "==> Datenbank ist gestoppt: wird für die Sicherung gestartet"
    docker compose up -d datenbank
    for i in $(seq 1 30); do
        docker compose exec -T datenbank pg_isready -U postgres -d fundus > /dev/null 2>&1 && break
        sleep 2
    done
fi
if docker compose ps --status running --services 2>/dev/null | grep -qx datenbank; then
    docker run --rm --entrypoint cat "$IMAGE" /app/scripts/sicherung/fundus-sichern.sh > .sichern-vor-update.sh
    FUNDUS_WERKZEUG_IMAGE="$IMAGE" sh ./.sichern-vor-update.sh vor-update || { rm -f .sichern-vor-update.sh; exit 4; }
    rm -f .sichern-vor-update.sh
else
    echo "==> Datenbank läuft nicht: Sicherung übersprungen (erster Start oder gestoppt)."
fi

# --- Image eintragen -----------------------------------------------------------------
VORHER="$(wert FUNDUS_IMAGE)"
if grep -q '^FUNDUS_IMAGE=' .env; then
    sed -i "s#^FUNDUS_IMAGE=.*#FUNDUS_IMAGE=$IMAGE#" .env
else
    echo "FUNDUS_IMAGE=$IMAGE" >> .env
fi
# Bank-Container (Profil „bank“): Die CI baut ghcr.io/fundus-verein/fundus-bank mit denselben Tags wie das Fundus-Image
# (seit 13.12.2026). Steht in FUNDUS_IMAGE eine Version oder ein sha-Tag, bekommt der Bank-Container denselben Tag;
# ohne Eintrag nimmt compose.yaml :main. Bei einem Digest (@sha256:…) gibt es kein passendes Gegenstück, dann :main.
case "$IMAGE" in
    ghcr.io/fundus-verein/fundus:main) BANK_IMAGE="" ;;
    ghcr.io/fundus-verein/fundus:*)    BANK_IMAGE="ghcr.io/fundus-verein/fundus-bank:${IMAGE#ghcr.io/fundus-verein/fundus:}" ;;
    *)                           BANK_IMAGE="" ;;
esac
BANK_VORHER="$(wert FUNDUS_BANK_IMAGE)"
sed -i '/^FUNDUS_BANK_IMAGE=/d' .env
if [ -n "$BANK_IMAGE" ]; then echo "FUNDUS_BANK_IMAGE=$BANK_IMAGE" >> .env; fi
# Rückweg bei einem Abbruch unten: beide Einträge wie vorher
image_zuruecklegen() {
    [ -n "$VORHER" ] && sed -i "s#^FUNDUS_IMAGE=.*#FUNDUS_IMAGE=$VORHER#" .env
    sed -i '/^FUNDUS_BANK_IMAGE=/d' .env
    if [ -n "$BANK_VORHER" ]; then echo "FUNDUS_BANK_IMAGE=$BANK_VORHER" >> .env; fi
}

# --- 4. compose.yaml und das Werkzeug ./fundus aus dem Image übernehmen ---------
# Mehr braucht der Serverordner seit 4.12.2026 nicht: Die Abläufe (Update, Sicherung, Rücksicherung, KI-Modell)
# holt ./fundus bei jedem Aufruf aus dem Image, die Rollen der Datenbank legt der Dienst migration an.
BEHAELTER=$(docker create "$IMAGE")
trap 'docker rm -f "$BEHAELTER" > /dev/null 2>&1 || true' EXIT
cp compose.yaml compose.yaml.vorher
docker cp "$BEHAELTER:/app/compose.yaml" compose.yaml
docker cp "$BEHAELTER:/app/scripts/betrieb/fundus" fundus.neu
chmod 755 fundus.neu
docker rm -f "$BEHAELTER" > /dev/null
trap - EXIT
# Passt die neue compose.yaml zur eigenen compose.override.yaml? Sonst die alte zurücklegen und
# abbrechen, bevor migriert oder neu gestartet wird.
if ! compose_pruefen "neue compose.yaml"; then
    cp compose.yaml.vorher compose.yaml
    rm -f fundus.neu
    echo "Alte compose.yaml wiederhergestellt; laufende Container unverändert. FUNDUS_IMAGE in .env bei Bedarf zurücksetzen." >&2
    exit 3
fi
mkdir -p import
echo "==> compose.yaml aus dem Image übernommen (alte compose.yaml: compose.yaml.vorher)"

# Serverordner von vor dem 4.12.2026: Skripte und docker/ liegen jetzt im Image. Ruft ein systemd-Timer noch
# ./sichern.sh auf, bleibt an dessen Stelle eine Brücke zu ./fundus sichern, bis "./fundus sichern einrichten"
# die Unit neu schreibt.
aufraeumen_vor_4_12() {
    rm -f aktualisieren.sh aktualisieren.sh.neu wiederherstellen.sh
    rm -rf docker
    if [ -e sichern.sh ]; then
        if grep -qs 'sichern\.sh' /etc/systemd/system/fundus-sicherung.service \
            "${XDG_CONFIG_HOME:-$HOME/.config}/systemd/user/fundus-sicherung.service"; then
            printf '%s\n' '#!/bin/sh' '# Brücke für den systemd-Timer von vor dem 4.12.2026; "./fundus sichern einrichten" ersetzt sie.' \
                'exec "$(dirname "$0")/fundus" sichern "$@"' > sichern.sh.neu
            chmod 755 sichern.sh.neu && mv sichern.sh.neu sichern.sh
            echo "==> Hinweis: Der Sicherungs-Timer ruft noch ./sichern.sh (jetzt eine Brücke). Bitte einmal diesen Befehl ausführen:"
            echo ""
            echo "        ./fundus sichern einrichten"
            echo ""
            echo "    Er schreibt den Timer neu, übernimmt den Cloud-Zugang nach .env.owner und entfernt die Brücke sichern.sh."
        else
            rm -f sichern.sh
        fi
    fi
}

# --- 5. Migration als Eigentümer und Kataloge -------------------------------------
# Die Anwendung selbst läuft mit einer eingeschränkten Rolle (E-06) und darf nicht migrieren. Das tut der
# Einmal-Dienst "migration" (Migrationen als Eigentümer, Kataloge) mit .env.owner, bevor neu gestartet wird.
# Scheitert er, läuft noch die alte Anwendung: alte compose.yaml und altes Image wieder eintragen (N8).
if ! docker compose run --rm migration; then
    cp compose.yaml.vorher compose.yaml
    image_zuruecklegen
    rm -f fundus.neu
    echo "FEHLER: Migration fehlgeschlagen (docker compose logs migration). Alte compose.yaml und FUNDUS_IMAGE=${VORHER:-?}" >&2
    echo "wieder eingetragen, laufende Container unverändert. Rückweg: docs/technik/installation.md, Abschnitt 3." >&2
    exit 5
fi

# --- 6. Neu starten und prüfen -------------------------------------------------------
docker compose pull app hintergrund
# Bankabruf (Profil „bank“): Das Image kommt seit 13.12.2026 aus der CI (ghcr.io/fundus-verein/fundus-bank, passend zum Tag
# des Fundus-Images). Lässt es sich nicht holen, starten die übrigen Dienste trotzdem; der Bank-Container bleibt dann,
# wie er ist, bis „./fundus bank“ es nachholt. Das Update selbst geht weiter.
DIENSTE=""
if grep -Eq '^COMPOSE_PROFILES=.*\bbank\b' .env; then
    echo "==> Bank-Container: Image holen"
    if ! docker compose pull bank; then
        echo "WARNUNG: Image des Bank-Containers nicht geholt; die übrigen Dienste starten trotzdem (später: ./fundus bank)." >&2
        DIENSTE=$(docker compose config --services | grep -vx bank | tr '\n' ' ')
    fi
fi
# Alle Dienste; das Sprachmodell (ki) und der Bankabruf (bank) nur mit COMPOSE_PROFILES in der .env (Profile, compose.yaml).
# --remove-orphans entfernt Container von Diensten, die es nicht mehr gibt.
if [ -z "$DIENSTE" ]; then
    docker compose up -d --remove-orphans
else
    # shellcheck disable=SC2086
    docker compose up -d --remove-orphans $DIENSTE
fi
# Bis 13.12.2026 baute der Server das Bank-Image selbst unter dem Namen fundus-bank; das braucht niemand mehr
docker image rm fundus-bank > /dev/null 2>&1 || true

ADRESSE="$(wert FUNDUS_BIND)"
case "$ADRESSE" in ''|0.0.0.0) ADRESSE=127.0.0.1 ;; esac
PORT="$(wert FUNDUS_PORT)"
# Werkzeug erneuern: umbenennen statt überschreiben, die laufende Shell liest ./fundus vielleicht noch
mv fundus.neu fundus
aufraeumen_vor_4_12
echo "==> Warte auf http://$ADRESSE:${PORT:-8080}/up (höchstens etwa 3 Minuten)"
for i in $(seq 1 30); do
    # Höchstens 5 Sekunden je Versuch: Ohne Grenze wartet curl bei einer Adresse, die nicht antwortet,
    # minutenlang. "Host: localhost": Fundus antwortet nur unter dem Host aus APP_URL und localhost (H1);
    # mit FUNDUS_BIND hieße der Host sonst wie die IP, und die Prüfung bekäme immer 400.
    if curl -fsS --connect-timeout 3 --max-time 5 -H 'Host: localhost' "http://$ADRESSE:${PORT:-8080}/up" > /dev/null 2>&1; then
        echo "==> Fundus läuft mit $IMAGE"
        echo "    Danach prüfen: docker compose exec app php artisan fundus:protokoll-pruefen"
        exit 0
    fi
    sleep 2
done
echo "FEHLER: Fundus antwortet nach dem Update nicht (http://$ADRESSE:${PORT:-8080}/up)." >&2
echo "Meldungen: docker compose logs --tail 50 app. Zurück: FUNDUS_IMAGE in .env zurücksetzen." >&2
exit 1
