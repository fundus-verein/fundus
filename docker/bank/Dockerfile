# =============================================================================
# Bank-Container für den Bankabruf (Fachkonzept 10.7, 8.12.2026)
# =============================================================================
# Holt die Kontoumsätze per FinTS (PIN/TAN) als camt von der Bank und legt sie in den Austauschordner, den Fundus liest
# (App\Kassenbuch\Bankabruf). Fundus spricht nie selbst mit der Bank:
#   - AqBanking (GPL, Debian-Paket) bringt seine eigene FinTS-Produktregistrierung mit; Fundus ist nicht registriert.
#   - Die PIN liegt nur im Volume dieses Containers (/daten), nie in Fundus. Ein Fehler in der Weboberfläche reicht nicht,
#     um sie zu lesen. Fundus kann hier nur um einen Abruf bitten und die Dateien abholen.
#   - Eigenes Programm in eigenem Prozess: Das Fundus-Image bleibt frei von GPL-Bibliotheken.
# trixie-backports, weil erst AqBanking 6.6+ die Freigabe per App ohne Codeeingabe (decoupled pushTAN) und camt.052 der
# Version 08 sauber kann (Machbarkeitstest 8.12.2026 mit 6.9.1).
# Gebaut wird das Image seit 13.12.2026 in der CI, gleichzeitig mit dem Fundus-Image, und liegt als
# ghcr.io/fundus-verein/fundus-bank mit denselben Tags (main, Version, sha-<commit>) in der Registry. Vorher baute es der Server
# selbst; nach einem „docker system prune“ fehlte es dann (13.12.2026). Eigenes Image, eigener Prozess: Das
# Fundus-Image bleibt frei von GPL-Bibliotheken. Die Pakete kommen unverändert aus Debian (Quellen: sources.debian.org).
# =============================================================================
# Tag und Digest (M9); Dependabot (docker, /docker/bank) zieht beides nach
FROM debian:trixie-slim@sha256:faa19aad47c2bab02ff384beff2e98af8a452d6a089015a639b502e123d48979

# apt-get upgrade: Sicherheitsupdates von Debian kommen mit, nicht erst mit dem nächsten Basis-Digest. DEBIAN_STAND
# (Kalenderwoche aus der CI) bricht den Docker-Cache dieser Schicht einmal je Woche, sonst kämen keine neuen Updates
# (Grype-Befund 21.12.2026, shadow). Das Image bekommt dadurch höchstens einmal je Woche einen neuen Digest.
ARG DEBIAN_STAND=""
RUN echo "Debian-Stand: ${DEBIAN_STAND}" \
 && echo 'deb http://deb.debian.org/debian trixie-backports main' > /etc/apt/sources.list.d/backports.list \
 && apt-get update \
 && apt-get upgrade -y \
 && apt-get install -y --no-install-recommends -t trixie-backports aqbanking-tools \
 && apt-get install -y --no-install-recommends ca-certificates python3 tzdata \
 && rm -rf /var/lib/apt/lists/*

# uid 1000 wie der Benutzer „fundus“ im Fundus-Image: Beide schreiben und lesen im gemeinsamen Austauschordner.
RUN useradd --create-home --uid 1000 bank \
 && mkdir -p /daten /austausch/eingang \
 && chown -R bank:bank /daten /austausch
COPY --chmod=755 einrichten bankdienst.py /usr/local/bin/

USER bank
ENV AQ_DIR=/daten/aqbanking \
    TZ=Europe/Berlin \
    PYTHONDONTWRITEBYTECODE=1
VOLUME ["/daten", "/austausch"]
CMD ["python3", "-I", "/usr/local/bin/bankdienst.py"]
