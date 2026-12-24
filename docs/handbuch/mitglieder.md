[Handbuch](README.md) › 2. Mitglieder

# 2. Mitglieder

Im Bereich **Mitglieder** pflegt man alle Personen und Organisationen, mit denen der Verein zu tun hat, und ihre Mitgliedschaften.

Zwei Begriffe gehören zusammen:

- **Partner** ist jede Person, Familie oder Organisation, die Fundus kennt: Mitglieder, ehemalige Mitglieder, Spender, Antragsteller, die Schule, Lieferanten.
- **Mitgliedschaft** ist das, was einen Partner zum Mitglied macht: Mitgliedsart, Eintritt, Status, Austritt. Ein Partner kann mehrere Mitgliedschaften nacheinander haben, etwa bei einem Wiedereintritt.

## Mitgliederliste

**Mitglieder › Mitglieder** zeigt alle laufenden Mitgliedschaften zum Stichtag mit Nummer, Status, Mitgliedsart, Eintritt, Austritt und Kontaktdaten. Der Filter „Status: laufend“ ist voreingestellt; wer auch Ausgetretene sehen will, nimmt ihn heraus oder wählt „beendet“.

<img src="bilder/mitglieder-liste.png" alt="Mitgliederliste mit 25 laufenden Mitgliedschaften">

Die Statuswerte:

| Status | Bedeutung |
|---|---|
| beantragt | Aufnahmeantrag liegt vor, noch nicht angenommen |
| aktiv | Mitglied |
| aktiv/gekündigt | Mitglied, die Kündigung ist erfasst und der Austritt steht fest (orange) |
| ruhend | Mitglied, aber vorübergehend ruhend (z. B. Elternzeit, Auslandsjahr) |
| ruhend/gekündigt | ruhendes Mitglied mit erfasster Kündigung (orange) |
| beendet | ausgetreten, gestrichen, verstorben oder Antrag abgelehnt |

Ist eine Kündigung erfasst, steht das Austrittsdatum schon in der Spalte „Austritt“, auch wenn es in der Zukunft liegt. Bis dahin bleibt das Mitglied Mitglied: Es zahlt Beitrag, hat Stimmrecht und bekommt Einladungen. Der Status zeigt dann **aktiv/gekündigt** in Orange statt grün „aktiv“, in der Liste und in der Kopfzeile der Partneransicht. Im Spaltenfilter „Status“ sind „aktiv“ und „aktiv/gekündigt“ zwei Häkchen: Nur „aktiv/gekündigt“ zeigt alle, die gekündigt haben; „aktiv“ allein zeigt nur die ohne Kündigung. Gespeicherte Filter, Gruppen und Aussendungen mit „aktiv“ oder „laufend“ erfassen weiter alle Aktiven, auch die gekündigten. Die Zeile über der Tabelle nennt die Kündigungsregel aus der Satzung, beim Beispielverein „ohne Frist zum Ende des Geschäftsjahres“.

Ist das [Mitgliederportal](portal.md) eingeschaltet, zeigt die Spalte **Portal**, ob das Mitglied am Stichtag einen Zugang hat: *Zugang* (grün), *gesperrt* (rot) oder *kein Zugang* (grau). Ein reines Administrationskonto zählt nicht, weil man sich damit nicht im Portal anmeldet. Über den Trichter im Spaltenkopf oder den Filter „Portal“ findet man zum Beispiel alle ohne Zugang, etwa für eine Aussendung mit der Einladung ins Portal. Der Filter lässt sich wie die anderen speichern. Wann sich jemand zuletzt angemeldet hat, zeigt Fundus bewusst nicht: Das Anmeldeprotokoll dient nur dazu, Missbrauch zu erkennen.

### Weitere Spalten: alle Stammdaten

Über die Spaltenauswahl (Symbol mit den Spalten rechts über der Tabelle) lässt sich jedes Stammdatenfeld als Spalte einblenden, zum Beispiel **Briefanrede (abweichend)**, Titel, Geburtsdatum, Hausnummer, Adresszusatz, Land, weitere E-Mail-Adressen und Telefonnummern, Kündigungseingang, Jahresbeitrag, Zahlweise, Grund der Befreiung, Mahnsperre, Gruppen, jede Einwilligung und jedes freie Merkmal. Die Spalten sind zunächst ausgeblendet, damit die Liste auf 1280 px passt. Jede Spalte zeigt den Wert zum Stichtag, lässt sich sortieren und hat im Spaltenkopf einen Trichter: Text enthält …, „leer“, Datum von–bis, Geburtsjahrgang. So findet man etwa alle mit eigener Briefanrede oder alle ohne. Der Export bietet dieselben Spalten an. Geburtsdatum und Alter sieht nur, wer das Recht **Geburtsdatum und Alter von Personen sehen** hat; die Kassenprüfung hat es in der Vorgabe nicht.

Bankdaten (Kontoinhaber, BIC, Mandatsreferenz, Stand und Datum des Mandats) sieht nur, wer das Recht „Bankdaten sehen“ hat. Die IBAN erscheint nur gekürzt („DE89 … 3000“) und kommt nie in einen Export.

Neben den Trichtern gibt es Filter über der Tabelle, die genauso zählen wie die [Statistik](berichte.md#von-der-zahl-zur-liste): **Ende wirksam** (erster Tag ohne Mitgliedschaft von–bis, wahlweise mit **Grund** wie Kündigung, Tod oder Zusammenführung), **Alter** von–bis zum Stichtag, **Jahresbeitrag** von–bis und **Wohnort**. „Ende wirksam“ unterscheidet sich von „Austritt ab Jahr“: Ein Austritt zum 31.12.2025 hat den letzten Tag 2025, wirkt aber ab 01.01.2026 und zählt darum in der Statistik 2026.

**Filter speichern** nimmt die Trichter auf diese Felder mit. Damit rechnen auch Aussendungen und regelbasierte Gruppen, etwa „alle mit Einwilligung Newsletter und ohne Briefanrede“. Ausgenommen sind Bankdaten und freie Merkmale mit eigener Sichtbarkeit: Sie filtern in der Liste, kommen aber nicht in gespeicherte Filter, weil sonst jeder mit Zugriff auf die Aussendung indirekt nach ihnen suchen könnte.

Klick auf eine Zeile öffnet die [Partneransicht](#partneransicht).

## Mehrere Mitglieder auf einmal ändern

Markierte Mitglieder ändert **Markierte ändern …**: Mitgliedsart wechseln, Jahresbeitrag ändern, in eine Gruppe aufnehmen oder austragen, ein Merkmal setzen, jeweils ab einem Tag. Zuerst zeigt eine Vorschau je Mitglied den alten und den neuen Wert und was nicht geht (befreit, schon so, Mitgliedsart hier nicht erlaubt). **Ausführen** ändert genau diese Zeilen. Hat sich ein Wert seit der Vorschau geändert, bleibt die Zeile unverändert und wird gemeldet. Auswahl, Stichtag und Trefferzahl stehen fest am Vorgang.

<img src="bilder/mitglieder-massenaenderung.png" alt="Dialog Markierte ändern">

## Neues Mitglied aufnehmen

**Neues Mitglied** öffnet eine Maske, in der man alles in einem Zug erfasst: Person, Anschrift, Mitgliedschaft, Beitrag und, bei Lastschrift, Konto und SEPA-Mandat.

<img src="bilder/mitglieder-aufnahme.png" alt="Dialog „Neues Mitglied aufnehmen“">

So geht man vor:

1. Name und Kontaktdaten eintragen. Fundus prüft beim Tippen, ob es schon einen ähnlichen Partner gibt, und bietet ihn an. So entstehen keine Dubletten. Das Geburtsdatum ist Pflicht, solange ein Mindestalter gilt (Vorgabe 18 Jahre; [Einrichtung](einrichtung-und-verwaltung.md#einrichtung-vereinsparameter), 0 = keines). Wer am Aufnahmetag jünger ist, wird nicht aufgenommen.
2. Die Anschrift prüft Fundus gegen das Adressverzeichnis, wenn die Adressprüfung eingeschaltet ist, und schlägt die richtige Schreibweise vor.
3. **Aufnahme ab**, Mitgliedsart, Jahresbeitrag, Rhythmus und Zahlweise wählen. Der Mindestbeitrag steht als Hinweis im Feld.
4. Bei **Lastschrift** IBAN, Kontoinhaber und das Datum des Mandats eintragen. Dafür braucht man das Recht „Bankverbindung eines Mitglieds ändern“; fehlt es, trägt die Kasse das Konto später nach.
5. **Erst als Antrag erfassen** anhaken, wenn noch jemand zustimmen muss. Dann steht die Mitgliedschaft auf „beantragt“ und erscheint auf der Startseite unter „Aufnahmeanträge“.
6. **Aufnehmen**. Fundus vergibt die Mitgliedsnummer und, wenn angehakt, legt die Begrüßung in den [Ausgang](post-und-dokumente.md#ausgang). Nach der Freigabe geht sie hinaus. Mit Lastschrift ist es die „Begrüßung mit Mandatsbestätigung“ (zugleich Vorabankündigung für alle künftigen Einzüge), bei Überweisung oder beitragsfreier Mitgliedsart die einfache „Begrüßung“. Ob das Häkchen erscheint und ob es gesetzt ist, stellt der Verein unter [Automatische Nachrichten](post-und-dokumente.md#automatische-nachrichten) ein; steht die Begrüßung dort auf „automatisch“, entsteht sie immer, und der Dialog sagt das statt eines Häkchens.

Aufnahmeanträge aus dem öffentlichen Formular (siehe [Kapitel 12](portal.md#mitgliedsantrag)) landen unter **Post & Dokumente › Eingang › Formulare** und werden von dort übernommen.

Kommt die Beitrittserklärung auf Papier, legt man den Scan als Dokument ab und nimmt von dort auf: **Post & Dokumente › Eingang › Ansehen** (als Beitrittserklärung einordnen) oder ⋮ › **Als Mitglied aufnehmen** öffnet dieselbe Maske, auf Wunsch schon ausgefüllt von einem Sprachmodell auf dem eigenen Server ([KI-Vorbelegung](post-und-dokumente.md#beitrittserklärung-als-mitglied-aufnehmen-ki-vorbelegung)).

## Partner

**Mitglieder › Partner** listet alle Partner, auch Nichtmitglieder. Von hier legt man eine **Person**, eine **Organisation** (Schule, Firma, Verein) oder eine **Familie** an.

<img src="bilder/mitglieder-partner.png" alt="Partnerliste mit Personen und Organisationen">

Auch hier lassen sich alle Stammdaten des Partners als Spalten einblenden, filtern und exportieren (siehe [Weitere Spalten](#weitere-spalten-alle-stammdaten)); die Felder der Mitgliedschaft gibt es nur in der Mitgliederliste. Die Spalte **Rollen** ist gleich eingeblendet (siehe [Partnerrollen](#partnerrollen)).

### Partner aus einem Dialog ansehen

Steht in einem Dialog ein Partner im Feld, öffnet **Ansehen ↗** rechts über dem Feld seine Partneransicht im **Seitenpanel** über dem Dialog. Der Dialog bleibt offen, Eingaben bleiben erhalten; **×** oder Esc schließt das Panel wieder, **Ganze Ansicht öffnen** wechselt ganz zur Partneransicht. Genauso führt der Name des Empfängers in den Schreib-Dialogen dorthin.

### Partner direkt im Dialog anlegen

Fehlt eine Person, während man gerade eine Spende erfasst, eine Mail zuordnet oder einen Helfer einträgt, muss man den Dialog nicht abbrechen. Das **+** neben dem Suchfeld öffnet das kleine Fenster **Partner anlegen**: Person (Anrede, Vor- und Nachname) oder Organisation, E-Mail-Adresse und auf Wunsch die Anschrift. Die Anschrift hat dieselben Felder und dieselbe Adresssuche wie in der Partneransicht: Straße eintippen, Vorschlag wählen, und Hausnummer, PLZ und Ort sind gefüllt. Wer eine Anschrift angibt, muss den Ort angeben. Nach **Anlegen** kehrt man in den Dialog zurück, und der neue Partner steht schon im Feld. Telefon, Geburtsdatum oder ein Konto trägt man später in der [Partneransicht](#partneransicht) nach.

Fundus füllt vor, was es aus dem Zusammenhang weiß:

- **Mail zuordnen:** Name und Adresse des Absenders.
- **Geldspende erfassen:** der Kontoinhaber aus dem Kontoumsatz hinter der gewählten Einnahme. „MUSTER, ANNA“ aus dem Kontoauszug wird zu Vorname „Anna“, Nachname „Muster“.
- **Rechnung stellen:** „Organisation“ ist vorgewählt.

Ab drei Buchstaben im Nachnamen (bei Organisationen im Namen) zeigt das Fenster ähnliche Partner, wie bei der [Aufnahme](#neues-mitglied-aufnehmen). **Diesen nehmen** übernimmt den vorhandenen Partner ins Feld, statt einen zweiten anzulegen. **ansehen ↗** öffnet ihn in einem neuen Tab.

<img src="bilder/partner-anlegen.png" alt="Fenster „Partner anlegen“ über dem Dialog „Dauerspende anlegen“: Person Sabine Hoffmann, darunter der Hinweis auf den schon vorhandenen Partner mit dem Knopf „Diesen nehmen“">

Das **+** gibt es bei Geld- und Sachspende, Dauerspende, Sammelbestätigung, Mail zuordnen, Helfer eintragen und Rechnung stellen. Anlegen darf, wer den umgebenden Dialog nutzen darf, also etwa die Kasse beim Erfassen einer Spende. Ohne dieses Recht ist das **+** ausgegraut. **Antrag erfassen** hat dafür schon die Wahl „neue Person“ bzw. „neue Organisation“.

## Partneransicht

Die Partneransicht zeigt alles zu einem Partner. Der erste Reiter **Übersicht** fasst in einer Tabelle zusammen, was am Stichtag gilt: Person (Name, Geburtsdatum, Anschriften, E-Mail, Telefon, Versand, Portal, Merkmale, Gruppen, Notizen), jede Mitgliedschaft (Status, Mitgliedsart, Merkmale der Mitgliedschaft) Beitrag & Bank (Beitragsvereinbarung, Bankverbindung, SEPA-Mandat) und, mit dem Recht dazu, die Spenden. Grau hinterlegte Gruppenzeilen trennen die Teile und tragen die Knöpfe zum Hinzufügen und die Schritte der Mitgliedschaft. Darunter steht das Mitgliedskonto. „Portal“ nennt bei eingeschaltetem Portal *Zugang seit* dem Tag, an dem das Konto der Person zugeordnet wurde, *gesperrt* oder *kein Zugang*; Organisationen haben keinen.

<img src="bilder/mitglieder-partneransicht.png" alt="Partneransicht von Sabine Hoffmann, Reiter Übersicht mit den Gruppen Person, Mitgliedschaft und Beitrag & Bank">

Kommt man aus der Mitglieder- oder Partnerliste, stehen neben dem Namen **‹** und **›**: Sie zeigen den vorigen bzw. nächsten Eintrag der Liste, mit ihren Filtern und ihrer Sortierung; die Pfeiltasten **←** und **→** tun dasselbe (siehe [Grundlagen › Tastatur](grundlagen.md#tastatur)).

| Reiter | Inhalt |
|---|---|
| Übersicht | Person, Mitgliedschaften mit ihren Schritten (Kündigung usw.), Beitrag & Bank, darunter das Mitgliedskonto (Bankdaten nur mit dem Recht „Bankdaten sehen“) |
| Kommunikation | Einwilligungen, bevorzugter Weg für Post, Korrespondenz (gesendete und eingegangene Mails, Briefe) |
| Dokumente | abgelegte Dokumente zum Partner |
| Änderungen | wer wann was an diesem Partner geändert hat (nur mit dem Recht „Protokoll sehen“) |

Wer das Recht **Protokoll sehen** hat (Vorsitz, Kasse, Kassenprüfung, Mitgliederverwaltung, Datenschutz), sieht den Reiter **Änderungen** und an jedem Wert der Person ein (i). Beides fehlt ohne das Recht.

**Zuletzt geändert von …:** Das (i) neben einem Zeitraum nennt, was zuletzt mit diesem Wert geschah, wer es war und wann, etwa „Anschrift eingetragen ab 01.07.2026, von Erika Muster am 30.06.2026 14:12“ oder „Anschrift beendet zum 30.06.2026, …“. Lief es nicht über die Verwaltung, steht der Weg dahinter (Import, Portal, Hintergrundauftrag).

<img src="bilder/mitglieder-partneransicht-aenderungen.png" alt="Reiter Änderungen von Anna Weber-Schmidt: Wann, Wer, Was, Geändert, Grund">

Der Reiter **Änderungen** listet alles, was zu diesem Partner protokolliert wurde, neueste zuerst: Stammdaten samt Anschrift, E-Mail und Telefon, Mitgliedschaft, Gruppen, Merkmale, Ämter, Beitragsvereinbarung, Bankverbindung und Mandat, dazu Forderungen mit Zahlungen, Rücklastschriften und Ausbuchungen, Mahnungen und Mahnsperren, Spenden, Dauerspenden, Zuwendungsbestätigungen, Guthaben und Verarbeitungssperren.

Jede Zeile ist ein fachlicher Schritt. *Was* sagt, was mit der Sache geschah, mit dem Tag, ab dem es gilt: „SEPA-Mandat angelegt ab 01.03.2025“, „SEPA-Mandat gesperrt ab 04.12.2026“, „Anschrift geändert ab 01.07.2026“, „Mitgliedsart beendet zum 31.12.2025“, „Spende storniert“. Darunter steht klein der Vorgang, in dem es geschah, etwa „Rücklastschrift erfassen“ oder „Kündigung erfassen“. *Geändert* nennt die Felder: beim Anlegen alle ausgefüllten, beim Ändern nur die geänderten mit altem und neuem Wert. Statt interner Nummern stehen Name, Mandatsreferenz, Mitgliedsnummer oder Kontoinhaber da, Beträge in Euro und Auswahlwerte so, wie sie in den Masken heißen. *Grund* zeigt die Begründung und, wenn es kein gewöhnliches Erfassen war, die Art (etwa *Korrektur*, *Import*, *Zusammenführung*) oder den Weg (etwa *Portal*). Wird die Grenze von 100 Einträgen erreicht, steht darunter ein Hinweis; **Ganzes Änderungsprotokoll** öffnet die [eigene Seite](einrichtung-und-verwaltung.md#änderungsprotokoll) mit Filtern. Kennwörter und Schlüssel erscheinen nie. Die IBAN steht gekürzt da („DE89 … 3000“) und nur für alle mit dem Recht **Bankdaten sehen**; sonst steht „(nicht angezeigt)“.

Oben rechts stehen **Mail** und **Brief** für eine Nachricht an diesen Partner; unter **Weitere** Dokument ablegen, Wiedervorlage und Zusammenführen.

### Versand: Grundweg und Abweichungen

Die Zeile **Versand** in der Übersicht sagt kurz, wie die Person Post bekommt. Fett steht der **Grundweg**, auf dem die meisten Schreiben gehen, etwa „E-Mail an anna@example.org“ (gibt es keine Abweichung, folgt „für alle Zwecke“). Darunter stehen nur die **Abweichungen**, zusammengefasst je Weg und Grund: „abweichend: Brief an … für Zuwendungsbestätigung (Zweck geht von sich aus per Brief)“ oder „… für Einladung zur Mitgliederversammlung (Vorgabe der Person)“. Was zu klären ist, etwa ein Rückfall auf Brief, weil die E-Mail-Adresse nicht zustellbar ist, steht als „zu klären:“ zuerst und orange. Die Knöpfe **Alles per Brief** und **Alles per E-Mail** setzen die allgemeine Vorgabe der Person ab einem Tag; Zwecke, die diesen Weg nicht zulassen, und Vorgaben für einzelne Zwecke bleiben, wie sie sind. Einzelne Zwecke stellt man im Reiter **Kommunikation** ein.

Dort steht oben dieselbe Zusammenfassung. Die Tabelle mit dem Weg jedes Zwecks klappt mit **Alle … Zwecke zeigen** auf. Einwilligungen, die nie erteilt wurden, stehen in einer Zeile statt einzeln.

### Korrespondenz

<img src="bilder/mitglieder-korrespondenz.png" alt="Reiter Kommunikation von Elif Demir mit der Korrespondenz: zwei gesendete Mails, eine Antwort und ein Rückläufer">

Im Reiter **Kommunikation** steht unten rechts die **Korrespondenz** mit dieser Person, neueste zuerst: was Fundus geschickt hat (↗) und was aus dem Vereinspostfach gekommen ist (↙), auch Rückläufer zu ihren Mails. Rot markiert sind Mails, die nicht angekommen sind. Das Auge am Zeilenende öffnet den Eintrag.

<img src="bilder/mitglieder-korrespondenz-nachricht.png" alt="Dialog der gesendeten Mail „Ihre Zuwendungsbestätigung“ mit Zustellung versendet und unzustellbar und dem Knopf Rückläufer ansehen">

Bei einer **gesendeten Nachricht** zeigt der Dialog Empfänger, Zweck, wann sie versendet wurde, einen Rückläufer mit Grund, die Anhänge und die Mail genau so, wie sie hinausging. **Rückläufer ansehen** öffnet den Bericht des Mail-Servers. **Als Brief nachsenden …** schickt eine versendete oder zurückgekommene Mail noch einmal als Brief ([Postausgang](post-und-dokumente.md#postausgang)). Bei einem **Brief** steht hier der Text; **Brief als PDF** setzt den Brief genau so, wie er gedruckt wurde. Eine **eingegangene Mail** zeigt Fundus wie unter [Post & Dokumente › Mails ansehen](post-und-dokumente.md#mails-ansehen) beschrieben. Eingegangene Mails sieht nur, wer ihre Dokumentklasse sehen darf. **Systemmails** wie Portal-Zugang, Anmeldelink oder die Bestätigung einer Änderung im Portal stehen ebenfalls hier, mit dem Zusatz „Systemmail“ und dem vollen Text. Anmelde- und Bestätigungslinks darin sind unkenntlich („(Link unkenntlich)“), damit niemand sie aus dem Verlauf heraus benutzen kann.

### Ändern, korrigieren, beenden

Die Übersicht hat eine Zeile je Merkmal (Name, Geburtsdatum, Anschrift, E-Mail, Telefon, Status, Beitrag, Bankverbindung …) mit dem Wert, seinem Zeitraum („ab 01.09.2017“, „gilt“) und den Knöpfen an der Zeile. Anschrift, E-Mail, Telefon und Notiz fügt man über die Knöpfe in der Gruppenzeile **Person** hinzu. Es gibt drei Arten, einen Wert zu ändern:

- **Ändern ab …**: Der Wert ändert sich ab einem Tag, etwa bei Umzug oder Heirat. Der alte Wert bleibt bis zum Vortag gültig und im Verlauf sichtbar.
- **Korrigieren**: Der Wert war von Anfang an falsch, etwa ein Tippfehler. Fundus ändert ihn für denselben Zeitraum und verlangt eine Begründung.
- **Beenden …**: Der Wert gilt ab einem Tag nicht mehr, etwa eine aufgegebene E-Mail-Adresse.

**Verlauf (2)** am Merkmal klappt die früheren Werte auf; die Zahl nennt, wie viele es sind. Im Beispiel sieht man den Mädchennamen und die alte Anschrift von Anna Weber-Schmidt.

<img src="bilder/mitglieder-partneransicht-verlauf.png" alt="Partneransicht von Anna Weber-Schmidt mit aufgeklapptem Verlauf">

### Beiträge und Bank

Die Gruppe **Beitrag & Bank** der Übersicht zeigt die Beitragsvereinbarung, Bankverbindung und SEPA-Mandat; darunter stehen die Forderungen und Zahlungen auf dem Mitgliedskonto. Am Ende der Beitragszeile stehen **Ändern ab …** (Betrag, Rhythmus, Zahlweise, Mandat oder Befreiung ab einem Tag, derselbe Dialog wie unter [Vereinbarungen & Mandate](beitraege-und-lastschrift.md#vereinbarungen--mandate)) und **Beitragsfrei stellen …**; fehlt die Vereinbarung, steht dort **Vereinbaren**. „Beitragsfrei stellen …“ ist für Härtefälle und Ehrenmitglieder: Grund eintragen, das Datum ist mit dem Beginn des laufenden Beitragsjahres vorbelegt. Ist der Beitrag dieses Jahres schon erhoben, öffnet sich gleich danach **Beitrag … schon erhoben**: *Erstatten* schreibt den offenen Betrag gut (schon Bezahltes wird Guthaben), *Verzicht* lässt es beim erhobenen Beitrag, *Später klären* lässt den Fall unter [Beitrag geändert](beitraege-und-lastschrift.md) stehen; dann bleibt an der Beitragszeile der Knopf **Beitrag … klären**. Dafür braucht es das Recht „Kassenbuch buchen“. Am Ende jeder offenen Forderung im Mitgliedskonto steht **Ausbuchen …** (Recht „Kassenbuch buchen“): mit Grund und wahlweise einem Vorstandsbeschluss, auch vor der letzten Mahnstufe. Ohne Beschluss gibt eine zweite Person die Ausbuchung frei, solange der Verein die Freigabe eingeschaltet hat; bis dahin steht „Ausbuchung wartet auf Freigabe“. Solange ein Lastschriftlauf die Forderung einzieht, fehlt der Knopf.

<img src="bilder/mitglieder-beitragsfrei.png" alt="Dialog Beitragsfrei stellen mit Datum ab Beginn des Beitragsjahres, Grund und Begründung"> **Bankverbindung hinzufügen** und **SEPA-Mandat erfassen** stehen in der Gruppenzeile, die Knöpfe am Mandat (**Kontowechsel ab …**, **Sperren ab …** bzw. **Entsperren ab …**, **Widerruf ab …**, **Widerruf zurücknehmen …**, **Neues Mandat erbitten …**) direkt am Ende der Zeile, wie bei der Bankverbindung. Korrekturen stehen klein im Kleingedruckten hinter dem, was sie ändern: **korrigieren** hinter „erteilt …“ (Erteilungsdatum und -weg), **Bestätigung erzeugen** ebenda, **korrigieren** hinter der Vorabankündigung. Die IBAN steht gekürzt da („DE76 … 1900“); **IBAN zeigen** in der Gruppenzeile zeigt sie ganz. Das steht im Zugriffsprotokoll, nicht schon das Öffnen der Partneransicht. Eine neue Bankverbindung gilt ab einem Tag; ein Kontowechsel beim Mandat wird mit „Kontowechsel ab …“ erfasst, die Mandatsreferenz bleibt dabei gleich. Im Mitgliedskonto steht in der Spalte „Hinweis“ bei einer Forderung mit beantragter, freigegebener oder abgelehnter Ausbuchung oder mit einer aufgehobenen Zahlung „Vermerk“; das **i** nennt Betrag, Grund, Beschluss, wer und wann. Hat das Mandat früher eine andere Referenz gehabt, steht sie als „bisher …“ im Kleingedruckten unter dem Mandat.

Beim SEPA-Mandat gilt:

- **SEPA-Mandat erfassen** legt ein neues Mandat an. Kommt es von einem eingeordneten Papier-Mandat ([Ansehen und einordnen](post-und-dokumente.md#ansehen-und-einordnen)), ist der Dialog vorbelegt und das Mandat verweist auf das Dokument. Mit dem Häkchen **Mandatsbestätigung erzeugen** kommt eine Bestätigung an den Zahler in den [Ausgang](post-und-dokumente.md#ausgang). Später geht das auch mit **Bestätigung erzeugen** im Kleingedruckten am Mandat. Zahlt schon ein Jahresbeitrag über das Mandat, nennt die Bestätigung Betrag und Termin und gilt als Vorabankündigung für alle künftigen Einzüge. Das Häkchen ist ausgegraut, solange die Vorlage „Bestätigung eines SEPA-Mandats“ (Post & Dokumente › Einstellungen › Vorlagen › Mustertexte) oder die Gläubiger-ID fehlt.
- Im Kleingedruckten unter jedem Mandat steht die **Vorabankündigung**: was zuletzt angekündigt ist (Betrag, Termin, Dauer- oder Einzelankündigung, Tag und Weg) und ob sie den nächsten Einzug abdeckt. Grün heißt abgedeckt, orange „muss neu angekündigt werden“ mit Grund, etwa „Betrag geändert“. Der Betrag ist der, den der Beitragslauf einzieht, also der Stand am Beginn des Beitragsjahres oder, je nach Einstellung „Stichtag für den Beitrag“, am Fälligkeitstag. Was angekündigt werden muss, erzeugt der Lastschriftlauf im Schritt „Vorab ankündigen“ selbst; von Hand ist nichts zu tun. Eine Ankündigung, die noch im Ausgang liegt, zählt noch nicht. Hat schon das Altsystem mit dem Mandat eingezogen, steht dort „Dauerankündigung aus dem Altsystem“: Sie gilt mit dem übernommenen Beitrag weiter, bis sich Betrag, Termin oder Konto ändern.
<img src="bilder/mitglieder-mandat-erfassen.png" alt="Dialog SEPA-Mandat erfassen mit dem Häkchen Mandatsbestätigung erzeugen">

<img src="bilder/mitglieder-partneransicht-mandat.png" alt="SEPA-Mandat in der Übersicht der Partneransicht mit Erteilung und Vorabankündigung im Kleingedruckten">

- **Widerruf ab …** und **Kontowechsel ab …** am Mandat haben unten ein Häkchen für eine Nachricht an den Zahler, wenn der Verein das unter [Automatische Nachrichten](post-und-dokumente.md#automatische-nachrichten) eingestellt hat (Vorgabe: Häkchen da, nicht gesetzt). Beim Widerruf ist es die „Bestätigung des Mandatswiderrufs“, beim Kontowechsel die „Mitteilung zum Kontowechsel“ mit dem neuen Konto gekürzt. Läuft schon ein Jahresbeitrag über das Mandat, nennt die Mitteilung zum Kontowechsel auch Betrag und Termin und gilt nach der Freigabe als neue Vorabankündigung. Beide Nachrichten liegen danach im [Ausgang](post-und-dokumente.md#ausgang).
- **Widerruf zurücknehmen …** erscheint bei einem widerrufenen Mandat. Es ist nur für einen **irrtümlich erfassten** Widerruf gedacht, etwa beim falschen Mitglied. Man gibt eine Begründung ein, und das Mandat gilt danach so, als wäre es nie widerrufen worden. Hat der Zahler wirklich widerrufen, braucht es ein neues Mandat. Ist das Mandat inzwischen verfallen oder sind seine Bankdaten gelöscht, lehnt Fundus ab.
- **Neues Mandat erbitten …** steht direkt in der Zeile eines Mandats, das **verfallen** (36 Monate ohne Lastschrift) oder **gesperrt** ist, etwa nach einer Rücklastschrift. Es öffnet den Mail- oder Brief-Dialog mit der Vorlage „Bitte um ein neues SEPA-Mandat“, schon ausgefüllt mit Mandatsreferenz und Grund. Mail, wenn die Person eine E-Mail-Adresse hat, sonst Brief. Ist das Mitgliederportal offen und „Bankverbindung ändern“ dort eingeschaltet, enthält der Text den Link **Hier Mandat erteilen** ins Portal; sonst hängt Fundus die Papiervorlage „SEPA-Lastschriftmandat“ als PDF an. Text und Anhang lassen sich vor dem Speichern ändern; die Nachricht liegt danach im [Ausgang](post-und-dokumente.md#ausgang). Fehlt die Vorlage, übernimmt man sie unter Post & Dokumente › Einstellungen › Vorlagen › Mustertexte. Ein widerrufenes Mandat bekommt den Knopf nicht: Den Widerruf hat der Zahler selbst erklärt.
- **Erteilung korrigieren …** berichtigt ein falsch erfasstes Erteilungsdatum oder den Weg (Papier oder Online-Formular), mit Begründung. Begann das Mandat am alten Tag, beginnt es danach am neuen; liegt der neue Tag vor dem Beginn der Bankverbindung, bleibt es erst ab dem alten Tag aktiv. Bereits eingereichte Lastschriften behalten das alte Datum.
- **Ankündigung korrigieren …** berichtigt Datum und Weg der letzten Vorabankündigung, etwa wenn sie schon auf der Beitrittserklärung stand oder telefonisch statt per Brief ging. Die ursprüngliche Ankündigung bleibt gespeichert; unter dem Mandat steht danach „(korrigiert)“. Liegt die Ankündigung noch im Ausgang, fehlt der Knopf; dann bearbeitet oder verwirft man sie dort.

<img src="bilder/mitglieder-partneransicht-beitraege.png" alt="Übersicht der Partneransicht, Gruppe Beitrag & Bank und Mitgliedskonto">

### Mitgliedskonto

Das Mitgliedskonto unter der Übersicht zeigt jede Forderung mit Fälligkeit, Betrag, Zeitraum, Gutschriften und offenem Betrag. Von hier geht es ohne Suchen weiter:

- Unter jeder Forderung stehen ihre **Zahlungen** (Weg, Tag, Betrag; der Betrag führt zur Buchung im Fenster), **Rücklastschriften** mit Grund und **Mahnungen** mit Stufe und Tag.
- „im Lastschrifteinzug“ führt zum **Lastschriftlauf**, „zahlt …“ zum zahlenden Partner (Seitenleiste), „Ausbuchung auf Beschluss …“ zum **Beschluss**.
- Eine **Mahnsperre** steht mit ihrem Ende über den Forderungen.
- Oben führen Links zu den **Zahlungseingängen**, **Mahnungen** und **Buchungen** dieses Partners; die Listen sind dann auf ihn eingeschränkt ([Nur ein Partner](grundlagen.md#tabellen)).
- **Zahlung zuordnen …** an jeder offenen Forderung (Recht „Kassenbuch buchen“) bietet die passenden offenen Zahlungseingänge der letzten 18 Monate an, gefunden über Mitgliedsnummer, IBAN, Name und Betrag. Ein Klick ordnet zu wie unter [Zahlungseingänge](beitraege-und-lastschrift.md#zahlungseingänge), ohne die Person dort erst zu suchen.

### Spenden in der Partneransicht

Wer das Kassenbuch einzeln sieht, findet in der Übersicht unter Beitrag & Bank die Gruppe **Spenden**: die **Summe je Jahr** (in Klammern die Zahl der Spenden, ohne stornierte), die letzten fünf Spenden mit Art, Zweckbindung und Stand („bestätigt ZB-…“, „nicht bestätigt“, „gedankt“) und die **Zuwendungsbestätigungen** der Person mit Stand (gültig, zu berichtigen, storniert) und PDF. **ältere Spenden** führt zu Spenden › Spenden, eingeschränkt auf diese Person. Der Betrag einer Spende führt zu ihrer Buchung. In der Gruppenzeile stehen drei Knöpfe; ohne das Recht, zu buchen, sind sie ausgegraut:

- **Spende erfassen** erfasst eine Geldspende aus einer Einnahme im Kassenbuch, mit dieser Person als Spender, wie [Spenden › Geldspende erfassen](spenden.md#spenden-erfassen). Hat die Person eine Dauerspende, lässt sich die Rate zuordnen. Sach- und Aufwandsspenden erfasst man weiter unter Spenden.
- **Bestätigung ausstellen** stellt die Sammelbestätigung für ein abgeschlossenes Kalenderjahr aus (vorgeschlagen ist das Vorjahr), wie unter [Zuwendungsbestätigungen](spenden.md#zuwendungsbestätigungen).
- **Danken** legt einen Dank nach der Vorlage „Spendendank“ in den [Ausgang](post-und-dokumente.md#ausgang). Der Knopf erscheint nur, solange einer Spende der Dank noch fehlt; ein Schreiben dankt für alle.

## Kündigung und andere Schritte

In der Gruppenzeile jeder **Mitgliedschaft** stehen die Schritte, die zum Status passen. Die häufigsten (Annehmen, Ablehnen, Wieder aktiv, Kündigung erfassen) stehen direkt da, die übrigen unter **Weitere Schritte**:

| Schritt | Wann |
|---|---|
| Annehmen, Ablehnen | Aufnahmeantrag (Status „beantragt“) |
| Ruhen lassen, Wieder aktiv | vorübergehend ruhend, z. B. Elternzeit |
| Mitgliedsart wechseln | ab einem Tag, z. B. zum Ehrenmitglied |
| Eintritt ändern | falsches Eintrittsdatum, mit Begründung |
| **Kündigung erfassen** | Kündigung ist eingegangen: Eingangsdatum eintragen, Fundus rechnet den Austritt aus Frist und Termin der Satzung aus |
| **Kündigen zum GJ-Ende** | Schnellaktion: Eingang heute, Austritt zum Ende des Geschäftsjahres |
| Tod erfassen, Streichen | mit Datum und Bezug; beim Streichen auf Wunsch eine „Mitteilung über die Streichung“ in den Ausgang |
| Ausschluss einleiten, Anhörung festhalten, Ausschluss beschließen | Begründung und Frist (Vorgabe zwei Wochen), Stellungnahme, dann ein nach der Anhörung gefasster Beschluss des zuständigen Organs. Ohne Anhörung und Beschluss geht es nicht. Der Knopf zeigt immer nur den nächsten Schritt; auf Wunsch entsteht eine „Mitteilung über den Ausschluss“ |
| Verfahren einstellen | beendet ein laufendes Ausschlussverfahren ohne Ausschluss |

Unter dem Verlauf der Mitgliedschaft steht jedes Ausschlussverfahren, auch ein eingestelltes, in einer Zeile: eingeleitet, Anhörung, Beschluss, wirksam ab, eingestellt, Berufung mit Ergebnis. Das **i** zeigt Begründung, Stellungnahme und den Grund der Einstellung.
| Berufung erfassen, Berufung entscheiden | die Mitgliedschaft bleibt beendet mit „Berufung offen“, bis die Mitgliederversammlung beschlossen hat; bei Erfolg läuft sie weiter |
| **Kündigung zurücknehmen** | nur mit erfasster Kündigung: Das Mitglied nimmt sie zurück, oder sie wurde beim falschen Mitglied erfasst. Begründung ist Pflicht |
| **Bestätigung anders erledigt** | nur mit erfasster Kündigung: Die Kündigungsbestätigung ging persönlich, per eigener E-Mail oder schon im Altsystem hinaus |

**Kündigung erfassen** und **Kündigen zum GJ-Ende** stehen bei jeder Mitgliedschaft. Sie sind ausgegraut, wenn sie nicht gehen; der Grund steht im Tooltip, etwa „Schon gekündigt: Mitglied bis einschließlich 31.12.2026“ oder „Die Mitgliedschaft ist heute beendet“. Für ein anderes Austrittsdatum zuerst die Kündigung zurücknehmen und dann neu erfassen. Auch **Mitgliedschaft aufnehmen** oben ist ausgegraut, solange der Partner schon eine laufende Mitgliedschaft hat: Je Partner gibt es nur eine.

<img src="bilder/mitglieder-partneransicht-mitgliedschaft.png" alt="Übersicht von Paul Wagner, Mitgliedschaft mit erfasster Kündigung">

**Annehmen** und **Ablehnen** eines Aufnahmeantrags haben unten je ein Häkchen für die Nachricht an die Person: beim Annehmen die „Begrüßung“, beim Ablehnen die „Ablehnung des Aufnahmeantrags“. Beide landen im [Ausgang](post-und-dokumente.md#ausgang). Hat die Person schon ein SEPA-Mandat erteilt, etwa im Online-Antrag, nennt die Begrüßung Konto, Mandatsreferenz und Gläubiger-ID. Läuft schon ein Jahresbeitrag über das Mandat, nennt sie auch Betrag und Termin und gilt nach der Freigabe als Vorabankündigung für alle künftigen Einzüge. Eine eigene Mandatsbestätigung ist dann nicht mehr nötig: **Bestätigung erzeugen …** am Mandat warnt, wenn das Mandat schon bestätigt wurde, und ist ausgegraut, solange eine Bestätigung im Ausgang wartet.

**Beitrag und Lastschriftmandat zum Austritt beenden:** Bei Kündigung, Tod, Streichung und Ausschluss steht unten dieses Häkchen, schon gesetzt. Das (i) nennt, was betroffen ist: Die Beitragsvereinbarung endet zum Austritt, das Beitragsmandat wird ab dem Austritt widerrufen. Ein Mandat, über das noch ein anderes laufendes Mitglied zahlt, bleibt. Bis zum Austritt zieht der Verein den Beitrag wie gewohnt ein, etwa im Dezember für das laufende Jahr. Nimmt man das Häkchen heraus, bleibt beides und erscheint später in der Liste [Nach Austritt](#nach-austritt). Hat das Mitglied weder Beitragsvereinbarung noch Mandat, fehlt das Häkchen.

**Kündigung zurücknehmen** stellt alles wieder her, als wäre nie gekündigt worden: Status und Mitgliedsart laufen weiter, und was die Kündigung an Beitrag und Mandat beendet hat, gilt wieder. Das Änderungsprotokoll behält Kündigung und Rücknahme.

### Kündigung aus dem Schreiben

Am schnellsten geht es beim [Einordnen](post-und-dokumente.md#ansehen-und-einordnen) im Eingang: Klasse „Kündigung“, Mitglied wählen (bei bekannter Absenderadresse vorbelegt, sonst Vorschläge nach dem Namen), auf Wunsch die neue Adresse hinterlegen, Zeitpunkt wählen, **Speichern**. Das erfasst die Kündigung im selben Dialog.

Liegt das Kündigungsschreiben schon eingeordnet mit Bezug zur Person im Archiv, öffnet **Kündigung erfassen** im Menü der Zeile (Post & Dokumente › Ablage) den Schritt in der Partneransicht mit Eingangsdatum und Bezug. Für die Frist zählt das Eingangsdatum des Schreibens; ein anderes braucht eine Begründung. **Mitglied bis einschließlich** ist mit dem letzten Tag laut Satzung vorbelegt.

**Zum Ende des laufenden Geschäftsjahres geht immer**: Auch wenn die Frist laut Satzung dafür nicht mehr reicht, braucht ein Austritt zum Ende des Geschäftsjahres, in dem die Kündigung einging, keinen Kommentar. Fundus vermerkt im Änderungsprotokoll „Austritt zum Ende des laufenden GJ trotz Frist“ mit dem Satzungstermin. Jeder andere Tag vor dem Satzungstermin braucht weiter einen Kommentar, etwa einen Beschluss des Vorstands. Schon erfasste spätere Einträge (Beitragsänderung, Wechsel der Mitgliedsart, Kontowechsel am Mandat, Ruhen) halten die Kündigung nicht auf: Der Austritt ersetzt, was danach erfasst ist.

**Beitrag klären:** Ist der Beitrag des laufenden oder vorigen Jahres schon erhoben und nach der Kündigung zu hoch (etwa bei einem Austritt vor Jahresende), fragt Fundus nach dem Speichern gleich, was damit geschieht: **Erstatten** (der Unterschied wird gutgeschrieben; was schon bezahlt ist, steht danach als Guthaben zur Rückzahlung bereit), **Verzicht** (es bleibt beim erhobenen Betrag) oder **Später klären** (der Fall bleibt in der Liste „Beitrag rückwirkend geändert“). Erstatten und Verzicht brauchen eine kurze Begründung, vorbelegt mit „Kündigung“. Das sieht nur, wer im Kassenbuch buchen darf; danach geht es mit der Bestätigung weiter.

### Kündigungsbestätigung

Wie die Kündigungsbestätigung entsteht, stellt der Verein unter [Automatische Nachrichten](post-und-dokumente.md#automatische-nachrichten) ein:

- **immer** (Vorgabe): Nach **Kündigung erfassen** oder **Kündigen zum GJ-Ende** legt Fundus die Bestätigung aus der Vorlage „Kündigungsbestätigung“ gleich in den [Ausgang](post-und-dokumente.md#ausgang). Der Dialog sagt das unten. `{{mitglied_bis}}` nennt den letzten Tag der Mitgliedschaft. Vor der Freigabe kann man sie dort noch lesen oder verwerfen.
- **aus (wählbar)** oder **an (abwählbar)**: Unten steht der Haken **Danach Kündigungsbestätigung schreiben** (bei „an (abwählbar)“ schon gesetzt). Ist er gesetzt, öffnet sich nach dem Speichern Mail oder Brief mit der Vorlage. Den Text prüft und ändert man dort, bevor er in den Ausgang geht (siehe [Nachricht an eine Person](post-und-dokumente.md#nachricht-an-eine-person)).
- **nie**: keine Bestätigung aus dem Dialog.

Kam die Kündigung **per Mail** (auch weitergeleitet) und ist die Mail dem Mitglied zugeordnet, geht die Bestätigung als **Antwort auf diese Mail** hinaus: im selben Faden, an die Adresse, die Fundus vom Mitglied kennt, und als Kündigungsbestätigung im Reiter „Kommunikation“. Bei „aus (wählbar)“ und „an (abwählbar)“ öffnet sich dafür der Antwort-Dialog mit der Vorlage. Sonst wählt Fundus den Weg wie immer: E-Mail, wenn eine Adresse da ist, sonst Brief. Gibt es noch keine Vorlage für die Kündigungsbestätigung, ist der Haken grau und es entsteht nichts; dann unter **Post & Dokumente › Einstellungen › Vorlagen** die Mustertexte übernehmen.

Die Arbeitsliste **Kündigung ohne Bestätigung** auf der Startseite zeigt gekündigte Mitglieder (Austritt noch nicht erreicht), für die seit dem Eingang der Kündigung keine Bestätigung entstanden ist oder deren Bestätigung verworfen wurde. Sie führt in die Mitgliederliste mit dem Filter „ohne Kündigungsbestätigung“.

Ging die Bestätigung auf anderem Weg hinaus, vermerkt man das mit **Bestätigung anders erledigt** unter „Weitere Schritte“ der Mitgliedschaft: Weg (persönlich, telefonisch, eigene E-Mail, Brief, schon im Altsystem, anders) und Tag, dazu auf Wunsch ein Kommentar. Für viele auf einmal, etwa nach dem Altdatenimport, markiert man sie in der Mitgliederliste und wählt unten **Kündigungsbestätigung anders erledigt …**; Markierte ohne Kündigung oder mit Vermerk bleiben, wie sie sind. Danach fallen sie aus der Arbeitsliste. Der Vermerk gilt nur für diese Kündigung: Wird sie zurückgenommen und später neu erfasst, ist die neue wieder offen.

<img src="bilder/mitglieder-kuendigung.png" alt="Dialog Kündigung erfassen mit vorgeschlagenem Austrittsdatum und dem Hinweis, dass die Kündigungsbestätigung automatisch in den Ausgang kommt">

## Gruppen

Gruppen sind Personenkreise wie Festausschuss, Helferpool oder Klassenvertretungen. Eine Gruppe ist entweder **manuell** gepflegt (Mitglieder aufnehmen und austragen, mit „ab“ und optional „bis“ und einer Rolle wie „Leitung“) oder **regelbasiert**: Dann ergibt sich die Zugehörigkeit aus einem gespeicherten Filter, immer zum Stichtag berechnet. Gruppen dienen als Empfängerkreis für Aussendungen und Veranstaltungen.

<img src="bilder/mitglieder-gruppen.png" alt="Gruppenliste mit Festausschuss und AG Schulgarten">

## Partnerrollen

Ein Partner kann mehrere **Rollen** zugleich haben, zum Beispiel Mitglied, Vorstand und Lehrer/in. Drei Rollen ergeben sich von selbst und werden nie gepflegt:

- **Organisation**: aus dem Partnertyp,
- **Mitglied**: aus der Mitgliedschaft am Stichtag,
- **Vorstand**: aus einem Amt im Gremium Vorstand.

Alle anderen Rollen gibt man in der Partneransicht in der Zeile **Rollen** mit **Rolle geben …**, mit „ab“ und optional „bis einschließlich“. **Beenden …** an einer Rolle setzt den letzten Tag; der frühere Zeitraum bleibt im Verlauf. Wie alle Angaben gilt eine Rolle zum Stichtag: Wer 2026 Schüler/in war, ist es 2026 auch in der Liste.

<img src="bilder/mitglieder-partnerrollen.png" alt="Seite Partnerrollen: Organisation, Mitglied und Vorstand mit dem Hinweis, woraus sie sich ergeben, darunter Lehrer/in und Schüler/in mit der Zahl der Partner heute und dem Knopf Ändern">

Unter **Mitglieder › Einstellungen › Partnerrollen** (Zahnrad) stehen alle Rollen; Lehrer/in und Schüler/in sind vorgegeben. **Rolle anlegen** fügt eine eigene hinzu (etwa „Elternvertretung“), mit der Angabe, ob sie für Personen, Organisationen oder beide gilt. **Ändern** benennt sie um oder schaltet sie ab; eine abgeschaltete Rolle bietet die Partneransicht nicht mehr an, vergebene bleiben. Rollen anlegen und ändern darf, wer Merkmale und Gruppen definieren darf; geben und beenden, wer Mitglieder ändern darf.

In der Partner- und Mitgliederliste steht die Spalte **Rollen**: filtern (Trichter), sortieren und exportieren wie jede Spalte.

## Wiedervorlagen

Wiedervorlagen an einem Partner legt man in der Partneransicht unter **Weitere › Wiedervorlage** an. Alle stehen unter **Start › Wiedervorlagen**, siehe [Grundlagen](grundlagen.md#wiedervorlagen).

## Jubiläen und Geburtstage

**Mitglieder › Jubiläen** (nur Vorstand) nennt für ein Jahr runde Mitgliedschaften; welche, steht im Vereinsparameter „Jubiläen (Jahre)“. Geburtstage stehen nur mit der Einwilligung „Geburtstag in der Liste für den Vorstand“ dabei.

## Merkmale

Freie Merkmale sind Zusatzangaben, die der Verein selbst festlegt, zum Beispiel „Hilft bei Festen“ (ja/nein) oder „Klassenstufe Kind“ (Auswahl). Jedes Merkmal hat:

- einen **Typ** (Text, Zahl, Datum, ja/nein, Auswahl),
- eine **Sichtbarkeit**: Nur wer das genannte Recht hat, sieht die Werte,
- eine **Aufbewahrungsklasse**, nach der Fundus die Werte löscht,
- optional die Freigabe für das **Portal**, damit Mitglieder den Wert selbst pflegen.

Werte trägt man in der Partneransicht ein, mit „ab“ wie alle anderen Angaben.

<img src="bilder/mitglieder-merkmale.png" alt="Liste der freien Merkmale">

## Nach Austritt

Die Liste **Nach Austritt noch aktiv** zeigt ausgetretene Mitglieder, bei denen noch eine Beitragsvereinbarung oder ein Mandat weiterläuft. Mit **Vereinbarung beenden** und **Mandat widerrufen** räumt man auf.

<img src="bilder/mitglieder-nach-austritt.png" alt="Liste „Nach Austritt noch aktiv“">

## Stammdatenpflege

Der Reiter **Stammdatenpflege** fasst zusammen, womit man die Stammdaten sauber hält. Er hat vier Unterreiter: **Adressabgleich**, **Dubletten**, **Gleiche E-Mail** und **Gleiche IBAN** (nur mit dem Recht, Bankdaten zu sehen). Die Zahl am Reiter zählt die offenen Punkte aller Unterreiter zusammen, die Zahl am Unterreiter die eigenen.

**Partner im Seitenpanel:** Ein Klick auf einen Partner in diesen Listen öffnet ihn rechts in einem Seitenpanel über der Liste, mit allen Reitern und Aktionen der Partneransicht. Die Liste bleibt stehen. **×** oder ein Klick daneben schließt das Panel, und die Liste zeigt danach den neuen Stand. **Ganze Ansicht öffnen** wechselt zur normalen Partneransicht. Mit gedrückter Strg-Taste oder der mittleren Maustaste öffnet der Klick wie gewohnt eine ganze Seite.

<img src="bilder/mitglieder-partnerpanel.png" alt="Adressabgleich mit geöffnetem Seitenpanel: rechts die Partneransicht von Paul Wagner, links die Liste abgedunkelt">

### Adressabgleich

Ist die Adressprüfung eingeschaltet, prüft **Adressabgleich** alle Anschriften auf einmal gegen das Adressverzeichnis (alle Straßen in Deutschland mit ihren Hausnummern aus OpenStreetMap) und listet Abweichungen und unsichere Fälle. Einen Vorschlag übernimmt man mit einem Klick; die Änderung gilt dann ab heute.

**Abgleich starten** (Recht *Mitglied anlegen und ändern*) prüft alle Anschriften, die am Stichtag gelten. Der Abgleich läuft **im Hintergrund**: Die Seite darf man schließen, Fundus arbeitet weiter. Solange er läuft, zeigt die Seite oben den Stand („812 von 1.034 Anschriften geprüft“). Ist er fertig, bekommt die Person, die ihn gestartet hat, oben rechts einen Hinweis „Adressabgleich fertig“ mit der Zahl der Anschriften zu klären und der nicht gefundenen, beim nächsten Klick in Fundus oder nach dem nächsten Anmelden. Ein Klick auf **Öffnen** führt zur Liste.

**Neu beginnen** beendet den laufenden Abgleich und fängt mit leerer Liste an; frühere Ergebnisse und „So lassen“ bleiben gespeichert.

**Stand des Verzeichnisses:** Über der Liste steht in einer Zeile, von wann die Kartendaten sind und ob das Verzeichnis gerade neu lädt. Ausführlicher zeigt es der Kasten **Adressverzeichnis: Stand** unter Verwaltung › Einrichtung › Mitglieder & Portal: ob die Adressprüfung bereit ist (Vereinsparameter eingeschaltet, Quelle eingerichtet, Verzeichnis geladen), Datenstand, Umfang, wann zuletzt und wann das nächste Mal geladen wird, und einen Fehler des letzten Ladeversuchs. Fundus lädt das Verzeichnis, sobald die Adressprüfung eingeschaltet ist, in der folgenden Nacht und danach einmal im Monat neu; während des Ladens gilt das alte weiter. Auf dem Server ist dafür nichts einzutragen.

<img src="bilder/verwaltung-einrichtung-adressen.png" alt="Kasten „Adressverzeichnis: Stand“ in der Einrichtung: Adressprüfung bereit, Datenstand, Umfang, nächster Ladelauf">

**Regelmäßig prüfen:** Steht in den Vereinsparametern unter Adressprüfung **Adressabgleich regelmäßig** eine Zahl von Monaten (Vorgabe 0 = nur von Hand), startet Fundus nachts selbst einen neuen Abgleich, sobald der letzte so lange her ist. Den Hinweis „fertig“ bekommt, wer den letzten Abgleich gestartet hat. Den ersten Abgleich startet man immer von Hand. Was früher auf „So lassen“ stand und sich nicht geändert hat, kommt nicht wieder auf die Liste.

<img src="bilder/mitglieder-adressabgleich.png" alt="Adressabgleich nach einem fertigen Lauf: Rheinhäuserstraße nicht gefunden mit dem Grund „Straße gibt es in Mannheim nicht“, Friedrichsring sicher abweichend mit anderer Postleitzahl als Vorschlag">

**Vergleichsschärfe** über der Liste stellt ein, ab welcher Ähnlichkeit ein Eintrag im Adressverzeichnis als Treffer gilt. Weiter links kommen auch schwächere Treffer als Vorschlag dazu (bis 40 %), und manche „nicht gefundene“ Anschrift bekommt einen Vorschlag; weiter rechts zählen nur sehr ähnliche, und mehr Anschriften gelten als *nicht gefunden* („kein Treffer ab dieser Schärfe“). Die Grenze für *sicher abweichend* wandert im gleichen Abstand mit: Genau ein Vorschlag darüber ist *sicher abweichend* und lässt sich mit **Übernehmen (nur „sicher abweichend“)** zusammen mit anderen markierten übernehmen, sonst steht die Anschrift als *unsicher* da. Bei mehreren Vorschlägen steht hinter jedem seine Ähnlichkeit. Der Regler wirkt sofort, nur für diese Ansicht, und bleibt beim Neuladen der Seite erhalten; **Vorgabe … %** stellt ihn zurück. Die Vorgaben sind die Vereinsparameter „Adressprüfung: Schwelle Treffer“ und „… sicher abweichend“. Schwächere Treffer kennt nur ein Abgleich ab dem 2.12.2026; nach dem Update einmal **Neu beginnen**.

**Zeigen** wählt, welche Ergebnisse die Liste zeigt. Vorgabe ist *zu klären*: Abweichungen, unsichere Fälle und nicht gefundene Anschriften, die man prüfen sollte. Dieselben zählt auf der Startseite die Arbeitsliste „Anschriften zu klären“. Anschriften, bei denen nur OpenStreetMap die Hausnummer nicht kennt, gehören nicht dazu; sie zeigt der eigene Eintrag *Hausnummer in OpenStreetMap unbekannt*.

**Schreibweise:** Eine abgekürzte Straße („Meerwiesenstr.“) gilt als bestätigt. Andere Zusammen- oder Getrenntschreibung schlägt Fundus dagegen zur Korrektur vor, denn so stünde die Anschrift falsch auf dem Brief: „Trützschler Straße“ oder „Trützschler-Straße“ wird zu „Trützschlerstraße“, „Mannheimerstraße“ zu „Mannheimer Straße“. Fundus vergleicht Straßennamen ohne Leerzeichen, Bindestriche, Groß- und Kleinschreibung und Akzente; auch ein Tippfehler („Trützschlerstrase“) findet die Straße noch. Fehlt nur ein Akzent („Papa-Straße“ für die Pápa-Straße in Schwetzingen), schlägt Fundus die Schreibweise mit Akzent vor. Bei kurzen Namen genügt ein Tippfehler noch für einen Vorschlag („Papu-Straße“), der dann aber als „unsicher“ zum Prüfen kommt. Übliche Abkürzungen im Namen erkennt Fundus ebenfalls („Bgm.-Muster-Str.“ für „Bürgermeister-Muster-Straße“, „F.-Probe-Str.“ für „Friedrich-Probe-Straße“, „Zweiter Seeweg“ für „II. Seeweg“) und schlägt dann den vollen Namen vor. Fehlt nur der Anfang oder das Ende eines Namens, kommt der Vorschlag als *unsicher*.

**Mehrere Postleitzahlen:** Lange Straßen haben oft mehrere Postleitzahlen. Dann entscheidet die Hausnummer: Fundus schlägt die Postleitzahl vor, zu der die Hausnummer gehört. Führt OpenStreetMap eine Straße in zwei Schreibweisen, zählt jede davon als richtig.

**Nicht gefunden** heißt: Im Adressverzeichnis gibt es keine passende Anschrift. Fundus sagt in der Spalte *Vorschlag*, warum:

| Grund | Bedeutung | Was tun |
|---|---|---|
| Straße gibt es in … nicht | Den Ort oder die Postleitzahl kennt das Verzeichnis, die Straße dort aber nicht. | Wahrscheinlich falsch erfasst: beim Partner nachsehen und berichtigen |
| Hausnummer in OpenStreetMap unbekannt, Straße stimmt | Straße, Postleitzahl und Ort stimmen, die Hausnummer kennt OpenStreetMap dort aber nicht. „5a“ passt dabei auch zu einer bekannten „5“. Das ist häufig: OpenStreetMap kennt nicht jedes Haus. Darum steht der Fall nicht unter *zu klären*, sondern im eigenen Eintrag *Hausnummer in OpenStreetMap unbekannt*. | Nichts, oder bei Gelegenheit die Hausnummer prüfen |
| Hausnummer unplausibel, Straße stimmt | Die Straße stimmt, die Hausnummer sieht aber nicht wie eine Hausnummer aus (etwa „46028“ oder „0,25“, oft aus einer Excel-Tabelle, die Zahlen als Datum oder Uhrzeit gelesen hat). | Hausnummer berichtigen |
| Postleitzahl passt nicht zum Ort, Straße dort unbekannt | Den Ort gibt es so nicht, die Postleitzahl gehört zu einem anderen Ort, und dort fehlt die Straße. | Ort und Postleitzahl prüfen |
| Ort und Postleitzahl unbekannt | Weder Ort noch Postleitzahl stehen im Verzeichnis. | Schreibweise von Ort und Postleitzahl prüfen |
| Anschrift unvollständig | Straße oder Ort fehlen. | Ergänzen |

Abgleiche aus der Zeit vor dem eigenen Verzeichnis (bis 30.11.2026) können noch „Ort am Rand des Kartenauszugs“ und „Ort außerhalb des Kartenauszugs“ zeigen; ein neuer Abgleich kennt diese Gründe nicht mehr, weil das Verzeichnis ganz Deutschland umfasst. Anschriften im Ausland prüft Fundus nicht. **So lassen** gibt es für alle: Die Anschrift kommt dann erst wieder, wenn sie sich ändert. Das hilft etwa bei einem Neubau, den die Karte noch nicht kennt.

### Dubletten zusammenführen

**Mitglieder › Stammdatenpflege › Dubletten** zeigt Personen mit ähnlichem Namen und einem gemeinsamen Merkmal (Geburtsdatum, E-Mail, Anschrift, IBAN), die ähnlichsten zuerst. Die Spalte *Warum* nennt, was übereinstimmt, bei nur ähnlichen Werten mit Prozent („ähnlicher Name (88 %)“, „ähnliche Anschrift (92 %)“), die Spalte *Name ähnlich* die Ähnlichkeit der Namen. Verschiedene Geburtsdaten schließen den Verdacht aus.

**Vergleichsschärfe** über der Liste stellt ein, wie ähnlich Werte mindestens sein müssen, damit sie als gleich gelten: der Name, die Straße (bei gleicher Postleitzahl und Hausnummer, also etwa „Hauptstr. 5“ und „Hauptstrase 5“) und der Teil der E-Mail-Adresse vor dem @ (bei gleicher Domain; „googlemail.com“ zählt wie „gmail.com“). 100 % heißt: nur exakt Gleiches; weiter links findet die Liste mehr Verdachtsfälle. Geburtsdatum und IBAN vergleicht Fundus immer exakt. Die Liste rechnet beim Loslassen des Reglers sofort neu. Das gilt nur für diese Ansicht und bleibt beim Neuladen der Seite erhalten; **Vorgabe … %** stellt den Regler zurück. Die Vorgabe kommt aus dem Vereinsparameter „Dublettenprüfung: Vergleichsschärfe“ (Vorgabe 80 %); dieselbe Schärfe nutzt die Prüfung auf ähnliche Personen in Formulareingängen und beim Listen-Import.

**Zusammenführen …** dort oder in der Partneransicht:

<img src="bilder/mitglieder-dubletten.png" alt="Seite Dubletten">

- Der Dialog zeigt beide Einträge nebeneinander: Mitgliedschaft, Eintritt, Beitrag mit Zahlweise und Beitragsmandat. Vorgeschlagen ist, dass der Eintrag bleibt, der Mitglied ist, sonst der ältere.

<img src="bilder/mitglieder-dubletten-zusammenfuehren.png" alt="Dialog Zusammenführen mit beiden Einträgen nebeneinander">

- Der doppelte Eintrag bleibt mit seiner Geschichte (Spenden, Anträge, Nachrichten) erhalten und verweist auf den anderen. Aus Suche und Auswahl verschwindet er.
- Fehlende Kontaktdaten lassen sich beim verbleibenden Eintrag ergänzen.
- **Sind beide Mitglied** (z. B. Eltern, die je Kind einmal Mitglied waren), endet die Mitgliedschaft des doppelten Eintrags am Tag des Zusammenführens. Ihr Grund ist „Zusammenführung“; das zählt nicht als Austritt. Ihre Beitragsvereinbarung endet, ihr Beitragsmandat wird widerrufen. Ist ihr Beitrag für das laufende Jahr noch nicht bezahlt oder eingezogen, entfällt er rückwirkend: Die Vereinbarung gilt ab Jahresbeginn als befreit, eine schon gestellte Forderung wird gutgeschrieben (unter „Beitrag geändert“ als Erstattung zu sehen). Das gilt rückwärts auch für frühere Jahre mit offener Forderung, bis zum ersten Jahr, in dem schon gezahlt wurde.
  - **Welcher Beitrag gilt danach?** Die Summe beider Beiträge (vorbelegt), der höhere oder der des bleibenden Eintrags. Er gilt ab dem Tag, ab dem der Beitrag des doppelten Eintrags entfällt, meist also schon ab Beginn des laufenden Beitragsjahres. Hat der Beitragslauf dieses Jahr schon gestellt, fordert Fundus den Unterschied beim bleibenden Eintrag nach (unter „Beitrag geändert“ als Nachforderung zu sehen). Beim festen Beitragsmodell gilt immer der Beitragssatz; dann gibt es keine Auswahl.
  - War der doppelte Eintrag früher Mitglied, gilt sein Eintritt auch für die bleibende Mitgliedschaft (wie „Eintritt verlegen“: eine Korrektur, die keine Forderungen anlegt).
  - Eine Notiz am bleibenden Eintrag hält fest, welche Mitgliedschaft endete, wie der Eintritt war und welche Beiträge vorher galten.
- Ist nur der doppelte Eintrag Mitglied, geht es nicht; dann den anderen als bleibenden Eintrag wählen.
- **Offene Posten** des doppelten Eintrags, die das Erlassen nicht erfasst (etwa ein älteres Jahr aus einem Beitragslauf, ein teilweise bezahlter Beitrag), gehen auf den bleibenden Eintrag über: Beim doppelten Eintrag entsteht eine Gutschrift über den offenen Rest, beim bleibenden eine neue Forderung über denselben Betrag, mit dessen Zahlweise. Ein Guthaben des doppelten Eintrags wird vorher mit seinen offenen Posten verrechnet, ein übriges Guthaben geht ebenfalls über. Die Notiz am bleibenden Eintrag nennt jeden Posten.
- Steckt ein offener Posten in einem **Lastschriftlauf**, geht das Zusammenführen erst, wenn der Lauf eingereicht ist; vorher hängt der Lauf noch am Mandat, das beim Zusammenführen endet. Kommt ein eingereichter Posten später als Rücklastschrift zurück, überträgt Fundus ihn beim Erfassen der Rücklastschrift auf den bleibenden Eintrag.
- Sonst darf beim doppelten Eintrag nichts mehr laufen: Amt, Benutzerkonto, Gruppe, ein Mandat für anderes als den Beitrag. Die Meldung nennt, was noch läuft, bei Posten mit Bezug und Betrag.
- **Person benachrichtigen** legt eine „Mitteilung zur Zusammenführung“ in den Ausgang. Sie nennt die gültige Mitgliedsnummer, die beendete doppelte Mitgliedschaft, den Beitrag und als Liste, was jetzt gespeichert ist (Mitglied seit, Anschrift, E-Mail, Telefon, Lastschrift mit gekürzter IBAN), und bittet um eine Antwort, wenn etwas nicht stimmt. Name und Anschrift des anderen Eintrags stehen bewusst nicht darin: Waren es doch zwei Personen, bekäme sonst die eine die Daten der anderen. Ob das Häkchen erscheint, stellt **Post und Dokumente › Automatische Nachrichten** ein. Wurde das Häkchen vergessen, holt **Mitteilung zur Zusammenführung …** in der Partneransicht des bleibenden Eintrags sie nach. Was damals an Kontaktdaten ergänzt wurde, kennt Fundus dann nicht mehr; das lässt sich im Ausgang unter **Bearbeiten** nachtragen.
- **Zusammenführung aufheben …** stellt den früheren Stand wieder her. Beides steht im Änderungsprotokoll.
- Oben in der Partneransicht steht der Hinweis auf den anderen Eintrag, nach einer Aufhebung grau als „Zusammenführung aufgehoben mit …“. Das **i** nennt Grund, wer und wann.

Zuwendungsbestätigungen nennen weiter die Spenden des Eintrags, auf den sie gebucht sind. Wer ein Formular übernimmt, sieht ähnliche Personen als Hinweis.

#### Gemeinsames Konto

Nutzen mehrere Partner dieselbe IBAN, steht in der Partneransicht unter der Bankverbindung „Dieses Konto nutzen auch: …“ mit Link. Derselbe Hinweis erscheint beim Erfassen einer IBAN: im Dialog „Neues Mitglied“, bei „Bankverbindung hinzufügen“ oder „Ändern ab …“ und bei „Antrag erfassen“ unter Auslagen. Eine falsche IBAN (Länge oder Prüfziffer) oder BIC meldet jedes IBAN-Feld in Fundus gleich, rot unter dem Feld, bevor gespeichert wird. Bei Familien ist ein gemeinsames Konto normal (Eltern zahlen für mehrere); darum ist es nur ein Hinweis und erst zusammen mit einem ähnlichen Namen ein Dublettenverdacht. Den Hinweis sieht nur, wer Bankdaten sehen darf. Gelöschte Bankdaten zählen nicht.

<img src="bilder/mitglieder-partneransicht-gemeinsames-konto.png" alt="Bankverbindung mit Hinweis Dieses Konto nutzen auch">

### Gleiche E-Mail und gleiche IBAN

**Gleiche E-Mail** und **Gleiche IBAN** listen Gruppen von Partnern, die dieselbe E-Mail-Adresse oder dasselbe Konto nutzen, je Gruppe eine Zeile mit allen Namen und dem Mitgliedsstatus. Das ist kein Dublettenverdacht: Familien teilen oft eine Adresse oder ein Konto. Die Listen helfen beim Prüfen, ob die Angaben stimmen (Tippfehler, beim falschen Partner erfasst, doch dieselbe Person). Die IBAN steht nur gekürzt da („DE58 … 7100“), und den Unterreiter sieht nur, wer Bankdaten sehen darf. Gelöschte Bankdaten und zusammengeführte Einträge zählen nicht.

<img src="bilder/mitglieder-gleiche-email.png" alt="Liste Gleiche E-Mail mit einer Familienadresse, die Jonas und Marie Zeller nutzen">

- **Vergleichsschärfe** (nur bei *Gleiche E-Mail*) fasst auch ähnliche Adressen zu einer Gruppe: gleiche Domain und der Teil vor dem @ mindestens so ähnlich, etwa bei einem Tippfehler („familie.mustr@…“). 100 % (Vorgabe) heißt: nur gleiche Adressen. Die Spalte zeigt dann alle Adressen der Gruppe. Bei *Gleiche IBAN* steht stattdessen „Vergleich immer exakt“: Die Prüfziffer der IBAN fängt Tippfehler ab, eine „ähnliche“ IBAN wäre fast immer ein anderes Konto.
- **So lassen** blendet eine geprüfte Gruppe aus, ohne Rückfrage. Kommt später ein weiterer Partner mit derselben Angabe dazu, erscheint die Gruppe wieder; geht einer weg, bleibt sie ausgeblendet. **Zeigen: auch „so lassen“** zeigt die ausgeblendeten, **Wieder zeigen** holt eine zurück.
- **Zusammenführen …** gibt es bei Gruppen aus zwei Partnern, mit demselben Dialog wie bei den Dubletten.
- Auf der Startseite zählen „Gleiche E-Mail-Adresse zu prüfen“ und „Gleiche IBAN zu prüfen“ die Gruppen, die noch niemand geprüft hat.

## Listen-Import

**Liste importieren** in der Partnerliste (Recht *Mitglied anlegen und ändern*) liest eine Helfer- oder Spenderliste ein, ordnet jede Zeile einer Person in Fundus zu und nimmt sie dann in eine Gruppe auf, setzt ein Merkmal oder legt Nicht-Gefundene neu an. Es geht in drei Schritten:

1. **Datei lesen …**: eine CSV-, Excel- oder OpenDocument-Datei hochladen. Die erste Zeile enthält die Überschriften. Höchstens 2.000 Zeilen.
2. **Zuordnen und prüfen …**: für jedes Feld (Partner-Nr., Vorname, Nachname, E-Mail, Anschrift, Telefon, Wert für das Merkmal) die passende Spalte wählen; Fundus schlägt sie nach den Überschriften vor. Dazu, was geschehen soll: Gruppe, Merkmal (fester Wert oder Wert aus der Spalte), *Gilt ab* und ob Nicht-Gefundene angelegt werden. **Prüfen** ändert noch nichts, sondern zeigt je Zeile das Ergebnis.
3. **Importieren …**: mit einer Angabe, woher die Liste stammt. Übernommen werden nur die Zeilen *gefunden* und *neu anlegen*. Danach steht bei den angelegten Zeilen der Hinweis „neu angelegt“.

<img src="bilder/mitglieder-listen-import.png" alt="Listen-Import nach dem Prüfen: zwei Zeilen werden neu angelegt, eine Person ist gefunden">

Fundus sucht in dieser Reihenfolge: Partnernummer (passt der Name nicht dazu, bleibt die Zeile *unklar*), eindeutige E-Mail-Adresse (stimmen dabei weder Vor- noch Nachname, etwa bei einer gemeinsamen Adresse in der Familie, bleibt die Zeile *unklar*), Vor- und Nachname (bei mehreren Treffern eingegrenzt über die PLZ). Neu angelegt wird nur, wenn es keinen ähnlichen Eintrag gibt (gleiche Regeln wie bei den Dubletten); sonst bleibt die Zeile *unklar* und nennt den ähnlichen Eintrag. Eine Person, die schon in einer früheren Zeile vorkam, steht als *doppelt* da. Unklare und fehlerhafte Zeilen bleiben liegen und lassen sich nach dem Ergänzen der Liste erneut einlesen. Der ganze Import steht als ein Vorgang „Listen-Import“ mit dem Dateinamen im Änderungsprotokoll.

## Mitgliedsarten

Mitgliedsarten legt der Verein selbst fest, etwa „Mitglied“ und „Ehrenmitglied“. Zu jeder Art gehört, ob sie Stimmrecht hat, ob sie Beitrag zahlt, für wen sie gilt (Personen, Familien, Organisationen) und ob ein Nachweis nötig ist. **Im öffentlichen Antrag wählbar** entscheidet, ob die Art im [Online-Mitgliedsantrag](portal.md#mitgliedsantrag) und auf dem Papiervordruck steht. Für „Ehrenmitglied“ ist das aus, weil man das durch Beschluss wird und nicht durch Antrag; in der Verwaltung bleibt die Art wählbar. Auch Mitgliedsarten ändern sich „ab“ einem Tag.

<img src="bilder/mitglieder-mitgliedsarten.png" alt="Liste der Mitgliedsarten">

---

[← 1. Grundlagen](grundlagen.md) · [Weiter: 3. Beiträge & Lastschrift →](beitraege-und-lastschrift.md)
