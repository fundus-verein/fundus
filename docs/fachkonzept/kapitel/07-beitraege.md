## 7. Modul Beiträge

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - Das Beitragsmodell ist Parameter. Beispielverein: Beitrag frei wählbar ab Mindestbeitrag 12 € im Jahr, eine Mitgliedsart. Zahlweise, Rhythmus, anteiliger Beitrag, Fälligkeit und Stichtag des Beitrags (Jahresbeginn oder Fälligkeit) sind Parameter.
> - Der Beitragslauf erzeugt Forderungen. Die Vorschau ist die vollständige Soll-Liste (I66), der Lauf hält die verwendeten Werte als Momentaufnahme fest. Eine Prüfliste zeigt „Beitrag nicht erhebbar“; der Prüfschritt des Laufs nennt bei fehlendem Mandat den Mandatsstand und bietet „Neues Mandat erbitten“ und „Auf Überweisung umstellen“; nach dem Lauf geht an Selbstzahler die Beitragsinformation (Auswahl und Arbeitsliste „Offener Beitrag ohne Beitragsinformation“ bzw. „Beitragsinformation offen“).
> - Zahlungen werden nur über das Kassenbuch zugeordnet (I47). Rückwirkende Änderungen erzeugen einen Klärungsfall, keine stille Korrektur; verglichen werden nur offene Geschäftsjahre (7.6). Mahnwesen mit Stufen und Abständen als Regelliste (7.7).
> - Das Mitgliedskonto ist eine Sicht auf Forderungen und Zahlungen (7.8).
> - 7.9: sonstige Forderungen und Rechnungen, auch als E-Rechnung (ZUGFeRD als PDF/A-3, validiert; XRechnung), mit GiroCode. 7.2/7.10: Beitrag ändern und beitragsfrei stellen direkt am Partner; Ausbuchung auch vor der letzten Mahnstufe durch die Kasse. 7.10: Guthaben, Storno eines Beitragslaufs, Rücklastschriftgebühr.

### 7.1 Begriffe
- **Beitragsart**: Was wird erhoben? (Mitgliedsbeitrag, Aufnahmegebühr, Umlage, Sonderbeitrag, freiwilliger Zusatzbeitrag)
- **Beitragssatz**: Wie viel mindestens, für wen, ab wann? (Mindestbeitrag, zeitabhängig)
- **Beitragsvereinbarung**: Was zahlt *dieses* Mitglied? Selbst gewählter Betrag (mindestens der Mindestbeitrag), Zahlweise, Rhythmus. (zeitabhängig)
- **Beitragsforderung (Soll)**: Konkreter Betrag für einen Zeitraum, z. B. „Beitrag 2027, 48 €, fällig 15.01.2027“.
- **Zahlung (Ist)**: Eingegangenes Geld, zugeordnet zu Forderungen.
- **Leistungsart**: Was wird außer Beiträgen berechnet? (Sponsoring, Anzeige, Standgebühr, Verkauf, Weiterbelastung; 7.9)

### 7.2 Beitragsmodell: frei wählbarer Beitrag mit Mindestbeitrag
Das **Beitragsmodell** ist ein Vereinsparameter (5.12): *fester Beitrag je Mitgliedsart* oder *frei wählbarer Beitrag ab Mindestbeitrag*. Beim festen Modell entfallen Wahl und Anhebung; der Betrag kommt direkt aus dem Beitragssatz. Die Höhe steht in beiden Fällen in der Regelliste Beitragssatz.

**Entscheidung des Beispielvereins:** Jedes Mitglied wählt seinen Beitrag selbst; die Beitragsordnung legt nur einen **Mindestbeitrag** je Mitgliedsart fest. Derzeit gibt es **eine Mitgliedsart** mit einem **Mindestbeitrag von 12 € im Jahr**. Die übrigen Beträge unten sind Beispiele **[A]**. Mitgliedsarten, Mindestbeiträge, Rhythmen und anteiliger Beitrag sind Vereinsparameter mit „gilt ab“ (5.12) und lassen sich jederzeit ändern, z. B. nach einem MV-Beschluss zum neuen Jahr.

| Beitragsart | Beispiel | Besonderheit |
|---|---|---|
| Mitgliedsbeitrag | Beispielverein: Mindestbeitrag 12 € / Jahr, eine Mitgliedsart. Beispiel für andere Vereine: 24 €; ermäßigt 10 €; Familie 36 €; Firma 100 €; das Mitglied wählt z. B. 60 € | Mindestbetrag zeitabhängig, Erhöhung als zukünftige Fortschreibung mit MV-Beschluss; optional ein Vorschlagsbetrag, der im Aufnahmeformular vorbelegt ist |
| Aufnahmegebühr | keine **[A]** (möglich, falls die Beitragsordnung sie vorsieht) | entsteht beim Eintritt |
| Umlage | einmalig laut MV-Beschluss, nur mit Grundlage und Obergrenze in der Satzung (5.12) | verknüpft mit Beschluss; ohne Satzungsgrundlage lässt das System keine Umlage zu (I55) |
| Beitragsfreiheit | Ehrenmitglieder, Härtefälle | mit Begründung/Beschluss |

**Beitragsfrei stellen am Partner**: Beitragsvereinbarung vereinbaren und „Ändern ab …“ gehen direkt in der Partneransicht, mit demselben Dialog wie in der Liste Vereinbarungen & Mandate. Für Härtefälle und Ehrenmitglieder gibt es dort „Beitragsfrei stellen …“: Grund ist Pflicht, das Datum ist mit dem Beginn des laufenden Beitragsjahres vorbelegt (bei Eintritt im Jahr mit dem Eintritt), damit auch dessen Beitrag entfällt. Ist der Beitrag schon erhoben, schließt sich die Klärung nach 7.6 an (Erstattung, Verzicht oder später). Für einen Härtefall ist das der übliche Weg; Ausbuchen (7.10) nur, wenn der Beitrag geschuldet bleibt, aber nicht eingefordert wird.

Regeln:
- Der **ganze gewählte Betrag ist Mitgliedsbeitrag**. Eine Aufteilung in „Pflichtteil“ und „Spende“ entfällt, weil Mitgliedsbeiträge beim Verein ohnehin zuwendungsbestätigungsfähig sind (9.2).
- Mitglieder wählen den Betrag im Aufnahmeformular und können ihn im Portal ändern (Fortschreibung mit Gültigkeitsdatum). Ob eine Änderung im laufenden Jahr schon für dieses oder erst ab dem nächsten Beitragsjahr wirkt, richtet sich nach dem Vereinsparameter `beitrag.stichtag` (7.4).
- Steigt der Mindestbeitrag über einen vereinbarten Betrag, erkennt der Beitragslauf das in der Vorschau (I28). Vorschlag **[A]**: Die Vereinbarung wird ab Gültigkeit des neuen Mindestbeitrags automatisch angehoben, und das Mitglied wird mit der Beitragsinformation darüber informiert (Pflichtkommunikation).
- Auswertung „Beitragsstruktur“: Verteilung der gewählten Beträge, Durchschnitt, Anteil am Mindestbeitrag. Nützlich, bevor die MV über einen neuen Mindestbeitrag entscheidet.

### 7.3 Zahlweisen und Rhythmus
- Zahlweise: Lastschrift, Überweisung, bar (Ausnahme)
- Rhythmus: jährlich, halbjährlich, vierteljährlich, monatlich; welche erlaubt sind, ist ein Vereinsparameter (5.12, Vorgabe: jährlich)
- **Anteiliger Beitrag** bei Eintritt im Jahr: Vereinsparameter (voller Jahresbeitrag, monatsanteilig, ab Folgequartal; Vorgabe: voller Jahresbeitrag)
- **Fälligkeit**: Vereinsparameter (Vorgabe: erster Tag des Beitragszeitraums)

### 7.4 Sollstellung (Forderungen erzeugen)
Ein **Beitragslauf** erzeugt für einen Zeitraum alle Forderungen. Ablauf:
1. Zeitraum wählen (z. B. Beitragsjahr 2027).
2. System berechnet je Mitglied auf Basis der Daten, die **zum Gültigkeitszeitraum** gelten, und zeigt eine Vorschau mit Summen und Auffälligkeiten (fehlende Mandate, Austritte im Zeitraum). Die Vorschau ist eine **vollständige Soll-Liste**: Sie führt jede aktive Mitgliedschaft genau einmal auf, gegliedert nach *Lastschrift*, *Überweisung*, *beitragsfrei* (mit Grund, z. B. Ehrenmitglied), *zahlt über anderes Mitglied* (Familie, abweichender Zahler) und *Problemfall*. Die Gruppen ergeben zusammen die Zahl der aktiven Mitgliedschaften (Abstimmsumme, I66), sodass niemand unbemerkt herausfällt. Die Vorschau lässt sich nach Korrekturen beliebig oft neu berechnen; erst die Bestätigung erzeugt Forderungen.
3. Kassenwart bestätigt; Forderungen werden erzeugt (unveränderlich).
4. Der Beitragslauf speichert je Mitglied, womit er gerechnet hat (Mitgliedsart, vereinbarter Betrag, Mindestbetrag, Zahlweise), als Momentaufnahme. So ist später erklärbar, warum ein Betrag so berechnet wurde.
5. **Schreiben an die Zahler.** Der Beitragslauf verschickt nichts. Lastschriftzahler erfahren Betrag und Termin aus der Vorabankündigung im Lastschriftlauf (8.3 Schritt 4). Wer überweist, bekommt die **Beitragsinformation** (Zweck „Rechnung und Beitragsinformation“, 11.3) als Aussendung: Betrag, offene Jahre einschließlich Vorjahren, Vereinskonto, Verwendungszweck mit Mitgliedsnummer, auf Wunsch mit GiroCode (7.9). Nach dem Ausführen nennt der Lauf, wie viele Zahler noch darauf warten, und öffnet die Aussendung schon ausgefüllt. Aus der Aussendung Herausgenommene bleiben in „Beitragsinformation offen“, weil sie kein Schreiben bekommen haben.

**Wer die Beitragsinformation bekommt** (27.11.2026): Empfänger ist die eigene Auswahl **„Offener Beitrag ohne Beitragsinformation“** (neben Gruppe und gespeichertem Filter, nur bei diesem Zweck): alle Schuldner einer offenen Beitragsforderung zur Überweisung, die seit dem Entstehen dieser Forderung weder eine Beitragsinformation noch eine Mahnung bekommen haben (eine im Ausgang verworfene Nachricht zählt nicht). Gefragt wird nach dem Schuldner, also auch nach einem abweichenden Zahler ohne eigene Mitgliedschaft. Rechnungen und Rücklastschriftgebühren haben ihr eigenes Schreiben. Ein gespeicherter Filter „Zahlweise Überweisung“ hätte auch die getroffen, die schon bezahlt haben. Die Startseite zeigt die Arbeitsliste **„Beitragsinformation offen“** (19) für alle, die sie verschicken dürfen; sie leert sich, wenn das Schreiben freigegeben oder der Beitrag bezahlt ist, und füllt sich wieder bei einer neuen Forderung (etwa einer Nachforderung). Eine Beitragsrechnung mit Rechnungsnummer gibt es weiterhin nicht; Rechnungen (7.9) bleiben Leistungen wie Sponsoring vorbehalten. Die Kasse (Recht „Kassenbuch buchen“) darf die Beitragsinformation selbst vorbereiten und freigeben, auch ohne das Recht „Rundmail“ (4.3); andere Aussendungen bleiben beim Recht „Rundmail“.

**Stichtag des Beitrags**: Welcher Tag für Betrag, Befreiung und Mitgliedsart zählt, regelt der Vereinsparameter `beitrag.stichtag` (5.12; Auswahl „jahresbeginn“ oder „faelligkeit“, Vorgabe „jahresbeginn“):
- „jahresbeginn“: wie bisher. Betrag, Befreiung und Mitgliedsart gelten am Beginn des Beitragsjahres, bei Eintritt im Jahr am ersten aktiven Tag. Eine Änderung im laufenden Jahr wirkt erst im nächsten.
- „faelligkeit“: Der Stand gilt am (ersten) Fälligkeitstag des Jahresbeitrags. Bei Eintritt danach ist es der Eintrittstag, bei Austritt davor der letzte Tag der Mitgliedschaft. Eine Änderung im laufenden Jahr gilt dann schon für dieses Jahr.
- Zahlweise und Mandat liest der Lauf in beiden Fällen am Fälligkeitstag. Zeiträume und Fälligkeit zählen weiter ab dem ersten aktiven Tag.
- Der Beispielverein kennt nur Jahresbeiträge und macht den Lauf im November. Er stellt „faelligkeit“ ein. **[?]** Offen: Schuldet die Satzung den Jahresbeitrag nach dem Stand bei Fälligkeit?
- Der Hinweis zur Vorabankündigung in der Partneransicht rechnet mit demselben Stichtag wie der Lauf. Vorher nahm er den Betrag am Fälligkeitstag und nannte so beim Jahresbeginn-Stichtag einen Betrag, den der Lauf nicht einzog.

**Prüfliste „Beitrag nicht erhebbar“.** Damit Probleme nicht erst im Beitrags- oder Lastschriftlauf auffallen, führt Fundus laufend eine Arbeitsliste für die Kasse (Startseite, 19). Sie zeigt aktive Mitgliedschaften, bei denen der nächste Lauf scheitern oder nichts erheben würde:
- keine gültige Beitragsvereinbarung und keine Beitragsfreiheit mit Grund;
- Zahlweise Lastschrift ohne aktives Mandat, oder das Mandat verfällt vor dem nächsten geplanten Lauf (8.2);
- abweichender Zahler ist verstorben, nicht mehr Kontoinhaber oder hat kein aktives Mandat mehr;
- vereinbarter Betrag unter dem Mindestbeitrag ohne Beitragsfreiheit oder Ermäßigung (I28);
- umgekehrt: Mitgliedschaft beendet, aber eine Vereinbarung, ein Mandat oder eine Zahlerbeziehung läuft weiter.

Die Liste schlägt nur vor; geändert wird von Hand mit Kontext (G10). Sie ist nach Schwere sortiert und über das Blättern in der Liste abzuarbeiten (6.4).

**Prüfschritt im Beitragslauf** (8.12.2026). Bei Zahlweise Lastschrift ohne nutzbares Mandat nennt der Schritt „Prüfpunkte“ den Stand des Mandats am Fälligkeitstag: kein Mandat eingetragen, gesperrt nach Rücklastschrift, gesperrt, widerrufen, verfallen oder verfällt bis zur Fälligkeit, jeweils mit Grund und Datum. Nach einer Rücklastschrift (8.4) stehen zusätzlich Rückgabegrund und Tag dabei, ob der Zahler angeschrieben ist, eine geltende Mahnsperre und ob schon um ein neues Mandat gebeten wurde. Für markierte Fälle gibt es zwei Sammelaktionen:
- **Neues Mandat erbitten** (8.2): nur bei verfallenem oder gesperrtem Mandat; widerrufene Mandate und Zahler, die seit der Sperre schon gebeten wurden, bleiben aus.
- **Auf Überweisung umstellen:** neue Beitragsvereinbarung ab Beginn des Beitragsjahres (bei Eintritt im Jahr ab Eintritt) mit Zahlweise Überweisung ohne Mandat; eine Begründung ist Pflicht. Spätere Stände der Vereinbarung mit demselben Mandat werden mit umgestellt, das Mandat selbst bleibt unverändert.

### 7.5 Zahlungsabgleich
- Grundlage aller Zahlungen ist das **Kassenbuch** (Kapitel 10): Ein Kontoumsatz wird gebucht, die Buchungszeile verweist auf die Forderung(en). Das Mitgliedskonto zeigt dieselben Bewegungen aus Sicht des Mitglieds.
- Lastschriftzahler: Mit der Einreichung gilt die Forderung als „im Einzug“. **Bezahlt** ist sie erst, wenn die Sammelgutschrift des Laufs im Kassenbuch gebucht ist (I47); bei Rücklastschrift wird sie wieder offen.
- Überweiser: Kontoauszug (Datei-Import aus dem Online-Banking **[A]**) wird eingelesen, das System schlägt Zuordnungen vor (Verwendungszweck, Mitgliedsnummer, Name, Betrag). Nicht zuordenbare Eingänge landen in einer Klärungsliste.
- Teilzahlungen, Überzahlungen (Guthaben oder Spende nach Rückfrage), Verrechnung.
- Dieselbe Zuordnung geht auch in der Ansicht der Buchung im Kassenbuch: Unter jedem Eingang steht, welchen Forderungen er zugeordnet ist und welcher Rest offen ist; „Beitrag zuordnen“ öffnet denselben Dialog wie unter Zahlungseingänge (Vorschläge, Betrag vorbelegt mit dem offenen Rest). Weil die Zuordnung die Buchung nicht ändert, geht das auch nach dem Festschreiben. Aufheben und Guthaben bleiben unter Zahlungseingänge.
- **Keine Vorschläge für festgeschriebene Buchungen**: Ein Eingang, dessen Buchung schon festgeschrieben ist, bekommt keinen Vorschlag mehr. Wer festschreibt, hat die Buchung geprüft; was dann noch keiner Forderung zugeordnet ist, ist meist keine Beitragszahlung (Anlass: eine festgeschriebene Spende eines Mitglieds auf „Förderung Schulleben“ stand als Vorschlag in der Liste). Solche Eingänge fehlen in der Standardansicht der Zahlungseingänge und in der Arbeitsliste „Zahlungseingänge zuordnen“; unter „alle Eingänge“ stehen sie mit dem Vermerk „festgeschrieben, nur von Hand“, und am Mitgliedskonto („Zahlung zuordnen …“) stehen sie ohne Gewichtung hinten. Von Hand zuordnen geht weiter überall (Liste „alle“, Ansicht der Buchung, Mitgliedskonto), weil die Zuordnung die Buchung nicht ändert. Eine Prüfung der Buchungskategorie gibt es bewusst nicht: Eine noch nicht festgeschriebene Spende darf weiter vorgeschlagen werden.
- **Gleich beim Buchen**: Passt ein Eingang eindeutig zu einer offenen Forderung, ordnet „Umsatz buchen“ ihn auf Wunsch in derselben Transaktion zu (Häkchen „Beitrag gleich zuordnen“ vorbelegt); dazu die Sammelaktion „Als Beitrag buchen“. Einzelheiten in 10.7.

### 7.6 Rückwirkende Änderungen und Korrekturen
Wenn sich durch rückwirkende Änderungen der berechnete Beitrag für einen bereits abgerechneten Zeitraum ändert, entsteht ein **Klärungsfall** mit Differenzbetrag. Der Kassenwart entscheidet: Nachforderung, Erstattung, Verzicht (mit Begründung). Bestehende Forderungen werden nie verändert, sondern durch Korrekturforderungen bzw. Gutschriften ergänzt. So bleibt jeder Kontostand eines Mitglieds jederzeit erklärbar.

Verglichen werden nur **offene Geschäftsjahre**, auch solche „in Prüfung“. Unterschiede in abgeschlossenen Jahren zeigt die Liste „Beitrag geändert“ über den Filter „Beitragsjahre“; auch dort lässt sich ein Fall entscheiden.

Ein Klärungsfall nach einer Kündigung lässt sich gleich im Kündigungsablauf entscheiden (6.2). Es sind dieselben Entscheidungen wie in der Liste „Beitrag geändert“.

Dasselbe gilt nach „Ändern ab …“ und „Beitragsfrei stellen …“ in der Partneransicht. Ein auf später verschobener Fall steht zusätzlich als Knopf „Beitrag … klären“ an der Beitragszeile.

### 7.7 Mahnwesen
- Stufen und Abstände als Regelliste je Verein (5.12); Mahngebühren sind nicht gebaut: Zahlungserinnerung → 1. Mahnung → 2. Mahnung → Vorlage an Vorstand (Ausschluss wegen Beitragsrückstand nach Satzung).
- Mahnungen sind Nachrichten im Kommunikationsmodul und an die Person gekoppelt.
- **Wohin überweisen:** Die mitgelieferte Vorlage nennt das Vereinskonto als Text, dazu trägt jede Mahnung ab Werk einen GiroCode (`kommunikation.girocode_mahnung`, 7.9). Fehlt das Konto in einer eigenen Mahnvorlage, weist Fundus an der Vorlage und beim Erzeugen darauf hin.
- Mahnsperre pro Person (z. B. bei Klärung).
- Mahnungen lassen sich für markierte Schuldner gemeinsam erzeugen, vermerken, sperren und ausbuchen; die Freigabe einer Ausbuchung bleibt einer zweiten Person vorbehalten, auch in der Sammelaktion (19.2 Mehrfachauswahl).
- **Mahnstufen pflegen:** Die Mahnstufen werden auf der Seite Beiträge › Zahnrad › Mahnstufen gepflegt, jeweils mit „gilt ab“; frühere Stände bleiben erhalten.

**Mahnungen im Ausgang** (E-48): Mahnungen warten im Ausgang (11.3) und können dort in Betreff und Text bearbeitet werden. Eine Mahnung **zählt erst nach der Freigabe** als erreichte Stufe; der Mahnabstand zur nächsten Stufe gilt ab dem Freigabetag. Eine verworfene Mahnung zählt nicht und darf neu erzeugt werden. Wird die Freigabe eines Mahnbriefs zurückgenommen (11.3), zählt er erst wieder ab der neuen Freigabe; gibt es schon die nächste Stufe, geht das nicht mehr. Ändert sich vor der Freigabe der offene Betrag, ist die Mahnung überholt und lässt sich nicht mehr freigeben. Betrag und Termin bleiben als Pflichtangaben erhalten, soweit sie im Text genannt sind.

### 7.8 Mitgliedskonto
Pro Mitglied eine Kontoansicht: Forderungen, Zahlungen, Rücklastschriften, Gutschriften, Saldo. Auch im Mitgliederportal sichtbar (eigene Daten; was Lastschriftzahler dort sehen, steht in 15.2).

**Sprünge aus dem Mitgliedskonto.** Unter jeder Forderung stehen ihre Zahlungen (Weg, Tag, Betrag mit Link zur Buchung), Rücklastschriften mit Grund und Mahnungen mit Stufe. „im Lastschrifteinzug“ führt zum Lastschriftlauf, „zahlt …“ zum zahlenden Partner, eine Ausbuchung auf Beschluss zum Beschluss; eine Mahnsperre steht über den Forderungen. Oben führen Links zu den Zahlungseingängen, Mahnungen und Buchungen des Partners (Liste auf ihn eingeschränkt). **Zahlung zuordnen …** an jeder offenen Forderung bietet die passenden offenen Zahlungseingänge der letzten 18 Monate an (Mitgliedsnummer, IBAN, Name, Betrag) und ordnet über denselben Dienst zu wie die Zahlungseingänge (7.5); Recht „Kassenbuch buchen“.

**Liste „Forderungen“**: Beiträge & Lastschrift › Mahnungen bzw. Zahlungseingänge › „Alle Forderungen“ (kein eigener Reiter, die Leiste bliebe sonst auf 1366 px nicht einzeilig) zeigt alle Forderungen des Vereins mit Schuldner, Bezug, Entstehung, Fälligkeit, Betrag, gezahlt, gutgeschrieben, ausgebucht, offen (aus `forderung_stand`), Stand und Zahlweise. Vorbelegt „Stand: offen“; Filter Fälligkeitsjahr, Stand, Bewegung (Zahlung, Gutschrift, Ausbuchung), Entstehung. Nur zum Nachsehen; bearbeitet wird am Mitgliedskonto. Sichtbar mit „Mitglieder sehen“ und „Finanzen in Summen“. Die Statistik (16) verlinkt hierher.

### 7.9 Sonstige Forderungen und Rechnungen
Nicht jede Forderung ist ein Beitrag. Fördervereine stellen auch Rechnungen, etwa an Firmen für Sponsoring mit Gegenleistung, für Anzeigen in einer Festschrift oder für Standgebühren beim Flohmarkt. Diese Vorgänge laufen über dieselben Bausteine wie Beiträge (Forderung, Zuordnung, Mahnung), aber mit einer **Leistungsart** statt einer Beitragsart.

| Leistungsart (Beispiel) | Sphäre (Vorschlag) | Hinweis |
|---|---|---|
| Sponsoring mit Gegenleistung (Logo auf Plakat, Banner) | wirtschaftlicher Geschäftsbetrieb | reine Spende ohne Gegenleistung ist kein Sponsoring, sondern Spende (Kapitel 9) **[?]** |
| Anzeige in Festschrift oder Schulzeitung | wirtschaftlicher Geschäftsbetrieb | |
| Standgebühr Flohmarkt | wGB oder Zweckbetrieb **[?]** | im Zweifel beim Finanzamt nachfragen |
| Teilnahmebeitrag für geförderte Veranstaltung | Zweckbetrieb **[?]** | |
| Weiterbelastung Rücklastschriftgebühr | wie die Gebühr (Standard: Vermögensverwaltung) | siehe 7.10, 8.4 |

Regeln:
- **Rechnung** (5.4.3): wird aus einer oder mehreren Forderungen erzeugt, wird **netto** gestellt, hat einen eigenen fortlaufenden Nummernkreis je Geschäftsjahr (Nummer nach `rechnung.nummer_format`), ein Zahlungsziel nach `rechnung.zahlungsziel_tage` und enthält die umsatzsteuerlichen Pflichtangaben. Ob der Verein Kleinunternehmer ist, ist noch nicht bekannt; das System unterstützt **beide Fälle** über den zeitabhängigen umsatzsteuerlichen Status in den Vereinsstammdaten (5.4.0; `rechnung.steuerstatus`). Als Kleinunternehmer erscheint der Hinweis auf die Steuerbefreiung ohne Steuerausweis, als regelbesteuerter Verein werden Steuersatz und Steuerbetrag je Position ausgewiesen. Die Rechnung hält den Status als Momentaufnahme fest. Ob die Kleinunternehmergrenzen (10.16) eingehalten sind, zeigt eine Auswertung der umsatzsteuerlich relevanten Einnahmen (10.14).
- **Leistungsvereinbarung** (5.4.3): Wiederkehrende Leistungen, etwa ein Sponsoringvertrag über drei Jahre oder eine jährliche Anzeige, werden einmal vereinbart. Ein **Rechnungslauf** erzeugt daraus die fälligen Forderungen und Rechnungen, mit Vorschau wie beim Beitragslauf (7.4).
- Rechnungen sind unveränderlich. Eine falsche Rechnung wird durch eine **Stornorechnung** aufgehoben und neu ausgestellt (I22). Storniert wird nur vollständig und nur, solange keine Zahlung zugeordnet ist.
- Versand über die Kanalwahl (Zweck „Rechnung“, 5.6): in der Regel per E-Mail, bei Vorgabe per Brief an die Rechnungsanschrift.
- **E-Rechnung voll ausgebaut** (Entscheidung des Vereins): Jede Rechnung kann als **ZUGFeRD** (PDF mit eingebetteten Daten, für Menschen und Programme lesbar) oder als **XRechnung** (reine Datendatei) ausgestellt werden. Der gewünschte Typ hängt als Kommunikationsvorgabe bzw. an der Leistungsvereinbarung des Empfängers. Öffentliche Auftraggeber (z. B. Schulträger, Kommune) verlangen in der Regel XRechnung mit **Leitweg-ID**; diese wird am Partner bzw. an der Leistungsvereinbarung gepflegt. Standard ist ZUGFeRD, weil es auch ohne Spezialsoftware lesbar bleibt **[A]**. Ab wann der Verein E-Rechnungen ausstellen *muss*, steht im Regelwerkskatalog (10.16): Die Pflicht betrifft nur Leistungen an andere Unternehmer im Inland (z. B. Sponsoring an Firmen), nicht Rechnungen an Privatpersonen, nicht Kleinbetragsrechnungen bis 250 € und nicht Kleinunternehmer. Nach Stand 2026 gilt sie ab 2027 für Aussteller mit mehr als 800.000 € Vorjahresumsatz und ab 2028 für alle übrigen **[?]**. Bis dahin stellt der Verein E-Rechnungen aus, wenn der Empfänger es wünscht. Profil: ZUGFeRD mindestens im Profil EN 16931 bzw. XRechnung; jede erzeugte Datei wird vor dem Versand gegen das Regelwerk geprüft. ZUGFeRD ist PDF/A-3 mit eingebetteter XML und XMP-Metadaten, geprüft mit dem Validator Mustang 2.26.0 (Fälle Kleinunternehmer, mit Umsatzsteuer, Storno; XRechnung gültig). Verkäuferkennung ist die Registernummer des Vereins (BT-30), ersatzweise die Steuernummer als BT-29 (25.11.2026).
- Die erzeugte Rechnungsdatei ist das Original: unveränderlich, als Dokument an der Rechnung und als Systembeleg im Kassenbuch verfügbar.
- Zahlungsabgleich, Mitgliedskonto bzw. Partnerkonto und Mahnwesen funktionieren wie bei Beiträgen (7.5, 7.7, 7.8). Das Partnerkonto zeigt Beitrags- und sonstige Forderungen getrennt.
- **QR-Code für die Überweisung (GiroCode)**: Mahnungen tragen ab Werk, Rechnungen und Beitragsinformationen für Überweiser auf Wunsch einen QR-Code mit IBAN des Vereins, Betrag und Verwendungszweck (Rechnungs- bzw. Mitgliedsnummer). Das erhöht die Trefferquote der automatischen Zuordnung (7.5). Als Empfänger steht dort der Vereinsname, wie er bei der Bank geführt ist (5.4.4), damit die Empfängerüberprüfung der zahlenden Bank passt (8.1). Auf Briefen steht der GiroCode **unten links**.
- **Rechnungsliste** (4.12. und 6.12.2026): PDF und XML einer Rechnung öffnen im Fundus-Betrachter (11.7); die XML zeigt sich dort lesbar. Beim Stand steht der Tag der Zahlung mit Link zur Buchung; bei einer offenen Rechnung führt „Zahlung suchen“ zu den Zahlungseingängen des Empfängers.

### 7.10 Weitere Abläufe am Mitgliedskonto
- **Guthaben:** Überzahlungen bleiben als Guthaben stehen und werden mit der nächsten Forderung verrechnet. Auf Wunsch werden sie zurücküberwiesen (Auszahlung mit zweiter Person, Empfängerüberprüfung I52) oder nach schriftlicher Zustimmung des Zahlers als Spende umgewidmet.
- **Ausbuchung von Forderungen:** nach der letzten Mahnstufe und der Vorlage an den Vorstand (7.7) oder jederzeit vorher, wenn die Kasse es entscheidet, etwa bei einem Härtefall (auch der Kassenwart darf das, alles steht im Änderungsprotokoll). Ausgebucht wird je Forderung im Mitgliedskonto der Partneransicht oder für alle Forderungen eines Falls in der Mahnliste. Die Ausbuchung ist ein Ereignis mit Begründung und wahlweise Beschluss; ohne Beschluss gibt eine zweite Person frei, solange der Vereinsparameter es verlangt, sonst Nachkontrolle (5.12, I63, I64). Nicht möglich, solange die Forderung in einem laufenden Lastschriftlauf steht. Die Forderung bleibt sichtbar; geht später doch Geld ein, wird es ihr zugeordnet.
- **Wartende und wirksame Ausbuchung**: Solange eine beantragte Ausbuchung auf die Freigabe wartet, wird die Forderung weder gemahnt noch in einen Lastschriftlauf aufgenommen. Für Zahlungen und das Mitgliedskonto bleibt sie offen. Eine wirksame Ausbuchung (mit Beschluss, freigegeben oder ohne Zweitfreigabe) macht den ausgebuchten Betrag überall nicht mehr offen: Lastschriftauswahl, Zuordnung von Zahlungseingängen, Guthabenverrechnung, offene Posten beim Zusammenführen (6.4), Rechnungen (7.9), Statistik (16). Der offene Betrag einer Forderung wird an genau einer Stelle gerechnet: Betrag minus Gutschriften minus nicht aufgehobene Zahlungen minus wirksam ausgebuchter Betrag.
- **Storno eines Beitragslaufs:** Ein fehlerhafter Beitragslauf wird als Ganzes storniert, solange ihm keine Zahlung zugeordnet und keine Lastschrift eingereicht ist. Je Forderung entsteht eine Gutschrift mit Grund „Storno Beitragslauf“, danach wird neu gerechnet. Ist schon Geld geflossen, wird je Forderung korrigiert (7.6).
- **Erstattung an Erben:** siehe 6.2.
- **Rücklastschriftgebühr:** Wird sie weiterbelastet (8.4), entsteht eine Forderung mit der Leistungsart „Weiterbelastung“. Der Eingang mindert den Aufwand in derselben Kategorie und Sphäre, in der die Gebühr gebucht wurde (Standard: Vermögensverwaltung, 10.4). So stehen Gebühr und Erstattung immer in derselben Sphäre.
- **Vermerke sichtbar:** Vermerke und Begründungen zu Ausbuchung und Aufhebung werden im Mitgliedskonto bei der jeweiligen Forderung angezeigt.

---

