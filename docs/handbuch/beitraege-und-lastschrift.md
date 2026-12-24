[Handbuch](README.md) › 3. Beiträge & Lastschrift

# 3. Beiträge & Lastschrift

Der Bereich **Beiträge & Lastschrift** ist das Arbeitsfeld der Kasse. Der Weg des Geldes ist immer gleich:

```
Beitragssatz  →  Beitragsvereinbarung  →  Beitragslauf  →  Forderung
                                                              │
                         Lastschrift  ←───────────────────────┤  (Zahlweise Lastschrift)
                         Zahlungseingang  ←───────────────────┘  (Zahlweise Überweisung)
                                                              │
                         Mahnung, wenn nichts kommt  ←────────┘
```

Bezahlt ist eine Forderung erst, wenn das Geld im [Kassenbuch](kassenbuch.md) gebucht ist.

## Beitragssätze

**Beitragssätze** legen je Beitragsart und Mitgliedsart den Mindestbeitrag und einen Vorschlag fest, jeweils mit „gilt seit“. Beim Beispielverein wählt jedes Mitglied seinen Beitrag selbst (Beitragsmodell „frei“), mindestens 10,22 € im Jahr.

Ein neuer Satz ist ein finanzieller Vorgang mit **vier Augen**: Eine Person beantragt ihn, eine zweite setzt ihn um. Offene Anträge stehen in der Spalte „Offener Antrag“ und auf der Startseite.

<img src="bilder/beitraege-beitragssaetze.png" alt="Liste der Beitragssätze">

## Vereinbarungen & Mandate

Jede Mitgliedschaft, die Beitrag zahlt, hat eine **Beitragsvereinbarung**: Jahresbetrag, Rhythmus (jährlich, halbjährlich, …), Zahlweise und bei Lastschrift das SEPA-Mandat. Die Liste zeigt sie für alle Mitglieder zum Stichtag. Fehlt eine Vereinbarung, steht dort „keine Vereinbarung“ und daneben **Vereinbaren**. Dieselben Dialoge gibt es auch direkt in der [Partneransicht](mitglieder.md#beiträge-und-bank), dort zusätzlich **Beitragsfrei stellen …**.

<img src="bilder/beitraege-vereinbarungen.png" alt="Liste der Beitragsvereinbarungen mit Zahlweise und Mandat">

- **Ändern ab …** ändert Betrag oder Zahlweise ab einem Tag, zum Beispiel wenn ein Mitglied ab dem nächsten Jahr mehr geben möchte. Unten steht ein Häkchen **Mitteilung an das Mitglied erzeugen** (Einstellung unter [Automatische Nachrichten](post-und-dokumente.md#automatische-nachrichten), Vorgabe: nicht gesetzt). Die „Mitteilung zur Beitragsänderung“ nennt den neuen Beitrag; zahlt das Mitglied per Lastschrift, auch Betrag und Termin des nächsten Einzugs. Dann gilt sie nach der Freigabe im [Ausgang](post-und-dokumente.md#ausgang) als neue Vorabankündigung, und der nächste Lastschriftlauf muss nicht neu ankündigen.
- **Verlauf** zeigt alle früheren Fassungen.
- Ein gesperrtes Mandat ist rot markiert, etwa nach einer Rücklastschrift wegen eines erloschenen Kontos.
- Bei einem verfallenen oder gesperrten Mandat steht in der Zeile der Briefumschlag **Neues Mandat erbitten**. Er öffnet die Partneransicht des Zahlers gleich mit dem Mail- oder Brief-Dialog „Bitte um ein neues SEPA-Mandat“ (siehe [SEPA-Mandat](mitglieder.md#beiträge-und-bank)). Fehlt die Vorlage oder gibt es keinen Weg zur Person, öffnet er nur die Partneransicht.
- Der Filter **Mandat verfällt bald** zeigt Lastschriftzahler, deren Mandat in den nächsten Monaten verfällt, weil 36 Monate lang keine Lastschrift eingereicht wurde. Dieselben stehen in der Arbeitsliste „Mandat verfällt bald“. Wie viele Monate vorher, stellt der Vereinsparameter „Vorwarnung vor Mandatsverfall“ ein (Vorgabe 3, 0 schaltet die Liste ab). Den Status „verfallen“ setzt Fundus jede Nacht selbst.
- Ehrenmitglieder und andere Befreite haben statt eines Betrags einen **Befreiungsgrund**.

Mandate selbst erfasst man in der [Partneransicht](mitglieder.md#beiträge-und-bank), Reiter „Übersicht“, Gruppe „Beitrag & Bank“. Eine neue Bankverbindung eines Mitglieds wartet unter **Kontoänderungen**, bis jemand sie prüft und übernimmt. Dort liegt auch das Mandat aus einem Online-Mitgliedsantrag, wenn es bei der Übernahme des Antrags noch nicht angelegt wurde, etwa weil die Schriftführung keine Bankdaten ändern darf. Die Startseite zeigt der Kasse dafür die Aufgabe **Mandat aus Online-Antrag anlegen**; ein Klick auf **Übernehmen** legt Bankverbindung und Mandat mit den Angaben aus dem Antrag an. **Erledigte zeigen** listet die übernommenen und abgelehnten Anträge mit Ergebnis; das **i** nennt, wer entschieden hat, wann und bei einer Ablehnung den Grund.

## Beitragslauf

Einmal im Jahr erzeugt der **Beitragslauf** die Forderungen für alle Mitglieder. Er ist ein Assistent mit vier Schritten; die Schrittleiste oben sieht aus wie bei allen Abläufen in Fundus und sagt, was als Nächstes zu tun ist:

1. **Grundlagen:** Beitragsjahr und die Regeln, die zu Beginn des Jahres gelten (Beginn des Geschäftsjahres, Beitragsmodell, Rhythmen, anteiliger Beitrag bei Eintritt im Jahr, Fälligkeit, Stichtag, Beitragssätze). Stimmt etwas nicht, hier ändern. Der **Stichtag für den Beitrag** legt fest, mit welchem Stand der Lauf Betrag, Befreiung und Mitgliedsart liest: am **Jahresbeginn** (eine Änderung im laufenden Jahr wirkt erst im nächsten) oder am **Fälligkeitstag** (passt, wenn es nur Jahresbeiträge gibt und der Lauf kurz vor der Fälligkeit läuft; dann zählt, was zuletzt vereinbart ist). Zahlweise und Mandat liest der Lauf immer am Fälligkeitstag.
2. **Prüfpunkte:** Fälle, die Fundus so nicht erheben kann, etwa ein Mitglied ohne Vereinbarung oder eine Lastschrift ohne gültiges Mandat. Jeder Fall hat einen Knopf, der direkt zur Lösung führt.
3. **Soll-Liste:** jede Mitgliedschaft mit dem Betrag, den der Lauf erhebt, und der Summe.
4. **Ausführen:** schreibt die Forderungen. Ein Lauf wird nie wiederholt; ist er falsch, wird der ganze Lauf storniert und neu ausgeführt. Danach führt **Weiter zum Lastschriftlauf** direkt zu einem neuen Lastschriftlauf für die eben erhobenen Forderungen.

Die Namen in Prüfpunkten und Soll-Liste öffnen den Partner in der Seitenleiste; der Lauf bleibt offen.

Bei Lastschrift ohne nutzbares Mandat sagt die Spalte **Mandat** in den Prüfpunkten, woran es liegt: **kein Mandat eingetragen**, **gesperrt nach Rücklastschrift**, **gesperrt**, **widerrufen**, **verfallen** (36 Monate ohne Lastschrift) oder **verfällt bis zur Fälligkeit**. Darunter stehen Grund und Datum. Nach einer Rücklastschrift kommen Rückgabegrund und Tag dazu, ob der Zahler schon angeschrieben ist und ob eine Mahnsperre gilt; ein Klick führt zu [Rücklastschriften klären](#lastschrift). Steht dort „neues Mandat erbeten am …“, ist die Bitte schon unterwegs. Mit dem Trichter im Spaltenkopf lässt sich die Liste nach dem Stand filtern.

So wird man die Fälle los, ohne jeden einzeln zu öffnen: Zeilen links markieren und unten eine Sammelaktion wählen.

- **Neues Mandat erbitten:** schreibt jedem markierten Zahler mit verfallenem oder gesperrtem Mandat die Bitte um ein neues SEPA-Mandat (wie unter [Vereinbarungen & Mandate](#vereinbarungen--mandate)); die Schreiben warten im [Ausgang](post-und-dokumente.md#ausgang). Widerrufene Mandate bleiben aus, ebenso Zahler, die seit der Sperre schon gebeten wurden. Für eine einzelne Zeile gibt es den Briefumschlag in der Zeile.
- **Auf Überweisung umstellen …:** Die Vereinbarungen der markierten Mitglieder sehen ab Beginn des Beitragsjahres Überweisung statt Lastschrift vor; das Mandat wird aus der Vereinbarung genommen, das Mandat selbst bleibt, wie es ist. Eine Begründung ist Pflicht (vorbelegt „Mandat nicht nutzbar“). Danach sind die Fälle gelöst, der Lauf erhebt den Beitrag als Überweisung, und die Zahler bekommen nach dem Lauf die Beitragsinformation. Erteilt jemand später ein neues Mandat, stellt man die Vereinbarung wieder auf Lastschrift.

<img src="bilder/beitraege-beitragslauf-pruefen.png" alt="Beitragslauf 2027, Schritt 2 Prüfpunkte: drei Mitglieder mit gesperrtem oder verfallenem Mandat, Spalte Mandat mit Grund">

Der Lauf selbst verschickt nichts. Danach bekommen die Zahler ihr Schreiben auf zwei Wegen:

- **Lastschrift:** die Vorabankündigung im [Lastschriftlauf](#lastschrift) (Schritt 4).
- **Überweisung:** die **Beitragsinformation** mit Betrag, offenen Jahren, Vereinskonto und Verwendungszweck. Nach dem Ausführen steht im letzten Schritt, wie viele Zahler noch darauf warten, und der Knopf **Beitragsinformation vorbereiten** öffnet unter [Aussendungen](post-und-dokumente.md#aussendungen) den Dialog schon ausgefüllt: Zweck, Titel, Empfänger „Offener Beitrag ohne Beitragsinformation“ und die Vorlagen, wenn es je Kanal genau eine gibt. Danach wie jede Aussendung prüfen und freigeben. Das darf neben allen mit „Rundmail an alle“ auch die Kasse („Kassenbuch buchen“), aber nur für die Beitragsinformation. Fehlen die Vorlagen noch, legt man sie unter **Post & Dokumente › Vorlagen › Übernehmen …** aus dem Muster „Beitragsinformation“ an.

Auf der Startseite zählt die Arbeitsliste **Beitragsinformation offen** (für dieselben Personen), wer einen offenen Beitrag überweist und seit dem Entstehen der Forderung weder eine Beitragsinformation noch eine Mahnung bekommen hat. Gezählt wird der Zahler, also auch ein abweichender Zahler ohne eigene Mitgliedschaft. Wer bezahlt hat oder sein Schreiben bekommen hat, fällt heraus; eine im Ausgang verworfene Nachricht zählt nicht. Entsteht später eine neue Forderung (etwa eine Nachforderung), braucht es wieder ein Schreiben. Wer aus einer Beitragsinformation bewusst [herausgenommen](post-und-dokumente.md#aussendungen) wurde, bleibt ebenfalls in der Liste: Er hat ja kein Schreiben bekommen.

<img src="bilder/beitraege-beitragslauf.png" alt="Beitragslauf, Schritt 1 Grundlagen, für 2026 schon ausgeführt">

Ändert sich später rückwirkend etwas, das den Beitrag beeinflusst (Eintritt, Befreiung, Betrag), zeigt **Beitrag geändert** den Unterschied zwischen erhobenem und neu berechnetem Beitrag. Die Kasse entscheidet dort, ob nachgefordert oder gutgeschrieben wird. Geprüft werden nur offene Geschäftsjahre. Unterschiede in schon abgeschlossenen Jahren zeigt der Filter **Beitragsjahre** mit *Auch abgeschlossene Geschäftsjahre*.

## Lastschrift

Die Seite **Lastschrift** zieht offene Forderungen mit Zahlweise Lastschrift ein. Sie öffnet den jüngsten Lauf, der noch nicht abgeschlossen oder verworfen ist. **Lauf wählen** öffnet einen älteren Lauf, **Neuer Lauf** die **Vorschau**: einziehbare Positionen mit Mandat, IBAN und Verwendungszweck, darunter die **Problemfälle** mit Grund (etwa Mandat gesperrt).

Über dem Lauf steht, aus welchen **Beitragsläufen** seine Forderungen stammen („Forderungen aus: Beitragslauf 2026“, mit Link). Darüber steht die **Schrittleiste**: erledigte Schritte mit Häkchen, der aktuelle farbig, darunter **Nächster Schritt** in Klartext. Wartet der Lauf auf die Zweitfreigabe, steht dort „Wartet auf Freigabe durch eine zweite Person“. Wer den Lauf erstellt hat, sieht **Freigeben** dann ausgegraut; der Tooltip nennt den Grund (Vier-Augen-Prinzip). Im Bild hat die Kasse den Lauf gerade erstellt.

<img src="bilder/beitraege-lastschrift.png" alt="Lastschriftlauf mit Schrittleiste, Hinweis auf die zweite Person und ausgegrautem Freigeben">

Damit kein Lauf liegen bleibt, zeigt die [Startseite](grundlagen.md#startseite) je wartendem Schritt eine Arbeitsliste: **Lastschriftläufe freigeben** (für das Recht „Lastschrift freigeben“, ohne die eigenen Läufe), für die Kasse **Vorabankündigungen offen**, **Lastschriftdatei erzeugen**, **Einreichung bestätigen**, **Sammelgutschrift zuordnen** und **Lastschriftläufe abschließen**. Der Link öffnet den Lauf, der am längsten wartet.

Der Ablauf:

1. **Einzugstermin** und „fällig bis“ wählen, Vorschau prüfen. Der Termin muss ein Bankarbeitstag sein, und die Datei muss mit dem Einreichungsvorlauf der Bank (Vorgabe zwei Bankarbeitstage) noch rechtzeitig ankommen; sonst nennt die Vorschau den frühesten möglichen Termin. Ist ein Einreicherlimit eingetragen und die Summe höher, zeigt die Vorschau auch das.
2. **Lauf erstellen**: Fundus speichert die einziehbaren Positionen als festen Stand.
3. **Freigeben**, je nach Einstellung durch eine zweite Person. Ist die Zweitfreigabe aus, meldet Fundus den Lauf dem Vorsitz zur Nachkontrolle.
4. **Vorabankündigungen erzeugen** für alle, die noch keine gültige Ankündigung haben (per E-Mail oder Brief). Sie warten im [Ausgang](post-und-dokumente.md#ausgang), lassen sich dort einzeln bearbeiten und zählen erst nach der Freigabe als angekündigt. Hat die Kasse einen Zahler selbst informiert (persönlich, am Telefon, per eigener E-Mail), vermerkt sie das mit **Vorab anders erledigt** in seiner Zeile oder oben mit **Vorabankündigung anders erledigt …** für mehrere auf einmal. Danach gilt er als angekündigt, bei Dauerankündigung auch für die Folgejahre, und die Partneransicht nennt den Weg.
5. **Datei erzeugen**: Fundus prüft jede Position noch einmal (Widerruf, Kündigung, Kontowechsel) und erzeugt die SEPA-Datei für das Online-Banking. **Datei herunterladen** und bei der Bank hochladen. Eine Position, die dabei herausfällt, steht in der Spalte „Problem“ mit Grund, wer und wann.
6. **Eingereicht** mit Datum bestätigen.
7. Die Sammelgutschrift kommt mit dem Kontoauszug. Im Kassenbuch ordnet man sie dem Lauf zu (**Sammelgutschrift zuordnen**); erst dann gelten die Forderungen als bezahlt. Danach öffnet **Sammelgutschrift im Kassenbuch** über der Tabelle den zugeordneten Umsatz.
8. **Rücklastschriften** erfasst man mit Rückgabegrund. Die Forderung ist dann wieder offen; bei „Konto erloschen“ wird das Mandat gesperrt. Ist das Mandat schon zu einem späteren Tag widerrufen (etwa nach einer Kündigung zum Jahresende), gilt die Sperre bis dahin, und der Widerruf bleibt. Rückläufer aus dem eingelesenen Kontoauszug übernimmt **Rückläufer aus dem Kontoauszug**; unter [Kassenbuch › Kontoumsätze](kassenbuch.md#kontoumsätze) führt das rote Pfeilsymbol **Als Rücklastschrift übernehmen** in der Zeile eines solchen Umsatzes direkt dorthin, mit genau diesem Umsatz vorgewählt.
   Ist die Rückbuchung der Bank als Kontoumsatz zugeordnet, öffnet **Rückbuchung** in der Zeile der Rücklastschrift diesen Umsatz.
   Die Zahler schreibt man in der Arbeitsliste **Rücklastschriften klären** an. Sie öffnet sich oben auf der Lastschriftseite mit dem Knopf **Rücklastschriften klären** (die Zahl daneben nennt die offenen Fälle; ohne offene Fälle fehlt der Knopf) oder über die gleichnamige Kachel der Startseite. Wie in der Laufansicht öffnet der Name den Zahler rechts in der Seitenleiste, und **Rückbuchung** zeigt den Kontoumsatz, mit dem die Bank den Betrag zurückgebucht hat (sobald er erfasst ist). Zum Anschreiben: Zeilen markieren, **Anschreiben …**, Vorlage für E-Mail und Brief wählen (Vorlage „Mitteilung zur Rücklastschrift“; mit **Testmail an mich** vorher ansehen). Je Zahler entsteht ein Schreiben, das den Grund der Bank, die offenen Beträge und eine weiterbelastete Gebühr nennt und je nach Grund weiterhilft:
   - **Konto ungültig** (IBAN fehlerhaft, Konto erloschen oder gesperrt, keine Lastschrift erlaubt): Bitte um die neue Bankverbindung, mit Link ins Mitgliederportal, wenn dort „Bankverbindung ändern“ an ist; sonst Überweisung.
   - **Widerspruch** (auch „ohne Grund“ und „kein Mandat“): Bitte um Überweisung.
   - **Anderer Grund**, etwa fehlende Deckung, **und das Mandat ist aktiv**: Ankündigung, dass der nächste Lauf erneut einzieht.
   - **Anderer Grund bei gesperrtem Mandat**: Bitte um Überweisung.

   Meldet die Bank „verstorben“, schreibt Fundus nicht; das klärt man von Hand. Die Schreiben warten im [Ausgang](post-und-dokumente.md#ausgang). Zugleich setzt Fundus eine **Mahnsperre** (Vereinsparameter „Mahnsperre nach Mitteilung zur Rücklastschrift“, Vorgabe 14 Tage), damit nicht gleich danach eine Zahlungserinnerung kommt. Die Spalte **Angeschrieben** zeigt den Tag, solange das Schreiben noch wartet mit „im Ausgang“. Wer schon angeschrieben ist, bleibt beim nächsten Mal aus; wird das Schreiben im Ausgang verworfen, lässt sich der Zahler erneut anschreiben.
9. Nach Ablauf der Widerspruchsfrist den Lauf **abschließen**. Ein abgeschlossener Lauf ist unveränderlich.

Ohne Gläubiger-Identifikationsnummer des Vereins (Verwaltung › Einrichtung) kann Fundus keine Datei erzeugen und weist oben darauf hin.

Die Datei enthält je Art einen Sammelauftrag: Erstlastschriften (FRST) und Folgelastschriften (RCUR). Die Bank schreibt dann meist zwei Sammelgutschriften gut. Verlangt oder empfiehlt die Bank, alles als Folgelastschrift einzureichen, schaltet man in der Einrichtung den Vereinsparameter **Alle Lastschriften als Folgelastschrift (RCUR)** ein. Dann gibt es einen Sammelauftrag und eine Sammelgutschrift.

Hat man im Online-Banking einen Einzug von Hand ergänzt, der nicht aus Fundus kommt (etwa ein neues Mitglied, das nach dem Lauf dazukam), ist die Sammelgutschrift um diesen Betrag höher. **Sammelgutschrift zuordnen** bietet sie trotzdem an, mit dem Hinweis „Mehrbetrag …, bleibt offener Eingang“. Man wählt sie zusammen mit den übrigen Gutschriften des Laufs. Den Mehrbetrag ordnet man danach unter **Zahlungseingänge** der passenden Forderung zu.

### Alle Läufe

**Alle Läufe** oben auf der Lastschriftseite öffnet eine Übersicht aller Lastschriftläufe: Einzugstag, Stand, Anzahl der Lastschriften, Summe und Rücklastschriften. Oben wählt man das **Jahr** und den **Stand**. Ein Klick auf eine Zeile öffnet den Lauf. Lastschriften, die beim Erzeugen der Datei herausgefallen sind, zählen nicht mit. Hierhin führen auch die Lastschrift-Zahlen der [Statistik](berichte.md#von-der-zahl-zur-liste).

<img src="bilder/beitraege-lastschriftlaeufe.png" alt="Übersicht aller Lastschriftläufe mit Stand, Anzahl, Summe und Rücklastschriften">

## Forderungen

**Alle Forderungen** oben unter **Mahnungen** und **Zahlungseingänge** öffnet die Liste **Forderungen**. Sie zeigt alle Forderungen des Vereins, gleich ob aus einem Beitragslauf, einer Beitragskorrektur, einer Rechnung oder einer weiterbelasteten Gebühr: Schuldner, wofür, wodurch entstanden, fällig am, Betrag, gezahlt, gutgeschrieben, ausgebucht, offen, Stand und Zahlweise. Voreingestellt ist der Filter **Stand: offen**. Weitere Filter: **Fällig im Jahr**, **Bewegung** (mit Zahlung, Gutschrift oder Ausbuchung) und **Entstanden durch**. Hierhin führen die Beitragszahlen der [Statistik](berichte.md#von-der-zahl-zur-liste).

<img src="bilder/beitraege-forderungen.png" alt="Liste der offenen Forderungen mit gezahltem, gutgeschriebenem und offenem Betrag">

Die Liste ist zum Nachsehen da. Geändert, gutgeschrieben oder ausgebucht wird am Partner im Reiter „Beiträge“; ein Klick auf den Namen öffnet ihn in der Seitenleiste. Sichtbar ist die Liste mit den Rechten „Mitglieder sehen“ und „Finanzen in Summen“.

## Zahlungseingänge

Für Überweisungen sucht Fundus in den Kontoumsätzen nach Zahlungen, die zu einer offenen Forderung passen (Name, Betrag, Mitgliedsnummer im Verwendungszweck), und zeigt sie unter **Zahlungseingänge** als Vorschlag. Mit einem Klick wird der Eingang der Forderung zugeordnet. Dasselbe geht im Kassenbuch im Fenster der Buchung mit **Beitrag zuordnen** unter dem Eingang. Eingänge ohne passende Forderung, etwa Spenden, stehen unter „Alle Eingänge“. Ist die Buchung eines Eingangs schon festgeschrieben, schlägt Fundus keine Forderung mehr vor: Was bis dahin nicht zugeordnet ist, ist meist keine Beitragszahlung. Der Eingang steht dann nur unter „Alle Eingänge“ mit „festgeschrieben, nur von Hand“; **Zuordnen** geht dort weiter, ebenso im Fenster der Buchung und am Mitgliedskonto, denn die Zuordnung ändert die Buchung nicht. Kennt man das Mitglied schon, geht es auch von dort aus: **Zahlung zuordnen …** an der offenen Forderung im [Mitgliedskonto](mitglieder.md#mitgliedskonto). Wurde eine Zuordnung wieder aufgehoben, steht unter dem nicht zugeordneten Betrag „1 Zuordnung aufgehoben“; das **i** nennt Forderung, Betrag, wer aufgehoben hat, wann und warum.

## Mahnungen

Die Liste **Mahnungen** zeigt überfällige Forderungen mit dem Schuldner und der nächsten Mahnstufe (Zahlungserinnerung, Mahnung, …). Die Stufen und ihre Abstände stellt der Verein unter [Mahnstufen](#mahnstufen) ein.

<img src="bilder/beitraege-mahnungen.png" alt="Mahnliste mit vier Zahlungserinnerungen">

- **Mahnungen erzeugen** erstellt die Nachrichten der markierten Zeilen per E-Mail oder Brief aus den Vorlagen. Sie warten im [Ausgang](post-und-dokumente.md#ausgang), lassen sich dort einzeln bearbeiten und zählen erst nach der Freigabe als gemahnt. Wird eine verworfen, ist die Forderung wieder fällig.
- **Ohne Nachricht vermerken**, wenn man zum Beispiel angerufen hat.
- **Mahnsperre** setzt das Mahnen für einen Schuldner bis zu einem Tag aus.
- Nach der letzten Stufe kommt der Fall zum Vorstand. **Ausbuchen** einer Forderung braucht eine Freigabe, sofern der Verein sie eingeschaltet hat und kein Beschluss vorliegt. Vorher lässt sich eine einzelne Forderung im Mitgliedskonto der [Partneransicht](mitglieder.md#beiträge-und-bank) ausbuchen, etwa bei einem Härtefall.

Lastschriften, die noch nicht zurückgekommen sind, warten auf den nächsten Lauf und erscheinen nicht in der Mahnliste.

## Mahnstufen

Unter **Beiträge & Lastschrift › Mahnstufen** (Menü „Einstellungen“) steht die Regelliste des Mahnwesens, wie sie heute gilt: Nummer, Bezeichnung, Abstand in Tagen und seit wann die Stufe so gilt. Die erste Stufe wird so viele Tage nach der Fälligkeit vorgeschlagen, jede weitere so viele Tage nach der vorigen Mahnung. Nach der letzten Stufe geht der Fall an den Vorstand. Fundus bringt eine Zahlungserinnerung und eine 1. Mahnung mit je 14 Tagen mit.

<img src="bilder/beitraege-mahnstufen.png" alt="Liste der Mahnstufen mit Abstand in Tagen">

- **Mahnstufe anlegen** fügt eine Stufe ab einem Tag hinzu. Jede Nummer gibt es zu einem Tag nur einmal.
- **Ändern ab …** ändert Bezeichnung, Nummer oder Abstand ab einem Tag; bis zum Vortag gilt der alte Stand weiter.
- **Beenden …** lässt eine Stufe nach einem Tag auslaufen. Gelöscht wird eine Stufe nie, weil schon verschickte Mahnungen auf sie verweisen.

Jede Änderung braucht eine Grundlage, etwa den Vorstandsbeschluss. Sehen darf die Liste, wer Mitglieder sieht; ändern darf sie, wer Vereinsparameter ändern darf.

## Rechnungen

Für Sponsoring, Anzeigen oder Standgebühren stellt der Verein Rechnungen unter **Beiträge & Lastschrift › Rechnungen**. Zuerst unter **Einstellungen › Leistungsarten** anlegen, was berechnet wird, und im Vereinsparameter „Umsatzsteuerlicher Status“ Kleinunternehmer oder regelbesteuert wählen; vorher bleibt das Stellen gesperrt. **Rechnung stellen** nimmt Empfänger, Leistungszeitraum und Positionen (netto). Einen neuen Empfänger legt das **+** neben dem Feld gleich an ([Partner direkt im Dialog anlegen](mitglieder.md#partner-direkt-im-dialog-anlegen)). Es entstehen ein PDF mit GiroCode und eingebetteten Rechnungsdaten (ZUGFeRD, EN 16931), dieselben Daten als XML und eine Forderung, die im Zahlungsabgleich wie ein Beitrag erscheint. Mit Leitweg-ID sind XML und PDF eine XRechnung. Verschickt wird die Datei über **Mail** beim Partner als Anhang. **PDF** und **XML** in der Liste öffnen die Rechnung im Fenster über der Liste; die XML zeigt sich dort lesbar mit Positionen und Summen. Die Spalte **Stand** nennt bei einer bezahlten Rechnung den Tag der Zahlung; **Zahlung** öffnet ihre Buchung. Bei einer offenen Rechnung führt **Zahlung suchen** zu den Zahlungseingängen, eingeschränkt auf den Empfänger.

Wiederkehrendes steht unter **Einstellungen › Leistungsvereinbarungen** (beim **Beenden** den letzten Tag eintragen, an dem die Vereinbarung noch gilt); der **Rechnungslauf** stellt daraus alle Rechnungen des Geschäftsjahrs. Eine falsche Rechnung wird **storniert**: Es entsteht eine Stornorechnung, die Nummernfolge bleibt lückenlos. Ist schon Geld eingegangen, zuerst die Zahlung aufheben.

## GiroCode auf Briefen

Der Vereinsparameter „GiroCode für Selbstzahler (Brief und E-Mail)“ setzt unten links auf den Brief einen QR-Code mit dem offenen Beitrag: „beitragsinformation“ nur dort, „pflichtschreiben“ auf allen Pflichtschreiben, etwa der Einladung zur Versammlung (Vorgabe „aus“). Ihn bekommt nur, wer einen offenen Beitrag selbst überweist. In der E-Mail steht er unter dem Text (siehe unten).

Die mitgelieferte Vorlage nennt das Vereinskonto im Text. Dazu trägt jede Mahnung, per Brief und per E-Mail, einen QR-Code (GiroCode), der Betrag, Konto und Verwendungszweck in der Banking-App ausfüllt; abschalten lässt er sich mit dem Vereinsparameter „GiroCode auf Mahnungen (Brief und E-Mail)“. Fehlt das Konto in einer eigenen Mahnvorlage, steht **Vereinskonto fehlt im Text** an der Vorlage und im Dialog beim Erzeugen. Dann den Platzhalter `{{konto_verein}}` ergänzen.

In der **E-Mail** steht derselbe Code unter dem Text, als eingebettetes Bild (nichts wird nachgeladen). Daneben stehen Empfänger, IBAN, Betrag und Verwendungszweck als Text, weil man einen Code auf dem eigenen Bildschirm am Handy nicht scannen kann. Die Vorschau einer Vorlage zeigt einen Mustercode mit ungültiger IBAN.

Der Code setzt ans Ende des Verwendungszwecks „via QR“. Daran zählt die [Statistik](berichte.md#statistik), wie viele Zahlungen über den Code kamen. Die Zuordnung zum Mitglied läuft wie bisher über die Mitgliedsnummer.

## Rücklastschriftgebühr weiterbelasten

Mit dem Vereinsparameter „Rücklastschriftgebühr weiterbelasten“ (nur, wenn Satzung oder Beitragsordnung es vorsehen) fragt das Erfassen einer Rücklastschrift nach der Gebühr der Bank. Sie wird eine eigene Forderung zur Überweisung, fällig 14 Tage nach der Rückgabe. Nennt der Kontoauszug die Gebühr, oder ist die Rückbuchung höher als der Einzug, schlägt Fundus den Betrag vor; die Kasse bestätigt oder ändert ihn. Beim Übernehmen aus dem Kontoauszug gilt der Schalter „Genannte Gebühren der Bank weiterbelasten“ für alle gewählten Rückläufer. Bucht die Bank die Gebühr als eigenen Umsatz, trägt die Kasse sie selbst ein. Im Kassenbuch legt „Umsatz buchen“ die Rückbuchung gleich in zwei Zeilen an, Beitrag und Bankgebühr ([Kassenbuch › Kontoumsätze](kassenbuch.md#kontoumsätze)).

## Guthaben zurückzahlen

Freigegebene Auslagen und Rückzahlungen gehen als Überweisungsdatei ans Online-Banking. **Erzeugte Dateien** zeigt die letzten Dateien mit Anzahl, Summe, wer sie wann erzeugt und, falls verworfen, wer sie wann und warum verworfen hat.

**Zahlungseingänge › Guthaben zurückzahlen**: Die Kasse beantragt die Rückzahlung mit Kontoinhaber (wie bei der Bank geführt) und IBAN. Schon der Antrag bindet den Betrag. Eine zweite Person mit „Auslagen freigeben“ gibt frei oder lehnt ab. Danach überweist die Kasse und verknüpft mit **Überwiesen …** den Kontoumsatz; meldete die Bank einen abweichenden Namen, wird das festgehalten. Ist die Person verstorben, geht die Rückzahlung nur **an Erben** und nur mit Erbschein oder Vollmacht als Dokument.

<img src="bilder/beitraege-guthaben-zurueckzahlen.png" alt="Seite Guthaben zurückzahlen">

---

[← 2. Mitglieder](mitglieder.md) · [Weiter: 4. Kassenbuch →](kassenbuch.md)
