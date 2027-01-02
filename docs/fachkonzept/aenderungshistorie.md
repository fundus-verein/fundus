# Fachkonzept Fundus: Änderungshistorie

Was sich von Fassung zu Fassung geändert hat, neueste oben. Für die Arbeit braucht man sie fast nie: Verbindlich ist der Kapiteltext in [kapitel/](kapitel/). Bis v1.57 stand die Historie im Fachkonzept selbst; ab v1.58 (23.12.2026) steht sie nur hier. Die vollständigen Fassungen bis v1.57 liegen in den Projektunterlagen, alle späteren in der Git-Historie.

Den früheren Wortlaut der mit v1.55 aufgelösten Nachträge zeigt [nachtraege-bis-v1.54.md](nachtraege-bis-v1.54.md).

### Änderungen gegenüber v1.60
**PDF-Kontoauszüge der Bank hochladen, gebaut.**
- 10.7: PDF-Auszug als Nachweis neben camt; erkennen ohne KI, prüfen, Endsaldo als Kontoabgleich, jede Nummer einmal, Verweise zwischen PDF und Umsätzen.
- 11.7: Felder beim Einordnen, Ansicht mit Umsätzen, erledigt ohne Beleg.

### Änderungen gegenüber v1.59
**Post im Postausgang bearbeiten und Freigabe eines Briefs zurücknehmen, gebaut** (E-57).
- 11.3: wartende Nachrichten im Postausgang bearbeiten, freigeben und verwerfen; „Bearbeiten“ im Fenster „Ansehen“; Freigabe eines ungedruckten Einzelbriefs zurücknehmen.
- 5.4: neue Entität Freigabe-Rücknahme (`nachricht_ruecknahme`).
- 7.7, 8.3: Folgen und Grenzen bei Mahnung und Vorabankündigung.

### Änderungen gegenüber v1.58
**Schnittstelle für bewilligte Förderanträge, gebaut.** Eine Förderideen-Plattform des Vereins schickt bewilligte Anträge samt Beschluss an Fundus.
- 13.3, 13.7: zweiter Eingangsweg, Übernahme mit Beschluss in einem Schritt, Prüfungen, Bankverbindung erst nach Prüfung.
- 15.1: Schnittstelle mit Sicherheitstoken je Quelle.
- 4.3, 5.4.0, 11.6, 19.2: Recht, Entität Schnittstelle, Eingangsweg, Reiter Schnittstellen.
- 17.6, 21.3 (O23): Plattform als eigene Verarbeitung; offene Aufgaben des Vereins.

### Änderungen gegenüber v1.57
**Umzug ins Repository.** Keine fachliche Änderung.
- Das Fachkonzept liegt jetzt in `docs/fachkonzept/` und wird im selben Pull Request wie der Code geändert.
- Die Änderungshistorie ist aus dem Fachkonzept herausgelöst und mit den älteren Einträgen (bis v0.45) in dieser Datei zusammengeführt.
- Namen, Vermerke zu einzelnen Entscheidungen, Fundstellen der Satzung und Angaben, an denen man den ersten Verein erkennt, sind entfernt oder verallgemeinert. Der Verein heißt im Text „Beispielverein“, seine Werte bleiben als Beispiel stehen.
- 5.4.11, 7.2, 10.8, 23.4: Beispielbeträge durch erfundene Zahlen oder ein Verhältnis ersetzt.

### Änderungen gegenüber v1.56
**Ergebnisse des Audits, gebaut (alle 20 Punkte).** Jede Aussage steht an ihrer Stelle im Haupttext.
- 4.2, 4.3, 18.1: eigenes Recht für Geburtsdatum und Alter, nicht für die Kassenprüfung.
- 5.4, 6.1, 15.1: je Mitgliedsart einstellbar, ob sie im öffentlichen Antrag wählbar ist.
- 5.7 (I70), 5.12, 6.1, 6.6, 21.3 (O21): Mindestalter ab Werk 18, Geburtsdatum dann Pflicht.
- 5.12, 7.7, 7.9: Vereinskonto im Mahntext, GiroCode auf Mahnungen ab Werk an.
- 7.6: Beitragsvergleich nur für offene Geschäftsjahre, abgeschlossene über einen Filter.
- 8.2, 15.1: Mandat aus dem Online-Antrag wartet auf die Kasse.
- 9.2: ausgegraute Knöpfe nennen alle Gründe; Veranlagungszeitraum in Jahren.
- 10.6, 10.8, 10.13: „Beleg ergänzen“; Prüfung und Abschluss erst nach dem letzten Tag; Größe der Belege im Portal.
- 12.3, 13.4, 13.6: Umlauf vorzeitig nur mit Begründung; „in Abstimmung“ nur durch Eröffnen.
- 15.2, 15.4: Links nur an die Kontoadresse, Meldungen bei neuer Adresse und neuem Kennwort, Anzeige für Lastschriftzahler, Spamschutz, Zugriffsgrenzen, Fehlerseiten.
- 16, 19.2: gleiches Anfangsjahr aller Berichte; Regeln für Listen, Dialoge und Sprache.
- 17.3: Verarbeitungssperre wirkt überall; der Vermerk „fehlt noch“ (N-01) ist entfallen.
- 17.4: Löschen verschickter Nachrichten als nicht gebaut gekennzeichnet (neuer Befund).
- 17.8, 18.3, 18.4, 18.6, 19.1: Schutz vor Formeln in CSV; Notfallhandbuch als Entwurf.
- 21.1: E-47 und E-51 bis E-55 entschieden.
- Nicht übernommen, weil rein technisch: Datenbank ohne JIT und Zwischenspeicher beim Start; das steht in `docs/technik/`.

### Änderungen gegenüber v1.55
- 5.12, 6.2, 21.1, 21.3 (O22): Der Vorstand überträgt die Freigabe von Aufnahmen auf berechtigte Personen. Der Beschluss dazu steht noch aus; am gebauten Ablauf ändert sich nichts.

### Änderungen gegenüber v1.54
**Aufgeräumt.** Keine fachliche Änderung. Alle Absätze „Nachtrag v…“ sind aufgelöst: Der gültige Stand steht im Haupttext, Überholtes in `nachtraege-bis-v1.54.md` (mit Wortlaut, Ziel und Grund).
- 11.7: „Eingang bearbeiten“ aus fünf Schichten (21.11. bis 26.11.2026) zu einer Beschreibung zusammengeführt; Hauptklasse, weitere Klassen und Ordnungsklassen stehen bei der Klassifizierung; Reiter Eingang, Ablage, Postausgang statt der früheren Bereichsreiter; Ansehen und Fundus-Betrachter zusammen.
- 11.3, 11.4, 11.6, 11.9: Postausgang als Ablauf, Mahnungen und Vorabankündigungen im Ausgang, QR-Code fragt ab, was fehlt, Antworten ohne Partner, ein KI-Dienst für alle Dokumente; widersprechende ältere Sätze entfernt.
- 5.4.8: Nachrichtenbearbeitung und Rücklastschrift ↔ Nachricht als eigene Zeilen. 5.12: Zahlungsziel, Rechnungsnummer, GiroCode und Freigabe der Zuwendungsbestätigungen als Zeilen.
- 3, 4, 6 bis 10, 12 bis 15, 17 bis 19: Nachträge an die passende Stelle gesetzt, Dopplungen gestrichen.

### Änderungen gegenüber v1.53
**Abgleich mit dem Code (Audit 22.12.2026, zweiter Durchgang).** Keine fachliche Änderung, nur Angleichung an den gebauten Stand.
- 3.8, 3.9, 22: Stichtag-Regler nur, wo es ihn gibt; Zeitleiste und Prüfansicht als nicht gebaut gekennzeichnet.
- 4: Rechtematrix mit der Datenbank abgeglichen (zwölf neue Zeilen, Komplett-Export ohne zweite Person, Merkmale ohne Administration, Protokolle ohne Bereichsgrenze), dauerhafte Rechte der Stellvertretung, Prüfungszeitraum nur in den Berichten.
- 5.3: Rückfrage „erhalten oder ersetzen“ nur in „Ändern ab …“; Abläufe entscheiden selbst (vom 8.12.2026, nachgeholt).
- 5.4, 5.7: nicht gebaute Entitäten und Regeln gekennzeichnet (I26, I30, I40, I41); I34 entfallen.
- 5.12, 10.16, 19.1: Vorgaben an den Katalog angeglichen; Zeilen ohne Parameter als „fest“ oder „nicht gebaut“ gekennzeichnet.
- 6.2, 21.1: Widerspruch zur Aufnahme offengelegt: Satzung (Vorstand entscheidet) und gebauter Stand (Freigabe durch eine Person) nebeneinander; Klärung als O22. 6.6: nicht gebaut, außer Mindestalter.
- 7 bis 9: Mahngebühren, Ermäßigungsnachweise und Einzug der Dauerspende (O17) als nicht gebaut gekennzeichnet.
- 10.6.1, 11.9: Mistral bekommt ungeschwärzte Seitenbilder (E-41 bis E-43); der Text sagte das Gegenteil.
- 11.8: neu „Vom Dokument zum Ergebnis“ statt Vorgangsarten; dazu 5.4, 11.7, 19, 20, 21, 22.
- 12, 13, 14, 17.5, 18: nicht gebaute Varianten gekennzeichnet (geheime Abstimmung, Töpfe, Passkey, ODT/DOCX, zweite Person bei Exporten).
- 16, 19.2: Reiter nach dem heutigen Stand.
- 20: Umsatzabruf wahlweise statt „keine automatische Bankanbindung“.
- 21: O21 Minderjährige, O22 Aufnahme durch den Vorstand; 21.5 auf den heutigen Stand gekürzt; Kurzfassungen nachgezogen.
- Beschlossen am 22.12.2026, aber noch nicht gebaut und deshalb nur als Beschluss vermerkt: Mindestalter-Vorgabe 18 (5.12). Die übrigen Änderungen aus dem Audit-PR folgen mit eigenem Nachtrag.

Die Fassung v1.53 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.53.md`.

### Änderungen gegenüber v1.52
**Post, Rollen, Ablage.**
- 5.2: Partnerrollen neu: abgeleitete Rollen Organisation, Mitglied, Vorstand; übrige aus erweiterbarem Katalog (Lehrer/in, Schüler/in) mit von–bis; Abfrage `partner_rollen_am` (E-53); Rechte und Oberfläche (Partneransicht, Spalte in Partner- und Mitgliederliste, Mitglieder › Zahnrad › Partnerrollen).
- 11.3: Postausgang als Ablauf Freigeben › Versenden › Zur Post › Zugestellt mit Schrittleiste je Nachricht und Filter „Schritt“; Ausgang, Briefstapel, Aussendungen und Briefempfänger sind Knöpfe statt Reiter. Fachlich keine Änderung an Freigabe und Briefstapel.
- 11.6: Antworten auf Mails ohne bestätigten Partner an die Absenderadresse, nur mit neutralen Vorlagen; `nachricht.partner_id` darf bei Zweck `antwort` leer sein.
- 11.7: Hauptklasse plus weitere Klassen (strengste gilt für Recht, Aufbewahrung, externe Ablage), Ordnungsklassen als Schlagworte; Reiter Eingang (Spalte Herkunft) · Ablage (Plaketten, Filter Klasse und Bereich) · Postausgang; Portal-Dateien im Zahnrad.
- 19.2: Reiter und Zahnrad von Post & Dokumente und Mitglieder angepasst. Kurzfassung von Kapitel 11 angepasst.

Die Fassung v1.52 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.52.md`.

### Änderungen gegenüber v1.51
**Bank-Image aus der CI.**
- 10.7 (Bankabruf, neuer Unterpunkt *Betrieb*): Das Bank-Image wird in der CI gebaut und als `fundus-bank` aus der Registry geholt statt auf dem Server gebaut. Dazu Abhängigkeiten aktualisiert (nur kleine Sprünge), ohne fachliche Wirkung.

Die Fassung v1.51 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.51.md`.

### Änderungen gegenüber v1.50
**Eine Hausschrift: Inter.**
- 11.5 (Briefversand, Absatz Schriftgröße): Alle Ausgaben in einer Schrift (Inter): Briefe, Rechnungen, Zuwendungsbestätigungen, Eigenbelege, Berichte und Listen als PDF, Diagramme, Protokolle, Papiervorlagen, Portal und öffentliche Formulare (die Verwaltung hatte Inter schon). E-Mails nennen Inter vor Arial, ohne nachgeladene Schrift; XLSX/ODS haben Arial 10. Brief-Vorgabe 11 statt 12 pt; Anschrift höchstens 10 pt, bei Platzmangel bis 9 pt.
- 5.12 (05d): Zeile Erscheinungsbild: Vorgabe Schriftgröße 11 pt (Hausschrift Inter).
- 18.3: Exportdateien XLSX/ODS mit fester Standardschrift Arial 10.

Die Fassung v1.50 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.50.md`.

### Änderungen gegenüber v1.49
**Rücklagen ohne Bestand ausblenden, farbige Abruf-Knöpfe.**
- 10.9 (Anzeige): aufgelöste Rücklagen mit Stand 0 € ausgeblendet, Filter „Zeigen › auch aufgelöste (0 €)“; Rücklage ohne Bewegung bleibt sichtbar; kein Beenden oder Löschen (GoBD, Wiederbildung); Rücklagenspiegel und Kassenprüfungspaket unberührt.
- 19 (Startseite): „E-Mails abrufen“ und „Umsätze abrufen“ in der Hauptfarbe; in Maileingang und Kontoumsätzen grau.

Die Fassung v1.49 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.49.md`.

### Änderungen gegenüber v1.48
**Frei verfügbares Vermögen und Vermögensstrom im Sankey.**
- 10.9: Geldvermögen in drei Teilen: Rücklagen, nicht verwendete zweckgebundene Geldspenden (je Projekt Spenden minus Ausgaben, nie unter 0, ohne Doppelzählen mit Rücklagen desselben Projekts), frei verfügbar. 10.14: Vermögensübersicht mit eigener Zeile.
- 16 (Vermögen): Kennzahlzeile „Frei verfügbar … → …“ über dem Sankey; Überschuss und Fehlbetrag nach Bindungen aufgeteilt; Vermögensstrom unter dem Sankey (Schichten frei, Projektspenden, Rücklagen; Durchlauf gestaucht höchstens 48 px mit Bruchzeichen; Umschichtung; übrige Zu-/Abgänge; ohne Strom bei Filter oder negativem Stand); Wasserfall, Monatssäulen und Tabellen in drei Teilen. Kurzfassung angepasst.
- 23.4: Bestand in voller Breite verworfen.

Die Fassung v1.48 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.48.md`.

### Änderungen gegenüber v1.47
**Startseite in drei Spalten, Abruf-Knöpfe in den Kacheln, Umsatzabruf ohne Rückfrage.**
- 19 (Startseite): links Posteingang (mit „E-Mails abrufen“), Wiedervorlagen, Termine, Zuletzt bearbeitet; Mitte Zu erledigen; rechts Kontenstände je Konto mit Summe (mit „Umsätze abrufen“), Mitglieder, Beiträge überfällig. Kennzahlenzeile entfällt. 1024–1279 px zwei Spalten. Reiter um „Pflichtenkalender“ ergänzt. Kacheln nebeneinander: Startseite als begründete Ausnahme von höchstens zwei Kacheln je Zeile.
- 10.7: „Umsätze abrufen“ auch in der Kachel „Kontenstände“, ohne Rückfrage; Hinweis im Tooltip, ohne Recht ausgegraut.

Die Fassung v1.47 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.47.md`.

### Änderungen gegenüber v1.46
**Schriftgröße in Briefen als Vereinsparameter.**
- 11.3: Brieftext in `verein.schriftgroesse` (10 bis 14 pt, Vorgabe 12 pt, vorher fest 11 pt); Anschrift einen Punkt kleiner, höchstens 11 pt, bei Platzmangel bis 10 pt; Zeilenabstand, Kopf, Fuß und DIN-Felder unverändert; nur Briefe und Briefstapel.
- 5.4.0 (05b): Erscheinungsbild um „Schriftgröße des Brieftextes“ ergänzt; 5.12 (05d): Zeile Erscheinungsbild mit Vorgabe 12 pt.

Die Fassung v1.46 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.46.md`.

### Änderungen gegenüber v1.45
**Rücklastschrift und Entgelt der Bank in zwei Zeilen.**
- 8.4: „Umsatz buchen“ legt bei bekanntem Entgelt der Bank (Chrgs, sonst Unterschied zu InstdAmt bzw. zum Einzug) zwei Zeilen an: Betrag ohne Entgelt (Kategorie der Beitragsart bzw. früherer Buchungen an die IBAN) und Entgelt („Rücklastschriftgebühr“ oder „Entgelt der Bank“); gilt für jede Abbuchung mit Entgelt; Weiterbelastung bleibt getrennt.
- 10.7: Punkt „Entgelt der Bank als eigene Zeile“.
- 5.12 (05d): Parameter `kassenbuch.kategorie_bankgebuehr` (Vorgabe „Bankgebühr; Bankgebühr Rücklastschrift“, erste vorhandene gilt).

Die Fassung v1.45 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.45.md`.

### Änderungen gegenüber v1.44
**Zahlungseingänge ohne festgeschriebene Buchungen, E-Mail als Brief nachsenden.**
- 7.5: Keine Vorschläge für Eingänge aus festgeschriebenen Buchungen (fehlen in Standardansicht und Arbeitsliste, unter „alle“ mit Vermerk „festgeschrieben, nur von Hand“, am Mitgliedskonto ohne Gewichtung hinten); von Hand weiter zuordenbar.
- 11.3: Gesendete oder unzustellbare E-Mail als Brief nachsenden (neue Nachricht mit Verweis, E-Mail bleibt Nachweis, Hinweissatz als Vereinsparameter); 5.4.8: `nachricht.nachgesandt_von`; 5.12 (05d): `kommunikation.nachsendung_hinweis`.

Die Fassung v1.44 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.44.md`.

### Änderungen gegenüber v1.43
**Kündigung aus dem Posteingang.**
- 6.2: Austritt zum Ende des laufenden Geschäftsjahres ohne Kommentar, auch wenn die Satzungsfrist nicht reicht; Fundus vermerkt die Abweichung im Kommentar des Vorgangs (Änderungsprotokoll); andere Tage vor dem Satzungstermin weiter mit Kommentar; spätere erfasste Einträge halten die Kündigung nicht auf.
- 11.7: Kündigung aus dem Posteingang in einem Schritt (Mitglied nach Absendername, Adresse hinterlegen, Zeitpunkt, Beitrag und Mandat beenden, Bestätigung ohne Bearbeitungsdialog in den Ausgang, eine Transaktion).
- 11.3, 11.7, 11.8: An den Ablauf in einem Schritt angeglichen: „Kündigungsbestätigung“ (11.3) aus dem Posteingang ohne Bearbeitungsfenster in den Ausgang; Einleitung „Weiter nach dem Einordnen“, „Im Eingang bis zum Ende“ und „Kündigung und Stammdatenänderung aus einem Dokument“ ohne Umweg über die Partneransicht.

Die Fassung v1.43 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.43.md`.

### Änderungen gegenüber v1.42
**Prüfschritt im Beitragslauf.**
- 7.4: Prüfpunkte nennen bei Lastschrift ohne nutzbares Mandat den Mandatsstand am Fälligkeitstag (mit Grund und Datum, nach Rücklastschrift Rückgabegrund, Anschreiben, Mahnsperre, Mandatsbitte); Sammelaktionen „Neues Mandat erbitten“ und „Auf Überweisung umstellen“ (Begründung Pflicht, Mandat bleibt unverändert).

Die Fassung v1.42 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.42.md`.

### Änderungen gegenüber v1.41
**Bankabruf und lesbares Änderungsprotokoll.**
- 10.7: Bankabruf (wahlweise) per AqBanking-Container (FinTS, camt.052, automatisch zu Uhrzeiten oder auf Knopfdruck; PIN nur im Container, nur Dateiaustausch, keine Zahlungen; TAN-Freigabe per App; Herzschlag mit rotem Streifen); 5.12: Parameter `kassenbuch.bankabruf_uhrzeiten` und `kassenbuch.bankabruf_tage`.
- 18.1: Änderungsprotokoll fachlich lesbar (Reiter „Änderungen“ je fachlichem Schritt eine Zeile, „… geändert ab D“, Vorgang, fachliche Feldnamen und Verweise, Grund nur bei besonderen Arten; IBAN gekürzt nur mit Recht „Bankdaten sehen“; erweiterter Umfang des Reiters); 3: Hinweis darauf; 22: Begriff „Schritt“.

Die Fassung v1.41 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.41.md`.

### Änderungen gegenüber v1.40
**Hintergrunddienst, Dokumente im Eingang, Mehrfachauswahl (7./8.12.2026).**
- 18.2: Hinweis „Hintergrunddienst läuft nicht“ (roter Streifen; Lebenszeichen als Datei im gemeinsamen Dateispeicher, kein Docker-Zugriff, Sicherung ohne Lebenszeichen); 11.9: KI-Stand des Hintergrunds aus dem Lebenszeichen.
- 11.6, 11.7: Dokumentliste beginnt im Eingang; „E-Mails abrufen“ auch dort.
- 19.2: Mehrfachauswahl in Arbeitslisten: Sammelaktionen für markierte Zeilen in 22 weiteren Listen (Tabelle), je Zeile mit denselben Regeln wie der Einzelschritt, Übersprungene mit Grund in einer Meldung, Nachrichten nur über den Ausgang; bewusst ohne Mehrfachauswahl bleiben Listen mit Einzelprüfung. Kurze Verweise in 7.7, 9.2, 10.13, 11.5/11.6 und 17.4.

Die Fassung v1.40 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.40.md`.

### Änderungen gegenüber v1.39
**Statistik verlinkt auf gefilterte Listen.**
- 16 (Statistik): Anzahlen und Beträge verlinken auf die Liste mit passenden Filtern (nur mit Leserecht); „Codes auf Briefen“ ohne Links (Datenschutz); Statistik schneller (eine Abfrage je Tabelle für alle drei Jahre).
- 7.8: neue Liste „Alle Forderungen“ (nur lesend).
- 8.3: neue Übersicht „Alle Läufe“.
- 6.4: Mitgliederliste mit Filtern Ende wirksam, Alter, Jahresbeitrag, Wohnort.
- 9.1, 12.4, 13.4, 14.2: neue Listenfilter.

Die Fassung v1.39 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.39.md`.

### Änderungen gegenüber v1.38
**Vermögensstatistik und Austrittsstatistik.**
- 16 (Statistik): Zusammenführungen getrennt von Austritten (eigene Zeile „Zusammenführungen (Dubletten)“), Grund „unbekannt (Altsystem)“, vorgemerkte Austritte zum Jahresende („davon Austritt zum Jahresende vorgemerkt“).
- 16 (Vermögen): Sankey ohne Bestand (Fehlbetrag aus dem / Überschuss ins Vermögen, lineare Skala, Mindestbreite 2 px, Beschriftung wie Tabellenzeilen); neuer Wasserfall vom Anfangs- zum Endbestand; „Ausgleich“ zwischen Sphären entfällt; Filter und Prüfpfad angepasst.
- 23.4 neu: Logarithmische Skala im Sankey verworfen.

Die Fassung v1.38 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.38.md`.

### Änderungen gegenüber v1.37
**Jahresabschluss, Massenlöschung, Export ohne Freigabe.**
- 4.2: Freigaben „Export mit Bankdaten“ und „Komplett-Export“ ohne Wirkung; Ausgleich über das Zugriffsprotokoll.
- 5.12: Freigabe Jahresabschluss verweist auf 10.8; Export-Freigaben im Beispielverein „ohne Wirkung“.
- 10.8: Geschäftsjahr mit Zur Prüfung geben, Wieder öffnen, Abschließen (Grundlage, Prüfhinweise, Zweitfreigabe oder Nachkontrolle); Abschluss endgültig.
- 17.4: Sammellöschungen (Bankdaten nach Frist, abgelaufene Merkmalswerte) mit Freigabe „Massenlöschung“ und Momentaufnahme der fälligen Datensätze.
- 18.1: Herunterladen der Lastschriftdatei wird protokolliert.

### Änderungen gegenüber v1.36
**Verknüpfungen, Versandwege, Suchsprache, einheitliche Masken.**
- 7.8: Sprünge aus dem Mitgliedskonto (Zahlung, Buchung, Lastschriftlauf, Rücklastschrift, Mahnung, Beschluss, zahlender Partner) und „Zahlung zuordnen …“ je offener Forderung.
- 7.9: Rechnung ↔ Zahlung (Tag, Buchung, „Zahlung suchen“).
- 8.3: Verbindungen zwischen Beitragslauf, Lastschriftlauf, Sammelgutschrift und Rückbuchung.
- 11.4: Versandwege verdichtet (Grundweg plus Abweichungen; Zeile „Versand“ in der Übersicht, Reiter Kommunikation; „Alles per Brief/E-Mail“).
- 16: Systemstatistik als PDF, XLSX und ODS (Berichtsart „system“).
- 19.2: Querverweise ergänzt, eine Regel für Links (Seitenleiste überall), Suchsprache (`*`, `?`, Listen, ä = ae, unscharf nachrangig, `~` erzwingt), einheitliche Masken.
- 5d: Vereinsparameter „Suche: Ähnlichkeit“ (`suche.aehnlichkeit`, 60 %).

Die Fassung v1.36 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.36.md`.

### Änderungen gegenüber v1.35
**Offene Nachträge eingepflegt.**
- 10.6.2 neu: Rechnung per GiroCode bezahlen: Knopf „Bezahlen“ an Belegen ohne Buchung mit IBAN, Inhalt des EPC-QR, Gründe ohne Code, Warnungen (geänderte oder erste IBAN, doppelte Rechnung), keine Vier-Augen-Freigabe, „Als bezahlt kennzeichnen“ (Stand „überwiesen“), Zahlungsreferenz am Beleg, Zugriffsprotokoll. 10.6.1: „Überweisungsentwurf mit Vier-Augen-Freigabe“ ersetzt durch GiroCode.
- 5.4 Entitätenkatalog, Beleg: Rechnungsnummer, Zahlungsreferenz, IBAN des Zahlungsempfängers, bezahlt am/von.
- 4.3 Rechtematrix: Zeilen „Eingangsrechnung per GiroCode bezahlen“ (Kasse) und „Wiedervorlagen anlegen und bearbeiten“ (6.4; Prüfer nur lesend, „nur Vorstand“ nur für den Vorstand).
- 11.7: Absatz „Stand 27.11.“ zu Kündigung und Stammdatenänderung aus einem Dokument an „Im Eingang bis zum Ende“ (5.12.2026) angeglichen.
- 11.7 (Prüfen ohne KI): „Adressdienst“ durch „Adressverzeichnis“ ersetzt.
- Nicht eingepflegt: Schnittstelle für Förderanträge (noch nicht gemergt).

Die Fassung v1.35 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.35.md`.

### Änderungen gegenüber v1.34
**Beitrag am Partner, Beitragsfreiheit, Ausbuchen durch die Kasse.**
- 7.2: Beitragsvereinbarung vereinbaren, „Ändern ab …“ und neu „Beitragsfrei stellen …“ direkt in der Partneransicht (Grund Pflicht, Datum mit Beginn des laufenden Beitragsjahres bzw. Eintritt vorbelegt); bei Härtefällen der übliche Weg statt Ausbuchen.
- 7.6: Klärung direkt nach „Ändern ab …“ und „Beitragsfrei stellen …“; verschobener Fall als Knopf „Beitrag … klären“ an der Beitragszeile.
- 7.10: Ausbuchen ersetzt die bisherige Regel „nur nach der letzten Mahnstufe und Vorlage an den Vorstand“: auch vorher durch die Kasse, je Forderung im Mitgliedskonto oder je Fall in der Mahnliste; Beschluss wahlweise, sonst Zweitfreigabe bzw. Nachkontrolle; nicht im laufenden Lastschriftlauf.
- 4.3: Zeile „Forderung ausbuchen“ in der Rechtematrix (Kasse).

Die Fassung v1.34 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.34.md`.

### Änderungen gegenüber v1.33
**Eigene Vorlagen, Kündigung im Eingang bis zum Ende, Hinweis „im Ausgang“.**
- 11.3: Standardvorlage (genau eine je Zweck und Kanal, vorbelegt und von Automatiken genommen) und eigene Vorlagen (benannt, nie vorbelegt oder automatisch verschickt, „Als Vorlage speichern …“, „Nicht mehr anbieten“); Übergang für bisher mehrfache Vorlagen. Antwort trägt jetzt den Zweck der gewählten Vorlage. Neuer Hinweis „✉ N im Ausgang“ auf jeder Seite.
- 4.3: Recht „Nachrichten an einzelne Personen schreiben“ umfasst eigene Vorlagen.
- 5.4.8: Zweck einer Antwort, höchstens eine Antwort je Mail.
- 11.6: Partner im Mailfenster; Absenderprüfung, ursprünglicher Absender bei Weiterleitungen, Antwort nur an die bekannte Adresse.
- 11.7: Im Eingang bis zum Ende: Partneransicht im Seitenpanel nach dem Einordnen (Kündigung, Papier-Mandat, Stammdatenänderung); „Betrifft“ mit dem Partner der Mail vorbelegt.
- 6.2: Kündigung: Beitrag klären (Erstattung, Verzicht, später) und Kündigungsbestätigung als Antwort auf die Eingangsmail.
- 7.6: Klärungsfall nach Kündigung im Kündigungsablauf entscheidbar.

Die Fassung v1.33 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.33.md`.

### Änderungen gegenüber v1.32
**Vorschauen in den Ansehen-Dialogen.**
- 11.7: neuer Nachtrag „Ansehen zeigt jede Datei lesbar“: dieselbe Vorschau wie beim Einordnen, auch für erledigte Dokumente (E-Mail, Kontoauszug, E-Rechnung lesbar); TIFF wird beim Ansehen als PDF gezeigt, gespeichert und heruntergeladen wird nur das Original; Fundus-Betrachter über der aktuellen Seite statt roher Datei in allen Masken mit Dokumentverweis; Sichtbarkeit nach Dokumentklasse.
- 10.6: lesbare Fassung der E-Rechnung wird bei jedem Ansehen aus dem Original erzeugt, nicht gespeichert.
- 12.4: neue Funktion „Herkunft im Beschluss“ (Antrag, Abstimmung mit Stimmen je Person, Versammlung bzw. Sitzung, verlinkt).
- 7.9: PDF und XML einer Rechnung öffnen im Fundus-Betrachter.

Die Fassung v1.32 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.32.md`.

### Änderungen gegenüber v1.31
**Infrastruktur vereinfachen: Nachträge.**
- 18.7 Aktualisierung: Adressverzeichnis lädt, sobald die Adressprüfung eingeschaltet ist; Quelle (deutscher OSM-Auszug) vorgegeben, abweichend eintragbar, leere Quelle schaltet das Laden ab. Stand in der Verwaltung: bei ausgeschalteter Adressprüfung kein nächster Ladetermin.
- 18.2: Satz zur Umsetzung der Datensicherung (nur Docker auf dem Server, Werkzeuge aus dem Fundus-Image, Cloud-Zugang verschlüsselt in jeder Sicherung); Tabelle unverändert.
- 11.9: lokales Sprachmodell ist wahlweise Komponente der Installation.

Die Fassung v1.31 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.31.md`.

### Änderungen gegenüber v1.30
**Sammelgutschrift mit Mehrbetrag; Rücklastschrift anschreiben; Versandweg im Ausgang.**
- 8.3: Sammelgutschrift darf einen Sammelauftrag übersteigen (von Hand ergänzter Einzug); Mehrbetrag bleibt offener Eingang; bei Unklarheit keine Zuordnung, Gutschrift unter dem Sammelauftrag nie.
- 8.4: neuer Punkt „Zahler anschreiben“: „Mitteilung zur Rücklastschrift“ je Zahler aus „Rücklastschriften klären“, Absatz je Rückgabegrund, bei MD07 kein Schreiben; setzt Mahnsperre; Folgeaktion „neue Bankverbindung bitten“ verweist darauf.
- 5.12: neuer Parameter `lastschrift.ruecklastschrift_mahnsperre_tage` (Vorgabe 14).
- 11.3: Ausgang: „Versandweg ändern“ (E-Mail ↔ Brief nach Kanalwahl; Ergänzung zu E-48 entschieden); Anlasstabelle um „Rücklastschrift anschreiben“ ergänzt.
- 5.4: `nachricht_bearbeitung.kanal_vorher`, Zuordnung `ruecklastschrift_mitteilung`.

Die Fassung v1.30 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.30.md`.

### Änderungen gegenüber v1.29
**Pflichtenkalender für Abgabe- und Meldepflichten.**
- 12.2: neuer Punkt „Pflichtenkalender“: mitgelieferter Katalog der Abgabe-, Melde- und Zahlungspflichten (u. a. Gemeinnützigkeit, KSK, Transparenzregister, GEMA, Tombola, Ausschank); unter Start › Pflichtenkalender übernommen als gewöhnliche Wiedervorlage mit Schlüssel der Pflicht, je Pflicht höchstens eine offene; Anlass-Pflichten einmalig; Steuererklärung jährlich. Gedächtnisstütze, keine Rechtsberatung. Nicht gebaut: Hinweise aus dem Kassenbuch und Checkliste an der Veranstaltung.
- 5.4 Wiedervorlage: optional Schlüssel einer Pflicht aus dem Pflichtenkalender.
- 22: Glossarbegriff „Pflichtenkalender“.

Die Fassung v1.29 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.29.md`.

### Änderungen gegenüber v1.28
**Kacheln ohne Überlauf.**
- 19.2: neuer Absatz „Kacheln nebeneinander“: höchstens zwei Kacheln je Zeile, breite Tabellen (ab fünf Spalten) über die ganze Zeile, nichts läuft über Kachel, Zelle oder Knopf, auf dem Handy rollt die Tabelle in der Kachel; Startseite ab 1280 px drei Spalten, darunter zwei; Bereichsnamen in der Seitenleiste ungekürzt. Bekräftigt: Listen passen bei 1280 px ohne Seitwärtsrollen, zu breite Spalten werden zweizeilig zusammengelegt.

Die Fassung v1.28 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.28.md`.

### Änderungen gegenüber v1.27
**Ausgehende Post in einer Struktur: Weiterleitungen und Antworten auf Kontaktanfragen sind Nachrichten.**
- 11.3 Postausgang: Weiterleitungen und Antworten auf Kontaktanfragen als Nachrichten mit eigener Art; Empfänger ohne Partner mit Benutzername oder Adresse; Stand aus einer zentralen Stichtagsfunktion; nur Systemmails bleiben getrennt.
- 11.3 Ausgang: Weiterleitungen (Betreff, Begleittext) und Antworten auf Kontaktanfragen lassen sich vor der Freigabe bearbeiten.
- 11.6 Weiterleiten: Weiterleitung an einen Partner steht in seinem Kommunikationsverlauf und in der Auskunft nach Art. 15 DSGVO; an Benutzer oder freie Adressen nur im Postausgang.
- 11.6 und 15.1: Antwort auf eine Kontaktanfrage ist eine Nachricht ohne Partner, verknüpft mit dem Formulareingang, im Ausgang bearbeitbar.

Die Fassung v1.27 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.27.md`.

### Änderungen gegenüber v1.26
**Vergleichsschärfe in der Stammdatenpflege, sichtbare Aktionen, zentrale Abfrageregeln, Datenmodell-Durchsicht.**
- 5.12 und 6.4: Dublettenprüfung mit „Vergleichsschärfe“ in Prozent (Vorgabe 80 %) statt Empfindlichkeit; auch IBAN und Listen-Import; Regler „Vergleichsschärfe“ für Dubletten, Adressabgleich und Gleiche E-Mail, keiner für Gleiche IBAN.
- 18.7: Treffer-Schwelle per Regler, „sicher abweichend“ wandert mit; Abgleich hebt Treffer bis 40 % auf.
- 19 und 8.2: Aktionen nicht hinter ⋯ verstecken; Mandatsaktionen direkt an der Mandatszeile.
- 7.10: wartende und wirksame Ausbuchung; offener Betrag an genau einer Stelle gerechnet.
- 8.2: nutzbares Mandat = aktiv und am Tag nicht verfallen. 8.3 Schritt 5: Nachprüfung auch auf Verfall und beantragte Ausbuchung.
- 11.4 (und 5.4.1): Reihenfolge der Anschriften (Postanschrift zuerst, Rechnungen Rechnungsanschrift, Statistik Wohnanschrift); welche E-Mail-Adresse gilt.
- 11.3: Postausgang zeigt auch Antworten auf Kontaktanfragen.
- 5.4.1: angezeigter Name eines Partners zum Stichtag; Gemeinsamkeit hat mindestens zwei Partner und wächst nicht.
- 6.4: Mitgliedsjubiläen für alle Mitgliedsarten; Mitglied am Stichtag = aktiv oder ruhend, auch für Anlässe, Dokumentliste, Briefempfänger.

Die Fassung v1.26 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.26.md`.

### Änderungen gegenüber v1.25
**Aussendungen: Klärungshinweis an Briefen, Hinweis beim Herausnehmen aus der Beitragsinformation.**
- 11.3: Aufteilung nach Kanal nennt Klärungsfälle (keine zustellbare E-Mail-Adresse) beim Ausweichweg, z. B. „2 Brief (davon 2 ohne zustellbare E-Mail-Adresse)“; Herausgenommene zählen nie als Klärungsfall; nur Hinweis.
- 11.3: Herausnehmen bei der Beitragsinformation warnt, dass die Person in „Beitragsinformation offen“ bleibt (gewollt).
- 7.4 Schritt 5: Herausgenommene bleiben in „Beitragsinformation offen“.

Die Fassung v1.25 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.25.md`.

### Änderungen gegenüber v1.24
**Wiedervorlagen für alles (Person oder Rolle, Wiederholung, Bezug auf alle Akten), Aufgaben des Vorstands darin aufgegangen, Startseite neu gestaltet.**
- 5.4: Wiedervorlage erweitert (Titel, zuständig Person oder Rolle, Bemerkung, Stand mit Grund, Wiederholung, „nur Vorstand“, Bezug auf alle Akten); Aufgabe verweist auf Wiedervorlage.
- 6.4: Wiedervorlagen an allen Akten, gesammelt unter Start › Wiedervorlagen; Regeln der Wiedervorlage (Zuständigkeit, Wiederholung, Abschluss, Sichtbarkeit, Rechte, Hinweis, Datenschutz).
- 12.2: Aufgaben sind Wiedervorlagen „nur Vorstand“; Kurzfassung angepasst.
- 19 und 19.2: Startseite neu (Kennzahlen, Meine Wiedervorlagen, Zu erledigen, Nächste Termine, Zuletzt bearbeitet; Reiter „Übersicht | Wiedervorlagen“); Kurzfassung angepasst.

Die Fassung v1.24 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.24.md`.

### Änderungen gegenüber v1.23
**Postausgang: Gesamtansicht aller ausgehenden Post mit Stand (11.3).**
- 11.3: neuer Punkt „Postausgang“ (alle ausgehenden Mails, Briefe, Systemmails und Weiterleitungen mit hergeleitetem Stand; nur lesend; Ausgang bleibt Arbeitsliste für die Freigabe); Kurzfassung ergänzt.
- 19.2: Reiter „Postausgang“ unter Post & Dokumente nach „Aussendungen“, vor „Briefstapel“.

Die Fassung v1.23 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.23.md`.

### Änderungen gegenüber v1.22
**Dialoge vereinheitlicht (1.12.2026):** Ändern ab und Beenden, Stichtag, Begründung, Bankfelder, Dokument- und Partnerauswahl, Schreib-Dialoge; Antwort auf Kontaktanfragen über den Ausgang (11.6, 15.1); Dokumentauswahl beachtet die Sichtbarkeit (4.3).
- Nachträge in 3.8, 4.3, 6.4, 10.8, 11.3, 11.6 und 15.1.

Die Fassung v1.22 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.22.md`.

### Änderungen gegenüber v1.21
**Antwortmail wie persönliche Mail, Vorschau im Vorlagen-Dialog.**
- 11.3/11.6: Antworten aus dem Postfach im Dialog der persönlichen Nachricht (alle E-Mail-Vorlagen, Betreff „Re: …“, Zweck bleibt „Antwort“). Vorschau-Knöpfe für E-Mail und Brief in „Neue Fassung“ und „Vorlage anlegen“.

Die Fassung v1.21 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.21.md`.

### Änderungen gegenüber v1.20
**Alle Stammdatenfelder in den Listen, Quelle des Adressverzeichnisses.**
- 6.4: alle Stammdatenfelder in Mitglieder- und Partnerliste als Spalte, Filter und Export, auch in gespeicherten Filtern (ohne Bankdaten und Merkmale mit eigener Sichtbarkeit); Bankdaten nur mit Recht „Bankdaten sehen“, IBAN gekürzt.
- 18.3: IBAN nie im Listenexport; volle IBAN nur in Partneransicht (protokolliert), Zahlungsdateien und Vereins-Export.
- 5.12: Betriebseinstellung „Adressdienst“ ersetzt durch „Quelle des Adressverzeichnisses“ (eigenes Verzeichnis im Schema `adressen` aus Photon-Dump, `.env` `ADRESSVERZEICHNIS_QUELLE`; Photon-Dienst entfällt).

Die Fassung v1.20 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.20.md`.

### Änderungen gegenüber v1.19
**Eigenes Adressverzeichnis, Adressabgleich genauer, Stammdatenpflege (E-55).**
- 18.7: Überschrift „Adressprüfung mit eigenem Adressverzeichnis“: bundesweites Verzeichnis aus OpenStreetMap in der Fundus-Datenbank statt Photon-Dienst; tippfehlertolerante Vorschläge; neue Gründe für „nicht gefunden“ (Umkreis, Rand, Gebiet entfallen), eigene Gruppe „Hausnummer unbekannt“, neuer Grund „Hausnummer unplausibel“; Schreibweise (Akzente, kurze Namen), Hausnummer entscheidet die Postleitzahl, Schreibvarianten und Abkürzungen; Hintergrundabgleich ohne Pause und ohne „Fortsetzen“; monatliches Laden mit zwei Beständen; Kasten „Adressverzeichnis: Stand“.
- 6.4: Offene Posten der Dublette gehen beim Zusammenführen automatisch über; nicht eingereichter Lastschriftlauf hindert. Neuer Reiter „Stammdatenpflege“ (Adressabgleich, Dubletten, gleiche E-Mail, gleiche IBAN) mit Schiebereglern und Seitenpanel.
- 5.4.1: neue Entität Gemeinsamkeit.
- 21.3: O19 erledigt; neuer Punkt O20 (fehlertolerante Personensuche, Idee). 6.4, 15.1, 21.4, Glossar: „Adressdienst“ durch „Adressverzeichnis“ ersetzt.

Die Fassung v1.19 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.19.md`.

### Änderungen gegenüber v1.18
**Schreibweise der Straße, eigenes Adressverzeichnis.**
- 18.7: Abkürzung, Groß-/Kleinschreibung und Leerzeichen in Quadraten gelten als gleich (bestätigt); andere Zusammen-, Getrennt- oder Bindestrichschreibung ist sicher abweichend; zweite Anfrage in der anderen Schreibweise bei „nicht gefunden“.
- 21.3: neuer offener Punkt O19 „Eigenes Adressverzeichnis statt Photon“ (bundesweit, Bau erst nach Freigabe).

Die Fassung v1.18 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.18.md`.

### Änderungen gegenüber v1.17
**Zeitpläne und Live-Zahlen.**
- 8.2: Mandatsverfall nachts vermerken, Arbeitsliste „Mandat verfällt bald“, Parameter Vorwarnung.
- 10.8: Automatisch festschreiben am Ende der Frist, Vorgabe aus.
- 18.7: Adressabgleich regelmäßig, Vorgabe nur von Hand.
- 19.2: Reiterzahlen nach eigener Änderung sofort aktuell.

Die Fassung v1.17 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.17.md`.

### Änderungen gegenüber v1.16
**Adressabgleich im Hintergrund, Gründe für „nicht gefunden“, Alt-Hinweise.**
- 18.7: Massenabgleich im Hintergrund mit Rückmeldung an den Starter; Grund für „nicht gefunden“ (Straße fehlt, Rand, außerhalb, Ort unbekannt, unvollständig), Gruppen „bitte prüfen“ und „außerhalb“.
- 19.2: Alt gedrückt halten zeigt die Tasten der Reiter.

Die Fassung v1.16 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.16.md`.

### Änderungen gegenüber v1.15
**Verwaltung als App (E-54).**
- 19.2: Verwaltung als Web-App installierbar, Seitenwechsel ohne Neuladen, kein Vorladen, kein Offline-Betrieb, auf dem Gerät nur Programmteile; Abmelden leert den Browser-Zwischenspeicher.
- 20: Abgrenzung „keine eigene Vereins-App“ um die installierbare Web-App ergänzt.

Die Fassung v1.15 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.15.md`.

### Änderungen gegenüber v1.14
**Rückfrage, Kontextpflicht, Stichtagsfunktionen (30.11.2026; E-52, E-53).**
- 19: Rückfrage vor dem Verwerfen ungespeicherter Änderungen in Bearbeitungsfenstern.
- 3.8, 18.1: Jede Änderung gehört zu einem Vorgang, auch technische Schreibzugriffe auf Benutzerkonten; Kontextpflicht der Datenbank (E-52), in Tests an, im Betrieb vorerst aus.
- 5.4.2, 6.2: Mitgliedschaft, Eintritt und Austritt am Stichtag aus einer Regel in der Datenbank (E-53).

Die Fassung v1.14 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.14.md`.

### Änderungen gegenüber v1.13
**Upload-Grenze einstellbar.**
- 11.7: Upload-Grenze je Dokument per `.env` einstellbar (`FUNDUS_HOCHLADEN_MB`), gestückeltes Hochladen geprüft und zurückgestellt.

Die Fassung v1.13 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.13.md`.

### Änderungen gegenüber v1.12
**Auslagen verweisen auf Bankverbindung, 28.11..**
- 10.13: Erstattung an eine Bankverbindung der Person; neue IBAN wird Bankverbindung ohne Mandat (gleiche wird wiederverwendet); Prüfung mit dem Antrag (I21), keine eigene Freigabe; Überweisungsdatei und Auszahlungsanzeige lesen IBAN und Inhaber aus der Bankverbindung.
- 5.4 (Auslagenantrag): Verweis auf die Bankverbindung statt Momentaufnahme des Auszahlungskontos; Altanträge behalten die Momentaufnahme, nie beides (CHECK).
- 17.4: Erstattungskonto folgt den Löschregeln der Bankverbindung; am Antrag bleiben Betrag, Positionen, Belege.
- 21.3: Neuer offener Punkt O18 (Löschfrist für Bankdaten ignoriert offene Auslagen und Förder-Auszahlungen).

Die Fassung v1.12 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.12.md`.

### Änderungen gegenüber v1.11
**Abkürzungen in Masken, develop 28.11. (Kassenbuch-Paket und Pakete 1–5).**
- 10.7, 7.5, 9.1, 5.12: „Buchen und nächster“; Beitrag gleich beim Buchen zuordnen, Sammelaktion „Als Beitrag buchen“; Geldspende beim Buchen mit neuem Vereinsparameter `spenden.kategorien` (Vorgabe „Spenden“), Spender nur vorgeschlagen.
- 8.4, 10.7: „Als Rücklastschrift übernehmen“ an erkannten Rückläufern in den Kontoumsätzen.
- 6.4: Personennamen auch in Mandats-, Zahlungseingangs-, Spenden- und Antragslisten verlinkt; Partner im Dialog anlegen per „+“ am Partner-Suchfeld. 4.3: Neuanlage mit dem Recht des umgebenden Dialogs.
- 9.1: Gruppe „Spenden“ in der Partneransicht mit Summen, letzten Spenden, Bestätigungen und Knöpfen.
- 8.2, 11.3: „Neues Mandat erbitten …“ bei verfallenem oder gesperrtem Mandat, neuer Kommunikationszweck `mandat_erbitten`.
- 11.3: Freigeben, „Freigeben und nächste“ und Verwerfen im Fenster „Ansehen“ des Ausgangs. 11.6: „Anhang einordnen“ an Mails mit genau einem PDF-Anhang. 11.7: Nach dem Einordnen weiter zu Kündigung bzw. SEPA-Mandat erfassen; Einordnen-Dialog zweispaltig.
- 13.7, 10.13, 5.4: Förder-Auszahlung mit Weg; Überweisungsdatei über die Bankverbindung des Empfängers statt IBAN-Kopie, Buchen mit Antrag und Projekt vorbelegt.
- 19: Enter in Listen ohne „Ansehen“, Strg+Enter löst „… und nächste“ aus, ←/→ auch in Mail- und Dokumentansicht; Schnellsuche „Person suchen“ mit Strg+K; Reiter per Alt+1 … 9, Begründung gegen Strg+Ziffer.

Die Fassung v1.11 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.11.md`.

### Änderungen gegenüber v1.10
**Eigenbeleg-PDF ohne Unterschriftsfelder.**
- 10.6: Das Eigenbeleg-PDF zeigt, wer ihn wann angelegt hat, und braucht keine Unterschrift (Nachweis im Änderungsprotokoll); Unterschriftsfelder nur bei eingeschaltetem Vereinsparameter, sonst Hinweis „elektronisch in Fundus erstellt, gültig ohne Unterschrift, Nachweis im Änderungsprotokoll“. Bereits abgelegte PDFs bleiben unverändert.
- 5.12: Neuer Vereinsparameter `kassenbuch.eigenbeleg_unterschriftsfelder` (Ja/Nein, Vorgabe Nein, Stichtag Tag, an dem das PDF entsteht).
- Unverändert: Kassenzählprotokoll (10.7) und Versammlungsprotokoll (14) behalten ihre Unterschriftsfelder.

Die Fassung v1.10 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.10.md`.

### Änderungen gegenüber v1.09
**Buchungsansicht: Eigenbeleg, Beitrag zuordnen, aufgeräumte Knöpfe.**
- 10.6: Eigenbeleg direkt aus der Ansicht einer nicht festgeschriebenen Buchung anlegen, im selben Schritt zugeordnet; vorbelegt mit Datum der Buchung, offenem Restbetrag (ohne Sammelbelege, leer wenn nichts offen), Gegenpartei als Aussteller und Buchungstext als Information zum Beleg.
- 10.7: Knöpfe der Buchungsansicht nach Abschnitten geordnet (oben nur Schritte für die ganze Buchung, Festschreiben hervorgehoben; Zuordnen, Hochladen, Eigenbeleg bei den Belegen; Anhängen bei den weiteren Dokumenten).
- 7.5: „Beitrag zuordnen“ auch in der Buchungsansicht im Kassenbuch, mit Anzeige der Zuordnung und des offenen Rests je Eingang; auch nach dem Festschreiben. Aufheben und Guthaben bleiben unter Zahlungseingänge.

Die Fassung v1.09 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.09.md`.

### Änderungen gegenüber v1.08
**Portal-Adresssuche und Abmelden.**
- 15.2: Adresssuche in „Meine Kontaktdaten“ (18.7 war schon so beschrieben, fehlte aber im Portal); Abmelden auf der Anmeldeseite und bei fremdem, fehlendem oder ungültigem Brief-Code (`/p/CODE`).
- 18.7: Punkt 1 ergänzt: Im Portal fragt der Browser nur Fundus, angemeldet und gedrosselt, Suchtext wird nicht gespeichert.
- 15.4: E-Mail-Adressen in Impressum und Datenschutzhinweisen per eigenem Skript verschleiert (ohne JavaScript „name [at] verein [punkt] de“, keine Bilder); beide Seiten noindex.
- 15.4: Seite „Dieser Link ist abgelaufen“ mit Knopf für einen neuen Link statt technischer Fehlermeldung (Portal und Formulare; Verwaltung unverändert).
- 15.4, 11.3, 17.3: Impressum, Datenschutzhinweise und Satzung auch unter `/portal/…`; Portal-Fußzeile und Mail-Fuß an Personen verlinken bei eingeschaltetem Portal diese Fassung; der Nachweis zählt beide Links.
- 11.3, 15.2: Lastschrift-Hinweis im Mail-Fuß an Selbstzahler („Hier Mandat erteilen“, Link auf Meine Kontaktdaten › Bankverbindung), nur bei eingeschaltetem Portal und Bankverbindungsänderung, vollständigem Mandatstext und ohne laufenden Antrag; nie in Systemmails, persönlichen Mails und Briefen. Nach der Anmeldung führt das Portal auf die angeklickte Seite.
- 5.12: Neuer Vereinsparameter `kommunikation.lastschrift_hinweis_mail` (Ja/Nein, Vorgabe ja, Stichtag Versandtag).

Die Fassung v1.08 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.08.md`.

### Änderungen gegenüber v1.07
**Portalfunktionen schaltbar, Links mit Vorrang.**
- 15.2: Portalfunktionen einzeln schaltbar (Vereinsparameter, Vorgaben siehe Tabelle); Anmeldeweg wählbar („Kennwort und Anmeldelink“, „nur Anmeldelink“, „nur Kennwort“); Hinweis zum Anmeldelink klarer.
- 5.12: Neue Parametergruppe „Portal: was Mitglieder selbst tun können“.
- 11.3, 15.2: Anmelde-, Kennwort- und Bestätigungslinks über eigene Warteschlange „eilig“.

Die Fassung v1.07 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.07.md`.

### Änderungen gegenüber v1.06
**Absenderzeile, Logo, Kurzweg /p.**
- 11.5: Absenderzeile im Sichtfenster einzeilig „Name · Anschrift“, automatisch verkleinert bis 6 pt; eigene Zeile per Vereinsparameter. Logo in allen Ausgaben bündig rechts.
- 5.12: Neuer Vereinsparameter `verein.absenderzeile` (leer = automatisch).
- 11.4: QR-Code „Post lieber per E-Mail?“ nennt die Kurzadresse `https://…/p`, QR-Code enthält `…/p/CODE`.
- 15.1: Kurzweg `/p` leitet auf „Post lieber per E-Mail?“; Reverse-Proxy-Pfade bei Portal unter der Vereinswebsite.

Die Fassung v1.06 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.06.md`.

### Änderungen gegenüber v1.05
**Vorlage vorauswählen.**
- 11.3: Im Dialog „Aussendung vorbereiten“ wird je Versandweg die Vorlage vorausgewählt, wenn es für Zweck und Versandweg genau eine wählbare gibt; gilt auch für die Beitragsinformation aus dem Beitragslauf (7.4 Schritt 5).

Die Fassung v1.05 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.05.md`.

### Änderungen gegenüber v1.04
**Lückenliste Teil 2.**
- 6.4: Listen-Import für Helfer- und Spenderlisten mit Zuordnung und Prüfung (F7).
- 12.5: Gegenüberstellung zweier Fassungen eines Regelwerks, druckbar als Anlage der MV-Einladung (F11).
- 4.2, 4.3: Rechte einer Rolle ab einem Tag ändern (mit Freigabe oder Nachkontrolle), eigene Rollen, Arbeitsliste „Rechteänderungen freigeben“ (F12).
- 7.2, 7.4, 5.12: Vereinsparameter `beitrag.stichtag` (Jahresbeginn oder Fälligkeit), Beispielverein „faelligkeit“.
- 6.4: Zusammenführung doppelter Mitglieder: Beitrag der Dublette entfällt rückwirkend, Erstattung und Nachforderung.
- 8.2, 8.3: Erteilung des Mandats und letzte Vorabankündigung korrigieren.
- 11.3: Persönliche Nachricht mit Vorschau und allen Vorlagen des Kanals (Lücken ‹name›).
- 6.4, 11.3: Mitteilung zur Zusammenführung nachholen.
- 11.3: Stufen der automatischen Nachrichten heißen „nie“, „aus (wählbar)“, „an (abwählbar)“, „immer“.
- 21.3: Dauerspende per Lastschrift zurückgestellt (F5), offener Punkt O17.

**Beitragsinformation für Selbstzahler.**
- 7.4: Schritt 5 „Schreiben an die Zahler“; Auswahl „Offener Beitrag ohne Beitragsinformation“, Arbeitsliste „Beitragsinformation offen“; die Kasse darf sie verschicken.
- 11.3: Anlass „Nach dem Beitragslauf, Zahlweise Überweisung“ in der Übersicht.
- 11.3: Empfänger vor der Freigabe herausnehmen (Häkchen, Begründung Pflicht).
- 5.4 (05b): Aussendung mit Auswahlart „offener Beitrag“.
- 4.3: Kasse darf die Beitragsinformation verschicken.

Die Fassung v1.04 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.04.md`.

### Änderungen gegenüber v1.03
**Lückenliste 27.11.2026.**
- 11.3: Mail-Fuß mit Impressum/Datenschutz, Abmeldelink nach Zweck (auch List-Unsubscribe).
- 11.6: Anmeldung am Postfach per App-Kennwort (E-16), OAuth als Variante.
- 11.8: Vorgangsarten Kündigung/Stammdatenänderung aus Dokument werden nicht gebaut.
- 10.14: Spenden in Statistik und Kassenprüfungspaket (Blatt „Spenden“ mit Abgleich).
- 17.4: Löschliste auch für Spender, Helfer, Förderanträge und Interessenten ohne Mitgliedschaft.
- 17.3: Nachweis der Datenschutzinformation je Fassung, Arbeitsliste „Datenschutzinformation fehlt“.
- 17.4: Fristen des Zugriffsprotokolls als Vereinsparameter (Ansichten 1 Jahr, Exporte 3 Jahre).
- 17.7: Verpflichtung auf Vertraulichkeit als Vereinsparameter, Bestätigung je Konto und Fassung.
- 8.1, 21.2: Einzugstermin nur an Bankarbeitstagen, Einreichungsvorlauf und Einreicherlimit als Vereinsparameter (E7).
- 11.3: Ein-Klick-Abmeldung nach RFC 8058.
- 18.1: Portal zu und Warnband bei fehlender Mail oder Datenbank ohne `verify-full` (Audit B-09, B-10).

Die Fassung v1.03 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.03.md`.

### Änderungen gegenüber v1.02
**Kassenprüfung und Handbuch mobil.**
- 10.14: Eigenbelege im Kassenprüfungspaket (Blatt mit allen Eigenbelegen, Anzahl und Summe in der Übersicht).
- 19.2: Handbuchseite auf schmalen Bildschirmen (Inhalt eingeklappt oben, Tabellen seitlich verschiebbar).

Die Fassung v1.02 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.02.md`.

### Änderungen gegenüber v1.01
**Briefstapel aktualisieren (E-51).**
- 11.5: Nachtrag „Neu setzen“ und „Neu aus Vorlage“ bis „zur Post gegeben“; Nachrichten speichern ihre Platzhalterwerte; neu gefasste Briefe brauchen neue Freigabe; ersetzter Stapel bleibt als Nachweis.

Die Fassung v1.01 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.01.md`.

### Änderungen gegenüber v1.00
**Tastenkürzel.**
- 19.2: neuer Absatz „Tastenkürzel“: Zeilenauswahl mit ↑/↓ und Enter, / Suche, N „… anlegen“, ←/→ blättern im Fenster „Ansehen“ und auf der Partneransicht, Strg+Enter/Strg+S speichern, Übersicht mit „?“, Einzeltasten abschaltbar.

Die Fassung v1.00 liegt unverändert in `archiv/fachkonzept-foerderverein-v1.00.md`.

### Änderungen gegenüber v0.99
**Dubletten mit gleicher IBAN, Zusammenführen mit Mitgliedschaft, Mitteilung.**
- 6.4: Gleiche IBAN als Dublettenmerkmal (nur mit ähnlichem Namen), Hinweis „Dieses Konto nutzen auch …“ in Partneransicht und Erfassung; Zusammenführen-Dialog mit Vergleich, Ende der doppelten Mitgliedschaft, früherer Eintritt, Beitragswahl, Notiz; optionale Mitteilung an die Person ohne Daten des anderen Eintrags.
- 5.4 (Entitätenkatalog): neuer Beendigungsgrund „Zusammenführung“.
- 11.3: neuer Anlass „Zusammenführung“ (Vorgabe „anbieten“).

Die Fassung v0.99 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.99.md`.

### Änderungen gegenüber v0.98
**Layout ohne Kopfzeile, Zahnrad je Bereich, (?) mit Seitenpanel.**
- 19.2: Keine Kopfzeile; Seitenleiste oben Vereinslogo und Einklapp-Pfeil, unten Handbuch, Benutzermenü, Versionsstand. Arbeitsreiter oben links; Einrichtungsseiten im Zahnrad-Menü am rechten Ende der Reiterleiste (Listen des Bereichs, wirksame Vereinsparameter, Weg zur Gesamtansicht) statt grauem Reiter „Einstellungen“. Benutzer, Rollen, Rechte im Menü „Zugang“ der Verwaltung. (?) neben dem Seitentitel öffnet den Handbuch-Abschnitt im Seitenpanel statt Knopf „Handbuch“ im neuen Reiter.
- Seite „Texte“ in Post & Dokumente heißt „Vorlagen“ (11.2).
- 11.3 Erscheinungsbild: Logo der Verwaltung oben in der Seitenleiste statt „oben links“.

Die Fassung v0.98 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.98.md`.

### Änderungen gegenüber v0.97
**Gespeicherte Daten sichtbar.** Je ein neuer Punkt:
- 5.3: Wer und wann aus dem Änderungsprotokoll als Hinweis (i), nur mit Recht „Änderungsprotokoll sehen“; `angelegt_am` bleibt.
- 5.12: Mahnstufen und Erkennungsregeln (Stichwörter je Dokumentklasse) sind Vereinskataloge.
- 6.2: Ausschlussverfahren in der Mitgliedschaft angezeigt.
- 7.7: Mahnstufen pflegen unter Beiträge › Einstellungen › Mahnstufen, mit „gilt ab“.
- 7.10: Vermerke und Begründungen zu Ausbuchung und Aufhebung im Mitgliedskonto.
- 8.2: Bisherige Mandatsreferenz angezeigt („bisher …“).
- 11.2: Katalog der Kommunikationszwecke und Kanäle auf der Seite Texte, nur lesend.
- 11.3: Abgelöste Vorlagen ansehbar.
- 11.7: Stichwörter je Dokumentklasse anlegen, ab- und einschalten, kein Löschen; wirken sofort auf die lernende Erkennung.
- 17.4: Nachweis gelöschter Dokumente ansehbar („Gelöschte zeigen“).

Die Fassung v0.97 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.97.md`.

### Änderungen gegenüber v0.96
**Portalzugang in Partneransicht und Mitgliederliste.** Neuer Punkt in 6.4, Satz in 15.2: Zugang seit / gesperrt / kein Zugang in der Partneransicht, Spalte und Filter „Portal“ in der Mitgliederliste (auch in Filtern, Gruppen, Aussendungen); letzte Anmeldung bewusst nicht (Zweckbindung 17.5). Die Fassung v0.96 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.96.md`.

### Änderungen gegenüber v0.95
**Haken heißt fertig.** Als „Nachtrag v0.96“ in 11.7: Die bestätigte Klasse an der Kachel legt das Schriftstück sofort an und ordnet es ein (verlässt den Eingang), Vorschläge bleiben im Stapel; „Alle Vorschläge übernehmen/verwerfen“ über den Kacheln, ausgegraut mit Lesefortschritt, solange gelesen wird. Die Fassung v0.95 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.95.md`.

### Änderungen gegenüber v0.94
**Eingang sofort bearbeiten, Vorschläge Seite für Seite.** Als „Nachtrag v0.95“ in 11.7 (Eingang bearbeiten): Die Schere öffnet die Kacheln sofort, auch während des Lesens; Laufbalken je Seite (Bild, Text, Klasse); von Hand Gesetztes überschreibt das Lesen nicht; Vorschlag mit grünem Haken bestätigen oder mit rotem Kreuz verwerfen (erst dann die Auswahl); Aufteilen erst nach dem Lesen, danach ordnet die Klasse an der Kachel den Teil direkt ein. Die Fassung v0.94 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.94.md`.

### Änderungen gegenüber v0.93
**Eingang länger, Stapel schneller, lernende Erkennung (Entscheidung E-50).** Jeweils als „Nachtrag v0.94“ in 11.7 (Eingang bearbeiten) und 11.9:
- Ein Scan-Stapel bleibt im Eingang, bis alle Teile eingeordnet sind; die Teile entstehen ohne Klasse im Eingang und werden einzeln eingeordnet. Erst dann bekommt der Stapel die Klasse „Scan-Stapel“ (3 Monate).
- Klasse direkt an der ersten Kachel jedes Schriftstücks; kein zweiter Ablage-Dialog mehr. Ein einzelnes Schriftstück geht in den Einordnen-Dialog (mit Beleg, Kontoumsatz und Kategorie).
- Echter Fortschritt statt geschätztem Balken; abgebrochen erst nach 16 Minuten ohne Lebenszeichen. Seiten einmal gerendert, Texterkennung parallel.
- Zweite Stufe aus 11.9 gebaut: lernende Erkennung (Naive Bayes) aus gehashten Wortzählern je Seite, nie Text; Stichwörter der Erkennungsregeln und Klassennamen als Startwissen.

Die Fassung v0.93 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.93.md`.

### Änderungen gegenüber v0.92
**Vereinslogo in der Verwaltung.** In 11.3 (Erscheinungsbild) ergänzt: Das Logo steht auch oben links in der Verwaltung und auf ihrer Anmeldeseite (daneben klein „Fundus“) und auf den Druckseiten. Portal und öffentliche Formulare zeigen es als Browser-Symbol; die Verwaltung behält das Fundus-Symbol, damit man die Reiter unterscheidet. Die Fassung v0.92 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.92.md`.

### Änderungen gegenüber v0.91
**Nicht zugeordnete E-Mails löschen (Entscheidung E-49).** Jeweils als „Nachtrag v0.92“ am Ende von 11.6 und 11.7; neue Entscheidung Nr. 56 in 21.1:
- Die Regel „Die eingegangene E-Mail selbst bleibt immer erhalten“ in 11.7 (Löschen im Eingang) ersetzt: eine nicht zugeordnete E-Mail darf samt abgelegten Anhängen gelöscht werden.
- Voraussetzung: Status neu, kein bestätigter Partner, kein Beleg, keine Antwort, keine Weiterleitung, kein Anhang eingeordnet oder verwendet; der ungeprüfte Absendervorschlag zählt nicht.
- Grund Pflicht, Nachweis bleibt, keine Schwärzung; Message-ID aus dem Vereinspostfach bleibt gespeichert (bei Uploads nicht); Postfachordner „übernommen“ bis zur Aufräumfrist.

Die Fassung v0.91 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.91.md`.

### Änderungen gegenüber v0.90
**Briefe und Mails vor Versand bearbeiten (Grundsatzentscheidung E-48).** Jeweils als „Nachtrag v0.91“ am Ende von 5.4.8, 7.7, 8.3 (zu Schritt 4) und 11.3; neue Entscheidung Nr. 55 in 21.1:
- Nachrichten im Ausgang bis zur Freigabe oder zum Verwerfen in Betreff und Text änderbar, danach unveränderlich; `nachricht_bearbeitung` hält fest, wer bearbeitet hat, das Änderungsprotokoll den alten Wortlaut.
- Mahnungen und Vorabankündigungen zählen erst nach der Freigabe; Mahnabstand ab Freigabetag; Verworfenes zählt nicht und darf neu erzeugt werden.
- Überholte Nachrichten (offener Betrag oder Einzug geändert, Lauf verworfen) nicht mehr freigebbar; Pflichtangaben Betrag, Termin, Mandatsreferenz, Gläubiger-ID bleiben erhalten, soweit im Text genannt.
- Vorabankündigung mit Nachricht ohne eigene Textkopie; Aussendung mit eigenem Text je Empfänger bis zur Entscheidung; mit zweiter Person geben weder Ersteller noch Bearbeiter frei.

Die Fassung v0.90 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.90.md`.

### Änderungen gegenüber v0.89
**Widersprüche bereinigt, Gebautes nachgetragen (25.11.2026).**
- 21.1 Nr. 15 und E3: Verein ist Kleinunternehmer nach § 19 UStG; Vereinswert `rechnung.steuerstatus`, Software-Vorgabe bleibt „ungeklärt“.
- E19: Ablageziel ist die Nextcloud des Vereins im Klartext (wie 21.1 Nr. 44); offen bleiben Ablageplan und Betriebsbeschluss.
- 14.2: Kalender-Abo gebaut (ICS mit geheimem Link, Portal und Vereinsleben > Kalender > Abonnieren; Titel, Zeit, Ort, Absagen, keine Namen).
- 7.9: ZUGFeRD vollständig (PDF/A-3, XMP, Mustang 2.26.0; Verkäuferkennung BT-30, ersatzweise BT-29). Kurzfassung 9: Dauerspende per Lastschrift offen.
- 17.4: Reine Portalkonten halten die Anonymisierung nicht auf (Konto gesperrt, E-Mail und Kennwort entfernt, Protokoll geschwärzt); weitere Verknüpfungen brechen sie nicht mehr ab.
- 21.1 Nr. 52: Haushaltsversand, „Probe an mich“, „Wer bekommt was?“ gestrichen; Mitgliederentwicklung erledigt.

Die Fassung v0.89 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.89.md`.

### Änderungen gegenüber v0.88
**Freigaben der externen Ablage prüfen.** In 18.5 ergänzt: Das System liest jede Nacht und auf Knopfdruck die Rechte seines Kontos an Dokumentablage, Export und Import-Ordner, ohne dort etwas anzulegen oder zu löschen, und meldet zu viele oder fehlende Rechte mit einem Hinweis, welches Häkchen in der Freigabe zu ändern ist (Arbeitsliste „Ablage-Freigabe falsch“). Technisch: Repository `docs/technik/ablage.md`. Die Fassung v0.88 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.88.md`.

### Änderungen gegenüber v0.87
**Lückenliste geschlossen (25.11.2026): bereits gebaute Funktionen nachgetragen.** Jeweils als „Nachtrag v0.88“ am Ende des Unterkapitels:
- 6.2 Ausschluss: Berufungsfrist ab Beschluss, spätere Berufung mit Begründung; 6.4 Zusammenführen, Dublettenprüfung, Massenänderungen.
- 4.3 neues Recht „Nachrichten an einzelne Personen schreiben, Briefe drucken“.
- 5.12 neue Parameter (Ausschluss, Datenschutz, Auslagen, Export, Spenden, Rechnung, Rücklastschriftgebühr, GiroCode für Selbstzahler).
- 7.9 Rechnungen (netto, Steuerstatus, Storno, XRechnung, Versand, GiroCode auf Mahnung, unten links auf Briefen); 8.2/8.4 Mandat per QR als Antrag, Rücklastschriftgebühr.
- 9.1/9.2/10.3 Spenden, Dank, Verrechnungsbuchung bei Sachspende, Zuwendungsbestätigung gesperrt bis freigeschaltet, elektronisch nach Anzeige, Portal-Abruf.
- 10.12 Haushaltsplan mit Versionen und Beschluss; 10.13 Auslagen (Portal, Kassenbuch > Auslagen, pain.001).
- 11.3 bis 11.5 Logo, Portal-Link, Porto-Satz, Beitragsinformation nach Zahlweg, kombinierter QR-Code, Einzelbriefe im Briefstapel.
- 12.2/12.5 Themen, Aufgaben, Sitzungen, Papiervorlagen mit QR; 13/15.3 Antragstellerzugang.
- 14.1/14.2/15.1/15.2 MV-Einladungsnachlauf, MV-Anträge und Veranstaltungen im Portal, Helfererinnerung, Formulare, „Meine Mitgliedschaft“, Portal-Dateien.
- 17.3/17.8 Register Anfragen und Vorfälle, Frist-Warnung, Verarbeitungssperre; 18.3/18.4 Listen- und Steuerdatenexport, Vereins-Export mit Protokoll; 19.2 Menü Datenschutz, Tabellenleiste.
- Als offen vermerkt: Dauerspende per Lastschrift (9.1), allgemeiner Listen-Import (6.4), ZUGFeRD-XMP und Validator (7.9), Kalender-Abo (14.2).

Die Fassung v0.87 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.87.md`.

### Änderungen gegenüber v0.86
**Anmeldelink im Mitgliederportal auch ohne Registrierung.** In 15.2 ergänzt: Selbstregistrierung und Anmeldelink sind gleichberechtigt (E-36). Der Anmeldelink geht auch ohne Konto, wenn die Adresse genau einer Person gehört; das Konto entsteht beim Einlösen. Gesperrte Konten bekommen keinen Link, die Antwort verrät nie, ob eine Adresse bekannt ist. Kennwort nachträglich per Link an die eigene Adresse, Verwaltungskonten nur in der Verwaltung. Die Fassung v0.86 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.86.md`.

### Änderungen gegenüber v0.85
**Postfachabrufe und Ergebnisse des Adressabgleichs nicht im Änderungsprotokoll.** In 11.6 ergänzt: Das Protokoll der Abrufe ist ein technisches Protokoll (18.1), steht nicht im Änderungsprotokoll und wird nach einer Frist gelöscht (Vorgabe 30 Tage, 5.12); der letzte Abruf bleibt. Der Abruf alle fünf Minuten hätte sonst rund 105.000 Protokolleinträge im Jahr erzeugt. In 18.7 ergänzt: Die Ergebnisse eines Massenabgleichs stehen nicht im Änderungsprotokoll; sie sind selbst unveränderlich und nennen, wer wann entschieden hat, und eine Übernahme steht als Korrektur der Anschrift im Protokoll. Die Ersterfassung der Stammdaten bleibt vollständig im Protokoll; sie ist der Großteil seiner Einträge. Technisch: Repository `docs/technik/entscheidungen.md`, E-45.

### Änderungen gegenüber v0.84
**Mehrere Kontoumsätze gemeinsam buchen.** In 10.7 ergänzt: Eine Zahlung, die in mehreren Überweisungen rausging, wird mit „Gemeinsam buchen“ eine Buchung mit allen Umsätzen, ihrer Summe als Betrag und einem Beleg. Die Umsätze dürfen an verschiedenen Tagen liegen; Buchungsdatum ist der Tag des letzten. Einnahmen und Ausgaben gemischt gehen nicht (das ist ein Geldtransfer oder zwei Buchungen). Belegvorschläge suchen nach der Summe, auch später bei „Beleg zuordnen“. Die Fassung v0.84 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.84.md`.

### Änderungen gegenüber v0.83
**Vermögensstatistik, Systemstatistik, Mailabruf per Knopf, einheitliche Reiter.** In 16 ergänzt: Reiter „Vermögen“ mit Mittelfluss als Sankey-Diagramm (Anfangsbestand und Einnahmen → Sphären → Ausgaben und Endbestand gebunden/frei), Geldvermögen je Monatsende, Filtern und Prüfpfad; Reiter „System“ mit Anzahlen und Größen (Dokumente nach Dateityp, Mails, Speicherplatz). In 11.6 ergänzt: Knopf „E-Mails abrufen“. In 19.2 ergänzt: Bereich Berichte in der Tabelle; alle Reiterleisten in derselben kompakten Größe.

### Änderungen gegenüber v0.82
**Eigenbeleg ohne Betrag und Listen „zu erledigen“.** In 10.4 und 10.6 ergänzt: Ein irrtümlich von Hand erfasster Umsatz in einer festgeschriebenen Buchung wird nach dem Storno mit einem Gegenumsatz als Geldtransfer auf 0 ausgeglichen; Beleg ist ein Eigenbeleg ohne Betrag (kein Geldfluss), ein Beleg über 0 € bleibt ausgeschlossen. In 10.7 ergänzt: Kontoumsätze, Kassenbuch und Belege öffnen mit dem sichtbaren Filter „zu erledigen“ statt eines versteckten Arbeitsmodus. Die Fassung v0.82 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.82.md`.

### Änderungen gegenüber v0.81
**KI-Vorschläge nicht im Änderungsprotokoll (Durchsicht der Tabellenstruktur: „Bitte fixen“).** In 11.9 ergänzt: Die Felder eines KI-Vorschlags (Aufnahme und Beleg) stehen nicht im Änderungsprotokoll, damit das Leeren nach der Übernahme wirklich löscht; bisherige Einträge dazu sind geschwärzt. Sonst rein technisch (Repository `docs/technik/entscheidungen.md`, E-44 und zweite Runde E-37): eine Tabelle für KI-Vorschläge, sechs Folgetabellen als einmal setzbare Spalten, ein Typ für Geldbeträge, KI-Auftragsstand des Jahresberichts wie bei Dokumenten. Fachlich und an den Masken ändert sich nichts.

### Änderungen gegenüber v0.80
**PDF visuell auftrennen („QR-Erkennung zur Seitentrennung raus, Seitenvorschau plus Knopf ‚in Einzelseiten auftrennen‘“).** In 11.7 ergänzt: „Eingang bearbeiten“ zeigt die Seiten als Kacheln, jedes Schriftstück farbig gerahmt, Großansicht per Klick; Knöpfe „In Einzelseiten auftrennen“ und „Alles ein Schriftstück“; der Dialog „Ansehen“ führt bei jeder mehrseitigen PDF im Eingang zum Teilen. QR-Codes und Trennblätter trennen nicht mehr (Fundus druckt keine); vorgeschlagen wird nach Titel, Leerseite und KI. In 11.9 Stufe 1 angepasst: eigene Formulare erkennt das System am Titel. Der Vereinsparameter „Trennblätter beim Aufteilen entfernen“ ist ohne Wirkung.

### Änderungen gegenüber v0.79
**QR-Code „Post lieber per E-Mail?“ auf jedem Brief.** In 11.4 ergänzt: Jeder gedruckte Brief an eine Person, die nicht schon allgemein E-Mail bekommt, trägt unten rechts auf Seite 1 einen persönlichen Einmal-Code als QR-Code mit Kurzlink. Auf einer öffentlichen Seite gibt die Person damit eine E-Mail-Adresse an; nach der Bestätigung per Link gilt ab sofort die allgemeine Vorgabe „E-Mail“. Code nur einmal und befristet gültig, nur als Prüfwert gespeichert, nie in Vorschau oder Verlauf. In 15.1 die Seite als öffentliche Seite ergänzt.

### Änderungen gegenüber v0.78
**Rücklagen und Mittelverwendungsrechnung („Rücklagenmodul“).** In 10.9 ausgeführt: Arten der Rücklage nach § 62 Abs. 1 AO, Bewegungen (Eröffnung, Bildung mit Beschluss, Auflösung wegen Verwendung oder Wegfall, Storno), Stichtag bestimmt das Geschäftsjahr der Mittel, Stand nie unter 0. Fundus empfiehlt den Höchstbetrag der freien Rücklage (⅓ Vermögensverwaltung plus 10 % der übrigen Mittel, mit Nachholung aus zwei Vorjahren) und beim Auflösen die Projektausgaben seit der Bildung; Fristen und Grenzen sind Warnungen, überfällige Zweckrücklagen eine Arbeitsliste. Die Mittelverwendungsrechnung steht immer im Bericht „Steuer und Finanzen“ (Vortrag, Zufluss, Verwendung, Rücklagen, älteste Mittel zuerst, Frist abgelaufen) und sagt, ob der Nachweis Pflicht ist. 10.10, 10.14 und 5.4 (Rücklage, Rücklagenbewegung) nachgezogen. Die Fassung v0.78 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.78.md`.

### Änderungen gegenüber v0.77
**Einstellungen als Menü in der Reiterleiste.** In 19.2 geändert: Einstellungs- und Katalogseiten (Mitgliedsarten, Merkmale, Beitragssätze, Geldkonten, Kategorien, Aufteilungsschlüssel, Belegarten, Vorlagen, Automatische Nachrichten, Dokumentklassen, Gremien und Ämter, Förderstufen, Einrichtung, Benutzer, Rollen, Rechte) stehen nicht mehr als einzelne Reiter am Ende, sondern gesammelt im grau hinterlegten Reiter „Einstellungen“ ganz rechts, der ein Menü öffnet. Die Tabelle der Bereiche ist entsprechend nachgeführt. Die Fassung v0.77 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.77.md`.

### Änderungen gegenüber v0.76
**Prüfpfad in beide Richtungen.** In 10.14 ergänzt: Jede Zahl in „Steuer und Finanzen“ führt zu den Buchungen dahinter. Eine Summe je Kategorie, Sphäre und Einnahme oder Ausgabe öffnet das Kassenbuch, gefiltert auf genau diese Buchungszeilen, mit ihrer Summe nach derselben Regel wie im Bericht. Die Geldkonten der Vermögensübersicht führen zu ihren Kontoumsätzen. Vorwärts führt die Kategorie einer Buchungszeile zu derselben Ansicht. Im Kassenprüfungspaket trägt das Kassenbuch die laufende Nummer und das Konto. Ein GiroCode zum Bezahlen erkannter Rechnungen ist zurückgestellt. Die Fassung v0.76 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.76.md`.

### Änderungen gegenüber v0.75
**Eingeordnete Dokumente ändern.** In 11.7 ergänzt: „Ändern“ öffnet ein eingeordnetes Dokument im geteilten Dialog. Ohne Beleg wie beim Einordnen; vor dem Festschreiben werden Belegangaben mit Begründung berichtigt, und ein Klassenwechsel storniert den Beleg in einem Schritt (neuer Beleg auf Wunsch an denselben Buchungen); nach dem Festschreiben gibt der Schalter „Buchung stornieren und neu erfassen“ Klasse und Angaben frei, storniert die Buchung, legt einen neuen Beleg an, der den alten ersetzt, und bucht den Umsatz wieder als Entwurf. In 10.6 „Beleg berichtigen und ersetzen“ ergänzt (höchstens ein gültiger Beleg je Dokument), in 10.6.1 der Verweis darauf. Die Fassung v0.75 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.75.md`.

### Änderungen gegenüber v0.74
**Eingegangene E-Mails weiterleiten.** In 11.6 ergänzt: Eine Mail aus dem Postfach oder eine hochgeladene Mail lässt sich an einen Benutzer, einen Partner oder eine frei eingetippte Adresse weiterleiten. Sie geht unverändert als Anlage (.eml) mit Begleittext hinaus, wartet wie eine Einzelnachricht im Ausgang auf die Freigabe (11.3) und steht nicht im Kommunikationsverlauf des Partners. Die Fassung v0.74 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.74.md`.

### Änderungen gegenüber v0.73
**E-Mails im DMS: Original behalten, überall lesbar, hochladen.** In 11.7 ergänzt: Eine E-Mail wird im Originalformat (.eml) aufbewahrt und nicht als PDF abgelegt; die Ansicht entsteht bei jedem Öffnen frisch aus dem Original, auch in der Vorschau „Ansehen und einordnen“ und im Belegfenster der Buchung (vorher stand dort der Hinweis für XML). Abgelegte Anlagen verweisen auf ihr Dokument; „Antworten“ bzw. „Partner zuordnen“ führen in den Maileingang. E-Mails lassen sich als .eml hochladen (einzeln, mehrere, in ZIP) und werden wie eine Mail aus dem Postfach abgelegt: Original, Anlagen als eigene Dokumente, Eintrag im Maileingang; dieselbe Message-ID gibt es nur einmal. In 11.6 ergänzt: Nachträglich hochgeladene Zustellberichte sperren keine Adresse. Die Fassung v0.73 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.73.md`.

### Änderungen gegenüber v0.72
**Zusammenfassung „Zu erledigen“ per E-Mail.** In 11.3 ergänzt: Verwaltungskonten bekommen die Arbeitslisten ihrer Startseite, in denen etwas offen ist, per E-Mail, mit Titel, Anzahl, Veränderung seit der letzten Zusammenfassung und Link, ohne Namen oder Beträge; ist nichts offen, kommt keine Mail. Der Verein gibt den Takt je Rolle vor (Kasse und Mitgliederverwaltung werktags um 7 Uhr, alle anderen keine), jede Person kann auf ihrer Profilseite abweichen. In 5.12 vier Parameter ergänzt. Die Fassung v0.72 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.72.md`.

### Änderungen gegenüber v0.71
**Projekt beim Buchen anlegen.** In 10.11 ergänzt: Wo ein Projekt gewählt wird (Buchungszeile, Veranstaltung), legt ein „+“ neben dem Feld ein fehlendes Projekt an, mit Bezeichnung, Art (vorbelegt „Spendenaktion“) und Laufzeit ab (vorbelegt Buchungsdatum bzw. Beginn der Veranstaltung); nur mit dem Recht „Projekte anlegen und ändern“, sonst ausgegraut. Die Fassung v0.71 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.71.md`.

### Änderungen gegenüber v0.70
**Buchung nachvollziehen, ohne die Seite zu verlassen.** In 10.7 ergänzt: In der Ansicht einer Buchung öffnet ein Klick auf einen Kontoumsatz ein Fenster darüber mit allen Angaben der Bank (Konto, Tag, Wertstellung, Gegenpartei mit IBAN, Verwendungszweck, Referenzen, Rückgabegrund) und dem eingelesenen Auszug, aus dem er stammt, mit allen Umsätzen und dem eigenen hervorgehoben. Belege und angehängte Dokumente öffnen sich ebenso als Vorschau wie unter Dokumente, nur zum Ansehen, mit Herunterladen, neuem Tab und dem bewussten Sprung „Unter Dokumente öffnen“. Storno und stornierte Buchung wechseln im selben Fenster. Schließen führt zur Buchung zurück. Nur der Partner bleibt ein Sprung zur Partneransicht. Die Fassung v0.70 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.70.md`.

### Änderungen gegenüber v0.69
**Listen auf kleinem Bildschirm.** In 19.2 ergänzt: Listen passen ohne Seitwärtsrollen in ein 1280 Pixel breites Fenster; zu breite Listen zeigen zusammengehörige Angaben in einer Zelle übereinander (oben das Suchmerkmal, darunter eine Nebenangabe, nie ein Betrag), jede mit eigenem Spaltenfilter; lange Texte enden mit „…“; Seitenleiste einklappbar.

### Änderungen gegenüber v0.68
**Informationen zur Buchung und gleiche Datei.** In 10.7 ergänzt: Jede Buchung hat ein Freitextfeld **Informationen zur Buchung** für Erläuterungen, etwa warum ein Beleg doppelt anhängt. Es ist eine Notiz, kein Buchungsinhalt, und bleibt wie „Informationen zum Beleg“ auch nach dem Festschreiben, nach einem Storno und im abgeschlossenen Geschäftsjahr ohne Begründung änderbar; jeder Stand steht im Änderungsprotokoll. Es erscheint in der Ansicht der Buchung, als Symbol mit Text in der Liste, in der Suche und im Kassenbuch des Kassenprüfungspakets. In 11.7 ergänzt: Haben zwei Dokumente dieselbe Datei (gleiche Prüfsumme), zeigen Dokumentliste, Ansicht des Dokuments, Ansicht der Buchung und Buchungsliste das dauerhaft an, egal auf welchem Weg die Datei kam; beim Hochladen eines Belegs oder einer Anlage kommt sofort ein Hinweis. Genannt werden nur Dokumente, die die Person sehen darf; gesperrt wird nichts. Die Fassung v0.68 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.68.md`.

### Änderungen gegenüber v0.67
**Einheitliche Schrittleiste, Lastschriftläufe auffindbar.** In 8.3 ergänzt: Die Seite Lastschrift öffnet den jüngsten offenen Lauf, hat „Lauf wählen“ und „Neuer Lauf“, zeigt Schrittleiste, nächsten Schritt und „Wartet auf Freigabe durch eine zweite Person“; „Freigeben“ ist für den Ersteller ausgegraut; die Startseite hat je wartendem Schritt eine Arbeitsliste. In 19 ergänzt: Alle mehrschrittigen Abläufe zeigen dieselbe Schrittleiste mit „Nächster Schritt“; Freigabelisten heißen „… freigeben“ und zeigen die eigenen Vorgänge nicht, solange Vier Augen gelten. Die Fassung v0.67 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.67.md`.

### Änderungen gegenüber v0.66
**Übergroße Seiten und Platzhalter-Legende.** In 11.9 ergänzt: Seitenbilder für die Erkennung haben eine Obergrenze; große Seiten werden gröber gelesen, Seiten größer als DIN A0 und Bilder über 36 Megapixel lehnt die Erkennung mit einer Meldung ab, die Seite und Maß nennt, statt am Speicher zu scheitern; ein neuer Versuch folgt dann nicht. In 11.3 ergänzt: Die Legende der Platzhalter zeigt je Platzhalter nur den Namen und einen Beispielwert („hier: …“); die Erläuterung steht hinter dem (i). Die Fassung v0.66 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.66.md`.

### Änderungen gegenüber v0.65
**Platzhalter nur mit Werten.** In 11.3 ergänzt: Platzhalter in Vorlagen liefern nur Werte (Betrag, Fälligkeit, Mandatsreferenz, gekürztes Konto …), keine fertigen Sätze. Was vom Fall abhängt (gibt es ein Mandat, gilt die Nachricht zugleich als Vorabankündigung, ist der Beitrag frei), wählt der Text der Vorlage mit einer einfachen Bedingung „wenn … sonst …“; Ja/Nein-Angaben sind dafür eigene Werte. Ausnahmen sind fertige Listen (offene Forderungen der Mahnung, Tagesordnung) und die Briefanrede. Bestehende Vorlagen mit den bisherigen Absatz-Platzhaltern bekommen beim Update eine neue Fassung mit gleichem Wortlaut.

### Änderungen gegenüber v0.64
**Buchung in ihrer Ansicht bearbeiten.** In 10.7 ergänzt: Die Ansicht einer Buchung enthält alle Schritte, die im jeweiligen Stand möglich sind (Belege zuordnen, hochladen und lösen, Anlagen, Eigenbeleg bestätigen, Zeilen ändern, korrigieren, verwerfen, festschreiben, stornieren), die Summe der Belege mit Abweichungshinweis und Kennzeichnung von Sammelbelegen, die Änderungen aus dem Änderungsprotokoll sowie Blättern und „Festschreiben und nächste“. Die Liste bleibt einzeilig. Die Fassung v0.64 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.64.md`.

### Änderungen gegenüber v0.63
**Buchung vor dem Festschreiben korrigieren.** In 10.8 ergänzt: Eine noch nicht festgeschriebene Buchung lässt sich einzeln oder mit anderen markierten Buchungen verwerfen (alle oder keine) und mit „Korrigieren“ verwerfen und sofort neu buchen, etwa ein versehentlicher Geldtransfer. Die Buchungsart wird nie geändert; GoBD-Begründung über das Änderungsprotokoll. Die Fassung v0.63 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.63.md`.

### Änderungen gegenüber v0.62
**Dokumente als Anlage an Buchungen.** In 11.7 ergänzt: Ein Dokument jeder Klasse lässt sich an Person, Mitgliedschaft, Antrag oder Buchung hängen; an einer Buchung ist es eine Anlage ohne Belegnummer, die nicht fürs Festschreiben zählt und auch an festgeschriebenen Buchungen geht. Ein falscher Bezug wird mit Begründung gelöst. In 5.4.13 die Ziele des Dokumentbezugs genannt. Die Fassung v0.62 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.62.md`.

### Änderungen gegenüber v0.61
**Kontoumsatz zum berichtigten Betrag.** In 10.6.1 ergänzt: Der passende Kontoumsatz wird mit den Angaben gesucht, die gerade im Formular stehen; berichtigt die Person Betrag, Datum, Aussteller, Rechnungsnummer oder IBAN, sucht das System neu und ersetzt einen nicht mehr passenden Umsatz. In 11.7 entsprechend angepasst; die Auswahl gibt es beim Einordnen auch ohne Lesevorschlag. Die Fassung v0.61 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.61.md`.

### Änderungen gegenüber v0.60
**Eingang in einem Aufruf an ein Bildmodell.** In 11.9 ergänzt: Mit Mistral liest ein Bildmodell die Seitenbilder des Eingangs und liefert in einem Aufruf je Paket von Seiten Teilung, Klasse, Titel und alle Beleg- und Aufnahmefelder; das System merkt sich die Antwort je Schriftstück 90 Tage und bereitet daraus Teilung, Belegvorschlag und Aufnahmevorschlag ohne zweiten Aufruf auf. Die Anweisung an das Modell und die Seiten je Aufruf sind Vereinsparameter. Lesung und Vorschläge werden nicht mehr verschlüsselt, weil dieselben Angaben ohnehin unverschlüsselt als Bild vorliegen. In 11.7 der Hinweis im Eingang angepasst. Die Fassung v0.60 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.60.md`.

### Änderungen gegenüber v0.59
**KI-Stand je Dokument, Mistral für alle Dokumente, Sicherheit je Feld.** In 11.9 ergänzt: Spalte „KI“ in der Dokumentliste mit Warteschlangenplatz, geschätztem Balken, Fehlern (auch Abbrüchen) und den Abzeichen „Vorschlag“ und „neu“ (bis jemand das Dokument öffnet); die Liste lädt nur nach, solange etwas wartet oder läuft. Der Parameter „Texterkennung der Beitrittserklärung“ heißt „KI-Dienst für Dokumente“ und gilt für alle Dokumente; mit Mistral liest Mistral Seiten und Felder, ein lokales Modell ist nicht nötig. Das Modell bekommt die Antwortstruktur vorgegeben und nennt je Feld seine Sicherheit; unter einer Schwelle (Vereinsparameter, Vorgabe 80 %) ist das Feld markiert.

### Änderungen gegenüber v0.58
**Dokumentklasse, Posteingang getrennt, Sammelaktionen und KI auf Knopfdruck.** „Dokumentart“ heißt durchgehend **Dokumentklasse** (Glossar). In 11.7 ergänzt: Die Klasse steht fest, sobald ein Beleg, ein Mitglied oder andere Fachdaten daraus entstanden sind, bis dahin ist sie ohne Begründung änderbar; der Reiter „Eingang“ ist abgesetzt, die übrigen Reiter zeigen nur klassifizierte Dokumente; Sammelaktionen Klasse setzen, Mit KI auslesen und Löschen in allen Reitern; Spalte „Seiten“. In 11.9 ergänzt: „Mit KI auslesen“ je Dokument und für mehrere, zusätzlich zum automatischen Lesen. Die Fassung v0.58 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.58.md`.

### Änderungen gegenüber v0.57
**Informationen zum Beleg, Belegsuche, Dokumentart ohne Begründung.** In 10.6 ergänzt: Belege haben einen freien Text „Informationen zum Beleg“, vorbelegt mit dem Dateinamen (auch rückwirkend), der wie der Ablageort jederzeit änderbar bleibt; die Belegsuche geht über alle Angaben, jedes Wort muss passen. In 11.7 geändert: Die Dokumentart lässt sich jederzeit ohne Begründung ändern; im Dialog „Ansehen“ stehen die Felder rechts untereinander. Die Fassung v0.57 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.57.md`.

### Änderungen gegenüber v0.56
**Umsatz buchen vereinfacht.** In 10.7 ergänzt: Beim Buchen eines Umsatzes ist das Buchungsdatum fest der Tag des Umsatzes, die erste Zeile trägt den Umsatzbetrag, und eine Restzeile zeigt beim Tippen den noch nicht verteilten Betrag. Belege erscheinen in jeder Auswahl mit allen Angaben. Die laufende Nummer der Buchung zeigt die Reihenfolge der Erfassung, nicht des Buchungsdatums; lückenlos ist die Belegnummer. Die Fassung v0.56 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.56.md`.

### Änderungen gegenüber v0.55
**Belege zu vielen Buchungen und Eigenbeleg als PDF.** In 10.3 ergänzt: Ein Beleg wird in einem Schritt vielen Buchungen zugeordnet (beim Kontoauszug mit Vorschlag aller Buchungen des Kontos im Auszugsmonat, dazu als Sammelaktion für markierte Buchungen), und eine Buchung bekommt mehrere Belege auf einmal, etwa alle Rechnungen einer Auslagenerstattung. In 10.6 ergänzt: Zu jedem Eigenbeleg legt das System ein PDF als Systembeleg ab, mit neuer Version bei Bestätigung oder Berichtigung; ältere Eigenbelege bekommen es automatisch nachträglich. Die Fassung v0.55 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.55.md`.

### Änderungen gegenüber v0.54
**Einordnen in der Vorschau.** In 11.7 ergänzt: Der Dialog „Ansehen“ ist bei offenen Dokumenten zugleich die Maske zum Einordnen (links die Datei, rechts Art mit Vorschlag und je nach Art Belegfelder, Aufnahme oder Bezug), mit „Speichern“ und „Speichern und weiter“ zum nächsten offenen Dokument. „Als Beleg erfassen“ und „Als Mitglied aufnehmen“ wandern ins Menü der Zeile. Die Fassung v0.54 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.54.md`.

### Änderungen gegenüber v0.53
**Mehrere Dateien, ZIP und Löschen im Eingang.** In 11.7 ergänzt: Ablegen nimmt mehrere Dateien und ganze Ordner; ZIP-Dateien werden entpackt (höchstens 200 Dateien, 250 MB, Ordner vor dem Titel, Doppelte werden abgelegt und gemeldet), die ZIP selbst wird nicht aufbewahrt. Dokumente im Eingang, die nirgends zugeordnet sind, lassen sich mit Grund löschen; eingeordnete bleiben bis zum Fristablauf. In 10.6 ergänzt: Ein Beleg kann ein schon vorhandenes Dokument nehmen. Die Fassung v0.53 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.53.md`.

### Änderungen gegenüber v0.52
**Verständliche Meldungen und Fehlüberweisung aufs eigene Konto.** Lehnt das System eine Eingabe ab, sagt es in Klartext, was nicht geht und möglichst, was stattdessen zu tun ist; technische Meldungen der Datenbank erscheinen nie roh (19, Bedienbarkeit). Eigene Sätze gibt es zunächst für Kassenbuch, Beiträge und Mitglieder, sonst einen allgemeinen Satz je Fehlerart. In 10.4 ergänzt: Eine versehentliche Überweisung an das eigene Konto ist ein Geldtransfer mit Abgang und Gutschrift auf demselben Konto, belegt durch den Kontoauszug; ein Eigenbeleg über 0 € ist weder nötig noch möglich. Die Fassung v0.52 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.52.md`.

### Änderungen gegenüber v0.51
**Bereich „Berichte“.** Neuer Bereich mit Statistik, Steuer und Finanzen (Einnahmen-Ausgaben-Rechnung je Sphäre mit Vorjahren, Vermögen, steuerliche Grenzen), Kassenprüfung und Jahresbericht (16, 10.14). Kassenprüfung im System **nur als Prüfungspaket** (ZIP mit Finanzbericht, Excel-Mappe, Belegen, Kontoauszügen und Prüfsummen), ohne eigenen Prüfungsablauf. **Kassenprüfer sehen in allen Berichten nur ihren Prüfungszeitraum.** Jahresbericht mit **KI-Entwurf**, wählbar per Vereinsparameter (aus, lokal, Mistral; Vorgabe Mistral), übertragen werden nur Kennzahlen (11.9). Jede ausgegebene Datei steht im Exportprotokoll mit Prüfsumme; als Dokument abgelegt wird eine Fassung mit „Als Dokument ablegen“, nicht jeder Download (Präzisierung von 10.14 und 16). Neues Recht „Jahresberichte erstellen und ablegen“; steuerliche Grenzen aus 10.16 als Vereinsparameter.

### Änderungen gegenüber v0.50
**Kurzfassungen und Anhang (rein redaktionell, keine fachliche Änderung).** Jede Kapiteldatei beginnt mit einem Block **Kurzfassung** (höchstens zehn Zeilen); `KURZFASSUNG.md` sammelt alle Blöcke und wird mit dem Inhaltsverzeichnis erzeugt. Verbindlich bleibt der Kapiteltext. Neu ist **Kapitel 23 (Anhang)**: Dorthin sind wortgleich verschoben die ausführliche Abwägung aus 3.9 (Bitemporalität), die Tabelle der verworfenen Alternativen aus 5.9 und die Tabelle „Was vorher fest im Konzept stand“ aus 5.12; an den alten Stellen steht ein Verweis, die Kapitelnummern bleiben. Die Änderungshistorie bis v0.45 liegt in `archiv/aenderungshistorie-bis-v0.45.md`. Technik: verbindlich ist die Technikdoku im Repository, `technik/` enthält Planungsstände (`technik/LIESMICH.md`). Die Fassung v0.50 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.50.md`.

### Änderungen gegenüber v0.49
**Dokumentliste übersichtlicher.** Erledigte Dokumente blendet die Liste zunächst aus. Erledigt ist ein Dokument, wenn nichts mehr offen ist (Art, Sichtkontrolle, Kennwort, Beleg bei Rechnung, Quittung und Kontoauszug, Partner bei der Beitrittserklärung); das System leitet das ab. Reiter links oben: **Eingang** als Sammler für alles ohne Art, mit Vorschlag und Stand der Erkennung, **Alle** und je **Bereich** der Dokumentarten mit der Zahl der offenen. **Ansehen** zeigt PDF und Bilder im Dialog statt als Download. Ein eingelesener **Kontoauszug** zeigt seine Umsätze und führt zu den Kontoumsätzen (Konto und Tage des Auszugs); Umsatz und Buchung führen zurück zur Datei der Bank. Angepasst ist 11.7. Die Fassung v0.49 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.49.md`.

### Änderungen gegenüber v0.48
**Kündigen-Knopf und Mandatsende.** Kündigung, Tod und Streichung beenden auf Wunsch (Häkchen, vorbelegt) die Beitragsvereinbarung zum Austritt und widerrufen das Beitragsmandat ab dem Austritt, wenn keine andere laufende Mitgliedschaft es braucht. Die Kündigen-Knöpfe sind ausgegraut, wenn schon gekündigt ist oder die Mitgliedschaft nicht läuft; „Mitgliedschaft aufnehmen“, solange eine läuft. Tod und Streichung ersetzen eine erfasste Kündigung. Neu ist **„Kündigung zurücknehmen“** als Korrektur mit Begründung, die auch den automatischen Widerruf zurücknimmt. Kündigungsbestätigung und Vorabankündigung lassen sich als **„anders erledigt“** vermerken, einzeln oder für viele auf einmal; nach dem Altdatenimport räumt man so die Arbeitsliste ab. Angepasst sind 6.2, 8.2, 8.3 und 11.3. Die Fassung v0.48 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.48.md`.

### Änderungen gegenüber v0.47
**Mitgliederversammlung: Stichentscheid, Berichtigung, Protokoll als PDF.** Bei Stimmengleichheit entscheidet die Versammlungsleitung, wenn der Verein das eingestellt hat (neuer Vereinsparameter, Vorgabe aus; nur bei einfacher Mehrheit). Ein falsch erfasstes Ergebnis wird berichtigt statt geändert: neue Zeile mit Begründung, das alte bleibt sichtbar; ein dadurch weggefallener Beschluss gilt ab dem Versammlungstag als aufgehoben, eine angenommene Wahl bleibt. Das Protokoll lässt sich als PDF mit Unterschriftszeilen herunterladen. Angepasst sind 14.1 und die Parameterliste (5.12). Die Fassung v0.47 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.47.md`.

### Änderungen gegenüber v0.46
**Weitere Anlässe und Systemmails im Verlauf (Teil B).** Widerruf, Kontowechsel, Beitragsänderung und Streichung bekommen je einen Schalter (Vorgabe „anbieten“) und eigene Zwecke; Kontowechsel und Beitragsänderung gelten bei laufendem Einzug als neue Dauer-Vorabankündigung (11.3, 8.3). Systemmails an bekannte Partner stehen mit vollem Text im Kommunikationsverlauf, Links mit Schlüssel unkenntlich; gelöscht mit der Anonymisierung (11.3, 17.4).

### Änderungen gegenüber v0.45
**Automatische Nachrichten je Anlass.** Bei Aufnahme, Mandat, Online-Antrag, Annehmen und Ablehnen eines Aufnahmeantrags und Kündigung stellt der Verein je Anlass ein, ob das System eine Nachricht **anbietet**, **vorschlägt**, **immer erzeugt** oder gar nicht (11.3, 5.12). Alles an Mitglieder und Antragsteller geht über den **Ausgang**. Neu sind die Zwecke **„Begrüßung“** (ohne Mandat oder ohne laufenden Einzug; nennt ein vorhandenes Mandat) und **„Ablehnung des Aufnahmeantrags“** (6.2), die **Eingangsbestätigung** des Online-Mitgliedsantrags als Systemmail (15.1) und die automatische **Kündigungsbestätigung** aus der Vorlage (Vorgabe), mit Arbeitsliste „Kündigung ohne Bestätigung“. Eine Mandatsbestätigung warnt bei schon bestätigtem Mandat. Geplant: Widerruf, Beitragsänderung, Kontowechsel, Streichung/Ausschluss als weitere Anlässe (Vorgabe „anbieten“) und Systemmails im Kommunikationsverlauf.

### Änderungen gegenüber v0.44
**Eingang bearbeiten und Belegerkennung (21.–23.11.2026).** Der Posteingang beginnt weiter vorne: „PDF kommt rein, evtl. splitten, kategorisieren, Felder in der Maske vorbelegen, ablegen“. (A) Jeder neue Eingang (PDF, Foto, E-Rechnung als XML) wird im Hintergrund gelesen wie ein Stapel; ein **lokales Sprachmodell** gibt für Seiten ohne Code zusätzlich einen **Hinweis**, wo ein Schriftstück beginnt und welche Art es ist (Vereinsparameter „KI im Eingang“, Vorgabe aus). Code und Trennblatt gehen immer vor. (B) Eine Maske **„Eingang bearbeiten“** zeigt die Seiten, teilt **von Hand an jeder Stelle** (nicht nur an QR-Codes), lässt Seiten weg, wählt die Art je Schriftstück mit Angabe der Quelle und legt mit einem Knopf ab; ein einzelnes Schriftstück ordnet den Eingang selbst ein. (C) Für Rechnungen, E-Rechnungen und Quittungen liest das System die **Belegfelder in allen drei Stufen** von 10.6.1 (E-Rechnung, GiroCode, Texterkennung mit lokalem Sprachmodell), zeigt die Quelle je Feld und legt den Beleg auf Wunsch gleich mit an. (D) Der **passende Kontoumsatz** wird von beiden Seiten vorgeschlagen (Beleg → Umsatz, Umsatz → Beleg), die **Kategorie** aus früheren Buchungen derselben Gegenpartei, sonst als markierter KI-Vorschlag. Der Beleg trägt dafür Rechnungsnummer und IBAN des Empfängers. Angepasst sind 10.6.1, 11.7, 11.9 und die Parameterliste (5.12). Die Fassung v0.44 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.44.md`.

### Änderungen gegenüber v0.43
**Änderungsprotokoll anzeigen: wer hat einen Datensatz geändert (21.–23.11.2026).** Das Protokoll (3.2, 5.3, 18.1) bleibt die **einzige Quelle**; es gibt weiterhin keine Spalten „geändert von“ in den Tabellen. Neu ist, es **lesbar zu machen**: (A) **Wer** steht jetzt lückenlos: auch Hintergrundaufträge (Aussendungen, Portalanfragen, Postfachabruf) tragen den Benutzer, der sie ausgelöst hat, und der Import nennt den Namen aus `--ersteller`; ohne Benutzer steht „System“. (B) Die Partneransicht hat den Reiter **Änderungen** mit Wann, Wer, Was, altem und neuem Wert und Grund zu allem, was zu diesem Partner protokolliert wurde. (C) Eine **eigene Seite „Änderungsprotokoll“** (Verwaltung) zeigt alle Einträge mit Spaltenfiltern und einem Knopf **Kette prüfen**, der die Prüfkette nachrechnet. (D) Am Wert steht per (i) „**zuletzt geändert von … am …**“ samt Weg. Alles ist an das vorhandene Recht „Protokoll sehen“ (Vorsitz, Kasse, Kassenprüfung, Mitgliederverwaltung, Datenschutz) gebunden. **Alte Werte sind damit sichtbar** und gehören ins Verzeichnis der Verarbeitungstätigkeiten und in die TOMs; Kennwörter, Zwei-Faktor-Geheimnisse und IBAN zeigt Fundus nie im Klartext, nur dass sie sich geändert haben. Angepasst sind 3.2, 18.1 und das Handbuch. Die Fassung v0.43 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.43.md`.

### Änderungen gegenüber v0.42
**Mistral OCR und Anrede aus dem Vornamen für die KI-Vorbelegung.** Die Texterkennung der Beitrittserklärung ist **wählbar**: lokal mit Tesseract (Vorgabe) oder mit **Mistral OCR**, einem Dienst in der EU, der Handschrift und Ankreuzfelder deutlich besser liest. Bei Mistral geht **jede Seite einzeln** hinaus, nie ein ganzes Dokument, und das Seitenbild bleibt **unverändert und ungeschwärzt**, weil die IBAN gerade gelesen werden soll; das ist die bewusste, in E-41 festgehaltene **Ausnahme von der Schwärzung vor externen Diensten** (E-15). Voraussetzungen: Vereinsparameter „Texterkennung der Beitrittserklärung“ (Vorgabe „lokal“), Schlüssel in der `.env`, Auftragsverarbeitungsvertrag des Vereins, Eintrag im Verzeichnis der Verarbeitungstätigkeiten, Bestätigung der Schwellwertprüfung. Fällt Mistral aus, liest das System lokal weiter. Das Sprachmodell dahinter bleibt auf dem eigenen Server. Neu ist außerdem **„Anrede aus dem Vornamen vorschlagen“** (Vorgabe aus): Steht auf dem Scan keine Anrede, leitet das lokale Modell sie aus dem Vornamen ab (nur der Vorname geht ans Modell), als markierter Vorschlag mit Hinweis; bei uneindeutigen Vornamen bleibt das Feld leer. Angepasst sind 11.9 und die Parameterliste (5.12). Die Fassung v0.42 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.42.md`.

### Änderungen gegenüber v0.41
**Korrespondenz und Mails ansehen.** Am Partner stehen gesendete Nachrichten und eingegangene Mails in **einem gemeinsamen Verlauf**, neueste zuerst, auch Rückläufer zu seinen Nachrichten. Jeder Eintrag lässt sich **ansehen**: eine gesendete Nachricht genau so, wie sie hinausging, mit Zustellstand und Anhängen, ein Brief als PDF aus der gespeicherten Momentaufnahme. Eine Mail aus dem Postfach zeigt das System mit Kopf, Text und allen Anhängen (auch den nicht als Dokument abgelegten, nur zum Herunterladen), bei Rückläufern mit lesbarem Zustellbericht und der mitgeschickten Originalmail. Fremdes HTML erscheint **gesichert** (bereinigt, abgeschottet, keine Bilder fremder Server), mit Umschalter auf reinen Text. Angepasst sind 11.3 und 11.6. Die Fassung v0.41 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.41.md`.

### Änderungen gegenüber v0.40
**Mandate: Widerruf zurücknehmen, Mandatsbestätigung, Stand der Vorabankündigung, alles als RCUR.** Ein **irrtümlich erfasster Widerruf** lässt sich als Korrektur mit Pflichtbegründung zurücknehmen; das Mandat gilt danach so, als wäre es nie widerrufen worden, und das Änderungsprotokoll hält Widerruf und Rücknahme fest. Ein echter Widerruf des Zahlers bleibt endgültig; die Rücknahme geht nicht bei verfallenem Mandat, gelöschten Bankdaten oder beendeter Bankverbindung. Beim **Erfassen eines Mandats** in der Partneransicht kann die Kasse eine **Mandatsbestätigung** in den Ausgang legen (eigener Zweck, kein Willkommenstext), auch nachträglich; zahlt schon ein Jahresbeitrag über das Mandat, nennt sie Betrag und Termin und gilt als Dauer-Vorabankündigung. Die Partneransicht zeigt je Mandat, **was zuletzt angekündigt** ist und ob der nächste Einzug neu angekündigt werden muss. Neuer Vereinsparameter **„Alle Lastschriften als Folgelastschrift (RCUR)“** (Vorgabe aus): auch die erste Lastschrift eines Mandats geht als RCUR, die Datei hat dann einen Sammelauftrag und es kommt eine Sammelgutschrift. Angepasst sind 8.2 und 8.3. Die Fassung v0.40 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.40.md`.

### Änderungen gegenüber v0.39
**Kopie gesendeter Mails im Vereinspostfach.** Mails, die Fundus über das Vereinspostfach verschickt, fehlten im Webmailer, weil der Versand über SMTP keine Kopie ablegt. Jetzt legt Fundus von **jeder** versendeten Mail (Aussendung, Einzelnachricht, Antwort, Vorabankündigung, Mahnung, Systemmail, Testmail) eine Kopie als gelesen in den Ordner **„Gesendet“** des Postfachs. Das geschieht im Hintergrund nach dem Versand; scheitert die Ablage, bleibt die Mail versendet und wird nicht noch einmal verschickt, nur die Ablage wird wiederholt. Den Ordner erkennt Fundus selbst (Kennzeichen des Servers, sonst üblicher Name); er lässt sich einstellen, und die Ablage lässt sich abschalten, falls der Anbieter die Kopie schon selbst ablegt. Angepasst sind 11.3 und 11.6. Die Fassung v0.39 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.39.md`.

### Änderungen gegenüber v0.38
**KI-Vorbelegung der Aufnahme mit einem lokalen Sprachmodell.** Erster Einsatz der dritten Stufe aus 11.9: Fundus liest gescannte Beitrittserklärungen **im Hintergrund gleich nach dem Ablegen** mit Texterkennung und einem Sprachmodell **auf dem eigenen Server** (Ollama mit Qwen3 4B, eigener Container ohne Weg nach draußen) und schlägt die Felder der Aufnahmemaske vor: Name, Anschrift, Kontakt, Eintritt, Beitrag, Zahlweise, Konto mit IBAN und Datum des Mandats. „Als Mitglied aufnehmen“ an der Beitrittserklärung öffnet die Maske vorbelegt; gelesene Felder sind markiert, ein Mensch prüft am Scan und speichert. Danach prüft Fundus wie immer selbst (IBAN-Prüfziffer, Mindestbeitrag, Anschrift, Datum); was nicht passt, steht als Hinweis in der Maske. **Die IBAN wird beim lokalen Modell nicht geschwärzt**, sie muss im Vorschlag lesbar bleiben; geschwärzt wird nur vor einem externen Dienst. Der gelesene Text wird nicht gespeichert, der Vorschlag nur verschlüsselt bis zur Aufnahme; danach bleiben Ergebnis und geänderte Felder für die Trefferquote. Funktionsschalter, Vorgabe aus. Angepasst sind 6.2 und 11.9. Die Fassung v0.38 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.38.md`.

### Änderungen gegenüber v0.37
**Externe Ablage direkt in der Nextcloud, nur schreiben, mit Löschliste; Import-Ordner; PDFs mit Kennwort.** Fundus bindet die Nextcloud des Vereins direkt an (statt eines NAS mit verschlüsselter Ablage). Dokumente liegen dort im **Klartext** in einer flachen Struktur Bereich/Jahr mit sprechendem Namen (Datum, Dokumentart, **Partnernummer** statt Mitgliedsnummer, Name); kein Ordner je Person; der Schutz ist die Freigabe. Fundus darf dort **nur schreiben**: nichts umbenennen, überschreiben oder löschen; bei gleichem Namen kommt „ (2)“ dazu, und eine geänderte Vorlage gilt nur für neue Dateien. Was weg muss, steht auf der **Löschliste Ablage** und wird von Hand gelöscht und abgehakt. Der **Vereins-Export** geht monatlich vollständig im Klartext (mit IBAN, ohne Dokumente) in die Ablage, 12 Generationen, ältere auf die Löschliste. Neu ist ein **Import-Ordner** als Eingangsweg in den Posteingang; nur dort löscht Fundus eine Datei nach der Übernahme. **PDFs mit Kennwort** (Mail, Import, Upload): Fundus entfernt reinen Rechteschutz, probiert hinterlegte Kennwörter und legt die entsperrte Fassung als Version 2 neben das Original; sonst Arbeitsliste „PDF mit Kennwort“. Ist das Ziel nicht erreichbar, holt Fundus die Übertragung nach; nach 24 Stunden erscheint ein Hinweis. Angepasst sind 11.6, 11.7, 18.4 und 18.5. Die Fassung v0.37 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.37.md`.

### Änderungen gegenüber v0.36
**Ausgang für Einzelnachrichten; Dubletten und fehlende Mandate im Altdatenimport.** Einzelnachrichten gehen nicht mehr sofort hinaus, sondern liegen im **Ausgang** und werden einzeln freigegeben oder verworfen: persönliche Mails und Briefe, Antworten aus dem Vereinspostfach, die Begrüßung bei der Aufnahme und die Mitteilungen aus der Altdatenübernahme. Aussendungen behalten ihre eigene Freigabe, Vorabankündigungen und Mahnungen den Erzeugen-Schritt im Lauf, Systemmails gehen sofort. Freigeben darf der Ersteller selbst; ein Vereinsparameter verlangt stattdessen eine zweite Person (Vorgabe aus, Gegenlesen ohne Nachkontrolle, keine Vier-Augen-Freigabe nach 4.2). Bei der persönlichen Mail gibt es „Sofort versenden“. Liegt eine Nachricht zwei Stunden (Vereinsparameter) im Ausgang, bekommt der Ersteller eine Erinnerung. Eine Begrüßung gilt erst ab der Freigabe als Dauer-Vorabankündigung. **Altdatenübernahme:** Dieselbe Person mehrfach Mitglied (Eltern je Kind einmal) wird **ein** Partner mit einer Mitgliedschaft, wenn Vor- und Nachname gleich sind und Anschrift, IBAN oder E-Mail übereinstimmt; die Beiträge werden addiert und über ein Mandat eingezogen. Lastschrift mit gültiger IBAN, aber ohne Mandatsreferenz bekommt ein Mandat mit neuer Referenz (ein unterschriebenes Mandat liegt vor). In beiden Fällen bekommt das Mitglied eine Mitteilung (Mitgliedsnummer, Beitrag, Mandatsreferenz, gekürzte IBAN), die im Ausgang auf die Freigabe wartet; bei jährlicher Lastschrift ist sie zugleich Dauer-Vorabankündigung wie die Begrüßung. Angepasst sind 6.5 und 11.3. Die Fassung v0.36 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.36.md`.

### Änderungen gegenüber v0.35
**Status „aktiv/gekündigt“.** Ist eine Kündigung erfasst, bleibt die Mitgliedschaft bis zum Austritt fachlich aktiv (oder ruhend): Beitrag, Stimmrecht, Einladungen, Lastschrift und gespeicherte Filter ändern sich nicht. Angezeigt wird sie aber als **„aktiv/gekündigt“** (bzw. „ruhend/gekündigt“) in Orange statt grün „aktiv“, in Mitgliederliste und Partneransicht. Im Spaltenfilter „Status“ ist „aktiv/gekündigt“ ein eigenes Häkchen; „aktiv“ allein zeigt dort nur die ohne Kündigung. Ein Filter mit „aktiv“ oder „laufend“ (auch ein gespeicherter) meint weiter alle Aktiven. Angepasst sind 6.2 und 6.4. Die Fassung v0.35 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.35.md`.

### Änderungen gegenüber v0.34
**Logo, Anhänge und Handbuch.** Das Vereinslogo steht **oben rechts in jeder E-Mail**, auch in Systemmails (Kennwort, Portalzugang); es wird eingebettet, nicht nachgeladen, und jede Nachricht merkt sich die Fassung des Logos (11.3). **Anhänge** gibt es an der Mail oder dem Brief an eine Person und an Aussendungen: hochladen oder aus den Dokumenten wählen. Ein Anhang ist immer ein Dokument der Ablage (11.7); die Nachricht hält die genaue Dokumentversion fest (5.4.8). **Feste Anhänge an der Vorlagenfassung** (z. B. die Satzung an der Begrüßung) sind im Dialog vorbelegt und lassen sich abwählen oder ergänzen; sie verweisen auf das Dokument, sodass eine neue Version der Satzung automatisch mitgeht. **PDF-Anhänge** werden im Briefstapel hinter den jeweiligen Brief gedruckt (11.5); andere Dateiarten gehen nur per E-Mail. Neuer Vereinsparameter für die Gesamtgröße der Anhänge einer Mail (Vorgabe 10 MB). Das **Benutzerhandbuch** ist in Fundus abrufbar; jede Seite hat oben rechts einen Knopf „Handbuch“, der beim passenden Abschnitt öffnet (19.2). Angepasst sind 5.4.8, 11.3, 11.5 und 19.2. Die Fassung v0.34 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.34.md`.

### Änderungen gegenüber v0.33
**Altdatenübernahme: Hinweis, Kündigung und Austritt.** Der Freitext *Hinweis* wird, wie in 6.5 vorgesehen, **Notiz** am Partner (5.4.10; Datum = Importtag, intern, unveränderlich). Das *Kündigungsdatum* ist im Altsystem nicht eindeutig: mal Eingang der Kündigung, mal Tag der Erfassung. Liegt es vor dem Austritt, wird es Eingang der Kündigung; sonst (oder wenn es unlesbar ist) bleibt es als Notiz am Partner erhalten statt verworfen zu werden. **Neue Importregel:** Ist *Austritt* gefüllt, endet die Beitragsvereinbarung zum Austritt und das Mandat wird ab dem Austritt widerrufen (Grund „Mitgliedschaft beendet (Altsystem)“), wie es sonst die Prüfliste „Nach Austritt“ (7.4) vorschlägt; ein nur aus der Kündigung berechneter Austritt ändert am Mandat nichts. Angepasst ist 6.5. Die Fassung v0.33 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.33.md`.

### Änderungen gegenüber v0.32
**Ein-Personen-Betrieb (technisch E-40).** In kleinen Vereinen führt oft eine Person die Kasse (oder den Vorsitz) und betreut zugleich Fundus. Das ist erlaubt, aber mit zwei Logins: Administration und Fachrollen liegen nie auf demselben Konto. Die Person bekommt dafür ein Zweitkonto nur für die Administration (ohne Fachrollen, ohne Mitgliederportal). Die Abnahme der Einrichtung bleibt; abnehmen muss nur ein anderes Konto als das vorlegende, also im Ein-Personen-Betrieb das Fachkonto der Person, wenn es das Recht „Einrichtung abnehmen“ hat. Geändert: 4.1 (Administrator).

### Änderungen gegenüber v0.31
**Restfälle der Altdatenübernahme werden übernommen und protokolliert statt abgelehnt (zweiter Probelauf).** Familieneintrag ohne Vorname: als Familie übernommen (Hinweis), die Person wird in Fundus nachgetragen. Fehlendes Eintrittsdatum: Ersatzdatum aus einem Vereinsparameter (Vorgabe 01.01.2025), Prüfliste. Lastschrift ohne Mandat: ohne Mandat übernommen, das Mandat wird in Fundus nachgeholt. Unklare Anrede: neue neutrale Anrede **„Person“** neben Frau und Herr (5.4.1; Briefanrede „Guten Tag Vorname Nachname“). Straße ohne Hausnummer: übernommen, Prüfliste. Angepasst sind 5.4.1 und 6.5. Die Fassung v0.31 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.31.md`.

### Änderungen gegenüber v0.30
**Formatfragen der Altdatenübernahme geklärt (Probelauf mit dem echten Export, 19.11.2026).** Die teilbare Fassung des Prüfprotokolls beantwortet die offenen Punkte aus 6.5: *Zahlmerkmal* hat genau drei Werte (Abwicklung über Konto, Rechnung, Nichtzahler); *Beträge* enthält trotz des Plurals immer **einen** Betrag, in gemischter Form (Text mit Komma, Zahl, mit „€“); *Austritt* ist der **letzte Tag** der Mitgliedschaft (alle Austritte liegen auf dem 31.12.). Die Abgleichzahlen gehen auf: Beitragssumme gleich, Unterschiede bei Mitgliedern und Mandaten vollständig erklärt. **Familien- und Paareinträge** („Familie“ oder doppelte Briefanrede): *Entscheidung 19.11.2026:* Mitglied wird die im Vornamen genannte Person; das Feld *Vorname* wird **1:1 übernommen**, auch wenn es mehrere Namen enthält (z. B. „Anna & Max“), ohne Aufteilung oder Bereinigung; „Familie“ bzw. die Paaranrede bleibt nur Briefanrede (satzungskonform, eine Mitgliedschaft, eine Stimme, ein Beitrag). Eine Familienmitgliedschaft kann mit der Satzungsänderung 2027 kommen (21.1 Nr. 54). Angepasst sind 6.5, 21.2 (E16) und 21.3 (O11 erledigt). Die Fassung v0.30 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.30.md`.

### Änderungen gegenüber v0.29
**Prüfprotokoll des Altdatenimports teilbar machen.** Das Prüfprotokoll des Probelaufs enthält echte Mitgliederdaten und lässt sich deshalb nicht weitergeben, etwa zur Klärung von Formatfragen. Neu in 6.5: Zu jedem Prüfgrund enthält das Protokoll zusätzlich eine **anonymisierte Beispielzeile**, und es gibt eine **teilbare Fassung**, die nur aus Zählern und diesen Beispielzeilen besteht. Die Anonymisierung ersetzt Namen, Anschriften, E-Mail, IBAN und Hinweistexte durch Platzhalter, die die **Form** des Wertes erhalten (z. B. „Q 7, 24“ → „X 9, 99“, „12a“ → „99x“), damit das Formatproblem sichtbar bleibt. Werte ohne Personenbezug (Zahlmerkmal, Beträge, Land) bleiben im Klartext; Datumsangaben bleiben in Format, Tag und Monat, das Jahr wird um 4 bis 20 Jahre verschoben (Nachtrag aus dem Bau). Angepasst sind 6.5 und 21.3 (O11). Die Fassung v0.29 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.29.md`.

### Änderungen gegenüber v0.28
**Eingangsrechnungen automatisch erkennen.** Neu ist das Unterkapitel 10.6.1: Rechnungen, die der Verein erhält, werden in fester Rangfolge gelesen: zuerst strukturierte Daten (XRechnung, ZUGFeRD), dann der GiroCode (EPC-QR), erst zuletzt Texterkennung und Lernen. Die höhere Stufe gewinnt, die niedrigere füllt nur Lücken; Widersprüche, doppelte Rechnungen und geänderte IBAN werden als Warnung gezeigt, der Mensch bestätigt immer. Angepasst sind 10.6 (Verweis), 11.9 (Verweis, Stufe „Regeln“) und die Regelliste (I72). Die Fassung v0.28 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.28.md`.

### Änderungen gegenüber v0.27
**Aufbau der Oberfläche nach Arbeitsabläufen.** Die Bereiche folgten bisher den Tabellen („Mitglieder“, „Finanzen“). Sie folgen jetzt den Abläufen der Kasse. Neu ist das Unterkapitel 19.2: acht Hauptbereiche, eigener Bereich „Beiträge & Lastschrift“, „Finanzen“ heißt „Kassenbuch“, Spenden bekommen später einen eigenen Bereich, Reiter stehen in Arbeitsreihenfolge, Einstellungen rechts, und Querverweise verbinden die Bereiche. Das Mockup ist nachgeführt, die Umsetzung ist in Fundus gemergt. Fachliche Regeln ändern sich nicht.

### Änderungen gegenüber v0.26
**Satzung des Beispielvereins ausgewertet.** Grundlage ist die Abschrift der Satzung. Fünf Punkte ändern das Konzept:

| Punkt | Satzung | Im Konzept |
|---|---|---|
| **Keine Ehrenamtspauschale** | Vorstand ohne Vergütung; auch sonst werden keine Pauschalen gezahlt | Schalter bleibt, Startwert des Beispielvereins **aus** (5.12, 10.13, 21.1 Nr. 18, 21.2 E11, E14) |
| **Mindestalter 18** für natürliche Personen | Aufnahme ab 18 | neuer Parameter „Mindestalter für die Mitgliedschaft“, neue Regel I70 (5.12, 6.1, 6.6) |
| **Umlaufbeschluss nur einstimmig aller Vorstandsmitglieder** | Umlauf nur mit Zustimmung aller | Mehrheitsregel „Zustimmung aller Mitglieder des Gremiums“ ausdrücklich, fehlende Stimme zählt als Nein; dazu Stichentscheid (5.12, 12.3) |
| **Geborene Stimmberechtigte** der MV ohne Mitgliedschaft (Schulleitung und Stellvertretung) | Stimmrecht kraft Funktion | neue Regelliste, Stimmberechtigtenliste der MV, höchstens eine eigene Stimme je Person (I71) (5.12, 14.1) |
| **Löschung beim Austritt** von Name, Anschrift und Geburtsjahr aus dem Mitgliederverzeichnis | sofort mit dem Austritt | neuer Parameter; Kassendaten bleiben bis zum Ende der steuerlichen Frist gesperrt erhalten (5.12, 17.4) |

Außerdem sind die übrigen Satzungswerte als **Startwerte des Beispielvereins** in 5.12 eingetragen (Aufnahme durch den Vorstand mit Beschwerde an die MV, Ausschluss, Kündigung, Einladungsfrist, Anträge zur MV, Vollmachten, Mehrheiten und Beschlussfähigkeit, Vergütung des Vorstands, Ämterhäufung). Was die Satzung nicht regelt, ist mit **[?]** markiert. Angepasst sind außerdem 21.1 (Nr. 53) und 21.2 (E4). Die Fassung v0.26 liegt unverändert als `fachkonzept-foerderverein-v0.26.md` daneben.

### Änderungen gegenüber v0.25
**Ideen aus der Altsoftware FIRMA&VEREIN.** Die Konzeptseiten der heute genutzten Software wurden ausgewertet ([inspiration-fuvwin.md](inspiration-fuvwin.md)). Übernommen sind sechs kleine Alltagsideen, alle ohne Änderung am Datenmodell:

| Thema | Wo |
|---|---|
| **Arbeitslisten am Stück abarbeiten**: „Speichern und nächster“ mit Zähler, Reiter bleibt beim Weiterblättern, eindeutiger Treffer der Schnellsuche öffnet direkt, „Speichern und neu“ | 6.4, 19 |
| **Auswahl in Klartext** über jeder Liste, im Kopf jedes Exports und Ausdrucks und an Aussendung, Lauf und Massenänderung; Massenaktionen wirken nur auf eine ausdrücklich gespeicherte Auswahl | 6.4, 11.3, 18.3, I69 |
| **Laufende Prüfliste „Beitrag nicht erhebbar“** auf der Startseite der Kasse, nicht erst im Lastschriftlauf | 7.4, 19 |
| **Vorschau des Beitragslaufs als vollständige Soll-Liste**: jedes aktive Mitglied genau einmal, gegliedert nach Zahlweise, mit Abstimmsumme | 7.4, I66 |
| **Verwendungszweck als Vorlage** mit Platzhaltern, Nummer vorn, Längenprüfung statt stillem Abschneiden | 5.12, 8.3, I67 |
| **Hinderungsgründe auf der Löschliste** („gesperrt, weil offener Saldo / zahlt für ein anderes Mitglied …“) | 17.4, I68 |

Was aus der Altsoftware bewusst **nicht** übernommen wird, steht als Begründung in Kapitel 20. Die Fassung v0.25 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.25.md`.

### Änderungen gegenüber v0.24
**Kündigung zum Jahresende.** Beim Beispielverein gilt eine Kündigung, die bis einschließlich Dezember eingeht, noch zum Ende des laufenden Geschäftsjahres. Ein Förderverein hat keine laufenden Kosten zu decken, und nach Ablauf einer Frist noch einen ganzen Jahresbeitrag einzuziehen wäre unfreundlich. Der Startwert des Beispielvereins in 5.12 ist deshalb „ohne Frist zum Ende des Geschäftsjahres“. Die Frist bleibt ein Parameter, die Plattform-Vorgabe bleibt „3 Monate“ **[A]**. Neu sind in 6.2 die **Schnellaktion „Kündigen zum GJ-Ende“** (Eingang heute, Austritt zum Ende des laufenden Geschäftsjahres; reicht die Frist nicht, gibt es einen Hinweis und eine Pflichtbegründung statt einer stillen Verschiebung) und in 11.3 die **Mustervorlage „Kündigungsbestätigung“**: Dank für die Mitgliedschaft mit ihrer Dauer, Austrittsdatum und, nur solange der Jahresbeitrag noch nicht eingezogen ist, der Hinweis auf den Einzug mit dem Termin aus dem Lastschriftlauf. Die Fassung v0.24 liegt unverändert als `fachkonzept-foerderverein-v0.24.md` daneben.

### Änderungen gegenüber v0.23
**Adressprüfung.** In den Altdaten stecken viele fehlerhafte Anschriften. Neu ist **18.7**: Ein **selbst betriebener Adressdienst** auf Basis von OpenStreetMap (beim Beispielverein Photon mit einem Kartenauszug für die Region) hilft an zwei Stellen. Er macht **Vorschläge beim Eingeben** einer Anschrift, und er gleicht in einem **Massenabgleich** alle Anschriften ab (Bestand und Altdaten vor der Übernahme). Abweichungen werden nur vorgeschlagen und landen auf einer Klärungsliste, nie wird automatisch überschrieben. Übernommen wird ein Vorschlag als „Korrigieren“ mit Begründung. Anschriften verlassen dabei das Netz des Vereins nicht; ein externer Dienst wie Google ist ausgeschlossen. Fundus funktioniert ohne den Dienst vollständig. Angepasst sind 5.12 (Funktionsschalter und Schwellen; die Adresse des Dienstes ist Betriebseinstellung), 6.4, 6.5, 15, 21.1 (Nr. 51), 21.4 (Bau-Reihenfolge: vor der Altdatenübernahme) und das Glossar. Die Fassung v0.23 liegt unverändert als `fachkonzept-foerderverein-v0.23.md` daneben.

### Änderungen gegenüber v0.22
**So viel wie möglich einstellbar (Leitlinie).** Das ganze Konzept wurde auf fest verdrahtete Werte durchgesehen. Ergebnis:
- **Leitlinie** in 1.2 (Leitgedanke 6) und 5.12: Jeder fachliche Wert ist Einstellung, nicht Programmcode. Gesetzliche Werte kommen als Plattformkatalog mit Gültigkeit und Updates, nie fest im Code. Für jede neue Anforderung gilt die Prüffrage „Könnte ein anderer Verein oder dieser Verein später das anders wollen?“; wenn ja, wird es ein Parameter. Als Pflicht der Umsetzung in 19.1 (Regel 8) verankert.
- **Neu einstellbar** (5.12, neue Gruppen „Rollen, Rechte, Anmeldung“, „Listen und Texte“, „Fristen, Erinnerungen, Warnschwellen“): Rollen und Rechtematrix samt eigenen Rollen und Feldsichtbarkeit (4.3), Zugriffsdauer der Prüfrollen, automatische Abmeldung, Exportschwelle für die Zweckangabe, Gültigkeit von Download-Links, Auswahllisten, alle Texte und Vorlagen, Dublettenprüfung, Wiedervorlage vor Volljährigkeit, Vorwarnung vor Mandatsverfall, Wiedervorlage vor Ablauf des Freistellungsbescheids, Jahreslauf der Zuwendungsbestätigungen, Warnschwellen für wGB- und Umsatzsteuergrenzen und Haushaltsüberschreitung, Information über Kleinförderungen, Helfererinnerung, Erinnerungsfristen bei Datenschutzvorfällen und Betroffenenanfragen.
- **Betriebseinstellungen** der Installation (Prüfkette, Ausfalltest, Übergabefrist beim Betreiberwechsel) sind ebenfalls einstellbar statt fest (5.12, 17.6, 18.6).
- **Was fest bleibt** steht jetzt als Tabelle mit Begründung in 5.12 (ersetzt „Was bewusst nicht einstellbar ist“).
Angepasst sind 1.2, 4.3, 5.3, 5.7 (I38, I43), 5.12, 6.4, 6.6, 8.2, 9.2, 10.10, 10.12, 13.9, 14.2, 17.5, 17.6, 17.8, 18.3, 18.4, 18.6, 19, 19.1 und 21.1 (Nr. 50). Die Fassung v0.22 liegt unverändert als `fachkonzept-foerderverein-v0.22.md` daneben.

### Änderungen gegenüber v0.21
**Vier-Augen-Freigaben sind einstellbar.** Jede Freigabe durch eine zweite Person ist ein eigener Vereinsparameter mit „gilt ab“ (neue Gruppe „Freigaben“ in 5.12). Die Plattform-Vorgabe ist überall „an“; beim Beispielverein ist die Freigabe des Lastschriftlaufs **aus**, weil sie dort unüblich ist. Ist eine Freigabe abgeschaltet, greift eine **Nachkontrolle**: Der Vorgang wird als „ohne Zweitfreigabe“ gekennzeichnet, der Vorsitz bekommt eine Meldung mit den Eckdaten, und alle solchen Vorgänge stehen in einer Liste im Kassenprüfungspaket (neue Regel I64). Gesetzlich vorgeschrieben ist keine dieser Freigaben; fest bleiben nur zwei Schutzregeln: Niemand kann sich selbst eine Rolle geben (I65), und wo eine Freigabe eingeschaltet ist, müssen es zwei verschiedene Personen sein (I63). Angepasst sind 4.2, 4.3, 5.4.4, 5.7 (I8, I45, I63 bis I65), 5.12, 7.10, 8.3, 10.6, 10.14 (Kassenprüfungspaket), 17.5, 18.3, 18.4, 21.1 (Nr. 49) und 21.2 (E15). Die Fassung v0.21 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.21.md`.

### Änderungen gegenüber v0.20
**Rollen sind frei kombinierbar.** Eine Person darf beliebige Rollen gleichzeitig haben, auch Kassenwart, Administrator und Betreiber zusammen; ihre Rechte addieren sich. Es gibt genau **eine Unvereinbarkeit**: Wer im Prüfungszeitraum die Kasse geführt hat, darf diesen Zeitraum nicht als Kassenprüfer prüfen (neue Regel I62). Die Vier-Augen-Freigaben bleiben, aber als Regel **je Vorgang** und nicht als Rollensperre: Die freigebende Person muss eine andere sein als die auslösende, welche Rollen beide auch haben (neue Regel I63, verallgemeinert I8 und I45). Damit kann sich auch ein Administrator keine Rolle selbst geben, weil die Rollenvergabe eine Vier-Augen-Aktion ist. Angepasst sind 4.1, 4.2, 4.3, 5.7, 5.12 („Was bewusst nicht einstellbar ist“), 21.1 (Nr. 48) und 21.2 (E15). Die Fassung v0.20 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.20.md`.

### Änderungen gegenüber v0.19
**Kein fester Termin für Kategorien und Aufteilungsschlüssel.** Die Kassenbuch-Vorlage braucht nur **Startwerte**. Kategorien, Sphären und Aufteilungsschlüssel bleiben auch in der Übergangszeit frei änderbar (mit „gilt ab“). Beim Einlesen gleicht Fundus die Werte der Tabelle mit den Einstellungen ab: Umbenannte oder ersetzte Werte werden über eine **Zuordnung alt → neu** aufgelöst, die einmal festgelegt und für die ganze Datei angewandt wird; unbekannte Werte landen in der Klärungsliste des Prüfprotokolls. Ein Aufteilungsschlüssel wird beim Einlesen mit den Anteilen angewandt, die am Buchungsdatum gelten, nicht mit denen zum Zeitpunkt des Vorlagen-Exports. Angepasst sind 10.8, 18.3 und 21.2 (E8, E9). Die Fassung v0.19 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.19.md`.

### Änderungen gegenüber v0.18
**Die Excel-Vorlage für das Kassenbuch 2027 erzeugt Fundus selbst.** Es gibt dafür keine handgebaute Tabelle: Fundus exportiert die Vorlage im selben **Kassenbuch-Tabellenformat**, das auch der Kassenbuch-Export (18.3) und der Vereins-Export (Takeout, 18.4) verwenden. Die Nacherfassung liest die ausgefüllte Tabelle in genau diesem Format wieder ein (10.8). Damit wird das Format schon vor der Inbetriebnahme gebaut und im Echtbetrieb erprobt; der Takeout bekommt es ohne Zusatzaufwand. Neu ist der Abschnitt „Kassenbuch-Tabellenformat“ in 18.3; angepasst sind 10.8, 18.4, 21.1 (Nr. 47) und 21.2 (E8, E9). *Nachtrag v0.20:* Der dort genannte Termin für Kategorien und Schlüssel entfällt wieder. Die Fassung v0.18 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.18.md`.

### Änderungen gegenüber v0.17
**Kassenbuch 2027: Excel zuerst, Nacherfassung in Fundus als Regelfall.** Fundus geht weiterhin als Gesamtpaket in Betrieb; einen vorgezogenen Kassenbuch-Betrieb gibt es nicht. Ab 01.01.2027 führt der Verein das Kassenbuch in der bisherigen Excel-Tabelle; mit der Inbetriebnahme von Fundus (geplant Ende Februar bzw. März 2027) wird das Jahr 2027 von Anfang an nacherfasst. Geschäftsjahr und Kassenbuch in Fundus beginnen trotzdem am 01.01.2027 (10.8, 21.1 Nr. 42, 21.2 E8, 21.4). Die Fassung v0.17 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.17.md`.

### Änderungen gegenüber v0.16
**Weitere Entscheidungen (17.11.2026), eingetragen in 21.1 Nr. 39 bis 46 und 21.2.** Wichtig dabei: Die Werte sind **Startwerte des Beispielvereins**. Mindestbeitrag, Mitgliedsarten, Rhythmen, anteiliger Beitrag und Sphären-Aufteilungsschlüssel bleiben frei konfigurierbare Vereinsparameter mit „gilt ab“ (5.12).
- **Beiträge:** Mindestbeitrag derzeit **12 € im Jahr**, nur **eine Mitgliedsart**; Rhythmus **jährlich**, bei Eintritt im Laufe des Jahres der **volle Jahresbeitrag** (7.2, 7.3, 5.12).
- **Sphären bei Festen:** Standgebühren, Mietkosten und ähnliche gemischte Kosten werden standardmäßig nach einem **Aufteilungsschlüssel** verteilt; Schlüssel sind eine zeitabhängige Regelliste und je Buchung änderbar (10.5).
- **Kassenbuch-Start 01.01.2027** mit Rückfallplan, falls Fundus zum Jahreswechsel noch nicht bereit ist (10.8).
- **Klassifizierungsvorschläge an**, externer Dienst erlaubt (nur EU-Anbieter mit AV-Vertrag, Mensch bestätigt immer) (11.9).
- **Externes Ablageziel: NAS des Betreibers.** Folgen beschrieben: privates Gerät eines Vorstandsmitglieds, deshalb Regelung im Vorstandsbeschluss zum Betrieb, Übergabe bei Amtswechsel, lesbare Sicherung verschlüsselt (18.5).
- **Lizenz von Fundus: EUPL-1.2** (18.6, O12 teilweise erledigt). **Technikstack:** Laravel, Filament und PostgreSQL; das Fachkonzept bleibt technikfrei, Einzelheiten in `technik/` (21.1, 21.5).

Die Fassung v0.16 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.16.md`.

### Änderungen gegenüber v0.15
**Vereinslogo hinterlegen.** Neue Merkmalsgruppe **Erscheinungsbild** an den Vereinsstammdaten: Logo in Varianten, Briefbogen und Absenderzeile, zeitabhängig mit „gilt ab“. Briefe, E-Mails, Rechnungen, Bestätigungen, Formulare, Portal und öffentliche Seiten verwenden die Fassung, die am Erstellungstag gilt (5.4.0, 5.12, 11.3, 21.2 E1). Die Fassung v0.15 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.15.md`.

### Änderungen gegenüber v0.14
**Regelwerke und Formulare des Vereins werden versioniert hinterlegt.** Satzung, Beitragsordnung, Förderrichtlinie, Erstattungsordnung, Datenschutzordnung, Geschäftsordnungen, Datenschutzhinweise und Impressum sind **Regelwerke** mit **Fassungen**: jede Fassung mit Wortlaut, Beschluss, Gültigkeit und bei der Satzung mit Eintragungsdatum. Beitritts-, Antrags-, Mandats-, Spenden- und Auslagenformulare sind ebenfalls versioniert und verweisen auf die Regelwerksfassungen, auf denen sie beruhen. Vorgänge halten fest, nach welcher Fassung sie entstanden sind, z. B. „Antrag nach Förderrichtlinie Fassung 2“ (neues Kapitel 12.5, Entitäten in 5.4.6, Regeln I57 bis I61). Der bisherige „Satzungsstand“ geht darin auf. Angepasst sind außerdem 5.4.2, 5.4.3, 5.4.7, 5.4.11, 5.12, 12.2, 13.2, 21.1 (Nr. 38), 21.2 (E22) und das Glossar. Die Fassung v0.14 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.14.md`.

### Änderungen gegenüber v0.13
**Keine Ausbaustufen mehr.** Fundus wird als **ein Gesamtpaket** gebaut und in Betrieb genommen. Der Stufenplan (bisher 21.4) entfällt; an seine Stelle tritt ein Hinweis zur sinnvollen Bau-Reihenfolge, der nur fachliche Abhängigkeiten beschreibt und keine Lieferstufen festlegt (21.4). Angepasst sind 10.13, 20, 21.1 (Nr. 27 überholt, neue Nr. 37), 21.4 und 21.5. Die Fassung v0.13 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.13.md`.

### Änderungen gegenüber v0.12
**Alle übrigen fachlichen Befunde aus dem Review eingearbeitet (offener Punkt O16).** Fünf Fragen sind entschieden (21.1 Nr. 31 bis 35), eine sechste kam aus dem Technikkonzept (Nr. 36).
- **Datenschutz:** Rechtsgrundlagen je Verarbeitung vollständig, Antragsbearbeitung ohne Einwilligung (17.1). Vorgang **Betroffenenanfrage** mit Identitätsprüfung und Monatsfrist; Einschränkung (Art. 18), Mitteilung an Empfänger (Art. 19), Widerspruch (Art. 21) und Information bei Daten von Dritten (Art. 14) ergänzt (17.3). Löschkonzept bereinigt und um fehlende Fristen ergänzt (17.4). **Schwellwertprüfung zur Folgenabschätzung** als fünfte Pflichtdokumentation (17.7, 19.1). Regeln für technische Protokolle (18.1). Altdatenimport ablegen nur gefiltert; Ermäßigungsnachweise nur als Vermerk (6.5, 5.4.2).
- **Zwei-Faktor-Anmeldung für alle Verwaltungskonten**, weil die Verwaltungsoberfläche von Anfang an aus dem Internet erreichbar ist (17.5, I42).
- **Rollen:** Datenschutz, stellvertretender Vorsitz und Betriebsprüfung als Akteure; neue Zeilen in der Rechtematrix für Posteingang, Protokolle, Löschliste, Betroffenenanfragen, Parameter und Bankverbindungen; Kleinförderung mit zweiter Person bei der Auszahlung; Beispiel in 3.3 an die Matrix angepasst (4.1 bis 4.3).
- **Vereinsrecht:** Ablehnung, Anhörung beim Ausschluss, Streichung und Höchstfrist der Kündigung (6.2); zwingender Stimmrechtsausschluss nach § 34 BGB (4.2, 12.3, 13.6); hybride MV mit externem Abstimmungswerkzeug (14.1); Einladung mit Fristbeginn als Parameter, sofortiger Briefnachsendung und Pflicht-Tagesordnung (14.1); Checkliste nach Wahlen, Amtsfortführung bis zur Neuwahl, Satzungsänderung erst mit Eintragung (12.1, 12.2); Umlage nur mit Satzungsgrundlage (7.2).
- **SEPA und Bank:** Freigabe vor der Vorabankündigung, Neuprüfung bei Dateierzeugung, „bezahlt“ erst mit gebuchter Gutschrift (8.3, 7.5); Dauer-Vorabankündigung; Online-Mandat mit Nachweis; Formate, Bankarbeitstage und Empfängerüberprüfung (8.1, 8.2); Partner „nur Zahler“ und neues Mandat bei Wechsel des Kontoinhabers (6.5, 8.2); Spenden-Storno bei Rücklastschrift einer Dauerspende (8.4).
- **Kassenbuch und Steuern:** Verrechnungsbuchung für Aufwands- und Sachspenden (10.3, 9.1); vereinfachter Zuwendungsnachweis als Normalweg (9.2); Festschreibungsfrist und tägliche Kassenberichte bei Barbewegung (10.7, 10.8); Kleinunternehmergrenzen und Steuerkennzeichen (10.16, 5.4.11); E-Rechnung mit Pflichten, Ausnahmen und Profil (7.9); Vorjahreskorrektur, „Geld unterwegs“ und durchlaufende Posten (10.5, 10.8); gesetzliche Werte gelten automatisch (5.12); ersetzendes Scannen und PDF/A (11.7); Datenzugriff der Finanzverwaltung (10.14).
- **Kleinere Punkte:** Guthaben, Ausbuchung, Storno eines Beitragslaufs, Erstattung an Erben (7.10, 6.2); Rücklastschriftgebühr einheitlich in der Sphäre der Gebühr (7.9, 7.10); Bestätigung bei E-Mail-Änderung im Portal (15.2); Tätigkeitsbericht und Umsatzsteuer-Grenzen in den Jahresberichten (10.14); Mandatsstatus vereinheitlicht; Plattform-Vorgaben als unverbindliche Muster gekennzeichnet (5.12); Nutzungsrecht des Vereins an Fundus (18.6, O12).

Neue Integritätsregeln I43 bis I56. Die Fassung v0.12 liegt unverändert in `archiv/fachkonzept-foerderverein-v0.12.md`, ebenso die älteren Fassungen v0.4 bis v0.11.

### Änderungen gegenüber v0.11
**Betriebsmodell und Mandantenfähigkeit.**
- **Betrieb durch den Kassenwart für den eigenen Verein:** Der Kassenwart betreibt Fundus als Vorstandsmitglied im Auftrag des Vorstands, nicht als externer Dienstleister. Verantwortlicher ist der Verein; ein Auftragsverarbeitungsvertrag entfällt. Neu beschrieben sind Vorstandsbeschluss, Haftung nach § 31a BGB mit Freistellungsanspruch, Eintrag im Verarbeitungsverzeichnis und die Übergabe bei Amtswechsel; die Sicherheitspflichten nach Art. 32 DSGVO bleiben (17.6).
- **Mandantenfähigkeit entfällt:** Eine Installation führt genau einen Verein. Andere Vereine betreiben eine eigene Installation aus demselben Paket. Vereinsparameter (5.12) bleiben, ohne Mandantenbezug. Begründung und Folgen: 5.11.

Angepasst sind 1.3, 4.1, G11, 5.3, 5.4.0 (jetzt „Verein und Installation“), 5.4.6, 5.5, 5.7 (I13, I14, I22, I33), 5.9, 5.11, 5.12, 11.9, 17.5, 17.6, 17.8, 18.2, 18.4, 18.6, 19, 19.1, 21 und das Glossar. Die Fassung v0.11 liegt unverändert als `fachkonzept-foerderverein-v0.11.md` daneben.

### Änderungen gegenüber v0.10
**Befunde aus dem Review eingearbeitet.** Fachlich neu oder geändert:
- **Name:** Die Anwendung heißt **Fundus**.
- **Datenschutzvorfälle** (Art. 33/34 DSGVO): Vorgang mit 72-Stunden-Frist, Risikobewertung, Meldung, Benachrichtigung und Vorfallregister (17.8).
- **Zwei-Faktor-Anmeldung** ist für privilegierte Rollen (Betreiber, Administrator, Kasse, Zugriff auf Bankdaten oder Massenexporte) jetzt Pflicht, als Leitplanke der Plattform. Für Mitglieder und Antragsteller bleibt sie freiwillig (17.5).
- **Ehrliche Aussagen zu Betreiberzugriff und Protokoll:** kein fachlicher Zugang, aber technischer Zugriff ist möglich, vertraglich beschränkt und protokolliert. Das Änderungsprotokoll wird verkettet, damit Manipulationen auffallen; Sicherungen werden so verschlüsselt, dass der Server sie nicht lesen kann; Wiederherstellungstests laufen gemeinsam mit dem Vorstand (3.8, 4.1, 5.3, 17.6, 18.2).
- **E-Mail-Postfach:** eigenes Vereinspostfach als empfohlene Variante neben dem Schul-Postfach; Förderanträge nur über Formular oder Portal; befristete Leerung des Ordners „übernommen“ (11.6).
- **Zuwendungsbestätigungen:** Sperre ohne gültigen Bescheid, elektronisch nur mit Anzeige beim Finanzamt, Positionen für Spenden **und** Beitragszahlungen, Empfänger bei Zahlung durch Dritte, Hinweis auf die Ausstellerhaftung (9.2).
- **Förderung von Einzelpersonen:** Empfängerart als Pflichtangabe, Prüfschritt und Warnung bei Nähe zum Verein. Der Beispielverein zahlt Fördergeld nur an Schule, Schulträger und Körperschaften (13.1, 13.4, 13.9).
- **Öffentliche Oberfläche:** Impressum und Datenschutzhinweise je Verein, nur technisch notwendige Cookies, keine Öffnungs- oder Klickverfolgung, keine Fremdressourcen, vollständiges SEPA-Mandat im Formular, WCAG 2.1 AA (15.4).
- **Minderjährige und Familien:** gesetzliche Vertreter, Wiedervorlage zum 18. Geburtstag, Stimmrechtsalter, Familienmodell als Satzungsparameter (6.1, 6.6).
- **Ausfall des Betreibers:** benannte Vertretung, Vereinseigentum an Domain und Konten, jährlicher Ausfalltest ohne den Betreiber (18.6).
- **Ausbaustufen:** Das Review empfahl eine kleinere Stufe 1; der Verein behält den bisherigen Zuschnitt und ergänzt die neuen Pflichtpunkte (21.4).

Drei Punkte waren zu entscheiden: Postfach, Zuschnitt von Stufe 1 und Empfängerkreis der Förderung. *Nachtrag 17.11.2026:* Postfach entschieden: **eigenes Vereinspostfach** (21.1, Nr. 26); Stufe 1 **bleibt wie bisher** (Nr. 27); Fördergeld **nur an Schule und Körperschaften** (Nr. 28). Weitere Review-Befunde (Datenschutz D1 bis D8, Vereinsrecht V1 bis V7, SEPA S1 bis S6, Kassenbuch F1 bis F8, Rollen) werden vor dem Bau des jeweiligen Moduls eingearbeitet (O16). Kleinere redaktionelle Korrekturen: Rechtsrahmen (1.3), Verweise, § 38 BDSG (17.7). Die Fassung v0.10 liegt unverändert als `fachkonzept-foerderverein-v0.10.md` daneben.

### Änderungen gegenüber v0.9
**Dokumentationspflichten (Muss-Anforderung).** Neu ist **19.1**: Während der Implementierung und im Betrieb müssen eine technische Dokumentation, die Bausteine für das Verzeichnis von Verarbeitungstätigkeiten (DSGVO), eine Verfahrensdokumentation (GoBD, AO) und eine Software-Stückliste (SBOM) laufend gepflegt werden. Sie sind Teil der Definition of Done; ohne sie wird keine Version freigegeben. Angepasst sind auch 17.7, 21.4, 21.5 und das Glossar. Die Fassung v0.9 liegt unverändert als `fachkonzept-foerderverein-v0.9.md` daneben.

### Änderungen gegenüber v0.8
**Dokumentenmanagement, Posteingang und externe Ablage.** Neu sind:
- ein **Posteingang** für alles, was ankommt, mit Anbindung eines **E-Mail-Postfachs** (beim Beispielverein ein Exchange-Postfach der Schule, Anmeldung nur über das vom Anbieter freigegebene Verfahren) für Eingang und Versand (11.6);
- ein **DMS** mit Klassifizierung (Dokumentart, Bezüge, Merkmale), Teildokumenten und Volltextsuche (11.7);
- **einfache Workflows auf Dokumenten** für Eintritt, Stammdatenänderung, Kündigung, Förderantrag und weitere; ein Dokument kann mehrere Vorgänge auslösen (11.8);
- optionale **Klassifizierungsvorschläge** aus Regeln, Lernen und auf Wunsch einem externen Dienst; der Mensch bestätigt immer (11.9);
- eine **externe Ablage** (z. B. Nextcloud) für eine strukturierte Dokumentablage, eine lesbare Sicherung und einen Import-Ordner (18.5).

Dazu gehören der neue Modellbereich 5.4.13, die Integritätsregeln I34 bis I37, neue Vereinsparameter (5.12), die Punkte E17 bis E19 der Einrichtungs-Checkliste, der offene Punkt O14 (Nutzung des Schul-Postfachs) sowie Anpassungen in 2.1, 10.6, 11.3, 17.6, 18.2, 19, 20, 21.4 und im Glossar. Technische Fragen (Anmeldung am Postfach, Umsetzung der Vorschläge) behandelt die technische Konzeption. Die Fassung v0.8 liegt unverändert als `fachkonzept-foerderverein-v0.8.md` daneben.

### Änderungen gegenüber v0.7
**Vereinsparameter statt fester Vereinsregeln.** Was ein Verein selbst regelt (Satzung, Beitragsordnung, Förderrichtlinie, Erstattungsregeln, Konten, Fristen), steht nicht mehr fest im Konzept. Es ist eine **zeitabhängige Einstellung je Verein** mit Plattform-Vorgabe und Verweis auf ihre Grundlage. Gründe: Die Werte ändern sich über die Zeit, und die Anwendung soll auch anderen Fördervereinen dienen können.

Neu sind Grundsatz G13, Abschnitt **5.12** (Modell, Regeln, Parameterübersicht mit Vorgaben und Startwerten des Beispielvereins, Liste der verallgemeinerten Stellen), die Integritätsregeln I31 bis I33 und der Katalog Förderstufe. Die bisherigen offenen Punkte O1 bis O10 sind in die **Einrichtungs-Checkliste** (21.2) aufgegangen; echte Konzeptfragen stehen in 21.3. Angepasst sind 1.2, 1.3, 2.2, 3.8, 5.1, 5.4.0, 5.4.7, 5.11, 6.2, 7.2, 7.3, 7.7, 8.4, 9.2, 10.4, 10.8, 10.9, 10.13, 10.15, 12.3, 13.9, 14.1, 17.4, 17.6, 17.7, 19, 20, 21 und das Glossar. Die Fassung v0.7 liegt unverändert als `fachkonzept-foerderverein-v0.7.md` daneben.

*Nachtrag 17.11.2026:* Klargestellt, dass jede automatische Sphärenaufteilung (z. B. bei Rücklastschriften) nur ein Vorschlag ist und bei jeder Buchung händisch geändert werden kann (10.5, 8.4, 10.7).

### Änderungen gegenüber v0.6
**Vereinfachte Zeitlogik.** Stammdaten werden nicht mehr bitemporal geführt. Die **Gültigkeitszeit** (gilt ab/bis, rückwirkend und zukünftig) bleibt fachlich vollständig erhalten. Die **Erfassungszeit** ist keine zweite fachliche Zeitachse mehr, sondern wird technisch als **lückenloses, unveränderliches Änderungsprotokoll** mitgeschrieben, das die Datenbank selbst führt. Abfragen, Masken und Integritätsregeln arbeiten mit **einer** Zeitachse. Die Frage „Was wussten wir wann?“ beantworten das Protokoll und die unveränderlichen Ereignisse mit Momentaufnahme.

Begründung und Abwägung: 3.9. Angepasst sind Kapitel 3, die Grundsätze und Objektarten (5.1 bis 5.3, neu G12 und das Änderungsprotokoll in 5.3), Entitätenkatalog, Integritätsregeln, Modellierungsentscheidungen, Beitragslauf (7.4), Berichte (16), Löschkonzept (17.4), Protokollierung und Export (18), Ausbaustufen und Glossar. Die Fassung v0.6 liegt unverändert als `fachkonzept-foerderverein-v0.6.md` daneben.

### Änderungen gegenüber v0.5
Der Verein hat die offenen Fragen aus v0.5 beantwortet. Die Entscheidungen stehen gesammelt in **21.1**, mit Verweis auf jede geänderte Stelle; was noch offen ist, steht in **21.2**. Neu ausgearbeitet sind ein **Vorschlag für eine Förderrichtlinie** (13.9) und ein **Vorschlag für Aufbewahrungs- und Löschfristen** (17.4), weil der Verein beides noch nicht hat. Die Fassung v0.5 liegt unverändert als `fachkonzept-foerderverein-v0.5.md` daneben.

Die wichtigsten inhaltlichen Folgen:
- **Beitrag frei wählbar ab Mindestbeitrag** (7.2), Mitgliedsbeiträge sind **zuwendungsbestätigungsfähig**; die Bestätigung für Beiträge ist optional (Vereinsparameter, Wunsch des Mitglieds, Abruf im Portal; 9.2).
- **Keine Steuerberatung**: statt DATEV-Export gibt es **Jahresberichte für Finanzamt und Kassenprüfung** (10.14).
- **Betrieb durch den Kassenwart** für den Verein, mit Auftragsverarbeitungsvertrag (17.6); Offsite-Sicherung verschlüsselt in der Cloud (18.2).
- **Kassenbuch startet zum 1.1. mit Eröffnungssalden**, ohne Vorjahre (10.8); Geldkonten Girokonto, Kündigungsgeld, Barkasse; **kein PayPal** (10.7, 10.9).
- **Rechnungen und E-Rechnung voll ausgebaut**, inklusive wiederkehrender Leistungsvereinbarungen (7.9).
- Aufnahme ohne Vorstandsbeschluss (6.2), Zwei-Faktor optional für alle (17.5), Hierarchien nur offengehalten (5.11).
- **Feldzuordnung Altsystem → neues Datenmodell** für die Übernahme der Mitglieder aus der heutigen Vereinssoftware (6.5).

### Änderungen gegenüber v0.4
Grundlage ist der Abgleich mit gängiger Vereinssoftware ([abgleich-vereinssoftware.md](abgleich-vereinssoftware.md)) und der Wunsch nach Datensicherung und flexiblem Export. Die Fassung v0.4 liegt unverändert als `fachkonzept-foerderverein-v0.4.md` daneben.

| Thema | Wo |
|---|---|
| Freie Merkmale und Gruppen an Partnern (zeitabhängig) | 5.4.1, 6.4 |
| Sonstige Forderungen, Rechnungen (Sponsoring, Anzeigen, Gebühren), GiroCode | 5.4.3, 7.9, 11.3 |
| E-Rechnung als Belegart, Belege mobil erfassen | 10.6 |
| Dauerspenden, Spenden über Zahlungsdienste und Plattformen, Spendendank | 5.4.5, 9.1, 10.7 |
| Projekte als Auswertungsdimension, Haushaltsplan mit Plan-Ist | 5.4.11, 10.11, 10.12, 13.8 |
| Auslagenerstattung und Ehrenamtspauschale | 10.13 |
| Kontenrahmen und DATEV-Export, Rolle Steuerberatung (in v0.6 zurückgestellt, siehe 10.14) | 4.1, 10.14 |
| Inventar und Sachmittel im Vereinseigentum | 10.15 |
| Steuerliche Grenzwerte als zeitabhängiger Katalog (Stand 2026: wGB 50.000 €, Mittelverwendung 100.000 €) | 10.5, 10.9, 10.16 |
| Veranstaltungen mit Anmeldung und Helferplanung | 5.4.12, 14.2 |
| Startseite mit Arbeitslisten | 19 |
| Datensicherung und Wiederherstellung, Listen-Export (XLSX, ODS, ODT, CSV, PDF), Komplett-Export je Verein und je Person („Takeout“) | 5.4.10, 18.2 bis 18.4 |
| Abgrenzung um bewusst weggelassene Marktfunktionen ergänzt | 20 |
| Korrektur: Beziehungsdiagramm enthielt noch das entfallene Objekt „Zahlungseingang“ | 5.5 |
