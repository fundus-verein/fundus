# Notfallhandbuch

> **Entwurf vom 22.12.2026.** Er ist aus der vorhandenen Betriebsdoku zusammengestellt und noch nicht erprobt. Alles in **[eckigen Klammern mit „ergänzen“]** kennt nur der Betreiber oder der Vorstand. Verbindlich wird das Handbuch erst, wenn die Lücken gefüllt sind, der Vorstand es beschlossen hat und die Vertretung damit einmal allein eine Sicherung zurückgespielt hat (Abschnitt 7).

> **Hier stehen nie Kennwörter, Schlüssel, Namen, Telefonnummern oder echte Adressen.** Diese Angaben gehören auf das **Notfallblatt**, das versiegelt beim Vorstand liegt (Abschnitt 2). Ausgefüllt wird darum eine gedruckte Kopie, nicht diese Datei.

**Für wen:** die benannte Vertretung und den Vorstand, wenn der Betreiber nicht erreichbar ist oder Fundus selbst betroffen ist (Fachkonzept 17.8, 18.6). Der Text setzt Grundkenntnisse in Linux und Docker voraus, aber kein Wissen über Fundus. **Ausdrucken:** Im Notfall ist weder Fundus noch vielleicht GitHub erreichbar.

## 1. Was ist passiert?

| Lage | Weiter mit |
|---|---|
| Fundus ist nicht erreichbar oder zeigt Fehler, der Server läuft | Abschnitt 3 |
| Der rote Streifen „Der Hintergrunddienst läuft nicht“ erscheint, Mails gehen nicht hinaus | Abschnitt 3, Schritt 3 |
| Seit einem Update geht etwas nicht mehr | Abschnitt 4 |
| Der Server ist weg, defekt oder verschlüsselt (Erpressungssoftware) | Abschnitt 5 |
| Daten sind in falsche Hände geraten, verloren oder verändert, oder der Verdacht besteht | **zuerst Abschnitt 6** (72-Stunden-Frist), dann der passende Abschnitt |
| Der Betreiber fällt länger aus oder gibt sein Amt ab | Abschnitt 8 |

Regel für alle Fälle: **Erst sichern, dann ändern.** Nichts löschen, nichts neu aufsetzen, bevor eine Kopie des alten Stands da ist. Mitschreiben, wer wann was getan hat.

## 2. Das Notfallblatt (Umschlag beim Vorstand)

Zwei gleiche, versiegelte Umschläge bei zwei Vorstandsmitgliedern. Wer einen öffnet, vermerkt Datum und Grund darauf. Danach wird neu versiegelt und, wenn etwas gelesen wurde, das betroffene Kennwort geändert.

| Angabe | Wozu | Stand |
|---|---|---|
| Betreiber: Name, Telefon, E-Mail | erster Anruf | [ergänzen] |
| Vertretung: Name, Telefon, E-Mail | übernimmt den Betrieb | [ergänzen: noch keine Person benannt] |
| Vorsitz und Rolle Datenschutz: Name, Telefon | Entscheidungen, Datenschutzvorfall | [ergänzen] |
| Wer hat die beiden Umschläge? | Zugang zum Schlüssel | [ergänzen] |
| Privater Sicherungsschlüssel (`AGE-SECRET-KEY-…`) als Text und QR-Code | ohne ihn ist keine Sicherung lesbar | [ergänzen: im Umschlag, ja/nein, Datum] |
| `APP_KEY` und `FUNDUS_SUCHWERT_KEY` aus der `.env` | verschlüsselte IBANs lesen, falls die `.env` im Bündel fehlt | [ergänzen: im Umschlag, ja/nein, Datum] |
| Prüfsummenliste `sicherung-pruefsummen.txt` aus dem Serverordner, letzter Ausdruck | erkennen, ob ein Bündel echt ist | [ergänzen] |
| Server: Standort, Adresse im Netz, Benutzer, Weg der Anmeldung, Serverordner | auf den Server kommen | [ergänzen] |
| Virtualisierung und Backup-Server: Adresse, Zugang | VM starten oder zurückspielen | [ergänzen] |
| Festplattenverschlüsselung: Kennwort nach einem Neustart | Server startet sonst nicht | [ergänzen] |
| Reverse Proxy, VPS, VPN: Adresse, Zugang | Erreichbarkeit von außen | [ergänzen] |
| Domain und DNS: Anbieter, Vertragsinhaber, Zugang | auf einen neuen Server umstellen | [ergänzen] |
| Vereinspostfach: Anbieter, Zugang, zweiter Faktor | Mails lesen und senden ohne Fundus | [ergänzen] |
| Cloud-Speicher der Sicherung: Anbieter, Zugang, Zeilen `RCLONE_CONFIG_…` aus der `.env.owner` | Sicherung holen | [ergänzen] |
| Nextcloud mit der externen Ablage: Adresse, Ordner, Zugang | lesbare Daten ohne Fundus (Abschnitt 5.3) | [ergänzen] |
| GitHub: wem gehört das Repository, wer hat Zugriff | Quellcode und Images | [ergänzen] |
| Online-Banking: wer hat Zugang | Zahlungen ohne Fundus | [ergänzen: nur wer, keine Zugangsdaten] |

**Einmal im Jahr prüfen**, ob alles stimmt, am besten beim Ausfalltest (Abschnitt 7), und nach jedem Wechsel im Vorstand oder beim Betreiber.

## 3. Fundus ist nicht erreichbar

Auf dem Server anmelden (Notfallblatt) und in den Serverordner wechseln. Dort liegen `compose.yaml`, `.env`, `.env.owner` und das Werkzeug `fundus`.

1. **Läuft alles?** Zeigt die Dienste und das eingetragene Image:

```bash
./fundus status
```

`app`, `hintergrund` und `datenbank` müssen laufen. `migration` darf beendet sein, das ist ein einmaliger Dienst. `ki` und `bank` sind wahlweise.

2. **Ist die Platte voll?** Eine volle Platte ist eine häufige Ursache:

```bash
df -h
```

3. **Dienste starten.** Das ist ungefährlich und verändert keine Daten, außer dass ausstehende Migrationen nachgeholt werden:

```bash
docker compose up -d
```

4. **Was sagt das Protokoll?** `app` durch `migration`, `hintergrund` oder `datenbank` ersetzen:

```bash
docker compose logs --tail 100 app
```

5. **Antwortet Fundus auf dem Server selbst?** Kommt hier „200“, liegt der Fehler davor, bei Proxy, VPN, DNS oder Zertifikat. Port und Adresse stehen in der `.env` ([installation.md](installation.md), Abschnitt 2):

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:[ergänzen: Port]/up
```

Schlägt `migration` fehl, starten `app` und `hintergrund` absichtlich nicht. Dann hilft kein weiterer Neustart, sondern Abschnitt 4.

## 4. Seit einem Update geht etwas nicht mehr

Vor jedem Update zieht `./fundus aktualisieren` eine Sicherung nach `sicherung/vor-update/`; daneben liegt je eine Datei `….stand.txt` mit Image und Migrationsstand. Die letzten drei bleiben liegen.

1. Protokoll sichern, bevor etwas geändert wird:

```bash
docker compose logs --no-color > protokoll-$(date +%F-%H%M).txt
```

2. Lesen, was `./fundus aktualisieren` am Ende ausgegeben hat, und [installation.md](installation.md), Abschnitt 3 folgen.
3. Zurück auf den alten Stand geht nur mit Datenbank **und** Image zusammen. Nur das Image zurückzustellen reicht nicht, wenn das Update die Datenbank geändert hat. Eingaben seit dem Update gehen dabei verloren: Das entscheidet der Vorstand, nicht die Vertretung allein.

## 5. Der Server ist verloren: Fundus neu aufbauen

Bei Verdacht auf Erpressungssoftware oder einen Einbruch den alten Server **vom Netz trennen, aber nicht löschen** (Beweise), und Abschnitt 6 beginnen. Nie auf dem alten System weiterarbeiten.

### 5.1 Was gebraucht wird

- ein Rechner oder eine VM mit Linux und Docker, sonst nichts,
- der private Sicherungsschlüssel aus einem Umschlag,
- der Zugang zum Cloud-Speicher der Sicherung. Dort liegen die täglichen Bündel in `taeglich/`.

Ist nur die VM kaputt und der Backup-Server heil, ist das VM-Abbild der schnellere Weg: [ergänzen: Name des Auftrags, Schritte zum Zurückspielen].

### 5.2 Zurückspielen

Der genaue Ablauf mit allen Befehlen steht in [sicherung.md](sicherung.md), Abschnitt 5. Kurz:

1. Das jüngste Bündel aus dem Cloud-Speicher herunterladen, zum Beispiel über dessen Weboberfläche.
2. In einem leeren Ordner das Werkzeug `fundus` aus dem Image holen. Ist die Registry nicht erreichbar, steckt das Image in `monatlich/` der Sicherung.
3. Den Schlüssel aus dem Umschlag in die Datei `verein.key` schreiben, nur auf diesem Rechner.
4. `./fundus wiederherstellen <bündel> verein.key <sicherungsordner>` ausführen. Es prüft Prüfsummen und Migrationsstand, spielt alles ein, startet Fundus und prüft die Kette des Änderungsprotokolls.
5. Anmelden und nachsehen: Mitgliederzahl, letzte Buchung, ein Dokument öffnen. Unter **Verwaltung › Sicherung** steht der Stand.
6. Schlüsseldatei vernichten: `shred -u verein.key`.
7. Reverse Proxy und DNS auf den neuen Server stellen (Notfallblatt).
8. Die Sicherung auf dem neuen Server einrichten: `./fundus sichern einrichten`.
9. Die Löschliste seit dem Tag der Sicherung noch einmal abarbeiten, sonst kommen gelöschte Personen zurück.

**Verloren ist höchstens**, was seit der letzten nächtlichen Sicherung (02:30 Uhr) eingegeben wurde. Lastschriftdateien und Überweisungsdateien aus dieser Zeit vor dem nächsten Einreichen mit dem Online-Banking abgleichen, damit nichts doppelt läuft.

### 5.3 Wenn auch das nicht geht: lesen ohne Fundus

Der **Vereins-Export** in der externen Ablage ist lesbar ohne Fundus: Tabellen als CSV, Mitgliederliste, Kassenbuch je Jahr als Excel, dazu die abgelegten Dokumente ([ablage.md](ablage.md)). Damit kann der Verein weiterarbeiten. Zurückspielen lässt er sich nicht.

### 5.4 Weiterarbeiten in der Zwischenzeit

- **Zahlungen:** Überweisungen direkt im Online-Banking, Belege aufheben und später nacherfassen.
- **Kassenbuch:** in der leeren Kassenbuch-Tabelle führen, Fundus liest sie später ein ([kassenbuch-tabellenformat.md](kassenbuch-tabellenformat.md)). Eine leere Vorlage liegt: [ergänzen: Ort].
- **Post:** das Vereinspostfach direkt beim Anbieter öffnen.
- **Fristen, die weiterlaufen:** Einladung zur Mitgliederversammlung, eingereichte Lastschriften, Betroffenenanfragen (ein Monat), Datenschutzvorfälle (72 Stunden).

## 6. Datenschutzvorfall ohne das System

Geht Fundus noch, meldet man den Vorfall dort unter **Verwaltung › Datenschutz › Datenschutzvorfälle**. Sonst auf Papier, und später nachtragen.

**Die Uhr läuft: 72 Stunden ab dem Moment, in dem jemand im Verein davon weiß** (Art. 33 DSGVO), auch am Wochenende.

1. **Festhalten:** Wer hat wann was bemerkt? Datum und Uhrzeit aufschreiben.
2. **Vorsitz und Rolle Datenschutz anrufen** (Notfallblatt).
3. **Eindämmen,** ohne Spuren zu löschen. Fundus von außen unerreichbar machen, die Daten bleiben:

```bash
docker compose stop app
```

   Versand von Mails anhalten:

```bash
docker compose stop hintergrund
```

   Betroffene Kennwörter ändern: Postfach, Server, Cloud-Speicher, Nextcloud. Danach die Protokolle sichern (Abschnitt 4, Schritt 1).
4. **Bewerten:** Welche Daten, wie viele Personen, was kann ihnen passieren? Ergebnis: kein Risiko, Risiko oder hohes Risiko. Bankdaten und Kennwörter sprechen für ein Risiko.
5. **Melden** bei Risiko, binnen 72 Stunden, an die Aufsichtsbehörde: [ergänzen: Behörde und Meldeweg, wie im Vereinsparameter „Aufsichtsbehörde“]. Fehlt noch etwas, trotzdem melden und nachreichen. In die Meldung gehören:
   - Art des Vorfalls und Zeitpunkt,
   - Art der Daten, ungefähre Zahl der Personen und Datensätze,
   - Ansprechperson des Vereins,
   - wahrscheinliche Folgen,
   - ergriffene und geplante Maßnahmen,
   - bei Meldung nach mehr als 72 Stunden: warum.
6. **Betroffene informieren** bei hohem Risiko, unverzüglich und in einfacher Sprache: was passiert ist, was es bedeutet, was sie tun können (Art. 34 DSGVO). Die Adressen stehen notfalls im Vereins-Export (Abschnitt 5.3).
7. **Auch ohne Meldung dokumentieren,** mit Begründung, warum kein Risiko bestand. Ursache und Maßnahmen gegen Wiederholung ergänzen.

## 7. Jährlicher Ausfalltest

Die Vertretung stellt **einmal im Jahr** eine Sicherung auf einem fremden, leeren Rechner wieder her: nur mit diesem Handbuch und dem Umschlag, ohne Hilfe des Betreibers (Abschnitt 5). Wo sie nicht weiterkommt, ist das Handbuch falsch und wird berichtigt.

Das Ergebnis trägt sie unter **Verwaltung › Sicherung › Test erfassen** ein. Ist der letzte Test länger als die eingestellte Frist her (Vorgabe 13 Monate), erinnert die Startseite daran. Danach die Testinstallation und den Schlüssel löschen: Es sind echte Vereinsdaten.

| Datum | Vertretung | Dauer | Was hat gefehlt? |
|---|---|---|---|
| [ergänzen: noch kein Test] | | | |

## 8. Übergabe: der Betreiber hört auf oder fällt aus

Frist: innerhalb von **3 Monaten** nach dem Ende des Amts (Vorschlag aus Fachkonzept 17.7, [ergänzen: vom Vorstand beschlossen am …]).

- [ ] Nachfolge oder Vertretung benannt, Vorstandsbeschluss gefasst
- [ ] Sicherung und Rücksicherung gemeinsam einmal durchgeführt, bei Ausfall die Vertretung allein
- [ ] Alle Zugänge vom Notfallblatt übertragen; Domain, Postfach, Cloud-Speicher und Repository laufen auf den Verein
- [ ] Fundus auf den neuen Server umgezogen (Abschnitt 5), Reverse Proxy und DNS umgestellt
- [ ] Neues Schlüsselpaar für die Sicherung erzeugt, neue Umschläge verteilt ([sicherung.md](sicherung.md), Abschnitt 2)
- [ ] Alle Kennwörter geändert; das Konto des bisherigen Betreibers in Fundus gesperrt und seine Rolle beendet
- [ ] Neue Person auf Vertraulichkeit verpflichtet
- [ ] Alle Vereinsdaten auf der bisherigen Hardware gelöscht, auch in deren Backups, und die Löschung schriftlich bestätigt
- [ ] Übergabe protokolliert und als Dokument in Fundus abgelegt

Der Verein darf Fundus ohne den bisherigen Betreiber weiter nutzen, ändern und betreiben lassen: Die Software steht unter der EUPL-1.2.

## 9. Was noch offen ist

- Alle Stellen mit [ergänzen]; suchen mit `grep -n "ergänzen" docs/technik/notfallhandbuch.md`.
- Wer die Vertretung ist (Fachkonzept 18.6).
- Der erste Ausfalltest nur mit diesem Handbuch.
