## 3. Grundprinzip: Gültigkeitszeit und Änderungsprotokoll

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - Fundament des Konzepts. Stammdaten haben genau eine fachliche Zeitachse, die **Gültigkeitszeit** (tagesgenau, „gilt ab“). Dazu schreibt die Datenbank ein lückenloses, unveränderliches **Änderungsprotokoll** mit alten und neuen Werten.
> - Fortschreibung (etwas ändert sich ab einem Tag) ist etwas anderes als Korrektur (es war falsch erfasst; Kommentar ist Pflicht). Beides bleibt nachvollziehbar, auch für Änderungen in der Zukunft.
> - Ereignisse (Buchung, Brief, Lastschrift, Abstimmung) sind unveränderlich und halten ihre verwendeten Werte als **Momentaufnahme** fest. Dokumente haben keine Gültigkeitszeit (3.7).
> - Rückwirkende Änderungen ändern nie automatisch Forderungen oder andere Ereignisse, sondern erzeugen einen Klärungsfall (3.6, 5.8).
> - 3.8 nennt die sieben Regeln: keine Lücken und Überschneidungen, alles im Protokoll, Rückwirkung über die eingestellte Grenze hinaus nur mit Begründung, Stichtag-Regler, Verlauf im Änderungsprotokoll, Außenwirkung festhalten, DSGVO-Löschung geht vor.
> - 3.9 hält die Entscheidung fest: Gültigkeitszeit plus Protokoll statt Bitemporalität; der ausführliche Vergleich steht im Anhang 23.1.

Dieses Kapitel ist das Fundament. Alle anderen Module bauen darauf auf.

### 3.1 Das Problem, das gelöst wird
Ein Mitglied zieht am 1. März um, meldet das aber erst am 20. April. Am 5. April wurde ein Rundbrief verschickt, natürlich noch an die alte Adresse.

Fragen, die der Verein später beantworten können muss:
- **Wo wohnte das Mitglied am 5. April wirklich?** Antwort: an der neuen Adresse.
- **War der Versand an die alte Adresse am 5. April korrekt?** Antwort: ja, denn der Umzug war damals noch nicht bekannt.

Mit einer einfachen „aktuellen Adresse“ lässt sich keine der beiden Fragen sauber beantworten. Das Konzept nutzt deshalb zwei Werkzeuge mit klar getrennten Aufgaben:
1. Die **Gültigkeitszeit** beantwortet die erste Frage. Sie ist die einzige fachliche Zeitachse.
2. Für die zweite Frage gibt es die **Momentaufnahme** im Ereignis (der Rundbrief hat die verwendete Adresse gespeichert) und das **Änderungsprotokoll** (es zeigt, dass der Umzug erst am 20. April erfasst wurde).

### 3.2 Eine fachliche Zeitachse, ein technisches Protokoll

| | Fachliche Frage | Wer setzt es? | Beispiel |
|---|---|---|---|
| **Gültigkeitszeit** („gilt von–bis“) | *Ab wann und bis wann ist das in der Wirklichkeit so?* | Der Benutzer, fachlich begründet; auch rückwirkend oder in der Zukunft | Adresse gilt ab 01.03. |
| **Änderungsprotokoll** | *Wer hat wann was geändert, von welchem auf welchen Wert, und warum?* | Die Datenbank selbst, automatisch und lückenlos; nie änderbar | Am 20.04. um 14:12 von Mitgliederverwalterin M. erfasst, Kommentar „Mitteilung per Mail“ |

Masken, Listen, Abfragen und Regeln arbeiten **nur mit der Gültigkeitszeit**. Das Protokoll ist das Gedächtnis des Systems: Es wird bei Prüfungen, Rückfragen und Fehlersuche gelesen, nicht im Alltag. Berechtigte lesen es in Fundus selbst: im Reiter „Änderungen“ der Partneransicht, über „zuletzt geändert von … am …“ am Wert und auf der Seite „Änderungsprotokoll“ mit Prüfung der Kette (18.1). Dort liest es sich fachlich: Ein Schritt „ab Datum“ erscheint als ein Eintrag „geändert ab …“, nicht als „angelegt“ und „geändert“ (18.1).

### 3.3 Durchgerechnetes Beispiel: Adressänderung mit Rückwirkung

Ausgangslage: Mitglied Anna Beispiel, Eintritt 01.01.2024, wohnt in der Gartenstraße.

**Schritt 1: Erfassung am 02.01.2024**

| Nr. | Adresse | gültig ab | gültig bis |
|---|---|---|---|
| 1 | Gartenstraße 1 | 01.01.2024 | offen |

**Schritt 2: Am 20.04.2026 meldet Anna den Umzug zum 01.03.2026**

Der alte Zustand wird zum 01.03. beendet, ein neuer beginnt:

| Nr. | Adresse | gültig ab | gültig bis |
|---|---|---|---|
| 1 | Gartenstraße 1 | 01.01.2024 | **01.03.2026** (angezeigt: bis 28.02.2026) |
| 2 | Bergweg 7 | **01.03.2026** | offen |

Das Änderungsprotokoll hält dazu fest:

| Zeitpunkt | Wer | Vorgang | Alt | Neu |
|---|---|---|---|---|
| 02.01.2024 10:03 | Mitgliederverwaltung | Ersterfassung Anschrift 1 | – | Gartenstraße 1, ab 01.01.2024, offen |
| 20.04.2026 14:12 | Mitgliederverwalterin M. | Fortschreibung, „Mitteilung per Mail“ | Anschrift 1: bis offen | Anschrift 1: bis 01.03.2026 |
| 20.04.2026 14:12 | Mitgliederverwalterin M. | Fortschreibung (derselbe Vorgang) | – | Anschrift 2: Bergweg 7, ab 01.03.2026 |

**Abfragen:**

| Frage | Wie beantwortet | Ergebnis |
|---|---|---|
| Wo wohnt Anna heute? | Gültigkeit, Stichtag heute | Bergweg 7 |
| Wo wohnte Anna am 05.04.2026? | Gültigkeit, Stichtag 05.04.2026 | Bergweg 7 |
| Wohin ging der Rundbrief vom 05.04.2026, und war das korrekt? | Momentaufnahme in der Nachricht + Protokoll | Gartenstraße 1; korrekt, weil der Umzug erst am 20.04. erfasst wurde |

### 3.4 Weiteres Beispiel: Korrektur eines Tippfehlers
Am 10.05.2026 fällt auf, dass die Hausnummer „Bergweg 7“ falsch ist, richtig ist „Bergweg 17“. Das ist **keine** Änderung in der Wirklichkeit (Anna ist nicht umgezogen), sondern eine **Korrektur**.

- Die Gültigkeit bleibt: ab 01.03.2026.
- Der Inhalt von Zustand 2 wird berichtigt. Der alte Wert „Bergweg 7“ verschwindet nicht, sondern steht im Änderungsprotokoll, mit Zeitpunkt, Person und Pflichtkommentar.

Fachlich unterscheidet das System deshalb bei jeder Änderung zwei Arten:

| Änderungsart | Bedeutung | Gültigkeitszeit | Beispiel |
|---|---|---|---|
| **Fortschreibung** | Die Wirklichkeit hat sich geändert | Benutzer gibt „gilt ab“ an (heute, Zukunft oder Vergangenheit); der bisherige Zustand endet dort | Umzug, Heirat, Beitragshöhe ändert sich |
| **Korrektur** | Die gespeicherte Angabe war falsch | bleibt, wie sie war (oder wird selbst korrigiert) | Tippfehler, falsches Geburtsdatum |

Der Benutzer wählt die Art beim Speichern aus, das System schlägt sinnvoll vor. Bei Korrekturen ist ein Kommentar Pflicht. Beide Arten landen im Protokoll mit altem und neuem Wert.

### 3.5 Beispiel: Zukünftige Änderungen
Am 15.11.2026 beschließt die Mitgliederversammlung eine Erhöhung des Mindestbeitrags zum 01.01.2027. Der neue Betrag wird **heute** erfasst mit **Gültigkeit ab 01.01.2027**. Bis zum Jahreswechsel rechnet das System mit dem alten Betrag, danach automatisch mit dem neuen. Niemand muss am 1. Januar etwas umstellen.

### 3.6 Beispiel: Rückwirkende Folgen für Beiträge
Ein Mitglied legt am 10.06. einen Studierendennachweis vor, rückwirkend gültig ab 01.01. Die Mitgliedsart wird rückwirkend fortgeschrieben. Das System erkennt, dass bereits erzeugte Forderungen mit der alten Mitgliedsart berechnet wurden (die Forderungen und der Beitragslauf haben das als Momentaufnahme gespeichert), und erzeugt einen **Klärungsfall** („Differenz 12 €, Erstattung oder Verrechnung?“). Es ändert nie selbständig bereits entstandene Forderungen oder Zahlungen (siehe 7.6).

### 3.7 Was hat eine Gültigkeitszeit, was nicht?

| Kategorie | Beispiele | Haltung |
|---|---|---|
| **Stammdaten** | Personen, Namen, Adressen, Kontaktwege, Bankverbindungen, SEPA-Mandate, Mitgliedschaften, Beitragsvereinbarungen und Mindestbeiträge, Rollen und Ämter, Einwilligungen, Gremienbesetzung, Satzungs- und Ordnungsstände | **Gültigkeitszeit** (gilt ab/bis), jede Änderung im Änderungsprotokoll |
| **Bewegungs-/Ereignisdaten** | Zahlungen, Forderungen, Lastschriftpositionen, versandte Nachrichten, Stimmabgaben, Antragseingänge | **einmal geschrieben, unveränderlich** (fachliches Datum + Zeitpunkt der Entstehung), mit Momentaufnahme der verwendeten Werte. Fehler werden durch Gegen- oder Stornobuchung behoben, nicht durch Ändern. |
| **Dokumente** | Anhänge, Protokolle, Bescheide, Berichte mit Außenwirkung | Versioniert, jede Version unveränderlich |

Begründung: Bei Ereignissen gibt es keinen „Zeitraum“, in dem sie gelten. Eine Zahlung ist an einem Tag passiert. Unveränderlichkeit plus Storno erreicht hier die Nachvollziehbarkeit mit wenig Aufwand.

### 3.8 Fachliche Regeln
1. **Keine Lücken ohne Absicht.** Pflichtangaben (z. B. Name, Mitgliedsstatus) müssen über die gesamte Dauer der Mitgliedschaft lückenlos gültig sein. Das System warnt bei Lücken und Überschneidungen.
2. **Das Änderungsprotokoll ist vollständig und unveränderlich.** Es wird von der Datenbank selbst geschrieben, nicht von einzelnen Programmteilen. Damit erfasst es auch Änderungen, die an der Anwendung vorbei geschehen (Wartung, Import, Fehler im Programm). In der Anwendung kann niemand Einträge ändern oder löschen, auch kein Administrator; einzige Ausnahme ist die DSGVO-Anonymisierung (17.4). Wer technischen Vollzugriff auf Server und Datenbank hat, könnte das Protokoll technisch verändern. Deshalb ist es so abgesichert, dass eine Veränderung **auffällt** (Prüfkette, 5.3). **Jede Änderung gehört zu einem Vorgang** (30.11.2026): Auch technische Schreibzugriffe auf Benutzerkonten (angemeldet bleiben, neu berechneter Kennwort-Hash, Kennwort über Link setzen, zweiter Faktor) stehen mit Änderungsart und Quelle im Änderungsprotokoll. Die Datenbank kann Änderungen ohne Vorgang ablehnen (Kontextpflicht, E-52); in den Tests ist das eingeschaltet, im Betrieb vorerst nicht.
3. **Rückwirkung braucht Begründung.** Eine Fortschreibung, die mehr als z. B. 30 Tage in die Vergangenheit reicht, verlangt einen Kommentar. Die Schwelle ist ein Vereinsparameter (5.12).
4. **Stichtag-Ansicht.** Die Partneransicht und die Listen mit Gültigkeitszeit (u. a. Mitglieder, Partner, Gruppen, Merkmale, Vereinbarungen, Dauerspenden, Besetzung, Inventar) haben einen Stichtag-Regler „Stand am …“ (Standard: heute). Er zeigt, was an diesem Tag galt.
5. **Verlauf eines Datensatzes.** Was wann galt, zeigt der Stichtag-Regler; wer was wann von welchem Wert auf welchen geändert hat und warum, zeigt das lesbare Änderungsprotokoll, in der Partneransicht als Reiter „Änderungen“, sonst unter Verwaltung › Änderungen (18.1). Eine grafische Zeitleiste je Merkmalsgruppe ist nicht gebaut.
6. **Ergebnisse mit Außenwirkung werden festgehalten, nicht nachgerechnet.** Beitragsläufe, Lastschriftläufe, Zuwendungsbestätigungen, Stimmberechtigtenlisten, Jahresberichte und Exporte speichern beim Erzeugen ihr Ergebnis bzw. die verwendeten Werte (Momentaufnahme oder Dokument). Ein Bericht für das Finanzamt aus dem März liegt deshalb im Dezember unverändert vor, auch wenn inzwischen Stammdaten korrigiert wurden.
7. **Löschen im Sinne der DSGVO** ist der einzige Fall, in dem Daten wirklich entfernt bzw. anonymisiert werden, in den Stammdaten und im Protokoll (siehe 17.4). Das ist ein bewusster, protokollierter Sonderprozess.

**Ein Dialog für „Ändern ab …“ und „Beenden …“**: Alle Listen mit Gültigkeitszeit nutzen dieselben zwei Dialoge.
- „Ändern ab …“ fragt den ersten Tag der Änderung (Vorgabe heute) und die Werte. Gibt es spätere Einträge, fragt er, ob sie bleiben oder ersetzt werden (5.3). Er fragt auch den Anlass (3.8).
- „Beenden …“ fragt den letzten Tag mit Gültigkeit und den Anlass.
- Betroffen sind Mitgliedsarten, Kategorien, Aufteilungsschlüssel, Mahnstufen, Förderstufen, Projekte, Gruppen, Rücklagen, Dauerspenden, Leistungsvereinbarungen, Leistungsarten, Besetzungen und Rollen.
- Auch Dauerspenden und Leistungsvereinbarungen fragen nach späteren Einträgen, statt sie still zu behalten.
- „Leistungsart beenden“ fragte bisher den ersten Tag ohne Gültigkeit und keinen Anlass. Behoben.
- Der Stichtag einer Liste steht überall in der Adresse und wird mit demselben Knopf gewählt.

### 3.9 Entscheidung: Gültigkeitszeit plus Änderungsprotokoll statt Bitemporalität
Bis v0.6 waren alle Stammdaten **bitemporal** geplant: Jeder Zustand hatte neben „gültig von–bis“ auch „erfasst von–bis“, und jede Abfrage brauchte zwei Stichtage. Seit v0.7 gilt die einfachere Lösung.

Die ausführliche Abwägung (was gebraucht wird, was das Protokoll leistet, Vergleichstabelle) steht im Anhang 23.1.

**Preis der Entscheidung.** „Damaliger Wissensstand“ ist für beliebige Stammdaten nicht mehr per Stichtag-Regler abrufbar, sondern nur über die Einträge im Änderungsprotokoll (alter und neuer Wert mit Zeitpunkt); eine eigene Prüfansicht, die einen ganzen Datensatz zu einem früheren Erfassungsstand zusammensetzt, ist nicht gebaut. Das ist vertretbar, weil die fachlich wichtigen Fälle über Momentaufnahmen abgedeckt sind.

**Bedingungen, damit die Entscheidung trägt.**
- Das Protokoll muss **lückenlos** sein. Deshalb schreibt es die Datenbank selbst (5.3), nicht der Programmcode.
- Es muss **vollständige alte und neue Werte** enthalten, nicht nur „Feld X geändert“.
- Alles mit Außenwirkung speichert seine verwendeten Werte (Regel 6 in 3.8).

**Rückweg offen.** Weil das Protokoll alle alten Werte mit Zeitpunkt enthält, ließe sich eine echte Erfassungszeitachse später daraus ableiten, falls sie doch gebraucht wird.

