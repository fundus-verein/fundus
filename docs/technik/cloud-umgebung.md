# Cloud-Umgebung für Claude Code

Coding-Agenten (Claude Code im Web) arbeiten an Fundus in einer Cloud-Umgebung namens **„fundus“**. Jeder Thread startet dort einen frischen Container mit einem frischen Klon des Repositorys. Diese Seite beschreibt, wie der Container vorbereitet wird. Sie gilt nicht für den Server des Vereins und nicht für den Devcontainer ([devcontainer.md](devcontainer.md)).

## Warum

Bis 23.11.2026 musste jeder Thread PostgreSQL 18, Composer-Pakete und die Werkzeuge der Tests selbst einrichten. Das kostete je Thread viele Minuten und viele Tokens, und oft fehlten Typst, qpdf oder Tesseract, sodass 20 Tests lokal rot blieben und erst die CI sie prüfte.

## Was vorbereitet wird

Das Setup-Skript der Umgebung ruft [`scripts/cloud-umgebung.sh`](../../scripts/cloud-umgebung.sh) als root auf und richtet ein:

| Was | Wie |
|---|---|
| PHP 8.4 | aus dem Paketarchiv `ppa:ondrej/php`, als Standard-`php`. Das Abbild bringt nur PHP 8.3 mit; `composer.lock` braucht 8.4 wie Dockerfile und CI (24.11.2026). |
| Composer-Pakete | `composer install --prefer-source`. `phpstan/phpstan` gibt es nur als Zip über `api.github.com`, das in der Umgebung gesperrt ist; das Skript holt den Stand flach per git und zeigt `composer.lock` kurz auf die lokale Datei. |
| PostgreSQL 18 | aus dem offiziellen Paketarchiv `apt.postgresql.org`, Cluster `18/main` auf Port 5432, UTF-8, Sortierung `en_US.UTF-8` und ohne JIT wie im Image `postgres:18` der CI (seit 25.12.2026; einen älteren Cluster mit `C.UTF-8` legt `--sitzung` einmal neu an, samt leeren Datenbanken), `fsync` aus. Docker Hub antwortet in der Cloud oft mit „429 Too Many Requests“, darum kein Container. |
| Werkzeuge der Tests | Poppler, qpdf, Tesseract (deutsch), DejaVu-Schrift, zstd, tiff2pdf (`libtiff-tools`, seit 4.12.2026; `--sitzung` holt es in älteren Abbildern nach) per apt; Typst in derselben Version wie im Dockerfile von GitHub, geprüft gegen eine festgehaltene SHA-256-Prüfsumme (`ghcr.io` ist gesperrt). |
| `.env` | aus `.env.example` mit festen Testkennwörtern, `APP_KEY` und `FUNDUS_SUCHWERT_KEY`. |
| Datenbank | leer, mit Rollen und Schema wie auf dem Server (`scripts/datenbank-neu-aufsetzen.sh`), dazu je Prozessorkern eine Testdatenbank (`scripts/testdatenbanken-parallel.sh`). |
| Oberfläche | `npm ci` und `npm run build`, weil die Testseiten das Vite-Manifest brauchen. |
| Playwright | bringt die Umgebung selbst mit (Chromium); `scripts/handbuch/screenshots.cjs` läuft ohne Installation. |

Nie für eine echte Installation: `fsync` ist aus, die Kennwörter sind feste Testwerte.

## Abbild und Nachzug beim Thread-Start

Die Cloud baut den Container nicht für jeden Thread neu. Sie führt das Setup-Skript einmal aus und bewahrt das Ergebnis (das Dateisystem) als **Abbild** auf; jeder neue Thread startet aus diesem Abbild und klont nur das Repository neu. Beobachtet am 24.11.2026: ein Thread um 09:22 startete aus einem Abbild von 07:40.

Daraus folgen zwei Lücken, die das Skript schließt:

1. **Das Abbild wird nur neu gebaut, wenn sich der Text des Setup-Skripts in den Einstellungen ändert**, nicht wenn sich `scripts/cloud-umgebung.sh` im Repository ändert. Darum steht im Setup-Skript eine Zeile `# Stand: …`. Wer am Skript im Repository etwas Grundlegendes ändert (neue Systempakete, andere PHP-Version), ändert danach diese Zeile in den Einstellungen; dann baut die Cloud das Abbild beim nächsten Thread neu.
2. **Im Abbild laufen keine Dienste, und main ist inzwischen weiter.** Darum gibt es den schnellen Aufruf

   ```bash
   bash scripts/cloud-umgebung.sh --sitzung
   ```

   Er startet PostgreSQL und holt nur nach, was sich seit dem Abbild geändert hat. Dafür merkt sich das Skript je Schritt einen Fingerabdruck der Dateien, von denen der Schritt abhängt (unter `/var/lib/fundus-cloud`, außerhalb des Repositorys):

   | Schritt | hängt ab von |
   |---|---|
   | Composer | `composer.json`, `composer.lock` |
   | Datenbank und Testdatenbanken | Migrationen, `docker/postgres`, `resources/katalog`, die beiden Datenbank-Skripte |
   | Oberfläche (`npm ci`, `npm run build`) | `package*.json`, `vite.config.js`, `resources/css`, `resources/js`, `resources/views` |

   Ohne Änderung dauert der Aufruf wenige Sekunden. Der SessionStart-Hook [`.claude/hooks/session-start.sh`](../../.claude/hooks/session-start.sh) ruft ihn bei jedem Start eines Cloud-Threads auf (nur dort, erkannt an `CLAUDE_CODE_REMOTE`); der Agent sieht nur die Schlusszeile wie „PostgreSQL 18 läuft, nachgeholt: nichts“, die ausführliche Ausgabe steht in `/tmp/fundus-cloud-sitzung.log`. Von Hand aufrufen nach einem Wechsel auf einen Zweig mit neuer Migration.

### Warum kein fertiges Image aus der CI

Naheliegend wäre, das Image aus der CI von main zu ziehen. Das geht hier nicht: Die Cloud-Umgebung startet immer aus ihrem eigenen Grundabbild, ein eigenes Container-Image lässt sich nicht einstellen. Ein Image müsste also im Container mit Docker gezogen werden; `ghcr.io` ist aus der Cloud gesperrt, Docker Hub antwortet oft mit „429“. Und das Image aus der CI ist das Produktions-Image ohne Entwicklungspakete, PHPStan, Testwerkzeuge und Testdatenbanken. Das Abbild der Umgebung ist bereits der „vorbereitete Wegwerf-Container“; der Nachzug hält es auf dem Stand von main.

## Tests im Container

```bash
export PGHOST=127.0.0.1 PGUSER=postgres PGPASSWORD=postgres
```

```bash
php artisan test --parallel --without-databases --processes=$(nproc)
```

Gemessen am 23.11.2026: alle 1.337 Tests grün in 69 Sekunden (4 Kerne).

Für Zwischenstände reicht meist ein schnellerer Lauf ohne die Gruppe „langsam“ (Tests mit echtem Tesseract, QR-Suche, voller Kassenbuch-Vorlage und den Handbuch-Demodaten, zusammen gut 30 Sekunden Rechenzeit). Die CI führt sie immer aus:

```bash
COMPOSER_ALLOW_SUPERUSER=1 composer tests-schnell
```

Ist PostgreSQL gestoppt, fehlt im Vite-Manifest eine Datei oder gibt es eine neue Migration: `bash scripts/cloud-umgebung.sh --sitzung` erneut aufrufen. Nach Änderungen an der Oberfläche im selben Zweig reicht `npm run build`.

## Einstellungen der Umgebung (claude.ai)

Die Umgebung „fundus“ gehört zum Konto der Projektleitung. Netzwerk: uneingeschränkt (Stand 24.11.2026). Das Setup-Skript dort ist absichtlich kurz und ruft nur das Skript im Repository auf, damit Änderungen versioniert und geprüft sind:

```bash
#!/bin/bash
# Fundus: PHP 8.4, Composer, PostgreSQL 18, Typst, Tesseract, .env und leere Testdatenbanken.
# Das eigentliche Skript liegt versioniert im Repository (docs/technik/cloud-umgebung.md).
# Stand: 2026-11-24 (diese Zeile ändern, damit die Cloud das Abbild neu baut)
if [ -f fundus/scripts/cloud-umgebung.sh ]; then
  bash fundus/scripts/cloud-umgebung.sh || true
fi
exit 0
```

Das Setup-Skript läuft nur, wenn das Abbild neu gebaut wird, nicht bei jedem Thread und nicht beim Fortsetzen eines Threads.
