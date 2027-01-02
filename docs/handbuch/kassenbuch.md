[Handbuch](README.md) › 4. Kassenbuch

# 4. Kassenbuch

Das Kassenbuch ersetzt die bisherige Excel-Tabelle. Es ist so gebaut, dass es die Anforderungen von Finanzamt und Kassenprüfung erfüllt: Jede Bewegung auf einem Konto oder in der Barkasse wird gebucht, hat einen Beleg und wird festgeschrieben. Danach ist sie unveränderlich; Fehler korrigiert ein Storno.

Vier Begriffe:

| Begriff | Bedeutung |
|---|---|
| **Kontoumsatz** | eine Bewegung auf einem Geldkonto, so wie sie auf dem Kontoauszug steht, oder eine Barbewegung |
| **Buchung** | die fachliche Einordnung eines oder mehrerer Umsätze: Kategorie, steuerliche Sphäre, Projekt, Text |
| **Beleg** | der Nachweis: Rechnung, Quittung, Kontoauszug oder Eigenbeleg, mit fortlaufender Nummer je Geschäftsjahr |
| **Festschreiben** | macht eine Buchung unveränderlich; spätestens zum Ende des Folgemonats |

Der Weg vom Kontoauszug zur festgeschriebenen Buchung:

```
Kontoauszug einlesen → Umsatz → Buchen (Kategorie, Sphäre) → Beleg zuordnen → Festschreiben
```

## Kontoumsätze

**Kassenbuch › Kontoumsätze** zeigt die Umsätze aller Geldkonten. Beim Öffnen steht der Filter auf **Stand: zu erledigen**: Man sieht nur Umsätze, die noch gebucht werden müssen. Das **×** am Filter über der Tabelle zeigt alle Umsätze; das gilt genauso in **Kassenbuch** und **Belege**. Neue Umsätze kommen auf zwei Wegen:

- **Kontoauszug einlesen**: die Datei aus dem Online-Banking (camt.053) hochladen. Fundus zeigt eine Vorschau und legt nichts doppelt an, auch wenn dieselbe Datei zweimal eingelesen wird. Derselbe Knopf nimmt die [PDF-Auszüge der Bank](#pdf-auszüge-der-bank) an. Mehrere Dateien auf einmal gehen auch.
- **Umsatz erfassen**: von Hand, vor allem für die Barkasse. Barbewegungen werden tagesgenau erfasst.

<img src="bilder/kassenbuch-kontoumsaetze.png" alt="Liste der Kontoumsätze mit dem Filter „Stand: zu erledigen“: nur offene Umsätze">

### Umsätze direkt von der Bank abrufen

Hat die Administration den Bankabruf eingerichtet, holt Fundus die Umsätze der Bankkonten selbst ab: automatisch zu festen Uhrzeiten (Vorgabe 6:30 und 18:30 Uhr) und jederzeit mit dem Knopf **Umsätze abrufen** oben rechts (ebenso auf der [Startseite](grundlagen.md#startseite) in der Kachel „Kontenstände“). Der Knopf startet ohne Rückfrage; verlangt die Bank eine Freigabe, steht die Bitte darum in der Zeile unter dem Titel. Abgerufen werden nur Konten, die unter **Geldkonten** mit ihrer IBAN stehen, jeweils die letzten 14 Tage; was schon da ist, legt Fundus nicht noch einmal an. Unter dem Titel steht, wann zuletzt abgerufen wurde und wie viele Umsätze neu dazukamen.

<img src="bilder/kassenbuch-bankabruf.png" alt="Kontoumsätze mit dem Knopf „Umsätze abrufen“ oben rechts, darunter die Zeile „Zuletzt von der Bank abgerufen am … Uhr: 4 neue Umsätze.“">

- Nach dem Klick fragt Fundus kurz nach und zeigt dann „Umsätze werden von der Bank abgerufen …“. Meist ist der Abruf nach einer halben Minute fertig; die Liste lädt dann von selbst neu, und eine Meldung nennt die Zahl der neuen Umsätze.
- **Freigabe in der TAN-App:** Alle paar Monate verlangt die Bank eine Bestätigung. Dann steht da „Bitte den Abruf in der TAN-App der Bank freigeben.“, und auf dem Telefon der Person, auf die der Bankzugang läuft, kommt eine Anfrage. Nach der Freigabe geht es von selbst weiter. Die automatischen Abrufe warten so lange.
- **Rot:** „Der Bankabruf meldet sich nicht“ heißt, der Bank-Container auf dem Server läuft nicht; dann bitte die Administration informieren. Eine Datei, die Fundus nicht einlesen konnte (zum Beispiel für ein Konto, das unter Geldkonten fehlt), steht mit dem Grund rot unter dem Titel.
- Die Uhrzeiten und die Zahl der Tage stehen in der Einrichtung unter Vereinsparametern („Bankabruf: Uhrzeiten“, „Bankabruf: Tage zurück“). Ohne Uhrzeiten wird nur auf Knopfdruck abgerufen.
- Den Kontoauszug (camt.053) kann man weiterhin zusätzlich hochladen, etwa am Monatsende; doppelt wird dadurch nichts.

### PDF-Auszüge der Bank

Den monatlichen Kontoauszug als PDF legst du als Nachweis zu den Umsätzen. Umsätze entstehen daraus nicht; die kommen aus der camt-Datei oder dem Bankabruf.

1. **Kontoauszug einlesen** wählen und eine oder mehrere PDFs hineinziehen. Fundus zeigt gleich, was es erkannt hat. Gehört die IBAN zu keinem Geldkonto, sagt es das und speichert nichts.
2. Nach **Einlesen** öffnet sich je PDF ein Fenster: links der Auszug, rechts **Konto**, **Auszug Nr.**, **Jahr**, **Von**, **Bis** und **Endsaldo**. Was Fundus nicht sicher lesen konnte, steht gelb oben und bleibt leer; schreib es vom Auszug ab. Das gilt auch für gescannte Auszüge.
3. Ist **Als Kontoabgleich erfassen** eingeschaltet, vergleicht Fundus den Endsaldo mit dem eigenen Bestand am letzten Tag des Auszugs. Bei einer Differenz verlangt es eine Erklärung. Fehlen nur noch die Umsätze des Monats, schalte den Abgleich hier aus, lies die camt-Datei ein und erfasse ihn danach unter **Kontoabgleich**.
4. **Speichern**. Bei mehreren PDFs folgt gleich die nächste, die älteste zuerst.

<img src="bilder/kassenbuch-auszug-pdf.png" alt="Dialog Kontoauszug prüfen: links die PDF des Auszugs 3/2027, rechts Konto, Nummer, Jahr, Zeitraum und Endsaldo, darunter der Vergleich mit dem Bestand in Fundus">

- **Vergleiche die Angaben genau:** Nach dem Speichern lassen sie sich nicht mehr ändern.
- **Später** schließt das Fenster. Die noch nicht geprüften Auszüge liegen dann unter **Post & Dokumente › Ablage** als offen; **Ansehen** zeigt dort dieselben Felder.
- **Schon abgelegte PDFs** verbindet Fundus nicht von selbst mit den Umsätzen. Markiere sie unter **Post & Dokumente › Ablage** (Filter „Erledigte“ auf „anzeigen“) und wähle **Kontoauszüge prüfen**; sie öffnen sich nacheinander. Ein vorhandener Beleg und seine Buchungen bleiben, wie sie sind. Für einen einzelnen steht unter ⋮ **Als Kontoauszug erfassen**.
- Jede Auszugsnummer gibt es je Konto und Jahr nur einmal. Fehlt zwischen zwei Auszügen eine Nummer, meldet Fundus das nach dem Speichern.

Die **Gegenpartei** eines Umsatzes öffnet den Partner in der Seitenleiste, wenn ihre IBAN genau einem Partner gehört.

Jede Zeile zeigt Tag und Konto, Betrag und Herkunft, Gegenpartei und Verwendungszweck jeweils übereinander. In der Spalte „Stand“ steht, ob ein Umsatz noch offen oder schon gebucht ist. **Kontoauszug** unter dem Betrag (Herkunft) öffnet die Datei der Bank, aus der der Umsatz eingelesen wurde, mit allen Umsätzen dieses Auszugs; gibt es für den Tag einen PDF-Auszug, öffnet sich dieser ([Post & Dokumente › Ansehen](post-und-dokumente.md#ansehen-und-einordnen)). Der Filter **Zeitraum** (Tag von, Tag bis) zeigt die Umsätze einzelner Tage; so öffnet ihn auch der Link aus dem Kontoauszug, zusammen mit dem Konto.

Für offene Umsätze gibt es:

- **Buchen** (Symbol mit Haken): Die erste Buchungszeile trägt schon den Betrag des Umsatzes. Fundus schlägt Kategorie und Sphäre vor; beides lässt sich ändern, auch eine Aufteilung auf mehrere Kategorien. Gab es schon Buchungen an dieselbe IBAN oder denselben Namen, ist deren Kategorie vorbelegt. Unten im Formular steht der **passende Beleg** (gleicher Betrag, Rechnungsnummer im Verwendungszweck, gleiche IBAN), falls einer ohne Buchung wartet; er wird beim Buchen gleich zugeordnet. Das Feld nimmt **mehrere Belege**: Bei einer Auslagenerstattung mit mehreren Rechnungen sucht man die weiteren nach Nummer oder Aussteller dazu. Jeder Beleg erscheint mit Nummer, Art, Aussteller, Datum, Betrag und Rechnungsnummer.

  Das **Buchungsdatum** ist immer der Tag des Umsatzes; es steht oben im Dialog und lässt sich nicht ändern. So laufen Kassenbuch und Kontoauszug nie auseinander.

  **Aufteilen mit der Restzeile:** Trägt man in einer Zeile einen kleineren Betrag ein, erscheint darunter die Zeile „Rest, noch nicht verteilt“ mit genau dem fehlenden Betrag. Ändert man danach einen Betrag, rechnet sie beim Tippen mit. Mit einer Kategorie in der Restzeile ist der Rest verteilt. Tippt man in der Restzeile selbst einen anderen Betrag, wird sie eine normale Zeile, und darunter erscheint eine neue Restzeile. Ergeben die Zeilen den Umsatzbetrag, verschwindet die Restzeile. Gebucht werden kann erst, wenn kein Rest mehr offen ist. Dasselbe gilt für **Zeilen ändern** im Kassenbuch.

<img src="bilder/kassenbuch-umsatz-buchen.png" alt="Dialog Umsatz buchen: 30 € in der ersten Zeile, darunter die Restzeile mit 20 €">

  **Rücklastschrift mit Bankgebühr:** Bucht die Bank eine Lastschrift samt Gebühr zurück (etwa 27,00 € für 24,00 € Beitrag und 3,00 € Gebühr), legt der Dialog gleich zwei Zeilen an: den Beitrag mit der Kategorie seiner Beitragsart (bei einer Lastschrift aus Fundus, sonst die Kategorie früherer Buchungen an dieselbe IBAN) und die Gebühr mit der Kategorie „Bankgebühr“, Text „Rücklastschriftgebühr“. Die Gebühr kommt aus dem Kontoauszug der Bank; fehlt sie dort, aus dem Unterschied zum eingezogenen Betrag. Welche Kategorie die Gebühr bekommt, steht im Vereinsparameter „Buchungskategorien für Entgelte der Bank“ (Vorgabe „Bankgebühr; Bankgebühr Rücklastschrift“, es gilt die erste, die es gibt). Weist der Auszug bei einer anderen Abbuchung ein Entgelt aus, teilt der Dialog sie genauso auf. Ob die Gebühr dem Mitglied weiterberechnet wird, entscheidet sich nicht hier, sondern beim Erfassen der [Rücklastschrift](beitraege-und-lastschrift.md).

<img src="bilder/kassenbuch-umsatz-ruecklastschrift.png" alt="Dialog Umsatz buchen für eine Rücklastschrift über 27 €: erste Zeile 24 €, zweite Zeile 3 € mit Kategorie Bankgebühr Rücklastschrift, Sphäre Vermögensverwaltung, Text Rücklastschriftgebühr">

  **Beitrag gleich zuordnen:** Passt ein Eingang eindeutig zu einer offenen Beitragsforderung (nach Mitgliedsnummer im Verwendungszweck, IBAN, Name und Betrag, wie unter [Zahlungseingänge](beitraege-und-lastschrift.md)), steht unten im Dialog „Beitrag gleich zuordnen“ mit Mitglied, Forderung und Betrag, schon angehakt; die Kategorie der Beitragsart ist vorbelegt. **Buchen** bucht dann und ordnet den Eingang gleich der Forderung zu, in einem Schritt. Ist es doch kein Beitrag (etwa eine Spende desselben Mitglieds), den Haken entfernen. Ist der Eingang höher als offen, wird nur der offene Betrag zugeordnet; den Rest ordnet man unter Zahlungseingänge zu oder vermerkt ihn als Guthaben.

<img src="bilder/kassenbuch-umsatz-beitrag.png" alt="Dialog Umsatz buchen: Kategorie Mitgliedsbeiträge vorbelegt, unten angehakt „Beitrag gleich zuordnen: 6 Karl Altmann, Mitgliedsbeitrag 2026, 24,00 €“">

  **Geldspende gleich mit erfassen:** Wählt man eine Spendenkategorie (Vorgabe „Spenden“, einstellbar im Vereinsparameter „Buchungskategorien für Geldspenden“), erscheinen unten **Als Geldspende erfassen** (angehakt), **Spender** und **Zweckbindung**. Der Spender ist vorbelegt, wenn von derselben IBAN schon einmal gespendet wurde oder die IBAN zu genau einer Bankverbindung in Fundus gehört; fehlt die Person noch, legt das **+** sie an. Leer bleibt die Spende anonym. Mit **Buchen** entsteht die Spende zusammen mit der Buchung; sie steht dann unter [Spenden](spenden.md) zum Danken und Bestätigen.

<img src="bilder/kassenbuch-umsatz-spende.png" alt="Dialog Umsatz buchen mit Kategorie Spenden: unten angehakt Als Geldspende erfassen, daneben Spender mit Plus zum Anlegen und Zweckbindung">

  **Buchen und nächster** (unten neben „Buchen“) ist für das Abarbeiten eines Kontoauszugs gedacht: Es bucht den Umsatz und öffnet gleich den nächsten offenen Umsatz der Liste, in ihrer Reihenfolge und mit ihren Filtern. Gibt es keinen mehr, meldet Fundus das und schließt den Dialog.

- **Beitrag zuordnen**: einen schon gebuchten Eingang einer offenen Beitragsforderung zuordnen.
- **Als Beitrag buchen**: mehrere Eingänge markieren, etwa alle Beitragsüberweisungen eines Auszugs. Jeder Eingang, der eindeutig zu einer offenen Forderung passt, wird mit der Kategorie der Beitragsart gebucht und zugeordnet. Eingänge ohne eindeutigen Vorschlag, Überzahlungen und Ausgaben bleiben offen; Fundus nennt sie danach mit Grund, damit man sie einzeln bucht.
- **Als Rücklastschrift übernehmen** (roter Pfeil zurück): erscheint bei einer Abbuchung, die Fundus als Rückläufer einer eigenen Lastschrift erkennt (Referenz der Lastschrift im Umsatz). Der Link öffnet unter [Beiträge & Lastschrift › Lastschrift](beitraege-und-lastschrift.md) die Übernahme der Rückläufer mit genau diesem Umsatz vorgewählt. Ohne das Recht „Lastschriftlauf erstellen“ ist das Symbol ausgegraut.
- **Gemeinsam buchen**: Ging eine Zahlung in mehreren Überweisungen raus, etwa wegen des Überweisungslimits der Bank 1.500 € und 2.000 € für eine Rechnung über 3.500 €, alle Teile markieren und oben **Gemeinsam buchen** wählen. Es öffnet sich derselbe Dialog wie bei „Buchen“, nur mit der Summe als Betrag; oben stehen Anzahl, Konto, Tage und Summe. Der Beleg über den Gesamtbetrag ist vorgeschlagen, falls er schon da ist. Es entsteht **eine Buchung** mit allen Umsätzen und dem Datum des letzten Umsatzes. Einnahmen und Ausgaben gemischt lehnt der Knopf ab.

<img src="bilder/kassenbuch-gemeinsam-buchen.png" alt="Dialog Umsätze gemeinsam buchen: zwei Überweisungen über zusammen 3.500 € mit vorgeschlagener Rechnung">

- **Als Geldtransfer buchen**: zwei Umsätze markieren, die zusammengehören, etwa die Bareinzahlung aus der Kasse auf das Girokonto. Das geht auch, wenn beide Umsätze auf **demselben Konto** liegen, etwa nach einer versehentlichen Überweisung an das eigene Girokonto: Abgang und Gutschrift markieren und als Geldtransfer buchen. Es entsteht weder Einnahme noch Ausgabe. Als Beleg dient der Kontoauszug, ein Eigenbeleg ist nicht nötig.
- **Berichtigen** und **Löschen** gehen nur bei von Hand erfassten Umsätzen und nur, solange sie nicht gebucht sind. Steckt der Umsatz in einer Buchung, die noch nicht festgeschrieben ist: die Buchung im Kassenbuch **verwerfen**, dann lässt sich der Umsatz löschen.

### Falsch erfassten Umsatz ausgleichen

War ein von Hand erfasster Umsatz schon in einer festgeschriebenen Buchung, bleibt er stehen (GoBD). So wird er aufgehoben:

1. Die Buchung im Kassenbuch **stornieren**; der Umsatz ist danach wieder offen.
2. **Umsatz erfassen**: gleiches Konto, gleicher Betrag mit umgekehrtem Vorzeichen, im Verwendungszweck ein Hinweis wie „Ausgleich doppelt erfasster Umsatz“.
3. Beide Umsätze markieren und **Als Geldtransfer buchen**. Sie ergeben zusammen 0, der Kontostand ändert sich nicht.
4. Unter **Belege** einen **Eigenbeleg** anlegen und das Feld **Betrag leer lassen** (kein Geldfluss); in der Begründung steht, was passiert ist. Den Eigenbeleg der Buchung zuordnen, von einer zweiten Person bestätigen lassen und festschreiben.

## Kassenbuch

**Kassenbuch › Kassenbuch** listet beim Öffnen die Buchungen, die noch **zu erledigen** sind (nicht festgeschrieben); das × am Filter zeigt alle. Jede Zeile hat laufende Nummer, Datum (darunter die Art), Text (darunter die Sphäre), Betrag (darunter das Konto) und Stand (darunter der Beleg). Die Spalte „Storno zu“ lässt sich über die Spaltenauswahl einblenden.

Die **Lfd. Nr.** zählt die Buchungen in der Reihenfolge, in der sie erfasst wurden, nicht nach Datum. Wer etwa die Nacherfassung mit dem Dezember beginnt, hat als Nr. 1 eine Dezember-Buchung; das ist richtig so. Lücken entstehen, wenn eine Buchung vor dem Festschreiben verworfen wird; sie steht dann im Änderungsprotokoll. Lückenlos je Geschäftsjahr ist die **Belegnummer**. Beim Zeigen auf die Spalte „Beleg“ erscheinen die Belege mit Art, Aussteller, Datum und Betrag. Eine **Sprechblase** hinter dem Text heißt: Zur Buchung gibt es **Informationen** (siehe unten); beim Zeigen darauf erscheinen sie. Die Suche findet auch diesen Text. Ein **⚠** in der Spalte „Beleg“ steht bei abweichendem Belegbetrag und, wenn zwei Belege der Buchung **dieselbe Datei** haben; der Tooltip nennt die Belege.

<img src="bilder/kassenbuch-kassenbuch.png" alt="Kassenbuch mit dem Filter „Stand: zu erledigen“: vier nicht festgeschriebene Buchungen">

Rechts stehen nur Symbole: das **Auge** öffnet die Buchung (ein Klick auf die Zeile tut dasselbe), das **Schloss** schreibt sie fest, **⋯** öffnet das Menü mit allen übrigen Aktionen. So passt die Liste auch bei einem 1280 Pixel breiten Fenster ohne Seitwärtsrollen.

Der Filter **Buchungszeilen** zeigt die Buchungen mit einer Zeile einer bestimmten **Kategorie**, **Sphäre** oder nur **Einnahmen** bzw. **Ausgaben**. Ist er gesetzt, steht über der Liste die **Summe der passenden Buchungszeilen** im gewählten Geschäftsjahr, so gerechnet wie im Bericht „Steuer und Finanzen“ (Stornos mindern sie). So öffnet ihn auch jede Zahl in [Berichte › Steuer und Finanzen](berichte.md#von-der-zahl-zur-buchung-prüfpfad).

Kommt man aus der Partneransicht („Buchungen“ im Mitgliedskonto), zeigt das Kassenbuch nur die Buchungen zu diesem Partner: Zeilen für ihn, seine Spenden und Zahlungen auf seine Forderungen. **Nur: Name ×** über der Tabelle hebt das auf.

<img src="bilder/kassenbuch-pruefpfad.png" alt="Kassenbuch, gefiltert auf die Buchungszeilen einer Kategorie im Geschäftsjahr, darüber die Summe der passenden Zeilen">

### Eine Buchung bearbeiten

Das Fenster einer Buchung ist der Arbeitsplatz: Alles, was man mit ihr tun kann, geht dort, ohne das Fenster zu verlassen. Nach jeder Aktion zeigt es gleich den neuen Stand. Die Kopfzeile nennt bei einer festgeschriebenen Buchung, wann und von wem sie festgeschrieben wurde, und bei einer nacherfassten Buchung die Belegnummer aus dem alten Ordner.

<img src="bilder/kassenbuch-buchung-ansehen.png" alt="Fenster einer Buchung: oben Datum, Text, Betrag und Stand mit den Knöpfen Festschreiben, Festschreiben und nächste, Korrigieren, Zeilen ändern und Verwerfen; links Kontoumsätze mit dem Link Beitrag zuordnen und Buchungszeilen, rechts Belege mit den Knöpfen Zuordnen, Hochladen und Eigenbeleg in der Überschrift, darunter weitere Dokumente mit Anhängen">

- **Oben** stehen Datum, Art, Text, Betrag und Stand, rechts **‹ ›** zum Blättern zur vorigen oder nächsten Buchung der Liste, mit deren Filtern und Sortierung.
- **Informationen zur Buchung** darunter: eine Notiz zur Erläuterung, zum Beispiel „Beleg 2027-0013 ist dieselbe Rechnung wie 2027-0012, versehentlich doppelt angehängt“. Über **Informationen ergänzen** bzw. **Informationen ändern** lässt sie sich jederzeit bearbeiten, auch nach dem Festschreiben, nach einem Storno und im abgeschlossenen Geschäftsjahr, ohne Begründung. Jeder Stand steht im Reiter **Änderungen**. Buchungstext, Beträge und Belege bleiben nach dem Festschreiben fest; dafür gibt es nur das Storno. Die Informationen stehen auch im Kassenbuch des Kassenprüfungspakets.

  <img src="bilder/kassenbuch-buchung-informationen.png" alt="Fenster der Buchung Kontoführung Januar: unter dem Kopf die Informationen zur Buchung mit Link Informationen ändern, rechts zwei Belege mit dem Hinweis gleiche Datei wie Beleg">

- **Knöpfe**: Es erscheinen nur die Knöpfe, die gerade passen, und jeder steht dort, wo er wirkt. Oben stehen die Schritte für die ganze Buchung: vor dem Festschreiben **Festschreiben** und **Festschreiben und nächste** (farbig, der nächste Schritt), **Korrigieren**, **Zeilen ändern** und **Verwerfen**; danach nur **Stornieren**. Die Knöpfe für Nachweise stehen in der Überschrift ihres Abschnitts: bei **Belege** **Zuordnen**, **Hochladen** und (vor dem Festschreiben) **Eigenbeleg**, bei **Weitere Dokumente** **Anhängen**. Im Menü ⋯ der Zeile heißen sie **Beleg zuordnen**, **Beleg hochladen**, **Eigenbeleg** und **Dokument anhängen**.
- **Eigenbeleg** (bei Belege): legt einen Eigenbeleg an und ordnet ihn gleich dieser Buchung zu, ohne Umweg über den Reiter Belege. Vorbelegt sind das Datum der Buchung, der **noch fehlende Betrag** (Buchungsbetrag abzüglich der Belege, die schon dranhängen, mit Vorzeichen; ist nichts mehr offen, bleibt das Feld leer), die Gegenpartei des Kontoumsatzes als Aussteller und der Buchungstext unter „Informationen zum Beleg“. Die Begründung, warum es keinen Fremdbeleg gibt, schreibt man selbst. Die Belegnummer kommt aus dem Geschäftsjahr der Buchung. Danach gilt alles wie beim [Eigenbeleg im Reiter Belege](#belege): PDF für die Ablage, Bestätigung durch eine zweite Person.

  <img src="bilder/kassenbuch-buchung-eigenbeleg.png" alt="Dialog Eigenbeleg zu Buchung Nr. 4: Datum, Aussteller Stadtwerke, Betrag -128,40 € und Informationen zum Beleg sind aus der Buchung vorbelegt, die Begründung ist leer">
- **Links** die Kontoumsätze und die Buchungszeilen mit Kategorie, Sphäre und Betrag. Unter einem **Eingang** steht, welcher Forderung er zugeordnet ist (z. B. „Erika Muster, Beitrag 2027: 24,00 €“) und was davon noch nicht zugeordnet ist. Mit **Beitrag zuordnen** ordnet man ihn gleich hier einer offenen Forderung zu, etwa eine Beitragsüberweisung oder eine Barzahlung: Es öffnet sich derselbe Dialog wie unter [Beiträge & Lastschrift › Zahlungseingänge](beitraege-und-lastschrift.md), mit den Vorschlägen nach Mitgliedsnummer, IBAN, Name und Betrag. Das geht auch nach dem Festschreiben, weil die Zuordnung die Buchung nicht ändert. Nicht jeder Eingang ist ein Beitrag (Kuchenverkauf, Spende): Dann einfach nichts zuordnen. Aufheben und Guthaben gehen weiter unter Zahlungseingänge. Für die Namen braucht man das Recht „Mitglieder sehen“. Ist eine Einnahme der Buchung noch keine Spende, steht unter dem Eingang zusätzlich **Spende erfassen**: Es öffnet sich ein kleines Fenster mit Einnahme, Spender (vorbelegt wie beim Buchen) und Zweckbindung.
- **Rechts** die Belege und darunter die weiteren Dokumente. Hinter jedem Beleg steht ein Symbol zum **Lösen**, solange die Buchung nicht festgeschrieben ist; der Beleg bleibt erhalten und lässt sich einer anderen Buchung zuordnen. Ein Eigenbeleg ohne Bestätigung zeigt „Bestätigung fehlt“ und daneben **Bestätigen** für die zweite Person. Hat ein Beleg genau dieselbe Datei wie ein anderer Beleg oder ein anderes Dokument, steht darunter **⚠ gleiche Datei wie Beleg …**. Fundus vergleicht dafür den Fingerabdruck der Datei (SHA-256): Nur byte-gleiche Dateien zählen, ein zweiter Scan derselben Rechnung nicht.
- **Summe der Belege** unter der Belegtabelle, bei Einnahmen und Ausgaben: Weicht sie vom Betrag der Buchung ab, steht darunter ein gelber Hinweis mit der Abweichung. Ein Beleg, der an mehreren Buchungen hängt, etwa ein Kontoauszug, ist als **Sammelbeleg** markiert und zählt nicht mit.
- **Reiter Änderungen**: wer wann was an der Buchung getan hat, aus dem Änderungsprotokoll, mit Begründung (erfasst, Beleg verknüpft oder gelöst, Zeilen geändert, festgeschrieben, storniert).

**Nachvollziehen, ohne das Fenster zu verlassen.** Was zur Buchung gehört, öffnet sich als zweites Fenster darüber. **Zurück zur Buchung** schließt es wieder, die Buchung bleibt offen.

- **Kontoumsatz**: Ein Klick auf das Datum oder auf **ansehen** in der Spalte Auszug zeigt alle Angaben der Bank (Konto, Buchungstag, Wertstellung, Gegenpartei mit IBAN, Verwendungszweck, Referenzen, bei einer Rücklastschrift den Grund) und darunter den Kontoauszug, aus dem der Umsatz eingelesen wurde, mit allen seinen Umsätzen. Der eigene ist farbig hervorgehoben. Ein von Hand erfasster Umsatz hat keinen solchen Auszug. Liegt der Tag in einem PDF-Auszug der Bank, steht oben unter „Auszug der Bank“ der Link dorthin.

  <img src="bilder/kassenbuch-buchung-umsatz.png" alt="Fenster Kontoumsatz über dem Fenster der Buchung: oben Konto, Betrag, Tage, Gegenpartei, IBAN, Verwendungszweck und Referenzen, darunter der Kontoauszug mit allen Umsätzen, der eigene hervorgehoben">

- **Beleg und weitere Dokumente**: Ein Klick auf die Belegnummer, den Titel oder **Datei** zeigt die Datei in der Vorschau von Fundus, wie unter [Post & Dokumente › Ansehen](post-und-dokumente.md#ansehen-und-einordnen), nur zum Ansehen. Unten stehen **Herunterladen**, **In neuem Tab öffnen** und **Unter Dokumente öffnen**; der letzte Knopf verlässt die Seite, etwa um das Dokument einzuordnen. Ist der Beleg eine **E-Mail** (.eml), zeigt das Fenster die Mail lesbar mit Kopf, Anhängen und Text; die Mail selbst bleibt der Beleg, ein PDF davon braucht es nicht. Ein Papierbeleg ohne Datei führt weiter zur Belegliste.

  <img src="bilder/kassenbuch-buchung-beleg.png" alt="Fenster Beleg über dem Fenster der Buchung: die PDF-Datei in der Vorschau, unten die Knöpfe Herunterladen, In neuem Tab öffnen, Unter Dokumente öffnen und Zurück zur Buchung">

- **Storno**: „Storno zu Nr. …“ und „Storniert durch Nr. …“ zeigen die andere Buchung im selben Fenster, auch wenn die Filter der Liste sie gerade ausblenden.
- Nur der **Partner** einer Buchungszeile führt weiterhin zur Partneransicht.
- Die **Kategorie** einer Buchungszeile öffnet das Kassenbuch mit allen Zeilen dieser Kategorie und Sphäre im Geschäftsjahr; die Summe darüber ist die Zahl im Bericht „Steuer und Finanzen“ (Prüfpfad vom Beleg zum Bericht).

Wer möchte, dass Fundus am letzten Tag der Frist selbst festschreibt, schaltet in den Vereinsparametern **Automatisch festschreiben am Ende der Frist** ein (Vorgabe aus). Dann schreibt Fundus abends alles fest, was bis dahin noch offen ist und einen Beleg hat; an der Buchung steht „automatisch nach Frist“. Buchungen ohne Beleg bleiben unter „Festschreibung überfällig“.

**Festschreiben und nächste** ist für die Monatsarbeit gedacht: Es schreibt die Buchung fest und öffnet gleich die nächste noch nicht festgeschriebene Buchung der Liste. Wer vorher den Filter „Beleg › nicht festgeschrieben“ setzt, geht so einen Monat Buchung für Buchung durch.

Die Aktionen im Einzelnen (im Fenster oder im Menü **⋯** der Zeile):

- **Schnellster Weg:** In der Spalte **Beleg** auf **fehlt** klicken. Das Fenster **Beleg ergänzen** schlägt einen passenden, schon erfassten Beleg vor; gibt es keinen, steht **Neue Datei hochladen** gleich vorn.
- **Beleg zuordnen** oder **Beleg hochladen** verknüpft den Nachweis. Ohne Beleg lässt sich nicht festschreiben. Beim Kontoauszug, der viele Buchungen belegt, bleibt das Feld Betrag leer; 0 € nimmt Fundus bei keinem Beleg an. Beim Zuordnen stehen die passenden Belege oben und der beste ist vorgewählt; Rechnungsnummer und IBAN lassen sich beim Hochladen mit angeben. Eine Buchung kann **mehrere Belege** haben, etwa alle Rechnungen einer Auslagenerstattung: im Feld „Belege“ einfach mehrere wählen. Liegt dieselbe Datei schon in Fundus, zeigt Fundus nach dem Hochladen einen gelben Hinweis mit dem vorhandenen Beleg oder Dokument (das gilt auch für „Dokument anhängen“ und den Reiter Belege). Gespeichert wird trotzdem.
- **Beleg zuordnen für mehrere Buchungen**: Buchungen links anhaken und oben die Sammelaktion „Beleg zuordnen“ wählen, etwa um einen Kontoauszug allen Buchungen seines Zeitraums zuzuordnen. Schon bestehende Verknüpfungen bleiben, wie sie sind.
- **Dokument anhängen**: ein Dokument, das kein Beleg ist, an die Buchung hängen, etwa den Schriftwechsel zu einer Spende, eine Vereinbarung oder ein Foto. Entweder ein vorhandenes Dokument wählen (Suche nach Titel oder Nummer) oder eine neue Datei mit Dokumentklasse hochladen. Die Anlage bekommt keine Belegnummer und zählt nicht fürs Festschreiben. Weil sie die Buchung nicht ändert, geht sie auch an einer festgeschriebenen Buchung. Das Fenster zeigt sie unter „Weitere Dokumente“. **Anlage lösen** entfernt sie wieder, mit Begründung; das Dokument bleibt in der Ablage.
- **Festschreiben** macht die Buchung unveränderlich. Weisen die Belege einen anderen Betrag aus als die Buchung, steht im Bestätigungsfenster ein gelber Hinweis mit der Abweichung, und die Spalte „Beleg“ zeigt ein ⚠ (Tooltip mit Beträgen). Festschreiben geht trotzdem; die Abweichung, etwa Skonto oder eine Gebühr, gehört dann in den Buchungstext. Verglichen werden nur Belege mit Betrag, die allein an dieser Buchung hängen, ohne Vorzeichen.
- Für eine noch nicht festgeschriebene Buchung außerdem:
  - **Korrigieren**, wenn sie falsch erfasst ist, etwa als Geldtransfer statt als Einnahme: Die Buchung wird mit Begründung verworfen und ihre Umsätze öffnen sich gleich zum Neubuchen. Bei einem Umsatz erscheint sofort der Dialog „Umsatz buchen“, bei mehreren (Geldtransfer) die Kontoumsätze, gefiltert auf genau diese. Belege bleiben erhalten und lassen sich beim Neubuchen wieder zuordnen.
  - **Zeilen ändern** (nicht beim Geldtransfer, der hat keine Zeilen) und **Verwerfen**.

  <img src="bilder/kassenbuch-korrigieren.png" alt="Dialog Buchung korrigieren mit Pflichtfeld Begründung und Knopf Verwerfen und neu buchen">

- **Verwerfen für mehrere Buchungen**: Buchungen links anhaken und oben die Sammelaktion „Verwerfen“ wählen. Es werden alle verworfen oder keine; ist eine davon festgeschrieben, nennt die Meldung ihre Nummer. Die Begründung gilt für alle und steht im Änderungsprotokoll.
- **Stornieren** erzeugt bei einer festgeschriebenen Buchung eine Gegenbuchung mit Verweis und Begründung. Danach bucht man neu.
- **Verrechnung erfassen** für Vorgänge ohne Geldfluss.
- **Excel nacherfassen** liest eine Kassenbuch-Vorlage im Tabellenformat von Fundus ein, für die Übergangszeit, in der das Kassenbuch noch in Excel geführt wurde.

<img src="bilder/kassenbuch-dokument-anhaengen.png" alt="Dialog Dokument anhängen mit vorhandenem Dokument oder neuer Datei, Dokumentklasse und Bezug „Anlage zu“">

### Steuerliche Sphären

Jede Buchungszeile gehört zu einer der vier Sphären eines gemeinnützigen Vereins: ideeller Bereich, Vermögensverwaltung, Zweckbetrieb, wirtschaftlicher Geschäftsbetrieb. Die Kategorie bringt einen Vorschlag mit, zum Beispiel „Verkauf Speisen und Getränke“ → wirtschaftlicher Geschäftsbetrieb. Bei Festen mit gemischten Einnahmen helfen **Aufteilungsschlüssel**. Ein Vorschlag lässt sich immer von Hand ändern.

## Belege

**Belege** zeigt beim Öffnen die Belege, die noch **zu erledigen** sind: ohne Buchung oder ohne Bestätigung (das × am Filter zeigt alle). Jeder Beleg hat seine fortlaufende Nummer (z. B. 2027-0003, darunter das Belegdatum), Art (darunter der Ablageort), Aussteller (darunter die Informationen zum Beleg), Betrag und Stand (darunter die verknüpften Buchungen).

**Informationen zum Beleg** ist ein freier Text, woran man den Beleg wiedererkennt, zum Beispiel „Brötchen Sommerfest, 40 Stück“. Ohne Eingabe nimmt Fundus den Dateinamen; Belege von vor dem Update haben ihn ebenfalls bekommen. Der Text lässt sich über **Berichtigen** jederzeit ändern, auch nach dem Festschreiben und ohne Begründung. Eine Begründung braucht jede andere Änderung (Datum, Aussteller, Betrag, Ablageort, Rechnungsnummer, Zahlungsreferenz, IBAN).

**Stand „ersetzt“:** Ist der Beleg einer festgeschriebenen Buchung falsch, ersetzt ihn [Post & Dokumente › Ändern](post-und-dokumente.md#eingeordnete-dokumente-ändern) mit „Buchung stornieren und neu erfassen“ durch einen neuen Beleg zum selben Dokument. Der alte bleibt an Buchung und Storno stehen und zeigt den Stand **ersetzt**; beim Zeigen darauf steht die Nummer des neuen. Ein ersetzter Beleg lässt sich nicht mehr berichtigen und keiner weiteren Buchung zuordnen. Der Filter „Stand“ kennt auch „ersetzt“.

**Belege suchen:** Die Suche über der Liste und jede Belegauswahl (etwa „Beleg zuordnen“ in den Buchungen oder „Umsatz buchen“) durchsuchen alle Angaben: Nummer, Art, Aussteller, Informationen, Rechnungsnummer, Datum (01.03.2027) und Betrag (84,50 oder 84.50). Mehrere Wörter müssen alle vorkommen: „krause 84“ findet die Rechnung der Bäckerei Krause über 84,50 €.

<img src="bilder/kassenbuch-belege.png" alt="Belegliste mit dem Filter „Stand: zu erledigen“: Rechnung ohne Buchung und Eigenbeleg ohne Bestätigung">

- **Beleg erfassen**: mit einem Dokument, das schon in Fundus liegt (Feld „Vorhandenes Dokument“, Suche nach Titel oder Nummer, Treffer mit Nummer, Titel, Dokumentklasse und Eingangsdatum; ein Dokument aus dem Eingang bekommt dabei die Art der Belegart, und die Belegfelder füllt der Vorschlag der Belegerkennung), mit einer neuen Datei oder als Papierbeleg mit Ablageort. Rechnungsnummer, Zahlungsreferenz (Kundennummer oder Verwendungszweck laut Rechnung) und IBAN des Empfängers sind freiwillig, helfen aber beim Finden des Kontoumsatzes, warnen vor doppelten Rechnungen und geänderten IBANs und füllen den GiroCode zum Bezahlen.
- **Buchungen zuordnen** (Listensymbol): verknüpft den Beleg mit vielen Buchungen auf einmal. Oben Konto und Zeitraum wählen, darunter die Buchungen anhaken; jede Zeile zeigt die Belege, die die Buchung schon hat. Bei einem **Kontoauszug** sind das Konto, der Monat bis zum Belegdatum und alle Buchungen darin schon angehakt, die ihn noch nicht haben; man nimmt nur heraus, was nicht dazugehört.

<img src="bilder/kassenbuch-belege-buchungen-zuordnen.png" alt="Dialog Buchungen zuordnen mit Konto, Zeitraum und einer angehakten Buchung">

- **Bezahlen** (QR-Symbol, bei Belegen ohne Buchung mit IBAN): zeigt einen **GiroCode** für die Banking-App, daneben Empfänger, IBAN, Betrag und Verwendungszweck zum Vergleichen oder Abtippen. Als Verwendungszweck nimmt Fundus die Zahlungsreferenz der Rechnung (z. B. die Kundennummer) und die Rechnungsnummer. Rot darüber stehen Warnungen: **Geänderte IBAN** (an diesen Aussteller ging bisher Geld an ein anderes Konto), **Erste Zahlung an diese IBAN**, **Doppelte Rechnung?** In diesen Fällen vor dem Überweisen beim Aussteller nachfragen, und zwar über eine bekannte Telefonnummer, nicht über die Angaben auf der Rechnung. Fehlen IBAN, Aussteller oder Betrag, zeigt Fundus keinen Code, sondern den Grund; über **Berichtigen** lassen sich Rechnungsnummer, Zahlungsreferenz und IBAN nachtragen. Nach der Überweisung **Als bezahlt kennzeichnen**: Der Beleg steht dann auf **überwiesen** (blau), bis der Kontoumsatz da ist und zugeordnet wird. Wurde die Überweisung doch nicht ausgeführt, nimmt **Ändern › „Bezahlt“ zurücknehmen** das mit Begründung zurück. Im Fenster **Ansehen** einer Rechnung unter Post & Dokumente führt der Knopf **Bezahlen** hierher.

<img src="bilder/kassenbuch-beleg-bezahlen.png" alt="Fenster Beleg bezahlen: links der GiroCode, rechts Empfänger, IBAN, Betrag und Verwendungszweck, darüber eine rote Warnung zur ersten Zahlung an diese IBAN">

- **Umsatz zuordnen** (Kettensymbol, bei Belegen ohne Buchung): zeigt die passenden Kontoumsätze mit Grund, warum sie passen. Ist der Umsatz schon gebucht, hängt Fundus den Beleg an diese Buchung; ist er offen, bucht Fundus ihn mit der gewählten Kategorie (vorbelegt aus früheren Buchungen).
- Rechnungen aus dem Posteingang legt man am bequemsten über [Eingang bearbeiten](post-und-dokumente.md#eingang-bearbeiten-teilen-klasse-setzen-anlegen) an: Dort sind die Belegfelder schon gelesen.
- **Eigenbeleg**: wenn es keinen fremden Beleg gibt, etwa beim Kuchenverkauf ohne Kasse. Fundus fragt, warum es keinen Fremdbeleg gibt und wer gezahlt oder bekommen hat. Den **Betrag** leer lassen, wenn kein Geld geflossen ist (siehe [Falsch erfassten Umsatz ausgleichen](#falsch-erfassten-umsatz-ausgleichen)); 0,00 € nimmt Fundus nicht an. Ein Eigenbeleg muss von einer **zweiten Person bestätigt** werden; bis dahin zeigt er „Bestätigung fehlt“. Fundus legt zu jedem Eigenbeleg ein **PDF** ab (Spalte „Ablage“ › Datei, Dokumentklasse „Systembeleg“) mit allen Angaben, wer ihn wann angelegt und bestätigt hat, und dem Hinweis, dass er ohne Unterschrift gilt. Wer doch einen Papierordner führt, schaltet unter dem Zahnrad › Werte für diese Seite (Gruppe Kassenbuch) „Unterschriftsfelder auf dem Eigenbeleg“ ein; dann bekommt jedes neue PDF Felder für Aussteller und Bestätigung. Nach der Bestätigung oder einer Berichtigung kommt eine neue Version mit dem neuen Stand dazu; die alte bleibt. Ältere Eigenbelege ohne PDF bekommen es nach dem Update automatisch innerhalb einer Stunde.

## Geldkonten

Geldkonten sind Girokonto, Barkasse, Tagesgeld und ähnliche. Jedes hat eine Art und, bei Bankkonten, IBAN und BIC. Änderungen an der Bankverbindung des Vereins gehen über vier Augen.

<img src="bilder/kassenbuch-geldkonten.png" alt="Liste der Geldkonten">

## Kategorien und Belegarten

Unter **Kategorien** stehen die Buchungskategorien mit Richtung (Einnahme, Ausgabe) und dem Vorschlag für die Sphäre. Fundus bringt Startwerte mit, die der Verein anpassen kann. **Belegarten** legen fest, welche Arten von Belegen es gibt.

## Projekte

Projekte bündeln Einnahmen und Ausgaben über die Sphären hinweg, zum Beispiel ein Schulfest oder eine Förderung für den Schulgarten. Die Liste zeigt je Projekt Laufzeit, Verantwortliche, den zugehörigen Beschluss und die Summen aus allen zugeordneten Buchungszeilen.

<img src="bilder/kassenbuch-projekte.png" alt="Projektliste mit Schulfest und Schulgarten">

**Projekt beim Buchen anlegen:** Fehlt das Projekt noch, etwa für eine neue zweckgebundene Spende, muss man den Buchungsdialog nicht verlassen. Das **+** neben dem Feld *Projekt* in einer Buchungszeile öffnet ein kleines Fenster mit Bezeichnung, Art und *Laufzeit ab*. Vorbelegt sind das Buchungsdatum und die Art „Spendenaktion“. Solange es offen ist, tritt der Buchungsdialog zurück. Nach *Anlegen* kehrt man in ihn zurück, und das neue Projekt steht gleich in der Zeile. Ende, Verantwortliche und Beschluss trägt man später hier in der Liste nach (*Ändern ab …*). Das **+** gibt es auch bei Veranstaltungen. Wer das Recht „Projekte anlegen und ändern“ nicht hat, sieht es ausgegraut.

<img src="bilder/kassenbuch-projekt-anlegen.png" alt="Fenster „Projekt anlegen“ aus dem Buchungsdialog: Bezeichnung, Art Spendenaktion, Laufzeit ab Umsatztag">

## Rücklagen

Eine **Rücklage** zeigt, welcher Teil des Vereinsvermögens für einen bestimmten Zweck zurückgelegt ist (§ 62 AO). Sie ist **kein Konto**: Das Geld bleibt auf Girokonto oder Kündigungsgeld, und ausgegeben wird es wie immer über das Kassenbuch. Die Liste unter *Kassenbuch › Rücklagen* zeigt je Rücklage Art, Projekt, die geplante Verwendung, den Beschluss und den **Stand heute**; oben steht, wie viel insgesamt gebunden ist. Das (i) hinter dem Namen nennt den Zweck. Aufgelöste Rücklagen mit 0 € blendet die Liste aus; der Filter *Zeigen › auch aufgelöste (0 €)* holt sie zurück. Eine frisch angelegte Rücklage ohne Bewegung bleibt sichtbar, und wer eine ausgeblendete Rücklage wieder bildet, sieht sie wieder in der Liste. Löschen kann man eine Rücklage nicht, weil ihre Bewegungen und Beschlüsse als Nachweis erhalten bleiben.

<img src="bilder/kassenbuch-ruecklagen.png" alt="Liste der Rücklagen mit Zweckrücklage, Wiederbeschaffung und freier Rücklage, eine Frist rot">

Es gibt drei Arten:

- **Zweckrücklage** für ein konkretes Vorhaben, etwa Hochbeete für den Schulgarten. Sie braucht ein Datum *Verwendung geplant bis*, weil das Finanzamt eine Zeitvorstellung erwartet. Ist das Datum vorbei und noch Geld gebunden, steht es rot in der Liste und die Rücklage erscheint auf der Startseite unter *Zweckrücklagen überfällig*. Dann gibt man das Geld aus, verlängert die Frist per Beschluss (*Ändern ab …*) oder löst die Rücklage auf.
- **Wiederbeschaffungsrücklage** für den Ersatz eines Geräts, etwa des Beamers.
- **Freie Rücklage** ohne Zweck, aber der Höhe nach begrenzt.

**Anlegen:** *Rücklage anlegen* fragt Art, Bezeichnung, Zweck, optional Projekt und Beschluss. Wer gleich einen Betrag einträgt, bindet ihn sofort; das braucht einen Beschluss. Einen Stand aus dem alten Kassenbuch übernimmt man mit dem Schalter *Stand aus der Zeit vor Fundus*, dann genügt statt des Beschlusses ein Nachweis.

**Bilden:** Der Pfeil nach unten (*Mittel binden*) bindet weiteres Geld. *Stichtag* ist meist der letzte Tag des Geschäftsjahres, aus dessen Mitteln gebildet wird, auch wenn der Vorstand erst im Januar beschließt. Bei der **freien Rücklage** schlägt Fundus den Betrag vor: höchstens ein Drittel des Überschusses aus der Vermögensverwaltung (Zinsen) plus 10 % der übrigen Mittel (Spenden, Beiträge, Überschüsse aus Festen), dazu, was in den zwei Vorjahren nicht ausgeschöpft wurde. Die Rechnung steht im (i) am Betrag.

<img src="bilder/kassenbuch-ruecklage-bilden.png" alt="Fenster „Bilden“ an der freien Rücklage: Stichtag, empfohlener Betrag mit (i), Beschluss">

Fundus speichert auch, wenn etwas nicht passt, und warnt dann: Die freie Rücklage liegt über dem Höchstbetrag, der Beschluss kommt später als zwei Jahre nach dem Geschäftsjahr, oder es ist mehr gebunden als Geld da ist.

**Auflösen:** Der Pfeil nach oben (*Bindung aufheben*) fragt nach dem Grund. *Mittel für den Zweck ausgegeben*: Die Ausgabe ist schon im Kassenbuch gebucht. Hat die Rücklage ein Projekt, schlägt Fundus die Ausgaben des Projekts seit der Bildung vor, abzüglich dessen, was schon aufgelöst ist. *Zweck entfallen*: Das braucht einen Beschluss, und das Geld ist danach wieder zeitnah zu verwenden. Mehr als den Stand kann man nicht auflösen.

**Korrigieren:** Eine falsch erfasste Bewegung wird nicht geändert, sondern über *Bewegung stornieren …* mit Begründung aufgehoben und dann richtig neu erfasst. Das Listensymbol zeigt alle Bewegungen mit Stand; stornierte sind durchgestrichen. In der Projektliste zeigt die Spalte *Rücklage*, wie viel heute für das Projekt gebunden ist.

Bilden und auflösen darf, wer das Recht „Rücklagen bilden und auflösen“ hat (Vorgabe Vorsitz, Stellvertretung, Kasse), ansehen auch, wer „Finanzen in Summen sehen“ hat. Führt der Verein keine Rücklagen, schaltet man sie unter *Einstellungen › Einrichtung › Kassenbuch* ab.

## Kontoabgleich

Je Geldkonto vergleicht man regelmäßig den Saldo laut Bank (oder laut Zählung bei der Barkasse) mit dem Saldo in Fundus und hält das Ergebnis fest. Eine Differenz wird erklärt und als eigene Buchung erfasst, nie stillschweigend ausgeglichen. Fehlt für einen Tag mit Barbewegung der Kassenbericht, zeigt die Seite das oben an.

## Abschluss

**Abschluss** verwaltet die Geschäftsjahre: Zeitraum, Stand (offen, in Prüfung, abgeschlossen), Zahl der Buchungen und Belege, Eröffnungssalden.

<img src="bilder/kassenbuch-abschluss.png" alt="Geschäftsjahr 2027 im Stand „offen“ mit den Knöpfen „Eröffnungssaldo“ und „Zur Prüfung geben“">

- Zu Beginn trägt man je Geldkonto den **Eröffnungssaldo** zum Ende des Vorjahres ein.
- **Zur Prüfung geben** übergibt ein offenes Jahr der Kassenprüfung, frühestens am Tag nach seinem Ende. Vorher ist der Knopf ausgegraut und nennt den letzten Tag. Gebucht werden darf weiter. Verlangt die Prüfung Nacharbeit, öffnet **Wieder öffnen …** das Jahr mit kurzer Begründung.
- **Abschließen …** zeigt vorher, was noch fehlt: ungebuchte Kontoumsätze (dann geht es nicht), nicht festgeschriebene Buchungen und Geldkonten ohne Kontoabgleich zum Jahresende. Als **Grundlage** schreibt man etwa „Kassenprüfung am 20.01. ohne Beanstandung“.
- Mit dem Abschluss werden alle Buchungen des Jahres festgeschrieben. Fehlt einer der Beleg, nennt Fundus die Buchungen und schließt nicht ab. Die Endbestände werden die Anfangsbestände des nächsten Jahres.
- Verlangt der Verein für den Jahresabschluss eine **Zweitfreigabe** (Einstellung „Freigabe: Jahresabschluss“, Vorgabe an), ist der Abschluss erst beantragt. Eine zweite Person mit dem Recht „Geschäftsjahr abschließen“ (Vorgabe Kasse und Vorsitz) sieht ihn auf der Startseite unter „Jahresabschluss freigeben“ und wählt **Abschluss freigeben** oder **Ablehnen …**; wer beantragt hat, kann den Antrag **zurückziehen**. Ohne Zweitfreigabe gilt der Abschluss sofort und steht in der **Nachkontrolle**.
- In ein abgeschlossenes Jahr kann nicht mehr gebucht werden, und es lässt sich nicht wieder öffnen. Ein später entdeckter Fehler wird im laufenden Jahr als Vorjahreskorrektur gebucht.

## Kassenprüfung

Kassenprüferinnen und -prüfer bekommen die Rolle **Kassenprüfung** für einen Prüfungszeitraum. Sie sehen Kassenbuch, Belege, Kontoabgleiche, Lastschriftläufe und Beschlüsse aller Jahre, damit sie mit den Vorjahren vergleichen können, ändern aber nichts. Nur der Bereich [Berichte](berichte.md#kassenprüfung) mit dem Prüfungspaket ist auf den Prüfungszeitraum begrenzt. In der Mitgliederliste fehlen ihnen Geburtsdatum und Alter. Für Zeiträume, in denen sie selbst Kasse geführt haben, bekommen sie die Rolle nicht.

Jede Summe lässt sich in beide Richtungen nachvollziehen: Aus [Berichte › Steuer und Finanzen](berichte.md#von-der-zahl-zur-buchung-prüfpfad) führt jede Zahl zu den Buchungen dahinter und von dort zu Beleg und Kontoauszug; vom Beleg oder Kontoumsatz kommt man zur Buchung und über ihre Kategorie zurück zur Summe im Bericht.

## Auslagen

Mitglieder reichen Auslagen im Portal ein: je Auslage Datum, Zweck, Betrag und Beleg (Foto oder PDF), bei einer Fahrt nur die Kilometer. **Kassenbuch › Auslagen** zeigt die Anträge. Die Kasse ordnet mit **Prüfen** jeder Position eine Kategorie und bei Bedarf ein Projekt zu, eine zweite Person gibt **frei** oder lehnt mit Grund ab; den eigenen Antrag gibt niemand selbst frei. **Auszahlung** zeigt IBAN und Betrag für das Online-Banking (aus der Bankverbindung der Person, bei Anträgen von vor dem 28.11.2026 aus dem Antrag), **Buchen** verbindet den Antrag mit dem Kontoumsatz: Die Belege hängen danach an der Buchung, für eine Fahrt entsteht ein Eigenbeleg. Ein **Verzicht** braucht den Beschluss mit der Erstattungsregel, der vor der Auslage galt; die Aufwandsspende bucht Fundus unter **Spenden** mit einem Klick als Ausgabe und Spende in gleicher Höhe, ohne dass Geld fließt ([Spenden](spenden.md)). Das **i** am Stand nennt für jeden Schritt (eingereicht, geprüft, freigegeben oder abgelehnt mit Grund, ausgezahlt), wer ihn wann getan hat.

### Auslagen ohne Portal

Wer kein Portal nutzt, gibt Angaben und Belege der Kasse. **Auslagen › Antrag erfassen** nimmt sie mit hochgeladenen Belegen auf; danach geht der Antrag denselben Weg (prüfen, freigeben, auszahlen). Hat die Person schon eine Bankverbindung, steht sie unter **Konto** zur Auswahl; für ein anderes Konto bleibt das Feld leer und man gibt die IBAN ein. Eine neue IBAN wird eine Bankverbindung der Person (ohne Mandat); ist sie schon erfasst, nimmt Fundus die vorhandene.

## Überweisungsdatei

**Überweisungsdatei** bei Auslagen und bei Guthaben-Rückzahlungen erzeugt eine SEPA-Datei (pain.001) mit freigegebenen Auszahlungen zum Hochladen im Online-Banking: Auslagen, Guthaben-Rückzahlungen und [Förder-Auszahlungen](antraege.md#auszahlung-und-verwendungsnachweis), die per Datei an ein Konto gehen sollen (Verwendungszweck „Foerderung Antrag A-…“). Jede Auszahlung steht höchstens in einer geltenden Datei. **Datei verwerfen …** gibt sie wieder frei, wenn die Datei nicht eingereicht wurde. **Erzeugte Dateien** zeigt die letzten Dateien mit Anzahl, Summe, Stand und wer sie wann erzeugt oder mit welchem Grund verworfen hat. Nach der Überweisung ordnet man den Kontoumsatz wie gewohnt zu. Bei einer Förder-Auszahlung erkennt „Buchen“ in den Kontoumsätzen sie am Betrag und an der Antragsnummer oder der IBAN, belegt Buchungstext und Projekt vor und vermerkt die Buchung im Antrag.

---

[← 3. Beiträge & Lastschrift](beitraege-und-lastschrift.md) · [Weiter: 5. Spenden →](spenden.md)
