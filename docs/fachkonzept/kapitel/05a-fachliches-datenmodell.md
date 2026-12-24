## 5. Fachliches Datenmodell

> **Kurzfassung 5.1 bis 5.3** (zum Einlesen; verbindlich ist der Text darunter)
> - Grundsätze G1 bis G13: Anker und Zustand getrennt, Gültigkeit je Merkmalsgruppe, Beziehungen zeitabhängig, Intervalle halboffen [ab, bis), Ereignisse unveränderlich mit Momentaufnahme, Kataloge sind Stammdaten, zeitliche Referenzintegrität, Status und Salden abgeleitet, Kontext an jeder Änderung, eine Installation je Verein, lückenloses Protokoll, Vereinsspezifisches ist Einstellung.
> - 5.2 kennt sechs Objektarten: Anker (A), Zustand (Z), Beziehung (B), Ereignis (E), Dokument (D), Katalog (K).
> - 5.3: Kerninvariante „keine Überschneidung je Anker“. Drei Grundoperationen: fortschreiben, korrigieren, beenden. Abfragen laufen zu einem Stichtag.
> - Das Änderungsprotokoll schreibt die Datenbank selbst, mit vollständigen alten und neuen Werten, Kontext (wer, Änderungsart, Quelle, Kommentar) und Prüfkette.

Dieses Kapitel ist bewusst das ausführlichste. Ein sauberes Datenmodell ist die Stelle, an der spätere Fehler am teuersten sind: Ein falscher Bildschirm ist in einer Stunde geändert, ein falsch geschnittenes Datenmodell mit zehn Jahren Historie praktisch nicht mehr. Das Modell ist fachlich beschrieben (Begriffe, Bedeutungen, Regeln), nicht als Datenbankschema.

### 5.1 Modellierungsgrundsätze

Diese dreizehn Grundsätze gelten für das ganze Modell. Jeder ist mit seiner Begründung aufgeführt, damit man später bei neuen Anforderungen gleich entscheiden kann.

**G1 – Identität und Zustand werden getrennt.**
Jedes Stammdatenobjekt besteht aus einem **Anker** (der dauerhaften Identität: „diese Person“, „diese Mitgliedschaft“) und beliebig vielen **Zuständen** (Versionen mit Zeitangaben: „Name ab dann“, „Adresse ab dann“). Der Anker hat eine fachlich bedeutungslose, nie wiederverwendete Kennung und trägt selbst keine änderbaren Merkmale.
*Warum:* Alles, was auf eine Person verweist (Zahlung, Antrag, Stimme), soll auf „die Person“ zeigen, nicht auf „die Person, wie sie im März 2025 hieß“. Sonst zerbrechen Verweise bei jeder Namensänderung.

**G2 – Zustände werden in Merkmalsgruppen geschnitten, nicht pro Objekt.**
Eine Person hat nicht *einen* Zustand mit allen Feldern, sondern getrennte zeitliche Reihen: Name, Geburtsdaten, Anschrift, E-Mail, Bankverbindung usw. Merkmale kommen in dieselbe Gruppe, wenn sie sich fachlich **gemeinsam** ändern (Straße, PLZ und Ort ändern sich gemeinsam bei einem Umzug; der Name nicht).
*Warum:* Würde man alles in einen Zustand packen, erzeugt jede Telefonnummernänderung eine komplette neue Personenversion. Die Historie wird unlesbar („Was hat sich hier eigentlich geändert?“) und Überschneidungsregeln werden unnötig kompliziert.

**G3 – Beziehungen sind eigene, zeitabhängige Objekte.**
„Person A ist Mitglied“, „Person B ist Kassenwartin“, „Person C ist Ansprechpartnerin der Firma D“, „Kind E gehört zur Familienmitgliedschaft von F“ sind keine Merkmale einer Person, sondern eigene Objekte mit eigener Gültigkeit.
*Warum:* Diese Beziehungen beginnen und enden unabhängig von den beteiligten Personen und brauchen ihre eigene Geschichte.

**G4 – Eine fachliche Zeitachse mit klaren Regeln.**
- *Gültigkeit* wird **tagesgenau** geführt: „gültig ab 01.03.2026“. Vereinsrecht, Beiträge und Satzung denken in Tagen, nicht in Uhrzeiten.
- Als **halboffenes Intervall**: „ab“ ist inklusive, „bis“ ist exklusiv. Ein Zustand „ab 01.01. bis 01.03.“ gilt bis einschließlich 28./29.02. Der Nachfolger beginnt genau am „bis“ des Vorgängers. *Warum:* So entstehen nie Ein-Tages-Lücken oder Doppelungen durch die Frage „ist der 28.02. noch drin?“. In der Oberfläche wird natürlich „bis 28.02.“ angezeigt.
- „Offen“ (unbegrenzt) ist ein eigener Wert, nicht ein fiktives Datum wie 31.12.9999.
- Der **Zeitpunkt einer Änderung** ist keine fachliche Zeitachse, sondern steht sekundengenau im Änderungsprotokoll (G12).

**G5 – Ereignisse sind unveränderlich.**
Zahlungen, Lastschriftpositionen, Stimmen, versandte Nachrichten, Statuswechsel sind Ereignisse: einmal geschrieben, nie geändert, nie gelöscht (Ausnahme DSGVO, Kapitel 17). Fehler werden durch ein Gegenereignis behoben (Storno, Korrektur, Gutschrift).

**G6 – Ereignisse halten fest, womit sie gerechnet haben (Momentaufnahme).**
Eine Lastschriftposition verweist auf die Person (Anker) **und** speichert die tatsächlich verwendete IBAN, den Kontoinhaber und die Mandatsreferenz. Ein versandter Brief speichert die tatsächlich verwendete Anschrift.
*Warum:* Theoretisch könnte man das über Gültigkeitszeit und Änderungsprotokoll rekonstruieren. Aber bei Geld und Rechtsverkehr soll die Antwort auf „Wohin ging das?“ nicht von einer korrekten Rekonstruktion abhängen, sondern direkt dastehen. Das ist bewusste, kontrollierte Redundanz.

**G7 – Kataloge sind selbst Stammdaten.**
Mitgliedsarten, Beitragsarten, Beitragssätze, Antragsarten, Mehrheitsregeln, Kündigungsfristen, Aufbewahrungsfristen sind keine festen Listen im Programm, sondern Daten mit Gültigkeit. Einzelwerte wie Fristen, Beträge und Schalter sind Vereinsparameter (5.12, G13).
*Warum:* Die Beitragsordnung ändert sich. Ein Beitragslauf für 2025 muss auch 2028 noch mit den Sätzen von 2025 nachgerechnet werden können.

**G8 – Zeitliche Referenzintegrität.**
Ein Verweis ist nur gültig, wenn das Ziel zur selben Zeit existiert. Beispiele: Eine Mitgliedschaft darf nicht vor der Gültigkeit der Person beginnen; ein Amt nicht ohne gültige Gremienzugehörigkeit; eine Beitragsvereinbarung nicht außerhalb der Mitgliedschaft liegen; ein Mandat nicht ohne gültige Bankverbindung genutzt werden.

**G9 – Status wird abgeleitet, nicht gespeichert, wenn er aus Daten folgt.**
„Ist aktives Mitglied am Stichtag X“ ergibt sich aus der Mitgliedschaft und ihrem Statusverlauf. Es gibt kein zusätzliches Feld „aktiv ja/nein“ an der Person, das man vergessen kann zu pflegen.
*Ausnahme:* Arbeitsstatus von Vorgängen (Antrag „in Beratung“) wird als Ereignisfolge geführt, der aktuelle Status ist das letzte Ereignis.

**G10 – Jede Änderung trägt Kontext.**
Jede Änderung trägt (im Änderungsprotokoll): wer, wann, Änderungsart (Fortschreibung/Korrektur/Ersterfassung/Import/Zusammenführung), Quelle (Portal, Verwaltung, Import, Formular), Kommentar (bei Korrektur und starker Rückwirkung Pflicht) und optional einen Bezug (z. B. Beschluss, eingegangener Brief, Portal-Änderungsantrag).

**G11 – Eine Installation, ein Verein.**
Eine Installation enthält die Daten genau eines Vereins. Weitere Vereine betreiben eigene Installationen (5.11). Bis v0.11 war das Modell mandantenfähig.
*Warum:* Der Verein betreibt Fundus selbst, durch ein Vorstandsmitglied. Mit nur einem Verein je Installation sind Trennung, Rechte, Sicherung, Wiederherstellung und Haftung deutlich einfacher, und niemand wird für einen fremden Verein zum Auftragsverarbeiter.

**G12 – Jede Änderung an Stammdaten wird lückenlos protokolliert.**
Jedes Anlegen, Ändern, Beenden und Anonymisieren eines Ankers, Zustands, einer Beziehung oder eines Katalogeintrags erzeugt einen unveränderlichen Eintrag im Änderungsprotokoll, mit vollständigem altem und neuem Wert. Das Protokoll wird von der Datenbank selbst geschrieben (5.3).
*Warum:* Es ersetzt die frühere zweite Zeitachse (3.9). Das funktioniert nur, wenn es ausnahmslos jede Änderung enthält, auch solche, die an der Anwendung vorbei geschehen.

**G13 – Vereinsspezifisches ist Einstellung, nicht Programm.**
Was Satzung, Ordnungen oder Beschlüsse eines Vereins regeln, ist ein Vereinsparameter oder Katalogeintrag mit Gültigkeitszeit und Grundlage (5.12). Das Programm kennt nur die Regel, wie ein Wert wirkt, nicht den Wert selbst.
*Warum:* Solche Werte ändern sich mit der Zeit (Satzungsänderung, neuer Mindestbeitrag, neue Förderrichtlinie). Und die Anwendung soll auch anderen Fördervereinen dienen, ohne dass dafür programmiert werden muss.

### 5.2 Objektarten im Überblick

Das Modell kennt sechs Arten von Objekten. Jede Entität im Katalog (5.4) ist genau einer Art zugeordnet.

| Art | Kürzel | Zeitverhalten | Änderbar? | Beispiele |
|---|---|---|---|---|
| **Anker** | A | Existenz-Zeitraum (Gültigkeit) | Nur Ende der Existenz | Person, Mitgliedschaft, Mandat, Gremium |
| **Zustand** (Merkmalsgruppe) | Z | Gültigkeitszeit | Fortschreiben oder korrigieren; jede Änderung im Protokoll | Personenname, Anschrift, Bankverbindungsdaten |
| **Beziehung** | B | Gültigkeitszeit | Fortschreiben oder korrigieren; jede Änderung im Protokoll | Amtsbesetzung, Familienzugehörigkeit, Ansprechpartner |
| **Ereignis** | E | Zeitpunkt (fachlich) + Entstehungszeitpunkt | Nein, nur Gegenereignis | Zahlung, Stimme, Nachricht, Statuswechsel |
| **Dokument** | D | versioniert, jede Version unveränderlich | Nein, nur neue Version | Protokoll, Bescheid, Scan des Mandats |
| **Katalog** | K | Gültigkeitszeit (wie Zustand) | wie Zustand | Mitgliedsart, Beitragssatz, Antragsart |

**Partnerrollen.** Ein Partner kann mehrere **Rollen** zugleich haben. Drei Rollen sind **abgeleitet** und werden nie gepflegt: *Organisation* (Partnertyp), *Mitglied* (Mitgliedschaft am Stichtag), *Vorstand* (Amt im Gremium Vorstand). Alle anderen Rollen stehen in einem vom Verein erweiterbaren **Katalog** (vorgegeben: Lehrer/in, Schüler/in) und gelten je Partner mit **von–bis** (Zeitreihe, halboffen wie alle Gültigkeiten). Eine Rolle hat „gilt für“ Personen, Organisationen oder beide; Familien haben keine gepflegten Rollen. Gelesen wird zum Stichtag über die zentrale Abfragefunktion `partner_rollen_am` (E-53). Rechte: sehen mit „Mitgliederliste sehen“, Katalog pflegen mit „Freie Merkmale und Gruppen definieren“, Rolle geben oder beenden mit „Mitglied anlegen und ändern“. Oberfläche: Partneransicht Zeile „Rollen“, Spalte „Rollen“ in Partner- und Mitgliederliste (Filter, Export), Mitglieder › Zahnrad › Partnerrollen.

### 5.3 Der zeitabhängige Zustand und das Änderungsprotokoll

Jeder Zustand und jede Beziehung hat dieselben Verwaltungsmerkmale. Sie werden hier einmal definiert und im Katalog nicht wiederholt.

| Merkmal | Bedeutung | Wer setzt es |
|---|---|---|
| Anker-Verweis | Zu welchem Objekt gehört der Zustand  | System |
| Gültig ab | Erster Tag, an dem das in der Wirklichkeit galt | Benutzer (Vorschlag: heute) |
| Gültig bis (exklusiv) | Erster Tag, an dem es nicht mehr galt; oder offen | System beim Fortschreiben, Benutzer bei befristeten Angaben |
| Angelegt / zuletzt geändert | Zeitpunkt und Person; nur zur Anzeige, abgeleitet aus dem Änderungsprotokoll | System |

Änderungsart, Quelle, Kommentar und Bezug einer Änderung stehen im **Änderungsprotokoll**, nicht am Zustand.

**Kerninvariante** (die wichtigste Regel des ganzen Modells):
> Für einen Anker und eine Merkmalsgruppe überschneiden sich keine zwei Zustände in ihrer Gültigkeit.

Anders gesagt: Auf jede Frage „Was galt am Tag X?“ gibt es höchstens eine Antwort. Pflichtgruppen (z. B. Name) haben zusätzlich *genau* eine Antwort über die ganze Existenz des Ankers.

**Die drei Grundoperationen** (alles andere setzt sich daraus zusammen):

1. **Fortschreiben ab Datum D**: Der Zustand, der D überdeckt, endet bei D („gültig bis“ = D); ein neuer Zustand mit dem neuen Inhalt beginnt bei D. Liegen nach D bereits zukünftige Zustände, fragt das System, ob diese erhalten bleiben oder ersetzt werden sollen.

   Die Frage „erhalten oder ersetzen“ stellt nur ein Dialog, der den Wert ab einem Datum bearbeitet („Ändern ab …“, auch Gruppenrolle und freies Merkmal). Abläufe ohne diese Frage entscheiden selbst und brechen nie mit der Frage ab:
   - **Statuswechsel und Kontowechsel eines SEPA-Mandats** (sperren, entsperren, widerrufen, Kontowechsel; auch aus Rücklastschrift, Kontoauszug-Übernahme und Kündigung): Spätere Zustände bleiben; die Änderung zieht in ihnen mit, solange sie dieselbe Ausgangslage haben (Status aus dem erlaubten Ausgangsstatus bzw. dasselbe Konto). Ein späterer Widerruf oder ein Wechsel zu einem dritten Konto bleibt stehen; die Änderung endet dort. *Beispiel:* Kündigung zum 31.12., Mandat ab 01.01. widerrufen; Rücklastschrift am 09.12.: gesperrt vom 09.12. bis 31.12., ab 01.01. widerrufen.
   - **Bankverbindung des Vereins** (auch Umsetzung durch die zweite Person): wie beim Mandat.
   - **Widerruf einer Einwilligung, Widerspruch über den Abmeldelink:** gilt dauerhaft, spätere Einwilligungen entfallen (ersetzen).
   - **Mehrere Einträge auf einmal** (Massenänderung, Sammelaktionen, Inventar „mehrere überlassen“), **Verarbeitungssperre, gespeicherte Filter, Einrichtungsassistent:** spätere Einträge bleiben (erhalten).

   Kommt die Rückfrage trotzdem in der Oberfläche an, verweist die Meldung nicht auf ein Formularfeld, sondern auf „Ändern ab …“ am Eintrag selbst.

2. **Korrigieren**: Inhalt oder Gültigkeit eines Zustands werden berichtigt („Der Umzug war gar nicht am 01.03., sondern am 15.03.“). Der alte Wert steht im Protokoll; Kommentar ist Pflicht.
3. **Beenden ab Datum D**: Wie Fortschreiben, aber ohne Nachfolger (z. B. Telefonnummer entfällt). Für Pflichtgruppen nicht erlaubt, solange der Anker existiert.

**Zukünftige Zustände** sind ausdrücklich erlaubt (geplante Beitragserhöhung, angekündigter Umzug, Kündigung zum Jahresende). Sie sind normale Zustände mit „gültig ab“ in der Zukunft.

**Stichtagsabfrage** (eine Zeitachse):

| Abkürzung | Stichtag | Bedeutung | Typische Nutzung |
|---|---|---|---|
| *aktuell* | heute | Was gilt heute | Normale Arbeit |
| *historisch* | Tag X in der Vergangenheit | Was galt am Tag X (nach heutigem Stand der Daten) | Statistik, Stimmrecht |
| *geplant* | Tag in der Zukunft | Was wird gelten | Beitragsvorschau |
| *Prüfansicht* | Zeitpunkt Y | Wie sah dieser Datensatz am Zeitpunkt Y im System aus (rekonstruiert aus dem Protokoll) | Prüfungen, Beschwerden, Fehlersuche; nur für berechtigte Rollen. **Nicht gebaut (Stand 22.12.2026):** Die einzelnen Einträge zeigt das Änderungsprotokoll |

**Das Änderungsprotokoll im Detail**

Jeder Eintrag enthält:

| Merkmal | Bedeutung |
|---|---|
| Zeitpunkt | sekundengenau, von der Datenbank gesetzt |
| Objektart, Anker, Zustand | worauf sich die Änderung bezieht |
| Operation | angelegt, geändert, beendet, anonymisiert |
| Alter Wert, neuer Wert | **vollständig**, einschließlich Gültigkeit ab/bis |
| Vorgang | fasst alle Einträge einer fachlichen Aktion zusammen (z. B. „Umzug erfassen“ ändert zwei Zustände) |
| Person, Änderungsart, Quelle, Kommentar, Bezug | Kontext der Änderung (G10). Fehlt er (z. B. bei technischer Wartung), wird der Eintrag als „technisch“ gekennzeichnet und erscheint auf einer Prüfliste. |

Eigenschaften:
- **Von der Datenbank geschrieben**, nicht vom Programmcode. Die Anwendung übergibt nur den Kontext (Person, Änderungsart, Kommentar) zu jedem Vorgang.
- **Nur anhängen**: In der Anwendung werden Einträge nie geändert oder gelöscht, auch nicht von Administratoren. Ausnahme: DSGVO-Anonymisierung (17.4), die selbst wieder protokolliert wird.
- **Prüfkette**: Die Einträge sind verkettet; jeder Eintrag enthält einen Prüfwert seines Vorgängers. Regelmäßig (Betriebseinstellung, Vorgabe: einmal täglich) geht der aktuelle Prüfwert an eine Stelle außerhalb der alleinigen Kontrolle des Betreibers, z. B. per E-Mail an zwei Vorstandsmitglieder (Empfänger einstellbar). Wird später ein Eintrag geändert oder gelöscht, passt die Kette nicht mehr. Eine Prüffunktion zeigt das an, auch für Kassenprüfer. Eine Anonymisierung nach 17.4 ersetzt Inhalte, erhält aber die Kette.
- **Lesen** nur für berechtigte Rollen (Vorstand, Datenschutz, Kassenprüfung für Finanzstammdaten).
- **Umfang**: alle Anker, Zustände, Beziehungen und Kataloge. Ereignisse brauchen keinen eigenen Protokolleintrag für Änderungen, weil sie nie geändert werden; ihre Entstehung wird trotzdem protokolliert.
- **Wer und wann sichtbar:** Wo ein Objekt keine eigene Spalte für Bearbeiter oder Zeitpunkt hat, zeigt die Oberfläche diese Angaben aus dem Änderungsprotokoll an, als Hinweis (i) „X von Person am Tag“. Protokollangaben sieht nur, wer das Recht „Änderungsprotokoll sehen“ hat; die Spalten `angelegt_am` bleiben bestehen.

