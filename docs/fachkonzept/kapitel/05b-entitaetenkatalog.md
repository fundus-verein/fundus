### 5.4 Entitätenkatalog

> **Kurzfassung 5.4** (zum Einlesen; verbindlich ist der Text darunter)
> - Vollständiger Entitätenkatalog in Tabellen, je Bereich mit Art (A/Z/B/E/D/K) und Merkmalen. Nur den Abschnitt lesen, den die Aufgabe betrifft.
> - Abschnitte: 5.4.0 Verein und Installation, 5.4.1 Partner (gemeinsamer Anker für Personen und Organisationen, Anschrift, E-Mail, Bankverbindung als eigene Anker), 5.4.2 Mitgliedschaft, 5.4.3 Beiträge und Mitgliedskonto, 5.4.4 SEPA, 5.4.5 Spenden, 5.4.6 Gremien, Beschlüsse, Regelwerke und Formulare, 5.4.7 Anträge, 5.4.8 Kommunikation, 5.4.9 Versammlungen, 5.4.10 Querschnitt, 5.4.11 Kassenbuch und Belege, 5.4.12 Veranstaltungen, 5.4.13 Dokumente und Posteingang.
> - Merksätze: Das Mitgliedskonto ist eine Sicht und kein eigener Bestand. Einen eigenen „Zahlungseingang“ gibt es nicht, er ist Kontoumsatz plus Buchungszeile im Kassenbuch.

Gegliedert nach fachlichen Bereichen. Spalte „Art“ nach 5.2. Pflichtmerkmale sind mit * gekennzeichnet. Verwaltungsmerkmale aus 5.3 sind weggelassen.

**Nicht gebaut (Stand 22.12.2026).** Diese Entitäten sind Zielbild und haben keine Tabelle: Vereinsstatus mit Auflösung, Partnerbeziehung (und damit gesetzlicher Vertreter), Familienzugehörigkeit, Ermäßigungsnachweis, Fördertopf (es gibt nur den Parameter `foerderung.jahresvolumen`), Kontenzuordnung, Prüfvermerk. **Anders gelöst:** Klärungsfälle sind Arbeitslisten, die aus den Daten abgeleitet werden, keine gespeicherten Einträge. Änderungsanträge aus dem Portal gibt es für Bankverbindung und Name, nicht allgemein. Die Antragsart hat nur eine Bezeichnung; Formular, Pflichtanlagen und Höchstbetrag je Antragsart fehlen. Steuerliche Grenzwerte sind Vereinsparameter (`kassenbuch.grenze_*`), ein eigener Plattformkatalog existiert nicht.

#### 5.4.0 Bereich Verein und Installation

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Vereinsstammdaten** | Z | Vereinsname*, Sitz, Registergericht, Vereinsregisternummer, Anschrift | zeitabhängig: Umbenennung, Sitzverlegung; genau ein Verein je Installation (G11) |
| **Erscheinungsbild** | Z | Logo* (Originaldatei, möglichst als Vektorgrafik), Varianten (farbig, einfarbig für Druck und Fax, klein für E-Mail-Kopf und Browser-Symbol), Alternativtext*, Briefbogen (Kopf- und Fußzeile mit Bankverbindung, Register, Vorstand), Absenderzeile für das Brieffenster, Akzentfarbe, Schriftgröße des Brieftextes | zeitabhängig mit „gilt ab“, z. B. neues Logo ab 01.08.; Vorlagen ziehen das Erscheinungsbild, das am Erstellungstag gilt. Erzeugte Dokumente und Nachrichten behalten es als Teil ihres Inhalts (G6) |
| **Vereinsstatus** | Z | Status* (in Einrichtung, aktiv, in Auflösung, beendet) | Beendet = nur noch Lesezugriff bis Ablauf der Aufbewahrungsfristen, danach Löschung der Installation |
| **Vereinsparameter** | Z | siehe 5.12 (Parameterdefinition, Parameterwert); Grundlage ist eine Regelwerksfassung oder ein Beschluss (12.5) | jeder Wert hat eigene Gültigkeit und Grundlage |
| **Benutzerkonto** | A+Z | Anmeldename/E-Mail*, Partner*, Anmeldeverfahren, Zweitfaktor, Status | verknüpft die Anmeldung direkt mit genau einem Partner; Gültigkeit = Zeitraum des Zugangs |
| **Schnittstelle** | A | Bezeichnung*, Zweck* (Förderanträge), Sicherheitstoken* (verschlüsselt), voriges Token mit Frist, erlaubte Absenderadressen, gesperrt am, zuletzt benutzt | Zugang einer fremden Anwendung (13.3, 15.1); Token und „zuletzt benutzt“ stehen nicht im Änderungsprotokoll |
| **Musterkatalog** | K (Software) | Katalogart*, Inhalt*, Version* | Vorlagen, die mit der Software ausgeliefert werden (z. B. Parameter-Vorgaben, Standard-Mitgliedsarten, Muster-Kommunikationszwecke, Muster-Zuwendungsbestätigung). Werden beim Einrichten in den Verein **kopiert**, nie live verwiesen. |

#### 5.4.1 Bereich Partner (Personen und Organisationen)

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Partner** | A | Partnernummer*, Typ* (natürliche Person / Organisation / Familie, E-39) | Gemeinsamer Anker für Menschen und Organisationen. Der Typ ist unveränderlich. „Partner“ statt „Person“, weil auch Schulen, Firmen, Vereine Mitglieder, Spender oder Antragsteller sein können. Der angezeigte Name ergibt sich einheitlich zum Stichtag: Person „Titel Vorname Nachname Zusatz“, Organisation/Familie „Name Zusatz“; Sortiername „Nachname, Vorname“ bzw. „Name“. Vor der ersten Erfassung gibt es keinen Namen (kein Rückfall auf spätere Namen); technisch eine Datenbankfunktion (2.12.2026). |
| **Personenname** | Z | Anrede (Frau, Herr, Person oder keine), Titel, Vorname*, Nachname*, Namenszusatz, Briefanrede (abweichend) | nur Typ natürliche Person. „Person“ ist eine bewusst neutrale Anrede: keine Anrede im Anschriftfeld, Briefanrede „Guten Tag Vorname Nachname“ |
| **Personendaten** | Z | Geburtsdatum, Sterbedatum | Sterbedatum beendet die Existenz des Ankers nicht (die Historie bleibt), sperrt aber Kommunikation und Lastschriften |
| **Organisationsname** | Z | Name*, Namenszusatz, Rechtsform, Registernummer | nur Typ Organisation |
| **Anschrift** | A+Z | Anker: Anschriftenart (Wohn-, Post-, Rechnungsanschrift). Zustand: c/o, Straße, Hausnummer, Adresszusatz, PLZ, Ort, Land* | Ein Partner kann mehrere Anschriften haben (z. B. Wohnanschrift + abweichende Rechnungsanschrift). Jede ist ein eigener Anker mit eigener Historie. Welche Anschrift wofür gilt (Postanschrift zuerst, bei Rechnungen die Rechnungsanschrift), regelt 11.4. |
| **E-Mail-Adresse** | A+Z | Zustand: Adresse*, bestätigt am, unzustellbar seit | mehrere möglich; Bestätigung über Link |
| **Telefonnummer** | A+Z | Zustand: Nummer*, Art (mobil/fest) | |
| **Partnerbeziehung** | B | Partner A*, Partner B*, Beziehungsart* (Ansprechpartner von, Elternteil von, gesetzlicher Vertreter von, Ehepartner von, Kontoinhaber für …) | Beispiel: Lehrerin X ist Ansprechpartnerin der Schule Y vom 01.08.2025 bis 31.07.2027 |
| **Kommunikationsvorgabe** | B | Partner*, Kommunikationszweck*, Kanal* (E-Mail/Brief/Portal), bevorzugte Anschrift bzw. E-Mail | siehe 5.6 und 11.4 |
| **Einwilligung** | B | Partner*, Einwilligungszweck* (Katalog), erteilt (ja/nein)*, Weg (Formular, schriftlich, Portal), Wortlaut-Version*, bestätigt am (Double-Opt-in bei E-Mail-Werbung, 11.2), Bestätigungsnachricht | Widerruf = Fortschreibung auf „nein“ ab Datum |
| **Partnerzusammenführung** | E | übernommener Partner*, Zielpartner*, Grund | Der übernommene Anker bleibt erhalten und verweist auf das Ziel; Rückgängigmachen ist ein Gegenereignis |
| **Gemeinsamkeit** | E | Art* (gleiche E-Mail-Adresse, gleiche IBAN), Suchwert* (HMAC, nicht die Angabe selbst), beteiligte Partner* (mindestens zwei; die Gruppe wächst später nicht), wer*, wann*, aufgehoben am | als in Ordnung geprüfte Gruppe gleicher E-Mail-Adresse oder IBAN (6.4, „So lassen“); aufhebbar („Wieder zeigen“). Anfügen, nur die Aufhebung wird einmal gesetzt |
| **Merkmalsdefinition** | K | Bezeichnung*, Datentyp* (Text, Zahl, Datum, ja/nein, Auswahl), Auswahlwerte, gilt für* (Person, Organisation, Mitgliedschaft), Sichtbarkeit (Rollen)*, im Portal pflegbar (ja/nein), erforderliche Einwilligung, Aufbewahrungsklasse* | Vom Verein selbst definierte Zusatzangaben, z. B. „Kind in Klasse“, „Beruf“, „Helferbereitschaft“. Zeitabhängig: eine Definition kann ab einem Datum auslaufen. Der Verein gibt keine Merkmale vor; der Musterkatalog bleibt leer, alles wird bei Bedarf frei angelegt. |
| **Merkmalswert** | A+Z | Anker: Partner* (bzw. Mitgliedschaft), Merkmalsdefinition*. Zustand: Wert* | Jede freie Angabe hat ihre eigene zeitabhängige Reihe wie jede andere Merkmalsgruppe |
| **Gruppe** | A+Z | Bezeichnung*, Zweck, Verantwortlich, Art* (manuell / regelbasiert), Regel (gespeicherter Filter, nur bei regelbasiert) | z. B. „Helferpool“, „Klassenvertretungen“, „Sponsoren“. Regelbasierte Gruppen speichern keine Zugehörigkeit, sie werden zum Stichtag berechnet. |
| **Gruppenzugehörigkeit** | B | Gruppe* (manuell), Partner*, Rolle in der Gruppe | Gültigkeit = Zeitraum der Zugehörigkeit; „Wer war 2025 im Helferpool?“ ist direkt beantwortbar |

**Warum freie Merkmale nicht als „Zusatzfelder 1 bis 10“?** Alle gängigen Vereinsprogramme bieten eigene Felder, meist als einfache Zusatzspalten ohne Historie. Hier gelten für selbst definierte Angaben dieselben Regeln wie für alle Stammdaten: Historie mit Gültigkeitszeit und Änderungsprotokoll, Sichtbarkeit nach Rollen, Löschfrist, gegebenenfalls Einwilligung. Eine Angabe wie „Kind in Klasse 3b“ ändert sich jedes Schuljahr und darf nach dem Austritt nicht ewig liegen bleiben.

**Warum mehrere Anschriften als eigene Anker?** Der Wunsch „Rechnungen an die Firmenadresse, alles andere nach Hause“ ist bei Fördermitgliedern häufig. Wäre die Anschrift ein einfacher Zustand der Person, ginge das nicht sauber.

#### 5.4.2 Bereich Mitgliedschaft

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Mitgliedschaft** | A | Mitgliedsnummer*, Mitglied (Partner)*, **Momentaufnahme beim Beitritt**: Fassung des Beitrittsformulars, der Satzung, der Beitragsordnung und der Datenschutzhinweise (12.5) | Ein Partner kann nacheinander mehrere Mitgliedschaften haben (Austritt, Jahre später Wiedereintritt). Zur selben Zeit höchstens eine. Mitgliedsnummer wird nie wiederverwendet. |
| **Mitgliedschaftsstatus** | Z | Status* (beantragt, abgelehnt, aktiv, ruhend, beendet), Beendigungsgrund (Kündigung, Ausschluss, Tod, Streichung, Zusammenführung), Bezug (Beschluss, Kündigungsschreiben, Anhörung), Vermerk „Berufung offen“ | Eintritt = erster Zustand „aktiv“. Eine Kündigung zum 31.12. ist ein Zustand „beendet, gültig ab 01.01.“, erfasst am Tag des Eingangs. |
| **Mitgliedschaftsart-Zuordnung** | Z | Mitgliedsart* (Katalog) | z. B. Wechsel von ermäßigt zu ordentlich |
| **Ermäßigungsnachweis** | Z | Nachweisart, gültig laut Nachweis bis, gesehen am*, gesehen von*, Dokument (nur wenn nötig) | Gültigkeit des Zustands = Zeitraum, für den der Nachweis gilt. Standardmäßig wird nur vermerkt, dass ein Nachweis vorlag; das Dokument selbst wird nicht gespeichert, weil Nachweise Gesundheitsdaten enthalten können (z. B. Schwerbehindertenausweis) |
| **Familienzugehörigkeit** | B | Mitgliedschaft (Familie)*, Partner*, Rolle (Hauptmitglied, Partner, Kind) | Kinder sind Partner, aber haben keine eigene Mitgliedschaft; Stimmrecht und Modell nach Satzungsparameter (6.6) |
| **Mitgliedsart** | K | Bezeichnung*, stimmberechtigt (ja/nein)*, beitragspflichtig*, erlaubt für (natürliche Person/Organisation), Nachweis erforderlich, im öffentlichen Antrag wählbar (ja/nein)* | |

**Mitgliedschaft am Stichtag aus einer Regel** (30.11.2026, E-53): Ob jemand an einem Tag Mitglied ist (aktiv oder ruhend), Eintritt (erster Tag aktiv) und Austritt (erster Tag beendet) berechnet die Datenbank an einer Stelle. Liste, Briefe, Portal, Versammlung, Statistik und Beitragslauf zeigen dadurch dieselben Daten.

**Warum Mitgliedschaft als eigener Anker und nicht als Merkmal des Partners?** Weil Mitgliedschaft eine Beziehung zwischen Verein und Partner mit eigenem Lebenszyklus ist, an der Beitragsvereinbarungen, Mandate und Mitgliedskonto hängen. So bleibt nach einem Wiedereintritt die alte Mitgliedschaft samt Beitragsgeschichte unberührt, und der Partner ist trotzdem derselbe.

#### 5.4.3 Bereich Beiträge und Konto

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Beitragsart** | K | Bezeichnung*, Kategorie* (regelmäßig, einmalig, Umlage), Buchungskategorie für Export | |
| **Beitragssatz** | K | Beitragsart*, Mitgliedsart*, **Mindestbetrag***, Vorschlagsbetrag (optional), Bezugszeitraum* (Jahr) | Erhöhung des Mindestbeitrags = Fortschreibung mit Zukunftsdatum, mit Bezug auf MV-Beschluss |
| **Beitragsvereinbarung** | A+Z | Anker: Mitgliedschaft*, Beitragsart*. Zustand: Betrag* (vom Mitglied gewählt, mindestens der Mindestbetrag), Rhythmus*, Zahlweise* (Lastschrift/Überweisung/bar), Mandat (bei Lastschrift), Zahler (Partner, falls abweichend), Befreiung mit Grund/Bezug | Abweichender Zahler: z. B. Großeltern zahlen für Enkel |
| **Beitragslauf** | E | Zeitraum*, Berechnungszeitpunkt*, Status (Vorschau, ausgeführt, storniert), ausgeführt von, **Momentaufnahme** je Mitglied (Mitgliedsart, vereinbarter Betrag, Mindestbetrag, Zahlweise), Fassung der Beitragsordnung | Hält fest, womit gerechnet wurde (G6) |
| **Forderung** | E | Schuldner (Partner)*, Mitgliedschaft, Beitragsart oder Leistungsart* (genau eins), Leistungszeitraum*, Betrag*, Fälligkeit*, Entstehungsgrund (Beitragslauf, Aufnahme, Umlage, Korrektur, Rücklastschriftgebühr, Rechnung), Projekt, Bezug | unveränderlich |
| **Gutschrift / Storno** | E | ursprüngliche Forderung*, Betrag*, Grund* | statt Ändern einer Forderung |
| *(Zahlungseingang)* | – | siehe Kontoumsatz und Buchungszeile (5.4.11) | Ein Zahlungseingang ist kein eigenes Objekt mehr, sondern ein Kontoumsatz, dessen Buchungszeile auf die Forderung verweist. So gibt es nur **eine** Wahrheit über Geldbewegungen: das Kassenbuch. |
| **Zuordnung** | E | Buchungszeile* bzw. Lastschriftposition*, Forderung*, Betrag* | eine Zahlung kann mehrere Forderungen begleichen und umgekehrt (Teilzahlungen). Bei Lastschriften erfolgt die Zuordnung über die Position, die Kassenbuchzeile verweist auf den Lauf. |
| **Klärungsfall** | A + E | Art (Differenz durch Rückwirkung, nicht zuordenbar, Überzahlung, Rückläufer), Bezug, Status-Ereignisse, Erledigung | |
| **Mahnung** | E | Forderung(en)*, Stufe*, Nachricht | |
| **Leistungsvereinbarung** | A+Z | Anker: Partner*, Leistungsart*. Zustand: Betrag*, Rhythmus (einmalig, jährlich …), Laufzeit (= Gültigkeit), Leistungsbeschreibung, Vertrag (Dokument), E-Rechnung gewünscht (ja/nein), Leitweg-ID (bei öffentlichen Auftraggebern) | wiederkehrende Rechnungen, z. B. Sponsoringvertrag über drei Jahre (7.9) |
| **Leistungsart** | K | Bezeichnung*, Kategorie* (Sponsoring, Anzeige, Standgebühr, Verkauf, Weiterbelastung, Sonstiges), Buchungskategorie*, Sphäre (Vorschlag), Umsatzsteuersatz bzw. Befreiungshinweis | für Forderungen, die keine Beiträge sind (7.9) |
| **Rechnung** | E + D | Rechnungsnummer* (fortlaufend je Geschäftsjahr), Rechnungsempfänger (Partner)*, **Momentaufnahme** Name und Anschrift*, Rechnungsdatum*, Leistungsdatum bzw. -zeitraum*, Positionen (Leistungsart, Menge, Einzelpreis, Steuersatz)*, Steuerhinweis (z. B. Kleinunternehmer), Forderung(en)*, Dokument (PDF, ggf. E-Rechnung)*, Storno-Verweis | unveränderlich; Korrektur per Stornorechnung und neuer Rechnung |

Das **Mitgliedskonto** ist keine eigene Entität, sondern eine Sicht: Forderungen minus Gutschriften minus Zuordnungen je Partner (G9). Darum kann es nie „falsch gepflegt“ sein.

#### 5.4.4 Bereich SEPA

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Gläubigerangaben** | K | Gläubiger-ID*, Vereinsname für Bank*, Vereinskonto IBAN* | Vereinsseite; Änderung im Vier-Augen-Prinzip, wenn eingeschaltet (5.12), sonst mit Nachkontrolle |
| **Bankverbindung** | A+Z | Anker: Partner (Inhaber)*. Zustand: Kontoinhaber-Name*, IBAN*, BIC | Eigener Anker, weil ein Konto von mehreren Mandaten genutzt werden kann (Eltern zahlen für mehrere Kinder). Ist der Inhaber kein Mitglied, wird er als Partner „nur Zahler“ angelegt (6.5, 6.6) |
| **SEPA-Mandat** | A | Mandatsreferenz* (unveränderlich), Zahlungspflichtiger (Partner)*, Unterschrifts- bzw. Erteilungsdatum*, Mandatsart* (wiederkehrend/einmalig), Erteilungsweg* (Papier mit Unterschrift, Online-Formular), Mandatstext-Version*, Mandatszweck (Beitrag, Dauerspende, sonstige Forderungen), Bestätigungsnachricht, Dokument, **Übernahmeangaben** (nur bei Mandaten aus dem Altsystem: bereits genutzt ja/nein, letzte Nutzung) | Übernahmeangaben ersetzen die fehlende Lastschrift-Historie (6.5) |
| **Mandatszustand** | Z | Bankverbindung*, Status* (aktiv, gesperrt, widerrufen, verfallen) | Kontowechsel desselben Inhabers = neuer Zustand mit neuer Bankverbindung, Mandatsreferenz bleibt; Wechsel des Inhabers = neues Mandat (8.2) |
| **Vorabankündigung** | E | Mandat*, Art* (einzeln, Dauerankündigung), Betrag bzw. Beträge*, Termine*, Nachricht* | Eine Dauerankündigung gilt, bis sich Betrag, Termin, Mandat oder Bankverbindung ändern (8.3) |
| **Lastschriftlauf** | E | Fälligkeitsdatum*, Lauf-Status-Ereignisse (erstellt, freigegeben, Datei erzeugt, eingereicht, gutgeschrieben, abgeschlossen, verworfen); die Vorabankündigung ist kein Status, sondern eine Nachricht je Position (8.3), Ersteller*, Freigebender* (≠ Ersteller), Summe, Anzahl, erzeugte Datei (Dokument) | |
| **Lastschriftposition** | E | Lauf*, Forderung(en)* oder Spendenvereinbarung*, Mandat*, Betrag*, Sequenz (Erst-/Folgelastschrift)*, **Momentaufnahme**: Mandatsreferenz, IBAN, Kontoinhaber, Verwendungszweck | G6 |
| **Rücklastschrift** | E | Lastschriftposition*, Rückgabedatum*, Rückgabegrund* (Katalog), Bankgebühr, Buchung (Kassenbuch) | macht die Forderung wieder offen (abgeleitet) bzw. storniert bei einer Dauerspende die Spende (8.4); die zugehörige Buchung wird gesplittet (Beispiel 10.4) |

*Abgeleitet* statt gespeichert: „letzte Nutzung des Mandats“ (für den 36-Monats-Verfall) und „Erst- oder Folgelastschrift“ ergeben sich aus den Lastschriftpositionen. Bei übernommenen Mandaten, für die es hier noch keine Positionen gibt, gelten bis zur ersten Lastschrift im neuen System die Übernahmeangaben.

#### 5.4.5 Bereich Spenden

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Spende** | E | Spender (Partner, leer = anonym), Art* (Geld, Sach, Aufwand), Betrag/Wert*, Datum*, Zweckbindung (Projekt/Antrag), Herkunft (direkt, Spendenvereinbarung, Zahlungsdienst/Plattform), Bestätigung durch Dritte (ja/nein), Buchungszeile (bei Geld- und Verrechnungsbuchungen), Sachspendenbeschreibung, Wertnachweis, Herkunft Betriebs- oder Privatvermögen, Storno-Ereignis (Grund, Bezug Rücklastschrift) | Sachspenden nur in Einzelbestätigungen (I49) |
| **Freistellungsbescheid** | K | Finanzamt*, Steuernummer*, Bescheidart* (Freistellungsbescheid, Feststellung nach § 60a AO), Bescheiddatum*, begünstigte Zwecke*, Anzeige des maschinellen Verfahrens (Datum) | Gültigkeit = Zeitraum, für den der Bescheid gilt; Ausstellung gesperrt, wenn zu alt (9.2, I39) |
| **Spendenvereinbarung** | A+Z | Anker: Spender (Partner)*. Zustand: Betrag*, Rhythmus*, Zahlweise* (Lastschrift, Dauerauftrag), Mandat (bei Lastschrift), Zweckbindung (Projekt), Status (aktiv, pausiert, beendet) | Dauerspende ohne Mitgliedschaft (9.1). Nimmt am Lastschriftlauf teil und erzeugt Spenden statt Forderungen. |
| **Zuwendungsbestätigung** | E + D | laufende Nummer*, Zuwendender (Partner)*, Positionen* (je eine Spende oder Beitragszahlung), Zeitraum, Bescheid*, Form* (Papier mit Unterschrift, elektronisch), Dokument*, Storno-Verweis | Jede Spende und jede Beitragszahlung kann nur in einer gültigen Bestätigung vorkommen (I10) |

#### 5.4.6 Bereich Gremien und Beschlüsse

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Gremium** | A+Z | Bezeichnung*, Art* (Vorstand, Kassenprüfung, Arbeitskreis), Geschäftsordnung (Regelwerk, 12.5) | |
| **Amt** | K | Gremium*, Bezeichnung*, vertretungsberechtigt nach § 26 BGB*, stimmberechtigt* | |
| **Amtsbesetzung** | B | Amt*, Partner*, Bezug Wahl-Beschluss | Gültigkeit = Amtszeit; kommissarische Besetzung als eigene Besetzung mit Kennzeichen |
| *(Benutzerkonto)* | – | siehe 5.4.0 | verweist direkt auf den Partner |
| **Rollenzuweisung** | B | Benutzerkonto*, Rolle* (Katalog), abgeleitet aus Amtsbesetzung (ja/nein) | Rechte des Vorstands ergeben sich automatisch aus der Amtsbesetzung; Zusatzrollen (z. B. Mitgliederverwaltung ohne Vorstandsamt) direkt |
| **Sitzung** | A + E | Gremium*, Datum*, Ort/Form, Tagesordnungspunkte, Anwesenheit, Protokoll (Dokument) | |
| **Abstimmung** | A + E | Gegenstand* (Wortlaut), Bezug (Antragsversion, TOP, Thema), Verfahren*, Mehrheitsregel* (Katalog-Momentaufnahme), Quorum, Frist, Stimmberechtigte (Momentaufnahme bei Eröffnung)*, Status-Ereignisse (eröffnet, geschlossen, bestätigt) | Stimmberechtigte werden bei Eröffnung festgeschrieben, damit spätere Vorstandswechsel das Ergebnis nicht ändern |
| **Stimme** | E | Abstimmung*, Partner*, Option* (ja, nein, Enthaltung, Variante), Zeitpunkt* | Eine geänderte Stimme ist eine neue Stimme; gezählt wird die letzte vor Fristende |
| **Befangenheitserklärung** | E | Abstimmung bzw. Antrag*, Partner*, Begründung | |
| **Beschluss** | A + Z + E | Anker: Beschlussnummer*. Zustand: Status (gültig, aufgehoben, erledigt), Gültigkeit der Regelung. Ereignis: Wortlaut*, Begründung, Ergebnis*, Gremium*, Datum* | Wortlaut ist unveränderlich; eine Änderung ist ein neuer Beschluss mit Verweis |
| **Beschlussverweis** | B | Beschluss A*, Beschluss B*, Art* (ändert, hebt auf, ergänzt, setzt um) | |
| **Thema / Beitrag** | A + E | Titel, Beiträge (unveränderlich, mit Zeitstempel), Anhänge | Vorstandskommunikation |
| **Regelwerk** | A | Art* (Satzung, Beitragsordnung, Förderrichtlinie, Erstattungsordnung, Datenschutzordnung, Geschäftsordnung, Datenschutzhinweise, Impressum, sonstige Ordnung), Bezeichnung*, beschließendes Organ* (MV, Vorstand), öffentlich (ja/nein)* | 12.5; je Art höchstens ein Regelwerk, außer Geschäftsordnungen (je Gremium) und sonstigen Ordnungen |
| **Regelwerksfassung** | D + Z | Regelwerk*, Fassungsnummer*, Wortlaut* (Dokument, PDF/A; optional gegliedert nach Paragraphen), Änderungsübersicht (alt und neu), Beschluss*, beschlossen am*, eingetragen am (nur Satzung), gültig ab*, Status (Entwurf, beschlossen, in Kraft, außer Kraft) | Gültigkeit ohne Lücken und Überschneidungen (I57); in Kraft erst mit Beschluss, die Satzung erst mit Eintragung (I58, I56) |
| **Formular** | A | Formularart* (Beitrittserklärung, Förderantrag je Antragsart, SEPA-Mandat, Spendenformular, Auslagenantrag, Änderungsmitteilung, Kündigung, Anmeldung), Bezeichnung*, Kanal* (online, Papier, beides) | 12.5 |
| **Formularfassung** | D + Z | Formular*, Fassungsnummer*, Felder mit Pflichtangaben und Prüfregeln*, Texte (Erklärungen, Mandatstext, Einwilligungstexte), zugrunde liegende Regelwerksfassungen*, Papiervorlage (PDF mit QR-Code, 11.8), gültig ab*, freigegeben von* | unveränderlich, sobald sie benutzt wurde (I59) |
| **Aufgabe** | – | in **Wiedervorlage** aufgegangen (Wiedervorlage „nur Vorstand“) | 1.12.2026 |

#### 5.4.7 Bereich Anträge

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Antrag** | A | Antragsnummer*, Antragsteller (Partner)*, Antragsart* (Katalog), **Fassung der Förderrichtlinie** am Eingangsdatum* (Momentaufnahme, 12.5), Empfängerart* (Körperschaft bzw. öffentliche Hand, Einzelperson oder Gruppe), Nachweis Empfängerstatus, Antragsbetreuer (Partner) | Antragsteller ist ein Partner, auch wenn er kein Mitglied ist |
| **Antragsversion** | D | Version*, Formularfassung*, Titel*, Beschreibung*, Zeitraum, beantragter Betrag, Kosten- und Finanzierungsplan, Anlagen, eingereicht am*, eingereicht von | Jede inhaltliche Änderung durch den Antragsteller = neue Version. Abstimmungen verweisen auf eine bestimmte Version. |
| **Antragsstatus-Ereignis** | E | neuer Status*, Zeitpunkt*, durch*, Kommentar | aktueller Status = letztes Ereignis |
| **Rückfrage** | A + E | Antrag*, Frage*, gestellt von*, freigegeben von, Frist, Antwort(en) (E, mit Anlagen), Status | sichtbar für Antragsteller |
| **Interne Notiz zum Antrag** | E | Text*, Autor* | nie für Antragsteller sichtbar; bewusst eigene Entität statt „Sichtbarkeitsfeld“ an einer gemeinsamen Nachricht, damit Verwechslung strukturell ausgeschlossen ist |
| **Bewilligung** | E | Beschluss*, bewilligter Betrag*, Auflagen, Frist Verwendungsnachweis | |
| **Auszahlung** | E | Bewilligung*, Betrag*, Datum*, Weg* (Überweisungsdatei, von Hand), Verweis auf die Bankverbindung des Empfängers (optional), Verweis auf die Buchung des Kontoumsatzes (einmal setzbar) | Keine Kopie der IBAN (seit v1.12, A9; 13.7) |
| **Verwendungsnachweis** | D + E | Unterlagen, eingereicht am, Prüfergebnis, Rückforderung | |
| **Antragsart** | K | Bezeichnung*, Formular (versioniert, 12.5), Pflichtanlagen, Entscheidungsverfahren (über die Förderstufe), Höchstbetrag | |
| **Fördertopf** | K | Jahr*, Bezeichnung*, Volumen* | verfügbares Volumen = Volumen minus Bewilligungen (abgeleitet) |
| **Förderstufe** | K | Bezeichnung*, Betrag von/bis*, entscheidende Rollen*, Verfahren*, Mehrheitsregel, Frist Verwendungsnachweis, Höchstzahl je Antragsteller und Jahr | Regelliste je Verein (5.12, 13.9); maßgeblich ist die Fassung am Eingangsdatum des Antrags |

#### 5.4.8 Bereich Kommunikation

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Kommunikationszweck** | K | Bezeichnung* (z. B. Rechnung/Beitragsinformation, Vorabankündigung Lastschrift, Mahnung, Einladung MV, Rundbrief, Spendenaufruf, Spendendank, Zuwendungsbestätigung, Antragskorrespondenz, Veranstaltungseinladung, Helfererinnerung, Auslagenbescheid), Pflichtkommunikation (ja/nein)*, erforderliche Einwilligung, zulässige Kanäle*, Standardkanal* | Dreh- und Angelpunkt der Kanalwahl (5.6) |
| **Vorlage** | A + D | Zweck*, Kanal*, Betreff, Text mit Platzhaltern, feste Anhänge (Dokumente, je Fassung) | versioniert; Logo und Briefbogen kommen aus dem Erscheinungsbild (5.4.0); feste Anhänge verweisen auf das Dokument, nicht auf eine Version; an einer Briefvorlage nur PDF |
| **Aussendung** | A + E | Zweck*, Vorlage-Version*, Empfängerauswahl (gespeicherter Filter + Stichtage; Auswahlart zusätzlich „offener Beitrag“, nur Zweck Beitragsinformation, Datenbankregel)*, Anhänge (Dokumentversionen, beim Vorbereiten festgehalten), erstellt von, freigegeben von, Status-Ereignisse | eine Rundmail oder ein Serienbrief; bis zur Entscheidung kann je Empfänger ein eigener Text hinterlegt werden |
| **Nachricht** | E | Aussendung (optional), Empfänger (Partner)*, Kanal*, **Momentaufnahme**: Zieladresse (E-Mail oder Postanschrift), Anrede, finaler Inhalt (Text bzw. PDF)*, Anlagen (genaue Dokumentversionen; beim Brief nur PDF), Fassung des Logos | Im Ausgang bis zur Freigabe oder zum Verwerfen in Betreff und Text änderbar (E-48, 11.3; bei einem ungedruckten Brief nach Rücknahme der Freigabe wieder, E-57); danach unveränderlicher Nachweis „was hat wer wann wohin bekommen“; `nachgesandt_von` (10.12.2026, 11.3): die E-Mail, die dieser Brief nachsendet (nur bei Briefen, nur eine E-Mail an dieselbe Person; unveränderlich). |
| **Zustellereignis** | E | Nachricht*, Ereignis* (versendet, zugestellt, unzustellbar, gedruckt, frankiert/zur Post gegeben, zurückgekommen), Zeitpunkt* | |
| **Nachrichtenbearbeitung** (`nachricht_bearbeitung`) | E | Nachricht*, bearbeitet von*, Zeitpunkt*, Kanal davor (`kanal_vorher`, beim Wechsel des Versandwegs, 11.3) | hält fest, wer bearbeitet hat; den alten Wortlaut hält das Änderungsprotokoll (5.3) |
| **Freigabe-Rücknahme** (`nachricht_ruecknahme`) | E | Nachricht*, freigegeben von/am*, zurückgenommen von/am*, Grund | die Freigabe eines noch nicht gedruckten Briefs wurde zurückgenommen (E-57, 11.3); unveränderlich, mehrere je Brief möglich |
| **Rücklastschrift ↔ Nachricht** (`ruecklastschrift_mitteilung`) | Zuordnung | Rücklastschrift*, Nachricht* | welches Schreiben welche Rücklastschrift mitteilt (8.4) |
| **Briefstapel** | A + E | Aussendung bzw. Sammlung einzelner Briefe*, Anzahl*, Druckdatei*, gedruckt von/am, zur Post gegeben von/am, Portokosten | Siehe 11.5 |

**Zweck einer Antwort**: Eine Antwort auf eine Eingangsmail trägt den **Zweck der gewählten Vorlage**, zum Beispiel `kuendigungsbestaetigung`. Nur bei einer allgemeinen Vorlage (Antwort, persönliche Nachricht) bleibt es beim Zweck `antwort`. So greifen Sperren, Kanalregeln und Listen wie „Kündigung ohne Bestätigung“ auch für die Antwort. Je Mail gibt es höchstens eine Antwort, gleich welcher Zweck; Weiterleitungen zählen dabei nicht.


#### 5.4.9 Bereich Versammlungen

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Versammlung** | A + Z | Art* (ordentlich, außerordentlich), Datum*, Ort/Form*, Einladungsfrist (aus Satzung), Stichtag Stimmrecht* | |
| **Tagesordnungspunkt** | A + Z | Nummer, Titel, Bezug (Antrag zur MV, Wahl) | |
| **Einladung** | E | Aussendung*, Versammlung* | Fristprüfung gegen Versanddatum, je Mitglied über die Nachricht nachweisbar |
| **Teilnahme** | E | Versammlung*, Partner*, Art (angemeldet, anwesend, online, vertreten durch) | |
| **Wahl / Abstimmungsergebnis** | E | TOP*, Ergebnis* (getrennt nach Präsenz und online), Beschluss, Protokoll des Abstimmungswerkzeugs (Dokument), Annahme der Wahl (Datum) | erzeugt Amtsbesetzungen bzw. Beschlüsse (14.1) |

#### 5.4.10 Querschnitt

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Dokument** | A + D | Titel*, Dokumentklasse (Katalog), Versionen (Datei, hochgeladen von/am), Aufbewahrungsklasse*, Eingangsweg, Eingangsdatum*, Status (neu, klassifiziert, in Bearbeitung, erledigt), Volltext | Bezüge zu beliebigen Objekten, Klassifizierung und Vorgänge in 5.4.13 und 11.7 |
| **Notiz** | E | Bezugsobjekt*, Text*, Sichtbarkeitsstufe* | |
| **Wiedervorlage** | A + Z | Titel*, Datum, zuständig* (genau eine Person **oder** eine Rolle), Bemerkung, Stand (offen / erledigt / entfallen mit Grund), Wiederholung (monatlich / vierteljährlich / jährlich), „nur Vorstand“, Bezugsobjekt (Partner, Antrag, Thema, Beschluss, Sitzung, Dokument, Buchung, Veranstaltung, Inventar; auch mehrere), optional Schlüssel einer Pflicht aus dem Pflichtenkalender (12.2) | ersetzt seit 1.12.2026 die Aufgabe des Vorstands (Regeln: 6.4) |
| **Änderungsantrag (Portal)** | A + E | Partner*, gewünschte Änderung (Merkmalsgruppe, Inhalt, gültig ab)*, Status (offen, übernommen, abgelehnt), bearbeitet von | Mitglied ändert im Portal z. B. die Bankverbindung; erst nach Bestätigung entsteht der Zustand, der dann auf den Änderungsantrag verweist |
| **Datenschutzvorfall** | A + E | Meldung (wer, wann, was)*, Kenntnis seit*, Sofortmaßnahmen, betroffene Datenarten und Anzahl Personen, Risikobewertung* (kein Risiko, Risiko, hohes Risiko), Meldung an Aufsicht (Datum, Aktenzeichen), Benachrichtigung Betroffener, Ursache, Maßnahmen, Abschluss | bildet das Vorfallregister (17.8) |
| **Betroffenenanfrage** | A + E | betroffene Person (Partner, falls bekannt)*, Art* (Auskunft, Berichtigung, Löschung, Einschränkung, Widerspruch, Datenübertragbarkeit, Widerruf), Eingang*, Eingangsweg, Identität geprüft (wie, von wem)*, Frist* (abgeleitet), Verlängerung mit Begründung, Maßnahmen, Mitteilung an Empfänger (Art. 19), Antwort (Nachricht), Abschluss | bildet das Register der Anfragen (17.3, I43) |
| **Verarbeitungssperre** | A+Z | Partner*, Umfang* (alle Daten oder Datenarten), Grund* (Einschränkung Art. 18, Widerspruch Art. 21, Aufbewahrung statt Löschung), Bezug Betroffenenanfrage | sichtbar nur für Kasse und Datenschutz; für alle anderen fehlt die Person oder erscheint als „gesperrte Person“ (17.3) |
| **Aufbewahrungsfrist** | K | Datenart*, Frist*, Fristbeginn (z. B. Ende Mitgliedschaft, Ende Geschäftsjahr) | |
| **Löschprotokoll** | E | Objekt (nur Kennung)*, Anonymisierungsumfang*, Grund*, durchgeführt von* | ohne Inhalte |
| **Änderungsprotokoll / Zugriffsprotokoll** | E | siehe Kapitel 18 | |
| **Exportvorlage** | A+Z | Bezeichnung*, Grundlage* (Liste, gespeicherter Filter, Bericht), Spalten und Reihenfolge*, Sortierung, Format*, mit Historie (ja/nein), freigegeben für Rollen | wiederverwendbarer Export (18.3) |
| **Exportvorgang** | E | Art* (Liste, Vereins-Export, persönlicher Export, Steuerberatung), Umfang/Filter*, Stichtag (Gültigkeit)*, Erzeugungszeitpunkt*, Format*, Anzahl Datensätze je Objektart, erzeugt von*, freigegeben von, Zweck, Prüfsumme, Ablauf des Download-Links | Nachweis, wer wann was exportiert hat; Teil des Zugriffsprotokolls (18.1) |
| **Datensicherung / Wiederherstellungstest** | E | Zeitpunkt*, Art* (Sicherung, Test, Wiederherstellung), Ergebnis*, Speicherort-Art (lokal, außer Haus), durchgeführt bzw. geprüft von | Nachweis für 18.2; sichtbar für Administrator |

#### 5.4.11 Bereich Kassenbuch und Belege

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Geldkonto** | A+Z | Anker: Kontoart* (Girokonto, Tagesgeld/Kündigungsgeld, Barkasse, Zahlungsdienst, Verrechnungskonto „Geld unterwegs“). Zustand: Bezeichnung*, IBAN/Bank, Kündigungsfrist, Kontoverantwortlicher | Die Vereinskonten sind Stammdaten (zeitabhängig), ihre Bewegungen Ereignisse |
| **Geschäftsjahr** | A+Z | Zeitraum*, Status* (offen, in Prüfung, abgeschlossen), Anfangsbestand je Geldkonto* | Anfangsbestand = abgeleiteter Endbestand des Vorjahres; beim allerersten Jahr erfasst (z. B. 25.000,00 € zum 31.12.2025) |
| **Kontoumsatz** | E | Geldkonto*, Buchungstag*, Wertstellung, Betrag* (mit Vorzeichen), **Momentaufnahme**: Gegenpartei Name/IBAN, Verwendungszweck, Bankreferenz; Herkunft* (Import, manuell) | Unveränderlich; bei Import Dublettenerkennung über Bankreferenz |
| **Buchung** | E | Geschäftsjahr*, Buchungsdatum*, Buchungsart* (Einnahme/Ausgabe, Geldtransfer, Verrechnung ohne Geldfluss, Storno), Buchungstext*, Kontoumsätze (1..n; keiner nur bei Verrechnung), Status-Ereignisse (erfasst, festgeschrieben), Kennzeichen Vorjahreskorrektur mit Bezug auf die ursprüngliche Buchung, Storno-Verweis, erfasst von* | Klammer um einen fachlichen Vorgang |
| **Buchungszeile** | E | Buchung*, Betrag* (mit Vorzeichen), Kategorie*, Sphäre* (Momentaufnahme), Bezug (Forderung, Lastschriftlauf, Rücklastschrift, Spende, Auszahlung, Auslagenantrag, Rücklage, Partner), Projekt (optional), Text, Steuerkennzeichen (optional: Steuersatz, Steuerbetrag, Vorsteuer) | Trägt Kategorie und Sphäre; Grundlage aller steuerlichen Auswertungen |
| **Buchungskategorie** | K | Bezeichnung*, Richtung* (Einnahme/Ausgabe/beides), Standard-Sphäre* oder Standard-Aufteilungsschlüssel, Kontenzuordnung (siehe unten) | zeitabhängig: geänderte Standard-Sphäre gilt ab Datum |
| **Sphäre** | K (fest) | ideeller Bereich, Vermögensverwaltung, Zweckbetrieb, wirtschaftlicher Geschäftsbetrieb, neutral (nur Transfer), durchlaufend (fremdes Geld, 10.5) | gesetzlich vorgegeben, nicht löschbar, nicht erweiterbar |
| **Beleg** | A + D | Belegnummer* (fortlaufend je Geschäftsjahr), Belegart* (Katalog), Belegdatum*, Aussteller, Betrag, Dateiversionen (bei E-Rechnung: strukturierte Originaldatei plus Lesefassung), physischer Ablageort, Eigenbeleg-Begründung und -Bestätigung, Rechnungsnummer, Zahlungsreferenz, IBAN des Zahlungsempfängers (verschlüsselt), bezahlt am/von (Stand „überwiesen“ bis zur Zuordnung, 10.6.2) | Ein Beleg kann auch ein Systembeleg sein (Lastschriftprotokoll, Bescheid) |
| **Belegverknüpfung** | E | Beleg*, Buchung*, verknüpft von/am | n:m; Lösen einer Verknüpfung ist ein Gegenereignis |
| **Kontoabgleich / Kassensturz** | E | Geldkonto*, Stichtag*, Saldo laut Bank bzw. Zählung*, Saldo laut System (abgeleitet, Momentaufnahme)*, Differenz, durchgeführt von*, Zählprotokoll (Beleg) | |
| **Rücklage** | A+Z | Anker: Art* (Zweckrücklage, Wiederbeschaffung, freie Rücklage; unveränderlich). Zustand: Bezeichnung*, Zweck*, Projekt, Beschluss, Verwendung geplant bis (Pflicht bei Zweckrücklage) | Keine Geldkonten, sondern Zweckbindung (10.9) |
| **Rücklagenbewegung** | E | Rücklage*, Art* (Eröffnung, Bildung, Auflösung wegen Verwendung, Auflösung wegen Wegfall, Storno), Stichtag*, Betrag* (Bildung +, Auflösung −), Beschluss (Pflicht bei Bildung und Wegfall), Begründung/Nachweis, Storno von | Stand = Summe der Bewegungen (abgeleitet), nie unter 0; Stichtag bestimmt das Geschäftsjahr der Mittel |
| **Prüfvermerk** | E | Geschäftsjahr bzw. Buchung*, Prüfer*, Vermerk*, Datum* | Kassenprüfung |
| **Projekt** | A+Z | Projektnummer*, Bezeichnung*, Art (Veranstaltung, Spendenaktion, Förderprojekt, Anschaffung, Sonstiges), Laufzeit (= Gültigkeit), Verantwortlich, Bezug (Beschluss, Antrag) | Optionale Auswertungsdimension an Buchungszeile, Forderung, Spende, Auslage, Veranstaltung, Inventar. Ersetzt **nicht** die Sphäre (10.11). |
| **Haushaltsplan** | A + D | Geschäftsjahr*, Version*, Status (Entwurf, beschlossen, ersetzt), Beschluss | Nachtragshaushalt = neue Version mit eigenem Beschluss (10.12) |
| **Planansatz** | Teil der Version | Haushaltsplan-Version*, Buchungskategorie und/oder Projekt*, Planbetrag Einnahmen*, Planbetrag Ausgaben* | Ist-Werte werden immer aus den Buchungszeilen abgeleitet |
| **Auslagenantrag** | A + E | Antragsteller (Partner)*, Art* (Erstattung, Verzicht als Aufwandsspende, Ehrenamtspauschale), Positionen (Datum, Betrag, Zweck, Kategorie, Projekt)*, Belege*, Fassung der Erstattungsordnung bzw. Beschluss, Formularfassung, Bankverbindung (Verweis, bei Erstattung Pflicht; seit 28.11.2026 statt der Momentaufnahme des Auszahlungskontos, die nur Anträge vor diesem Tag behalten; nie beides, CHECK-Regeln in der Datenbank), Status-Ereignisse (eingereicht, freigegeben, abgelehnt, ausgezahlt), Freigebender (≠ Antragsteller) | 10.13 |
| **Kontenzuordnung** | Z | Buchungskategorie*, Kontenrahmen* (z. B. SKR 42), Sphäre (falls je Sphäre verschieden), Kontonummer* | zeitabhängig; derzeit nicht genutzt, vorgehalten für einen späteren Export an eine Steuerberatung (10.14) |
| **Steuerlicher Grenzwert** | K | Art* (Freigrenze wGB, Grenze zeitnahe Mittelverwendung, Ehrenamtspauschale, Übungsleiterpauschale, vereinfachter Zuwendungsnachweis, Kleinunternehmergrenzen, Kleinbetragsrechnung, Haftungsgrenze § 31a BGB), Betrag*, Rechtsgrundlage | zeitabhängig (gültig ab); Auswertungen eines Jahres nutzen den Wert, der in diesem Jahr galt (10.16) |
| **Inventargegenstand** | A+Z | Anker: Inventarnummer*, Bezeichnung*, Anschaffung (Buchung, Beleg, Projekt, Bewilligung), Anschaffungswert. Zustand: Standort, Verbleib* (in Nutzung, überlassen, verliehen, ausgesondert, verkauft, verschenkt), überlassen an (Partner), Vertrag (Dokument) | 10.15 |

**Warum Kontoumsatz und Buchung getrennt?** Der Kontoumsatz ist die Sicht der Bank, die Buchung die Sicht des Vereins. Hielte man beides in einem Objekt, müsste man bei einer Korrektur der Zuordnung (falsche Sphäre) den Bankumsatz „ändern“ und verlöre den Abgleich mit dem Kontoauszug. So bleibt der Umsatz unberührt; nur die Buchung wird storniert und neu erfasst.

**Warum Buchung mit 1..n Kontoumsätzen?** Damit eine Umbuchung zwischen zwei eigenen Konten *ein* Vorgang ist (zwei Umsätze, Summe 0) und nicht zwei scheinbar unabhängige Ein- und Auszahlungen.

#### 5.4.12 Bereich Veranstaltungen und Helfer
Inhaltlich siehe 14.2.

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Veranstaltung** | A+Z | Titel*, Art (Fest, Benefiz, Info-Abend, Arbeitseinsatz, Sonstiges), Beginn/Ende*, Ort, Projekt, Verantwortlich, Zielgruppe (öffentlich, Mitglieder, Gruppe), Anmeldung erforderlich, Teilnehmergrenze | Verschiebung = Fortschreibung; Absage = Status |
| **Anmeldung** | A + E | Veranstaltung*, Partner* (Gäste werden als Partner angelegt, Dublettenprüfung), Personenzahl, Status-Ereignisse (angemeldet, Warteliste, abgemeldet, teilgenommen) | |
| **Dienst** | A+Z | Veranstaltung*, Bezeichnung* (z. B. „Kuchenstand 14 bis 16 Uhr“), Zeitfenster*, benötigte Personen* | Helferbedarf |
| **Dienstzusage** | E | Dienst*, Partner*, Status (zugesagt, abgesagt, erschienen) | Erinnerung per E-Mail |

#### 5.4.13 Bereich Dokumente und Posteingang

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Dokumentklasse** | K | Bezeichnung*, Bereich*, Merkmalsfelder, sichtbar für Rollen*, Aufbewahrungsklasse*, Ordnungsklasse ja/nein (11.7), Ablageplan-Regel, Erkennungsregeln, von externer Ablage ausgeschlossen (ja/nein) | Klassifizierungskatalog je Verein (11.7) |
| **Teildokument** | D | Originaldokument*, Seitenbereich* | entsteht beim Teilen eines Stapels; das Original bleibt unverändert |
| **Klassifizierung** | E | Dokument*, Dokumentklasse*, Merkmalswerte, Herkunft* (Mensch, Regel, Lernverfahren, externer Dienst), Sicherheit, bestätigt von, Ergebnis (bestätigt, geändert, verworfen) | gültig ist die letzte bestätigte; Vorschläge bleiben für die Trefferquote erhalten (11.9) |
| **Dokumentbezug** | B | Dokument*, Objekt* (Person, Mitgliedschaft, Antrag, Buchung, Inventargegenstand), Rolle* (betrifft, Anlage zu, Nachweis für) | n:m; ersetzt das einfache „hängt an“; an einer Buchung eine Anlage, kein Beleg (11.7) |
| **Postfach** | A+Z | Adresse*, Verwendung* (Eingang, Versand, beides), Abrufregel, Ordner für Übernommenes, Freigabe gültig bis, Status | Zugangsdaten verwaltet die Installation, sie sind nie im Klartext sichtbar (11.6) |
| **E-Mail-Eingang** | E | Postfach*, Nachrichtenkennung*, empfangen am*, Absenderadresse*, Betreff, Originaldokument*, erkannter Vorgang | je Postfach und Nachrichtenkennung nur einmal (I36) |
| **Ablageziel** | A+Z | Ziel je Verwendung* (Dokumentablage, lesbare Sicherung, Import-Ordner; Zugang in der Serverkonfiguration), Ablageplan je Bereich, ausgeschlossene Dokumentklassen (an der Dokumentklasse), Rhythmus und Generationen des Exports, Status je Lauf | Vereinsparameter und Serverkonfiguration (18.5) |
| **Ablageübertragung** | E | Ablageziel*, Zeitpunkt*, Art* (Dokument, Sicherung, Löschung), Umfang, Ergebnis*, Fehlermeldung | Nachweis (18.5) |

*Entfallen (gestrichen):* Vorgangsart und Dokumentvorgang. Ob ein Dokument offen oder erledigt ist, wird aus Klasse und Bezügen abgeleitet (11.7, 11.8).

