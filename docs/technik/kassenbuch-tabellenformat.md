# Kassenbuch-Tabellenformat (Datenwörterbuch)

Formatversion **1**. Fachkonzept 18.3; Entscheidung E-19 (Übergangszeit 2027).

Ein festgelegtes Tabellenformat (XLSX und ODS) für drei Verwendungen:

| Verwendung | Inhalt |
|---|---|
| Kassenbuch-Export | Buchungen eines Geschäftsjahres |
| Vereins-Export (Takeout) | Kassenbuch je Jahr, menschenlesbar ([ablage.md](ablage.md)) |
| **Leere Vorlage** | keine Buchungen, aber Auswahllisten; zum Führen des Kassenbuchs außerhalb von Fundus, z. B. 2027 bis zur Inbetriebnahme |

Fundus liest jede Datei in diesem Format wieder ein, mit Prüfprotokoll und Zuordnung alt → neu (Abschnitt „Einlesen“).

Code: `App\Kassenbuch\Tabellenformat\Tabellenformat` (Spalten, Blattnamen, Version), `KassenbuchTabelle` (Schreiber), `OdsPruefungen` (Auswahllisten in ODS), `KassenbuchdatenLaden` (Daten aus der Datenbank). Ein Test (`tests/Unit/KassenbuchTabellenformatDokuTest.php`) prüft, dass jede Spalte hier beschrieben ist.

## Erzeugen

```bash
php artisan fundus:export kassenbuch --jahr=2027                 # XLSX nach storage/app/private/exporte/
php artisan fundus:export kassenbuch --jahr=2027 --format=ods --datei=/tmp/kassenbuch-2027.ods
```

Voraussetzungen: Das Geschäftsjahr ist angelegt (z. B. über die Startwerte, siehe [installation.md](installation.md) Abschnitt 5) und der Vereinsparameter `verein.name` ist gesetzt.

## Blatt „Buchungen“

Eine Zeile je Buchung bzw. je Aufteilungsposten. Wird eine Zahlung auf mehrere Kategorien oder Sphären aufgeteilt, gibt es je Teil eine Zeile mit derselben Belegnummer. Ein Geldtransfer zwischen eigenen Konten sind zwei Zeilen (Abgang und Zugang) mit Sphäre „Neutral (Geldtransfer)“.

| Spalte | Titel | Typ | Pflicht | Prüfung in der Tabelle | Bedeutung |
|---|---|---|---|---|---|
| A | Buchungskennung | Text | nein | – | Von Fundus vergeben. Bei neuen Zeilen leer; Zeilen mit Kennung erkennt Fundus beim Einlesen wieder und ändert sie nicht. |
| B | Buchungsdatum | Datum | ja | Datum im Geschäftsjahr (Fehler) | Tag der Zahlung laut Kontoauszug bzw. Kassenbericht |
| C | Belegnummer | Text | ja | – | fortlaufend im Format des Vereins (Blatt „Info“), lückenlos je Geschäftsjahr |
| D | Geldkonto | Text | ja | Auswahlliste `Liste_Geldkonten` (Warnung) | Bezeichnung des Geldkontos |
| E | Gegenseite | Text | nein | – | wer gezahlt hat oder bezahlt wurde |
| F | Verwendungszweck | Text | ja | – | worum es geht |
| G | Betrag | Zahl, 2 Nachkommastellen | ja | Dezimalzahl (Fehler) | in Euro; Einnahme positiv, Ausgabe negativ |
| H | Kategorie | Text | nein | Auswahlliste `Liste_Kategorien` (Warnung) | Buchungskategorie; leer nur bei Geldtransfer |
| I | Sphäre | Text | nein | Auswahlliste `Liste_Sphaeren` (Warnung) | leer, wenn die Kategorie sie vorgibt oder ein Aufteilungsschlüssel gilt |
| J | Aufteilungsschlüssel | Text | nein | Auswahlliste `Liste_Aufteilungsschluessel` (Warnung) | statt einer Sphäre; es gelten die Anteile am Buchungsdatum |
| K | Bezug | Text | nein | – | Antrag, Veranstaltung oder Rücklage |
| L | Bemerkung | Text | nein | – | freier Hinweis, z. B. Ablageort des Belegs |

**Warum Auswahllisten nur warnen:** Das Fachkonzept (10.8) erlaubt in der Übergangszeit, einen neuen Wert vorerst frei einzutragen. Beim Einlesen wird er einem bekannten Wert zugeordnet (Zuordnung alt → neu) oder landet in der Klärungsliste. Datum und Betrag dagegen sind harte Prüfungen.

Formate und Prüfungen gelten für die vorhandenen Zeilen plus 3.000 leere Zeilen (`KassenbuchTabelle::LEERE_ZEILEN`). Nur Tests stellen über den Konstruktor weniger Zeilen ein, weil Formate für 3.000 Zeilen jede Datei langsam machen; je Format prüft ein Test die volle Größe.

## Blatt „Info“

| Zeile | Beschriftung (Spalte A) | Wert (Spalte B) |
|---|---|---|
| 3 | Verein | Vereinsparameter `verein.name` |
| 4 | Geschäftsjahr | z. B. „2027“ oder „2027/28“ |
| 5 | Zeitraum | „01.01.2027 bis 31.12.2027“ |
| 6 | Art | „Leere Vorlage“ oder „Kassenbuch-Export“ |
| 7 | Erzeugt am | Datum und Uhrzeit (deutsche Zeit) |
| 8 | Formatversion | 1 |
| 9 | Belegnummernformat | z. B. `{jahr}-{nummer:4}` |
| 10 | Nächste Belegnummer | z. B. „2027-0001“ |

Darunter die **Bestände je Geldkonto**: Geldkonto, Kontoart, Anfangsbestand (Eröffnungssaldo bzw. Anfangsbestand des Jahres; leer = noch nicht erfasst), Summe Buchungen (Formel `SUMIFS` über die Spalten G und D des Blatts „Buchungen“), Endbestand (Formel), Zeile „Gesamtvermögen“. Die Tabelle rechnet die Bestände also selbst, auch wenn sie außerhalb von Fundus weitergeführt wird. Das Einlesen sucht die Angaben über die Beschriftungen in Spalte A, nicht über feste Zeilennummern.

## Blatt „Listen“ (schreibgeschützt, ohne Kennwort)

| Spalten | Inhalt | Benannter Bereich |
|---|---|---|
| A; Einzelheiten B–C | Geldkonten (Bezeichnung, Kontoart) | `Liste_Geldkonten` = Spalte A |
| E; Einzelheiten F–J | Kategorien (Bezeichnung, Richtung, Vorschlag, gilt ab, gilt bis) | `Liste_Kategorien` = Spalte E |
| L; Einzelheiten M–N | Sphären (Bezeichnung, Art) | `Liste_Sphaeren` = Spalte L |
| P; Einzelheiten Q–T | Aufteilungsschlüssel (Bezeichnung, Anteile, gilt ab, gilt bis) | `Liste_Aufteilungsschluessel` = Spalte P |

In die Listen kommt jeder Eintrag, der irgendwann im Geschäftsjahr gilt. Die Auswahlspalte enthält jeden Namen einmal; die Einzelheiten zeigen jeden Zeitraum, z. B. wenn eine Kategorie im Juni ihren Vorschlag ändert. Bezeichnungen sind an jedem Tag eindeutig (die Datenbank erzwingt das), so dass jeder Text beim Einlesen genau einen Eintrag trifft.

## Einlesen

```bash
php artisan fundus:import kassenbuch kassenbuch-2027.xlsx
php artisan fundus:import kassenbuch kassenbuch-2027.xlsx --zuordnen="kategorie:Porto=Verwaltungskosten"
```

Ohne `--buchen` ein **Probelauf**: Fundus liest und prüft und zeigt, was die Nacherfassung buchen würde (Fachkonzept 10.8 Schritt 3); mit `--buchen` wird gebucht. Dasselbe geht in der Oberfläche unter Kassenbuch › „Excel nacherfassen“. Code: `KassenbuchTabelleLesen` (Lesen), `Einlesepruefung` (Prüfen), `Pruefprotokoll` (Ergebnis), `Zuordnungen`, `App\Kassenbuch\Nacherfassung` (Buchen).

**Lesen** ist tolerant, weil Menschen die Tabelle weiterführen: Spalten werden über die Überschrift gefunden, nicht über die Position. Ein Datum darf eine Datumszelle oder Text sein (`15.01.2027`, `5.1.2027`, `2027-01-15`). Ein Betrag darf eine Zahl oder Text sein (`1.234,56`, `-12,50 €`, `12.5`); Punkt mit genau drei Ziffern danach gilt als Tausendertrennzeichen. Leere Zeilen werden übersprungen. Fehlen Blatt „Info“ oder „Buchungen“, eine Spalte oder ist die Formatversion unbekannt, wird die Datei abgewiesen.

**Prüfen** je Zeile:

1. Pflichtangaben (Buchungsdatum, Belegnummer, Geldkonto, Verwendungszweck, Betrag) vorhanden und lesbar, Datum im Geschäftsjahr. Sonst Status **Fehler**: in der Tabelle korrigieren.
2. Geldkonto, Kategorie, Sphäre, Aufteilungsschlüssel auflösen: zuerst über die Bezeichnung, die **am Buchungsdatum** gilt, sonst über eine gespeicherte Zuordnung alt → neu. Sonst Status **Klärung**, und der Wert erscheint einmal in der Liste der unbekannten Werte.
3. Sphäre bestimmen: angegebene Sphäre, sonst angegebener Schlüssel, sonst Vorschlag der Kategorie am Buchungsdatum. Sphäre und Schlüssel zugleich, oder keine Kategorie außer bei „Neutral“, führen zur Klärung. Ein Schlüssel verteilt den Betrag mit den Anteilen am Buchungsdatum auf Cent genau; der Rest-Cent geht an den größten Anteil (bei Gleichstand an die alphabetisch erste Sphäre). Das ist dieselbe Rechnung wie beim Vorschlag einer Buchung (`App\Kassenbuch\Betrag::verteilen`), damit eingelesene und in Fundus erfasste Buchungen gleich aufgeteilt werden.
4. Eine Buchungskennung, die Fundus nicht kennt, führt zur Klärung.

Das Prüfprotokoll nennt außerdem die Summe je Geldkonto (zum Abgleich mit den Kontoauszügen), die Summe je Sphäre und fehlende Belegnummern (Lücken zwischen 1 und der höchsten Nummer, I20). Dieselbe Belegnummer in mehreren Zeilen ist erlaubt (aufgeteilte Zahlung, Geldtransfer).

**Zuordnung alt → neu:** einmal je Wert festlegen, gilt für alle Zeilen und wird gespeichert (Tabelle `kassenbuch_zuordnung`), damit spätere Dateien ohne neue Rückfrage durchgehen. Ziel ist der Name, den der Eintrag im Geschäftsjahr trägt. In der Oberfläche bekommt jeder unbekannte Wert im Dialog eine Auswahl der Einträge, die im Geschäftsjahr gelten (`Zuordnungen::ziele`); die Vorschau rechnet mit der Auswahl, gespeichert wird sie mit „Buchen“ (`Zuordnungen::festlegenAuf`, Ziel als Anker-ID).

**Rundreise-Test** (`tests/Feature/Kassenbuch/KassenbuchEinlesenTest.php`): Vorlage exportieren, wie die Kasse ausfüllen (Datumszellen und Text, Zahlen und deutsche Beträge, Schlüssel, Geldtransfer), als XLSX und als ODS speichern und wieder einlesen.

## Technische Hinweise

- **ODS:** Der verwendete Schreiber (PhpSpreadsheet) übergeht Datenprüfungen beim ODS-Format. `OdsPruefungen` setzt sie danach in `content.xml` ein (`table:content-validations` und `table:content-validation-name` an jeder Zelle). Geprüft mit LibreOffice.
- **Schrift:** Standardschrift Arial 10 (`App\Support\Tabellenschrift`, E-56, seit 13.12.2026; vorher ungewollt Calibri 11). Nur die Darstellung, Spalten und Prüfungen bleiben gleich; darum keine neue Formatversion.
- **Dateieigenschaft** `Fundus-Formatversion` (benutzerdefiniert) trägt die Formatversion zusätzlich zum Blatt „Info“.
- **Änderungen am Format** erhöhen die Formatversion. Ältere Versionen bleiben einlesbar.
