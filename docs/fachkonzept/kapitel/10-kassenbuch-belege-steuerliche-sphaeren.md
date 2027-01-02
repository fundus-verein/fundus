## 10. Modul Kassenbuch, Belege und steuerliche Sphären

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - Einnahmen-Ausgaben-Aufzeichnung, keine doppelte Buchführung. Das Kassenbuch ist die einzige Quelle für Geldbewegungen.
> - 10.3 Modell: **Kontoumsatz** (Bank) getrennt von **Buchung** mit **Buchungszeilen** (Sphäre, Kategorie, Projekt je Zeile); Belege n:m; Verrechnungsbuchung ohne Geldfluss; Beispiele in 10.4.
> - 10.5: vier steuerliche Sphären plus neutral, durchlaufend und „Geld unterwegs“. Sphäre und Aufteilung sind bis zum Festschreiben nur Vorschlag.
> - 10.6 Belegpflicht (I18, Eigenbeleg, Belegnummern I20); ein Beleg wird vor dem Festschreiben berichtigt, danach durch einen neuen ersetzt (höchstens ein gültiger je Dokument). Eingangsrechnungen werden in der Rangfolge strukturierte Daten, GiroCode, Texterkennung gelesen (I72) und dem passenden Kontoumsatz vorgeschlagen; bezahlt wird per GiroCode für die Banking-App (10.6.2).
> - 10.7 Ablauf: Kontoauszug importieren (camt) und als PDF der Bank dazulegen, Vorschlag, prüfen, Beleg, festschreiben; Ansicht der Buchung als Arbeitsplatz; „Informationen zur Buchung“ immer änderbar; Barkasse (I48, I51); Kontoabgleich. 10.8: Festschreibung, Storno statt Änderung, Frist (I50), Geschäftsjahr (offen → in Prüfung → abgeschlossen, erst nach dem letzten Tag, endgültig; mit Zweitfreigabe), Kassenprüfung, Start 2027 mit Excel-Vorlage und Nacherfassung.
> - 10.9 bis 10.13: Geldkonten; Rücklagen nach § 62 AO als Zweckbindung (Bewegungen mit Beschluss, Stand nie unter 0, Empfehlung Höchstbetrag freie Rücklage und Projektausgaben beim Auflösen); Mittelverwendungsrechnung immer im Bericht; Auswertungen, Projekte, Haushaltsplan, Auslagen und Ehrenamtspauschale (Beispielverein: aus).
> - 10.14: Jahresberichte für Finanzamt und Kassenprüfung (Bereich „Berichte“: Steuer und Finanzen, Kassenprüfungspaket als ZIP, Prüfer nur im Prüfungszeitraum, Prüfpfad in beide Richtungen: jede Zahl führt zu ihren Buchungszeilen; Blatt „Spenden“ mit Abgleich der Bestätigungen), Datenzugriff nach § 147 Abs. 6 AO. 10.15: Inventar. 10.16: steuerliche Grenzwerte als zeitabhängiger Katalog.

### 10.1 Zweck
Das Kassenbuch ist die **lückenlose Aufzeichnung aller Ein- und Auszahlungen** auf allen Geldkonten des Vereins, jede mit Beleg und jede einer steuerlichen Sphäre zugeordnet. Es löst die bisherige Excel-Tabelle „Einnahmen-Ausgaben“ ab und ist die Grundlage für Kassenprüfung, Jahresabschluss, Steuererklärung und Mittelverwendungsnachweis.

Abgrenzung: Das Kassenbuch ist eine **Einnahmen-Ausgaben-Aufzeichnung** (Zufluss-/Abflussprinzip), keine doppelte Buchführung mit Bilanz. Das reicht für einen Förderverein dieser Größe in aller Regel aus, solange er nicht bilanzierungspflichtig wird.

### 10.2 Ausgangslage: die heutige Excel-Tabelle
Die bestehende Tabelle ist fachlich schon sehr gut durchdacht. Das System übernimmt ihre Logik und macht sie belastbarer:

| Excel-Spalte | Im System | Was sich verbessert |
|---|---|---|
| Beleg-Nr. | Belegnummer am **Beleg** (fortlaufend je Geschäftsjahr) | Nummer wird vergeben, Lücken und Doppelungen sind ausgeschlossen |
| Buchungsart | **Buchungskategorie** (Katalog) | Kategorie schlägt die Sphäre automatisch vor |
| Datum | Buchungstag / Wertstellung des **Kontoumsatzes** | kommt aus dem Kontoauszug, nicht von Hand |
| abgelegt | **Ablageort** am Beleg (Ordner/Fach) + digitale Kopie | „Beleg fehlt“ wird sichtbar und landet auf einer Liste |
| Zweck | Buchungstext + Verknüpfung (Mitglied, Forderung, Spende, Antrag) | Man kommt per Klick vom Kassenbuch zum Mitglied und zurück |
| Ausgabe / Einnahme | Betrag des Kontoumsatzes (Vorzeichen) | |
| Kontostand | **abgeleitet** je Geldkonto | kann nicht mehr durch eine falsche Formel abweichen |
| Spargeld / Kündigungsgeld (90 Tage) | eigenes **Geldkonto** | Umbuchungen zwischen Konten sind sauber neutral |
| Gesamtvermögen | **abgeleitet**: Summe aller Geldkonten | |
| Ideell / Vermögensverwaltung / Zweckbetrieb / Wirtsch. GB | **Buchungszeilen** mit Sphäre | eine Zahlung kann auf mehrere Sphären aufgeteilt werden (Splittbuchung) |

Die gewohnte Ansicht mit Sphärenspalten bleibt als Bericht erhalten (10.9).

### 10.3 Grundprinzip: Kontoumsatz, Buchung, Buchungszeile, Beleg
Vier Begriffe tragen das ganze Modul. Ihre Trennung ist die wichtigste Entscheidung in diesem Kapitel.

| Begriff | Frage, die er beantwortet | Beispiel |
|---|---|---|
| **Kontoumsatz** | *Was ist auf dem Konto passiert?* (Sicht der Bank, unveränderlich) | Girokonto, 14.02.2026, −22,13 €, „RUECKLASTSCHRIFT … Müller“ |
| **Buchung** | *Was bedeutet das fachlich?* Klammer um einen Vorgang | „Rücklastschrift Mitgliedsbeitrag Müller“ |
| **Buchungszeile** | *Wie verteilt sich der Betrag auf Kategorie und Sphäre?* | −20,00 € Mitgliedsbeitrag/ideell; −2,13 € Bankgebühr/Vermögensverwaltung |
| **Beleg** | *Womit ist das nachgewiesen?* | Rücklastschrift-Mitteilung der Bank, Kontoauszug 02/2026 |

Warum diese Trennung?
- Der **Kontoumsatz** ist eine Tatsache von außen. Er wird nie verändert, nur interpretiert. So stimmt das Kassenbuch immer mit dem Kontoauszug überein.
- Die **Sphäre hängt an der Zeile, nicht an der Buchung**. Genau das verlangt das Rücklastschrift-Beispiel: Eine einzige Abbuchung gehört zu zwei Sphären.
- **Belege und Buchungen sind n:m verknüpft**. Ein Kontoauszug belegt viele Buchungen; eine Buchung kann mehrere Belege haben (Rechnung + Zahlungsnachweis, bei einer Auslagenerstattung mehrere Rechnungen). Beides geht in einem Schritt: ein Beleg zu vielen Buchungen (beim Kontoauszug sind die Buchungen des Kontos im Auszugsmonat vorgeschlagen; auch als Sammelaktion für markierte Buchungen) und mehrere Belege zu einer Buchung, auch schon beim Buchen eines Umsatzes.
- **Ausnahme: Verrechnungsbuchung.** Aufwands- und Sachspenden (9.1) bewegen kein Geld und haben deshalb keinen Kontoumsatz. Sie sind eine eigene Buchungsart, deren Zeilen sich zu 0 ausgleichen (I15), und brauchen wie jede Buchung einen Beleg. Bei einer Sachspende legt das System sie (Einnahme und Ausgabe in gleicher Höhe) gleich mit an.

### 10.4 Durchgerechnete Beispiele

**Beispiel 1: Rücklastschrift mit Gebühr (aus der heutigen Excel)**

Kontoumsatz Girokonto: −22,13 €.

| Zeile | Betrag | Kategorie | Sphäre | Bezug |
|---|---|---|---|---|
| 1 | −20,00 € | Mitgliedsbeitrag (Rückbelastung) | ideeller Bereich | Rücklastschrift zur Lastschriftposition Müller, Forderung „Beitrag 2026“ |
| 2 | −2,13 € | Bankgebühr Rücklastschrift | Vermögensverwaltung | dieselbe Rücklastschrift |
| **Summe** | **−22,13 €** | | | = Kontoumsatz ✔ |

Beleg: Rücklastschrift-Mitteilung der Bank (vom System als Systembeleg übernommen, wenn per Import erfasst). Folge: Die Forderung „Beitrag 2026“ ist wieder offen (Kapitel 8.4). Wird die Gebühr dem Mitglied weiterbelastet, entsteht eine neue Forderung über 2,13 €.

Hinweis: **Entscheidung des Beispielvereins:** Die Sphäre von Bankgebühren ist **je Fall wählbar**, mit einem Standard je Kategorie (Vereinsparameter, 5.12). Die Kategorie „Bankgebühr Rücklastschrift“ bekommt als Standard-Sphäre Vermögensverwaltung (wie heute in der Excel-Tabelle); die Kasse kann sie je Buchungszeile überschreiben. Gemischte Kosten werden genauso behandelt, wahlweise mit Aufteilungsschlüssel (10.5).

**Beispiel 2: Lastschriftlauf als Sammelgutschrift**

Kontoumsatz Girokonto: +38.214,00 € (ein Umsatz für 812 Lastschriften).

| Zeile | Betrag | Kategorie | Sphäre | Bezug |
|---|---|---|---|---|
| 1 | +38.214,00 € | Mitgliedsbeiträge | ideell | Lastschriftlauf 2026-01 |

Eine Zeile reicht. Die Einzelheiten (wer hat wie viel bezahlt) stehen im Lastschriftlauf und auf den Mitgliedskonten, nicht im Kassenbuch. *Warum:* 812 Kassenbuchzeilen machen das Kassenbuch unlesbar und fügen keine Information hinzu, die nicht schon im Lauf steht. Enthält der Lauf Beträge verschiedener Kategorien (z. B. Beiträge und sonstige Forderungen; Raten aus Dauerspenden sind nicht gebaut, O17), entsteht je Kategorie eine Zeile; das System rechnet die Aufteilung aus dem Lauf vor.

**Beispiel 3: Umbuchung auf das Kündigungsgeldkonto**

| Kontoumsatz | Betrag |
|---|---|
| Girokonto | −10.000,00 € |
| Kündigungsgeld (90 Tage) | +10.000,00 € |

Eine Buchung der Art **Geldtransfer** verbindet beide Umsätze. Summe 0, keine Sphäre, keine Einnahme, keine Ausgabe. Das Gesamtvermögen ändert sich nicht, nur die Verteilung auf die Konten.

Dasselbe gilt für eine **versehentliche Überweisung an das eigene Konto**: Abgang und Gutschrift liegen dann auf demselben Konto und werden zusammen als Geldtransfer gebucht. Beleg ist der Kontoauszug. Ein Beleg über 0 € ist nicht möglich; beim Kontoauszug, der viele Buchungen belegt, bleibt der Betrag leer. Ebenso wird ein **von Hand irrtümlich erfasster Umsatz** ausgeglichen, der schon in einer festgeschriebenen Buchung steckte und darum nicht mehr gelöscht werden kann: Buchung stornieren, einen Gegenumsatz mit umgekehrtem Vorzeichen erfassen und beide als Geldtransfer buchen. Weil es dazu keinen Bankbeleg gibt, belegt ihn ein **Eigenbeleg ohne Betrag** (kein Geldfluss) mit Begründung.

**Beispiel 4: Zinsgutschrift Kündigungsgeld**
+186,40 € → eine Zeile, Kategorie Zinserträge, Sphäre Vermögensverwaltung.

**Beispiel 5: Auszahlung einer Förderung**
−1.500,00 € an die Grundschule Nord → Kategorie Projektförderung, Sphäre ideell, Bezug Bewilligung zum Antrag A-2026-012 (Kapitel 13.7). Belege: Bescheid, Überweisungsnachweis, später Verwendungsnachweis.

**Beispiel 6: Kuchenverkauf beim Schulfest**
Bareinnahme +640,00 € in die Barkasse → Kategorie Verkauf Speisen/Getränke, Sphäre wirtschaftlicher Geschäftsbetrieb. Beleg: Eigenbeleg/Kassenzählprotokoll mit Unterschrift von zwei Personen. Später Einzahlung auf das Girokonto = Geldtransfer Barkasse → Girokonto.

### 10.5 Die vier steuerlichen Sphären
Gemeinnützige Vereine müssen ihre Einnahmen und Ausgaben den vier Tätigkeitsbereichen zuordnen. Das System führt sie als festen, nicht löschbaren Katalog.

| Sphäre | Typische Einnahmen | Typische Ausgaben | Steuerliche Bedeutung (vereinfacht) |
|---|---|---|---|
| **Ideeller Bereich** | Mitgliedsbeiträge, Spenden, Zuschüsse | Förderungen an die Schule/Projekte, Verwaltungskosten des Vereins | steuerfrei; Kern des Fördervereins |
| **Vermögensverwaltung** | Zinsen, ggf. Miete/Pacht | Kontoführung, ggf. Bankgebühren (Festlegung des Vereins) | ertragsteuerfrei |
| **Zweckbetrieb** | Entgelte für satzungsgemäße Leistungen (z. B. Teilnahmegebühren für geförderte Veranstaltungen) | zugehörige Kosten | steuerbegünstigt, wenn die Voraussetzungen der §§ 65–68 AO erfüllt sind |
| **Wirtschaftlicher Geschäftsbetrieb** | Verkauf von Speisen/Getränken, Werbung, Sponsoring mit Gegenleistung | Wareneinkauf, zugehörige Kosten | ertragsteuerpflichtig, wenn die Einnahmen (einschließlich Umsatzsteuer) aller wGB zusammen die Freigrenze übersteigen (seit 2026: 50.000 €, bis 2025: 45.000 €; Wert aus 10.16) |

Zusätzlich gibt es die technische Kennzeichnung **„neutral“** für Geldtransfers zwischen eigenen Konten; diese sind keine Einnahmen oder Ausgaben.

Ebenso gibt es **„durchlaufend“** für Geld, das nur durch die Kasse läuft und dem Verein nicht gehört: Pfand, eine Fehlüberweisung, die zurückgezahlt wird, oder für Dritte eingesammeltes Geld. Es geht in keine Sphärenauswertung ein. Der Saldo durchlaufender Posten muss sich wieder auf 0 abbauen; offene Posten stehen auf einer Arbeitsliste.

**Geld unterwegs:** Ein Transfer zwischen eigenen Konten, der über einen Jahreswechsel läuft (z. B. Bargeld am 30.12. abgehoben, am 02.01. eingezahlt), wird über das Verrechnungskonto „Geld unterwegs“ gebucht (5.4.11), damit die Bestände beider Jahre stimmen.

Regeln:
- Jede Buchungszeile, die keine Umbuchung ist, braucht genau eine Sphäre.
- Die Kategorie schlägt die Sphäre vor (Standard-Sphäre im Katalog, zeitabhängig, damit eine geänderte Zuordnung ab einem Datum nachvollziehbar ist). Die Sphäre an der Zeile ist eine Momentaufnahme (Grundsatz G6) und ändert sich nicht, wenn später der Katalog geändert wird.
- Kosten, die mehrere Sphären betreffen (z. B. Software, Porto für gemischte Aussendungen), können per Splittbuchung prozentual aufgeteilt werden. **Aufteilungsschlüssel** sind eine zeitabhängige Regelliste (5.12): Bezeichnung und Anteil je Sphäre, mit „gilt ab“. Eine Kategorie kann statt einer Standard-Sphäre einen Standard-Schlüssel haben. **Beispielverein:** Standgebühren, Mietkosten und andere gemischte Kosten bei Festen werden standardmäßig nach dem Schlüssel „Fest“ aufgeteilt (z. B. Anteil wirtschaftlicher Geschäftsbetrieb für Verkauf, Anteil ideeller Bereich für Information und Mitgliederwerbung); die Anteile legt der Verein fest **[?]**. Wie jeder Vorschlag ist auch der Schlüssel bei jeder Buchung änderbar.
- **Automatisch ist nur ein Vorschlag.** Jede Aufteilung, die das System vorschlägt, ist bei **jeder Buchung händisch änderbar**. Das gilt für die Standard-Sphäre der Kategorie, den Aufteilungsschlüssel, die Rücklastschrift mit Gebühren-Split (8.4) und die Sammelbuchung eines Lastschriftlaufs. Bis zum Festschreiben kann die Kasse Zeilen hinzufügen oder entfernen, Beträge zwischen Zeilen verschieben und Kategorie und Sphäre je Zeile frei wählen. Bedingungen sind nur, dass die Summe stimmt (I15) und jede Zeile eine Sphäre hat (I17). Weicht das Ergebnis vom Vorschlag ab, steht beides im Änderungsprotokoll; ein Kommentar ist möglich, aber keine Pflicht. Nach dem Festschreiben geht eine Änderung nur noch per Storno und Neubuchung (I19).

### 10.6 Belegpflicht
„Keine Buchung ohne Beleg.“ Das System setzt diesen Grundsatz durch, ohne die tägliche Arbeit zu blockieren:

- Eine Buchung kann ohne Beleg **erfasst** werden (Status „Beleg fehlt“), aber nicht **festgeschrieben** werden (10.8). Ein Klick auf „fehlt“ im Kassenbuch öffnet den Dialog „Beleg ergänzen“: einen vorhandenen Beleg zuordnen oder einen neuen hochladen.
- Fehlt ein Fremdbeleg, ist ein **Eigenbeleg** möglich: Begründung, Betrag (leer, wenn kein Geld geflossen ist, z. B. beim Ausgleich auf 0; nie 0,00 €), Datum, Aussteller, Bestätigung durch eine zweite Person, wenn die Freigabe „Eigenbeleg“ eingeschaltet ist, sonst Nachkontrolle (5.12, I64) **[A]**. Zu jedem Eigenbeleg erzeugt das System ein **PDF** (Systembeleg) mit allen Angaben, wer ihn wann angelegt hat, und dem Stand der Bestätigung und legt es als Dokument ab; eine handschriftliche Unterschrift ist nicht nötig, weil Anlage, Bestätigung und Berichtigung mit Person und Zeitpunkt im Änderungsprotokoll stehen (GoBD: Nachvollziehbarkeit statt Unterschrift), und das PDF weist darauf hin. Unterschriftsfelder für Aussteller und Bestätigung trägt es nur, wenn der Verein den Vereinsparameter `kassenbuch.eigenbeleg_unterschriftsfelder` einschaltet (Vorgabe aus, papierlos; maßgeblich ist der Tag, an dem das PDF entsteht; schon abgelegte PDFs bleiben unverändert); Bestätigung und Berichtigung ergeben eine neue Version. Eigenbelege von vorher bekommen ihr PDF automatisch nachträglich, auch an festgeschriebenen Buchungen, weil es nur die erfassten Angaben zeigt. Einen Eigenbeleg kann die Kasse auch direkt in der Ansicht einer noch nicht festgeschriebenen Buchung anlegen; er wird im selben Schritt dieser Buchung zugeordnet, und scheitert die Zuordnung, entsteht auch kein Eigenbeleg. Vorgeschlagen werden das Datum der Buchung, der noch nicht durch andere Belege nachgewiesene Betrag mit dem Vorzeichen der Buchung (Sammelbelege zählen nicht mit; ist nichts offen, bleibt der Betrag leer), die Gegenpartei des Kontoumsatzes als Aussteller und der Buchungstext als Information zum Beleg. Die Begründung schreibt die Kasse selbst; die Belegnummer kommt aus dem Geschäftsjahr der Buchung. Nach dem Festschreiben gibt es diesen Weg nicht mehr (I19).
- **Belegarten** (Katalog): Rechnung, E-Rechnung, Quittung, Kontoauszug, Bankmitteilung (z. B. Rücklastschrift), Vertrag, Bescheid, Eigenbeleg, Kassenzählprotokoll, **Systembeleg** (vom System erzeugt, z. B. Lastschriftlauf-Protokoll, Zuwendungsbestätigung, Bewilligungsbescheid).
- **Belegnummer**: fortlaufend je Geschäftsjahr, vom System vergeben, nie wiederverwendet. Format konfigurierbar (z. B. „2026-0042“).
- **Ablage**: digitale Datei(en) am Beleg + optional der physische Ablageort (Ordner, Fach), so wie die Excel-Spalte „abgelegt“ heute. Beim Erfassen eines Belegs kann die Datei auch ein **Dokument sein, das schon im System liegt** (z. B. aus dem Eingang oder einer ZIP-Datei); ein Dokument ohne Art bekommt dabei die Art der Belegart.
- **Informationen zum Beleg**: ein freier Text, woran man den Beleg wiedererkennt (z. B. „Brötchen Sommerfest“). Ohne Eingabe gilt der Dateiname der Datei; vorhandene Belege bekommen ihn einmalig (stornierte nicht). Der Text ist eine Notiz, kein Beleginhalt: Er bleibt wie der Ablageort auch an festgeschriebenen Buchungen änderbar, ohne Begründung, und jeder Stand steht im Änderungsprotokoll.
- **Beleg berichtigen und ersetzen**: Vor dem Festschreiben werden Belegdatum, Aussteller, Betrag, Rechnungsnummer und IBAN mit Begründung berichtigt, auch direkt am Dokument („Ändern“, 11.7). Nach dem Festschreiben bleibt der Beleg, wie er ist (I19). Ist sein Inhalt falsch, storniert „Buchung stornieren und neu erfassen“ die Buchung (10.8) und legt zum selben Dokument einen **neuen Beleg** mit neuer Nummer an; der alte bleibt als Nachweis von Buchung und Storno stehen und verweist auf den neuen („ersetzt durch“). Ein ersetzter Beleg belegt keine weitere Buchung. Je Dokument gibt es höchstens einen gültigen Beleg.
- **Belegsuche**: Jede Auswahl eines Belegs und die Belegliste durchsuchen alle Angaben (Nummer, Art, Aussteller, Informationen, Rechnungsnummer, Datum, Betrag in den üblichen Schreibweisen); bei mehreren Wörtern muss jedes vorkommen.
- **E-Rechnungen**: Seit 2025 müssen Unternehmer im Inland E-Rechnungen empfangen können; ein gemeinnütziger Verein ist das zumindest für wGB und Zweckbetrieb. Weil der Verein regelmäßig Rechnungen stellt und erhält, ist der Empfang voll vorgesehen. Das System nimmt XRechnung und ZUGFeRD an, schlägt Betrag, Datum, Aussteller und Rechnungsnummer aus den strukturierten Daten vor (Rangfolge mit GiroCode und Texterkennung: 10.6.1) und bewahrt die Originaldatei unverändert auf; angezeigt wird eine lesbare Fassung. Die lesbare Fassung erzeugt Fundus bei jedem Ansehen aus der Originaldatei (Kopf, Positionen, Summen, Hinweise); sie wird nicht gespeichert. Das gilt für Belege, Dokumente und für die XML eigener Rechnungen (7.9).
- **Belege mobil erfassen** **[A]**: Belege können mit dem Smartphone fotografiert oder per E-Mail an das Postfach des Vereins geschickt werden. Sie landen im Posteingang (11.6), werden als Beleg klassifiziert und stehen als „unverknüpfte Belege“ auf einer Arbeitsliste und werden in Schritt 4 von 10.7 einer Buchung zugeordnet.
- Belege sind Dokumente im Sinne von Kapitel 5 (versioniert, unveränderlich). Ein falsch gescannter Beleg wird durch eine neue Version ersetzt, die alte bleibt nachvollziehbar.
- Aufbewahrung nach den gesetzlichen Fristen (Buchungsbelege 8 Jahre, Bücher und Aufzeichnungen 10 Jahre, jeweils ab Ende des Kalenderjahres; Übersicht in 17.4), danach Vorschlag zur Löschung.
- Liste **„Buchungen ohne Beleg“** als Arbeitsliste für die Kasse und als Prüfpunkt für die Kassenprüfer.

#### 10.6.1 Eingangsrechnungen automatisch erkennen
Eine Rechnung, die per Postfach, Foto, Upload oder Scanner eingeht, wird nicht abgetippt, sondern **in fester Rangfolge gelesen**. Eine höhere Stufe gilt immer vor einer niedrigeren; die niedrigere füllt nur Felder, die die höhere nicht geliefert hat.

| Stufe | Quelle | Was sie liefert | Verlässlichkeit |
|---|---|---|---|
| **1. Strukturierte Daten** | XRechnung (XML) und ZUGFeRD bzw. Factur-X (XML im PDF) | Aussteller mit Name, Anschrift, USt-IdNr., IBAN; Rechnungsnummer, -datum, Fälligkeit; Netto, Umsatzsteuer, Brutto, Positionen; Zahlungsreferenz | gelesen, nicht geraten; vor der Übernahme gegen das Regelwerk (10.16) geprüft (Summen, Pflichtfelder) |
| **2. GiroCode** (EPC-QR auf der Rechnung, auch im Foto) | QR-Code | Empfängername, IBAN, BIC, Betrag, Verwendungszweck | Zahlungsdaten sicher; IBAN-Prüfziffer wird geprüft, der Name wird mit dem Partner abgeglichen (Empfängerüberprüfung, 7.9) |
| **3. Texterkennung und Lernen** | OCR des Bildes oder PDFs, Regeln und Lernen aus bestätigten Fällen, optional externer Dienst (11.9) | nur die **noch fehlenden** Felder (z. B. Rechnungsdatum, Rechnungsnummer, Leistungsbeschreibung) | nur Vorschlag mit Sicherheitsangabe |

Regeln:
- **Quelle je Feld wird gespeichert** („aus XRechnung“, „aus GiroCode“, „Texterkennung, 87 %“), damit nachvollziehbar bleibt, woher ein Wert kommt.
- **Widersprüche werden gemeldet, nicht aufgelöst.** Weicht z. B. die IBAN im GiroCode von der im XML ab, zeigt Fundus eine Warnung, und die Kasse entscheidet. Kein Wert einer höheren Stufe wird still überschrieben.
- **Prüfungen vor dem Vorschlag:** doppelte Rechnung (gleicher Aussteller und gleiche Nummer, oder gleicher Betrag und gleiche IBAN in kurzer Zeit) und **geänderte IBAN** gegenüber früheren Rechnungen desselben Ausstellers (Schutz vor Rechnungsbetrug). Beides ist eine Warnung, kein Ausschluss.
- **Ergebnis ist ein Entwurf:** Beleg mit den erkannten Daten, Buchungsentwurf (Kategorie, Sphäre und Aufteilung nur als Vorschlag, 10.4) und zum Bezahlen ein GiroCode (10.6.2). Der Mensch bestätigt immer (I35); die Originaldatei bleibt unverändert (Kapitel 5).
- **Datenschutz bei Stufe 3:** In der Vorgabe laufen alle Stufen auf dem eigenen Server. Wählt der Verein Mistral als EU-Dienst (5.12, 11.9; E-41 bis E-43), gehen die **Seitenbilder ungeschwärzt** dorthin, also auch IBAN, Namen und Beträge auf der Seite. Voraussetzungen sind der AV-Vertrag und die Schwellwertprüfung (17.7).
- **Messbar:** Je Stufe wird die Trefferquote geführt (bestätigt, geändert, verworfen), wie bei den Klassifizierungsvorschlägen (11.9). Die Texterkennung ist ein Schalter (Vorgabe aus; Beispielverein ein **[A]**), ebenso der Schwellwert, ab dem ein Vorschlag vorbelegt wird.
- Die Ausgangsseite (eigene Rechnungen mit ZUGFeRD, XRechnung und GiroCode) bleibt in 7.9.

**Umsetzung im Posteingang.** Gelesen wird im Hintergrund, kurz nach dem Eingang, und zwar je **Schriftstück** eines Eingangs (ein Scan kann mehrere Rechnungen enthalten, 11.7):
- **Stufe 3** ist das in 5.12 gewählte Modell (lokal oder Mistral; Vereinsparameter „KI im Posteingang“, Vorgabe aus). Es füllt nur fehlende Felder und schlägt die Kategorie vor; ein Mensch bestätigt immer (I35).
- **Am Beleg** stehen zusätzlich Rechnungsnummer und IBAN des Zahlungsempfängers (verschlüsselt). Bei einer festgeschriebenen Buchung ändern sie sich nicht mehr (I19); berichtigt wird dann über „Buchung stornieren und neu erfassen“ (10.6).
- **Passender Kontoumsatz, von beiden Seiten:** Zu einem Beleg zeigt das System Umsätze mit gleichem Betrag im Zeitraum von 7 Tagen vor bis zu einer einstellbaren Zahl von Tagen nach dem Belegdatum (Vereinsparameter, Vorgabe 60), besser bewertet bei Rechnungsnummer oder Zahlungsreferenz im Verwendungszweck, gleicher IBAN, passendem Namen und zeitlicher Nähe. Umgekehrt zeigt „Buchen“ eines Umsatzes und „Beleg zuordnen“ einer Buchung die passenden Belege zuerst. Zuordnen verknüpft mit der vorhandenen Buchung oder bucht einen offenen Umsatz als Entwurf. Gesucht wird mit den Angaben, die gerade im Formular stehen, nicht nur mit dem ersten Lesevorschlag: Berichtigt die Person Betrag, Belegdatum, Aussteller, Rechnungsnummer oder IBAN, sucht das System neu; ein gewählter Umsatz, der nicht mehr passt, wird durch den nun besten ersetzt oder entfällt.
- **Kategorie:** zuerst aus früheren Buchungen an dieselbe IBAN oder denselben Aussteller (die häufigste), sonst der Vorschlag des Sprachmodells aus den Kategorien des Vereins, jeweils als Vorschlag markiert.
- **Trefferquote:** Nach dem Anlegen des Belegs bleibt vom Vorschlag nur, ob er übernommen oder geändert wurde und welche Felder; die Werte selbst stehen im Beleg.

#### 10.6.2 Rechnung per GiroCode bezahlen

**Rechnungen bezahlen.** Eine erkannte Rechnung, die als Beleg abgelegt ist, muss meist noch bezahlt werden. Fundus überweist nicht selbst; es zeigt der Kasse einen **GiroCode** (EPC-QR „Überweisung“ nach EPC069-12), den die Banking-App liest. So tippt niemand eine IBAN ab.

- **Wo:** Kassenbuch › Belege, Knopf **Bezahlen** an jedem Beleg ohne Buchung, an dem eine IBAN steht. Im Fenster „Ansehen“ eines Dokuments führt ein Knopf dorthin. Recht „Kassenbuch buchen“.
- **Inhalt:** Empfänger = Aussteller (höchstens 70 Zeichen), IBAN, Betrag ohne Vorzeichen, Verwendungszweck = Zahlungsreferenz der Rechnung, dazu „Rechnung <Nr.>“, sonst die Belegnummer (höchstens 140 Zeichen). Daneben dieselben Angaben als Text.
- **Kein Code**, sondern der Grund: IBAN, Aussteller oder Betrag fehlen, IBAN-Prüfziffer falsch, Beleg storniert, ersetzt oder schon mit einer Buchung verknüpft.
- **Warnungen** (rot, Code bleibt): geänderte IBAN beim selben Aussteller (10.6.1), **erste Zahlung an diese IBAN** (kein anderer Beleg, kein Kontoumsatz kennt sie), doppelte Rechnung, schon als bezahlt gekennzeichnet. Bei geänderter oder neuer IBAN vor der Zahlung über bekannte Kontaktdaten nachfragen.
- **Keine Vier-Augen-Freigabe**: Wer „Kassenbuch buchen“ darf, sieht den Code sofort; die Bank verlangt ihre TAN. Der Vereinsparameter `freigabe.auszahlung` gilt weiter nur für Auslagen, Guthaben-Rückzahlungen und Förder-Auszahlungen.
- **„Als bezahlt kennzeichnen“:** Nach der Überweisung vermerkt die Kasse den Beleg als bezahlt (Person, Zeitpunkt); Stand **„überwiesen“**, bis der Kontoumsatz zugeordnet ist. Nur Merkhilfe gegen doppeltes Bezahlen; nachgewiesen ist die Zahlung erst durch die Buchung (I18). Mit Begründung zurücknehmbar (Änderungsprotokoll).
- **Zahlungsreferenz:** Kundennummer oder angegebener Verwendungszweck. Die Erkennung (Stufe 2 und 3) liest sie schon; sie wird jetzt am Beleg gespeichert, gehört zum Beleginhalt (nach Festschreiben fest, I19) und zählt beim Abgleich mit dem Kontoumsatz.
- **Berichtigen** in der Belegliste trägt jetzt auch Rechnungsnummer, Zahlungsreferenz und IBAN nach.
- **Zugriffsprotokoll:** Jedes Öffnen des Codes wird vermerkt (IBAN wird entschlüsselt).

### 10.7 Ablauf: vom Kontoauszug zur festgeschriebenen Buchung

```
1. Import           → Kontoauszug als Datei aus dem Online-Banking einlesen (je Geldkonto)
                      Doppelte Umsätze werden erkannt und nicht doppelt angelegt
2. Vorschlag        → Das System erkennt bekannte Vorgänge und schlägt eine Buchung vor:
                      • Sammelgutschrift eines Lastschriftlaufs
                      • Rücklastschrift (inkl. Gebühren-Split)
                      • Überweisung eines Mitglieds (Forderung über Mitgliedsnummer/Name)
                      • Spende (Spender erkannt, Spende wird angelegt)
                      • Auszahlung einer Bewilligung
                      • Erstattung eines freigegebenen Auslagenantrags (10.13)
                      • Zahlung einer Rechnung (Rechnungsnummer im Verwendungszweck, 7.9)
                      • wiederkehrende Umsätze (Kontoführung, Zinsen) über Regeln
3. Prüfen/Ergänzen  → Kasse bestätigt oder ändert händisch Kategorie, Sphäre, Split, Bezug, Projekt
                      (jeder Vorschlag ist überschreibbar, 10.5)
4. Beleg verknüpfen → Datei hochladen bzw. vorhandenen Beleg wählen; Systembelege automatisch
5. Festschreiben    → spätestens bis zur Festschreibungsfrist (Vorgabe: Ende des Folgemonats, 10.8)
```

- **Bankabruf (wahlweise)**: Statt die Kontoauszugsdatei im Online-Banking herunterzuladen (Schritt 1), kann ein eigener Container auf dem Server des Vereins (AqBanking, Compose-Profil „bank“) die Umsätze per FinTS (PIN/TAN) abrufen. Fundus ist dafür nicht bei der Deutschen Kreditwirtschaft registriert; die Registrierung bringt AqBanking mit. Abgerufen wird automatisch zu den Uhrzeiten des Vereinsparameters `kassenbuch.bankabruf_uhrzeiten` (Vorgabe „06:30, 18:30“, leer = nur auf Knopfdruck) und auf Knopfdruck „Umsätze abrufen“ (Recht „Kassenbuch buchen“), in den Kontoumsätzen und auf der Startseite in der Kachel „Kontenstände“. Der Knopf startet ohne Rückfrage, weil er nur eine Anforderung ablegt und nichts bucht; der frühere Hinweis (Zeitraum, Freigabe in der TAN-App) steht im Tooltip, die Bitte um Freigabe in der Fortschrittszeile. Ohne das Recht ist er ausgegraut. Abgerufen werden jeweils die letzten `kassenbuch.bankabruf_tage` Tage (Vorgabe 14, 1–90). Die Bank liefert camt.052 je Buchungstag; Fundus liest jede Datei wie einen Upload ein (gleiche Prüfungen, Dublettenschutz, Ablage als Dokument „Kontoauszug“, Vorgang „Kontoauszug vom Bankabruf“, Eingangsweg „System“). Unlesbare Dateien bleiben im Austauschordner `fehler/` und werden auf der Seite Kontoumsätze genannt.
  - *Sicherheit:* PIN und Zugang liegen nur im Volume des Bank-Containers, nie in Fundus. Fundus und Bank-Container tauschen nur Dateien aus (Anforderung, Stand, Herzschlag, camt-Dateien); kein Netzweg, kein Docker-Zugriff. Der Container kann keine Zahlungen auslösen. Einen Nur-Lese-Zugang bietet die Bank nicht.
  - *TAN:* Der Umsatzabruf braucht meist keine TAN; verlangt die Bank eine Freigabe (PSD2, alle 90–180 Tage), kommt sie als Anfrage in die TAN-App (pushTAN ohne Codeeingabe). Die Seite zeigt „Bitte den Abruf in der TAN-App der Bank freigeben“.
  - *Überwachung:* Herzschlag des Containers als Datei (wie beim Hintergrunddienst, 18.2). Schweigt er über 2 Minuten, während Uhrzeiten eingetragen sind, zeigt die Verwaltung im Echtbetrieb einen roten Streifen.
  - *Betrieb:* Das Image des Bank-Containers baut die CI gleichzeitig mit dem Fundus-Image und legt es mit denselben Tags in die Registry (Image `fundus-bank`). Ein normales `docker compose pull` holt es mit; vorher baute es der Server selbst, und nach einem `docker system prune` fehlte es. Zugang und PIN liegen im Volume, nicht im Image, und bleiben bei jedem Update erhalten. Das Fundus-Image bleibt frei von GPL-Bibliotheken (eigenes Image, eigener Prozess).
  - Der Kontoauszug camt.053 bleibt der Nachweis der Bank und kann zusätzlich hochgeladen werden (Vollständigkeitsprüfung über den Endsaldo).
- **PDF-Kontoauszug der Bank**: Den monatlichen Auszug als PDF lädt die Kasse unter Kontoumsätze hoch („Kontoauszug einlesen“, auch mehrere auf einmal) oder ordnet ihn unter Dokumente ein (11.7). Er ist der **Nachweis** zu den Umsätzen, nicht ihre Quelle: Umsätze entstehen nur aus camt, nie aus einer PDF. Ein automatischer Abruf der PDFs ist nicht vorgesehen, weil die Bank ihn für den Zugang freischalten müsste.
  - *Erkennen:* Fundus liest Konto (IBAN), Auszugsnummer mit Jahr, Zeitraum und Endsaldo aus dem Text der PDF, auf dem eigenen Server und **ohne KI**. Der Zeitraum beginnt am Tag nach dem ersten genannten Kontostand und endet am Tag des letzten. Was nicht eindeutig ist, bleibt leer und wird abgeschrieben; eine gescannte PDF ohne Text geht so auch.
  - *Prüfen:* Die Angaben stehen ausgefüllt neben der Vorschau. Gespeichert wird erst, was die Kasse bestätigt hat, denn ein Kontoauszug ist danach unveränderlich (10.3). Bis dahin bleibt die PDF ein offenes Dokument.
  - *Schon abgelegte PDFs* erfasst die Kasse nachträglich in der Ablage, auch mehrere nacheinander und auch, wenn sie schon Beleg sind; Beleg und Buchungen bleiben unberührt. Von selbst verbindet Fundus sie nicht, weil die Prüfung fehlte.
  - *Konto:* Die IBAN im Auszug entscheidet. Gibt es dazu kein Geldkonto oder ist ein anderes gewählt, speichert Fundus nichts und sagt warum.
  - *Kontoabgleich:* Der Endsaldo wird auf Wunsch (Haken, vorbelegt) im selben Schritt als Kontoabgleich erfasst. Weicht er vom Bestand in Fundus ab, ist wie sonst eine Erklärung Pflicht.
  - *Vollständigkeit:* Jede Auszugsnummer gibt es je Konto und Jahr nur einmal. Fehlt zwischen zwei erfassten eine Nummer, weist Fundus nach dem Speichern darauf hin.
  - *Verweise:* Die PDF zeigt alle Umsätze ihres Kontos in ihrem Zeitraum, auch später eingelesene; jeder Umsatz führt zum PDF-Auszug, sonst zur camt-Datei. Im Kassenprüfungspaket (10.14) liegen die PDFs bei den Kontoauszügen.
- **Buchen eines Umsatzes**: Das Buchungsdatum ist der Tag des Umsatzes und beim Buchen nicht änderbar; der Verein rechnet nach Zahlungsfluss, so stimmen Kassenbuch und Kontoauszug an jedem Tag überein. Die erste Buchungszeile trägt den Umsatzbetrag, auch ohne Kategorie. Ergeben die Zeilen den Umsatzbetrag nicht, steht darunter eine **Restzeile** mit genau dem noch nicht verteilten Betrag, die beim Tippen mitrechnet; mit einer Kategorie ist der Rest verteilt, ist nichts mehr offen, verschwindet sie. Dasselbe gilt beim Ändern der Zeilen einer erfassten Buchung. Belege erscheinen in jeder Auswahl mit Nummer, Art, Aussteller, Datum, Betrag und Rechnungsnummer.
- **Mehrere Umsätze gemeinsam buchen**: Geht eine Zahlung wegen eines Überweisungslimits in Teilen raus (z. B. 1.500 € und 2.000 € für eine Förderung über 3.500 €), markiert die Kasse alle Teile in der Klärungsliste und bucht sie mit „Gemeinsam buchen“ als **eine Buchung**. Der Dialog ist derselbe wie beim Buchen eines Umsatzes, mit der Summe als Betrag. So hängt der Beleg einmal an der Buchung, und Projekt und Berichte zeigen eine Ausgabe statt zwei. Die Umsätze dürfen an verschiedenen Tagen und Konten liegen; **Buchungsdatum ist der Tag des letzten Umsatzes**, denn erst dann ist die Zahlung vollständig. Einnahmen und Ausgaben gemischt gehen nicht: Geld zwischen eigenen Konten ist ein Geldtransfer, alles andere wird einzeln gebucht. Belegvorschläge suchen nach der Summe; dasselbe gilt später für „Beleg zuordnen“ an einer Buchung mit mehreren Umsätzen. Einen Umsatz nachträglich in eine bestehende Buchung zu ziehen, gibt es nicht: Dafür wird die Buchung verworfen (vor dem Festschreiben) oder storniert und neu gebucht.
- **Eine Buchung bearbeiten**: Die Ansicht einer Buchung ist der Arbeitsplatz für die Schritte 4 und 5. Darin geht alles, was mit der Buchung möglich ist: Beleg zuordnen oder hochladen, **Eigenbeleg anlegen und zuordnen** (10.6), einen Beleg wieder lösen (nur vor dem Festschreiben, mit Begründung), Dokument anhängen oder lösen, einen Eigenbeleg bestätigen (durch eine zweite Person), Zeilen ändern, korrigieren, verwerfen, festschreiben und nach dem Festschreiben stornieren. Es erscheinen nur die Schritte, die im jeweiligen Stand möglich sind. Jeder Schritt steht dort, wo er wirkt : Oben stehen nur die Schritte für die ganze Buchung (Festschreiben als hervorgehobener nächster Schritt, Korrigieren, Zeilen ändern, Verwerfen bzw. Stornieren); Zuordnen, Hochladen und Eigenbeleg stehen in der Überschrift der Belege, Anhängen in der Überschrift der weiteren Dokumente. Die übrigen Knöpfe sind unauffällig, damit der nächste Schritt sofort erkennbar ist. Die Ansicht zeigt die **Summe der Belege** gegen den Buchungsbetrag mit dem Hinweis auf eine Abweichung (keine Sperre, 10.8); Belege, die an mehreren Buchungen hängen (z. B. ein Kontoauszug), sind als Sammelbeleg gekennzeichnet und zählen nicht mit. Ein zweiter Reiter zeigt die **Änderungen** an der Buchung aus dem Änderungsprotokoll (wer, wann, Vorgang, Begründung). Für die Monatsarbeit lässt sich in der Reihenfolge der Liste zur vorigen und nächsten Buchung blättern; **Festschreiben und nächste** öffnet nach dem Festschreiben die nächste noch nicht festgeschriebene Buchung. Die Liste der Buchungen bleibt einzeilig und zeigt je Buchung nur Ansehen, Festschreiben und ein Menü mit den übrigen Schritten, damit sie auch auf einem kleinen Bildschirm (1366×768) übersichtlich ist (19).
- **Buchen und nächster**: Im Dialog „Umsatz buchen“ steht neben „Buchen“ der Knopf „Buchen und nächster“. Er bucht und öffnet gleich den nächsten offenen Umsatz der Liste, in deren Reihenfolge und mit deren Filtern. Ist kein Umsatz mehr offen, meldet Fundus das und schließt den Dialog.
- **Beitrag beim Buchen zuordnen** (7.5): Passt ein offener Eingang eindeutig zu einer offenen Forderung, zeigt „Umsatz buchen“ unten „Beitrag gleich zuordnen: …“ schon angehakt und belegt die Buchungskategorie der Beitragsart vor. Eindeutig heißt: Es gibt genau einen Vorschlag, oder der beste hat mehr Punkte als der zweite. Buchung und Zahlung entstehen in einer Transaktion. Zugeordnet wird höchstens der offene Betrag; ein Mehrbetrag bleibt als Rest (7.10). Die Sammelaktion „Als Beitrag buchen“ bucht jeden markierten Eingang mit eindeutigem Vorschlag und ordnet ihn zu, je Eingang in einer eigenen Transaktion. Übersprungen und mit Grund genannt werden Eingänge ohne eindeutigen Vorschlag, Überzahlungen, Ausgaben, schon gebuchte Umsätze und Beitragsarten ohne Kategorie. Recht: Kassenbuch buchen und Mitglieder sehen.
- **Entgelt der Bank als eigene Zeile** (8.4, Beispiel 1 in 10.4): Nennt der Kontoauszug an einer Abbuchung ein Entgelt der Bank, legt „Umsatz buchen“ zwei Zeilen an, den Betrag ohne Entgelt und das Entgelt mit der Kategorie aus „Buchungskategorien für Entgelte der Bank“. Nur ein Vorschlag (10.5).
- **Geldspende beim Buchen** (9.1): Steht in einer Buchungszeile eine der Kategorien aus dem Vereinsparameter `spenden.kategorien` (5.12), erscheinen „Als Geldspende erfassen“ (angehakt), „Spender“ (leer heißt anonym; „+“ legt die Person an, 6.4) und „Zweckbindung“. Buchung und Spende entstehen in einer Transaktion, je Spendenzeile eine Spende. Den Spender schlägt Fundus nur vor (I35). Gesucht wird in dieser Reihenfolge: zuerst die Person früherer Spenden mit derselben IBAN, dann der einzige Inhaber einer Bankverbindung mit dieser IBAN, zuletzt frühere Spenden unter demselben Namen. Im Fenster einer Buchung steht „Spende erfassen“ unter dem Eingang, solange zu einer Einnahme noch keine Spende erfasst ist.
- **Rückläufer übernehmen** (8.4): Erkennt Fundus einen Umsatz als Rückläufer einer eigenen Lastschrift (an der Ende-zu-Ende-Referenz, und es gibt noch keine Rücklastschrift dazu), zeigt die Zeile in den Kontoumsätzen den Link „Als Rücklastschrift übernehmen“. Er öffnet die Übernahme mit genau diesem Umsatz vorgewählt. Recht: Lastschriftlauf erstellen, sonst ausgegraut.
- **Listen zeigen beim Öffnen, was zu tun ist**: Kontoumsätze, Kassenbuch und Belege öffnen mit dem Filter „Stand: zu erledigen“: Umsätze ohne Buchung (Klärungsliste), nicht festgeschriebene Buchungen, Belege ohne Buchung oder ohne Bestätigung (ohne stornierte). Der Filter ist sichtbar und mit einem Klick abgewählt; es gibt keinen versteckten „Arbeitsmodus“. Links aus Arbeitslisten, Berichten und Prüfpfaden bringen ihren eigenen Filter mit und zeigen auch Erledigtes.
- **Buchung nachvollziehen, ohne die Seite zu verlassen**: Aus der Ansicht einer Buchung öffnet sich, was zu ihr gehört, als Fenster darüber; Schließen führt zur Buchung zurück. Ein **Kontoumsatz** zeigt alle Angaben der Bank (Konto, Buchungstag, Wertstellung, Gegenpartei mit IBAN, Verwendungszweck, Bank- und Ende-zu-Ende-Referenz, Herkunft, bei Rückgaben den Grund) und darunter den eingelesenen Auszug, aus dem er stammt, mit allen Umsätzen; der eigene ist hervorgehoben. Ein **Beleg** oder ein **angehängtes Dokument** zeigt die Datei in derselben Vorschau wie unter Dokumente (11.7), nur zum Ansehen, mit Herunterladen, In neuem Tab öffnen und dem bewussten Sprung „Unter Dokumente öffnen“ zum Einordnen; ein Papierbeleg ohne Datei führt weiter zur Belegliste. **Storno und stornierte Buchung** wechseln im selben Fenster, auch wenn die Filter der Liste die andere Buchung ausblenden. Nur der Partner einer Buchungszeile bleibt ein Sprung zur Partneransicht. Gezeigt wird nur, was zur Buchung gehört und was die Person sehen darf (4.3).
- **Informationen zur Buchung**: ein freier Text zur Erläuterung, z. B. „Beleg 2027-0013 ist dieselbe Rechnung wie 2027-0012, versehentlich doppelt angehängt“ oder eine geklärte Rückfrage der Kassenprüfung. Er ist eine Notiz, kein Buchungsinhalt: Wie „Informationen zum Beleg“ (10.6) bleibt er auch an einer festgeschriebenen oder stornierten Buchung und im abgeschlossenen Geschäftsjahr änderbar, ohne Begründung; jeder Stand steht im Änderungsprotokoll. Datum, Art, Buchungstext, Zeilen, Umsätze und Belege bleiben nach dem Festschreiben unveränderlich (I19). Der Text steht in der Ansicht der Buchung, als Symbol mit Tooltip in der Liste, wird von der Suche gefunden und steht im Kassenbuch des Kassenprüfungspakets (10.14). Hängen zwei Belege mit derselben Datei an einer Buchung (11.7), weisen Liste und Ansicht darauf hin; erklärt wird das in diesem Text, ein Storno ist dafür nicht nötig.
- **Laufende Nummer der Buchung:** Sie zeigt die Reihenfolge der Erfassung (Journal), nicht die des Buchungsdatums; bei einer Nacherfassung können spätere Bewegungen also vor früheren stehen. Lücken entstehen nur durch verworfene, noch nicht festgeschriebene Buchungen, die im Änderungsprotokoll stehen. Lückenlos je Geschäftsjahr ist die Belegnummer (10.6, I20).
- **Barkasse**: Barbewegungen werden von Hand und **tagesgenau** erfasst (§ 146 Abs. 1 AO). An jedem Tag mit Barbewegung, z. B. nach einem Fest, entsteht ein **Kassenbericht mit Zählung** (Zählprotokoll als Beleg, I51); ohne Bewegung wird mindestens monatlich gezählt. Ein negativer Kassenbestand ist ausgeschlossen (I48), weil er immer auf einen Erfassungsfehler hinweist. Differenzen werden als eigene Buchung erfasst, nie stillschweigend ausgeglichen.
- **Zahlungsdienste und Spendenplattformen** werden derzeit nicht genutzt (9.1). Falls doch: Jeder Dienst ist ein eigenes Geldkonto (10.9). Seine Transaktionsliste wird wie ein Kontoauszug importiert. Gebühren, die der Dienst einbehält, werden als eigene Buchungszeile erfasst (Splitt wie bei der Rücklastschrift), damit die Spende in voller Höhe erscheint. Die Auszahlung des Dienstes auf das Girokonto ist ein Geldtransfer.
- **Nicht zuordenbare Umsätze** landen in der Klärungsliste (wie in Kapitel 7.5).
- **Kontoabgleich**: Je Geldkonto wird regelmäßig der Saldo laut Bank mit dem Saldo laut System verglichen und das Ergebnis protokolliert. Weil das System die Umsätze direkt aus dem Auszug übernimmt, sollte die Differenz immer 0 sein; bei Barkasse und manuell erfassten Konten ist der Abgleich die wichtigste Kontrolle.

### 10.8 Festschreibung, Korrektur, Jahresabschluss
- **Festschreiben**: Festgeschriebene Buchungen sind unveränderlich. Korrektur nur durch **Storno** (Gegenbuchung mit Verweis) und neue Buchung. *Warum:* Das ist die Erwartung von Finanzamt und Kassenprüfern (Unveränderbarkeit, Nachvollziehbarkeit) und passt zu Grundsatz G5.
- **Vor dem Festschreiben** ist eine Buchung noch ein Entwurf. Die Kasse kann ihre Zeilen ändern oder sie **verwerfen**, einzeln oder mehrere markierte auf einmal (alle oder keine), jeweils mit Pflicht-Begründung. Die Umsätze stehen danach wieder auf der Klärungsliste. **Korrigieren** verbindet beides für eine falsch erfasste Buchung, etwa einen Geldtransfer, der eine Einnahme war: Die Buchung wird verworfen und ihre Umsätze öffnen sich sofort zum Neubuchen; bei einem Umsatz direkt der Dialog „Umsatz buchen“. Belege und Anlagen bleiben erhalten und lassen sich der neuen Buchung wieder zuordnen. Die Buchungsart einer bestehenden Buchung wird nie geändert. *Warum:* Die GoBD verlangen Unveränderbarkeit erst ab der Festschreibung; davor genügt, dass jede Änderung nachvollziehbar ist. Das leistet das Änderungsprotokoll mit Begründung (G10). Eine Storno-Buchung ist nie ein Entwurf, sie wird sofort festgeschrieben.
- **Festschreibungsfrist** (Vereinsparameter mit Leitplanke): Buchungen werden spätestens zum Ende des Folgemonats festgeschrieben, damit die Aufzeichnungen zeitgerecht sind (GoBD). Was länger offen ist, steht auf der Arbeitsliste „Festschreibung überfällig“ (I50).
- **Automatisch festschreiben.** Wahlweise schreibt Fundus jeden Abend die Buchungen fest, deren Festschreibungsfrist an diesem Tag endet oder schon abgelaufen ist (Vereinsparameter `kassenbuch.festschreibung_automatisch`, Ja/Nein, finanziell, **Vorgabe aus**). Jede Buchung für sich: Fehlt der Beleg, bleibt sie offen und auf „Festschreibung überfällig“. An der Buchung steht statt einer Person „automatisch nach Frist“, das Änderungsprotokoll nennt die Quelle „System“. Eingeschaltet verzichtet der Verein darauf, dass eine Person jede Buchung vor dem Festschreiben noch einmal ansieht; darum ist es aus, bis der Vorstand es bewusst einschaltet.
- **Geschäftsjahr**: Status offen → in Prüfung → abgeschlossen (Reiter Kassenbuch › Abschluss, Recht „Geschäftsjahr abschließen“, Vorgabe Kasse und Vorsitz). Prüfung und Abschluss gehen **erst nach dem letzten Tag** des Jahres; auch die Datenbank lehnt sie vorher ab. *Warum:* Der Abschluss ist endgültig; zu früh gesetzt, ließe sich im laufenden Jahr nichts mehr buchen.
  - **Zur Prüfung geben** übergibt das Jahr der Kassenprüfung. Gebucht werden darf weiter; verlangt die Prüfung Nacharbeit, öffnet **Wieder öffnen** es mit Begründung.
  - **Abschließen** verlangt eine Grundlage (z. B. „Kassenprüfung am … ohne Beanstandung“) und dass alle Kontoumsätze des Jahres gebucht sind. Vorher zeigt Fundus als Hinweis, welche Buchungen noch nicht festgeschrieben sind und für welche Geldkonten der Kontoabgleich zum Jahresende fehlt.
  - Mit dem Abschluss werden alle Buchungen festgeschrieben; fehlt einer der gültige Beleg (I18), wird nicht abgeschlossen. Der Endbestand je Geldkonto wird zum Anfangsbestand des Folgejahres (der „Kontostand 31.12.2025“ der Excel).
  - **Freigabe Jahresabschluss** (5.12): eingeschaltet beantragt die erste Person, eine zweite schließt ab oder lehnt mit Grund ab (I63); ausgeschaltet gilt der Abschluss sofort und kommt in die Nachkontrolle (I64).
  - **Abgeschlossen ist endgültig**: kein Buchen mehr (I12), kein Zurücksetzen, kein Löschen; die Datenbank sichert das. Fehler werden im Folgejahr als Vorjahreskorrektur gebucht. *Warum:* Nach Prüfung und Entlastung darf sich das geprüfte Jahr nicht mehr ändern (GoBD, Unveränderbarkeit).
- **Kassenprüfung**: Kassenprüfer bekommen für das Geschäftsjahr lesenden Zugriff auf Kassenbuch, Belege, Kontoabgleiche, Lastschriftläufe und Beschlüsse; eigene Prüfungsvermerke im System gibt es nicht, das Ergebnis steht im Prüfbericht (10.14). Der Prüfbericht ist ein Dokument; die Entlastung durch die Mitgliederversammlung ein Beschluss.
- **Start des Kassenbuchs**: zu **Beginn eines Geschäftsjahres**, ohne Übernahme der Vorjahre. Beginn des Geschäftsjahres und Startjahr sind Einrichtungsparameter (5.12, 21.2); ein vom Kalenderjahr abweichendes Geschäftsjahr ist möglich. Beispielverein: Start zum **01.01.2027**. Erfasst werden **Eröffnungssalden** zum Ende des Vorjahres:
  - je Geldkonto der Bestand laut Kontoauszug bzw. Kassenzählung (aus der heutigen Excel, beim Beispielverein zum 31.12.2026; Beispiel: Gesamtvermögen 25.000,00 € zum 31.12.2025 aufgeteilt auf die Konten);
  - je **Rücklage** der Stand als Eröffnungsbewegung mit Verweis auf den ursprünglichen Beschluss;
  - offene Beitrags- und sonstige Forderungen als **Eröffnungsforderungen** (Entstehungsgrund „Übernahme“) **[A]**.
  Die Excel-Tabelle der Vorjahre wird als Dokument abgelegt (Aufbewahrungsfrist 17.4), damit Kassenprüfer und Finanzamt sie finden.
- **Start 2027: Excel zuerst, dann Nacherfassung** (Entscheidung des Beispielvereins, 17.11.2026). Fundus geht als Gesamtpaket in Betrieb (21.4), nicht vorab nur mit dem Kassenbuch. Weil das bis zum 01.01.2027 nicht zu schaffen ist, gilt als **Regelfall**:
  1. **Ab 01.01.2027 Excel, mit einer Vorlage aus Fundus:** Das Kassenbuch wird übergangsweise in Excel geführt, aber nicht in der bisherigen Tabelle, sondern in einer **leeren Kassenbuch-Vorlage, die Fundus selbst exportiert** (Kassenbuch-Tabellenformat, 18.3). Dafür wird vor dem Jahreswechsel eine Vorab-Installation eingerichtet, die nur die Werte für das Kassenbuch enthält: Geldkonten und Belegnummernformat sowie **Startwerte** für Kategorien, Sphären und Aufteilungsschlüssel (21.2 E8, E9). Die Startwerte müssen nicht endgültig sein. Diese Installation ist noch kein Produktivbetrieb; sie wird später zur Produktivinstallation ausgebaut, die Einstellungen bleiben erhalten. Die Vorlage hat dieselben Spalten wie der Kassenbuch-Export und **Auswahllisten** für Geldkonto, Kategorie, Sphäre und Aufteilungsschlüssel, damit nur Werte eingetragen werden, die Fundus kennt. Kategorien, Sphären und Aufteilungsschlüssel bleiben in der Übergangszeit frei konfigurierbar. Wer eine neue Kategorie braucht, legt sie in der Vorab-Installation an und exportiert die Vorlage bei Bedarf neu, oder trägt den Wert vorerst frei ein. Unstimmigkeiten werden erst beim Einlesen aufgelöst (Schritt 3). Belege werden wie bisher abgelegt und schon mit Belegnummern im künftigen Format von Fundus versehen (z. B. „2027-0001“), damit die Nummern später übernommen werden können und lückenlos bleiben (I20). Beitrags- und Lastschriftläufe laufen bis zur Inbetriebnahme im Altsystem.
  2. **Inbetriebnahme von Fundus** (geplant Ende Februar bzw. März 2027 **[A]**): Geschäftsjahr 2027 und Kassenbuch beginnen in Fundus trotzdem am 01.01.2027, mit den Eröffnungssalden zum 31.12.2026. Mitglieder, Mandate und Beitragsvereinbarungen werden zum Inbetriebnahmetag übernommen (6.5), mit dem Datum des letzten Lastschriftlaufs im Altsystem.
  3. **Nacherfassung:** Die Kontoumsätze ab 01.01.2027 werden aus den Kontoauszugsdateien der Bank eingelesen (sie liegen vollständig vor) und gebucht. Die ausgefüllte Excel-Vorlage wird **im Kassenbuch-Tabellenformat eingelesen** (18.3), mit Vorschau und Prüfprotokoll wie beim Altdatenimport (6.5): Zeilen zu Bankkonten werden den eingelesenen Kontoumsätzen zugeordnet und liefern Kategorie, Sphäre, Aufteilung und Belegnummer; Zeilen der Barkasse werden als Buchungen übernommen. Zeilen ohne passenden Kontoumsatz und Kontoumsätze ohne Zeile listet das Prüfprotokoll zur Klärung auf. Werte, die sich seit dem Export der Vorlage geändert haben, werden über die **Zuordnung alt → neu** aufgelöst (18.3); Aufteilungsschlüssel gelten mit den Anteilen am Buchungsdatum. Jede nacherfasste Buchung trägt ihr echtes Buchungsdatum, das Änderungsprotokoll zeigt das Erfassungsdatum und die Herkunft „Nacherfassung“. Die Belege werden mit ihren schon vergebenen Nummern verknüpft.
  4. **Abgleich und Abschluss der Übergangszeit:** Ein Kontoabgleich je Geldkonto zum Inbetriebnahmetag belegt, dass Excel und Fundus übereinstimmen (10.7). Erst danach werden die nacherfassten Buchungen festgeschrieben; die Festschreibungsfrist (I50) gilt für die Übergangszeit ab dem Inbetriebnahmetag. Die Excel-Tabelle 2027 wird als Dokument abgelegt und in der Verfahrensdokumentation (19.1) als Vorsystem der Übergangszeit beschrieben.
  5. **Ab dem Inbetriebnahmetag** wird nur noch in Fundus gebucht; die Excel-Tabelle wird geschlossen.
  Verzögert sich die Inbetriebnahme, verlängert sich nur die Excel-Phase; das Verfahren bleibt gleich. Spätestens vor der Kassenprüfung für 2027 muss das ganze Jahr in Fundus erfasst sein.
- Buchungen mit Datum in einem abgeschlossenen Jahr sind nicht mehr möglich (Integritätsregel I12). Ein im Februar entdeckter Fehler aus dem Vorjahr wird im laufenden Jahr korrigiert, verweist auf die ursprüngliche Buchung und trägt das Kennzeichen **Vorjahreskorrektur**. Die Jahresberichte weisen Vorjahreskorrekturen gesondert aus, damit das Sphärenergebnis des laufenden Jahres nicht verzerrt wird und das des Vorjahres nachvollziehbar berichtigt werden kann (10.14).

**Begründungsfelder** (1.12.2026; zu G10): Die Pflichtfelder „Begründung“ (Korrektur, Storno) und „Grund“ (Ablehnung, Verwerfen, Widerruf) sehen überall gleich aus: zwei Zeilen, höchstens 2000 Zeichen und ein Hinweis, wo der Text steht.

### 10.9 Vermögen, Rücklagen und Mittelverwendung
- **Geldkonten** sind Stammdaten des Vereins, in beliebiger Zahl und Art. Beispielverein: **Girokonto, Kündigungsgeld (90 Tage), Barkasse** (u. a. für Bargeld bei Festen). Das Dateiformat der Kontoauszüge ist je Geldkonto eingestellt (Vorgabe CAMT.053, 5.12). Jedes Konto hat Art, Bezeichnung, Bankdaten, ggf. Kündigungsfrist (z. B. 90 Tage), Anfangsbestand je Geschäftsjahr.
- **Kontostand** und **Gesamtvermögen** werden immer abgeleitet, zu jedem Stichtag.
- **Rücklagen** (beim Verein vorhanden): Ein Förderverein darf unter bestimmten Voraussetzungen Mittel zurücklegen (§ 62 AO, z. B. Projektrücklage für ein konkretes, beschlossenes Vorhaben, freie Rücklage). Rücklagen sind **keine Konten**, sondern eine Zweckbindung eines Teils des Vermögens: Bildung und Auflösung sind Ereignisse mit Verweis auf einen Vorstandsbeschluss. So kann der Verein zeigen, welcher Teil des Vermögens gebunden und welcher frei ist.
  - **Arten** (§ 62 Abs. 1 AO): *Zweckrücklage* (Nr. 1, für ein konkretes Vorhaben, mit Pflichtangabe „Verwendung geplant bis“, weil das Finanzamt eine Zeitvorstellung verlangt), *Wiederbeschaffungsrücklage* (Nr. 2, Ersatz von Geräten) und *freie Rücklage* (Nr. 3). Die Art ist unveränderlich. Eine Rücklage hat Bezeichnung, Zweck, optional ein Projekt (10.11) und einen Beschluss.
  - **Bewegungen** (nur anfügen, nie ändern): *Eröffnung* (Stand aus der Zeit vor Fundus, mit dem ursprünglichen Beschluss oder einem Nachweis, 10.8), *Bildung* (immer mit Vorstandsbeschluss), *Auflösung wegen Verwendung* (die Ausgabe selbst steht im Kassenbuch), *Auflösung wegen Wegfall des Zwecks* (mit Beschluss; die Mittel sind dann wieder zeitnah zu verwenden) und *Storno* einer falsch erfassten Bewegung. Der **Stichtag** einer Bewegung bestimmt das Geschäftsjahr, aus dessen Mitteln gebildet wird; meist ist es der letzte Tag des Jahres, auch wenn der Vorstand erst im Folgejahr beschließt. Der Stand ist die Summe der Bewegungen und darf an keinem Tag unter 0 fallen.
  - **Empfehlungen.** Beim Bilden einer freien Rücklage schlägt Fundus den **Höchstbetrag** vor: ein Drittel des Überschusses aus der Vermögensverwaltung plus 10 % der übrigen zeitnah zu verwendenden Mittel (Einnahmen des ideellen Bereichs, Überschüsse aus Zweckbetrieb und wirtschaftlichem Geschäftsbetrieb; Verluste zählen als 0), dazu, was in den zwei Vorjahren nicht ausgeschöpft wurde (Nachholung), abzüglich des schon Gebildeten. Die Rechnung steht im (i) am Betrag. Beim Auflösen einer Zweckrücklage mit Projekt schlägt Fundus die **Ausgaben des Projekts seit der Bildung** vor, abzüglich schon aufgelöster Beträge, höchstens den Stand. Die Kasse bestätigt oder ändert den Betrag.
  - **Warnungen statt Sperren:** Bildung nach Ablauf der Frist (Beschluss später als zwei Jahre nach dem Ende des Geschäftsjahres, § 62 Abs. 2 AO), freie Rücklage über dem Höchstbetrag, Rücklagen zusammen höher als das Geldvermögen am Stichtag. Zweckrücklagen, deren geplante Verwendung vorbei ist und die noch Mittel binden, stehen als Arbeitsliste „Zweckrücklagen überfällig“ auf der Startseite.
  - **Gebunden und frei verfügbar.** Das Geldvermögen aller Geldkonten teilt sich an jedem Stichtag in drei Teile: *durch Rücklagen gebunden* (Stand aller Rücklagen, nur mit eingeschaltetem Rücklagenmodul); *zweckgebundene Spenden, noch nicht verwendet* (je Projekt die nicht stornierten Geldspenden mit diesem Projekt als Zweckbindung bis zum Stichtag minus die Ausgaben des Projekts, Buchungszeilen der vier Sphären, bis zum Stichtag, nie unter 0; bindet eine Rücklage desselben Projekts schon Geld, wird ihr Stand abgezogen, kein Doppelzählen; Sach- und Aufwandsspenden zählen nicht); *frei verfügbar* (der Rest). Dieselbe Rechnung gilt in „Steuer und Finanzen“ (Vermögensübersicht, 10.14) und in der Vermögensstatistik (16). Die Zeile „zweckgebundene Spenden“ erscheint nur, wenn es solche gibt.
  - **Anzeige:** Kassenbuch › Rücklagen (Stand heute, Bewegungen, Aktionen *Bilden*, *Auflösen*, *Ändern ab*, *Bewegung stornieren*); aufgelöste Rücklagen mit Stand 0 € blendet die Liste aus; der Filter „Zeigen › auch aufgelöste (0 €)“ holt sie zurück. Eine Rücklage ohne jede Bewegung (frisch angelegt) bleibt sichtbar. Ein Beenden oder Löschen gibt es nicht: Bewegungen und Beschlüsse bleiben als Nachweis erhalten (GoBD), und eine Wiederbeschaffungsrücklage wird oft später wieder gebildet; dann erscheint sie von selbst wieder. Rücklagenspiegel und Kassenprüfungspaket bleiben unberührt; die Projektliste zeigt, was für ein Projekt gebunden ist. Recht „Rücklagen bilden und auflösen“ (Vorgabe Vorsitz, Stellvertretung, Kasse); sehen dürfen auch alle mit „Finanzen in Summen sehen“. Funktionsschalter „Rücklagen nach § 62 AO führen“ (5.12).
- **Mittelverwendung**: Für Vereine mit jährlichen Einnahmen bis 100.000 € (seit 2026; bis 2025: 45.000 €; Wert aus 10.16) entfällt die Pflicht zur zeitnahen Mittelverwendung; darüber muss sie nachgewiesen werden. **Fundus zeigt die Mittelverwendungsrechnung immer** im Bericht „Steuer und Finanzen“ und sagt dazu, ob der Nachweis Pflicht ist. Je Geschäftsjahr: Mittelvortrag aus dem Vorjahr, zufließende Mittel (Einnahmen des ideellen Bereichs, Ergebnis der Vermögensverwaltung, des Zweckbetriebs und des wirtschaftlichen Geschäftsbetriebs), satzungsgemäße Verwendung (Ausgaben des ideellen Bereichs), Zuführung zu und Auflösung von Rücklagen, Mittelvortrag ins Folgejahr. Mittel eines Jahres sind bis zum Ende des zweiten Folgejahres zu verwenden; verbraucht werden die ältesten zuerst, aufgelöste Rücklagen zählen wie Mittel des Jahres der Auflösung. Die Rechnung weist aus, was bis Ende des Folgejahres zu verwenden ist und was nicht fristgerecht verwendet wurde. Vereinfachungen: Mittel aus der Zeit vor Fundus sind nicht enthalten, Investitionen zählen nur, soweit sie im ideellen Bereich gebucht sind.

### 10.10 Auswertungen aus dem Kassenbuch
| Auswertung | Inhalt | Zweck |
|---|---|---|
| **Kassenbuch (Excel-Ansicht)** | wie heute: Belegnr., Kategorie, Datum, Zweck, Ausgabe, Einnahme, Kontostände, Gesamtvermögen, Sphärenspalten | Gewohnte Übersicht, Druck, Export |
| **Einnahmen/Ausgaben je Sphäre** | Summen je Sphäre und Kategorie, Ergebnis je Sphäre | Grundlage für Steuererklärung und Jahresbericht |
| **Überwachung wGB-Grenze** | laufende Summe der Einnahmen im wirtschaftlichen Geschäftsbetrieb gegen die Besteuerungsgrenze | Warnung, bevor die Grenze erreicht wird (Warnschwelle einstellbar, Vorgabe 80 %, 5.12) |
| **Kontoentwicklung** | Anfangsbestand, Zu- und Abgänge, Endbestand je Geldkonto | Kassenprüfung |
| **Buchungen ohne Beleg / ohne Festschreibung** | Arbeitslisten | Belegpflicht |
| **Fördermittelverwendung** | Auszahlungen je Antrag/Fördertopf, mit Belegen | Bericht an MV, Nachweis gegenüber Finanzamt |
| **Rücklagenspiegel** | Anfangsstand, Bildung, Auflösung, Endstand je Rücklage mit Beschlüssen; freie Rücklage „noch möglich“ | Vorstand, Finanzamt |
| **Projektabrechnung** | Einnahmen und Ausgaben je Projekt, aufgeteilt nach Sphäre | „Was hat das Schulfest gebracht?“, Nachweis zweckgebundener Spenden |
| **Plan-Ist-Vergleich** | Haushaltsplan gegen Ist und Vorjahr, je Kategorie und Projekt | Vorstand, MV |
| **Auslagen und Pauschalen** | Erstattungen und Pauschalen je Person und Jahr, Pauschalen gegen Grenzwert | Kasse |
| **Inventarverzeichnis** | Bestand, Standort, Überlassungen zum Stichtag | Kassenprüfung, Versicherung |
| **Jahresbericht Finanzamt** | Einnahmen-Ausgaben-Rechnung je Sphäre, Vermögensübersicht, Rücklagenspiegel, ggf. Mittelverwendung, Liste der Zuwendungsbestätigungen | Grundlage der Steuererklärung (10.14) |
| **Buchungsexport** | Buchungszeilen mit Sphäre, Projekt, Belegnummer, Belegdatei als XLSX/ODS/CSV | Kassenprüfung, Archiv (18.3) |

### 10.11 Projekte
Ein **Projekt** ist eine Klammer für alles, was zu einem Vorhaben gehört: „Schulfest 2027“, „Spendenaktion Schulgarten“, „Anschaffung Tablets“. Es ist eine **zusätzliche Auswertungsdimension** und unabhängig von der Sphäre.

- Jede Buchungszeile kann einem Projekt zugeordnet werden, ebenso Forderungen, Spenden (Zweckbindung), Auslagen, Bewilligungen, Veranstaltungen und Inventar.
- *Warum getrennt von der Sphäre?* Ein Schulfest hat Einnahmen im wirtschaftlichen Geschäftsbetrieb (Kuchenverkauf) und im ideellen Bereich (Spendenbox). Hinge die Sphäre am Projekt, wie bei Kostenstellen in manchen Vereinsprogrammen, ginge das nicht.
- Projekte sind zeitabhängig (Laufzeit, Verantwortlicher). Zuordnungen außerhalb der Laufzeit erzeugen eine Warnung (I27).
- **Projekt beim Zuordnen anlegen.** Wo ein Projekt gewählt wird (Buchungszeile beim Buchen aus dem Kontoumsatz, beim Ändern oder Aufteilen, Veranstaltung), legt ein „+“ neben dem Feld ein fehlendes Projekt direkt an, ohne den Dialog zu verlassen. Gefragt werden nur die Pflichtangaben Bezeichnung, Art und Laufzeit ab; vorbelegt sind das Buchungsdatum (bei einer Veranstaltung ihr Beginn), damit die Zuordnung nicht außerhalb der Laufzeit liegt, und die Art „Spendenaktion“, weil das beim Buchen der häufigste Fall ist (zweckgebundene Spende). Ende, Verantwortliche und Beschluss ergänzt man in der Projektliste. Das „+“ steht nur Personen mit dem Recht „Projekte anlegen und ändern“ offen, sonst ist es ausgegraut.

**Beispiel: Projektabrechnung Schulfest 2027**

| Position | Betrag | Sphäre |
|---|---|---|
| Kuchen- und Getränkeverkauf (Kassenzählprotokoll) | +1.840,00 € | wirtschaftlicher Geschäftsbetrieb |
| Wareneinkauf (3 Auslagenanträge) | −412,60 € | wirtschaftlicher Geschäftsbetrieb |
| Spendenbox | +356,50 € | ideeller Bereich |
| Miete Hüpfburg | −180,00 € | wGB **[?]** |
| **Ergebnis** | **+1.603,90 €** | |

### 10.12 Haushaltsplan
- Je Geschäftsjahr kann es einen **Haushaltsplan** geben, mit Planansätzen für Einnahmen und Ausgaben je Buchungskategorie und/oder Projekt.
- Ablauf: Die Kasse erstellt einen Entwurf (Vorschlag aus dem Ist des Vorjahres) → Vorstand bzw. Mitgliederversammlung beschließt (Beschluss in der Entscheidungsdatenbank) → die Version ist festgeschrieben. Ein **Nachtragshaushalt** ist eine neue Version, die erst durch ihren eigenen Beschluss verbindlich wird; ältere Versionen bleiben sichtbar.
- **Plan-Ist-Vergleich** jederzeit; das Ist wird aus den Buchungszeilen abgeleitet. Überschreitungen eines Ansatzes werden markiert **[A]** (Schwelle einstellbar).
- Das Fördervolumen für Anträge (13.8) ist ein Planansatz der Kategorie „Projektförderung“; verfügbar ist Planansatz minus Bewilligungen.
- **Stand beim Verein:** Derzeit gibt es keinen Haushaltsplan. Die Funktion wird trotzdem vorgesehen (Entscheidung des Vereins), aber nicht vorausgesetzt: Ohne Plan funktioniert alles andere unverändert, und das Fördervolumen (13.8) kann auch ohne Haushalt festgelegt werden.

### 10.13 Auslagenerstattung und Ehrenamtspauschale
Vorstand und Helfer legen regelmäßig Geld aus (Zutaten, Porto, Material). Dafür gibt es einen festen Ablauf:

```
1. Einreichen  → Person reicht Auslagen ein (Portal, auch am Smartphone): Positionen mit Datum,
                 Betrag, Zweck, Projekt; Foto oder Datei je Beleg
2. Prüfen      → Kasse prüft Belege, Kategorie und Sphären-Vorschlag
3. Freigeben   → zweite berechtigte Person (≠ Antragsteller, I21)
4. Auszahlen   → Überweisung im Online-Banking; optional Sammelüberweisungsdatei (wie 13.7)
5. Buchen      → Der Kontoumsatz wird dem Antrag zugeordnet (Vorschlag in 10.7);
                 die Belege des Antrags werden Belege der Buchung
```

- **Zwei Wege zum Einreichen:** im Portal, oder die Kasse erfasst die Auslagen unter **Kassenbuch › Auslagen**, auch ohne Portal. Erstattet wird per Sammelüberweisung (pain.001). Einstellungen unter `auslagen.*` (5.12).
- **Größe der Belege im Portal:** je Beleg höchstens 10 MB, je Antrag zusammen 25 MB.
- **Verzicht statt Auszahlung** ergibt eine **Aufwandsspende** (9.1). Steuerlich setzt das einen vorher bestehenden Erstattungsanspruch voraus (Satzung, Beschluss oder Vertrag) **[?]**. Das System verlangt deshalb einen Verweis auf die Erstattungsregel, z. B. einen Beschluss mit Dauerwirkung (12.4).
- **Stand beim Verein:** Auslagen werden erstattet. **Ehrenamtspauschalen zahlt der Verein nicht** (für den Vorstand schließt die Satzung jede Vergütung aus). Die Pauschale ist beschrieben, aber **nicht gebaut**: Der Schalter „Ehrenamtspauschale“ (5.12) hat noch keine Wirkung; die Art im Auslagenantrag, die Summe je Person und die Warnung I26 fehlen. Der folgende Punkt ist das Zielbild.
- **Ehrenamtspauschale** (§ 3 Nr. 26a EStG, seit 2026: 960 € je Person und Jahr): Das System summiert je Person und Kalenderjahr, warnt bei Überschreitung des Grenzwerts (I26, 10.16) und verweist auf den zugrundeliegenden Beschluss. Weil der Freibetrag pro Person **insgesamt** gilt, auch über mehrere Vereine hinweg, legt jede empfangende Person einmal jährlich eine **Erklärung** vor, dass der Freibetrag nicht anderweitig ausgeschöpft ist; sie hängt als Dokument am Partner, und ohne sie wird keine Pauschale ausgezahlt **[A]**. Für Vorstandsmitglieder setzt eine Vergütung eine Grundlage in der Satzung voraus (§ 27 Abs. 3 BGB); das System verlangt den Verweis darauf.
- **Erstattungsordnung** (Vorschlag): Was erstattet wird (Material, Porto, Fahrtkosten mit Satz je km), bis zu welchem Betrag ohne vorherige Absprache und mit welchen Belegen, beschließt der Vorstand als Regelung mit Dauerwirkung (12.4). Auf diese Regel verweisen Auslagenanträge und Aufwandsspenden. Ihre Werte (Kilometersatz, Betrag ohne vorherige Absprache, Einreichungsfrist) sind Vereinsparameter mit Verweis auf den Beschluss (5.12); das System prüft Auslagenanträge dagegen.
- **Erstattungskonto ist eine Bankverbindung der Person** (28.11.2026): Bei einer Erstattung zahlt der Verein an eine Bankverbindung der Person; der Antrag verweist auf sie (5.4). Das Portal und „Antrag erfassen“ bieten die heute geltenden Bankverbindungen der Person an. Eine neu angegebene IBAN wird eine Bankverbindung der Person; sie hat kein Mandat und wird nie für Lastschriften genutzt. Gibt es schon eine gleiche, verwendet Fundus diese wieder. Das Konto wird zusammen mit dem Antrag geprüft: Die Kasse prüft, eine zweite Person gibt frei (I21); eine eigene Freigabe der Bankverbindung gibt es nicht. Überweisungsdatei und Auszahlungsanzeige lesen IBAN und Kontoinhaber aus der Bankverbindung, mit dem heute geltenden Stand oder, wenn es keinen gibt, dem letzten. Ohne abweichenden Inhaber steht der Name der Person in der Datei. Die Bankverbindung ist nur für Kassenrollen sichtbar. Anträge vor dem 28.11.2026 behalten ihre Momentaufnahme des Kontos und werden damit weitergeführt.
- Die Überweisungsdatei enthält auch freigegebene Förder-Auszahlungen mit Bankverbindung (13.7, A9).
- Freigeben und „ausgezahlt“ gehen auch für markierte Auslagen, mit denselben Stufen (geprüft → freigegeben → ausgezahlt) (19.2 Mehrfachauswahl).

### 10.14 Jahresberichte für Finanzamt und Kassenprüfung
**Stand beim Verein:** Eine Steuerberatung ist nicht beauftragt; ein DATEV-Export wird nicht gebraucht. Das System liefert stattdessen fertige Jahresberichte, mit denen der Verein seine Steuererklärung selbst erstellt und die Kassenprüfung bedient.

| Bericht | Inhalt | Für |
|---|---|---|
| **Einnahmen-Ausgaben-Rechnung je Sphäre** | Einnahmen, Ausgaben und Ergebnis je Sphäre und Kategorie, Vorjahresvergleich | Steuererklärung (Erklärung für gemeinnützige Körperschaften), MV |
| **Vermögensübersicht zum 31.12.** | Bestände je Geldkonto, Gesamtvermögen, Inventar zum Stichtag | Finanzamt, Kassenprüfung, MV |
| **Rücklagenspiegel** | Anfangsstand, Bildung, Auflösung, Endstand je Rücklage, mit Beschlüssen | Finanzamt |
| **Mittelverwendung** | immer; Pflicht, falls die Grenze aus 10.16 überschritten ist | Finanzamt |
| **Überwachung wGB-Grenze** | Einnahmen des wirtschaftlichen Geschäftsbetriebs gegen die Freigrenze | Vorstand, Finanzamt |
| **Umsatzsteuer-Grenzen** | umsatzsteuerlich relevante Einnahmen gegen die Kleinunternehmergrenzen (10.16); bei Regelbesteuerung Summen je Steuersatz | Vorstand, Finanzamt |
| **Vorjahreskorrekturen** | Liste der Korrekturen mit Bezug und Wirkung je Sphäre | Finanzamt, Kassenprüfung |
| **Tätigkeitsbericht** | Text des Vorstands mit Fördermittelbericht (16), Mitgliederentwicklung und Veranstaltungen; als Dokument | Finanzamt (Prüfung der Gemeinnützigkeit), MV |
| **Zuwendungsbestätigungen** | Liste aller ausgestellten und stornierten Bestätigungen mit Summen | Finanzamt, Kassenprüfung |
| **Kassenprüfungspaket** | alles oben, dazu Kassenbuch, Belege, Kontoabgleiche, Lastschriftläufe, Beschlüsse und die Liste der Vorgänge „ohne Zweitfreigabe“ (I64) | Kassenprüfer |

- Weil das Finanzamt die Gemeinnützigkeit in der Regel für **drei Jahre** gemeinsam prüft, lassen sich die Berichte für mehrere Jahre nebeneinander erzeugen.
- Formate: PDF zum Einreichen und Ablegen, XLSX/ODS zum Nachrechnen (18.3). Jeder Bericht ist ein protokollierter Exportvorgang (Exportprotokoll mit Prüfsumme). Der Finanzbericht und der Jahresbericht werden mit „Als Dokument ablegen“ als Dokument festgehalten, wenn eine Fassung herausgeht; sie liegen damit später unverändert vor (3.8 Regel 6). Nicht jeder Download wird abgelegt, sonst füllten Zwischenstände das Archiv.
- **Datenzugriff der Finanzverwaltung** (§ 147 Abs. 6 AO): Für eine Außenprüfung erzeugt die Kasse einen Export aller steuerlich relevanten Daten eines Zeitraums in maschinell auswertbarer Form (Datenträgerüberlassung, mit Datenwörterbuch, 18.4). Auf Wunsch der Prüfung bekommt die Rolle Betriebsprüfung befristet Lesezugriff (4.1).
- **Umsetzung im Bereich „Berichte“.** Reiter *Steuer und Finanzen*: Einnahmen-Ausgaben-Rechnung je Sphäre und Kategorie mit den beiden Vorjahren, Vermögensübersicht, Überwachung der wGB-Grenze (mit Warnschwelle), Grenze der zeitnahen Mittelverwendung, Kleinunternehmergrenzen, Vorjahreskorrekturen und durchlaufende Posten; Stornos zählen mit umgekehrtem Vorzeichen, offene Buchungen machen den Bericht „vorläufig“. Reiter *Kassenprüfung*: **nur das Prüfungspaket** als ZIP (Finanzbericht, Excel-Mappe mit Kassenbuch je Zeile, Geldtransfers, Prüfpunkten, Kontoabgleichen, Lastschriftläufen, Beschlüssen und Vorgängen ohne Zweitfreigabe, dazu Belege, Kontoauszüge und Prüfsummen); einen eigenen Prüfungsablauf mit Status im System gibt es nicht, das Ergebnis steht im Bericht der Kassenprüfung an die MV. **Kassenprüfer sehen in allen Berichten nur Jahre ihres Prüfungszeitraums** (Bezugszeitraum der Rolle, 4.1). Der **Tätigkeitsbericht** heißt in Fundus *Jahresbericht* (Reiter *Jahresbericht*, Recht „Jahresberichte erstellen und ablegen“): Text des Vorstands mit Kennzahlen; auf Wunsch schreibt ein Sprachmodell einen Entwurf aus den Kennzahlen (11.9). Die Vermögensübersicht teilt das Geldvermögen in Rücklagen, zweckgebundene Spenden (nur wenn vorhanden) und frei verfügbar (10.9; seit v1.49). Rücklagenspiegel und Mittelverwendungsrechnung (10.9) stehen seit 24.11.2026 im Reiter *Steuer und Finanzen* und damit im Finanzbericht des Prüfungspakets; die Excel-Mappe hat ein Blatt *Rücklagenbewegungen*. Die Liste der Zuwendungsbestätigungen steht im Blatt *Spenden* (unten). Noch nicht enthalten: Summen je Steuersatz bei Regelbesteuerung.
- **Prüfpfad in beide Richtungen** (GoBD Rz. 32 ff.). *Rückwärts* (Bericht, Buchung, Beleg): Jede Zahl in *Steuer und Finanzen* ist ein Link. Eine Summe je Kategorie, Sphäre und Seite (Einnahme oder Ausgabe) öffnet das Kassenbuch, gefiltert auf das Geschäftsjahr und genau diese Buchungszeilen; darüber steht deren Summe, gerechnet nach derselben Regel wie der Bericht (Stornos mit dem Vorzeichen der aufgehobenen Zeile), und sie muss mit der Zahl im Bericht übereinstimmen. Zu- und Abgänge eines Geldkontos führen zu dessen Kontoumsätzen im Jahr, Korrekturen früherer Jahre zur Buchung. Von der Buchung geht es zu Beleg, Kontoumsatz und Kontoauszug (10.7). *Vorwärts* (Beleg, Buchung, Bericht): Beleg und Kontoumsatz führen zur Buchung; in der Buchung führt die Kategorie jeder Zeile zu allen Zeilen dieser Kategorie, Sphäre und Seite im Jahr, also zur Zahl im Bericht. Im Kassenprüfungspaket trägt das Kassenbuch je Zeile die laufende Nummer der Buchung und das Geldkonto, damit dieselben Wege offline gehen. Die Links sieht nur, wer das Kassenbuch einzeln sehen darf.
- **Eigenbelege im Kassenprüfungspaket**. Die Excel-Mappe hat ein Blatt *Eigenbelege*: jeder Eigenbeleg des Geschäftsjahres mit Belegnummer, Belegdatum, Betrag (leer bei Vorgängen ohne Geldfluss), Aussteller, Begründung, Bestätigung (bestätigt von … am …, ohne Zweitfreigabe mit Verweis auf die Nachkontrolle, oder noch nicht bestätigt), Zustand (gültig, storniert, ersetzt durch …) und den laufenden Nummern der verknüpften Buchungen; darunter die Summe der gültigen Eigenbelege. Die Übersicht der Kassenprüfung nennt Anzahl und Summe der gültigen Eigenbelege; stornierte und ersetzte stehen nur zur Nachvollziehbarkeit im Blatt.
- **Spenden in Statistik und Kassenprüfungspaket** (27.11.2026, Lückenliste): Die Statistik (Berichte › Statistik) zeigt je Jahr Spenden und Zuwendungsbestätigungen (Anzahl, Spender, Geld-, Sach-, Aufwandsspenden, Bestätigungen). Das Kassenprüfungspaket enthält ein Blatt *Spenden* mit Spendenliste, Bestätigungen (Partnernummer statt Name) und Abgleich (Bestätigung ohne passende Spende, abweichende Summe); die Übersicht nennt Bestätigungen und Auffälligkeiten.
- **Offengehalten**: Die Kontenzuordnung je Kontenrahmen (5.4.11) und die Rolle Steuerberatung (4.1) bleiben im Modell, werden aber nicht ausgebaut. Wird später eine Steuerberatung beauftragt, kann ein DATEV-Export ohne Umbau ergänzt werden.

### 10.15 Inventar und Sachmittel im Vereinseigentum
Fördervereine kaufen Gegenstände (Beamer, Spielgeräte, Instrumente, Pavillon und Bierbänke für Feste). Manche werden der Schule geschenkt, dann ist das eine Sachförderung und kein Inventar. Andere bleiben **Eigentum des Vereins** und werden der Schule überlassen oder an Mitglieder verliehen. Für diese gibt es ein einfaches Inventarverzeichnis.

- Aufnahme ab einer Wertgrenze **[A]** (z. B. 250 €) und bei Überlassung an Dritte immer. Das System schlägt die Aufnahme vor, wenn eine Buchung der Kategorie „Anschaffung“ erfasst wird.
- Standort, Verbleib und „überlassen an“ sind zeitabhängig: „Wo stand der Beamer am 01.03.?“ und „Seit wann hat die Grundschule Nord die Spielgeräte?“ sind direkt beantwortbar.
- **Stand beim Beispielverein:** Inventar steht bei der Schule und ist dort per **Leihvertrag** überlassen. Leihnehmer kann allgemein jeder Partner sein. Der Leihvertrag ist ein Dokument am Gegenstand (bzw. an mehreren Gegenständen) mit Leihnehmer, Beginn, Laufzeit oder Kündigungsregel, Pflichten zu Pflege und Versicherung und Rückgaberegel. Läuft ein Vertrag aus, entsteht eine Wiedervorlage.
- **Jährliche Bestandsbestätigung** (Schalter, 5.12): Einmal im Jahr bestätigt der Leihnehmer (beim Beispielverein die Schule), dass die überlassenen Gegenstände vorhanden sind (Liste aus dem System, Rücklauf als Dokument). Das ist der Nachweis für Kassenprüfung und Vermögensübersicht.
- Einfache Ausleihe an Mitglieder als Fortschreibung „verliehen an … bis …“; keine Reservierungsverwaltung (Kapitel 20).
- Abgang (ausgesondert, verkauft, verschenkt) mit Begründung, ab einer Wertgrenze mit Beschluss **[A]**. Ein Verkauf ist eine Einnahme mit Sphäre.
- Keine Abschreibungen, weil es keine Bilanz gibt (Kapitel 20).

### 10.16 Steuerliche Grenzwerte
Gesetzliche Grenzen ändern sich, zuletzt durch das Steueränderungsgesetz 2025 zum 01.01.2026. Damit Auswertungen früherer Jahre richtig bleiben, stehen sie nicht fest in Regeln oder Texten, sondern als zeitabhängige Vereinsparameter (`kassenbuch.grenze_*`, 5.12). Neue Werte kommen mit den Updates und gelten automatisch ab ihrem Datum, und der Verein bestätigt die Kenntnisnahme (5.12).

| Grenzwert | bis 2025 | ab 2026 | genutzt in |
|---|---|---|---|
| Freigrenze wirtschaftlicher Geschäftsbetrieb (Einnahmen inkl. USt) | 45.000 € | 50.000 € | 10.5, 10.10 |
| Befreiung von der zeitnahen Mittelverwendung (Einnahmen) | 45.000 € | 100.000 € | 10.9 |
| Ehrenamtspauschale (§ 3 Nr. 26a EStG) | 840 € | 960 € | 10.13 |
| Übungsleiterpauschale (§ 3 Nr. 26 EStG) | 3.000 € | 3.300 € | 10.13 (bei Fördervereinen selten) |
| Vereinfachter Zuwendungsnachweis | 300 € | 300 € | 9.2 |
| Kleinunternehmergrenze Vorjahr (§ 19 UStG) | 25.000 € (seit 2025) | 25.000 € | 7.9, 10.14 |
| Kleinunternehmergrenze laufendes Jahr (§ 19 UStG) | 100.000 € (seit 2025) | 100.000 € | 7.9, 10.14 |
| Kleinbetragsrechnung (§ 33 UStDV) | 250 € | 250 € | 7.9 |
| Haftungserleichterung ehrenamtlicher Vorstand (§ 31a BGB) | 840 € | 840 € **[?]** | 17.6 |

**[?]** Werte vor Inbetriebnahme gegen den aktuellen Gesetzesstand prüfen (z. B. Merkblätter des Finanzamts); eine Steuerberatung ist nicht beauftragt.

---

