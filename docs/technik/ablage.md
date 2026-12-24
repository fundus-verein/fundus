# Externe Ablage: Nextcloud, Vereins-Export und Import-Ordner

Fachkonzept 18.4, 18.5 und 11.7; Entscheidung E-17 in der Fassung vom 21.11.2026. Diese Seite beschreibt, wie man die Ablage einrichtet. Was der Verein davon sieht, steht im Handbuch ([Einrichtung und Verwaltung](../handbuch/einrichtung-und-verwaltung.md#externe-ablage-nextcloud)).

## Was Fundus tut

| Weg | Befehl (Zeitplan) | Was passiert |
|---|---|---|
| Dokumentablage | `fundus:ablage-dokumente` (alle 15 Minuten) | Jede Version eines klassifizierten Dokuments wird einmal geschrieben, frühestens `ablage.wartezeit_stunden` nach dem Eingang (Vorgabe 1 Stunde, Zeit zum Berichtigen). Dokumentklassen mit „extern ausgeschlossen“ (Bankunterlagen) bleiben draußen. Höchstens 500 Dateien je Lauf. |
| Vereins-Export | `fundus:ablage-export` (täglich 03:15, schreibt nach `ablage.export_rhythmus`) | Ein Ordner `JJJJ-MM-TT` mit allen Tabellen als CSV (UTF-8 mit BOM, Semikolon, IBAN im Klartext), Datenwörterbuch, Mitgliederliste, Kassenbuch je Jahr als Excel, `LIESMICH.txt`, `exportprotokoll.csv` und `pruefsummen.sha256`. Nicht dabei: Kennwörter, Zwei-Faktor-Geheimnisse, Sitzungen, Warteschlange, der Inhalt erzeugter Lastschriftdateien. `--jetzt` erzwingt einen Export. |
| Import-Ordner | `fundus:ablage-import` (alle 5 Minuten) | Jede Datei kommt in den Posteingang (Eingangsweg „Import-Ordner“) und wird danach im Import-Ordner gelöscht. Doppelte (gleiche Prüfsumme) werden nur gelöscht. Abgewiesene (falsches Format, zu groß) bleiben liegen. Versteckte Dateien (`.…`) übergeht Fundus. Höchstens 100 Dateien je Lauf. |

**Nur schreiben:** In Dokumentablage und Export benennt Fundus nichts um, überschreibt nichts und löscht nichts. rclone läuft mit `--immutable`; ist ein Name schon belegt, nimmt Fundus `Name (2).pdf`. Was weg muss (gelöschte Dokumente, Exporte außerhalb der `ablage.export_generationen`, nach einem Zurücksetzen der Einrichtung alle Dokumente), steht in **Verwaltung › Löschliste Ablage**. Ein Mensch löscht es in der Nextcloud und hakt es ab.

**Freigabeprüfung (nur lesend, 25.11.2026):** `fundus:ablage-pruefen` (täglich 03:10 und mit dem Knopf „Freigaben prüfen“ auf **Verwaltung › Sicherung**) liest je Ziel die Rechte des Ablagekontos: eine WebDAV-Abfrage `PROPFIND` mit `Depth: 0` auf den Ordner mit den Nextcloud-Eigenschaften `ocs:share-permissions` (Namensraum `http://open-collaboration-services.org/ns`, Rechte der Freigabe als Zahl), `oc:permissions` (Buchstaben, nur Ersatz) und `oc:owner-id`. Auf dem Ziel wird nichts angelegt, geändert oder gelöscht, auch keine Testdatei. Zugang aus denselben `RCLONE_CONFIG_*` wie rclone; das Kennwort entschleiert `rclone reveal` nur im Speicher. Das Ergebnis steht in `ablage_pruefung` und in der Spalte „Freigabe“:

| Ziel | Soll | Hinweis bei Abweichung |
|---|---|---|
| Dokumente, Export | Lesen, Erstellen | fehlt Erstellen: Fundus kann nicht schreiben (✖). Bearbeiten oder Löschen an: zu viele Rechte, abwählen (✖). Ordner gehört dem Ablagekonto selbst: alle Rechte, im Vereinskonto anlegen und freigeben (✖). Teilen an: Hinweis (!) |
| Import | Lesen, Löschen (dazu Erstellen, Bearbeiten wie unten eingerichtet) | fehlt Löschen: übernommene Dateien blieben liegen (✖). Teilen an: Hinweis (!) |

Dazu: Anmeldung abgelehnt (401, App-Kennwort prüfen), Zugriff verweigert (403), Ordner fehlt (404, Freigabe angenommen? Name in `FUNDUS_ABLAGE_*`?) und fehlende `RCLONE_CONFIG_*` sind ebenfalls „falsch“. Antwortet die Nextcloud nicht, heißt es „nicht erreichbar“; das meldet nach 24 Stunden „Ablage gestört“. **Warum nicht `oc:permissions`:** Am obersten Ordner einer Freigabe setzt Nextcloud dort immer `D` (Löschen) und `NV` (Umbenennen), weil der Empfänger die Freigabe bei sich entfernen und umbenennen darf (Nextcloud 31, `SharedStorage::getPermissions`). Über die Dateien darin sagen die Buchstaben dann nichts. Fehlt `ocs:share-permissions` und steht `S` oder `M` in den Buchstaben, wertet Fundus `D`, `N`, `V` und `W` nicht: Fehlt `C` (Erstellen), ist das „falsch“, sonst „nicht prüfbar“. Bis 25.11.2026 fragte Fundus die nicht vorhandene Eigenschaft `nc:share-permissions` ab und meldete darum bei richtig eingerichteten Freigaben „Bearbeiten, Löschen“ zu viel.

Andere rclone-Ziele (SFTP, SMB, S3) und Ziele ohne Nextcloud-Eigenschaften sind „nicht prüfbar“; bei einem Ordner im Container prüft Fundus nur, ob er da und beschreibbar ist. Jedes „falsch“ eines eingerichteten Ziels zählt in der Arbeitsliste **Ablage-Freigabe falsch**. Der Befehl endet dann mit Fehlercode.

**Ziel nicht erreichbar:** Der Lauf trägt den Fehler in `ablage_lauf` ein und versucht es beim nächsten Mal wieder. Erst wenn ein Weg länger als 24 Stunden ohne Erfolg ist und Arbeit aussteht, erscheint „Ablage gestört“ in den Arbeitslisten. In **Verwaltung › Sicherung** steht ein frischer Fehler vor dem Hinweis auf lange wartende Dateien, damit der Rückstand die Ursache nicht verdeckt. Fehlermeldungen enthalten keine Pfade und keine Adressen.

**Dateinamen:** Die Vorlagen sind Vereinsparameter (`ablage.vorlage_mitglieder`, `_finanzen`, `_antraege`, `_vorstand`, `_allgemein`), z. B. `Mitglieder/{jahr}/{datum} {dokumentart} - {partnernummer} {name}`. Platzhalter: `{jahr}`, `{monat}`, `{datum}`, `{dokumentart}` (die Dokumentklasse; Name bleibt wegen eingetragener Vorlagen), `{titel}`, `{partnernummer}`, `{name}`, `{belegnummer}`, `{antragsnummer}`. Leere Platzhalter fallen samt hängendem „ - “ weg. Die Partnernummer bleibt bei Ein- und Austritt gleich, darum steht sie statt der Mitgliedsnummer im Namen. Höchstens zwei Ordnerebenen (Bereich/Jahr), kein Ordner je Person. Eine Änderung der Vorlage gilt nur für neue Dateien; vorhandene bleiben, wie sie sind.

## PDFs mit Kennwort

Für jede PDF-Datei, die abgelegt wird (Mail, Import-Ordner, Upload), prüft Fundus mit `qpdf`, ob sie geschützt ist:

- Reiner Rechteschutz (Drucken/Kopieren gesperrt, Öffnen ohne Kennwort): Fundus entfernt ihn.
- Öffnungskennwort: Fundus probiert die Kennwörter aus `FUNDUS_PDF_KENNWOERTER` (durch Leerzeichen getrennt, z. B. das Kennwort des Scanners).

Gelingt das, bleibt das Original Version 1 und die entsperrte Datei wird Version 2 (Grund „PDF-Schutz entfernt“). Texterkennung, Klassifizierung, Stapel-Aufteilung und Ablage arbeiten mit Version 2. Sonst steht das Dokument in `dokument_pdfschutz` und in der Arbeitsliste „PDF mit Kennwort“; „Kennwort eingeben“ in der Dokumentliste entsperrt es einmal. Das Kennwort wird nirgends gespeichert.

## Nextcloud einrichten

1. **Dienstkonto** `fundus` in der Nextcloud anlegen. Es besitzt selbst keine Ordner.
2. **Ordner** im Konto des Vereins (oder der Kassenwartin) anlegen, z. B. `Fundus/Dokumente`, `Fundus/Export`, `Fundus/Import`.
3. **Freigeben** an den Benutzer `fundus`:
   - `Dokumente` und `Export`: nur **Erstellen** (dazu Lesen, das Nextcloud immer gibt). Nicht Bearbeiten, nicht Löschen, nicht Weiterteilen. Dann kann Fundus auch technisch weder überschreiben noch löschen (geprüft mit Nextcloud 31: Überschreiben, Löschen und Umbenennen ergeben 403).
   - `Import`: **Erstellen, Bearbeiten, Löschen**, weil Fundus die übernommenen Dateien dort entfernt.
4. **App-Kennwort** für `fundus` anlegen (Einstellungen › Sicherheit › Neues App-Passwort), nicht das Anmeldekennwort benutzen.
5. Kennwort für rclone verschleiern:

```bash
docker compose run --rm app rclone obscure 'App-Kennwort'
```

6. In die `.env` (nur dort, nie in die Datenbank):

```dotenv
RCLONE_CONFIG_NEXTCLOUD_TYPE=webdav
RCLONE_CONFIG_NEXTCLOUD_URL=https://cloud.example.org/remote.php/dav/files/fundus
RCLONE_CONFIG_NEXTCLOUD_VENDOR=nextcloud
RCLONE_CONFIG_NEXTCLOUD_USER=fundus
RCLONE_CONFIG_NEXTCLOUD_PASS=<Ausgabe von rclone obscure>
FUNDUS_ABLAGE_DOKUMENTE=nextcloud:Dokumente
FUNDUS_ABLAGE_EXPORT=nextcloud:Export
FUNDUS_ABLAGE_IMPORT=nextcloud:Import
FUNDUS_PDF_KENNWOERTER=
```

Die Pfade sind die Namen, unter denen die freigegebenen Ordner beim Benutzer `fundus` erscheinen. Ein leeres Ziel schaltet diesen Weg ab.

7. Neu starten (`docker compose up -d`) und zuerst die Freigaben prüfen (nur lesend, siehe oben):

```bash
docker compose exec hintergrund php artisan fundus:ablage-pruefen
```

Steht überall ✔, die Ablage anstoßen:

```bash
docker compose exec hintergrund php artisan fundus:ablage-dokumente
```

```bash
docker compose exec hintergrund php artisan fundus:ablage-export --jetzt
```

Der Stand steht danach in **Verwaltung › Sicherung** unter „Externe Ablage“. Steht dort weiter „Nicht eingerichtet“, kennt der laufende Container die Werte nicht: `.env` gespeichert? `docker compose up -d` ausgeführt (ein `restart` liest die `.env` nicht neu)? Jede Variable nur einmal in der `.env` (die letzte Zeile gilt)? Prüfen ohne Werte:

```bash
docker compose exec app printenv | grep -E '^(FUNDUS_ABLAGE_|RCLONE_CONFIG_)' | sed -E 's/=.+/=gesetzt/'
```

Die Handbuch-Daten (`HandbuchDatenSeeder`) tragen drei erfundene Läufe mit der Meldung „Demo-Daten, nichts übertragen.“ ein; sie sind kein Beleg für eine Übertragung.

**Anderes Ziel:** Jedes rclone-Remote geht (SFTP, SMB, S3 …), solange es mit `--immutable` umgehen kann. Ein Ziel, das mit `/` beginnt, ist ein Ordner im Container (z. B. ein eingehängtes Volume); dann schreibt Fundus ohne rclone. Löschrechte lassen sich dort nur über die Rechte des Dateisystems begrenzen.

## Grenzen

- Der Export entsteht in `/tmp` des Containers (tmpfs, 1 GB) und wird danach geschrieben. Für einen Verein mit rund 1.000 Mitgliedern sind das wenige Megabyte; die Dokumente selbst sind nicht im Export (sie liegen in der Dokumentablage).
- Die Ablage ersetzt nicht die Sicherung ([sicherung.md](sicherung.md)): Sie ist lesbar, nicht verschlüsselt und nicht wiederherstellbar in Fundus. Sie dient dazu, dass der Verein seine Daten ohne Fundus lesen kann (18.4).
- Klartext: Die Nextcloud-Freigabe ist der Schutz (21.11.2026). Wer Zugriff auf die Ordner bekommt, sieht Namen, Anschriften und IBAN.
