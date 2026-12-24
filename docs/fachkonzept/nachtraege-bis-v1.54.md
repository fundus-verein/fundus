# Aufgelöste Nachträge bis v1.54

Mit v1.55 (22.12.2026) sind alle Absätze „Nachtrag v…“ im Haupttext aufgegangen. Diese Datei hält fest, was dabei **überholt** war, und den **früheren Wortlaut** mit seinem Ziel. Sie gilt nicht mehr; verbindlich sind die Kapitel. Die ganze Fassung davor: `fachkonzept-foerderverein-v1.54.md`.

## Überholte Aussagen (nicht mehr im Haupttext)

| Kapitel | Stand davor | Gilt jetzt | Grund |
|---|---|---|---|
| 11.7 | „Ablegen in einem Schritt“: ein Knopf legt alle Schriftstücke mit Art an, Rechnungen gleich mit Beleg | Haken an der Kachel legt das Schriftstück an und ordnet es ein; der Rest über „N Schriftstücke anlegen“; Beleg im Einordnen-Dialog oder über „Offen“ | v0.94, v0.96 |
| 11.7 | Eingeordnet wird erst nach dem Aufteilen (v0.95) | Haken wirkt sofort, auch während des Lesens | v0.96 |
| 11.7 | Reiter „Alle“ und je Bereich der Dokumentklassen | Eingang, Ablage, Postausgang; Bereich ist ein Filter der Ablage | v1.53 |
| 11.7, 11.9 | Trennblätter und QR-Codes trennen Schriftstücke | werden nicht ausgewertet | 24.11.2026 |
| 11.7 | Erledigte E-Mails nicht lesbar in „Ansehen“; Dateien öffnen roh im neuen Tab | eine Vorschau für alles, Fundus-Betrachter | v1.33 |
| 11.3 | Mahnungen und Vorabankündigungen gehen nicht durch den Ausgang | sie warten im Ausgang und zählen erst nach der Freigabe | v0.91, E-48 |
| 11.3 | Ausgang, Briefstapel, Aussendungen, Briefempfänger als eigene Reiter | Knöpfe im Postausgang | v1.53 |
| 11.3 | Jede Antwort trägt Zweck und Fassung von „Antwort auf E-Mail“ | Zweck der gewählten Vorlage | 5.12.2026 |
| 11.4 | Partneransicht zeigt die Kanalwahl als Tabelle aller Zwecke | Grundweg plus Abweichungen, Tabelle aufklappbar | v1.37 |
| 11.6 | Antworten nur bei bestätigtem Partner | auch ohne Partner, nur neutrale Vorlagen | v1.53 |
| 11.6 | Antwort auf eine Kontaktanfrage öffnet das eigene Mailprogramm | über Fundus und den Ausgang | v1.23 |
| 11.9 | Parameter „Texterkennung der Beitrittserklärung“, nur für Beitrittserklärungen, Seiten einzeln | „KI-Dienst für Dokumente“, für alle Dokumente, in Paketen | 23.11.2026 |
| 8.4 | Splittbuchung wird vorgeschlagen | „Umsatz buchen“ legt sie selbst an | 10.12.2026 |
| 3, 5.3 | Dauerspenden und Leistungsvereinbarungen behielten spätere Einträge still | sie fragen | v1.23 |
| 4 | Dokumentauswahl zeigte die Titel aller Dokumente | nur, was die Person sehen darf | v1.23 |
| 18.3 | Zweckangabe „ab 50 Personen“ | bei mehr als 50 Personen (so im Code) | v0.88 ungenau |

## Früherer Wortlaut

### 03-grundprinzip-gueltigkeitszeit-aenderungsprotokoll.md

*Stand unter „3.8 Fachliche Regeln“. Ziel: bleibt an der Stelle, ohne Kennzeichnung.*

**Nachtrag v1.23: Ein Dialog für „Ändern ab …“ und „Beenden …“**: Alle Listen mit Gültigkeitszeit nutzen dieselben zwei Dialoge.
- „Ändern ab …“ fragt den ersten Tag der Änderung (Vorgabe heute) und die Werte. Gibt es spätere Einträge, fragt er, ob sie bleiben oder ersetzt werden (5.3). Er fragt auch den Anlass (3.8).
- „Beenden …“ fragt den letzten Tag mit Gültigkeit und den Anlass.
- Betroffen sind Mitgliedsarten, Kategorien, Aufteilungsschlüssel, Mahnstufen, Förderstufen, Projekte, Gruppen, Rücklagen, Dauerspenden, Leistungsvereinbarungen, Leistungsarten, Besetzungen und Rollen.
- Dauerspenden und Leistungsvereinbarungen behielten spätere Einträge bisher still; jetzt fragen sie.
- „Leistungsart beenden“ fragte bisher den ersten Tag ohne Gültigkeit und keinen Anlass. Behoben.
- Der Stichtag einer Liste steht überall in der Adresse und wird mit demselben Knopf gewählt.

### 04-akteure-rollen-rechte.md

*Stand unter „4.3 Rechtematrix (Auszug)“. Ziel: bleibt an der Stelle, ohne Kennzeichnung.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Neues Recht **„Nachrichten an einzelne Personen schreiben, Briefe drucken“**; Vorgabe für Vorstand, Kasse, Schriftführung und Mitgliederverwaltung. Dazu gehört seit 5.12.2026, eigene Vorlagen anzulegen und zu pflegen (11.3).

*Stand unter „4.3 Rechtematrix (Auszug)“. Ziel: bleibt an der Stelle, ohne Kennzeichnung.*

**Nachtrag v1.06 (gebaut, 27.11.2026):** Die **Beitragsinformation** an Selbstzahler (7.4 Schritt 5) bereitet vor und gibt frei, wer „Rundmail an alle“ oder „Kassenbuch buchen“ hat. Die Kasse macht den Beitragslauf und schickt danach selbst die Schreiben. Andere Aussendungen bleiben bei „Rundmail an alle“.

*Stand unter „4.3 Rechtematrix (Auszug)“. Ziel: bleibt an der Stelle, ohne Kennzeichnung.*

**Nachtrag v1.23: Sichtbarkeit bei der Dokumentauswahl** (1.12.2026, gebaut): Die Auswahl eines vorhandenen Dokuments in einem Dialog zeigt nur Dokumente, die die Person sehen darf. Das gilt für „Beleg erfassen“, „Dokument anhängen“, Vollmacht, Regelwerk, Themenanhang und Nachweis der Guthaben-Rückzahlung. Vorher erschienen die Titel aller Dokumente. Beim Speichern prüft der Dialog die gewählte Nummer noch einmal. Die Suche findet ein Dokument nach Titel oder Nummer. Ein Treffer zeigt Nummer, Titel, Dokumentklasse und Eingangsdatum.

### 05b-entitaetenkatalog.md

*Stand unter „5.4.8 Bereich Kommunikation“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.34: Zweck einer Antwort**: Eine Antwort auf eine Eingangsmail trägt den **Zweck der gewählten Vorlage**, zum Beispiel `kuendigungsbestaetigung`. Nur bei einer allgemeinen Vorlage (Antwort, persönliche Nachricht) bleibt es beim Zweck `antwort`. So greifen Sperren, Kanalregeln und Listen wie „Kündigung ohne Bestätigung“ auch für die Antwort. Je Mail gibt es höchstens eine Antwort, gleich welcher Zweck; Weiterleitungen zählen dabei nicht.

*Stand unter „5.4.8 Bereich Kommunikation“. Ziel: 5.4.8, Zeilen Nachricht, Nachrichtenbearbeitung, Rücklastschrift ↔ Nachricht, Aussendung; Vorabankündigung: 8.3.*

**Nachtrag v0.91: Briefe und Mails vor Versand bearbeiten** (Grundsatzentscheidung E-48): Die **Nachricht** ist nur im Ausgang bis zur Freigabe oder zum Verwerfen in Betreff und Text änderbar; danach gilt die Momentaufnahme unverändert. Neue Entität **Nachrichtenbearbeitung** (E, Tabelle `nachricht_bearbeitung`): Nachricht*, bearbeitet von*, Zeitpunkt*; sie hält fest, wer bearbeitet hat. **Nachtrag (4.12.2026):** dazu `kanal_vorher` beim Wechsel des Versandwegs (11.3). Neue Zuordnung **Rücklastschrift ↔ Nachricht** (Tabelle `ruecklastschrift_mitteilung`): welches Schreiben welche Rücklastschrift mitteilt (8.4). Den alten Wortlaut hält das Änderungsprotokoll (5.3). Eine **Vorabankündigung** mit Nachricht hält keine eigene Textkopie mehr; Nachweis ist der Wortlaut der Nachricht. An der **Aussendung** kann bis zur Entscheidung je Empfänger ein eigener Text hinterlegt werden.

### 05d-vereinsparameter.md

*Stand unter „5.12 Vereinsparameter: Vereinsspezifisches ist Einstellung“. Ziel: 5.12, je Parameter eine Zeile der Tabelle.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Neue Parameter (Vorgaben in Klammern): `mitgliedschaft.ausschluss_*` (Organ, Anhörungs- und Berufungsfrist ab Beschluss), `kommunikation.anlass_ausschluss`; `datenschutz.anfrage_warnung_tage`, `datenschutz.vorfall_erinnerung_stunden`, `datenschutz.aufsichtsbehoerde`; `auslagen.*` (10.13); `export.link_tage` (7), `export.zweck_ab_personen` (50); `spenden.*` (u. a. Freischaltung der Zuwendungsbestätigung, elektronische Bestätigung, 9.2); `rechnung.aktiv`, `rechnung.steuerstatus`, `rechnung.zahlungsziel_tage` (14), `rechnung.nummer_format` (7.9); Rücklastschriftgebühr weiterbelasten (8.4); GiroCode auf der Beitragsinformation oder auf allen Pflichtschreiben an Selbstzahler (Vorgabe: aus).

### 06-mitgliederverwaltung.md

*Stand unter „6.2 Lebenszyklus einer Mitgliedschaft“. Ziel: 6.2, Zeile Ausschluss.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Die Berufungsfrist gegen einen Ausschluss läuft ab dem Beschluss (Parameter `mitgliedschaft.ausschluss_*`, 5.12). Eine später eingehende Berufung wird trotzdem erfasst, braucht aber eine Begründung, warum sie verspätet angenommen wird. Die Mitteilung nutzt den Kommunikationsanlass `kommunikation.anlass_ausschluss`.

*Stand unter „6.4 Funktionen“. Ziel: bleibt an der Stelle.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** **Zusammenführen** zweier Personen (Änderungsart „Zusammenführung“, 5.3) mit **Dublettenprüfung** bei Erfassung, Import und Formulareingang; **Massenänderungen** auf einer Auswahl (z. B. Merkmal setzen, Gruppe zuordnen) mit gemeinsamem Kommentar im Änderungsprotokoll.

*Stand unter „6.4 Funktionen“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.23: Bankverbindung** (1.12.2026, gebaut; auch zu 18.3): Alle IBAN-Felder prüfen Länge und Prüfziffer gleich und melden den Fehler am Feld. Betroffen sind Aufnahme, Bankverbindung, Geldkonto, Beleg, Auslage, Förder-Auszahlung und Guthaben-Rückzahlung. Die BIC wird ebenfalls geprüft. Der Hinweis „Dieses Konto nutzen auch: …“ erscheint nur mit dem Recht „Bankdaten sehen“. Bei „Antrag erfassen“ unter Auslagen erscheint er jetzt auch.

*Stand unter „6.4 Funktionen“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.23: Partner anlegen im Dialog** (1.12.2026, gebaut): „Partner anlegen“ (das + neben einem Partner-Suchfeld) hat dieselben Anschriftfelder wie die Partneransicht, samt Adresssuche und Land. „Bezug hinzufügen“ in der Ablage nutzt die gemeinsame Partnersuche („Name (Nr.), Ort“).

*Stand unter „6.4 Funktionen“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.40 (gebaut, 6.12.2026):** Weitere Filter der Mitgliederliste: **Ende wirksam** (erster Tag ohne Mitgliedschaft von–bis, wahlweise mit Grund), **Alter** von–bis zum Stichtag, **Jahresbeitrag** von–bis, **Wohnort** (geltende Wohnanschrift). Sie gelten auch in gespeicherten Filtern, Gruppen und Aussendungen.

### 07-beitraege.md

*Stand unter „7.4 Sollstellung (Forderungen erzeugen)“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.05 (gebaut, 27.11.2026):** Empfänger der Beitragsinformation ist die eigene Auswahl **„Offener Beitrag ohne Beitragsinformation“** (neben Gruppe und gespeichertem Filter, nur bei diesem Zweck): alle Schuldner einer offenen Beitragsforderung zur Überweisung, die seit dem Entstehen dieser Forderung weder eine Beitragsinformation noch eine Mahnung bekommen haben (eine im Ausgang verworfene Nachricht zählt nicht). Gefragt wird nach dem Schuldner, also auch nach einem abweichenden Zahler ohne eigene Mitgliedschaft. Rechnungen und Rücklastschriftgebühren haben ihr eigenes Schreiben. Ein gespeicherter Filter „Zahlweise Überweisung“ hätte auch die getroffen, die schon bezahlt haben. Die Startseite zeigt die Arbeitsliste **„Beitragsinformation offen“** (19) für alle, die sie verschicken dürfen; sie leert sich, wenn das Schreiben freigegeben oder der Beitrag bezahlt ist, und füllt sich wieder bei einer neuen Forderung (etwa einer Nachforderung). Eine Beitragsrechnung mit Rechnungsnummer gibt es weiterhin nicht; Rechnungen (7.9) bleiben Leistungen wie Sponsoring vorbehalten. Die Kasse (Recht „Kassenbuch buchen“) darf die Beitragsinformation selbst vorbereiten und freigeben, auch ohne das Recht „Rundmail“ (4.3); andere Aussendungen bleiben beim Recht „Rundmail“.

*Stand unter „7.4 Sollstellung (Forderungen erzeugen)“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.43 (gebaut, 8.12.2026): Prüfschritt im Beitragslauf.** Bei Zahlweise Lastschrift ohne nutzbares Mandat nennt der Schritt „Prüfpunkte“ den Stand des Mandats am Fälligkeitstag: kein Mandat eingetragen, gesperrt nach Rücklastschrift, gesperrt, widerrufen, verfallen oder verfällt bis zur Fälligkeit, jeweils mit Grund und Datum. Nach einer Rücklastschrift (8.4) stehen zusätzlich Rückgabegrund und Tag dabei, ob der Zahler angeschrieben ist, eine geltende Mahnsperre und ob schon um ein neues Mandat gebeten wurde. Für markierte Fälle gibt es zwei Sammelaktionen:
- **Neues Mandat erbitten** (8.2): nur bei verfallenem oder gesperrtem Mandat; widerrufene Mandate und Zahler, die seit der Sperre schon gebeten wurden, bleiben aus.
- **Auf Überweisung umstellen:** neue Beitragsvereinbarung ab Beginn des Beitragsjahres (bei Eintritt im Jahr ab Eintritt) mit Zahlweise Überweisung ohne Mandat; eine Begründung ist Pflicht. Spätere Stände der Vereinbarung mit demselben Mandat werden mit umgestellt, das Mandat selbst bleibt unverändert.

*Stand unter „7.7 Mahnwesen“. Ziel: bleibt an der Stelle.*

**Nachtrag v0.91: Briefe und Mails vor Versand bearbeiten** (Grundsatzentscheidung E-48): Mahnungen warten im Ausgang (11.3) und können dort in Betreff und Text bearbeitet werden. Eine Mahnung **zählt erst nach der Freigabe** als erreichte Stufe; der Mahnabstand zur nächsten Stufe gilt ab dem Freigabetag. Eine verworfene Mahnung zählt nicht und darf neu erzeugt werden. Ändert sich vor der Freigabe der offene Betrag, ist die Mahnung überholt und lässt sich nicht mehr freigeben. Betrag und Termin bleiben als Pflichtangaben erhalten, soweit sie im Text genannt sind.

*Stand unter „7.8 Mitgliedskonto“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.37 (gebaut, 6.12.2026):** **Sprünge aus dem Mitgliedskonto.** Unter jeder Forderung stehen ihre Zahlungen (Weg, Tag, Betrag mit Link zur Buchung), Rücklastschriften mit Grund und Mahnungen mit Stufe. „im Lastschrifteinzug“ führt zum Lastschriftlauf, „zahlt …“ zum zahlenden Partner, eine Ausbuchung auf Beschluss zum Beschluss; eine Mahnsperre steht über den Forderungen. Oben führen Links zu den Zahlungseingängen, Mahnungen und Buchungen des Partners (Liste auf ihn eingeschränkt). **Zahlung zuordnen …** an jeder offenen Forderung bietet die passenden offenen Zahlungseingänge der letzten 18 Monate an (Mitgliedsnummer, IBAN, Name, Betrag) und ordnet über denselben Dienst zu wie die Zahlungseingänge (7.5); Recht „Kassenbuch buchen“.

*Stand unter „7.8 Mitgliedskonto“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.40 (gebaut, 6.12.2026):** **Liste „Forderungen“**: Beiträge & Lastschrift › Mahnungen bzw. Zahlungseingänge › „Alle Forderungen“ (kein eigener Reiter, die Leiste bliebe sonst auf 1366 px nicht einzeilig) zeigt alle Forderungen des Vereins mit Schuldner, Bezug, Entstehung, Fälligkeit, Betrag, gezahlt, gutgeschrieben, ausgebucht, offen (aus `forderung_stand`), Stand und Zahlweise. Vorbelegt „Stand: offen“; Filter Fälligkeitsjahr, Stand, Bewegung (Zahlung, Gutschrift, Ausbuchung), Entstehung. Nur zum Nachsehen; bearbeitet wird am Mitgliedskonto. Sichtbar mit „Mitglieder sehen“ und „Finanzen in Summen“. Die Statistik (16) verlinkt hierher.

*Stand unter „7.9 Sonstige Forderungen und Rechnungen“. Ziel: 7.9, Regeln (Rechnung, Stornorechnung, GiroCode).*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Rechnungen werden **netto** mit dem eingestellten **Steuerstatus** (`rechnung.steuerstatus`) gestellt; Nummer nach `rechnung.nummer_format`, Zahlungsziel nach `rechnung.zahlungsziel_tage`. **Storno** nur vollständig und nur, solange keine Zahlung zugeordnet ist. Ausgabe als **XRechnung** (EN 16931), Versand über die Kommunikation (11); die Mahnung trägt einen GiroCode. Auf Briefen steht der GiroCode **unten links**.

*Stand unter „7.9 Sonstige Forderungen und Rechnungen“. Ziel: 7.9, E-Rechnung.*

**Nachtrag v0.90 (gebaut, 25.11.2026):** **ZUGFeRD** vollständig: PDF/A-3 mit eingebetteter XML und XMP-Metadaten, geprüft mit dem Validator Mustang 2.26.0 (Fälle Kleinunternehmer, mit Umsatzsteuer, Storno; XRechnung gültig). Verkäuferkennung ist die Registernummer des Vereins (BT-30), ersatzweise die Steuernummer als BT-29.

*Stand unter „7.9 Sonstige Forderungen und Rechnungen“. Ziel: 7.9, Rechnungsliste.*

**Nachtrag v1.33 (gebaut, 4.12.2026):** PDF und XML einer Rechnung öffnen in der Rechnungsliste im Fundus-Betrachter (11.7); die XML zeigt sich dort lesbar.

*Stand unter „7.9 Sonstige Forderungen und Rechnungen“. Ziel: 7.9, Rechnungsliste.*

**Nachtrag v1.37 (gebaut, 6.12.2026):** **Rechnung und Zahlung.** Die Rechnungsliste nennt beim Stand den Tag der Zahlung und verlinkt die Buchung; bei einer offenen Rechnung führt „Zahlung suchen“ zu den Zahlungseingängen des Empfängers.

### 08-sepa-lastschrift.md

*Stand unter „8.2 Mandatsverwaltung (zeitabhängig)“. Ziel: 8.2, „Mandat über den Brief“.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Fehlt ein Mandat, kann der QR-Code im Brief (11.4) es abfragen; ein so erteiltes Mandat ist immer ein **Antrag**, den die Kasse prüft.

*Stand unter „8.3 Ablauf eines Lastschriftlaufs (Assistent)“. Ziel: bleibt an der Stelle.*

**Nachtrag v0.91: Briefe und Mails vor Versand bearbeiten** (Grundsatzentscheidung E-48): Zu Schritt 4: Vorabankündigungen warten im Ausgang (11.3) und können dort in Betreff und Text bearbeitet werden. Sie **zählen erst nach der Freigabe** als erfolgt; eine verworfene zählt nicht und darf neu erzeugt werden. Ändert sich vor der Freigabe der Einzug (Betrag, Termin, Mandat) oder wird der Lauf verworfen, ist sie überholt und lässt sich nicht mehr freigeben. Betrag, Termin, Mandatsreferenz und Gläubiger-ID bleiben als Pflichtangaben erhalten, soweit sie im Text genannt sind. Eine Vorabankündigung mit Nachricht hält keine eigene Textkopie mehr; Nachweis ist der Wortlaut der Nachricht.

*Stand unter „8.3 Ablauf eines Lastschriftlaufs (Assistent)“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.37 (gebaut, 6.12.2026):** **Verbindungen des Laufs.** Der Beitragslauf führt nach dem Ausführen mit „Weiter zum Lastschriftlauf“ zu einem neuen Lauf. Der Lastschriftlauf nennt die Beitragsläufe, aus denen seine Forderungen stammen, verlinkt nach der Zuordnung die Sammelgutschrift im Kassenbuch und an jeder Rücklastschrift die Rückbuchung (Kontoumsatz).

*Stand unter „8.3 Ablauf eines Lastschriftlaufs (Assistent)“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.40 (gebaut, 6.12.2026):** **Alle Läufe**: Übersicht aller Lastschriftläufe mit Einzugstag, Stand, Anzahl Lastschriften, Summe und Rücklastschriften, Filter Jahr und Stand; eine Zeile öffnet den Lauf. Herausgenommene Positionen zählen nicht. Die Statistik (16) verlinkt hierher.

*Stand unter „8.4 Rücklastschriften“. Ziel: bleibt an der Stelle.*

**Nachtrag (gebaut, 10.12.2026):** „Umsatz buchen“ legt die Splittbuchung selbst an. Kennt Fundus ein Entgelt der Bank an einer Abbuchung, stehen im Dialog zwei Zeilen: der Betrag ohne Entgelt und das Entgelt. Das Entgelt kommt aus dem Kontoauszug (Chrgs; fehlt es, der Unterschied zwischen Abbuchung und ursprünglichem Betrag InstdAmt) oder, bei einer Fundus-Lastschrift, aus dem Unterschied zwischen Rückbuchung und Einzug. Die erste Zeile bekommt bei einer Fundus-Lastschrift die Buchungskategorie der Beitragsart der Forderung, sonst die Kategorie früherer Buchungen an dieselbe IBAN. Die zweite Zeile bekommt die Kategorie aus dem Vereinsparameter „Buchungskategorien für Entgelte der Bank“ (5.12) und den Text „Rücklastschriftgebühr“ (bei einer Fundus-Lastschrift oder mit Rückgabegrund im Auszug), sonst „Entgelt der Bank“. Die Sphären kommen aus den Standards der Kategorien. Gibt es eine Kategorie nicht, bleibt die Zeile mit Betrag, aber ohne Kategorie. Dasselbe gilt für jede andere Abbuchung, an der der Auszug ein Entgelt ausweist. Die Weiterbelastung an das Mitglied bleibt davon getrennt (Erfassen der Rücklastschrift, Parameter „Rücklastschriftgebühr weiterbelasten“).

*Stand unter „8.4 Rücklastschriften“. Ziel: 8.4, Splittbuchung aus dem Kontoauszug (dort genauer).*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Die **Rücklastschriftgebühr** kommt aus dem Feld Chrgs des Kontoauszugs, sonst aus der Differenz zwischen Rückbuchung und Lastschriftbetrag; die Kasse bestätigt sie. Ob sie dem Mitglied weiterbelastet wird, ist ein Parameter (5.12).

### 09-spenden-zuwendungsbestaetigungen.md

*Stand unter „9.1 Spendenerfassung“. Ziel: 9.1, Punkte Spendendank, Aufwands- und Sachspenden, Spendenformular (stand dort schon).*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Spendenerfassung mit Dank an den Spender; eine Sachspende bucht die **Verrechnungsbuchung** gleich mit (10.3). Spenden über das öffentliche Spendenformular (15.1).

*Stand unter „9.1 Spendenerfassung“. Ziel: bleibt an der Stelle.*

**Offen (v0.88, noch nicht gebaut):** Dauerspende per **Lastschrift** (Teilnahme am Lastschriftlauf).

*Stand unter „9.1 Spendenerfassung“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.40 (gebaut, 6.12.2026):** Die Spendenliste hat den Filter Zweck (gebunden/frei); Dauerspenden lassen sich zu einem Stichtag anzeigen (Ziel der Links aus der Statistik, 16).

*Stand unter „9.2 Zuwendungsbestätigungen“. Ziel: 9.2, Freischaltung.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Zuwendungsbestätigungen sind **gesperrt**, bis der Parameter `spenden.*` sie freischaltet. Die **elektronische** Bestätigung erst nach Anzeige beim Finanzamt; Abruf im Mitgliederportal (15.2).

### 10-kassenbuch-belege-steuerliche-sphaeren.md

*Stand unter „10.3 Grundprinzip: Kontoumsatz, Buchung, Buchungszeile, Beleg“. Ziel: 10.3, Verrechnungsbuchung.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Bei einer Sachspende legt das System die Verrechnungsbuchung (Einnahme und Ausgabe in gleicher Höhe) gleich mit an (9.1).

*Stand unter „10.8 Festschreibung, Korrektur, Jahresabschluss“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.23: Begründungsfelder** (1.12.2026, gebaut; zu G10): Die Pflichtfelder „Begründung“ (Korrektur, Storno) und „Grund“ (Ablehnung, Verwerfen, Widerruf) sehen überall gleich aus: zwei Zeilen, höchstens 2000 Zeichen und ein Hinweis, wo der Text steht.

*Stand unter „10.12 Haushaltsplan“. Ziel: 10.12, Ablauf.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Der Haushaltsplan hat **Versionen**; eine Version wird durch **Beschluss** verbindlich, ältere bleiben sichtbar.

*Stand unter „10.13 Auslagenerstattung und Ehrenamtspauschale“. Ziel: 10.13, „Zwei Wege zum Einreichen“.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Auslagen reicht man im Portal ein oder die Kasse erfasst sie unter **Kassenbuch > Auslagen**, auch ohne Portal. Erstattung per Sammelüberweisung (pain.001). Einstellungen unter `auslagen.*` (5.12).

### 11-kommunikation-posteingang-dokumente.md

*Stand unter „11.3 Funktionen“. Ziel: 11.3, Erscheinungsbild und „Inhalt der Mitgliederpost“.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Das Vereinslogo erscheint in Portal, Formularen, XLSX- und ODS-Exporten. Mitgliedermails enthalten einen Link zum Portal. Am QR-Code steht der Porto-Satz. Die **Beitragsinformation** unterscheidet nach Zahlweg: Selbstzahler erhalten Betrag, Konto, Verwendungszweck und die genauen offenen Jahre einschließlich Vorjahren; Lastschriftzahler den Einzug mit Vorabankündigung; ist nichts offen, entfällt der Zahlsatz.

*Stand unter „11.3 Funktionen“. Ziel: bleibt an der Stelle.*

**Nachtrag v0.91: Briefe und Mails vor Versand bearbeiten** (Grundsatzentscheidung E-48):
- Nachrichten im **Ausgang** sind bis zur Freigabe oder zum Verwerfen in Betreff und Text änderbar, danach unveränderlich. Die Tabelle `nachricht_bearbeitung` hält fest, wer bearbeitet hat; das Änderungsprotokoll hält den alten Wortlaut.
- **Mahnungen und Vorabankündigungen** warten im Ausgang und zählen erst nach der Freigabe (7.7, 8.3). Der Mahnabstand gilt ab dem Freigabetag. Verworfenes zählt nicht und darf neu erzeugt werden.
- **Überholte Nachrichten** (offener Betrag oder Einzug geändert, Lauf verworfen) lassen sich nicht mehr freigeben.
- **Pflichtangaben** Betrag, Termin, Mandatsreferenz und Gläubiger-ID bleiben erhalten, soweit sie im Text genannt sind.
- Eine **Vorabankündigung** mit Nachricht hält keine Textkopie mehr; Nachweis ist der Wortlaut der Nachricht.
- **Aussendung:** Bis zur Entscheidung kann je Empfänger ein eigener Text hinterlegt werden.
- **Vier Augen:** Ist die zweite Person eingeschaltet (5.12), darf weder der Ersteller noch der Bearbeiter freigeben.
- **Abgelöste Vorlagen:** Abgelöste Fassungen einer Vorlage lassen sich weiterhin ansehen.
- **Vorschau vor dem Speichern**: Die Dialoge „Neue Fassung“ und „Vorlage anlegen“ zeigen über die Knöpfe „Vorschau (E-Mail)“ und „Vorschau (Brief)“ den noch nicht gespeicherten Text mit Beispielwerten. Der Brief erscheint als PDF im Briefkopf, mit den PDF-Anhängen. Welche Knöpfe erscheinen, hängt vom Kanal der Vorlage ab; beim Anlegen stehen beide da. Maßgeblich ist der Tag „gilt ab“ der Fassung. Unbekannte Platzhalter und fehlerhafte Bedingungen meldet schon die Vorschau, wie später das Speichern. Die Vorschau verlangt noch keine Pflichtangaben wie den Änderungsgrund; im Dialog neu hochgeladene Dateien erscheinen erst nach dem Speichern, gewählte Dokumente gleich.

*Stand unter „11.3 Funktionen“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.06: Empfänger herausnehmen**: Bis zur Freigabe lassen sich Empfänger einer vorbereiteten Aussendung per Häkchen **herausnehmen**, mehrere auf einmal, mit einer **Pflichtbegründung** (z. B. „hat schon bar bezahlt“). Sie bekommen bei der Freigabe keine Nachricht. Gelöscht wird nichts: Die Empfängerzeile behält Kanal und Ziel und trägt die Begründung; wer und wann steht im Änderungsprotokoll. „Wieder aufnehmen“ hebt das bis zur Freigabe auf. Die Datenbank erlaubt die Änderung nur vor der Entscheidung über die Aussendung. Recht wie Freigeben („Rundmail“; bei der Beitragsinformation auch „Kassenbuch buchen“). Bei der Einladung zur Mitgliederversammlung zählt ein herausgenommenes Mitglied als nicht eingeladen (Fristprüfung 14.1). Bei einer **Beitragsinformation** weist der Dialog vor dem Herausnehmen und danach als Warnung darauf hin: Wer herausgenommen wird, bekommt kein Schreiben und bleibt deshalb in der Arbeitsliste „Beitragsinformation offen“ (7.4 Schritt 5), bis er bezahlt oder eine Beitragsinformation oder Mahnung bekommt. Das ist gewollt: bewusst zurückgestellt, aber nicht vergessen.

*Stand unter „11.3 Funktionen“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.06: Vorlage vorauswählen**: Im Dialog „Aussendung vorbereiten“ wählt Fundus nach der Wahl des Zwecks je Versandweg (E-Mail, Brief) die Vorlage vor, wenn es für diesen Zweck und Versandweg genau eine wählbare Vorlage gibt; eine Vorlage für beide Versandwege zählt für beide. Gibt es keine oder mehrere, bleibt das Feld leer und die Person wählt selbst. Eine Vorlage des vorher gewählten Zwecks fällt beim Wechsel weg. Die festen Anhänge der vorgewählten Vorlagen stehen wie beim Wählen von Hand im Feld „Anhänge“. Dieselbe Regel gilt für den vorausgefüllten Dialog der Beitragsinformation aus dem Beitragslauf (7.4 Schritt 5).

*Stand unter „11.3 Funktionen“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.08: Systemmails mit Vorrang**: Anmelde-, Kennwort- und Bestätigungslinks (Portal, E-Mail statt Brief, Einwilligung, öffentliche Formulare, Antragsteller-Zugang und Rückfrage) gehen in eine eigene Warteschlange „eilig“ mit eigenem Arbeiter. Sie warten so nie hinter einer Versandwelle, KI-Lesung oder einem Export; die Mail kommt in der Regel binnen Sekunden. Synchron in der Anfrage verschickt Fundus sie weiterhin nicht: Die gleiche Antwortzeit für bekannte und unbekannte Adressen (N1) und eine Störung des Mailservers ohne Fehlerseite bleiben gewahrt. Zusammenfassungen, Erinnerungen und Meldungen an die Verwaltung bleiben in der normalen Warteschlange.

*Stand unter „11.3 Funktionen“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.23: Ein Schreib-Dialog** (1.12.2026, gebaut): Diese Dialoge haben dieselben Felder für Betreff und Text und dieselbe Vorschau: „Bearbeiten“ im Ausgang, „Texte bearbeiten“ einer Aussendung und die Antwort auf eine Kontaktanfrage. Die Vorschau zeigt einen Brief als PDF und eine Mail mit Logo und Fuß, jeweils über dem offenen Dialog.
- Die Aussendung hat nur noch einen Vorschau-Dialog für beide Wege. Man wählt den Empfänger, die Mail erscheint gleich im Dialog. „Brief (PDF)“ zeigt den Brief mit den Anhängen, wie er gedruckt wird. „Testmail an mich“ schickt die Mail an die eigene Adresse.
- Mahnung, Vorabankündigung und Aussendung nennen die Vorlagenauswahl gleich: „Vorlage E-Mail“ und „Vorlage Brief“.
- „Neue Fassung“ passt auch bei langen Vorlagen auf einen Bildschirm mit 1366 × 768. Text und Platzhalter-Liste haben dazu eine eigene Bildlaufleiste.

*Stand unter „11.3 Funktionen“. Ziel: 11.3, Postausgang.*

**Nachtrag v1.53: Postausgang als Ablauf.** Der **Postausgang** zeigt den Versand wie Beitrags- und Lastschriftlauf als linearen Ablauf (Baukasten „Ablauf“): **Freigeben › Versenden › Zur Post › Zugestellt**, mit der Zahl je Schritt, dem nächsten Schritt und Links dorthin, wo er erledigt wird (Ausgang, Briefstapel). Je Nachricht steht eine kleine Schrittleiste: Mail *Freigeben › Versenden › Zugestellt*, Brief *Freigeben › Drucken › Zur Post*; fehlgeschlagen und unzustellbar beenden den Ablauf (durchgestrichen). Filter „Schritt“. Ausgang, Briefstapel, Aussendungen und Briefempfänger haben keinen eigenen Reiter mehr, sondern sind Knöpfe im Postausgang (19.2). Das ersetzt die Beschreibung dieser Seiten als eigene Reiter. Fachlich ändert sich nichts an Freigabe, Vier-Augen-Regel und Briefstapel.

*Stand unter „11.4 Kommunikationskanal pro Mitglied“. Ziel: 11.4, QR-Code.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Der QR-Code im Brief fragt ab, was fehlt: E-Mail-Adresse, Lastschriftmandat (immer als Antrag, 8.2) oder beides. Stehen zwei Codes auf einem Brief, sind sie eindeutig beschriftet.

*Stand unter „11.4 Kommunikationskanal pro Mitglied“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.37 (gebaut, 6.12.2026):** **Versandwege verdichtet anzeigen.** Die Partneransicht zeigt die Kanalwahl (5.6) nicht mehr als Tabelle aller Zwecke, sondern als **Grundweg** (der Weg der meisten Zwecke, z. B. „E-Mail an …“) und darunter nur die **Abweichungen**, zusammengefasst je Weg und Grund (Vorgabe der Person, Zweck nur per Brief, keine Einwilligung, Rückfall). Was zu klären ist (Rückfall wegen unzustellbarer Adresse), steht zuerst und farbig. Die Zeile „Versand“ steht in der Übersicht; im Reiter Kommunikation steht dieselbe Zusammenfassung, die Tabelle aller Zwecke ist aufklappbar, nie erteilte Einwilligungen stehen in einer Zeile. Die Knöpfe „Alles per Brief“ / „Alles per E-Mail“ setzen die allgemeine Kommunikationsvorgabe ab einem Tag; Zwecke, die den Weg nicht zulassen, und Vorgaben je Zweck bleiben. Die Regeln der Kanalwahl ändern sich nicht.

*Stand unter „11.5 Briefversand“. Ziel: 11.5 Nr. 7.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Freigegebene Einzelbriefe lassen sich im Briefstapel ansehen und einzeln drucken.

*Stand unter „11.5 Briefversand“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.02: Briefstapel aktualisieren** (Entscheidung E-51)

Die Druckdatei eines Stapels entsteht einmal und bleibt mit Prüfsumme gespeichert. Text, Betreff und Anschrift eines Briefs stehen schon seit dem Erzeugen der Nachricht fest; Briefkopf, Fußzeile, Logo und QR-Code kommen erst beim Stapeln dazu. Ändern sich danach Vorlage oder Vereinsangaben, lässt sich der Stapel **bis „zur Post gegeben“** aktualisieren:

1. **Neu setzen:** dieselben Briefe, Text wie freigegeben, Briefkopf, Fußzeile und Logo von heute, neue QR-Codes. Keine neue Freigabe.
2. **Neu aus Vorlage:** Die gewählten Briefe bekommen den Text der heute gültigen Fassung ihrer Vorlage. Die Werte des Anlasses (Betrag, Fälligkeit, Mandatsangaben, Forderungen …) bleiben die, mit denen der Brief entstand; dafür speichert jede Nachricht seither ihre Platzhalterwerte. Name, Anrede und Datum kommen von heute. Briefe mit eigenem oder von Hand bearbeitetem Text sind in der Auswahl markiert und abgewählt; sie behalten ihren Text und werden nur neu gesetzt. Ältere Briefe ohne gespeicherte Werte lassen sich nur neu fassen, wenn ihre Vorlage keine Anlasswerte braucht.
3. Ein neu gefasster Brief bleibt **dieselbe Nachricht**, seine Freigabe ist aber zurückgenommen: Er muss neu freigegeben werden, mit demselben Gegenlesen wie im Ausgang (bei „Freigabe durch eine zweite Person“ nicht durch die Person, die neu gefasst hat). Danach kommt er in den nächsten Stapel. Verknüpfungen (Mahnung, Vorabankündigung, Anhänge) bleiben dadurch erhalten.
4. Der ersetzte Stapel bleibt mit Datei, Prüfsumme und „ersetzt am, von“ als Nachweis; der frühere Wortlaut steht im Änderungsprotokoll. Ein ersetzter Stapel wird nicht mehr als gedruckt oder zur Post vermerkt. War er schon gedruckt, warnt die Maske: Blätter vernichten, ihre QR-Codes gelten nicht mehr (einlösbar ist nur der neueste Code eines Briefs).
5. **Nach „zur Post gegeben“** ist nichts mehr möglich; eine Korrektur geht nur mit einem neuen Brief.

*Stand unter „11.6 Posteingang und E-Mail-Postfach“. Ziel: 11.6, „Nicht zugeordnete E-Mails löschen“.*

**Nachtrag v0.92: Nicht zugeordnete E-Mails löschen** (Entscheidung E-49)
Eine nicht zugeordnete E-Mail im Eingang darf gelöscht werden, zusammen mit ihren abgelegten Anhängen. Voraussetzung: Status neu, kein bestätigter Partner, kein Beleg, keine Antwort, keine Weiterleitung, kein Anhang eingeordnet oder verwendet. Der ungeprüfte Vorschlag nach der Absenderadresse zählt nicht als Zuordnung. Grund ist Pflicht, der Nachweis bleibt, das Änderungsprotokoll wird nicht geschwärzt. Die Message-ID einer Mail aus dem Vereinspostfach bleibt gespeichert, damit der Abruf sie nicht neu anlegt; bei hochgeladenen Mails nicht. Im Postfach bleibt die Mail im Ordner ‚übernommen‘ bis zur Aufräumfrist. Lässt sich nichts löschen, nennt die Meldung den Grund.

*Stand unter „11.6 Posteingang und E-Mail-Postfach“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.23: Antwort auf eine Kontaktanfrage** (gebaut; auch zu 15.1): Eine Kontaktanfrage aus dem öffentlichen Formular beantwortet die Verwaltung unter Post & Dokumente › Formulare mit „Antworten“ direkt aus Fundus. Bisher öffnete der Knopf das eigene Mailprogramm. Die Antwort lief dann am Ausgang und am Änderungsprotokoll vorbei.
- Die Antwort geht an die Adresse aus dem Formular, an die schon der Bestätigungslink ging. Fundus legt dafür keinen Partner an.
- Vorbelegt sind der Betreff „Re: <Betreff der Anfrage>“ und ein Text mit Anrede, Platz für die Antwort und Gruß mit dem Vereinsnamen. Der Text ist frei bearbeitbar, Platzhalter gibt es hier nicht. Der Dialog hat eine Vorschau.
- „Anfrage damit erledigt“ ist vorgewählt und nimmt die Anfrage aus den offenen Eingängen.
- Die Antwort wartet wie jede Einzelnachricht im Ausgang, außer bei „Sofort versenden“, das nur ohne zweite Person geht. Sie geht mit der Versandwelle hinaus. Unter der Adresse steht ihr Stand: im Ausgang, freigegeben, verworfen oder versendet.
- Die Antwort ist seit 2.12.2026 eine Nachricht mit dem Zweck „Antwort auf eine Kontaktanfrage“, ohne Partner und ohne Vorlage, verknüpft mit dem Formulareingang. Sie steht im Postausgang, in keinem Kommunikationsverlauf. Die fertige Mail wird beim Erstellen als Momentaufnahme festgehalten (5.4.8); bis zur Freigabe lässt sie sich im Ausgang bearbeiten.
- Hart in der Datenbank: Eine Antwort gibt es nur auf einen bestätigten Eingang des Kontaktformulars, und sie hat nie einen Partner. Versand gibt es nur nach der Freigabe, und jede Antwort wird höchstens einmal versendet.

*Stand unter „11.6 Posteingang und E-Mail-Postfach“. Ziel: 11.6, „Antworten ohne Partner“.*

**Nachtrag v1.53: Antworten ohne Partner.** Eine eingegangene Mail ohne bestätigten Partner lässt sich beantworten, ohne einen Partner anzulegen. Die Antwort geht an die Absenderadresse, mit Anrede aus dem Absendernamen, **nur mit neutralen Vorlagen** (keine Platzhalter mit Daten aus Fundus), im selben Mail-Faden, und wartet wie jede Einzelnachricht im Ausgang (außer „sofort versenden“). Wird der Absender später einem Partner zugeordnet, steht die Antwort in dessen Kommunikationsverlauf und in der Auskunft. Mit bestätigtem Partner bleibt es bei der Antwort mit Vorlagen und Platzhaltern an die Adresse, die Fundus vom Partner kennt (siehe „Absenderprüfung und Weiterleitungen“). Datenbank: `nachricht.partner_id` darf bei Zweck `antwort` leer sein, dann ohne Vorlagenfassung.

*Stand unter „11.7 Dokumentenmanagement (DMS)“. Ziel: 11.7, „Ansehen im Dialog“ und „Fundus-Betrachter“.*

**Nachtrag v1.33: Ansehen zeigt jede Datei lesbar**:
- **Eine Vorschau für alles.** Der Dialog „Ansehen“ in Dokumente zeigt dieselbe Vorschau wie das Einordnen: PDF und Bilder im Rahmen, **E-Mails (.eml) lesbar** mit Absender, Betreff, Text und Anhängen, Kontoauszüge (CAMT/MT940) als Umsatztabelle, **E-Rechnungen (XRechnung, ZUGFeRD-XML) lesbar** mit Kopf (Rechnungsnummer, Datum, Aussteller, Empfänger), Positionen (Bezeichnung, Menge, Betrag), Summen und Hinweisen. Das gilt auch für **erledigte** Dokumente; bisher sahen nur Dokumente im Eingang die lesbare Mail.
- **TIFF** (Fax, Scanner, auch mehrseitig) zeigt der Browser nicht selbst. Fundus wandelt die Datei beim Ansehen in ein PDF um (libtiff, `tiff2pdf`) und zeigt dieses. Gespeichert wird nur das Original; „Herunterladen“ liefert immer die unveränderte TIFF-Datei (GoBD, G5).
- **Fundus-Betrachter statt roher Datei.** Wo eine Maske auf ein Dokument verweist (Antragsakte, Themenakte, Anhänge einer gesendeten Nachricht, Formular-Anlagen, Belegliste, Portaldateien, Wortlaut eines Regelwerks, Rechnungen PDF/XML, Zuwendungsbestätigungen, ZB-PDF in der Partneransicht, Buchungsbeleg), öffnet ein Klick die Vorschau in einem Fenster **über der aktuellen Seite**, statt die Datei roh in einem neuen Tab zu öffnen oder (bei .eml und XML) nur herunterzuladen. Der Zusammenhang bleibt sichtbar; aus einem offenen Dialog heraus öffnet das Fenster darüber, und der Dialog bleibt offen. Im Fenster: Herunterladen, In neuem Tab öffnen (bei PDF/Bild), Unter Dokumente öffnen.
- **Sichtbarkeit:** Das Fenster zeigt nur, was die Person nach der Dokumentklasse sehen darf (wie 11.7 „Aus der Dokumentklasse folgen …“); die Datei selbst prüft der Download noch einmal.

*Stand unter „11.7 Dokumentenmanagement (DMS)“. Ziel: 11.7, „Eingang bearbeiten“.*

**Nachtrag v0.94: Teile bleiben im Eingang**. Ersetzt den Punkt „Ablegen in einem Schritt“:
- Die **Klasse** wählt man direkt an der ersten Kachel jedes Schriftstücks (Auswahlfeld, sofort gespeichert); daneben Vorschlag und Quelle. Die Kacheln sind größer, damit man die Seiten am Bild erkennt.
- **„N Schriftstücke anlegen“** legt die Teile als eigene Dokumente **ohne Klasse im Eingang** an (Titel mit dem Vorschlag). Eingeordnet wird jeder Teil danach im Einordnen-Dialog, vorbelegt mit der Klasse aus „Eingang bearbeiten“, bei Rechnungen mit Belegfeldern, passendem Kontoumsatz und Kategorie (10.6.1).
- Ist der Eingang ein einziges Schriftstück, führt **„Einordnen“** direkt in den Einordnen-Dialog.
- Der **Original-Stapel bleibt im Eingang**, bis alle Teile eingeordnet sind; die Dokumentliste zeigt „aufgeteilt, x von n Teilen eingeordnet“. Danach bekommt er von selbst die Klasse „Scan-Stapel“ und läuft nach 3 Monaten aus.
- Solange der Hintergrund liest, wird nicht aufgeteilt; der Knopf heißt dann „Jetzt ohne KI lesen“. Der Fortschritt ist echt („Texterkennung: 12 von 23“); ein Lauf gilt erst nach 16 Minuten **ohne Lebenszeichen** als abgebrochen, nicht nach 16 Minuten Laufzeit. Die Seiten werden einmal gerendert und mehrere zugleich gelesen (Vereinsparameter „Texterkennung gleichzeitig“, Vorgabe 4).

*Stand unter „11.7 Dokumentenmanagement (DMS)“. Ziel: 11.7, „Eingang bearbeiten“.*

**Nachtrag v0.95: Sofort bearbeiten, Vorschläge Seite für Seite**:
- Die Schere öffnet „Eingang bearbeiten“ **sofort**, ohne Zwischenseite und ohne Rückfrage; die Seiten stehen gleich als Kacheln da. Das Lesen füllt die Vorschläge **Seite für Seite** nach; jede Kachel zeigt einen **Laufbalken** in drei Stufen (Bild, Text, Klasse), die Maske aktualisiert sich alle 2 Sekunden.
- Trennen, Weglassen und Klasse wählen geht schon während des Lesens. **Was der Mensch setzt, gewinnt:** Das Lesen ändert danach an dieser Seite nur noch den Vorschlag daneben (für die Trefferquote), nie die Wahl.
- Ein Vorschlag an der Kachel hat zwei Knöpfe: **grüner Haken** bestätigt ihn, **rotes Kreuz** sagt „stimmt nicht“ und öffnet erst dann die Auswahl. Ohne Vorschlag steht die Auswahl gleich da.
- **Aufteilen erst nach dem Lesen**, weil sich Vorschläge bis dahin noch ändern. Danach bleibt die Maske offen; Haken oder Auswahl an der Kachel **ordnen den angelegten Teil direkt ein**.

*Stand unter „11.7 Dokumentenmanagement (DMS)“. Ziel: 11.7, „Eingang bearbeiten“.*

**Nachtrag v0.96: Haken heißt fertig**. Ersetzt im Nachtrag v0.95 „Aufteilen erst nach dem Lesen … ordnen den angelegten Teil direkt ein“:
- Die Bestätigung der Klasse an der ersten Kachel eines Schriftstücks („Stimmt“, oder „Falsch“ mit einer anderen Klasse) legt **genau dieses Schriftstück sofort als eigenes Dokument an und ordnet es ein**; es verlässt den Eingang. Das gilt auch für Rechnungen, Quittungen und Beitrittserklärungen; Beleg bzw. Aufnahme entstehen später über „Offen“ im jeweiligen Bereich.
- Seiten und Trennstelle eines eingeordneten Schriftstücks stehen danach fest; das Lesen im Hintergrund ändert sie nicht mehr. Seiten ohne Bestätigung bleiben im Stapel und lassen sich weiter trennen, weglassen und einordnen.
- „N Schriftstücke anlegen“ legt nur noch die übrigen Schriftstücke ohne Klasse in den Eingang.
- Über den Kacheln ordnet **„Alle Vorschläge übernehmen“** (mit Rückfrage) jedes noch offene Schriftstück mit Vorschlag ein, auch nach dem Anlegen die Teile, die noch ohne Klasse im Eingang liegen; **„Alle Vorschläge verwerfen“** öffnet an jeder Kachel die Auswahl, ohne etwas einzuordnen. Beide gehen erst, wenn alle Seiten gelesen sind; bis dahin sind sie ausgegraut, daneben zeigt ein Balken den Lesefortschritt.
- Der Scan wird erst zum Scan-Stapel, wenn alle seine Schriftstücke angelegt und eingeordnet sind.

*Stand unter „11.7 Dokumentenmanagement (DMS)“. Ziel: 11.7, „Hauptklasse und weitere Klassen“ und „Reiter Eingang, Ablage und Postausgang“.*

**Nachtrag v1.53: Mehrere Klassen, Ordnungsklassen, Eingang und Ablage.**
- Ein Dokument hat genau eine **Hauptklasse** (steuert die Weiterverarbeitung: Beleg, Kündigung, Aufnahme, Sperre „Klasse steht fest“) und beliebig viele **weitere Klassen**. Es gilt die **strengste** Klasse: sehen nur mit dem Recht jeder Klasse, Aufbewahrung nach der längsten Frist (dauerhaft, wenn eine dauerhaft ist), von der externen Ablage ausgeschlossen, wenn eine Klasse ausgeschlossen ist. Weitere Klassen bleiben änderbar, auch wenn die Hauptklasse feststeht; vergeben nur in Klassen, die man selbst sehen darf. Wo oben von „der“ Dokumentklasse die Rede ist, ist die Hauptklasse gemeint, bei Sichtbarkeit, Aufbewahrung und externer Ablage die strengste Klasse.
- **Ordnungsklassen** sind reine Schlagworte ohne Recht und ohne Frist (z. B. „Sommerfest 2027“, „Klasse 5a“); nie Hauptklasse, ändern nie Sichtbarkeit oder Aufbewahrung, nicht Teil der Erkennung. Anlegen unter Post & Dokumente › Zahnrad › Dokumentklassen.
- Oberfläche: Post & Dokumente hat drei Reiter **Eingang · Ablage · Postausgang** (statt Dokumente, E-Mails, Formulare, Briefempfänger, Ausgang, Aussendungen, Postausgang, Briefstapel, Portal-Dateien). Der Eingang zeigt alles Neue mit Spalte **Herkunft** (E-Mail von …, Anhang von …, Scan, Upload …) und Knöpfen zu E-Mails und Formularen; die Ablage zeigt die Klassen als **Plaketten** und filtert nach Klasse (Haupt- und weitere) und **Bereich** (ersetzt die Bereichsreiter „Alle“ und je Bereich, siehe „Offen und erledigt in der Dokumentliste“). Portal-Dateien stehen im Zahnrad.

*Stand unter „11.9 Klassifizierungsvorschläge (optional)“. Ziel: bleibt an der Stelle.*

**Nachtrag v0.94: Lernende Erkennung (zweite Stufe gebaut; E-50).**
- **Verfahren:** Naive Bayes über die Wörter jeder gelesenen Seite. Es schlägt die Klasse vor und ob auf der Seite ein Schriftstück beginnt. Gelernt wird nur aus dem, was Menschen eingeordnet haben (Klasse des Teils bzw. des Dokuments), nie aus Vorschlägen; jede Einordnung wirkt sofort.
- **Startwissen:** Die Stichwörter der Erkennungsregeln und die Namen der Dokumentklassen zählen als Beispielseiten. So schlägt das System vom ersten Tag an vor; wer ein Schlagwort ergänzen will, legt eine Erkennungsregel an.
- **Gespeichert** wird je Seite nur, wie oft gehashte Wörter vorkamen (geheimer Schlüssel, viele Wörter teilen sich ein Fach), **nie der Text**; Wörter mit Ziffern (Beträge, IBAN, Datum) fallen ganz weg. Gelöscht mit dem Dokument.
- **Rangfolge:** von Hand vor Titel (Regel) vor Sprachmodell vor gelernt. Ein Vorschlag erscheint erst ab der Sicherheitsschwelle der KI-Vorschläge (Vorgabe 80 %). Mit Mistral liest Tesseract zusätzlich lokal, nur für das Lernen.
- **Schalter:** Vereinsparameter „Lernende Erkennung“, Vorgabe ein. Der Kasten „KI-Dienst“ der Einrichtung zeigt Beispielseiten, Klassen und wie viele Vorschläge richtig waren.
- **Stand im Hintergrund:** Was der Hintergrund von der KI-Wahl sieht, steht in seinem minütlichen Lebenszeichen (18.2), nicht mehr im Datenbank-Cache.

### 12-vorstand.md

*Stand unter „12.2 Vorstandskommunikation“. Ziel: 12.2 (stand dort schon).*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Vorstandsarbeit mit **Themen**, **Aufgaben** und **Sitzungen**.

*Stand unter „12.4 Entscheidungsdatenbank“. Ziel: 12.4, Funktionen.*

**Nachtrag v1.40 (gebaut, 6.12.2026):** Die Beschlussliste hat die Filter „Gefasst“ von–bis und Gremium (Ziel der Links aus der Statistik, 16).

*Stand unter „12.5 Regelwerke und Formulare (versioniert)“. Ziel: 12.5, Papiervorlagen.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Regelwerke und **Papiervorlagen**: Der QR-Code auf einer Papiervorlage führt zum Online-Formular oder ins Portal. Eingehende Papierformulare erkennt das System weiterhin am Titel (11.9).

### 13-antraege.md

*Stand unter „13.3 Antragsstellung (öffentlich)“. Ziel: 13.3, persönlicher Zugang (stand dort schon).*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Antragsteller erhalten einen eigenen Zugang (15.3).

*Stand unter „13.4 Lebenszyklus eines Antrags“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.40 (gebaut, 6.12.2026):** Die Antragsliste hat die Filter Jahr, Entschieden, Ergebnis und Ausgezahlt (Ziel der Links aus der Statistik, 16).

### 14-versammlungen-veranstaltungen.md

*Stand unter „14.1 Mitgliederversammlung“. Ziel: 14.1, „Mitglieder ohne E-Mail“ und Tagesordnung.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Einladungsnachlauf per Brief für Mitglieder ohne E-Mail. Anträge zur MV im Portal (Frist 7 Tage vor der Versammlung), Annahme durch die Versammlungsleitung.

*Stand unter „14.2 Veranstaltungen und Helferplanung“. Ziel: 14.2, Anmeldung und Helferplanung.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Veranstaltungen stehen im Portal; Helfer erhalten eine Erinnerung.

*Stand unter „14.2 Veranstaltungen und Helferplanung“. Ziel: 14.2, Kalender.*

**Nachtrag v0.90 (gebaut, 25.11.2026):** Kalender-Abo als **ICS-Abo mit geheimem Link**, zu finden im Portal unter „Veranstaltungen“ und in der Verwaltung unter Vereinsleben > Kalender > Abonnieren. Das Abo zeigt Titel, Zeit, Ort und Absagen, **keine Namen**.

*Stand unter „14.2 Veranstaltungen und Helferplanung“. Ziel: 14.2, Filter der Veranstaltungsliste.*

**Nachtrag v1.40 (gebaut, 6.12.2026):** Die Veranstaltungsliste hat die Filter Zeitraum und Abgesagt (Ziel der Links aus der Statistik, 16).

### 15-mitgliederportal-oeffentliche-formulare.md

*Stand unter „15.1 Öffentliche Seiten (ohne Login)“. Ziel: 15.1 (stand dort schon).*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Öffentliche Formulare für Kontakt, Spende und Anmeldung zu Veranstaltungen.

*Stand unter „15.1 Öffentliche Seiten (ohne Login)“. Ziel: 15.1, Kontaktformular.*

**Nachtrag v1.23** (1.12.2026, gebaut): Kontaktanfragen beantwortet die Verwaltung direkt aus Fundus über den Ausgang, ohne Partner anzulegen (11.6). Seit 2.12.2026 ist die Antwort eine Nachricht ohne Partner und lässt sich vor der Freigabe im Ausgang bearbeiten.

*Stand unter „15.2 Mitgliederportal (mit Login)“. Ziel: 15.2, Liste der Funktionen.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Seite **„Meine Mitgliedschaft“**. Eine Namensänderung ist ein Antrag; eine Beitragsänderung gilt ab dem nächsten Geschäftsjahr. Portal-Dateien (nur PDF ohne Personenbezug) zum Herunterladen; Zuwendungsbestätigungen abrufbar (9.2); MV-Anträge und Veranstaltungen (14).

*Stand unter „15.2 Mitgliederportal (mit Login)“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.08: Portalfunktionen einzeln schaltbar**. Jede Funktion des Portals ist ein Vereinsparameter mit „gilt ab“ (Gruppe „Portal: was Mitglieder selbst tun können“, 5.12). Ausgeschaltet verschwinden Kachel, Abschnitt und Knopf; die Adresse antwortet mit „nicht gefunden“. Erfasstes bleibt erhalten.

| Funktion | Vorgabe |
|---|---|
| Anmeldung: „Kennwort und Anmeldelink“, „nur Anmeldelink“, „nur Kennwort“ (eine Auswahl, damit nie beide Wege aus sind) | beides |
| Meine Beiträge; Beitragshöhe ändern; Namensänderung beantragen; Einwilligungen verwalten; Mitgliedsbescheinigung; eigene Daten herunterladen (Art. 15/20 DSGVO) | an |
| Anschrift, E-Mail-Adresse, Bankverbindung ändern (je ein Schalter) | an |
| Spenden und Zuwendungsbestätigungen; Dateien des Vereins | an |
| Veranstaltungen: Anmeldung; Helferdienste übernehmen (zusätzlich nur mit eingeschalteten Veranstaltungen) | an |
| Mitgliederversammlung: Einladung und Anmeldung | an |
| Kündigung einreichen; Auslagen einreichen (zusätzlich nur mit eingeschalteter Auslagenerstattung); Anträge zur Mitgliederversammlung | aus |

Bei „nur Kennwort“ ist die Registrierung zugleich „Kennwort vergessen“: Für ein bestehendes Konto kommt ein Link zum Neusetzen statt eines Anmeldelinks. Satzung und Ordnungen bleiben immer sichtbar; das Kalender-Abo behält seinen eigenen Schalter (14.2). QR-Codes auf Papiervorlagen (Änderungsmitteilung, Mandat, Kündigung, Auslagen) führen nur dann ins Portal, wenn die passende Funktion eingeschaltet ist.

Hinweis auf der Startseite: Ein Kennwort ist nicht nötig; man kann sich jederzeit auch per Anmeldelink anmelden, jeder Link gilt 15 Minuten und nur einmal (vorher missverständlich „der Anmeldelink geht immer“).

*Stand unter „15.2 Mitgliederportal (mit Login)“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.08: Links mit Vorrang**: Anmelde-, Kennwort- und Bestätigungsmails gehen über die Warteschlange „eilig“ (11.3) und kommen in der Regel binnen Sekunden.

*Stand unter „15.2 Mitgliederportal (mit Login)“. Ziel: bleibt an der Stelle.*

**Nachtrag v1.09: Lastschrift-Hinweis und Rücksprung**: Der Link „Hier Mandat erteilen“ aus dem Mail-Fuß (11.3) führt auf Meine Kontaktdaten › Bankverbindung. Allgemein gilt: Wer einem Link ins Portal folgt und sich erst anmelden muss, landet nach der Anmeldung auf der angeklickten Seite.

*Stand unter „15.3 Antragstellerportal“. Ziel: 15.3 (stand dort schon).*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Antragstellerzugang umgesetzt (13).

### 17-datenschutz.md

*Stand unter „17.3 Betroffenenrechte“. Ziel: bleibt an der Stelle.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Betroffenenanfragen stehen in einem **Register** im Menü „Datenschutz“; die Antwort geht aus der Kommunikation. Vor Fristablauf warnt das System per „Zu erledigen“-Mail (`datenschutz.anfrage_warnung_tage`). Eine **Verarbeitungssperre** (Art. 18) ist möglich; Pflichtkommunikation bleibt davon unberührt.

*Stand unter „17.4 Historie, Protokoll und Löschpflicht: der Konflikt und seine Lösung“. Ziel: bleibt an der Stelle.*

**Nachtrag v0.90 (gebaut, 25.11.2026):** Ein **reines Portalkonto** (nie eine Verwaltungsrolle) hält die Anonymisierung nicht auf: Beim Anonymisieren wird das Konto gesperrt, E-Mail und Kennwort werden entfernt, Name und E-Mail im Änderungsprotokoll geschwärzt. Ein Konto mit heutiger oder früherer Verwaltungsrolle hält die Anonymisierung weiter auf. Die Anonymisierung bricht nicht mehr ab, wenn zur Person eine Betroffenenanfrage, ein Namensantrag, eine Wiedervorlage, ein Ausschlussverfahren oder eine Veranstaltungsanmeldung als Gast gehört.

*Stand unter „17.8 Datenschutzvorfälle (Art. 33 und 34 DSGVO)“. Ziel: 17.8, Vorfallregister, Zuständig, Aufsichtsbehörde.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Vorfälle stehen in einem eigenen Register im Menü „Datenschutz“; Erinnerung an die 72-Stunden-Frist per „Zu erledigen“-Mail (`datenschutz.vorfall_erinnerung_stunden`), zuständige Behörde in `datenschutz.aufsichtsbehoerde`.

### 18-protokollierung-archivierung-datensicherung-export.md

*Stand unter „18.3 Datenexport (Listen und Berichte)“. Ziel: 18.3, Datentypen, Rechte und Steuerdatenexport; 18.4 (Download-Frist stand dort schon).*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Listenexporte enthalten keine IBAN, haben Autofilter und können Merkmale enthalten; ab `export.zweck_ab_personen` (50) Personen ist ein Zweck anzugeben, Download-Links gelten `export.link_tage` (7) Tage. **Steuerdatenexport** für den Datenzugriff nach § 147 Abs. 6 AO.

### 19-nichtfunktionale-fachliche-anforderungen.md

*Stand unter „19.2 Aufbau der Oberfläche: Bereiche und Reiter“. Ziel: 19.2, Bereich Verwaltung (stand dort schon) und Einheitliche Masken.*

**Nachtrag v0.88 (gebaut, 25.11.2026):** Eigenes Menü **Datenschutz** (Register Anfragen und Vorfälle, 17). Tabellenleiste einheitlich: links Stichtag, dann Suche, Export ganz rechts.

### 11.7, „Eingang bearbeiten“ in der ersten Fassung

**Eingang bearbeiten.** Jeder neue Eingang ohne Art (PDF, Foto, E-Rechnung als XML) wird im Hintergrund gelesen: leere Seiten, Titel bekannter Vordrucke und, wenn eingeschaltet, der Hinweis der KI (11.9; mit Mistral liest ein Bildmodell die Seiten und liefert Teilung, Klasse, Titel und Felder in einem Aufruf). Eine Maske zeigt dann Seite für Seite mit Vorschaubild, was erkannt wurde und welches Schriftstück daraus wird:
- **Teilen von Hand** an jeder Seite (Schere); Seiten weglassen; die **Art** je Schriftstück wählen. Neben jeder Art steht ihre Quelle (von Hand, Titel, KI-Vorschlag). Rangfolge: von Hand vor Titel vor Sprachmodell.
- **PDF visuell auftrennen.** Die Maske zeigt die Seiten als **Kacheln** nebeneinander, jedes Schriftstück farbig gerahmt, weggelassene Seiten blass; ein Klick zeigt die Seite groß. An jeder Kachel: vor dieser Seite trennen bzw. mit der Seite davor verbinden, weglassen, Art wählen (an der ersten Seite). Zwei Knöpfe schneiden den ganzen Eingang neu: **In Einzelseiten auftrennen** (jede Seite ein Schriftstück, etwa ein Stapel Quittungen) und **Alles ein Schriftstück**; weggelassene Seiten bleiben weggelassen. **QR-Codes und Trennblätter trennen nicht mehr:** Fundus druckt weder Formulare mit Kennung noch Trennblätter, die Regel griff also nie und kostete nur Zeit. Vorgeschlagen wird nach Titel, Leerseite und KI; der Rest ist Sache der Schere. Den GiroCode auf Rechnungen liest das System weiter (10.6.1). Der Dialog „Ansehen“ bietet das Teilen bei **jeder mehrseitigen PDF im Eingang** an, auch wenn die Erkennung nur ein Schriftstück sieht.
- **Ablegen** in einem Schritt: je Schriftstück ein Dokument mit Art; ist der Eingang ein einziges Schriftstück, wird er selbst eingeordnet. Für Rechnungen, E-Rechnungen und Quittungen mit vorbelegten Belegfeldern und auf Wunsch gleich mit Beleg und Zuordnung zum Kontoumsatz (10.6.1). Belege legt nur an, wer buchen darf; Arten, die eine Person nicht sehen darf, schlägt die Maske ihr nicht vor.
- Erst „Ablegen“ ändert etwas (I35). Fällt das Sprachmodell aus, wird später erneut gelesen, nach dem zweiten Fehlschlag ohne Modell.
