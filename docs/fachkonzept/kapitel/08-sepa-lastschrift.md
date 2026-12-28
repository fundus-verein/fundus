## 8. Modul SEPA-Lastschrift

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - 8.1: SEPA-Basislastschrift (CORE) mit Gläubiger-ID. Fundus erzeugt die Datei (pain.008.001.08), ein Mensch lädt sie bei der Bank hoch; Rückmeldungen kommen über den Kontoauszug (camt.053). Online-Mandate sind zugelassen, das Risiko bleibt beim Verein.
> - 8.2 Mandate: Referenz unveränderlich, Verfall nach 36 Monaten ohne Nutzung, Widerruf (Rücknahme nur als Korrektur), Mandatsbestätigung, bei Kontowechsel bleibt die Mandatsreferenz. Erteilung und letzte Vorabankündigung lassen sich mit Begründung korrigieren.
> - 8.3 Lastschriftlauf als Assistent in neun Schritten: Auswahl, Prüfung, Freigabe oder Nachkontrolle, Vorabankündigung (auch als Dauerankündigung oder „anders angekündigt“), erneute Prüfung vor der Datei (I46), Gutschrift als Sammelbuchung im Kassenbuch (I47), auch mit Mehrbetrag aus einem von Hand ergänzten Einzug. Der Verwendungszweck wird nie still gekürzt (I67).
> - 8.4 Rücklastschriften: Splittbuchung (Beitrag und Gebühr), Folgeaktionen je Grund, Anschreiben der Zahler mit Mahnsperre, Sonderfall Dauerspende.
> - 8.5 Widerspruchsfristen: 8 Wochen, bei bestrittenem Mandat bis zu 13 Monate.

### 8.1 Grundlagen (fachlich)
- Verein benötigt eine **Gläubiger-Identifikationsnummer** (von der Bundesbank).
- Jedes Mitglied, das per Lastschrift zahlt, erteilt ein **SEPA-Mandat** mit eindeutiger **Mandatsreferenz**.
- Das Verfahren ist die **SEPA-Basislastschrift** (CORE).
- Der Verein erzeugt eine Lastschriftdatei und reicht sie bei seiner Bank ein. **[A]** Die Übermittlung an die Bank erfolgt durch einen Menschen (Datei hochladen im Online-Banking), nicht automatisch. Das hält das System einfacher und sicherer.
- **Formate und Termine** (Vereinsparameter, mit der Hausbank abzustimmen, 21.2 E7): Lastschriftdatei in der Version, die die Bank verlangt (nach Stand 2026 pain.008.001.08), Kontoauszüge als camt.053; MT940 wird nicht mehr vorgesehen. Anschriften werden strukturiert übergeben (Straße, Hausnummer, PLZ, Ort und Land getrennt), wie es das Regelwerk künftig verlangt **[?]**. Der Einzugstermin muss ein Bankarbeitstag sein (TARGET2: ohne Wochenende, Neujahr, Karfreitag, Ostermontag, 1. Mai, 25./26.12.). Einreichungsvorlauf in Bankarbeitstagen als Vereinsparameter `lastschrift.einreichung_vorlauf_bankarbeitstage` (Vorgabe 2), Einreicherlimit je Datei `lastschrift.einreicherlimit` (Betrag, finanziell, leer = keine Prüfung). Geprüft wird in der Vorschau, beim Erstellen und beim Erzeugen der Datei; Fundus nennt den frühesten möglichen Termin (27.11.2026, Lückenliste).
- **Empfängerüberprüfung** (seit Oktober 2025): Bei Überweisungen gleicht die Bank des Zahlers Name und IBAN des Empfängers ab. Fundus erzeugt Überweisungen (Auszahlungen, Erstattungen, Förderungen) deshalb nur mit dem Namen des Kontoinhabers, wie er bei der Bank geführt ist, und erfasst eine Abweichungsmeldung der Bank als Klärungsfall (I52). Umgekehrt nennt der Verein auf Rechnungen und GiroCodes seinen Namen so, wie ihn seine Bank führt (7.9).

### 8.2 Mandatsverwaltung (zeitabhängig)
| Merkmal | Hinweis |
|---|---|
| Mandatsreferenz | eindeutig, unveränderlich; neue Mandate nach dem Format in 5.12 (Vorgabe „MANDAT-000123“) |
| Unterschrifts- bzw. Erteilungsdatum | Pflicht |
| Erteilungsweg | Papier mit Unterschrift oder Online-Formular |
| Mandatstext | Version des Wortlauts, dem zugestimmt wurde |
| Mandatszweck | Mitgliedsbeitrag, sonstige Forderungen; Dauerspende vorgesehen, Einzug nicht gebaut (O17) |
| Kontoinhaber | kann vom Mitglied abweichen (z. B. Eltern zahlen für Kind) |
| IBAN, ggf. BIC | mit Prüfziffernkontrolle |
| Mandatsart | wiederkehrend / einmalig |
| Status | aktiv, gesperrt (z. B. nach Rücklastschrift „Konto erloschen“), widerrufen, verfallen |
| Erst-/Folgelastschrift | System merkt sich, ob das Mandat schon genutzt wurde; mit dem Vereinsparameter „Alle Lastschriften als Folgelastschrift“ (Vorgabe aus) geht jede Lastschrift als RCUR, auch die erste (SEPA-Regelwerk seit 2016) |
| Letzte Nutzung | **Mandate verfallen nach 36 Monaten ohne Nutzung** (Regelwerkswert); System warnt vorher (Vorlauf einstellbar, 5.12). Übernommene Mandate ohne bekannte letzte Nutzung (6.5) zählen frühestens ab der Übernahme. Ob ein Mandat an einem Tag nutzbar ist, heißt immer: Status „aktiv“ und an diesem Tag noch nicht verfallen. Alle Prüfungen (Beitragslauf, Lastschriftlauf, Nachprüfung, Nachrichten) wenden dieselbe Regel an. |
| Dokument | Scan des unterschriebenen Mandats oder Nachweis der Online-Erteilung |

**Verfall.** Fundus setzt verfallene Mandate jede Nacht und zusätzlich beim Erstellen eines Lastschriftlaufs ab dem Verfallstag auf „verfallen“. Vorher zeigt die Arbeitsliste **„Mandat verfällt bald“** (ebenso ein Filter in den Beitragsvereinbarungen) die Lastschriftzahler, deren Mandat in den nächsten Monaten verfällt, damit die Kasse rechtzeitig um ein neues Mandat bittet. Wie viele Monate vorher, ist ein Vereinsparameter (`lastschrift.verfall_vorwarnung_monate`, 0 bis 12, Vorgabe 3, 0 = keine Liste).

**Widerruf** ist endgültig: Danach braucht es ein neues Mandat mit neuer Referenz. Nur ein **irrtümlich erfasster** Widerruf (falsches Mitglied, Austritt, der nicht gilt) lässt sich als **Korrektur mit Begründung** zurücknehmen. Das Mandat gilt dann ab dem Widerrufstag wieder wie vorher, als wäre es nie widerrufen worden; das Änderungsprotokoll zeigt Widerruf und Rücknahme. Nicht möglich ist das, wenn das Mandat inzwischen verfallen ist (36 Monate ohne Lastschrift), seine Bankdaten gelöscht sind (17.4) oder die Bankverbindung ab dem Widerrufstag nicht mehr gilt (I5). Recht: „Bankverbindung eines Mitglieds ändern“; ohne das Recht ist der Knopf ausgegraut. **Widerruf mit der Beendigung**: Endet eine Mitgliedschaft durch Kündigung, Tod oder Streichung, widerruft das System das Beitragsmandat auf Wunsch gleich mit, ab dem Austritt und mit dem Grund „Mitgliedschaft beendet (…)“ (6.2). Wird die Kündigung zurückgenommen, nimmt das System diesen Widerruf als Korrektur mit zurück.

**Mandatsbestätigung**: Wer ein Mandat in der Partneransicht erfasst, kann eine Bestätigung an den Zahlungspflichtigen erzeugen (Häkchen im Dialog, später auch am aktiven Mandat). Sie nennt Mandatsreferenz, Erteilungsdatum, Konto (gekürzt), Kontoinhaber und Gläubiger-ID. Zahlt schon eine Beitragsvereinbarung jährlich über das Mandat, nennt sie auch Betrag und ersten erreichbaren Termin und gilt als Dauer-Vorabankündigung (8.3). Sie liegt im Ausgang (11.3) und zählt erst nach der Freigabe. Je Mandat zeigt die Partneransicht die zuletzt angekündigten Werte und ob der nächste Einzug neu angekündigt werden muss.

**Korrektur von Erteilung und Vorabankündigung**:
- In der Partneransicht › SEPA-Mandat gibt es „Erteilung korrigieren …“ (Erteilungsdatum, Weg Papier oder online) und „Ankündigung korrigieren …“ (Datum und Weg der letzten Vorabankündigung: E-Mail, Brief, Portal oder anders, z. B. persönlich, telefonisch). Die Begründung ist Pflicht. Recht: „Bankverbindung eines Mitglieds ändern“. Die Aktionen am Mandat stehen direkt an der Mandatszeile (nicht im Menü ⋯); „Erteilung korrigieren“, „Bestätigung erzeugen“ und „Ankündigung korrigieren“ als kleine Links im Kleingedruckten (19).
- Jede Korrektur ist eine eigene, unveränderliche Zeile mit altem und neuem Wert, wer, wann und Begründung (Tabellen `sepa_mandat_aenderung`, `vorabankuendigung_aenderung`), und steht im Änderungsprotokoll.
- Die Vorabankündigung selbst bleibt, wie sie vermerkt wurde. Es gilt die jüngste Korrektur; die Anzeige nennt sie „korrigiert“. Liegt eine Ankündigung noch im Ausgang, korrigiert man sie dort (8.3).
- Das Mandat übernimmt das neue Erteilungsdatum, damit Verfall, Lastschriftlauf und Vereinbarungen es lesen. Die Datenbank erlaubt das nur zusammen mit einer Korrekturzeile. Sie lehnt ein Datum in der Zukunft ab, ebenso eines nach einem Zustand oder einer Beitragsvereinbarung, die das Mandat schon nutzt. Bei einer Ankündigung lehnt sie ein Datum nach dem Einzugstermin ab.
- Ein früheres Erteilungsdatum lässt das Mandat nur früher beginnen, wenn die Bankverbindung dann schon galt. Schon eingereichte Lastschriften behalten das Datum, mit dem sie an die Bank gingen.

Kontowechsel: Neue IBAN wird als Fortschreibung mit Gültigkeitsdatum erfasst. Mandatsreferenz bleibt (Mandatsänderung wird in der nächsten Lastschrift mitgeteilt). Wechselt dagegen der **Kontoinhaber** (z. B. das volljährige Mitglied zahlt künftig selbst statt der Eltern), braucht es ein **neues Mandat** mit neuer Referenz.

- **Neues Mandat erbitten**: Ist ein Mandat verfallen (36 Monate ohne Lastschrift) oder gesperrt (z. B. Rücklastschrift „Konto erloschen“), bietet Fundus in der Partneransicht (Zeile des Mandats) und in Vereinbarungen & Mandate (Briefumschlag in der Zeile) „Neues Mandat erbitten …“ an. Ein widerrufenes Mandat bekommt den Knopf nicht, weil der Zahler den Widerruf selbst erklärt hat. Der Knopf öffnet die persönliche Nachricht mit dem Zweck `mandat_erbitten` (11.3). Ist das Portal offen, die Person Mitglied und die Portalfunktion „Bankverbindung ändern“ eingeschaltet, enthält der Text den Link „Hier Mandat erteilen“ (im Brief als Adresse); sonst hängt Fundus die Papiervorlage „SEPA-Lastschriftmandat“ (Regelwerke › Papiervorlagen) als PDF an. Am Mandat ändert sich nichts: Das neue Mandat entsteht erst, wenn der Zahler es im Portal erteilt oder die Kasse das Papier erfasst. Recht: sichtbar mit „Bankdaten sehen“, auslösbar mit „Nachrichten an einzelne Personen schreiben“ (sonst ausgegraut).
- **Bisherige Mandatsreferenz:** Wurde ein Mandat mit neuer Referenz ersetzt, zeigt die Mandatsansicht die bisherige Referenz an („bisher …“).
- **Mandat über den Brief:** Fehlt ein Mandat, kann der QR-Code im Brief (11.4) es abfragen; ein so erteiltes Mandat ist immer ein **Antrag**, den die Kasse prüft.
- **Mandat aus dem Online-Mitgliedsantrag**: Übernimmt jemand ohne das Recht „Bankverbindung eines Mitglieds ändern“ den Antrag, etwa die Schriftführung, wartet das Mandat unter „Kontoänderungen“ auf die Kasse; ihre Startseite zeigt die Aufgabe „Mandat aus Online-Antrag anlegen“. Wird der Aufnahmeantrag abgelehnt, schließt das auch das wartende Mandat. Das Mandat-Dokument hängt immer an der Person. Anträge, die vor dem 22.12.2026 übernommen wurden, haben nur diesen Bezug bekommen; ihr Mandat legt die Kasse von Hand an.

**Online-Mandat** (Entscheidung des Beispielvereins, 17.11.2026): Mandate dürfen über das Beitritts- oder Spendenformular ohne Unterschrift erteilt werden. Nach dem SEPA-Regelwerk ist ein solches Mandat nicht formgültig. Banken akzeptieren es in der Praxis, das Risiko trägt der Verein: Bestreitet der Zahler das Mandat, kann er bis zu 13 Monate lang Erstattung verlangen (8.5). Fundus speichert deshalb als Nachweis Erteilungsweg und Zeitpunkt, den vollständigen Mandatstext in der zugestimmten Fassung, die Angaben des Zahlers und die Bestätigungsnachricht an ihn. Ob die Hausbank Online-Mandate in der Inkassovereinbarung zulässt, wird vorher geklärt (E7).

### 8.3 Ablauf eines Lastschriftlaufs (Assistent)

```
1. Auswahl         → Offene, lastschriftfähige Forderungen bis Fälligkeit X
                     (Raten aus Spendenvereinbarungen: nicht gebaut, O17)
2. Prüfung         → Mandat vorhanden und gültig? IBAN plausibel? Mitglied aktiv? Mahnsperre?
                     Ergebnis: Liste „einziehbar“ und Liste „Problemfälle“ mit Grund
3. Freigabe        → wenn eingeschaltet (5.12): Ersteller + zweite berechtigte Person (I8);
                     sonst Freigabe durch den Ersteller und Nachkontrolle (Meldung an
                     den Vorsitz mit Anzahl, Summe, Datum, Problemfällen; I64)
4. Vorabankündigung→ an alle Zahler ohne gültige Dauerankündigung (Betrag, Datum,
                     Mandatsreferenz, Gläubiger-ID); Vorlauf laut Parameter, Vorgabe 14 Tage
5. Datei erzeugen  → unmittelbar vorher jede Position erneut prüfen (Widerruf, Tod, Kündigung,
                     Kontowechsel seit der Freigabe; Mandat am Einzugstermin nicht verfallen,
                     auch wenn der nächtliche Lauf es noch nicht so markiert hat, 8.2; für die
                     Forderung keine Ausbuchung beantragt, 7.10); geänderte Positionen fallen heraus und
                     werden Klärungsfälle (I46). Lastschriftdatei im Bankformat, Summenprotokoll
6. Einreichung     → Manuell bei der Bank, innerhalb des Vorlaufs; Kassenwart bestätigt „eingereicht am“
7. Gutschrift      → Erst wenn die Sammelgutschrift im Kassenbuch gebucht ist, gelten die
                     Forderungen als bezahlt (I47). Je Sequenz (FRST, RCUR) ein Sammel-
                     auftrag; mit „Alle Lastschriften als RCUR“ nur einer
8. Rückläufer      → Rücklastschriften erfassen/importieren (siehe 8.4)
9. Abschluss       → Nach Ablauf der Widerspruchsfristen Lauf abschließen, Bericht
```

**Auffindbar und geführt**: Die Seite Lastschrift öffnet ohne Auswahl den jüngsten Lauf, der noch nicht abgeschlossen oder verworfen ist; „Lauf wählen“ öffnet einen älteren, „Neuer Lauf“ die Vorschau. Über dem Lauf steht die Schrittleiste (Erstellen, Freigeben, Vorab ankündigen, Datei erzeugen, Einreichen, Gutschrift zuordnen, Abschließen) mit dem nächsten Schritt in Klartext und, solange die Zweitfreigabe aussteht, dem Hinweis „Wartet auf Freigabe durch eine zweite Person“. Wer den Lauf erstellt hat, sieht „Freigeben“ ausgegraut mit Begründung (I8). Auf der Startseite gibt es je wartendem Schritt eine Arbeitsliste: „Lastschriftläufe freigeben“ (ohne die eigenen, solange Vier Augen gelten) für das Recht „Lastschrift freigeben“; „Vorabankündigungen offen“, „Lastschriftdatei erzeugen“, „Einreichung bestätigen“, „Sammelgutschrift zuordnen“ und „Lastschriftläufe abschließen“ für die Kasse. Der Link öffnet den Lauf, der am längsten wartet.

**Anders angekündigt**: Hat die Kasse einen Zahler selbst informiert (persönlich, am Telefon, per eigener E-Mail), vermerkt sie das je Zahler oder für mehrere auf einmal. Gespeichert wird es wie jede Vorabankündigung (Betrag, Termin, Bankverbindung, Dauer- oder Einzelankündigung), mit dem Weg statt Kanal und Adresse; danach gilt der Zahler als angekündigt. Datum und Weg einer vermerkten Ankündigung lassen sich mit Begründung korrigieren (8.2).

**Dauer-Vorabankündigung** (Entscheidung des Beispielvereins, 17.11.2026): Bleiben Betrag und Termine gleich, genügt eine einmalige Ankündigung mit allen künftigen Terminen, z. B. in der Aufnahmebestätigung oder der Beitragsinformation. Fundus merkt sich je Mandat die gültige Ankündigung (5.4.4) und kündigt nur neu an, wenn sich Betrag, Termin, Mandat oder Bankverbindung ändern. **Übernommene Mandate**: Ein Mandat, mit dem das Altsystem schon eingezogen hat, gilt als dauerhaft angekündigt (übernommener Jahresbeitrag, Konto, üblicher Termin); neu angekündigt wird erst bei einer Änderung. Mandate mit neuer Referenz aus der Übernahme kündigt die Mitteilung zur Übernahme an (6.5). Die Datenschutzhinweise für Personen aus dem Import (Art. 14) gehen dann nicht mit der ersten Vorabankündigung, sondern gesondert hinaus. Das spart bei rund 850 Lastschriften die meisten Einzelnachrichten. Die Ankündigung trägt zugleich den Text für den vereinfachten Zuwendungsnachweis (9.2).

**Verwendungszweck.** Der Text, den das Mitglied auf seinem Kontoauszug sieht, entsteht aus einer Vorlage je Beitragsart bzw. Spendenvereinbarung (Vereinsparameter, 5.12) mit Platzhaltern wie Mitgliedsnummer, Jahr und Name. Die Mitglieds- bzw. Rechnungsnummer steht vorn, damit sie auch dann erhalten bleibt, wenn eine Bank den Text kürzt, und damit Rücklastschriften und Rückfragen eindeutig zugeordnet werden (7.5). Die Vorschau prüft jede Position: Überschreitet der fertige Text die Länge des Bankformats (140 Zeichen) oder bleibt ein Pflichtplatzhalter leer, wird die Position Problemfall (I67). Gekürzt wird nie stillschweigend. Der tatsächlich verwendete Text wird an der Lastschriftposition festgehalten (5.4.4).

**Gutschrift mit Mehrbetrag**: Ergänzt die Kasse im Online-Banking einen Einzug von Hand, der nicht aus Fundus stammt (zum Beispiel ein neues Mitglied nach dem Lauf), schreibt die Bank ihn in derselben Sammelgutschrift gut. Die Gutschrift ist dann höher als der Sammelauftrag in Fundus. Fundus bietet sie trotzdem zum Zuordnen an, genau passende zuerst, und ordnet sie dem einen Sammelauftrag zu, den sie übersteigt. Der Mehrbetrag wird am Lauf vermerkt und bleibt als offener Rest am Kontoumsatz; die Kasse ordnet ihn unter „Zahlungseingänge“ wie eine Überweisung einer Forderung zu. Ist nicht eindeutig, welchen Sammelauftrag eine Gutschrift deckt, ordnet Fundus nicht zu und verlangt die Gutschriften je Sammelauftrag zusammen. Eine Gutschrift unter dem Sammelauftrag wird nie angenommen; dann sind zuerst die Rücklastschriften zu klären (8.4).

Ein abgeschlossener Lauf ist unveränderlich. Bei ~850 Positionen **[A]** ist besonders wichtig: Die Vorschau zeigt Summe, Anzahl, Abweichungen zum Vorjahr und Auffälligkeiten (z. B. „12 Mitglieder ohne gültiges Mandat“).

**Vorabankündigungen im Ausgang** (Schritt 4; E-48): Vorabankündigungen warten im Ausgang (11.3) und können dort in Betreff und Text bearbeitet werden. Sie **zählen erst nach der Freigabe** als erfolgt; eine verworfene zählt nicht und darf neu erzeugt werden. Wird die Freigabe eines Briefs zurückgenommen (11.3), zählt er erst wieder ab der neuen Freigabe; steht der Einzug schon in einer Lastschriftdatei, geht das nicht mehr. Ändert sich vor der Freigabe der Einzug (Betrag, Termin, Mandat) oder wird der Lauf verworfen, ist sie überholt und lässt sich nicht mehr freigeben. Betrag, Termin, Mandatsreferenz und Gläubiger-ID bleiben als Pflichtangaben erhalten, soweit sie im Text genannt sind. Eine Vorabankündigung mit Nachricht hält keine eigene Textkopie mehr; Nachweis ist der Wortlaut der Nachricht.

**Verbindungen des Laufs** (6.12.2026). Der Beitragslauf führt nach dem Ausführen mit „Weiter zum Lastschriftlauf“ zu einem neuen Lauf. Der Lastschriftlauf nennt die Beitragsläufe, aus denen seine Forderungen stammen, verlinkt nach der Zuordnung die Sammelgutschrift im Kassenbuch und an jeder Rücklastschrift die Rückbuchung (Kontoumsatz).

**Alle Läufe**: Übersicht aller Lastschriftläufe mit Einzugstag, Stand, Anzahl Lastschriften, Summe und Rücklastschriften, Filter Jahr und Stand; eine Zeile öffnet den Lauf. Herausgenommene Positionen zählen nicht. Die Statistik (16) verlinkt hierher.

### 8.4 Rücklastschriften
Bei ca. 1.000 Mitgliedern ist mit **10–30 Rückläufern pro Lauf** zu rechnen **[A]**. Daher als eigener Arbeitsablauf:
- Erfassung (manuell oder per Import der Bankdaten) mit Rückgabegrund (z. B. Konto erloschen, Widerspruch, mangelnde Deckung).
- Forderung wird wieder offen, Rücklastschriftgebühren der Bank können dem Mitglied weiterbelastet werden (Vereinsparameter 5.12, Vorgabe: nein; rechtlich nur bei Verschulden **[?]**; Buchung siehe 7.10).
- Automatische Folgeaktionen nach Grund: „Konto erloschen“ → Mandat sperren, Mitglied um neue Bankverbindung bitten (Mitteilung zur Rücklastschrift, siehe unten); „Widerspruch“ → Wiedervorlage an Kasse, kein erneuter Einzug ohne Rücksprache.
- Wiederholter Einzug nur nach Prüfung.
- **Rückläufer aus den Kontoumsätzen übernehmen**: Erkennt Fundus einen Umsatz an der Ende-zu-Ende-Referenz als Rückläufer einer eigenen Lastschrift, zu der es noch keine Rücklastschrift gibt, führt „Als Rücklastschrift übernehmen“ in der Zeile direkt in die Übernahme, mit diesem Umsatz vorgewählt (10.7).
- **Zahler anschreiben**: In der Arbeitsliste „Rücklastschriften klären“ schreibt die Kasse markierte Zahler mit „Anschreiben …“ an. Je Zahler entsteht ein Schreiben (Zweck „Mitteilung zur Rücklastschrift“, Pflichtkommunikation, E-Mail oder Brief nach der Kanalwahl) über alle markierten Rücklastschriften. Es nennt Rückgabegrund und -tag, die wieder offenen Forderungen, eine weiterbelastete Gebühr und den Gesamtbetrag. Den Absatz wählt die Vorlage mit Bedingungen nach dem Grund:
  - Konto ungültig (AC01, AC04, AC06, AG01): Bitte um neue Bankverbindung bzw. neues Mandat (Portal-Link, wenn „Bankverbindung ändern“ an ist), sonst Überweisung.
  - Widerspruch (MD01, MD06, MS02): Bitte um Überweisung.
  - Anderer Grund bei nutzbarem Mandat (z. B. AM04 Deckung): Ankündigung, dass der nächste Lauf erneut einzieht.
  - Anderer Grund bei gesperrtem Mandat: Bitte um Überweisung.

  Bei MD07 (verstorben) entsteht kein Schreiben; die Kasse klärt von Hand. Die Schreiben warten im Ausgang (11.3). Zugleich setzt Fundus eine **Mahnsperre** für die Tage des Vereinsparameters „Mahnsperre nach Mitteilung zur Rücklastschrift“ (`lastschrift.ruecklastschrift_mahnsperre_tage`, Vorgabe 14, 0 = keine; 5.12), außer es gilt schon eine. Welches Schreiben welche Rücklastschrift mitteilt, steht unveränderlich fest; ein verworfenes Schreiben zählt nicht, der Fall lässt sich erneut anschreiben. Die Arbeitsliste zeigt „Angeschrieben“ mit Tag und „im Ausgang“.
- **Dauerspende (nicht gebaut, O17):** Kommt eine Lastschrift aus einer Spendenvereinbarung zurück, wird die daraus entstandene Spende durch ein Gegenereignis storniert (Grund Rücklastschrift). Es entsteht keine Forderung, nur eine Wiedervorlage (9.1). War die Spende schon bestätigt, entsteht der Klärungsfall „Bestätigung berichtigen“ (I29). Weil Lastschriften vom Dezember erst im neuen Jahr endgültig sind, kennzeichnet der Jahreslauf der Bestätigungen Zahlungen mit noch offener Widerspruchsfrist.
- Im Kassenbuch wird die Rücklastschrift als **Splittbuchung** angelegt (unten): Beitragsanteil im ideellen Bereich, Bankgebühr in der Standard-Sphäre ihrer Kategorie (Beispiel 10.4). Die Kasse kann Aufteilung und Sphären bei jeder Rücklastschrift händisch ändern (10.5).

**Splittbuchung aus dem Kontoauszug**: „Umsatz buchen“ legt die Splittbuchung selbst an. Kennt Fundus ein Entgelt der Bank an einer Abbuchung, stehen im Dialog zwei Zeilen: der Betrag ohne Entgelt und das Entgelt. Das Entgelt kommt aus dem Kontoauszug (Chrgs; fehlt es, der Unterschied zwischen Abbuchung und ursprünglichem Betrag InstdAmt) oder, bei einer Fundus-Lastschrift, aus dem Unterschied zwischen Rückbuchung und Einzug. Die erste Zeile bekommt bei einer Fundus-Lastschrift die Buchungskategorie der Beitragsart der Forderung, sonst die Kategorie früherer Buchungen an dieselbe IBAN. Die zweite Zeile bekommt die Kategorie aus dem Vereinsparameter „Buchungskategorien für Entgelte der Bank“ (5.12) und den Text „Rücklastschriftgebühr“ (bei einer Fundus-Lastschrift oder mit Rückgabegrund im Auszug), sonst „Entgelt der Bank“. Die Sphären kommen aus den Standards der Kategorien. Gibt es eine Kategorie nicht, bleibt die Zeile mit Betrag, aber ohne Kategorie. Dasselbe gilt für jede andere Abbuchung, an der der Auszug ein Entgelt ausweist. Die Weiterbelastung an das Mitglied bleibt davon getrennt (Erfassen der Rücklastschrift, Parameter „Rücklastschriftgebühr weiterbelasten“, 5.12). Beim Erfassen kommt die Gebühr aus denselben Quellen, und die Kasse bestätigt sie.

### 8.5 Widerspruchsfristen
Das System kennt die Fristen (8 Wochen für autorisierte, 13 Monate für nicht autorisierte Lastschriften) und markiert Zahlungen bis dahin als „vorläufig“ in Auswertungen, wo das relevant ist.

---

