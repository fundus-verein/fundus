### 5.5 Beziehungsübersicht

> **Kurzfassung 5.5 bis 5.11** (zum Einlesen; verbindlich ist der Text darunter)
> - 5.5: Beziehungsübersicht als Diagramm.
> - 5.6: Kanalwahl in fester Reihenfolge: Zweck der Nachricht, Einwilligung, persönliche Vorgabe, allgemeine Vorgabe, Verfügbarkeit, Sperren.
> - 5.7: Integritätsregeln I1 bis I72 als Tabelle. Jede Regel ist entweder Fehler (wird verhindert) oder Warnung mit Klärungsfall. Verweise im Code („I46“) zeigen hierher.
> - 5.8: Rückwirkende Änderungen lösen Kaskaden nur als Klärungsfälle aus, nie als stille Folgeänderung.
> - 5.9: Die Tabelle der bewussten Modellentscheidungen mit verworfenen Alternativen steht im Anhang 23.2. 5.10: Mengenabschätzung.
> - 5.11: Eine Installation führt genau einen Verein, keine Mandanten.

```mermaid
erDiagram
    BENUTZERKONTO }o--|| PARTNER : "gehört zu"
    PARTNER ||--o{ PERSONENNAME : "hat Zustände"
    PARTNER ||--o{ ANSCHRIFT : hat
    PARTNER ||--o{ EMAIL : hat
    PARTNER ||--o{ PARTNERBEZIEHUNG : "ist beteiligt"
    PARTNER ||--o{ KOMMUNIKATIONSVORGABE : hat
    PARTNER ||--o{ EINWILLIGUNG : erteilt
    PARTNER ||--o{ MITGLIEDSCHAFT : "nacheinander 0..n"
    PARTNER ||--o{ BANKVERBINDUNG : "ist Inhaber"
    PARTNER ||--o{ SEPA_MANDAT : "ist Zahlungspflichtiger"
    PARTNER ||--o{ SPENDE : spendet
    PARTNER ||--o{ ANTRAG : stellt
    PARTNER ||--o{ AMTSBESETZUNG : bekleidet

    MITGLIEDSCHAFT ||--|{ MITGLIEDSCHAFTSSTATUS : "Zustände"
    MITGLIEDSCHAFT ||--|{ MITGLIEDSARTZUORDNUNG : "Zustände"
    MITGLIEDSCHAFT ||--o{ FAMILIENZUGEHOERIGKEIT : umfasst
    MITGLIEDSCHAFT ||--o{ BEITRAGSVEREINBARUNG : hat
    BEITRAGSVEREINBARUNG }o--o| SEPA_MANDAT : "zahlt über"
    SEPA_MANDAT ||--|{ MANDATSZUSTAND : "Zustände"
    MANDATSZUSTAND }o--|| BANKVERBINDUNG : nutzt

    FORDERUNG }o--|| PARTNER : schuldet
    FORDERUNG ||--o{ ZUORDNUNG : "beglichen durch"
    BUCHUNGSZEILE ||--o{ ZUORDNUNG : verteilt
    LASTSCHRIFTLAUF ||--|{ LASTSCHRIFTPOSITION : enthält
    LASTSCHRIFTPOSITION }o--|{ FORDERUNG : zieht_ein
    LASTSCHRIFTPOSITION ||--o| RUECKLASTSCHRIFT : "kann haben"

    GREMIUM ||--|{ AMT : hat
    AMT ||--o{ AMTSBESETZUNG : "besetzt durch"
    ABSTIMMUNG ||--o{ STIMME : erhält
    ABSTIMMUNG ||--o| BESCHLUSS : ergibt
    BESCHLUSS ||--o{ BESCHLUSSVERWEIS : "ändert/hebt auf"

    ANTRAG ||--|{ ANTRAGSVERSION : hat
    ANTRAG ||--o{ RUECKFRAGE : hat
    ANTRAG ||--o{ INTERNE_NOTIZ : hat
    ANTRAGSVERSION ||--o{ ABSTIMMUNG : "Gegenstand von"
    BESCHLUSS ||--o| BEWILLIGUNG : begründet
    BEWILLIGUNG ||--o{ AUSZAHLUNG : hat

    AUSSENDUNG ||--|{ NACHRICHT : erzeugt
    NACHRICHT ||--o{ ZUSTELLEREIGNIS : hat
    BRIEFSTAPEL ||--|{ NACHRICHT : "bündelt Briefe"

    GELDKONTO ||--o{ KONTOUMSATZ : hat
    BUCHUNG ||--|{ KONTOUMSATZ : "erklärt (1..n)"
    BUCHUNG ||--|{ BUCHUNGSZEILE : "aufgeteilt in"
    BUCHUNGSZEILE }o--|| BUCHUNGSKATEGORIE : "Kategorie"
    BUCHUNGSZEILE }o--|| SPHAERE : "Sphäre"
    BUCHUNGSZEILE }o--o| FORDERUNG : "begleicht"
    BUCHUNGSZEILE }o--o| LASTSCHRIFTLAUF : "Sammelgutschrift"
    BUCHUNGSZEILE }o--o| RUECKLASTSCHRIFT : "Rückbelastung"
    BUCHUNGSZEILE }o--o| SPENDE : "Geldspende"
    BUCHUNGSZEILE }o--o| AUSZAHLUNG : "Förderung"
    BUCHUNG }o--o{ BELEG : "belegt durch (n:m)"
    GESCHAEFTSJAHR ||--o{ BUCHUNG : umfasst
    RUECKLAGE ||--o{ RUECKLAGENBEWEGUNG : hat

    MERKMALSDEFINITION ||--o{ MERKMALSWERT : definiert
    PARTNER ||--o{ MERKMALSWERT : hat
    GRUPPE ||--o{ GRUPPENZUGEHOERIGKEIT : umfasst
    PARTNER ||--o{ GRUPPENZUGEHOERIGKEIT : "gehört an"
    RECHNUNG ||--|{ FORDERUNG : "stellt in Rechnung"
    FORDERUNG }o--o| LEISTUNGSART : "sonstige Leistung"
    PARTNER ||--o{ LEISTUNGSVEREINBARUNG : "vereinbart"
    LEISTUNGSVEREINBARUNG ||--o{ FORDERUNG : "erzeugt"
    PARTNER ||--o{ SPENDENVEREINBARUNG : "spendet regelmäßig"
    SPENDENVEREINBARUNG }o--o| SEPA_MANDAT : "zahlt über"
    BUCHUNGSZEILE }o--o| PROJEKT : "zugeordnet"
    BUCHUNGSZEILE }o--o| AUSLAGENANTRAG : "Erstattung"
    HAUSHALTSPLAN ||--|{ PLANANSATZ : enthält
    BUCHUNGSKATEGORIE ||--o{ KONTENZUORDNUNG : "je Kontenrahmen"
    INVENTARGEGENSTAND }o--o| BUCHUNG : "angeschafft durch"
    VERANSTALTUNG ||--o{ ANMELDUNG : hat
    VERANSTALTUNG ||--o{ DIENST : braucht
    DIENST ||--o{ DIENSTZUSAGE : "besetzt durch"
    VERANSTALTUNG }o--o| PROJEKT : "gehört zu"
```


Lesehilfe: `||--o{` heißt „genau eins zu null oder mehr“, `||--|{` heißt „genau eins zu mindestens eins“, `||--o|` heißt „genau eins zu null oder eins“. Bei zeitabhängigen Beziehungen gelten die Kardinalitäten **jeweils zu einem Stichtag**, nicht über alle Zeit. Beispiel: Ein Partner hat zu einem Stichtag höchstens eine Mitgliedschaft, über die Zeit aber beliebig viele.

### 5.6 Kanalwahl als Modellfrage

Die Frage „Bekommt Frau Müller diese Nachricht per E-Mail oder per Brief, und an welche Anschrift?“ wird vollständig aus Daten beantwortet, nie von Hand pro Aussendung. Reihenfolge der Entscheidung:

1. **Zweck** der Nachricht bestimmt die zulässigen Kanäle und den Standardkanal (Katalog Kommunikationszweck). Beispiel: Einladung zur MV ist laut Satzung **[?]** per E-Mail oder Brief zulässig.
2. **Einwilligung**: Erfordert der Zweck eine Einwilligung und liegt sie zum Versandtag nicht vor, wird nicht versendet (und das in der Vorschau angezeigt).
3. **Persönliche Kommunikationsvorgabe** des Partners für diesen Zweck (falls vorhanden) überschreibt den Standardkanal. Beispiel: „Rechnungen per Brief an Rechnungsanschrift“.
4. **Allgemeine Kommunikationsvorgabe** des Partners (Zweck „alle“), z. B. „hat keine E-Mail, immer Brief“.
5. **Verfügbarkeit**: Ist für den gewählten Kanal keine gültige, zustellbare Adresse vorhanden (z. B. E-Mail als unzustellbar markiert), fällt das System auf den nächsten zulässigen Kanal zurück (in der Regel Brief) und kennzeichnet den Fall zur Klärung.
6. **Sperren**: verstorben, Kommunikationssperre, Mitgliedschaft beendet (für mitgliedsbezogene Zwecke) → kein Versand.

Weil Kommunikationsvorgaben und Adressen eine Gültigkeitszeit haben, jede Nachricht ihre Zieladresse als Momentaufnahme speichert und jede Änderung an Vorgaben im Protokoll steht, lässt sich für jede verschickte Nachricht nachvollziehen, *warum* sie über diesen Kanal an diese Adresse ging.

### 5.7 Zeitliche Integritätsregeln (Auszug)

| Nr. | Regel | Prüfung |
|---|---|---|
| I1 | Pflichtgruppen (Name, Mitgliedschaftsstatus, Mitgliedsart) sind über die Existenz ihres Ankers lückenlos | beim Speichern; Fehler |
| I2 | Keine Überschneidungen innerhalb einer Merkmalsgruppe eines Ankers (Kerninvariante 5.3) | beim Speichern; Fehler |
| I3 | Ein Partner hat zu jedem Stichtag höchstens eine Mitgliedschaft im Status beantragt/aktiv/ruhend | Fehler |
| I4 | Beitragsvereinbarung liegt innerhalb der Mitgliedschaft | Warnung + Klärungsfall |
| I5 | Ein Mandat in Zustand „aktiv“ verweist auf eine zur selben Zeit gültige Bankverbindung | Fehler |
| I6 | Eine Lastschriftposition darf nur ein zum Fälligkeitsdatum aktives Mandat nutzen | Fehler bei Laufprüfung |
| I7 | Amtsbesetzung nur, wenn das Amt zur selben Zeit existiert; Ämter mit „höchstens eine Person“ dürfen sich nicht überschneiden | Fehler |
| I8 | Ist die Freigabe von Lastschriftläufen eingeschaltet (5.12): Freigebender eines Lastschriftlaufs ≠ Ersteller | Fehler |
| I9 | Stimme nur von Partnern, die in der Momentaufnahme der Stimmberechtigten stehen, nicht befangen und nicht nach § 34 BGB ausgeschlossen sind (I44) | Fehler |
| I10 | Jede Spende und jede Beitragszahlung höchstens in einer nicht stornierten Zuwendungsbestätigung | Fehler |
| I11 | Nach dem Sterbedatum keine neuen Forderungen, Lastschriften oder Nachrichten an den Partner | Fehler bzw. automatische Sperre |
| I12 | Ein geschlossenes Geschäftsjahr erlaubt keine Ereignisse mit fachlichem Datum in diesem Jahr (außer Korrekturen mit Datum im offenen Jahr) | Fehler |
| I13 | *(entfallen seit v0.12: Mandantentrennung, siehe 5.11)* | – |
| I14 | Fachliche Nummern (Mitglieds-, Mandats-, Beschluss-, Antragsnummer, Zuwendungsbestätigung, Belegnummer) sind eindeutig und werden nie wiederverwendet | Fehler |
| I15 | Summe der Buchungszeilen = Summe der Kontoumsätze der Buchung (auf den Cent); bei einer Verrechnung ohne Kontoumsatz ist die Summe der Zeilen 0 | Fehler |
| I16 | Jeder Kontoumsatz gehört zu genau einer nicht stornierten Buchung; Umsätze ohne Buchung erscheinen auf der Klärungsliste | Klärungsfall |
| I17 | Jede Buchungszeile außer bei Geldtransfers und durchlaufenden Posten hat eine Sphäre ≠ neutral; Geldtransfers haben keine erfolgswirksamen Zeilen | Fehler |
| I18 | Festschreiben nur mit mindestens einem verknüpften Beleg oder bestätigtem Eigenbeleg | Fehler beim Festschreiben, Warnung beim Erfassen |
| I19 | Festgeschriebene Buchungen sind unveränderlich; Korrektur nur per Storno + Neubuchung | Fehler |
| I20 | Belegnummern sind je Geschäftsjahr fortlaufend und lückenlos; ein stornierter Beleg behält seine Nummer | Fehler |
| I21 | Freigebender eines Auslagenantrags ≠ Antragsteller | Fehler |
| I22 | Rechnungsnummern sind je Geschäftsjahr fortlaufend und lückenlos; Korrektur nur per Stornorechnung | Fehler |
| I23 | Eine Forderung hat genau eine Beitragsart **oder** eine Leistungsart | Fehler |
| I24 | Merkmalswerte nur zu Merkmalsdefinitionen, die im selben Zeitraum gelten und zum Partnertyp passen | Fehler |
| I25 | Je Geschäftsjahr ist höchstens eine Haushaltsplan-Version „beschlossen“ und nicht ersetzt | Fehler |
| I26 | Summe der Ehrenamtspauschalen je Person und Kalenderjahr über dem Grenzwert des Jahres (10.16). *Nicht gebaut (10.13)* | Warnung |
| I27 | Zuordnung zu einem Projekt außerhalb seiner Laufzeit | Warnung |
| I28 | Der vereinbarte Beitrag ist mindestens so hoch wie der Mindestbetrag, der im jeweiligen Leistungszeitraum gilt | Fehler bei Neuanlage; bei späterer Erhöhung des Mindestbeitrags Warnung + Klärungsfall |
| I29 | Eine Zuwendungsbestätigung enthält nur Beiträge und Spenden, die tatsächlich zugeflossen und nicht zurückgebucht sind | Fehler; nachträgliche Rücklastschrift → Klärungsfall „Bestätigung berichtigen“ |
| I30 | Kleinförderung nur bis zum Grenzbetrag der Förderrichtlinie; Anträge werden je Antragsteller, Förderstufe und Jahr gezählt. *Nicht gebaut:* Zusammenrechnen mehrerer Anträge für dasselbe Vorhaben | Fehler bzw. Warnung (13.9) |
| I31 | Ein Vereinsparameter mit Satzungs- oder Beschlussbezug lässt sich nur mit Verweis auf eine Regelwerksfassung (mit Fundstelle) oder einen Beschluss ändern | Fehler |
| I32 | Ein Parameterwert liegt innerhalb der erlaubten Werte und gesetzlichen Leitplanken seiner Definition (z. B. Aufbewahrungsfrist nicht unter der gesetzlichen Frist) | Fehler |
| I33 | Der Verein wechselt erst von „in Einrichtung“ zu „aktiv“, wenn alle Pflichtparameter vom Verein bestätigt sind | Fehler |
| I34 | *Entfallen (v1.54):* Dokumentvorgänge gibt es nicht; offen oder erledigt wird abgeleitet (11.7) | – |
| I35 | Ein Klassifizierungsvorschlag ändert nie selbst Fachdaten; Änderungen entstehen nur durch einen von einem Menschen gespeicherten Schritt | Fehler (strukturell) |
| I36 | Eine E-Mail wird je Postfach und Nachrichtenkennung nur einmal übernommen | wird übersprungen |
| I37 | Fristbehaftete Vorgänge (Kündigung, Antrag, Widerspruch) übernehmen das Eingangsdatum des Dokuments; ein anderes Datum nur mit Begründung | Warnung |
| I38 | Ein Datenschutzvorfall ohne Risikobewertung nach Ablauf der eingestellten Erinnerungsfrist (5.12, Vorgabe 48 Stunden) | Warnung und erneute Benachrichtigung von Datenschutz und Vorsitz |
| I39 | Eine Zuwendungsbestätigung wird nur mit gültigem Bescheid ausgestellt; elektronisch nur, wenn die Anzeige beim Finanzamt erfasst ist | Fehler |
| I40 | Jeder Antrag hat eine Empfängerart (Körperschaft oder öffentliche Hand; Einzelperson oder Gruppe). *Nicht gebaut:* die Sperre der Auszahlung an eine nicht zugelassene Empfängerart; darauf achtet, wer entscheidet und auszahlt | Pflichtangabe |
| I41 | Eine Mitgliedschaft einer minderjährigen Person wird erst aktiv, wenn die Zustimmung eines gesetzlichen Vertreters vorliegt. *Nicht gebaut (6.6)* | Fehler |
| I42 | Anmeldung mit einem Verwaltungskonto (jede Rolle außer Mitglied, Spender, Antragsteller und Helfer) nur mit zweitem Faktor | Fehler |
| I43 | Eine Betroffenenanfrage ist nach der eingestellten Warnfrist (5.12, Vorgabe 3 Wochen) nicht abgeschlossen bzw. die Monatsfrist läuft ohne begründete Verlängerung ab | Warnung an Datenschutz und Vorsitz |
| I44 | Keine Stimme eines Stimmberechtigten, den der Gegenstand als Antragsteller, Begünstigten oder Vertragspartner selbst betrifft (§ 34 BGB) | Fehler |
| I45 | Ist die Freigabe für Kleinförderungen eingeschaltet (5.12): Eine andere Person gibt die Auszahlung frei als die, die entschieden hat | Fehler |
| I46 | Die Lastschriftdatei enthält nur Positionen, die bei Dateierzeugung erneut geprüft sind (Mandat aktiv, Zahler nicht verstorben, Mitgliedschaft nicht beendet, Bankverbindung unverändert seit der Vorabankündigung) | Fehler; geänderte Positionen werden Klärungsfälle |
| I47 | Eine Forderung gilt erst als bezahlt, wenn ihr eine Zahlung aus dem Kassenbuch zugeordnet ist; bei Lastschrift, wenn die Sammelgutschrift gebucht ist | Fehler (strukturell) |
| I48 | Der Bestand einer Barkasse ist zu keinem Zeitpunkt negativ | Fehler |
| I49 | Sachspenden werden nur einzeln nach eigenem amtlichem Muster bestätigt, nie in einer Sammelbestätigung | Fehler |
| I50 | Eine Buchung ist nach Ablauf der Festschreibungsfrist (5.12) nicht festgeschrieben | Warnung, Arbeitsliste „Festschreibung überfällig“ |
| I51 | An einem Tag mit Barbewegungen fehlt ein Kassenbericht mit Zählung | Warnung |
| I52 | Eine Überweisung (Auszahlung, Erstattung, Förderung) braucht den Namen des Kontoinhabers, wie er bei der Bank geführt ist; eine Abweichungsmeldung der Bank wird erfasst | Warnung; Abweichung als Klärungsfall |
| I53 | Werbung und Spendenaufrufe per E-Mail nur an Partner mit bestätigter Einwilligung (Double-Opt-in) | Empfänger ohne Einwilligung werden entfernt |
| I54 | Ein Ausschluss braucht einen Beschluss des zuständigen Organs und eine dokumentierte Anhörung des Mitglieds | Fehler |
| I55 | Eine Umlage als Beitragsart nur, wenn die Satzung sie mit Obergrenze vorsieht (Vereinsparameter) | Fehler |
| I56 | Parameter aus einer geänderten Satzung gelten frühestens ab Eintragung der Änderung ins Vereinsregister | Fehler |
| I57 | Je Regelwerk gilt an jedem Tag höchstens eine Fassung; Fassungen schließen lückenlos aneinander an | Fehler |
| I58 | Eine Regelwerksfassung tritt nur mit verknüpftem Beschluss des zuständigen Organs in Kraft; die Satzung zusätzlich erst mit Eintragung (I56) | Fehler |
| I59 | Eine Formularfassung, mit der schon ein Vorgang entstanden ist, ist unveränderlich; jede Änderung ergibt eine neue Fassung | Fehler |
| I60 | Ein Vorgang (Beitritt, Antrag, Mandat, Auslagenantrag, Beitragslauf) speichert die Fassungen von Regelwerk und Formular, die an seinem Stichtag galten | Fehler (strukturell) |
| I61 | Tritt eine neue Regelwerksfassung in Kraft, auf deren Vorgänger ein noch gültiges Formular verweist | Warnung, Arbeitsliste „Formular prüfen“ |
| I62 | Eine Person, die im Prüfungszeitraum ganz oder teilweise eine Kassenrolle hatte, kann für diesen Zeitraum nicht als Kassenprüfer eingesetzt werden; umgekehrt kann ein Kassenprüfer für den laufenden Prüfungszeitraum keine Kassenrolle erhalten | Fehler |
| I63 | Ist für eine Aktion eine Vier-Augen-Freigabe eingeschaltet, ist die freigebende Person eine andere als die auslösende, unabhängig von den Rollen beider (verallgemeinert I8 und I45) | Fehler |
| I64 | Wird eine Aktion ausgeführt, deren Freigabe abgeschaltet ist, trägt der Vorgang das Kennzeichen „ohne Zweitfreigabe“, der Empfänger der Nachkontrolle wird benachrichtigt und der Vorgang erscheint in der Nachkontroll-Liste | Fehler (strukturell) |
| I65 | Eine Rolle oder Rechteerweiterung für die eigene Person wird immer von einer zweiten Person bestätigt; nicht abschaltbar (Ausnahme: erster Administrator bei der Installation) | Fehler |
| I66 | Die Vorschau eines Beitragslaufs führt jede zum Stichtag aktive Mitgliedschaft in genau einer Gruppe (Lastschrift, Überweisung, beitragsfrei mit Grund, zahlt über anderes Mitglied, Problemfall); die Summe der Gruppen ist gleich der Zahl der aktiven Mitgliedschaften (7.4) | Fehler; der Lauf ist nicht ausführbar, solange die Abstimmsumme nicht aufgeht |
| I67 | Ein Verwendungszweck ist nach dem Einsetzen der Platzhalter höchstens so lang, wie das Bankformat erlaubt, und kein Pflichtplatzhalter ist leer (8.3); gekürzt wird nie stillschweigend | Fehler; die Position wird Problemfall |
| I68 | Eine Person wird erst gelöscht oder anonymisiert, wenn kein Hinderungsgrund besteht (offener Saldo, offene Forderung oder Rückforderung, aktive Zahler- oder Kontoinhaberbeziehung oder Mandat für ein anderes aktives Mitglied, offener Klärungsfall, laufende Betroffenenanfrage; 17.4) | Fehler; die Person bleibt mit Grund auf der Löschliste |
| I69 | Eine Massenaktion (Aussendung, Beitrags- oder Lastschriftlauf, Massenänderung, Export) wirkt nur auf eine ausdrücklich festgehaltene Auswahl (Filter, Stichtag, Klartextbeschreibung, Trefferzahl), die mit dem Vorgang gespeichert wird; nie auf „das, was gerade angezeigt wird“ | Fehler (strukturell) |
| I70 | Eine natürliche Person, die am Eintrittsdatum jünger ist als das Mindestalter des Vereins (`mitgliedschaft.mindestalter`, ein Wert für alle Mitgliedsarten, Vorgabe 18, 0 = keines), kann nicht aufgenommen werden; fehlt bei geltendem Mindestalter das Geburtsdatum, ebenso wenig. Der Altdatenimport ist ausgenommen | Fehler |
| I71 | In einer Mitgliederversammlung hat jede Person höchstens eine eigene Stimme, auch wenn sie Mitglied und geborenes Mitglied ist; dazu kommen Vollmachtsstimmen bis zur eingestellten Höchstzahl | Fehler |
| I72 | Bei Eingangsrechnungen gilt die Rangfolge strukturierte Daten (XRechnung, ZUGFeRD), dann GiroCode, dann Texterkennung. Eine niedrigere Stufe füllt nur Felder, die die höhere nicht geliefert hat, und überschreibt nie einen Wert; Widersprüche werden gemeldet. Das Ergebnis ist immer ein Entwurf, den ein Mensch bestätigt (10.6.1, 11.9, I35). |

„Fehler“ heißt: Speichern ist nicht möglich. „Warnung“ heißt: Speichern ist möglich, aber es entsteht ein sichtbarer Klärungsfall. Die Unterscheidung ist bewusst: Rückwirkende Änderungen sollen nie *blockiert* werden, nur weil Folgedaten noch nicht angepasst sind; sie sollen aber auch nie *unbemerkt* bleiben.

### 5.8 Kaskaden bei rückwirkenden Änderungen

Rückwirkende Fortschreibungen können Folgen für bereits entstandene Ereignisse haben. Das Modell regelt das einheitlich: **Ereignisse werden nie automatisch verändert, es entstehen Klärungsfälle.**

| Rückwirkende Änderung | Mögliche Folge | Reaktion |
|---|---|---|
| Mitgliedsart (z. B. ermäßigt ab 01.01.) | Beitrag für bereits abgerechneten Zeitraum falsch | Klärungsfall „Beitragsdifferenz“ mit berechnetem Betrag |
| Austritt rückwirkend (Kündigung lag vor, wurde aber verspätet erfasst) | Forderungen nach Austritt existieren | Klärungsfall „Forderung nach Ende der Mitgliedschaft“ |
| Sterbedatum | Lastschriften / Nachrichten nach Tod | Klärungsfall, ggf. Erstattung |
| Mandat widerrufen rückwirkend | Lastschrift ohne gültiges Mandat | Klärungsfall „Risiko Rücklastschrift“ |
| Amtsbesetzung rückwirkend beendet | Stimmen in Abstimmungen nach Amtsende | Hinweis an Vorsitz; Ergebnis bleibt bestehen (Momentaufnahme), aber wird markiert |

### 5.9 Bewusste Modellierungsentscheidungen (und verworfene Alternativen)

Die Tabelle der bewussten Modellierungsentscheidungen mit den verworfenen Alternativen und Begründungen steht im Anhang 23.2. Die Entscheidungen selbst sind in den jeweiligen Kapiteln beschrieben (Grundsätze in 5.1, Kassenbuch in 10.3, eine Installation in 5.11).

### 5.10 Mengenabschätzung für das Modell (bei ~1.000 Mitgliedern)

| Objekt | nach 1 Jahr | nach 10 Jahren **[A]** |
|---|---|---|
| Partner (Mitglieder, Spender, Antragsteller, Ansprechpartner) | ~1.500 | ~3.000 |
| Zustände aller Merkmalsgruppen | ~10.000 | ~30.000 |
| Forderungen | ~1.100 | ~12.000 |
| Lastschriftpositionen | ~900 | ~9.000 |
| Nachrichten (E-Mail + Brief) | ~10.000 | ~100.000 |
| Beschlüsse | ~60 | ~600 |
| Anträge mit Versionen | ~40 / ~80 | ~400 / ~800 |
| Einträge im Änderungsprotokoll | ~15.000 | ~150.000 |
| Kontoumsätze / Buchungszeilen / Belege | ~600 / ~800 / ~500 | ~6.000 / ~8.000 / ~5.000 |
| Rechnungen (sonstige Leistungen) | ~30 | ~300 |
| Auslagenanträge | ~60 | ~600 |
| Veranstaltungen / Anmeldungen / Dienstzusagen | ~8 / ~400 / ~150 | ~80 / ~4.000 / ~1.500 |

Fachlich bedeutet das: Die Datenmengen sind klein. Gültigkeitszeit und Änderungsprotokoll verursachen hier kein Mengenproblem; ihr Preis liegt allein in der Sorgfalt der Regeln, nicht im Speicher. Das ist ein weiterer Grund, sie von Anfang an konsequent umzusetzen.

### 5.11 Eine Installation je Verein (statt Mandantenfähigkeit)
**Entscheidung (17.11.2026).** Bis v0.11 war Fundus mandantenfähig geplant: eine Installation für mehrere Vereine, strikt getrennt. Seit v0.12 gilt: **Eine Installation führt genau einen Verein.** Will ein anderer Förderverein Fundus nutzen, betreibt er eine eigene Installation aus demselben Paket (z. B. als Container-Anwendung, 1.3) und richtet sie über die Einrichtungs-Checkliste ein (21.2).

**Warum.** Fundus wird vom Verein selbst betrieben, beim Beispielverein durch den Kassenwart (17.6). Mehrere Vereine auf einer Installation würden den Betreiber für die anderen Vereine zum Auftragsverarbeiter machen, mit eigener Haftung, eigenen Verträgen und Versicherungsfragen. Ohne Mandanten entfallen außerdem eine ganze Klasse von Fehlern (Daten im falschen Verein) und Aufwand bei Rechten, Sicherung, Wiederherstellung und Export.

**Was bleibt.**
- **Vereinsparameter** (5.12): Alles Vereinsspezifische bleibt Einstellung mit Gültigkeitszeit. Gerade weil jeder Verein eine eigene Installation hat, muss er sie ohne Programmänderung auf seine Satzung einstellen können.
- **Musterkataloge und Plattform-Vorgaben** kommen mit der Software und werden beim Einrichten kopiert.
- **Vereins-Export und Takeout** (18.4): Ein Verein kann jederzeit mit allen Daten umziehen.

**Was entfällt.** Mandantenkennung an jedem Objekt, Mandantenzugang, übergreifendes Benutzerkonto, Mandanten-Lebenszyklus und die Regel I13. Wer in zwei Vereinen aktiv ist, hat zwei Konten in zwei Installationen. Auch die frühere Option „Hierarchien später“ (Dachverband und Ortsvereine, 21.1 Nr. 12) entfällt; Auswertungen über mehrere Vereine wären nur über Exporte möglich.

**Rückweg.** Mehrere Vereine auf einer Installation später nachzurüsten wäre ein Umbau, der jedes Objekt, jede Nummer und jede Regel berührt. Das ist bewusst in Kauf genommen.

