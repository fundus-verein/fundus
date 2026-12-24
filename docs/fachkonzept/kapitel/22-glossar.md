## 22. Glossar

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - Glossar als Tabelle: Fachbegriffe des Konzepts mit kurzer Erklärung (zum Beispiel Anker, Zustand, Gültigkeitszeit, Momentaufnahme, Klärungsfall, Sphäre, Buchungszeile, Vereinsparameter). Fachliche Bezeichner im Code heißen wie hier.

| Begriff | Erklärung |
|---|---|
| **Adressdienst** | Bis v1.19: selbst betriebener Dienst (Photon) mit Kartenauszug von OpenStreetMap. Seit v1.20 ersetzt durch das **Adressverzeichnis** (18.7). |
| **Adressverzeichnis** | Eigene Tabelle in der Fundus-Datenbank mit allen Straßen und Hausnummern aus OpenStreetMap für ganz Deutschland, ohne Koordinaten; monatlich neu geladen. Liefert Vorschläge für die Adressprüfung, ändert nie selbst (18.7, E-55). |
| **Schritt (im Änderungsprotokoll)** | Alle Einträge einer Transaktion zur selben Sache; im Reiter „Änderungen“ als eine Zeile (18.1). |
| **Soll-Liste** | Vorschau eines Beitragslaufs, in der jede aktive Mitgliedschaft genau einmal nach Zahlweise erscheint, mit Abstimmsumme (7.4, I66). |
| **Kontoumsatz** | Eine Bewegung auf einem Geldkonto, wie sie die Bank (oder die Kassenzählung) liefert; unveränderlich. |
| **Buchung / Buchungszeile** | Fachliche Erklärung eines oder mehrerer Kontoumsätze; die Zeilen verteilen den Betrag auf Kategorien und Sphären. |
| **Splittbuchung** | Buchung mit mehreren Zeilen, z. B. Rücklastschrift aufgeteilt in Beitrag (ideell) und Gebühr (Vermögensverwaltung). |
| **Sphäre** | Steuerlicher Tätigkeitsbereich eines gemeinnützigen Vereins: ideeller Bereich, Vermögensverwaltung, Zweckbetrieb, wirtschaftlicher Geschäftsbetrieb. |
| **Beleg / Eigenbeleg** | Nachweis einer Buchung; Eigenbeleg ist ein selbst erstellter Nachweis, wenn kein Fremdbeleg existiert. |
| **Festschreibung** | Endgültiges Sperren von Buchungen gegen Änderung; Korrektur danach nur per Storno. |
| **Rücklage** | Zweckbindung eines Teils des Vereinsvermögens nach § 62 AO, mit Beschluss. |
| **Installation** | Eine laufende Instanz von Fundus für genau einen Verein (5.11). |
| **Musterkatalog** | Vorlage der Software für Kataloge, die bei der Einrichtung eines Vereins kopiert wird. |
| **Anker** | Dauerhafte Identität eines Objekts (z. B. „diese Person“), ohne änderbare Merkmale. Verweise zeigen immer auf Anker. |
| **Merkmalsgruppe / Zustand** | Merkmale, die sich gemeinsam ändern (z. B. Anschrift), mit eigener zeitabhängiger Historie. |
| **Partner** | Gemeinsamer Oberbegriff für natürliche Personen und Organisationen; Mitglied, Spender, Antragsteller sind Rollen eines Partners. |
| **Momentaufnahme** | In einem Ereignis bewusst mitgespeicherte Werte (z. B. die verwendete IBAN), damit es ohne Rekonstruktion nachweisbar bleibt. |
| **Halboffenes Intervall** | Zeitraum „ab“ inklusive, „bis“ exklusiv; Nachfolger beginnt genau am „bis“ des Vorgängers. |
| **Kommunikationszweck** | Art einer Nachricht (Rechnung, MV-Einladung, Rundbrief …); bestimmt zulässige Kanäle und Einwilligungsbedarf. |
| **Briefstapel** | Druckfertige Sammeldatei aller Briefe einer Aussendung, mit Bestätigung „zur Post gegeben“. |
| **Änderungsprotokoll** | Lückenlose, unveränderliche Aufzeichnung jeder Änderung an Stammdaten mit altem und neuem Wert, Zeitpunkt, Person und Grund; von der Datenbank selbst geschrieben. |
| **Bitemporal** | Führung auf zwei fachlichen Zeitachsen (Gültigkeit und Erfassung). Bis v0.6 vorgesehen, seit v0.7 ersetzt durch Gültigkeitszeit plus Änderungsprotokoll (3.9). |
| **Gültigkeitszeit** | „Gilt von–bis“ in der Wirklichkeit; vom Benutzer gesetzt, auch rückwirkend oder in der Zukunft. |
| **Prüfansicht** | Aus dem Änderungsprotokoll zusammengesetzter Stand eines Datensatzes zu einem früheren Zeitpunkt. Nicht gebaut; die einzelnen Einträge stehen unter Verwaltung › Änderungen. |
| **Fortschreibung** | Änderung, weil sich die Wirklichkeit geändert hat. |
| **Korrektur** | Änderung, weil die gespeicherte Angabe falsch war; alter Wert bleibt im Protokoll. |
| **Beschluss** | Dokumentierte Entscheidung eines Gremiums mit Abstimmungsergebnis. |
| **Umlaufverfahren** | Beschlussfassung ohne Sitzung, schriftlich oder elektronisch. |
| **Gläubiger-ID** | Kennung des Vereins für SEPA-Lastschriften, vergeben von der Bundesbank. |
| **Mandatsreferenz** | Eindeutige Kennung eines SEPA-Mandats. |
| **Pre-Notification** | Vorabankündigung einer Lastschrift an den Zahler. |
| **Rücklastschrift** | Zurückgegebene Lastschrift (z. B. wegen Widerspruch oder fehlender Deckung). |
| **Zuwendungsbestätigung** | Steuerlich anerkannte Spendenquittung. |
| **Sollstellung** | Erzeugen der Beitragsforderungen für einen Zeitraum. |
| **Antragsbetreuer** | Vorstandsmitglied, das für einen Antrag verantwortlich ist. |
| **Befangenheit** | Persönliche Betroffenheit, die von der Abstimmung ausschließt. |
| **Freies Merkmal** | Vom Verein selbst definierte Zusatzangabe an einem Partner (z. B. „Kind in Klasse“), zeitabhängig wie alle Stammdaten. |
| **Gruppe** | Benannter Personenkreis (z. B. Helferpool), manuell mit Zugehörigkeit von–bis oder regelbasiert über einen Filter. |
| **Leistungsart** | Art einer Forderung, die kein Beitrag ist (Sponsoring, Anzeige, Standgebühr …). |
| **GiroCode** | QR-Code auf Rechnung oder Mahnung, mit dem Banking-Apps IBAN, Betrag und Verwendungszweck übernehmen. |
| **E-Rechnung** | Rechnung in strukturiertem Format (XRechnung, ZUGFeRD); die strukturierte Datei ist das Original. |
| **Projekt** | Auswertungsklammer für ein Vorhaben (Schulfest, Spendenaktion), unabhängig von der Sphäre. |
| **Haushaltsplan / Planansatz** | Beschlossene Planung der Einnahmen und Ausgaben eines Geschäftsjahres, je Kategorie oder Projekt. |
| **Auslagenantrag** | Antrag auf Erstattung vorgelegten Geldes, mit Belegen und Freigabe durch eine zweite Person. |
| **Ehrenamtspauschale** | Steuerfreier Betrag für nebenberufliche ehrenamtliche Tätigkeit nach § 3 Nr. 26a EStG (seit 2026: 960 € im Jahr). |
| **Kontenrahmen** | Verzeichnis der Buchungskonten, mit dem Steuerberatungen arbeiten (für Vereine z. B. SKR 42); derzeit nicht genutzt. |
| **Spendenvereinbarung / Dauerspende** | Regelmäßige Spende ohne Mitgliedschaft, mit Rhythmus und ggf. Lastschriftmandat. |
| **Dienst** | Helferaufgabe bei einer Veranstaltung mit Zeitfenster und Personenbedarf. |
| **Exportvorlage** | Gespeicherte Auswahl von Spalten, Sortierung und Format für einen wiederkehrenden Export. |
| **Vereins-Export / persönlicher Export** | Komplett-Export aller Daten eines Vereins bzw. einer Person in offenen Formaten („Takeout“), mit Datenwörterbuch. |
| **Wiederherstellungstest** | Probeweises Zurückspielen einer Sicherung, um zu beweisen, dass sie im Ernstfall funktioniert. |
| **Mindestbeitrag** | Untergrenze des frei wählbaren Mitgliedsbeitrags je Mitgliedsart, laut Beitragsordnung. |
| **Leistungsvereinbarung** | Vereinbarung über wiederkehrende Rechnungen, z. B. Sponsoringvertrag; Grundlage des Rechnungslaufs. |
| **Leitweg-ID** | Adressierung von E-Rechnungen an öffentliche Auftraggeber. |
| **Förderrichtlinie** | Vom Vorstand beschlossene Regeln, wer was bis zu welchem Betrag fördert und wer entscheidet. |
| **Kleinförderung** | Förderung bis zum Grenzbetrag der Förderrichtlinie, entschieden von einer berechtigten Person. |
| **Eröffnungssaldo** | Bestand je Geldkonto und Rücklage zum Start des Kassenbuchs. |
| **Auftragsverarbeitungsvertrag (AVV)** | Vertrag nach Art. 28 DSGVO zwischen Verein und einem externen Dienstleister, der Daten in seinem Auftrag verarbeitet (z. B. Cloud-Speicher, Postfach-Anbieter). |
| **Haftungserleichterung (§ 31a BGB)** | Ehrenamtliche Vorstandsmitglieder mit geringer Vergütung haften dem Verein nur bei Vorsatz und grober Fahrlässigkeit und können Freistellung von Ansprüchen Dritter verlangen (17.6). |
| **Leihvertrag** | Vertrag über die Überlassung von Vereinsinventar an Dritte, z. B. die Schule. |
| **Vereinsparameter** | Einstellung eines Vereins mit Gültigkeitszeit und Grundlage, z. B. Kündigungsfrist oder Kilometersatz (5.12). |
| **Plattform-Vorgabe** | Startwert eines Vereinsparameters, den die Software mitbringt; gilt, bis der Verein ihn bestätigt oder ändert. |
| **Funktionsschalter** | Vereinsparameter, der einen Teil des Systems ein- oder ausschaltet, z. B. Haushaltsplan oder Inventar. |
| **Regelwerk / Regelwerksfassung** | Satzung, Ordnung, Richtlinie oder Pflichttext des Vereins und seine einzelnen Fassungen mit Wortlaut, Beschluss und Gültigkeit (12.5). |
| **Formularfassung** | Eine unveränderliche Version eines Formulars mit Feldern, Texten und Bezug auf Regelwerksfassungen (12.5). |
| **Einrichtungs-Checkliste** | Die Entscheidungen, die ein Verein beim Einrichten treffen oder bestätigen muss (21.2). |
| **Fundus** | Name der Anwendung. |
| **Datenschutzvorfall** | Verletzung des Schutzes personenbezogener Daten (Verlust, unbefugter Zugriff, falsche Empfänger); Meldung binnen 72 Stunden, wenn ein Risiko besteht (17.8). |
| **Prüfkette** | Verkettung der Protokolleinträge über Prüfwerte, damit eine nachträgliche Änderung auffällt (5.3). |
| **Gesetzlicher Vertreter** | Person, die für eine minderjährige Person handelt, meist ein Elternteil (6.6, nicht gebaut). |
| **Posteingang** | Arbeitsliste aller eingegangenen Dokumente (E-Mail, Scan, Upload, Formular), die noch zu klassifizieren oder zu bearbeiten sind (11.6). |
| **Klassifizierung** | Zuordnung eines Dokuments zu Dokumentklasse, Bezügen und Merkmalen (11.7). |
| **Dokumentklasse** | Einordnung eines Dokuments (Rechnung, Quittung, Vertrag …), aus der Sichtbarkeit und Aufbewahrungsfrist folgen; bis v0.58 „Dokumentart“ (11.7). |
| **Klassifizierungsvorschlag** | Vom System vorgeschlagene Klassifizierung mit Sicherheitsangabe; wird immer von einem Menschen bestätigt (11.9). |
| **Ablageziel, Ablageplan** | Externer Speicher (z. B. Nextcloud) und die Vorlage für Ordner und Dateinamen, nach der dort abgelegt wird (18.5). |
| **Verfahrensdokumentation** | Beschreibung, wie steuerlich relevante Daten erfasst, verarbeitet, geschützt und aufbewahrt werden; von Finanzamt und Kassenprüfung verlangt (GoBD, 19.1). |
| **Software-Stückliste (SBOM)** | Maschinenlesbare Liste aller Softwarebestandteile mit Version, Lizenz und Prüfsumme, je Release erzeugt (19.1). |
| **Definition of Done** | Vereinbarte Bedingungen, wann eine Änderung als fertig gilt; schließt hier die Pflege der Dokumentationen ein (19.1). |
| **Betroffenenanfrage** | Anfrage einer Person zu ihren Datenschutzrechten (Auskunft, Löschung, Widerspruch usw.); eigener Vorgang mit Monatsfrist (17.3). |
| **Double-Opt-in** | Einwilligung per E-Mail, die erst gilt, wenn die Person einen Bestätigungslink angeklickt hat (11.2). |
| **Dauer-Vorabankündigung** | Einmalige Ankündigung künftiger Lastschriften mit gleichem Betrag und Termin; neu nur bei Änderung (8.3). |
| **Empfängerüberprüfung** | Abgleich von Name und IBAN durch die Bank vor einer Überweisung, seit Oktober 2025 (8.1). |
| **Verrechnungsbuchung** | Buchung ohne Geldfluss, z. B. für Aufwands- und Sachspenden; ihre Zeilen gleichen sich zu 0 aus (10.3). |
| **Schwellwertprüfung** | Dokumentierte Prüfung, ob eine Datenschutz-Folgenabschätzung nötig ist (17.7, 19.1). |
| **Beispielverein** | Anonymisierter Förderverein einer Schule, an dem das Konzept entwickelt wurde. Seine Entscheidungen sind Startwerte, keine Eigenschaften des Systems. |
| **Pflichtenkalender** | Mitgelieferte Liste der Abgabe- und Meldepflichten eines Vereins; übernommene Pflichten werden Wiedervorlagen (12.2). |
| **Einordnen** | Einem Dokument eine Hauptklasse geben und es je Klasse bis zum Ergebnis weiterverarbeiten (11.7, 11.8). |
| **Hauptklasse, weitere Klasse** | Ein Dokument hat eine Hauptklasse und beliebig viele weitere; für Rechte, Aufbewahrung und externe Ablage gilt die strengste (11.7). |
| **Ordnungsklasse** | Dokumentklasse, die nur als Schlagwort dient (11.7). |
| **Partnerrolle** | Beziehung eines Partners zu Schule oder Verein mit von–bis, z. B. Lehrer/in; Organisation, Mitglied und Vorstand werden abgeleitet (5.2). |
| **Nachkontrolle** | Liste und Meldung der Vorgänge, die bei ausgeschalteter Freigabe ohne zweite Person ausgeführt wurden (4.2, I64). |
| **Wiedervorlage** | Erinnerung mit Datum an einem Partner, Antrag, Beschluss oder einer anderen Akte (6.4). |

---
