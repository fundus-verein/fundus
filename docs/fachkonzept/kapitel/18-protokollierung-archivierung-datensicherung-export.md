## 18. Protokollierung, Archivierung, Datensicherung und Export

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - 18.1: drei Ebenen (Gültigkeitszeit, Änderungsprotokoll, Zugriffsprotokoll) und eine eigene Protokollseite; Protokolle sind unveränderlich.
> - 18.2 Datensicherung: täglich, verschlüsselt, Schlüssel beim Vorstand, regelmäßiger Wiederherstellungstest.
> - 18.3 Export von Listen und Berichten (XLSX, ODS, CSV, PDF) mit Exportvorlagen; das Kassenbuch-Tabellenformat ist wieder einlesbar.
> - 18.4 Takeout: Vereins-Export in offenen Formaten mit Datenwörterbuch und persönlicher Export je Person.
> - 18.5 externe Ablage (Nextcloud): Spiegel, Fundus schreibt nur, Löschliste statt Löschen, Dateien im Klartext, Import-Ordner, tägliche Freigabeprüfung (nur lesend).
> - 18.6 Ausfall des Betreibers: Vertretung, Ausfalltest, Lizenz EUPL-1.2.
> - 18.7 Adressprüfung mit eigenem Adressverzeichnis (OpenStreetMap, in der Fundus-Datenbank): immer Vorschlag, nie Automatik; Massenabgleich; Übernehmen ist eine Korrektur.

### 18.1 Protokollierung und Archivierung

Drei Ebenen, die sich ergänzen:

| Ebene | Was | Beispiel |
|---|---|---|
| **Gültigkeitszeit** | *Was* galt wann | Adresse seit 01.03. |
| **Änderungsprotokoll** (Audit, von der Datenbank geschrieben, 5.3) | *Wer* hat *wann* *was* von welchem auf welchen Wert *warum* geändert | „Mitgliederverwalterin M. hat am 20.04. die Adresse fortgeschrieben, Kommentar: Mitteilung per Mail“ |
| **Zugriffsprotokoll** | *Wer* hat sensible Daten *angesehen* oder exportiert | „Vorstand X hat Mitgliederliste exportiert“ |

- Protokolle sind unveränderlich und nur für berechtigte Rollen einsehbar.
- Protokolliert wird auch das Herunterladen der Lastschriftdatei (IBAN aller Zahlungspflichtigen).
- Das Änderungsprotokoll hat eine **eigene Seite** (Filter nach Benutzer, Tabelle, Aktion, Quelle und Zeit, Knopf „Kette prüfen“) und je Partner einen Reiter; **Wer** ist auch bei Hintergrundaufträgen und beim Import benannt.
- **Fachlich lesbar** (8.12.2026): Der Reiter „Änderungen“ zeigt je fachlichem Schritt eine Zeile, nicht je Tabellenzeile. Eine Fortschreibung ab Datum D (5.3: alter Zustand endet, neuer beginnt) heißt „… geändert ab D“, bei Statuswechsel mit dem Status („SEPA-Mandat gesperrt ab 04.12.2026“, „Mitgliedschaft beendet ab …“); ein Beenden heißt „… beendet zum …“; Anlegen (Anker und erster Zustand) ist eine Zeile „… angelegt ab …“; Abschlüsse heißen nach ihrer Art („Spende storniert“, „Zahlung aufgehoben“). Darunter steht der Vorgang (E-52), etwa „Rücklastschrift erfassen“. Felder tragen fachliche Namen, Verweise den Namen der Sache (Name, Mandatsreferenz, Mitgliedsnummer, Kontoinhaber) statt der Nummer, Beträge in Euro, Auswahlwerte wie in den Masken. Die Spalte „Grund“ zeigt den Kommentar und nur besondere Änderungsarten und Quellen (Korrektur, Import, Zusammenführung, Portal …), nicht „Ersterfassung“ oder „Verwaltung“.
- Die Seite „Änderungsprotokoll“ bleibt je Eintrag (Prüfsicht), deutet aber jeden Eintrag ebenso („Anschrift beendet zum 30.06.2026“, „Anschrift eingetragen ab 01.07.2026“).
- Geheime Werte (Kennwörter, Schlüssel, Suchwerte) erscheinen nie im Klartext. Die IBAN erscheint gekürzt („DE89 … 3000“) und nur mit dem Recht „Bankdaten sehen“, wie in den Listen. Geburtsdatum und Einträge zu gesperrten Personen (17.3) sieht nur, wer das Recht dazu hat.
- Der Reiter umfasst neben den Stammdaten auch Forderungen mit Zahlungen, Rücklastschriften und Ausbuchungen, Mahnungen und Mahnsperren, Spenden, Dauerspenden, Zuwendungsbestätigungen, Guthaben, Ämter, Leistungsvereinbarungen, Verarbeitungssperren und Anträge auf Namensänderung. Nachrichten und Dokumente haben eigene Reiter.
- **Jede Änderung gehört zu einem Vorgang** (30.11.2026, E-52): auch technische Schreibzugriffe auf Benutzerkonten (angemeldet bleiben, neu berechneter Kennwort-Hash, Kennwort über Link setzen, zweiter Faktor) mit Änderungsart und Quelle. Die Datenbank kann Änderungen ohne Vorgang ablehnen (Kontextpflicht); in den Tests eingeschaltet, im Betrieb vorerst nicht (3.8).
- Exporte personenbezogener Daten werden immer protokolliert.
- **Einsicht** in Änderungs- und Zugriffsprotokolle haben Vorsitz und Datenschutz vollständig, Fachrollen für ihren Bereich, Kassenprüfer für die Finanzen (4.3).
- **Technische Protokolle** (Anwendungs- und Fehlerprotokolle, Protokolle des Webservers und der Hintergrundaufgaben) enthalten so wenig Personenbezug wie möglich: keine Bankdaten, keine Inhalte von Nachrichten oder Dokumenten, keine Anmelde-Links, Codes oder Kennwörter, Kennungen statt Namen. Sie werden nach 30 Tagen gelöscht (17.4). Texte, die an einen externen Dienst für Klassifizierungsvorschläge gehen, werden dort nicht gespeichert und bei Fundus nicht mitprotokolliert (11.9).
- **Sichere Grundeinstellungen im Echtbetrieb** (27.11.2026, Audit B-09, B-10): Ist keine Mail eingerichtet, bleibt das Portal zu, und ein Band warnt die Administration; ebenso bei einer entfernten Datenbank ohne `DB_SSLMODE=verify-full`.
- Archivierung: abgeschlossene Geschäftsjahre werden fachlich „geschlossen“: Danach sind keine Änderungen an Finanzdaten dieses Jahres mehr möglich, nur Korrekturbuchungen im laufenden Jahr.

### 18.2 Datensicherung und Wiederherstellung
Weil der Verein die Anwendung selbst betreibt, ist die Datensicherung eine fachliche Anforderung und keine Nebensache. Die technische Umsetzung folgt in der technischen Konzeption; fachlich gilt:

| Anforderung | Festlegung |
|---|---|
| Höchster Datenverlust | Die Arbeit von höchstens einem Tag **[A]** |
| Wiederherstellungsdauer | Innerhalb eines Arbeitstages **[A]** |
| Umfang | Alle Fachdaten mit allen Zeitständen, Dokumente und Belege, Protokolle, Einstellungen und Kataloge |
| Häufigkeit und Aufbewahrung | Täglich; Generationen z. B. 7 tägliche, 4 wöchentliche, 12 monatliche Sicherungen **[A]**. Keine Vollsicherungen über ein Jahr hinaus, damit gelöschte Personendaten nicht jahrelang in Sicherungen liegen. Für die Langzeitaufbewahrung dient nach jedem Jahresabschluss ein Vereins-Export der Finanzdaten (18.4) |
| Ablageorte | Zusätzlich optional eine lesbare Sicherung auf dem externen Ablageziel (18.5). Eine Kopie außerhalb des Servers und eine **verschlüsselt in einem Cloud-Speicher** außer Haus (Entscheidung des Vereins; Prinzip „3-2-1“). Der Cloud-Anbieter ist Auftragsverarbeiter des Vereins (17.6); er sieht nur verschlüsselte Daten |
| Schutz | Sicherungen werden verschlüsselt, **bevor** sie den Server verlassen, und zwar so, dass der Server nur verschlüsseln, aber nicht entschlüsseln kann (Schlüsselpaar). Der Schlüssel zum Entschlüsseln ist **beim Vorstand hinterlegt** (Entscheidung des Vereins), z. B. versiegelt bei zwei Vorstandsmitgliedern **[A]**, damit der Verein auch ohne den Betreiber an seine Daten kommt |
| Prüfung | Regelmäßiger Wiederherstellungstest, z. B. quartalsweise **[A]**, als gemeinsamer Vorgang: ein Vorstandsmitglied bringt den Schlüssel, der Betreiber spielt zurück. Einmal jährlich zusätzlich ein Ausfalltest ohne den Betreiber (18.6). Ergebnis protokolliert (5.4.10) |
| Sichtbarkeit | Der Administrator sieht Zeitpunkt der letzten erfolgreichen Sicherung und des letzten Tests. Fehlt eine Sicherung oder schlägt sie fehl, werden die Verantwortlichen per E-Mail benachrichtigt. |
| Verantwortung | Der Betreiber (beim Beispielverein der Kassenwart, 17.6) für Sicherung und Wiederherstellungstests; der Vorstand für die Verwahrung des Schlüssels und die Teilnahme an den Tests; die benannte Vertretung für den Ausfalltest (18.6) |

Umsetzung (4.12.2026): Auf dem Server ist außer Docker nichts zu installieren; Verschlüsselung und Übertragung laufen mit den Werkzeugen aus dem Fundus-Image. Der Zugang zum Cloud-Speicher liegt getrennt von den Einstellungen der Anwendung und steckt verschlüsselt in jeder Sicherung, sodass die Wiederherstellung die Dokumente selbst nachladen kann.

Zwei fachliche Besonderheiten:
- **Das Änderungsprotokoll ersetzt viele Rücksicherungen.** Weil jede Änderung mit altem Wert protokolliert ist, lässt sich ein versehentlich falsch geänderter Datensatz durch eine Korrektur auf den alten Stand zurückführen. Eine Wiederherstellung aus der Sicherung ist nur für echte Ausfälle nötig, nicht für Bedienfehler.
- **Löschungen und Sicherungen.** Eine DSGVO-Löschung (17.4) bleibt in älteren Sicherungen enthalten, bis diese turnusmäßig verfallen. Wird eine ältere Sicherung zurückgespielt, müssen alle Löschungen seit diesem Zeitpunkt erneut ausgeführt werden. Das Löschprotokoll (5.4.10, nur Kennungen) dient dafür als Wiederholungsliste, und die Wiederherstellung gilt erst nach diesem Schritt als abgeschlossen.

**Läuft der Hintergrunddienst?.** Steht der Dienst für Hintergrundaufgaben, gehen keine E-Mails hinaus und Exporte, Postfachabruf und KI-Lesungen bleiben liegen. Die Verwaltung zeigt das selbst an: Über jeder Seite erscheint ein roter Streifen, wenn sich der Zeitplan länger als 5 Minuten oder die Warteschlange länger als 20 Minuten nicht gemeldet hat; solange alles läuft, ist nichts zu sehen. Die Administration sieht dazu die Abhilfe auf dem Server, alle anderen die Bitte, die Administration zu informieren. Das Lebenszeichen sind kleine Dateien im gemeinsamen Dateispeicher, nicht die Datenbank; Fundus bekommt dafür keinen Zugriff auf Docker und schickt nichts nach außen. Die Überwachung der Server und Container von außen (etwa Uptime Kuma) ist Sache des Betreibers. Die Sicherung lässt die Lebenszeichen aus.

### 18.3 Datenexport (Listen und Berichte)
Jede Liste, jeder gespeicherte Filter und jeder Bericht lässt sich exportieren.

| Format | Wofür |
|---|---|
| **Excel (XLSX)** | Weiterrechnen, Kassenprüfung, Übergabe an Dritte |
| **OpenDocument-Tabelle (ODS)** | wie Excel, für LibreOffice und andere freie Programme |
| **CSV** (UTF-8, Semikolon als Trennzeichen) | Austausch mit anderen Programmen, Serienbriefe |
| **PDF** | Druck und Ablage, unveränderliche Weitergabe |

Regeln:
- **Spaltenauswahl**: Spalten (einschließlich freier Merkmale), Reihenfolge und Sortierung sind wählbar und als **Exportvorlage** speicherbar (5.4.10), z. B. „Telefonliste Helferpool“ oder „Mitgliederliste für die Kassenprüfung“.
- **Stichtage und Auswahl**: Jeder Export nennt Stichtag, Erzeugungszeitpunkt und die Auswahl in Klartext (Filter, Sortierung, Trefferzahl, 6.4) im Kopf bzw. auf einem eigenen Infoblatt; Ausdrucke ebenso. Optional **mit Historie**: eine Zeile je Zeitstand mit „gültig von/bis“ und Zeitpunkt der letzten Änderung.
- **Datentypen bleiben erhalten**: Beträge als Zahlen, Datumsangaben als Datum, IBAN und Postleitzahlen als Text (keine verlorenen führenden Nullen). XLSX und ODS haben Autofilter und die Standardschrift Arial 10 (Hausschrift Inter lässt sich in Tabellen nicht mitgeben, 11.5).
- **Keine Formeln aus fremdem Text**: Beginnt ein Textfeld mit =, +, -, @, Tabulator oder Zeilenumbruch, steht in CSV-Dateien ein Hochkomma davor, damit eine Tabellenkalkulation es nicht als Formel ausführt. Zahlen und Telefonnummern bleiben unverändert. Das gilt auch für die Komplett-Exporte (18.4); die Beschreibung im Export nennt die Regel.
- **Rechte**: Ein Export enthält nur Felder, die die Rolle auch am Bildschirm sehen darf. Jeder Export personenbezogener Daten ist ein protokollierter Exportvorgang (18.1). Exporte mit Bankdaten oder über einer Mengenschwelle (`export.zweck_ab_personen`, Vorgabe: mehr als 50 Personen, 5.12) verlangen eine Zweckangabe. Eine zweite Person ist nicht nötig; jeder Export steht im Zugriffsprotokoll. IBAN-Spalten sind von Listenexporten immer ausgeschlossen; die Listen zeigen die IBAN nur gekürzt. Die volle IBAN gibt es nur in der Partneransicht („IBAN zeigen“, protokolliert), in Lastschrift- und Überweisungsdateien und im Vereins-Export (18.4).
- **Steuerdatenexport** für den Datenzugriff nach § 147 Abs. 6 AO (10.14).
- **Import als Gegenstück**: Massenänderungen können aus einer zuvor exportierten und bearbeiteten Datei (XLSX, ODS, CSV) wieder eingelesen werden, mit Vorschau, Gültigkeitsdatum und Prüfprotokoll wie beim Altdatenimport (6.5).

**Kassenbuch-Tabellenformat.** Für das Kassenbuch gibt es **ein festgelegtes Tabellenformat** (XLSX und ODS), das an drei Stellen gleich verwendet wird:

| Verwendung | Inhalt |
|---|---|
| **Kassenbuch-Export** | Buchungen eines Zeitraums, je Geldkonto oder gesamt |
| **Vereins-Export (Takeout, 18.4)** | Kassenbuch je Jahr, menschenlesbar |
| **Leere Vorlage** | keine Buchungen, aber Auswahllisten; zum Führen des Kassenbuchs außerhalb von Fundus, z. B. in der Übergangszeit 2027 (10.8) |

Regeln:
- **Aufbau**: ein Blatt „Buchungen“ mit einer Zeile je Buchung bzw. je Aufteilungsposten; Spalten mindestens Buchungsdatum, Belegnummer, Geldkonto, Gegenseite, Verwendungszweck, Betrag (Einnahme positiv, Ausgabe negativ), Kategorie, Sphäre, Aufteilungsschlüssel, Bezug (Antrag, Veranstaltung, Rücklage) und Bemerkung. Ein Blatt „Info“ nennt Verein, Zeitraum, Erzeugungszeitpunkt, Formatversion und die Bestände je Geldkonto am Anfang und Ende des Zeitraums. Ein Blatt „Listen“ enthält die gültigen Geldkonten, Kategorien, Sphären und Aufteilungsschlüssel.
- **Auswahllisten**: Die Spalten Geldkonto, Kategorie, Sphäre und Aufteilungsschlüssel sind in allen drei Varianten mit dem Blatt „Listen“ verknüpft, sodass auch ein exportiertes Kassenbuch ohne Fehleingaben weitergeführt werden kann.
- **Wieder einlesbar**: Fundus liest jede Datei in diesem Format wieder ein, mit Vorschau und Prüfprotokoll (6.5). Neue Zeilen werden zu Buchungen; vorhandene Buchungen erkennt Fundus an der Buchungskennung und ändert sie beim Einlesen nicht, Abweichungen meldet das Prüfprotokoll. Festgeschriebene Buchungen werden nie über einen Import verändert (I50).
- **Geänderte Einstellungen**: Passt ein Wert in den Spalten Geldkonto, Kategorie, Sphäre oder Aufteilungsschlüssel nicht mehr zu den Einstellungen am Buchungsdatum (umbenannt, ersetzt, frei eingetragen), zeigt die Vorschau alle betroffenen Werte einmal an. Für jeden wird eine **Zuordnung alt → neu** festgelegt, die für alle Zeilen der Datei gilt und gespeichert wird, damit eine spätere Datei mit denselben Werten ohne neue Rückfrage eingelesen werden kann. Ohne Zuordnung bleibt die Zeile in der Klärungsliste und wird nicht gebucht. Aufteilungsschlüssel werden mit den Anteilen angewandt, die am Buchungsdatum gelten (5.12); die Aufteilung bleibt wie immer nur ein Vorschlag und ist händisch änderbar.
- **Versioniert und beschrieben**: Das Format trägt eine Formatversion und ist im Datenwörterbuch (18.4) Spalte für Spalte beschrieben. Ändert sich das Format, liest Fundus ältere Formatversionen weiterhin ein.

### 18.4 Komplett-Export („Takeout“)
Neben einzelnen Listen gibt es zwei Arten von Komplett-Exporten, angelehnt an Dienste wie Google Takeout: Man wählt aus, was man haben möchte, das System stellt im Hintergrund ein Archiv zusammen und meldet sich, wenn es zum Herunterladen bereitliegt.

**a) Vereins-Export**

Zweck: Unabhängigkeit des Vereins (19), Systemwechsel, Auflösung (5.11), eigenes Archiv nach dem Jahresabschluss, Übergabe an Kassenprüfer.

- **Auswahl**: alles oder einzelne Bereiche und Zeiträume, z. B. „nur Finanzen 2026“ oder „Mitglieder und Beiträge“.
- **Inhalt** eines ZIP-Archivs:
  - *maschinenlesbar*: je Objektart eine Datei in offenem Format (CSV und JSON **[A]**) mit **allen Zeitständen** und dem vollständigen **Änderungsprotokoll**;
  - ein **Datenwörterbuch**, das jede Datei, jedes Feld, seine Bedeutung und die Verweise zwischen den Dateien beschreibt, damit die Daten ohne diese Anwendung verständlich bleiben;
  - *menschenlesbar*: eine Übersichtsseite mit Inhaltsverzeichnis, Kassenbuch je Jahr als XLSX und ODS im **Kassenbuch-Tabellenformat** (18.3), das sich wieder in Fundus einlesen lässt, Mitgliederliste zum Exportstichtag;
  - alle **Dokumente und Belege** als Originaldateien in einer sprechenden Ordnerstruktur (z. B. `belege/2026/2026-0042_rechnung.pdf`);
  - ein **Exportprotokoll** mit Stichtagen, Anzahl je Objektart und Prüfsummen.
- **Rechte**: nur Vorsitz, ohne zweite Person; nie der Betreiber allein. Das Archiv ist mit einem Kennwort verschlüsselt, der Download-Link ist befristet (einstellbar, Vorgabe 7 Tage, 5.12), der Vorgang ist protokolliert.
- **Monatlich in die externe Ablage** (18.5, Beispielverein): Unabhängig vom Export auf Anforderung schreibt das System einmal im Monat einen vollständigen Vereins-Export im Klartext (alle Tabellen mit IBAN, Datenwörterbuch, Mitgliederliste, Kassenbuch je Jahr, Exportprotokoll mit Prüfsummen) in die externe Ablage. Die Dokumente sind darin nicht enthalten, weil sie schon in der Dokumentablage liegen. Kennwörter und Zugangsgeheimnisse sind nie enthalten. Rhythmus und Generationen sind Vereinsparameter (Vorgabe monatlich, 12).

**b) Persönlicher Export (betroffene Person)**

Zweck: Auskunft nach Art. 15 und Datenübertragbarkeit nach Art. 20 DSGVO (17.3).

- **Selbstbedienung**: Mitglieder, Spender und Antragsteller fordern den Export im Portal an. Für Personen ohne Portalzugang erzeugt die Verwaltung ihn und versendet ihn sicher. Die Monatsfrist für die Antwort (Art. 12 DSGVO) wird als Wiedervorlage überwacht.
- **Inhalt**:
  - *menschenlesbar (PDF)*: alle Daten zur Person mit Historie, dazu die Pflichtangaben einer Auskunft (Zwecke, Empfänger, Speicherdauer, Herkunft der Daten);
  - *maschinenlesbar (CSV und JSON)*: die von der Person bereitgestellten und durch die Mitgliedschaft entstandenen Daten, also Stammdaten, Mitgliedschaften, Beitragsvereinbarungen, Mitgliedskonto, Mandate, Spenden, Einwilligungen mit Wortlaut, Anmeldungen;
  - erhaltene Nachrichten, Zuwendungsbestätigungen und eigene Anträge mit Versionen und Rückfragen als Dateien.
- **Grenzen**: Daten anderer Personen (z. B. Familienmitglieder) sind nur enthalten, soweit die Person für sie handeln darf, etwa Eltern für minderjährige Kinder. Interne Notizen und interne Antragsdiskussionen werden vor der Herausgabe auf Rechte Dritter geprüft und nicht automatisch exportiert **[?]** mit Datenschutzberatung klären.
- Der Export ist ein protokollierter Exportvorgang.

### 18.5 Externe Ablage (Nextcloud)
Ein Verein kann ein **externes Ablageziel** anbinden, z. B. eine Nextcloud des Vereins (Zugang in der Konfiguration des Servers, nicht als Vereinsparameter, damit niemand mit Parameterrechten das Kennwort sieht). Es hat drei Aufgaben:

**1. Strukturierte Dokumentablage.** Klassifizierte Dokumente werden als Kopie nach einem **Ablageplan** auf das Ziel geschrieben, eine Stunde nach dem Eingang (Vereinsparameter; Zeit, um eine falsche Klassifizierung zu berichtigen). Der Ablageplan ist je Bereich eine Vorlage für Ordner und Dateinamen (Vereinsparameter), höchstens Bereich und Jahr als Ordner, kein Ordner je Person, z. B.:

```
Mitglieder/{jahr}/{datum} {dokumentart} - {partnernummer} {name}
Finanzen/{jahr}/{datum} {dokumentart} {belegnummer} - {titel}
Anträge/{jahr}/{datum} {dokumentart} {antragsnummer} - {titel}
Vorstand/{jahr}/{datum} {dokumentart} - {titel}
```

Im Namen steht die **Partnernummer**, nicht die Mitgliedsnummer: Sie bleibt bei Eintritt, Austritt und Wiedereintritt gleich, sodass alle Unterlagen einer Person zusammen sortieren. Jede neue Version eines Dokuments wird eine weitere Datei („(Version 2)“).

**2. Lesbare Sicherung.** Zusätzlich zur technischen Sicherung (18.2) legt das System monatlich einen **Vereins-Export** (18.4) auf das Ziel, ohne die Dokumente selbst. Er ist ohne die Anwendung lesbar. Rhythmus und Generationen sind einstellbar (Vorgabe: monatlich, 12 Generationen).

**3. Import-Ordner.** Dateien, die jemand in den Import-Ordner legt, kommen in den Posteingang (11.6) und werden dort gelöscht.

Fachliche Regeln:
- **Das System bleibt führend.** Die externe Ablage ist ein Spiegel. Änderungen dort werden nicht zurückgelesen, weil sonst Unveränderlichkeit, Rechte und Änderungsprotokoll umgangen würden.
- **Nur schreiben.** Das System legt auf dem Ziel nur neue Dateien an. Es benennt nichts um, überschreibt nichts und löscht nichts, auch nicht nach einer Änderung des Ablageplans; alte Dateien bleiben stehen. Ist ein Name belegt, kommt „ (2)“ dazu. Das Konto des Systems bekommt die Ordner nur mit dem Recht „Erstellen“; so bleibt die Ablage auch dann unversehrt, wenn der Server übernommen wird. Einzige Ausnahme ist der Import-Ordner.
- **Freigaben prüfen.** Ob das Konto des Systems genau die nötigen Rechte hat, prüft das System jede Nacht und auf Knopfdruck (Verwaltung › Sicherung), **nur lesend**: Es fragt die Rechte der Freigabe ab und legt dafür keine Datei an, ändert nichts und löscht nichts. Soll sind in Dokumentablage und Export nur Lesen und Erstellen, im Import-Ordner zusätzlich Löschen. Zu viele Rechte (Bearbeiten, Löschen, ein eigener Ordner des Systemkontos statt einer Freigabe), fehlende Rechte, falsche Zugangsdaten oder ein fehlender Ordner werden mit einem verständlichen Hinweis gemeldet, welches Häkchen in der Freigabe zu setzen oder zu entfernen ist, und erscheinen in der Arbeitsliste „Ablage-Freigabe falsch“. Weiterteilen ist nur ein Hinweis. Geprüft werden kann das bei einer Nextcloud; bei anderen Zielen steht „nicht prüfbar“.
- **Löschungen über die Löschliste.** Löscht das System ein Dokument (17.4), fällt ein Export aus den Generationen oder wird die Einrichtung zurückgesetzt, kommt die Datei auf die **Löschliste Ablage**. Eine Person mit dem Recht „Löschliste freigeben“ löscht sie auf dem Ziel und hakt sie ab; Zeitpunkt und Person werden festgehalten, der Dateiname danach vergessen.
- **Rechte gelten dort nicht.** Wer Zugang zum Ziel hat, sieht alles, was dort liegt. Deshalb lassen sich Dokumentklassen von der Ablage ausschließen (Vorgabe: Bankunterlagen).
- **Klartext.** Dokumente und Export liegen im Klartext; Namen stehen in den Dateinamen und IBANs im Export (Beispielverein). Der Schutz ist die Freigabe: Nur der Vorstand nach Beschluss bekommt Zugriff, der Speicher gehört dem Verein oder ist durch einen AV-Vertrag gebunden.
- **Ausfall des Ziels.** Ist das Ziel nicht erreichbar, holt das System die Übertragung beim nächsten Lauf nach. Erst nach 24 Stunden ohne Erfolg erscheint ein Hinweis in den Arbeitslisten.
- **Nachweis.** Jeder Lauf wird festgehalten (Zeitpunkt, Umfang, Ergebnis). Die Seite „Sicherung“ zeigt den letzten erfolgreichen Lauf je Aufgabe, was aussteht und was im Import-Ordner abgewiesen wurde.

**Beispielverein:** Ziel ist die Nextcloud des Vereins (Entscheidung 21.11.2026). Sie steht nicht am selben Ort wie die Kopie außer Haus und ersetzt diese trotzdem **nicht** (18.2): Die Ablage ist lesbar, aber nicht wiederherstellbar. Bei der Übergabe des Betriebs (17.6) bleibt die Ablage beim Verein; nur das Dienstkonto wird neu vergeben.

### 18.6 Ausfall des Betreibers
Der Betrieb liegt beim Beispielverein in der Hand einer Person. Damit der Verein nicht von ihr abhängt, gilt:

- **Notfallhandbuch:** Es gibt einen Entwurf in der technischen Dokumentation (`docs/technik/notfallhandbuch.md`, 22.12.2026). Die Lücken (Notfallblatt, Vertretung, Zugänge) füllt der Verein auf einer gedruckten Kopie, nie im Repository. Verbindlich wird es nach Beschluss des Vorstands und dem ersten Ausfalltest.
- **Benannte Vertretung:** Der Verein benennt eine zweite fachkundige Person (intern oder extern), die den Betrieb übernehmen kann. Sie kennt das Notfallhandbuch (19.1); die nötigen Zugänge liegen versiegelt beim Vorstand.
- **Eigentum des Vereins:** Domain, DNS, Postfach, Konto für die Cloud-Sicherung, Anmeldung beim Postfach-Anbieter und das Quellcode-Verzeichnis gehören dem Verein oder sind jederzeit auf ihn übertragbar. Der Betreiber hat dort nur Zugriffsrechte.
- **Jährlicher Ausfalltest:** Die Vertretung stellt mit dem Schlüssel des Vorstands eine Sicherung auf fremder Hardware wieder her, nur mit dem Notfallhandbuch und ohne Hilfe des Betreibers. Das Ergebnis wird protokolliert (5.4.10). Fehlt der Test länger als die eingestellte Frist (Betriebseinstellung, Vorgabe 13 Monate), erscheint ein Hinweis auf der Startseite des Vorstands.
- **Letzte Rückfallebene** ist die lesbare Sicherung auf dem externen Ablageziel (18.5), die ohne die Anwendung lesbar ist.
- **Regelung:** Der Vorstandsbeschluss zum Betrieb (17.6) regelt Übergabe, Herausgabe aller Daten und Löschung auf der privaten Hardware. Mit den externen Diensten (Cloud-Sicherung, Postfach-Anbieter, Ablageziel, ggf. Klassifizierungsdienst) hat der Verein eigene Auftragsverarbeitungsverträge.
- **Sicherheit des Servers** (Verschlüsselung der Datenträger, physischer Zugriff, Netztrennung, Updates) regelt das Betriebs- und Sicherheitskonzept der technischen Konzeption.
- **Nutzungsrecht:** Der Verein muss Fundus dauerhaft nutzen, ändern und von einer anderen Person betreiben lassen dürfen, auch wenn der Betreiber ausscheidet oder es Streit gibt. Gesichert wird das durch die **EUPL-1.2** (Entscheidung 17.11.2026), eine freie Lizenz der EU, die Nutzung, Änderung und Weitergabe erlaubt und verlangt, dass Änderungen unter derselben Lizenz offenbleiben (O12).

---

### 18.7 Adressprüfung mit eigenem Adressverzeichnis
**Warum.** Viele Anschriften aus dem Altsystem waren fehlerhaft (Schreibweise der Straße, falsche Postleitzahl zum Ort, vertauschte Felder) und wurden über Jahre von Hand berichtigt. Fehlerhafte Anschriften kosten Porto, verzögern Zuwendungsbestätigungen und Mahnungen und fallen erst auf, wenn ein Brief zurückkommt.

**Grundsatz: Vorschlag, nie Automatik.** Wie bei Sphären und Klassifizierung (10.5, 11.9) schlägt Fundus vor, und ein Mensch entscheidet. Eine Anschrift wird nie ohne Bestätigung geändert.

**Datenquelle und Datenschutz.** Grundlage ist OpenStreetMap. Fundus führt ein **eigenes Adressverzeichnis** in seiner Datenbank: je Postleitzahl, Ort, Ortsteil und Straße eine Zeile mit allen Hausnummern, die OpenStreetMap dort kennt, für ganz Deutschland, ohne Koordinaten (bundesweit; E-55). Es gibt keinen Dienst, den Fundus nach einer Anschrift fragt: Anschriften von Mitgliedern verlassen die Datenbank nicht. Nach draußen geht nur der Download des ganzen Auszugs (ohne Bezug zu Daten des Vereins). Externe Dienste (z. B. Google, öffentliche OpenStreetMap-Server) werden **nicht** verwendet. Die Daten stehen unter der Open Database License; die Oberfläche nennt die Quelle („© OpenStreetMap-Mitwirkende“). Das Verzeichnis sind öffentliche Referenzdaten: Es steht nicht im Änderungsprotokoll und nicht in der Datensicherung und lässt sich jederzeit neu laden.

**Ohne Verzeichnis geht alles.** Ist die Adressprüfung ausgeschaltet oder das Verzeichnis (noch) nicht geladen, gibt man Anschriften wie bisher frei ein. Nichts blockiert das Speichern.

**1. Vorschläge beim Eingeben.** Beim Anlegen und Ändern einer Anschrift (Verwaltung, Aufnahmeformular und Portal, 15) erscheinen nach den ersten Zeichen passende Anschriften aus dem Adressverzeichnis. Wer einen Vorschlag wählt, bekommt Straße, Postleitzahl und Ort in der amtlichen Schreibweise; die Hausnummer bleibt änderbar, weil sie im Verzeichnis fehlen kann. Öffentliche Formulare fragen immer über Fundus ab, nie direkt aus dem Browser. Passt eine frei eingegebene Anschrift nicht zu den Kartendaten (z. B. Postleitzahl gehört zu einem anderen Ort), zeigt Fundus einen Hinweis, speichert aber trotzdem, wenn man bestätigt. Im Portal fragt der Browser ebenfalls nur Fundus; die Abfrage geht nur angemeldet und gedrosselt, der Suchtext wird nicht gespeichert (27.11.2026). Seit dem eigenen Adressverzeichnis (30.11.2026, E-55) kommen die Vorschläge aus dem Verzeichnis. Die Suche verträgt Tippfehler (Trigramm-Ähnlichkeit, z. B. „Trützschlerstrase“, „Manheim“) und ordnet gleich gute Treffer nach der Nähe zur Postleitzahl des Vereins. Die Hausnummer wird übernommen, wenn das Verzeichnis sie in dieser Straße kennt.

**2. Massenabgleich.** Auf Knopfdruck (Recht „Mitglieder ändern“) gleicht Fundus alle Anschriften ab, die an einem Stichtag gelten, und ordnet jede einer Gruppe zu:

| Ergebnis | Bedeutung | Was passiert |
|---|---|---|
| **bestätigt** | stimmt mit den Kartendaten überein | nichts; das Datum des Abgleichs wird vermerkt |
| **sicher abweichend** | eindeutiger Treffer mit anderer Schreibweise oder anderer Postleitzahl | Vorschlag auf der Klärungsliste, mit alter und neuer Schreibweise nebeneinander |
| **unsicher** | mehrere mögliche Treffer oder schwache Übereinstimmung | Klärungsliste, Auswahl unter den Treffern oder „so lassen“ |
| **nicht gefunden** | kein Treffer im Adressverzeichnis. Fundus nennt den Grund (siehe unten) | „bitte prüfen“ auf der Klärungsliste, „Hausnummer unbekannt“ als eigene Gruppe; Anschriften im Ausland werden nicht geprüft |

**Grund für „nicht gefunden“.** Weil das Verzeichnis ganz Deutschland mit allen Straßen enthält, sagt jeder Grund, was an der Anschrift nicht stimmt; Umkreis, Rand und Gebiet entfallen:

| Grund | Bedeutung | Gruppe |
|---|---|---|
| Straße gibt es dort nicht | Ort oder Postleitzahl bekannt, die Straße dort aber nicht: wahrscheinlich falsch erfasst | bitte prüfen |
| Hausnummer in OpenStreetMap unbekannt, Straße stimmt | Straße, Postleitzahl und Ort stimmen, die Hausnummer kennt das Verzeichnis dort nicht („5a“ passt auch zu einer bekannten „5“). OpenStreetMap kennt nicht jedes Haus; diese Fälle sind meist richtig | eigene Gruppe „Hausnummer unbekannt“ |
| Hausnummer unplausibel, Straße stimmt | Die Straße stimmt, die Hausnummer sieht nicht wie eine aus (z. B. „46028“, „0,25“: aus Excel als Datum oder Uhrzeit übernommen) | bitte prüfen |
| Postleitzahl passt nicht zum Ort, Straße dort unbekannt | Ort so unbekannt, die Postleitzahl gehört zu einem anderen Ort ohne diese Straße | bitte prüfen |
| Ort und Postleitzahl unbekannt | weder Ort noch Postleitzahl im Verzeichnis | bitte prüfen |
| unvollständig | Straße oder Ort fehlen | bitte prüfen |

Alle außer „Hausnummer in OpenStreetMap unbekannt“ gehören zu „zu klären“ und zählen in der Arbeitsliste „Anschriften zu klären“; „Hausnummer unbekannt“ zählt weder zu „zu klären“ noch zur Arbeitsliste. „So lassen“ gilt für alle. Ältere Abgleiche können noch die früheren Gründe „Ort am Rand des Kartenauszugs“ und „Ort außerhalb des Kartenauszugs“ zeigen; sie bleiben lesbar. Der Grund gehört zum Ergebnis und ist wie dieses unveränderlich. Beim Speichern einer einzelnen Anschrift nennt Fundus den Grund ebenfalls (keine zusätzlichen Anfragen mehr nötig).

**Schreibweise der Straße.** Nur eine Abkürzung („Meerwiesenstr.“ statt „Meerwiesenstraße“), Groß- und Kleinschreibung und Leerzeichen in Mannheimer Quadraten („Q7“/„Q 7“) gelten als gleich; die Anschrift ist dann *bestätigt*. Eine andere Zusammen-, Getrennt- oder Bindestrichschreibung („Trützschler Straße“ statt „Trützschlerstraße“, „Mannheimerstraße“ statt „Mannheimer Straße“) ist ein Fehler auf dem Brief und kommt als Vorschlag (*sicher abweichend*). Das Verzeichnis vergleicht Straßennamen ohne Leerzeichen und Bindestriche, darum findet es die richtige Schreibweise in einem Schritt. Ein fehlender oder anderer Akzent („Papa-Straße“ statt „Pápa-Straße“) findet die Straße; weil die Schreibweise auf dem Brief abweicht, kommt sie als Vorschlag (*sicher abweichend*) mit der Schreibweise des Adressverzeichnisses. Bei kurzen Namen (bis sechs Buchstaben vor der Endung) gilt ein einzelner Tippfehler bei gleicher Endung noch als Vorschlag („Papu-Straße“), aber nie als *sicher abweichend*, weil ein Buchstabe dort über 15 % ausmacht und die Schwelle „Straßenname“ sonst nicht reicht. Das gilt für die Prüfung beim Speichern, den Massenabgleich, das Portal und die Vorschläge beim Eingeben.

**Hausnummer und Schreibvarianten.** Hat eine Straße mehrere Postleitzahlen, entscheidet die Hausnummer: Fundus schlägt die Postleitzahl vor, zu der die Hausnummer gehört (nur innerhalb des eingegebenen Orts). Führt OpenStreetMap eine Straße in mehreren Schreibweisen (etwa mit und ohne Bindestrich), gilt jede davon als bestätigt. Übliche Abkürzungen im Namen („Bgm.“ für „Bürgermeister“, „F.“ für einen Vornamen, „Zweite/Zweiter“ für „II.“) und ein Komma am Ende der Straße stören nicht; die Anschrift kommt dann als Vorschlag mit dem vollen Namen. Fehlt nur Anfang oder Ende des Namens, ist der Vorschlag höchstens *unsicher*.

Die Schwellen zwischen „sicher“ und „unsicher“ sind Vereinsparameter (5.12); das frühere Gebiet ist ohne Wirkung. In der Stammdatenpflege (6.4) lässt sich die Treffer-Schwelle für die Ansicht per Regler „Vergleichsschärfe“ verschieben, „sicher abweichend“ wandert im gleichen Abstand mit; dafür hebt der Abgleich auch schwächere Treffer bis 40 % mit ihrer Ähnlichkeit auf. Auf der Klärungsliste übernimmt man einen Vorschlag einzeln oder mehrere auf einmal. Übernehmen ist eine **Korrektur** (3.4): Die Anschrift war schon immer so gemeint, nur falsch geschrieben, und gilt deshalb für den ganzen bisherigen Zeitraum. Das Änderungsprotokoll vermerkt den alten Stand, die Begründung („Adressabgleich“) und wer übernommen hat. Ein Umzug ist dagegen nie Ergebnis eines Abgleichs, sondern eine Fortschreibung mit „gilt ab“. „So lassen“ merkt sich die Entscheidung, damit dieselbe Anschrift beim nächsten Abgleich nicht wieder auftaucht, solange sie sich nicht ändert. Die Ergebnisse eines Abgleichs sind unveränderlich und nennen, wer wann entschieden hat; sie stehen deshalb nicht zusätzlich im Änderungsprotokoll. Im Protokoll steht der Lauf und jede übernommene Anschrift als Korrektur.

**Abgleich im Hintergrund.** Der Massenabgleich läuft im Hintergrund weiter, auch wenn niemand die Seite offen hat. Er prüft in Schritten zu je 100 Anschriften ohne Pause, weil er nur die eigene Datenbank liest. Die Seite zeigt den Fortschritt und den Stand des Verzeichnisses. Ist der Abgleich fertig, bekommt **nur die Person, die ihn gestartet hat**, einen Hinweis mit den Zahlen, beim nächsten Aufruf von Fundus oder nach dem nächsten Anmelden. Reißt der Ablauf ab (etwa Neustart des Servers), stößt ihn der Zeitplan wieder an. Ein Anhalten wegen eines gestörten Dienstes und „Fortsetzen“ gibt es nicht mehr.

**Regelmäßig.** Alle so vielen Monate startet Fundus nachts selbst einen neuen Abgleich (Vereinsparameter `adresspruefung.abgleich_monate`, 0 bis 24, Vorgabe 0 = nur von Hand). Er gilt als gestartet von der Person, die den letzten Abgleich gestartet hat; sie bekommt die Fertig-Meldung. Den ersten Abgleich startet immer jemand von Hand. Kein neuer Lauf, solange einer offen ist oder die Adressprüfung nicht bereit ist (Verzeichnis nicht geladen).

**Altdaten.** Vor der Übernahme laufen alle Anschriften aus dem Altsystem im Probebetrieb durch den Massenabgleich (6.5). Deshalb wird die Adressprüfung vor der Altdatenübernahme gebaut (21.4).

**Aktualisierung.** Fundus lädt das Verzeichnis beim ersten Mal und danach monatlich nachts selbst aus dem OpenStreetMap-Auszug, sobald die Adressprüfung eingeschaltet ist (Vereinsparameter). Die Quelle des Auszugs ist vorgegeben (deutscher Auszug); eine Installation kann eine andere eintragen oder das Laden mit einer leeren Quelle abschalten (monatlich; rund 1,5 GB zusätzlicher Platz während des Ladens ist in Ordnung). Es gibt zwei Bestände: Geladen wird in den, der gerade nicht gilt; erst wenn er vollständig ist, gilt er. Scheitert ein Lauf, gilt der alte weiter, und der nächste Versuch kommt in der folgenden Nacht. Ein veralteter Bestand führt höchstens zu „nicht gefunden“, nie zu einer Änderung.

**Stand in der Verwaltung.** Die Einrichtung zeigt im Thema „Mitglieder & Portal“ einen Kasten „Adressverzeichnis: Stand“: ob die Adressprüfung bereit ist (Vereinsparameter eingeschaltet, Quelle eingerichtet, Verzeichnis geladen), Datenstand der Karte, Umfang (Straßen, Hausnummern), wann zuletzt und wann das nächste Mal geladen wird, ob gerade ein Ladelauf läuft (mit Fortschritt, „hängt“ nach mehr als sechs Stunden) und den Fehler des letzten gescheiterten Versuchs. Ist die Adressprüfung ausgeschaltet, nennt der Kasten keinen nächsten Ladetermin. Über der Liste des Adressabgleichs steht dasselbe in einer Zeile.

**Grenzen.** Kartendaten sind nicht amtlich und nicht vollständig, besonders bei Hausnummern. Die Adressprüfung ersetzt keine Rückläufer-Bearbeitung: Kommt ein Brief zurück, wird das wie bisher als Zustellereignis „zurückgekommen“ festgehalten und als Klärungsfall „Rückläufer“ bearbeitet (5.4.7, 5.6).

