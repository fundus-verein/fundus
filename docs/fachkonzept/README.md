# Fachkonzept Fundus: Inhaltsverzeichnis

Version **1.58 (Entwurf)**, Stand 23.12.2026. Diese Datei wird erzeugt (`php scripts/fachkonzept.php index`), nicht von Hand bearbeiten.

## So arbeitest du damit

- **Erst die Kurzfassung.** [`KURZFASSUNG.md`](KURZFASSUNG.md) fasst jedes Kapitel in wenigen Zeilen zusammen. Derselbe Block steht oben in jeder Kapiteldatei.
- **Dann nur lesen, was du brauchst.** Unten steht je Datei, welche Unterkapitel sie enthält. Verweise im Code („Fachkonzept 6.2“) findest du so direkt. Verbindlich ist der Kapiteltext, nicht die Kurzfassung.
- **Ändern:** im selben Pull Request wie der Code.
  1. Kapiteldatei bearbeiten: den alten Satz ersetzen, keinen „Nachtrag“ anhängen. Nicht Gebautes heißt „**Nicht gebaut (Stand …)**“.
  2. Stimmt dadurch eine Aussage der **Kurzfassung** oben im Kapitel nicht mehr, sie mit anpassen (höchstens 10 Zeilen, keine neuen Inhalte).
  3. In `kapitel/00a-kopf.md` Version und Stand hochzählen und oben in [`aenderungshistorie.md`](aenderungshistorie.md) einen Absatz „Änderungen gegenüber v…“ ergänzen.
  4. `php scripts/fachkonzept.php index` aufrufen.
- **Als PDF:** `bash scripts/pdf/doku-pdf.sh fachkonzept` ([Anleitung](../technik/doku-als-pdf.md)).
- **Technik:** steht nicht hier, sondern in [`docs/technik/`](../technik/).

## Kapitel

| Datei | KB | Inhalt |
|---|---:|---|
| [`00a-kopf.md`](kapitel/00a-kopf.md) | 1 | Titel, Version, Stand, Status |
| [`00c-inhalt.md`](kapitel/00c-inhalt.md) | 1 | Inhaltsübersicht der Kapitel |
| [`01-ziel-rahmen.md`](kapitel/01-ziel-rahmen.md) | 3 | **1. Ziel und Rahmen**; 1.1 Ziel; 1.2 Leitgedanken; 1.3 Rahmenbedingungen |
| [`02-annahmen-mengengeruest.md`](kapitel/02-annahmen-mengengeruest.md) | 4 | **2. Annahmen und Mengengerüst**; 2.1 Mengengerüst; 2.2 Weitere Annahmen |
| [`03-grundprinzip-gueltigkeitszeit-aenderungsprotokoll.md`](kapitel/03-grundprinzip-gueltigkeitszeit-aenderungsprotokoll.md) | 13 | **3. Grundprinzip: Gültigkeitszeit und Änderungsprotokoll**; 3.1 Das Problem, das gelöst wird; 3.2 Eine fachliche Zeitachse, ein technisches Protokoll; 3.3 Durchgerechnetes Beispiel: Adressänderung mit Rückwirkung; 3.4 Weiteres Beispiel: Korrektur eines Tippfehlers; 3.5 Beispiel: Zukünftige Änderungen; 3.6 Beispiel: Rückwirkende Folgen für Beiträge; 3.7 Was hat eine Gültigkeitszeit, was nicht?; 3.8 Fachliche Regeln; 3.9 Entscheidung: Gültigkeitszeit plus Änderungsprotokoll statt Bitemporalität |
| [`04-akteure-rollen-rechte.md`](kapitel/04-akteure-rollen-rechte.md) | 19 | **4. Akteure, Rollen und Rechte**; 4.1 Akteure; 4.2 Rechtekonzept; 4.3 Rechtematrix (Auszug) |
| [`05a-fachliches-datenmodell.md`](kapitel/05a-fachliches-datenmodell.md) | 16 | **5. Fachliches Datenmodell**; 5.1 Modellierungsgrundsätze; 5.2 Objektarten im Überblick; 5.3 Der zeitabhängige Zustand und das Änderungsprotokoll |
| [`05b-entitaetenkatalog.md`](kapitel/05b-entitaetenkatalog.md) | 40 | 5.4 Entitätenkatalog |
| [`05c-beziehungen-und-regeln.md`](kapitel/05c-beziehungen-und-regeln.md) | 23 | 5.5 Beziehungsübersicht; 5.6 Kanalwahl als Modellfrage; 5.7 Zeitliche Integritätsregeln (Auszug); 5.8 Kaskaden bei rückwirkenden Änderungen; 5.9 Bewusste Modellierungsentscheidungen (und verworfene Alternativen); 5.10 Mengenabschätzung für das Modell (bei ~1.000 Mitgliedern); 5.11 Eine Installation je Verein (statt Mandantenfähigkeit) |
| [`05d-vereinsparameter.md`](kapitel/05d-vereinsparameter.md) | 39 | 5.12 Vereinsparameter: Vereinsspezifisches ist Einstellung |
| [`06-mitgliederverwaltung.md`](kapitel/06-mitgliederverwaltung.md) | 47 | **6. Modul Mitgliederverwaltung**; 6.1 Mitgliedsarten **[A]**, konfigurierbar; 6.2 Lebenszyklus einer Mitgliedschaft; 6.3 Mitgliedsnummer; 6.4 Funktionen; 6.5 Übernahme aus dem Altsystem (Feldzuordnung); 6.6 Minderjährige und Familien |
| [`07-beitraege.md`](kapitel/07-beitraege.md) | 26 | **7. Modul Beiträge**; 7.1 Begriffe; 7.2 Beitragsmodell: frei wählbarer Beitrag mit Mindestbeitrag; 7.3 Zahlweisen und Rhythmus; 7.4 Sollstellung (Forderungen erzeugen); 7.5 Zahlungsabgleich; 7.6 Rückwirkende Änderungen und Korrekturen; 7.7 Mahnwesen; 7.8 Mitgliedskonto; 7.9 Sonstige Forderungen und Rechnungen; 7.10 Weitere Abläufe am Mitgliedskonto |
| [`08-sepa-lastschrift.md`](kapitel/08-sepa-lastschrift.md) | 23 | **8. Modul SEPA-Lastschrift**; 8.1 Grundlagen (fachlich); 8.2 Mandatsverwaltung (zeitabhängig); 8.3 Ablauf eines Lastschriftlaufs (Assistent); 8.4 Rücklastschriften; 8.5 Widerspruchsfristen |
| [`09-spenden-zuwendungsbestaetigungen.md`](kapitel/09-spenden-zuwendungsbestaetigungen.md) | 10 | **9. Modul Spenden und Zuwendungsbestätigungen**; 9.1 Spendenerfassung; 9.2 Zuwendungsbestätigungen |
| [`10-kassenbuch-belege-steuerliche-sphaeren.md`](kapitel/10-kassenbuch-belege-steuerliche-sphaeren.md) | 74 | **10. Modul Kassenbuch, Belege und steuerliche Sphären**; 10.1 Zweck; 10.2 Ausgangslage: die heutige Excel-Tabelle; 10.3 Grundprinzip: Kontoumsatz, Buchung, Buchungszeile, Beleg; 10.4 Durchgerechnete Beispiele; 10.5 Die vier steuerlichen Sphären; 10.6 Belegpflicht; 10.7 Ablauf: vom Kontoauszug zur festgeschriebenen Buchung; 10.8 Festschreibung, Korrektur, Jahresabschluss; 10.9 Vermögen, Rücklagen und Mittelverwendung; 10.10 Auswertungen aus dem Kassenbuch; 10.11 Projekte; 10.12 Haushaltsplan; 10.13 Auslagenerstattung und Ehrenamtspauschale; 10.14 Jahresberichte für Finanzamt und Kassenprüfung; 10.15 Inventar und Sachmittel im Vereinseigentum; 10.16 Steuerliche Grenzwerte |
| [`11-kommunikation-posteingang-dokumente.md`](kapitel/11-kommunikation-posteingang-dokumente.md) | 103 | **11. Modul Kommunikation, Posteingang und Dokumente**; 11.1 Kanäle; 11.2 Kommunikationsarten; 11.3 Funktionen; 11.4 Kommunikationskanal pro Mitglied; 11.5 Briefversand; 11.6 Posteingang und E-Mail-Postfach; 11.7 Dokumentenmanagement (DMS); 11.8 Vom Dokument zum Ergebnis; 11.9 Klassifizierungsvorschläge (optional) |
| [`12-vorstand.md`](kapitel/12-vorstand.md) | 15 | **12. Modul Vorstand**; 12.1 Gremien und Ämter (zeitabhängig); 12.2 Vorstandskommunikation; 12.3 Abstimmungen; 12.4 Entscheidungsdatenbank; 12.5 Regelwerke und Formulare (versioniert) |
| [`13-antraege.md`](kapitel/13-antraege.md) | 13 | **13. Modul Anträge**; 13.1 Zweck; 13.2 Antragsarten **[A]**, konfigurierbar; 13.3 Antragsstellung (öffentlich); 13.4 Lebenszyklus eines Antrags; 13.5 Rückfragen an den Antragsteller; 13.6 Beratung und Abstimmung; 13.7 Bescheid, Auszahlung, Verwendungsnachweis; 13.8 Haushaltsbezug; 13.9 Vorschlag für eine Förderrichtlinie |
| [`14-versammlungen-veranstaltungen.md`](kapitel/14-versammlungen-veranstaltungen.md) | 8 | **14. Modul Versammlungen und Veranstaltungen**; 14.1 Mitgliederversammlung; 14.2 Veranstaltungen und Helferplanung |
| [`15-mitgliederportal-oeffentliche-formulare.md`](kapitel/15-mitgliederportal-oeffentliche-formulare.md) | 12 | **15. Mitgliederportal und öffentliche Formulare**; 15.1 Öffentliche Seiten (ohne Login); 15.2 Mitgliederportal (mit Login); 15.3 Antragstellerportal; 15.4 Pflichtangaben und Grundsätze der öffentlichen Oberfläche |
| [`16-berichte-auswertungen.md`](kapitel/16-berichte-auswertungen.md) | 12 | **16. Berichte und Auswertungen** |
| [`17-datenschutz.md`](kapitel/17-datenschutz.md) | 24 | **17. Datenschutz (DSGVO)**; 17.1 Rechtsgrundlagen (fachliche Zuordnung); 17.2 Grundsätze im System; 17.3 Betroffenenrechte; 17.4 Historie, Protokoll und Löschpflicht: der Konflikt und seine Lösung; 17.5 Anmeldung und Zugriffsschutz; 17.6 Betrieb und datenschutzrechtliche Rollen; 17.7 Organisatorisches; 17.8 Datenschutzvorfälle (Art. 33 und 34 DSGVO) |
| [`18-protokollierung-archivierung-datensicherung-export.md`](kapitel/18-protokollierung-archivierung-datensicherung-export.md) | 36 | **18. Protokollierung, Archivierung, Datensicherung und Export**; 18.1 Protokollierung und Archivierung; 18.2 Datensicherung und Wiederherstellung; 18.3 Datenexport (Listen und Berichte); 18.4 Komplett-Export („Takeout“); 18.5 Externe Ablage (Nextcloud); 18.6 Ausfall des Betreibers; 18.7 Adressprüfung mit eigenem Adressverzeichnis |
| [`19-nichtfunktionale-fachliche-anforderungen.md`](kapitel/19-nichtfunktionale-fachliche-anforderungen.md) | 32 | **19. Nichtfunktionale fachliche Anforderungen**; 19.1 Dokumentationspflichten während der Implementierung (MUSS); 19.2 Aufbau der Oberfläche: Bereiche und Reiter |
| [`20-abgrenzung.md`](kapitel/20-abgrenzung.md) | 5 | **20. Abgrenzung (was das System nicht tut)** |
| [`21-offene-punkte-naechste-schritte.md`](kapitel/21-offene-punkte-naechste-schritte.md) | 24 | **21. Offene Punkte und nächste Schritte**; 21.1 Entscheidungen des Vereins (Beginn 17.11.2026, seither fortgeschrieben); 21.2 Einrichtungs-Checkliste (je Verein); 21.3 Offene Punkte zum Konzept; 21.4 Gesamtpaket und Bau-Reihenfolge; 21.5 Nächste Schritte |
| [`22-glossar.md`](kapitel/22-glossar.md) | 12 | **22. Glossar** |
| [`23-anhang-abgeschlossene-abwaegungen-verworfene.md`](kapitel/23-anhang-abgeschlossene-abwaegungen-verworfene.md) | 10 | **23. Anhang: Abgeschlossene Abwägungen und verworfene Varianten**; 23.1 Zu 3.9: Gültigkeitszeit plus Änderungsprotokoll statt Bitemporalität; 23.2 Zu 5.9: Bewusste Modellierungsentscheidungen und verworfene Alternativen; 23.3 Zu 5.12: Was vorher fest im Konzept stand (Verallgemeinerung); 23.4 Zu 16: Logarithmische Skala im Sankey der Vermögensstatistik |

## Dazu

| Datei | Inhalt |
|---|---|
| [`aenderungshistorie.md`](aenderungshistorie.md) | Was sich von Fassung zu Fassung geändert hat (v0.4 bis heute) |
| [`nachtraege-bis-v1.54.md`](nachtraege-bis-v1.54.md) | Früherer Wortlaut der mit v1.55 aufgelösten Nachträge |
| [`abgleich-vereinssoftware.md`](abgleich-vereinssoftware.md) | Abgleich mit gängiger Vereinssoftware (16.11.2026) |
| [`inspiration-fuvwin.md`](inspiration-fuvwin.md) | Auswertung der Altsoftware FIRMA&VEREIN (18.11.2026) |
