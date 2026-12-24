[Handbuch](README.md) › Screenshots neu erzeugen

# Screenshots und Handbuch-Daten neu erzeugen

Diese Seite ist für alle, die am Handbuch mitarbeiten. Alle Bilder im Handbuch entstehen mit einem Skript aus festen, erfundenen Daten. So sehen sie einheitlich aus, und nach einer Änderung an der Oberfläche lassen sie sich mit zwei Befehlen erneuern.

## Die Bausteine

| Datei | Zweck |
|---|---|
| `database/seeders/HandbuchDatenSeeder.php` | Erfundene Daten für das Handbuch. Baut auf den Demo-Daten (`DemoDatenSeeder`) auf und ergänzt 20 Mitglieder mit Beiträgen und Mandaten, Gruppen, Merkmale, Vorlagen, einen Beitragslauf, Veranstaltungen mit Helferplan, Inventar, eine eingeladene Mitgliederversammlung, eine offene Abstimmung, Vereinsangaben, einen Portalzugang und Korrespondenz mit einer Antwort und einem Rückläufer. |
| `scripts/handbuch/daten-aufsetzen.sh` | Leert die Datenbank aus der `.env`, migriert und spielt die Handbuch-Daten ein. |
| `scripts/handbuch/screenshots.cjs` | Nimmt alle Bilder mit Playwright auf und verkleinert sie. Alle Bilder sind hell. Die Liste der Aufnahmen steht oben im Skript. |
| `docs/handbuch/bilder/` | Die Bilder, `<name>.png`, nur im hellen Modus. |
| `scripts/handbuch/brief-qr-code.php` | Setzt den Musterbrief für `bilder/brief-qr-code.png` (ein Brief ist eine PDF-Datei, keine Maske). Aufruf nach dem Aufsetzen der Handbuch-Daten: `php scripts/handbuch/brief-qr-code.php`; braucht `pdftoppm` (poppler-utils). |

**Deterministisch:** Der Seeder nimmt feste Listen statt Zufall. Namen, Beträge, Nummern und IBANs sind bei jedem Lauf gleich. Nur Termine, die in der Zukunft liegen müssen (Versammlung, Veranstaltungen, die Kündigung „heute“ aus den Demo-Daten), rechnet er vom Tag des Laufs aus. Darum ändern sich in den Bildern höchstens Datumsangaben.

**Einheitlich:** Fenster 1366 × 768 (ein 14-Zoll-Laptop, das Leitbild der Oberfläche; die Breitenprüfung `scripts/handbuch/breite-pruefen.cjs` misst zusätzlich 1280 und 1600 px), Maßstab 1, deutsche Browser-Sprache, Zeitzone Berlin. Der Commit-Stand unten in der Seitenleiste wird ausgeblendet. Die Bilder werden mit `pngquant` und `optipng` verkleinert, wenn die Programme installiert sind.

## Voraussetzungen

- Eine Fundus-Entwicklungsumgebung mit PostgreSQL 18, am einfachsten der Devcontainer ([../technik/devcontainer.md](../technik/devcontainer.md)).
- In der `.env`: `AUTH_DEMO_ANMELDUNG=true`, und der Webserver läuft mit `FUNDUS_DEVCONTAINER=1`. Dann meldet sich das Skript mit Kurznamen (`vorsitz`, `kasse`, `schrift`, `admin`) ohne zweiten Faktor an.
- Adresssuche und Adressabgleich (`portal-adresssuche`, `portal-kontaktdaten`, `mitglieder-adressabgleich`, `verwaltung-einrichtung-adressen`): Die Handbuch-Daten schalten die Adressprüfung ein und legen ein kleines, erfundenes Adressverzeichnis an; die Vorschläge im Bild der Adresssuche liefert das Skript selbst im Browser. Für den Haken „Quelle des Kartenauszugs ist eingerichtet“ im Kasten der Einrichtung die Zeile `ADRESSVERZEICHNIS_QUELLE=` aus der `.env` der Entwicklung nehmen (dann gilt die Vorgabe; geladen wird nichts, solange der Zeitplan nicht läuft).
- Playwright mit Chromium. Es ist keine Abhängigkeit des Projekts, weil nur dieses Skript es braucht:

```bash
npm install --no-save playwright
npx playwright install --with-deps chromium
```

- Optional, für kleinere Bilder:

```bash
sudo apt-get install -y pngquant optipng
```

> Nie mit echten Vereinsdaten: `daten-aufsetzen.sh` löscht die Datenbank aus der `.env` vollständig und bricht bei `APP_ENV=production` ab.

## Ablauf

1. Datenbank mit den Handbuch-Daten neu aufsetzen:

```bash
bash scripts/handbuch/daten-aufsetzen.sh
```

2. Webserver starten, falls er nicht schon läuft (im Devcontainer erledigt das `starten.sh`):

```bash
FUNDUS_DEVCONTAINER=1 PHP_CLI_SERVER_WORKERS=4 php artisan serve
```

3. In einem zweiten Terminal alle Bilder aufnehmen (dauert einige Minuten):

```bash
node scripts/handbuch/screenshots.cjs
```

Nur einen Teil neu aufnehmen, zum Beispiel alle Bilder des Kassenbuchs oder ein einzelnes:

```bash
node scripts/handbuch/screenshots.cjs kassenbuch
```

```bash
node scripts/handbuch/screenshots.cjs mitglieder-aufnahme
```

Läuft Fundus unter einer anderen Adresse, gibt man sie mit `BASIS_URL` an:

```bash
BASIS_URL=http://localhost:8080 node scripts/handbuch/screenshots.cjs
```

Das Skript meldet jede Aufnahme mit ✓ und endet mit einem Fehler, wenn eine nicht geklappt hat (etwa weil ein Knopf umbenannt wurde).

### Nur die Bilder der geänderten Masken

Ein PR ändert meist nur eine oder zwei Masken. Dann reicht es, deren Bilder neu aufzunehmen:

```bash
node scripts/handbuch/screenshots.cjs --geaendert --nur-liste
```

```bash
node scripts/handbuch/screenshots.cjs --geaendert
```

Der erste Befehl zeigt nur, welche Aufnahmen betroffen sind und warum; der zweite nimmt sie auf. Das Skript vergleicht den Zweig mit `origin/main` (andere Basis mit `GEAENDERT_GEGEN=…`) und ordnet jede geänderte Datei zu (`scripts/handbuch/betroffen.cjs`):

- Filament-Seiten und ihre Blade-Ansichten über die Routen von Laravel der Adresse der Seite. Betroffen sind alle Aufnahmen, die dort beginnen oder dorthin weitergehen (etwa von der Partnerliste in die Partneransicht).
- Stil, gemeinsame Bausteine (`app/Filament/*.php`, Tabellen-Baukasten, Spaltenfilter, `kompakt.blade.php`) und Übersetzungen betreffen jede Seite: dann alle Bilder.
- Eine Oberflächendatei, die sich keiner Seite zuordnen lässt, zählt sicherheitshalber für alle.
- Fachlogik ohne eigene Maske (Modelle, Dienste, Migrationen) löst nichts aus. Das Skript nennt sie, damit man selbst prüft, ob sich eine Anzeige ändert.
- Neue Handbuch-Daten oder eine neue Aufnahme lösen nichts aus: Die neue Aufnahme nimmt man mit ihrem Namen auf.

Gemessen an sieben PRs: statt 75 Bildern 7 bis 11, bei reinen Fach- oder Doku-PRs keines; nur PRs, die `kompakt.blade.php` ändern, nehmen alle auf.

In der Cloud-Umgebung von Claude Code sind Playwright und Chromium schon installiert ([../technik/cloud-umgebung.md](../technik/cloud-umgebung.md)).

## Eine neue Aufnahme hinzufügen

1. In `scripts/handbuch/screenshots.cjs` in der Liste `AUFNAHMEN` einen Eintrag ergänzen:

```js
{ datei: 'kassenbuch-kategorien', konto: 'kasse', pfad: '/verwaltung/kassenbuch/kategorien' },
```

   `konto` ist der Kurzname (oder `null` für abgemeldet, `'portal'` für das Mitgliederportal). Mit `schritte` lässt sich vor dem Bild etwas anklicken; Hilfen wie `knopf(s, 'Neues Mitglied')`, `zeileLink(s, 'Sabine Hoffmann', 'partner/ansicht')` oder `reiter(s, 'beitraege')` stehen im Skript.

2. Fehlen Daten, damit die Seite etwas zeigt, im `HandbuchDatenSeeder` einen Schritt ergänzen. Neue Namen und Beträge fest eintragen, keine Zufallswerte.

3. Im Handbuch einbinden, immer mit einem Alternativtext, der sagt, was zu sehen ist:

```html
<img src="bilder/kassenbuch-kategorien.png" alt="Liste der Buchungskategorien">
```

## Konten in den Handbuch-Daten

| Anmeldung | Person | Rollen |
|---|---|---|
| `admin` | Lena Brandt | Administrator |
| `vorsitz` | Thomas Vogt | Vorsitz |
| `kasse` | Katrin Kühn | Kasse, Vorstandsmitglied |
| `schrift` | Aylin Yılmaz | Schriftführung |
| Portal: `sabine.hoffmann@example.org`, Kennwort `handbuch-portal` | Sabine Hoffmann | Mitglied |

---

[← Startseite](README.md)
