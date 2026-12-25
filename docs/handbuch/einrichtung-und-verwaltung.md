[Handbuch](README.md) › 11. Einrichtung & Verwaltung

# 11. Einrichtung & Verwaltung

Der Bereich **Verwaltung** enthält alles, was Fundus an den Verein anpasst und den Zugang regelt. Die meisten Seiten sehen nur Administrator und Vorsitz.

## Einrichtungsassistent und Abnahme

Ein neuer Server beginnt **„in Einrichtung“**. Der **Einrichtungsassistent** führt durch die Grunddaten: Name und Anschrift des Vereins, Bankverbindung, Gläubiger-ID, Beitrag, Satzungsregeln, Briefkopf. Im Schritt **Mail-Zugang** prüft **Verbindung testen …** Versand und Vereinspostfach, schickt auf Wunsch eine Testmail an die eigene Adresse und nennt den Ordner, in den Fundus die Kopien gesendeter Mails legt („Gesendet“). Oben steht die [Schrittleiste](grundlagen.md#schrittleiste) mit allen Schritten, der nächste offene Pflichtschritt ist hervorgehoben, darunter „x von y Pflichtschritten erledigt“. In dieser Phase lassen sich Einstellungen frei ändern und die Einrichtung notfalls ganz zurücksetzen.

Ist alles eingetragen, legt der Administrator die Einrichtung unter **Abnahme** vor, und der Vorsitz nimmt sie ab; auch hier zeigt die Schrittleiste (Einrichten, Vorlegen, Abnehmen), wo die Abnahme steht und dass sie auf eine zweite Person wartet. Ab dann stehen Assistent und Abnahme nur noch im Zahnrad-Menü „Einstellungen“ rechts in der Reiterleiste, und es gilt der **Normalbetrieb**: Wichtige Einstellungen gehen über vier Augen, und Zurücksetzen ist nicht mehr möglich. Bis dahin lassen sich unter **Abnahme › Zurücksetzen** alle Daten oder nur die Mitgliederdaten löschen, etwa nach einem missglückten Altdatenimport; auf dem Server geht das auch mit `php artisan fundus:zuruecksetzen` ([Altdatenimport](../technik/altdatenimport.md)).

## Einrichtung: Vereinsparameter

Alles, was ein Verein anders regelt als ein anderer, ist in Fundus eine Einstellung, ein **Vereinsparameter**: Kündigungsfrist, Mindestbeitrag, Mahnstufen, Fristen, Formate, Schalter für Funktionen wie Portal oder Inventar. **Verwaltung › Einrichtung** (der erste Reiter; ein Klick auf „Verwaltung“ genügt) zeigt sie nach Thema: links die Themen von den Vereinsdaten bis „Sicherheit & Betrieb“, rechts die Werte des gewählten Themas in Gruppen, in fachlicher Reihenfolge.

<img src="bilder/verwaltung-einrichtung.png" alt="Einrichtung: links die Themen, rechts die Vereinsdaten in den Gruppen Name und Anschrift, Register und Logo">

- **Bearbeiten** öffnet die ganze Gruppe in einem Formular mit einem „gilt ab“, einer Grundlage und einem Kommentar. Gespeichert wird nur, was sich geändert hat, und zwar alles oder nichts.
- Der **Stift** ändert einen einzelnen Wert (auch das Logo und Werte mit schon geplanter Änderung), die **Uhr** zeigt den Verlauf.
- **Alle Werte durchsuchen** findet Werte in allen Themen. **Fehlt noch** zeigt Pflichtwerte ohne Wert, **Vom Standard abweichend** alles, was der Verein anders festgelegt hat als die Vorgabe. Eine rote Zahl am Thema zählt fehlende, eine gelbe offene Anträge.
- Werte ausgeschalteter Funktionen sind ausgeblendet; eingeschaltet wird unter **Funktionen an/aus**. Selten Gebrauchtes (z. B. steuerliche Grenzen) ist eingeklappt.
- **Alle Werte** ist die Tabelle über alles, mit Spaltenfiltern und Export.

**Absenderzeile im Sichtfenster:** Über der Anschrift steht klein „Name · Anschrift“ des Vereins. Ist das zu lang, setzt der Brief die Zeile kleiner (bis 6 pt), damit sie einzeilig bleibt. Reicht das nicht, trägt man in der Gruppe „Name und Anschrift“ eine eigene, kürzere **Absenderzeile im Sichtfenster** ein, zum Beispiel mit abgekürztem Vereinsnamen und „Str.“. Den c/o-Namen besser kürzen als weglassen: Ein unzustellbarer Brief braucht ihn für den Weg zurück.

**Vereinslogo:** Das Logo aus der Gruppe „Logo, Farbe und Schrift“ erscheint überall, wo Fundus etwas für den Verein ausgibt: oben links in der Verwaltung und auf ihrer Anmeldeseite (daneben klein „Fundus“), im Mitgliederportal und auf den öffentlichen Formularen (auch als Symbol im Browser-Reiter), in jeder E-Mail, auf Briefen, Rechnungen, Zuwendungsbestätigungen, Protokollen und Berichten, auf den Druckseiten (Inventarverzeichnis, Teilnehmerliste) und in Excel- und OpenDocument-Exporten. Nur der Browser-Reiter der Verwaltung zeigt weiter das Fundus-Symbol, damit man ihn vom Portal unterscheidet. Ohne Logo steht überall nur der Name. Ein neues Logo gilt ab seinem „gilt ab“; schon verschickte Mails und erzeugte Briefe behalten das alte.

**Schriftgröße in Briefen:** In derselben Gruppe steht die Größe des Brieftextes, Vorgabe 11 pt. Wählbar sind 10 bis 14 pt. Fundus setzt alle PDFs in seiner Hausschrift **Inter**, einer serifenlosen Schrift, die bei gleicher Punktzahl größer wirkt als die frühere Serifenschrift: 11 pt Inter lesen sich wie früher 12 pt (seit 13.12.2026; wer 12 pt ausdrücklich eingestellt hatte, sollte auf 11 pt zurückgehen). Die Anschrift im Sichtfenster steht einen Punkt kleiner, höchstens in 10 pt; passt eine sechszeilige Anschrift so nicht ins Fenster, setzt der Brief sie von selbst kleiner, bis 9 pt. Briefkopf, Fußzeile und Absenderzeile bleiben klein. Die Größe gilt für Briefe und Briefstapel, nicht für Rechnungen, Zuwendungsbestätigungen und Berichte. Wie bei Logo und Anschrift nimmt ein Brief den Stand seines Erstellungstags; ein schon erzeugter Stapel ändert sich erst mit **Aktualisieren › Neu setzen**. Größere Schrift macht lange Briefe länger, sie gehen dann eher auf eine zweite Seite.


<img src="bilder/verwaltung-einrichtung-gruppe.png" alt="Gemeinsames Formular einer Gruppe der Einrichtung mit gilt ab, Grundlage und Kommentar">

Zu den Werten gilt:

- **Wert heute** und **gilt ab**: Auch Einstellungen ändern sich „ab einem Tag“. Eine neue Kündigungsregel aus einer Satzungsänderung gilt ab dem Tag der Eintragung, und für Kündigungen davor rechnet Fundus weiter mit der alten.
- **Herkunft**: „Plattform-Vorgabe“ heißt, der Verein hat noch nichts festgelegt und Fundus nimmt den Vorschlag; sonst steht dort, wer den Wert festgelegt hat.
- Jede Änderung braucht eine **Grundlage** (z. B. „Satzung § 5“ oder „Vorstandsbeschluss V-2026-004“).
- Finanzielle und andere wichtige Parameter **beantragt** eine Person, und eine zweite setzt sie um. Offene Anträge stehen beim Wert, mit **Umsetzen**, **Ablehnen** oder **Zurückziehen**.
- Das i neben jedem Parameter erklärt, wofür er da ist.

### KI-Dienst: Welche KI liest, und warum

Im Thema **Dokumente & Ablage** steht der Kasten **KI-Dienst für Dokumente: Stand**. Er beantwortet, ob Mistral oder das lokale Modell die Dokumente liest:

- **Gewählt** und darunter die drei Bedingungen für Mistral, je mit ✓ oder ✗: Parameter „KI-Dienst für Dokumente“ auf Mistral, Schlüssel `MISTRAL_API_KEY` in der `.env`, „KI im Posteingang“ oder „KI-Vorbelegung“ eingeschaltet. Bei einem ✗ steht darunter, was zu tun ist.
- **Schlüssel**: nur, ob er gesetzt ist, und seine letzten vier Zeichen.
- **Rückfall lokal**: Ist `KI_URL` gesetzt, liest Ollama, wenn Mistral scheitert. Ohne `KI_URL` erscheint stattdessen ein Fehler in der Spalte „KI“ der Dokumentliste.
- **Hintergrund**: Die Aufträge laufen im Hintergrunddienst, einem eigenen Container. Er meldet alle fünf Minuten, womit er liest. Steht dort etwas anderes als bei „Gewählt“ (rot), wurde der Container nach einer Änderung der `.env` nicht neu gestartet.
- **Aufrufe** im laufenden Monat: wie oft Fundus Mistral gefragt hat und mit wie vielen Seitenbildern. Mit Mistral liest ein Aufruf einen ganzen Eingang (bis zu 8 Seiten); Beleg- und Aufnahmevorschlag kosten danach keinen weiteren.
- **Zuletzt gelesen**: womit der jüngste Belegvorschlag gelesen wurde, z. B. `mistral-bild:mistral-medium-latest (Eingang)` (aus der Lesung im Eingang) oder `tesseract+ollama:qwen3:4b`.
- **Letzter Rückfall** und **Letzter Test** mit Uhrzeit und dem Grund, den Mistral nennt.

**Mistral testen** (oben rechts, nur mit dem Recht „Vereinsparameter ändern“) schickt einen erfundenen Text an Mistral und zeigt die Antwort oder den Fehler. Auf dem Server geht dasselbe mit `docker compose exec hintergrund php artisan fundus:ki-pruefen --testen`.

<img src="bilder/verwaltung-einrichtung-ki.png" alt="Einrichtung, Thema Dokumente & Ablage: Kasten KI-Dienst mit gewählt lokal, drei Bedingungen mit Haken und Kreuz, Schlüssel fehlt, Hintergrund liest lokal">

## Roter Streifen „Der Hintergrunddienst läuft nicht“

Fundus erledigt vieles im Hintergrund: E-Mails verschicken, das Vereinspostfach abrufen, Exporte erstellen, Dokumente mit KI lesen. Das macht ein eigener Dienst auf dem Server. Steht er, erscheint über jeder Seite ein roter Streifen, zum Beispiel „Der Hintergrunddienst läuft seit 14:02 Uhr nicht. E-Mails, Exporte, der Postfachabruf und KI-Lesungen bleiben liegen.“ Solange alles läuft, sieht man nichts.

Wer Benutzer verwalten darf, liest im Streifen auch, wie der Dienst auf dem Server wieder startet. Alle anderen werden gebeten, die Administration zu informieren. Was in der Zwischenzeit liegen geblieben ist, holt der Dienst nach dem Start von selbst nach; wartende E-Mails stehen bis dahin unter Post & Dokumente › Ausgang.

## Benutzer und Rollen

Benutzer, Rollen und Rechte stehen in **Verwaltung** im Menü-Reiter **Zugang** (Symbol mit zwei Personen) neben „Datenschutz“.

**Benutzer** zeigt alle Konten mit E-Mail, Rollen heute, ob ein zweiter Faktor eingerichtet ist, der zugehörigen Person und einer möglichen Sperre.

<img src="bilder/verwaltung-benutzer.png" alt="Benutzerliste mit Rollen und zweitem Faktor">

- **Benutzer anlegen**: Name und E-Mail. Die Person bekommt einen Link zum Setzen des Kennworts.
- **Person**: Jedes Konto gehört zu einer Person in Fundus. Erst dann kann sie zum Beispiel im Vorstand abstimmen.
- **Rolle beantragen**: Rolle, ab wann, optional bis wann, bei der Kassenprüfung der Prüfungszeitraum, und eine Begründung (etwa die Wahl).
- **Vertraulichkeit**: wann die Person die Verpflichtung auf Vertraulichkeit zuletzt bestätigt hat; das **i** nennt die Fassung.

**Rollen** zeigt alle vergebenen und beantragten Rollen. Eine beantragte Rolle wartet auf **Freigabe** durch eine zweite Person, normalerweise den Vorsitz; sie kann auch **abgelehnt** werden. Eine Rolle endet mit **Beenden** oder mit ihrem Bis-Datum. Niemand gibt sich selbst eine Rolle frei.

<img src="bilder/verwaltung-rollen.png" alt="Rollenliste mit einem Antrag, der auf Freigabe wartet">

### Verpflichtung auf Vertraulichkeit

Wer Mitgliederdaten sieht, muss nachweislich auf Vertraulichkeit verpflichtet sein (Art. 29 und 32 Abs. 4 DSGVO). Den Text trägt der Verein unter **Post & Dokumente › Einstellungen › Vorlagen (Rechtliches)** als „Verpflichtung auf Vertraulichkeit“ ein. Ab dann zeigt Fundus jeder Person beim nächsten Aufruf der Verwaltung zuerst diesen Text. Erst mit Häkchen und **Bestätigen und weiter** geht es zu den Daten. Ändert der Verein den Text ab einem neuen Tag, fragt Fundus alle noch einmal. Wer wann welche Fassung bestätigt hat, steht in der Benutzerliste und im Änderungsprotokoll. Solange kein Text eingetragen ist, fragt Fundus nicht.

Ein Beispiel für den Text: „Ich verarbeite personenbezogene Daten des Vereins nur, soweit meine Aufgabe es verlangt, und nur nach den Weisungen des Vorstands. Ich gebe sie nicht an Unbefugte weiter, auch nicht nach dem Ende meiner Aufgabe. Verstöße können nach Art. 83 und 84 DSGVO und § 42 BDSG geahndet werden.“

## Rechte

**Rechte** zeigt als Tabelle, welche Rolle welches Recht hat, nach Bereichen geordnet. Ein Häkchen heißt, die Rolle hat das Recht. Prüfrollen (Kassenprüfung, Betriebsprüfung, Steuerberatung) tragen den Zusatz „(nur lesend)“: Die Datenbank lässt ihnen kein schreibendes Recht zu. Unter **Rollen** steht derselbe Zusatz unter dem Rollennamen. Diese Seite können alle lesen; so sieht jeder, wen er für eine Aufgabe fragen muss.

Wer **Benutzerkonten und Rollen verwalten** darf, ändert die Matrix hier:

- **Rechte ändern …**: Rolle und *Gilt ab* wählen (heute oder später). Fundus hakt die Rechte an, die die Rolle an dem Tag hat; du setzt oder entfernst Häkchen und gibst eine Begründung an, etwa den Vorstandsbeschluss. Ist die Freigabe „Rollenvergabe“ eingeschaltet, ist das ein Antrag: Er steht oben als „Beantragt, noch nicht umgesetzt“ und in den Arbeitslisten unter **Rechteänderungen freigeben**. Eine zweite Person setzt ihn mit **Anträge entscheiden …** um oder lehnt ihn mit Grund ab; wer beantragt hat, kann ihn dort zurückziehen. Ist die Freigabe aus, gilt die Änderung sofort und steht in der Nachkontrolle. Erweiterst du die Rechte einer Rolle, die du selbst hast, setzt immer eine zweite Person um.
- **Eigene Rolle …** legt eine Rolle des Vereins an, etwa „Festausschuss“, mit Beschreibung und der Angabe, ob sie Fachdaten sieht und ob sie nur lesen darf. Sie beginnt ohne Rechte; die gibst du ihr danach mit „Rechte ändern …“. Vergeben wird sie wie jede andere Rolle unter **Benutzer**. **Eigene Rolle umbenennen …** ändert Bezeichnung und Beschreibung. Die festen Rollen von Fundus lassen sich nicht umbenennen.

<img src="bilder/verwaltung-rechte-aendern.png" alt="Dialog „Rechte ändern“ mit der Rolle Schriftführung und ihren angehakten Rechten">

Die Leitplanken gelten immer: Prüfrollen und „nur lesend“ bekommen kein schreibendes Recht, Rollen ohne Fachdaten keines auf Mitglieder, Geld oder Anträge.

<img src="bilder/verwaltung-rechte.png" alt="Rechtematrix: Rollen in Spalten, Rechte in Zeilen">

## Schnittstellen

**Schnittstellen** steht im Menü-Reiter **Zugang** neben Benutzern, Rollen und Rechten. Hier legt der Verein fest, welche fremde Anwendung Daten an Fundus schicken darf. Heute ist das die **Förderideen-Plattform**: Schülerinnen, Schüler und Lehrkräfte reichen dort Ideen ein, der Vorstand stimmt dort im Umlauf ab, und bewilligte Anträge schickt die Plattform an Fundus. Was ankommt, liegt im Eingangskorb unter [Post & Dokumente › Formulare](post-und-dokumente.md#förderanträge-der-förderideen-plattform) und ändert erst etwas, wenn jemand es übernimmt. Die Seite sehen alle, die Benutzerkonten verwalten dürfen (Administrator, Vorsitz).

<img src="bilder/verwaltung-schnittstellen.png" alt="Liste Schnittstellen mit der Förderideen-Plattform, Stand aktiv, einer erlaubten Adresse, zuletzt benutzt und einem Eingang">

- **Schnittstelle anlegen**: ein Name (unter ihm erscheinen die Eingänge) und optional **Erlaubte Adressen**. Fundus erzeugt dabei das Sicherheitstoken.
- **Token anzeigen** (Schlüssel in der Zeile) zeigt das Token mit **Kopieren**, dazu die Adresse und die Kopfzeile, die der Betreiber der Plattform braucht. Das Token gehört in die Einstellungen der Plattform, nicht in eine Mail oder einen Chat. Jedes Anzeigen steht im [Zugriffsprotokoll](#zugriffsprotokoll).
- **Neues Token erzeugen** (Pfeilkreis), etwa wenn der Betreuer der Plattform wechselt. Das bisherige Token gilt noch einige Tage (Vorgabe 7), damit die Plattform ohne Ausfall umstellen kann; das **i** am Stand nennt das Ende. Ist ein Token in falsche Hände geraten: 0 Tage.
- **Erlaubte Adressen** (Weltkugel): leer heißt, Aufrufe von überall werden angenommen, solange das Token stimmt. Mit Adressen (einzeln wie `203.0.113.5` oder als Netz wie `203.0.113.0/24`) nimmt Fundus nur Aufrufe von diesen Servern an.
- **Sperren** (Schloss) mit Grund: Danach weist Fundus jeden Aufruf mit dem Token ab. **Entsperren** lässt es wieder gelten.

<img src="bilder/verwaltung-schnittstellen-token.png" alt="Dialog Sicherheitstoken mit dem Token, dem Knopf Kopieren, der Adresse der Schnittstelle und der Kopfzeile Authorization: Bearer">

**Zuletzt benutzt** zeigt Zeitpunkt und Adresse des letzten Aufrufs, **Eingänge** die Zahl der Anträge, die über die Schnittstelle kamen. Anlegen, Ersetzen, Sperren und Adressen stehen im Änderungsprotokoll, das Token selbst nie. Was die Plattform schicken muss, beschreibt die technische Doku [Schnittstelle für Förderanträge](../technik/schnittstelle-foerderantraege.md).

## Änderungsprotokoll

Das **Änderungsprotokoll** (Verwaltung › Änderungen) zeigt jede Änderung an den Daten von Fundus: wer, wann, an welcher Tabelle und Zeile, was vorher und nachher stand, auf welchem Weg und warum. Die Seite sieht nur, wer das Recht **Protokoll sehen** hat. Das Protokoll selbst lässt sich nicht ändern: jede Zeile hängt kryptografisch an der vorigen (Prüfkette).

<img src="bilder/verwaltung-aenderungsprotokoll.png" alt="Änderungsprotokoll mit den neuesten Einträgen">

- **Spaltenfilter** unter den Überschriften grenzen nach Benutzer, Tabelle, Aktion, Quelle und Zeitraum ein; die Spalten lassen sich wie in jeder Liste ausblenden.
- *Was* deutet jeden Eintrag fachlich: Eine Änderung ab einem Tag besteht hier aus zwei Einträgen, „Anschrift beendet zum 30.06.2026“ (der bisherige Stand endet) und „Anschrift eingetragen ab 01.07.2026“ (der neue beginnt). Im Reiter **Änderungen** eines Partners sind beide zu einer Zeile „Anschrift geändert ab 01.07.2026“ zusammengefasst.
- Das Auge am Zeilenende öffnet den Eintrag mit allen geänderten Feldern und altem und neuem Wert, Verweise mit Namen statt Nummer.
- **Kette prüfen** rechnet die gesamte Prüfkette nach und meldet entweder „Kette in Ordnung“ mit der Zahl der Einträge oder die erste Abweichung. Das kann bei vielen Einträgen einen Moment dauern.
- **Wer** ist der angemeldete Benutzer. Läuft eine Änderung im Hintergrund (zum Beispiel eine Aussendung oder die Bearbeitung einer Portalanfrage), steht der Benutzer, der sie ausgelöst hat; bei einem Import der Name aus `--ersteller`. Ohne Benutzer steht „System“.
- Kennwörter und Zwei-Faktor-Geheimnisse stehen nicht im Klartext: Fundus zeigt nur, *dass* sie sich geändert haben. Die IBAN erscheint gekürzt und nur mit dem Recht **Bankdaten sehen**.

Zu einem einzelnen Partner zeigt der Reiter **Änderungen** in der [Partneransicht](mitglieder.md#partneransicht) nur dessen Einträge.

## Anmeldeprotokoll

Das **Anmeldeprotokoll** listet jede Anmeldung mit Zeitpunkt, Ergebnis, Konto, IP-Adresse und Browser, auch fehlgeschlagene Versuche. Es dient dem Datenschutz und der Sicherheit und wird nach einer festen Frist gelöscht.

<img src="bilder/verwaltung-anmeldeprotokoll.png" alt="Anmeldeprotokoll mit vier Anmeldungen">

## Sicherung

**Sicherung** zeigt, wann die letzte Sicherung des Servers gelaufen ist, ob sie vollständig war, wie groß sie ist und ob eine Kopie außer Haus liegt. Bleibt eine Sicherung aus, steht das rot oben auf der Seite. Eingerichtet wird die Sicherung auf dem Server selbst (technische Anleitung: [docs/technik/sicherung.md](../technik/sicherung.md)).

<img src="bilder/verwaltung-sicherung.png" alt="Seite Sicherung, noch ohne gemeldete Sicherung">

### Externe Ablage (Nextcloud)

Unten auf der Seite **Sicherung** steht der Stand der externen Ablage: **Dokumentablage** (Dokumente mit sprechendem Namen in der Nextcloud), **Vereins-Export** (einmal im Monat alle Daten lesbar als CSV und Excel) und **Import-Ordner** (Dateien, die von dort in den Posteingang kommen). Je Weg zeigt Fundus den letzten erfolgreichen Lauf, wie viel noch aussteht und ob ein Fehler aufgetreten ist. Ist die Nextcloud nicht erreichbar, versucht Fundus es später von selbst wieder. Erst wenn ein Weg länger als 24 Stunden gestört ist, erscheint **Ablage gestört** in den Arbeitslisten. Ist ein Lauf gerade gescheitert, nennt die Spalte **Stand** zuerst dessen Fehler, auch wenn zugleich Dateien schon länger warten. Steht dort **Nicht eingerichtet**, fehlt das Ziel in der `.env` des Servers; Läufe in der Liste darunter stammen dann aus der Zeit davor und sagen nichts über den heutigen Stand. Eingerichtet wird die Ablage auf dem Server ([docs/technik/ablage.md](../technik/ablage.md)); welche Ordner und Dateinamen entstehen, legen die Vereinsparameter `ablage.vorlage_*` fest.

Die Spalte **Freigabe** zeigt, ob das Konto von Fundus in der Nextcloud genau die richtigen Rechte hat. In **Dokumentablage** und **Vereins-Export** darf es nur **Erstellen**, damit es dort nichts überschreiben oder löschen kann; im **Import-Ordner** braucht es zusätzlich **Löschen**. Fundus liest die Rechte jede Nacht und sofort mit **Freigaben prüfen**. Dabei legt es nichts an und löscht nichts. ✔ heißt passt, ! ist ein Hinweis (z. B. „Teilen“ ist an, aber unnötig), ✖ heißt falsch: Der Text sagt, welches Häkchen in der Freigabe der Nextcloud zu setzen oder zu entfernen ist. Eine falsche Freigabe erscheint als **Ablage-Freigabe falsch** in den Arbeitslisten. Bei anderen Zielen als Nextcloud steht „nicht prüfbar“ (–).

<img src="bilder/verwaltung-sicherung.png" alt="Seite Sicherung mit dem Abschnitt Externe Ablage">

## Löschliste Ablage

Fundus darf in der Nextcloud nur Dateien anlegen, nie umbenennen, überschreiben oder löschen. Was dort weg muss, steht auf der **Löschliste Ablage**: Dateien von Dokumenten, die in Fundus gelöscht wurden, Vereins-Exporte, die älter als die eingestellten Generationen sind (Vorgabe 12), und nach einem Zurücksetzen der Einrichtung alle abgelegten Dokumente. Man löscht die Datei oder den Ordner in der Nextcloud von Hand und drückt dann **Gelöscht**. Fundus merkt sich, wer wann abgehakt hat, und vergisst den Dateinamen, weil darin Namen stehen können. Der Eintrag selbst bleibt als Nachweis stehen.

<img src="bilder/verwaltung-loeschliste-ablage.png" alt="Löschliste Ablage mit einem alten Vereins-Export">

## Löschliste

Personenbezogene Daten werden nicht ewig aufbewahrt. Die **Löschliste** zeigt Personen, deren Aufbewahrungsfrist abgelaufen ist, etwa einige Jahre nach dem Austritt, mit Anlass, Frist und einem möglichen Hinderungsgrund (offene Forderung, laufender Vorgang).

Auf der Liste stehen ehemalige Mitglieder, abgelehnte Aufnahmeanträge und Gäste von Veranstaltungen, außerdem Personen, die nie Mitglied waren:

| Anlass | fällig |
|---|---|
| Spender | 3 Jahre nach dem Ende des Jahres der letzten Spende; mit Zuwendungsbestätigung 10 Jahre nach dem Ende des Jahres der letzten Bestätigung |
| Helfer | 1 Jahr nach dem Ende des Jahres des letzten Dienstes |
| Förderantrag abgelehnt oder zurückgezogen | 3 Jahre nach dem Ende des Entscheidungsjahres; bewilligt 10 Jahre nach dem Ende des Jahres der letzten Auszahlung. Solange ein Antrag offen ist, steht die Person nicht auf der Liste |
| Interessent ohne Mitgliedschaft | 6 Monate nach der letzten Aktivität (angelegt, Notiz, E-Mail, Einwilligung) |

Hat jemand mehrere dieser Bezüge, gilt die späteste Frist. Bei Personen ohne Mitgliedschaft halten außerdem eine laufende Dauerspende, eine erteilte Einwilligung und die Zugehörigkeit zu einer Gruppe auf. Geschäftspartner mit Rechnung, Vertrag, Mandat oder Inventar und Verantwortliche für Veranstaltungen, Projekte oder Gruppen kommen so nicht auf die Liste. Die Fristen stehen im Katalog der Aufbewahrungsklassen. Ein reines Portalkonto hält nicht auf, auch keines, das nur per Anmeldelink entstand; ein Konto mit (früherer) Rolle in der Verwaltung hält auf, bis seine Zuordnung zur Person beendet ist. Gelöscht wird durch **Anonymisieren**: Reine Portalkonten werden dabei gesperrt, Name, E-Mail-Adresse und Kennwort entfernt; Name und Kontaktdaten verschwinden, Buchungen und Beschlüsse bleiben ohne Personenbezug erhalten. Das lässt sich nicht rückgängig machen. Die **Löschliste Dokumente** macht dasselbe für abgelegte Dokumente. **Gelöschte zeigen** listet die Nachweise gelöschter Dokumente: Nummer, Klasse, Eingang, Zahl der Versionen, Grund, Zeitpunkt und ob es nach Ablauf der Frist oder im Eingang gelöscht wurde. Den Titel gibt es danach nicht mehr. Wer gelöscht hat, steht im **i** für alle, die das Änderungsprotokoll sehen dürfen.

Oben auf der Löschliste löschen zwei Knöpfe auf einmal, was nach Frist fällig ist: **Bankdaten nach Frist löschen** (IBAN, BIC und Kontoinhaber, wenn alle Mandate widerrufen oder verfallen sind und die letzte Lastschrift mehr als 14 Monate zurückliegt) und **Abgelaufene Merkmalswerte löschen**. Die Zahl in Klammern sagt, wie viele es heute sind. Verlangt der Verein dafür eine **Zweitfreigabe** (Einstellung „Freigabe: Massenlöschung“, Vorgabe an), ist die Löschung erst beantragt: Fundus merkt sich, welche Datensätze heute fällig sind. Eine zweite Person mit „Löschliste freigeben“ entscheidet unter **Löschanträge entscheiden** und löscht genau diese, soweit sie dann noch fällig sind. Ohne Zweitfreigabe wird sofort gelöscht, und die Nachkontrolle meldet es. Eine einzelne Person **anonymisieren** geht immer ohne zweite Person.

## Wiederherstellungs- und Ausfalltest

**Verwaltung › Sicherung › Test erfassen** hält fest, wann eine Sicherung probeweise zurückgespielt wurde, wer dabei war und mit welchem Ergebnis. Beim Ausfalltest tut das die Vertretung ohne den Betreiber. Das Datum des letzten Tests steht neben der letzten Sicherung. Ist die Frist überschritten (Vereinsparameter, Vorgabe 4 und 13 Monate), erscheint ein Hinweis auf der Startseite.

## Betroffenenanfragen

Fragt jemand nach seinen Daten oder verlangt Löschung, Berichtigung, Einschränkung oder widerspricht, erfassen Vorsitz oder Datenschutz das unter **Verwaltung › Datenschutz › Betroffenenanfragen**. Fundus setzt die Frist auf einen Monat nach Eingang, warnt auf der Startseite ab dem eingestellten Tag (Vorgabe 21) und hält fest: **Identität** geprüft, **Maßnahmen**, informierte Empfänger, **Verlängern** (höchstens zwei Monate, mit Grund, nur vor Ablauf der Frist) und **Abschließen** mit Ergebnis. Ist die Identität geprüft, führt **Antworten** in die Partneransicht; dort geht die Antwort als Mail oder Brief mit Vorlage, Anhang und Freigabe im Ausgang hinaus. Beim Abschließen lässt sie sich aus dem Kommunikationsverlauf der Person wählen. Wer die Frist auch per E-Mail gemeldet haben will, schaltet im Profil die Zusammenfassung „Zu erledigen“ ein. Vor dem Abschluss muss die Identität geprüft sein. Solange eine Anfrage läuft, lässt sich die Person nicht anonymisieren. In der Liste steht unter der Person „Identität geprüft“ und unter der Frist „verlängert“; das **i** nennt, wer wann wie geprüft hat und den Grund der Verlängerung.

**Sperren** (Art. 18, 21) geht bei einer Anfrage mit verknüpftem Partner: Die Daten bleiben gespeichert, aber nur Kasse und Datenschutz sehen sie noch, und freiwillige Aussendungen entfallen. Für alle anderen fehlt die Person in Listen, Suche, Auswahlfeldern und Exporten. Wo eine Zeile bleiben muss, damit Summen und Bestände stimmen (Kontoumsätze, Spenden, Inventar, Ämter), steht statt des Namens **gesperrte Person**, der Betrag bleibt. Schon fertige PDF-Dateien ändern sich nicht. Pflichtpost wie die Einladung zur Mitgliederversammlung und Antworten an die Person bleiben möglich. **Sperre aufheben** beendet sie.

## Datenschutzinformation

Wer Mitglied ist oder per Lastschrift für jemanden zahlt, muss die Datenschutzhinweise des Vereins bekommen haben, und der Verein muss das belegen können (Art. 13, 14 und 5 Abs. 2 DSGVO). Das betrifft besonders alle Personen aus der Übernahme der Altdaten. **Verwaltung › Datenschutz › Datenschutzinformation** zeigt, wer die geltende Fassung noch nicht nachweislich bekommen hat, mit dem Grund (Mitglied, Kontoinhaber), ob eine E-Mail-Adresse da ist und wann die Person zuletzt informiert wurde.

- **Von selbst:** Jede Mail an eine Person, in deren Fuß der Link auf die Datenschutzhinweise steht, gilt als Information mit der Fassung vom Versandtag. Ein Rundbrief per Mail leert die Liste also für alle mit E-Mail-Adresse.
- **Von Hand:** **Vermerken …** in der Zeile oder, für alle markierten, **Als informiert vermerken …**, mit Tag, Weg (Brief, persönlich, Portal …) und einem Kommentar wie „Beilage zum Rundbrief 2/2027“. Der Filter **ohne E-Mail-Adresse** zeigt, wer einen Brief braucht.
- **Neue Fassung:** Ändert der Verein die Datenschutzhinweise ab einem neuen Tag (Post & Dokumente › Einstellungen › Vorlagen (Rechtliches)), stehen alle wieder auf der Liste, bis sie die neue Fassung bekommen haben. Die Spalte „Zuletzt informiert“ zeigt dann die alte.

Ein Vermerk lässt sich nicht ändern oder löschen. Je Person und Fassung zählt der erste. Die Startseite zählt die offenen unter „Datenschutzinformation fehlt“. Sehen und vermerken darf, wer Mitglieder ändern oder Betroffenenanfragen bearbeiten darf.

## Vereins-Export

Unter **Verwaltung › Vereins-Export › Export anfordern** stellt Fundus alle oder einzelne Bereiche als ZIP zusammen: Tabellen als CSV mit allen Zeitständen, Datenwörterbuch, Mitgliederliste, Kassenbuch je Geschäftsjahr, auf Wunsch alle Dokumente. Zweck und Kennwort (mindestens 12 Zeichen) sind Pflicht; Fundus speichert das Kennwort nicht. Der Export entsteht im Hintergrund und lässt sich danach sieben Tage (Vereinsparameter) von der Person laden, die ihn angefordert hat. Eine zweite Person braucht es nicht; wer wann welche Auswahl angefordert und geladen hat, steht im Änderungs- und im Zugriffsprotokoll. Das Archiv enthält Bankdaten im Klartext. Texte, die wie eine Formel beginnen (zum Beispiel „=“), haben in den CSV-Dateien ein vorangestelltes Hochkomma, damit Excel sie nicht ausführt.

## Zugriffsprotokoll

**Verwaltung › Datenschutz › Zugriffsprotokoll** zeigt, wer wann eine Liste exportiert, den persönlichen Datenexport genutzt oder Bankdaten einer Person angesehen hat. Niemand kann Einträge ändern oder löschen. Ein nächtlicher Lauf entfernt Ansichten nach einem Jahr und Exporte nach drei Jahren; die Fristen stehen unter Einstellungen bei „Rollen, Rechte, Anmeldung“. Sehen darf es, wer das Änderungsprotokoll sieht.

## Datenschutzvorfälle

Sind Daten in falsche Hände geraten, verloren oder verändert, meldet **jede Person mit Zugang** das unter **Verwaltung › Datenschutz › Datenschutzvorfälle › Vorfall melden**. Ab der Kenntnis laufen 72 Stunden. Vorsitz und Datenschutz sehen das Register, **bewerten** das Risiko, halten die **Meldung** an die Aufsichtsbehörde fest (Fundus liefert den Entwurf, meldet aber nicht selbst), vermerken bei hohem Risiko die Benachrichtigung der Betroffenen und **schließen** mit Ursache und Maßnahmen ab. Auch Vorfälle ohne Meldepflicht bleiben im Register. Das **i** an „Bekannt seit“ nennt, wer den Vorfall gemeldet und wer ihn bewertet hat.

---

[← 10. Post & Dokumente](post-und-dokumente.md) · [Weiter: 12. Mitgliederportal & Formulare →](portal.md)
