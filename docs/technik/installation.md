# Installation, Update, Sicherung und Wiederherstellung

Zielgruppe: eine fachkundige Person, die Fundus betreiben oder den Betrieb übernehmen soll (Fachkonzept 19).

> Sicherung und Wiederherstellung: [sicherung.md](sicherung.md). Für den Ausfall des Betreibers: [notfallhandbuch.md](notfallhandbuch.md) (Entwurf). Die Rahmenbedingungen (VM, Verschlüsselung, Sicherungsziele) stehen in den Projektunterlagen `technik/betrieb-sicherheit.md`.

## 1. Entwicklungsumgebung

Am schnellsten: GitHub Codespaces oder VS Code mit „Dev Containers“, siehe [devcontainer.md](devcontainer.md). Von Hand:

Voraussetzungen: PHP 8.4 (seit Symfony 8 Pflicht, `composer.json` verlangt `^8.4`), Composer 2, Node.js 26 (LTS), Docker.

```bash
git clone https://github.com/fundus-verein/fundus.git && cd fundus
composer install
npm ci && npm run build

# PostgreSQL 18 als Container (Port 5518, damit nichts mit einer lokalen Datenbank kollidiert)
docker run -d --name fundus-pg18 -e POSTGRES_PASSWORD=postgres -p 5518:5432 postgres:18
docker exec fundus-pg18 psql -U postgres -c 'create database fundus'

cp .env.example .env
# In .env: DB_PORT=5518, DB_PASSWORD=… und DB_OWNER_PASSWORD=… frei wählen
php artisan key:generate

# Rollen, Schema und Migrationen (LÖSCHT die Datenbank fundus!)
PGHOST=127.0.0.1 PGPORT=5518 PGUSER=postgres PGPASSWORD=postgres \
DB_OWNER_PASSWORD=… DB_PASSWORD=… scripts/datenbank-neu-aufsetzen.sh

php artisan test          # Tests
# schneller, parallel (einmal je Datenbank-Neuaufsetzen die Testdatenbanken anlegen):
#   PGHOST=… PGPORT=… PGUSER=postgres PGPASSWORD=… scripts/testdatenbanken-parallel.sh 4
#   php artisan test --parallel --without-databases --processes=4
composer pruefen          # alles, was die CI auch prüft (Stil, Analyse, Tests, Doku, Lizenzen); parallel, sobald es die Testdatenbanken gibt
composer bereit           # kurz: Doku, Stückliste, PHPStan; Pflicht, bevor ein PR auf „bereit“ geht
php artisan serve         # http://localhost:8000
```

**Warum die Tests eine echte PostgreSQL brauchen:** Fundus verlässt sich auf Funktionen, die nur PostgreSQL 18 hat (zeitliche Schlüssel, Trigger, Rollen). Mit SQLite würden die Tests Fehler übersehen (E-22).

## 2. Installation auf einem Server (Docker Compose)

Voraussetzungen: Debian 13 mit Docker und Docker Compose (der Benutzer gehört zur Gruppe `docker`); davor ein Reverse-Proxy, der TLS beendet (E-10).

**Das Image ist öffentlich** (`ghcr.io/fundus-verein/fundus`); eine Anmeldung bei GitHub braucht der Server nicht.

Drei Schritte. Die Adresse (`https://fundus.<vereinsdomain>`) ist das Einzige, was man sich ausdenken muss:

```bash
# 1. Dateien und .env anlegen (Kennwörter und APP_KEY erzeugt der Befehl selbst)
mkdir -p ~/fundus && cd ~/fundus      # beliebiger Ordner; /opt/fundus geht ebenso
docker pull ghcr.io/fundus-verein/fundus:main           # sonst nimmt docker run ein älteres Image aus dem Cache
docker run --rm --user root -v "$PWD":/ziel ghcr.io/fundus-verein/fundus:main \
    php artisan fundus:installieren https://fundus.meinverein.de
# ("/ziel" ist nur der Name im Container: Der aktuelle Ordner wird dort eingebunden)

# 2. Starten (richtet beim ersten Start die Datenbank ein, später migriert es bei jedem Start)
docker compose up -d

# 3. Konten anlegen (Administrator und Vorsitz, siehe unten)
docker compose exec app php artisan fundus:ersteinrichtung
```

Danach `curl -fsS http://127.0.0.1:8080/up` zur Probe. Der Container lauscht nur auf `127.0.0.1:8080`; der Reverse-Proxy der VM leitet dorthin weiter.

**Warum `--user root`:** Der Container schreibt als root und gibt die neuen Dateien an den Besitzer des Ordners ab. Bei **rootless Docker** ist Container-root der Benutzer des Servers, die Dateien gehören also von Anfang an ihm. Mit `--user "$(id -u):$(id -g)"` oder dem Benutzer des Images ginge es dort nicht: Die Benutzernummer wird umgelegt, und der Container darf dann nicht in den Ordner schreiben.

**Rootless Docker und Compose:** Die Vorgaben der `compose.yaml` passen dazu: Der Port ist `127.0.0.1:8080` (über 1024), die Datenbank- und Speicher-Volumes sind benannte Volumes, und keine Datei des Servers ist in einen Container eingebunden außer dem Ordner `import`. Dass der Dienst nach dem Abmelden weiterläuft, braucht `sudo loginctl enable-linger <Benutzer>`.

**Härtung der Container (Audit 20.11.2026, B-05):** Jeder Dienst läuft ohne Linux-Sonderrechte (`cap_drop: ALL`, `no-new-privileges`), mit einer Grenze für Prozesse (`pids_limit`) und Arbeitsspeicher (`mem_limit`). Die Fundus-Dienste `app`, `hintergrund` und `migration` haben dazu ein nur lesbares Dateisystem (`read_only`): Schreiben können sie nur in ihre Volumes (`speicher`, Ordner `import`) und in flüchtige Arbeitsordner (`/tmp`, `storage/framework`, `storage/logs`, `bootstrap/cache`), die bei jedem Start leer sind. Die Datenbank bekommt die fünf Rechte zurück, die ihr Start braucht. Anwendung, Hintergrund und Datenbank liegen im Netz `intern`; der Hintergrund lädt darüber auch den OpenStreetMap-Auszug für das Adressverzeichnis (Abschnitt 6). Das Sprachmodell hängt nur im Netz `ki` ohne Weg nach draußen. Ein Test (`ComposeTest`) verlangt die Härtung für jeden Dienst.

- **Speichergrenzen:** Vorgaben sind 1536 MB für `app` und `hintergrund`, 2 GB für die Datenbank; ändern mit `FUNDUS_MEM_APP`, `FUNDUS_MEM_HINTERGRUND`, `FUNDUS_MEM_DATENBANK` in der `.env`. Beendet Docker einen Dienst wegen der Grenze, steht bei `docker inspect <Container>` unter `State` `OOMKilled: true`.
- **Rootless Docker** setzt Speicher- und Prozessgrenzen nur durch, wenn dem Benutzer die cgroup-Kontrolle übertragen ist; sonst meldet Docker beim Start eine Warnung und startet ohne Grenze. Prüfen mit `docker info | grep -i cgroup` (erwartet: `Cgroup Version: 2`, `Cgroup Driver: systemd`). Einrichten als root: in `/etc/systemd/system/user@.service.d/delegate.conf` die Zeilen `[Service]` und `Delegate=cpu cpuset io memory pids` eintragen, dann `systemctl daemon-reload` und neu anmelden.
- **Eigene Ergänzungen** in `compose.override.yaml` bleiben möglich. Ein eigener Dienst dort braucht `networks: [intern]`, wenn er die Datenbank erreichen soll.

**Technische Logs (Audit 20.11.2026, B-02):** Das Image setzt `LOG_CHANNEL=stderr`. Die Logs der Anwendung stehen damit bei Docker und nicht mehr in einer Datei im Container: `docker compose logs app` und `docker compose logs hintergrund`. Docker hebt je Dienst höchstens 5 Dateien zu 10 MB auf (Treiber `local`) und überschreibt die ältesten; das ist zugleich die Löschfrist der technischen Logs. Eine Zeile `LOG_CHANNEL=…` in der `.env` hätte Vorrang; die vom Installer erzeugte `.env` enthält keine.

**Was Schritt 1 tut:** Er legt `compose.yaml`, das Werkzeug `fundus` (Abschnitt 3), den Ordner `import`, eine fertige `.env` und eine `.env.owner` im aktuellen Ordner an (beide mit Rechten 0600). Mehr liegt im Serverordner nicht (seit 4.12.2026): Die Abläufe für Update, Sicherung, Rücksicherung und KI-Modell holt `./fundus` bei jedem Aufruf aus dem Image, die Rollen der Datenbank legt der Dienst `migration` an. In der `.env` stehen die Adresse, ein neu erzeugter `APP_KEY`, das Kennwort der Anwendungsrolle `fundus_app` und die Proxy-Vorgabe. In der `.env.owner` stehen die Kennwörter der Eigentümer-Rollen (`POSTGRES_PASSWORD`, `DB_OWNER_PASSWORD`, `DB_SICHERUNG_PASSWORD`); sie lesen nur der Einmal-Dienst `migration` und die Datenbank (ihr Superuser-Kennwort), nie die Anwendung (E-06: getrennte Rollen, nur das Ausdenken entfällt). Alles andere sind Vorgaben im Programm: Produktionsmodus ohne Debug, Sprache Deutsch, Zeitzone Berlin, Anmelde-Cookie „nur HTTPS“ (sobald die Adresse mit `https://` beginnt). Der Befehl **überschreibt nie**: Gibt es schon eine `.env`, bricht er ab, ohne eine Datei anzufassen. Das schützt den `APP_KEY` einer laufenden Installation.

**Kennwörter der Datenbank:** Rollen und Schema legt der Einmal-Dienst `migration` an (`fundus:erststart`, seit 4.12.2026; vorher ein Skript im Datenbank-Container, das der Server als Datei brauchte). Bei jedem Start gleicht er die Kennwörter von `fundus_app`, `fundus_owner` und `fundus_sicherung` an `.env` und `.env.owner` an: Ein Kennwort ändern heißt nur, es dort zu ändern und `docker compose up -d` auszuführen. Fest bleibt das Superuser-Kennwort `POSTGRES_PASSWORD`, das PostgreSQL nur beim allerersten Start eines leeren Volumes übernimmt.

**Neustart nach einem Fehlversuch:** Hat ein früherer Versuch in diesem Ordner schon ein Volume erzeugt (`docker volume ls`, Name `<Ordner>_datenbank`) und `.env.owner` wurde danach neu erzeugt, passt `POSTGRES_PASSWORD` nicht mehr: `docker compose logs migration` meldet „lehnt das Superuser-Kennwort ab“, und die Anwendung startet nicht. Bei einer **leeren Test-Installation** hilft `docker compose down -v` (löscht Volumes, also auch die Datenbank) und danach `docker compose up -d`. Bei einer Installation mit Daten nie `-v` verwenden, sondern die ursprüngliche `.env` zurückspielen; der Installer überschreibt eine vorhandene `.env` nie.

**Was Schritt 2 tut:** Vor der Anwendung startet der Einmal-Dienst `migration`. Er wartet auf die Datenbank, führt ausstehende Migrationen mit der Eigentümer-Rolle aus, gleicht die Kataloge ab (`fundus:erststart`) und endet. Erst wenn er erfolgreich war, starten `app` und `hintergrund` (`depends_on: service_completed_successfully`). Bei einer leeren Datenbank ist das die Einrichtung, später sind es Updates (Abschnitt 3); gibt es nichts zu tun, bleibt es wirkungslos. Seine Meldungen: `docker compose logs migration`. Weitere Befehle, die als Eigentümer laufen müssen (z. B. `fundus:neu-verschluesseln`), gehen über diesen Dienst: `docker compose run --rm migration php artisan …`. Die Anwendung selbst kennt das Eigentümer-Kennwort nicht: Wer Code in ihr ausführen könnte, kann trotzdem weder Trigger abschalten noch die Prüfkette neu berechnen (E-06, Sicherheitsprüfung 19.11.2026, H3).

**Port:** Der Container veröffentlicht `127.0.0.1:8080`. Ist der Port belegt (`bind: address already in use`), beim Installieren `--port=8109` anhängen oder nachträglich `FUNDUS_PORT=8109` in die `.env` schreiben und `docker compose up -d` wiederholen; der Reverse-Proxy leitet dann auf diesen Port.

**Proxy auf einem anderen Rechner:** Der Container lauscht vorgabegemäß nur auf `127.0.0.1`. Leitet ein Proxy von einem anderen Rechner weiter (z. B. Nginx Proxy Manager im Heimnetz), `--bind=<Adresse dieser VM> --proxy=<Adresse des Proxys>` anhängen, z. B. `--bind=192.168.178.205 --proxy=192.168.178.10`, oder `FUNDUS_BIND=<Adresse>` und `TRUSTED_PROXIES=<Adresse des Proxys>` in die `.env` schreiben. Nur dem dort genannten Proxy glaubt Fundus die weitergereichte Adresse des Browsers (`X-Forwarded-For`); stünde dort das ganze LAN, könnte jeder Rechner im Heimnetz seine Absenderadresse fälschen und die Anmelde-Drossel umgehen. Bei rootless Docker kommt die Verbindung nicht mit der Adresse des Proxys an, sondern mit der Adresse der Docker-Brücke: dann steht im Anmeldeprotokoll (Verwaltung › Anmeldeprotokoll) für jeden Zugriff dieselbe interne Adresse. Die Seite warnt in diesem Fall selbst mit einem Hinweis unter der Überschrift (Audit 20.11.2026, B-03): Die Drosseln je Adresse treffen dann alle gemeinsam, es bleibt nur die Sperre je Konto. In diesem Fall diese Adresse eintragen und den Port per Firewall auf den Proxy begrenzen. Nie `0.0.0.0` ohne Firewall: Fundus spricht hier nur HTTP.

**Hostname:** Fundus antwortet nur unter dem Hostnamen aus `APP_URL` (dazu `localhost` und `127.0.0.1` für die Gesundheitsprüfung). Alle Links, auch in E-Mails, entstehen aus `APP_URL`. Ändert sich die Adresse, `APP_URL` in der `.env` anpassen und `docker compose up -d` ausführen; sonst antwortet Fundus unter der neuen Adresse mit „400 Bad Request“.

**Eigene Adresse für das Mitgliederportal (optional, seit 27.11.2026):** Mit `PORTAL_URL=https://portal.example.org` in der `.env` liegt das Portal unter einem eigenen Hostnamen, die Verwaltung bleibt unter `APP_URL`. Der Reverse-Proxy leitet beide Hostnamen an denselben Container weiter (mit eigenem TLS-Zertifikat für den Portalhost); danach `docker compose up -d`, denn die Adresse wird beim Start in die Routen übernommen (`route:cache`). Dann gilt:

- Fundus antwortet zusätzlich unter dem Portalhost, jeder andere Host bleibt bei „400 Bad Request“.
- Alle Portallinks, auch in E-Mails (Anmeldelink, Kennwort setzen, Bestätigungen, Link im Mailfuß) und der QR-Code auf Briefen („Post lieber per E-Mail?“), entstehen aus `PORTAL_URL`; alle übrigen Links (Verwaltung, öffentliche Formulare, Abmeldelink, Kalender-Abo) weiter aus `APP_URL`. Das Schema kommt für beide aus `APP_URL`: Beide Adressen beginnen mit `https://` (im Betrieb) oder beide mit `http://` (Test-VM). Ein Pfad oder Port in `PORTAL_URL` wird nicht beachtet.
- Unter dem Portalhost gibt es nur `/portal/…`, den Kurzweg `/p` für Briefe (auf dem Brief steht `https://<Portalhost>/p`, im QR-Code `…/p/CODE`, beide leiten auf `/portal/email-statt-brief` weiter), die Gesundheitsprüfung `/up` und die Startseite `/`, die ins Portal führt; alles andere (z. B. `/verwaltung`) antwortet mit 404. Die Verwaltung lässt sich so am Proxy nach außen sperren, ohne das Portal zu treffen.
- Alte Portaladressen unter `APP_URL` (`…/portal/…`, Lesezeichen, schon gedruckte QR-Codes) leiten mit 302 auf denselben Pfad unter `PORTAL_URL` weiter. Ausnahme: Signierte Links aus E-Mails, die vor der Umstellung verschickt wurden, gelten nur für die alte Adresse und enden nach der Weiterleitung mit „403“; sie laufen ohnehin nach Minuten bis Stunden ab, die Person fordert einen neuen an. Darum am besten zu einer ruhigen Zeit umstellen.
- Die Anmeldung im Portal gilt nur für den Portalhost (Sitzungs-Cookie ohne Domain; `SESSION_DOMAIN` nicht setzen).
- **Portal unter der Adresse der Vereinswebsite** (z. B. `PORTAL_URL=https://verein.example.org`, die Website läuft woanders): Der Proxy leitet dann nur einzelne Pfade an Fundus weiter, in Nginx Proxy Manager als „Custom Locations“ des Website-Hosts: `/portal`, `/p`, `/build` (Stil des Portals) und `/favicon.svg`. Alles andere bleibt bei der Website.
- Leer oder gleich dem Host aus `APP_URL`: alles wie bisher, das Portal liegt unter `APP_URL/portal`. Mit `APP_ENV=local` gilt `PORTAL_URL` nicht.

**Größe beim Hochladen:** Jedes Dokument darf in der Vorgabe 100 MB groß sein (bis 30.11.2026: 25 MB), eine ZIP-Datei im Dialog „Dokumente ablegen“ 250 MB (seit 23.11.2026). Die Grenze je Dokument steht seit 30.11.2026 in der `.env`:

| Variable | Vorgabe | Wirkung |
|---|---|---|
| `FUNDUS_HOCHLADEN_MB` | 100 | größtes Dokument (PDF, Bild, XML) in MB, höchstens 1024. Die ZIP-Grenze ist mindestens so groß (sonst 250 MB). |
| `FUNDUS_HOCHLADEN_MINUTEN` | 5 | so lange darf ein einzelner Upload dauern. Bei großen Dateien über eine langsame Leitung höher setzen (100 MB bei 5 Mbit/s Upload brauchen knapp 3 Minuten). |
| `POSTFACH_HOECHSTGROESSE_MB` | 40 | größte E-Mail, beim Abruf aus dem Postfach und beim Hochladen einer `.eml`. Wächst bewusst nicht mit: Fundus liest eine Mail ganz in den Arbeitsspeicher (`memory_limit` 256 MB). |

Daraus rechnet `App\Dokumente\Hochladegrenzen` alles Weitere: die Felder der Oberfläche, die Grenze von Livewire (`config/livewire.php`) und die von PHP. Für PHP gibt das Startskript des Containers (`docker/frankenphp/start.sh`) die Werte vor dem Start in die Umgebung (`FUNDUS_PHP_UPLOAD_MAX`, `FUNDUS_PHP_POST_MAX`); `docker/frankenphp/fundus.ini` liest sie mit `${…}` und fällt ohne Startskript auf 251M/255M zurück (passt zur Vorgabe, weil die ZIP-Datei mit 250 MB die größte ist). Nachsehen, was gilt: `docker compose exec app php artisan fundus:hochladegrenze`. Nach einer Änderung der `.env` den Container neu starten (`docker compose up -d`).

So große Anfragen nimmt der Webserver nur auf der Upload-Adresse der Verwaltung an (`/livewire-…/upload-file`, seit 22.12.2026, `docker/frankenphp/Caddyfile`). Überall sonst, also auch im Portal und in den öffentlichen Formularen, ist bei 30 MB je Anfrage Schluss (Antwort 413 mit einer Erklärung). Die Formulare selbst erlauben zusammen höchstens 25 MB. `FUNDUS_HOCHLADEN_MB` ändert daran nichts.

Ein eigener Reverse-Proxy davor muss so große Anfragen durchlassen, sonst bricht der Upload mit „413“ ab: bei Nginx `client_max_body_size` etwas über der größten Datei, in der Vorgabe `260m` (der Nginx Proxy Manager lässt in der Vorgabe 2000 MB zu), bei Caddy ist nichts nötig. Ein Cloudflare-Tunnel lässt im kostenlosen Tarif höchstens 100 MB je Anfrage durch.

**HSTS, TLS und Content-Security-Policy:** TLS endet am Reverse-Proxy (E-10); der Container spricht nur HTTP. Die Kopfzeile `Strict-Transport-Security: max-age=31536000` (HSTS, ein Jahr) setzt Fundus seit dem Audit vom 20.11.2026 (B-07) selbst, damit sie nicht von der Einstellung des Proxys abhängt. Der Browser beachtet sie nur über HTTPS; auf einer Test-VM mit `http://` bleibt sie ohne Wirkung. Der Proxy darf sie zusätzlich setzen (Caddy: `header Strict-Transport-Security "max-age=31536000"`, Nginx Proxy Manager: Schalter „HSTS Enabled“); `includeSubDomains` nur dort und nur, wenn wirklich alle Unterdomains der Vereinsdomain HTTPS sprechen. Die Content-Security-Policy ist seitdem verbindlich (`Content-Security-Policy`, `docker/frankenphp/Caddyfile`; vorher nur im Meldemodus): Der Browser lädt und sendet nur, was Fundus selbst ausliefert. Zeigt eine Seite nach einem Update etwas nicht an, steht der Grund in der Konsole des Browsers (F12) als „Refused to …“. `X-Frame-Options DENY` und diese Policy setzt Caddy nur, wo die Anwendung nichts anderes sagt (`?` im Caddyfile): Die PDF-Vorschau (`PdfVorschau`) und die Dateien der Dokumentablage (`DokumentHerunterladen`, Dialog „Ansehen“) erlauben `SAMEORIGIN`, damit der Dialog PDF und Bild anzeigen kann; alle anderen Antworten bleiben `DENY`. Steht vor Fundus ein eigener Reverse-Proxy, darf er `X-Frame-Options` nicht pauschal überschreiben, sonst bleibt der Vorschau-Dialog leer.

**Ordner `import`:** Der Installer legt neben der `compose.yaml` einen Ordner `import` an. Er ist im Container als `storage/import` eingebunden; dort liegen Exportdateien für `fundus:import` und die Prüflisten (siehe [altdatenimport.md](altdatenimport.md)). Bestehende Installationen: `mkdir import` und `docker compose up -d`.

**Optional in der `.env`:** E-Mail-Zugang (Abschnitt 7) und Adressverzeichnis (Abschnitt 6); die Zeilen stehen als Kommentar schon darin. Die Variable `FUNDUS_IMAGE` gilt für alle Fundus-Dienste (`app`, `hintergrund`), `FUNDUS_BANK_IMAGE` für den Bank-Container (setzt `./fundus aktualisieren`); ein Test prüft, dass die `compose.yaml` nie auf ein nicht vorhandenes Tag `latest` zeigt. Eine bestimmte Version statt des Tags `main` (neuester Stand von main; ein Tag `latest` gibt es nicht): `FUNDUS_IMAGE=ghcr.io/fundus-verein/fundus:<version>`. Die Datei `.env.example` im Repository ist die Vorlage für die Entwicklung (Abschnitt 1), nicht für den Server.

**Erstes Konto:** `fundus:ersteinrichtung` legt den Administrator an (Name, E-Mail, Kennwort verdeckt, keine Fachrechte; jede Eingabe wird gleich geprüft und bei einem Fehler noch einmal abgefragt, auch bei einem ungültigen Zeichen, wie es ein Terminal ohne UTF-8 nach der Rücktaste hinterlässt: dann ohne Korrektur neu eingeben oder vorher `export LANG=C.UTF-8` setzen; mit `--mit-vorsitz` auch gleich den Vorsitz, der einen Link zum Kennwort bekommt). Das geht nur, solange es noch keine Rolle gibt, und steht als „Ersteinrichtung“ im Protokoll (Fachkonzept I65). Danach ist der Verein **in Einrichtung** (E-38): Der Administrator meldet sich unter `https://fundus.<vereinsdomain>/verwaltung` an, richtet den zweiten Faktor mit einer Authenticator-App ein (Wiederherstellungscodes sicher aufbewahren), stellt alles allein ein und legt die übrigen Konten samt Vorsitz an; Zweitfreigaben ruhen in dieser Zeit. Unter Verwaltung › Abnahme sieht der Vorstand, was eingestellt ist. Der Administrator legt den Stand vor, der Vorsitz nimmt ihn ab; erst dann gilt der Normalbetrieb mit den eingestellten Freigaben und das Änderungsprotokoll ist festgeschrieben. Bis zur Abnahme lässt sich dort auch alles oder nur die Mitgliederdaten zurücksetzen (z. B. für einen neuen Altdatenimport); danach nicht mehr.

**Mail vorher einrichten:** Der Link für den Vorsitz geht per E-Mail. Solange `MAIL_MAILER=log` gilt (Vorgabe), landet er nur im Log (`docker compose logs app`). Achtung: Im Log stehen dann alle E-Mails mit Anmelde- und Kennwortlinks im Klartext; wer die Logs lesen kann, kann sich damit anmelden. Für Test-VMs ist das gewollt, im Betrieb gehört `MAIL_MAILER=smtp` in die `.env` (Audit 20.11.2026, B-09). Läuft Fundus mit `APP_ENV=production` noch mit `log`, zeigt die Verwaltung der Administration ein rotes Band, und das Mitgliederportal bleibt geschlossen, bis Mail eingerichtet ist. Für eine echte Einrichtung vor Schritt 3 den Mail-Zugang in die `.env` eintragen (Abschnitt 7) und `docker compose up -d` wiederholen; sonst später über „Kennwort vergessen“ auf der Anmeldeseite.

> `APP_KEY` verschlüsselt u. a. IBANs, `FUNDUS_SUCHWERT_KEY` bildet ihren Suchwert. Ohne sie sind diese Daten verloren. Beide gehören verschlüsselt in jede Sicherung und in den Umschlag beim Vorstand (E-08, [sicherung.md](sicherung.md)).

## 3. Update

**Von Hand (Normalfall bei einer Installation ohne CI):** Im Serverordner (neben `compose.yaml` und `.env`) ausführen:

```bash
./fundus aktualisieren                                  # neuester Stand von ghcr.io/fundus-verein/fundus:main
./fundus aktualisieren ghcr.io/fundus-verein/fundus:1.2.0     # bestimmte Version (wird in .env eingetragen)
```

**Das Werkzeug `./fundus` (seit 4.12.2026)** ersetzt die früheren Skripte `aktualisieren.sh`, `sichern.sh`, `wiederherstellen.sh` und `docker/ki/modell-laden.sh`:

| Befehl | Zweck |
|---|---|
| `./fundus aktualisieren [<image>]` | Update (dieser Abschnitt) |
| `./fundus sichern` | tägliche Sicherung, so ruft sie der Timer auf ([sicherung.md](sicherung.md)) |
| `./fundus sichern einrichten` | Sicherung einrichten (Schlüssel, Cloud-Ziel, Timer) |
| `./fundus wiederherstellen <bündel> <schlüssel>` | Rücksicherung in einem leeren Ordner ([sicherung.md](sicherung.md), Abschnitt 5) |
| `./fundus ki-modell [<modell>]` | Sprachmodell für Ollama laden (Abschnitt 6a) |
| `./fundus bank [einrichten]` | Image des Bank-Containers holen, Bankzugang einrichten (Abschnitt 6b) |
| `./fundus status` | Dienste und eingetragenes Image |

Es ist absichtlich klein: Bei jedem Aufruf holt es den passenden Ablauf aus dem Image (`docker run --entrypoint cat`, beim Update aus dem **neuen** Image) und führt ihn im Serverordner aus. So passen die Abläufe immer zur Version, und auf dem Server braucht es außer Docker nichts. Es nimmt nur Images aus `ghcr.io/fundus-verein/fundus`.

Das Skript prüft zuerst, ob Docker Compose die Konfiguration samt `compose.override.yaml` lesen kann (mit klarem Hinweis, wenn die Override-Datei einen nicht mehr vorhandenen Dienst nennt), holt das neue Image, zieht mit dem Sicherungsskript aus diesem Image eine Sicherung nach `sicherung/vor-update/` (nur für den Eigentümer lesbar, mit `age` aus dem Image verschlüsselt, sobald die Sicherung eingerichtet ist, die letzten drei; eine gestoppte Datenbank startet es dafür; beim ersten Start entfällt sie), übernimmt `compose.yaml` und `./fundus` aus dem Image (die bisherige Datei bleibt als `compose.yaml.vorher`, eigene Anpassungen gehören in `compose.override.yaml`), legt den Ordner `import` an, migriert vorab sichtbar **als Eigentümer** über den Einmal-Dienst `migration` (die Anwendung selbst darf das nicht, E-06) und gleicht die Kataloge ab, startet neu (entfernt dabei Container nicht mehr vorhandener Dienste) und prüft `/up` unter `FUNDUS_BIND` und `FUNDUS_PORT`. Das neue `./fundus` legt es erst nach Erfolg ab. Scheitert die Migration, legt es die alte `compose.yaml` und das alte `FUNDUS_IMAGE` zurück; die alten Container laufen weiter, Weiteres unter [ci-und-deploy.md](ci-und-deploy.md), „Rückweg nach einem gescheiterten Update“ (Sicherheitsprüfung 19.11.2026, N8). **Bei einer älteren Installation ohne `./fundus`** (vor dem 4.12.2026) einmalig das Werkzeug holen:

```bash
docker pull ghcr.io/fundus-verein/fundus:main
```

```bash
docker run --rm --entrypoint cat ghcr.io/fundus-verein/fundus:main /app/scripts/betrieb/fundus > fundus
```

```bash
chmod 755 fundus && ./fundus aktualisieren
```

Das erste Update räumt den Serverordner auf: `aktualisieren.sh`, `wiederherstellen.sh` und der Ordner `docker/` verschwinden. Ruft der Sicherungs-Timer noch `./sichern.sh` auf, bleibt an dessen Stelle eine kleine Brücke zu `./fundus sichern`; danach einmal `./fundus sichern einrichten` ausführen (schreibt den Timer neu und übernimmt den Cloud-Zugang, [sicherung.md](sicherung.md)), dabei entfernt es auch die Brücke `sichern.sh`. Ein altes `./aktualisieren.sh` geht ebenfalls: Es holt die neue Fassung von sich selbst aus dem Image, und deren nächster Aufruf legt `./fundus` an und räumt auf.

Danach `docker compose exec app php artisan fundus:protokoll-pruefen`: Es muss „intakt“ melden. **Migrationen laufen auch beim Start von allein:** Bei jedem `docker compose up` führt der Einmal-Dienst `migration` ausstehende Migrationen mit der Eigentümer-Rolle aus und gleicht die Kataloge ab (`fundus:erststart`). Schlägt eine Migration fehl, starten `app` und `hintergrund` nicht und der Fehler steht in `docker compose logs migration`. Ein `docker compose pull && docker compose up -d` genügt also für ein Update des Programms. `./fundus aktualisieren` bleibt der Weg mit Sicherung vorab und neuer `compose.yaml`. **Vor einem Update immer eine Sicherung** (Abschnitt 4), weil ein automatischer Neustart ohne `./fundus aktualisieren` keine zieht. Die einzelnen Schritte, falls man sie lieber selbst geht:

1. Sicherung ziehen (Abschnitt 4).
2. In `.env` `FUNDUS_IMAGE` auf die neue Version setzen.
3. `docker compose pull app hintergrund migration && docker compose run --rm migration && docker compose up -d --remove-orphans`
4. `docker compose exec app php artisan fundus:protokoll-pruefen` muss „intakt“ melden.

`./fundus aktualisieren` macht genau diese Schritte (die CI liefert seit 21.11.2026 nicht mehr aus, [ci-und-deploy.md](ci-und-deploy.md)). Zusätzlich übernimmt es `compose.yaml` und `./fundus` aus dem neuen Image (die bisherige `compose.yaml` bleibt als `compose.yaml.vorher`). **Eigene Anpassungen der VM** (z. B. ein zusätzlicher Port im Heimnetz) gehören deshalb in `compose.override.yaml`, nie in `compose.yaml`.

**Erweiterungen der Datenbank (pg_trgm, 30.11.2026, E-55):** Erweiterungen darf nur der Superuser anlegen, `fundus_owner` nicht (E-06). Der Einmal-Dienst `migration` (`fundus:erststart`) legt sie vor dem Migrieren an, bei einer neuen Datenbank zusammen mit den Rollen aus `docker/postgres/rollen.sql` im Image, bei bestehenden mit `CREATE EXTENSION IF NOT EXISTS`, beides mit `POSTGRES_PASSWORD` aus `.env.owner`.

## 4. Sicherung und Wiederherstellung

Täglich um 02:30 mit `./fundus sichern` (systemd-Timer), mit `age` verschlüsselt, Generationen 7/4/12, lokal in der VM (mit dem VM-Abbild im Proxmox Backup Server) und im Cloud-Speicher des Vereins; Wiederherstellung mit `./fundus wiederherstellen` (E-13). Einrichtung, Schlüssel beim Vorstand, Wiederherstellungstest: **[sicherung.md](sicherung.md)**. Auf dem Server braucht die Sicherung außer Docker nichts: `age` und `rclone` laufen im Fundus-Image.

Lesbarer Vereins-Export, Dokumentablage in der Nextcloud und Import-Ordner (E-17) sind ein eigener Weg neben der Sicherung: **[ablage.md](ablage.md)**.

Eine einzelne Sicherung von Hand (unverschlüsselt, nur kurz und nur in der VM aufbewahren):

```bash
docker compose exec -T datenbank pg_dump -U fundus_sicherung -d fundus -Fc > fundus-$(date +%F).dump
```

## 5. Vorab-Installation für das Kassenbuch 2027

Vor dem 01.01.2027 wird eine Installation nur mit den Werten für das Kassenbuch eingerichtet (Fachkonzept 10.8, 21.2 E8/E9, E-19). Sie wird später zur Produktivinstallation ausgebaut; die Einstellungen bleiben erhalten.

1. Installation wie in Abschnitt 2.
2. Vereinsnamen festlegen: in der Verwaltung unter Verwaltung › Einrichtung den Vereinsparameter `verein.name` mit „gilt ab“ 01.01.2027 und Grundlage (z. B. „Satzung § 1“) eintragen. Ein Konsolen-Werkzeug (Tinker) gibt es im Produktions-Image nicht, damit niemand am Dienst und am Änderungsprotokoll vorbei schreiben kann (E-05).
3. Startwerte vorbereiten: `resources/muster/kassenbuch-startwerte.json` kopieren und anpassen (Geldkonten mit IBAN, Kategorien, Aufteilungsschlüssel „Fest“ mit den Anteilen des Vereins, Eröffnungssalden, sobald bekannt). Einspielen:
   ```bash
   docker compose exec app php artisan fundus:kassenbuch-startwerte /pfad/startwerte.json
   ```
   Wiederholbar: Vorhandene Einträge bleiben unverändert, Neues kommt dazu. Scheitert ein Eintrag, wird nichts übernommen.
4. Vorlage exportieren und an die Kasse geben:
   ```bash
   docker compose exec app php artisan fundus:export kassenbuch --jahr=2027
   ```
   Aufbau der Datei: [kassenbuch-tabellenformat.md](kassenbuch-tabellenformat.md). Ändert sich eine Kategorie, wird sie in Fundus mit „gilt ab“ geändert und die Vorlage bei Bedarf neu exportiert.
5. Zwischendurch (z. B. zum Monatsabschluss) die ausgefüllte Tabelle probeweise einlesen, damit Unstimmigkeiten früh auffallen:
   ```bash
   docker compose exec app php artisan fundus:import kassenbuch kassenbuch-2027.xlsx   # Datei vorher in den Ordner import/ legen
   ```

## 6. Adressverzeichnis für die Adressprüfung

Das Adressverzeichnis schlägt beim Eingeben von Anschriften passende Anschriften vor und gleicht auf Knopfdruck den Bestand ab (Fachkonzept 18.7, E-55). Es ist eine Liste aller Straßen in Deutschland mit Postleitzahl, Ort, Ortsteil und den Hausnummern, die OpenStreetMap kennt, ohne Koordinaten, in der Datenbank von Fundus (Tabellen `adressverzeichnis*`). Anschriften verlassen das Netz des Vereins nicht: Es gibt keinen Dienst, den Fundus fragt, nur einen Download des ganzen Auszugs.

**Einschalten:**

1. Unter Verwaltung › Einrichtung › Mitglieder & Portal den Vereinsparameter **Adressprüfung** einschalten. Der Kasten „Adressverzeichnis: Stand“ darüber zeigt, ob alles bereit ist, den Datenstand und den nächsten Ladelauf.
2. Der Hintergrund lädt das Verzeichnis in der nächsten Nacht um 4:10 Uhr und danach einmal im Monat. Wer nicht warten will, lädt sofort (dauert etwa eine Viertelstunde und länger):
   ```bash
   docker compose exec hintergrund php artisan fundus:adressverzeichnis-laden
   ```

In der `.env` ist dafür nichts nötig (seit 4.12.2026): Die Adresse des deutschen Auszugs (`https://download1.graphhopper.com/public/europe/germany/photon-dump-germany-1.0-latest.jsonl.zst`) ist Vorgabe im Programm, und geladen wird nur, solange die Adressprüfung eingeschaltet ist. `ADRESSVERZEICHNIS_QUELLE` braucht es nur für eine andere Quelle (unten) oder leer gesetzt (`ADRESSVERZEICHNIS_QUELLE=`), um das Laden ganz abzuschalten. Eine Zeile mit der Vorgabeadresse aus einer früheren Fassung darf stehen bleiben.

**Platz:** Der Download ist gut 2 GB groß und wird nicht gespeichert, sondern beim Lesen entpackt (`curl | zstd`, beides im Image). In der Datenbank belegt das Verzeichnis gut 300 MB (Tabellen und Indizes); während des Ladens kommen für kurze Zeit etwa 1,5 GB hinzu (Zwischentabelle, zweiter Bestand). Arbeitsspeicher braucht das Laden kaum, es liest Zeile für Zeile.

**Laden und Umschalten:** Es gibt zwei Bestände, A und B. Geladen wird immer in den, der gerade nicht gilt; erst wenn er vollständig ist, gilt er, und der alte wird geleert. Scheitert ein Lauf (Download abgebrochen, Datei kaputt), gilt der alte Bestand weiter, der Fehler steht im Kasten in der Einrichtung, und der Hintergrund versucht es in der nächsten Nacht erneut. Ein veralteter Bestand führt höchstens zu „nicht gefunden“, nie zu einer Änderung.

**Andere Quelle:** jede Exportdatei im Format von Photon 1.x (`.jsonl.zst` oder `.jsonl`, auch als Pfad im Container). Andere Länder liegen ebenfalls unter `https://download1.graphhopper.com/public/`; Fundus nimmt aus der Datei nur Straßen mit Postleitzahl. Ein kleiner Auszug ist für Tests praktisch.

**Sicherung und Änderungsprotokoll:** Das Verzeichnis steht weder in der Sicherung noch im Änderungsprotokoll ([sicherung.md](sicherung.md)): Es sind öffentliche Daten, die sich jederzeit neu laden lassen. Nach einer Wiederherstellung ist es leer und wird in der nächsten Nacht neu geladen.

**Ausschalten:** den Vereinsparameter ausschalten. Dann lädt der Hintergrund nichts mehr; der zuletzt geladene Bestand bleibt bis zum Leeren stehen.

**Lizenz:** Die Daten stammen aus OpenStreetMap (© OpenStreetMap-Mitwirkende, ODbL). Fundus nutzt sie nur intern und zeigt die Quelle im Kasten in der Einrichtung.

## 6a. Sprachmodell für die KI-Vorbelegung (Ollama)

Fundus kann neue Beitrittserklärungen mit einem Sprachmodell lesen und die Aufnahmemaske damit vorbelegen (Fachkonzept 11.9, E-15). Das Modell läuft im Compose-Dienst `ki` (Ollama) **auf dem eigenen Server**; Vorgabe ist **Qwen3 4B** (Apache 2.0), das ohne Grafikkarte auf der CPU rechnet. Der Dienst hängt nur im internen Netz `ki` (kein Internet, keine Datenbank); nur `hintergrund` fragt ihn.

**Wahlweise (seit 4.12.2026):** Der Dienst gehört zum Compose-Profil `ki`. Ohne die Zeile `COMPOSE_PROFILES=ki` in der `.env` holt Docker Compose weder sein Image noch startet es ihn; wer Mistral (unten) oder gar keine KI nutzt, braucht ihn nicht. Läuft von früher noch ein Container `ki`, den niemand braucht: `docker compose rm -sf ki`.

**Platz und Speicher:** Das Ollama-Image ist groß (rund 8,5 GB, es bringt Bibliotheken für Grafikkarten mit), das Modell rund 2,5 GB. Im Arbeitsspeicher belegt Ollama ohne Anfrage nur wenige MB; während des Rechnens gut 3 GB, danach gibt es den Speicher nach `KI_HALTEZEIT` (Vorgabe 2 Minuten) frei. Auf einer VM mit 8 GB ohne Swap passt das neben der Datenbank, wenn beide in ihren Grenzen bleiben. Obergrenze `FUNDUS_MEM_KI` (Vorgabe 4g). Eine Seite braucht auf 4 CPU-Kernen grob 30 bis 90 Sekunden; das stört niemanden, weil es im Hintergrund geschieht.

Einschalten in drei Schritten im Serverordner (neben `compose.yaml`). Zuerst in der `.env`:

```bash
COMPOSE_PROFILES=ki
```

Dann das Modell laden:

```bash
./fundus ki-modell
```

Das Skript legt den Dienst `ki` samt Volume zuerst über Compose an, hält ihn kurz an, lädt das Modell aus `KI_MODELL` (Vorgabe `qwen3:4b`) mit einem kurzlebigen Ollama-Container, der ins Internet darf, in das Volume `kimodelle` und startet `ki` wieder. Danach in der `.env`:

```bash
KI_URL=http://ki:11434
```

und neu starten:

```bash
docker compose up -d
```

Zum Schluss in Fundus unter Verwaltung › Einrichtung den Vereinsparameter **„KI-Vorbelegung der Aufnahme“** einschalten. Ab dann liest der Hintergrund jede neue Beitrittserklärung (Dokumentklasse „Beitrittserklärung“, noch niemandem zugeordnet) innerhalb weniger Minuten; „Als Mitglied aufnehmen“ in der Dokumentliste öffnet die Maske vorbelegt (Handbuch, Post & Dokumente). Bei Updates startet `ki` mit, solange `COMPOSE_PROFILES=ki` in der `.env` steht.

Für den Posteingang zusätzlich **„KI im Posteingang“** einschalten: Dann gibt das Modell Hinweise, wo in einem Scan ein neues Schriftstück beginnt und welche Art es ist, und füllt bei Rechnungen fehlende Belegfelder und die Kategorie (Lauf `fundus:eingang-erkennen`, jede Minute). E-Rechnung, GiroCode und QR-Codes liest Fundus auch ohne Modell. Qwen3 schaltet Fundus mit dem Schaltwort `/no_think` auf direkte Antworten (auf der CPU sonst rund 20 Sekunden Nachdenken je Frage). Antwortet ein Modell trotzdem langsam, ist eine Instruct-Fassung ohne Denkmodus eine Alternative, z. B. `KI_MODELL=qwen3:4b-instruct-2507-q4_K_M` (Name bitte vorher in der Ollama-Bibliothek prüfen).

**Prüfen:** `docker compose logs ki` zeigt die Anfragen; `docker compose exec ki ollama list` das geladene Modell. Warnt Compose bei jedem Befehl „volume "fundus_kimodelle" already exists but was not created by Docker Compose“, stammt das Volume aus der ersten Fassung des Skripts (21.11.2026), die es mit `docker run` anlegte. Harmlos; beheben mit `docker compose rm -sf ki && docker volume rm fundus_kimodelle && docker compose up --no-start ki` und danach `./fundus ki-modell` (lädt das Modell neu). Warnungen wie „model recommendations refresh failed … no such host“ sind gewollt: Ollama fragt beim Start ollama.com, das Netz `ki` lässt das nicht zu. Läuft ein Vorschlag auf einen Fehler (Modell nicht geladen, Dienst aus), steht der Grund in der Aufnahmemaske; Fundus versucht es nach 10, 20, 40 und 80 Minuten erneut.

**Mistral statt lokaler KI (wahlweise, E-41, E-42):** Standardmäßig liest Tesseract die Seiten und das lokale Modell die Felder, alles auf dem Server. Wer genauere und schnellere Ergebnisse will, kann **Mistral** (Mistral AI, EU) nutzen: Ein Bildmodell liest die Seitenbilder selbst (Druck und Handschrift) und erledigt im Eingang **Teilung, Klasse, Titel und Felder in einem Aufruf** je Paket von bis zu 8 Seiten (E-43); Beleg- und Aufnahmevorschlag nehmen diese Lesung ohne weiteren Aufruf. Ein lokales Modell (`KI_URL`, Dienst `ki`) ist dann **nicht nötig**. Dabei verlassen **die Seitenbilder unverändert und ungeschwärzt** den Server (die IBAN soll ja gelesen werden). Voraussetzungen und Schritte:

1. Auftragsverarbeitungsvertrag des Vereins mit Mistral AI abschließen (keine Nutzung zum Training) und im VVT eintragen (V-07).
2. Schlüssel im Mistral-Konto erzeugen und in die `.env` eintragen: `MISTRAL_API_KEY=…` (Modelle wahlweise `MISTRAL_OCR_MODELL`, Vorgabe `mistral-ocr-latest`, und `MISTRAL_FELDER_MODELL`, Vorgabe `mistral-medium-latest`: muss Bilder lesen können; ein kleineres Modell ohne Bildeingang scheitert im Eingang). Steht aus einer früheren Fassung noch `MISTRAL_FELDER_MODELL=mistral-small-latest` in der `.env`, die Zeile löschen oder auf `mistral-medium-latest` setzen. Dann `docker compose up -d app hintergrund`. Der Dienst `hintergrund` braucht dafür den Weg ins Internet (Netz `intern`, wie für E-Mail); das Netz `ki` des Sprachmodells bleibt abgeschottet.
3. In Fundus unter Verwaltung › Einrichtung den Vereinsparameter **„KI-Dienst für Dokumente“** auf „Mistral OCR (EU-Dienst)“ stellen und „KI im Posteingang“ und/oder „KI-Vorbelegung der Aufnahme“ einschalten. Ohne diese Einstellungen geht nichts hinaus, auch wenn der Schlüssel in der `.env` steht.

Antwortet Mistral beim Eingang nicht (falscher Schlüssel, Kontingent erschöpft, kein Netz), versucht Fundus es nach 10, 20 und 40 Minuten erneut, ab dem dritten Versuch ohne KI. Beim Einzellesen (Beleg, Aufnahme) liest Tesseract die Seiten und, falls eingerichtet, das lokale Modell die Felder; sonst steht der Fehler in der Spalte „KI“ der Dokumentliste. Im Protokoll steht eine Warnung, am Vorschlag das Verfahren (z. B. `mistral-bild:mistral-medium-latest (Eingang)` oder `tesseract+ollama:qwen3:4b`). Die Anweisung an das Bildmodell ist der Vereinsparameter „KI: Anweisung an das Bildmodell“; die Antwortform hängt Fundus selbst an. **Ausschalten:** Parameter zurück auf „lokal (Tesseract)“ oder `MISTRAL_API_KEY` leeren. Zusätzlich gibt es den Vereinsparameter **„Anrede aus dem Vornamen vorschlagen“** (Vorgabe aus): Er schickt nur den Vornamen an das lokale Modell.

**Prüfen, welche KI liest:** Verwaltung › Einrichtung › „Dokumente & Ablage“ zeigt den Kasten „KI-Dienst für Dokumente: Stand“ mit jeder Bedingung, dem Stand des Hintergrunddienstes und dem letzten Rückfall; „Mistral testen“ schickt einen erfundenen Text. Auf dem Server:

```bash
docker compose exec hintergrund php artisan fundus:ki-pruefen --testen
```

Der Schlüssel muss genau `MISTRAL_API_KEY` heißen. Ein aus dem Vision-Test übernommenes `VISION_API_KEY` liest Fundus nicht (so geschehen 23.11.2026: Ollama las, obwohl Mistral eingestellt war). Fehlermeldungen von Mistral tragen den Grund, den Mistral nennt (z. B. „Invalid model“).

**Fortschritt sehen:** „Mit KI auslesen“ stellt die Dokumente in die Warteschlange des Dienstes `hintergrund`; die Spalte „KI“ der Dokumentliste zeigt Platz, Balken, Ergebnis oder Fehler. Läuft dort nichts weiter, `docker compose logs --tail=80 hintergrund` ansehen. Ein Auftrag darf bis 15 Minuten laufen; die Warteschlange gibt ihn erst nach `DB_QUEUE_RETRY_AFTER` Sekunden (Vorgabe 960) erneut frei.

**KI-Entwurf des Jahresberichts (Berichte › Jahresbericht):** Der Vereinsparameter **„KI-Entwurf des Jahresberichts“** wählt *aus*, *lokal (Ollama)* oder *Mistral (EU-Dienst)* (Vorgabe). Übertragen werden nur Kennzahlen (Summen, Anzahlen, Bezeichnungen), keine Personendaten. Mistral nutzt denselben `MISTRAL_API_KEY` wie die Texterkennung, als Modell `MISTRAL_TEXT_MODELL` (Vorgabe `mistral-small-latest`); ohne Schlüssel ist der Knopf ausgegraut und nennt den Grund. „lokal“ nutzt das Modell aus `KI_MODELL`. Den Entwurf schreibt der Dienst `hintergrund` (Warteschlange), weil ein lokales Modell auf der CPU Minuten braucht.

**Anderes Modell:** `KI_MODELL` in der `.env` ändern, `./fundus ki-modell` erneut aufrufen, `docker compose up -d hintergrund`. Größere Modelle brauchen mehr Speicher (`FUNDUS_MEM_KI`); Modelle unter der Llama- oder Gemma-Lizenz bitte meiden (Lizenzbedingungen, E-15). **Ausschalten:** Vereinsparameter aus oder `KI_URL` leer. Den Dienst ganz loswerden: `COMPOSE_PROFILES=ki` aus der `.env` nehmen und `docker compose rm -sf ki`; das Volume `kimodelle` mit dem Modell bleibt, bis man es löscht.

## 6b. Kontoumsätze direkt von der Bank abrufen (Bank-Container)

Statt die camt-Datei im Online-Banking herunterzuladen und unter Kassenbuch › Kontoumsätze hochzuladen, kann Fundus die Umsätze selbst abrufen lassen (Fachkonzept 10.7, 8.12.2026): zu festen Uhrzeiten und auf Knopfdruck („Umsätze abrufen“). Das übernimmt der Compose-Dienst `bank` mit **AqBanking** (GPL, Debian-Paket) über FinTS mit PIN und TAN. AqBanking bringt seine eigene Produktregistrierung bei der Deutschen Kreditwirtschaft mit; Fundus selbst ist nicht registriert und spricht nie mit der Bank.

**So greifen die Teile ineinander:**

| Teil | Aufgabe |
|---|---|
| Dienst `bank` (Image `ghcr.io/fundus-verein/fundus-bank`, Bauplan `docker/bank`, gebaut in der CI) | hält Zugang und PIN im eigenen Volume `bankdaten`, ruft auf Anforderung je Konto die Umsätze als camt ab und legt die Dateien in das Volume `bankabruf` |
| Volume `bankabruf` (in Fundus `storage/bankabruf`, im Bank-Container `/austausch`) | Austausch: `anforderung.json` (Fundus bittet um einen Abruf), `status.json` (Stand des Abrufs), `bank.lebt` (Herzschlag, alle 10 Sekunden), `eingang/` (camt-Dateien), `fehler/` (Dateien, die Fundus nicht lesen konnte) |
| `fundus:bankabruf` im Dienst `hintergrund` (jede Minute) | holt fertige Dateien ab und liest sie wie einen Upload ein (Dubletten erkennt Fundus an der Bankreferenz), fordert zu den Uhrzeiten aus dem Vereinsparameter „Bankabruf: Uhrzeiten“ einen Abruf an |
| Knopf „Umsätze abrufen“ (Kassenbuch › Kontoumsätze und Startseite, Kachel „Kontenstände“) | fordert ohne Rückfrage sofort an, zeigt den Fortschritt und das Ergebnis; nur mit dem Recht „Kassenbuch buchen“ |

Fundus hat keinen Zugriff auf Docker und keine Netzverbindung zum Bank-Container; beide lesen und schreiben nur Dateien im gemeinsamen Volume. Der Bank-Container hängt nur im Netz `bank` (hinaus ins Internet zur Bank, kein Weg zu Datenbank und Anwendung). Die PIN steht nur in `bankdaten` (Datei mit Rechten 600); das Nachrichtenprotokoll von AqBanking, das sie enthält, löscht der Container nach jedem Abruf.

**Einschalten.** In der `.env` nur das Profil (mit KI: `COMPOSE_PROFILES=ki,bank`):

```bash
COMPOSE_PROFILES=bank
```

Dann im Serverordner:

```bash
./fundus bank einrichten
```

Das holt das Image `ghcr.io/fundus-verein/fundus-bank` und fragt nach der **IBAN** eines Vereinskontos (daraus die Bankleitzahl), der **FinTS-Adresse** (Vorschlag aus der Bankenliste von AqBanking, Enter übernimmt ihn; sonst steht sie auf der Website der Bank), dem **Anmeldenamen** und der **PIN** des Online-Bankings. Nichts davon steht in der `.env`; alles bleibt im Volume `bankdaten`. Die PIN wird nicht angezeigt und nirgends sonst gespeichert. Das Skript meldet sich bei der Bank an, fragt das TAN-Verfahren ab (für pushTAN die angezeigte Nummer eintippen, bei Sparkassen meist 923) und holt die Kontenliste. Unterwegs kann die Bank eine Freigabe in der TAN-App verlangen. Am Ende zeigt es die Konten (Nummern gekürzt) und startet den Dienst `bank`. Danach in Fundus unter Kassenbuch › Kontoumsätze einmal **„Umsätze abrufen“** probieren.

**Abgerufen werden nur Konten, die in Fundus als Geldkonto mit IBAN stehen** (Kassenbuch › Geldkonten): Fundus nennt ihre IBANs in jeder Anforderung, der Container fragt andere Konten desselben Zugangs (etwa ein privates Girokonto) gar nicht erst ab. Fehlt das Geldkonto, ruft er für dieses Konto nichts ab. Konten, die keinen camt-Abruf erlauben (etwa Festgeld), überspringt der Container und merkt sich das.

**Uhrzeiten und Zeitraum:** Vereinsparameter „Bankabruf: Uhrzeiten“ (Vorgabe `06:30, 18:30`; leer = nur auf Knopfdruck) und „Bankabruf: Tage zurück“ (Vorgabe 14). Jeder Abruf holt den ganzen Zeitraum neu; schon eingelesene Umsätze erkennt Fundus wieder.

**TAN-Freigabe:** Den Umsatzabruf erlaubt die Bank meist ohne TAN. Alle 90 bis 180 Tage (je nach Bank) verlangt sie eine neue Freigabe; dann schickt sie eine Anfrage in die TAN-App (bei Sparkassen S-pushTAN), und die Seite Kontoumsätze zeigt „Bitte den Abruf in der TAN-App der Bank freigeben“. Am einfachsten dafür einmal auf den Knopf drücken und in der App freigeben. *Stand 8.12.2026 noch nicht mit echter Bank erprobt* (tritt erst nach Monaten auf).

**Prüfen, ob der Bank-Container läuft:** Steht er (kein Herzschlag seit 2 Minuten), erscheint im Echtbetrieb über jeder Seite ein roter Streifen, aber nur, solange Uhrzeiten eingetragen sind; ohne Uhrzeiten zeigt nur die Seite Kontoumsätze den Hinweis. Auf dem Server:

```bash
docker compose ps bank
```

```bash
docker compose logs --tail 50 bank
```

```bash
docker compose exec hintergrund php artisan fundus:bankabruf --jetzt
```

**Neue PIN oder anderer Zugang:** `./fundus bank einrichten` erneut aufrufen; es fragt, ob der alte Zugang gelöscht werden soll. **Update:** Das Image des Bank-Containers baut seit 13.12.2026 die CI, gleichzeitig mit dem Fundus-Image und mit denselben Tags (`main`, Versionsnummer, `sha-<commit>`). Darum holt ein einfaches `docker compose pull` es mit, und nach einem `docker system prune` lädt `docker compose up -d` es wieder (vorher baute der Server es selbst, danach fehlte es). `./fundus aktualisieren` holt es ebenfalls, solange `bank` in `COMPOSE_PROFILES` steht, und trägt bei einer festen Version in `FUNDUS_IMAGE` den passenden Tag als `FUNDUS_BANK_IMAGE` in die `.env` ein (ohne Eintrag gilt `:main`). Lässt sich das Bank-Image einmal nicht holen, starten die übrigen Dienste trotzdem; `./fundus bank` holt es später nach. Zugang und PIN liegen im Volume, nicht im Image, und bleiben bei jedem neuen Image erhalten. Speichergrenze `FUNDUS_MEM_BANK` (Vorgabe 256m; der Container braucht im Abruf rund 30 MB). **Ausschalten:** `bank` aus `COMPOSE_PROFILES` nehmen und `docker compose rm -sf bank`; zum Löschen des Zugangs samt PIN zusätzlich `docker volume rm fundus_bankdaten`.

**Umstieg einer Installation von vor dem 13.12.2026** (Image bisher auf dem Server gebaut, `fundus-bank:latest`): einmal `./fundus aktualisieren`. Das übernimmt die neue `compose.yaml`, holt `ghcr.io/fundus-verein/fundus-bank:main`, startet den Bank-Container damit neu und löscht das alte lokale Image `fundus-bank`. Die Einrichtung im Volume `bankdaten` bleibt; neu einrichten ist nicht nötig. Danach genügt auch `docker compose pull && docker compose up -d`.

**Sicherung:** Das Volume `bankdaten` gehört nicht in die Sicherung (dort steht die PIN); nach einer Wiederherstellung einfach neu einrichten. Die abgerufenen Umsätze und die camt-Dateien (als Dokument „Kontoauszug“) liegen in der Datenbank und der Ablage wie bei einem Upload.

## 7. E-Mail-Versand

Fundus verschickt Nachrichten über das SMTP des Vereinspostfachs (E-16) in Wellen über die Warteschlange (Dienst `hintergrund`, Job `App\Jobs\VersandWelle`). Größe der Welle, Pause und Versuche je E-Mail sind Vereinsparameter (`kommunikation.versand_*`). Der Zugang zum Mail-Server ist Betriebseinstellung in der `.env`:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp           # Port 587 mit STARTTLS; für Port 465 „smtps“
MAIL_HOST=smtp.example.org
MAIL_PORT=587
MAIL_USERNAME=verein@example.org
MAIL_PASSWORD=App-Kennwort   # nie committen
MAIL_FROM_ADDRESS=verein@example.org
MAIL_FROM_NAME="Förderverein …"
```

Mit `MAIL_MAILER=log` (Vorgabe) landen E-Mails nur im Log; so bleibt eine Test-VM ohne Versand. Von Hand anstoßen, z. B. nach einer Störung: `docker compose exec app php artisan fundus:nachrichten-versenden`. Für den Domain-Namen SPF, DKIM und DMARC beim Anbieter einrichten, sonst landen Rundmails im Spam.

**Datenbank auf einem anderen Rechner:** Im Compose-Betrieb liegt die Datenbank im internen Netz desselben Rechners (`DB_HOST=datenbank`); dort genügt die Vorgabe `DB_SSLMODE=prefer`. Steht sie auf einem anderen Rechner, `DB_SSLMODE=verify-full` mit dem Zertifikat des Servers eintragen. Sonst warnt die Verwaltung die Administration mit einem roten Band (Audit 20.11.2026, B-10).

## 7a. PDF-Werkzeuge (Poppler)

Scan-Stapel aufteilen (Fachkonzept 11.7) braucht `pdfinfo`, `pdftoppm`, `pdfseparate` und `pdfunite` aus dem Debian-Paket `poppler-utils`. Sie stecken im Image. Ohne Devcontainer: `apt install poppler-utils`. Vorschaubilder werden bei jedem Aufruf frisch gerechnet und nicht gespeichert; Arbeitsordner unter `/tmp` werden nach jedem Schritt gelöscht. Damit das Lesen in den 256 MB des Hintergrunddienstes bleibt, rastert Fundus eine Seite höchstens mit 3.600 Bildpunkten an der langen Seite (A4 mit 300 dpi passt hinein, größere Seiten bekommen weniger dpi) und verkleinert Fotos vorher auf dieselbe Größe. Seiten größer als 120 cm und Bilder über 36 Megapixel lehnt die Erkennung mit Meldung ab (`App\Dokumente\Stapel\Seitengroesse`).

TIFF-Dokumente (alte Scanner, Faxe) zeigt der Browser nicht an. Zum Ansehen wandelt Fundus sie mit `tiff2pdf` aus dem Debian-Paket `libtiff-tools` in ein PDF (mehrseitig bleibt mehrseitig); das steckt im Image. Ohne Devcontainer: `apt install libtiff-tools`. Das PDF wird nicht gespeichert, „Herunterladen“ liefert immer die TIFF. Fehlt das Programm, kommt die Datei wie früher nur als Download (Warnung im Log).

## 7b. Texterkennung (Tesseract)

Anträge und andere Vordrucke erkennt Fundus am Text (Fachkonzept 11.9): `tesseract` mit den deutschen Sprachdaten, Debian-Pakete `tesseract-ocr` und `tesseract-ocr-deu`. Beide stecken im Image. Ohne Devcontainer: `apt install tesseract-ocr tesseract-ocr-deu`. Das Programm läuft nur auf dem eigenen Server, die Seitenbilder gehen nirgends hin. Fehlt es, erkennt Fundus im Stapel nur leere Seiten (Verfahren „Leerseiten“ statt „Leerseiten + Text“, Warnung im Log); geteilt wird dann von Hand. Ausschalten ohne Deinstallieren: Vereinsparameter „Texterkennung beim Aufteilen“.

## 7c. Vereinspostfach abrufen (IMAP)

Fundus holt die Mails des Vereinspostfachs (E-16) per IMAP ab und legt sie im Dokumentenmanagement ab (Fachkonzept 11.6, Reiter Post & Dokumente › Eingang › E-Mails). Das macht der Dienst `hintergrund`: Sein Zeitplan (`php artisan schedule:work`) stellt alle fünf Minuten den Job `App\Jobs\PostfachAbrufen` in die Warteschlange, die derselbe Dienst abarbeitet (`php artisan queue:work`; `docker compose up -d` startet ihn mit). Der Zugang ist Betriebseinstellung in der `.env`:

```dotenv
POSTFACH_HOST=imap.example.org
POSTFACH_PORT=993
POSTFACH_VERSCHLUESSELUNG=ssl      # ssl (993), starttls (143); „keine“ nur für einen Test-Mailserver
POSTFACH_BENUTZER=verein@example.org
POSTFACH_KENNWORT=App-Kennwort     # App-Kennwort des Postfachs, nie das Hauptkennwort, nie committen
```

Ohne `POSTFACH_HOST` tut Fundus nichts und meldet keinen Fehler. Weitere Einstellungen mit Vorgabe (`config/postfach.php`): `POSTFACH_NAME` (Vorgabe `verein`), `POSTFACH_ORDNER_EINGANG` (`INBOX`), `POSTFACH_ORDNER_UEBERNOMMEN` (`uebernommen`, legt Fundus an), `POSTFACH_ZERTIFIKAT_PRUEFEN` (Vorgabe an) und `POSTFACH_HOECHSTGROESSE_MB` (Vorgabe 40; größere Mails bleiben im Eingang und der Lauf meldet sie), `POSTFACH_GESENDET_ABLEGEN` (Vorgabe an) und `POSTFACH_ORDNER_GESENDET` (leer: Fundus sucht den Ordner selbst), siehe unten. Nach einer Änderung der `.env` `docker compose up -d app hintergrund`.

**Kopie gesendeter Mails im Ordner „Gesendet“** (Fachkonzept 11.3, 21.11.2026): Beim Versand über SMTP legt der Mailserver keine Kopie im Postfach ab; im Webmailer fehlte die ausgehende Post. Darum stellt jede erfolgreich versendete Mail (auch Systemmails und Testmails) den Auftrag `App\Jobs\GesendeteMailAblegen` in die Warteschlange. Er legt genau die versendete Mail per IMAP `APPEND` als gelesen in den Gesendet-Ordner. Den Ordner sucht Fundus selbst: zuerst das Kennzeichen `\Sent` (RFC 6154), sonst einen üblichen Namen (`Sent`, `Gesendet`, `Gesendete Objekte`, `Sent Items`, auch unter `INBOX.`). Findet Fundus keinen, `POSTFACH_ORDNER_GESENDET` setzen (dieser Ordner wird bei Bedarf angelegt). Abschalten mit `POSTFACH_GESENDET_ABLEGEN=false`, etwa wenn der Anbieter die Kopie schon selbst ablegt (sonst liegt sie doppelt da). Die Ablage braucht `POSTFACH_HOST` und einen echten Mailer (nicht `log`/`array`). Scheitert sie, bleibt die Mail versendet; nur die Ablage versucht es über gut eine Stunde fünfmal und schreibt danach eine Zeile mit der Message-ID ins Log. Welchen Ordner Fundus nimmt, zeigt „Mail-Verbindung testen“ im Einrichtungsassistenten.

**Ausprobieren:** `docker compose exec app php artisan fundus:postfach-abrufen` ruft sofort ab und nennt das Ergebnis („3 neu, 0 schon bekannt, 0 fehlgeschlagen, 0 aufgeräumt“). Jede Mail liegt danach als Dokument vor, die Mail im Postfach im Ordner „übernommen“. Wie lange der Ordner „übernommen“ gefüllt bleibt, stellt der Verein unter Verwaltung › Einrichtung ein (Parameter „Übernommene Mails im Postfach aufbewahren“, Vorgabe 90 Tage, 0 = nie löschen).

**Fehler:** Scheitert ein Abruf (Kennwort geändert, Server nicht erreichbar), steht das in der Liste „E-Mails“ und im Log; nach drei Fehlschlägen in Folge zeigt die Liste eine Warnung. Eine einzelne Mail, die sich nicht übernehmen lässt (zu groß, beschädigt), bleibt im Eingang und hält die anderen nicht auf.

**Test und Entwicklung:** Gegen das echte Postfach nie testen. Mailpit (Test-Versand) kann kein IMAP, nur POP3. Für den Abruf eignet sich GreenMail (`docker run -p 3143:3143 -p 3025:3025 -e GREENMAIL_OPTS='-Dgreenmail.setup.test.all -Dgreenmail.hostname=0.0.0.0 -Dgreenmail.auth.disabled' greenmail/standalone`, dann `POSTFACH_HOST=127.0.0.1`, `POSTFACH_PORT=3143`, `POSTFACH_VERSCHLUESSELUNG=keine`; jeder Benutzer bekommt beim ersten Anmelden ein Postfach, Mails einliefern per SMTP auf Port 3025). Die Tests des IMAP-Treibers laufen mit `FUNDUS_TEST_IMAP_HOST=127.0.0.1`.

## 8. Briefe und Briefstapel (Typst)

Briefe setzt Fundus mit Typst als PDF/A-2b (E-14). Das Programm steckt im Image (`/usr/local/bin/typst`, Version 0.15.1, aus dem offiziellen Image mit Tag und Digest gepinnt); es braucht kein Netz und keine Schriften vom System (`--ignore-system-fonts`): Es setzt alles in der Hausschrift Inter, die Fundus in `resources/schriften/inter/` mitbringt (`--font-path`, SIL Open Font License, Herkunft und Prüfsumme in der `LIESMICH.md` dort), und nimmt für Prüfwerte seine eingebaute DejaVu Sans Mono. Die Vorlage liegt in `resources/typst/` (DIN 5008 Form B). Vor dem ersten echten Versand einmal einen Stapel drucken und mit einem Fensterumschlag DIN lang prüfen, ob das Anschriftfeld im Fenster sitzt.

Für Briefe einstellen (Verwaltung › Einrichtung, Bereich „Verein und Organisation“, je mit „gilt ab“): `verein.anschrift` (Rücksendeangabe über dem Anschriftfeld; ist „Name · Anschrift“ zu lang, eine kürzere Zeile in `verein.absenderzeile`), `verein.ort` (Ort in der Datumszeile) und für Briefkopf und Fußzeile Sitz, Telefon, E-Mail, Website, Registergericht und -nummer, Steuernummer, Hinweis zur Gemeinnützigkeit, Bankverbindung, Vertretungsberechtigte, Akzentfarbe und das Logo (PNG oder JPEG hochladen; es wird als Dokument abgelegt, nichts wird von einem fremden Server geladen). Angaben, die fehlen, lässt der Brief weg. Gläubiger-ID in der Fußzeile: Parameter `lastschrift.glaeubiger_id`. In der Entwicklung ohne Devcontainer zeigt `TYPST_PROGRAMM` in der `.env` auf ein anderes Typst-Programm. Ein Typst-Update nur zusammen mit einem Testlauf aller Vorlagen.

## 9. Läuft der Hintergrunddienst?

Steht der Dienst `hintergrund`, gehen keine E-Mails hinaus, Exporte und KI-Lesungen bleiben liegen und das Vereinspostfach wird nicht abgerufen. Seit 7.12.2026 zeigt die Verwaltung das selbst an: Im Echtbetrieb (`APP_ENV=production`) erscheint über jeder Seite ein roter Streifen, wenn sich der Zeitplan länger als 5 Minuten oder ein Arbeiter der Warteschlange länger als 20 Minuten nicht gemeldet hat (der längste Auftrag darf 15 Minuten laufen). Wer Benutzer verwalten darf, sieht dazu die Abhilfe, alle anderen die Bitte, die Administration zu informieren.

So funktioniert es, ohne Datenbank und ohne Zugriff auf Docker: `app` und `hintergrund` teilen sich das Volume `speicher`. Der Hintergrund berührt dort `betrieb/hintergrund.json` (jede Minute) und `betrieb/warteschlange-eilig.lebt` bzw. `warteschlange-eilig-default.lebt` (seine beiden Arbeiter); die Anwendung liest nur die Änderungszeit. Die Sicherung lässt den Ordner aus.

Abhilfe auf dem Server:

```bash
./fundus status
```

```bash
docker compose up -d hintergrund
```

```bash
docker compose logs --tail 100 hintergrund
```

Für die Überwachung von außen (etwa Uptime Kuma) taugen die Gesundheitsprüfung `/up` von `app` und der Zustand der Container; Fundus selbst schickt nichts nach draußen.

## Anhang: Frühere einmalige Umstellungen

Bis zur Fassung vom 3.12.2026 erledigte `aktualisieren.sh` bei älteren Installationen einige Umzüge selbst: Dienste `warteschlange` und `zeitplan` → `hintergrund` (18.11.2026), Eigentümer-Kennwörter von `.env` nach `.env.owner` und neuer `FUNDUS_SUCHWERT_KEY` (19.11.2026), Abbau des Adressdienstes Photon samt Netz `adressen` (30.11.2026). Seit dem 4.12.2026 tut es das nicht mehr; an seine Stelle trat `./fundus aktualisieren` (Abschnitt 3). Eine Installation, die noch vor dem 30.11.2026 steht, aktualisiert zuerst auf ein Image von vor dem 4.12.2026 und erst danach weiter.
