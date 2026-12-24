# Sicherung und Wiederherstellung

Umsetzung von E-13 ([entscheidungen.md](entscheidungen.md)) und Fachkonzept 18.2/18.6; Rahmen in den Projektunterlagen `technik/betrieb-sicherheit.md` 6 und 7. Für eine fachkundige Person, die den Betrieb übernimmt, und für den Vorstand (Abschnitt 2 und 5).

## 1. Überblick

| Was | Wie |
|---|---|
| Wann | täglich 02:30 (systemd-Timer), verpasste Läufe beim nächsten Start |
| Was | Datenbank (`pg_dump -Fc` als `fundus_sicherung`, nur lesend, E-06; ohne die Straßen des Adressverzeichnisses, die der Hintergrund jederzeit neu lädt, E-55), `.env` (mit `APP_KEY` und `FUNDUS_SUCHWERT_KEY`), `.env.owner` (Eigentümer-Kennwörter der Datenbank), `compose.yaml`, `compose.override.yaml`, Image-Kennung, alle Dateien des Dokumentenspeichers (ohne `betrieb/`, die Lebenszeichen des Hintergrunds); monatlich zusätzlich das Docker-Image |
| Verschlüsselung | `age` mit den **öffentlichen** Schlüsseln des Vereins. Der Server kann seine eigenen Sicherungen nicht lesen. Der private Schlüssel liegt nur auf Papier bei zwei Vorstandsmitgliedern |
| Generationen | 7 tägliche, 4 wöchentliche (Sonntag), 12 monatliche (1.); einstellbar |
| Dokumente | jede Datei einzeln unter ihrer SHA-256-Prüfsumme, nur einmal; die Liste Prüfsumme → Pfad steckt im verschlüsselten Tagesbündel. Was in keiner Liste mehr steht, geht nach 12 Monaten (gelöschte Personendaten höchstens ein Jahr in Sicherungen, 18.2) |
| Ziele (3-2-1) | 1. die VM selbst; 2. Proxmox Backup Server (VM-Abbild nachts, wahlweise zusätzlich direkt per `proxmox-backup-client`); 3. Cloud-Speicher des Vereins in der EU (`rclone sync`) |

Ordner im Serverordner (`/opt/fundus`):

```
sicherung/
  empfaenger.txt              öffentliche age-Schlüssel (age1…), einer je Zeile
  verschluesselt/             SICHERUNG_ZIEL, geht in die Cloud
    taeglich/fundus-2027-03-01.tar.age
    woechentlich/…  monatlich/…  monatlich/image-2027-03.tar.gz.age
    dokumente/<sha256>.age
  vor-update/                 Dumps vor Updates (./fundus aktualisieren): mit age verschlüsselt, sobald empfaenger.txt eingerichtet ist, nur lokal, Rechte 0600, letzte 3
```

Das Tagesbündel enthält: `datenbank.dump`, `env`, `compose.yaml`, ggf. `compose.override.yaml`, `version.txt` (Image, Image-ID, Digest, Zahl der Migrationen, letzte Migration), `migrationen.txt` (alle gelaufenen Migrationen in Reihenfolge), `dokumente.tsv`, `pruefsummen.sha256`.

**Migrationsstand:** Jede Sicherung hält fest, welche Migrationen in der gesicherten Datenbank gelaufen sind (19.11.2026). Der Stand steckt zwar auch im Dump (Tabelle `migrations`), aber die Rücksicherung braucht ihn **vor** dem Einspielen, um zu prüfen, ob das Image dazu passt (Abschnitt 5). Auch die Dumps vor Updates bekommen ihren Stand daneben (`vor-update/fundus-….dump.stand.txt`: Image und Migrationen).

## 2. Schlüssel einrichten (einmalig, mit dem Vorstand)

1. Auf einem Rechner **ohne Netz** (z. B. Live-USB) ein Schlüsselpaar erzeugen: `age-keygen -o verein.key`. Die Ausgabe nennt den öffentlichen Schlüssel (`age1…`).
2. Den privaten Schlüssel (Zeile `AGE-SECRET-KEY-…`) zweimal ausdrucken, als Text und als QR-Code (`qrencode -t PNG -o verein.png < verein.key`), dazu `APP_KEY` und `FUNDUS_SUCHWERT_KEY` aus der `.env`. Je ein versiegelter Umschlag an zwei Vorstandsmitglieder. Danach `shred -u verein.key verein.png`.
3. Den **öffentlichen** Schlüssel auf dem Server in `sicherung/empfaenger.txt` eintragen. Mehrere Zeilen sind möglich (z. B. ein eigenes Paar je Umschlag): Jeder einzelne private Schlüssel kann dann die Sicherung öffnen. Das Skript bricht ab, wenn in der Datei ein privater Schlüssel steht.

Schlüsselwechsel (betrieb-sicherheit.md 6.3): neues Paar wie oben, neue Zeile(n) in `empfaenger.txt`, alte entfernen. Alte Sicherungen bleiben mit dem alten Schlüssel lesbar, bis sie verfallen (höchstens 12 Monate); erst danach den alten Umschlag vernichten. Für `APP_KEY` und `FUNDUS_SUCHWERT_KEY` gibt es `docker compose run --rm migration php artisan fundus:neu-verschluesseln` ([datenmodell.md](datenmodell.md) › Verschlüsselte IBAN). **Wichtig:** Der Wechsel schreibt nur die Tabellen neu. Das Änderungsprotokoll ist unveränderlich und behält die Chiffren mit dem **alten** `APP_KEY` (jeder Lauf schreibt alte und neue Chiffre hinein). Der alte `APP_KEY` bleibt darum schutzbedürftig, solange es Protokolleinträge oder Sicherungen mit ihm gibt; seinen Umschlag nicht vernichten, sondern genauso verwahren wie den neuen (Sicherheitsprüfung 19.11.2026, M4).

## 3. Einrichten auf dem Server

Das Werkzeug `./fundus` liegt nach Installation oder Update im Serverordner und holt den Ablauf der Sicherung bei jedem Aufruf aus dem laufenden Image ([installation.md](installation.md), Abschnitt 3; bis 4.12.2026 lag dort ein eigenes `sichern.sh`). **Ein Befehl richtet alles ein**, als der Benutzer, dem der Serverordner gehört:

```bash
./fundus sichern einrichten
```

Er fragt nach, bevor er etwas installiert oder anlegt, und kann beliebig oft laufen (etwa für einen weiteren Schlüssel oder ein neues Cloud-Ziel):

1. holt das Fundus-Image (darin stecken `age` und `rclone`; auf dem Server muss außer Docker nichts installiert sein, seit 4.12.2026),
2. nimmt die öffentlichen Schlüssel (`age1…`) aus Abschnitt 2 entgegen, prüft sie mit `age` und weist einen privaten Schlüssel ab,
3. richtet auf Wunsch ein Cloud-Ziel ein: übernimmt es aus einer vorhandenen rclone-Konfiguration des Servers (`~/.config/rclone/rclone.conf`) oder legt es mit `rclone config` in einem kurzlebigen Container neu an, schreibt den Zugang als `RCLONE_CONFIG_<NAME>_…`-Zeilen in die `.env.owner`, prüft ihn mit einem Probeordner und trägt `SICHERUNG_RCLONE_ZIEL` in die `.env` ein,
4. legt den Timer für 02:30 mit dem richtigen Benutzer und Ordner an: bei rootless Docker als Benutzerdienst mit `loginctl enable-linger`, sonst als Systemdienst (sudo),
5. macht auf Wunsch die erste Sicherung.

Von Hand bleiben die Schlüsselzeremonie (Abschnitt 2), der PBS-Auftrag und der Wiederherstellungstest (Abschnitt 5). Die Einzelschritte zum Nachlesen oder für Sonderfälle folgen. Für den direkten Weg zum PBS zusätzlich `proxmox-backup-client` installieren; das ist das einzige Programm, das die Sicherung außer Docker auf dem Server braucht.

**`age` und `rclone` laufen im Image (seit 4.12.2026):** Das Skript startet für jeden Schritt einen kurzlebigen Container aus dem Fundus-Image (`docker run --rm`), zum Verschlüsseln ohne Netz (`--network none`), mit dem Benutzer des Serverordners (bei rootless Docker root im Container, das ist dort derselbe Benutzer). Den Klartext reicht es durch eine Röhre hinein, die verschlüsselten Dateien kommen auf demselben Weg heraus; der Sicherungsordner ist für `rclone` nur lesend eingebunden. Neue Dokumente verschlüsselt ein einziger Container in einem Durchgang. Vorher installierte `age` und `rclone` auf dem Server stören nicht und können bleiben oder weg (`sudo apt remove age rclone`), sobald der Cloud-Zugang übernommen ist.

**Cloud-Speicher:** Konto gehört dem Verein, Sitz und Rechenzentrum in der EU, und **Versionierung oder Snapshots, die der Zugang des Servers nicht löschen kann** (z. B. Storage Box mit Snapshots oder S3 mit Objektsperre; Schutz gegen Erpressungssoftware). Der Zugang des Servers darf nur schreiben.

**Wo der Zugang steht (seit 4.12.2026):** wie bei der Ablage (E-17, [ablage.md](ablage.md)) als rclone-Ziel aus Umgebungsvariablen, aber in der `.env.owner`, nicht in der `.env`: Die Anwendung soll den Zugang zu den Sicherungen nicht kennen. Die `.env.owner` steckt verschlüsselt in jedem Bündel; die Rücksicherung holt die Dokumente damit selbst. Beispiel für eine Nextcloud:

```bash
RCLONE_CONFIG_FUNDUS_CLOUD_TYPE=webdav
RCLONE_CONFIG_FUNDUS_CLOUD_URL=https://cloud.example.org/remote.php/dav/files/fundus-sicherung
RCLONE_CONFIG_FUNDUS_CLOUD_VENDOR=nextcloud
RCLONE_CONFIG_FUNDUS_CLOUD_USER=fundus-sicherung
RCLONE_CONFIG_FUNDUS_CLOUD_PASS=…   # mit „rclone obscure“ verschleiert; ./fundus sichern einrichten übernimmt das
```

rclone kennt solche Ziele nur unter einem Namen in Kleinbuchstaben mit Unterstrich (`fundus_cloud:`). Ein älteres `SICHERUNG_RCLONE_ZIEL=fundus-cloud:…` mit Bindestrich bleibt gültig; das Skript übersetzt den Namen. Steht ein Zugang noch nur in der rclone-Konfiguration des Servers (Einrichtung vor dem 4.12.2026), sichert das Skript weiter mit dem rclone des Servers und warnt bei jedem Lauf, bis `./fundus sichern einrichten` ihn übernommen hat.

Das Bündel des Tages lädt das Skript nach dem Abgleich immer noch einmal hoch: Manche WebDAV-Ziele speichern keine Änderungszeit, dann vergleicht rclone nur die Größe, und zwei Bündel desselben Tages sind oft gleich groß.

**`.env`** (alle Angaben wahlweise, Vorgaben in Klammern):

```bash
SICHERUNG_RCLONE_ZIEL=fundus-cloud:fundus-sicherung   # leer: keine Cloud (Warnung bei jedem Lauf)
# SICHERUNG_EMPFAENGER=./sicherung/empfaenger.txt
# SICHERUNG_ZIEL=./sicherung/verschluesselt
# SICHERUNG_TAEGLICH=7  SICHERUNG_WOECHENTLICH=4  SICHERUNG_MONATLICH=12
# SICHERUNG_IMAGE=ja                                  # Image monatlich mitsichern
# SICHERUNG_PBS_REPOSITORY=fundus@pbs@192.168.178.10:fundus   # direkt zum PBS, dazu PBS_PASSWORD, PBS_FINGERPRINT
# SICHERUNG_MELDEN_URL=https://…                      # Überwachung: Aufruf bei Erfolg, …/fail bei Fehler
```

**Timer:** Die Units schreibt `./fundus sichern einrichten` selbst (bei rootless Docker als Benutzer-Unit unter `~/.config/systemd/user/` samt `loginctl enable-linger`, sonst unter `/etc/systemd/system/`). Erster Lauf von Hand: `./fundus sichern`. Eine Unit von vor dem 4.12.2026 ruft noch `./sichern.sh` auf; das erste Update lässt dafür eine Brücke an dessen Stelle, bis `./fundus sichern einrichten` die Unit neu schreibt und die Brücke entfernt. Der PBS-Auftrag für das VM-Abbild sollte nach 03:30 liegen, damit er das frische Bündel mitnimmt.

**Überwachung:** Jeder Lauf trägt sich in Fundus ein (`php artisan fundus:sicherung-melden` im Container `app`, Tabelle `sicherung_lauf`). **Verwaltung › Sicherung** zeigt die letzte erfolgreiche Sicherung mit Größe, Dokumenten, Migrationsstand und Kopie außer Haus, die letzten Läufe mit Fehlermeldung und warnt, wenn die letzte erfolgreiche Sicherung älter als 36 Stunden ist, danach ein Lauf scheiterte oder ihr Migrationsstand nicht zur laufenden Anwendung passt (Update seit der letzten Sicherung). Sehen dürfen das Konten mit „Benutzer verwalten“ oder „Protokolle sehen“. Auslösen lässt sich eine Sicherung dort bewusst nicht: Die Anwendung bekommt keinen Zugriff auf Docker oder den Server. Läuft die Anwendung während der Sicherung nicht, steht der Lauf nur im Journal.

Zusätzlich meldet mit `SICHERUNG_MELDEN_URL` jeder Lauf Erfolg oder Fehler an eine Überwachung außerhalb, die bei ausbleibender Meldung Alarm schlägt (fällt auch dann auf, wenn der ganze Server steht). Sonst: `journalctl -u fundus-sicherung` und `systemctl list-timers`.

## 4. Was das Skript tut

1. Prüft Programme, Empfängerdatei (nur öffentliche Schlüssel), Generationen und ob die Datenbank läuft.
2. `pg_dump -Fc` als `fundus_sicherung` ohne die Daten von `adressverzeichnis_strasse_a`, `_b` und `adressverzeichnis_ladung` (gut 300 MB Kartendaten; nach dem Wiederherstellen lädt die nächste Nacht sie neu), dazu die Liste der gelaufenen Migrationen (`migrationen.txt`).
3. Kopiert `.env`, `.env.owner`, `compose.yaml`, `compose.override.yaml` und schreibt die Image-Kennung.
4. Liest den Dokumentenspeicher aus dem Container; neue Dateien werden einzeln verschlüsselt, bekannte nur als „noch gebraucht“ markiert.
5. Prüfsummen über das Bündel, packt und verschlüsselt es. Erst nach Erfolg bekommt die Datei ihren Namen (`.neu` → endgültig).
6. Generationen per festem Link (kein doppelter Platz), Aufräumen der ältesten, monatlich das Image.
7. PBS (wahlweise) und `rclone sync` in die Cloud (aus dem Image, Zugang aus `.env.owner`); bei Fehler Abbruch mit Meldung.
8. Meldet den Lauf an Fundus (Verwaltung › Sicherung), bei Erfolg mit Bündel, Größe, Dokumenten, Migrationsstand und Ziel außer Haus, bei einem Fehler mit der Meldung.

Klartext entsteht nur im Arbeitsordner `.arbeit` unter dem Sicherungsziel. Das Skript löscht ihn am Ende, bei einem Fehler und bei einem Abbruch von außen (Strg+C, `systemctl stop`); einen Rest nach Absturz oder Stromausfall löscht der nächste Lauf als Erstes. Bricht in einer Röhre (`tar | tar`, `tar | age`, `docker save | gzip | age`) die linke Seite ab, gilt der Lauf als gescheitert, auch wenn die rechte Seite einen halben Strom ohne Fehler verarbeitet hat (Sicherheitsprüfung 19.11.2026, N6).

## 5. Wiederherstellung und Wiederherstellungstest

Quartalsweise als gemeinsamer Termin (18.2), einmal im Jahr durch die Vertretung allein (18.6). Auf einer **leeren Test-VM**, auf der nur Docker installiert sein muss: `age` und `rclone` nimmt das Skript aus dem Fundus-Image (Vorgabe `ghcr.io/fundus-verein/fundus:main`, anders mit `FUNDUS_WERKZEUG_IMAGE`). Ein `age` oder `rclone` auf dem Rechner nimmt es, wenn vorhanden; `age` braucht es nur dann zwingend, wenn die Registry nicht erreichbar ist (dann ist die monatliche Image-Sicherung zu entschlüsseln).

Das Bündel kommt entweder als Datei (über die Weboberfläche der Cloud heruntergeladen) oder direkt aus der Cloud. Für den direkten Weg braucht das Skript den Zugang, bevor es die `.env.owner` aus dem Bündel kennt: die `RCLONE_CONFIG_…`-Zeilen aus der `.env.owner` des Servers bzw. vom Notfallblatt vorher exportieren (`export RCLONE_CONFIG_FUNDUS_CLOUD_TYPE=…` usw.). Die Dokumente holt es danach mit dem Zugang aus dem Bündel, alle in einem Durchgang.

```bash
mkdir fundus-test && cd fundus-test
docker pull ghcr.io/fundus-verein/fundus:main
docker run --rm --entrypoint cat ghcr.io/fundus-verein/fundus:main /app/scripts/betrieb/fundus > fundus
chmod 755 fundus
# Schlüssel aus dem Umschlag abtippen oder per QR-Code einlesen, NUR auf dieser VM:
nano verein.key
# Bündel als Datei (aus der Weboberfläche der Cloud heruntergeladen) …
./fundus wiederherstellen fundus-2027-03-01.tar.age verein.key fundus-cloud:fundus-sicherung
# … oder direkt aus der Cloud, mit den exportierten RCLONE_CONFIG_…-Zeilen (siehe oben)
./fundus wiederherstellen fundus-cloud:fundus-sicherung/taeglich/fundus-2027-03-01.tar.age verein.key
```

Liegt das Bündel als Datei vor, nennt das dritte Argument den Sicherungsordner mit den Dokumenten (lokal oder in der Cloud); die Dokumente holt das Skript mit dem Zugang aus dem Bündel.

**Echtheit des Bündels:** Die Bündel sind verschlüsselt, aber nicht signiert. Wer den öffentlichen Schlüssel kennt und in den Cloud-Speicher schreiben kann, könnte ein eigenes Bündel ablegen. Darum schreibt die Sicherung die Prüfsumme jedes Bündels in `sicherung-pruefsummen.txt` im Serverordner (nicht in die Cloud), und die Rücksicherung zeigt die Prüfsumme des geholten Bündels an. Mit `BUENDEL_PRUEFSUMME=<Wert aus der Liste> ./fundus wiederherstellen …` bricht das Skript bei einer Abweichung selbst ab. Außerdem übernimmt es aus dem Bündel nur gewöhnliche Dateien, Dokumentpfade nur unterhalb des Speichers und als Image nur `ghcr.io/fundus-verein/fundus` (Sicherheitsprüfung 19.11.2026, N7). Die Liste gehört mit in den Umschlag beim Vorstand, wenn der Server selbst verloren sein kann.

Ist die Registry nicht erreichbar (z. B. GitHub-Konto weg), lädt das Skript das jüngste Image aus `monatlich/` der Sicherung.

**Migrationsstand prüfen:** Bevor etwas eingespielt wird, vergleicht das Skript `migrationen.txt` der Sicherung mit den Migrationen im Image:

- Kennt das Image eine Migration der Sicherung nicht, ist die Sicherung neuer als die Anwendung (etwa weil nur ein älteres Monats-Image greifbar war). Das Skript bricht ab und nennt die fehlenden Migrationen. Abhilfe: ein passendes oder neueres Image angeben, `FUNDUS_IMAGE_ZIEL=ghcr.io/fundus-verein/fundus@sha256:… ./fundus wiederherstellen …`.
- Hat das Image mehr Migrationen, holt der Start sie nach (Dienst `migration`). So lässt sich eine Sicherung mit `FUNDUS_IMAGE_ZIEL=ghcr.io/fundus-verein/fundus:main` auch gleich in die aktuelle Version zurückspielen.
- Nach dem Start prüft das Skript, dass keine Migration mehr offen ist.

Sicherungen von vor dem 19.11.2026 haben noch keine `migrationen.txt`; dann entfällt die Prüfung mit einem Hinweis.

Dann entschlüsselt es, prüft die Prüfsummen, legt `.env` und `compose.yaml` an, startet eine leere Datenbank, spielt den Dump ein (`pg_restore --clean`, mit Eigentümern und Rechten), legt die Dokumente zurück (jede gegen ihre Prüfsumme geprüft), startet Fundus und prüft:

- `fundus:protokoll-pruefen`: Prüfkette des Änderungsprotokolls ohne Abweichung,
- `fundus:neu-verschluesseln --trocken`: jede verschlüsselte IBAN und jedes Zwei-Faktor-Geheimnis lässt sich mit den Schlüsseln aus der Sicherung lesen.

Danach von Hand (betrieb-sicherheit.md 7.4): letzten Prüfwert mit der Prüfwert-Mail des Vortags vergleichen, Zählwerte (Mitglieder, Buchungen, Dokumente) mit dem Original, ein Stichproben-Dokument öffnen, Löschliste seit dem Sicherungszeitpunkt erneut ausführen, Ergebnis festhalten, `shred -u verein.key`, Test-VM löschen.

Im **Notfall** ist der Weg derselbe auf der neuen Fundus-VM; danach Reverse Proxy und DNS umstellen.

## 6. Was nicht in diese Sicherung gehört

- Die Dumps vor Updates (`sicherung/vor-update/`, daneben je eine `….stand.txt` mit Image und Migrationsstand): kurzlebig, für das Zurückgehen nach einem missglückten Update, liegen nur in der verschlüsselten VM und gehen nie in die Cloud. Sie sind nur für den Eigentümer lesbar (Ordner 0700, Dateien 0600), es bleiben die letzten drei, und sobald `empfaenger.txt` eingerichtet ist, sind sie mit denselben öffentlichen Schlüsseln verschlüsselt wie die tägliche Sicherung (Sicherheitsprüfung 19.11.2026, M6). Zurückspielen geht nur in das Image aus der `.stand.txt` (`FUNDUS_IMAGE` in der `.env` zurücksetzen) und braucht dann den privaten Schlüssel aus dem Umschlag: `age -d -i verein.key sicherung/vor-update/fundus-….dump.age | docker compose exec -T datenbank pg_restore -U postgres -d fundus --clean --if-exists`.
- Der lesbare Vereins-Export und die Dokumentablage in der Nextcloud (E-17, [ablage.md](ablage.md)) sind ein eigener Weg und ersetzen diese Sicherung nicht: Sie sind Klartext, nicht wiederherstellbar und nur zum Lesen ohne Fundus gedacht. Ihr Stand steht auf derselben Seite **Verwaltung › Sicherung** unter „Externe Ablage“.
- Das Postfach liegt beim Anbieter; Fundus sichert nur, was es abgeholt und abgelegt hat.
