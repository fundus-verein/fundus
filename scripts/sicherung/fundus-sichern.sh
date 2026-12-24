#!/bin/sh
# =============================================================================
# Fundus: tägliche verschlüsselte Sicherung (E-13, betrieb-sicherheit.md 7, Fachkonzept 18.2)
# =============================================================================
# Läuft AUF dem Server im Ordner mit compose.yaml und .env, nachts per systemd-Timer. Aufruf über das
# Werkzeug im Serverordner (holt dieses Skript aus dem laufenden Image):  ./fundus sichern
# Einrichtung (Schlüssel, Cloud-Ziel, Timer, erster Lauf):  ./fundus sichern einrichten
#
# Was entsteht (alles mit age verschlüsselt; der Server kennt nur die öffentlichen Schlüssel):
#   <ZIEL>/taeglich/fundus-JJJJ-MM-TT.tar.age      Bündel: Datenbank-Dump (pg_dump -Fc als fundus_sicherung),
#                                                  .env (APP_KEY, FUNDUS_SUCHWERT_KEY), compose.yaml,
#                                                  compose.override.yaml, Image-Kennung, Migrationsstand
#                                                  (migrationen.txt), Dokumentliste, Prüfsummen
#   <ZIEL>/woechentlich/…  sonntags, <ZIEL>/monatlich/… am 1.: dasselbe Bündel (fester Link, kein Platz doppelt)
#   <ZIEL>/monatlich/image-JJJJ-MM.tar.gz.age      am 1. das Docker-Image (Wiederherstellung ohne GitHub, 7.4)
#   <ZIEL>/dokumente/<sha256>.age                  jede Datei aus dem Speicher einzeln, einmal; wächst nur um Neues
#
# Generationen 7/4/12 (einstellbar). Dokumente, die in keiner Liste mehr stehen, bleiben 12 Monate und
# gehen dann (gelöschte Personendaten höchstens ein Jahr in Sicherungen, 18.2).
#
# Ziele (3-2-1, 7.3):
#   lokal      <ZIEL> in der VM; der Proxmox Backup Server sichert die VM nachts als Abbild mit.
#              Wahlweise schiebt das Skript <ZIEL> zusätzlich selbst zum PBS (SICHERUNG_PBS_REPOSITORY).
#   EU-Cloud   rclone sync nach SICHERUNG_RCLONE_ZIEL (Konto des Vereins, mit Versionierung/Objektsperre,
#              die der Zugang des Servers nicht löschen kann).
#
# Einstellungen in der .env (Vorgaben in Klammern):
#   SICHERUNG_EMPFAENGER     Datei mit öffentlichen age-Schlüsseln, einer je Zeile (./sicherung/empfaenger.txt)
#   SICHERUNG_ZIEL           lokaler Ordner (./sicherung/verschluesselt)
#   SICHERUNG_RCLONE_ZIEL    rclone-Ziel, z. B. fundus-cloud:fundus-sicherung (leer: keine Cloud, Warnung); der Zugang
#                            dazu steht als RCLONE_CONFIG_<NAME>_…-Zeilen in .env.owner (./fundus sichern einrichten)
#   SICHERUNG_PBS_REPOSITORY wahlweise, z. B. fundus@pbs@192.168.178.10:fundus; Kennwort in PBS_PASSWORD
#   SICHERUNG_TAEGLICH / _WOECHENTLICH / _MONATLICH   Generationen (7 / 4 / 12)
#   SICHERUNG_IMAGE          ja/nein: Image monatlich mitsichern (ja)
#   SICHERUNG_MELDEN_URL     wahlweise: Adresse, die bei Erfolg aufgerufen wird (bei Fehler mit /fail),
#                            z. B. eine eigene Überwachung (Abschnitt 9). Ausbleiben = Alarm.
#
# Auf dem Server braucht es nur Docker (seit 4.12.2026): age und rclone laufen aus dem Fundus-Image (werkzeug unten).
#
# Die Sicherungen vor Updates (./fundus sichern vor-update, aufgerufen von ./fundus aktualisieren) sind davon getrennt: kurzlebig,
# nur lokal in der verschlüsselten VM. Darum liegt <ZIEL> nicht darüber, und nur <ZIEL>
# geht in die Cloud.
# Anleitung: docs/technik/sicherung.md
set -eu

# FUNDUS_ORDNER setzt ./fundus: Das Skript liegt dann in einem Arbeitsordner, gearbeitet wird im Serverordner
cd "${FUNDUS_ORDNER:-$(dirname "$0")}"
[ -f compose.yaml ] && [ -f .env ] || { echo "Hier fehlt compose.yaml oder .env: bitte im Serverordner ausführen." >&2; exit 2; }

wert() { grep "^$1=" .env | tail -n 1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' || true; }

# --- Werkzeuge aus dem Fundus-Image (seit 4.12.2026) --------------------------------
# age und rclone laufen in einem kurzlebigen Container aus dem Fundus-Image, nicht mehr auf dem Server: Dort
# braucht es nur noch Docker, und die Fassungen passen immer zum Image. Daten gehen über stdin/stdout hinein und
# heraus; nur rclone bekommt den Sicherungsordner nur lesend eingebunden.
IMAGE="$(wert FUNDUS_IMAGE)"; IMAGE="${IMAGE:-ghcr.io/fundus-verein/fundus:main}"
# Werkzeuge aus dem laufenden Image; vor einem Update gibt das Update (./fundus aktualisieren) das neue vor (das alte hat vielleicht kein age)
WERKZEUG_IMAGE="${FUNDUS_WERKZEUG_IMAGE:-$IMAGE}"
# Mit welcher Benutzernummer der Container läuft, damit er die Dateien dieses Benutzers lesen darf: bei rootless
# Docker ist root im Container der Benutzer des Servers, sonst dieselbe Nummer wie hier
if docker info --format '{{.SecurityOptions}}' 2>/dev/null | grep -q rootless; then BENUTZER=0:0; else BENUTZER="$(id -u):$(id -g)"; fi
werkzeug() {   # werkzeug <programm> <argumente…>: ohne Netz, liest stdin, schreibt stdout
    docker run --rm -i --network none --user "$BENUTZER" -e HOME=/tmp --entrypoint "" "$WERKZEUG_IMAGE" "$@"
}
# Zugang zum Cloud-Speicher: rclone-Ziele als RCLONE_CONFIG_<NAME>_…-Zeilen in .env.owner (wie die Ablage in der
# .env, docs/technik/ablage.md). .env.owner, nicht .env: Die Anwendung soll den Zugang zu den Sicherungen nicht kennen.
rclone_umgebung() {   # schreibt die RCLONE_-Zeilen aus .env.owner (ohne Anführungszeichen) nach stdout
    [ -f .env.owner ] || return 0
    grep '^RCLONE_' .env.owner | sed -e 's/="\(.*\)"$/=\1/' || true
}
# rclone kennt Ziele aus der Umgebung nur in Kleinbuchstaben mit _ (RCLONE_CONFIG_FUNDUS_CLOUD_… → fundus_cloud:).
# Ein Name mit Bindestrich aus einer früheren rclone.conf (fundus-cloud:) zählt darum als fundus_cloud:.
rclone_name() { printf '%s' "$1" | tr 'A-Z-' 'a-z_'; }
rclone_ziel() { printf '%s:%s' "$(rclone_name "${1%%:*}")" "${1#*:}"; }
rclone_ziel_eingerichtet() {   # rclone_ziel_eingerichtet <remote:pfad>: steht der Zugang in .env.owner?
    name=$(rclone_name "${1%%:*}" | tr 'a-z' 'A-Z')
    rclone_umgebung | grep -q "^RCLONE_CONFIG_${name}_TYPE="
}
rclone_im_image() {   # rclone_im_image <ordner, nur lesend als /sicherung, oder -> <rclone-argumente…>
    ordner="$1"; shift
    umgebung="$(mktemp "${TMPDIR:-/tmp}/fundus-rclone.XXXXXX")"
    rclone_umgebung > "$umgebung"
    set -- "$WERKZEUG_IMAGE" rclone "$@"
    [ "$ordner" = - ] || set -- -v "$(cd "$ordner" && pwd):/sicherung:ro" "$@"
    rc=0
    docker run --rm --env-file "$umgebung" --user "$BENUTZER" -e HOME=/tmp -e RCLONE_CONFIG=/dev/null \
        --entrypoint "" "$@" || rc=$?
    rm -f "$umgebung"
    return $rc
}
# Öffentliche Schlüssel als -r-Argumente für age (eine Zeile je Schlüssel; # und Leerzeilen zählen nicht)
empfaenger_argumente() {
    sed -e 's/#.*//' -e 's/[[:space:]]//g' "$1" | grep . | while IFS= read -r schluessel; do
        case "$schluessel" in
            age1*) case "$schluessel" in *[!a-z0-9]*) return 1 ;; esac; printf -- '-r %s ' "$schluessel" ;;
            *) return 1 ;;
        esac
    done
}

# =============================================================================
# ./fundus sichern einrichten: richtet die Sicherung auf diesem Server ein (Abschnitt 3 der Anleitung).
# Fragt nach, bevor es etwas installiert oder anlegt; kann beliebig oft laufen. Die Schlüsselzeremonie
# (Abschnitt 2, Rechner ohne Netz) bleibt bewusst von Hand: der private Schlüssel kommt nie auf den Server.
# =============================================================================
frage() {   # frage "Text" Vorgabe(j/n) → 0 bei ja
    printf '%s [%s] ' "$1" "$([ "$2" = j ] && echo J/n || echo j/N)"
    read -r antwort || antwort=""
    case "${antwort:-$2}" in [jJyY]*) return 0 ;; *) return 1 ;; esac
}
env_setzen() {   # env_setzen NAME WERT: ersetzt eine aktive Zeile oder hängt an
    tmp="$(mktemp .env.XXXXXX)"
    grep -v "^$1=" .env > "$tmp" || true
    printf '%s=%s\n' "$1" "$2" >> "$tmp"
    chmod --reference=.env "$tmp" 2>/dev/null || chmod 600 "$tmp"
    cat "$tmp" > .env && rm -f "$tmp"
}
# rclone_nach_owner <rclone.conf> <remote>: Abschnitt [remote] als RCLONE_CONFIG_<REMOTE>_<SCHLÜSSEL>=… nach .env.owner
# (Kennwörter stehen in rclone.conf schon verschleiert, so erwartet rclone sie auch in der Umgebung)
rclone_nach_owner() {
    gross=$(rclone_name "$2" | tr 'a-z' 'A-Z')
    zeilen=$(awk -v abschnitt="[$2]" -v vorne="RCLONE_CONFIG_${gross}_" '
        /^\[/ { drin = ($0 == abschnitt); next }
        drin && /=/ { schluessel = $0; sub(/[[:space:]]*=.*/, "", schluessel); wert = $0; sub(/^[^=]*=[[:space:]]*/, "", wert)
                      gsub(/-/, "_", schluessel); print vorne toupper(schluessel) "=" wert }' "$1")
    printf '%s\n' "$zeilen" | grep -q "^RCLONE_CONFIG_${gross}_TYPE=" || { echo "   In $1 gibt es kein Ziel [$2]." >&2; return 1; }
    ( umask 077
      [ -f .env.owner ] || : > .env.owner
      tmp="$(mktemp .env.owner.XXXXXX)"
      { grep -v "^RCLONE_CONFIG_${gross}_" .env.owner || true; printf '%s\n' "$zeilen"; } > "$tmp"
      chmod 600 "$tmp" && cat "$tmp" > .env.owner && rm -f "$tmp" )
    echo "   Zugang für $2 in .env.owner eingetragen."
}
einrichten() {
    [ -t 0 ] || { echo "Bitte im Terminal ausführen (die Einrichtung fragt nach)." >&2; exit 2; }
    echo "==> Sicherung einrichten in $(pwd)"

    # 1. Programme: age und rclone kommen aus dem Fundus-Image, auf dem Server braucht es nur Docker
    docker image inspect "$WERKZEUG_IMAGE" > /dev/null 2>&1 || docker pull "$WERKZEUG_IMAGE"

    # 2. Öffentliche Schlüssel des Vorstands
    datei="$(wert SICHERUNG_EMPFAENGER)"; datei="${datei:-./sicherung/empfaenger.txt}"
    mkdir -p "$(dirname "$datei")"; touch "$datei"
    if grep -q 'AGE-SECRET-KEY' "$datei"; then
        echo "$datei enthält einen PRIVATEN Schlüssel. Bitte die Datei löschen und nur öffentliche Schlüssel eintragen." >&2; exit 1
    fi
    if [ -s "$datei" ]; then
        echo "   Eingetragene öffentliche Schlüssel:"; sed 's/^/     /' "$datei"
        frage "Weitere hinzufügen?" n || datei_fertig=1
    fi
    if [ -z "${datei_fertig:-}" ]; then
        echo "   Öffentlichen Schlüssel einfügen (age1…, aus age-keygen auf dem Rechner ohne Netz). Leere Zeile beendet."
        while :; do
            printf '   > '; read -r zeile || zeile=""
            [ -n "$zeile" ] || break
            case "$zeile" in
                AGE-SECRET-KEY*) echo "   Das ist der PRIVATE Schlüssel. Der gehört in den Umschlag, nicht auf den Server." ;;
                age1*) if printf '%s\n' "$zeile" | werkzeug age -r "$zeile" > /dev/null 2>&1; then
                           grep -qxF "$zeile" "$datei" || printf '%s\n' "$zeile" >> "$datei"; echo "   übernommen."
                       else echo "   Kein gültiger age-Schlüssel."; fi ;;
                *) echo "   Ein öffentlicher Schlüssel beginnt mit age1." ;;
            esac
        done
    fi
    [ -s "$datei" ] || { echo "Ohne öffentlichen Schlüssel kann nichts verschlüsselt werden. Anleitung: docs/technik/sicherung.md, Abschnitt 2." >&2; exit 1; }

    # 3. Cloud-Speicher (rclone im Image; Zugang in .env.owner, nicht in der .env der Anwendung)
    ziel="$(wert SICHERUNG_RCLONE_ZIEL)"
    alt="${XDG_CONFIG_HOME:-$HOME/.config}/rclone/rclone.conf"
    if [ -n "$ziel" ] && rclone_ziel_eingerichtet "$ziel" && ! frage "Cloud-Ziel ist $ziel. Ändern?" n; then
        :
    elif [ -n "$ziel" ] && [ -s "$alt" ] && grep -qxF "[${ziel%%:*}]" "$alt" \
        && frage "Den Zugang „${ziel%%:*}“ aus $alt (rclone auf dem Server, bis 3.12.2026) nach .env.owner übernehmen?" j; then
        rclone_nach_owner "$alt" "${ziel%%:*}"
    else
        echo "   Cloud-Speicher des Vereins in der EU, mit Versionierung oder Snapshots, die dieser Zugang nicht löschen kann."
        konf="$(mktemp -d)"
        if [ -s "$alt" ] && frage "Ein Ziel aus $alt übernehmen?" j; then
            cp "$alt" "$konf/rclone.conf"
        elif frage "Neues Ziel mit rclone config anlegen?" j; then
            echo "   rclone fragt jetzt nach Art und Zugang (Name z. B. fundus-cloud). Mit q beenden."
            docker run --rm -it --user "$BENUTZER" -e HOME=/tmp -e RCLONE_CONFIG=/konf/rclone.conf -v "$konf:/konf" \
                --entrypoint "" "$WERKZEUG_IMAGE" rclone config
        fi
        namen=""; [ -s "$konf/rclone.conf" ] && namen=$(sed -n 's/^\[\(.*\)\]$/\1/p' "$konf/rclone.conf")
        ziel=""
        if [ -n "$namen" ]; then
            echo "   Ziele:"; printf '%s\n' "$namen" | sed 's/^/     /'
            printf '   Ziel und Ordner, z. B. %s:fundus-sicherung (leer: ohne Cloud): ' "$(printf '%s\n' "$namen" | head -n 1)"
            read -r ziel || ziel=""
        fi
        if [ -n "$ziel" ] && rclone_nach_owner "$konf/rclone.conf" "${ziel%%:*}"; then
            if rclone_im_image - mkdir "$(rclone_ziel "$ziel")" 2>/dev/null || rclone_im_image - lsf --max-depth 1 "$(rclone_ziel "$ziel")" > /dev/null 2>&1; then
                env_setzen SICHERUNG_RCLONE_ZIEL "$ziel"; echo "   Cloud-Ziel eingetragen."
            else
                echo "   $ziel ist nicht erreichbar. Nicht eingetragen; später erneut einrichten." >&2; ziel=""
            fi
        else
            ziel=""
        fi
        rm -rf "$konf"
        [ -n "$ziel" ] || echo "   Ohne Cloud-Ziel liegt die Sicherung nur in der VM (und im PBS-Abbild). Jeder Lauf warnt."
    fi

    # 4. Zeitplan (systemd), passend zu Benutzer, Ordner und Docker-Art
    hier="$(pwd)"
    # Aufruf über ./fundus; nur ein Serverordner von vor dem 4.12.2026 ohne dieses Werkzeug ruft sichern.sh direkt
    if [ -x "$hier/fundus" ]; then aufruf="$hier/fundus sichern"; else aufruf="$hier/sichern.sh"; fi
    dienst="[Unit]
Description=Fundus: verschlüsselte Sicherung ($hier)
Wants=network-online.target
After=network-online.target docker.service

[Service]
Type=oneshot
WorkingDirectory=$hier
ExecStart=$aufruf
Nice=10
IOSchedulingClass=idle"
    uhr="[Unit]
Description=Fundus: tägliche Sicherung um 02:30

[Timer]
OnCalendar=*-*-* 02:30:00
RandomizedDelaySec=5min
Persistent=true

[Install]
WantedBy=timers.target"
    if docker info --format '{{.SecurityOptions}}' 2>/dev/null | grep -q rootless; then
        if frage "Täglichen Lauf um 02:30 als Benutzerdienst einrichten (rootless Docker)?" j; then
            ordner="${XDG_CONFIG_HOME:-$HOME/.config}/systemd/user"; mkdir -p "$ordner"
            printf '%s\n' "$dienst" > "$ordner/fundus-sicherung.service"
            printf '%s\n' "$uhr" > "$ordner/fundus-sicherung.timer"
            systemctl --user daemon-reload && systemctl --user enable --now fundus-sicherung.timer
            # Ohne linger laufen Benutzerdienste nur, solange jemand angemeldet ist
            loginctl enable-linger "$(id -un)" 2>/dev/null || sudo loginctl enable-linger "$(id -un)"
            systemctl --user list-timers fundus-sicherung.timer --no-pager || true
        fi
    elif frage "Täglichen Lauf um 02:30 als Systemdienst einrichten (braucht sudo)?" j; then
        printf '%s\nUser=%s\n' "$dienst" "$(id -un)" | sudo tee /etc/systemd/system/fundus-sicherung.service > /dev/null
        printf '%s\n' "$uhr" | sudo tee /etc/systemd/system/fundus-sicherung.timer > /dev/null
        sudo systemctl daemon-reload && sudo systemctl enable --now fundus-sicherung.timer
        systemctl list-timers fundus-sicherung.timer --no-pager || true
    fi

    # Die Brücke sichern.sh (vom ersten Update nach dem 4.12.2026) braucht keine Unit mehr: weg damit
    if [ -x "$hier/fundus" ] && grep -qs 'Brücke für den systemd-Timer' "$hier/sichern.sh" \
        && ! grep -qs 'sichern\.sh' /etc/systemd/system/fundus-sicherung.service \
            "${XDG_CONFIG_HOME:-$HOME/.config}/systemd/user/fundus-sicherung.service"; then
        rm -f "$hier/sichern.sh"
        echo "==> Brücke sichern.sh entfernt (der Timer ruft jetzt ./fundus sichern)."
    fi

    # 5. Erster Lauf
    if frage "Jetzt eine erste Sicherung machen?" j; then
        $aufruf && echo "==> Erste Sicherung fertig."
    fi
    echo
    echo "Noch von Hand (docs/technik/sicherung.md):"
    echo "  - Privaten Schlüssel, APP_KEY und FUNDUS_SUCHWERT_KEY versiegelt bei zwei Vorstandsmitgliedern (Abschnitt 2)."
    echo "  - PBS-Auftrag für das VM-Abbild nach 03:30 legen."
    echo "  - Einmal im Quartal Wiederherstellung auf einer leeren Test-VM proben (Abschnitt 5)."
}

# Datenbank als fundus_sicherung (darf nur lesen, E-06). -Fc: komprimiert, einzelne Tabellen wiederherstellbar.
# Ohne die Straßen des Adressverzeichnisses (E-55): gut 300 MB Kartendaten, die der Hintergrund nach dem
# Wiederherstellen in der nächsten Nacht neu lädt. Die Tabellen selbst und die Steuerzeile bleiben im Dump.
# Einzige Stelle mit pg_dump: die tägliche Sicherung und die vor einem Update (vor_update) nutzen sie beide.
datenbank_dumpen() {
    docker compose exec -T datenbank pg_dump -U fundus_sicherung -d fundus -Fc \
        --exclude-table-data='fundus.adressverzeichnis_strasse*' --exclude-table-data='fundus.adressverzeichnis_ladung'
}

# =============================================================================
# ./fundus sichern vor-update: Sicherung vor einem Update (aufgerufen von ./fundus aktualisieren; Sicherheitsprüfung
# 19.11.2026, M6). Nur der Dump, nur lokal in sicherung/vor-update, nur für den Eigentümer lesbar, mit age
# verschlüsselt, sobald öffentliche Schlüssel eingerichtet sind, und nur die letzten drei.
# =============================================================================
vor_update() {
    ordner=sicherung/vor-update
    ( umask 077 && mkdir -p "$ordner" ) && chmod 700 "$ordner"
    empf="$(wert SICHERUNG_EMPFAENGER)"; empf="${empf:-./sicherung/empfaenger.txt}"
    stamm="$ordner/fundus-$(date +%Y%m%d-%H%M%S).dump"
    merker="$ordner/.pg_dump-fehler"
    rm -f "$merker"
    if [ -s "$empf" ] && argumente=$(empfaenger_argumente "$empf") && [ -n "$argumente" ]; then
        datei="$stamm.age"
        # POSIX-sh kennt kein pipefail: Scheitert pg_dump, hält eine Merkdatei das fest
        # shellcheck disable=SC2086
        ( umask 077; { datenbank_dumpen || : > "$merker"; } | werkzeug age $argumente > "$datei" ) || : > "$merker"
    else
        datei="$stamm"
        ( umask 077; datenbank_dumpen > "$datei" ) || : > "$merker"
        echo "Hinweis: Sicherung vor dem Update unverschlüsselt (keine öffentlichen Schlüssel in $empf; ./fundus sichern einrichten)."
    fi
    if [ -e "$merker" ] || [ ! -s "$datei" ]; then
        rm -f "$datei" "$merker"; echo "FEHLER: Sicherung vor dem Update fehlgeschlagen." >&2; return 1
    fi
    echo "==> Sicherung vor dem Update: $datei"
    # Stand neben den Dump (19.11.2026): mit welchem Image und welchen Migrationen er entstand. Zurückspielen
    # geht nur in genau diesen Stand, sonst passt das Schema nicht zur Anwendung. Ohne Personendaten, darum offen.
    { echo "image=$IMAGE"
      echo "# gelaufene Migrationen:"
      docker compose exec -T datenbank psql -U fundus_sicherung -d fundus -At -c 'select migration from fundus.migrations order by id'
    } > "$stamm.stand.txt" 2>/dev/null || echo "Hinweis: Migrationsstand vor dem Update ließ sich nicht festhalten." >&2
    ls -1t "$ordner"/fundus-*.dump "$ordner"/fundus-*.dump.age 2>/dev/null | tail -n +4 | while IFS= read -r alt; do
        rm -f -- "$alt" "${alt%.age}.stand.txt"
    done
}

case "${1:-}" in
    einrichten) einrichten; exit 0 ;;
    vor-update) vor_update; exit $? ;;
    '') ;;
    *) echo "Aufruf: ./fundus sichern             (Sicherung jetzt)" >&2
       echo "       ./fundus sichern einrichten  (Einrichtung auf diesem Server)" >&2
       echo "       ./fundus sichern vor-update  (nur Datenbank, vor einem Update)" >&2; exit 2 ;;
esac

EMPFAENGER="$(wert SICHERUNG_EMPFAENGER)"; EMPFAENGER="${EMPFAENGER:-./sicherung/empfaenger.txt}"
ZIEL="$(wert SICHERUNG_ZIEL)"; ZIEL="${ZIEL:-./sicherung/verschluesselt}"
RCLONE_ZIEL="$(wert SICHERUNG_RCLONE_ZIEL)"
PBS_REPOSITORY="$(wert SICHERUNG_PBS_REPOSITORY)"
TAEGLICH="$(wert SICHERUNG_TAEGLICH)"; TAEGLICH="${TAEGLICH:-7}"
WOECHENTLICH="$(wert SICHERUNG_WOECHENTLICH)"; WOECHENTLICH="${WOECHENTLICH:-4}"
MONATLICH="$(wert SICHERUNG_MONATLICH)"; MONATLICH="${MONATLICH:-12}"
MIT_IMAGE="$(wert SICHERUNG_IMAGE)"; MIT_IMAGE="${MIT_IMAGE:-ja}"
MELDEN_URL="$(wert SICHERUNG_MELDEN_URL)"

melden() {
    [ -n "$MELDEN_URL" ] || return 0
    curl -fsS -m 10 --retry 3 "$MELDEN_URL$1" > /dev/null 2>&1 || true
}
# Jeden Lauf auch in Fundus festhalten (Verwaltung › Sicherung): Dort sieht der Vorstand, ob und wann zuletzt
# gesichert wurde, ohne auf den Server zu müssen. Läuft die Anwendung nicht, bleibt es beim Journal.
fundus_melden() {   # fundus_melden erfolg|fehler [Optionen für fundus:sicherung-melden]
    docker compose ps --status running --services 2>/dev/null | grep -qx app || return 0
    docker compose exec -T app php artisan fundus:sicherung-melden "$@" > /dev/null 2>&1 \
        || echo "WARNUNG: Der Lauf ließ sich nicht in Fundus eintragen." >&2
}
fehler() {
    echo "FEHLER: $*" >&2
    melden /fail
    fundus_melden fehler --meldung="$*"
    exit 1
}

# --- 1. Voraussetzungen ---------------------------------------------------------
for programm in docker sha256sum tar gzip; do
    command -v "$programm" > /dev/null || fehler "$programm fehlt."
done
[ -s "$EMPFAENGER" ] || fehler "Keine öffentlichen Schlüssel in $EMPFAENGER. Einrichtung: docs/technik/sicherung.md, Abschnitt 2."
if grep -q 'AGE-SECRET-KEY' "$EMPFAENGER"; then
    fehler "$EMPFAENGER enthält einen PRIVATEN Schlüssel. Auf den Server gehört nur der öffentliche (age1…)."
fi
EMPF_ARGS=$(empfaenger_argumente "$EMPFAENGER") && [ -n "$EMPF_ARGS" ] \
    || fehler "$EMPFAENGER enthält etwas anderes als öffentliche age-Schlüssel (je Zeile einer, age1…)."
docker image inspect "$WERKZEUG_IMAGE" > /dev/null 2>&1 || docker pull -q "$WERKZEUG_IMAGE" > /dev/null \
    || fehler "Das Image $WERKZEUG_IMAGE ist nicht da und ließ sich nicht holen."
for zahl in "$TAEGLICH" "$WOECHENTLICH" "$MONATLICH"; do
    case "$zahl" in ''|*[!0-9]*) fehler "Generationen müssen Zahlen sein (SICHERUNG_TAEGLICH/_WOECHENTLICH/_MONATLICH)." ;; esac
done
docker compose ps --status running --services 2>/dev/null | grep -qx datenbank || fehler "Der Datenbank-Container läuft nicht."

umask 077
mkdir -p "$ZIEL/taeglich" "$ZIEL/woechentlich" "$ZIEL/monatlich" "$ZIEL/dokumente"
ARBEIT="$ZIEL/.arbeit"
# Ein Rest vom letzten Lauf (Absturz, Stromausfall) enthält Klartext: zuerst weg damit
rm -rf "$ARBEIT"
mkdir -p "$ARBEIT/buendel" "$ARBEIT/speicher"
# Aufräumen auch bei Abbruch von außen (Strg+C, systemd stoppt den Dienst): Das Signal beendet das Skript,
# das Ende löst das Aufräumen aus (Sicherheitsprüfung 19.11.2026, N6)
trap 'rm -rf "$ARBEIT"' EXIT
trap 'exit 1' INT TERM HUP

# POSIX-sh kennt kein pipefail: In "a | b" zählt nur, ob b gelingt. Bricht a ab (Container weg, Platte voll),
# käme ein halber Strom als Erfolg durch. Darum hinterlässt a im Fehlerfall eine Marke, die danach geprüft wird.
MARKE="$ARBEIT/linke-seite-gescheitert"

TAG=$(date +%Y-%m-%d)
NAME="fundus-$TAG.tar.age"
echo "==> Sicherung $TAG nach $ZIEL"

# --- 2. Datenbank (datenbank_dumpen oben) ---------------------------------------------
datenbank_dumpen > "$ARBEIT/buendel/datenbank.dump" || fehler "pg_dump ist fehlgeschlagen."
[ -s "$ARBEIT/buendel/datenbank.dump" ] || fehler "Der Datenbank-Dump ist leer."
# Migrationsstand festhalten (19.11.2026): Welche Migrationen in dieser Datenbank gelaufen sind, steckt
# zwar auch im Dump, aber wiederherstellen.sh soll VOR dem Einspielen prüfen können, ob das Image dazu passt.
# Eine Sicherung von einer neueren Fundus-Version in ein älteres Image einzuspielen, ginge sonst still schief.
docker compose exec -T datenbank psql -U fundus_sicherung -d fundus -At -c 'select migration from fundus.migrations order by id' \
    > "$ARBEIT/buendel/migrationen.txt" || fehler "Der Migrationsstand ließ sich nicht lesen."
[ -s "$ARBEIT/buendel/migrationen.txt" ] || fehler "Die Datenbank kennt keine gelaufenen Migrationen."
MIGRATIONEN=$(wc -l < "$ARBEIT/buendel/migrationen.txt" | tr -d ' ')
LETZTE_MIGRATION=$(tail -n 1 "$ARBEIT/buendel/migrationen.txt")

# --- 3. Konfiguration und Version ---------------------------------------------------
# Die .env gehört hinein: Ohne APP_KEY und FUNDUS_SUCHWERT_KEY sind die IBANs einer zurückgespielten
# Sicherung unlesbar (betrieb-sicherheit.md 6.2). Wer das Bündel öffnen kann, darf sie auch lesen.
cp .env "$ARBEIT/buendel/env"
# Eigentümer-Kennwörter der Datenbank (seit 19.11.2026 getrennt, E-06): ohne sie startet die Migration nach
# einer Wiederherstellung nicht
[ -f .env.owner ] && cp .env.owner "$ARBEIT/buendel/env.owner"
cp compose.yaml "$ARBEIT/buendel/compose.yaml"
[ -f compose.override.yaml ] && cp compose.override.yaml "$ARBEIT/buendel/compose.override.yaml"
APP_BEHAELTER=$(docker compose ps -q app 2>/dev/null || true)
{
    echo "zeitpunkt=$(date -Iseconds)"
    echo "image=$IMAGE"
    echo "migrationen=$MIGRATIONEN"
    echo "letzte_migration=$LETZTE_MIGRATION"
    [ -n "$APP_BEHAELTER" ] && echo "image_id=$(docker inspect --format '{{.Image}}' "$APP_BEHAELTER")"
    [ -n "$APP_BEHAELTER" ] && echo "image_digest=$(docker inspect --format '{{index .RepoDigests 0}}' "$(docker inspect --format '{{.Image}}' "$APP_BEHAELTER")" 2>/dev/null || true)"
} > "$ARBEIT/buendel/version.txt"

# --- 4. Dokumente einzeln (inkrementell) -----------------------------------------------
# Abgelegte Dokumente ändern sich nicht (DMS). Jede Datei wird unter ihrer Prüfsumme einmal verschlüsselt;
# die Liste Prüfsumme → Pfad steckt im Bündel des Tages, damit Pfade nicht offen in der Cloud stehen.
# Ohne betrieb/: Lebenszeichen des Hintergrunds, minütlich neu und nach einer Wiederherstellung wertlos
# (App\Betrieb\Hintergrunddienst, 7.12.2026).
rm -f "$MARKE"
if [ -n "$APP_BEHAELTER" ]; then
    { docker compose exec -T app tar -C /app/storage/app --exclude=./betrieb -cf - . || : > "$MARKE"; } | tar -C "$ARBEIT/speicher" -xf - \
        || fehler "Der Dateispeicher ließ sich nicht lesen."
else
    { docker compose run --rm -T --no-deps app tar -C /app/storage/app --exclude=./betrieb -cf - . || : > "$MARKE"; } | tar -C "$ARBEIT/speicher" -xf - \
        || fehler "Der Dateispeicher ließ sich nicht lesen."
fi
[ ! -e "$MARKE" ] || fehler "Der Dateispeicher ließ sich nicht vollständig lesen (tar im Container ist abgebrochen)."
: > "$ARBEIT/buendel/dokumente.tsv"
mkdir -p "$ARBEIT/neu" "$ARBEIT/verschluesselt"
( cd "$ARBEIT/speicher" && find . -type f -print ) | sort | while IFS= read -r pfad; do
    summe=$(sha256sum "$ARBEIT/speicher/$pfad" | cut -d' ' -f1)
    printf '%s\t%s\n' "$summe" "${pfad#./}" >> "$ARBEIT/buendel/dokumente.tsv"
    if [ ! -s "$ZIEL/dokumente/$summe.age" ]; then
        ln -f "$ARBEIT/speicher/$pfad" "$ARBEIT/neu/$summe"   # zum Verschlüsseln vormerken (gleiche Platte, kein Kopieren)
    else
        touch "$ZIEL/dokumente/$summe.age"   # Änderungszeit = zuletzt gebraucht
    fi
done
# Alle neuen Dokumente in EINEM Container verschlüsseln (ein Container je Datei wäre beim ersten Lauf zu langsam):
# hinein als tar unter ihrer Prüfsumme, heraus als tar der .age-Dateien
NEU=$(find "$ARBEIT/neu" -type f | wc -l | tr -d ' ')
if [ "$NEU" -gt 0 ]; then
    rm -f "$MARKE"
    # shellcheck disable=SC2016,SC2086
    { tar -C "$ARBEIT/neu" -cf - . || : > "$MARKE"; } \
        | werkzeug sh -c 'set -eu; mkdir /tmp/k /tmp/v; tar -C /tmp/k -xf -; cd /tmp/k
                          for f in *; do age "$@" -o "/tmp/v/$f.age" "$f"; done; tar -C /tmp/v -cf - .' sh $EMPF_ARGS \
        | tar -C "$ARBEIT/verschluesselt" -xf - || fehler "Verschlüsseln der Dokumente ist fehlgeschlagen."
    [ ! -e "$MARKE" ] || fehler "Verschlüsseln der Dokumente ist abgebrochen."
    for datei in "$ARBEIT"/verschluesselt/*.age; do
        mv "$datei" "$ZIEL/dokumente/${datei##*/}"
    done
fi
rm -rf "$ARBEIT/neu" "$ARBEIT/verschluesselt"
DOKUMENTE=$(wc -l < "$ARBEIT/buendel/dokumente.tsv" | tr -d ' ')
echo "==> Dokumente: $DOKUMENTE im Speicher, $NEU neu verschlüsselt"
rm -rf "$ARBEIT/speicher"

# --- 5. Bündel prüfen, packen, verschlüsseln -------------------------------------------------
( cd "$ARBEIT/buendel" && sha256sum ./* > pruefsummen.sha256 )
rm -f "$MARKE"
# shellcheck disable=SC2086
{ tar -C "$ARBEIT/buendel" -cf - . || : > "$MARKE"; } | werkzeug age $EMPF_ARGS > "$ZIEL/taeglich/$NAME.neu" || fehler "Verschlüsseln ist fehlgeschlagen."
[ ! -e "$MARKE" ] || { rm -f "$ZIEL/taeglich/$NAME.neu"; fehler "Packen des Bündels ist abgebrochen."; }
mv "$ZIEL/taeglich/$NAME.neu" "$ZIEL/taeglich/$NAME"
# Prüfsumme getrennt vom Sicherungsziel festhalten (N7): Das Bündel ist verschlüsselt, aber nicht signiert. Beim
# Zurückspielen zeigt wiederherstellen.sh die Prüfsumme, der Vergleich mit dieser Liste zeigt ein untergeschobenes
# Bündel. Die Liste liegt im Serverordner und geht nicht in die Cloud.
printf '%s  %s\n' "$(sha256sum "$ZIEL/taeglich/$NAME" | cut -d' ' -f1)" "$NAME" >> sicherung-pruefsummen.txt
echo "==> Bündel: $ZIEL/taeglich/$NAME ($(du -h "$ZIEL/taeglich/$NAME" | cut -f1))"

# --- 6. Generationen -------------------------------------------------------------------------
if [ "$(date +%u)" = 7 ]; then
    ln -f "$ZIEL/taeglich/$NAME" "$ZIEL/woechentlich/$NAME"
fi
if [ "$(date +%d)" = 01 ]; then
    ln -f "$ZIEL/taeglich/$NAME" "$ZIEL/monatlich/$NAME"
    if [ "$MIT_IMAGE" = ja ]; then
        BILD="$ZIEL/monatlich/image-$(date +%Y-%m).tar.gz.age"
        rm -f "$MARKE"
        # shellcheck disable=SC2086
        { docker save "$IMAGE" || : > "$MARKE"; } | gzip | werkzeug age $EMPF_ARGS > "$BILD.neu" && [ ! -e "$MARKE" ] \
            && mv "$BILD.neu" "$BILD" \
            || { rm -f "$BILD.neu"; echo "WARNUNG: Image $IMAGE ließ sich nicht sichern." >&2; }
    fi
fi
# behalten: die neuesten N; ls -1 sortiert nach Namen = nach Datum
aufraeumen() {
    ls -1 "$1" 2>/dev/null | grep "^$2" | sort -r | tail -n +"$(($3 + 1))" | while IFS= read -r alt; do rm -f -- "$1/$alt"; done
}
aufraeumen "$ZIEL/taeglich" fundus- "$TAEGLICH"
aufraeumen "$ZIEL/woechentlich" fundus- "$WOECHENTLICH"
aufraeumen "$ZIEL/monatlich" fundus- "$MONATLICH"
aufraeumen "$ZIEL/monatlich" image- "$MONATLICH"
# Dokumente, die seit 12 Monaten in keiner Liste mehr standen
find "$ZIEL/dokumente" -name '*.age' -type f -mtime +365 -delete

# --- 7. Außer Haus ---------------------------------------------------------------------------
if [ -n "$PBS_REPOSITORY" ]; then
    command -v proxmox-backup-client > /dev/null || fehler "SICHERUNG_PBS_REPOSITORY gesetzt, aber proxmox-backup-client fehlt."
    PBS_PASSWORD="$(wert PBS_PASSWORD)" PBS_FINGERPRINT="$(wert PBS_FINGERPRINT)" \
        proxmox-backup-client backup "fundus.pxar:$ZIEL" --repository "$PBS_REPOSITORY" --exclude .arbeit \
        || fehler "Übertragung zum Proxmox Backup Server ist fehlgeschlagen."
    echo "==> Proxmox Backup Server: $PBS_REPOSITORY"
fi
if [ -n "$RCLONE_ZIEL" ]; then
    if rclone_ziel_eingerichtet "$RCLONE_ZIEL"; then
        # Das heutige Bündel danach immer übertragen: Kann das Ziel keine Änderungszeit speichern (manches WebDAV),
        # vergleicht rclone nur die Größe, und zwei Bündel eines Tages sind oft gleich groß (tar füllt auf Blöcke auf)
        { rclone_im_image "$ZIEL" sync /sicherung "$(rclone_ziel "$RCLONE_ZIEL")" --exclude '.arbeit/**' --exclude '*.neu' \
            && rclone_im_image "$ZIEL" copyto "/sicherung/taeglich/$NAME" "$(rclone_ziel "$RCLONE_ZIEL")/taeglich/$NAME" --ignore-times; } \
            || fehler "Übertragung in den Cloud-Speicher ($RCLONE_ZIEL) ist fehlgeschlagen."
    elif command -v rclone > /dev/null; then
        # Übergang: Zugang noch in der rclone-Konfiguration des Servers (bis 3.12.2026). Läuft weiter, bis
        # ./fundus sichern einrichten ihn nach .env.owner übernimmt.
        echo "WARNUNG: Der Zugang zu ${RCLONE_ZIEL%%:*} steht noch nicht in .env.owner. Bitte ./fundus sichern einrichten (übernimmt ihn)." >&2
        { rclone sync "$ZIEL" "$RCLONE_ZIEL" --exclude '.arbeit/**' --exclude '*.neu' \
            && rclone copyto "$ZIEL/taeglich/$NAME" "$RCLONE_ZIEL/taeglich/$NAME" --ignore-times; } \
            || fehler "Übertragung in den Cloud-Speicher ($RCLONE_ZIEL) ist fehlgeschlagen."
    else
        fehler "Für $RCLONE_ZIEL fehlt der Zugang in .env.owner (./fundus sichern einrichten)."
    fi
    echo "==> Cloud: $RCLONE_ZIEL"
else
    echo "WARNUNG: SICHERUNG_RCLONE_ZIEL ist leer. Ohne Kopie außer Haus schützt die Sicherung nicht vor Brand oder Diebstahl (7.3)." >&2
fi

melden ""
AUSSER_HAUS=""
[ -n "$PBS_REPOSITORY" ] && AUSSER_HAUS="PBS"
[ -n "$RCLONE_ZIEL" ] && AUSSER_HAUS="${AUSSER_HAUS:+$AUSSER_HAUS, }Cloud"
fundus_melden erfolg --buendel="$NAME" --groesse="$(wc -c < "$ZIEL/taeglich/$NAME" | tr -d ' ')" \
    --dokumente="$DOKUMENTE" \
    --migrationen="$MIGRATIONEN" --letzte-migration="$LETZTE_MIGRATION" --ausser-haus="$AUSSER_HAUS"
echo "==> Sicherung $TAG fertig (Migrationsstand: $MIGRATIONEN, zuletzt $LETZTE_MIGRATION)"
