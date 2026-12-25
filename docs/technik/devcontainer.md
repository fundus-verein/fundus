# Devcontainer: Fundus in GitHub Codespaces ausprobieren

Der Devcontainer (`.devcontainer/`) startet eine vollständige Fundus-Instanz mit PostgreSQL 18 und Demo-Daten. Er ist für zwei Zwecke gedacht:

- **Ausprobieren** im Browser, ohne etwas zu installieren (GitHub Codespaces);
- **Entwickeln und Testen**, mit Claude Code im Codespace oder lokal in VS Code („Dev Containers“).

> Nur für Tests. Die Kennwörter sind feste Testwerte, die Daten sind erfunden. Nie echte Mitgliedsdaten in einen Codespace laden: Er läuft auf Servern von GitHub (Microsoft), nicht auf der Vereins-VM.

## Starten

1. Auf GitHub im Repository: **Code › Codespaces › Create codespace** auf dem gewünschten Zweig.
2. Beim ersten Start läuft die Einrichtung (`.devcontainer/einrichten.sh`, einige Minuten):
   - Composer- und npm-Pakete, Oberfläche bauen,
   - `.env` mit Testkennwörtern, `APP_KEY`, Suchwert-Schlüssel für die IBAN (`FUNDUS_SUCHWERT_KEY`, E-08) und der Adresse des Codespaces,
   - Datenbank: Rollen und Schema (wie in Produktion), Migrationen, Plattform-Kataloge,
   - Demo-Daten (`database/seeders/DemoDatenSeeder.php`),
   - eine leere Testdatenbank `fundus_test` mit `.env.testing`, damit `php artisan test` nicht über die Demo-Daten stolpert.
3. Danach startet der Webserver auf **Port 8000** (`.devcontainer/starten.sh`). Vorher bringt `starten.sh` die Datenbank auf den Stand des Codes (`.devcontainer/datenbank-aktualisieren.sh`: Migrationen, Kataloge, fehlende Demo-Daten, auch für `fundus_test`).

### Woran man sieht, dass Fundus fertig ist

- **Terminal:** Solange der Aufbau läuft, zeigt VS Code im Terminal „Codespaces“ bzw. „Configuring codespace“ die Ausgabe der Einrichtung. Fertig ist es, wenn dort ein Kasten mit **„Fundus ist bereit.“** und der Anmeldeadresse steht. Den Text erzeugt `starten.sh` erst, wenn die Anmeldeseite fehlerfrei antwortet (also auch die Datenbank erreichbar ist). Ist das Terminal schon zu: Befehlspalette (F1) › „Codespaces: View Creation Log“.
- **Ports:** Im Reiter „Ports“ steht Port 8000 („Fundus“) mit einer Adresse. Auf die Weltkugel klicken und `/verwaltung` anhängen. Codespaces meldet sich außerdem unten rechts mit „Your application running on port 8000 is available“.
- **Nachprüfen:** `curl -fs -o /dev/null localhost:8000/verwaltung/login && echo läuft` im Terminal. Oder einfach `bash .devcontainer/starten.sh` noch einmal ausführen: Das zieht neue Migrationen nach, startet den Webserver neu und zeigt den Kasten wieder. **Nach jedem `git pull` oder Zweigwechsel** genau das tun, sonst fehlen neue Tabellen.

Erscheint stattdessen „Fundus ist NICHT bereit“, stehen darunter der HTTP-Status, ob die Datenbank erreichbar ist, und der letzte Fehler aus `storage/logs/laravel.log`.

Die Weiterleitung ist **privat**: Nur wer am Codespace angemeldet ist, sieht die Seite.

## Zugangsdaten (Demo)

Anmelden mit **Kurzname** und **Kennwort = Kurzname**, ohne zweiten Faktor:

| Kurzname / Kennwort | Konto | Rollen | Wozu |
|---|---|---|---|
| `admin` | `admin@demo.fundus.test` | Administrator | Benutzer anlegen, Rollen beantragen, Einrichtung |
| `vorsitz` | `vorsitz@demo.fundus.test` | Vorsitz | Rollen freigeben, Anmeldeprotokoll |
| `kasse` | `kasse@demo.fundus.test` | Kasse, Vorstandsmitglied | Finanzrechte, Abstimmen |
| `schrift` | `schrift@demo.fundus.test` | Schriftführung | |
| `pruefung` | `pruefung@demo.fundus.test` | keine (Kassenprüfung beantragt, wartet auf Freigabe) | kommt erst nach der Freigabe hinein |

**Normalbetrieb statt Einrichtung:** Die Demo-Daten legen die Einrichtung vom Administrator vor und lassen sie vom Vorsitz abnehmen (E-38, Verwaltung › Abnahme), damit die Freigaben der Demo wie im Normalbetrieb gelten. Die Demo-Daten erzählen dabei ihre Vorgeschichte mit Daten in der Vergangenheit; die Pflicht, rückwirkende Änderungen zu begründen (Fachkonzept 3.8), ist beim Anlegen der Demo ausgesetzt (`Rueckwirkung::ohnePruefung`), sonst nirgends. Ein echter Server beginnt dagegen „in Einrichtung“ (siehe [installation.md](installation.md)).

Jedes Demo-Konto gehört zu einer eigenen Demo-Person (Partner mit dem Namen des Kontos), weil jedes Konto zu einer Person gehört. Abstimmen kann ein Konto erst, wenn seine Person ein Amt mit Stimmrecht hat; die Demo-Personen haben keins.

**Vereinfachte Anmeldung:** Das macht `AUTH_DEMO_ANMELDUNG=true` in der `.env` (setzt `einrichten.sh`, siehe `app/Zugang/DemoAnmeldung.php`): Ein Kurzname ohne `@` wird zu `<kurzname>@demo.fundus.test`, und die Zwei-Faktor-Pflicht (Fachkonzept 17.5) ist abgeschaltet, auch für Konten, die schon einen zweiten Faktor haben. Er wirkt nur zusammen mit der Container-Variable `FUNDUS_DEVCONTAINER` (setzt `.devcontainer/compose.yaml`, nicht die `.env`) und nie in Produktion. Damit `php artisan serve` die Variable an den eigentlichen Server weitergibt, steht sie in `ServeCommand::$passthroughVariables` (`AppServiceProvider`); ohne das zeigt die Anmeldung wieder das E-Mail-Feld. Der CI-Workflow prüft deshalb, dass die Anmeldeseite „Kurzname“ zeigt. Wer den zweiten Faktor im Devcontainer ausprobieren will, setzt `AUTH_DEMO_ANMELDUNG=false`.

**Tabellennamen in den Demo-Daten:** Der Demo-Seeder schreibt in die einheitlich benannten Tabellen (E-46, zum Beispiel `rolle_zuweisung` statt `rollenzuweisung`, `dokument_version` statt `dokumentversion`). Wer die Demo-Datenbank mit einem Werkzeug wie DBeaver oder pgAdmin ansieht, findet an jeder Tabelle einen Kommentar „Bereich: Zweck“. Ältere Namen löst `protokoll_tabellenname` auf (siehe [datenmodell.md](datenmodell.md) › Einheitliche Tabellennamen).

**Kennwörter zurücksetzen** (falls im Test geändert): `php artisan db:seed --class=DemoDatenSeeder` setzt bei vorhandenen Konten alle Kennwörter wieder auf den Kurznamen.

Die Demo-Konten entstehen mit Vorgang im Änderungsprotokoll („Demo: Konto anlegen“, Quelle Konsole), wie jede andere Änderung (Kontextpflicht, E-52).

**Vier-Augen ausprobieren:** Als `admin@…` eine Rolle beantragen, abmelden, als `vorsitz@…` im Reiter Verwaltung › Rollen freigeben.

**Demo-Partner:** Im Bereich Mitglieder › Partner stehen fünf erfundene Partner, einige mit Geschichte (Heirat, Umzug, angekündigter Umzug in der Zukunft). Mit dem Stichtag oben rechts sieht man, wie die Liste an einem anderen Tag aussah. Wer Mitglied wird, hat ein Geburtsdatum: Ab Werk gilt das Mindestalter 18, und Fundus nimmt ohne Geburtsdatum niemanden auf. In einen bestehenden Codespace kommen sie nach `git pull` mit `php artisan migrate --database=pgsql_owner` und `php artisan db:seed --class=DemoDatenSeeder` (legt sie an, wenn es noch keine gibt).

**Demo-Kassenbuch:** Im Bereich Finanzen stehen fünf erfundene Umsätze aus 2027 (Startwerte aus dem Muster). Zwei sind gebucht (Kontoführung, Kuchenverkauf). Offen zum Ausprobieren sind ein Mitgliedsbeitrag (als `kasse` „Buchen“ und die Kategorie wählen) und eine Bareinzahlung (beide Umsätze markieren, „Als Geldtransfer buchen“). Ein bestehender Codespace bekommt sie wie die Partner mit `php artisan db:seed --class=DemoDatenSeeder`, wenn es noch keine Umsätze gibt.

**Demo-Kontoauszug:** Das Demo-Girokonto hat eine erfundene IBAN. Die Datei `resources/muster/kontoauszug-demo-maerz-2027.xml` (camt.053, März 2027, fünf Posten: Beitrag, Sammelgutschrift, Rücklastschrift, Spende ohne Bankreferenz, Kontoführung) lässt sich als `kasse` unter Kassenbuch › Kontoumsätze › „Kontoauszug einlesen“ hochladen. Die Vorschau zeigt die neuen Umsätze; ein zweites Einlesen derselben Datei legt nichts doppelt an. `datenbank-aktualisieren.sh` trägt die IBAN nach, wenn sie fehlt.

**Demo-Mitglieder:** Unter Mitglieder › Mitglieder stehen sechs Mitgliedschaften mit den Arten „Mitglied“ und „Ehrenmitglied“: aktiv, ruhend, beantragt, eine laufende Kündigung (Dr. Jonas Brenner) und Karl Altmann mit Austritt 2021 und Wiedereintritt 2025 (zwei Mitgliedschaften). `datenbank-aktualisieren.sh` legt sie an, wenn es noch keine gibt. Die Kündigungsfrist steht wie beim Beispielverein auf „ohne Frist zum Ende des Geschäftsjahres“; die Schnellaktion „Kündigen zum GJ-Ende“ lässt sich damit bei jedem aktiven Mitglied ausprobieren.

**Demo-Bankverbindungen:** Dr. Jonas Brenner (mit Kontowechsel 2024) und Karl Altmann haben eine Bankverbindung mit bekannten Beispiel-IBANs. Sichtbar in der Partneransicht nur für Rollen mit „Bankdaten sehen“ (`kasse`, nicht `schrift`). `datenbank-aktualisieren.sh` legt sie an, wenn es noch keine gibt.

**Demo-SEPA-Mandate:** Brenner hat ein aus dem Altsystem übernommenes Mandat `ALT-0042` (gilt nach dem Kontowechsel 2024 weiter), Altmann ein Mandat `MANDAT-000001`, das seit 01.10.2026 nach einer Rücklastschrift gesperrt ist. Ebenfalls nur mit „Bankdaten sehen“ sichtbar; `datenbank-aktualisieren.sh` legt sie an, wenn es noch keine gibt.

**Demo-Dokumente:** Unter Post & Dokumente › Eingang und Ablage stehen drei erfundene PDFs: eine klassifizierte Rechnung der Bäckerei Krause, eine gescannte Quittung vom Getränkemarkt (Sichtkontrolle noch offen, als `kasse` „Sichtkontrolle“ ausprobieren) und ein gescannter „Brief ohne Zuordnung“ mit Bezug zu Weber-Schmidt, der noch eingeordnet werden will („Klassifizieren“). Wer was sieht, hängt an der Dokumentklasse: `admin` sieht keine Dokumente, `kasse` alle drei. `datenbank-aktualisieren.sh` legt sie an, wenn es noch keine gibt.

**Demo-Belege:** Unter Kassenbuch › Belege stehen drei Belege. Der Kontoauszug Januar hängt an der Buchung „Kontoführung Januar“; als `kasse` lässt sie sich im Kassenbuch festschreiben. Der Eigenbeleg zum Kuchenverkauf hat `kasse` angelegt, darum bestätigt ihn `vorsitz` (Vier-Augen); vorher zeigt das Kassenbuch „Beleg fehlt“. Die Rechnung der Bäckerei Krause ist ein Beleg ohne Buchung, zum Ausprobieren von „Beleg zuordnen“ und „Bezahlen“ (GiroCode): Sie trägt Rechnungsnummer, Zahlungsreferenz und eine erfundene IBAN, die sonst nirgends vorkommt, darum zeigt der Code die Warnung „Erste Zahlung an diese IBAN“. `datenbank-aktualisieren.sh` legt sie an, wenn es noch keine Belege gibt.

**Demo-Beitragssätze:** Unter Beiträge & Lastschrift › Beitragssätze steht für die Mitgliedsart „Mitglied“ ein Jahresbeitrag mit 10,22 € Mindestbeitrag und 24,00 € Vorschlag. `vorsitz` hat ihn beantragt und `admin` umgesetzt (Vier-Augen wie bei finanziellen Parametern). Einen eigenen Antrag kann man als `vorsitz` stellen und als `admin` umsetzen oder ablehnen. `datenbank-aktualisieren.sh` legt den Satz an, wenn es noch keinen gibt.

**Demo-Beiträge:** Unter Beiträge & Lastschrift › Vereinbarungen & Mandate hat jedes Demo-Mitglied eine Beitragsvereinbarung ab 2026 (Beitragsmodell „frei“ wie beim Beispielverein): Brenner 36 € per Lastschrift, Yıldız 12 € per Überweisung, Altmann 24 €, Weber-Schmidt beitragsfrei als Ehrenmitglied. Die beantragte Mitgliedschaft der Bäckerei Krause zeigt „keine Vereinbarung“, zum Ausprobieren von „Vereinbaren“ als `schrift`. `datenbank-aktualisieren.sh` legt sie an, wenn es noch keine gibt.

**Demo-Vorstand:** Unter Vorstand & Anträge stehen Vorstand, Mitgliederversammlung und Kassenprüfung mit ihren Ämtern. Die Wahl vom 10.03.2024 (Beschluss M-2024-001) hat Anna Weber-Schmidt (Vorsitz), Dr. Jonas Brenner (Kasse) und Mia Yıldız (Beisitz) für zwei Jahre gewählt; seit März 2026 sind Vorsitz und Beisitz „im Amt bis zur Neuwahl“. Die Kasse wurde am 18.04.2026 neu gewählt (M-2026-001): Mit Karl Altmanns Annahme am 20.04.2026 scheidet Brenner aus, und Altmanns Checkliste steht unter „Nach der Wahl“ offen. Mit dem Stichtag (z. B. 15.03.2025) sieht man den Vorstand von damals. Pflegen dürfen `vorsitz` und `schrift`. `datenbank-aktualisieren.sh` legt den Vorstand an, wenn es noch keine Gremien gibt. Unter Beschlüsse zeigt die Entscheidungsdatenbank eine Beschlusskette: Die Fahrtkostenregel V-2026-001 (0,30 €/km) wird durch V-2026-003 ab 01.01.2027 geändert (0,35 €/km), der Filter „Gültige Regelungen heute“ wechselt damit zum Jahreswechsel; V-2026-002 (Förderung Schulgarten, 1.500 €) wartet unter „Umsetzung offen“ auf „Erledigt“. Unter Anträge stehen drei Förderanträge: A-2026-001 der Grundschule (Leseecke) wartet mit offener Rückfrage in der Beratung, A-2026-002 einer Elterninitiative (Nichtmitglied) ist frisch eingegangen, A-2026-003 (Zirkusprojektwoche) ist mit Beschluss V-2026-004 teilbewilligt und die Zusage versandt. Die Grundschule hat dafür eine Bankverbindung des Schulträgers mit einer Beispiel-IBAN, damit sich eine Förder-Auszahlung über die Überweisungsdatei ausprobieren lässt (nur mit „Bankdaten sehen“ sichtbar). Bearbeiten dürfen `vorsitz` und `schrift`.

**Mehr Daten für das Handbuch:** `bash scripts/handbuch/daten-aufsetzen.sh` setzt die Datenbank neu auf und spielt zusätzlich zu den Demo-Daten die Handbuch-Daten ein (`database/seeders/HandbuchDatenSeeder.php`: 20 weitere Mitglieder, Beitragslauf, Veranstaltungen, Inventar, eingeladene Mitgliederversammlung, Portalzugang, Vereinslogo, die Satzung als fester Anhang der Begrüßung; das Beispiel-PDF dafür baut `DemoDatenSeeder::pdf`). Damit entstehen die Screenshots in [docs/handbuch/](../handbuch/README.md); Anleitung in [docs/handbuch/screenshots.md](../handbuch/screenshots.md). Achtung: löscht alle bisherigen Daten im Codespace.

**E-Mails** (z. B. „Kennwort vergessen“, Link für neue Konten) werden nicht verschickt, sondern stehen in `storage/logs/laravel.log`.

## Claude Code

Claude Code ist doppelt installiert: als Kommandozeile `claude` im Terminal und als Erweiterung in VS Code (Seitenleiste). Beim ersten Aufruf meldet man sich an, entweder über den angezeigten Link mit dem eigenen Claude-Konto oder mit einem API-Schlüssel. Den Schlüssel als Codespaces-Secret `ANTHROPIC_API_KEY` hinterlegen (GitHub › Settings › Codespaces › Secrets, für dieses Repository freigeben), nie in `.env` oder ins Repository.

Claude sieht im Codespace dasselbe wie man selbst: den Code, die Demo-Datenbank und das Terminal. Für echte Vereinsdaten gilt deshalb dasselbe wie oben: Sie gehören nicht in einen Codespace.

GitHub Copilot ist nicht vorinstalliert. Wer ihn zusätzlich möchte, installiert ihn im Codespace mit einem Klick aus dem Erweiterungen-Reiter. Er bleibt dann nur in diesem Codespace.

## Debuggen mit Xdebug

Xdebug ist im Image, verbindet sich aber nur auf Anforderung (`xdebug.start_with_request=trigger`), sonst meldet jeder `artisan`-Aufruf „Could not connect to debugging client“. Zum Debuggen in VS Code „Listen for Xdebug“ starten und dann `XDEBUG_TRIGGER=1 php artisan …` ausführen bzw. im Browser `?XDEBUG_TRIGGER=1` an die Adresse hängen.

## Datenbank ansehen

`psql` (Version 18) verbindet sich ohne weitere Angaben als **`fundus_sicherung`**. Diese Rolle darf nur lesen, so kann beim Herumschauen nichts kaputtgehen. Das Schema `fundus` ist schon eingestellt:

```bash
psql -c 'select name, email from users'
psql -U fundus_owner        # mit Schreib- und DDL-Rechten, nur wenn nötig
```

Die Kennwörter (feste Testwerte) stehen in `~/.pgpass`, die Voreinstellungen in `.devcontainer/compose.yaml` (`PGHOST`, `PGDATABASE`, `PGUSER`) und `~/.psqlrc`. Die Rollen legt im Devcontainer beim ersten Start der Datenbank `docker/postgres/10-rollen.sh` an; die Kennwörter dafür heißen dort wie in der `.env` der Anwendung (`DB_OWNER_PASSWORD`, `DB_PASSWORD`, `DB_SICHERUNG_PASSWORD`, seit 4.12.2026; vorher mit Vorsilbe `FUNDUS_`). Ein Server braucht das Skript nicht mehr: Dort legt der Dienst `migration` die Rollen an ([installation.md](installation.md)).

In VS Code zeigt der Seitenbereich **SQLTools** dieselbe Datenbank mit derselben Leserolle („Fundus (nur lesen)“). Tabellen lassen sich dort durchblättern und Abfragen ausführen.

## Erweiterungen

| Erweiterung | Wozu |
|---|---|
| Claude Code (`anthropic.claude-code`) | KI-Assistent im Editor; die Kommandozeile kommt als Dev-Container-Feature dazu |
| PHP Intelephense | Autovervollständigung, Sprung zur Definition, Fehler beim Tippen |
| Laravel (`laravel.vscode-laravel`) | kennt Routen, Konfiguration, Views und `.env`-Schlüssel |
| PHPStan | zeigt die Befunde der statischen Analyse direkt im Editor (dieselbe `phpstan.neon` wie die CI) |
| Laravel Pint | formatiert PHP mit „Dokument formatieren“ genau so, wie `composer pruefen` es verlangt |
| Blade Formatter | formatiert Blade-Vorlagen |
| SQLTools mit PostgreSQL-Treiber | Datenbank im Editor ansehen, Verbindung ist vorkonfiguriert (nur lesen) |
| EditorConfig | hält Einrückung und Zeilenenden nach `.editorconfig` ein |
| markdownlint | prüft die Doku in `docs/` beim Schreiben |
| GitLens | wer hat welche Zeile wann und warum geändert |

Bewusst nicht dabei ist eine Docker-Erweiterung. Im Arbeitsplatz-Container gibt es keinen Docker-Daemon, und die beiden Dienste startet Codespaces selbst.

## Nützliche Befehle im Terminal des Codespaces

```bash
php artisan test                                   # alle Tests (gegen die leere Testdatenbank fundus_test)
# parallel und schneller: einmal Testdatenbanken fundus_test_test_1 … _4 anlegen, dann
#   PGHOST=datenbank PGUSER=postgres PGPASSWORD=postgres DB_DATABASE=fundus_test bash scripts/testdatenbanken-parallel.sh 4
#   php artisan test --parallel --without-databases --processes=4
composer pruefen                                   # alles, was die CI prüft
bash .devcontainer/starten.sh                      # nach git pull: Datenbank aktualisieren, Webserver neu starten (Log: storage/logs/server.log)
php artisan fundus:export kassenbuch --jahr=2027   # Kassenbuch-Vorlage erzeugen
```

Datenbank komplett neu (löscht alles, danach wieder Demo-Daten):

```bash
set -a; . ./.env; set +a
PGHOST=datenbank PGUSER=postgres PGPASSWORD=postgres bash scripts/datenbank-neu-aufsetzen.sh
php artisan db:seed --class=DemoDatenSeeder
```

## Aufbau

| Datei | Inhalt |
|---|---|
| `.devcontainer/devcontainer.json` | Einstiegspunkt für Codespaces und VS Code: Dienste, Port 8000, Einrichtungsskripte, Claude Code, Erweiterungen, SQLTools-Verbindung |
| `.devcontainer/compose.yaml` | zwei Dienste: `arbeitsplatz` (PHP 8.4, Node 26, Composer) und `datenbank` (PostgreSQL 18, Rollen per `docker/postgres/`) |
| `.devcontainer/Dockerfile` | Arbeitsplatz-Image mit denselben PHP-Erweiterungen wie das Produktions-Image, psql 18, poppler-utils (PDF-Seiten für „Stapel aufteilen“, 11.7), tesseract-ocr mit Deutsch (Texterkennung, 11.9), zstd (Adressverzeichnis laden, 18.7), libtiff-tools (TIFF beim Ansehen als PDF, 11.7), qpdf (geschützte PDF-Dateien, 11.7), DejaVu-Schrift (Testseiten) und Typst (dieselbe gepinnte Version wie im Produktions-Image, für Briefstapel und Brief-Vorschau, E-14) |
| `.devcontainer/einrichten.sh` | einmalige Einrichtung (darf mehrfach laufen) |
| `.devcontainer/starten.sh` | bei jedem Start: Datenbank aktualisieren, Webserver starten |
| `.devcontainer/datenbank-aktualisieren.sh` | Migrationen, Kataloge und Demo-Daten nachziehen (wiederholbar) |
| `database/seeders/DemoDatenSeeder.php` | Demo-Daten über dieselben Dienste wie die Oberfläche; verweigert sich in Produktion |

Unterschiede zur Produktion: `php artisan serve` statt FrankenPHP, `APP_ENV=local`, E-Mails ins Log, feste Testkennwörter, Anmeldung ohne zweiten Faktor mit Kurznamen (`AUTH_DEMO_ANMELDUNG=true`). `TRUSTED_PROXIES=*`, weil Codespaces die Seite über einen HTTPS-Proxy ausliefert.

Die CI prüft den Devcontainer bei jeder Änderung daran: Workflow `.github/workflows/devcontainer.yml` baut ihn wie Codespaces, führt die Einrichtung aus, ruft die Anmeldeseite ab und prüft, dass `psql` nur lesend verbindet und `claude` installiert ist.
