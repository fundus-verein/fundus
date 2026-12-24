[Handbuch](README.md) › 13. Berichte

# 13. Berichte

Der Bereich **Berichte** fasst zusammen, was Fundus über das Jahr gesammelt hat: Zahlen zu Mitgliedern, Beiträgen und Förderungen, die Einnahmen-Ausgaben-Rechnung für die Steuererklärung, das Paket für die Kassenprüfung und den Jahresbericht des Vorstands. Er hat acht Reiter. Jeder zeigt nur, was die eigene Rolle sehen darf.

Für alle Reiter gilt:

- **Herunterladen:** Jeder Bericht lässt sich als **PDF** (zum Einreichen und Ablegen, PDF/A) und als **Excel (XLSX)** oder **OpenDocument (ODS)** speichern. In der Tabellenkalkulation stehen echte Zahlen, mit denen man weiterrechnen kann.
- **Exportprotokoll:** Jede erzeugte Datei steht mit Datum, Person und Prüfsumme (SHA-256) im Exportprotokoll. So lässt sich später zeigen, welche Fassung herausgegeben wurde.
- **Als Dokument ablegen:** Den Finanzbericht und den Jahresbericht kann der Vorstand als Dokument ablegen. Die abgelegte Fassung bleibt unverändert, auch wenn später noch gebucht wird.
- **Kassenprüfung:** Kassenprüferinnen und Kassenprüfer sehen in allen Reitern nur die Jahre, für die sie bestellt sind (Bezugszeitraum ihrer Rolle). Andere Jahre erscheinen nicht in der Auswahl und lassen sich auch über die Adresse nicht öffnen.

## Statistik

**Statistik** zeigt drei Jahre nebeneinander, das gewählte Jahr rechts. Oben rechts wählt man mit **Jahr** ein anderes Jahr. Stichtag ist der 31.12., im laufenden Jahr der heutige Tag.

<img src="bilder/berichte-statistik.png" alt="Statistik mit Mitgliederentwicklung, Austrittsgründen und Altersverteilung über drei Jahre">

Die Seite enthält, je nach Recht:

| Teil | Inhalt | sichtbar mit |
|---|---|---|
| Mitglieder | Entwicklung (Vorjahr + Eintritte − Austritte − Zusammenführungen = Bestand), ruhende Mitgliedschaften, vorgemerkte Austritte zum Jahresende, Austrittsgründe, Verteilung nach Mitgliedsart, Alter und Ort | Mitglieder sehen |
| Beiträge | Beitragsstruktur, Soll und Ist der Forderungen nach Fälligkeitsjahr | Finanzen in Summen |
| Lastschrift | Läufe, Lastschriften, Summe, Rücklastschriftquote | Lastschrift sehen |
| Spenden | Anzahl, Spenderinnen und Spender, Summen nach Geld, Sache und Aufwand, zweckgebunden, laufende Dauerspenden, ausgestellte Zuwendungsbestätigungen und bestätigte Summe (Bestätigungen nach Ausstellungstag). Nur Summen, nie wer | Finanzen in Summen |
| Förderungen | Anträge, Bewilligungen, Ablehnungen, ausgezahlte Beträge, Aufteilung nach Antragsart (Fördermittelbericht) | Anträge sehen |
| Codes auf Briefen | Briefe mit persönlichem Code, Öffnungen der Seite, Umstellungen auf E-Mail, darüber beantragte Lastschriften (Mitglieder sehen); Zahlungen über den GiroCode (Finanzen in Summen). Nur Anzahlen, nie wer | je Zeile wie links genannt |
| Vereinsleben | Veranstaltungen, Mitgliederversammlungen, Vorstandsbeschlüsse | Mitglieder oder Beschlüsse sehen |

So liest man die Mitgliederentwicklung:

- **Austritte (wirksam im Jahr)** zählt, wessen Mitgliedschaft im Jahr bis zum Stichtag geendet hat, egal ob die Kündigung in Fundus erfasst oder aus dem Altsystem übernommen wurde. Ein Austritt zum 31.12. zählt im Folgejahr, weil das Mitglied am 31.12. noch dazugehört.
- **Zusammenführungen (Dubletten)** zählt doppelte Mitgliedschaften, die beim Zusammenführen zweier Einträge derselben Person beendet wurden. Das ist kein Austritt, verringert aber den Bestand.
- **davon Austritt zum Jahresende vorgemerkt** zählt Mitglieder, deren Ende schon erfasst ist (meist eine Kündigung), das aber erst nach dem Stichtag bis einschließlich 31.12. wirkt. Sie gehören noch zum Bestand und zählen als Austritt erst, wenn er wirkt.
- **Austritte nach Grund** schlüsselt die Austritte nach Kündigung, Ausschluss, Tod und Streichung auf; Austritte aus dem Altsystem ohne Grund stehen unter „unbekannt (Altsystem)“. Die Summe der Gründe ergibt die Zeile „Austritte“.

### Von der Zahl zur Liste

Fast jede Zahl der Statistik ist ein Link. Er öffnet die passende Liste mit genau den Filtern, die die Zahl ergeben: Ein Klick auf „Austritte 2025“ öffnet die Mitgliederliste mit dem Filter **Ende wirksam** 01.01.–31.12.2025 und zeigt so viele Zeilen, wie die Zahl nennt. Die Filter stehen wie gewohnt über der Tabelle und lassen sich dort ändern oder entfernen. Wohin die Links führen:

| Teil | Liste |
|---|---|
| Mitglieder (Entwicklung, Gründe, Verteilung nach Art, Alter, Ort, Beitrag) | Mitgliederliste zum Stichtag des Jahres, mit den Filtern Eintritt, Ende wirksam, Grund, Alter, Jahresbeitrag oder Wohnort |
| Beiträge | [Forderungen](beitraege-und-lastschrift.md#forderungen), gefiltert nach Fälligkeitsjahr und Stand; die Beträge sind die Summen der Spalten |
| Lastschrift | [Alle Läufe](beitraege-und-lastschrift.md#alle-läufe) des Jahres |
| Spenden | Spenden, Dauerspenden oder Zuwendungsbestätigungen des Jahres |
| Förderungen | Anträge des Jahres, nach Entscheidung, Ergebnis, Auszahlung oder Antragsart |
| Vereinsleben | Veranstaltungen, Mitgliederversammlungen oder Vorstandsbeschlüsse des Jahres |

Ein Link erscheint nur, wenn man die Liste auch öffnen darf. Die Tabelle **Codes auf Briefen** hat bewusst keine Links: Sie soll nur zählen und nicht zeigen, wer einen Code genutzt hat.

## Steuer und Finanzen

**Steuer und Finanzen** ist die Vorlage für die Steuererklärung (Anlage Gem) und der Finanzteil des Jahresberichts. Oben rechts wählt man das **Geschäftsjahr**; ohne Auswahl beginnen alle Berichte mit dem jüngsten Jahr, das schon begonnen hat, auch wenn das nächste schon angelegt ist. Die beiden Vorjahre stehen zum Vergleich daneben.

<img src="bilder/berichte-steuer.png" alt="Einnahmen und Ausgaben je Sphäre mit Vorjahr und steuerlichen Grenzen">

- **Übersicht je Sphäre:** Einnahmen, Ausgaben und Ergebnis im ideellen Bereich, in der Vermögensverwaltung, im Zweckbetrieb und im wirtschaftlichen Geschäftsbetrieb.
- **Je Sphäre** eine Tabelle mit den Buchungskategorien.
- **Vermögensübersicht** zum Ende des Geschäftsjahres: Bestand jedes Geldkontos, davon durch Rücklagen gebunden, davon zweckgebundene Spenden, die noch nicht verwendet sind, und der Rest als frei verfügbar, und, wenn geführt, der Wert des Inventars. Wie Fundus gebunden und frei rechnet, steht unter [Vermögen](#vermögen).
- **Rücklagenspiegel:** je Rücklage Anfangsstand, Bildung, Auflösung, Endstand und die Beschlüsse des Jahres; darunter, wie viel freie Rücklage für das Jahr noch möglich ist, mit der Rechnung.
- **Steuerliche Grenzen:** Freigrenze für den wirtschaftlichen Geschäftsbetrieb, Grenze der zeitnahen Mittelverwendung und die Kleinunternehmergrenzen. Ist eine Grenze überschritten oder fast erreicht, steht oben ein gelber Hinweis. Die Grenzwerte sind Vereinsparameter (Einrichtung › Kassenbuch), weil sich die Gesetze ändern.
- **Korrekturen früherer Jahre** und **durchlaufende Posten** stehen gesondert.
- **Mittelverwendungsrechnung:** je Jahr der Mittelvortrag, die zugeflossenen Mittel (Einnahmen im ideellen Bereich, Ergebnisse der übrigen Sphären), die satzungsgemäße Verwendung, Zuführungen zu und Auflösungen von Rücklagen und der Vortrag ins Folgejahr. Geld muss bis zum Ende des zweiten Folgejahres verwendet sein; Fundus verbraucht das älteste zuerst und zeigt, was bis Ende des Folgejahres zu verwenden ist und wo die Frist schon abgelaufen ist. Darüber steht, ob der Nachweis Pflicht ist (Einnahmen über der Grenze) oder nur der Übersicht dient. Geld aus der Zeit vor Fundus ist nicht enthalten.

<img src="bilder/berichte-ruecklagenspiegel.png" alt="Rücklagenspiegel mit freier Rücklage „noch möglich“ und Mittelverwendungsrechnung">

Stornos zählen mit umgekehrtem Vorzeichen, ein storniertes Geschäft fällt also heraus. Sind noch Buchungen nicht festgeschrieben oder Kontoumsätze nicht gebucht, steht oben „Vorläufig“.

### Von der Zahl zur Buchung (Prüfpfad)

Jede Zahl, hinter der Buchungen stehen, ist **gepunktet unterstrichen** und ein Link (nur für alle, die das Kassenbuch einzeln sehen dürfen):

- Eine Zahl der Übersicht oder einer Sphäre öffnet das **Kassenbuch**, gefiltert auf das Geschäftsjahr und genau diese Buchungszeilen, also Kategorie, Sphäre und Einnahme bzw. Ausgabe. Über der Liste steht **„Summe der passenden Buchungszeilen“**. Sie ist dieselbe Zahl wie im Bericht. Die Spalte „Betrag“ zeigt die ganze Buchung, die auch Zeilen anderer Kategorien haben kann. Ein Storno steht mit in der Liste, weil es die Summe mindert.
- Ein Geldkonto der **Vermögensübersicht** (Name, Zugänge, Abgänge) öffnet die **Kontoumsätze** dieses Kontos im Geschäftsjahr. Von jedem Umsatz geht es weiter zur Buchung.
- Bei den **Korrekturen früherer Jahre** öffnen „Buchung“ und „berichtigt“ die jeweilige Buchung.

Von der Buchung geht es weiter zu Beleg, Kontoumsatz und Kontoauszug (Kapitel Kassenbuch). Umgekehrt führt in der Ansicht einer Buchung die **Kategorie** jeder Zeile zurück zu allen Zeilen dieser Kategorie im Jahr, mit derselben Summe wie im Bericht. So lässt sich jede Zahl in beide Richtungen nachvollziehen: vom Bericht über die Buchung zum Beleg (rückwärts) und vom Beleg über die Buchung zum Bericht (vorwärts).

## Haushaltsplan

Eingeschaltet mit dem Vereinsparameter „Haushaltsplan“. Je Geschäftsjahr gibt es Planansätze für Einnahmen und Ausgaben, je Kategorie, je Projekt oder für beides zusammen. Bei einem beschlossenen Plan nennt die Kopfzeile, wer den Beschluss wann eingetragen hat.

<img src="bilder/berichte-haushaltsplan.png" alt="Haushaltsplan im Entwurf mit Plan-Ist-Vergleich">

1. **Plan entwerfen** (Kasse): Fundus schlägt das Ist des Vorjahres je Kategorie vor. Ansätze lassen sich ändern, hinzufügen und löschen.
2. **Beschlossen …** (Vorsitz, Schriftführung): Beschluss aus der [Entscheidungsdatenbank](vorstand.md) wählen. Danach ist die Version fest.
3. **Nachtrag entwerfen** legt eine neue Version an. Gilt sie, ist die alte ersetzt und bleibt über **Jahr und Version** sichtbar.

Der Vergleich zeigt Plan, Ist und Vorjahr. Jede Buchungszeile zählt bei genau einem Ansatz: zuerst Kategorie und Projekt, dann Projekt, dann Kategorie. Was zu keinem passt, steht als „ohne Ansatz“ darunter. Überschrittene Ausgaben sind rot; ab wann, stellt der Vereinsparameter „Warnung bei Überschreitung“ ein. Offene Buchungen zählen mit, durchlaufende Posten nicht.

Ein Ansatz lässt sich als **Fördervolumen** kennzeichnen. Gilt der Plan, rechnet die [Antragsverwaltung](antraege.md) mit diesem Betrag statt mit dem Vereinsparameter „Fördervolumen je Jahr“.

## Vermögen

**Vermögen** zeigt, woher das Geld des Vereins kam und wofür es verwendet wurde. Ohne Auswahl gilt das laufende Geschäftsjahr bis heute.

<img src="bilder/berichte-vermoegen.png" alt="Vermögensstatistik mit Sankey-Diagramm des Mittelflusses und Wasserfall vom Anfangs- zum Endbestand">

- **Mittelfluss (Sankey-Diagramm):** Links stehen die Einnahmen, in der Mitte die vier Sphären, rechts die Ausgaben. Links und rechts ist jede Zeile beschriftet wie in einer Tabelle: Name und Betrag. Die Breite jedes Bandes ist der Betrag; damit auch kleine Beträge sichtbar bleiben, ist jedes Band mindestens 2 Pixel breit. Fährt man mit der Maus über ein Band, steht der Betrag da; ein Klick öffnet die Buchungen dahinter im Kassenbuch, mit derselben Summe über der Liste.
- **Frei verfügbar (Zeile über dem Sankey):** wie viel Geld am Tag vor dem Zeitraum und am Ende frei verfügbar war, mit der Veränderung, darunter was am Ende gebunden ist. Gebunden sind
  - **Rücklagen** mit ihrem Stand am Stichtag (wenn das Rücklagenmodul eingeschaltet ist) und
  - **zweckgebundene Spenden, die noch nicht verwendet sind:** je Projekt die Geldspenden mit diesem Projekt als Zweckbindung minus die Ausgaben des Projekts, nie unter null. Bindet schon eine Rücklage desselben Projekts Geld, zählt dieser Teil nur einmal (bei der Rücklage). Sach- und Aufwandsspenden sind kein Geld und zählen nicht.

  Frei verfügbar ist das Geldvermögen aller Konten abzüglich beider. Mit Filter auf ein Geldkonto, eine Sphäre oder ein Projekt fehlt die Zeile, weil Bindungen für den ganzen Verein gelten.
- **Vermögensstrom:** Links unten steht das Vermögen am Tag vor dem Zeitraum, rechts unten am Ende, je in Schichten: frei verfügbar, Projektspenden (zweckgebunden, noch nicht verwendet) und Rücklagen. Was eine Sphäre mehr ausgibt, als sie einnimmt, zweigt aus dem Vermögen links zur Sphäre ab, und zwar aus der Schicht, die es deckt (eine aufgelöste Rücklage aus den Rücklagen, sonst aus dem freien Vermögen). Ein Überschuss mündet rechts in die Schicht, in die er geht (neu gebildete Rücklagen, noch nicht verwendete Projektspenden, der Rest ins freie Vermögen). Auf die Sphären verteilt sich das anteilig. Der Teil des Vermögens, der unverändert durch den Zeitraum läuft, ist gestaucht gezeichnet und trägt ein Bruchzeichen (≈), sonst wäre er so breit, dass der Mittelfluss klein würde. Alle anderen Bänder sind maßstäblich, darum ist die rechte Seite genau um das Ergebnis dicker oder dünner als die linke.
- **Umschichtung und übrige Bewegungen im Strom:** Wird eine Rücklage aus freiem Vermögen früherer Jahre gebildet (mehr, als der Überschuss hergab), läuft ein Band von „frei“ links zu „Rücklagen“ rechts; umgekehrt bei einer Rücklage, die ohne Ausgabe frei wird. Was die Kontostände sonst bewegt hat (noch nicht gebuchte Umsätze, Transfers, durchlaufende Posten), steht als „Übrige Zugänge“ links oder „Übrige Abgänge“ rechts an der freien Schicht. So stimmen beide Seiten mit den Kontoständen überein.
- **Ohne Strom:** Mit Filter auf Sphäre, Projekt oder Geldkonto, oder wenn ein Stand negativ ist (etwa mehr Rücklagen als Geld), zeigt das Sankey nur „Fehlbetrag aus dem Vermögen“ links und „Überschuss ins Vermögen“ rechts; mit Rücklagen oder Projektspenden aufgeteilt in „Aus Rücklagen aufgelöst“, „Aus zweckgeb. Spenden“, „Aus freiem Vermögen“ bzw. „In Rücklagen gebunden“, „In zweckgeb. Spenden“, „Ins freie Vermögen“. Diese Knoten sind grau beschriftet, weil es Rechengrößen und keine Buchungen sind.
- **Vom Anfangs- zum Endbestand (Wasserfall):** Die erste Säule ist der Anfangsbestand. Jede weitere setzt am Stand davor an: Einnahmen je Sphäre gehen nach oben, Ausgaben je Sphäre nach unten, der Betrag steht mit Vorzeichen darüber. Die letzte Säule ist der Endbestand, aufgeteilt in *durch Rücklagen gebunden*, *zweckgebundene Spenden, noch nicht verwendet* und *frei verfügbar*. Ein Klick auf eine Säule öffnet die Buchungen dahinter.
- **Übrige Zu- und Abgänge:** Was die Kontostände sonst bewegt hat (noch nicht gebuchte Umsätze, Geldtransfers zu nicht gewählten Konten, durchlaufende Posten), steht im Wasserfall als eigene Säule. So stimmen Anfangs- und Endbestand immer mit den Kontoständen überein.
- **Mit Filter auf Sphäre oder Projekt** gibt es keinen Wasserfall, weil ein Projekt kein eigenes Konto hat.
- **Geldvermögen je Monatsende:** Säulen je Monat, aufgeteilt in Rücklagen, zweckgebundene Spenden und frei. Über die Maus stehen die Beträge.
- **Tabellen:** dieselben Zahlen je Sphäre, je Kategorie (Herkunft und Verwendung), je Geldkonto und je Monatsende. Die Zahlen sind wie bei *Steuer und Finanzen* Links auf die Buchungen.

Mit **Zeitraum und Filter** oben rechts wählt man:

| Feld | Wirkung |
|---|---|
| Geschäftsjahr, Von, Bis | Das Geschäftsjahr setzt Von und Bis; beide lassen sich danach frei ändern, z. B. für ein Quartal. |
| Sphäre | nur diese Sphären. Das Diagramm zeigt dann keinen Bestand, sondern „Fehlbetrag“ und „Überschuss“. |
| Projekt | nur Buchungszeilen dieser Projekte (auch „ohne Projekt“). Ebenfalls ohne Bestand, weil ein Projekt kein eigenes Konto hat. |
| Geldkonto | nur Buchungen mit einem Umsatz auf diesen Konten, Bestände nur dieser Konten. |
| Herkunft und Verwendung nach | Kategorie oder Projekt |
| „Sonstige“ unter | kleine Posten unter diesem Anteil stehen zusammen, damit das Diagramm lesbar bleibt (0 = alle einzeln) |
| Nur festgeschriebene Buchungen | ohne Haken zählen auch erfasste Buchungen mit, der Bericht sagt dann „Vorläufig“ |

Die Auswahl steht in der Adresse der Seite, so lässt sich eine Auswertung als Link weitergeben. Das **PDF** enthält die Diagramme und die Tabellen, Excel und ODS nur die Tabellen. Kassenprüferinnen und Kassenprüfer können nur Zeiträume innerhalb ihres Prüfungszeitraums wählen.

## Kassenprüfung

**Kassenprüfung** zeigt für ein Geschäftsjahr die wichtigsten Prüfpunkte: Zahl der Buchungen, davon nicht festgeschrieben oder ohne Beleg, Kontoumsätze ohne Buchung, Belege, Kontoauszüge, Kontoabgleiche, Lastschriftläufe, Beschlüsse, Vorgänge ohne Zweitfreigabe, Eigenbelege, ausgestellte Zuwendungsbestätigungen und Auffälligkeiten bei Spenden. Bei den Eigenbelegen steht neben der Anzahl auch ihre Summe; beide zählen nur gültige Eigenbelege, stornierte und ersetzte nicht.

<img src="bilder/berichte-kassenpruefung.png" alt="Prüfpunkte des Geschäftsjahres und Inhalt des Prüfungspakets">

**Prüfungspaket herunterladen (ZIP)** gibt alles mit, was die Prüfung braucht:

- den Finanzbericht als PDF (wie unter „Steuer und Finanzen“, mit Vorjahr),
- eine Excel-Mappe mit dem Kassenbuch je Buchungszeile (mit laufender Nummer und Konto, damit sich jede Zeile in Fundus wiederfinden und jede Kontosumme nachrechnen lässt), den Geldtransfers, den Prüfpunkten, den Kontoabgleichen, den Lastschriftläufen, den Beschlüssen (nur mit dem Recht dazu), den Vorgängen ohne Zweitfreigabe, den Eigenbelegen, den Rücklagenbewegungen und dem Blatt **Spenden**: jede Spende des Jahres mit Buchung und Bestätigung, jede ausgestellte Zuwendungsbestätigung und ein Abgleich, der zeigt, wenn eine Bestätigung nicht genau durch gültige Spenden gedeckt ist (etwa weil eine bestätigte Spende später storniert wurde). Statt Namen steht dort die Partnernummer,
- die Belege und Kontoauszüge als Dateien, benannt nach Belegnummer und Konto,
- `inhalt.txt` mit einer Übersicht und `pruefsummen.sha256` mit der Prüfsumme jeder Datei.

Das Blatt **Eigenbelege** listet jeden Eigenbeleg des Jahres: Belegnummer, Belegdatum, Betrag (leer, wenn kein Geld geflossen ist), Aussteller, Begründung, die Bestätigung („bestätigt von … am …“, „ohne Zweitfreigabe (Nachkontrolle)“ oder „noch nicht bestätigt“), den Zustand (gültig, storniert, ersetzt durch …) und die laufenden Nummern der verknüpften Buchungen wie im Blatt Kassenbuch. Darunter steht die Summe der gültigen Eigenbelege. So sieht die Kassenprüfung auf einen Blick, wo ein Fremdbeleg fehlte und wer das bestätigt hat.

Mandate, Bankverbindungen und Anschriften aus der Mitgliederverwaltung stehen nicht im Paket; die Kontoauszüge zeigen die Gegenparteien so, wie die Bank sie geliefert hat. Das Ergebnis der Prüfung hält die Kassenprüfung wie bisher in ihrem Bericht an die Mitgliederversammlung fest.

**Steuerdaten (§ 147 Abs. 6 AO)** erzeugt für ein Geschäftsjahr alle steuerlich relevanten Tabellen als CSV mit Datenwörterbuch und einer Beschreibung (`index.xml`) für Prüfprogramme, falls die Finanzverwaltung bei einer Außenprüfung Daten anfordert. Der Export enthält Namen und IBANs und steht im Zugriffsprotokoll. Die Belege selbst liegen im Prüfungspaket. Texte, die wie eine Formel beginnen (zum Beispiel „=“), haben ein vorangestelltes Hochkomma, damit Excel sie nicht ausführt; Beträge bleiben unverändert.

## Jahresbericht

**Jahresbericht** ist für den Vorstand (Vorsitz, Kasse, Schriftführung). Links schreibt man den Text, darunter stehen die Kennzahlen, die mit ins PDF kommen: Mitgliederentwicklung, Spenden, Förderungen, Vereinsleben, Finanzen in Summen, Veranstaltungen und Projekte. Vorgewählt ist das Vorjahr.

<img src="bilder/berichte-jahresbericht.png" alt="Jahresbericht mit Textfeld, KI-Entwurf und Kennzahlen">

So geht man vor:

1. **KI-Entwurf schreiben lassen** (wenn eingeschaltet): Ein Sprachmodell schreibt aus den Kennzahlen einen Entwurf. Es bekommt nur Summen, Anzahlen und Bezeichnungen, keine Namen, Anschriften oder Bankdaten. Der Entwurf erscheint rechts; das dauert einige Sekunden, mit einem lokalen Modell auch ein paar Minuten. Stellen, die nur der Vorstand kennt, markiert der Entwurf mit [bitte ergänzen].
2. **Entwurf übernehmen** setzt ihn in das Textfeld. Der vorher gespeicherte Text bleibt im Änderungsprotokoll.
3. Den Text überarbeiten und **Text speichern**. Überschriften schreibt man mit `##`, Aufzählungen mit `-`, fett mit `**…**`.
4. **PDF** zum Verschicken oder **Als Dokument ablegen**, wenn die Fassung fertig ist.

Welches Sprachmodell den Entwurf schreibt, stellt der Verein im Vereinsparameter **KI-Entwurf des Jahresberichts** ein (Einrichtung › Berichte): *aus*, *lokal (Ollama)* auf dem eigenen Server oder *Mistral (EU-Dienst)*. Die Anweisung an das Modell (Gliederung, Länge, Ton) steht im Parameter **Anweisung an die KI für den Jahresbericht** und lässt sich anpassen.

## System

**System** zeigt, wie viel Fundus verwaltet und wie viel Platz es braucht. Den Reiter sehen alle, die auch Verwaltung › Sicherung sehen (Administration, Betrieb, Prüfung). Es sind nur Anzahlen und Größen, keine Inhalte. **Herunterladen** gibt den Stand wie jeden Bericht als PDF, Excel oder ODS aus; die Datei steht im Exportprotokoll.

<img src="bilder/berichte-system.png" alt="Systemstatistik mit Dokumenten nach Dateityp, E-Mails, Speicherplatz und Datenbestand">

| Teil | Inhalt |
|---|---|
| Dokumente nach Dateityp | PDF, Bilder, E-Mails (.eml), XML: Dokumente, Versionen, Seiten und Größe in MB |
| Dokumente nach Dokumentklasse | Anzahl je Klasse und wie viele in den letzten 30 Tagen dazukamen |
| E-Mails und Briefe | Mails aus dem Vereinspostfach (mit Rückläufern), E-Mails und Briefe von Fundus mit Zustellung, letzter Abruf |
| Speicherplatz | Datenbank, Dokumente in der Ablage, freier und gesamter Platz des Datenträgers |
| Größte Tabellen | die acht größten Tabellen der Datenbank |
| Datenbestand | Partner, aktive Mitgliedschaften, Buchungen, Kontoumsätze, Einträge im Änderungsprotokoll, Benutzerkonten |
| Betrieb | Aufträge in der Warteschlange, gescheiterte Aufträge, Fundus-Stand, PHP und PostgreSQL |

## Unterlagen

**Unterlagen** enthält die Verfahrensdokumentation, das Verzeichnis der Verarbeitungstätigkeiten (VVT) und die technischen und organisatorischen Maßnahmen (TOMs). Sie gelten für genau den Programmstand, der gerade läuft. Mit jedem Update ändern sie sich mit. Gedacht sind sie für Kassenprüfung, Finanzamt, Steuerberatung und Datenschutz, die keinen Zugang zum Quellcode haben.

| Unterlage | sehen darf, wer … |
|---|---|
| Verfahrensdokumentation | das Kassenbuch einzeln sehen darf (Kasse, Kassenprüfung, Betriebsprüfung, Steuerberatung) oder Benutzer verwaltet |
| VVT und TOMs | Datenschutzanfragen bearbeitet (Datenschutz) oder Benutzer verwaltet |

<img src="bilder/berichte-unterlagen.png" alt="Seite Unterlagen mit den Karten Verfahrensdokumentation, VVT und TOMs">

**Öffnen** zeigt die Unterlage als Druckseite. Oben steht der Programmstand. Mit **Drucken** und dem Ziel „Als PDF speichern“ wird daraus ein PDF zum Weitergeben. Auch der Vereins-Export enthält die drei Unterlagen im Ordner `dokumentation/`.

---

[← 12. Mitgliederportal & Formulare](portal.md) · [Zurück zur Startseite](README.md)
