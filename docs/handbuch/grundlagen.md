[Handbuch](README.md) › 1. Grundlagen

# 1. Grundlagen

## Anmelden

Fundus läuft im Browser unter der Adresse, die der Verein eingerichtet hat, mit dem Zusatz `/verwaltung`. Angemeldet wird mit E-Mail-Adresse und Kennwort und danach mit einem **zweiten Faktor**: einem sechsstelligen Code aus einer Authenticator-App auf dem Handy. Der zweite Faktor ist für alle Verwaltungskonten Pflicht, weil Fundus Mitglieds- und Bankdaten enthält.

<img src="bilder/grundlagen-anmeldung.png" alt="Anmeldeseite von Fundus mit dem Vereinslogo">

Über dem Formular steht das Vereinslogo mit dem Schriftzug „Fundus“; nach der Anmeldung steht es oben links in der Seitenleiste.

- **Kennwort vergessen?** Über „Passwort vergessen?“ kommt ein Link per E-Mail.
- **Neues Konto:** Ein Administrator legt das Konto an. Die neue Person bekommt einen Link, setzt ihr Kennwort und richtet den zweiten Faktor ein. Rollen bekommt sie erst, wenn der Vorsitz sie freigibt (siehe [Kapitel 11](einrichtung-und-verwaltung.md#benutzer-und-rollen)).
- Jede Anmeldung, auch eine fehlgeschlagene, steht im Anmeldeprotokoll.
- Wer vor der Anmeldung eine bestimmte Seite aufgerufen hat (etwa über ein Lesezeichen), landet danach dort. Fehlt das Recht für diese Seite, geht es stattdessen auf die Startseite.

> Im Bild steht „Kurzname oder E-Mail“. Das gibt es nur in Test- und Vorführumgebungen, in denen man sich ohne zweiten Faktor mit `admin`, `vorsitz`, `kasse` oder `schrift` anmelden kann.

## Startseite

Nach der Anmeldung begrüßt die Startseite mit Namen und Datum. Oben rechts stehen die häufigsten Schritte: **Mitgliederliste**, **Wiedervorlage** und **Person anlegen**. Darunter liegen drei Spalten; man sieht nur, wofür man das Recht hat.

**Linke Spalte**

- **Posteingang**: wie viele Dokumente neu im Eingang liegen, darunter die fünf neuesten mit Eingangsdatum. Ein Klick auf den Titel öffnet die Vorschau, **Eingang →** die ganze Liste. Ist das Vereinspostfach angebunden, holt der farbige Knopf **E-Mails abrufen** im Kopf der Kachel neue Mails sofort ab (sonst alle fünf Minuten von selbst).
- **Meine Wiedervorlagen**: die offenen eigenen (auch die der eigenen Rollen), geordnet nach überfällig, heute, diese Woche, später und ohne Datum. Das Kästchen hakt ab, **später ▾** verschiebt auf morgen, in einer Woche oder in einem Monat. Unten legt die Zeile **Neue Wiedervorlage …** mit Titel und Enter schnell eine an. **Alle →** öffnet die [ganze Liste](#wiedervorlagen).
- **Nächste Termine** der kommenden zwei Wochen aus dem Kalender.
- **Zuletzt bearbeitet**: die Akten, an denen man in den letzten 30 Tagen etwas geändert hat.

**Mittlere Spalte: Zu erledigen**, was gerade ansteht, nach Bereichen geordnet: neue Dokumente, offene Aufnahmeanträge, fällige Mahnungen, Eigenbelege zum Bestätigen, offene Punkte nach einer Wahl, offene Anträge und mehr. Es stehen nur Listen mit Einträgen da; die leeren sind darunter eingeklappt. Jede Zeile ist ein Link auf die passende, schon gefilterte Liste.

**Rechte Spalte**

- **Kontenstände**: der Bestand jedes Geldkontos heute und darunter die Summe. Ein aufgelöstes Konto steht nur da, solange noch Geld darauf liegt. Ist der Bankabruf eingerichtet, startet der farbige Knopf **Umsätze abrufen** im Kopf der Kachel den Abruf sofort, ohne Rückfrage (siehe [Kassenbuch](kassenbuch.md#umsätze-direkt-von-der-bank-abrufen)). Die Kachel zeigt dann, dass die Bank gefragt wird, bittet bei Bedarf um die Freigabe in der TAN-App und meldet am Ende, wie viele Umsätze neu sind. Darunter steht, wann zuletzt abgerufen wurde.
- **Mitglieder** heute, mit der Veränderung seit 1. Januar; **Liste →** öffnet die Mitgliederliste.
- **Beiträge überfällig**: Summe der offenen, schon fälligen Forderungen und wie viele Personen es betrifft; **Forderungen →** öffnet die Forderungsliste.

Ab 1280 Pixel Breite stehen die drei Spalten nebeneinander. Auf schmaleren Bildschirmen rückt die rechte Spalte unter die linke, auf dem Handy steht alles untereinander.

<img src="bilder/grundlagen-start.png" alt="Startseite in drei Spalten: links Posteingang, Meine Wiedervorlagen und Termine, in der Mitte Zu erledigen, rechts Kontenstände, Mitglieder und überfällige Beiträge">

Was eine zweite Person freigeben muss, steht in Listen „… freigeben“ (Rollenanträge, Parameteranträge, Beitragssätze, Bankverbindungen, Auszahlungen, Ausbuchungen, Lastschriftläufe). Eigene Vorgänge zählen dort nicht mit, solange das Vier-Augen-Prinzip gilt: Sie wartet auf jemand anderen.

### Schrittleiste

Alle Abläufe mit mehreren Schritten (Lastschriftlauf, Beitragslauf, Einrichtungsassistent, Abnahme, Antrag, Versammlung, Aussendung) zeigen oben dieselbe Schrittleiste: erledigte Schritte mit Häkchen, der aktuelle Schritt farbig, die übrigen grau, entfallene durchgestrichen. Darunter steht **Nächster Schritt** in Klartext und, wenn eine zweite Person freigeben muss, „Wartet auf Freigabe durch eine zweite Person“. In Tabellen (etwa bei den Aussendungen) ist die Leiste kurz: Nur der aktuelle Schritt trägt seinen Namen, die anderen zeigen ihn beim Darüberfahren.

Unten links in der Seitenleiste stehen die eigenen Rollen von heute. Oben rechts öffnet der Kreis mit den Initialen das Menü mit Profil, zweitem Faktor, hellem oder dunklem Erscheinungsbild und Abmelden.

### Zusammenfassung per E-Mail

Wer möchte, bekommt die Liste „Zu erledigen“ auch per E-Mail an die Anmelde-Adresse. In der Mail stehen nur die Listen, in denen etwas offen ist, nach Bereichen geordnet wie auf der Startseite: Titel, Anzahl, in Klammern die Veränderung seit der letzten Zusammenfassung und ein Link, zum Beispiel „Kontoumsätze ohne Buchung: 12 (+4)“. Namen, Beträge oder Bankdaten stehen nicht drin. Ist nichts offen, kommt keine Mail.

Der Link führt direkt in die gefilterte Liste. Meist ist man zu der Zeit abgemeldet; dann fragt Fundus zuerst nach der Anmeldung mit zweitem Faktor und öffnet danach genau diese Liste.

Wie oft die Mail kommt, steht im Benutzermenü unten in der Seitenleiste unter **Profil**, Feld **Zusammenfassung „Zu erledigen“ per E-Mail**:

| Auswahl | Bedeutung |
|---|---|
| leer: wie für meine Rollen vorgesehen | was der Verein für die eigenen Rollen eingestellt hat; in Klammern steht, was das gerade heißt |
| keine | nie |
| werktags (Montag bis Freitag) | an jedem Werktag |
| täglich | jeden Tag, auch am Wochenende |
| wöchentlich | einmal in der Woche |

<img src="bilder/grundlagen-profil.png" alt="Profilseite mit dem Feld „Zusammenfassung ‚Zu erledigen‘ per E-Mail“">

Ohne eigene Wahl bekommen Kasse und Mitgliederverwaltung die Mail werktags um 7 Uhr, alle anderen Rollen keine. Das, die Uhrzeit und den Wochentag für „wöchentlich“ ändert der Verein unter Verwaltung › Einrichtung, Bereich Kommunikation („Zusammenfassung ‚Zu erledigen‘: …“). Hat ein Konto Rollen mit verschiedenen Vorgaben, gilt die häufigere.

## Wiedervorlagen

Eine Wiedervorlage erinnert daran, dass an einem Tag etwas zu tun ist, etwa „Nachweis Studium läuft ab“ oder „Versicherung prüfen“. **Start › Wiedervorlagen** zeigt sie als Liste; die Startseite die eigenen.

- **Zuständig** ist eine Person oder eine Rolle. Bei einer Rolle sehen alle, die sie gerade haben, die Wiedervorlage als eigene.
- **Woran** sie hängt: an einem Partner, Antrag, Thema, Beschluss, einer Sitzung, einem Dokument, einer Buchung, Veranstaltung oder einem Inventargegenstand. In diesen Akten legt der Knopf **Wiedervorlage** eine mit diesem Bezug an; die Zahl daran nennt die offenen. Der Name in der Spalte „Woran“ öffnet die Akte.
- **Wiederholung** monatlich, vierteljährlich oder jährlich: Beim Erledigen entsteht sofort die nächste. Ein Monatsende bleibt ein Monatsende (31.1., 28.2., 31.3. …).
- **Nur Vorstand**: sehen und bearbeiten nur Vorstandsmitglieder. An Themen, Beschlüssen und Sitzungen ist das immer so. Diese stehen auch unter [Vorstand › Aufgaben](vorstand.md#aufgaben).
- Je Zeile: **Erledigt**, **Später** (morgen, in einer Woche, in einem Monat, anderes Datum), **Ändern** und **Entfällt …** mit Grund (beendet auch die Wiederholung). Erledigte und entfallene stehen unter der Auswahl „Erledigt“ und lassen sich **wieder öffnen**.

Die Auswahl oben wechselt zwischen **Meine**, **Alle** und **Erledigt**. Fremde Wiedervorlagen sieht man nur, wenn man die Akte sehen darf, an der sie hängen. Anlegen und ändern kann jede Rolle mit fachlichen Daten; die Kassenprüfung sieht nur.

<img src="bilder/start-wiedervorlagen.png" alt="Liste der Wiedervorlagen mit Datum, Bezug und Zuständigkeit">

## Pflichtenkalender

Ein Verein hat Pflichten gegenüber Behörden, die nur selten anfallen und darum leicht vergessen werden: die Steuererklärung für die Gemeinnützigkeit, die Meldung an die Künstlersozialkasse, die GEMA-Anmeldung für Musik beim Schulfest, die Anzeige einer Tombola und Ähnliches. **Start › Pflichtenkalender** listet die Pflichten, die Fundus kennt, je mit Bereich, kurzer Erklärung und Link zur zuständigen Stelle (**Behörde ↗**). Die Liste ist eine Gedächtnisstütze und keine Rechtsberatung; was im Einzelfall gilt, sagt die Behörde.

- **Übernehmen …** macht aus einer Pflicht eine [Wiedervorlage](#wiedervorlagen). Der Dialog ist vorbelegt: der nächste vorgeschlagene Termin (mit Vorlauf vor der Frist, etwa 1.3. für die KSK-Meldung bis 31.3.), die Wiederholung, die übliche Rolle (z. B. Kasse) und die Erklärung mit Link als Bemerkung. Alles lässt sich vor dem Speichern ändern.
- Danach ist es eine gewöhnliche Wiedervorlage: Sie steht unter „Meine Wiedervorlagen“ auf der Startseite, lässt sich verschieben und erledigen; beim Erledigen entsteht die nächste. Die Steuererklärung für die Gemeinnützigkeit läuft jährlich, auch wenn das Finanzamt sie meist nur alle drei Jahre verlangt; in den übrigen Jahren die Wiedervorlage einfach erledigen.
- Pflichten ohne festen Termin (**bei Anlass**, etwa GEMA, Tombola, Ausschank) übernimmt man, wenn eine Veranstaltung ansteht; die Wiedervorlage gilt dann einmal.
- Die Spalte **Bei uns** zeigt, ob und wann die Pflicht das nächste Mal vorliegt, wer zuständig ist und wann sie zuletzt erledigt wurde. **Nicht mehr nötig …** lässt die Wiedervorlage mit Grund entfallen; die Pflicht steht dann wieder als „nicht übernommen“ da.
- Je Pflicht gibt es höchstens eine offene Wiedervorlage. Eigene Pflichten, die nicht im Katalog stehen, legt man als normale Wiedervorlage an.

Die Auswahl oben zeigt **alle**, nur die **übernommenen** oder die **nicht übernommenen** Pflichten. Übernehmen kann jede Rolle mit fachlichen Daten; die Kassenprüfung sieht nur.

<img src="bilder/start-pflichtenkalender.png" alt="Pflichtenkalender mit Pflichten, Erinnerungstermin und Stand im Verein">

## Navigation

Fundus hat keine Kopfzeile. Alles Feste steht in der **Seitenleiste** links: oben das Logo des Vereins mit „Fundus“ und daneben der Pfeil **‹**, der die Seitenleiste zu Symbolen zusammenklappt (Fundus merkt sich das im Browser); darunter die Bereiche; unten **Handbuch**, das **Benutzermenü** mit dem eigenen Namen (Profil, hell oder dunkel, Abmelden), die eigenen Rollen und der Stand von Fundus. Auf dem Handy ist die Seitenleiste eingeklappt; das Symbol **☰** oben links öffnet sie.

Die Seitenleiste ordnet Fundus nach Arbeitsabläufen:

| Bereich | Reiter | Zahnrad-Menü „Einstellungen“ |
|---|---|---|
| Start | Zu erledigen | |
| Post & Dokumente | Eingang, Ablage, Postausgang | Vorlagen, Automatische Nachrichten, Dokumentklassen, Portal-Dateien |
| Mitglieder | Mitglieder, Partner, Gruppen, Nach Austritt, Stammdatenpflege, Jubiläen | Mitgliedsarten, Merkmale, Partnerrollen |
| Beiträge & Lastschrift | Vereinbarungen & Mandate, Beitragslauf, Lastschrift, Zahlungseingänge, Mahnungen, Beitrag geändert, Kontoänderungen, Rechnungen | Beitragssätze, Mahnstufen, Leistungsarten, Leistungsvereinbarungen |
| Kassenbuch | Kontoumsätze, Kassenbuch, Belege, Auslagen, Kontoabgleich, Projekte, Rücklagen, Abschluss, Nachkontrolle | Geldkonten, Kategorien, Aufteilungsschlüssel, Belegarten |
| Spenden | Spenden, Dauerspenden, Bestätigungen | Bescheide |
| Vorstand & Anträge | Themen, Besetzung, Aufgaben, Sitzungen, Abstimmungen, Nach der Wahl, Beschlüsse, Anträge, Versammlungen, Regelwerke | Gremien & Ämter, Förderstufen, Formularfassungen, Stimmrecht der MV |
| Vereinsleben | Veranstaltungen, Kalender, Inventar, Anschaffungen, Bestandsbestätigung | |
| Berichte | Statistik, Steuer und Finanzen, Haushaltsplan, Vermögen, Kassenprüfung, Jahresbericht, System, Unterlagen | |
| Verwaltung | Einrichtung, Sicherung, Änderungen, Anmeldeprotokoll, Vereins-Export, Menü „Datenschutz“ (Löschliste, Löschliste Dokumente, Löschliste Ablage, Datenschutzinformation, Betroffenenanfragen, Datenschutzvorfälle, Zugriffsprotokoll), Menü „Zugang“ (Benutzer, Rollen, Rechte) | nach der Abnahme Einrichtungsassistent und Abnahme |
| Handbuch | dieses Handbuch ([Handbuch in Fundus](#handbuch-in-fundus)) | |

Innerhalb eines Bereichs wechselt man über die **Reiter** ganz oben links. Sie folgen dem Arbeitsablauf. Ein Reiter mit einer Zahl hat offene Punkte: dieselben wie unter „Zu erledigen“ auf der Startseite. Fährt man mit der Maus darüber, stehen die Listen da. Nach einer eigenen Änderung zählen die Reiter sofort neu: Erledigt man den letzten Punkt, verschwindet die Zahl mit dem Klick. Was andere ändern, zeigt die Zahl spätestens nach 30 Sekunden; die Startseite zählt immer neu. In Verwaltung fassen die grauen Menü-Reiter **Datenschutz** und **Zugang** zusammengehörige Seiten zusammen.

### Person suchen

Ganz oben in der Seitenleiste steht das Feld **Person suchen** (Tooltip: Strg + K). Wer eine Person sucht, muss dafür nicht erst Mitglieder oder Partner öffnen und Filter lösen: Name (auch ein früherer), Partner- oder Mitgliedsnummer (zum Beispiel „M-00042“ oder nur „42“), E-Mail-Adresse oder Ort tippen, darunter erscheinen bis zu acht Personen mit Nummer, Mitgliedsnummer und Ort. Ein Klick öffnet die Partneransicht. Wer Bankdaten sehen darf, findet eine Person auch über die ganze IBAN oder ihre letzten 4 bis 10 Ziffern; der Treffer sagt dann „IBAN DE89 … 3000“.

Darunter steht, solange Nachrichten auf die Freigabe warten, der gelbe Hinweis **✉ … im Ausgang**; ein Klick öffnet den [Ausgang](post-und-dokumente.md#ausgang).

<img src="bilder/grundlagen-schnellsuche.png" alt="Seitenleiste mit dem Feld Person suchen, darunter drei Treffer zum Namen Zeller">

Mit der Tastatur: **Strg + K** springt von überall in das Feld, auch aus einem anderen Eingabefeld heraus (auf dem Mac ⌘ + K). **↓** und **↑** wählen einen Treffer, **Enter** öffnet ihn (ohne Auswahl den ersten), **Esc** leert das Feld. Ist die Seitenleiste eingeklappt, klappt Strg + K sie auf. In der installierten App steht das Feld oben in der Titelleiste ([Fundus als App](#fundus-als-app)). Das Feld sehen alle, die Mitglieder sehen dürfen; gesperrte Personen (Datenschutz) erscheinen nur für Kasse und Datenschutz.

### Zahnrad: Einstellungen des Bereichs

Ganz rechts in der Reiterleiste steht in jedem Bereich ein **Zahnrad** mit dem Wort „Einstellungen“ (bei schmalem Fenster nur das Zahnrad). Ein Klick öffnet ein Menü in drei Teilen:

- **Listen im Bereich …:** die Seiten, auf denen man einmal einrichtet, was der Verein braucht (Mitgliedsarten, Geldkonten, Vorlagen …). Sie stehen nicht als eigene Reiter da, damit die Reiterleiste nur die Arbeit zeigt. Ist eine davon offen, ist das Zahnrad hervorgehoben. Wo das Handbuch einen Weg wie „Mitglieder › Einstellungen › Mitgliedsarten“ nennt, liegt die Seite in diesem Menü; welche es sind, steht in der Tabelle oben.
- **Werte für diese Seite:** die Werte der [Einrichtung](einrichtung-und-verwaltung.md#einrichtung-vereinsparameter), die auf der geöffneten Seite wirken, z. B. bei den Mitgliedern Mindestalter und Kündigungsfrist. Ein Klick öffnet sie in einem Dialog; es sind dieselben Werte wie in der Einrichtung, nur am Ort. Ändern darf sie, wer das Recht „Vereinsparameter ändern“ hat; sonst ist der Eintrag ausgegraut. Seiten ohne solche Werte haben diesen Teil nicht.
- **Alle Einstellungen des Vereins …** führt zu Verwaltung › Einrichtung.

<img src="bilder/grundlagen-einstellungen.png" alt="Kassenbuch mit geöffnetem Zahnrad-Menü rechts in der Reiterleiste: Listen Geldkonten, Kategorien, Aufteilungsschlüssel, Belegarten, darunter Werte für diese Seite und Alle Einstellungen des Vereins">

<img src="bilder/grundlagen-zahnrad.png" alt="Dialog „Werte für diese Seite“ über der Mitgliederliste mit den Gruppen Mitgliedschaft und Kündigung, Streichung, Ausschluss">

Die Reiter haben in allen Bereichen dieselbe Größe. Sie und die Tabellen sind so eng gesetzt, dass sie auf einem 14-Zoll-Laptop ohne Seitwärtsrollen und ohne zweite Reiterzeile Platz haben, auch wenn das Browserfenster nur 1280 Pixel breit ist (etwa bei Windows mit 150 % Skalierung). Wer mehr Platz braucht, klappt die Seitenleiste mit dem Pfeil **‹** oben neben „Fundus“ zu Symbolen zusammen.

## Fundus als App

Die Verwaltung lässt sich wie ein Programm installieren. Sie öffnet sich dann in einem eigenen Fenster ohne Adressleiste und Browser-Reiter, hat ein eigenes Symbol (das Vereinslogo) in Taskleiste, Dock oder auf dem Startbildschirm und lässt sich mit Alt + Tab wie jedes Programm anwählen. Es ist dieselbe Fundus-Verwaltung mit derselben Anmeldung, kein zweites Programm: Was man darin tut, steht sofort auch im Browser.

**Installieren:**

- **Chrome oder Edge am Rechner:** Fundus öffnen und anmelden. Rechts in der Adressleiste erscheint ein Symbol „App installieren“ (Bildschirm mit Pfeil); alternativ im Menü **⋮ › Streamen, speichern und teilen › Seite als App installieren** (Chrome) bzw. **… › Apps › Diese Website als App installieren** (Edge).
- **Safari am Mac:** **Ablage › Zum Dock hinzufügen**.
- **iPhone und iPad:** in Safari **Teilen › Zum Home-Bildschirm**.
- **Android:** in Chrome **⋮ › Zum Startbildschirm hinzufügen** bzw. **App installieren**.
- **Firefox** installiert keine Web-Apps; dort bleibt Fundus im Browser-Reiter.

Die Installation geht nur, wenn Fundus über **https://** läuft (beim Verein der Fall). Entfernen lässt sich die App wie jedes Programm oder in Chrome unter **⋮ › Fundus deinstallieren**.

**Titelleiste:** In Chrome und Edge am Rechner nutzt Fundus die Titelleiste des Fensters: Links stehen Logo und Pfeil der Seitenleiste, in der Mitte **Person suchen**, rechts die Fensterknöpfe des Systems. Die freie Fläche der Leiste zieht das Fenster wie gewohnt. Über den kleinen Pfeil neben den Fensterknöpfen schaltet man auf eine normale Titelleiste um; dann steht „Person suchen“ wieder oben in der Seitenleiste. Auf dem Mac stehen die Fensterknöpfe links, Logo und Pfeil rücken daneben. Die Reiter bleiben direkt unter der Titelleiste.

<img src="bilder/grundlagen-titelleiste.png" alt="Fundus als App: oben die Titelleiste mit dem Feld Person suchen und Treffern zum Namen Zeller, rechts die Fensterknöpfe (angedeutet), darunter die Reiter der Mitglieder">

**Ohne Verbindung:** Fundus arbeitet nur mit Verbindung zum Server, damit alle dieselben, aktuellen Daten sehen und jede Änderung im Änderungsprotokoll steht. Fehlt das Netz beim Öffnen einer Seite, zeigt die App „Keine Verbindung zum Server“ mit dem Knopf **Neu laden**.

**Was auf dem Gerät bleibt:** Die App speichert nur Programmteile (Skripte, Schriften, Symbole), damit sie schneller startet, nie Seiten oder Daten des Vereins. Beim **Abmelden** leert Fundus zusätzlich den Zwischenspeicher des Browsers.

**Schneller wechseln:** Auch im Browser lädt ein Klick auf einen Bereich, einen Reiter oder einen Treffer der Personensuche nur noch den Inhalt nach, nicht die ganze Seite; oben läuft dabei ein dünner Fortschrittsbalken. Dateien, PDFs und Exporte öffnen sich wie bisher.

**Dateien ansehen:** Ein Klick auf eine Datei in einer Akte oder Liste (Anlagen eines Antrags, Anhänge einer gesendeten Nachricht, Formular-Anlagen, Belege, Rechnungen, Zuwendungsbestätigungen, Regelwerke, Portaldateien, Dokument am Vorstandsthema) öffnet sie im Fenster über der Seite, mit derselben Vorschau wie unter [Post & Dokumente › Ansehen](post-und-dokumente.md#ansehen-und-einordnen): PDF und Bilder, E-Mails und E-Rechnungen lesbar. Unten stehen **Herunterladen**, **In neuem Tab öffnen** (wo der Browser die Datei zeigt) und **Unter Dokumente öffnen**. Ein Mittelklick auf den Link öffnet die Datei wie früher in einem neuen Tab.

## Tabellen

Fast jede Seite ist eine kompakte Tabelle, ähnlich einer Excel-Liste. Über der Tabelle steht in Klartext, was gerade gezeigt wird, zum Beispiel „Mitglieder am 20.11.2026 · laufend (beantragt, aktiv, ruhend) · 25 Treffer“.

<img src="bilder/mitglieder-liste.png" alt="Mitgliederliste mit Suchfeld, Filtern und Stichtag">

- **Suche:** Das Suchfeld durchsucht die wichtigsten Spalten. Es versteht dieselbe Suchsprache wie alle Suchfelder ([Suchen und Filtern](#suchen-und-filtern)); das **(i)** hinter dem Feld fasst sie zusammen.
- **Sortieren:** Klick auf den Spaltenkopf.
- **Spaltenfilter:** Das Trichtersymbol im Spaltenkopf öffnet einen Filter wie in Excel: Werte anhaken, Text suchen oder einen Zeitraum wählen. Ein aktiver Filter ist farbig und steht oben unter „Aktive Filter“; das × nimmt ihn wieder heraus. Jede Liste hat diese Trichter.
- **Öffnen:** Ein Klick auf eine Zeile macht dasselbe wie ihr Knopf **Ansehen** oder **Öffnen**, in jeder Liste mit einem solchen Knopf. Unterstrichene Angaben und Links in der Zeile haben ihr eigenes Ziel.
- **Zwei Angaben in einer Zelle:** In breiten Listen stehen zusammengehörige Angaben übereinander, die zweite klein und grau, zum Beispiel im Kassenbuch das Datum über der Art oder in den Kontoumsätzen die Gegenpartei über dem Verwendungszweck. Der Spaltenkopf zeigt dann beide Namen untereinander, jeden mit eigenem Trichter.
- **Namen von Personen** sind in allen Listen ein Link; der Partner öffnet sich rechts in der Seitenleiste ([Links und Sprünge](#links-und-sprünge)). Bei einem Zahlungseingang oder Kontoumsatz gilt das nur, wenn der Zahler feststeht: Eine Zahlung ist ihm zugeordnet, oder nur ein Partner hat dieses Konto. Dasselbe gilt für die Partnernummer im Zugriffsprotokoll. Ohne das Recht, Mitglieder zu sehen, ist der Name kein Link.
- **Nur ein Partner:** Kommt man aus der Partneransicht (etwa über „ältere Spenden“ oder „Zahlungseingänge“), zeigt die Liste nur seine Zeilen. Oben steht dann der Knopf **Nur: Name ×**; ein Klick darauf zeigt wieder alle. Das geht in Spenden, Zuwendungsbestätigungen, Mahnungen, Zahlungseingängen, Kassenbuch, Ausgang, Postausgang, Rechnungen, Auslagen und Guthabenrückzahlungen.
- **Lange Texte** enden nach einer festen Breite mit „…“. Beim Zeigen auf die Zelle erscheint der ganze Text.
- **Spalten:** Das Symbol mit den drei Balken blendet Spalten ein und aus.
- **Aktionen an der Zeile:** Was man mit einem Eintrag tun kann, steht rechts in der Zeile, in breiten Listen als Symbol; beim Zeigen darauf nennt ein Tooltip die Aktion („Ändern ab …“, „Beenden …“). Ein Menü **⋯** gibt es nur noch für Seltenes (etwa Verlauf und Druck bei Veranstaltungen) und in der Kassenbuchliste, die einzeilig bleiben soll.
- **Mehrere Zeilen auf einmal:** Wo es sinnvoll ist, steht vor jeder Zeile ein Kästchen; das Kästchen im Kopf markiert alle Zeilen der Seite. Sobald etwas markiert ist, erscheinen über der Tabelle die Aktionen für die markierten Zeilen, siehe [Mehrfachauswahl](#mehrfachauswahl).
- **Gespeicherte Filter:** In der Mitgliederliste lassen sich Filter unter einem Namen speichern, für sich selbst oder für den ganzen Verein.
- **Seiten:** Unten wählt man, wie viele Zeilen eine Seite zeigt.

<img src="bilder/grundlagen-spaltenfilter.png" alt="Geöffneter Spaltenfilter in der Spalte „Ort“">

### Mehrfachauswahl

Links in jeder Zeile steht ein Kästchen. Wer Zeilen markiert, sieht oben, wie viele es sind, und in der Leiste die Knöpfe, die für alle Markierten gelten.

<img src="bilder/grundlagen-mehrfachauswahl.png" alt="Mitgliederliste mit zwei markierten Zeilen und den Knöpfen für die Markierten">

Für die markierten Zeilen tut eine Sammelaktion dasselbe wie der Knopf in jeder einzelnen Zeile, mit denselben Regeln. Passt eine Zeile nicht, etwa weil sie schon erledigt ist, eine zweite Person freigeben muss oder kein Versandweg da ist, überspringt Fundus sie und macht mit den anderen weiter. Am Ende steht **eine** Meldung, zum Beispiel „7 Mahnungen erzeugt“ und darunter „2 übersprungen“ mit dem Grund je Zeile. Diese Meldung bleibt stehen, bis man sie schließt. Nachrichten entstehen immer im **Ausgang** und gehen erst nach der Freigabe hinaus; die Meldung hat dann einen Knopf **Zum Ausgang**.

| Liste | Aktionen für Markierte |
|---|---|
| Mitglieder, Partner | Nachricht schreiben …, Wiedervorlage …, (Mitglieder:) Markierte ändern …, Kündigungsbestätigung anders erledigt … |
| Jubiläen | Glückwunsch schreiben …, Wiedervorlage … |
| Gemeinsamkeiten (gleiche E-Mail, gleiche IBAN) | So lassen |
| Nach Austritt | Vereinbarungen beenden, Mandate widerrufen … |
| Start › Wiedervorlagen, Vorstand › Aufgaben | Erledigt, Später …, Entfällt … |
| Start › Pflichtenkalender | Übernehmen … |
| Beiträge › Vereinbarungen & Mandate | Neues Mandat erbitten |
| Beiträge › Mahnungen | Mahnen …, Ohne Nachricht vermerken …, Mahnsperre …, Ausbuchen …, Ausbuchungen freigeben / ablehnen … |
| Beiträge › Guthaben zurückzahlen | Freigeben, Ablehnen … |
| Kassenbuch › Auslagen | Freigeben, Ausgezahlt … |
| Spenden | Danken, Bestätigen |
| Zuwendungsbestätigungen, Rechnungen | Versenden (schon verschickte bleiben aus) |
| Post › E-Mails | Zuordnung bestätigen, Partner zuordnen … |
| Post › Formulareingänge | Erledigt, Ablehnen … |
| Post › Briefstapel | Neu gefasste freigeben, Gedruckt …, Zur Post … |
| Verwaltung › Benutzer | Sperren … (das eigene Konto nie) |
| Verwaltung › Löschliste Dokumente / Ablage | Löschen … (nur „jetzt löschbar“) bzw. Gelöscht |
| Vorstand › Parameter prüfen | Unverändert geprüft |

Dazu kommen die älteren Sammelaktionen in Kontoumsätzen, Kassenbuch, Dokumenten, Ausgang, Gruppen, Anmeldungen, Inventar, Adressabgleich, Lastschrift und Datenschutzinformationen.

**Nachricht schreiben …** schreibt an jede markierte Person eine persönliche Nachricht mit demselben Betreff und Text; Platzhalter wie `{{briefanrede}}` setzt Fundus je Person ein. Ob Mail oder Brief, entscheidet die Kanalwahl wie beim Schreiben an eine Person. **Testmail an mich** schickt vorher die Nachricht an die erste markierte Person an die eigene Adresse. Für viele Empfänger nach einem gespeicherten Filter bleibt die Aussendung der richtige Weg ([Post und Dokumente](post-und-dokumente.md)).

Bewusst ohne Mehrfachauswahl sind Listen, in denen jeder Fall eigenes Hinsehen braucht (Dubletten, Kontoänderungen, Zahlungseingänge zuordnen, Belege bestätigen), Kataloge und Akten wie Abstimmungen oder Sitzungen.

## Suchen und Filtern

Alle Suchfelder sprechen dieselbe Sprache: das Feld über einer Liste, der Text im Trichter einer Spalte, **Person suchen** (Strg + K) und die Suche in Auswahlfeldern. Groß- und Kleinschreibung spielt nie eine Rolle.

| Eingabe | findet | Beispiel |
|---|---|---|
| Wort | alles, was das Wort enthält, gleich wie geschrieben: ä = ae, ß = ss, é = e | `müller` findet auch „Mueller“, `strasse` auch „Straße“, `jose` auch „José“ |
| mehrere Wörter | Zeilen, die alle Wörter enthalten | `anna mannheim` |
| `*` und `?` | beliebig viele bzw. genau ein Zeichen, am Anfang eines Wortes | `schmi*` findet „Ina Schmidt“, `m??er` „Maier“ und „Meyer“ |
| `"…"` | genau diese Wortfolge | `"Am Markt"` |
| `-wort` | Zeilen ohne das Wort | `-mannheim` |
| `=wert` | genau diesen Wert, nicht nur enthalten | `=42` findet Nummer 42, nicht 142 |
| Liste mit `;` oder eingefügte Zeilen | eine der Angaben | `M-00012; M-00034; M-00056` oder eine Spalte Mitgliedsnummern aus Excel einfügen |
| `>`, `<`, `..` | Bereich bei Zahl, Betrag und Datum | `>100`, `10..50`, `1.1.2026..31.3.2026` |
| `(leer)` | Zeilen ohne Eintrag | |
| `~wort` | auch ähnlich Geschriebenes | `~schmitt` findet „Schmidt“ |

**Ähnliche Treffer:** Suchfelder finden bei einem Wort ab vier Buchstaben (ohne Ziffern) von selbst auch ähnlich Geschriebenes, etwa einen Tippfehler im Namen. Diese Treffer stehen unter den genauen; „Person suchen“ kennzeichnet sie mit **ähnlich**. Im Trichter einer Spalte gilt „ähnlich“ nur mit `~`, damit ein Filter genau bleibt. Wie ähnlich ein Treffer sein muss, stellt der Verein unter Verwaltung › Einrichtung mit „Suche: ähnliche Treffer ab“ ein (Vorgabe 60 %; höher heißt strenger).

## Links und Sprünge

Fundus folgt einer Regel, wohin ein Klick führt:

- **Partner** öffnen sich rechts in der **Seitenleiste** über der Liste oder dem Fenster. Was man gerade tut, bleibt stehen: Filter, Position in der Liste, Eingaben im Dialog. **×** oder Esc schließt die Seitenleiste, **Ganze Ansicht öffnen** wechselt zur Partneransicht.
- **Buchung, Beleg, Dokument und Kontoumsatz** öffnen sich im **Fenster über der Seite**.
- **Arbeitsbereiche** (ein Lastschrift- oder Beitragslauf, eine Akte, eine auf einen Partner eingeschränkte Liste) sind ein **Seitenwechsel**; die Zurück-Taste des Browsers führt zurück.
- **Neuer Tab** nur, wenn man ihn will: mit gedrückter **Strg**-Taste (Mac: ⌘) oder der mittleren Maustaste. Von selbst öffnen nur Druckansichten, Dateien und Seiten außerhalb von Fundus einen neuen Tab.

Die Abläufe sind miteinander verbunden: Aus dem Mitgliedskonto geht es zu Zahlung, Lastschriftlauf, Rücklastschrift, Mahnung und Beschluss; der Beitragslauf führt zum Lastschriftlauf und dieser zurück zu seinen Beitragsläufen und zur Sammelgutschrift im Kassenbuch; eine Rechnung zu ihrer Zahlung, ein Beschluss zu seinen Ausbuchungen. Die Einzelheiten stehen bei den Bereichen.

## Tastatur

Fundus lässt sich mit wenigen Tasten bedienen, ohne zur Maus zu greifen. **?** zeigt die Übersicht aller Tasten; sie steht auch im Benutzermenü unter **Tastenkürzel**.

<img src="bilder/grundlagen-tastatur.png" alt="Fenster „Tastenkürzel“ über der Mitgliederliste">

- **In einer Liste:** **↓** und **↑** markieren eine Zeile (sie bekommt einen farbigen Rahmen), **Enter** öffnet sie. In Listen ohne Fenster „Ansehen“ startet Enter den nächsten Schritt der Zeile: in **Kassenbuch › Kontoumsätze** „Buchen“, in **Kassenbuch › Belege** „Umsatz zuordnen“ bzw. bei einem Eigenbeleg „Bestätigen“. **/** springt ins Suchfeld, **N** öffnet „… anlegen“ der Liste, zum Beispiel „Beschluss erfassen“.
- **Im Fenster „Ansehen“:** **←** und **→** zeigen den vorigen bzw. nächsten Eintrag, in der Reihenfolge und mit den Filtern der Liste, auch über die Seitengrenze hinweg. Unten im Fenster stehen dafür die Knöpfe **‹** und **›**. So lassen sich etwa Buchungen, Beschlüsse, Formulareingänge, Mails im Vereinspostfach, der Ausgang oder Einträge im Änderungsprotokoll nacheinander durchsehen, ebenso eingeordnete Dokumente. Fenster zum Bearbeiten blättern nicht, damit keine Eingabe verloren geht; darum blättert ein Dokument, das noch eingeordnet werden kann, nicht.
- **In der Partneransicht:** Kommt man aus der Mitglieder- oder Partnerliste, blättern **←** und **→** (oder **‹** **›** neben dem Namen) zum vorigen bzw. nächsten Eintrag dieser Liste. Der offene Reiter bleibt. Der Tooltip sagt, an welcher Stelle der Liste man ist, etwa „hier 12 von 340“.
- **Speichern:** **Strg + Enter** oder **Strg + S** speichert ein Fenster oder Formular, auch während der Cursor noch in einem Textfeld steht (auf dem Mac ⌘ statt Strg).
- **… und nächste:** In Fenstern mit einem Knopf „… und nächste“ löst **Strg + Enter** diesen Schritt aus: **Festschreiben und nächste** im Fenster einer Buchung, **Buchen und nächster** in „Umsatz buchen“, **Freigeben und nächste** im Ausgang. So arbeitet man eine Liste ohne Maus ab. **Strg + S** speichert dort weiter nur. Fehlt das Recht (Knopf ausgegraut), tut Strg + Enter nichts anderes als sonst.
- **Person suchen:** **Strg + K** springt ins Suchfeld oben in der Seitenleiste, in der installierten App ins Feld in der Titelleiste ([Person suchen](#person-suchen)).
- **Reiter wechseln:** **Alt + 1** bis **Alt + 9** öffnet den ersten bis neunten Reiter des Bereichs, in Mitglieder etwa Alt + 2 die Partnerliste. Menü-Reiter wie „Datenschutz“ zählen mit und klappen auf; das Zahnrad zählt nicht. Fährt man mit der Maus über einen Reiter, steht seine Taste da. **Hält man Alt** einen Moment gedrückt, steht über jedem der ersten neun Reiter seine Taste („Alt+1“, „Alt+2“ …); beim Loslassen verschwinden die Schilder wieder. Warum nicht Strg + Ziffer: Damit wechseln die gängigen Browser unter Windows und Linux ihre eigenen Reiter, und Fundus kann das nicht verhindern. Unter Linux nehmen manche Browser auch Alt + Ziffer für sich; dann wirkt die Taste dort nicht.

Eine Taste wirkt wie ein Klick auf den Knopf: Fehlt das Recht, ist der Knopf ausgegraut und die Taste tut nichts. Tasten ohne Strg wirken nicht, solange der Cursor in einem Eingabefeld steht. Wer sie gar nicht will (etwa mit Spracheingabe), schaltet sie in der Übersicht ab, Alt + Ziffer gleich mit; das gilt für den Browser, in dem man es einstellt.

<img src="bilder/grundlagen-alt-hinweise.png" alt="Mitgliederliste mit gedrückter Alt-Taste: über den Reitern stehen Schilder Alt+1 bis Alt+7">

## Fenster zum Bearbeiten

Fenster gibt es in drei Breiten: schmal für eine Rückfrage, normal für ein Formular, breit für Vorschau und Tabellen. Begründung, Grund und Kommentar sehen überall gleich aus; ein Feld „Anlass“ wird von selbst zur Pflicht, wenn eine Änderung weiter zurückwirkt, als der Verein ohne Begründung zulässt.

Der Hauptknopf unten links heißt, was er tut, z. B. **Freigeben** oder **Bestätigung ausstellen**; rechts daneben steht **Abbrechen**. Ist er rot, lässt sich der Schritt danach nicht einfach zurücknehmen, etwa beim Festschreiben, Löschen oder Abschließen. Eine Rückfrage sagt immer dazu, was danach gilt.

Felder, die man in einem Fenster geändert hat, sind dezent blau hinterlegt und tragen einen Punkt vor der Beschriftung. Wer den alten Wert zurückholt, verliert die Markierung wieder.

Ist etwas geändert und noch nicht gespeichert, fragt Fundus nach, bevor es die Eingaben verwirft: beim Schließen mit **Esc**, mit dem **X**, mit **Abbrechen** oder **Schließen** unten im Fenster und mit einem Klick neben das Fenster, ebenso beim Neuladen der Seite, beim Schließen des Browser-Tabs und beim Wechsel auf eine andere Seite. **OK** verwirft, **Abbrechen** lässt das Fenster offen. Ohne Änderung schließt ein Fenster wie gewohnt sofort, und nach dem Speichern fragt Fundus nicht. Ein offenes Auswahlfeld schließt Esc zuerst selbst, ohne Frage.

## Stichtag und Verlauf

Stammdaten haben in Fundus eine **Gültigkeit**: Eine neue Anschrift gilt *ab* einem Tag, der alte Wert bis zum Vortag. Darum fragt Fundus beim Ändern immer „ab wann?“. Ein Datum in der Zukunft ist erlaubt, etwa für einen angekündigten Umzug.

Mit dem Knopf **Stichtag** sieht man eine Liste so, wie sie an einem anderen Tag war oder sein wird. „Stichtag: heute“ ist der Normalfall.

<img src="bilder/grundlagen-stichtag.png" alt="Dialog „Stichtag“ über der Partnerliste">

Die Ansicht eines Partners zeigt zu jedem Wert, seit wann er gilt, und einen **Verlauf** mit allen früheren Werten (siehe [Mitglieder › Partneransicht](mitglieder.md#partneransicht)).

In allen Einstellungslisten mit Gültigkeit (zum Beispiel Mitgliedsarten, Kategorien, Mahnstufen, Projekte, Gruppen, Dauerspenden) sehen die beiden Dialoge gleich aus:

- **Ändern ab …** zeigt die Felder des Eintrags mit *Gilt ab* (vorbelegt mit heute) und darunter *Anlass*. Gibt es nach dem gewählten Tag schon einen späteren Eintrag, fragt Fundus, ob er bleiben oder entfallen soll.
- Schritte ohne eigene „ab“-Frage entscheiden das selbst, ohne nachzufragen: Mandat sperren, entsperren oder widerrufen, Kontowechsel, eine neue Bankverbindung des Vereins, Änderungen für mehrere Einträge auf einmal und der Einrichtungsassistent lassen spätere Einträge stehen. Ein Widerruf einer Einwilligung (auch über den Abmeldelink) gilt dagegen dauerhaft. Beim Mandat zieht eine Sperre durch spätere Einträge mit, bis ein Widerruf kommt: Ist es wegen einer Kündigung zum Jahresende ab 01.01. widerrufen, gilt eine Sperre im Dezember bis 31.12., danach der Widerruf.
- **Beenden …** fragt *Gültig bis einschließlich*, also den letzten Tag, an dem der Eintrag noch gilt, und den *Anlass*. Manche Listen fragen zusätzlich etwas, etwa beim Ende eines Amts den Grund.

**Rückwirkende Änderungen** (ein Datum in der Vergangenheit) sind möglich. Liegt das Datum weiter zurück, als der Verein eingestellt hat (Vorgabe 30 Tage), verlangt Fundus eine Begründung. Ein Tippfehler wird dagegen **korrigiert**: Das ändert den Wert für denselben Zeitraum und braucht ebenfalls eine Begründung. Beides steht im Änderungsprotokoll.

## Knöpfe ohne Recht

Fehlt das Recht für eine Aktion, ist der Knopf **ausgegraut** statt versteckt. Fährt man mit der Maus darüber, steht dort, welches Recht fehlt. So sieht jeder, was es gibt, und weiß, wen er fragen muss. Im Bild unten fehlt der Schriftführung das Recht, Gruppen anzulegen.

<img src="bilder/mitglieder-gruppen.png" alt="Gruppenliste mit ausgegrautem Knopf „Gruppe anlegen“">

## Wenn etwas nicht geht

Manche Regeln prüft schon das Formular, dann steht die Meldung rot unter dem Feld, etwa „Der Betrag darf nicht 0 sein.“ Andere prüft Fundus erst beim Speichern. Dann erscheint oben rechts **„Nicht möglich“** mit einem Satz, was nicht geht und meist auch, was stattdessen zu tun ist. Der Dialog bleibt offen und behält alle Eingaben: Man ändert den einen Wert und speichert noch einmal.

Hinter dem Satz steht manchmal in Klammern **„Regel …“** mit einem technischen Namen, zum Beispiel „(Regel beleg_betrag_check)“. Den braucht man nur, wenn man nachfragen will: Mit ihm findet die Betreuung die Regel sofort.

## Hilfetexte

Ein kleines **i** neben einem Feld zeigt beim Darüberfahren eine Erklärung. Die Tabulatortaste springt durch die Felder einer Maske, die i-Symbole überspringt sie.

### Wer und wann

Ein **i** hinter einem Stand, Datum oder Ergebnis in einer Liste sagt, wer es wann getan hat und warum, immer im selben Satzbau: „Abgelehnt von Erika Muster am 03.04.2027: Grund“. So stehen Begründungen, Freigaben, Prüfungen und Abschlüsse direkt in der Liste, etwa bei aufgehobenen Zahlungen, abgelehnten Kontoänderungen oder Formulareingängen, verworfenen Aussendungen und Nachrichten, Ausbuchungen, Auslagen, Abstimmungen, Sitzungen, Briefstapeln oder Bestätigungen. Wo Fundus das nur im Änderungsprotokoll festhält (etwa wer ein Dokument endgültig gelöscht oder ein Ausschlussverfahren eingestellt hat), steht die Person nur für alle, die das Änderungsprotokoll sehen dürfen.

## Handbuch in Fundus

Dieses Handbuch steht auch in Fundus selbst. Neben dem Titel jeder Seite steht ein kleines **(?)**. Ein Klick öffnet rechts ein schmales Seitenpanel mit dem Abschnitt, der die Seite erklärt; die Maske bleibt daneben sichtbar. Oben steht, aus welchem Kapitel der Abschnitt ist. Mit der Tastatur öffnet **F1** das Panel; die Tabulatortaste überspringt das (?), damit man in einer Maske gleich in die Felder kommt. **Esc** oder das × schließt es.

<img src="bilder/grundlagen-hilfe.png" alt="Kassenbuch mit geöffnetem Seitenpanel rechts: Abschnitt Kassenbuch aus dem Handbuch, unten die Knöpfe Im eigenen Fenster und Ganzes Kapitel">

- **Ganzes Kapitel** zeigt im Panel das ganze Kapitel, beim Abschnitt der Seite; **Nur dieser Abschnitt** geht zurück.
- **Im eigenen Fenster** öffnet das Handbuch in einem neuen Browser-Reiter beim selben Abschnitt, mit Inhaltsverzeichnis und Suche.

<img src="bilder/grundlagen-handbuch.png" alt="Handbuch in Fundus beim Abschnitt Aussendungen, links Suche und Inhalt">

- Links stehen alle Kapitel. Beim geöffneten Kapitel klappen seine Abschnitte auf.
- Auf dem Handy stehen Suche und Inhalt über dem Text. Die Kapitelliste ist zugeklappt; **Inhalt** klappt sie auf, ein Klick auf einen Abschnitt springt hin und klappt sie wieder zu. Breite Tabellen lassen sich mit dem Finger seitlich schieben.
- **Im Handbuch suchen** findet ein Wort ab drei Buchstaben in allen Kapiteln und springt mit einem Klick zum Abschnitt.
- Das Handbuch erreicht man auch über **Handbuch** unten in der Seitenleiste. Es zeigt nur, wie Fundus funktioniert; alle Namen in den Bildern sind erfunden.

## Hell und dunkel

Fundus folgt dem Erscheinungsbild des Betriebssystems. Im Benutzermenü unten in der Seitenleiste (Klick auf den eigenen Namen) lässt es sich auch fest auf hell oder dunkel stellen. Die Bilder in diesem Handbuch zeigen den hellen Modus.

## Listen exportieren

Jede Liste hat rechts in der Leiste **Exportieren …** (links stehen Stichtag und Suche): als Excel, OpenDocument, CSV oder PDF, mit Auswahl der Spalten. Exportiert werden alle Zeilen, wie sie gerade gefiltert und sortiert sind; die Datei nennt Zeitpunkt und Auswahl (bei CSV nicht, damit andere Programme sie lesen können). Excel- und OpenDocument-Dateien tragen das Vereinslogo und einen Suchfilter auf der Überschriftenzeile. IBAN-Spalten sind ausgeschlossen. Ab 50 Zeilen (Vereinsparameter) ist ein Zweck Pflicht. Eine Spaltenauswahl lässt sich als persönliche Vorlage speichern. Jeder Export steht im Zugriffsprotokoll.

---

[← Startseite](README.md) · [Weiter: 2. Mitglieder →](mitglieder.md)
