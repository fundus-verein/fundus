#!/bin/sh
# =============================================================================
# Sprachmodell für die KI-Vorbelegung einmal laden (Fachkonzept 11.9, E-15)
# =============================================================================
# Der Dienst "ki" hängt nur im internen Netz "ki" und kommt nicht ins Internet
# (compose.yaml). Darum lädt dieses Skript das Modell mit einem kurzlebigen
# Ollama-Container (gleiches Image, gleiches Volume, mit Internet) und startet
# danach den Dienst wieder. Aufruf im Fundus-Ordner (neben compose.yaml):
#
#     ./fundus ki-modell                      # Modell aus KI_MODELL in der .env (Vorgabe qwen3:4b)
#     ./fundus ki-modell qwen3:4b             # oder ausdrücklich
#
# Dauer: einige Minuten (rund 2,5 GB). Erneut aufrufen, um das Modell zu
# aktualisieren; danach liegt nur die neue Fassung im Volume.
# Anleitung: docs/technik/installation.md, Abschnitt 6a.
set -eu

modell="${1:-}"
if [ -z "$modell" ] && [ -f .env ]; then
    modell=$(sed -n 's/^KI_MODELL=//p' .env | tail -n 1)
fi
modell="${modell:-qwen3:4b}"
projekt="${COMPOSE_PROJECT_NAME:-fundus}"
image=$(docker compose --profile ki config --images | grep '^ollama/' | head -n 1)
if [ -z "$image" ]; then
    echo "Abbruch: In compose.yaml gibt es keinen Dienst mit dem Image ollama/ollama." >&2
    exit 1
fi

# Volume und Container zuerst über Compose anlegen: Ein Volume, das "docker run" anlegt, trägt keine
# Compose-Kennzeichnung, und Compose warnt danach bei jedem Befehl ("already exists but was not created
# by Docker Compose"). Ist der Dienst schon da, ändert dieser Aufruf nichts.
echo "==> Volume kimodelle über Compose anlegen"
docker compose up --no-start ki

echo "==> Dienst ki anhalten (zwei Ollama-Prozesse auf einem Volume vertragen sich nicht)"
docker compose stop ki >/dev/null 2>&1 || true

echo "==> $modell laden mit $image"
docker rm -f fundus-ki-laden >/dev/null 2>&1 || true
docker run -d --name fundus-ki-laden -v "${projekt}_kimodelle:/root/.ollama" "$image" >/dev/null
trap 'docker rm -f fundus-ki-laden >/dev/null 2>&1 || true' EXIT
for _ in $(seq 1 30); do
    docker exec fundus-ki-laden ollama list >/dev/null 2>&1 && break
    sleep 1
done
docker exec fundus-ki-laden ollama pull "$modell"
docker exec fundus-ki-laden ollama list

echo "==> Dienst ki wieder starten"
docker rm -f fundus-ki-laden >/dev/null
docker compose up -d ki
echo "Fertig. In der .env COMPOSE_PROFILES=ki und KI_URL=http://ki:11434 setzen, dann: docker compose up -d"
