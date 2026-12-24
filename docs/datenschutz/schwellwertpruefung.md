# Schwellwertprüfung: Ist eine Datenschutz-Folgenabschätzung nötig? (Art. 35 DSGVO)

Die Prüfung wird bei jeder Änderung wiederholt, die **neue Datenarten, Empfänger oder Verfahren** einführt (Fachkonzept 17.7, 19.1). Jede Fassung gehört zu einer Softwareversion (Git-Historie dieser Datei).

> Keine Rechtsberatung. Das Ergebnis muss der Verein (Vorstand, ggf. Datenschutz) bestätigen.

## Fassung 3 – alle gebauten Bereiche (22.12.2026)

Diese Fassung bewertet Fundus als Ganzes und gilt an Stelle der Fassungen 1 und 2. Diese bleiben als Verlauf stehen.

**Was wird verarbeitet?** Alle Bausteine V-01 bis V-13 des [Verarbeitungsverzeichnisses](../vvt/README.md). Seit Fassung 2 kamen dazu:

- **Mitgliedschaft** mit Status, Kündigung und Ausschluss (V-03), Partnerrollen wie „Schüler/in“, freie Merkmale und Einwilligungen
- **Bankdaten:** Bankverbindungen, SEPA-Mandate, Beitragslauf, Lastschrift, Mahnung (V-04), Bankabruf bei der Hausbank (V-02)
- **Spenden** und Zuwendungsbestätigungen (V-05), **Förderanträge** (V-06)
- **Post und Dokumente** mit Texterkennung und, wenn eingeschaltet, KI-Vorschlägen (V-07)
- **Abstimmungen, Versammlungen, Veranstaltungen** (V-09 bis V-11)
- **Mitgliederportal und öffentliche Formulare**, also Zugriff über das Internet (V-12)

| Kriterium | Zutreffend? | Begründung |
|---|---|---|
| Bewertung oder Scoring, Profiling | nein | Fundus bewertet keine Personen. Statistiken enthalten nur Summen; die Dublettensuche vergleicht nur Stammdaten |
| Automatisierte Entscheidung mit Rechtswirkung | nein | Aufnahme, Mahnung, Ausschluss, Förderung und Löschung löst immer ein Mensch aus. KI und Texterkennung schlagen nur Felder vor |
| Systematische Überwachung | nein | Anmelde-, Zugriffs- und Änderungsprotokoll dienen Sicherheit und Nachweis, mit Fristen; keine Auswertung des Verhaltens von Mitgliedern |
| Besondere Kategorien (Art. 9), strafrechtliche oder höchst persönliche Daten | teilweise | Keine besonderen Kategorien vorgesehen; Freitexte und Anlagen von Förderanträgen können sie im Einzelfall enthalten, das Formular rät davon ab. Bankdaten sind keine besondere Kategorie, aber vertraulich |
| Umfangreiche Verarbeitung | eher nein | rund 1.000 Personen eines örtlichen Vereins, übliche Vereinsdaten, keine überregionale Verarbeitung *[vom Verein zu bestätigen]* |
| Zusammenführen von Datensätzen | nein | Dubletten führt ein Mensch zusammen, nur innerhalb des Vereins; keine Daten aus fremden Quellen außer Kontoumsätzen des eigenen Kontos |
| Daten schutzbedürftiger Personen (z. B. Kinder) | teilweise | Mitglied wird in der Vorgabe nur, wer 18 ist (Vereinsparameter „Mindestalter“). Schülerinnen und Schüler können aber als Partner mit Rolle stehen, etwa als Empfänger einer Förderung oder Helfer. Eine Zustimmung gesetzlicher Vertreter und Familienmitgliedschaften sind nicht gebaut; senkt der Verein das Mindestalter, muss er sie auf Papier einholen und diese Prüfung wiederholen |
| Innovative Technologie | teilweise | Bildmodell und Texterkennung für Schriftstücke, in der Vorgabe aus. Mit „Mistral“ gehen **ungeschwärzte Seitenbilder** an einen Auftragsverarbeiter in der EU (E-41 bis E-43), auch mit IBAN und Unterschrift. Begrenzt durch: je Schriftstück eine Anfrage, kein Training, ein Mensch prüft jeden Vorschlag, abschaltbar, lokaler Betrieb möglich |
| Verarbeitung hindert an der Ausübung eines Rechts | nein | |

**Ergebnis:** Kein Kriterium ist voll erfüllt, drei sind teilweise berührt (besondere Kategorien im Einzelfall, schutzbedürftige Personen, innovative Technologie). Die Faustregel „ab zwei erfüllten Kriterien in der Regel eine Folgenabschätzung“ (WP 248) greift knapp nicht. **Vorläufige Einschätzung:** keine Folgenabschätzung erforderlich, solange KI-Vorschläge geprüft werden und Kinder nicht regelmäßig erfasst werden. *[vom Verein zu bestätigen]*

**Was das Risiko senkt:** Rechte je Rolle, Zweitfaktor in der Verwaltung, verschlüsselte IBAN, Änderungsprotokoll mit Prüfkette, Verarbeitungssperre (Art. 18), Löschliste, Portal nur mit eigenen Daten (siehe [toms.md](../vvt/toms.md)).

**Offener Punkt:** Kopien verschickter Nachrichten löscht Fundus noch nicht (V-07).

**Neu zu prüfen, wenn** eines davon eintritt:

- Der Verein nimmt Minderjährige als Mitglieder auf oder erfasst Schülerinnen und Schüler in größerer Zahl.
- Ein anderer KI-Dienst, ein Anbieter außerhalb der EU oder eine Verarbeitung ohne menschliche Prüfung kommt dazu.
- Nachweise mit Gesundheitsdaten (etwa für Ermäßigungen) werden gespeichert.
- Mehrere Vereine nutzen dieselbe Installation.

## Fassung 2 – Partner-Stammdaten (abgelöst durch Fassung 3)

**Was kommt dazu?** Stammdaten von Partnern: Name, Geburts- und Sterbedatum, Anschriften, E-Mail-Adressen, Telefonnummern von Mitgliedern und Organisationen, mit Verlauf (siehe [VVT-Baustein V-03](../vvt/README.md)). Noch keine Bankverbindungen, keine Einwilligungen, keine Mitgliedschaften.

| Kriterium | Zutreffend? | Begründung |
|---|---|---|
| Bewertung oder Scoring, Profiling | nein | keine |
| Automatisierte Entscheidung mit Rechtswirkung | nein | keine |
| Systematische Überwachung | nein | |
| Besondere Kategorien (Art. 9) oder strafrechtliche Daten | nein | Geburtsdatum und Sterbedatum sind keine besonderen Kategorien |
| Umfangreiche Verarbeitung | eher nein | rund 1.000 Personen eines Vereins, übliche Stammdaten; im Vergleich zu den Beispielen der DSK nicht umfangreich *[vom Verein zu bestätigen]* |
| Zusammenführen von Datensätzen | nein | Zusammenführung von Dubletten folgt später, nur innerhalb des Vereins |
| Daten schutzbedürftiger Personen (z. B. Kinder) | möglich | Minderjährige können als Partner erfasst werden; Regeln dazu (6.6, gesetzliche Vertreter) folgen mit der Mitgliedschaft. Erneut prüfen, sobald Familienmitgliedschaften gebaut sind |
| Innovative Technologie | nein | |
| Verarbeitung hindert an der Ausübung eines Rechts | nein | |

**Ergebnis:** höchstens ein Kriterium möglicherweise erfüllt; keine Folgenabschätzung erforderlich. Neu prüfen mit Mitgliedschaft (Minderjährige), Bankverbindungen und Lastschrift.

**Nachtrag Adressprüfung (Fachkonzept 18.7):** Anschriften werden mit einem eigenen Adressverzeichnis aus OpenStreetMap in der Fundus-Datenbank verglichen (seit 30.11.2026, E-55; vorher selbst betriebener Photon). Keine neuen Datenarten, kein Empfänger außerhalb des Vereinsnetzes, keine automatische Änderung (nur Vorschläge, ein Mensch entscheidet). Kein Kriterium kommt dazu; das Ergebnis bleibt.

## Fassung 1 – Grundgerüst (Version 0.1, abgelöst durch Fassung 3)

**Was verarbeitet Fundus in dieser Version?** Nur Anmeldedaten von Verwaltungskonten (siehe [VVT-Baustein V-01](../vvt/README.md)). Noch keine Mitglieder-, Bank- oder Gesundheitsdaten.

### Kriterien (Liste der Datenschutzkonferenz und WP 248 der Art.-29-Gruppe)

| Kriterium | Zutreffend? | Begründung |
|---|---|---|
| Bewertung oder Scoring, Profiling | nein | keine |
| Automatisierte Entscheidung mit Rechtswirkung | nein | keine |
| Systematische Überwachung | nein | nur Anmeldeprotokoll zur Sicherheit |
| Besondere Kategorien (Art. 9) oder strafrechtliche Daten | nein | |
| Umfangreiche Verarbeitung | nein | wenige Verwaltungskonten |
| Zusammenführen von Datensätzen | nein | |
| Daten schutzbedürftiger Personen (z. B. Kinder) | nein | in dieser Version nicht |
| Innovative Technologie | nein | |
| Verarbeitung hindert an der Ausübung eines Rechts | nein | |

**Ergebnis:** Keine Folgenabschätzung erforderlich.

## Ergänzungen zu KI und Texterkennung

Sie gelten weiter und sind in Fassung 3 berücksichtigt.

### Lokales Sprachmodell für die Aufnahme (21.11.2026)

Die KI-Vorbelegung der Aufnahme (VVT V-07, Fachkonzept 11.9) nutzt ein Sprachmodell **auf dem eigenen Server** ohne Verbindung nach außen. Einschätzung zu den Kriterien, die sich dadurch ändern könnten: kein neuer Empfänger; keine neuen Datenarten (die Angaben stehen ohnehin auf der Beitrittserklärung und kommen in die Stammdaten); „innovative Technologie“ ist berührt, aber ohne Entscheidung über Personen: Ein Mensch prüft jeden Vorschlag, gespeichert wird nur, was er bestätigt, und der Vorschlag wird danach geleert. Die Funktion ist abschaltbar und beim Start aus. **Einschätzung:** Das Ergebnis „keine Folgenabschätzung“ bleibt; der Verein bestätigt das beim Einschalten des Vereinsparameters. Ein externer Dienst (E-15) bleibt eine eigene Neubewertung.

**Ergänzung 22.11.2026: Mistral OCR (E-41).** Wählt der Verein die Texterkennung „Mistral OCR (EU-Dienst)“, wird **Mistral AI** neuer Empfänger: Jede Seite einer Beitrittserklärung geht einzeln und ungeschwärzt (Name, Anschrift, Geburtsdatum, **IBAN**, Unterschrift) an den Dienst. Einschätzung: Der Dienst ist Auftragsverarbeiter mit Sitz und Verarbeitung in der EU und AV-Vertrag, ohne Training und ohne Speicherung über die Anfrage hinaus; es geht nur die eine Seite hinaus, nie ein Datenbestand; jeder Vorschlag wird von einem Menschen geprüft. Das Kriterium „innovative Technologie“ und „Bankdaten von rund 1.000 Personen“ sind berührt, aber ohne Profilbildung und ohne automatisierte Entscheidung. **Vorläufige Einschätzung:** keine Folgenabschätzung erforderlich, **aber** der Verein bestätigt dokumentiert, bevor er den Parameter umstellt: AV-Vertrag geschlossen, VVT ergänzt, Schlüssel nur in der `.env`. Ohne diese Bestätigung bleibt der Parameter auf „lokal“. Die Anrede aus dem Vornamen läuft nur lokal und ändert nichts an der Bewertung.

**Ergänzung 23.11.2026: Mistral für alle Dokumente (E-42).** Der Schalter heißt „KI-Dienst für Dokumente“ und gilt nun auch für Rechnungen, Quittungen und den Posteingang; Mistral liest dann Seiten **und** Felder (der gelesene Text geht an das Mistral-Sprachmodell), auch die Anrede. Neu betroffen sind Zahlungsempfänger auf Belegen (meist Firmen, bei Auslagen auch Mitglieder mit Name und IBAN) und beliebige Schriftstücke im Posteingang. Einschätzung wie oben: Auftragsverarbeiter in der EU, je Seite bzw. je Dokument eine Anfrage, kein Datenbestand, ein Mensch prüft jeden Vorschlag, keine Profilbildung. **Vorläufige Einschätzung:** weiterhin keine Folgenabschätzung; der Verein ergänzt seine dokumentierte Bestätigung um Belege und Posteingang, bevor er Mistral einstellt.

**Ergänzung 23.11.2026: Eingang in einem Aufruf (E-43).** Mit Mistral liest ein Bildmodell die Seitenbilder des Posteingangs in Paketen (Vorgabe 8 Seiten) und liefert Teilung, Art, Titel und Felder in einem Aufruf; Mistral OCR entfällt. Neu ist nicht der Empfänger, sondern der Umfang je Anfrage: mehrere Seiten auf einmal statt einer. Die Antwort je Schriftstück bleibt 90 Tage auf dem eigenen Server (`ki_lesung`), die Vorschläge stehen unverschlüsselt, weil dieselben Angaben ohnehin unverschlüsselt als Scan vorliegen; keine neue Datenart, kein neuer Zweck. **Einschätzung:** unverändert keine Folgenabschätzung; die Bestätigung des Vereins aus E-42 deckt das ab.
