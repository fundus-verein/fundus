## 23. Anhang: Abgeschlossene Abwägungen und verworfene Varianten

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - Anhang seit v0.51: ausführliche Begründungen zu abgeschlossenen Entscheidungen, wortgleich aus den Kapiteln 3.9, 5.9 und 5.12 verschoben. Für die tägliche Arbeit nicht nötig; lesen, wenn eine dieser Entscheidungen in Frage steht.
> - 23.1 Vergleich Bitemporalität gegen Gültigkeitszeit plus Protokoll. 23.2 Modellentscheidungen mit verworfenen Alternativen. 23.3 Was vor der Verallgemeinerung fest im Konzept stand.

Dieser Anhang enthält Begründungen zu Entscheidungen, die abgeschlossen sind. Die Texte standen bis v0.50 wortgleich in den Kapiteln 3.9, 5.9 und 5.12. Die Entscheidungen selbst stehen weiter dort.

### 23.1 Zu 3.9: Gültigkeitszeit plus Änderungsprotokoll statt Bitemporalität

**Was wirklich gebraucht wird.** Die Gültigkeitszeit ist unverzichtbar: Mitgliedschaft, Beitragshöhe, Anschrift, Bankverbindung und Mandat ändern sich zu einem Stichtag, oft rückwirkend oder angekündigt für die Zukunft. Ohne „gilt ab“ würden Lastschriften, Beitragsläufe, Stimmrechte und Bestätigungen falsch.

**Was selten gebraucht wird.** Die Frage „Was wusste der Verein am Tag X?“ stellt sich bei einem Verein mit 1.000 Mitgliedern fast nur bei Prüfungen und Beschwerden, und dann fast immer zu einem **Vorgang**: Wohin ging dieser Brief? Mit welcher IBAN wurde eingezogen? Wer war bei dieser Abstimmung stimmberechtigt? Mit welchen Daten wurde diese Bestätigung ausgestellt? Genau diese Vorgänge sind im Konzept ohnehin **unveränderliche Ereignisse mit Momentaufnahme** (G5, G6). Die Antwort steht also direkt am Vorgang, ohne Rekonstruktion.

**Was das Protokoll zusätzlich leistet.** Für den seltenen Rest (z. B. „Seit wann stand die falsche Hausnummer im System?“) gibt es das lückenlose Änderungsprotokoll mit alten und neuen Werten. Aus ihm lässt sich jeder frühere Stand eines Datensatzes rekonstruieren; eine eigene **Prüfansicht** dafür ist beschrieben, aber nicht gebaut; die Einträge stehen unter Verwaltung › Änderungen.

| | bitemporal (bis v0.6) | Gültigkeit + Protokoll (ab v0.7) |
|---|---|---|
| Zeitfelder je Zustand | 4 (gültig von/bis, erfasst von/bis) | 2 (gültig von/bis) |
| Stichtage je Abfrage und Bericht | 2 | 1 |
| Korrektur eines Tippfehlers | alter Zustand im Wissen beenden, neuer Zustand | Zustand berichtigen, alter Wert im Protokoll |
| Kerninvariante | „keine Überschneidung zu jedem Wissensstand“ | „keine Überschneidung“ |
| „Was wussten wir am Tag X?“ | Abfrage per Knopfdruck für alles | am Vorgang direkt (Momentaufnahme); sonst über die Einträge im Änderungsprotokoll |
| Aufwand in Masken, Abfragen, Regeln, Tests | hoch | deutlich geringer |

### 23.2 Zu 5.9: Bewusste Modellierungsentscheidungen und verworfene Alternativen

| Entscheidung | Verworfene Alternative | Begründung |
|---|---|---|
| Gemeinsamer Anker „Partner“ für Menschen und Organisationen | Getrennte Objekte Mitglied, Spender, Antragsteller | Keine Dubletten, eine Historie pro Partner, Rollen ergeben sich aus Beziehungen |
| Eine fachliche Zeitachse (Gültigkeit) plus lückenloses Änderungsprotokoll | Zwei fachliche Zeitachsen (Gültigkeit und Erfassung), so geplant bis v0.6 | Gültigkeit wird täglich gebraucht, „was wussten wir wann“ selten und dann über Momentaufnahmen und Protokoll beantwortbar; halb so viele Zeitfelder, einfachere Abfragen, Masken und Regeln (3.9) |
| Gültigkeitszeit je Merkmalsgruppe | Ganze Person als eine Version | Lesbare Historie, keine Versionsexplosion, einfachere Überschneidungsprüfung |
| Änderungsprotokoll von der Datenbank geschrieben | Protokollierung im Programmcode | Nur so ist es lückenlos, auch bei Wartung, Import und Programmfehlern |
| Mitgliedschaft als eigener Anker | Mitgliedsstatus als Merkmal am Partner | Wiedereintritt, saubere Zuordnung von Beiträgen und Mandaten |
| Anschrift, E-Mail, Bankverbindung als eigene Anker mit Zuständen | Ein Adressfeld am Partner | Mehrere gleichzeitige Anschriften (Wohnung/Rechnung), wiederverwendbare Bankverbindung |
| Ereignisse mit Momentaufnahme | Nur Verweis + Rekonstruktion | Beweiswert bei Geld und Rechtsverkehr unabhängig von Rekonstruktion |
| Mitgliedskonto, Fördertopf-Rest, Mandatsnutzung abgeleitet | Gespeicherte Salden | Können nicht auseinanderlaufen |
| Interne Antragsnotiz als eigene Entität | Ein Sichtbarkeitsfeld an einer Nachricht | Versehentliches Veröffentlichen strukturell ausgeschlossen |
| Gültigkeit tagesgenau, Erfassung sekundengenau | Beides mit Uhrzeit | Fachliche Welt des Vereins denkt in Tagen; Uhrzeiten würden Scheingenauigkeit und Randfälle erzeugen |
| Halboffene Intervalle | „bis einschließlich“ | Lückenlose Aneinanderreihung ohne Sonderfälle |
| Kontoumsatz (Bank) und Buchung (Verein) getrennt | Eine Zeile pro Zahlung wie in Excel | Abgleich mit dem Kontoauszug bleibt immer exakt; Korrekturen berühren den Bankumsatz nicht |
| Sphäre an der Buchungszeile | Sphäre an Buchung oder Kategorie | Nur so lässt sich eine Zahlung auf mehrere Sphären aufteilen (Rücklastschrift: Beitrag ideell, Gebühr Vermögensverwaltung) |
| Kassenbuch ist die einzige Quelle für Geldbewegungen | Eigene „Zahlungseingänge“ im Beitragsmodul | Keine zwei Wahrheiten; Mitgliedskonto und Kassenbuch können nicht auseinanderlaufen |
| Lastschriftlauf als Sammelbuchung | Eine Kassenbuchzeile je Mitglied | Kassenbuch bleibt lesbar; Details stehen im Lauf und auf dem Mitgliedskonto |
| Kontostände, Gesamtvermögen, Rücklagenstand abgeleitet | Gespeicherte Stände wie in Excel | Können nicht durch falsche Formeln oder vergessene Zeilen abweichen |
| Rücklagen als Zweckbindung, nicht als Konto | Eigenes Konto je Rücklage | Rücklagen sind eine Mittelbindung, kein Ort, an dem Geld liegt |
| Eine Installation je Verein (seit v0.12) | Mandantenfähigkeit (bis v0.11) | Betrieb durch ein Vorstandsmitglied für den eigenen Verein; Trennung, Rechte, Sicherung und Haftung werden einfacher; andere Vereine betreiben eigene Installationen (5.11) |
| Musterkataloge werden kopiert | Live-Verweis auf die Vorlagen der Software | Beitragsordnung und Satzung sind vereinsindividuell; eine Änderung am Muster darf keinen Verein rückwirkend verändern |
| Abstimmung schreibt Stimmberechtigte fest | Stimmberechtigte jeweils live aus Amtsbesetzung | Ergebnis darf sich durch spätere (auch rückwirkende) Änderungen nicht verschieben |
| Freie Merkmale als eigene zeitabhängige Reihe je Definition | Zusatzspalten am Partner | Auch selbst definierte Angaben brauchen Historie, Sichtbarkeitsregeln und Löschfristen |
| Projekt als eigene Dimension neben der Sphäre | Sphäre aus der Kostenstelle ableiten (wie in manchen Marktprodukten) | Ein Projekt wie das Schulfest berührt mehrere Sphären (Verkauf wGB, Spenden ideell) |
| Steuerliche Grenzwerte als zeitabhängiger Katalog | Feste Beträge in Regeln und Texten | Grenzen ändern sich (2026: wGB 50.000 €); Auswertungen früherer Jahre bleiben richtig |
| Haushaltsplan versioniert, Ist abgeleitet | Ist-Spalte im Haushalt pflegen | Plan und Ist können nicht auseinanderlaufen; Nachtragshaushalt bleibt nachvollziehbar |
| Komplett-Export in offenen Formaten mit Datenwörterbuch | Export nur über Sicherungsdateien | Der Verein bleibt unabhängig von dieser Anwendung; Sicherungen sind kein Austauschformat |

### 23.3 Zu 5.12: Was vorher fest im Konzept stand (Verallgemeinerung)

**Was vorher fest im Konzept stand (Verallgemeinerung).** Diese Stellen waren auf den Beispielverein zugeschnitten und sind jetzt allgemein:

| Stelle | bisher fest | jetzt |
|---|---|---|
| 2.2, 10.9 | Girokonto, Kündigungsgeld, Barkasse | Geldkonten sind Stammdaten je Verein, in beliebiger Zahl und Art |
| 6.2 | Aufnahme ohne Vorstandsbeschluss | Parameter Aufnahmeverfahren (Freigabe durch eine Person oder Vorstandsbeschluss) |
| 6.2 | Kündigung „zum Jahresende, 3 Monate“ | Parameter Kündigungsfrist und -termin, gültig am Eingangsdatum |
| 7.2 | Beitrag frei wählbar ab Mindestbeitrag | Parameter Beitragsmodell (fester Beitrag oder frei ab Mindestbeitrag) |
| 7.3 | Rhythmen und anteiliger Beitrag „konfigurierbar“ | Parameter mit Vorgabe |
| 9.2 | Beiträge sind zuwendungsbestätigungsfähig | Parameter; hängt vom Satzungszweck ab |
| 10.4 | Bankgebühren in der Vermögensverwaltung | Standard-Sphäre je Kategorie |
| 10.7, 20 | Kontoauszüge als CAMT.053 | Format je Geldkonto |
| 10.8 | Kassenbuch ab 1.1. | Beginn des Geschäftsjahres und Startjahr als Parameter; abweichendes Geschäftsjahr möglich |
| 10.13 | Ehrenamtspauschalen werden gezahlt, Erstattungsordnung als Text | Schalter; Erstattungsregeln als Parameter, gegen die das System prüft |
| 10.15 | Inventar bei der Schule | Leihnehmer ist ein beliebiger Partner |
| 12.3, 14.1 | Mehrheiten, Umlauf, MV-Form und Vollmachten als offene Satzungsfragen | Parameter mit Satzungsbezug und gesetzlicher Vorgabe |
| 13.9 | Förderstufen 300 € und 2.000 € | Regelliste Förderstufe |
| 17.4 | Löschfristen als feste Tabelle | Regelliste mit gesetzlicher Untergrenze |
| 17.6, 18.2 | Betrieb durch den Kassenwart, Schlüssel beim Vorstand | Betriebsangaben der Installation, keine Vereinsparameter |
| Texte und Vorlagen | „die Schule“ | „begünstigte Einrichtung“ aus dem Parameter; Vorlagen ziehen den Namen daraus |

### 23.4 Zu 16: Logarithmische Skala im Sankey der Vermögensstatistik

Logarithmische Skala im Sankey: verworfen, weil sich Bänder an den Knoten addieren müssen und kleine Beträge sonst optisch zu groß wirken. Stattdessen Mindestbreite 2 px und „Sonstige“-Schwelle.

Bestand in voller Breite im Sankey: verworfen, weil bei einem Vermögen, das doppelt so hoch ist wie die Einnahmen, der Durchlauf zwei Drittel des Bildes einnähme. Gewählt: gestauchter Vermögensstrom mit Bruchzeichen (16, seit v1.49).

---
