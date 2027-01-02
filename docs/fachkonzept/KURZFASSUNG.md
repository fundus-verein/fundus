# Fachkonzept Fundus: Kurzfassung aller Kapitel

Version **1.61 (Entwurf)**. Diese Datei wird erzeugt (`php scripts/fachkonzept.php index`), nicht von Hand bearbeiten. Quelle ist der Block „Kurzfassung“ oben in jeder Kapiteldatei.

Zum Einlesen gedacht. **Verbindlich ist nur der Kapiteltext.** Wer etwas baut oder ändert, liest das betroffene Kapitel (Unterkapitel siehe [README.md](README.md)).

## 1. Ziel und Rahmen
[`kapitel/01-ziel-rahmen.md`](kapitel/01-ziel-rahmen.md), 3 KB

- Fundus ist eine Webanwendung für die ganze Verwaltungsarbeit des Fördervereins: Mitglieder, Beiträge, Lastschriften, Spenden, Kommunikation, Vorstandsarbeit und Förderanträge. Sie löst Excel-Listen, Postfächer und Papierordner ab.
- Sechs Leitgedanken: nichts geht verloren (Kapitel 3), ehrenamtstauglich, datensparsam, Vorstand entscheidet transparent, selbstbestimmt (Daten beim Verein), einstellen statt programmieren (5.12).
- Rahmen: selbst gehostet, Bedienung im Browser und am Smartphone, Oberfläche deutsch, eine Installation je Verein (5.11).
- Rechtsrahmen: BGB-Vereinsrecht, AO und GoBD, EStG/EStDV, UStG, SEPA-Regelwerk, DSGVO/BDSG, TDDDG, DDG, UWG.

## 2. Annahmen und Mengengerüst
[`kapitel/02-annahmen-mengengeruest.md`](kapitel/02-annahmen-mengengeruest.md), 4 KB

- Mengengerüst: rund 1.000 Mitglieder, je 50 bis 100 Ein- und Austritte und 300 bis 500 Stammdatenänderungen im Jahr, etwa 95 % E-Mail, etwa 85 % Lastschriftzahler, ein Hauptlauf im Jahr plus Nachläufe.
- Kassenbuch mit 400 bis 800 Kontoumsätzen im Jahr, 200 bis 400 Spender, 20 bis 60 Förderanträge, 1.500 bis 3.000 eingehende Dokumente, Vorstand 5 bis 9 Personen, 10 bis 15 Verwaltungsnutzer.
- Annahmen zum Beispielverein (Startwerte, keine festen Eigenschaften): gemeinnützig mit Zuwendungsbestätigungen, Girokonto, Kündigungsgeld und Barkasse, keine Steuerberatung, 2FA Pflicht für Verwaltungskonten, Betrieb durch den Kassenwart (17.6).

## 3. Grundprinzip: Gültigkeitszeit und Änderungsprotokoll
[`kapitel/03-grundprinzip-gueltigkeitszeit-aenderungsprotokoll.md`](kapitel/03-grundprinzip-gueltigkeitszeit-aenderungsprotokoll.md), 13 KB

- Fundament des Konzepts. Stammdaten haben genau eine fachliche Zeitachse, die **Gültigkeitszeit** (tagesgenau, „gilt ab“). Dazu schreibt die Datenbank ein lückenloses, unveränderliches **Änderungsprotokoll** mit alten und neuen Werten.
- Fortschreibung (etwas ändert sich ab einem Tag) ist etwas anderes als Korrektur (es war falsch erfasst; Kommentar ist Pflicht). Beides bleibt nachvollziehbar, auch für Änderungen in der Zukunft.
- Ereignisse (Buchung, Brief, Lastschrift, Abstimmung) sind unveränderlich und halten ihre verwendeten Werte als **Momentaufnahme** fest. Dokumente haben keine Gültigkeitszeit (3.7).
- Rückwirkende Änderungen ändern nie automatisch Forderungen oder andere Ereignisse, sondern erzeugen einen Klärungsfall (3.6, 5.8).
- 3.8 nennt die sieben Regeln: keine Lücken und Überschneidungen, alles im Protokoll, Rückwirkung über die eingestellte Grenze hinaus nur mit Begründung, Stichtag-Regler, Verlauf im Änderungsprotokoll, Außenwirkung festhalten, DSGVO-Löschung geht vor.
- 3.9 hält die Entscheidung fest: Gültigkeitszeit plus Protokoll statt Bitemporalität; der ausführliche Vergleich steht im Anhang 23.1.

## 4. Akteure, Rollen und Rechte
[`kapitel/04-akteure-rollen-rechte.md`](kapitel/04-akteure-rollen-rechte.md), 19 KB

- 4.1 beschreibt die Akteure: Öffentlichkeit, Antragsteller, Mitglied, Spender, Vorstand mit Vorsitz, Kassenwart, Schriftführung, Mitgliederverwaltung, Kassenprüfer, dazu Datenschutz, Betriebsprüfung, Steuerberatung, Helfer, Administrator (ohne Fachdaten, Zweitkonto im Ein-Personen-Betrieb) und Betreiber.
- Rollen sind frei kombinierbar. Einzige Unvereinbarkeit: Kasse und Kassenprüfung für denselben Zeitraum (I62).
- Vier-Augen-Freigabe ist je Aktion als Parameter schaltbar und braucht zwei verschiedene Personen (I63). Ist sie aus, gibt es eine Nachkontrolle (I64). Niemand vergibt sich selbst Rollen (I65). Jahresabschluss und Sammellöschungen mit Zweitfreigabe; Exporte ohne, aber protokolliert.
- Sichtbarkeit ist feldgenau (zum Beispiel Bankdaten nur für Kasse und Kassenprüfung, Geburtsdatum nicht für die Kassenprüfung). Prüfrollen bleiben nur lesend. Befangenheit nach § 34 BGB schließt von der Abstimmung aus (I44).
- Die Rechtematrix in 4.3 ist die Plattform-Vorgabe; der Verein kann die Rechte einer Rolle ab einem Tag ändern (mit Freigabe oder Nachkontrolle) und eigene Rollen anlegen. Die festen Rollen ändert nur ein Update.

## 5.1 bis 5.3 (Teil von Kapitel 5)
[`kapitel/05a-fachliches-datenmodell.md`](kapitel/05a-fachliches-datenmodell.md), 16 KB

- Grundsätze G1 bis G13: Anker und Zustand getrennt, Gültigkeit je Merkmalsgruppe, Beziehungen zeitabhängig, Intervalle halboffen [ab, bis), Ereignisse unveränderlich mit Momentaufnahme, Kataloge sind Stammdaten, zeitliche Referenzintegrität, Status und Salden abgeleitet, Kontext an jeder Änderung, eine Installation je Verein, lückenloses Protokoll, Vereinsspezifisches ist Einstellung.
- 5.2 kennt sechs Objektarten: Anker (A), Zustand (Z), Beziehung (B), Ereignis (E), Dokument (D), Katalog (K).
- 5.3: Kerninvariante „keine Überschneidung je Anker“. Drei Grundoperationen: fortschreiben, korrigieren, beenden. Abfragen laufen zu einem Stichtag.
- Das Änderungsprotokoll schreibt die Datenbank selbst, mit vollständigen alten und neuen Werten, Kontext (wer, Änderungsart, Quelle, Kommentar) und Prüfkette.

## 5.4 (Teil von Kapitel 5)
[`kapitel/05b-entitaetenkatalog.md`](kapitel/05b-entitaetenkatalog.md), 41 KB

- Vollständiger Entitätenkatalog in Tabellen, je Bereich mit Art (A/Z/B/E/D/K) und Merkmalen. Nur den Abschnitt lesen, den die Aufgabe betrifft.
- Abschnitte: 5.4.0 Verein und Installation, 5.4.1 Partner (gemeinsamer Anker für Personen und Organisationen, Anschrift, E-Mail, Bankverbindung als eigene Anker), 5.4.2 Mitgliedschaft, 5.4.3 Beiträge und Mitgliedskonto, 5.4.4 SEPA, 5.4.5 Spenden, 5.4.6 Gremien, Beschlüsse, Regelwerke und Formulare, 5.4.7 Anträge, 5.4.8 Kommunikation, 5.4.9 Versammlungen, 5.4.10 Querschnitt, 5.4.11 Kassenbuch und Belege, 5.4.12 Veranstaltungen, 5.4.13 Dokumente und Posteingang.
- Merksätze: Das Mitgliedskonto ist eine Sicht und kein eigener Bestand. Einen eigenen „Zahlungseingang“ gibt es nicht, er ist Kontoumsatz plus Buchungszeile im Kassenbuch.

## 5.5 bis 5.11 (Teil von Kapitel 5)
[`kapitel/05c-beziehungen-und-regeln.md`](kapitel/05c-beziehungen-und-regeln.md), 23 KB

- 5.5: Beziehungsübersicht als Diagramm.
- 5.6: Kanalwahl in fester Reihenfolge: Zweck der Nachricht, Einwilligung, persönliche Vorgabe, allgemeine Vorgabe, Verfügbarkeit, Sperren.
- 5.7: Integritätsregeln I1 bis I72 als Tabelle. Jede Regel ist entweder Fehler (wird verhindert) oder Warnung mit Klärungsfall. Verweise im Code („I46“) zeigen hierher.
- 5.8: Rückwirkende Änderungen lösen Kaskaden nur als Klärungsfälle aus, nie als stille Folgeänderung.
- 5.9: Die Tabelle der bewussten Modellentscheidungen mit verworfenen Alternativen steht im Anhang 23.2. 5.10: Mengenabschätzung.
- 5.11: Eine Installation führt genau einen Verein, keine Mandanten.

## 5.12 (Teil von Kapitel 5)
[`kapitel/05d-vereinsparameter.md`](kapitel/05d-vereinsparameter.md), 39 KB

- Alles Vereinsspezifische ist ein **Vereinsparameter** mit „gilt ab“ und Grundlage. Drei Arten: Einzelwert, Regelliste, Funktionsschalter. Leitlinie: so viel wie möglich einstellbar.
- Abgegrenzt davon sind gesetzliche Werte (kommen mit Updates) und Betriebseinstellungen der Installation.
- Neun Regeln, unter anderem: Es gilt der Wert am Stichtag des Vorgangs, Ergebnisse speichern die verwendeten Werte, Zukunftswerte sind normal, Rückwirkung braucht Begründung, jeder Wert nennt seine Grundlage (I31), Leitplanken begrenzen Werte (I32), Vorgaben bleiben erkennbar (I33).
- Die große Parameterübersicht nennt je Parameter die Plattform-Vorgabe und den Wert des Beispielvereins. Vor einem neuen Parameter hier nachsehen.
- Am Ende: abschließende Liste „Was fest bleibt und warum“ und der Einrichtungsassistent. Die historische Tabelle „Was vorher fest im Konzept stand“ steht im Anhang 23.3.

## 6. Modul Mitgliederverwaltung
[`kapitel/06-mitgliederverwaltung.md`](kapitel/06-mitgliederverwaltung.md), 47 KB

- 6.1: Mitgliedsarten sind einstellbar (Beispielverein: eine Art), im öffentlichen Antrag je Art wählbar oder nicht; Mindestalter als Parameter (I70, Vorgabe 18).
- 6.2 Lebenszyklus: Aufnahme (Verfahren als Parameter), Ablehnung, Kündigung mit Eingangs- und Wirksamkeitsdatum nach den Parametern am Eingangstag, Schnellaktion „Kündigen zum Ende des Geschäftsjahres“, Anzeige aktiv/gekündigt, Ruhend, Ausschluss (I54), Streichung, Tod, Wiedereintritt als neue Mitgliedschaft.
- Kündigung, Tod und Streichung beenden auf Wunsch Beitragsvereinbarung und Mandat. „Kündigung zurücknehmen“ ist eine Korrektur mit Begründung. Die Kündigungsbestätigung kann als „anders erledigt“ markiert werden.
- 6.3: Mitgliedsnummern werden nie wiederverwendet (I14). 6.4 Funktionen: Filter, jedes Stammdatenfeld als Spalte/Filter/Export in Mitglieder- und Partnerliste (Bankdaten nur mit Recht, IBAN gekürzt), freie Merkmale, Gruppen, gespeicherte Auswahl in Klartext (I69), Arbeitslisten mit Blättern in der Liste, Adressprüfung, Dublettenprüfung, Zusammenführen (auch zweier Mitglieder, mit Beitragsausgleich und automatischem Übertrag offener Posten), Reiter Stammdatenpflege (Adressabgleich, Dubletten, gleiche E-Mail, gleiche IBAN), Import und Listen-Import.
- 6.5: Altdatenübernahme aus FIRMA&VEREIN mit Feldzuordnung, Probelauf, Zusammenfassen gleicher Personen und Ablauf in sechs Schritten.
- 6.6: Minderjährige (Zustimmung der gesetzlichen Vertreter, Wiedervorlage vor der Volljährigkeit; beim Beispielverein wegen Mindestalter 18 ohne Bedeutung) und Familienmodell (beides nicht gebaut, außer Mindestalter).

## 7. Modul Beiträge
[`kapitel/07-beitraege.md`](kapitel/07-beitraege.md), 26 KB

- Das Beitragsmodell ist Parameter. Beispielverein: Beitrag frei wählbar ab Mindestbeitrag 12 € im Jahr, eine Mitgliedsart. Zahlweise, Rhythmus, anteiliger Beitrag, Fälligkeit und Stichtag des Beitrags (Jahresbeginn oder Fälligkeit) sind Parameter.
- Der Beitragslauf erzeugt Forderungen. Die Vorschau ist die vollständige Soll-Liste (I66), der Lauf hält die verwendeten Werte als Momentaufnahme fest. Eine Prüfliste zeigt „Beitrag nicht erhebbar“; der Prüfschritt des Laufs nennt bei fehlendem Mandat den Mandatsstand und bietet „Neues Mandat erbitten“ und „Auf Überweisung umstellen“; nach dem Lauf geht an Selbstzahler die Beitragsinformation (Auswahl und Arbeitsliste „Offener Beitrag ohne Beitragsinformation“ bzw. „Beitragsinformation offen“).
- Zahlungen werden nur über das Kassenbuch zugeordnet (I47). Rückwirkende Änderungen erzeugen einen Klärungsfall, keine stille Korrektur; verglichen werden nur offene Geschäftsjahre (7.6). Mahnwesen mit Stufen und Abständen als Regelliste (7.7).
- Das Mitgliedskonto ist eine Sicht auf Forderungen und Zahlungen (7.8).
- 7.9: sonstige Forderungen und Rechnungen, auch als E-Rechnung (ZUGFeRD als PDF/A-3, validiert; XRechnung), mit GiroCode. 7.2/7.10: Beitrag ändern und beitragsfrei stellen direkt am Partner; Ausbuchung auch vor der letzten Mahnstufe durch die Kasse. 7.10: Guthaben, Storno eines Beitragslaufs, Rücklastschriftgebühr.

## 8. Modul SEPA-Lastschrift
[`kapitel/08-sepa-lastschrift.md`](kapitel/08-sepa-lastschrift.md), 23 KB

- 8.1: SEPA-Basislastschrift (CORE) mit Gläubiger-ID. Fundus erzeugt die Datei (pain.008.001.08), ein Mensch lädt sie bei der Bank hoch; Rückmeldungen kommen über den Kontoauszug (camt.053). Online-Mandate sind zugelassen, das Risiko bleibt beim Verein.
- 8.2 Mandate: Referenz unveränderlich, Verfall nach 36 Monaten ohne Nutzung, Widerruf (Rücknahme nur als Korrektur), Mandatsbestätigung, bei Kontowechsel bleibt die Mandatsreferenz. Erteilung und letzte Vorabankündigung lassen sich mit Begründung korrigieren.
- 8.3 Lastschriftlauf als Assistent in neun Schritten: Auswahl, Prüfung, Freigabe oder Nachkontrolle, Vorabankündigung (auch als Dauerankündigung oder „anders angekündigt“), erneute Prüfung vor der Datei (I46), Gutschrift als Sammelbuchung im Kassenbuch (I47), auch mit Mehrbetrag aus einem von Hand ergänzten Einzug. Der Verwendungszweck wird nie still gekürzt (I67).
- 8.4 Rücklastschriften: Splittbuchung (Beitrag und Gebühr), Folgeaktionen je Grund, Anschreiben der Zahler mit Mahnsperre, Sonderfall Dauerspende.
- 8.5 Widerspruchsfristen: 8 Wochen, bei bestrittenem Mandat bis zu 13 Monate.

## 9. Modul Spenden und Zuwendungsbestätigungen
[`kapitel/09-spenden-zuwendungsbestaetigungen.md`](kapitel/09-spenden-zuwendungsbestaetigungen.md), 10 KB

- 9.1 Spenden: Geld-, Sach- und Aufwandsspende, auch anonym; Dauerspende ohne Mahnung (Dauerspende per Lastschrift noch offen); keine Zahlungsdienste; Projekt als Zweckbindung; Spendenaufrufe per E-Mail nur mit Double-Opt-in.
- 9.2 Zuwendungsbestätigungen nach amtlichem Muster, einzeln oder als Sammelbestätigung für ein Kalenderjahr (Sachspenden nur einzeln, I49), nur mit gültigem Bescheid (I39) und nie doppelt für dieselbe Zahlung (I10).
- Ob Mitgliedsbeiträge bestätigungsfähig sind, ist Parameter. Bestätigungen gibt es auf Wunsch; bis 300 € ist der vereinfachte Nachweis der Normalweg.
- Eine ausgestellte Bestätigung ist ein unveränderliches Dokument mit fortlaufender Nummer; Korrektur nur über Storno und Neuausstellung.

## 10. Modul Kassenbuch, Belege und steuerliche Sphären
[`kapitel/10-kassenbuch-belege-steuerliche-sphaeren.md`](kapitel/10-kassenbuch-belege-steuerliche-sphaeren.md), 76 KB

- Einnahmen-Ausgaben-Aufzeichnung, keine doppelte Buchführung. Das Kassenbuch ist die einzige Quelle für Geldbewegungen.
- 10.3 Modell: **Kontoumsatz** (Bank) getrennt von **Buchung** mit **Buchungszeilen** (Sphäre, Kategorie, Projekt je Zeile); Belege n:m; Verrechnungsbuchung ohne Geldfluss; Beispiele in 10.4.
- 10.5: vier steuerliche Sphären plus neutral, durchlaufend und „Geld unterwegs“. Sphäre und Aufteilung sind bis zum Festschreiben nur Vorschlag.
- 10.6 Belegpflicht (I18, Eigenbeleg, Belegnummern I20); ein Beleg wird vor dem Festschreiben berichtigt, danach durch einen neuen ersetzt (höchstens ein gültiger je Dokument). Eingangsrechnungen werden in der Rangfolge strukturierte Daten, GiroCode, Texterkennung gelesen (I72) und dem passenden Kontoumsatz vorgeschlagen; bezahlt wird per GiroCode für die Banking-App (10.6.2).
- 10.7 Ablauf: Kontoauszug importieren (camt) und als PDF der Bank dazulegen, Vorschlag, prüfen, Beleg, festschreiben; Ansicht der Buchung als Arbeitsplatz; „Informationen zur Buchung“ immer änderbar; Barkasse (I48, I51); Kontoabgleich. 10.8: Festschreibung, Storno statt Änderung, Frist (I50), Geschäftsjahr (offen → in Prüfung → abgeschlossen, erst nach dem letzten Tag, endgültig; mit Zweitfreigabe), Kassenprüfung, Start 2027 mit Excel-Vorlage und Nacherfassung.
- 10.9 bis 10.13: Geldkonten; Rücklagen nach § 62 AO als Zweckbindung (Bewegungen mit Beschluss, Stand nie unter 0, Empfehlung Höchstbetrag freie Rücklage und Projektausgaben beim Auflösen); Mittelverwendungsrechnung immer im Bericht; Auswertungen, Projekte, Haushaltsplan, Auslagen und Ehrenamtspauschale (Beispielverein: aus).
- 10.14: Jahresberichte für Finanzamt und Kassenprüfung (Bereich „Berichte“: Steuer und Finanzen, Kassenprüfungspaket als ZIP, Prüfer nur im Prüfungszeitraum, Prüfpfad in beide Richtungen: jede Zahl führt zu ihren Buchungszeilen; Blatt „Spenden“ mit Abgleich der Bestätigungen), Datenzugriff nach § 147 Abs. 6 AO. 10.15: Inventar. 10.16: steuerliche Grenzwerte als zeitabhängiger Katalog.

## 11. Modul Kommunikation, Posteingang und Dokumente
[`kapitel/11-kommunikation-posteingang-dokumente.md`](kapitel/11-kommunikation-posteingang-dokumente.md), 105 KB

- 11.1 bis 11.4: Kanäle E-Mail und Brief; Kommunikationsarten mit Einwilligung und Double-Opt-in (I53); Kanal je Mitglied nach der Kanalwahl aus 5.6, in der Partneransicht als Grundweg plus Abweichungen (v1.37); jeder Brief trägt einen QR-Code „Post lieber per E-Mail?“.
- 11.3 Funktionen: Erscheinungsbild, Vorlagen (Platzhalter liefern nur Werte, Sätze mit Bedingungen in der Vorlage), Anhänge, Empfängerauswahl, Kommunikationsverlauf (auch eingegangene Mails und Systemmails), Ausgang für Einzelnachrichten mit Freigabe (Versandweg dort änderbar, vorgeschlagen; Freigabe eines Briefs bis zum Druck zurücknehmbar), Postausgang als Gesamtansicht aller ausgehenden Post, als Ablauf Freigeben › Versenden › Zur Post › Zugestellt mit Ausgang, Briefstapel, Aussendungen als Knöpfen (v1.53), Kopie in „Gesendet“, persönliche Nachricht mit Vorschau und allen Vorlagen des Kanals, Antworten aus dem Postfach im selben Dialog (alle E-Mail-Vorlagen, Betreff „Re: …“, Zweck der gewählten Vorlage, höchstens eine Antwort je Mail), Standardvorlage je Zweck und Kanal plus eigene Vorlagen, Hinweis „N im Ausgang“ auf jeder Seite, Vorschau-Knöpfe für E-Mail und Brief in „Neue Fassung“ und „Vorlage anlegen“, automatische Nachrichten je Anlass (nie, aus (wählbar), an (abwählbar), immer), Arbeitsliste „Kündigung ohne Bestätigung“.
- 11.5: Briefversand über Briefstapel. 11.6: Posteingang über ein eigenes Vereinspostfach (Variante A, I36); eingegangene Mails werden als gesicherter Fremdinhalt angezeigt; Rückläufer werden erkannt; Weiterleiten an Benutzer, Partner oder freie Adresse als .eml-Anlage über den Ausgang; Antworten auch ohne Partner, nur mit neutralen Vorlagen (v1.53).
- 11.7 DMS: Klassifizierung nach Dokumentklasse, Teildokumente, „Eingang bearbeiten“ mit Seitenkacheln (Haken an der Kachel legt das Schriftstück an und ordnet es ein; „In Einzelseiten auftrennen“; keine QR-Trennung), offen/erledigt wird abgeleitet, Hauptklasse plus weitere Klassen (strengste gilt) und Ordnungsklassen als Schlagworte, Reiter Eingang · Ablage · Postausgang (Ablage filtert nach Klasse und Bereich; v1.53), Klasse fest nach Fachdaten, Sammelaktionen, Mit KI auslesen, Seitenzahl, Ansehen im Dialog mit Einordnen und Weiterverarbeiten je Klasse, eingeordnete Dokumente samt Beleg nachträglich ändern (vor dem Festschreiben berichtigen, danach Buchung stornieren und neu erfassen), Kontoauszug zeigt seine Umsätze, mehrere Dateien und ZIP auf einmal ablegen, gleiche Datei erkennen, Löschen nur im Eingang, ersetzendes Scannen, PDF/A, PDF mit Kennwort; E-Mails bleiben .eml (kein PDF), sind überall lesbar und lassen sich hochladen (je Message-ID einmal).
- 11.8: Keine eigenen Workflows. Das Einordnen führt je Klasse bis zum Ergebnis; offen oder erledigt wird abgeleitet (I37).
- 11.9: Klassifizierungs- und KI-Vorschläge in drei Stufen; ein Mensch bestätigt immer (I35). KI-Vorbelegung im Aufnahmeantrag, KI im Eingang als Parameter, Anrede aus dem Vornamen. Ein Schalter wählt lokal oder Mistral (EU) für alle Dokumente; mit Mistral liest ein Bildmodell den Eingang in einem Aufruf (Teilung, Klasse, Titel, Felder), die Antwort wird je Schriftstück gemerkt, Anweisung als Parameter; Spalte „KI“ zeigt Stand, Fehler und neue Vorschläge; Sicherheit je Feld in Prozent.

## 12. Modul Vorstand
[`kapitel/12-vorstand.md`](kapitel/12-vorstand.md), 15 KB

- 12.1: Gremien und Ämter sind zeitabhängig besetzt; Amtsfortführung bis zur Neuwahl; nach einer Wahl erzeugt das System eine Checkliste mit Wiedervorlagen (zum Beispiel Annahme der Wahl, Vereinsregister).
- 12.2: Vorstandskommunikation in einem geschützten Bereich; Aufgaben sind Wiedervorlagen „nur Vorstand“ (seit 1.12.2026); Pflichtenkalender für Abgabe- und Meldepflichten als übernehmbare Wiedervorlagen (seit 3.12.2026).
- 12.3 Abstimmungen: in Sitzung oder im Umlauf, Mehrheitsregeln als Parameter, Stichentscheid schaltbar, Stimmberechtigte werden festgeschrieben, Umlauf vor Fristende nur mit Begründung schließen, Befangenheit nach § 34 BGB.
- 12.4 Entscheidungsdatenbank: Beschlüsse mit Begründung und Ergebnis, Beschlussketten (ändert, hebt auf), Sicht auf aktuell gültige Regelungen.
- 12.5: Regelwerke (Satzung, Ordnungen) und Formulare sind versioniert (I56 bis I61); Vorgänge speichern die verwendete Fassung. Zwei Fassungen lassen sich Absatz für Absatz gegenüberstellen und als Anlage der MV-Einladung drucken.

## 13. Modul Anträge
[`kapitel/13-antraege.md`](kapitel/13-antraege.md), 15 KB

- Förderanträge können auch Nichtmitglieder stellen. Antragsarten sind einstellbar.
- 13.3: öffentliches Formular mit E-Mail-Bestätigung und persönlichem Zugang zum eigenen Antrag; dazu eine Schnittstelle, über die eine Förderideen-Plattform des Vereins bewilligte Anträge samt Beschluss schickt.
- 13.4 bis 13.6: Lebenszyklus mit Rückfragen und Antragsversionen; interne Diskussion ist strukturell von der Kommunikation mit dem Antragsteller getrennt; Befangenheit; Abstimmung nach 12.3.
- 13.7 und 13.8: Bescheid, Auszahlung (Bankverbindung erst nach Bewilligung), Verwendungsnachweis; Fördervolumen mit Haushaltsbezug.
- 13.9 Vorschlag Förderrichtlinie: Stufen 300 € und 2.000 € als Regelliste (I30, I45); Empfängerart als Parameter, Beispielverein nur Körperschaften und öffentliche Hand (I40).

## 14. Modul Versammlungen und Veranstaltungen
[`kapitel/14-versammlungen-veranstaltungen.md`](kapitel/14-versammlungen-veranstaltungen.md), 8 KB

- 14.1 Mitgliederversammlung: Einladung mit Fristprüfung, Tagesordnung ist Pflicht, Teilnehmerliste als Momentaufnahme der Stimmberechtigten, geborene Stimmberechtigte (I71), Vollmachten (höchstens 3 je Person), Stichentscheid.
- Ein erfasstes Ergebnis ist unveränderlich; Fehler korrigiert eine Berichtigung, das alte Ergebnis bleibt sichtbar. Das Protokoll entsteht in Fassungen als PDF. Bei hybriden Versammlungen stimmen Online-Teilnehmer über ein externes Werkzeug ab, Fundus erfasst Teilnahme und Ergebnis.
- 14.2 Veranstaltungen: bewusst minimal, nur Anmeldung und Helferplanung (Abgrenzung in Kapitel 20).

## 15. Mitgliederportal und öffentliche Formulare
[`kapitel/15-mitgliederportal-oeffentliche-formulare.md`](kapitel/15-mitgliederportal-oeffentliche-formulare.md), 13 KB

- 15.1 öffentliche Seiten ohne Login: Mitgliedsantrag mit Beitragswahl und Online-Mandat, Förderantrag, Spenden- und Kontaktformular, Veranstaltungsanmeldung, „Post lieber per E-Mail?“ mit dem Code vom Brief, alle mit E-Mail-Bestätigung; dazu eine Schnittstelle mit Sicherheitstoken für bewilligte Förderanträge.
- 15.2 Mitgliederportal: Zugang per Kennwort oder Anmeldelink, auch ohne Registrierung; Stammdaten ändern („Ab wann gilt das?“), Name und Bankverbindung nur als Änderungsantrag, Mitgliedskonto, Beitragshöhe, Bestätigungen, Einwilligungen, Kündigung, persönlicher Datenexport, Auslagen, Helferdienste. Jede Portalfunktion und der Anmeldeweg sind als Vereinsparameter einzeln schaltbar.
- 15.3: Das Antragstellerportal ist getrennt; ein Antragsteller sieht nur eigene Anträge.
- 15.4 Grundsätze: Impressum und Datenschutzhinweise je Verein, nur notwendige Cookies, keine Verfolgung in Mails, Spamschutz ohne Drittdienst, keine Fremdressourcen, keine Vorbelegung von Einwilligungen, vollständiges SEPA-Mandat, WCAG 2.1 AA; Pflichtseiten auch unter `/portal/…`, eigene Seite für abgelaufene Links; Zugriffsgrenzen je Zweck und deutsche Fehlerseiten.

## 16. Berichte und Auswertungen
[`kapitel/16-berichte-auswertungen.md`](kapitel/16-berichte-auswertungen.md), 12 KB

- Liste aller Berichte mit Zielgruppe (Mitgliederstatistik, Beitragsübersicht, Lastschriftprotokolle, Spenden, Fördermittel, Beschlüsse, Kassenprüfungspaket, Kassenbuch- und Sphärenauswertungen, Projektabrechnung, Jahresberichte, Änderungsprotokoll).
- Jeder Bericht lässt sich zu einem Stichtag erzeugen, in den Formaten aus 18.3 exportieren und steht im Exportprotokoll. Berichte mit Außenwirkung werden beim Herausgeben als Dokument festgehalten. Details zu den Kassenberichten stehen in 10.10 und 10.14.
- Umgesetzt (v0.52): Bereich „Berichte“ mit Statistik, Steuer und Finanzen, Kassenprüfung, Jahresbericht mit KI-Entwurf; Kassenprüfer nur im Prüfungszeitraum.
- Dazu (v0.84): Vermögensstatistik mit Mittelfluss als Sankey-Diagramm und Systemstatistik; seit v1.39 Sankey ohne Bestand plus Wasserfall vom Anfangs- zum Endbestand, Statistik trennt Zusammenführungen von Austritten; seit v1.40 verlinken Statistik-Zahlen auf gefilterte Listen; seit v1.49 Kennzahlzeile „frei verfügbar“ und Vermögensstrom (frei, Projektspenden, Rücklagen) gestaucht unter dem Sankey.

## 17. Datenschutz (DSGVO)
[`kapitel/17-datenschutz.md`](kapitel/17-datenschutz.md), 25 KB

- 17.1 und 17.2: Rechtsgrundlagen je Verarbeitung und Grundsätze (Datensparsamkeit, feldgenaue Sicht, Verzeichnis der Verarbeitungstätigkeiten).
- 17.3: Betroffenenrechte laufen als eigener Vorgang mit Frist (I43); eine Verarbeitungssperre (Art. 18) wirkt in allen Listen, Akten und Exporten; Information nach Art. 14 für Personen, die nicht selbst Daten angegeben haben, mit Nachweis je Fassung und Arbeitsliste.
- 17.4 Löschkonzept: Fristen als Regelliste mit gesetzlicher Untergrenze, Löschliste mit Hinderungsgründen (I68), Anonymisierung statt Löschen, auch im Änderungsprotokoll (verschickte Nachrichten noch nicht); Sammellöschungen mit Zweitfreigabe; auch Spender, Helfer und Interessenten ohne Mitgliedschaft.
- 17.5: Zwei-Faktor-Anmeldung ist Pflicht für alle Verwaltungskonten (I42).
- 17.6: Der Kassenwart betreibt die Installation im Auftrag des Vorstands, keine Auftragsverarbeitung, Haftung nach § 31a BGB, geregelte Übergabe.
- 17.7: Datenschutzbeauftragter, Schwellwertprüfung, Bestätigung der Vertraulichkeitsverpflichtung je Konto und Fassung. 17.8: Datenschutzvorfälle mit 72-Stunden-Frist (I38).

## 18. Protokollierung, Archivierung, Datensicherung und Export
[`kapitel/18-protokollierung-archivierung-datensicherung-export.md`](kapitel/18-protokollierung-archivierung-datensicherung-export.md), 36 KB

- 18.1: drei Ebenen (Gültigkeitszeit, Änderungsprotokoll, Zugriffsprotokoll) und eine eigene Protokollseite; Protokolle sind unveränderlich.
- 18.2 Datensicherung: täglich, verschlüsselt, Schlüssel beim Vorstand, regelmäßiger Wiederherstellungstest.
- 18.3 Export von Listen und Berichten (XLSX, ODS, CSV, PDF) mit Exportvorlagen; das Kassenbuch-Tabellenformat ist wieder einlesbar.
- 18.4 Takeout: Vereins-Export in offenen Formaten mit Datenwörterbuch und persönlicher Export je Person.
- 18.5 externe Ablage (Nextcloud): Spiegel, Fundus schreibt nur, Löschliste statt Löschen, Dateien im Klartext, Import-Ordner, tägliche Freigabeprüfung (nur lesend).
- 18.6 Ausfall des Betreibers: Vertretung, Ausfalltest, Lizenz EUPL-1.2.
- 18.7 Adressprüfung mit eigenem Adressverzeichnis (OpenStreetMap, in der Fundus-Datenbank): immer Vorschlag, nie Automatik; Massenabgleich; Übernehmen ist eine Korrektur.

## 19. Nichtfunktionale fachliche Anforderungen
[`kapitel/19-nichtfunktionale-fachliche-anforderungen.md`](kapitel/19-nichtfunktionale-fachliche-anforderungen.md), 32 KB

- Nichtfunktionale Anforderungen fachlich formuliert: Bedienbarkeit ohne Schulung, Smartphone, Startseite mit Posteingang, eigenen Wiedervorlagen, Arbeitslisten und Kontenständen, Barrierefreiheit (WCAG 2.1 AA für Portal und Formulare), Menge, Verfügbarkeit, Datensicherung, Portabilität.
- 19.1 (MUSS): fünf Pflichtdokumentationen (technische Dokumentation, Verzeichnis von Verarbeitungstätigkeiten, GoBD-Verfahrensdokumentation, Schwellwertprüfung, Software-Stückliste) und acht Regeln; Doku gehört zur Definition of Done, fachliche Werte stehen nie im Code.
- 19.2 Oberfläche: Bereiche nach Arbeitsabläufen, keine Kopfzeile (Logo oben in der Seitenleiste), Arbeitsreiter oben links, Einrichtung im Zahnrad-Menü je Bereich, Querverweise, acht Hauptabläufe, Handbuch per (?) im Seitenpanel. Seit v1.37: eine Regel für Links (Partner immer in der Seitenleiste), gemeinsame Suchsprache (`*`, `?`, Listen, ä = ae, unscharf nachrangig, `~`), einheitliche Masken.
- Seit v1.41: Mehrfachauswahl in 22 weiteren Arbeitslisten (13 hatten sie schon); Sammelaktion = Einzelschritt je Zeile mit denselben Regeln, eine Meldung mit Übersprungenen und Grund.

## 20. Abgrenzung (was das System nicht tut)
[`kapitel/20-abgrenzung.md`](kapitel/20-abgrenzung.md), 5 KB

- Was Fundus bewusst nicht tut: keine doppelte Buchführung, keine Umsatzsteuer-Voranmeldung, keine Zahlungsaufträge an die Bank (Umsatzabruf wahlweise, 10.7), kein CMS, kein Chat, keine Online-Abstimmung für die MV, kein Inkasso, kein DATEV-Export, keine Zahlungsdienste, kein eigener Mailserver, kein frei modellierbares Workflow-System, keine Abschreibungen.
- Zweite Liste: was bewusst nicht aus der Altsoftware FIRMA&VEREIN übernommen wird (zum Beispiel Massenaktion auf die Anzeige, Löschen von Buchungen, Wiedervergabe von Nummern, Prüfläufe, die Daten selbst ändern).

## 21. Offene Punkte und nächste Schritte
[`kapitel/21-offene-punkte-naechste-schritte.md`](kapitel/21-offene-punkte-naechste-schritte.md), 25 KB

- 21.1: Entscheidungen des Vereins Nr. 1 bis 56, jeweils mit „umgesetzt in“. Verbindliche Quelle, bevor eine Frage erneut gestellt wird.
- 21.2: Einrichtungs-Checkliste E1 bis E22 mit Stand des Beispielvereins.
- 21.3: offene Konzeptpunkte O11 bis O22 (O14 und O15 sind nicht vergeben; O11, O16 und O19 erledigt).
- 21.4: Gesamtpaket (keine Ausbaustufen) und Bau-Reihenfolge. 21.5: nächste Schritte.

## 22. Glossar
[`kapitel/22-glossar.md`](kapitel/22-glossar.md), 12 KB

- Glossar als Tabelle: Fachbegriffe des Konzepts mit kurzer Erklärung (zum Beispiel Anker, Zustand, Gültigkeitszeit, Momentaufnahme, Klärungsfall, Sphäre, Buchungszeile, Vereinsparameter). Fachliche Bezeichner im Code heißen wie hier.

## 23. Anhang: Abgeschlossene Abwägungen und verworfene Varianten
[`kapitel/23-anhang-abgeschlossene-abwaegungen-verworfene.md`](kapitel/23-anhang-abgeschlossene-abwaegungen-verworfene.md), 10 KB

- Anhang seit v0.51: ausführliche Begründungen zu abgeschlossenen Entscheidungen, wortgleich aus den Kapiteln 3.9, 5.9 und 5.12 verschoben. Für die tägliche Arbeit nicht nötig; lesen, wenn eine dieser Entscheidungen in Frage steht.
- 23.1 Vergleich Bitemporalität gegen Gültigkeitszeit plus Protokoll. 23.2 Modellentscheidungen mit verworfenen Alternativen. 23.3 Was vor der Verallgemeinerung fest im Konzept stand.
