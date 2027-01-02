# Änderungshistorie

Alle Änderungen an Fundus, neueste oben, je Tag und je Pull Request mit dem Merge-Commit auf `main`. Die Datei wird mit `php scripts/changelog-erzeugen.php` aus der Git-Historie erzeugt; bitte nicht von Hand bearbeiten. Neue Einträge kommen als eigene Datei nach [changelog.d/](changelog.d/README.md).

Jede Version bekommt beim Release ein **„in Betrieb ab“-Datum** und den Namen der Person, die die Dokumentation geprüft hat (Fachkonzept 19.1 Regeln 2 und 3). Versionen erscheinen hier, sobald ein Tag `v…` gesetzt ist.

## 2. Januar 2027

### [#14](https://github.com/fundus-verein/fundus/pull/14) PDF-Kontoauszüge hochladen, prüfen und mit Umsätzen verknüpfen

Commit [`ec8007da`](https://github.com/fundus-verein/fundus/commit/ec8007da6a1d37d715f425e25e016b2dc3df0945)

- Neu: Kassenbuch › Kontoumsätze › „Kontoauszug einlesen“ nimmt jetzt auch die monatlichen PDF-Auszüge der Bank, mehrere
  auf einmal. Fundus erkennt Konto, Auszugsnummer, Zeitraum und Endsaldo; die Kasse prüft sie neben der PDF und speichert.
  Der Endsaldo lässt sich gleich als Kontoabgleich übernehmen.
- Neu: Dieselben Felder erscheinen unter Post & Dokumente, wenn eine PDF die Klasse „Kontoauszug“ bekommt. Ein Beleg ist
  dafür nicht mehr nötig, aber weiter möglich.
- Neu: Ein PDF-Auszug zeigt alle Kontoumsätze seines Zeitraums, und jeder Umsatz führt zu seinem Auszug. Fundus nimmt jede
  Auszugsnummer je Konto und Jahr nur einmal an und weist auf fehlende Nummern dazwischen hin.
- Neu: Schon abgelegte PDF-Auszüge lassen sich in der Ablage markieren und mit „Kontoauszüge prüfen“ nacheinander erfassen, auch
  wenn sie schon Beleg sind.
- Geändert: „Kontoauszug einlesen“ nimmt auch mehrere camt-Dateien auf einmal.

## 31. Dezember 2026

### [#13](https://github.com/fundus-verein/fundus/pull/13) Laravel 13.49.0 einspielen, Upload von Anlagen daran anpassen

Commit [`fb4bf9f8`](https://github.com/fundus-verein/fundus/commit/fb4bf9f8a32744d9f71eefae2ea5a11a715f0a69)

- Geändert: Aktualisierte Bausteine: Laravel 13.49.0, league/commonmark 2.13.2, PhpSpreadsheet 5.14.0 und die dazugehörigen Pakete. Das Hochladen von Anlagen zum Förderantrag ist an die strengere Prüfung von Laravel angepasst; für Antragstellende ändert sich nichts.

### [#10](https://github.com/fundus-verein/fundus/pull/10) Abhängigkeiten aktualisiert: 6 Pakete der Gruppe npm

Commit [`8cf2512c`](https://github.com/fundus-verein/fundus/commit/8cf2512cb50705484f81ecaf4b62e53b34a07a1f)

### [#8](https://github.com/fundus-verein/fundus/pull/8) Bump dunglas/frankenphp

Commit [`2b090e5b`](https://github.com/fundus-verein/fundus/commit/2b090e5b09374ac50b83da28899f8cc27477581c)

### [#7](https://github.com/fundus-verein/fundus/pull/7) Bump ollama/ollama

Commit [`6149c09b`](https://github.com/fundus-verein/fundus/commit/6149c09b9687efa9d07089561b5e202a14c5670c)

### [#11](https://github.com/fundus-verein/fundus/pull/11) Livewire 4.4.14 und zwei weitere Pakete nach Sicherheitsmeldungen aktualisiert

Commit [`18c58a47`](https://github.com/fundus-verein/fundus/commit/18c58a4719d4add2d741aba6536d0c37fb02a95b)

- Sicherheit: Kritische Sicherheitslücke in der Oberflächentechnik geschlossen (livewire/livewire 4.4.14). In Fundus kam nur an die Lücke heran, wer an der Verwaltung angemeldet war; Portal und öffentliche Formulare waren nicht betroffen. Laufende Installationen trotzdem zeitnah aktualisieren.
- Sicherheit: Aktualisierte Bausteine nach neuen Sicherheitsmeldungen: nette/php-generator (Schwere hoch) und openspout/openspout (Schwere mittel). Die bisherige Ausnahme für OpenSpout entfällt damit.

## 28. Dezember 2026

### [#6](https://github.com/fundus-verein/fundus/pull/6) Post im Postausgang bearbeiten, Freigabe eines Briefs zurücknehmen

Commit [`4faf8936`](https://github.com/fundus-verein/fundus/commit/4faf8936b996692bb4ea56f927501b8b29467061)

- Neu: Post & Dokumente › Postausgang: Mails und Briefe, die auf die Freigabe warten, lassen sich gleich hier bearbeiten, freigeben und verwerfen, in der Zeile und im Fenster „Ansehen“. Der Umweg über den Ausgang entfällt.
- Neu: Post & Dokumente › Postausgang: „Freigabe zurücknehmen“ holt einen freigegebenen Einzelbrief zurück in den Ausgang, solange er nicht gedruckt ist. Liegt er schon in einem Briefstapel, setzt Fundus den Stapel ohne ihn neu.
- Geändert: Ausgang: „Bearbeiten“ steht auch im Fenster „Ansehen“; danach zeigt das Fenster gleich den neuen Text.
- Sicherheit: Aktualisierte Bausteine nach neuen Sicherheitsmeldungen: Prüfung von E-Mail-Adressen (egulias/email-validator, Schwere hoch), Textformatierung (league/commonmark), Datumsrechnung (nesbot/carbon) und Hilfsfunktionen (nette/utils, nette/php-generator, Schwere hoch).

## 25. Dezember 2026

### [#5](https://github.com/fundus-verein/fundus/pull/5) Tests laufen lokal, in der Cloud und auf GitHub gleich

Commit [`9c9c9703`](https://github.com/fundus-verein/fundus/commit/9c9c9703caed86c82b1af07aeb9ad9af9363293c)

- Neu: Entwicklung: `composer pruefen` meldet zuerst, welche Programme für die Tests fehlen, und nennt den Installationsbefehl.
- Behoben: Entwicklung: Die Tests laufen lokal, in der Cloud-Umgebung und auf GitHub gleich. Tests, die ab 2027 rot geworden wären, hängen nicht mehr am heutigen Datum.

### [#3](https://github.com/fundus-verein/fundus/pull/3) Schnittstelle für bewilligte Förderanträge

Commit [`b2c458d6`](https://github.com/fundus-verein/fundus/commit/b2c458d68305de796bb388518d64b0cb5752ea8b)

- Neu: Schnittstelle für bewilligte Förderanträge: Die Förderideen-Plattform des Vereins schickt Anträge, über die der Vorstand dort im Umlauf entschieden hat, samt Beschluss, Zahlungsweg und Anlagen (PDF, JPG, PNG) an Fundus und fragt den Stand ab (`/portal/api/v1/foerderantraege`).
- Neu: Verwaltung › Zugang › Schnittstellen: Schnittstelle anlegen, Sicherheitstoken anzeigen und kopieren, ersetzen mit Übergangszeit, erlaubte Adressen, sperren.
- Neu: Post & Dokumente › Formulare: „Mit Beschluss übernehmen“ legt Antragsteller, Antrag und Beschluss in einem Schritt an, auf Wunsch die Bankverbindung; prüft Umlaufregel, Zahl der Stimmberechtigten und Fördervolumen.

### [#4](https://github.com/fundus-verein/fundus/pull/4) Migrationen mit vorhandenen Aussendungen und Anträgen lauffähig

Commit [`a278ff40`](https://github.com/fundus-verein/fundus/commit/a278ff40cf7319f78d2f54547805449792bf65d7)

- Behoben: Update: Zwei Datenbankumstellungen brachen ab, wenn eine ältere Installation schon Aussendungen oder Anträge enthielt.

### [#1](https://github.com/fundus-verein/fundus/pull/1) Abhängigkeiten aktualisiert: 2 Pakete der Gruppe npm

Commit [`8bb04528`](https://github.com/fundus-verein/fundus/commit/8bb045281c5d40a8b10117f4c9cb31e509e35d92)

### [#2](https://github.com/fundus-verein/fundus/pull/2) Abhängigkeit aktualisiert: laravel/pao 1.1.6 → 1.1.7

Commit [`f7e26655`](https://github.com/fundus-verein/fundus/commit/f7e2665526054a0180b4c389f50b73a9a11d22f0)

## 24. Dezember 2026

### CI schneller: Image ohne Warten auf den Scan, Squash-Merges erkannt, Doku-Prüfung vor „bereit“

- Geändert: Updates stehen nach dem Übernehmen einer Änderung schneller bereit: Das Image wartet nicht mehr auf den Schwachstellen-Scan, und schon geprüfte Stände werden nicht noch einmal getestet.

## 23. Dezember 2026

### Bump nunomaduro/collision

### Bump markdown-it

### Bump shivammathur/setup-php

### Fachkonzept im Repository, Änderungshistorie getrennt, PDFs von Fachkonzept und Handbuch

- Neu: Dokumentation: Das Fachkonzept liegt jetzt bei Fundus selbst (`docs/fachkonzept/`), mit eigener Änderungshistorie. Fachkonzept und Handbuch lassen sich als PDF erzeugen.
- Behoben: Handbuch, Kapitel „Post & Dokumente“, Abschnitt „Ausgang“: Die Liste der Knöpfe unter dem Bild wird wieder als Liste angezeigt.

## 22. Dezember 2026

### Audit vom 22.12.2026: alle 20 Punkte umgesetzt

- Neu: Entwurf eines Notfallhandbuchs (`docs/technik/notfallhandbuch.md`) für Ausfall, Wiederherstellung, Datenschutzvorfall
  und Übergabe. Die Lücken füllt der Betreiber auf einer gedruckten Kopie.
- Neu: Verständliche deutsche Fehlerseiten mit Vereinslogo für „kein Zugriff“, „nicht gefunden“ und „zu viele Versuche“.
- Geändert: Beitrag geändert: Fundus prüft nur noch offene Geschäftsjahre. Unterschiede in abgeschlossenen Jahren zeigt der Filter
  „Beitragsjahre“. Die Startseite öffnet dadurch deutlich schneller und wird nicht mehr mit jedem Jahr langsamer.
- Geändert: Partnerliste: öffnet rund ein Viertel schneller (die Datenbank läuft jetzt ohne JIT).
- Geändert: Startseite und alle Seiten mit vielen Einstellungen: Fundus liest die Vereinsparameter mit zwei statt bis zu 54 Abfragen.
- Geändert: Kassenbuch: Ein Klick auf „fehlt“ in der Spalte Beleg öffnet das Fenster „Beleg ergänzen“ (zuordnen oder hochladen).
- Geändert: Alle Listen: Ein Klick auf die Zeile macht dasselbe wie der Knopf „Ansehen“ oder „Öffnen“.
- Geändert: Eingang und Postausgang passen bei 1280 und 1366 px ohne Seitwärtsrollen. Im Eingang ist die Spalte „Sichtkontrolle“
  jetzt ausgeblendet und einblendbar; ein ungeprüfter Scan zeigt weiter das orange Auge bei den Knöpfen.
- Geändert: „Neues Mitglied“ und „Person anlegen“ sind ohne Recht ausgegraut statt ausgeblendet, der Tooltip nennt das fehlende Recht.
- Geändert: Große Listen öffnen schneller: Löschliste, Beiträge, Kassenbuch, Zahlungseingänge, Lastschrift, Dokumente und Benutzer
  fragen die Datenbank nicht mehr je Zeile (Löschliste: 39 statt 400 Abfragen, bei 1.000 Mitgliedern).
- Geändert: Kassenbuch: Der Browser baut das Menü „⋮“ einer Zeile erst beim Öffnen auf; die Seite reagiert rund ein Drittel früher.
- Geändert: Haushaltsplan, Steuer, Jahresbericht und Vermögen lesen gleiche Angaben nur noch einmal.
- Geändert: Berichte: Steuer, Kassenprüfung und Vermögen beginnen im selben Geschäftsjahr, dem jüngsten schon begonnenen.
- Geändert: Texte der Oberfläche nennen keine internen Kennungen mehr („(I63)“, „(Fachkonzept 10.6)“), Auswahlwerte stehen ausgeschrieben
  („Ende des Geschäftsjahres“ statt „geschaeftsjahresende“), Pflichtfeldmeldungen nennen das Feld wie auf der Maske.
- Geändert: Übernommene Online-Anträge heißen am Status „Online-Formular Nr. 12“ statt „formulareingang:12“.
- Geändert: Dialoge: Der Hauptknopf nennt, was passiert („Freigeben“, „Bestätigung ausstellen“) statt „Absenden“ oder „Bestätigen“; danach
  kommt überall „Abbrechen“. Endgültige Schritte haben einen roten Knopf, Rückfragen nennen die Folge.
- Geändert: Die Verwaltung duzt überall, auch in Kennwort-Mail, Zusammenfassung und Hinweisen an den Vorstand sowie in den Texten, die der
  Baukasten Filament mitbringt („Bitte wählen“ statt „Wählen Sie eine Option“). Mitgliederportal, Formulare und
  Schreiben an Mitglieder bleiben beim „Sie“.
- Geändert: Hinweise in der Verwaltung nennen die heutigen Wege unter Post & Dokumente (Eingang, Ablage, Postausgang).
- Geändert: Handbuch, Architektur, Verfahrensdokumentation und Regeln für Agenten beschreiben den gebauten Stand. Die Prüfung der
  Dokumentation erinnert bei geänderten Masken an das Handbuch.
- Geändert: Updates der Docker-Images schlägt Dependabot wöchentlich statt monatlich vor. Die Stückliste im Repository schreibt die
  CI nach einem Dependabot-Update selbst neu.
- Geändert: Das Geburtsdatum hat ein eigenes Recht. Alle Rollen mit Mitgliederliste behalten es, nur die Kassenprüfung sieht es
  nicht mehr: weder in Listen und Exporten noch in der Partneransicht oder im Änderungsprotokoll.
- Behoben: Öffentliche Formulare: Wer sehr schnell oder erst nach Stunden absendet, bekommt „Bitte noch einmal absenden“ und behält seine Eingaben. Bisher gingen solche Einsendungen verloren, obwohl die Seite Erfolg meldete.
- Behoben: Öffentlicher Mitgliedsantrag: „Ehrenmitglied“ steht nicht mehr zur Wahl und ist nicht mehr vorgewählt. Je Mitgliedsart gibt es den Schalter „im öffentlichen Antrag wählbar“; bei nur einer Art entfällt die Frage.
- Behoben: Online-Mitgliedsantrag mit Lastschriftmandat: Übernimmt die Schriftführung den Antrag, bekommt die Kasse jetzt die Aufgabe „Mandat aus Online-Antrag anlegen“; das Mandat-Dokument hängt immer an der Person. Bisher ging das Mandat unter. Nach der Übernahme öffnet sich die Person, der gewünschte Beitrag ist vorbelegt.
- Behoben: Zahlungserinnerung und Mahnung: Die Mustervorlage nennt jetzt das Vereinskonto, und der GiroCode ist ab Werk an. Bisher stand in der E-Mail nicht, wohin überwiesen werden soll. Fehlt das Konto in einer eigenen Mahnvorlage, weist Fundus darauf hin.
- Behoben: Umlaufabstimmung: Läuft die Frist noch, nennt der Dialog sie und die fehlenden Stimmen; geschlossen wird dann nur mit Begründung.
- Behoben: Geschäftsjahr: „Zur Prüfung geben“ und „Abschließen“ gehen erst nach dem letzten Tag des Jahres.
- Behoben: „Nächster Schritt“ stimmt wieder: Beim Förderantrag steht nach der erfassten Auszahlung die Freigabe durch die zweite Person an; beim Lastschriftlauf bleibt „Vorab ankündigen“ offen, solange Ankündigungen im Ausgang liegen; der Beitragslauf sagt, welche Problemfälle trotzdem eine Forderung bekommen.
- Behoben: Förderantrag: „in Abstimmung“ entsteht nur noch durch „Abstimmung eröffnen“. Von Hand gesetzt führte der Status in eine Sackgasse.
- Behoben: Zuwendungsbestätigungen: Knöpfe sind ausgegraut, solange etwas fehlt, und nennen alle Gründe auf einmal. Das Festschreiben mehrerer Buchungen nennt vorab, welchen der Beleg fehlt.
- Behoben: Bescheid des Finanzamts: Das Feld „Letzter Veranlagungszeitraum“ nimmt nur Jahre an, der Knopf heißt „Endgültig erfassen“.
- Behoben: Portal, „Meine Beiträge“: Wer per Lastschrift zahlt, liest „wird per Lastschrift eingezogen“ mit dem Termin, sobald er feststeht, statt „überfällig“ und „Noch zu zahlen“. Nach einer Kündigung steht der Beitrag des Folgejahres nicht mehr da.
- Behoben: Portal, „Meine Mitgliedschaft“: „Zurzeit“ nennt den Beitrag von heute und daneben eine vorgemerkte Änderung. Rückweg zur Übersicht auf allen Seiten, Beitragstabelle ohne Seitwärtsrollen auf dem Telefon, „Abmelden“ besser zu treffen.
- Behoben: Mindestalter: Die Vorgabe ist jetzt 18 Jahre (bisher keines). Sie gilt für Vereine, die keinen eigenen Wert festgelegt haben; wer Jüngere aufnimmt, stellt den Wert in der Einrichtung um (0 = keines). „Neues Mitglied“ verlangt dann das Geburtsdatum. Bestehende Mitglieder und die Übernahme aus dem Altsystem sind nicht betroffen.
- Behoben: Portal und Formulare: „Too Many Requests“ kam auch, wenn man nur vorher die Verwaltung benutzt hatte. Jede Seite zählt
  jetzt für sich, im Portal je Zugang.
- Sicherheit: Abhängigkeiten aktualisiert: commonmark 2.11.1 (schließt GHSA-3jp3-hwvj-8g9p), Livewire 4.4.13, Laravel 13.48,
  Filament 5.12.7, PhpSpreadsheet und Vite 8.4.4. Livewire und commonmark stehen jetzt selbst in `composer.json`,
  damit Dependabot Updates dafür vorschlägt. Nach dem Einspielen offene Seiten einmal neu laden.
- Sicherheit: Container: Basis-Images von Composer, Node, Go, Debian und PostgreSQL 18 auf dem Stand vom 22.12.2026, Ollama 0.40.25.
- Sicherheit: CSV-Exporte (Vereins-Export, Steuerdaten, persönlicher Export, Prüfbericht des Imports): Texte, die wie eine Formel
  beginnen, führt Excel nicht mehr aus. Bei den Listenexporten galt das schon.
- Sicherheit: Portal und öffentliche Formulare nehmen höchstens 30 MB je Anfrage an und erklären das verständlich. Große Dokumente
  lädt weiterhin die Verwaltung hoch. Belege zu einem Auslagenantrag dürfen zusammen 25 MB groß sein.
- Sicherheit: Gesperrte Personen (Art. 18) sehen jetzt überall nur noch Kasse und Datenschutz, nicht nur in Partner- und
  Mitgliederliste. Sonst fehlen sie in Listen, Suche und Exporten; wo der Betrag oder Gegenstand bleiben muss, steht
  „gesperrte Person“.
- Sicherheit: Partneransicht: Dialoge öffnen nur noch Daten des geöffneten Partners, auch wenn der Browser etwas anderes schickt.
- Sicherheit: Mitgliederportal: Der Anmeldelink zu einem bestehenden Zugang geht nur noch an die Adresse dieses Zugangs. Kommt eine
  neue E-Mail-Adresse dazu (Code auf dem Brief oder im Portal), erfahren alle bisherigen Adressen davon.
- Sicherheit: Mitgliederportal: Ein neues Kennwort meldet alle anderen Geräte ab; das Mitglied bekommt einen Hinweis per E-Mail.
- Sicherheit: Verwaltung: Welche Akte oder Unterlage geöffnet ist, lässt sich nach dem Öffnen nicht mehr über den Browser ändern.

## 21. Dezember 2026

### Grype-Funde beheben: FrankenPHP 1.14.2, Debian-Updates je Woche, rclone-Ausnahme

- Sicherheit: Webserver auf FrankenPHP 1.14.2 mit PHP 8.4.29 aktualisiert. Behebt eine Lücke, über die sehr lange
  Hostnamen viel Rechenzeit kosten konnten (GO-2026-7051).
- Sicherheit: Sicherheitsupdates von Debian (zuletzt `passwd`, CVE-2026-150246) kommen jetzt spätestens mit dem ersten
  Bau jeder Woche ins Image, im Fundus- wie im Bank-Container. Vorher kamen sie erst mit einem neuen Basisimage.
- Sicherheit: Die wöchentliche Image-Prüfung kennt begründete Einzelausnahmen; die erste betrifft rclone, bis es einen
  rclone-Release mit der Korrektur gibt.

## 18. Dezember 2026

### Post, Rollen und Ablage: Antworten ohne Partner, Partnerrollen, drei Reiter, Versand als Ablauf

- Neu: Post & Dokumente › E-Mails: Mails lassen sich auch ohne Partner beantworten. Die Antwort geht an die
  Absenderadresse, mit Anrede aus dem Absendernamen und ohne Platzhalter mit Daten aus Fundus.
- Neu: Dokumente: Ein Dokument kann neben seiner Klasse weitere Klassen haben. Es gilt die strengste: die längste
  Aufbewahrungsfrist, und sehen darf es nur, wer jede Klasse sehen darf. Dazu Ordnungsklassen ohne eigenes Recht
  und ohne Frist (z. B. „Sommerfest 2026“) als reine Tags zum Wiederfinden.
- Neu: Post & Dokumente › Postausgang: Der Versand zeigt sich als Ablauf wie Beitrags- und Lastschriftlauf
  (Freigeben › Versenden › Zur Post › Zugestellt) mit Zahlen und Links, je Zeile eine kleine Schrittleiste und
  ein Filter „Schritt“.
- Neu: Partner haben Rollen, auch mehrere zugleich: Organisation, Mitglied und Vorstand ergeben sich von selbst,
  Lehrer/in, Schüler/in und eigene Rollen gibt man in der Partneransicht mit von–bis. Die Partnerliste zeigt die
  Spalte „Rollen“ (filtern, exportieren); neue Rollen unter Mitglieder › Zahnrad › Partnerrollen.
- Geändert: Post & Dokumente hat nur noch drei Reiter: Eingang · Ablage · Postausgang. Der Eingang zeigt alles Neue samt
  Herkunft (E-Mail von …, Anhang von …, Scan, Upload), dazu Knöpfe „E-Mails“ und „Formulare“. Die Ablage zeigt die
  Klassen als Plaketten; die früheren Bereichsreiter sind ein Filter „Bereich“. Ausgang, Briefstapel, Aussendungen
  und Briefempfänger erreicht man über Knöpfe im Postausgang.
- Geändert: Portal-Dateien stehen jetzt im Zahnrad von Post & Dokumente.
- Geändert: Der Dialog „Klassifizieren“ heißt „Klassen“ und setzt Hauptklasse und weitere Klassen. Steht die Hauptklasse
  fest, bleiben weitere Klassen trotzdem änderbar.
- Behoben: Texteditor: Vorlagen mit einfachem Zeilenumbruch (etwa „Ihr Vorstand“ / „{{verein}}“) öffneten seit dem
  Update auf prosemirror-markdown 1.14 nur noch als Quelltext, weil Absätze beim Zurückschreiben verrutschten.
- Sicherheit: Abhängigkeiten mit Sicherheitshinweisen vom 16./17.12.2026 auf geflickte Kleinversionen gehoben: Guzzle 8.8.1,
  nette/php-generator 4.2.5, Symfony 8.2.2 (error-handler, html-sanitizer, http-foundation, http-kernel, mailer,
  mime, routing).

## 13. Dezember 2026

### Bank-Image in der CI bauen, Abhängigkeiten aktualisiert

- Geändert: Bankabruf: Das Programm für den Bankabruf (Bank-Container) kommt jetzt fertig aus dem Update wie Fundus selbst.
  Ein einfaches `docker compose pull` holt es mit; nach einem Aufräumen mit `docker system prune` startet es wieder,
  ohne dass es neu gebaut werden muss. Die Einrichtung (Zugang und PIN) bleibt dabei erhalten.
- Geändert: Technische Grundlagen auf den neuesten Stand gebracht (kleine Updates von Filament, Symfony, Guzzle, vite und den
  Docker-Basisabbildern, Ollama 0.40.22, rclone 1.76.1). Für den Verein ändert sich nichts.

### Eine Hausschrift: Inter für PDFs, Portal, Mails und Tabellen

- Geändert: Eine Schrift für alles: Briefe, Rechnungen, Zuwendungsbestätigungen, Eigenbelege, Berichte, Listen als PDF,
  Protokolle und Papierformulare stehen jetzt in **Inter**, der Schrift der Verwaltung; das Portal und die
  Online-Formulare auch. Text und Kleintexte sind einen Punkt kleiner, weil Inter größer wirkt; die Vorgabe für
  Briefe ist 11 statt 12 pt (wer 12 pt ausdrücklich eingestellt hat, sollte auf 11 pt zurückgehen).
- Geändert: E-Mails nennen Inter vor Arial (ohne nachgeladene Schrift), Excel- und OpenDocument-Tabellen haben Arial 10
  statt Calibri.
- Behoben: Diagramme im PDF standen in einer Serifenschrift statt serifenlos.
- Behoben: Im Hinweis „Post lieber per E-Mail?“ fehlte manchmal das Leerzeichen zwischen zwei Sätzen („Porto.Code“).
- Behoben: Die Fußzeile der Briefe bricht die IBAN nicht mehr um.
- Behoben: Im Prüfwert-PDF des Änderungsprotokolls ragte der Prüfwert über den Tabellenrand.

## 11. Dezember 2026

### Rücklagen ohne Bestand ausblenden, farbige Abrufknöpfe auf der Startseite

- Geändert: Kassenbuch › Rücklagen: Aufgelöste Rücklagen mit 0 € sind ausgeblendet; der neue Filter „Zeigen“ holt sie zurück.
- Geändert: Startseite: Die Knöpfe „E-Mails abrufen“ und „Umsätze abrufen“ in den Kacheln sind farbig.

### Vermögen: Vermögensstrom unter dem Mittelfluss

- Geändert: Berichte › Vermögen: Das Vermögen läuft als Strom unter dem Mittelfluss, links der Stand am Vortag, rechts am Ende,
  geteilt in frei verfügbar, Projektspenden und Rücklagen. Fehlbeträge zweigen aus der passenden Schicht ab, Überschüsse
  münden ein; der unveränderte Teil ist gestaucht (≈), alles andere maßstäblich.
- Geändert: Handbuch-Demodaten: Das Girokonto hat einen Eröffnungssaldo.

### Startseite in drei Spalten, Abruf-Knöpfe in den Kacheln

- Geändert: Startseite in drei Spalten: links Posteingang (die neuesten Dokumente), Meine Wiedervorlagen, Nächste Termine und
  Zuletzt bearbeitet; in der Mitte Zu erledigen; rechts Kontenstände je Geldkonto mit Summe, Mitglieder und
  überfällige Beiträge. Die Kennzahlenzeile oben entfällt.
- Geändert: „E-Mails abrufen“ und „Umsätze abrufen“ sitzen auf der Startseite jetzt in den Kacheln Posteingang und Kontenstände.
- Geändert: „Umsätze abrufen“ startet ohne Rückfrage; der frühere Dialogtext steht im Tooltip.
- Behoben: „Umsätze abrufen“ war ohne das Recht „Kassenbuch buchen“ nicht ausgegraut.
- Sicherheit: Laravel auf 13.46.0 (u. a. Open-Redirect-Umgehung in `RedirectResponse::enforceSameOrigin()`).

## 10. Dezember 2026

### Briefe: Schrift größer (12 pt, als Vereinsparameter)

- Geändert: Briefe: Der Brieftext steht jetzt in 12 statt 11 pt, die Anschrift in 11 statt 10 pt. Die Größe ist neu
  einstellbar unter Verwaltung › Einrichtung › Vereinsdaten › „Logo, Farbe und Schrift“ (10 bis 14 pt).
  Eine sechszeilige Anschrift passt weiter ins Sichtfenster.

### Rücklastschrift mit Bankgebühr in zwei Zeilen vorbelegen

- Neu: Kassenbuch › Kontoumsätze: „Umsatz buchen“ legt eine Rücklastschrift mit Bankgebühr gleich in zwei Zeilen an,
  den Beitrag (Kategorie der Beitragsart) und die Gebühr (Kategorie „Bankgebühr“, einstellbar im Vereinsparameter
  „Buchungskategorien für Entgelte der Bank“). Das gilt für jede Abbuchung, an der der Kontoauszug ein Entgelt nennt.
- Geändert: Kontoauszug einlesen: Nennt die Bank kein Entgelt, aber den ursprünglichen Betrag einer Zahlung, gilt der Unterschied
  zur Abbuchung als Entgelt.

### Vermögen: frei verfügbares Vermögen und zweckgebundene Spenden

- Neu: Berichte › Vermögen: Über dem Mittelfluss steht, wie viel Geld am Anfang und am Ende frei verfügbar war und was gebunden ist.
  Überschuss und Fehlbetrag im Sankey teilen sich in Rücklagen, zweckgebundene Spenden und freies Vermögen.
- Geändert: Berichte › Vermögen und › Steuer und Finanzen: Zweckgebundene Geldspenden, die ihr Projekt noch nicht ausgegeben hat,
  gelten als gebunden und stehen in einer eigenen Zeile; „frei verfügbar“ ist entsprechend kleiner.

### Zahlungseingänge ohne Vorschläge für Festgeschriebenes, E-Mail als Brief nachsenden

- Neu: Postausgang und Kommunikation am Partner: „Als Brief nachsenden …“ schickt eine versendete oder zurückgekommene
  E-Mail noch einmal als Brief, auf Wunsch mit einem Hinweis auf die E-Mail über der Anrede (Text unter
  Einstellungen › Texte › Briefe). Der Brief geht über Ausgang und Briefstapel, die E-Mail bleibt unverändert.
- Geändert: Beiträge & Lastschrift › Zahlungseingänge: Eingänge aus festgeschriebenen Buchungen bekommen keinen Vorschlag mehr
  und stehen nicht mehr in der Standardansicht und der Arbeitsliste (z. B. eine festgeschriebene Spende eines
  Mitglieds). Unter „alle Eingänge“, in der Buchungsansicht und am Mitgliedskonto lassen sie sich weiter von Hand zuordnen.

## 9. Dezember 2026

### Kündigung aus dem Posteingang in einem Schritt erfassen

- Geändert: Post & Dokumente › Ansehen: Eine Kündigung wird im selben Dialog erfasst. Mitglied ist bei bekannter
  Absenderadresse vorbelegt, sonst schlägt Fundus Mitglieder nach dem Namen des Absenders vor. Die neue
  Absenderadresse lässt sich per Häkchen beim Mitglied hinterlegen. Zeitpunkt (Ende des Geschäftsjahres
  vorbelegt), Beitrag und Mandat beenden und Kündigungsbestätigung stehen gleich darunter; ein „Speichern“
  erledigt alles, „Speichern und weiter“ öffnet das nächste Dokument.
- Geändert: Kündigung zum Ende des laufenden Geschäftsjahres geht immer ohne Kommentar, auch wenn die Satzungsfrist
  nicht mehr reicht. Fundus vermerkt das im Änderungsprotokoll.

## 8. Dezember 2026

### Beitragslauf-Prüfschritt: Grund des Mandats, Mandatsbitte und Umstellung auf Überweisung

- Neu: Beitragslauf › Prüfpunkte: Die Spalte **Mandat** sagt, warum eine Lastschrift nicht geht: kein Mandat, gesperrt
  nach Rücklastschrift, gesperrt, widerrufen, verfallen oder verfällt bis zur Fälligkeit, mit Grund und Datum. Nach
  einer Rücklastschrift stehen Rückgabegrund, Tag, ob der Zahler angeschrieben ist und eine Mahnsperre dabei; der
  Eintrag führt zu „Rücklastschriften klären“. Mit Trichter zum Filtern.
- Neu: Beitragslauf › Prüfpunkte: „Neues Mandat erbitten“ je Zeile und für alle markierten Zahler (nur verfallene oder
  gesperrte Mandate; wer seit der Sperre schon gebeten wurde, wird übersprungen).
- Neu: Beitragslauf › Prüfpunkte: Sammelaktion „Auf Überweisung umstellen …“ ab Beginn des Beitragsjahres, mit Begründung.
- Geändert: Handbuch-Daten: Die Mandate der Handbuch-Mitglieder gelten als aus dem Altsystem übernommen und verfallen nicht
  mehr künstlich; der Beitragslauf 2027 zeigt nur noch die echten Fälle (eine Rücklastschrift, ein verfallenes Mandat).

### Rücklastschrift bei Kündigung: keine Sackgasse bei späteren Einträgen (+ Dependabot)

- Geändert: Abhängigkeiten aktualisiert (Dependabot PR 381, PR 382, PR 388, PR 389, PR 390): Filament 5.12.4, Laravel 13.45, Larastan
  3.16 mit PHPStan 2.4 (dafür einige Typangaben nachgeschärft), npm-Pakete, Docker-Basisabbild, Ollama 0.40.21, actions/setup-node 7.2.
- Behoben: Lastschrift › Rückläufer aus dem Kontoauszug und Rücklastschrift erfassen: Bei einem Mitglied mit Kündigung zum
  Jahresende scheiterte das Sperren des Mandats mit „Es gibt bereits spätere Zustände … Bitte im Formular
  beantworten“, obwohl der Dialog keine solche Frage hat. Die Sperre gilt jetzt bis zum Widerruf; der Widerruf bleibt.
- Behoben: Mandat sperren, entsperren, widerrufen und Kontowechsel in der Partneransicht: spätere Einträge (z. B. ein schon
  eingetragener Kontowechsel) laufen nicht mehr in dieselbe Sackgasse; die Änderung zieht bis zu einem Widerruf mit.
- Behoben: Gruppe › Rolle ändern ab … und Partneransicht › Merkmal setzen ab …: Gibt es schon einen späteren Eintrag, fragt der
  Dialog jetzt, ob er bleiben oder entfallen soll, statt mit einer Fehlermeldung abzubrechen.
- Behoben: Ohne Rückfrage, aber ohne Fehlermeldung: Bankverbindung des Vereins (auch bei Umsetzung durch die zweite Person),
  Einwilligung widerrufen und Abmeldelink, Verarbeitungssperre, gespeicherte Filter, Inventar „mehrere überlassen“
  und der Einrichtungsassistent.
- Behoben: Die Meldung zu späteren Einträgen nennt die Daten im gewohnten Format und verweist nicht mehr auf ein Feld, das
  es im Dialog nicht gibt.

### Änderungsprotokoll verständlich: Schritte statt Rohzeilen, Namen statt Nummern

- Neu: Partneransicht › Änderungen: auch Forderungen mit Zahlungen und Ausbuchungen, Mahnungen, Spenden, Dauerspenden,
  Zuwendungsbestätigungen, Guthaben, Ämter, Verarbeitungssperren und Anträge auf Namensänderung.
- Geändert: Partneransicht › Änderungen: Jede Zeile ist ein fachlicher Schritt mit Tag, z. B. „SEPA-Mandat gesperrt
  ab 04.12.2026“, „Anschrift geändert ab …“, „Mitgliedsart beendet zum …“. Bisher stand bei einer Änderung
  ab einem Tag „angelegt“, weil der neue Zustand als eigene Zeile erschien. Anlegen ist eine Zeile statt zwei.
- Geändert: Änderungen: Name, Mandatsreferenz, Mitgliedsnummer und Kontoinhaber statt interner Nummern, Beträge in Euro,
  Auswahlwerte wie in den Masken („Kündigung“, „jährlich“). Die IBAN gekürzt und nur mit dem Recht
  „Bankdaten sehen“. Leere Vorgaben wie „Berufung offen: nein“ erscheinen beim Anlegen nicht mehr.
- Geändert: Änderungen: Unter „Was“ steht der Vorgang (etwa „Rücklastschrift erfassen“); „Grund“ zeigt nur Begründung und
  besondere Arten (Korrektur, Import, Portal …), nicht mehr „Ersterfassung · Verwaltung“.
- Geändert: Verwaltung › Änderungsprotokoll, Dialog „Ansehen“ und das (i) „zuletzt geändert“ deuten Einträge ebenso
  („Anschrift beendet zum …“, „… eingetragen ab …“).

### Bankabruf: Kontoumsätze direkt von der Bank (AqBanking-Container), Abruf-Knöpfe auf der Startseite

- Neu: Kassenbuch › Kontoumsätze: Umsätze direkt von der Bank abrufen (wahlweise, eigener Bank-Container mit AqBanking):
  automatisch zu festen Uhrzeiten und mit dem Knopf „Umsätze abrufen“, Freigabe bei Bedarf in der TAN-App.
  Abgerufen werden nur Konten, die in Fundus als Geldkonto stehen. Roter Streifen, wenn der Bank-Container bei automatischem Abruf schweigt. Einrichten mit `./fundus bank einrichten`.
- Neu: Startseite: Knöpfe „E-Mails abrufen“ und „Umsätze abrufen“, wo eingerichtet.
- Neu: Vereinsparameter „Bankabruf: Uhrzeiten“ und „Bankabruf: Tage zurück“.
- Behoben: Kontoauszug: Ein Umsatzbericht (camt.052) ohne Umsätze und ohne Zeitraum gilt nicht mehr als Fehler.

### Partnerlinks: Rücklastschriften klären verlinkt wieder, Wächter gegen fehlende Partner-ID

- Geändert: Fehlt einer Liste in einer ihrer Ansichten die Zuordnung zum Partner, fällt das jetzt in den automatischen Tests auf
  (im Betrieb steht eine Warnung im Log), statt dass der Link still fehlt.
- Behoben: Lastschrift › Rücklastschriften klären: Der Name öffnet wieder den Zahler in der Seitenleiste, und **Rückbuchung** führt zum
  Kontoumsatz, wie in der Ansicht eines Laufs.
- Behoben: Stammdatenpflege › Dubletten, Namensänderungen aus dem Portal, Datenschutzinformation, Zugriffsprotokoll (Partnernummer),
  Adressabgleich und Schuldner im Beitragslauf: Partnerlinks prüfen jetzt überall das Recht, Mitglieder zu sehen, und kürzen
  lange Namen wie in den anderen Listen.

### Dokumente öffnen im Eingang, dort auch „E-Mails abrufen“

- Geändert: Post & Dokumente › Dokumente: Die Liste öffnet sich im Reiter „Eingang“ statt in „Alle Dokumente“.
- Geändert: Im Reiter „Eingang“ steht jetzt auch der Knopf „E-Mails abrufen“ (derselbe wie unter „E-Mails“).

### Mehrfachauswahl in 22 weiteren Listen, wiederverwendbare Sammelaktionen

- Neu: Mehrfachauswahl in vielen weiteren Listen: Zeilen markieren und gemeinsam bearbeiten. Passt eine Zeile nicht,
  wird sie mit Grund übersprungen; am Ende steht eine Meldung „x erledigt, y übersprungen“.
- Neu: Mitglieder, Partner und Jubiläen: „Nachricht schreiben …“ an alle Markierten (Mail oder Brief nach Kanalwahl,
  über den Ausgang, mit Testmail) und „Wiedervorlage …“ je markierter Person.
- Neu: Wiedervorlagen und Aufgaben: Erledigt, Später und Entfällt für Markierte.
- Neu: Mahnungen: Markierte mahnen, ohne Nachricht vermerken, Mahnsperre setzen, ausbuchen, Ausbuchungen freigeben oder ablehnen.
- Neu: Spenden: Danken und Bestätigen; Zuwendungsbestätigungen und Rechnungen: Versenden (schon verschickte bleiben aus).
- Neu: Vereinbarungen & Mandate: neues Mandat bei allen markierten Zahlern mit verfallenem oder gesperrtem Mandat erbitten.
- Neu: E-Mails: Zuordnung bestätigen und Partner zuordnen; Formulareingänge: Erledigt und Ablehnen.
- Neu: Gemeinsamkeiten: So lassen; Nach Austritt: Vereinbarungen beenden, Mandate widerrufen.
- Neu: Auslagen: Freigeben und Ausgezahlt; Guthabenrückzahlungen: Freigeben und Ablehnen.
- Neu: Briefstapel: neu gefasste freigeben, gedruckt, zur Post; Pflichtenkalender: übernehmen; Parameter prüfen:
  unverändert geprüft; Benutzer: sperren; Löschliste Dokumente: löschen; Löschliste Ablage: gelöscht abhaken.

## 7. Dezember 2026

### Hinweis, wenn der Hintergrunddienst nicht läuft

- Neu: Verwaltung: Ein roter Streifen über jeder Seite meldet, wenn der Hintergrunddienst (E-Mail-Versand, Postfachabruf,
  Exporte, KI-Lesungen) nicht läuft. Solange alles läuft, ist nichts zu sehen. Die Administration sieht dazu, wie er
  auf dem Server wieder startet.
- Geändert: Einrichtung › KI-Dienst: Was der Hintergrund von der KI-Wahl sieht, kommt jetzt aus seinem minütlichen Lebenszeichen
  statt aus der Datenbank. `fundus:ki-pruefen` meldet nichts mehr für die Einrichtung.

### Image-Scan wieder grün: Debian-Updates beim Bau, rclone und age mit aktuellem Go

- Sicherheit: Server-Image: Sicherheitsupdates von Debian (unter anderem OpenSSL) kommen bei jedem Bau mit.
  Die Programme für Ablage und Sicherung (rclone, age) sind jetzt mit aktuellem Go gebaut. Damit ist
  die wöchentliche Schwachstellenprüfung des Images wieder grün.

## 6. Dezember 2026

### Statistik verlinkt ihre Zahlen auf gefilterte Listen; Forderungen, Alle Läufe, schnellere Statistik

- Neu: Berichte › Statistik: Fast jede Zahl öffnet per Klick die passende Liste mit genau den Filtern, die sie ergeben
  (Mitglieder, Forderungen, Lastschriftläufe, Spenden, Dauerspenden, Zuwendungsbestätigungen, Anträge, Veranstaltungen,
  Versammlungen, Beschlüsse). Die Tabelle „Codes auf Briefen“ bleibt ohne Links.
- Neu: Beiträge & Lastschrift › Mahnungen und Zahlungseingänge › „Alle Forderungen“: alle Forderungen mit Zahlungen, Gutschriften, Ausbuchungen und offenem Betrag,
  filterbar nach Fälligkeitsjahr, Stand, Bewegung und Entstehung.
- Neu: Lastschrift › Alle Läufe: Übersicht aller Lastschriftläufe mit Jahr und Stand.
- Neu: Neue Filter: Mitgliederliste „Ende wirksam“ (mit Grund), „Alter“, „Jahresbeitrag“, „Wohnort“; Anträge „Entschieden“,
  „Ergebnis“, „Ausgezahlt“; Beschlüsse „Gefasst“ und „Gremium“; Veranstaltungen „Zeitraum“ und „Abgesagt“;
  Spenden „Zweck“; Dauerspenden mit Stichtag.
- Geändert: Berichte › Statistik lädt deutlich schneller (eine Abfrage je Tabelle für alle drei Jahre statt je Jahr und Zeile).

### Statistik: Zusammenführungen getrennt von Austritten, vorgemerkte Austritte

- Neu: Berichte › Statistik: Zeile „davon Austritt zum Jahresende vorgemerkt“ zeigt Mitglieder, die schon gekündigt haben,
  deren Austritt aber erst zum 31.12. wirkt und darum im Folgejahr zählt.
- Behoben: Berichte › Statistik: Zusammengeführte Dubletten zählen nicht mehr als Austritt, sondern stehen in der neuen Zeile
  „Zusammenführungen (Dubletten)“. Die Bestandsrechnung geht weiter auf.
- Behoben: Berichte › Statistik: „Austritte nach Grund“ zeigt auch Austritte aus dem Altsystem ohne Grund („unbekannt (Altsystem)“).

### Berichte › Vermögen: Sankey aufgeräumt, Wasserfall für den Bestand

- Neu: Berichte › Vermögen: Wasserfall „Vom Anfangs- zum Endbestand“ mit Einnahmen und Ausgaben je Sphäre, übrigen
  Bewegungen und dem Endbestand geteilt in gebunden und frei. Ein Klick auf eine Säule öffnet die Buchungen dahinter.
- Geändert: Berichte › Vermögen: Das Sankey-Diagramm zeigt nur noch Einnahmen → Sphäre → Ausgaben, mit „Fehlbetrag aus dem
  Vermögen“ und „Überschuss ins Vermögen“. Namen und Beträge stehen links und rechts wie Tabellenzeilen, die Namen
  der Sphären über ihrem Knoten; nichts ist mehr abgeschnitten oder überdeckt, jedes Band ist mindestens 2 Pixel breit.

### Jahresabschluss und Massenlöschung mit Zweitfreigabe, Exporte ohne Freigabe protokolliert

- Neu: Kassenbuch › Abschluss: Geschäftsjahr „Zur Prüfung geben“, „Wieder öffnen …“ und „Abschließen …“.
  Der Abschluss schreibt alle Buchungen fest und ist endgültig. Mit Zweitfreigabe (Vorgabe) gibt
  eine zweite Person ihn frei; die Startseite zeigt „Jahresabschluss freigeben“.
- Neu: Verwaltung › Löschliste: „Bankdaten nach Frist löschen“ und „Abgelaufene Merkmalswerte löschen“
  brauchen jetzt eine zweite Person, wenn die Freigabe „Massenlöschung“ an ist (Vorgabe).
  Neu: „Löschanträge entscheiden“ und auf der Startseite „Massenlöschung freigeben“.
- Geändert: Die Freigabe „Export mit Bankdaten“ ist ohne Wirkung: Exporte gehen ohne zweite Person,
  stehen aber alle im Zugriffsprotokoll.
- Geändert: Vorsitz erreicht die Geschäftsjahre jetzt mit dem Recht „Geschäftsjahr abschließen“.
- Sicherheit: Das Herunterladen der Lastschriftdatei steht jetzt im Zugriffsprotokoll.

### Verknüpfungen, Versandwege, Suchsprache und einheitliche Masken

- Neu: Eine Suchsprache für alle Suchfelder, die Trichter der Listen und die Schnellsuche (Strg+K): Schreibweise egal
  („müller“ findet Mueller, „strasse“ Straße, „jose“ José), `*` und `?` als Platzhalter („M??er“, „Schmi*“), Listen mit `;`
  oder eingefügten Zeilen (z. B. Mitgliedsnummern aus Excel), `-wort` ohne, `=wert` genau, `~wort` ähnlich, Bereiche bei
  Zahl und Datum (`>100`, `1.1.2026..31.3.2026`) und `(leer)`. Suchfelder finden ab vier Buchstaben auch ähnlich
  Geschriebenes (Schmitt → Schmidt); diese Treffer stehen unter den genauen, die Schnellsuche kennzeichnet sie mit „ähnlich“.
  Im Trichter gilt „ähnlich“ nur mit `~`. Das (i) hinter jedem Suchfeld fasst die Regeln zusammen.
- Neu: Vereinsparameter „Suche: ähnliche Treffer ab“ (`suche.aehnlichkeit`, Prozent, Vorgabe 60).
- Neu: Berichte › System: Die Systemstatistik lässt sich wie jeder Bericht als PDF, Excel oder ODS herunterladen; die Datei steht im Exportprotokoll (Vereinheitlichen B2).
- Geändert: Listen: Ein Klick auf einen Namen öffnet den Partner rechts in der Seitenleiste; die Liste mit Filter und Position bleibt stehen
  (Strg- oder Mittelklick öffnet wie bisher die ganze Seite). Im Beitragslauf öffnen Partnerlinks nicht mehr in einem neuen Tab.
- Geändert: Lastschriftlauf, Rücklastschriften, Kontoänderungen, Guthabenrückzahlungen, Auslagen, Rechnungen: Der Name führt jetzt zum Partner.
  In den Kontoumsätzen führt die Gegenpartei zum Partner, wenn ihre IBAN genau einem Partner gehört.
- Geändert: Spenden, Zuwendungsbestätigungen, Mahnungen, Zahlungseingänge, Kassenbuch, Ausgang, Postausgang, Rechnungen, Auslagen und
  Guthabenrückzahlungen lassen sich auf einen Partner einschränken (Knopf „Nur: Name ×“ hebt das auf). Die Partneransicht
  verweist dorthin, z. B. „ältere Spenden“ führt jetzt zu genau seinen Spenden. Im Kassenbuch zählen dazu Zeilen für ihn,
  seine Spenden und Zahlungen auf seine Forderungen.
- Geändert: Partneransicht › Mitgliedskonto: Unter jeder Forderung stehen ihre Zahlungen (Weg, Tag, Betrag, Link zur Buchung),
  Rücklastschriften und Mahnungen. „im Lastschrifteinzug“ führt zum Lauf, „zahlt …“ zum zahlenden Partner. Oben führen
  Links zu seinen Zahlungseingängen, Mahnungen und Buchungen. Eine Mahnsperre wird angezeigt.
- Geändert: Partneransicht › Mitgliedskonto: „Zahlung zuordnen …“ an jeder offenen Forderung. Fundus bietet die passenden offenen
  Eingänge der letzten 18 Monate an (Mitgliedsnummer, IBAN, Name, Betrag), ohne Umweg über die Zahlungseingänge.
- Geändert: Beitragslauf: Nach dem Ausführen führt „Weiter zum Lastschriftlauf“ direkt zum neuen Lastschriftlauf. Der Lastschriftlauf nennt
  umgekehrt die Beitragsläufe, aus denen seine Forderungen stammen, mit Link.
- Geändert: Lastschriftlauf: „Sammelgutschrift im Kassenbuch“ führt zum Umsatz der Gutschrift, „Rückbuchung“ an einer Rücklastschrift zum
  Umsatz der Rückbuchung.
- Geändert: Wiedervorlagen mit Bezug Beschluss öffnen jetzt genau diesen Beschluss. Ausbuchungen auf Beschluss verweisen im Mitgliedskonto
  auf den Beschluss; der Beschluss zeigt umgekehrt seine Ausbuchungen mit Link zum Mitglied.
- Geändert: Partneransicht › Spenden: Der Betrag einer Spende führt zu ihrer Buchung im Kassenbuch.
- Geändert: Rechnungen: Die Spalte „Stand“ nennt den Tag der Zahlung; „Zahlung“ führt zur Buchung, „Zahlung suchen“ bei offenen
  Rechnungen zu den Zahlungseingängen des Empfängers.
- Geändert: Eine Regel für Links: Partner in der Seitenleiste, Buchung/Beleg/Dokument im Fenster, Arbeitsbereiche als Seitenwechsel,
  neuer Tab nur mit Strg oder Mittelklick. Die Dublettenhinweise beim Anlegen und Aufnehmen öffnen den Partner jetzt in der
  Seitenleiste statt in einem neuen Tab; die Eingaben bleiben stehen.
- Geändert: Partneransicht: Neue Zeile „Versand“ in der Übersicht. Sie nennt den Weg, auf dem die Person fast alles bekommt, und darunter
  nur die Abweichungen, zusammengefasst und mit Grund (Vorgabe, Zweck nur per Brief, keine Einwilligung, Rückfall). Was zu klären
  ist, steht zuerst. Knöpfe „Alles per Brief“ / „Alles per E-Mail“ setzen die allgemeine Vorgabe. Im Reiter „Kommunikation“
  steht dieselbe Zusammenfassung; die Tabelle mit allen Zwecken ist aufklappbar. Nie erteilte Einwilligungen stehen in einer Zeile.
- Geändert: Dialoge haben nur noch drei Breiten (schmal, normal, breit); vorher waren es zehn verschiedene (Vereinheitlichen B3).
- Geändert: Begründungs-, Grund- und Kommentarfelder sowie das Datum „ab“ sehen in allen Dialogen gleich aus. In den Dialogen der Vereinsparameter wird der Anlass Pflicht, sobald die Änderung weit zurückwirkt, schon im Formular statt erst beim Speichern (Vereinheitlichen B4).
- Geändert: Namen sind in weiteren Listen verlinkt und öffnen die Seitenleiste: Teilnehmende einer Versammlung, Ämter und Checkliste nach der Wahl, Stimmberechtigte, Prüfpunkte im Beitragslauf, Leistungsvereinbarungen, Betroffenenanfragen und die Person hinter einem Benutzerkonto. Die Massenänderung öffnet Partner nicht mehr in einem neuen Tab (Vereinheitlichen B5).
- Geändert: Post und Dokumente › Automatische Nachrichten: Die Liste hat jetzt Trichter und Suche wie alle anderen Listen (Vereinheitlichen B6).
- Geändert: Tabellen in Ansichten und Fenstern (Partneransicht, Mitgliedskonto, Verläufe, Änderungsprotokoll, Antragsakte, Berichte, Sicherung, Abnahme, Projekt- und Rücklagenabrechnung u. a.) sehen gleich aus: gleiche Zeilenhöhe, Schrift, Linien, Zahlen rechtsbündig (Vereinheitlichen B1).
- Behoben: Formulareingänge: Die Suche verlor die Auswahl der Formulararten und konnte so ins Leere laufen.

## 5. Dezember 2026

### Beitrag direkt am Partner ändern, beitragsfrei stellen, ausbuchen

- Neu: Partneransicht: Beitrag direkt am Partner vereinbaren und „Ändern ab …“, mit demselben Dialog wie unter
  Vereinbarungen & Mandate (vorher nur ein Link dorthin).
- Neu: Partneransicht: „Beitragsfrei stellen …“ für Härtefälle und Ehrenmitglieder. Ist der Beitrag des Jahres schon
  erhoben, fragt Fundus gleich danach nach Erstattung, Verzicht oder „später klären“.
- Neu: Mitgliedskonto: „Ausbuchen …“ je offener Forderung, auch vor der letzten Mahnstufe.
- Geändert: Ausbuchen braucht keine letzte Mahnstufe und keinen Beschluss mehr; die Kasse entscheidet mit Grund. Die Zweitfreigabe
  richtet sich weiter nach dem Vereinsparameter. Gesperrt ist es nur, solange ein Lastschriftlauf die Forderung einzieht.

### Seitenleiste ohne Lücke, wenn der Ausgang leer ist

- Behoben: Seitenleiste: Ist der Ausgang leer, steht zwischen „Person suchen“ und dem Menü keine Lücke mehr.

### Eigene Vorlagen, Kündigung im Eingang bis zum Ende, Absenderprüfung

- Neu: Eigene Vorlagen unter eigenem Namen (z. B. „Erstattung nach nicht erfasster Kündigung“): wählbar in „Mail an Person“,
  „Brief an Person“ und „Antworten“ unter „Eigene Vorlagen“, ohne dass sie irgendwo vorbelegt werden. Anlegen unter
  Post & Dokumente › Vorlagen oder direkt im Schreib-Dialog mit „Als Vorlage speichern …“. Das darf, wer Nachrichten an
  einzelne Personen schreibt; die Standardvorlage je Zweck bleibt bei der Vorlagenpflege.
- Neu: Eingang: Eine Kündigung, ein Papier-Mandat oder eine Stammdatenänderung mit „Betrifft“ öffnet nach „Speichern“ den
  Partner rechts im Seitenpanel, mit „Kündigung erfassen“ bzw. „SEPA-Mandat erfassen“. Ist der Ablauf fertig, schließt
  sich das Panel und es geht im Eingang weiter, bei „Speichern und weiter“ mit dem nächsten Dokument.
- Neu: Kündigung per Mail: Die Bestätigung geht als Antwort auf die Kündigungsmail hinaus, auch wenn sie weitergeleitet
  wurde. Empfänger ist die Adresse, die Fundus vom Mitglied kennt; „WG:“/„Fwd:“ fällt im Betreff weg.
- Neu: Kündigung erfassen: Ist der Beitrag des Jahres schon erhoben und nach der Kündigung zu hoch, fragt Fundus gleich,
  ob erstattet, verzichtet oder später geklärt wird.
- Neu: E-Mails: Den Partner im Mailfenster selbst bestätigen oder ändern, ohne eigenes Popup. „Betrifft“ beim Einordnen
  einer Mail setzt auch den Partner der Mail.
- Neu: E-Mails und Einordnen zeigen, ob die Absenderadresse beim gewählten Partner hinterlegt ist. Bei weitergeleiteten
  Mails zählt der ursprüngliche Absender (aus der angehängten Originalmail oder dem „Von:“ im weitergeleiteten Text);
  nach ihm schlägt Fundus auch den Partner vor.
- Neu: Auf jeder Seite steht oben in der Seitenleiste „✉ 2 im Ausgang“, solange Nachrichten auf die Freigabe warten;
  ein Klick öffnet den Ausgang.
- Neu: Partnerfelder in Dialogen haben einen Link „Ansehen ↗“, der den Partner im Seitenpanel öffnet.
- Behoben: Nach „Speichern“ in einem Dialog kam fälschlich die Rückfrage, ob ungespeicherte Eingaben verworfen werden sollen.
- Behoben: „Kündigung erfassen“ aus einem Kündigungsschreiben schlug als letzten Tag einen Tag zu früh vor; „Absenden“ scheiterte
  dann an der Satzungsfrist.
- Behoben: Eine Mail als Kündigung einordnen mit ihrem Absender als „Betrifft“ meldete „Das Dokument hängt dort schon“.
- Behoben: Eine zweite Vorlage desselben Zwecks wurde zur Vorbelegung und von Automatiken (z. B. Mandatsbestätigung) genommen;
  sie ist jetzt eine eigene Vorlage, die Standardvorlage bleibt die älteste.

## 4. Dezember 2026

### Ansehen-Dialoge zeigen jede Datei lesbar (Mail, E-Rechnung, TIFF, Fundus-Betrachter)

- Geändert: Dateien in Antragsakte, Themenakte, Partnerakte (Zuwendungsbestätigung), gesendeten Nachrichten (Anhänge),
  Formular-Anlagen, Belegliste, Portaldateien und Regelwerk öffnen jetzt im Fundus-Betrachter über der Seite statt roh in
  einem neuen Tab. E-Mails und andere Dateien ohne Browser-Vorschau kamen dort bisher nur als Download.
- Geändert: Vorstand › Beschlüsse › Ansehen: zeigt jetzt den Antrag, über den entschieden wurde (mit Link zur Antragsakte), die
  Abstimmung mit den Stimmen je Person, das Ergebnis der Mitgliederversammlung und den Tagesordnungspunkt der Sitzung.
- Geändert: E-Rechnungen (XRechnung, ZUGFeRD als XML) zeigen sich in Dokumente › Ansehen und im Belegfenster lesbar mit
  Aussteller, Positionen und Summen statt nur des Hinweises „keine Vorschau“. Die XML bleibt das Original.
- Geändert: Rechnungen und Zuwendungsbestätigungen: „PDF“ und „XML“ öffnen im Fundus-Betrachter über der Liste; die XML der
  Rechnung zeigt sich lesbar statt als Download.
- Geändert: TIFF-Dokumente (alte Scanner, Faxe) zeigen sich im Ansehen-Dialog, auch mehrseitig; „Herunterladen“ liefert weiter die
  Originaldatei.
- Behoben: Post › Dokumente › Ansehen: Auch erledigte E-Mails (und Mails, die jemand ohne Bearbeitungsrecht öffnet) zeigen sich
  lesbar wie im Maileingang; vorher blieb die linke Hälfte leer.

### Infrastruktur vereinfachen: ./fundus, Sicherung nur mit Docker, Rollen durch migration

- Geändert: Betrieb: Im Serverordner liegt nur noch ein Werkzeug `./fundus` (aktualisieren, sichern,
  wiederherstellen, KI-Modell laden, Status) statt `aktualisieren.sh`, `sichern.sh`,
  `wiederherstellen.sh` und `docker/`. Die Abläufe kommen bei jedem Aufruf aus dem Image.
- Geändert: Sicherung: Auf dem Server muss außer Docker nichts installiert sein; `age` und `rclone`
  laufen im Fundus-Image. Der Zugang zum Cloud-Speicher steht in der `.env.owner`
  (`./fundus sichern einrichten` übernimmt ihn aus der bisherigen rclone-Konfiguration).
- Geändert: Datenbank: Rollen, Schema und Erweiterungen legt beim Start der Dienst `migration` an;
  die Datenbank braucht keine Dateien mehr aus dem Serverordner.
- Geändert: Sprachmodell Ollama ist wahlweise (`COMPOSE_PROFILES=ki` in der `.env`); ohne die Zeile
  holt und startet Docker es nicht.
- Geändert: Adressverzeichnis: Die Quelle des Kartenauszugs ist vorgegeben; geladen wird nur, wenn die
  Adressprüfung eingeschaltet ist.
- Geändert: CI: Das Tag `main` des Images wandert nur vorwärts.
- Behoben: Rücksicherung: Die Dokumente ließen sich nicht in den Speicher zurücklegen (Container ohne
  Sonderrechte).
- Behoben: Sicherung: Ein zweiter Lauf am selben Tag landete bei manchen WebDAV-Zielen nicht in der Cloud.
- Entfernt: Altlasten früherer Umstellungen in den Update-Skripten, der Workflow `ghcr-aufraeumen` und
  die systemd-Vorlagen im Repository.

### Nachträge Rücklastschrift: Knopf, Portal-Link in Mails, E-48 entschieden

- Geändert: **Rücklastschriften klären direkt von der Lastschriftseite:** Oben in Beiträge & Lastschrift › Lastschrift führt der Knopf **Rücklastschriften klären** zur Arbeitsliste, mit der Zahl der offenen Fälle. Bisher war sie nur über die Startseite erreichbar.
- Behoben: **Link „im Mitgliederportal“ in Mails führte ins Leere:** In den Vorlagen „Mitteilung zur Rücklastschrift“ und „Bitte um ein neues SEPA-Mandat“ zeigte der Link im Text nicht auf das Portal (der Fuß der Mail stimmte). Jetzt führt er auf die Seite „Bankverbindung“ im Portal unter dessen eigener Adresse, auch in Vorschau und Testmail.

### Rücklastschrift: Zahler anschreiben; Ausgang: Versandweg ändern

- Neu: **Zahler nach einer Rücklastschrift anschreiben:** In Beiträge & Lastschrift › Lastschrift › „Rücklastschriften klären“ markierte Zeilen mit **Anschreiben …** anschreiben. Je Zahler entsteht ein Schreiben nach der neuen Vorlage „Mitteilung zur Rücklastschrift“ (Mustertext), das den Grund der Bank, die offenen Beträge und eine weiterbelastete Gebühr nennt. Je nach Grund bittet es um eine neue Bankverbindung, um Überweisung oder kündigt den erneuten Einzug an (z. B. bei fehlender Deckung). Die Schreiben warten im Ausgang; zugleich setzt Fundus eine Mahnsperre (neuer Vereinsparameter, Vorgabe 14 Tage). Neue Spalte „Angeschrieben“.
- Neu: **Ausgang: Versandweg ändern.** Eine wartende Nachricht lässt sich mit ⇄ als Brief statt als E-Mail schicken oder umgekehrt, wenn eine Anschrift bzw. E-Mail-Adresse hinterlegt ist (und eine nötige Einwilligung vorliegt). Fundus setzt sie für den neuen Weg neu; ein bearbeiteter Text bleibt. Vorabankündigungen und Aussendungen behalten ihren Weg.

### Sammelgutschrift mit Mehrbetrag zuordnen (von Hand ergänzter Einzug)

- Behoben: Lastschrift › Sammelgutschrift zuordnen: Eine Gutschrift, die höher ist als der Sammelauftrag aus Fundus,
  weil im Online-Banking ein Einzug von Hand ergänzt wurde, wird jetzt erkannt und zugeordnet. Der Mehrbetrag
  bleibt als offener Zahlungseingang stehen und wird wie eine Überweisung einer Forderung zugeordnet.

## 3. Dezember 2026

### Pflichtenkalender: Abgabe- und Meldepflichten als Wiedervorlagen

- Neu: Start › Pflichtenkalender: Abgabe-, Melde- und Zahlungspflichten des Vereins (Steuererklärung für die
  Gemeinnützigkeit, Künstlersozialkasse, GEMA, Tombola, Transparenzregister, Versicherungen …) mit Erklärung und
  Link zur Behörde. „Übernehmen …“ macht daraus eine Wiedervorlage mit vorgeschlagenem Termin und zuständiger Rolle.

## 2. Dezember 2026

### CI: Image auch beim Start von Hand auf main bauen

### Erkannte Rechnungen per GiroCode bezahlen

- Neu: Kassenbuch › Belege: **Bezahlen** zeigt zu einer Rechnung mit IBAN einen GiroCode für die Banking-App,
  mit Warnung bei neuer oder geänderter IBAN und bei doppelter Rechnung. Danach „Als bezahlt kennzeichnen“;
  der Beleg steht auf „überwiesen“, bis der Kontoumsatz zugeordnet ist.
- Neu: Belege: neues Feld „Zahlungsreferenz“ (Kundennummer oder Verwendungszweck laut Rechnung), von der Erkennung vorbelegt.
- Neu: Post & Dokumente › Ansehen: Knopf „Bezahlen“ bei einer Rechnung, die noch zu bezahlen ist.
- Geändert: Belege › Berichtigen: auch Rechnungsnummer, Zahlungsreferenz und IBAN lassen sich nachtragen.

### CI: Tag main auch nach dem Commit der Änderungshistorie setzen

### Kein Text mehr aus Kacheln und Rahmen, Listen bei 1280 px ohne Seitwärtsrollen

- Geändert: Startseite: unter 1280 px zwei statt drei Spalten (links Wiedervorlagen und Termine, rechts „Zu erledigen“), damit die Titel der Wiedervorlagen lesbar bleiben.
- Geändert: Breitenprüfung `scripts/handbuch/breite-pruefen.cjs` misst auch 1600 px und meldet Text, der aus seinem Rahmen läuft, und Tabellen, die aus ihrer Kachel ragen.
- Behoben: Berichte (Steuer und Finanzen, Vermögen, Systemstatistik), Jahresbericht, Kassenprüfung und Partneransicht: höchstens zwei Kacheln nebeneinander; breite Tabellen wie die Vermögensübersicht nehmen die ganze Zeile. Vorher liefen Beträge auf breiten Fenstern bis zu 120 px aus der Kachel, auf dem Handy rollte die ganze Seite seitwärts.
- Behoben: Sicherung auf dem Handy: Statuskasten und Tabellen laufen nicht mehr rechts aus dem Bild.
- Behoben: Aussendungen, Postausgang, Projekte, Dokumentklassen, Inventar und Benutzer rollen bei 1280 px nicht mehr seitwärts: Titel und Bezeichnungen brechen um, Anhänge stehen unter dem Versandtag, der Beschluss unter der verantwortlichen Person, der Standort unter dem Verbleib, die E-Mail unter dem Namen, Betreff und Aussendung im Postausgang sind schmaler.
- Behoben: Listen: Der Filter-Trichter lag in Spalten ohne Sortierknopf über der Beschriftung (z. B. „Rücklage“ in Projekte).
- Behoben: Seitenleiste: „Beiträge & Lastschrift“ wird nicht mehr gekürzt (etwas weniger Rand links und rechts).

### Ausgehende Post in einer Struktur: Weiterleitung und Kontaktantwort als Nachricht

- Geändert: Ausgehende Post in einer Struktur (Datenmodell-Durchsicht, Befund 3): Weiterleitungen eingegangener Mails und
  Antworten auf Kontaktanfragen sind jetzt Nachrichten wie alle anderen. Freigabe, Versand, Rückläufer und Ansicht
  laufen über denselben Weg; bestehende Einträge übernimmt die Migration mit Zählprüfung.
- Geändert: Post & Dokumente › Ausgang: Auch Weiterleitungen (Betreff und Begleittext) und Antworten auf Kontaktanfragen lassen
  sich vor der Freigabe bearbeiten.
- Geändert: Eine Weiterleitung an einen Partner steht in seinem Reiter „Kommunikation“ und in seiner Auskunft.
- Geändert: Neue Stichtagsfunktion `nachricht_stand` für den Stand einer Nachricht (Postausgang, Kontaktformular-Eingang).
- Entfernt: Tabellen `mailweiterleitung`, `mailweiterleitung_ereignis`, `formulareingang_antwort`,
  `formulareingang_antwort_ereignis` (in `nachricht` aufgegangen).

### Änderungshistorie: doppelte Punkte unter PR 359 beheben

- Behoben: Änderungshistorie: Beim ersten automatischen Lauf standen unter PR 359 alle Punkte der ganzen Historie noch einmal, weil das Skript die neu erzeugte `CHANGELOG.md` für direkt geschriebene Einträge hielt.

### Änderungshistorie komplett aus der Git-Historie: je Tag, PR und Merge-Hash

- Geändert: Änderungshistorie (`CHANGELOG.md`) komplett neu: je Tag und je Pull Request mit Nummer, Titel und Merge-Commit, vom Projektstart am 17.11.2026 an. Sie wird mit `php scripts/changelog-erzeugen.php` aus der Git-Historie und den Einträgen in `changelog.d/` erzeugt. Die CI erzeugt sie nach jedem Merge auf `main` neu. Vorher blieb sie ab dem 24.11. stehen, weil die Einträge nur vor einem Release eingesammelt werden sollten.
- Entfernt: `scripts/changelog-sammeln.php`: Die Einträge in `changelog.d/` bleiben jetzt dauerhaft liegen.

### Anträge ohne antrag_zustand, Dependabot-Updates (PostgreSQL bleibt 18)

- Geändert: Anträge: Antragsbetreuer und Empfängerart stehen direkt am Antrag statt in einer eigenen Zeitreihe. Der Dialog „Betreuer und Empfängerart“ fragt kein „gilt ab“ mehr; frühere Werte zeigt das Änderungsprotokoll.
- Geändert: Abhängigkeiten: symfony/html-sanitizer 8.2.0, anchore/sbom-action 0.24.4, anchore/scan-action 7.4.3, Ollama 0.40.19 (Dependabot PR 345, PR 351, PR 352). PostgreSQL bleibt bei 18; Dependabot schlägt keine neue Hauptversion mehr vor.

### Zentrale Abfragefunktionen: offener Betrag, Anschrift, E-Mail, Mandat, Mitglied (E-53)

- Geändert: Datenbank: Wiederkehrende Fragen stehen einmal als Funktion statt an vielen Stellen von Hand (E-53):
  Sicht `forderung_stand` (offener Betrag), `partner_anschrift`, `partner_email` / `partner_zur_email`,
  `sepa_mandat_am` (Mandat nutzbar), Spalte `mitglied` in `mitgliedschaft_am`. Ein Test meldet neue Handabfragen.
- Geändert: Anschrift: Überall gilt die Postanschrift zuerst, dann Wohn- und Rechnungsanschrift (Listen, Briefe,
  Zuwendungsbestätigung); Rechnungen nehmen die Rechnungsanschrift zuerst, die Statistik zählt nach Wohnort.
- Geändert: E-Mail: Überall geht die Mail an dieselbe Adresse wie bei der Kanalwahl (zustellbar, bestätigt, neueste).
- Geändert: Ausbuchung: Wirksam Ausgebuchtes gilt überall als nicht mehr offen; eine beantragte Ausbuchung hält
  Mahnung und Lastschrift an.
- Behoben: Brief-Platzhalter `beitrag_offen` und Arbeitsliste „Beitragsinformation offen“ zeigten ausgebuchte Beiträge als offen.
- Behoben: Lastschriftlauf: Eine ausgebuchte oder zur Ausbuchung beantragte Forderung konnte wieder in einen Lauf kommen.
- Behoben: Antragsteller- und Rückfrage-Link, Portal-Änderungsmeldung und Weiterleitung gingen an die älteste
  E-Mail-Adresse, auch wenn sie unzustellbar war.
- Behoben: Lastschriftdatei: Ein Mandat, das bis zum Einzugstermin verfällt, fällt jetzt bei der Nachprüfung auf.

### Stammdatenpflege: Regler steuern die Vergleichsschärfe, Mandatsaktionen sichtbar

- Geändert: Partneransicht: Die Aktionen am SEPA-Mandat (Kontowechsel, Sperren/Entsperren, Widerruf, Widerruf zurücknehmen,
  Neues Mandat erbitten) stehen direkt an der Zeile statt im Menü ⋯. Korrekturen von Erteilung und Vorabankündigung
  und „Bestätigung erzeugen“ stehen klein im Kleingedruckten hinter dem, was sie ändern.
- Geändert: Stammdatenpflege › Dubletten: Der Regler heißt „Vergleichsschärfe“ und steuert, wie ähnlich Name, Straße und E-Mail
  sein müssen; vorher filterte er nur Paare mit exakt gleichem Merkmal. Neuer Vereinsparameter
  „Dublettenprüfung: Vergleichsschärfe“ in Prozent (Vorgabe 80) löst „Empfindlichkeit“ (niedrig/mittel/hoch) ab.
  Liste nach Ähnlichkeit sortiert, neue Spalte „Name ähnlich“.
- Geändert: Stammdatenpflege › Adressabgleich: Der Regler „Vergleichsschärfe“ setzt die Treffer-Schwelle der Ansicht; schwächere
  Treffer (ab 40 %) hebt der Abgleich dafür auf. Wirkt für Abgleiche ab diesem Stand.
- Geändert: Stammdatenpflege › Gleiche E-Mail: Regler „Vergleichsschärfe“ fasst ähnliche Adressen gleicher Domain zusammen.
  Gleiche IBAN erklärt per (i), warum sie immer exakt vergleicht.
- Geändert: Gruppen, Projekte, Rücklagen, Merkmale, Inventar, Helferplan und Veranstaltungen: „Ändern ab …“, „Beenden …“ und
  Ähnliches stehen als Symbole mit Tooltip direkt an der Zeile statt im Menü ⋯; die Zeilen bleiben einzeilig.

### Datenmodell: Partnername als Funktion, Kontaktantworten im Postausgang, Gruppen-Teiltabelle, Namensschema

- Geändert: Datenbank: Stichtagsfunktion `partner_name_am` (E-53) für Anzeige- und Sortiername; `Partner::zumStichtag` und
  14 weitere Stellen nutzen sie statt eines eigenen Joins, Namen erscheinen dort einheitlich mit Titel und
  Namenszusatz.
- Geändert: Datenbank: Die Partner einer „So lassen“-Gruppe der Stammdatenpflege stehen in der Teiltabelle
  `gemeinsamkeit_partner` mit Fremdschlüssel statt als Array in `gemeinsamkeit.partner_ids`; bestehende Gruppen werden
  beim Update übernommen.
- Geändert: Datenbank: `partner_namensantrag` heißt nach dem Namensschema (E-46) `partner_name_aenderung`; ältere
  Protokolleinträge werden unter beiden Namen gefunden, `TabellennamenTest` lässt keine neue Endung „antrag“ für
  beantragte Änderungen mehr zu.
- Behoben: Post & Dokumente › Postausgang: Antworten auf Kontaktanfragen aus dem öffentlichen Formular fehlten; sie stehen jetzt
  mit Stand (im Ausgang, wartet, versendet, verworfen) und Ansicht in der Liste.
- Behoben: Mitglieder › Jubiläen: Familien und Organisationen fehlten bei den Mitgliedsjubiläen.
- Behoben: Lastschrift › Kontoänderungen aus dem Portal: bei Familien und Organisationen stand kein Name.
- Behoben: Portal-Mails (Zugang, Änderungsmeldung): Familien und Organisationen wurden mit „Mitglied“ statt mit ihrem Namen
  angesprochen.

## 1. Dezember 2026

### Aussendungen: Klärungsfälle beim Ausweichweg, Hinweis beim Herausnehmen

- Geändert: Aussendungen: Die Aufteilung nennt Klärungsfälle beim Weg, auf den Fundus ausgewichen ist („2 Brief (davon 2 ohne
  zustellbare E-Mail-Adresse)“), statt „(2 zur Klärung)“ am Ende, das sich wie die Herausgenommenen las.
- Geändert: Aussendungen: Beim Herausnehmen aus einer Beitragsinformation sagt der Dialog deutlich, dass die Person unter
  „Beitragsinformation offen“ stehen bleibt; die Meldung danach ist eine Warnung.

### Wiedervorlagen für alles und neue Startseite

- Neu: Wiedervorlagen für alles: an Partner, Antrag, Thema, Beschluss, Sitzung, Dokument, Buchung, Veranstaltung oder Inventar,
  zuständig eine Person oder eine Rolle, mit Wiederholung (monatlich, vierteljährlich, jährlich), erledigen, verschieben,
  entfallen lassen (mit Grund) und wieder öffnen. Liste unter Start › Wiedervorlagen; Knopf „Wiedervorlage“ in den Akten.
- Neu: Startseite neu: Gruß mit Datum, Kennzahlen (Mitglieder, überfällige Beiträge, Bestand Geldkonten, neue Dokumente),
  „Meine Wiedervorlagen“ zum Abhaken und Verschieben mit Schnelleingabe, „Zu erledigen“ nur mit gefüllten Listen,
  nächste Termine und „Zuletzt bearbeitet“.
- Geändert: Vorstand › Aufgaben zeigt die Wiedervorlagen „nur Vorstand“; die bisherigen Aufgaben wurden übernommen.
- Geändert: Mitglieder › Wiedervorlagen ist in Start › Wiedervorlagen aufgegangen.
- Entfernt: Tabelle `aufgabe` (in `wiedervorlage` übernommen).

### Langsame Seiten: Kanalwahl gemeinsam, Vereinsparameter je Anfrage, Reiterzähler im Hintergrund

- Behoben: Post & Dokumente › Briefempfänger: lädt bei 1.000 Mitgliedern in 0,3 s statt 2,3 s. Die Kanalwahl liest die
  Daten aller Mitglieder auf einmal statt je Mitglied; das beschleunigt auch das Anlegen einer Aussendung und die
  Vorabankündigungen im Lastschriftlauf.
- Behoben: Verwaltung: Einzelne Seiten waren zufällig bis zu 2 s langsam, weil sie die Zahlen an den Reitern neu zählten.
  Sie zeigen jetzt den letzten Stand und zählen danach im Hintergrund neu.
- Behoben: Vereinsparameter werden je Anfrage nur einmal gelesen; viele Listen brauchen dadurch spürbar weniger
  Datenbankabfragen (vorher ein Fünftel aller Abfragen).

### Postausgang: alle ausgehende Post über alle Partner mit Stand

- Neu: Post & Dokumente › Postausgang: alle ausgehende Post über alle Partner in einer Liste, neueste zuerst. Mails und Briefe (Einzelnachrichten, Aussendungen, Mahnungen, Vorabankündigungen, Antworten), Systemmails und Weiterleitungen, je mit Stand (im Ausgang, wartet auf Versand, versendet, unzustellbar, im Briefstapel, gedruckt, zur Post, verworfen …), Suche, Spaltenfiltern, Zeitraum und Export. „Ansehen“ öffnet denselben Dialog wie am Partner; Zeilen im Ausgang führen per Knopf dorthin.

### Dialoge vereinheitlichen und Antworten im Posteingang wie die Mail am Partner

- Neu: Post & Dokumente › Texte › Vorlagen: „Vorschau (E-Mail)“ und „Vorschau (Brief)“ in den Dialogen „Neue Fassung“
  und „Vorlage anlegen“ zeigen den noch nicht gespeicherten Text mit Beispielwerten.
- Neu: Kontaktanfragen aus dem öffentlichen Formular lassen sich unter **Post & Dokumente › Formulare** mit **Antworten**
  direkt aus Fundus beantworten, auch wenn die Person kein Partner ist: mit Vorschau, Freigabe im Ausgang und Versand
  an die Adresse aus dem Formular. Vorher öffnete der Knopf das eigene Mailprogramm, und die Antwort lief am Ausgang
  und am Änderungsprotokoll vorbei.
- Geändert: Post & Dokumente › E-Mails › Antworten: derselbe Dialog wie die Mail an eine Person, mit Vorlagenauswahl
  (alle E-Mail-Vorlagen, „Antwort auf E-Mail“ vorne), Anrede und Gruß im bearbeitbaren Text, Platzhalter-Legende
  mit den Werten des Partners, Anhängen, „Sofort versenden“, Vorschau und Testmail. Der Betreff bleibt „Re: …“.
- Geändert: „Partner anlegen“ (das **+** neben einem Partner-Suchfeld) hat dieselben Anschriftfelder samt Adresssuche wie die
  Partneransicht.
- Geändert: Die Dokumentauswahl in allen Dialogen sucht nach Titel oder Nummer und zeigt Nummer, Titel, Dokumentklasse und
  Eingangsdatum. „Bezug hinzufügen“ in der Ablage nutzt die gemeinsame Partnersuche.
- Geändert: Alle IBAN-Felder (Neues Mitglied, Bankverbindung, Geldkonto, Beleg, Auslage, Förder-Auszahlung, Guthaben-Rückzahlung)
  prüfen Länge und Prüfziffer gleich und melden einen Fehler rot am Feld statt erst beim Speichern; die BIC wird
  ebenfalls geprüft. Platzhalter und Höchstlänge sind überall gleich.
- Geändert: „Antrag erfassen“ unter Auslagen zeigt bei einer neuen IBAN den Hinweis „Dieses Konto nutzen auch: …“.
- Geändert: Begründung (Korrektur, Storno) und Grund (Ablehnen, Verwerfen, Widerrufen) sehen in allen rund 50 Dialogen
  gleich aus: Pflichtfeld mit zwei Zeilen, höchstens 2.000 Zeichen, gleicher Hinweis auf das Änderungsprotokoll.
- Geändert: Knapp 20 Aktionen melden Erfolg und lesen die Liste neu wie alle anderen; Filter und Seite bleiben dabei stehen.
- Geändert: Einstellungslisten: „Ändern ab …“ ist in Mitgliedsarten, Kategorien, Aufteilungsschlüsseln, Mahnstufen, Förderstufen,
  Projekten, Gruppen, Rücklagen, Dauerspenden und Leistungsvereinbarungen ein gemeinsamer Dialog (Gilt ab, Felder,
  Frage nach späteren Einträgen, Anlass). Dauerspenden und Leistungsvereinbarungen fragen jetzt auch nach Anlass und
  späteren Einträgen, statt diese still zu behalten.
- Geändert: „Beenden …“ bei Ämtern, Rollen und „Gruppe auflösen“ nutzt den gemeinsamen Dialog; der Knopf heißt wie die Aktion.
- Geändert: Stichtag-Knopf in neun Listen und der Partneransicht aus einem Baustein; die Partneransicht zeigt jetzt auch
  „Stichtag: heute“ bzw. das gewählte Datum.
- Geändert: Die Aussendung hat nur noch einen Vorschau-Dialog für Mail und Brief: Empfänger wählen, Mail ansehen, **Brief (PDF)**,
  **Testmail an mich**.
- Geändert: „Bearbeiten“ im Ausgang und „Texte bearbeiten“ in der Aussendung haben dieselben Felder und dieselbe Vorschau wie
  die Mail aus der Partneransicht. Die Vorlagenauswahl heißt bei Mahnung, Vorabankündigung und Aussendung gleich
  („Vorlage E-Mail“, „Vorlage Brief“).
- Behoben: Meldung bei schon erfassten späteren Einträgen verwies auf ein Feld „Spätere Einträge“, das es nicht gibt.
- Behoben: Leistungsarten › Beenden fragte den ersten Tag ohne Gültigkeit und keinen Anlass; jetzt wie überall
  „Gültig bis einschließlich“ mit Anlass.
- Behoben: „Neue Fassung“ einer langen Vorlage passt wieder auf einen 1366×768-Bildschirm: Text und Platzhalter-Liste haben im
  Dialog eine eigene Bildlaufleiste, die Knöpfe unten bleiben sichtbar.
- Sicherheit: Die Dokumentauswahl zeigt nur noch Dokumente, die die Person sehen darf; vorher erschienen die Titel aller
  Dokumente. „Beleg erfassen“ und „Dokument anhängen“ prüfen die gewählte Nummer beim Speichern noch einmal.
- Sicherheit: Der Hinweis „Dieses Konto nutzen auch: …“ erscheint nur noch mit dem Recht „Bankdaten sehen“.

### Alle Stammdatenfelder in Mitglieder- und Partnerliste: Spalte, Filter, Export

- Neu: Jedes Stammdatenfeld lässt sich in der Mitglieder- und der Partnerliste als Spalte einblenden, im Spaltenkopf
  filtern, sortieren und exportieren, zum Beispiel die abweichende Briefanrede, Geburtsdatum, Hausnummer, weitere
  E-Mail-Adressen, Einwilligungen und freie Merkmale. Grundlage ist ein Feldkatalog (`App\Listen\Stammdatenfelder`);
  abgefragt werden nur die Felder, die gerade eingeblendet, gefiltert, sortiert oder exportiert werden.
- Neu: Gespeicherte Filter (und damit Aussendungen und regelbasierte Gruppen) nehmen die Trichter auf diese Felder mit
  (Kriterium `felder`).
- Neu: Bankdaten (Kontoinhaber, BIC, Mandat) als Spalten nur mit dem Recht „Bankdaten sehen“; die IBAN nur gekürzt und nie
  im Export. Bankdaten und freie Merkmale mit eigener Sichtbarkeit kommen nicht in gespeicherte Filter.
- Neu: Leitweg-ID in der Liste der Leistungsvereinbarungen, Grund der Befreiung in der Liste der Beitragsvereinbarungen,
  Partnernummer und Typ in der Mitgliederliste (ausgeblendet).
- Neu: Test `StammdatenfelderErreichbarTest`: Jede Spalte einer Stammdatentabelle muss im Feldkatalog, in einer Liste oder
  mit Begründung als nicht listenfähig eingeordnet sein. Neue Tabellen des Bereichs „Mitglieder:“ fallen sofort auf.
- Geändert: Merkmale stehen im Export der Mitgliederliste jetzt als normale Spalten (vorher eigener Zusatz).

## 30. November 2026

### Stammdatenpflege: Dubletten, Adressabgleich, gleiche E-Mail/IBAN, Seitenpanel

- Geändert: Zusammenführen: Offene Posten der Dublette (auch ältere Jahre aus einem Beitragslauf) gehen automatisch auf den
  bleibenden Eintrag über (Gutschrift dort, neue Forderung hier), ein Guthaben wird vorher verrechnet. Die Meldung
  nennt Bezug und Betrag. Sperrt nur noch ein Posten in einem Lastschriftlauf, der noch nicht eingereicht ist; kommt
  ein eingereichter Posten als Rücklastschrift zurück, überträgt Fundus ihn beim Erfassen.
- Geändert: Mitglieder: Der Reiter „Adressabgleich“ heißt „Stammdatenpflege“ und hat Unterreiter; die Dubletten sind dorthin
  gezogen (bisher Knopf „Dubletten prüfen“ in der Partnerliste).
- Geändert: Dubletten und Adressabgleich: Schieberegler für die Toleranz, wirkt sofort und nur für die Ansicht. Dubletten:
  Namensähnlichkeit (die Liste nennt sie jetzt in Prozent); Adressabgleich: ab welcher Ähnlichkeit ein einziger
  Vorschlag „sicher abweichend“ ist (auch für „Übernehmen“ der markierten).
- Geändert: Stammdatenpflege: Ein Klick auf einen Partner öffnet ihn in einem Seitenpanel über der Liste, statt zur Partnerliste
  zu wechseln; „Ganze Ansicht öffnen“ führt weiter, Strg-Klick öffnet wie bisher eine ganze Seite.
- Geändert: Stammdatenpflege: neue Unterreiter „Gleiche E-Mail“ und „Gleiche IBAN“ (IBAN nur gekürzt, nur mit Recht
  „Bankdaten sehen“): Gruppen von Partnern mit derselben Angabe, mit „So lassen“ (kommt wieder, wenn jemand dazukommt)
  und, bei zwei Partnern, „Zusammenführen …“. Beide zählen auf der Startseite als Arbeitsliste.
- Behoben: Adressabgleich: Eine Straße ohne Akzent (etwa „Papa-Straße“ statt „Pápa-Straße“) wird jetzt gefunden; der Vorschlag
  nennt die Schreibweise mit Akzent aus dem Adressverzeichnis.
- Behoben: Adressabgleich: Bei kurzen Straßennamen (bis sechs Buchstaben vor „straße“, „weg“ …) gilt ein einzelner Tippfehler
  noch als Vorschlag („Papu-Straße“ → „Pápa-Straße“), aber nie als „sicher abweichend“.
- Sicherheit: Die Partneransicht darf mit `?eingebettet=1` von Fundus selbst gerahmt werden (X-Frame-Options SAMEORIGIN,
  frame-ancestors 'self'); alle anderen Seiten bleiben DENY.

### CI: ungültige ci.yml nach PR 344 reparieren

### CI: Tests in zwei Teilen, schnellere Kontextpflicht

- Geändert: CI: Die Tests laufen in zwei Teilen gleichzeitig mit je einem Prozess mehr; die Gruppe „langsam“ läuft im PR
  nur, wenn er sie betrifft. Der apt-Cache des Testjobs trifft wieder.
- Behoben: Tests: Die Kontextpflicht leert die Angaben zum Vorgang mit einer statt fünf Abfragen (Testsuite 6 bis 10 % schneller).

### Adressverzeichnis: Laden repariert, Abgleich genauer

- Geändert: Adressabgleich trifft öfter: Bei Straßen mit mehreren Postleitzahlen entscheidet die Hausnummer, welche Postleitzahl
  richtig ist. Eine Straße, die OpenStreetMap in zwei Schreibweisen führt, gilt in beiden als bestätigt. Abkürzungen im
  Namen („Bgm.-…-Str.“, „F.-…-Str.“, „Zweiter …“) und ein Komma am Ende der Straße stören nicht mehr.
- Geändert: Kennt OpenStreetMap nur die Hausnummer nicht, steht die Anschrift in einer eigenen Gruppe „Hausnummer in
  OpenStreetMap unbekannt“ und zählt nicht mehr zu „zu klären“. Neu ist der Grund „Hausnummer unplausibel“ (etwa
  „46028“ aus einer Excel-Tabelle); der bleibt „zu klären“.
- Behoben: Adressverzeichnis: Laden über eine Adresse (`ADRESSVERZEICHNIS_QUELLE=https://…`) scheiterte mit „fgets(): … Bad file
  descriptor“. Fundus las aus dem falschen Ende der Röhre zu curl und zstd. Tests schicken jetzt einen echt mit zstd
  gepackten Auszug durch den ganzen Ladeweg; zstd ist dafür in CI, Cloud-Umgebung und Devcontainer.
- Sicherheit: Filament auf 5.12.2 angehoben (Sicherheitsmeldungen zu 5.12.0 vom 28.11.2026, u. a. versteckte Pivot-Attribute im
  Zustand der Oberfläche). Neuer Text „(Pflichtfeld)“ für Pflichtfelder auf Deutsch ergänzt.

### Eigenes Adressverzeichnis statt Photon (E-55)

- Neu: Eigenes Adressverzeichnis statt Photon (E-55): Tabellen `adressverzeichnis*` mit allen Straßen und Hausnummern
  Deutschlands aus OpenStreetMap, zwei Bestände zum Umschalten ohne Unterbrechung, ohne Koordinaten.
- Neu: Adressverzeichnis laden: `php artisan fundus:adressverzeichnis-laden` liest den OpenStreetMap-Auszug aus
  `ADRESSVERZEICHNIS_QUELLE`. Der Hintergrund lädt beim ersten Mal und danach monatlich nachts; Fundus prüft
  währenddessen mit dem bisherigen Bestand weiter. Die Sicherung lässt die Kartendaten aus.
- Neu: Fehlertolerante Suche über Trigramme (`pg_trgm`): Bestehende Installationen legen die Erweiterung beim nächsten
  Start im Dienst `migration` an (mit dem Superuser-Kennwort aus `.env.owner`), neue über `rollen.sql`.
- Entfernt: Photon ist abgebaut: kein Compose-Dienst `adressdienst` mehr, kein Ordner `docker/adressdienst/`, keine Einträge
  `ADRESSDIENST_*`, `PHOTON_JAVA_OPTS` und `FUNDUS_MEM_ADRESSDIENST`. `aktualisieren.sh` entfernt den alten Container.
  Von Hand: Volume `adressdaten` löschen und einen Block `adressdienst:` aus der `compose.override.yaml` nehmen
  (Installationsanleitung Abschnitt 3).
- Entfernt: Vereinsparameter „Gebiet der Adressprüfung“ ohne Wirkung: Das Verzeichnis kennt ganz Deutschland und ordnet
  Vorschläge nach der Nähe zur Postleitzahl des Vereins.

### Fuzzing 30.11.: alle 13 Funde behoben (Eingaben, Mailabruf, Kontoauszug, Listen-Import, IBAN, Formulardrossel)

- Behoben: Mailabruf: Eine Mail mit unbrauchbarem Datum oder NUL-Bytes im Kopf blockierte den Abruf
  aller folgenden Mails.
- Behoben: Kontoauszug: Posten über 0,00 €, sehr viele Posten (über 4.369) oder eine riesige Entgeltsumme
  führten zum Abbruch; gleichnamige Dateien in verschiedenen Ordnern einer ZIP-Datei zeigten auf dasselbe Dokument.
- Behoben: Listen-Import: Eine einzige Zeile mit falscher PLZ oder E-Mail kippte den ganzen Import; sehr
  große Dateien werden jetzt schon beim Lesen abgewiesen.
- Behoben: Altdaten: Beträge werden ohne Gleitkomma gelesen, zu große kommen als Rest zur Klärung.
- Behoben: IBAN: geschützte Leerzeichen (aus PDF oder Webseite kopiert) zählen wie Leerzeichen; die Länge
  je SEPA-Land wird geprüft.
- Sicherheit: Formulare, Portal und Verwaltung: Eingaben mit NUL-Byte oder ungültigem UTF-8 enden mit
  „400 Ungültige Eingabe“ statt mit einem Serverfehler.
- Sicherheit: Öffentliche Formulare: Die Drossel zählt bei IPv6 das /64-Netz eines Anschlusses; ist die
  Grenze aller unbestätigten Eingänge erreicht, steht eine Warnung im Log.
- Sicherheit: Kontoauszug: Dateien mit DOCTYPE werden auch in UTF-16 abgewiesen.

### Adressabgleich: Hintergrund erreicht den Adressdienst, Zusammen- und Getrenntschreibung

- Geändert: Adressabgleich: Andere Zusammen-, Getrennt- oder Bindestrichschreibung der Straße gilt nicht mehr als bestätigt,
  sondern kommt als Korrekturvorschlag. Abkürzungen wie „Str.“ und Quadrate wie „Q7“ bleiben bestätigt.
- Behoben: Adressabgleich stand bei „0 von …“ und hielt nach drei Versuchen mit „Adressdienst nicht erreichbar“ an: Der Dienst
  `hintergrund`, in dem der Abgleich seit dem letzten Update läuft, hing nicht im Netz `adressen`. Bestehende
  Installationen übernehmen die neue `compose.yaml` mit `aktualisieren.sh`.
- Behoben: Adressprüfung: „Trützschler Straße“ fand keinen Treffer, weil der Adressdienst nach ganzen Wörtern sucht.
  Findet er nichts, fragt Fundus jetzt ein zweites Mal in der anderen Zusammen- oder Getrenntschreibung
  („Trützschlerstraße“, „Mannheimer Straße“), beim Prüfen und im Suchfeld „Anschrift suchen“.

### Adressabgleich im Hintergrund, Gründe für „nicht gefunden“, Zeitplan-Aufgaben und Reiterzahlen sofort

- Neu: Mitglieder › Adressabgleich: Bei „nicht gefunden“ steht jetzt der Grund dabei: Straße gibt es im Ort nicht
  (wahrscheinlich falsch erfasst), Ort am Rand des Kartenauszugs, Ort unbekannt, unvollständig oder Ort außerhalb
  des Kartenauszugs. Filter „nicht gefunden, bitte prüfen“ und „außerhalb des Kartenauszugs“; „bitte prüfen“ zählt
  zu „zu klären“ und in der Arbeitsliste „Anschriften zu klären“, „außerhalb“ nicht. Neue Spalte
  `adressabgleich_ergebnis.grund`.
- Neu: Adressabgleich: Wahlweise startet Fundus alle paar Monate selbst einen neuen Abgleich im Hintergrund
  (Vereinsparameter „Adressabgleich regelmäßig“, Vorgabe 0 = nur von Hand).
- Neu: Tastatur: Alt einen Moment gedrückt halten zeigt über den ersten neun Reitern eines Bereichs ihre Taste
  („Alt+1“ … „Alt+9“). Loslassen, eine andere Taste, ein Klick oder ein Fensterwechsel blenden sie aus. Der Schalter
  „Tasten ohne Strg“ in der Tastenübersicht schaltet die Schilder mit ab.
- Neu: Kassenbuch: Wahlweise schreibt Fundus Buchungen am letzten Tag der Festschreibungsfrist selbst fest
  (Vereinsparameter „Automatisch festschreiben am Ende der Frist“, Vorgabe aus). Buchungen ohne Beleg bleiben
  überfällig auf der Arbeitsliste.
- Neu: Fundus vermerkt den Verfall von SEPA-Mandaten (36 Monate ohne Lastschrift) jede Nacht, nicht erst beim nächsten Lastschriftlauf. Die neue Arbeitsliste und der Filter „Mandat verfällt bald“ zeigen Lastschriftzahler, deren Mandat in den nächsten Monaten verfällt (Vereinsparameter „Vorwarnung vor Mandatsverfall“, Vorgabe 3 Monate).
- Geändert: Mitglieder › Adressabgleich: Der Abgleich läuft im Hintergrund weiter, auch wenn die Seite geschlossen ist
  (vorher nur bei offenem Fenster). Die Seite zeigt nur noch den Fortschritt; wer gestartet hat, bekommt am Ende
  einen Hinweis „Adressabgleich fertig“ mit den Zahlen, beim nächsten Klick in Fundus oder nach dem nächsten Anmelden.
  Bei gestörtem Adressdienst drei Versuche im Abstand von fünf Minuten, dann angehalten bis „Fortsetzen“.
  Neue Betriebseinstellung `ADRESSDIENST_PAUSE` (Sekunden zwischen zwei Schritten, Vorgabe 1).
- Behoben: Reiter: Die Zahl offener Punkte bleibt nach einer eigenen Änderung nicht mehr bis zu 30 Sekunden stehen, sondern
  zählt mit dem Klick neu. Erledigt man den letzten Punkt, verschwindet sie sofort.

### develop 30.11.: Verwaltung als App, Kontextpflicht, Rückfrage, Stichtagsfunktionen, Hochladegrenze

- Neu: Fenster zum Bearbeiten: Sind Felder geändert und nicht gespeichert, fragt Fundus vor dem Verwerfen nach (Esc, X, Abbrechen/Schließen, Klick neben das Fenster, Neuladen, Tab schließen, Seitenwechsel auch im SPA-Modus). Ohne Änderung schließt das Fenster wie bisher sofort.
- Neu: Verwaltung als App installierbar (Chrome, Edge, Safari am Mac, Handy): eigenes Fenster ohne Adressleiste, als
  Symbol das Vereinslogo. In Chrome und Edge am Rechner steht „Person suchen“ oben in der Titelleiste neben den
  Fensterknöpfen; Strg+K springt dorthin.
- Neu: Ohne Verbindung zeigt die installierte App die Seite „Keine Verbindung zum Server“ statt einer Fehlermeldung des
  Browsers. Gearbeitet wird weiter nur mit Verbindung.
- Geändert: Hochladen: Ein Dokument darf jetzt 100 MB groß sein statt 25 MB. Die Grenze lässt sich in der `.env` mit `FUNDUS_HOCHLADEN_MB` ändern;
  ZIP-Grenze, Livewire und PHP ziehen mit (`php artisan fundus:hochladegrenze` zeigt, was gilt). Neu
  `FUNDUS_HOCHLADEN_MINUTEN` für langsame Leitungen. E-Mails (.eml) folgen weiter `POSTFACH_HOECHSTGROESSE_MB`.
- Geändert: Änderungsprotokoll: Das Merk-Token („angemeldet bleiben“) erzeugt keine Einträge mehr; es änderte sich bei jeder An- und Abmeldung. An- und Abmeldungen stehen weiter im Anmeldeprotokoll.
- Geändert: Änderungsprotokoll: Der Arbeitsstand der Hintergrund-Erkennung im Eingang und die Wiederholungen von KI-Vorschlägen bei ausgefallenem Dienst erzeugen keine Einträge mehr. Ergebnis und Übernahme eines Vorschlags stehen weiter im Protokoll.
- Geändert: Datenbank: Neue Funktionen für die Mitgliedschaft am Stichtag (`ist_mitglied`, `mitgliedschaft_am`, `mitgliedschaft_eintritt`, `mitgliedschaft_austritt`, E-53). Rund 20 Stellen (Portal, Briefe, Wiedervorlagen, Versammlung, Statistik, Beitragslauf, Mitgliederliste) lesen jetzt daraus statt aus eigenen Joins.
- Geändert: Seitenwechsel in der Verwaltung laden nur noch den Inhalt nach, nicht die ganze Seite (Filament-SPA-Modus).
  Dateien, PDFs, Exporte, Portal und Formulare öffnen sich wie bisher.
- Geändert: Die Schnellsuche öffnet einen Treffer ebenfalls ohne Neuladen.
- Behoben: Anlassbriefe nach einem Statuswechsel (Streichung, Ausschluss, Kontowechsel, Mandatswiderruf) und das Zurücksetzen in der Einrichtung schrieben teilweise ohne Vorgang ins Änderungsprotokoll.
- Behoben: Eingang: Löschen einer Mail oder eines Anhangs brach je nach Datenbestand mit „stack depth limit exceeded“ ab; die Prüfung der Anhänge rief sich endlos selbst auf.
- Sicherheit: Änderungsprotokoll: Auch Laravels eigene Schreibzugriffe auf Benutzerkonten (neu berechneter Kennwort-Hash), das Setzen des Kennworts über den Link und der zweite Faktor stehen jetzt mit Änderungsart und Quelle im Protokoll statt als „technisch“.
- Sicherheit: Tests: Der Protokoll-Trigger lehnt in den Tests jede Änderung ohne Vorgang ab (Kontextpflicht, E-52). So fällt jeder neue Schreibpfad ohne `Kontext::vorgang()` sofort auf.
- Sicherheit: Abmelden leert den Zwischenspeicher des Browsers für Fundus (Clear-Site-Data). Der Service Worker der App
  speichert nur Skripte, Stile, Schriften und Symbole, nie Seiten oder Daten.

## 29. November 2026

### Abkürzungen in Masken und Dialogen, Auslagen zahlen an Bankverbindung

- Neu: **Neues Mandat erbitten** an verfallenen und gesperrten SEPA-Mandaten, in der Partneransicht und in Beiträge & Lastschrift › Vereinbarungen & Mandate. Öffnet den Mail- oder Brief-Dialog mit der neuen Vorlage „Bitte um ein neues SEPA-Mandat“ (Mustertext), ausgefüllt mit Mandatsreferenz und Grund; mit Link „Hier Mandat erteilen“ ins Portal, wenn dort „Bankverbindung ändern“ an ist, sonst mit der Papiervorlage „SEPA-Lastschriftmandat“ als Anhang.
- Neu: Partneransicht › Übersicht: Gruppe „Spenden“ mit Summe je Jahr, den letzten Spenden und den
  Zuwendungsbestätigungen der Person, dazu „Spende erfassen“, „Bestätigung ausstellen“ und „Danken“.
  Sichtbar mit „Kassenbuch einzeln sehen“, die Knöpfe mit „Kassenbuch buchen“.
- Neu: Vereinbarungen & Mandate, Spenden, Dauerspenden, Zuwendungsbestätigungen, Anträge und Zahlungseingänge:
  Der Name der Person führt zur Partneransicht. Bei Zahlungseingängen nur, wenn der Zahler feststeht
  (zugeordnet oder als einziger Inhaber des Kontos).
- Neu: Post & Dokumente › Ausgang: Im Fenster „Ansehen“ stehen unten „Freigeben“, „Freigeben und nächste“ und
  „Verwerfen …“, mit denselben Regeln wie die Knöpfe der Zeile (Vier-Augen-Freigabe, ausgegraut mit Grund).
- Neu: Post & Dokumente › E-Mails und Dokumente: Im Fenster „Ansehen“ blättern ‹ › bzw. die Tasten ← und → zur vorigen
  oder nächsten Mail bzw. zum vorigen oder nächsten Dokument der Liste. Dokumente nur in der reinen Ansicht; ein
  Dokument, das sich noch einordnen lässt, blättert nicht, damit keine Eingabe verloren geht.
- Neu: Kassenbuch › Kontoumsätze: Passt ein Eingang eindeutig zu einer offenen Beitragsforderung, schlägt „Umsatz buchen“
  unten „Beitrag gleich zuordnen“ vor (angehakt, Kategorie der Beitragsart vorbelegt); Buchen und Zuordnen geschehen
  in einer Transaktion.
- Neu: Kassenbuch › Kontoumsätze: Sammelaktion „Als Beitrag buchen“ für markierte Eingänge mit eindeutigem Vorschlag;
  übersprungene Eingänge werden mit Grund gemeldet.
- Neu: Kassenbuch › Kontoumsätze: Mit einer Spendenkategorie (neuer Vereinsparameter „spenden.kategorien“, Vorgabe „Spenden“)
  fragt „Umsatz buchen“ nach Spender und Zweckbindung; die Geldspende entsteht mit der Buchung. Spender vorbelegt aus
  früheren Spenden derselben IBAN bzw. einer eindeutigen Bankverbindung.
- Neu: Kassenbuch › Fenster einer Buchung: „Spende erfassen“ unter einem Eingang, solange eine Einnahme noch keine Spende ist.
- Neu: Kassenbuch › Kontoumsätze: „Buchen und nächster“ im Dialog „Umsatz buchen“ bucht und öffnet gleich den
  nächsten offenen Umsatz der Liste (Reihenfolge und Filter der Liste).
- Neu: Post & Dokumente › Dokumente, Einordnen: Eine Kündigung oder ein Papier-SEPA-Mandat mit „Betrifft“ führt nach
  „Speichern“ gleich in die Partneransicht zu „Kündigung erfassen“ (mit dem Eingangsdatum des Schreibens) bzw. zu
  „SEPA-Mandat erfassen“ (vorbelegt; das Mandat verweist auf das Dokument). Für Papier-Mandate gibt es dasselbe auch
  im Menü der Zeile.
- Neu: Tastatur: Enter auf einer markierten Zeile öffnet in Kassenbuch › Kontoumsätze „Buchen“ und in Kassenbuch › Belege
  „Umsatz zuordnen“ bzw. „Bestätigen“ (Listen ohne Fenster „Ansehen“).
- Neu: Vorstand & Anträge › Antragsakte: Eine Förder-Auszahlung kann auf ein Konto des Empfängers gehen (Bankverbindung
  des Antragstellers oder z. B. des Schulträgers, fehlende per „+“ anlegen) und steht nach der Freigabe in der
  Überweisungsdatei der Kasse, wie Auslagen und Guthaben-Rückzahlungen (A9).
- Neu: Antragsakte: „Buchen …“ an der freigegebenen Auszahlung bucht den passenden Kontoumsatz mit Kategorie, Projekt aus
  dem Beschluss und dem Antragsteller als Partner; danach verlinkt die Akte auf die Buchung.
- Neu: Kassenbuch › Kontoumsätze › Buchen: erkennt eine Förder-Auszahlung an Betrag und Antragsnummer oder IBAN, belegt
  Text und Projekt vor und vermerkt die Buchung an der Auszahlung.
- Neu: Post & Dokumente › E-Mails: Bei einer Mail mit genau einem PDF-Anhang öffnet „Anhang einordnen“ in der Zeile gleich
  das Einordnen-Fenster des Anhangs.
- Neu: Partner-Suchfelder in Spende, Dauerspende, Sammelbestätigung, Rechnung, Mail zuordnen und Helfer eintragen: „+“ legt eine
  fehlende Person oder Organisation im kleinen Fenster an, ohne den Dialog abzubrechen. Vorbelegt mit dem Absender der Mail
  bzw. dem Kontoinhaber des Kontoumsatzes, mit Dublettenhinweis und „Diesen nehmen“.
- Neu: Tastatur: Alt+1 … Alt+9 öffnet den ersten bis neunten Reiter des Bereichs (Strg+Ziffer belegt der Browser).
  Der Schalter „Tasten ohne Strg“ in der Tastenübersicht gilt auch hier.
- Neu: Kassenbuch › Kontoumsätze: Bei einem erkannten Rückläufer einer Fundus-Lastschrift führt „Als Rücklastschrift
  übernehmen“ in der Zeile direkt zur Übernahme, mit genau diesem Umsatz vorgewählt.
- Neu: Seitenleiste: Schnellsuche „Person suchen“ nach Name, Partner- oder Mitgliedsnummer, E-Mail, Ort und
  (mit „Bankdaten sehen“) IBAN oder IBAN-Ende; ein Treffer öffnet die Partneransicht. Strg+K springt von
  überall hinein, ↑/↓ und Enter wählen.
- Neu: Tastatur: Strg+Enter löst in Fenstern mit „… und nächste“ diesen Schritt aus (Festschreiben und nächste,
  Buchen und nächster, im Ausgang Freigeben und nächste); sonst speichert Strg+Enter wie bisher. Strg+S speichert immer.
- Geändert: Auslagen: Das Erstattungskonto ist jetzt eine Bankverbindung der Person statt einer IBAN-Kopie am Antrag, wie bei
  der Förder-Auszahlung. Portal und „Antrag erfassen“ bieten vorhandene Konten an; eine neue IBAN wird eine
  Bankverbindung (eine gleiche vorhandene wird wiederverwendet). Überweisungsdatei und „Auszahlung …“ lesen das Konto
  aus der Bankverbindung, ältere Anträge weiter aus ihrer Momentaufnahme.
- Geändert: Post & Dokumente › Dokumente, Ansehen und einordnen: Die Felder rechts stehen zweispaltig, die Vorschau ist etwas
  schmaler. Kontoumsatz und Kategorie sind so auch bei 1366 × 768 ohne Scrollen zu sehen.

## 27. November 2026

### Eigenbeleg-PDF ohne Unterschriftsfelder (papierlos)

- Geändert: Kassenbuch › Eigenbeleg: Das PDF hat keine Unterschriftsfelder mehr, sondern sagt, dass es ohne Unterschrift gilt;
  wer angelegt und bestätigt hat, steht schon auf dem Blatt und im Änderungsprotokoll. Wer Felder für einen
  Papierordner will, schaltet den Vereinsparameter „Unterschriftsfelder auf dem Eigenbeleg“ ein.

### Buchungsansicht: Eigenbeleg und Beitrag zuordnen, Knöpfe aufgeräumt

- Neu: Kassenbuch › Buchung ansehen: Knopf **Eigenbeleg** bei den Belegen. Er legt einen Eigenbeleg an und ordnet ihn
  gleich der Buchung zu, vorbelegt mit Datum, noch fehlendem Betrag, Gegenpartei des Kontoumsatzes und Buchungstext.
  Auch im Zeilenmenü ⋯ › Beleg.
- Geändert: Buchungsfenster aufgeräumt: Oben stehen nur noch die Schritte für die ganze Buchung (Festschreiben farbig,
  Korrigieren, Zeilen ändern, Verwerfen bzw. Stornieren). Zuordnen, Hochladen und Eigenbeleg stehen in der
  Überschrift „Belege“, Anhängen bei „Weitere Dokumente“.
- Geändert: Kassenbuch › Buchung ansehen: Unter jedem Eingang steht, welcher Forderung er zugeordnet ist und was noch offen ist.
  Mit **Beitrag zuordnen** geht die Zuordnung (z. B. Beitragsüberweisung oder Barzahlung) gleich dort, mit demselben
  Dialog wie unter Beiträge & Lastschrift › Zahlungseingänge.

### Portal: Adresssuche, Abmelden, E-Mail-Schutz, abgelaufene Links, Pflichtseiten am Portalhost

- Neu: E-Mails an Mitglieder, die ihren Beitrag selbst zahlen, tragen im Fuß den Link „Beitrag bequem per Lastschrift? Hier Mandat erteilen“ ins Portal (Vereinsparameter `kommunikation.lastschrift_hinweis_mail`, Vorgabe an). Nach der Anmeldung geht das Portal jetzt auf die angeklickte Seite statt auf die Übersicht.
- Neu: Portal › Meine Kontaktdaten: Suchfeld „Anschrift suchen“ mit Vorschlägen beim Tippen aus dem selbst betriebenen Adressdienst, wie in der Verwaltung. Ohne Adressprüfung, ohne JavaScript oder bei Störung fehlt das Feld.
- Geändert: Portal und Formulare: Ein abgelaufener oder abgeschnittener Link aus einer E-Mail zeigt die Seite „Dieser Link ist abgelaufen“ mit Knopf für einen neuen Link statt „403 Invalid signature“.
- Geändert: Impressum, Datenschutzhinweise und Satzung auch unter `/portal/…`; Portal-Fußzeile und Mail-Fuß verlinken mit eingeschaltetem Portal diese Fassung statt `/formulare/…` (mit eigener `PORTAL_URL` also nicht mehr den Host der Verwaltung).
- Sicherheit: Portal: Die Anmeldeseite meldet eine noch offene Portalsitzung im Browser ab; die Seite hinter dem Brief-Code (`/p/CODE`) ebenso, wenn der Code nicht zur angemeldeten Person gehört. Eine Verwaltungsanmeldung bleibt.
- Sicherheit: Impressum und Datenschutzhinweise: E-Mail-Adressen stehen nicht mehr als Klartext im HTML (Schutz vor Adress-Sammlern); Besucher sehen einen normalen mailto-Link.

### Portalmails mit Vorrang, Portalfunktionen schaltbar, Hinweis zum Anmeldelink

- Neu: Mitgliederportal: Jede Funktion ist einzeln schaltbar (Einrichtung › Mitglieder & Portal › „Portal: was Mitglieder
  selbst tun können“), dazu die Anmeldung per Kennwort, Anmeldelink oder beidem. Ab Werk aus: Kündigung, Auslagen
  und Anträge zur Mitgliederversammlung. Ausgeschaltetes verschwindet aus dem Portal, die Adresse antwortet mit 404.
- Geändert: Mitgliederportal und Formulare: Anmelde-, Kennwort- und Bestätigungslinks gehen über eine eigene Warteschlange „eilig“
  mit eigenem Arbeiter raus und warten nicht mehr hinter Versandwellen, KI-Lesungen oder Exporten.
- Behoben: Portal-Startseite: Der Hinweis „der Anmeldelink geht immer“ klang, als liefe der Link nie ab. Jetzt steht dort,
  dass man sich jederzeit per Link anmelden kann und jeder Link 15 Minuten und nur einmal gilt.

### Brief: Absenderzeile einzeilig, Logo bündig rechts, Kurzweg /p

- Geändert: Briefe: Die Absenderzeile über dem Anschriftfeld bleibt einzeilig. Zeilenumbrüche der Anschrift werden zu „·“,
  zu lange Zeilen werden bis 6 pt kleiner gesetzt, und der neue Vereinsparameter „Absenderzeile im Sichtfenster“
  ersetzt Name und Anschrift durch eine eigene, kürzere Zeile.
- Geändert: Das Vereinslogo steht in Briefen, Rechnungen, Zuwendungsbestätigungen, Berichten und Formularen bündig am
  rechten Rand; ein schmales (rundes) Logo saß bisher mittig in einem breiten Feld.
- Geändert: „Post lieber per E-Mail?“: Auf dem Brief steht die Kurzadresse `https://<Portal>/p` (mit `https://`), der
  QR-Code führt auf `…/p/CODE`. Der Kurzweg `/p` leitet auf die Seite „E-Mail statt Brief“ weiter.

### Mitgliederportal optional unter eigener Adresse (PORTAL_URL)

- Neu: Mitgliederportal unter eigener Adresse: Mit `PORTAL_URL` in der `.env` (z. B. `https://portal.example.org`) liegt
  das Portal unter einem eigenen Hostnamen, die Verwaltung bleibt unter `APP_URL`. Portallinks, auch in E-Mails und
  im QR-Code auf Briefen, zeigen dann dorthin; alte Portaladressen unter `APP_URL` leiten weiter. Unter dem
  Portalhost gibt es nur das Portal. Ohne `PORTAL_URL` bleibt alles wie bisher.

### Aussendung: Vorlage je Versandweg nach dem Zweck vorauswählen

- Geändert: Post & Dokumente › Aussendungen › Aussendung vorbereiten: Nach der Wahl des Zwecks ist je Versandweg die Vorlage
  schon ausgewählt, wenn es für diesen Zweck genau eine passende gibt, samt ihren festen Anhängen.

### Beitragsinformation an Selbstzahler; Empfänger aus Aussendungen herausnehmen

- Neu: Beitragslauf: Nach dem Ausführen nennt der letzte Schritt, wie viele Überweiser noch auf ihre Beitragsinformation
  warten, und „Beitragsinformation vorbereiten“ öffnet die Aussendung schon ausgefüllt.
- Neu: Aussendungen: Empfänger „Offener Beitrag ohne Beitragsinformation“ (nur bei der Beitragsinformation), auch für Zahler
  ohne eigene Mitgliedschaft.
- Neu: Startseite: Arbeitsliste „Beitragsinformation offen“.
- Neu: Die Kasse („Kassenbuch buchen“) darf die Beitragsinformation vorbereiten und freigeben, andere Aussendungen weiterhin
  nur mit „Rundmail an alle“.
- Neu: Aussendungen: Unter „Empfänger“ lassen sich vor der Freigabe markierte Empfänger mit Begründung herausnehmen und
  wieder aufnehmen.
- Behoben: Handbuch: Der GiroCode für Selbstzahler steht auch in der E-Mail.

### Lücken zwischen Fachkonzept und Code schließen (Abgleich 27.11.) und Kleinigkeiten

- Neu: Barrierefreiheit (WCAG 2.1 AA): Formulare und Portal mit axe-core geprüft (23 Seiten ohne Verstoß), Prüfskript
  `scripts/barrierefreiheit/axe-pruefen.cjs` und ein Test, der fehlende Beschriftungen oder Alternativtexte meldet.
- Neu: Vereinsparameter „Stichtag für den Beitrag“ (`beitrag.stichtag`): Der Beitragslauf rechnet Betrag, Befreiung und
  Mitgliedsart wahlweise mit dem Stand am Beginn des Beitragsjahres (Vorgabe, wie bisher) oder am Fälligkeitstag.
  Mit „Fälligkeitstag“ gilt eine Änderung im laufenden Jahr schon für dieses Jahr. Der Hinweis zur
  Vorabankündigung in der Partneransicht rechnet mit demselben Stichtag.
- Neu: Verwaltung › Datenschutz › Datenschutzinformation: Nachweis, wer welche Fassung der Datenschutzhinweise
  wann auf welchem Weg bekommen hat (Fachkonzept 17.3). Mails mit dem Link im Fuß zählen von selbst, Briefe und
  Aushändigung vermerkt man einzeln oder für alle markierten. Nach einer neuen Fassung stehen alle wieder auf der
  Liste. Auf der Startseite als Arbeitsliste „Datenschutzinformation fehlt“.
- Neu: Lastschriftlauf: Der Einzugstermin muss ein Bankarbeitstag (TARGET2) sein, die Datei muss mit dem
  Einreichungsvorlauf der Bank noch rechtzeitig ankommen (Vorgabe zwei Bankarbeitstage), und die Summe darf ein
  eingetragenes Einreicherlimit nicht übersteigen (Fachkonzept 8.1, E7). Die Vorschau zeigt den frühesten möglichen
  Termin; Lauf und Datei werden sonst abgelehnt.
- Neu: Listen-Import (Partnerliste › „Liste importieren“): eine Helfer- oder Spenderliste (CSV, Excel, OpenDocument) einlesen,
  Spalten zuordnen, prüfen und dann Personen in eine Gruppe aufnehmen, ein Merkmal setzen oder Nicht-Gefundene
  neu anlegen. Zuordnung über Partnernummer, E-Mail oder Name; Ähnliches bleibt zur Prüfung liegen. Der Import
  steht als ein Vorgang im Änderungsprotokoll (Fachkonzept 6.4, 18.3).
  Eine gefundene E-Mail-Adresse mit ganz anderem Namen bleibt *unklar* (z. B. gemeinsame Adresse in der Familie).
- Neu: Verwaltung › Löschliste: auch Spender, Helfer, Antragsteller und Interessenten ohne Mitgliedschaft, mit eigenen Fristen aus dem Katalog der Aufbewahrungsklassen (Fachkonzept 17.4). Laufende Dauerspende, erteilte Einwilligung und Gruppenzugehörigkeit halten auf.
- Neu: E-Mails: Im Fuß jeder Mail stehen Links auf Impressum und Datenschutzhinweise, sobald der Verein die Texte hinterlegt hat (Fachkonzept 15.4).
- Neu: E-Mails: Rundbrief, Veranstaltungseinladung und Spendenaufruf haben einen Abmeldelink im Fuß und als Kopfzeile `List-Unsubscribe` (Fachkonzept 11.3, § 7 UWG, Art. 21 DSGVO). Die Seite dahinter meldet erst per Knopf ab und trägt einen Widerspruch beim Partner ein.
- Neu: Partneransicht: „Mitteilung zur Zusammenführung …“ holt die Mitteilung nach, wenn sie beim Zusammenführen
  vergessen wurde.
- Neu: Persönliche Mail aus der Partneransicht: Knopf „Vorschau“ neben „Testmail an mich“ zeigt die Mail, wie sie
  hinausginge, mit Logo.
- Neu: Persönliche Mail und persönlicher Brief: Auch Anlassvorlagen (z. B. Mitteilung zur Zusammenführung, Mahnung) sind
  als Ausgangstext wählbar. Werte, die nur der Anlass kennt, stehen als Lücke ‹…› im Text; Vorschau und Testmail zeigen sie,
  erstellt wird erst, wenn alle Lücken ausgefüllt sind.
- Neu: Partneransicht › SEPA-Mandat: **Erteilung korrigieren …** und **Ankündigung korrigieren …** berichtigen ein falsch
  erfasstes Erteilungsdatum oder den Erteilungsweg bzw. Datum und Weg der letzten Vorabankündigung, mit Begründung.
  Jede Korrektur steht als eigene Zeile mit altem und neuem Wert; die Ankündigung selbst bleibt unverändert.
- Neu: Berichte › Unterlagen: Verfahrensdokumentation, VVT und TOMs in der Fassung des laufenden Programmstands, zum
  Lesen und Drucken als PDF, je nach Rolle (Fachkonzept 19.1 Regel 5). Der Vereins-Export enthält sie im Ordner
  `dokumentation/`.
- Neu: Rechtematrix änderbar (Verwaltung › Zugang › Rechte): Rechte einer Rolle ab heute oder später ändern, mit
  Begründung. Bei eingeschalteter Freigabe „Rollenvergabe“ setzt eine zweite Person um, sonst Nachkontrolle;
  Rechte einer eigenen Rolle erweitert niemand allein (Fachkonzept 4.3, I63 bis I65).
- Neu: Eigene Rollen des Vereins anlegen und umbenennen, z. B. „Festausschuss“ nur mit Veranstaltungen. Sie
  beginnen ohne Rechte und werden wie die festen Rollen vergeben.
- Neu: Arbeitsliste „Rechteänderungen freigeben“.
- Neu: Vorstand & Anträge › Regelwerke: Gegenüberstellung alt/neu zweier Fassungen, Absatz für Absatz mit markierten
  Wörtern, zum Drucken als Anlage der Einladung zur Mitgliederversammlung (Fachkonzept 12.5, 14.1).
- Neu: Berichte › Statistik und Jahresbericht: Teil „Spenden und Zuwendungsbestätigungen“ mit Anzahlen und Summen über drei Jahre (Fachkonzept 9, 16).
- Neu: Berichte › Kassenprüfung: Blatt „Spenden“ im Prüfungspaket mit jeder Spende, jeder ausgestellten Zuwendungsbestätigung (Partnernummer statt Name) und einem Abgleich, der nicht gedeckte Bestätigungen zeigt (Fachkonzept 10.14).
- Neu: Verpflichtung auf Vertraulichkeit (Fachkonzept 17.7): Trägt der Verein den Text unter Post & Dokumente ›
  Einstellungen › Vorlagen (Rechtliches) ein, bestätigt ihn jedes Verwaltungskonto vor dem ersten Blick auf Daten
  und nach jeder neuen Fassung. Die Benutzerliste zeigt, wer wann bestätigt hat.
- Neu: Zugriffsprotokoll mit Löschfrist (Fachkonzept 17.4): Ein täglicher Lauf löscht Ansichten nach einem Jahr und
  Exporte nach drei Jahren (Vereinsparameter `datenschutz.zugriffsprotokoll_ansicht_tage` und `_export_tage`).
  Ändern bleibt verboten; die Datenbank hält mindestens 30 Tage bzw. ein Jahr ein.
- Geändert: Mail-Fuß: Der Link zum Mitgliederportal steht jetzt mit Impressum, Datenschutzhinweisen und Abmeldelink in einer
  Zeile unter der Anschrift.
- Geändert: Mails mit Abmeldelink tragen zusätzlich `List-Unsubscribe-Post` (Ein-Klick-Abmeldung nach RFC 8058, von Gmail und
  Yahoo bei Massenversand verlangt).
- Geändert: Berichte › Kassenprüfung: Der Kasten „Inhalt des Prüfungspakets“ nennt das Blatt mit Spenden und
  Zuwendungsbestätigungen.
- Geändert: Automatische Nachrichten: Die vier Einstellungen heißen jetzt „nie“, „aus (wählbar)“, „an (abwählbar)“ und
  „immer“ statt „aus“, „anbieten“, „vorschlagen“ und „automatisch“. Gespeicherte Einstellungen gelten unverändert.
- Geändert: Formulare und Portal: Nach dem Absenden sind fehlerhafte Felder für Screenreader als ungültig markiert und auf die
  Fehlerliste verwiesen; der Tastaturfokus ist ein deutlicher Ring.
- Geändert: Einrichtung: Die Akzentfarbe muss auf Weiß mindestens 4,5 : 1 Kontrast haben, zu helle Töne lehnt Fundus ab.
- Geändert: Einrichtung: Die Erklärung zum Schalter „Ehrenamtspauschale zahlen“ sagt jetzt richtig, dass es den Auslagenantrag gibt, die Art „Ehrenamtspauschale“ darin aber noch nicht.
- Geändert: Kanalwahl: Ein ausdrückliches „nein“ zu einem Einwilligungszweck schließt auch Mitglieder von Rundbrief und Einladungen aus (bisher galt es nur für Nichtmitglieder).
- Geändert: Aussendungen: Der Textteil der Mail enthält jetzt wie bei Einzelnachrichten den Portal-Link und die Fußlinks.
- Geändert: Ausgang › Ansehen zeigt Mails formatiert mit Vereinslogo statt nur als Text (das Logo ging beim Versand
  schon immer eingebettet mit).
- Geändert: `Berechtigungen::rollenAm()` liefert Rollenschlüssel statt `App\Zugang\Rolle`, damit eigene Rollen überall
  mitzählen; `Rollenvergabe::beantragen()` nimmt auch einen Schlüssel.
- Geändert: Dubletten zusammenführen: Sind beide Mitglied, entfällt der Beitrag der doppelten Mitgliedschaft rückwirkend für
  jedes Jahr, in dem noch nichts bezahlt oder eingezogen ist. Die Vereinbarung ist ab Jahresbeginn befreit, eine
  schon gestellte Forderung wird als Erstattung gutgeschrieben. Ein offenes Mitgliedskonto der Dublette hält das
  Zusammenführen deshalb nicht mehr auf.
- Geändert: Der gewählte Beitrag des bleibenden Eintrags (z. B. die Summe) gilt ab demselben Tag; ist der Beitrag des
  Jahres schon gestellt, wird der Unterschied nachgefordert.
- Geändert: Wurde der Eintritt beim Zusammenführen vorverlegt, beginnt die Beitragsvereinbarung des bleibenden Eintrags ab
  demselben Tag wie der Wegfall der Dublette (mit später erteiltem Mandat bis dahin als Überweisung). Vorher meldete
  der Beitragslauf „keine Beitragsvereinbarung“.
- Geändert: Partneransicht › SEPA-Mandat: Der Hinweis „muss neu angekündigt werden“ rechnet den Betrag wie der Beitragslauf
  mit dem Stand am Beginn des Beitragsjahres; eine Änderung im laufenden Jahr löst ihn erst für das nächste aus.
- Behoben: Löschliste: „Frist ab“ zeigt bei Spendern, Helfern und Förderanträgen den Beginn der Frist (1. Januar nach dem
  letzten Bezug) statt des Tags der Spende oder des Dienstes.
- Behoben: Druckseiten (Inventarverzeichnis, Teilnehmerliste, Gegenüberstellung, Unterlagen): Beim Drucken lag eine graue
  Fläche des mobilen Menüs über der Seite, und oben stand der Menüknopf.
- Behoben: Berichte › Unterlagen: Die erste Spalte der Tabellen im VVT brach Wörter Buchstabe für Buchstabe um.
- Behoben: Löschliste: Bei schmalem Fenster (1024 px) stehen die beiden Löschknöpfe unter dem Erklärtext, statt ihn in eine
  schmale Spalte zu drücken.
- Behoben: Vorschau von Mails (Mail-Dialog, Ausgang, Kommunikationsverlauf): Das Vereinslogo fehlte, weil der Vorschaurahmen es
  auf null Breite verkleinerte. Die verschickten Mails trugen es immer.
- Behoben: Regelwerke › Gegenüberstellung: Kopf- und Fußzeilen der PDFs und reine Seitenangaben wie „Seite 2 von 5“ werden
  nicht mehr mitverglichen und erscheinen nicht mehr als Änderung, wenn sich der Seitenumbruch verschiebt.
- Sicherheit: Im Echtbetrieb ohne eingerichtete E-Mail (`MAIL_MAILER=log`) bleibt das Mitgliederportal geschlossen, und die
  Verwaltung zeigt der Administration ein Warnband; ebenso bei einer Datenbank auf einem anderen Rechner ohne
  `DB_SSLMODE=verify-full` (Audit B-09, B-10).

### Code entschlacken: Listenrahmen, gemeinsame Bausteine statt Kopien

- Geändert: Oberfläche: Partner-Suchfelder zeigen ihre Treffer überall gleich als „Name (Nr.), Ort“ (vorher drei verschiedene
  Formate und 20 oder 30 Treffer).
- Geändert: Dauerspenden und Leistungsvereinbarungen: „Beenden …“ fragt wie alle anderen Beenden-Dialoge den letzten Tag mit
  Gültigkeit und den Anlass statt „Ab“.
- Geändert: Nach dem Speichern in einer Liste bleiben Filter und Seite stehen (vorher setzten einige Listen die Tabelle zurück).
- Geändert: Code entschlackt (rund 2.200 Zeilen weniger): gemeinsamer Rahmen für Listenseiten (`Listenseite`), ein
  `speichern()` statt über 60 Kopien, `Auswahlfeld` für Partner und Dokumente, `MistralVerbindung`, Datumsanzeige
  nur über `Anzeige::datum`, PHP-8.4-Schreibweisen.
- Behoben: Verwaltung › Rollen: Das Ende des Prüfungszeitraums war an Tagen mit Zeitumstellung um einen Tag verschoben.
- Behoben: Jahresbericht-Entwurf: Bei einem Fehler von Mistral steht jetzt der Grund in der Meldung.

### Ablage-Stand: Fehler vor Rückstand, Hinweis ohne Ziel, Demo-Läufe gekennzeichnet

- Geändert: Verwaltung › Sicherung, externe Ablage: Ein gerade gescheiterter Lauf wird mit seinem Fehler gezeigt, auch wenn zugleich
  Dateien seit mehr als 24 Stunden warten; bisher verdeckte der Rückstand die Ursache. Ist ein Ziel nicht eingerichtet,
  weist der Stand darauf hin, dass die Läufe darunter nichts über den heutigen Stand sagen.
- Geändert: Die erfundenen Ablage-Läufe der Handbuch-Daten tragen die Meldung „Demo-Daten, nichts übertragen.“

### Kassenprüfungspaket mit Eigenbelegen, Handbuch auf dem Handy lesbar

- Neu: Berichte › Kassenprüfung: Eigenbelege in der Übersicht (Anzahl und Summe der gültigen) und als eigenes Blatt im Prüfungspaket mit Begründung, Bestätigung, Zustand und verknüpften Buchungen.
- Geändert: Handbuch auf dem Handy: Suche und Inhalt stehen über dem Text und laufen nicht mehr mit; die Kapitelliste klappt hinter „Inhalt“ auf. Breite Tabellen im Handbuch scrollen seitlich statt abgeschnitten zu werden.

### Abhängigkeiten aktualisieren: Symfony 8.1, Filament 5.12, Laravel 13.44, Docker-Images

- Geändert: Abhängigkeiten aktualisiert: Laravel 13.44.1, Filament 5.12, Livewire 4.4.10, PhpSpreadsheet 5.12,
  Guzzle 8.6 und Symfony 8.1 (vorher 7.4). Fundus verlangt damit PHP 8.4 (`composer.json` `^8.4`).
- Geändert: Container: FrankenPHP 1.14.0 (PHP 8.4.28), neu gebaute Images für PostgreSQL 18.7, Node 26 und Composer,
  Ollama 0.40.17, Vite 8.4.0; CI-Aufräum-Action ghcr-cleanup 1.3.0.
- Entfernt: Ausnahme für die picomatch-Warnung GHSA-fc5q-39xc-vjpf (E-32): `npm audit` meldet sie nicht mehr.

## 26. November 2026

### Dubletten mit IBAN und Mitteilung, Partner-Übersicht, Briefstapel aktualisieren, Tastenkürzel

- Neu: Post & Dokumente › Briefstapel: Menü „Aktualisieren“ bis „zur Post“. „Neu setzen“ holt Briefkopf, Fußzeile und Logo
  von heute, „Neu aus Vorlage …“ fasst gewählte Briefe aus der heute gültigen Vorlagenfassung neu; diese warten
  danach auf eine neue Freigabe. Der ersetzte Stapel bleibt als Nachweis (E-51).
- Neu: Nachrichten speichern die Werte ihrer Platzhalter (Betrag, Fälligkeit …) und ob sie einen eigenen Text tragen.
- Neu: Dublettenprüfung: gleiche IBAN zählt bei ähnlichem Namen als gemeinsames Merkmal. Ein gemeinsames Konto bei
  anderem Namen (Familienkonto) ist nur ein Hinweis „Dieses Konto nutzen auch“, in der Partneransicht und beim
  Erfassen einer IBAN (Neues Mitglied, Bankverbindung hinzufügen oder ändern).
- Neu: Zusammenführen: Der Dialog zeigt beide Einträge nebeneinander (Mitgliedschaft, Eintritt, Beitrag, Mandat). Sind
  beide Mitglied, endet die doppelte Mitgliedschaft (Grund „Zusammenführung“, kein Austritt); der Beitrag ist wählbar
  (Summe vorbelegt, höherer oder unverändert), der frühere Eintritt gilt, eine Notiz hält den Stand fest.
- Neu: Neue automatische Nachricht „Mitteilung zur Zusammenführung“ (Vorgabe anbieten) über den Ausgang, ohne Name oder
  Anschrift des anderen Eintrags.
- Neu: Tastenkürzel in der Verwaltung: In Listen markieren ↑/↓ eine Zeile, Enter öffnet sie, / springt ins Suchfeld,
  N öffnet „… anlegen“. Im Fenster „Ansehen“ blättern ←/→ (und die neuen Knöpfe ‹ ›) zum vorigen bzw. nächsten
  Eintrag der Liste, mit ihren Filtern und über die Seitengrenze; ebenso auf der Partneransicht, wenn sie aus der
  Mitglieder- oder Partnerliste kommt. Strg+Enter und Strg+S speichern. „?“ bzw. Benutzermenü › Tastenkürzel zeigt
  die Übersicht; dort lassen sich Tasten ohne Strg abschalten.
- Geändert: Partneransicht: Stammdaten, Mitgliedschaft und Beiträge & Bank stehen zusammen im neuen Reiter „Übersicht“, einer
  Tabelle mit den Gruppenzeilen Person, Mitgliedschaft und Beitrag & Bank; das Mitgliedskonto folgt darunter. Die
  häufigsten Schritte einer Mitgliedschaft stehen in ihrer Gruppenzeile, die übrigen unter „Weitere Schritte“, die
  Knöpfe am SEPA-Mandat im Menü „⋯“. Alte Links auf die früheren Reiter öffnen die Übersicht.
- Geändert: Partneransicht: Die IBAN steht gekürzt; erst „IBAN zeigen“ zeigt sie ganz und schreibt das ins Zugriffsprotokoll
  (vorher zählte schon das Öffnen des Reiters Beiträge & Bank).
- Entfernt: Partneransicht: der Kurzüberblick über den Reitern; die Übersicht zeigt dieselben Werte.

### CI: Image nach dem Merge in etwa 2 statt 5 Minuten

- Geändert: CI: Nach einem Merge steht das Image nach etwa 2 statt knapp 5 Minuten auf ghcr.io. Auf `main` laufen Bau, Stückliste, Prüfungen und Tests gleichzeitig; Prüfungen und Tests, die der PR schon grün hatte, entfallen bis auf PHPStan. Der Tag `main` kommt erst auf das Image, wenn alles grün ist.

### Layout: ohne Kopfzeile, ein Zahnrad je Bereich, Hilfe als (?) am Titel

- Geändert: Verwaltung ohne Kopfzeile: Vereinslogo und Einklapp-Pfeil oben in der Seitenleiste, Benutzermenü (Profil, Hell/Dunkel,
  Abmelden) unten darin; die Reiterleiste steht ganz oben. Auf dem Handy öffnet ☰ die Seitenleiste.
- Geändert: Ein Zahnrad je Bereich, immer rechts in der Reiterleiste: „Listen im Bereich …“ (bisher Menü-Reiter „Einstellungen“),
  „Werte für diese Seite“ (bisher Zahnrad in der Aktionsleiste, ohne Recht ausgegraut) und „Alle Einstellungen des
  Vereins …“. Bei 1024 px nur das Symbol.
- Geändert: Hilfe: Statt des Knopfs „Handbuch“ steht ein (?) neben dem Seitentitel. Es öffnet rechts ein Seitenpanel mit dem
  Handbuch-Abschnitt der Seite, mit „Ganzes Kapitel“ und „Im eigenen Fenster“; F1 öffnet es, Esc schließt es.
- Geändert: Verwaltung: Benutzer, Rollen und Rechte stehen im Menü-Reiter „Zugang“ neben „Datenschutz“.
- Geändert: Post & Dokumente: Die Seite „Texte“ heißt „Vorlagen“. „Automatische Nachrichten“ gibt es nur noch als eigene Seite im Zahnrad-Menü,
  nicht mehr als Knopf auf der Seite Vorlagen und nicht unter „Werte für diese Seite“.

### Gespeicherte Daten sichtbar machen (Mahnstufen, Stichwörter, Begründungen, „von X am Y“)

- Neu: Beiträge & Lastschrift › Mahnstufen (Menü „Einstellungen“): die Regelliste des Mahnwesens mit Abstand in Tagen
  ansehen, ab einem Tag anlegen, ändern und beenden. Bisher setzte nur die Einrichtung die Stufen.
- Neu: Post & Dokumente › Dokumentklassen: neue Spalte „Stichwörter“ mit den Erkennungsregeln je Klasse; der Knopf
  „Stichwörter“ legt neue an und schaltet vorhandene ab oder wieder ein.
- Neu: Einheitliches (i) „von Person am Tag: Grund“ für Begründungen, Freigaben und Abschlüsse, die bisher nur gespeichert
  waren (Helfer `App\Protokoll\Erfassung`; was nur im Änderungsprotokoll steht, nur mit Recht „Änderungsprotokoll sehen“).
- Neu: Kontoänderungen: Ansicht „Erledigte“ mit Ergebnis und Ablehnungsgrund.
- Neu: Löschliste Dokumente: Ansicht „Gelöschte“ mit den Nachweisen gelöschter Dokumente.
- Neu: Überweisungsdatei: Knopf „Erzeugte Dateien“ mit erzeugten und verworfenen Dateien.
- Neu: Texte: Knöpfe „Zwecke und Kanäle“ (Katalog der Kommunikationszwecke zum Nachlesen) und „Abgelöste Vorlagen“.
- Neu: Mitgliedschaft: Ausschlussverfahren (auch eingestellte) mit Begründung, Anhörung, Beschluss und Berufung.
- Geändert: Angezeigt werden jetzt auch: aufgehobene Zahlungen und Guthaben (Zahlungseingänge, Mitgliedskonto), Ausbuchungen mit
  Entscheidung, abgelehnte Formulareingänge, herausgefallene Lastschriftpositionen mit Person, Aussendungen und Nachrichten
  im Ausgang (wer, Grund), Auszahlungsfreigaben, Ende und Grund einer Amtsführung, Identitätsprüfung und Verlängerung bei
  Betroffenenanfragen, aufgehobene Zusammenführungen, Sache und Wertnachweis bei Sachspenden, bisherige Mandatsreferenz,
  „festgeschrieben von“ und nacherfasste Belegnummer im Buchungsfenster, wer Datenschutzvorfälle gemeldet und bewertet,
  Bestätigungen ausgestellt, Haushaltspläne eingetragen, Sitzungen, Themen und Abstimmungen geschlossen, eingeladen,
  Briefstapel gedruckt, Auslagen geprüft und ausgezahlt, Regelwerke und Formularfassungen freigegeben hat, Prüfrollen
  „nur lesend“, Helfererinnerungen, Zugang und Antwortlink beim Antrag, „Maschinell angezeigt“ beim Bescheid.

### Eingang bearbeiten: sofort öffnen, Vorschläge Seite für Seite, Haken heißt fertig

- Geändert: Post & Dokumente › Dokumente: Die Schere öffnet „Eingang bearbeiten“ sofort mit allen Seiten als Kacheln, ohne
  Zwischenseite und ohne Bestätigungsdialog. Das Lesen füllt die Vorschläge Seite für Seite nach; jede Kachel zeigt
  einen Laufbalken (Bild, Text, Klasse). Aufteilen geht erst, wenn alle Seiten gelesen sind.
- Geändert: Eingang bearbeiten: Vorschläge an der Kachel bestätigt man mit „Stimmt“ (grün); „Falsch“ (rot) öffnet erst die
  Auswahl. Die beiden Knöpfe füllen zusammen die Breite der Kachel, auch auf dem Smartphone. Was von Hand gesetzt ist (Beginn, Weglassen, Klasse), überschreibt das Lesen nicht mehr.
- Geändert: Eingang bearbeiten: Nach dem Aufteilen bleibt die Maske offen; die Klasse an der Kachel ordnet den Teil dann direkt ein.
- Geändert: Eingang bearbeiten: Haken heißt fertig. „Stimmt“ (oder „Falsch“ mit einer anderen Klasse) legt das Schriftstück sofort
  an und ordnet es ein; es verlässt den Eingang, seine Kacheln werden grau und seine Seiten stehen fest. „N Schriftstücke
  anlegen“ legt nur noch den Rest ohne Klasse in den Eingang.
- Geändert: Eingang bearbeiten: Über den Kacheln „Alle Vorschläge übernehmen“ und „Alle Vorschläge verwerfen“; beide erst, wenn
  alle Seiten gelesen sind, bis dahin ausgegraut mit Lesebalken.
- Behoben: Eingang bearbeiten: Kacheln fielen aus dem Raster oder fehlten beim Nachladen (vor allem auf dem Handy), sobald an
  einer Kachel Knöpfe für die Klasse standen. Die Großansicht öffnet jetzt ein Klick auf das Seitenbild statt auf die
  ganze Kachel; „Stimmt“ und „Falsch“ sind zwei breite Knöpfe, und bei 1024 px passen die Seitenbilder in die Kacheln.
- Behoben: Eingang bearbeiten: Die Vorschaubilder haben eine feste Größe (640 Bildpunkte, JPEG). Scans mit übergroßen
  Seitenmaßen lieferten bisher je Seite rund 650 KB; auf dem Smartphone erschienen die Seiten nur nach und nach.
- Sicherheit: Symfony-Pakete auf 7.4.24 (mailer, routing, http-kernel, http-foundation, mime) und html-sanitizer 8.1.12
  aktualisiert: behebt CVE-2026-133746, CVE-2026-133754 (URL-Erzeugung zu fremdem Host), CVE-2026-133755
  (Mailer nach STARTTLS) und weitere Advisories vom 25.11.2026.

### Portalzugang in Partneransicht und Mitgliederliste anzeigen

- Neu: Partneransicht: Die Kopfzeile zeigt bei eingeschaltetem Mitgliederportal, ob die Person einen Zugang hat („Zugang seit …“, „gesperrt“, „kein Zugang“).
- Neu: Mitgliederliste: Spalte und Filter „Portal“ (Zugang, gesperrt, kein Zugang), auch für gespeicherte Filter und Aussendungen.

### Eingang: Teile bleiben im Eingang, schnellere Stapelanalyse, echter Fortschritt, lernende Erkennung

- Neu: Post & Dokumente › Eingang bearbeiten: Klasse direkt an der ersten Kachel jedes Schriftstücks wählen, größere Seitenbilder; „N Schriftstücke anlegen“ legt die Teile im Eingang an, ein einzelnes Schriftstück geht direkt in den Einordnen-Dialog.
- Neu: Lernende Erkennung: schlägt Klasse und Seitengrenzen aus bisherigen Einordnungen und den Stichwörtern der Erkennungsregeln vor (Vereinsparameter „Lernende Erkennung“); speichert nur gehashte Wortzähler, keinen Text. Stand im Kasten „KI-Dienst“ der Einrichtung.
- Neu: Einordnen-Dialog: der passende Kontoumsatz und die Kategorie sind vorbelegt.
- Geändert: Ein aufgeteilter Scan-Stapel bleibt im Eingang, bis alle Teile eingeordnet sind; die Teile entstehen ohne Klasse im Eingang. Die Dokumentliste zeigt „aufgeteilt, x von n Teilen eingeordnet“.
- Geändert: Spalte „KI“ und Eingang bearbeiten zeigen den echten Fortschritt („Texterkennung: 12 von 23“); abgebrochen ist ein Lauf erst nach 16 Minuten ohne Lebenszeichen.
- Geändert: Während der Hintergrund liest, heißt der Knopf „Jetzt ohne KI lesen“; Aufteilen geht erst mit fertiger Analyse.
- Behoben: Stapelanalyse deutlich schneller: Seiten werden einmal gerendert statt zweimal, Tesseract liest mehrere Seiten gleichzeitig (Vereinsparameter „Texterkennung gleichzeitig“).
- Behoben: Große Stapel standen nach 16 Minuten fälschlich auf „Fehler“ bzw. der Balken blieb bei 100 % stehen.

### Vereinslogo in Verwaltung, Anmeldung, Druckseiten und als Portal-Favicon

- Neu: Verwaltung: Das Vereinslogo steht oben links in der Seitenleiste und auf der Anmeldeseite, daneben klein „Fundus“.
- Neu: Mitgliederportal und öffentliche Formulare: Das Browser-Symbol (Favicon) zeigt das Vereinslogo. Die Verwaltung behält das Fundus-„F“, damit man die Reiter auseinanderhält.
- Neu: Druckseiten (Inventarverzeichnis, Bestandsbestätigung, Teilnehmer- und Helferliste): Vereinslogo rechts oben.

## 25. November 2026

### Freigabeprüfung: Rechte der Nextcloud-Freigabe richtig lesen

- Behoben: Verwaltung › Sicherung, Freigabeprüfung: meldete bei richtig eingerichteten Nextcloud-Freigaben („nur Erstellen“)
  fälschlich „Bearbeiten“ und „Löschen“. Fundus liest jetzt `ocs:share-permissions` statt der nicht vorhandenen
  Eigenschaft `nc:share-permissions` und wertet die Buchstaben `D`/`NV` am Freigabeordner nicht mehr als Rechte.

### Nicht zugeordnete E-Mails im Eingang löschen

- Geändert: Eingang: Nicht zugeordnete E-Mails lassen sich löschen, zusammen mit ihren Anhängen. Ein ungeprüfter Partner-Vorschlag sperrt
  nicht mehr, und der Abruf legt eine gelöschte Mail aus dem Postfach nicht neu an (E-49).
- Behoben: Eingang: Geht beim Löschen nichts, nennt die Meldung den Grund.

### Nachrichten vor dem Versand einzeln bearbeiten

- Neu: Post & Dokumente › Ausgang: E-Mails und Briefe lassen sich vor der Freigabe einzeln bearbeiten, mit Vorschau. Früherer Wortlaut und bearbeitende Person bleiben nachvollziehbar.
- Neu: Aussendungen: eigener Text für einzelne Empfänger bis zur Freigabe.
- Geändert: Mahnungen und Vorabankündigungen warten im Ausgang und zählen erst nach der Freigabe als gemahnt bzw. angekündigt. Verworfene sind wieder offen, überholte lassen sich nicht mehr freigeben.
- Geändert: Muss eine zweite Person freigeben, darf das auch niemand sein, der die Nachricht bearbeitet hat.

### Einrichtung und Texte nach Thema, eine Vorlage für E-Mail und Brief, GiroCode in E-Mails

- Neu: Seite **Texte** (Post & Dokumente › Einstellungen): alle Texte des Vereins nach Thema, mit Einsatzort und Versandregel, Schalter „Nur Texte, die ich ändern darf“. Vorlagen, Impressum, Datenschutzhinweise, Mandatstext, Texte am QR-Code, Formulartexte und KI-Anweisungen an einer Stelle (Fachkonzept 11.3).
- Neu: Zahnrad auf den Fachseiten: zeigt und ändert die Einrichtungswerte, die dort wirken (Fachkonzept 5.12).
- Neu: Texteditor mit schmaler Werkzeugleiste und sichtbarer Formatierung in Vorlagen, Mail und Brief an eine Person, Formular-Einleitung, MV-Protokoll, Impressum und Datenschutzhinweisen; gespeichert wird weiter Markdown.
- Neu: Texte: Filter „Eigene“ und „Geänderte“.
- Neu: Texte: **Mustertexte › Vorlagen aktualisieren** hebt nie geänderte Vorlagen gesammelt auf den heutigen Mustertext, als neue Fassung mit Vergleich bisher/neu.
- Neu: Statistik „Codes auf Briefen“: gedruckte Codes, Öffnungen, Umstellungen, beantragte Lastschriften und Zahlungen über den GiroCode, nur als Anzahl je Jahr. Der GiroCode kennzeichnet dafür den Verwendungszweck mit „via QR“.
- Neu: **Eine Vorlage für E-Mail und Brief**, mit Bedingung `{{#wenn brief}}` für Unterschiede, Trennen und Zusammenlegen auf der Seite „Texte“. Gleiche Paare legt die Migration zusammen; alle Fassungen bleiben.
- Neu: GiroCode auch in E-Mails an Selbstzahler und in Mahnungen per E-Mail: eingebettetes Bild und dieselben Angaben als Text. Vorschauen von Vorlage und Brief zeigen ihn jetzt auch.
- Neu: Bedingungen (`{{#wenn …}}`, mit „sonst“) lassen sich in der Platzhalter-Legende anklicken und schließen markierten Text ein.
- Neu: Kalender-Abo (ICS) mit geheimem Link in Portal und Verwaltung (Fachkonzept 14.2).
- Neu: Rechnungs-PDF mit ZUGFeRD-Metadaten; mit Leitweg-ID als XRechnung (7.9).
- Neu: Zähler an den Reitern mit der Zahl offener Punkte aus den Arbeitslisten (Fachkonzept 19.2).
- Neu: Impressum und Datenschutzhinweise auf jeder Seite des Mitgliederportals (15.4).
- Geändert: **Einrichtung** nach Themen und Gruppen statt alphabetisch: ein Formular je Gruppe, Suche über alles, Filter „Fehlt noch“ und „Vom Standard abweichend“; Werte ausgeschalteter Funktionen sind ausgeblendet. Die Tabelle bleibt als „Alle Werte“. Dafür haben Parameter und Kommunikationszwecke Gruppe und Reihenfolge (`parameter_definition`, `kommunikationszweck`).
- Geändert: „Verwaltung“ führt im Normalbetrieb direkt zur Einrichtung; Einrichtungsassistent und Abnahme stehen danach im Menü „Einstellungen“.
- Geändert: Impressum, Datenschutzhinweise und Formular-Einleitungen werden als Markdown gesetzt. Impressum und Datenschutzhinweise lassen sich nicht mehr neu als Regelwerk anlegen; vorhandene bleiben.
- Geändert: E-Mails: ein einfacher Zeilenumbruch bleibt eine neue Zeile, wie im Brief.
- Geändert: Dialoge mit mehreren Spalten, Tabellen oder dem Texteditor werden auf großen Bildschirmen breiter als 1024 px; bei 1024 px bleibt der Aufbau gleich.
- Geändert: Briefe: Zeilenumbrüche werden über den ganzen Absatz abgewogen, kein einzelnes letztes Wort, „e. V.“ bleibt zusammen; das gilt auch für Rechnung, Zuwendungsbestätigung, Protokoll, Berichte und Papierformulare. Am QR-Code steht die Frage fett in der ersten Zeile, kurze Sätze bleiben in einer Zeile.
- Geändert: Mustertexte: „Ihr Vorstand“ und Vereinsname in eigenen Zeilen ohne Leerzeile, „Unterstützung unseres Vereins“ statt „des {{verein}}“. Bestehende Vorlagen bleiben unverändert.
- Geändert: Reine Portalkonten halten die Löschung einer Person nicht mehr auf; sie werden beim Anonymisieren gesperrt und geleert (17.4).
- Geändert: E-Rechnung mit Kennung des Verkäufers, XRechnung mit Geschäftsprozess und Leitweg-ID als Empfängeradresse (7.9).
- Geändert: Alle Suchfelder fragen einheitlich 200 Millisekunden nach dem letzten Tastendruck: Auswahlfelder (vorher 1.000), Tabellen (500), Spaltenfilter (300), Adresssuche (250) und Handbuch (400).
- Behoben: `bacon/bacon-qr-code` steht jetzt in `require`: Ohne Entwicklungspakete (Produktions-Abbild) fehlte die Bibliothek für QR-Code und GiroCode. Ein Test achtet künftig darauf.
- Behoben: Vorlagen: kein doppelter Punkt mehr, wenn ein Platzhalter mit Punkt endet („… e. V..“).
- Behoben: Anonymisieren brach ab, wenn es zur Person eine Betroffenenanfrage, einen Namensantrag, eine Wiedervorlage oder ein Ausschlussverfahren gab, und bei Gästen ohne Mitgliedschaft.
- Behoben: Inventarverzeichnis ohne Stichtag zeigte einen Fehler, die Bestandsliste ohne Jahr kein Jahr.

### Sicherheit: Rechte in heiklen Diensten, Spaltenfilter, Cache aufräumen, Fremdschlüssel-Indizes (Audit B-06, B-01, B-08, B-11)

- Geändert: Täglicher Aufräumlauf für abgelaufene Einträge des Datenbank-Zwischenspeichers, z. B. Drosselzähler mit IP-Adressen (B-08).
- Geändert: Datenbank: Index auf jedem Fremdschlüssel außer auf Benutzerkonten und Kataloge, 144 neue Indizes (Audit B-11, E-47).
  Ein Test verlangt das für jeden neuen Fremdschlüssel.
- Sicherheit: Heikle Dienste prüfen das Recht jetzt selbst und nicht nur über den Knopf: Festschreiben und Storno im Kassenbuch,
  Geschäftsjahr anlegen und Eröffnungssaldo, Beitragslauf, Lastschriftlauf samt Datei, Anonymisieren sowie Dokument-
  und Bankdatenlöschung. Ohne Anmeldung in der Verwaltung lehnen sie ab (Audit 20.11.2026, B-06).
- Sicherheit: Listen mit Spaltenfiltern: Auch Spalten, die eine Seite gerade ausblendet, lassen sich nicht mehr über die Adresse
  filtern (B-01).

### Externe Ablage: Freigaben prüfen und Hinweise auf falsche Rechte geben

- Neu: Verwaltung › Sicherung: Spalte „Freigabe“ und Knopf „Freigaben prüfen“. Fundus liest jede Nacht die Rechte seines
  Kontos an Dokumentablage, Vereins-Export und Import-Ordner in der Nextcloud (nur lesend, keine Testdatei) und sagt,
  welches Häkchen in der Freigabe fehlt oder zu viel ist. Falsche Freigaben stehen in der Arbeitsliste
  „Ablage-Freigabe falsch“. Befehl `fundus:ablage-pruefen` für die Einrichtung.
- Sicherheit: league/csv auf 9.29.1 (GHSA-m9j4-54gj-jvf8, Denial of Service im CharsetConverter); `composer audit` war rot.

### Lückenliste schließen: Spenden, Rechnungen, Vorstand, Portal, Kommunikation

- Neu: Auslagen (Fachkonzept 10.13): im Portal einreichen mit Belegfoto oder Kilometern, in Kassenbuch › Auslagen prüfen, durch eine zweite Person freigeben (I21), auszahlen und mit dem Kontoumsatz buchen; Verzicht nur mit Erstattungsregel.
- Neu: Mitglied ausschließen (Fachkonzept 6.2, I54): Einleitung mit Begründung, Anhörung mit Frist, Beschluss des zuständigen Organs, Mitteilung, Berufung. Die Datenbank verlangt Beschluss und dokumentierte Anhörung.
- Neu: Verwaltung › Datenschutz › Betroffenenanfragen: Anfragen nach Art. 15 bis 21 DSGVO mit Monatsfrist, Identitätsprüfung und Abschluss (I43); laufende Anfragen sperren das Anonymisieren (I68).
- Neu: Verwaltung › Datenschutz › Datenschutzvorfälle: Melden für alle, Bewertung, Entwurf der Meldung, 72-Stunden-Uhr (I38).
- Neu: Verarbeitungssperre je Person (Art. 18, 21 DSGVO) aus der Betroffenenanfrage heraus.
- Neu: Dubletten prüfen und Partner zusammenführen, umkehrbar (Fachkonzept 5.4.1, 6.4).
- Neu: Markierte Mitglieder auf einmal ändern, mit Vorschau (6.4, I69).
- Neu: Formulare übernehmen: Hinweis auf ähnliche Personen.
- Neu: Berichte › Haushaltsplan: Entwurf, Beschluss, Nachtrag und Plan-Ist-Vergleich; Fördervolumen aus dem Plan (Fachkonzept 10.12).
- Neu: Antragsteller sehen den Stand ihres Antrags und reichen Unterlagen nach (Fachkonzept 13.3, 15.3).
- Neu: Wiederherstellungs- und Ausfalltests festhalten, mit Hinweis bei Fristablauf (18.2, 18.6).
- Neu: Steuerdaten eines Geschäftsjahres für die Finanzverwaltung exportieren (§ 147 Abs. 6 AO).
- Neu: Guthaben zurückzahlen mit zweiter Person, auch an Erben (7.10, 6.2).
- Neu: Wiedervorlagen, Jubiläen und Geburtstage (6.4).
- Neu: Kündigung und Stammdatenänderung direkt aus dem Dokument (11.8).
- Neu: Jede Liste lässt sich exportieren (XLSX, ODS, CSV, PDF) mit Spaltenauswahl und persönlichen Vorlagen; Zweck ab 50 Zeilen (Fachkonzept 18.3).
- Neu: Verwaltung › Datenschutz › Zugriffsprotokoll: wer sensible Daten exportiert oder Bankdaten angesehen hat (18.1).
- Neu: Mitgliederversammlung: Kommt eine Einladungs-Mail zurück, liegt sofort ein Brief im Briefstapel; Akte und Arbeitsliste warnen, wenn die Frist für eine Person gefährdet ist (Fachkonzept 14.1).
- Neu: Anträge von Mitgliedern zur Versammlung mit Frist, in der Akte und im Portal.
- Neu: PDF-Dateien im Mitgliederportal veröffentlichen (Fachkonzept 15.2).
- Neu: Formulare zum Ausdrucken mit QR-Code zum Online-Formular oder Portal (12.5).
- Neu: Der Code im Brief fragt nach E-Mail und, bei Selbstzahlern, nach dem Lastschriftmandat (11.4, 8.2).
- Neu: GiroCode auf Beitragsinformation oder allen Pflichtschreiben an Selbstzahler (7.9).
- Neu: Sach- und Aufwandsspenden gleich im Kassenbuch verrechnen (9.1, 10.3).
- Neu: Eigenes Recht „Nachrichten an einzelne Personen schreiben, Briefe drucken“, auch für die Kasse (4.3, 11.3).
- Neu: Freigegebene Einzelbriefe im Briefstapel ansehen und einzeln drucken, Briefe im Ausgang als PDF ansehen (11.5).
- Neu: Vorlagen kennen Zahlweg, Jahresbeitrag, offenen Beitrag und Vereinskonto; Muster „Beitragsinformation“ unterscheidet danach (11.3).
- Neu: Eine Vorlage lässt sich am selben Tag noch einmal ändern (11.3).
- Neu: E-Mails an Mitglieder verlinken im Fuß auf das Mitgliederportal, solange es eingeschaltet ist (25.11.2026).
- Neu: Portal › Meine Mitgliedschaft: kündigen, Beitragshöhe ändern, Einwilligungen mit Double-Opt-in (I53), Mitgliedsbescheinigung, eigene Daten herunterladen (Art. 15 und 20 DSGVO), Namensänderung beantragen.
- Neu: Rechnungen (Fachkonzept 7.9, I22): Leistungsarten, Leistungsvereinbarungen mit Rechnungslauf, PDF mit GiroCode und eingebetteten Daten, XML nach EN 16931 (mit Leitweg-ID als XRechnung), Stornorechnung.
- Neu: Vorstand & Anträge › Regelwerke: Satzung und Ordnungen als Fassungen mit Beschluss und Gültigkeit, öffentliche Seite, Portal, „Parameter prüfen“ (Fachkonzept 12.5).
- Neu: Vorgänge merken sich die Regelwerksfassungen, die an ihrem Stichtag galten.
- Neu: Formularfassungen: eigene Einleitung und Erklärung je öffentlichem Formular mit Freigabe.
- Neu: Elektronische Zuwendungsbestätigungen nach Anzeige beim Finanzamt, Versand und Abruf im Portal; Spendendank; Rechnungen versenden (Fachkonzept 9.1, 9.2, 7.9).
- Neu: SEPA-Überweisungsdatei für Auslagen und Rückzahlungen (10.13, 7.10).
- Neu: Rücklastschriftgebühr weiterbelasten, mit Vorschlag aus dem Kontoauszug (8.4), Auslagen ohne Portal erfassen (10.13), freie Merkmale im Export der Mitgliederliste (18.3).
- Neu: GiroCode auf Mahnungen per Brief (7.9).
- Neu: Betroffenenanfragen aus der Liste beantworten und die Nachricht beim Abschließen verknüpfen (17.3).
- Neu: Bereich Spenden (Fachkonzept Kapitel 9): Geld-, Sach- und Aufwandsspenden, Dauerspenden per Dauerauftrag, Guthaben umwidmen, Bescheide des Finanzamts, Zuwendungsbestätigungen einzeln, als Sammelbestätigung und im Jahreslauf (I10, I29, I39, I49).
- Neu: Portal: Veranstaltungen mit Anmeldung und Helferdienste selbst übernehmen; Erinnerung vor dem Dienst per E-Mail (Fachkonzept 14.2).
- Neu: Öffentliche Formulare Kontakt, Spende (mit GiroCode) und Anmeldung zu Veranstaltungen (15.1).
- Neu: Vereinsleben › Kalender: Veranstaltungen und Versammlungen im Monat.
- Neu: Gäste von Veranstaltungen kommen nach kurzer Frist auf die Löschliste.
- Neu: Verwaltung › Vereins-Export: Export auf Anforderung mit Auswahl nach Bereichen und Jahren, ZIP mit Kennwort, befristet ladbar, protokolliert (Fachkonzept 18.4 a).
- Neu: Vorstand: Themen mit Beiträgen, Aufgaben und Sitzungen mit Tagesordnung, Niederschrift und Beschlüssen; Hinweise per E-Mail ohne Inhalt (Fachkonzept 12.2).
- Geändert: Verwaltung: Löschlisten, Anfragen und Vorfälle stehen im Menü-Reiter „Datenschutz“.
- Geändert: Listen: Stichtag und Freitextsuche stehen links, „Exportieren …“ rechts in der Leiste.
- Geändert: Excel- und ODS-Dateien tragen das Vereinslogo und, bei einer Tabelle, einen Suchfilter auf der Überschriftenzeile.
- Geändert: Seitenleiste: Der Commit-Hash unten öffnet das GitHub-Repository in genau diesem Stand.
- Geändert: Portal und öffentliche Formulare zeigen oben rechts das Vereinslogo, wie die E-Mails (Fachkonzept 11.3).
- Geändert: „Stimmrecht der MV“ steht jetzt unter Einstellungen.
- Geändert: „Aussendung vorbereiten“: Knopf heißt „Vorbereiten“ statt „Absenden“; es geht noch nichts hinaus.
- Geändert: Mail-Rahmen einfacher aufgebaut, damit mehr Mail-Programme ihn gleich zeigen.
- Geändert: Satz am QR-Code im Brief nennt die Portoersparnis; Muster der MV-Einladung sprachlich berichtigt.
- Behoben: PDF-Export von Listen: Spaltenbreiten nach Inhalt, breite Listen im Querformat; Nummer und Name lagen übereinander.
- Behoben: Tests nutzen eine eigene Dateiablage und löschen keine Dateien der Entwicklungsinstanz mehr.
- Behoben: Personenauswahl in den Dialogen für Spenden, Zuwendungsbestätigungen, Rechnungen, Leistungsvereinbarungen und Auslagen ließ sich nicht speichern.
- Behoben: Zuwendungsbestätigungen nehmen nur Zahlungen auf Beiträge auf, keine Gebühren und Rechnungen (I29).
- Behoben: Schlüsselwechsel und Vereins-Export berücksichtigen die IBAN der Auslagenanträge und der Belege.

### Portal: Anmeldelink auch ohne vorherige Registrierung

- Neu: Portal: Kennwort über einen Link an die eigene E-Mail-Adresse festlegen oder ändern (Übersicht › Kennwort).
- Behoben: Portal: Der Anmeldelink per E-Mail kommt jetzt auch ohne vorherige Registrierung, wenn die Adresse genau einer
  Person gehört (E-36). Das Konto entsteht beim Einlösen. Bisher kam ohne Konto keine Mail.

## 24. November 2026

### Tabellen nach einheitlichem Namensschema umbenennen (E-46)

- Geändert: Datenbank: 31 Tabellen nach einem einheitlichen Namensschema umbenannt (z. B. `antragsversion` → `antrag_version`,
  `rollenzuweisung` → `rolle_zuweisung`, `geldkonto_antrag` → `geldkonto_aenderung`), dazu 5 Verweisspalten,
  Constraints, Indizes und Sequenzen (E-46). Ältere Einträge im Änderungsprotokoll bleiben unter dem alten Namen
  und werden weiter gefunden (`protokoll_tabellenname`).
- Geändert: Datenbank: Jede Tabelle hat einen Kommentar „Bereich: Zweck“, sichtbar in DBeaver, pgAdmin und `\dt+`.
- Geändert: Vereins-Export: Die CSV-Dateien der umbenannten Tabellen heißen wie die neuen Tabellen.

### Postfachabrufe und Adressabgleich aus dem Änderungsprotokoll nehmen (E-45)

- Neu: Vereinsparameter „Protokoll der Postfachabrufe aufbewahren (Tage)“, Vorgabe 30: Ein täglicher Lauf löscht ältere
  Abrufe, der letzte bleibt immer stehen.
- Geändert: Änderungsprotokoll: Das Protokoll der Postfachabrufe und die Ergebnisse des Adressabgleichs stehen nicht mehr darin (E-45).
  Der Abruf alle fünf Minuten hätte sonst rund 105.000 Einträge im Jahr erzeugt. Übernommene Adressvorschläge
  stehen weiter als Korrektur der Anschrift im Protokoll.

### Kontoumsätze: mehrere Umsätze einer Zahlung gemeinsam buchen

- Neu: Kassenbuch › Kontoumsätze: „Gemeinsam buchen“ bucht mehrere markierte Umsätze einer Zahlung
  (z. B. wegen eines Überweisungslimits geteilt) als eine Buchung mit ihrer Summe, dem Tag des letzten Umsatzes
  und einem Beleg. Belegvorschläge suchen nach der Summe, auch bei „Beleg zuordnen“ im Kassenbuch.

### Vermögensstatistik mit Sankey, Systemstatistik, Knopf „E-Mails abrufen“, einheitliche Reiter

- Neu: Berichte › Vermögen: Vermögensstatistik mit Mittelfluss als Sankey-Diagramm (Herkunft → Sphäre → Verwendung →
  Endbestand gebunden/frei), Geldvermögen je Monatsende und Tabellen; Zeitraum und Filter (Sphäre, Projekt,
  Geldkonto, Gliederung, nur festgeschrieben, „Sonstige“), Klick auf ein Band öffnet die Buchungen dahinter, PDF mit Diagrammen.
- Neu: Berichte › System: Systemstatistik mit Dokumenten nach Dateityp und Klasse, E-Mails und Briefen, Speicherplatz,
  größten Tabellen und Datenbestand.
- Neu: Post & Dokumente › E-Mails: Knopf „E-Mails abrufen“ ruft das Vereinspostfach sofort ab und meldet das Ergebnis.
- Neu: Kassenbuch › Buchungen: Der Filter „Buchungszeilen“ kann auch nach Projekt und Buchungsdatum filtern.
- Geändert: Reiterleisten haben überall dieselbe kompakte Größe; vorher waren sie nur in Bereichen mit vielen Reitern kleiner.

### Eigenbeleg ohne Betrag und Listen „zu erledigen“ im Kassenbuch

- Neu: Kassenbuch › Belege: Eigenbeleg ohne Betrag für Vorgänge ohne Geldfluss, etwa den Ausgleich eines irrtümlich
  erfassten Umsatzes mit einem Gegenumsatz auf 0. Ein Beleg über 0,00 € bleibt verboten.
- Geändert: Kassenbuch › Kontoumsätze, Kassenbuch und Belege: Beim Öffnen steht der Filter „Stand“ auf „zu erledigen“
  (Umsätze ohne Buchung, nicht festgeschriebene Buchungen, Belege ohne Buchung oder Bestätigung). Das × am
  Filter zeigt alles; Links aus Arbeitslisten und Berichten bringen weiter ihren eigenen Filter mit.

### Tabellenstruktur aufräumen: KI-Vorschläge aus dem Protokoll, Folgetabellen als Spalten, Domäne betrag

- Geändert: Datenmodell aufgeräumt (204 statt 211 Tabellen, E-44 und zweite Runde E-37): Die KI-Vorschläge für Aufnahme und Beleg
  stehen in einer Tabelle `ki_vorschlag`, ihre Felder als `jsonb`. Sechs Folgetabellen mit höchstens einer Zeile je
  Hauptzeile sind einmal setzbare Spalten geworden (Entscheidung über Aussendung und Ausgangsnachricht, Erinnerung im
  Ausgang, Einlösung des Codes „Post lieber per E-Mail?“, Druck und Post des Briefstapels, Antwortlink der Rückfrage).
  Alle Geldbeträge haben den einen Typ `betrag`. Der Stand des KI-Entwurfs zum Jahresbericht steht in `ki_auftrag` wie
  bei den Dokumenten. An den Masken ändert sich nichts.
- Entfernt: Spalten ohne Verwendung seit dem Wegfall der QR-Deckblätter: `dokumentklasse.qr_kennung`, `stapelseite.kennung`.
- Sicherheit: Die Felder der KI-Vorschläge (seit E-43 im Klartext, bei Belegen und Beitrittserklärungen samt IBAN) stehen nicht mehr
  im Änderungsprotokoll; das Leeren nach der Übernahme löscht sie jetzt wirklich. Die bisherigen Protokolleinträge dazu
  sind geschwärzt, die Prüfkette bleibt geschlossen.
- Sicherheit: Der Hash des Codes „Post lieber per E-Mail?“ steht nicht mehr im Änderungsprotokoll, wie schon der Hash des
  Antwortlinks einer Rückfrage.
- Sicherheit: Vorschläge, deren Felder noch vor E-43 verschlüsselt gespeichert und nicht übernommen waren, werden neu gelesen statt
  entschlüsselt.

### Reiterleiste: Einstellungen als Menü-Reiter rechts

- Geändert: Reiterleiste der Bereiche: Seiten, die nur Einstellungen pflegen (zum Beispiel Mitgliedsarten, Geldkonten,
  Vorlagen, Rollen), stehen gesammelt im grau hinterlegten Menü-Reiter „Einstellungen“ ganz rechts. Links bleiben
  die Arbeitsreiter in Ablaufreihenfolge.

### Rücklagen nach § 62 AO und Mittelverwendungsrechnung

- Neu: Kassenbuch › Rücklagen: Rücklagen nach § 62 AO (Zweckrücklage, Wiederbeschaffung, freie Rücklage) anlegen,
  bilden, auflösen und stornieren, mit Beschluss und Bewegungen; Stand abgeleitet, nie negativ (Fachkonzept 10.9).
- Neu: Empfehlungen: Beim Bilden einer freien Rücklage schlägt Fundus den Höchstbetrag vor (⅓ Vermögensverwaltung
  plus 10 % der übrigen Mittel, mit Nachholung), beim Auflösen einer Zweckrücklage die Projektausgaben seit der Bildung.
- Neu: Warnungen bei Bildung nach Ablauf der Frist, über dem Höchstbetrag oder über dem Geldvermögen; Arbeitsliste
  „Zweckrücklagen überfällig“ auf der Startseite.
- Neu: Berichte › Steuer und Finanzen: Rücklagenspiegel, gebundenes und freies Geldvermögen, Mittelverwendungsrechnung
  (Vortrag, Zufluss, Verwendung, Rücklagen, Frist abgelaufen). Kassenprüfungspaket mit Blatt „Rücklagenbewegungen“.
- Neu: Kassenbuch › Projekte: Spalte „Rücklage“ (heute für das Projekt gebunden).
- Neu: Neues Recht „Rücklagen bilden und auflösen“, Funktionsschalter „Rücklagen nach § 62 AO führen“.

### PDF visuell auftrennen: Seitenkacheln, „In Einzelseiten auftrennen“, keine QR-Trennung

- Geändert: Post & Dokumente › Eingang bearbeiten: Die Seiten stehen als Kacheln nebeneinander, jedes Schriftstück farbig
  gerahmt. An jeder Kachel: Lupe (Seite groß), Schere (vor dieser Seite trennen) bzw. Pfeil (mit der Seite davor
  verbinden), Weglassen und Klasse wählen.
- Geändert: Neue Knöpfe „In Einzelseiten auftrennen“ und „Alles ein Schriftstück“, etwa für einen Stapel eingescannter Quittungen.
- Geändert: Der Dialog „Ansehen“ bietet „In ‚Eingang bearbeiten‘ teilen“ bei jeder mehrseitigen PDF im Eingang an, nicht nur,
  wenn die Erkennung mehrere Schriftstücke gefunden hat.
- Entfernt: Die Stapelteilung liest keine QR-Codes und Trennblätter mehr (Fundus druckt keine). Es trennen Titel bekannter
  Vordrucke, leere Seiten, die KI und die Schere. Der Vereinsparameter „Trennblätter beim Aufteilen entfernen“ ist
  ohne Wirkung. Den GiroCode auf Rechnungen liest Fundus weiter.

### QR-Code „Post lieber per E-Mail?“ auf jedem Brief

- Neu: Briefe: Jeder gedruckte Brief an eine Person, die nicht schon allgemein E-Mail bekommt, trägt unten rechts auf
  Seite 1 einen persönlichen QR-Code „Post lieber per E-Mail?“ mit Kurzlink und Code zum Abtippen. Ein- und
  ausschaltbar, Gültigkeit und Text als Vereinsparameter; nur bei eingeschaltetem Mitgliederportal.
- Neu: Mitgliederportal: öffentliche Seite „Post lieber per E-Mail?“. Nach Angabe einer E-Mail-Adresse und Bestätigung
  per Link gilt ab heute die allgemeine Vorgabe E-Mail; die Verwaltung bekommt eine Änderungsmeldung.
- Sicherheit: Der Code ist nur einmal und befristet gültig, wird nur als Hash gespeichert und erscheint nie in Vorschau oder
  Kommunikationsverlauf; die Portalseite ist gedrosselt und zeigt nur Initialen und Ort.

### Prüfpfad in beide Richtungen: Berichtszahlen führen zu den Buchungszeilen

- Neu: Berichte › Steuer und Finanzen: jede Zahl führt zu den Buchungen dahinter (Prüfpfad rückwärts, Fachkonzept 10.14).
  Das Kassenbuch hat dafür den Filter „Buchungszeilen“ (Kategorie, Sphäre, Einnahme/Ausgabe) und zeigt die Summe der
  passenden Zeilen, wie sie im Bericht steht. Geldkonten der Vermögensübersicht führen zu ihren Kontoumsätzen,
  Korrekturen früherer Jahre zur Buchung.
- Neu: Kassenbuch › Ansehen: die Kategorie einer Buchungszeile führt zu allen Zeilen dieser Kategorie im Jahr (Prüfpfad vorwärts).
- Geändert: Kassenprüfungspaket: das Kassenbuch in der Excel-Mappe hat die Spalten „Lfd. Nr.“ und „Konto“.

### Eingeordnete Dokumente nachträglich ändern (Klasse, Belegangaben, Storno und neu)

- Neu: Post & Dokumente › Dokumente: eingeordnete Dokumente über ⋮ › „Ändern“ (auch aus „Ansehen“) nachträglich ändern:
  Klasse, Titel und Belegangaben. Vor dem Festschreiben wird der Beleg berichtigt, ein Klassenwechsel storniert ihn
  in einem Schritt und legt auf Wunsch einen neuen an. Nach dem Festschreiben storniert „Buchung stornieren und neu
  erfassen“ die Buchung, legt einen neuen Beleg an, der den alten ersetzt, und bucht den Umsatz wieder als Entwurf.
- Geändert: Belege: Je Dokument gibt es höchstens einen gültigen Beleg; ein stornierter Beleg sperrt keinen neuen zum selben
  Dokument mehr.

### Eingegangene E-Mails weiterleiten

- Neu: Maileingang und Vorschau einer E-Mail: „Weiterleiten“ an einen Benutzer, einen Partner oder eine frei eingetippte
  Adresse (etwa den Steuerberater). Die Mail geht unverändert mit allen Anlagen als .eml-Anhang hinaus, davor ein kurzer
  Begleittext mit Absender, Datum und Betreff. Wie jede Einzelnachricht wartet sie im Ausgang auf die Freigabe.

### E-Mails (.eml) überall lesbar ansehen und hochladen

- Neu: Post & Dokumente: E-Mails (.eml) lassen sich hochladen, einzeln, mehrere oder in einer ZIP-Datei, z. B. aus Thunderbird
  oder Outlook gesichert. Sie werden wie eine Mail aus dem Vereinspostfach abgelegt: die .eml als Original, PDF- und
  Bild-Anlagen als eigene Dokumente, Eintrag im Maileingang. Dieselbe Mail (gleiche Message-ID) gibt es nur einmal.
- Neu: Vorschau einer E-Mail im Dialog „Ansehen und einordnen“ und im Belegfenster der Buchung: Kopf, Text, Anhänge, gesichert
  wie im Maileingang. Abgelegte Anlagen verweisen auf ihr Dokument; Knöpfe „Antworten“ bzw. „Partner zuordnen“.
- Behoben: Eine E-Mail im Eingang zeigte in der Vorschau den Hinweis für XML-Dateien statt der Mail.

### Cloud-Umgebung: Abbild nutzen, beim Thread-Start nur nachziehen

- Geändert: Cloud-Umgebung für Coding-Agenten: `scripts/cloud-umgebung.sh --sitzung` startet PostgreSQL
  und holt beim Thread-Start nur nach, was sich seit dem Abbild der Umgebung geändert hat
  (Composer, Datenbanken, Oberfläche). Threads bauen die Umgebung nicht mehr selbst auf.

### Zusammenfassung „Zu erledigen“ per E-Mail

- Neu: Zusammenfassung „Zu erledigen“ per E-Mail: die offenen Arbeitslisten der Startseite mit Anzahl, Veränderung und Link,
  ohne Namen oder Beträge. Vorgabe je Rolle über Vereinsparameter (Kasse und Mitgliederverwaltung werktags um 7 Uhr),
  jede Person kann auf ihrer Profilseite abweichen. Ist nichts offen, geht keine Mail.

### Projekt beim Buchen direkt anlegen („+“ am Projektfeld)

- Neu: Kassenbuch › Buchen: Das Feld *Projekt* einer Buchungszeile hat ein „+“, das ein fehlendes Projekt direkt
  anlegt (Bezeichnung, Art, Laufzeit ab; vorbelegt Buchungsdatum und „Spendenaktion“). Ebenso bei Veranstaltungen.
  Ohne das Recht „Projekte anlegen und ändern“ ausgegraut.

### Buchungsfenster: Kontoumsatz und Beleg als Fenster darüber statt Sprung

- Geändert: Kassenbuch › Buchung ansehen: Kontoumsatz, Belege und weitere Dokumente öffnen sich als Fenster über der Buchung
  statt die Seite zu verlassen. Das Umsatz-Fenster zeigt alle Angaben der Bank und den eingelesenen Auszug mit dem
  hervorgehobenen Umsatz; Belege zeigt die Fundus-Vorschau statt der rohen PDF im Browser-Tab. Storno und stornierte
  Buchung wechseln im selben Fenster.

### Listen zweizeilig für kleine Bildschirme (1280 px)

- Geändert: Breite Listen passen jetzt auf einen 14-Zoll-Laptop, auch bei 1280 px Fensterbreite (Windows-Skalierung):
  Zusammengehörige Angaben stehen in einer Zelle übereinander, die untere klein und grau, zum Beispiel
  Datum über Konto, Gegenpartei über Verwendungszweck, Stand über Beleg. Jede Angabe behält ihren eigenen
  Trichter im Spaltenkopf. Umgestellt: Kontoumsätze, Kassenbuch, Belege, Geldkonten, Mitglieder, E-Mails,
  Dokumente, Veranstaltungen, Änderungsprotokoll, Rechte, Abstimmungen, Versammlungen.
- Geändert: Lange Texte (Gegenpartei, Verwendungszweck, Aussteller, Titel …) enden nach einer festen Breite mit „…“;
  den ganzen Text zeigt der Tooltip.
- Geändert: Zeilenknöpfe in Kontoumsätzen („Buchen“) und Belegen („Bestätigen“) sind Symbole, damit alle Knöpfe in einer Zeile stehen.
- Geändert: Reiterleisten mit vielen Reitern (Post & Dokumente, Vorstand, Mitglieder) brechen nicht mehr in zwei Zeilen um.

### Informationen zur Buchung und gleiche Datei erkennen

- Neu: Kassenbuch: „Informationen zur Buchung“, eine Notiz, die auch nach dem Festschreiben ohne Begründung änderbar
  bleibt (Ansicht, Symbol mit Tooltip in der Liste, Suche, Kassenprüfungspaket); jeder Stand steht im Änderungsprotokoll.
- Neu: Gleiche Datei erkennen: Dokumentliste, Dokument- und Buchungsansicht sowie die Spalte Beleg zeigen, wenn zwei
  Dokumente dieselbe Datei haben (gleicher SHA-256); beim Hochladen eines Belegs oder einer Anlage kommt ein Hinweis.

### Baukasten „Ablauf“: eine Schrittleiste für alle Abläufe, Lastschriftläufe auffindbar

- Neu: Lastschrift: Die Seite öffnet den jüngsten offenen Lauf; „Lauf wählen“ und „Neuer Lauf“ im Kopf.
  Über dem Lauf steht die Schrittleiste mit „Nächster Schritt“ und, solange die Zweitfreigabe aussteht,
  „Wartet auf Freigabe durch eine zweite Person“. Für den Ersteller ist „Freigeben“ ausgegraut.
- Neu: Startseite: je wartendem Schritt eines Lastschriftlaufs eine Arbeitsliste („Lastschriftläufe freigeben“
  ohne die eigenen, „Lastschriftdatei erzeugen“, „Einreichung bestätigen“, „Sammelgutschrift zuordnen“).
- Neu: Baukasten „Ablauf“: eine Schrittleiste für alle Abläufe (Lastschriftlauf, Beitragslauf, Abnahme,
  Einrichtungsassistent, Antrag, Versammlung, Aussendungen).
- Geändert: Freigabelisten auf der Startseite heißen einheitlich „… freigeben“ und zeigen die eigenen Vorgänge nicht;
  „Auszahlungen freigeben“ lässt jetzt auch die selbst erfassten weg.

### Übergroße Seiten mit Meldung statt Speicherüberlauf, Platzhalter-Erläuterung hinter (i)

- Geändert: Vorlagen und Nachricht an eine Person: Die Legende der Platzhalter zeigt nur Name und Beispielwert („hier: …“); die Erläuterung steht hinter dem (i).
- Behoben: Eingang, Belege und Aufnahme: Übergroße PDF-Seiten (Plakat, Bauplan) und sehr große Fotos sprengen nicht mehr den Speicher des Hintergrunddienstes. Seiten werden höchstens mit 3.600 Bildpunkten an der langen Seite gerastert; Seiten größer als DIN A0 und Fotos über 36 Megapixel bekommen eine klare Meldung mit Seite und Maß und werden nicht wieder versucht.

## 23. November 2026

### Vorlagen: Platzhalter liefern nur Werte, Sätze als Bedingungen

- Geändert: Vorlagen: Platzhalter liefern nur noch Werte (Betrag, Fälligkeit, Mandatsreferenz …), keine fertigen Sätze mehr. Was vom Fall abhängt, regelt die Vorlage mit Bedingungen `{{#wenn name}} … {{#sonst}} … {{/wenn}}`; Fundus prüft sie beim Speichern. `{{einzug}}`, `{{mandatshinweis}}`, `{{zusammenfassung}}`, `{{mandatsaenderung}}` und `{{zuwendungshinweis}}` entfallen, `{{termin}}` heißt `{{faelligkeit}}`.
- Geändert: Bestehende Vorlagen mit den alten Platzhaltern bekommen beim Update (`php artisan migrate`) eine neue Fassung mit gleichem Wortlaut als Bedingungen.

### Kassenbuch: Fenster einer Buchung als Arbeitsplatz, Liste einzeilig

- Neu: Kassenbuch › Kassenbuch: Das Fenster einer Buchung ist der Arbeitsplatz. Darin stehen alle Aktionen, die zum Stand
  passen (Festschreiben, Beleg zuordnen/hochladen, Dokument anhängen, Korrigieren, Zeilen ändern, Verwerfen,
  Stornieren), je Beleg und Anlage ein Symbol zum Lösen, „Bestätigen“ für einen Eigenbeleg, die Summe der Belege mit
  Abweichungshinweis und Kennzeichen „Sammelbeleg“, ein Reiter „Änderungen“ aus dem Änderungsprotokoll, Blättern ‹ ›
  und „Festschreiben und nächste“.
- Geändert: Kassenbuch › Kassenbuch: Jede Buchung ist eine Zeile hoch; rechts nur Ansehen, Festschreiben und ein Menü ⋯ mit den
  übrigen Aktionen. Das Fenster einer Buchung ist zweispaltig und passt bei 1366×768 ohne Scrollen.

### symfony/html-sanitizer 8.1.11 mit neu erzeugter SBOM (ersetzt PR 273)

- Sicherheit: Abhängigkeit symfony/html-sanitizer auf 8.1.11 angehoben (Sicherheitskorrekturen beim
  Bereinigen von URLs in Mail-HTML). Das Paket masterminds/html5 entfällt, weil der
  Sanitizer den eingebauten HTML5-Parser von PHP 8.4 nutzt.

### Kassenbuch: Buchung vor dem Festschreiben korrigieren, mehrere verwerfen, Hinweis bei abweichendem Belegbetrag

- Neu: Kassenbuch: „Korrigieren“ für noch nicht festgeschriebene Buchungen, z. B. einen versehentlichen
  Geldtransfer. Die Buchung wird mit Begründung verworfen, ihre Umsätze öffnen sich sofort zum Neubuchen.
- Neu: Kassenbuch: Sammelaktion „Verwerfen“ für markierte, noch nicht festgeschriebene Buchungen (alle oder keine).
- Neu: Kassenbuch: Hinweis beim Festschreiben und ⚠ in der Spalte „Beleg“, wenn die Belegbeträge nicht zur
  Buchung passen. Festschreiben bleibt möglich.
- Geändert: Kassenbuch: Das Menü „Ändern“ ist beschriftet statt nur ein Symbol.
- Geändert: Kassenbuch: Die Spalte „Storno zu“ ist standardmäßig ausgeblendet, damit die Knöpfe der Zeile bei
  1366 px Breite ganz sichtbar sind (vorher lag das Menü mit „Verwerfen“ außerhalb des Bildschirms).

### Dokumente als Anlage an Buchungen, Bezug mit Zielauswahl und „Bezug lösen“

- Neu: Kassenbuch: „Dokument anhängen“ hängt ein Dokument, das kein Beleg ist (Schriftwechsel, Vereinbarung, Foto), an eine Buchung,
  auch an eine festgeschriebene; „Ansehen“ zeigt es unter „Weitere Dokumente“, „Anlage lösen“ entfernt es mit Begründung.
- Neu: Post & Dokumente › Bezug: Ziel wählbar (Partner, Mitgliedschaft, Antrag, Buchung, je nach Recht); neu „Bezug lösen“ mit Begründung.
- Geändert: Post & Dokumente: Die Spalte „Betrifft“ nennt jetzt auch Anträge, Buchungen und Inventar, nicht nur Partner und Mitgliedschaften.

### Einordnen: Kontoumsatz zum berichtigten Betrag finden

- Behoben: Post & Dokumente › Ansehen (Einordnen) und Eingang bearbeiten: „Kontoumsatz zuordnen“ fand nur Umsätze zum
  KI-Betrag. Jetzt sucht Fundus zu Betrag, Belegdatum, Aussteller, Rechnungsnummer und IBAN, wie sie gerade im
  Formular stehen, und sucht nach jeder Korrektur neu. Ein nicht mehr passender Umsatz wird ersetzt oder geleert;
  das Feld steht auch ohne KI-Vorschlag bereit.

### KI-Anweisung für Beitrittserklärungen nach drei Mustern geschärft

- Geändert: Vorgabe der „KI: Anweisung an das Bildmodell“ für Beitrittserklärungen geschärft, nach drei Mustern des Beispielvereins:
  Eingangsstempel, Vereinsangaben, Mindestbeiträge und Randnotizen über andere Personen gehören in kein Feld;
  „Nachname, Vorname“, Anschrift in einer Zeile, zweistellige Jahre, „20,–“; ohne Eintrittsdatum gilt das Datum der
  Beitrittsunterschrift (Sicherheit höchstens 70 %); handschriftliche IBAN über zwei Zeilen zusammensetzen, nie aus
  BLZ und Kontonummer errechnen, bei falscher Länge niedrige Sicherheit; Lastschrift nur bei ausgefülltem Mandat.
  Wer die Anweisung schon selbst geändert hat, behält seine Fassung.

### Eingang in einem Aufruf an ein Bildmodell (E-43)

- Neu: Eingang in einem Aufruf (E-43): Mit Mistral liest ein Bildmodell die Seitenbilder des Eingangs selbst, auch
  Handschrift, und liefert in einem Aufruf je Paket Teilung, Dokumentklasse, Titel sowie Beleg- und Aufnahmefelder mit
  Sicherheit je Feld. Fundus merkt sich die Antwort je Schriftstück 90 Tage (Tabelle `ki_lesung`); Belegvorschlag und
  Aufnahmevorschlag nehmen sie ohne zweiten Aufruf. „Mit KI auslesen“ liest einzeln mit demselben Bildmodell neu.
- Neu: Vereinsparameter „KI: Anweisung an das Bildmodell“ (mehrzeilig, Vorgabe ist die bisher feste Anweisung) und
  „KI: Seiten je Aufruf“ (Vorgabe 8).
- Neu: Kasten „KI-Dienst“ in der Einrichtung und `fundus:ki-pruefen`: Zahl der Aufrufe an Mistral und Seiten im Monat.
- Geändert: `MISTRAL_FELDER_MODELL` hat die Vorgabe `mistral-medium-latest` (Bildmodell). Steht noch `mistral-small-latest` in
  der `.env`, die Zeile löschen oder anpassen.
- Geändert: Beleg- und Aufnahmevorschläge werden nicht mehr verschlüsselt gespeichert (E-43); ältere verschlüsselte Vorschläge
  werden weiter gelesen.
- Geändert: Mit Mistral entfallen Mistral OCR und das Seitenmodell im Eingang; QR-Codes, Trennblätter, Leerseiten, E-Rechnungen
  und GiroCodes liest Fundus weiter selbst. Beim Update `php artisan migrate` (neue Tabelle `ki_lesung`).

### Einrichtung: KI-Dienst-Stand (welche KI liest, und warum) und fundus:ki-pruefen

- Neu: Verwaltung › Einrichtung, Reiter „Post & Dokumente“: Kasten „KI-Dienst für Dokumente: Stand“. Er zeigt, ob Mistral
  oder das lokale Modell liest, jede Bedingung mit ✓/✗ und Abhilfe, ob ein Rückfall auf Ollama möglich ist, womit der
  Hintergrunddienst liest, den jüngsten Belegvorschlag, den letzten Rückfall und den letzten Test. Knopf „Mistral testen“.
- Neu: Befehl `php artisan fundus:ki-pruefen [--testen]` mit derselben Aufschlüsselung für den Server.
- Geändert: Fehlermeldungen von Mistral nennen den Grund aus der Antwort (z. B. „Invalid model …“), nicht nur den HTTP-Status.

### KI-Stand je Dokument, Mistral für alle Dokumente, Sicherheit je Feld

- Neu: Post & Dokumente › Dokumente: Spalte „KI“ in allen Reitern. Sie zeigt „wartet (Platz n)“, „läuft“ mit geschätztem Balken,
  „gelesen“, „Fehler“ mit Meldung oder „nichts zu lesen“, dazu die Abzeichen „Vorschlag“ (noch nicht übernommen) und
  „neu“ (noch von niemandem geöffnet). Solange etwas wartet oder läuft, lädt die Liste alle fünf Sekunden nach.
- Neu: KI-Vorschläge nennen je Feld ihre Sicherheit in Prozent; Felder unter dem neuen Vereinsparameter
  „KI-Vorschläge: Sicherheit, ab der ein Feld nicht markiert wird“ (Vorgabe 80 %) sind im Beleg-, Einordnen- und
  Aufnahmedialog gelb markiert. Das Modell bekommt die Antwortstruktur wörtlich vorgegeben.
- Neu: Mistral für alle Dokumente (E-42): Der Vereinsparameter „Texterkennung der Beitrittserklärung“ heißt
  „KI-Dienst für Dokumente“. Auf Mistral liest Mistral Seiten und Felder von Beitrittserklärungen, Rechnungen,
  Quittungen und dem Eingang; ein lokales Sprachmodell ist dann nicht nötig. Neue Einstellung `MISTRAL_FELDER_MODELL`.
- Behoben: „Mit KI auslesen“: Handyfotos von Quittungen ließen den Hintergrunddienst beim QR-Lesen am Speicher abstürzen;
  große Bilder werden vorher auf 1.800 Pixel verkleinert.
- Behoben: Warteschlange: Ein Auftrag, der länger als 90 Sekunden lief oder abstürzte, wurde als „attempted too many times“
  verworfen. `DB_QUEUE_RETRY_AFTER` steht jetzt auf 960 Sekunden; ein Abbruch erscheint als Fehler in der Spalte „KI“.
- Behoben: Beleg- und Einordnendialog: Das (i)-Symbol bei Betrag, Rechnungsnummer und IBAN überschrieb die gelbe Markierung
  unsicherer KI-Werte.

### Belege mit Informationen und Volltextsuche; Dokumentklasse, Posteingang getrennt, Sammelaktionen

- Neu: Kassenbuch › Belege: Freitext „Informationen zum Beleg“, vorbelegt mit dem Dateinamen; bestehende Belege
  bekommen ihn einmalig. Er bleibt auch nach dem Festschreiben änderbar, ohne Begründung.
- Neu: Post & Dokumente: Häkchen in allen Reitern mit den Sammelaktionen **Klasse setzen …**, **Mit KI auslesen** und
  **Markierte löschen …** (Löschen nur, was noch im Eingang gelöscht werden darf).
- Neu: Post & Dokumente: **Mit KI auslesen** je Dokument (unter ⋮): liest Eingang, Belegfelder oder Aufnahmevorschlag im
  Hintergrund neu, etwa für ältere Dokumente oder nach gescheitertem Lesen. Ausgegraut, wenn keine KI eingeschaltet ist.
- Neu: Post & Dokumente: Spalte **Seiten** mit der Seitenzahl der neuesten Version. Den Bestand zählt der neue Befehl
  `fundus:seitenzahlen-nachtragen` (Zeitplan stündlich) nach.
- Geändert: Belegsuche (Belegliste, „Beleg zuordnen“, „Umsatz buchen“) durchsucht alle Angaben: Nummer, Art, Aussteller,
  Informationen, Rechnungsnummer, Datum und Betrag; mehrere Wörter müssen alle passen.
- Geändert: Post & Dokumente › Ansehen und einordnen: Felder rechts einspaltig in voller Breite; vorher stand der ganze
  Dialog in der linken Hälfte und die Felder waren kaum lesbar.
- Geändert: Post & Dokumente: Die Dokumentklasse lässt sich ohne Begründung ändern (Klassifizieren und Einordnen), solange keine Fachdaten daraus entstanden sind.
- Geändert: „Dokumentart“ heißt jetzt **Dokumentklasse**, in der Oberfläche, im Code und in der Datenbank (Tabelle
  `dokumentklasse`, Spalten `dokumentklasse`). Der Platzhalter `{dokumentart}` im Ablageplan bleibt gültig.
- Geändert: Die Klasse eines Dokuments steht fest, sobald ein Beleg, ein Mitglied oder andere Fachdaten daraus entstanden sind.
  „Klassifizieren“ ist dann ausgegraut und nennt den Grund; die Datenbank verhindert die Änderung ebenfalls.
- Geändert: Dokumentliste: Der Reiter **Eingang** steht abgesetzt vorn; **Alle Dokumente** und die Bereichsreiter zeigen nur
  noch klassifizierte Dokumente.

### Umsatz buchen: Datum fest, Betrag vorbelegt, Restzeile live; Belege mit allen Angaben

- Geändert: Kassenbuch › Kontoumsätze › Buchen: Das Buchungsdatum ist fest der Tag des Umsatzes. Die erste Zeile trägt den
  Umsatzbetrag auch ohne Kategorie. Weicht die Summe der Zeilen ab, zeigt eine Restzeile den noch nicht verteilten
  Betrag und rechnet beim Tippen mit; dasselbe bei „Zeilen ändern“.
- Geändert: Belege erscheinen in allen Auswahllisten mit Nummer, Art, Aussteller, Datum, Betrag und Rechnungsnummer, in der
  Spalte „Beleg“ des Kassenbuchs als Tooltip.
- Geändert: Kassenbuch: Spalte „Nr.“ heißt „Lfd. Nr.“ und erklärt im Tooltip, dass sie die Reihenfolge der Erfassung zeigt.

### Belege zu vielen Buchungen, Eigenbeleg als PDF, Tabellen nach Dialog aktuell

- Neu: Kassenbuch › Belege: „Buchungen zuordnen“ verknüpft einen Beleg mit vielen Buchungen auf einmal. Beim Kontoauszug sind alle Buchungen des Kontos im Auszugsmonat vorausgewählt.
- Neu: Kassenbuch › Kassenbuch: Sammelaktion „Beleg zuordnen“ für markierte Buchungen; „Beleg zuordnen“ und „Umsatz buchen“ nehmen mehrere Belege (z. B. alle Rechnungen einer Auslagenerstattung).
- Neu: Eigenbelege bekommen ein PDF (Systembeleg) zum Ablegen und Ausdrucken, mit neuer Version bei Bestätigung oder Berichtigung. Für ältere Eigenbelege holt der Zeitplan das PDF stündlich nach (`fundus:eigenbelege-nacherstellen`).
- Behoben: Tabellen aus einem Dienst (z. B. Kategorien, Belegarten, Geldkonten, Gremien, Beitragssätze) zeigten nach dem Speichern eines Dialogs den alten Stand, bis die Seite neu geladen wurde.

### Tests: schneller und weniger doppelt

- Geändert: Tests: Die Gruppe „langsam“ (echte Werkzeuge wie Tesseract, Demo-Daten fürs Handbuch) läuft lokal mit
  `composer tests-schnell` nicht mit, in der CI weiter vollständig. Anmeldetests warten nicht mehr auf
  Laravels Mindestdauer von 0,2 s je Anmeldeversuch (nur in Tests). Neun Einzeltests „… ist
  unveränderlich“ sind jetzt eine Prüfung über alle nur anfügbaren Tabellen samt erlaubter Spalten;
  doppelte Tests zu Portal-Merkmalen, Zurücksetzen nach der Abnahme und Spaltenfilter sind zusammengelegt.

### Dokumente: in der Vorschau einordnen und je Art weiterarbeiten

- Neu: Post & Dokumente › Dokumente › Ansehen: Ein offenes Dokument lässt sich im Vorschau-Dialog gleich einordnen
  (links die Datei, rechts Art mit Vorschlag der Erkennung und Titel). Je nach Art geht es weiter: Rechnung,
  Quittung, Kontoauszug mit vorbelegten Belegfeldern, Kontoumsatz und Kategorie; Beitrittserklärung in die
  Aufnahmemaske; sonst optional ein Bezug zu einem Partner. „Speichern und weiter“ öffnet das nächste offene Dokument.
- Geändert: Dokumentliste: „Als Beleg erfassen“ und „Als Mitglied aufnehmen“ stehen jetzt im Menü ⋮ der Zeile.

### Dokumente: mehrere Dateien und ZIP ablegen, Löschen im Eingang, Beleg aus vorhandenem Dokument

- Neu: Post & Dokumente › Dokumente: „Dokumente ablegen“ nimmt mehrere Dateien auf einmal, auch einen ganzen Ordner
  (hineinziehen) und ZIP-Dateien. Eine ZIP wird entpackt (höchstens 200 Dateien, 250 MB); der Titel ist der
  Dateiname mit dem Ordner davor („Rechnungen 2027 › Bäckerei Krause“). Was nicht passt, steht in der Meldung danach.
- Neu: Post & Dokumente › Dokumente: Dokumente im Eingang löschen, solange sie keine Art, keinen Bezug und keinen Beleg
  haben, einzeln (⋮ › Löschen) oder markiert im Reiter Eingang. Grund ist Pflicht, ein Nachweis bleibt.
- Neu: Kassenbuch › Belege: „Beleg erfassen“ nimmt auch ein Dokument, das schon in Fundus liegt, und füllt die Belegfelder
  mit dem Vorschlag der Belegerkennung.
- Sicherheit: ZIP-Dateien werden ohne Pfade aus der ZIP entpackt (Zip-Slip), mit Grenzen für Zahl, Größe und Packrate (Zip-Bombe).
  Die Upload-Grenze in Livewire und PHP steigt dafür auf 250 MB; jedes einzelne Dokument bleibt bei 25 MB.

### Zeilenknöpfe nebeneinander: reine Symbolknöpfe brechen nicht um

- Behoben: Verwaltung: Symbolknöpfe am Zeilenende (z. B. Dokumentliste: Ansehen, Sichtkontrolle, Eingang bearbeiten, ⋮)
  stehen wieder nebeneinander statt untereinander; die Zeilen sind dadurch wieder niedrig.

### Datenbankmeldungen verständlich statt „violates check constraint“

- Geändert: Meldungen der Datenbank kommen als verständlicher Satz an statt als „violates check constraint …“: eigene Sätze für
  Kassenbuch, Beiträge und Mitglieder, sonst ein allgemeiner Satz je Fehlerart mit Feldname. Der technische Name
  steht in Klammern dahinter. Fehlende Pflichtwerte und noch verwendete Einträge zeigen keine Fehlerseite mehr.
- Geändert: Beleg, Kontoumsatz und Buchungszeile: Ein Betrag von 0 € wird schon im Formular am Feld gemeldet.
- Behoben: Beleg mit Betrag 0 € (z. B. Kontoauszug) zeigte die rohe Meldung „beleg_betrag_check“.

### Berichte: Statistik, Steuer, Kassenprüfungspaket und Jahresbericht mit KI-Entwurf

- Neu: Bereich **Berichte** mit vier Reitern (Fachkonzept 10.14, 16; Backlog 15): **Statistik** (Mitglieder,
  Eintritte und Austritte, Alter, Orte, Beiträge Soll/Ist, Lastschrift, Förderungen, Vereinsleben, drei Jahre
  nebeneinander), **Steuer und Finanzen** (Einnahmen-Ausgaben-Rechnung je Sphäre mit Vorjahren, Vermögen,
  steuerliche Grenzen, Korrekturen), **Kassenprüfung** (Prüfpunkte und Prüfungspaket als ZIP mit Finanzbericht,
  Excel-Mappe, Belegen, Kontoauszügen und Prüfsummen) und **Jahresbericht** (Text mit Kennzahlen, KI-Entwurf
  wahlweise lokal oder mit Mistral, nur Kennzahlen werden übertragen).
- Neu: Jeder Bericht als PDF/A, XLSX oder ODS; jede Datei im unveränderlichen Exportprotokoll mit SHA-256.
  Finanz- und Jahresbericht lassen sich als Dokument ablegen.
- Neu: Kassenprüfer sehen in den Berichten nur die Jahre ihres Prüfungszeitraums.
- Neu: Neues Recht „Jahresberichte erstellen und ablegen“, neue Vereinsparameter für steuerliche Grenzen und den
  KI-Entwurf, `.env`: `MISTRAL_TEXT_MODELL`.

### Doku: Entscheidungsliste nur noch im Repository, Verweis auf Kurzfassung des Fachkonzepts

### Dokumente: Reiter, Erledigte ausblenden, Vorschau im Dialog, Kontoauszug ↔ Umsätze

- Neu: Post & Dokumente › Dokumente: Reiter links oben für den Eingang (Dokumente ohne Art, mit Vorschlag und Stand der
  Erkennung), Alle und je Bereich der Dokumentarten, jeweils mit der Zahl der offenen.
- Neu: Ansehen zeigt PDF und Bilder im Dialog statt als Download; Herunterladen und neuer Tab als eigene Knöpfe.
- Neu: Eingelesener Kontoauszug (camt): Ansehen zeigt seine Umsätze mit Stand und führt zu den Kontoumsätzen (Konto und
  Tage des Auszugs). Kontoumsätze (Spalte Herkunft) und Buchung führen zurück zur Datei der Bank.
- Neu: Kassenbuch › Kontoumsätze: Filter „Zeitraum“ (Tag von, Tag bis).
- Geändert: Dokumentliste blendet erledigte Dokumente zunächst aus (Filter „Erledigte“). Erledigt ist ein Dokument, wenn nichts
  mehr offen ist: Art, Sichtkontrolle, Kennwort, Beleg bei Rechnung, Quittung und Kontoauszug, Partner bei der
  Beitrittserklärung.
- Geändert: Die Startseite („Neue Dokumente“) und „Eingang bearbeiten“ führen zum Reiter Eingang.

### Kündigen-Knopf: Beitrag und Mandat zum Austritt beenden, Knöpfe ausgrauen, Kündigung zurücknehmen, „anders erledigt“

- Neu: Partneransicht › Mitgliedschaft: Kündigung, Tod und Streichung beenden auf Wunsch (Häkchen, vorbelegt) die
  Beitragsvereinbarung zum Austritt und widerrufen das Beitragsmandat ab dem Austritt.
- Neu: Partneransicht › Mitgliedschaft: Schritt „Kündigung zurücknehmen“ (Korrektur mit Begründung), nimmt auch den
  automatischen Widerruf zurück.
- Neu: Vermerk „Kündigungsbestätigung anders erledigt“ in der Partneransicht und als Sammelaktion in der Mitgliederliste.
- Neu: Lastschrift: Vorabankündigung „anders erledigt“ je Position und für mehrere Zahler auf einmal.
- Geändert: „Kündigen zum GJ-Ende“ und „Kündigung erfassen“ sind ausgegraut (mit Grund), wenn schon gekündigt oder die
  Mitgliedschaft nicht aktiv/ruhend ist; „Mitgliedschaft aufnehmen“ ist ausgegraut, solange eine läuft.
- Behoben: Tod oder Streichung nach einer erfassten Kündigung ließ ab dem Austritt wieder „beendet (Kündigung)“ stehen.

### Kopfknöpfe nebeneinander, Tailwind-Klassen über eigenes Filament-Theme

- Behoben: Verwaltung: Kopfknöpfe eingebetteter Tabellen (z. B. Versammlungsakte, Partner, Anmeldungen,
  Beitragslauf) stehen wieder nebeneinander statt untereinander und links über dem Tabellenrand.
- Behoben: Verwaltung: Tailwind-Klassen in eigenen Ansichten wirken jetzt (eigenes Filament-Theme): Tagesordnung
  nummeriert, Listen mit Punkten, Hinweise grau oder farbig, Links auf der Startseite unterstrichen.

### Versammlung: Stichentscheid, Ergebnis berichtigen, Protokoll als PDF

- Neu: Mitgliederversammlung: Stichentscheid der Versammlungsleitung bei Stimmengleichheit (Vereinsparameter
  „Stichentscheid der Versammlungsleitung“, Vorgabe aus; nur bei einfacher Mehrheit).
- Neu: Mitgliederversammlung: falsch erfasstes Ergebnis berichtigen. Das alte bleibt sichtbar, die Berichtigung gilt mit
  Begründung; ein dadurch weggefallener Beschluss gilt ab dem Versammlungstag als aufgehoben.
- Neu: Mitgliederversammlung: Protokoll als PDF mit Vereinskopf und Unterschriftszeilen.
- Behoben: Protokollentwurf: Titel heißt jetzt „Protokoll der ordentlichen Mitgliederversammlung“ statt „der ordentliche Versammlung“.

### Befehl fundus:zuruecksetzen: missglückten Import in der Konsole löschen

- Neu: Befehl `fundus:zuruecksetzen`: einen missglückten Altdatenimport in der Konsole wieder loswerden (nur vor der Abnahme).
  Löscht die Mitgliederdaten oder mit `alles` auch die Einstellungen, zeigt vorher die betroffenen Tabellen
  (`--vorschau`), verlangt ein Konto mit Recht und das Wort ZURÜCKSETZEN. Gleicher Dienst wie der Knopf unter
  Verwaltung › Abnahme.

### CI: Schlüssel des Paket-Caches wirklich je Runner-Image

### Automatische Nachrichten: weitere Anlässe und Systemmails im Verlauf (Backlog 17, Teil B)

- Neu: Automatische Nachrichten für Mandatswiderruf, Kontowechsel, Beitragsänderung und Streichung (Vorgabe: Häkchen
  angeboten). Kontowechsel und Beitragsänderung gelten mit laufendem Lastschrifteinzug nach der Freigabe als neue
  Dauer-Vorabankündigung.
- Neu: Systemmails an Mitglieder (Portal-Zugang, Anmeldelink, Änderungsmeldung) stehen mit vollem Text im Reiter
  „Kommunikation“; Anmelde- und Bestätigungslinks sind dort unkenntlich.

### CI: apt-Cache auf main auch füllen, wenn die Tests entfallen

### CI, Cloud-Umgebung und Screenshots schneller und sparsamer

- Neu: `scripts/cloud-umgebung.sh` richtet die Cloud-Umgebung von Claude Code mit PostgreSQL 18, Typst,
  Tesseract, qpdf und leeren Testdatenbanken ein.
- Geändert: CI: Auf `main` entfallen die Tests, wenn der gemergte Stand im Pull Request schon grün getestet
  wurde (gleicher Git-Baum); spart je Merge rund 5 Actions-Minuten. Reine Doku-PRs lassen die
  Code-Prüfungen weg, Poppler, qpdf und Tesseract kommen aus dem Cache.
- Geändert: Handbuch-Screenshots: `node scripts/handbuch/screenshots.cjs --geaendert` nimmt nur die Bilder der
  Masken auf, die der Zweig ändert.

### Automatische Nachrichten je Anlass (Backlog 17, Teil A)

- Neu: Post & Dokumente › Automatische Nachrichten: je Vorgang (Aufnahme, Mandat, Online-Antrag, Annehmen,
  Ablehnen, Kündigung) einstellbar, ob Fundus eine Nachricht anbietet, vorschlägt, immer erzeugt oder gar nicht.
- Neu: Begrüßung ohne Mandat (Zweck „Begrüßung“) bei der Aufnahme mit Überweisung oder beitragsfreier Mitgliedsart und
  beim Annehmen eines Aufnahmeantrags; nennt ein vorhandenes Mandat und gilt dann als Dauer-Vorabankündigung.
- Neu: Mitteilung an den Antragsteller beim Ablehnen eines Aufnahmeantrags (Zweck „Ablehnung des Aufnahmeantrags“).
- Neu: Eingangsbestätigung per E-Mail nach dem Bestätigungslink des Online-Mitgliedsantrags.
- Neu: Arbeitsliste „Kündigung ohne Bestätigung“ und Filter „ohne Kündigungsbestätigung“ in der Mitgliederliste.
- Neu: Handbuch: Übersicht „Wann Fundus Nachrichten verschickt“.
- Geändert: Kündigungsbestätigung kommt nach dem Erfassen der Kündigung standardmäßig automatisch aus der Vorlage in den
  Ausgang; das Häkchen zum Bearbeiten gibt es weiter mit der Einstellung „anbieten“ oder „vorschlagen“.
- Geändert: Mandatsbestätigung: warnt, wenn das Mandat schon bestätigt wurde, und ist ausgegraut, solange eine Bestätigung im
  Ausgang wartet.

### Eingang bearbeiten und Belegerkennung mit Umsatzvorschlägen

- Neu: Dokumente › Eingang bearbeiten: Ein eingegangenes PDF (auch ein Bild oder eine E-Rechnung als XML) wird an
  beliebiger Seite von Hand geteilt, je Teil eingeordnet und mit vorbelegter Maske als Beleg abgelegt.
  Das lokale Sprachmodell schlägt als Zusatzhinweis Seitengrenzen und Dokumentart vor (Parameter „KI im Eingang“);
  QR-Code, Trennblatt und Erkennungsregel gehen vor. Die Erkennung läuft im Hintergrund und versucht es später erneut.
- Neu: Kassenbuch › Belege: Belegerkennung in drei Stufen (E-Rechnung, GiroCode, Sprachmodell) belegt Datum, Betrag,
  Aussteller, Rechnungsnummer und IBAN vor. Neue Felder Rechnungsnummer und IBAN (verschlüsselt).
- Neu: Kassenbuch: passende Kontoumsätze zum Beleg und passende Belege zum Kontoumsatz als Vorschlag, mit Kategorie aus
  früheren Buchungen (sonst Vorschlag des Sprachmodells). Neuer Parameter „Beleg und Kontoumsatz: Zeitfenster (Tage)“.
- Geändert: Lokales Sprachmodell: qwen3 antwortet ohne Denkphase (`/no_think`), damit Vorschläge auf der CPU schneller kommen.
- Behoben: Ausgang: Die Erinnerung an ungesendete Nachrichten rechnete mit der falschen Zeitzone und prüft jetzt vor dem
  Versand, ob die Nachricht noch offen ist.

### Änderungsprotokoll anzeigen: wer hat was geändert (Backlog 3)

- Neu: Änderungsprotokoll anzeigen: neue Seite Verwaltung › Änderungen mit Spaltenfiltern, Ansicht je Eintrag mit altem und neuem Wert und dem Knopf „Kette prüfen“.
- Neu: Partneransicht: Reiter „Änderungen“ (wer, wann, was, altes und neues, Grund) und „zuletzt geändert von … am …“ per (i) an den Werten der Stammdaten. Beides nur mit dem Recht „Protokoll sehen“; Kennwörter, Geheimnisse und IBAN erscheinen nie im Klartext.
- Geändert: Änderungsprotokoll: Hintergrundaufträge (Versand, Portalanfragen, Postfachabruf) tragen den Benutzer, der sie ausgelöst hat; der Import schreibt den Namen aus `--ersteller` ins Protokoll statt nur in den Ausgang.
- Geändert: Verwaltung: Reiterleiste mit zwölf und mehr Reitern wird enger gesetzt und bleibt einzeilig.

### E-41 als entschieden festhalten

- Geändert: E-41 (Mistral OCR, ungeschwärztes Seitenbild) ist entschieden; AV-Vertrag, VVT-Eintrag und Schwellwert-Bestätigung bleiben Voraussetzung für das Einschalten.

### 14-Zoll-Tauglichkeit: Tabellen ohne Querscrollen, Reiter in einer Zeile, Partner-Stammdaten kompakter

- Geändert: Oberfläche bei 1366 × 768 (14-Zoll-Laptop): Tabellen haben engere Zellen und rollen nicht mehr seitwärts, die Reiter der Verwaltung stehen in einer Zeile statt in zwei, in der Rechte-Matrix stehen die Rollennamen senkrecht. Lange Texte in Kassenbuch (Sphäre), Dokumentarten und Veranstaltungen sind gekürzt oder brechen um.
- Geändert: Partneransicht, Reiter Stammdaten: Name, Geburtsdatum, Anschrift, E-Mail, Telefon und Notizen stehen in einer Tabelle statt in sechs Karten; frühere Werte hinter „Verlauf (n)“.

## 22. November 2026

### KI-Vorbelegung: Mistral OCR je Seite und Anrede aus dem Vornamen

- Neu: KI-Vorbelegung: Die Texterkennung der Beitrittserklärung ist wählbar. Neben Tesseract (Vorgabe, lokal) liest auf Wunsch **Mistral OCR** (EU-Dienst) die Seiten: jede Seite einzeln, unverändert und ungeschwärzt (die IBAN soll gelesen werden), nur mit Vereinsparameter „Texterkennung der Beitrittserklärung“ und `MISTRAL_API_KEY` in der `.env`. Bei Ausfall liest Tesseract weiter; der Vorschlag nennt das Verfahren. Ausnahme von der Schwärzung vor externen Diensten als E-41 vorgeschlagen; VVT, TOMs und Schwellwertprüfung ergänzt.
- Neu: KI-Vorbelegung: „Anrede aus dem Vornamen vorschlagen“ (Vorgabe aus). Steht auf dem Scan keine Anrede, leitet das lokale Modell sie aus dem Vornamen ab, als markierter Vorschlag mit Hinweis; bei uneindeutigen Vornamen bleibt das Feld leer.

## 21. November 2026

### CI-Deploy auf die Test-VM ausbauen (E-21 aufgehoben)

- Entfernt: CI: Der Job „Deploy“ und `scripts/deploy/fundus-deploy.sh` sind entfernt (E-21 aufgehoben). Die CI liefert nicht mehr auf die Test-VM aus; getestet wird auf der gemeinsamen Entwicklungs- und Testmaschine, Updates spielt ein Mensch mit `aktualisieren.sh` ein.

### Vorabankündigung: im Altsystem genutzte Mandate gelten als dauerhaft angekündigt

- Geändert: Vorabankündigung: Ein übernommenes Mandat, mit dem das Altsystem schon eingezogen hat, gilt als dauerhaft
  angekündigt (übernommener Jahresbeitrag, Konto, üblicher Termin). Lastschriftlauf und Partneransicht kündigen
  erst bei geändertem Betrag, Termin oder Konto neu an; die Partneransicht zeigt „Dauerankündigung aus dem Altsystem“.

### Korrespondenz am Partner und Mails aus dem Postfach ansehen

- Neu: Partner › Kommunikation: Die Korrespondenz zeigt gesendete Nachrichten und eingegangene Mails gemeinsam,
  auch Rückläufer zu den eigenen Mails. Jeder Eintrag lässt sich ansehen: gesendete Mails so, wie sie
  hinausgingen, mit Zustellstand und Anhängen; Briefe als PDF aus der gespeicherten Momentaufnahme.
- Neu: Post & Dokumente › E-Mails: „Ansehen“ zeigt eine Mail aus dem Vereinspostfach in Fundus, mit Umschalter
  zwischen formatiert und Text und jedem Anhang zum Herunterladen, auch den nicht abgelegten (Word, Excel).
  Bei Rückläufern stehen der Zustellbericht lesbar und die mitgeschickte ursprüngliche Mail.
- Geändert: Ein Rückläufer merkt sich die Nachricht, zu der er gehört (`eingangsmail.nachricht_id`).
- Sicherheit: Fremde Mails zeigt Fundus nur bereinigt (Erlaubnisliste), mit eigener CSP und in einem iframe mit `sandbox`;
  Bilder fremder Server werden nicht geladen. Anlagen gehen nur als Download hinaus.

### Verfall übernommener Mandate ohne bekannte Nutzung frühestens ab der Übernahme

- Behoben: SEPA-Mandate aus dem Altdatenimport ohne bekannte letzte Nutzung (Lastschrift ohne Referenz, doppelte Referenz)
  galten ab der Unterschrift plus 36 Monate als verfallen; der nächste Lastschriftlauf hätte sie auf „verfallen“
  gesetzt, und ein irrtümlicher Widerruf ließ sich nicht zurücknehmen. Sie verfallen jetzt frühestens 36 Monate
  nach der Übernahme.

### Mandate: Widerruf zurücknehmen, Mandatsbestätigung, Stand der Vorabankündigung, nur RCUR

- Neu: Partneransicht › SEPA-Mandate: „Widerruf zurücknehmen …“ für einen irrtümlich erfassten Widerruf. Korrektur mit
  Pflichtbegründung, das Mandat gilt danach wie nie widerrufen; nicht bei verfallenem Mandat, gelöschten Bankdaten oder
  beendeter Bankverbindung.
- Neu: Partneransicht › SEPA-Mandate: je Mandat der Stand der Vorabankündigung (zuletzt angekündigt, ob der nächste Einzug neu
  angekündigt werden muss).
- Neu: SEPA-Mandat erfassen: Häkchen „Mandatsbestätigung erzeugen“ und „Bestätigung erzeugen …“ am aktiven Mandat. Die
  Bestätigung kommt in den Ausgang (neuer Zweck und Mustertext „Bestätigung eines SEPA-Mandats“) und gilt als
  Dauer-Vorabankündigung, sobald ein Jahresbeitrag über das Mandat läuft.
- Neu: Vereinsparameter `lastschrift.nur_rcur` (Vorgabe aus): alle Lastschriften als Folgelastschrift (RCUR), dann ein
  Sammelauftrag und eine Sammelgutschrift je Lauf.
- Behoben: Anmeldung: Nach dem Login (auch nach dem Einrichten des zweiten Faktors) ging es zur vorher aufgerufenen Seite, auch
  ohne Recht dafür (403, etwa Administrator auf Post › Vorlagen). Ohne Recht geht es jetzt auf die Startseite.
- Behoben: `fundus:ersteinrichtung`: prüft jede Eingabe sofort und fragt bei einem Fehler noch einmal, statt abzubrechen; ein
  ungültiges Zeichen (kaputtes UTF-8 nach der Rücktaste) endete vorher mit SQLSTATE 22021.

### Kopie gesendeter Mails im Ordner „Gesendet“ des Vereinspostfachs

- Neu: Vereinspostfach: Von jeder versendeten Mail legt Fundus eine Kopie in den Ordner „Gesendet“ (IMAP), damit sie im Webmailer steht.
  Ordner automatisch erkannt oder per `POSTFACH_ORDNER_GESENDET`, abschaltbar mit `POSTFACH_GESENDET_ABLEGEN=false`.
  „Mail-Verbindung testen“ nennt den Ordner.

### Modell-Skript: Volume kimodelle zuerst über Compose anlegen

- Behoben: `docker/ki/modell-laden.sh` legt das Volume `kimodelle` zuerst über Compose an. Bisher legte es das Volume mit
  `docker run` an, und Compose warnte danach bei jedem Befehl, das Volume sei nicht von Compose angelegt.

### KI-Vorbelegung der Aufnahme mit lokalem Sprachmodell (Ollama, Qwen3 4B)

- Neu: KI-Vorbelegung der Aufnahme: Fundus liest neue Beitrittserklärungen im Hintergrund mit einem lokalen Sprachmodell
  (Ollama mit Qwen3 4B, eigener Compose-Dienst `ki`) und schlägt die Felder der Aufnahmemaske vor. In der Dokumentliste
  öffnet „Als Mitglied aufnehmen“ die Maske vorbelegt; die gelesenen Felder sind violett markiert, Hinweise der Prüfung
  (IBAN-Prüfziffer, Mindestbeitrag, Anschrift, Datum) stehen oben. Nach dem Speichern gehört die Beitrittserklärung zur
  Mitgliedschaft. Schalter „KI-Vorbelegung der Aufnahme“ (Vorgabe aus) und `KI_URL` in der `.env`; Modell laden mit
  `docker/ki/modell-laden.sh`.

### Externe Ablage in der Nextcloud: Dokumentablage, Vereins-Export, Import-Ordner

- Neu: Externe Ablage in einer Nextcloud oder einem anderen rclone-Ziel (Fachkonzept 18.5, E-17): Fundus legt klassifizierte Dokumente mit sprechendem Namen in Ordnern nach Bereich und Jahr ab (Vorlagen als Vereinsparameter `ablage.vorlage_*`, Bankunterlagen ausgenommen). Fundus schreibt nur: Es benennt nichts um, überschreibt nichts und löscht nichts. Bei gleichem Namen hängt es „ (2)“ an.
- Neu: Verwaltung › Löschliste Ablage: Dateien, die auf dem Ziel von Hand gelöscht werden müssen (gelöschte Dokumente, alte Vereins-Exporte, Zurücksetzen der Einrichtung). Ein Mensch löscht sie und hakt sie ab. Fundus vermerkt, wer und wann.
- Neu: Monatlicher Vereins-Export (Fachkonzept 18.4) mit allen Tabellen als CSV im Klartext, Mitgliederliste, Kassenbuch als Excel, Datenwörterbuch und Prüfsummen. 12 Generationen (`ablage.export_generationen`), ältere kommen auf die Löschliste.
- Neu: Import-Ordner: Dateien, die man dort hineinlegt, kommen in den Posteingang (Eingangsweg „Import-Ordner“) und werden danach im Import-Ordner gelöscht. Doppelte Dateien erkennt Fundus an der Prüfsumme.
- Neu: PDFs mit Kennwort (aus dem Import-Ordner und aus Mails): Fundus entfernt reinen Rechteschutz und probiert die Kennwörter aus `FUNDUS_PDF_KENNWOERTER`. Das Original bleibt Version 1, die entsperrte Fassung wird Version 2. Passt keins, steht das Dokument in der Arbeitsliste „PDF mit Kennwort“ und lässt sich mit „Kennwort eingeben“ entsperren. Das Kennwort wird nicht gespeichert.
- Neu: Verwaltung › Sicherung zeigt den Stand von Dokumentablage, Vereins-Export und Import-Ordner. Ist ein Ziel länger als 24 Stunden gestört, erscheint das in den Arbeitslisten.
- Geändert: Das Docker-Image enthält jetzt rclone und qpdf.

### Ausgang mit Freigabe für Einzelnachrichten, Dubletten und fehlende Mandate im Altdatenimport

- Neu: Post & Dokumente › Ausgang: Persönliche Mails und Briefe, Antworten aus dem Postfach, die Begrüßung bei der
  Aufnahme und Mitteilungen aus dem Altdatenimport gehen erst nach der Freigabe hinaus. Ansehen, Freigeben und
  Verwerfen je Zeile oder gesammelt; die Datenbank lässt nichts am Ausgang vorbei.
- Neu: Persönliche Mail: Häkchen „Sofort versenden“ (Brief: „Sofort freigeben“), solange keine zweite Person freigeben muss.
- Neu: Vereinsparameter „Ausgang: Freigabe durch eine zweite Person“ (Vorgabe aus) und „Ausgang: Erinnerung nach Stunden“
  (Vorgabe 2): Der Ersteller bekommt einmal je Nachricht eine Erinnerung per E-Mail.
- Neu: Altdatenimport: Dieselbe Person mehrfach Mitglied (gleicher Name und gleiche Anschrift, IBAN oder E-Mail) wird ein
  Partner mit einer Mitgliedschaft, Beiträge addiert, ein Mandat. Lastschrift mit IBAN, aber ohne Mandatsreferenz
  bekommt ein Mandat mit neuer Referenz. Beide Fälle bekommen eine Mitteilung im Ausgang (Option `--ersteller`),
  bei jährlicher Lastschrift zugleich als Dauer-Vorabankündigung wie die Begrüßung.
- Geändert: Eine Begrüßung zählt erst nach ihrer Freigabe als Dauer-Vorabankündigung.

## 20. November 2026

### Status „aktiv/gekündigt“ für Mitglieder mit erfasster Kündigung

- Geändert: Mitglieder: Ein Mitglied mit erfasster Kündigung zeigt bis zum Austritt den Status „aktiv/gekündigt“
  (bzw. „ruhend/gekündigt“) in Orange statt grün „aktiv“, in der Mitgliederliste und in der
  Partneransicht. Im Spaltenfilter „Status“ ist „aktiv/gekündigt“ ein eigenes Häkchen; gespeicherte
  Filter mit „aktiv“ oder „laufend“ erfassen weiter alle Aktiven.

### Logo in jeder Mail, Anhänge an Mails und Briefen, Handbuch in Fundus

- Neu: E-Mails: Das Vereinslogo steht oben rechts in jeder Mail, auch in Systemmails wie „Kennwort setzen“. Es ist in die
  Mail eingebettet (nichts wird nachgeladen), und jede Nachricht merkt sich die Fassung des Logos.
- Neu: Anhänge an Mails und Briefen: im Dialog „Mail“/„Brief“ an eine Person, beim Vorbereiten einer Aussendung und als
  feste Anhänge einer Vorlagenfassung (abwählbar). Hochladen oder aus den Dokumenten wählen; jeder Anhang ist ein
  Dokument der Ablage, und die Nachricht hält die genaue Version fest. Gesamtgröße als Vereinsparameter (Vorgabe 10 MB).
- Neu: Briefe und Briefstapel: PDF-Anhänge werden hinter den jeweiligen Brief gedruckt, der Brief nennt sie als „Anlage“.
- Neu: Handbuch in Fundus: eigene Seite mit Kapiteln, Abschnitten und Suche; Knopf „Handbuch“ oben rechts auf jeder Seite
  öffnet im neuen Reiter den passenden Abschnitt.
- Geändert: Kopfknöpfe stehen rechts neben Überschrift und Erklärung statt darunter.
- Geändert: Handbuch-Daten: Vereinslogo und die Satzung als fester Anhang der Begrüßung; alle Screenshots hell neu aufgenommen.

### Alle Dialoge behalten ihre Vorschläge: ->vorbelegen() statt ->fillForm()

- Behoben: Alle Dialoge zeigen die Vorschläge ihrer Felder, auch wenn sie mit eigenen Werten geöffnet werden. Bisher gingen dabei alle übrigen Vorschläge verloren, etwa das Datum in „Kündigung erfassen“. Neue Dialoge füllen mit `->vorbelegen()`; ein Test verbietet das alte `->fillForm()`.

### Schritt-Dialoge der Mitgliedschaft zeigen wieder ihre Vorschläge

- Behoben: Die Dialoge zur Mitgliedschaft (Kündigung erfassen, Ruhen lassen, Streichen und die anderen Schritte) zeigen wieder ihre Vorschläge. Eingangsdatum und Austrittsdatum laut Satzung waren bisher leer.

### Indizes nach Messung und Seitenklassen zerlegt (Audit B-11, B-13)

- Geändert: Datenbank: Indizes `forderung (mitgliedschaft_id)` und `buchungszeile (buchung_id)` nach Messung mit Daten in Vereinsgröße (Audit B-11). Die Klärungsliste „Beitrag geändert“ rechnet je Beitragsjahr 8 statt 830 ms; Startseite und Prüfpunkte des Beitragslaufs laden dadurch mehrere Sekunden schneller.
- Geändert: Intern: Beitragslauf und Partneransicht aufgeteilt (Audit B-13). Der Beitragslauf rechnet seinen Stand in einem eigenen Dienst und zeigt Schrittleiste und Köpfe über Blade-Teilansichten; die Partneransicht hat Bank- und Merkmalsdialoge in eigenen Teilen. Sichtbar ändert sich nichts.

### Benutzerhandbuch mit Screenshots und wiederverwendbaren Handbuch-Daten

- Neu: Benutzerhandbuch für den Verein unter `docs/handbuch/`: Startseite und zwölf Kapitel nach Arbeitsabläufen
  (Grundlagen, Mitglieder, Beiträge & Lastschrift, Kassenbuch, Spenden, Vorstand, Anträge, Mitgliederversammlung,
  Vereinsleben, Post & Dokumente, Einrichtung & Verwaltung, Portal) mit Screenshots hell und dunkel.
- Neu: Handbuch-Daten `HandbuchDatenSeeder` (erfunden, deterministisch, baut auf den Demo-Daten auf),
  `scripts/handbuch/daten-aufsetzen.sh` und `scripts/handbuch/screenshots.cjs` (Playwright, 1366 × 768),
  damit alle Screenshots einheitlich neu entstehen.

### Mail/Brief mit Vorlagen-Auswahl, Kündigungsbestätigung direkt nach der Kündigung

- Neu: Mail und Brief an eine Person: Vorlage auswählbar (z. B. „Kündigungsbestätigung“), ihr Text steht
  bearbeitbar im Textfeld. Daneben die Platzhalter mit den Werten dieser Person; ein Klick fügt sie an
  der Schreibmarke ein.
- Neu: Neuer Platzhalter `{{mitglied_bis}}`: letzter Tag der Mitgliedschaft (leer ohne erfassten Austritt).
- Neu: Kündigung erfassen und „Kündigen zum GJ-Ende“: Haken „Danach Kündigungsbestätigung schreiben“ öffnet
  nach dem Speichern Mail oder Brief mit der Vorlage „Kündigungsbestätigung“.
- Geändert: Mustertext „Kündigungsbestätigung“ nennt das Ende der Mitgliedschaft mit `{{mitglied_bis}}`. Bestehende
  Vorlagen bleiben unverändert; bei Bedarf über „Neue Fassung“ übernehmen.
- Geändert: Platzhalter-Legende im Vorlagen-Editor: Klick auf einen Platzhalter fügt ihn ein.

### Befunde aus dem ASVS-Audit vom 20.11.2026 beheben (B-01 bis B-15)

- Geändert: Technische Logs stehen bei Docker (`docker compose logs app`) statt in einer Datei im Container; Docker hebt
  je Dienst höchstens 5 × 10 MB auf (B-02).
- Geändert: Tägliche Aufräumläufe: gescheiterte Aufträge der Warteschlange nach 30 Tagen, abgelaufene Kennwortlinks (B-08).
- Geändert: Image ohne Composer, ohne Entwicklungsdateien und ohne Demo-Daten (B-14).
- Geändert: `.env.example` nennt alle Einstellungen der `compose.yaml`, `DB_SSLMODE` und den SMTP-Zugang und warnt, dass
  `MAIL_MAILER=log` Anmeldelinks ins Log schreibt (B-09, B-12).
- Sicherheit: Listen mit Spaltenfiltern: Ein von Hand gebauter Filter auf eine nicht angezeigte Spalte wird verworfen.
  Bisher ließ sich so in der Benutzerliste der Kennwort-Hash Zeichen für Zeichen erfragen (Audit 20.11.2026, B-01).
- Sicherheit: Portal: Zehn Fehlversuche sperren die Anmeldung mit Kennwort für dieses Konto 15 Minuten, wie in der
  Verwaltung; die Sperre steht im Anmeldeprotokoll (B-04).
- Sicherheit: Container gehärtet: keine Linux-Sonderrechte, nur lesbares Dateisystem für die Fundus-Dienste, Grenzen für
  Prozesse und Arbeitsspeicher, Adressdienst in eigenem Netz ohne Weg zur Datenbank (B-05, B-10).
- Sicherheit: Content-Security-Policy ist verbindlich statt nur im Meldemodus; Fundus setzt HSTS selbst (B-07).
- Sicherheit: Verwaltung › Anmeldeprotokoll warnt, wenn Fundus hinter dem Proxy nur eine interne Absenderadresse sieht
  und die Drosseln je Adresse deshalb alle gemeinsam treffen (B-03).
- Sicherheit: Acht schreibende Aktionen (Helferplan, Anmeldeliste, Veranstaltungen, Benutzer) prüfen ihr Recht jetzt am
  Knopf selbst und nicht nur über die Seite; ein Test verlangt das für jede neue Aktion (B-06).
- Sicherheit: Die Datenbankfunktion zum Zurücksetzen in der Einrichtung darf nur noch die Anwendungsrolle aufrufen (B-15).

### Gemeinsame Bausteine statt Kopien, dazu camt.052, PDF-Vorschau und persönliche Nachrichten

- Neu: Partneransicht: Knöpfe „Mail“ und „Brief“ für eine persönliche Nachricht an diese Person. Betreff und Text frei,
  Anrede und Gruß aus der neuen Vorlage „Persönliche Nachricht“ (Mustertexte); Brief mit PDF-Vorschau, Mail mit Testmail an mich.
- Neu: Kontoauszug einlesen: auch der Umsatzbericht camt.052, wenn die Bank keinen camt.053 anbietet.
- Neu: PDFs (Briefvorschau, Briefstapel) öffnen sich im Browser in einem Dialog statt als Download; daneben „Herunterladen“ und „In neuem Tab öffnen“.
- Geändert: Dialoge an Zeitreihen: „Beenden“ fragt den letzten Tag mit Gültigkeit („Gültig bis einschließlich“), überall gleich.
  Alle Kataloge fragen nach schon erfassten späteren Einträgen, und der Anlass wird Pflicht, sobald eine Änderung weit zurückwirkt.
- Geändert: Die Begründungspflicht bei Rückwirkung (Fachkonzept 3.8) prüft jetzt die Zeitreihe selbst, für jeden Dienst.
- Geändert: Adressabgleich: „Übernehmen“ beendet die bisherige Schreibweise gestern und schreibt die neue ab heute fort; die Liste zeigt die alte Anschrift durchgestrichen.
- Geändert: Ausgeblendete Spalten gelten nur bis zum Seitenwechsel.
- Geändert: Geldbeträge überall im selben Format (Tausenderpunkt, Minus vor dem Betrag), und jedes Betragsfeld nimmt „1.234,50“ an
  (vorher nur im Kassenbuch; Anträge, Beschlüsse, Förderstufen, Porto, Zahlungseingänge und Inventar wollten „1234.50“).
- Behoben: Ein Link zum Kennwort-Setzen meldet vorher alle Konten in diesem Browser ab.
- Behoben: Partneransicht: Bankverbindung (BIC) und andere breite Tabellen laufen bei kleineren Bildschirmen nicht mehr aus dem Rahmen;
  im Beitragslauf brechen Text und Knöpfe des Tabellenkopfs bei schmalen Fenstern um.

### Tabellen-Baukasten für alle Listen, mit echter Seitenaufteilung

- Geändert: Alle Listen: Spalten kommen aus einem gemeinsamen Tabellen-Baukasten (`App\Filament\Tabelle\Spalte`).
  Datum, Geld, Status-Farben, Ja/Nein und Partner-Links sehen dadurch überall gleich aus.
- Geändert: Alle Listen aus berechneten Zeilen (rund 20, z. B. Soll-Liste, Mahnungen, Lastschrift) werden jetzt
  wirklich in Seiten geteilt, erst nach Filtern und Sortieren. Die Soll-Liste lädt bei 1.000
  Mitgliedern in unter einer Sekunde statt in etwa 9 Sekunden.
- Geändert: Seitengrößen einheitlich 25, 50, 100 oder alle, Vorgabe 50.
- Behoben: Nach Austritt, Lastschrift und Beitragsklärung zeigen die Mitgliedsnummer im eingestellten Format.
- Behoben: Rollen: das Ende einer Rolle erscheint als letzter Tag wie bei allen anderen Zeiträumen,
  nicht mehr als erster Tag danach.
- Behoben: Partner-Links in Listen sind ohne das Recht, Mitglieder zu sehen, nicht mehr klickbar
  (vorher führten sie auf eine Fehlerseite).
- Behoben: Seitenleiste der Tabellen: „von 1.005 Ergebnissen“ mit deutschem Tausenderpunkt.

### Adressabgleich: Abweichungen rot/blau, Übernehmen ohne Rückfrage

- Geändert: Mitglieder › Adressabgleich: In „Anschrift jetzt“ stehen falsche Teile fett rot, fehlende als rotes „_“;
  in der Spalte „Vorschlag“ (vorher „Vorschlag (Kartenauszug)“) stehen neue Teile fett blau.
- Geändert: Mitglieder › Adressabgleich: „Übernehmen“ und „So lassen“ speichern sofort, ohne Bestätigungsfenster, auch für
  markierte Zeilen. Bei mehreren Vorschlägen wählt man im Menü „Übernehmen ▾“. Entschiedene Zeilen bleiben bis zum
  nächsten Lauf mit „übernommen“ oder „so lassen“ in der Liste stehen.

### Altdatenimport: Hinweis und Kündigung als Notiz, Austritt beendet das Mandat

- Neu: Partneransicht › Stammdaten: Notizen zur Person. Eine Notiz hat Datum und Text, ist intern und lässt sich
  nicht ändern; ein Irrtum wird mit einer weiteren Notiz richtiggestellt. Die Anonymisierung löscht sie mit.
- Geändert: Altdatenimport: Das Feld „Hinweis“ wird als Notiz am Partner übernommen (Datum = Importtag) und steht im
  Prüfprotokoll, ohne den Text.
- Geändert: Altdatenimport: Ein Kündigungsdatum, das nicht vor dem Austritt liegt oder nicht lesbar ist, wird nicht mehr
  verworfen, sondern als Notiz am Partner übernommen (vermutlich der Tag der Erfassung).
- Geändert: Altdatenimport: Steht im Altsystem ein Austritt, endet die Beitragsvereinbarung zum Austritt und das
  Beitragsmandat wird ab dann widerrufen („Mitgliedschaft beendet (Altsystem)“). Ein nur aus der Kündigung
  berechneter Austritt ändert am Mandat nichts.

### Spaltenfilter für alle Datentabellen, Soll-Liste abarbeiten, Name bei Eintritt

- Neu: Alle Datentabellen: Spaltenfilter wie in Excel. Jede Spalte hat im Kopf einen Trichter mit Sortieren,
  Häkchenliste der vorkommenden Werte mit Anzahl (bei vielen Werten Textsuche), „(leer)“ und bei Datumsspalten
  Jahr von–bis. Die Auswahl steht in der Adresse, so dass Lesezeichen die gefilterte Liste öffnen.
- Neu: Tabellen ohne Datenbankabfrage (z. B. Beitragslauf, Mahnungen, Löschliste) lassen sich jetzt nach jeder
  Spalte sortieren.
- Neu: Beitragslauf › Soll-Liste: sortieren und filtern zum Abarbeiten; Name, Zahlweise und Schuldner führen zum
  Partner, der Hinweis zur Maske, in der er sich erledigen lässt.
- Behoben: Beitragslauf: Bei Eintritt im Laufe des Jahres fehlte in der Soll-Liste der Name (Hinweis „Eintritt am …“
  ohne Mitglied). Fundus nahm den Namen zu Beginn des Beitragsjahres, als es den Partner noch nicht gab; jetzt
  am Eintrittstag.

### Sicherheitsupdate: FrankenPHP 1.13.6 mit PHP 8.4.28, Schutzschalter und Patch-Updates

- Geändert: Abhängigkeiten: Composer-Patch-Updates (phpunit, phpstan, pao, guzzlehttp/psr7, openspout,
  constant_time_encoding), GreenMail 2.1.15 in der CI, PostgreSQL 18.7 und Composer 2.11.2 auf
  frisch gebauten Digests.
- Sicherheit: Docker-Image: FrankenPHP 1.13.6 mit PHP 8.4.28. Schließt die Lücken des kritischen
  PHP-Sicherheitsupdates vom 19.11.2026 (u. a. CVE-2026-129496 Zeitzonen-Cache, CVE-2026-126714 und
  CVE-2026-129481 Sessions, CVE-2026-128090 PHAR, CVE-2026-128064 Streams).
- Sicherheit: PHP: Upload-Fortschritt über die Session abgeschaltet (`session.upload_progress.enabled = 0`),
  zusätzlicher Schutz gegen CVE-2026-115560; Fundus nutzt die Funktion nicht.

### Mitglied aufnehmen in einer Maske, dazu Excel-Spaltenfilter

- Neu: Mitglieder › „Neues Mitglied“: Aufnahme in einer Maske mit Person, Anschrift, Mitgliedschaft und Beitrag
  sowie Konto und SEPA-Mandat (bei Lastschrift). Alles entsteht in einem Vorgang.
- Neu: Beim Erfassen des Nachnamens zeigt die Maske vorhandene Partner mit ähnlichem Namen. „Diesen Partner
  aufnehmen“ übernimmt einen vorhandenen Partner, Mitglieder sind gekennzeichnet.
- Neu: Begrüßung mit Mandatsbestätigung (E-Mail, sonst Brief, neuer Kommunikationszweck). Sie nennt Betrag und
  Termin des Einzugs und zählt als Dauer-Vorabankündigung für den nächsten Lastschriftlauf.
- Neu: Mitgliederliste: Filter im Spaltenkopf wie in Excel. Ein Trichter neben der Überschrift öffnet ein
  Menü mit Sortieren, einer Häkchenliste der vorhandenen Werte mit Anzahl (Status, Mitgliedsart), einem
  Suchfeld „enthält“ mit Vorschau und „(leer)“ (Name, Straße, Ort, E-Mail, Telefon) oder Jahr von–bis
  (Eintritt, Austritt). Gefilterte Spalten haben einen grünen Trichter. Die Spaltenfilter schreiben in
  dieselben Filter wie das Filterfeld; Adresse, „Aktive Filter“ und gespeicherte Filter gelten weiter.
- Neu: Gespeicherte Filter der Mitgliederliste kennen neue Kriterien: mehrere Status, Name, Straße, E-Mail
  und Telefon „enthält“, „ohne Straße/E-Mail/Telefon“ und Austrittsjahr.
- Geändert: Die vorgeschaltete Partnersuche bei „Neues Mitglied“ entfällt.
- Geändert: Partner anlegen: „Mitglied ab sofort“ gibt es nur noch für Organisationen und Familien; Personen werden
  über „Neues Mitglied“ aufgenommen.
- Geändert: Die (i)-Symbole der Hilfetexte werden mit der Tab-Taste nicht mehr angesprungen (alle Masken).
- Geändert: Mitgliederliste: Der Statusfilter ist eine Mehrfachauswahl (Vorgabe weiter beantragt, aktiv, ruhend).
  Ältere Links und Lesezeichen mit einem einzelnen Status wirken weiter.

### Geführte Abnahme, klarere Rollentexte, Reste aus dem Code-Scan, „Str.“ ausschreiben

- Neu: Mitglieder › Adressabgleich: Knopf „„Str.“ ausschreiben“ macht in allen Anschriften aus „Hauptstr.“
  „Hauptstraße“ und aus „Mannheimer Str.“ „Mannheimer Straße“, mit Vorschau und als Korrektur im
  Änderungsprotokoll. Geht auch ohne Adressdienst.
- Neu: Vereinsparameter „Zahlungseingänge zuordnen: Zeitraum (Tage)“ statt fester 90 Tage.
- Geändert: Verwaltung › Abnahme führt Schritt für Schritt: Eine Schrittleiste (① Einrichten → ② Vorlegen → ③ Abnehmen)
  sagt mit Namen, wer jetzt was tun muss, auch wenn eine Vorlage veraltet oder abgelehnt ist. Nur der Knopf
  für den nächsten Schritt ist farbig. Das Band „in Einrichtung“ nennt denselben nächsten Schritt, und auf der
  Startseite von Vorsitz und Stellvertretung steht „Einrichtung abnehmen“, sobald ein anderes Konto vorgelegt hat.
- Geändert: Rollen, die ohne zweite Person vergeben wurden, heißen jetzt „gilt sofort, allein vergeben“ statt „ohne
  Zweitfreigabe“. Die Meldung nach „Rolle beantragen“ sagt, was wirklich passiert ist: „Rolle gilt ab sofort“
  oder „Rolle wartet auf Freigabe“.
- Geändert: Die Ehrenamtspauschale sagt in der Einrichtung, dass sie noch ohne Wirkung ist (der Auslagenantrag fehlt).
  Ein Test meldet künftig jeden Vereinsparameter, den kein Code liest.

## 19. November 2026

### Adressabgleich: Straßennamen treffsicher vergleichen

- Geändert: Adressabgleich: Unterscheidet sich nur die Schreibweise („Meerwiesenstr.“ = „Meerwiesenstraße“,
  „Q7“ = „Q 7“), gilt die Anschrift als bestätigt und kommt nicht mehr auf die Klärungsliste.
- Behoben: Adressabgleich: Bei abgekürzten Straßen wie „Meerwiesenstr.“ schlug der Abgleich Nachbarstraßen
  (Draisstraße, Lanzstraße) vor. Fundus schreibt „str.“ vor der Anfrage aus, vergleicht Straßennamen
  ohne Endung wie „straße“ oder „weg“ und verwirft Treffer mit fremdem Namen. Neuer Vereinsparameter
  „Adressprüfung: Schwelle Straßenname“ (Vorgabe 80 %).

### Adressabgleich: Hausnummern mit Zusatz, „nicht prüfbar“, „Neu beginnen“

- Neu: Adressabgleich: Knopf „Neu beginnen“ beendet den bisherigen Lauf und startet einen frischen mit leerer
  Liste. Frühere Ergebnisse bleiben gespeichert, „So lassen“ gilt weiter.
- Geändert: Adressabgleich: Lehnt der Adressdienst eine einzelne Anschrift ab, kommt sie als „nicht prüfbar“ in die
  Liste (eigener Filter), und der Lauf geht weiter. Fehlermeldungen nennen die Begründung des Dienstes.
- Behoben: Adressabgleich: Hausnummern mit Zusatz wie „38/1“ hielten den Abgleich mit „HTTP 400“ an, weil Photon an
  dem Schrägstrich scheitert. Fundus fragt jetzt nur mit dem Zahlteil („38“); die erfasste Hausnummer bleibt.

### Zahlweise am Fälligkeitstag; Import mit später erteiltem Mandat

- Geändert: Beitragslauf: Zahlweise und Mandat gelten am Fälligkeitstag, nicht mehr am Beginn des Beitragsjahres. Wer im Laufe des Jahres ein Mandat erteilt, wird für dieses Jahr schon per Lastschrift eingezogen; die Soll-Liste nennt den Wechsel als Hinweis.
- Geändert: Altdatenimport mit `--beitrag-ab` vor dem Erteilungstag eines Mandats (z. B. `--beitrag-ab=2026-01-01`, Mandat vom 21.07.2026): Statt der Klärung „Beitragsvereinbarung nicht angelegt“ beginnt die Vereinbarung mit Überweisung und wechselt am Erteilungstag auf Lastschrift (Hinweis `mandat_spaeter`).

### Vor dem Testlauf: 2FA-Fokus, Mailtest, Testmail an mich, Mustertexte, Sicherung mit Migrationsstand

- Neu: Anmeldung: Das Feld für den Zwei-Faktor-Code hat beim Erscheinen gleich den Fokus, ebenso das Feld für den
  Wiederherstellungscode; Kästchen, Beschriftung und Ziffern stehen zentriert (auch beim Einrichten im Profil).
- Neu: Einrichtungsassistent › Mail-Zugang: Knopf „Verbindung testen …“ prüft die Anmeldung am Versandserver (SMTP) und
  am Vereinspostfach (IMAP) und schickt auf Wunsch eine Testmail, ausschließlich an die eigene Adresse.
- Neu: „Testmail an mich“ vor jedem Mailversand: in Vorlagen (mit Beispielwerten), Aussendungen („Vorschau / Testmail“),
  beim Erzeugen von Mahnungen und Vorabankündigungen (erster Empfänger) und beim Beantworten einer Mail. Die
  Testmail geht nur an die eigene Adresse, hat „[Test]“ im Betreff und erzeugt keine Nachricht.
- Neu: Post & Dokumente › Vorlagen: „Mustertexte übernehmen …“ legt aus mitgelieferten Mustern Vorlagen für die übliche
  Korrespondenz an (Beitragsinformation, Vorabankündigung, Mahnung, Kündigungsbestätigung, Einladung zur MV,
  Rundbrief, Veranstaltung, Spendenaufruf und -dank, Zuwendungsbestätigung, Antragsrückfrage, Helfererinnerung,
  Auslagen, Antwort), je als E-Mail und, wo möglich, als Brief.
- Neu: Sicherung: Jede Sicherung hält den Migrationsstand fest (`migrationen.txt`, auch neben den Dumps vor Updates).
  `wiederherstellen.sh` prüft ihn gegen das Image, bricht bei einer zu neuen Sicherung ab, holt fehlende Migrationen
  nach und kann mit `FUNDUS_IMAGE_ZIEL` in eine neuere Version zurückspielen.
- Neu: Verwaltung › Sicherung: letzte Sicherung, Migrationsstand, Kopie außer Haus und die letzten Läufe; Warnung bei
  fehlender, überfälliger, gescheiterter oder nicht zum Anwendungsstand passender Sicherung (`sichern.sh` meldet
  jeden Lauf über `php artisan fundus:sicherung-melden`).
- Behoben: Einrichtungsassistent: „Mail-Zugang“ galt als erledigt, wenn `POSTFACH_HOST` leer in der `.env` stand.

### Altdatenimport: Vorname 1:1, Paare als eine Mitgliedschaft, Mandatsänderung

- Neu: Vorabankündigung: Grund „Mandatsänderung“ und Platzhalter „mandatsaenderung“ mit neuer und bisheriger
  Mandatsreferenz in der ersten Ankündigung nach der Änderung.
- Geändert: Altdatenimport: Familien- und Paareinträge werden eine Mitgliedschaft, der Vorname kommt unverändert
  aus dem Altsystem („Renate & Wolf“) statt aufgeteilt zu werden. Ohne Vorname wird der Eintrag mit dem
  Namen 1:1 als Familie übernommen, auch „Karl u. Lisa Beispiel“.
- Geändert: Altdatenimport: Eine neu vergebene Mandatsreferenz (doppelte Referenz im Altsystem) ist als
  Mandatsänderung gekennzeichnet; die bisherige Referenz steht am Mandat.

### Ersteinrichtung: Grunddaten rückwirkend ohne Begründung, Logo-Upload robust

- Geändert: Vereinsparameter: Die Begründungspflicht bei Rückwirkung (über 30 Tage) gilt nur noch, wenn der Verein den
  Parameter schon einmal selbst bestätigt oder festgelegt hat. Der erste eigene Wert, etwa in der Ersteinrichtung
  ab Beginn des Geschäftsjahres, braucht nur die Grundlage.
- Behoben: Einrichtungsassistent › Grunddaten erfassen: Der Kommentar ging nicht an Logo und Briefkopf, deshalb scheiterte
  das Speichern mit einem rückwirkenden „gilt ab“ immer am Logo.
- Behoben: Hochladen in Dialogen: Scheiterte nach dem Hochladen noch ein späterer Schritt, war die Datei schon aus der
  Zwischenablage gelöscht. Das Feld meldete dann einen Ladefehler und der nächste Versuch endete mit einem
  Serverfehler. Die Datei wird jetzt erst gelöscht, wenn alles gespeichert ist.

### Lastschriftdateien gegen das XML-Schema prüfen

- Neu: Lastschrift: Jede erzeugte Lastschriftdatei wird vor dem Speichern gegen das offizielle XML-Schema geprüft
  (pain.008.001.08 in der Fassung der Deutschen Kreditwirtschaft GBIC_4, pain.008.001.02 nach ISO 20022).
  Eine Datei, die die Bank formal abweisen würde, entsteht gar nicht erst. Tests decken Erst- und
  Folgelastschriften, beide Sammler in einer Datei, Sonderzeichen und volle Feldlängen ab.

### Hinweis auf Konten mit Administration und Fachrolle auch auf der Startseite

- Behoben: Konten, die noch Administration und Fachrolle zusammen haben (E-40), erscheinen jetzt auch nach der Einrichtung: auf der Startseite als Arbeitsliste „Konten mit Administration und Fachrolle“ für alle, die Benutzer verwalten. Bisher stand der Hinweis nur in der Abnahme-Übersicht, die ihn nur während der Einrichtung neu berechnet.

### Ein-Personen-Betrieb: Administration und Fachrollen auf getrennten Konten (E-40)

- Neu: Ein-Personen-Betrieb (E-40): Eine Person darf Kasse oder Vorsitz führen und Fundus administrieren, mit zwei Logins. Verwaltung › Benutzer legt dafür ein „Zweitkonto nur für die Administration“ für dieselbe Person an. Die Abnahme der Einrichtung übernimmt dann das Fachkonto.
- Geändert: Administration und Fachrollen liegen nie mehr auf demselben Konto; die Datenbank lehnt das ab, und die Abnahme-Übersicht nennt ältere Kombinationen als Prüfpunkt.

### Einrichtung: Vereinsparameter in Reitern nach Thema

- Geändert: Verwaltung › Einrichtung: Die über hundert Vereinsparameter stehen in Reitern nach Thema (Verein, Mitglieder, Geld, Vorstand & MV, Post & Dokumente, Vereinsleben, Sicherheit, Alle). Jeder Reiter zeigt die Zahl der Parameter und offene Anträge. Links aus dem Einrichtungsassistenten und dem Beitragslauf öffnen den passenden Reiter.

### Kennwort zurücksetzen: deutsche Texte, Link beim Öffnen prüfen, klare Meldungen

- Geändert: Die E-Mail zum Kennwort ist deutsch, im Fundus-Rahmen, und sagt, dass nur der zuletzt verschickte Link gilt.
- Behoben: Kennwort zurücksetzen: Meldungen erschienen als rohe Schlüssel („passwords.sent“). Deutsche Texte für Anmeldung, Kennwort, Blättern und alle Prüfregeln von Laravel sowie fehlende Filament-Texte ergänzt; ein Test meldet künftig jeden Text ohne deutsche Übersetzung.
- Behoben: Kennwort zurücksetzen: Ein älterer Link (ersetzt durch einen neu angeforderten oder abgelaufen) fiel erst nach dem Absenden auf und meldete sich unverständlich. Die Seite prüft den Link jetzt beim Öffnen und führt mit einer klaren Meldung zu „Link anfordern“.
- Behoben: Kennwort zurücksetzen: Ein zu kurzes Kennwort oder ein Tippfehler in der Wiederholung verbrauchte einen der zwei Versuche je Minute. Jetzt zählt erst ein gültiger Versuch.
- Behoben: Kennwort zurücksetzen: Ein neu angelegtes Konto konnte sein Kennwort nicht setzen, solange seine Rolle noch nicht freigegeben war.
- Sicherheit: „Kennwort vergessen“ verrät nicht mehr, ob es zu einer E-Mail-Adresse ein Verwaltungskonto gibt.

### Gesundheitsprüfung nach dem Update unter localhost und mit Zeitlimit

- Behoben: `aktualisieren.sh` und das Deploy-Skript warten bei der Gesundheitsprüfung höchstens 5 Sekunden je Versuch und
  sagen, worauf sie warten; vorher schien das Skript nach dem Neustart zu hängen, wenn `/up` nicht antwortete.
- Behoben: Die Gesundheitsprüfung nach dem Update fragt mit `Host: localhost`; mit `FUNDUS_BIND` bekam sie seit der
  Hostprüfung (H1) immer „400“ und meldete einen Fehler, obwohl Fundus lief.
- Behoben: Der Dienst `hintergrund` steht nicht mehr dauerhaft auf „unhealthy“: Die Prüfung des Webservers aus dem Image gilt
  für ihn nicht und ist abgeschaltet.

### Sicherheitsprüfung 19.11.2026: alle Befunde H1–H3, M1–M10, N1–N12 beheben

- Sicherheit: Fundus antwortet nur noch unter dem Hostnamen aus `APP_URL`; Links in E-Mails (Kennwort zurücksetzen,
  Anmeldelink, Bestätigungen) entstehen immer aus `APP_URL`, nie aus dem Host der Anfrage. Mit `--bind`
  verlangt `fundus:installieren` jetzt `--proxy`, damit nur dieser Proxy die Absenderadresse weiterreichen darf
  (Sicherheitsprüfung 19.11.2026, H1).
- Sicherheit: Schwärzen im Änderungsprotokoll prüft die Datenbank jetzt selbst: nur Tabellen des Anlasses (nie
  Buchführung), nur Einträge der genannten Person und erst, wenn die Daten gelöscht und die Fristen um sind
  (H2).
- Sicherheit: Die Anwendung kennt das Eigentümer-Kennwort der Datenbank nicht mehr: Migrationen und Katalogabgleich
  laufen im neuen Einmal-Dienst `migration`, der als einziger `.env.owner` liest; `app` und `hintergrund`
  starten erst nach ihm. `aktualisieren.sh` und das Deploy-Skript ziehen die Kennwörter beim ersten Lauf
  selbst nach `.env.owner` um, `sichern.sh` sichert die Datei mit (H3, E-06).
- Sicherheit: Portal: Konten mit einer Rolle in der Verwaltung ändern ihre E-Mail-Adresse nicht mehr im Portal (dort fehlt
  der zweite Faktor); das macht die Mitgliederverwaltung (M1).
- Sicherheit: Portal: Anmeldelink und Bestätigung einer neuen E-Mail-Adresse werden erst mit einem Knopf eingelöst, nicht
  schon beim Öffnen. Mail-Scanner und Vorschauen entwerten den Link so nicht mehr (M2).
- Sicherheit: Eine Kennwortregel für Verwaltung und Portal: Mindestlänge als Vereinsparameter
  `anmeldung.kennwort_mindestlaenge` (Vorgabe 12, bisher Verwaltung 8, Portal 10). Die Anmeldung der Verwaltung
  sperrt ein Konto nach 10 Fehlversuchen für 15 Minuten, auch wenn die Versuche von wechselnden Adressen kommen (M3).
- Sicherheit: Abnahme der Einrichtung: neuer Prüfpunkt „Keine IBAN im Klartext im Änderungsprotokoll“ für Einträge aus der Zeit
  vor der Verschlüsselung. TOMs und Sicherungsdoku sagen jetzt ehrlich, dass ein Schlüsselwechsel das Protokoll
  nicht umschlüsselt und der alte `APP_KEY` schutzbedürftig bleibt (M4).
- Sicherheit: Altdatenimport: Prüfliste und Protokoll werden nur für den Eigentümer lesbar abgelegt, eine ungültige IBAN steht
  dort nur gekürzt, und nach der Übernahme nennt der Befehl, wie Exportdatei und Prüflisten zu löschen sind (M5).
- Sicherheit: Sicherungen vor einem Update liegen nur noch für den Eigentümer lesbar, mit `age` verschlüsselt, sobald die
  Sicherung eingerichtet ist, und es bleiben die letzten drei statt zehn (M6).
- Sicherheit: Hochladen: Livewire und PHP lassen jetzt die versprochenen 25 MB zu (bisher scheiterten Dateien über 12 MB mit
  unklarer Meldung); eine Grenze an allen Stellen (M7).
- Sicherheit: Eine Installation, die schon Personen, Rollen oder Buchungen hat, lässt sich nicht mehr nachträglich in die
  Einrichtung versetzen; das Zurücksetzen samt Änderungsprotokoll bleibt so frischen Installationen vorbehalten (M8).
- Sicherheit: Lieferkette: Basisimages (FrankenPHP, Composer, Node, PostgreSQL, Greenmail) sind mit Digest gepinnt, das
  veröffentlichte Image wird wöchentlich mit Grype auf Lücken geprüft (Workflow „Image prüfen“), Larastan hat einen
  Versionsbereich statt `*` (M9).
- Sicherheit: Anmeldeprotokoll mit Löschfrist: ein täglicher Lauf löscht Einträge nach der Frist aus dem neuen Vereinsparameter
  `anmeldung.protokoll_aufbewahren_tage` (Vorgabe 90 Tage); die Datenbank hält mindestens sieben Tage ein (M10).
- Sicherheit: Portal: Registrierung und Anmeldelink verschicken ihre Mail über die Warteschlange; die Antwortzeit verrät so nicht
  mehr, ob eine Adresse beim Verein bekannt ist (N1).
- Sicherheit: Portal: Wer sich mit einer Adresse registrieren will, die beim Verein für mehrere Personen hinterlegt ist (etwa
  eine Familie), bekommt jetzt einen Hinweis per Mail, dass jede Person eine eigene Adresse braucht, statt dass die
  Anfrage still ins Leere läuft (N2).
- Sicherheit: Abmelden im Portal beendet nicht mehr die Verwaltungssitzung im selben Browser (N3).
- Sicherheit: Content-Security-Policy für die Anwendung im Meldemodus (blockiert noch nichts), Anleitung für HSTS am
  Reverse-Proxy (N4).
- Sicherheit: Die private Dateiablage hat keine eigene Download-Route mehr; Dateien gibt nur der Dokumentenabruf mit
  Rechteprüfung heraus (N5).
- Sicherheit: Sicherung: Bricht beim Lesen des Dateispeichers, beim Packen oder beim Sichern des Images die erste Hälfte einer
  Röhre ab, scheitert der Lauf jetzt sichtbar, statt eine unvollständige Sicherung abzulegen; der Arbeitsordner mit
  Klartext wird auch bei Abbruch von außen gelöscht (N6).
- Sicherheit: Wiederherstellung: Das Skript übernimmt aus einem Bündel nur gewöhnliche Dateien, Dokumentpfade nur unterhalb
  des Speichers und nur das Fundus-Image; `sichern.sh` führt die Prüfsumme jedes Bündels getrennt auf dem Server,
  `wiederherstellen.sh` zeigt sie zum Vergleich an oder prüft sie mit `BUENDEL_PRUEFSUMME` (N7).
- Sicherheit: Deploy-Skript: prüft `/up` dort, wo der Container lauscht (`FUNDUS_BIND`, `FUNDUS_PORT`), erneuert sich nach einem
  erfolgreichen Deploy selbst aus dem Image und legt bei gescheiterter Migration alte `compose.yaml` und altes Image
  zurück; der Rückweg ist dokumentiert. `aktualisieren.sh` legt bei gescheiterter Migration ebenfalls zurück (N8).
- Sicherheit: CI: Zielzweig und Ereignisart kommen über Umgebungsvariablen in die Skripte statt als eingesetzter Ausdruck (N9).
- Sicherheit: Datenbank: Wurde ein Fehler in einer verschachtelten Transaktion abgefangen, verdeckt die Freigabe des Savepoints
  ihn nicht mehr mit einer zweiten Ausnahme (N10).
- Sicherheit: Verwaltung: Die Seiten „Einrichtung“ und „Rechte“ legen ihr Leserecht ausdrücklich fest (alle Verwaltungskonten
  lesen, ändern nur mit Recht) (N11).
- Sicherheit: Öffentliche Formulare: dokumentiert, warum der wiederverwendbare Zeitstempel des Spamschutzes mit Drossel und
  Bestätigungslink ausreicht (N12).
- Sicherheit: Doku an den Code angeglichen: Storno in den TOMs als umgesetzt, Turnus des Wiederherstellungstests wie in der
  Sicherungsdoku, veraltete Kopfkommentare in `config/auth.php` und `config/filesystems.php`; Beispieladressen
  nur noch unter reservierten Domains (`example.org`, `.example`).

### Verschachtelte Transaktionen geben ihren Savepoint frei (Altdatenimport wird nicht mehr langsamer)

- Behoben: Altdatenimport: Die Phase „Mandate und Beitragsvereinbarungen“ wurde mit jedem Päckchen langsamer. Ursache
  waren Savepoints, die nach einer verschachtelten Transaktion offen blieben und sich in der einen
  Import-Transaktion zu tausenden stapelten. Sie werden jetzt freigegeben; das gilt für alle Vorgänge, nicht nur
  für den Import (1.000 erfundene Mitglieder im Probelauf: 68 s → 42 s, gleichbleibend schnell).

### Altdatenimport übernimmt Restfälle statt sie abzulehnen

- Geändert: Altdatenimport (FIRMA&VEREIN): Zeilen mit Lücken werden übernommen und protokolliert statt abgelehnt.
  Familieneintrag ohne Vorname wird eine Familie (Hinweis), fehlendes Eintrittsdatum wird durch den neuen
  Vereinsparameter „Eintritt bei fehlendem Eintrittsdatum im Altdatenimport“ (Vorgabe 01.01.2025) ersetzt, Lastschrift
  ohne Mandat und Straße ohne Hausnummer kommen auf die Prüfliste.
- Geändert: Anrede: neuer, neutraler Wert „Person“ neben Frau und Herr (Briefanrede „Guten Tag Vorname Nachname“, im
  Anschriftfeld keine Anrede). Der Import trägt ihn ein, wenn die Briefanrede weder Frau noch Herr erkennen lässt.
- Geändert: Prüfprotokoll: Gesetzesverweise in Erklärtexten („Art. 14“) werden in der teilbaren Fassung nicht mehr maskiert,
  Daten stehen ohne den Zusatz „(Excel-Datumszahl)“, und eine doppelte Mandatsreferenz erscheint nur noch einmal
  (`referenz_neu`).

### Altdatenimport liest den Export genauer (Probelauf 19.11.)

- Geändert: Altdatenimport (FIRMA&VEREIN): Familien- und Paareinträge werden zur genannten Person statt zu einer Familie;
  „Familie“ bleibt die Briefanrede (Fachkonzept 21.1 Nr. 54).
- Geändert: Altdatenimport: Kontoinhaber mit nur dem Nachnamen des Mitglieds gilt als dieselbe Person, eine Hausnummer im Feld
  „Strasse“ wird abgetrennt, und Länder-Schreibweisen stehen im neuen Vereinsparameter
  „Länder-Schreibweisen im Altdatenimport“.
- Geändert: Altdatenimport: Bei doppelter Mandatsreferenz bekommt das zweite Mandat eine neue Referenz, statt ganz zu fehlen.
- Geändert: Prüfbericht: Abgleich zählt beide Seiten zum Beitragsstart (laufende Mitglieder, Lastschriftzahler mit Mandat) und
  erklärt Differenzen. Die teilbare Fassung zeigt Excel-Daten als TT.MM.JJJJ und maskiert Anredewörter nicht mehr.

### Altdatenimport: Protokoll-Trigger sucht den letzten Kettenwert immer über den Index

- Behoben: Altdatenimport: wurde mit jedem Päckchen langsamer (bis rund 90 ms je Datensatz), weil der Protokoll-Trigger
  und die Fremdschlüssel-Prüfungen bei veralteter Planerstatistik ganze Tabellen lasen. Beide nehmen jetzt
  immer den Index.

### Langsame Tests beschleunigen (Stapel-Erkennung merken, kleine Kassenbuch-Vorlage)

- Geändert: Tests: Die Stapel- und Texterkennungstests lesen jede erfundene Seite nur einmal je Testprozess
  (echte Werkzeuge, Ergebnis gemerkt), die Kassenbuch-Tests nehmen eine Vorlage mit 20 statt
  3000 leeren Zeilen; je Format prüft ein Test weiter die volle Größe. Summe der Testzeiten lokal
  252 statt 318 Sekunden. Für die Anwendung ändert sich nichts.

### Sicherung mit einem Befehl einrichten (./sichern.sh einrichten)

- Neu: `./sichern.sh einrichten` richtet die tägliche Sicherung mit einem Befehl ein: installiert `age` und
  `rclone`, nimmt die öffentlichen Schlüssel des Vorstands entgegen (weist private ab), legt das Cloud-Ziel
  an, richtet den Timer passend zu Benutzer, Ordner und rootless Docker ein und macht die erste Sicherung.
  Die Installation nennt den Befehl als nächsten Schritt.
- Geändert: Doku: Befehle, die Skripte aus dem Image holen, stellen `docker pull` voran, damit kein älteres Image
  aus dem Cache verwendet wird.

### IBAN verschlüsselt speichern (E-08) und Sicherung mit age (E-13)

- Neu: `fundus:neu-verschluesseln` für den Wechsel von `APP_KEY` oder Suchwert-Schlüssel (mit `--trocken` als
  Lesetest aller verschlüsselten Felder).
- Neu: Tägliche verschlüsselte Sicherung (E-13): `sichern.sh` mit age, Generationen 7/4/12, Dokumente einzeln und
  inkrementell, Kopie zum Proxmox Backup Server und in den Cloud-Speicher des Vereins (rclone), systemd-Timer
  um 02:30; `wiederherstellen.sh` für Wiederherstellungstest und Notfall. Anleitung `docs/technik/sicherung.md`.
- Sicherheit: IBANs von Personen stehen nur noch verschlüsselt in der Datenbank, im Änderungsprotokoll und in jedem
  Datenbank-Dump (Bankverbindungen, Lastschriftpositionen, Lastschriftdateien, Gegenpartei von Kontoumsätzen,
  offene Portal- und Formularanträge, E-08). Dubletten und Zuordnung von Zahlungen über einen HMAC-Suchwert mit
  eigenem Schlüssel `FUNDUS_SUCHWERT_KEY`; das Update trägt ihn in ältere `.env` ein. Bestandsdaten werden
  beim Update einmalig umgeschlüsselt.

### Altdatenimport: teilbare, anonymisierte Fassung des Prüfprotokolls

- Neu: Altdatenübernahme: teilbare Fassung des Prüfprotokolls (`--teilbar=datei.md`, mit `--bericht` automatisch
  als `…-teilbar.md`). Sie enthält nur Zähler, Wertetabellen von Zahlmerkmal, Beträge und Land, die Formen
  der Spalten und je Prüfgrund bis zu drei formerhaltend anonymisierte Beispielzeilen (Fachkonzept 6.5, Schritt 2).

### Prüfwert einstellbar (Takt, Weg, Archiv) und alle 19 Entscheidungen eingetragen

- Geändert: Prüfwert des Änderungsprotokolls einstellbar (Fachkonzept 5.3, E-05): ob gemeldet wird, wie oft (täglich,
  wöchentlich montags, monatlich am Ersten) und auf welchem Weg (E-Mail und/oder PDF im Dokumentenarchiv, neue
  Dokumentart „Prüfwert des Änderungsprotokolls“). Eine gebrochene Kette wird immer sofort gemeldet.

### CI: Entwürfe ohne Lauf, Grype-Cache repariert, Prüfungen schneller

### Doku-Überarbeitung: ER-Diagramme je Abschnitt, VVT neu gegliedert, Verfahrensdoku ergänzt

- Geändert: ER-Diagramme: eine Seite je Abschnitt unter `docs/technik/datenmodell-diagramme/`, weil GitHub die eine große Datei
  nicht mehr vollständig darstellte. `php scripts/er-diagramme.php` erzeugt und prüft alle Seiten.
- Geändert: VVT-Bausteine nach Verarbeitungen gegliedert (V-01 bis V-13), Verfahrensdokumentation mit Anwenderübersicht,
  Betriebsdokumentation und internem Kontrollsystem ergänzt.

### Deploy-Skripte: Compose-Konfiguration prüfen, gestoppte Datenbank starten

- Geändert: Deploy-Skript und `aktualisieren.sh` prüfen vor dem Update mit `docker compose config`, ob `compose.yaml` und `compose.override.yaml` zusammenpassen, und nennen bei einem veralteten Dienst in der Override-Datei (z. B. `warteschlange`) die Lösung. Passt die neue `compose.yaml` nicht, bleiben alte Datei und laufende Container unverändert.
- Geändert: Ist der Datenbank-Container gestoppt, starten beide Skripte ihn für die Sicherung vor dem Update, statt abzubrechen.

### Nachkontrolle, täglicher Prüfwert und robuster E-Mail-Versand

- Neu: Nachkontrolle (Fachkonzept I64): Vorgänge, die eine Person wegen abgeschalteter Zweitfreigabe allein ausgeführt hat
  (Lastschriftlauf, Eigenbeleg, Rollenvergabe, finanzielle Vereinsparameter, Beitragssätze, Bankverbindung des Vereins,
  Ausbuchung, Auszahlung, Bankverbindung aus dem Portal), meldet Fundus alle zehn Minuten per E-Mail an den Empfänger
  der Nachkontrolle (Vereinsparameter, Vorgabe Vorsitz; wer selbst ausgeführt hat, bekommt nie die eigene Meldung,
  dann geht sie an die Stellvertretung). Alle Vorgänge stehen unter Kassenbuch › Nachkontrolle (neues Recht
  „Nachkontrolle sehen“: Vorsitz, Stellvertretung, Kassenprüfung).
- Neu: Täglicher Prüfwert des Änderungsprotokolls (Fachkonzept 5.3, E-05): jeden Morgen um 6:15 Uhr per E-Mail an Vorsitz
  und Kassenprüfung (neuer Vereinsparameter `protokoll.pruefwert_empfaenger`); `fundus:protokoll-pruefen --melden`.
- Geändert: Der Katalog der Antragsstatus-Übergänge ist ans Änderungsprotokoll angeschlossen; Verknüpfungstabellen bekommen ihre
  Rechte über `Rechte::verknuepfen()`.
- Behoben: E-Mail-Versand: Eine Aussendung mit späterem Versandtag hielt die Versandwelle bis zu diesem Tag fest; Einzelnachrichten
  wie Vorabankündigung oder Mahnung blieben so lange liegen, und umgekehrt konnte eine geplante Aussendung verloren gehen.
  Jetzt wartet keine Welle mehr auf einen Versandtag, und der Zeitplan stößt alle zehn Minuten an, wenn E-Mails ausstehen.
- Entfernt: Laravel-Beispielbefehl `inspire`.

### Antragstellerzugang: Rückfragen per E-Mail-Link beantworten

- Neu: Rückfragen zum Förderantrag erreichen den Antragsteller jetzt per E-Mail mit persönlichem Link (auch Nichtmitglieder, ohne Konto). Auf der Seite liest die Person die Frage und antwortet, auf Wunsch mit Anlagen (PDF, JPEG, PNG). Die Antwort erscheint in der Antragsakte („vom Antragsteller online“, mit Anlagen); sind alle Rückfragen beantwortet, geht der Antrag wie bisher zurück in Vorprüfung bzw. Beratung. Hat der Antragsteller keine E-Mail-Adresse, weist die Akte darauf hin und die Verwaltung erfasst die Antwort selbst.
- Neu: Neuer Vereinsparameter „Gültigkeit des Antwortlinks einer Rückfrage“ (Vorgabe 60 Tage).
- Geändert: Anlagenprüfung der öffentlichen Formulare liegt jetzt in `App\Formulare\Anlagen` (gemeinsam für Entwurf und Rückfrage).

### Portal: Beitragsansicht und Anmeldung zur Mitgliederversammlung

- Neu: Mitgliederportal › Meine Beiträge: Das Mitglied sieht seine geltende Beitragsvereinbarung, seine berechneten Beiträge mit Fälligkeit und Zahlungsstand (bezahlt, im Einzug, offen, überfällig) und den Saldo. Nur lesen; Forderungen, die ein anderer schuldet, bleiben unsichtbar.
- Neu: Mitgliederportal › Mitgliederversammlung: Einladung mit Ort, Zeit, Form und Tagesordnung ansehen und sich vor Ort oder online an- und wieder abmelden. Die Anmeldung verleiht kein Stimmrecht. Die Teilnehmerliste der Verwaltung zeigt, wer sich angemeldet hat.
- Behoben: Teilnehmerliste der Versammlung: Die Sortierung nach Name wirkte nicht (sie sortierte nach der Anwesenheit).

### Förderantrag online: Entwurf speichern und Anlagen hochladen

- Neu: Öffentlicher Förderantrag: **Als Entwurf speichern** (auch ohne Pflichtfelder, nur mit E-Mail-Adresse). Der persönliche Link aus der Mail öffnet den Entwurf; dort lassen sich die Angaben ändern, **Anlagen hochladen** (PDF, JPEG, PNG, bis zu 10 Dateien) und der Antrag einreichen. Der Link bestätigt die Adresse, ein zweiter Bestätigungslink entfällt. Entwürfe verfallen nach `formulare.entwurf_tage` Tagen (Vorgabe 14) samt Dateien.
- Neu: Anlagen kommen beim Einreichen als Dokumente (Art „Förderantrag“) ins DMS; in der Formulareingangsliste ansehbar und nach „Als Antrag übernehmen“ in der Antragsakte unter „Dokumente zum Antrag“.
- Neu: Dokumente können jetzt an einen Antrag gehängt werden (`dokumentbezug.antrag_id`).

## 18. November 2026

### Portal: neue Bankverbindung mit neuem Online-Mandat

- Neu: Mitgliederportal › Meine Kontaktdaten: Mitglieder tragen eine neue Bankverbindung ein, mit „Kontoinhaber, falls
  abweichend“, „Gilt ab“ und einem neuen Online-Mandat, dessen Wortlaut sie bestätigen. Eine neue IBAN erbt kein altes
  Mandat. Bei der Übernahme wechseln die Beitragsvereinbarungen zum Stichtag auf das neue Mandat, das alte Mandat wird
  widerrufen und die alte Bankverbindung beendet.
- Neu: Beiträge & Lastschrift › Kontoänderungen: Die Verwaltung prüft offene Anträge, übernimmt sie oder lehnt sie mit
  Grund ab; das Mitglied bekommt jeweils eine Bestätigung per E-Mail.
- Neu: Vereinsparameter „Freigabe: neue Bankverbindung aus dem Portal“ (Vorgabe an): Ausgeschaltet übernimmt Fundus den
  Antrag sofort, mit Quelle „Portal“ im Änderungsprotokoll.

### Portal: E-Mail-Adresse selbst ändern, mit Bestätigungslink

- Neu: Mitgliederportal › Meine Kontaktdaten: Mitglieder ändern ihre E-Mail-Adresse selbst. Die neue Adresse gilt erst,
  wenn der Link in der Mail an genau diese Adresse bestätigt ist (24 Stunden, einmal verwendbar, nur im Portal mit
  demselben Konto). Die bisherige Adresse bekommt sofort eine Benachrichtigung über die Anfrage und später über die
  Änderung. Mit der bestätigten Adresse ändert sich auch der Anmeldename im Portal; das Kennwort bleibt.

### Portal: Anschrift selbst ändern (Meine Kontaktdaten)

- Neu: Mitgliederportal › Meine Kontaktdaten: Mitglieder ändern ihre Anschrift selbst, mit „Gilt ab“ (frühestens heute).
  Die Eingabe geht durch die Adressprüfung; weicht sie vom Kartenauszug ab, entscheidet das Mitglied zwischen
  Vorschlag und eigener Schreibweise. Fällt der Adressdienst aus, geht die Änderung ohne Prüfung durch.
  Das Mitglied bekommt eine Bestätigung per E-Mail, die Verwaltung auf Wunsch ebenfalls.
- Neu: Vereinsparameter „Meldung über Änderungen im Portal an“ (E-Mail-Adresse der Verwaltung, leer = keine Meldung).
- Sicherheit: Datenbank: Trigger `portal_nur_eigene_kontaktdaten` auf Anschrift und E-Mail-Adresse. Mit Quelle „Portal“ lassen
  sich nur die eigenen Daten ändern, nur ab heute und nie die Vergangenheit.

### Import: schneller durch Index auf Bankverbindung und frische Planerstatistik

- Geändert: Der Altdatenimport ist rund doppelt so schnell (gemessen: 1.000 erfundene Mitglieder 72 s statt 150 s). Neuer Index auf Bankverbindungen je Partner, und der Import frischt alle 100 Zeilen die Planerstatistik der beschriebenen Tabellen auf. Das Änderungsprotokoll und alle Prüfregeln bleiben unverändert.

### Update in einem Aufruf: aktualisieren.sh und Migration beim Start

- Neu: `aktualisieren.sh` im Serverordner (vom Installer angelegt, erneuert sich selbst aus dem Image): Sicherung, neues Image, `compose.yaml` und `docker/` aus dem Image, Ordner `import`, Migration als Eigentümer, Katalogabgleich, Neustart und Prüfung in einem Aufruf. Bei älteren Installationen einmal aus dem Image holen (siehe Installationsdoku, Abschnitt 3).
- Geändert: Der Dienst `app` führt bei jedem Start ausstehende Migrationen mit der Eigentümer-Rolle aus und gleicht die Kataloge ab. Schlägt das fehl, startet die Anwendung nicht und der Fehler steht im Log. Ein `docker compose pull && docker compose up -d` genügt damit für ein Update. Sicherung vorab bleibt Sache des Betreibers (`aktualisieren.sh` zieht sie).

### CI: Auf main keine Läufe mehr abbrechen

### Familie als Partnerart; Import: Familie, ohne Hinweisfeld, fehlende Anschrift nur Hinweis

- Neu: Familie als Partnerart: Ein Ehepaar oder eine Familie mit freiem Namen („Anna u. Ben Muster“) ist ein Mitglied mit einer Stimme, ohne Geschlecht, Geburtsdatum und Rechtsform. Briefanrede „Sehr geehrte Familie …“. Anlegen über Mitglieder › Partner › „Familie anlegen“; neue Spalte „Briefanrede (abweichend)“ am Organisationsnamen (E-39).
- Geändert: Altdatenimport: Namen mit „u.“, „und“, „&“ oder „Familie“ (auch in der Briefanrede) werden als Familie angelegt statt auf die Prüfliste zu kommen. Das Feld „Hinweis“ des Altsystems wird nicht mehr übernommen. „Keine Anschrift“ ist nur noch ein Hinweis, das Mitglied wird ohne Anschrift übernommen.
- Geändert: Altdatenimport: Zahlmerkmal „Nichtzahler“ wird als beitragsfrei übernommen (Hinweis im Prüfbericht); die Ableitung „Überweisung“ aus fehlendem Mandat und fehlender IBAN steht nur noch als Hinweis im Prüfbericht.

### Kontoinhaber als Textfeld statt Partner „nur Zahler“

- Geändert: Bankverbindung: Zahlt jemand anderes (z. B. Eltern), steht er als Text „Kontoinhaber, falls abweichend“ an der Bankverbindung des Mitglieds. Es gibt keinen eigenen Partner „nur Zahler“ mehr und keinen „abweichenden Zahler“ in der Beitragsvereinbarung. Bankverbindung, Mandat und Forderung gehören immer dem Mitglied. In der Lastschriftdatei (pain.008) steht der abweichende Kontoinhaber als Zahlungspflichtiger, sonst der Name des Mitglieds. Vorabankündigung und Datenschutzhinweise (Art. 14) gehen an das Mitglied.
- Geändert: Altdatenimport: Ein vom Mitglied abweichender Kontoinhaber wird als Text an der Bankverbindung übernommen und im Prüfbericht als Hinweis `kontoinhaber_abweichend` gemeldet; es werden keine Zahler-Partner mehr angelegt.
- Geändert: Datenbank: Migration `2026_12_31_100000_kontoinhaber_als_text` (Spalte `zahler_partner_id` entfällt, `kontoinhaber` darf leer sein).
- Entfernt: Partneransicht und Beitragsliste: Anzeige und Auswahl „Abweichender Zahler“ sowie „Zahlt als abweichender Zahler für“.

### Import firmaverein: nie stumm, Abbruchursache und Speicherverbrauch melden

- Behoben: `fundus:import firmaverein` bleibt nicht mehr stumm: Der Befehl meldet sofort „Lese …“, zeigt bei jedem anderen Fehler Art und Stelle und nennt bei einem harten Abbruch (z. B. Speicherlimit) die Ursache. Am Ende steht der höchste Speicherverbrauch.
- Behoben: `fundus:import firmaverein` zeigt den Fortschritt („Mitglieder: 100 von 1.000“), damit ein langer Lauf nicht wie ein Hänger aussieht.
- Behoben: Mandate und Bankverbindungen prüfen ihre Regel (I5, Kontoinhaber) nach dem Schreiben direkt für das betroffene Mandat statt über `SET CONSTRAINTS … IMMEDIATE`. Das senkt die Laufzeit langer Transaktionen wie des Altdatenimports; geprüft wird weiter in der Datenbank und beim COMMIT.

### Import: Dateien über den Ordner import in den Container bringen

- Geändert: `fundus:import` findet Dateien im Serverordner `import` (im Container `storage/import`), ohne `docker compose cp`. Relative Namen werden dort gesucht, Prüflisten dort abgelegt. Der Installer legt den Ordner an.

### Einrichtung: Beginn von Mitgliedsart, Beitragsart und Beitragssatz vorverlegen

- Neu: Einrichtungsassistent › Grunddaten › „Mitgliedsart & Beitrag“: Mit „Beginn vorverlegen auf“ rücken Mitgliedsart, Beitragsart und Beitragssatz auf ein früheres Datum vor, zum Beispiel auf den frühesten Eintritt der Altdaten. Werte und Grundlage bleiben; es entsteht kein zweiter Zustand, das Änderungsprotokoll hält vorher und nachher fest. Nur in der Einrichtung.

### Einladung zur Mitgliederversammlung: Platzhalter für Ort, Zeit und Tagesordnung

- Neu: Einladung zur Mitgliederversammlung: Die Vorlage kann Ort, Zeit, Form, Zugangsweg und Tagesordnung der Versammlung als Platzhalter einsetzen (`{{versammlung_ort}}`, `{{versammlung_datum}}`, `{{versammlung_beginn}}`, `{{versammlung_form}}`, `{{versammlung_zugang}}`, `{{tagesordnung}}`). Beim Vorbereiten der Aussendung wählt man die Versammlung; nach der Freigabe ändern sich Ort, Zeit und Tagesordnung nicht mehr, und die Fristprüfung der Einladung meldet eine Aussendung, die zu einer anderen Versammlung gehört.

### Grunddaten: Mitgliedsart, Beitrag, Gläubiger-ID, Geldkonto und erstes Geschäftsjahr erfassen

- Neu: Einrichtungsassistent › Grunddaten: zwei neue Reiter „Mitgliedsart & Beitrag“ (erste Mitgliedsart mit Mindestbeitrag und Vorschlag) und „Bank & Lastschrift“ (Gläubiger-ID, Name bei der Bank, erstes Geldkonto mit Eröffnungssaldo). Das erste Geschäftsjahr entsteht aus dem Startjahr des Kassenbuchs. Was schon angelegt ist, wird nicht noch einmal angeboten; alles läuft in einer Transaktion.

### Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Beschlüsse, Wahlen, Protokoll

- Neu: Mitgliederversammlung durchführen (Vorstand & Anträge › Versammlungen › Akte): Vollmachten erfassen (Höchstzahl fremder Stimmen als Vereinsparameter, beim Beispielverein 3; sie wirken nur, wenn der Bevollmächtigte da ist und der Vollmachtgeber nicht), Ergebnisse je Tagesordnungspunkt mit Stimmen vor Ort und online zusammenzählen, Beschlussfähigkeit und Mehrheit prüfen (Regel je Ergebnis wählbar, z. B. zwei Drittel für Satzungsänderungen). Ein angenommenes Ergebnis legt den Beschluss im Gremium „Mitgliederversammlung“ an (Präfix M), eine angenommene Wahl besetzt außerdem das Amt ab dem Tag der Versammlung.
- Neu: Protokoll der Versammlung: Entwurf aus den erfassten Daten, Fassungen unveränderlich, jede Berichtigung mit Begründung.
- Neu: Hybride Versammlung: Online-Stimmen kommen aus dem externen Abstimmungswerkzeug (neue Vereinsparameter „Abstimmungswerkzeug“ und „Werkzeug sichert das Wahlgeheimnis zu“); Fundus verlangt dessen Ergebnisprotokoll als Dokument und lässt die Summe der Stimmen nie über die Zahl der Anwesenden steigen.

### CI beschleunigen: Tests parallel zu den Prüfungen, schnelleres PostgreSQL, Messung

### Geschäftsjahr-Beginn toleranter eingeben, deutsche Prüfmeldungen

- Neu: Grunddaten: Der Reiter „Vereinsdaten und Logo“ hat ein freiwilliges Upload-Feld für das Vereinslogo (PNG/JPEG).
- Neu: Grunddaten: Reiter mit fehlerhaften Feldern zeigen die Fehlerzahl in Rot.
- Neu: Grunddaten: neuer Reiter „Briefkopf und Fußzeile“ mit Logo, Anschrift, Ort, Sitz, Kontakt, Register, Vertretung, Steuernummer, Gemeinnützigkeit, Bankverbindung, Akzentfarbe, Impressum und Datenschutzhinweisen (alles freiwillig, nur geänderte Angaben werden geschrieben).
- Neu: Grunddaten: Reiter stehen als senkrechte Liste links mit kurzen Namen.
- Behoben: Grunddaten und Einrichtung: „Beginn des Geschäftsjahres“ nimmt jetzt auch `1.7.`, `01.07` und `01-07` an und meldet Fehler auf Deutsch.
- Behoben: Deutsche Meldungen für die Laravel-Prüfregeln (`lang/de/validation.php`): Statt „validation.regex“ erscheint ein Satz.

### Adressdienst: keine Pull-Warnung mehr beim ersten Start

- Geändert: `fundus:installieren` weist am Ende darauf hin, dass ein altes Datenbank-Volume aus einem früheren Versuch zu „password authentication failed“ führt, und nennt den Ausweg (`docker compose down -v` nur bei leeren Test-Installationen). Die Installationsdoku erklärt den Fall.
- Behoben: `docker compose up -d` meldet beim Adressdienst nicht mehr „pull access denied“: Das Image wird direkt gebaut statt vorher von einer Registry gezogen (`pull_policy: build`).

### Mitgliederversammlung vorbereiten: Einladung, Tagesordnung, Teilnehmerliste

- Neu: Mitgliederversammlung vorbereiten (Fachkonzept 14.1): Vorstand & Anträge › Versammlungen. Eine Versammlung mit Termin, Ort, Form (Präsenz, hybrid, virtuell), Zugangsweg und Stichtag des Stimmrechts planen, die Tagesordnung festlegen und die Einladung festhalten. Die Einladung ist eine Aussendung des Zwecks „Einladung zur Mitgliederversammlung“; Fundus verknüpft sie mit der Versammlung und prüft vorher Tagesordnung, Zugangsweg und die Einladungsfrist gegen den Versandtag. Stimmberechtigte Mitglieder ohne Versandweg meldet es als Hinweis. Nach der Einladung ändern sich ihr Inhalt, die Tagesordnung und die festgehaltene Frist nicht mehr (Datenbank).
- Neu: Teilnehmerliste: als Momentaufnahme zum Stichtag aus den stimmberechtigten Mitgliedern und den geborenen Stimmberechtigten (jede Person einmal, I71), dazu Gäste ohne Stimme. Am Tag der Versammlung hakt man Anwesenheit „vor Ort“ oder „online“ ab; mit dem Abschluss ist die Liste fest.
- Neu: Neue Vereinsparameter `versammlung.einladungsfrist_tage` (Vorgabe 14), `versammlung.einladungsfrist_beginn` (ab Absendung oder ab Zugang), `versammlung.postlaufzeit_tage` (3) und `versammlung.virtuell_zulaessig` (Vorgabe nein; eine rein virtuelle Versammlung braucht eine Grundlage in Satzung oder Beschluss, § 32 Abs. 2 BGB).
- Neu: Vollmachten, Abstimmungsergebnisse, Beschlussfähigkeit, Protokoll und das externe Abstimmungswerkzeug folgen im nächsten Baustein.

### Mitgliedsantrag online mit SEPA-Mandat

- Neu: Öffentliches Formular „Mitgliedsantrag“ unter `/formulare/mitgliedsantrag` (Fachkonzept 15.1, 6.1, 8.1): Name, Geburtsdatum, Anschrift, E-Mail, Mitgliedsart und bei freiem Beitragsmodell der Jahresbeitrag (mindestens der Mindestbeitrag der Art). Das Mindestalter (Vereinsparameter) prüft schon das Formular. Wie beim Förderantrag geht der Antrag erst nach der E-Mail-Bestätigung beim Verein ein.
- Neu: Online-SEPA-Mandat im Mitgliedsantrag: nur auf ausdrücklichen Wunsch, mit eigenem Bestätigungs-Häkchen zum Wortlaut. Der Wortlaut kommt aus dem neuen Vereinsparameter `lastschrift.mandatstext` (mit {glaeubiger_name}, {glaeubiger_id}, {vorlauf_tage}); ohne Gläubiger-ID, Namen bei der Bank und Wortlaut wird kein Mandat angeboten. Fundus speichert genau den Wortlaut, Fassung und Gläubiger-ID, die die Person vor sich hatte. Die Bankdaten stehen nur in einem eigenen Dokument (Dokumentart „SEPA-Mandat“), nicht in der Beitrittserklärung.
- Neu: Post & Dokumente › Formulare: Mitgliedsanträge übernehmen als „Aufnahmeantrag“ (Partner neu oder vorhanden, Mitgliedschaft mit Status „beantragt“; angenommen wird wie immer danach) und wahlweise Bankverbindung und Mandat (Erteilungsweg „online“) anlegen. Die Liste sehen jetzt auch Rollen mit „Mitglied anlegen und ändern“, jede Rolle nur die Formulararten, die sie bearbeiten darf.
- Neu: Neue Vereinsparameter `formulare.mitgliedsantrag_aktiv` (Vorgabe aus) und `lastschrift.mandatstext`.
- Behoben: Das Dokument eines Formulareingangs enthielt die Angaben nicht (leerer Bereich `angaben`); behoben, bevor der Mitgliedsantrag es nutzt.

### Dienste hintergrund und adressdienst als Standard, kein :latest mehr

- Geändert: Die Dienste `warteschlange` und `zeitplan` sind zu einem Dienst `hintergrund` zusammengelegt (ein Container, gleiches Image; Startskript `docker/frankenphp/hintergrund.sh`). Das spart Arbeitsspeicher. Das Deploy-Skript entfernt die alten Container mit `--remove-orphans`.
- Geändert: Der Adressdienst (Photon) ist ohne Compose-Profil Teil der `compose.yaml`, läuft aber nur, wenn `ADRESSDIENST_URL=http://adressdienst:2322` in der `.env` steht. Ohne Eintrag oder mit einer externen Adresse ruht der Container ohne Java und ohne Neustart-Schleife. Der Heap hat die Vorgabe `-Xmx1g`. Das Deploy-Skript startet den Dienst nur bei diesem Eintrag.
- Behoben: Der Dienst `zeitplan` in der `compose.yaml` nutzt wie die anderen Dienste `ghcr.io/fundus-verein/fundus:main` als Vorgabe (ein Tag `latest` gibt es nicht). Ein Test verbietet `:latest` in der `compose.yaml`.

### Öffentliche Formulare: Grundlage und Förderantrag

- Neu: Öffentliche Formulare (Fachkonzept 15.1, 15.4): Grundlage und erstes Formular „Förderantrag“ unter `/formulare/foerderantrag`, auch für Nichtmitglieder. Der Antrag geht erst beim Verein ein, wenn die einreichende Person ihre E-Mail-Adresse per Link bestätigt hat (der Link zeigt nur eine Seite mit Knopf, damit Mail-Programme nichts bestätigen). Die Angaben liegen dann als unveränderliches XML-Dokument im Posteingang (Dokumentart „Förderantrag“, Eingangsweg „Portal“).
- Neu: Post & Dokumente › Formulare: Liste der bestätigten Eingänge. Ein Eingang ändert nie selbst Fachdaten; ein Mensch übernimmt ihn als Antrag (Antragsteller neu anlegen oder mit einem vorhandenen Partner verknüpfen, Vorschlag nach E-Mail-Adresse) oder lehnt ihn mit Grund ab.
- Neu: Spamschutz ohne Drittdienst: verstecktes Feld, verschlüsselter Zeitstempel, Drosselung je Absender, höchstens drei offene Eingänge je E-Mail-Adresse und 200 insgesamt. Wer verdächtig ist, bekommt dieselbe Antwort, aber keine E-Mail. Unbestätigte Eingänge löscht `fundus:formulare-aufraeumen` täglich nach Ablauf des Links.
- Neu: Seiten `/formulare/impressum` und `/formulare/datenschutz` aus den neuen Vereinsparametern `verein.impressum` und `verein.datenschutzhinweise`; ohne beide und ohne den Schalter `formulare.foerderantrag_aktiv` bleibt das Formular geschlossen. Neuer Parameter `formulare.bestaetigung_stunden` (Vorgabe 48).
- Neu: Vereinsparameter mit langem Text (Impressum, Datenschutzhinweise) lassen sich in der Einrichtung in einem mehrzeiligen Feld bearbeiten.
- Geändert: `Dokumente::ablegen` kennt die Quelle des Eingangs (Standard: Verwaltung); Formulare tragen „Formular“ ins Änderungsprotokoll ein.

### Einrichtungsassistent: Schritte, Status aus den Daten, Pflichtparameter bestätigen

- Neu: Verwaltung › Einrichtungsassistent: führt in der Einrichtung Schritt für Schritt durch Vereinsdaten, Satzungsparameter, Mitgliedsarten und Beiträge, Lastschrift, Kassenbuch, Funktionsschalter, Freigaben, Konten und Rollen, Mail-Zugang, Altdatenübernahme und Adressprüfung bis zur Abnahme. Jeder Schritt zeigt „erledigt“ oder „offen“ aus den Daten selbst und verlinkt die Maske, in der gepflegt wird.
- Neu: Pflichtparameter, die noch die Plattform-Vorgabe tragen, lassen sich auf einmal („Alle offenen bestätigen“) oder je Schritt mit Grundlage und „gilt ab“ als „vom Verein bestätigt“ festschreiben (nur in der Einrichtung).
- Neu: Einrichtungsassistent › „Grunddaten erfassen“: alle Pflichtparameter in einem Formular (ein Reiter je Schritt, mit heutigem Wert vorbelegt), einmal „gilt ab“ und Grundlage. Geänderte Werte gelten als festgelegt, unveränderte als bestätigt.

### Anleitung: Speicherbedarf beim Photon-Import

- Geändert: Installationsanleitung: Speicherbedarf und Abhilfen beim Einspielen der Adressdaten (OOM-Killer).

### Anleitung: Adressdienst einer anderen Test-Instanz mitnutzen

- Geändert: Installationsanleitung: Adressdienst einer anderen Test-Instanz mitnutzen (ADRESSDIENST_URL auf die LAN-IP).

### E-38 als entschieden eintragen

### Einrichtung allein durch den Administrator, mit Abnahme und Zurücksetzen (E-38)

- Neu: Einrichtung allein durch den Administrator (E-38): `fundus:ersteinrichtung` legt nur noch den Administrator an (Vorsitz wahlweise mit `--mit-vorsitz`). Solange der Verein „in Einrichtung“ ist, ruhen die Zweitfreigaben, auch für eigene Rollen des Administrators (markiert). Ein Band über allen Seiten weist darauf hin.
- Neu: Verwaltung › Abnahme: Status- und Konfigurationsübersicht (Prüfpunkte, Konten und Rollen, Freigabe-Schalter, Vereinsparameter). Der Administrator legt den Stand vor, der Vorsitz oder die Stellvertretung nimmt ihn ab (neues Recht „Einrichtung abnehmen“); danach gilt der Normalbetrieb. Der abgenommene Stand bleibt als Nachweis.
- Neu: Zurücksetzen in der Einrichtung per Knopf: alles oder nur die Mitgliederdaten, ohne Spur, auch das Änderungsprotokoll. Nach der Abnahme geht das nicht mehr, auch nicht an der Datenbank vorbei.
- Geändert: Die Demo-Daten nehmen die Einrichtung selbst ab und zeigen damit den Normalbetrieb.

### Installer: Bind-Adresse (FUNDUS_BIND) für Proxy auf anderem Rechner

- Neu: Neueinrichtung: `FUNDUS_BIND` (Installer-Option `--bind=`) legt fest, auf welcher Adresse der Server lauscht. Nötig, wenn der Reverse-Proxy auf einem anderen Rechner sitzt. Vorgabe bleibt `127.0.0.1`.

### Vereinspostfach: Mails mit Fadenbezug beantworten (E-16)

- Neu: Vereinspostfach: Eine Mail mit bestätigtem Partner lässt sich unter Post & Dokumente › E-Mails beantworten. Die Antwort ist eine gewöhnliche Nachricht des neuen Zwecks „Antwort auf eine E-Mail“ (Vorlage mit `{{antworttext}}`, Platzhalter `{{betreff_original}}`): Sie geht an die Adresse, die Fundus für den Partner kennt, mit Kanalwahl und Kommunikationssperre, erscheint im Kommunikationsverlauf und trägt In-Reply-To und References, damit sie im Mailprogramm des Empfängers im selben Faden steht. Auf Rückläufer und Automatik antwortet Fundus nicht; jede Mail wird höchstens einmal beantwortet.
- Neu: Eine eingehende Mail, die auf eine Nachricht von Fundus antwortet, merkt sich diese Nachricht (nur als Hinweis, keine Zuordnung).
- Neu: Platzhalter-Werte behalten Zeilenumbrüche in der HTML-Mail (`<br>`), z. B. mehrzeilige Antworttexte.

### Vereinspostfach: Rückläufer und Abwesenheitsnotizen erkennen, Adresse als unzustellbar markieren

- Neu: Vereinspostfach: Fundus erkennt Zustellberichte (Rückläufer), Abwesenheitsnotizen und andere automatische Antworten an den Kopfzeilen. Bei einem endgültigen Rückläufer (Status 5.x.x) zu einer von Fundus verschickten Nachricht entsteht das Zustellereignis „unzustellbar“, und die E-Mail-Adresse bekommt „unzustellbar seit“; weitere Nachrichten gehen dann per Brief. Zugeordnet wird allein über die Message-ID der eigenen Nachricht, ein gefälschter Rückläufer sperrt keine fremde Adresse. Vorläufige Fehler sperren nichts.
- Neu: Post & Dokumente › E-Mails: neue Spalte und Filter „Art“ (Mail, Rückläufer, Abwesenheit, Automatisch). Rückläufer und Automatik liegen als „Sonstiges“ im Dokumentenmanagement und warten nicht im Posteingang.

### Installer: ghcr-Anmeldung, :main statt :latest, rootless Docker, --port

- Geändert: Installationsanleitung: Voraussetzung „Anmeldung an ghcr.io“ (das Image ist privat) ergänzt; die Fehlermeldung bei falsch eingebundenem Zielordner sagt, wie man ihn einbindet.
- Geändert: Die Vorgabe für das Image in `compose.yaml` ist `ghcr.io/fundus-verein/fundus:main`; einen Tag `latest` baut die CI nicht.
- Geändert: Installer: `--port=` setzt FUNDUS_PORT, falls 8080 auf dem Server belegt ist.

### Vereinspostfach: Mails per IMAP abrufen und als Dokumente ablegen (E-16)

- Neu: Vereinspostfach (E-16): Fundus holt neue Mails per IMAP alle fünf Minuten ab (Zeitplan, Dienst `zeitplan` in `compose.yaml`). Jede Mail wird genau einmal als Dokument mit Eingangsweg „E-Mail“ abgelegt (Duplikaterkennung über die Message-ID), brauchbare Anlagen (PDF, Bild, XML) als eigene Dokumente für Klassifizierung und Stapel-Aufteilung. Danach wandert die Mail im Postfach in den Ordner „übernommen“, der nach 90 Tagen (Vereinsparameter) geleert wird.
- Neu: Post & Dokumente › E-Mails: Liste der übernommenen Mails mit Absender, Betreff, Anlagen und dem Partner, den Fundus nach der Absenderadresse vorschlägt. Der Vorschlag gilt als ungeprüft, bis jemand ihn bestätigt oder einen anderen Partner zuordnet. Zugang in der `.env` (`POSTFACH_*`), ohne `POSTFACH_HOST` ist die Anbindung aus. `php artisan fundus:postfach-abrufen` ruft sofort ab.

### Neueinrichtung in drei Schritten: Installer und Erststart-Automatik

- Neu: Neueinrichtung in drei Schritten: `php artisan fundus:installieren <Adresse>` (aus dem Image, mit gemountetem Ordner) legt `compose.yaml`, `docker/` und eine fertige `.env` an und erzeugt `APP_KEY` und die vier Datenbankkennwörter selbst. Der Befehl überschreibt nie eine vorhandene `.env`.
- Neu: Erster Start: Ist die Datenbank noch leer, migriert der Container sie und gleicht die Kataloge ab (`fundus:erststart`). Updates laufen weiter nur bewusst mit Sicherung.
- Geändert: Der Anmelde-Cookie ist standardmäßig „nur HTTPS“, sobald `APP_URL` mit `https://` beginnt; `SESSION_SECURE_COOKIE` muss dafür nicht mehr gesetzt werden.
- Geändert: Die Warteschlange startet erst, wenn die Anwendung läuft.

### Briefe aufwerten: Briefkopf mit Logo, Fußzeile aus den Vereinsangaben

- Neu: Briefe: Briefkopf mit Vereinsname, Kontaktangaben und Logo, Fußzeile mit Anschrift, Bankverbindung, Gläubiger-ID, Register, Steuernummer, Gemeinnützigkeit und Vertretungsberechtigten. Die Angaben stehen unter Verwaltung › Einrichtung (Verein und Organisation) mit „gilt ab“; ein Brief nimmt den Stand seines Erstellungstags. Das Logo (PNG oder JPEG) wird dort hochgeladen und als Dokument „Erscheinungsbild (Logo)“ dauerhaft abgelegt.
- Geändert: Briefvorlage (DIN 5008, Form B): Kontaktzeilen im Informationsblock, Akzentfarbe des Vereins für Name und Trennlinie, Fußzeile nur auf der ersten Seite, Folgeseiten mit Seitenzahl.

### Stapel aufteilen: Texterkennung und Erkennungsregeln für Anträge ohne QR-Code

- Neu: Stapel aufteilen erkennt jetzt auch Anträge **ohne QR-Code**: Seiten ohne Code liest Fundus als Text (Tesseract, lokal auf dem eigenen Server) und sucht die Überschrift bekannter Vordrucke („Beitrittserklärung“, „Aufnahmeantrag“, „Kündigung der Mitgliedschaft“ …). Ein Treffer schlägt ein neues Dokument mit der passenden Art vor; die Prüfseite zeigt „am Text“ und das gelesene Stichwort. Es bleibt ein Vorschlag, ein Mensch bestätigt.
- Neu: Neue Tabelle `erkennungsregel` (Stichwort → Dokumentart, Daten statt Code); die Regeln dienen später auch der Rechnungserkennung.
- Neu: Neuer Vereinsparameter „Texterkennung beim Aufteilen“ (Vorgabe Ja).
- Geändert: Der Original-Stapel wird nach dem Aufteilen als „Scan-Stapel“ abgelegt und nach **3 Monaten** gelöscht (vorher 6 Monate als „Sonstiges“). Die Teildokumente behalten die Frist ihrer Art.
- Geändert: Das Image braucht `tesseract-ocr` und `tesseract-ocr-deu`. Fehlt das Programm, erkennt Fundus den Stapel weiter nach QR-Codes.
- Geändert: Der gelesene Text wird nicht gespeichert, nur das erkannte Stichwort.

### E-37 als entschieden eintragen

### Altdatenübernahme aus FIRMA&VEREIN (Probelauf, Prüfbericht, Mandat-Übernahme)

- Neu: Altdatenübernahme aus FIRMA&VEREIN: `php artisan fundus:import firmaverein export.xlsx` liest den Export (XLSX, ODS oder CSV), bereinigt ihn (Mannheimer Quadrate, Hausnummer-Zusätze, Postleitzahlen als Zahl, Beträge als Text, mehrere Werte je Zelle, Firmen, abweichende Kontoinhaber, Ehemalige) und legt Mitglieder mit ihrer alten Nummer, Bankverbindungen, Mandate (Referenz unverändert) und Beitragsvereinbarungen an. Der Probelauf rollt alles zurück und liefert einen Prüfbericht mit Prüfliste (CSV); Unklares wird gemeldet, nicht geraten.
- Neu: Mandate aus dem Altsystem: Mit `--letzter-lauf` (Datum des letzten Lastschriftlaufs) gelten Mandate, die vorher unterschrieben waren, als bereits genutzt (Folgelastschrift), alle anderen als Erstlastschrift.
- Neu: Beendigungsgrund „unbekannt (Übernahme)“ für Austritte aus dem Altsystem ohne Kündigung.

### Datenmodell verschlanken: einmalige Abschlüsse als Spalten, Veranstaltung ohne Zustand (E-37)

- Geändert: Datenmodell verschlankt (E-37): Neun 1:1-Folgetabellen (Aufhebung von Zahlung und Guthaben,
  Storno des Beitragslaufs, Ausschluss einer Lastschriftposition, Entscheidung über Ausbuchung und
  Auszahlung, Schluss einer Abstimmung, Prüfung des Verwendungsnachweises, Löschung einer
  Bankverbindung) sind jetzt einmal setzbare Spalten der Haupttabelle. Die Datenbank erlaubt sie genau
  einmal und schützt alles andere wie bisher. Vorhandene Daten werden übernommen.
- Geändert: Veranstaltungen und Helferdienste ohne eigene Zustandstabelle: Änderungen stehen direkt am Eintrag,
  der Verlauf einer Veranstaltung kommt aus dem Änderungsprotokoll. Ein gestrichener Dienst ist
  gekennzeichnet statt beendet.

### Abhängigkeiten verschlankt: tinker nach dev, ungenutzte npm-Pakete raus

- Geändert: Abhängigkeiten verschlankt: `laravel/tinker` (mit `psy/psysh` und `nikic/php-parser`) liegt nur noch in `require-dev` und fehlt damit im Produktions-Image. Der Vereinsname wird in der Einrichtung per Oberfläche gesetzt (`docs/technik/installation.md`).
- Entfernt: npm: ungenutzte Pakete `concurrently` und `@laravel/multiplex` gestrichen (143 → 82 Pakete im Lockfile).

### Stapel aufteilen: Scan-PDFs mit mehreren Anträgen per QR-Code in Teildokumente teilen

- Neu: Post & Dokumente › Dokumente: „Stapel aufteilen“ für Scan-PDFs mit mehreren Schriftstücken (Mitgliedsanträge kommen oft so). Fundus liest je Seite den QR-Code (`FV1|ART|BEZUG|FORMULAR|n/m`), erkennt Trennblätter und leere Rückseiten und schlägt vor, wo ein neues Dokument beginnt. Die Prüfung zeigt jede Seite mit Vorschaubild; per Knopf lässt sich „hier beginnt ein neues Dokument“ und „Seite weglassen“ ändern. Erst „Aufteilen“ legt die Teildokumente an (je eine eigene PDF mit unveränderten Seiten, Art je Teil bestätigt); der Stapel bleibt erhalten.
- Neu: Neue Vereinsparameter: Trennblätter entfernen, leere Seiten entfernen, Verhalten bei Seiten ohne Kennung.
- Neu: Dokumentart hat eine QR-Kennung (z. B. EINTRITT); fremde QR-Codes (Zahlungscodes u. a.) teilen nie.
- Geändert: Das Image braucht `poppler-utils` (PDF-Seiten als Bild und als Auszug).

### Satzungsregeln: geborene MV-Stimmberechtigte, Austritt löscht Verzeichnisdaten sofort

- Neu: Vereinsparameter „Löschung der Verzeichnisdaten beim Austritt“ („nach Frist“ oder „mit Austritt“, Satzung des Beispielvereins): Bei „mit Austritt“ steht ein ehemaliges Mitglied am Tag des wirksamen Austritts auf der Löschliste (Verwaltung › Löschliste) und wird mit der Bestätigung anonymisiert, sofern kein Sperrgrund (z. B. offene Forderung) besteht. Beiträge, Buchungen und Lastschriftläufe bleiben für ihre steuerlichen Fristen erhalten.
- Neu: Vorstand & Anträge › Stimmrecht der MV: Funktionen mit Stimmrecht ohne Mitgliedschaft (beim Beispielverein Schulleitung und Stellvertretung, Satzung § 12 Abs. 2) mit „gilt ab“ pflegen. Die Stimmberechtigten einer Versammlung ergeben sich aus stimmberechtigten Mitgliedern und diesen Funktionen, jede Person genau einmal (Regel I71).

### Satzungsregeln: Mindestalter, Mehrheit „alle Mitglieder“, Schalter Ehrenamtspauschale

- Neu: Vereinsparameter „Mindestalter für die Mitgliedschaft“ (Vorgabe 0 = keines, Beispielverein 18, Satzung § 5 Abs. 1): Aufnahme, Annahme eines Antrags und Vorverlegen des Eintritts prüfen das Alter am Eintrittsdatum (Regel I70). Fehlt das Geburtsdatum, wird nicht aufgenommen; der Import nimmt Altmitglieder unverändert auf.
- Neu: Neue Mehrheitsregel „alle Mitglieder“ für Abstimmungen und Gremien: Jede stimmberechtigte Person muss mit Ja stimmen, eine fehlende Stimme oder Enthaltung zählt wie Nein (Umlauf im Vorstand, Satzung § 10, Fachkonzept 12.3).
- Neu: Funktionsschalter „Ehrenamtspauschale zahlen“ (Vorgabe aus, Fachkonzept 10.13): Der Beispielverein zahlt keine Pauschalen; der Schalter hält die Funktion für den späteren Auslagenantrag konfigurierbar.

### Navigation nach Arbeitsabläufen: Beiträge & Lastschrift, Kassenbuch

- Geändert: Navigation nach Arbeitsabläufen: neuer Bereich „Beiträge & Lastschrift“ (Vereinbarungen & Mandate, Beitragslauf, Lastschrift, Zahlungseingänge, Mahnungen, Beitrag geändert, Beitragssätze). „Finanzen“ heißt „Kassenbuch“ (Reiter „Geschäftsjahre“ heißt „Abschluss“, Einstellungen rechts). „Mitglieder“ enthält nur noch Bestand und Stammdaten. Alte Adressen leiten weiter.
- Geändert: Kassenbuch › Kontoumsätze: bei gebuchten Eingängen führt „Beitrag zuordnen“ direkt in den Zuordnungsdialog unter Beiträge & Lastschrift; der Tag eines Zahlungseingangs verlinkt zum Kontoumsatz.
- Geändert: Startseite: „Zu erledigen“ ist nach Bereichen gruppiert.
- Behoben: Beitragslauf: Die Schrittleiste war nicht lesbar, weil der aktive Schritt weiße Schrift auf hellem Grund hatte.

### Beitragsvereinbarungen in der Partneransicht anzeigen

- Neu: Partneransicht › Reiter „Beiträge & Bank“: neuer Abschnitt „Beitragsvereinbarungen“ mit Betrag,
  Rhythmus, Zahlweise, abweichendem Zahler und Mandat samt Verlauf. „Ändern ab …“ und „Vereinbaren“
  öffnen direkt den Dialog in Mitglieder › Beiträge (ohne Recht ausgegraut). Fehlt bei einer laufenden
  Mitgliedschaft die Vereinbarung, steht „keine Vereinbarung“ im Kurzüberblick. Beim abweichenden
  Zahler steht, für wen er zahlt.
- Neu: Mitglieder › Beiträge: Filter „Mitgliedschaft“ in der Adresse (für die Links aus der Partneransicht).

### Partneransicht mit Kurzüberblick und Reitern, Mitglieder-Reiter nach Arbeitsablauf

- Geändert: Mitglieder › Partner-Ansicht neu gegliedert: oben ein Kurzüberblick (Anschrift, E-Mail, Telefon,
  Mitgliedsstatus, offener Saldo, SEPA-Mandat am Stichtag), darunter die Reiter Stammdaten,
  Mitgliedschaft, Beiträge & Bank, Kommunikation und Dokumente. Verläufe zeigen zunächst nur den
  gültigen und geplanten Wert, frühere Einträge mit „Verlauf zeigen“. Die Knöpfe „… hinzufügen“
  stehen jetzt im Kopf des jeweiligen Abschnitts statt oben in der Seite.
- Geändert: Mitglieder: Reiter nach Arbeitsablauf sortiert (Bestand, Beiträge, Prüflisten, Einstellungen).

### Beitragslauf als Assistent mit Prüfpunkten und Beheben-Links

- Neu: Beitragslauf › Prüfpunkte: Hat der Zahler genau ein passendes aktives Beitragsmandat, lässt es sich
  mit einem Klick ab Beginn des Beitragsjahres in die Beitragsvereinbarung übernehmen.
- Geändert: Mitglieder › Beitragslauf ist jetzt ein Assistent in vier Schritten: Grundlagen, Prüfpunkte,
  Soll-Liste, Ausführen. Jeder Problemfall hat einen direkten Link zum passenden Dialog; ausführen
  mit offenen Problemfällen geht nur mit Begründung.
- Geändert: Problemfall „Lastschrift ohne Mandat“ sagt jetzt, dass in der Beitragsvereinbarung kein Mandat
  eingetragen ist.
- Geändert: Verwaltung: Die Brotkrumen über dem Seitentitel sind entfallen; der Bereich steht schon in den Reitern.

### Briefstapel mit Typst, Brief-Vorschau und Platzhalter-Legende

- Neu: Post & Dokumente › Briefstapel: Alle Briefe einer Aussendung (oder alle offenen Einzelbriefe)
  als eine druckfertige PDF/A-Datei nach DIN 5008 Form B, nach PLZ sortiert, vorne eine Liste zum
  Abhaken mit Name, Anschrift und Seite. Danach „gedruckt“ und „zur Post gegeben“ (mit Porto).
- Neu: Briefe halten bei der Freigabe Anschriftfeld, Datum, Betreff und Text als Momentaufnahme fest.
- Neu: Vereinsparameter „Anschrift des Vereins“ (Rücksendeangabe) und „Ort in der Datumszeile“.
- Neu: Typst (fest gepinnt) im Image und im Devcontainer.
- Neu: Vorlagen: Legende der Platzhalter mit Erklärung und Beispielwert neben dem Text beim Anlegen
  und bei jeder neuen Fassung. Brief-Vorlagen zeigen ihre Vorschau als PDF mit Beispielwerten.
- Neu: Aussendungen: Vorschau für einen echten Empfänger, als E-Mail im Rahmen oder als Brief-PDF;
  nach der Freigabe genau so, wie die Nachricht festgehalten wurde.

### Ausbuchung uneinbringlicher Forderungen (Fachkonzept 7.10)

- Neu: Mitglieder › Mahnungen: Nach der letzten Mahnstufe (oder mit Vorstandsbeschluss) lassen sich uneinbringliche Forderungen ausbuchen; ohne Beschluss gibt eine zweite Person frei (neues Recht „Ausbuchung freigeben“, Arbeitsliste „Ausbuchungen freizugeben“) oder die Ausbuchung trägt „ohne Zweitfreigabe“ (Fachkonzept 7.10).
- Neu: Mitgliedskonto: zeigt ausgebuchte Beträge; sie zählen nicht im Saldo.

### Rückwirkende Änderungen vor dem Beginn eines Eintrags ermöglichen, „Eintritt ändern“

- Neu: Mitglieder › Partneransicht: Schritt „Eintritt ändern“ verlegt ein falsch erfasstes Eintrittsdatum nach
  vorne oder hinten (Korrektur mit Pflichtbegründung). Mitgliedsart und ein vorausgehender Aufnahmeantrag
  passen sich an.
- Behoben: Rückwirkende Änderungen vor dem bisherigen Beginn eines Eintrags (Name, Anschrift, E-Mail, Telefon,
  Bankverbindung, Beitragsvereinbarung und alle Stammdaten nach „Anker + Zustand“) scheiterten mit
  „gilt am … nicht“. Jetzt beginnt der Eintrag früher; bleiben die Werte gleich, wird der bisherige
  Zeitraum einfach verlängert, ohne Nachfrage. Der alte Zeitraum steht im Änderungsprotokoll.

### Inventar: Verzeichnis zum Stichtag drucken und Funktionsschalter

- Neu: Vereinsleben › Inventar › „Verzeichnis drucken“: Inventarverzeichnis zum Stichtag mit Bestand, Standort, Verbleib
  und Anschaffungswert, dazu die Abgänge des Jahres mit Begründung und Beschluss; Summen für die
  Vermögensübersicht (Fachkonzept 10.15).
- Neu: Funktionsschalter „Inventar“ (Vereinsparameter `inventar.aktiv`, Vorgabe an): Ausgeschaltet verschwinden
  Inventar, Anschaffungen, Bestandsbestätigung und ihre Arbeitslisten; Erfasstes bleibt erhalten.

### Mitgliederportal: Meine Angaben mit freien Merkmalen

- Neu: Mitgliederportal › Meine Angaben: freie Merkmale, die der Verein im Portal freigegeben hat, selbst pflegen
  („Gilt ab“ frühestens heute).

### Mahnwesen: Mahnstufen, Mahnungen, Mahnsperre (Fachkonzept 7.7)

- Neu: Mitglieder › Mahnungen: zeigt je Schuldner, was nach den Mahnstufen fällig ist (Vorgabe: Zahlungserinnerung und 1. Mahnung nach je 14 Tagen), erzeugt die Mahnungen als E-Mail oder Brief über die Vorlagen oder vermerkt sie ohne Nachricht, setzt und beendet Mahnsperren und zeigt nach der letzten Stufe die Vorlage an den Vorstand (Fachkonzept 7.7). Dazu die Arbeitslisten „Mahnungen fällig“ und „Beitragsrückstand: Vorlage an den Vorstand“.
- Neu: Vorlagen für den Zweck „Mahnung“ kennen die Platzhalter `mahnstufe`, `betrag` und `forderungen`.

### Mitgliederportal: Zugang mit Selbstregistrierung und Anmeldelink

- Neu: Mitgliederportal unter /portal (einschaltbar mit dem Vereinsparameter „Mitgliederportal“): selbst registrieren mit der
  beim Verein hinterlegten E-Mail-Adresse, anmelden mit Kennwort oder mit einem Anmeldelink per E-Mail (E-36).

### Freie Merkmale im Portal: Dienst und Prüfung in der Datenbank

- Neu: Grundlage für das Mitgliederportal: Mitglieder können freigegebene freie Merkmale selbst pflegen (Dienst und
  Prüfung in der Datenbank; die Portalseite folgt).

### Rückwirkende Beitragsänderungen klären (Fachkonzept 7.6)

- Neu: Mitglieder › Beitrag geändert: Weicht der Beitrag eines schon erhobenen Jahres nach einer rückwirkenden Änderung (Befreiung, Eintritt, Vereinbarung) vom erhobenen Betrag ab, entscheidet die Kasse je Mitglied Nachforderung, Erstattung oder Verzicht mit Begründung (Fachkonzept 7.6). Auch als Arbeitsliste „Beitrag rückwirkend geändert“.
- Geändert: Eine Gutschrift ist höchstens so hoch wie der noch offene Betrag der Forderung; ein Beitragslauf mit bezahlten Forderungen lässt sich nicht mehr als Ganzes stornieren.

### Bankdaten nach Frist löschen (Fachkonzept 17.4)

- Neu: Verwaltung › Löschliste: „Bankdaten nach Frist löschen“ überschreibt IBAN, BIC und Kontoinhaber von Bankverbindungen, deren SEPA-Mandate alle widerrufen oder verfallen sind und deren letzte Lastschrift mehr als 14 Monate zurückliegt, und schwärzt sie im Änderungsprotokoll (Fachkonzept 17.4).
- Neu: Anonymisieren löscht die Bankverbindungen der Person mit; ein Mandat, dessen Frist noch läuft, sperrt die Anonymisierung.

### Dokumentarten und Belegarten in der Oberfläche pflegen

- Neu: Post und Dokumente › Dokumentarten: Dokumentarten anlegen, umbenennen, Sichtrecht, Aufbewahrung (nur länger)
  und externe Ablage ändern, abschalten (Recht „Vereinsparameter ändern“).
- Neu: Finanzen › Belegarten: Belegarten anlegen, umbenennen, Dokumentart wählen, abschalten (Recht „Kassenbuch buchen“).

### Buchungskategorien und Aufteilungsschlüssel in der Oberfläche pflegen

- Neu: Finanzen › Kategorien und Finanzen › Aufteilungsschlüssel: Buchungskategorien und Aufteilungsschlüssel
  mit „gilt ab“ anlegen, ändern und beenden (Recht „Kassenbuch buchen“, sehen mit „Finanzen in Summen sehen“).

### E-Mail-Versand in Wellen mit Zustellereignissen

- Neu: E-Mail-Versand in Wellen: Freigegebene Aussendungen und Einzelnachrichten gehen über die
  Warteschlange hinaus, je Welle so viele wie eingestellt, mit Pause dazwischen und mehreren
  Versuchen bei Fehlern. Jeder Versuch wird festgehalten; die Aussendungsliste zeigt
  „E-Mail: 950 versendet, 2 fehlgeschlagen, 5 offen“. Aussendungen mit späterem Versandtag warten.
- Neu: Vereinsparameter für Wellengröße, Pause und Versuche; Befehl `fundus:nachrichten-versenden`.
- Neu: Gespeichert wird die E-Mail jetzt vollständig mit Rahmen, so wie sie hinausgeht.

### Vorabankündigungen über Vorlagen erzeugen (8.3)

- Neu: Finanzen › Lastschrift: „Vorabankündigungen erzeugen“ legt für jeden offenen Zahler die Nachricht aus der gewählten E-Mail- bzw. Brief-Vorlage an (Kanal laut Kanalwahl) und vermerkt die Ankündigung. Nicht erreichbare Zahler bleiben mit Grund offen (Fachkonzept 8.3).

### Dokumente und Merkmalswerte nach Ablauf der Frist löschen (17.4, 11.7)

- Neu: Verwaltung › Löschliste Dokumente (Fachkonzept 17.4, 11.7): Dokumente nach Ablauf der Frist ihrer Dokumentart, mit „jetzt löschbar“ oder „gesperrt, weil …“ (verknüpft mit Beleg, Kontoauszug, Mandat oder Inventar; Mitgliedsunterlage einer Person, deren Frist noch läuft). „Löschen …“ entfernt Datei, Versionen und Bezüge und schwärzt das Änderungsprotokoll; ein Nachweis ohne Titel bleibt.
- Neu: Verwaltung › Löschliste: „Abgelaufene Merkmalswerte löschen“ löscht beendete Werte freier Merkmale nach der Aufbewahrungsklasse ihrer Definition.

### SEPA-Mandat verfällt nach 36 Monaten ohne Lastschrift (8.2)

- Neu: SEPA-Mandate verfallen nach 36 Monaten ohne Lastschrift (Fachkonzept 8.2): Der Beitragslauf meldet eine Forderung als Problemfall, wenn das Mandat bis zur Fälligkeit verfällt; der Lastschriftlauf setzt verfallene Mandate beim Erstellen auf „verfallen“ und nimmt sie nicht mehr in den Einzug.

### ER-Diagramme der Datenbank aus dem Schema erzeugen

- Neu: Doku: ER-Diagramme der Datenbank (`docs/technik/datenmodell-diagramme.md`), je Abschnitt
  des Datenwörterbuchs ein Diagramm plus Übersicht; erzeugt mit `php scripts/er-diagramme.php`
  aus dem migrierten Schema, die CI prüft, dass sie aktuell sind.

### Einzelnachrichten für andere Bereiche und Kommunikationsverlauf

- Neu: Einzelnachrichten für andere Bereiche (z. B. Vorabankündigung, später Mahnung und
  Kündigungsbestätigung): Kanalwahl, Text aus der Vorlage mit den Werten des Zwecks und eine
  unveränderliche Nachricht im Kommunikationsverlauf der Person. Die Vorabankündigung kann auf
  ihre Nachricht verweisen.

### Aussendungen: Empfängerauswahl, Vorschau nach Kanal, Nachricht als Momentaufnahme

- Neu: Post & Dokumente › Aussendungen: Rundmail oder Serienbrief an eine Gruppe oder an einen
  gespeicherten Filter vorbereiten. Auswahl (Klartext, Stichtag, Empfängerzahl) und Kanal je
  Empfänger werden festgehalten; die Vorschau zeigt die Aufteilung „2 Empfänger: 1 E-Mail, 1 Brief“
  und je Person Ziel und Begründung. Freigeben erzeugt je Empfänger eine unveränderliche Nachricht
  (Adresse, Betreff, fertiger Text); Verwerfen braucht einen Grund. Versendet wird noch nicht.

### Kommunikation: Vorlagen mit Fassungen und Platzhaltern

- Neu: Post & Dokumente › Vorlagen: Texte für E-Mails und Briefe je Zweck und Kanal, in Markdown mit
  Platzhaltern wie {{briefanrede}}, {{name}}, {{mitgliedsnummer}}. Jede Änderung ist eine neue
  Fassung ab einem Datum; frühere bleiben erhalten. Unbekannte Platzhalter werden abgelehnt.
  Vorschau der E-Mail im festen Rahmen mit Beispielwerten.
- Neu: Vereinsparameter „Anrede in Briefen und E-Mails“ (förmlich oder persönlich).

### Vorabankündigung: Bedarf je Lauf und Dauerankündigung (8.3)

- Neu: Finanzen › Lastschrift: Stand der Vorabankündigung je Lauf (angekündigt, durch Dauerankündigung abgedeckt, offen, rechtzeitig bis) mit Hinweis, wenn der Vorlauf nicht mehr einzuhalten ist (Fachkonzept 8.3). Fundus erkennt, welche Zahler neu angekündigt werden müssen (erste Ankündigung, Betrag, Termin oder Bankverbindung geändert).
- Neu: Vereinsparameter „Vorlauf der Vorabankündigung“ (Vorgabe 14 Tage) und „Dauer-Vorabankündigung“ (Vorgabe ja). Startseite: Arbeitsliste „Vorabankündigungen offen“.
- Neu: Der Versand der Ankündigungen folgt mit Vorlagen und Versand des Kommunikationsbereichs.

### Anonymisieren aus der Löschliste, Schwärzen im Änderungsprotokoll (17.4, E-35)

- Neu: Verwaltung › Löschliste: „Anonymisieren …“ für Personen, die jetzt löschbar sind (Fachkonzept 17.4). Name, Geburtsdatum, Anschriften, E-Mail-Adressen, Telefonnummern, freie Merkmale, Einwilligungen und Kommunikationsvorgaben werden über alle Zeitstände gelöscht, die zugehörigen Einträge im Änderungsprotokoll geschwärzt. Mitgliedschaften, Beiträge und Buchungen bleiben ohne Namen stehen.
- Neu: Änderungsprotokoll: Schwärzen mit erhaltener Prüfkette (E-35), nur über eine Datenbankfunktion mit protokolliertem Nachweis; die Kettenprüfung erkennt jede andere Änderung weiterhin.

### Kommunikation in der Partneransicht und Bericht „Wer bekommt Briefe und warum?“ (11.4)

- Neu: Partneransicht › Kommunikation (Fachkonzept 11.2, 11.4): für jeden Zweck der Kanal am Stichtag mit Ziel und Begründung (im Tooltip), Kommunikationsvorgaben setzen und aufheben, Einwilligungen erfassen, bestätigen (Double-Opt-in) und widerrufen.
- Neu: Post und Dokumente › Briefempfänger: Bericht „Wer bekommt Briefe und warum?“ je Zweck, mit „zu klären“, wenn eine E-Mail fehlt oder unzustellbar ist.

### Guthaben aus Überzahlung vermerken und verrechnen

- Neu: Finanzen › Zahlungseingänge: den Rest eines überzahlten Eingangs als Guthaben des Zahlers vermerken (Fachkonzept 7.10). Fundus schlägt vor, das Guthaben mit der nächsten offenen Forderung desselben Mitglieds zu verrechnen; die Kasse bestätigt. Ein falsches Guthaben oder eine falsche Verrechnung wird mit Grund aufgehoben.
- Neu: Mitgliedskonto zeigt ein vorhandenes Guthaben. Startseite: Arbeitsliste „Guthaben verrechnen“.

### Mehrheit und Beschlussfähigkeit je Gremium

- Neu: Gremien & Ämter › Gremium ändern ab …: eigene Mehrheit und Beschlussfähigkeit je Gremium
  (z. B. Geschäftsordnung des Vorstands). Leer gilt der Vereinsparameter; Abstimmungen übernehmen
  die Regeln vom Tag ihrer Eröffnung. Die Liste zeigt abweichende Regeln beim Gremium.

### Kommunikation: Zwecke, Einwilligungen, Vorgaben und Kanalwahl (5.6, 11.2, 11.4)

- Neu: Kommunikation, erster Teil (Fachkonzept 5.6, 11.2, 11.4): Kataloge der Kommunikations- und Einwilligungszwecke, Einwilligungen je Person mit Double-Opt-in und Widerruf, Kommunikationsvorgaben je Person („immer Brief“, „Rechnungen per Brief an die Rechnungsanschrift“), beide zeitabhängig.
- Neu: Kanalwahl: Fundus ermittelt für jede Person, jeden Zweck und jeden Versandtag, ob eine Nachricht per E-Mail, Brief oder Portal geht, an welche Adresse und warum. Ohne zustellbare E-Mail fällt sie auf Brief zurück und wird zur Klärung markiert; ohne nötige Einwilligung und bei Verstorbenen wird nicht versendet. Oberfläche und Versand folgen.

### Rücklastschriften aus dem Kontoauszug erkennen

- Neu: Kontoauszug (camt.053): Fundus liest je Umsatz die Ende-zu-Ende-Referenz und bei Rückgaben den Rückgabegrund der Bank mit.
- Neu: Finanzen › Lastschrift: „Rückläufer aus dem Kontoauszug“ erkennt Rücklastschriften der eigenen Lastschriften an der Referenz und übernimmt sie auf Bestätigung mit Grund, Tag, Rückbuchung und Mandatssperre (Fachkonzept 8.4). Startseite: Arbeitsliste „Rückläufer im Kontoauszug“.

### Auszahlung und Verwendungsnachweis für bewilligte Anträge

- Neu: Antragsakte › Auszahlung erfassen: nach der Zusage, auch in Raten, höchstens der bewilligte Betrag.
  Eine zweite Person mit „Auslagen freigeben“ gibt frei oder lehnt mit Grund ab; abschaltbar je
  Vereinsparameter, für Kleinförderungen getrennt. Startseite: „Auszahlungen freizugeben“.
- Neu: Neue Antragsstatus: ausgezahlt (Raten offen), Verwendungsnachweis offen, geprüft, abgeschlossen.
  Mit der letzten Rate ist der Beschluss erledigt.
- Neu: Verwendungsnachweis erfassen und prüfen (in Ordnung oder Rückforderung mit Betrag). Startseite:
  „Verwendungsnachweise überfällig“.
- Neu: Antragsliste: Ansichten „Auszahlung freizugeben“ und „Verwendungsnachweis überfällig“; die
  Fördermittel-Zeile zeigt auch das im Jahr Ausgezahlte.

### Löschliste mit Hinderungsgründen (Fachkonzept 17.4, I68)

- Neu: Verwaltung › Löschliste (Fachkonzept 17.4): Personen, deren Aufbewahrungsfrist abgelaufen ist, also ehemalige Mitglieder und abgelehnte Aufnahmeanträge. Je Person steht „jetzt löschbar“ oder „gesperrt, weil …“: offene Forderung oder Guthaben, zahlt oder gibt das Mandat für ein anderes aktives Mitglied, hat ein Amt oder ein Benutzerkonto. Entfällt der Grund, wird die Person wieder löschbar. Gelöscht wird noch nichts.
- Neu: Neue Aufbewahrungsklasse „Nicht angenommene Aufnahmeanträge“ (6 Monate ab Ablehnung).

### Prüfliste nach Austritt: Vereinbarung oder Mandat läuft weiter

- Neu: Mitglieder › Nach Austritt: beendete Mitgliedschaften, deren Beitragsvereinbarung oder Beitragsmandat weiterläuft (Fachkonzept 7.4, Prüfliste umgekehrt). Vereinbarung ab dem Austritt beenden oder Mandat mit Grund widerrufen; ein Familienmandat bleibt, solange es noch gebraucht wird.
- Neu: Startseite: Arbeitsliste „Nach Austritt noch aktiv“.

### Ämter nur für Mitglieder, jedes Konto mit Person

- Geändert: Ein Amt in einem Gremium (Vorstand, Kassenprüfung, Beirat …) hat nur, wer am ersten Tag aktives
  Mitglied ist; die Datenbank prüft das. Endet die Mitgliedschaft später, meldet die Startseite
  „Amtsträger ohne Mitgliedschaft“.
- Geändert: Jedes Konto gehört zu einer Person, auch das des Administrators. Beim Anlegen wählt man die Person
  oder Fundus legt sie aus Name und E-Mail an; die Ersteinrichtung legt die Personen für Administrator
  und Vorsitz an. Konten ohne Person meldet die Startseite der Benutzerverwaltung.

### Freie Merkmale an der Mitgliedschaft (Fachkonzept 5.4.1)

- Neu: Freie Merkmale (Fachkonzept 5.4.1) können jetzt auch „für Mitgliedschaften“ gelten, zum Beispiel „Beitritt über“. Der Wert steht in der Partneransicht unter der jeweiligen Mitgliedschaft und wird dort gesetzt oder beendet. Nach einem Wiedereintritt hat jede Mitgliedschaft ihren eigenen Wert. Der Merkmal-Filter der Mitgliederliste berücksichtigt sie.

### Änderungsmarkierung nur noch dezent blau, dazu Favicon

- Neu: Favicon: weißes „F“ auf Teal (SVG, .ico und Symbol für den Startbildschirm).
- Geändert: Dialoge: Geänderte Felder sind jetzt dezent blau statt gelb markiert. Felder, die die
  Adressprüfung aus einem Vorschlag füllt, sehen genauso aus (nur noch eine Farbe).

### Lastschriftlauf nach der Widerspruchsfrist abschließen

- Neu: Finanzen › Lastschrift: einen gutgeschriebenen Lauf nach der Widerspruchsfrist von acht Wochen abschließen, mit Bericht (eingereicht, gutgeschrieben, zurückgekommen, verblieben, noch zu klären) (Fachkonzept 8.3 Schritt 9, 8.5).
- Neu: Startseite: Arbeitsliste „Lastschriftläufe abschließen“.
- Neu: Mitgliedskonto: Lastschriftzahlungen stehen bis zum Ende der Widerspruchsfrist als „vorläufig bis …“.

### Partnermaske: „Mitglied ab sofort“

- Neu: Person oder Organisation anlegen: Haken „Mitglied ab sofort“ mit Auswahl der Mitgliedsart. Fundus legt den Partner und die Mitgliedschaft in einem Vorgang an, aktiv ab heute (oder ab „Bekannt ab“, wenn das später liegt). Gibt es nur eine passende Mitgliedsart, ist sie vorausgewählt. Scheitert die Aufnahme, wird auch der Partner nicht angelegt.
- Neu: „Neues Mitglied“ in der Mitgliederliste öffnet „Person anlegen“ mit gesetztem Haken, statt danach einen zweiten Dialog zu öffnen.

### Anträge: Abstimmung des Vorstands aus der Antragsakte (Fachkonzept 13.6)

- Neu: Antragsakte: „Abstimmung eröffnen“ für einen Antrag in Beratung, in der Sitzung oder im Umlauf, mit
  dem zu bewilligenden Betrag (Vorgabe: der beantragte). Der Antrag geht auf „in Abstimmung“, die Akte
  zeigt den Stand und wer noch nicht abgestimmt hat.
- Neu: Ist der Antragsteller selbst stimmberechtigt, ist er automatisch ausgeschlossen (§ 34 BGB).
- Neu: Beim Schließen trägt Fundus die Entscheidung ein: angenommen = bewilligt (bei geringerem Betrag
  teilbewilligt), nicht beschlussfähig = vertagt, sonst abgelehnt, jeweils mit Beschluss.

### SBOM versioniert im Repository ablegen

- Neu: Software-Stückliste (SBOM) liegt jetzt versioniert im Repository unter
  `docs/sbom/fundus-sbom.cdx.json` (CycloneDX 1.6), erzeugt mit `composer sbom`.
  Die CI prüft, dass sie zu `composer.lock` und `package-lock.json` passt.

### Dialoge: geänderte Felder gelb hinterlegen

- Neu: Dialoge: Felder, die man beim Bearbeiten geändert hat, sind gelb hinterlegt und tragen einen
  Punkt vor der Beschriftung (hell und dunkel). Wer den alten Wert wiederherstellt, verliert die
  Markierung. Gilt zentral für alle Dialoge (App\Filament\Aenderungsmarkierung).

### Adresssuche: Vorschläge direkt beim Tippen, übernommene Felder markiert

- Geändert: Partnerformular › Anschrift: Die Adresssuche zeigt Vorschläge direkt beim Tippen unter dem Feld
  (nach kurzer Pause statt nach einer Sekunde, ohne den Dialog neu aufzubauen). Pfeiltasten und
  Enter wählen aus. Die gewählte Anschrift bleibt im Suchfeld stehen.
- Geändert: Felder, die ein Vorschlag gefüllt hat, sind blau markiert, bis man sie selbst ändert.
  Stammt die Anschrift aus einem Vorschlag, entfällt die zweite Prüfung der Schreibweise.

### Adressdienst: Neustart überall mit up -d --force-recreate

### Vorstand: Abstimmungen mit eigener Stimmabgabe (Fachkonzept 12.3)

- Neu: Vorstand & Anträge › Abstimmungen: Abstimmung in einem Gremium eröffnen (Sitzung oder Umlauf, mit
  Wortlaut und Frist). Stimmberechtigt ist, wer am Eröffnungstag ein Amt mit Stimmrecht hat.
- Neu: Jede Person stimmt selbst mit ihrem Konto ab (Ja, Nein, Enthaltung) und kann bis zum Schluss
  ändern. Befangenheit erklären oder Ausschluss nach § 34 BGB vermerken; Befangene stimmen nicht mit.
- Neu: Ergebnis nach Mehrheit, Beschlussfähigkeit und Umlaufregel (Vereinsparameter, bei Eröffnung
  festgehalten). Beim Schließen legt Fundus für einen angenommenen Antrag den Beschluss an.
- Neu: Startseite: „Abstimmungen offen“ für alle, die noch nicht abgestimmt haben.
- Neu: Verwaltung › Benutzer: Konto einer Person zuordnen (Voraussetzung für die eigene Stimmabgabe).

### Zahlungseingänge (Überweisung, bar) offenen Forderungen zuordnen

- Neu: Finanzen › Zahlungseingänge: gebuchte Überweisungen und Bareinzahlungen offenen Forderungen zuordnen (Fachkonzept 7.5). Fundus schlägt Forderungen nach Mitgliedsnummer im Verwendungszweck, IBAN, Name und Betrag vor; Teilzahlungen gehen, eine falsche Zuordnung wird mit Grund aufgehoben.
- Neu: Startseite: Arbeitsliste „Zahlungseingänge zuordnen“ mit den Eingängen der letzten 90 Tage, zu denen es einen Vorschlag gibt.

### Gruppen in der Partneransicht (Fachkonzept 5.4.1)

- Neu: Partneransicht (Fachkonzept 5.4.1): neuer Abschnitt „Gruppen“ mit den Gruppen am Stichtag. Manuelle Gruppen zeigen Rolle und seit wann; regelbasierte stehen da, wenn ihre Regel an dem Tag zutrifft. Aufnehmen in eine manuelle Gruppe und austragen gehen direkt dort (Recht „Mitglied anlegen und ändern“).

### Freie Merkmale im Mitgliederfilter (Fachkonzept 6.4, 5.4.1)

- Neu: Mitglieder › Mitglieder (Fachkonzept 6.4): Filter nach einem freien Merkmal, mit einem bestimmten Wert oder „irgendein Wert gesetzt“. Angeboten werden nur Merkmale, die die Person sehen darf.
- Neu: Vereinsweite gespeicherte Filter und regelbasierte Gruppen nutzen nur Merkmale, die alle mit der Mitgliederliste sehen. Persönliche Filter dürfen jedes Merkmal nutzen, das die Person sieht.

### Rücklastschriften erfassen und klären (Fachkonzept 8.4)

- Neu: Finanzen › Lastschrift: Rücklastschrift an der Position eines gutgeschriebenen Laufs erfassen, mit Rückgabegrund der Bank, Tag und Rückbuchung (Fachkonzept 8.4). Die Zahlung wird aufgehoben, die Forderung ist wieder offen; je nach Grund schlägt Fundus vor, das Mandat zu sperren.
- Neu: Startseite: Arbeitsliste „Rücklastschriften klären“ mit allen zurückgekommenen, noch offenen Forderungen.

### Anträge: Förderstufen, Kleinförderung und Fördervolumen (Fachkonzept 13.8, 13.9)

- Neu: Vorstand & Anträge › Förderstufen: frei definierbare Liste mit „gilt ab“. Je Stufe Obergrenze,
  ob eine Person allein entscheiden darf, Höchstzahl je Antragsteller und Jahr und Frist für den
  Verwendungsnachweis. Vorgabe ist der Vorschlag der Förderrichtlinie (Klein- bis 300 €, Regel- bis
  2.000 €, Großförderung). Ändern mit „Vereinsparameter ändern“, Grundlage ist Pflicht.
- Neu: Beim Entscheiden ordnet Fundus die Bewilligung einer Stufe zu, in der Fassung vom Eingangstag.
- Neu: Kleinförderung als Einzelentscheidung: Wer das Recht „Kleinförderung entscheiden“ hat, kann einen
  Antrag in einer dafür freigegebenen Stufe sofort bewilligen oder ablehnen, auch ohne Beratung.
  Auch dabei entsteht ein Beschluss in der Entscheidungsdatenbank.
- Neu: Stückelungsschutz: Über die Höchstzahl der Stufe hinaus entscheidet der Vorstand.
- Neu: Fördervolumen je Jahr (Vereinsparameter, ohne Vorgabe): Bewilligungen darüber hinaus lehnt Fundus ab.
  Die Antragsliste zeigt Volumen, bewilligt und verfügbar, der Entscheidungsdialog ebenso.

### Persönliche gespeicherte Filter (Fachkonzept 6.4)

- Neu: Gespeicherte Filter (Fachkonzept 6.4) gibt es jetzt auch persönlich: Jede Person kann den aktuellen Filter der Mitgliederliste für sich speichern, ohne weiteres Recht. Persönliche Filter sieht nur, wer sie gespeichert hat; in der Auswahl stehen sie mit „(persönlich)“.
- Neu: Vereinsweite Filter speichert, wer „Freie Merkmale und Gruppen definieren“ darf, mit dem Schalter „Für alle im Verein“. Regelbasierte Gruppen rechnen nur mit vereinsweiten Filtern.

### Lastschriftlauf: Sammelgutschrift zuordnen, Zahlungen (Fachkonzept 8.3, 7.5)

- Neu: Finanzen › Lastschrift: „Sammelgutschrift zuordnen“ für eingereichte Läufe (Fachkonzept 8.3 Schritt 7, I47). Zur Wahl stehen gebuchte Eingänge auf dem Einzugskonto, deren Betrag zur Datei oder zu einem Sammelauftrag passt. Je eingezogener Forderung entsteht eine Zahlung; danach ist der Lauf „gutgeschrieben“ und die Forderungen gelten als bezahlt.
- Neu: Zahlungen als eigene Zuordnung Forderung ↔ Kontoumsatz (E-34), die später auch Überweisungen und Barzahlungen trägt.
- Neu: Mitgliedskonto zeigt Zahlungen und „im Lastschrifteinzug“; offen ist Betrag minus Gutschriften minus Zahlungen.

### Adressdienst: nur ein Einspielen zur Zeit (Sperrdatei)

### Freie Merkmale (Fachkonzept 5.4.1, 6.4, I24)

- Neu: Mitglieder › Merkmale (Fachkonzept 5.4.1, 6.4): eigene Zusatzangaben definieren, z. B. „Kind in Klasse“ (Auswahl), „Helferbereitschaft“ (ja/nein) oder „Branche“ (Text, für Organisationen). Je Merkmal: Typ, für wen es gilt, mit welchem Recht man es sieht, Aufbewahrung und ob es später im Portal pflegbar ist. Änderungen gelten ab einem Datum; „Auslaufen“ beendet auch alle Werte.
- Neu: Partneransicht: Abschnitt „Freie Merkmale“ mit dem Wert am Stichtag, „Setzen ab …“ und „Beenden ab …“. Die Datenbank prüft Typ, Partnertyp und dass das Merkmal im ganzen Zeitraum gilt (I24).

### Veranstaltungen: Zielgruppe „Gruppe“ (Fachkonzept 14.2, 5.4.1)

- Neu: Veranstaltungen (Fachkonzept 14.2): neue Zielgruppe „eine Gruppe“, z. B. ein Arbeitseinsatz nur für den Helferpool. Die Liste zeigt die Gruppe, die Anmeldeliste nennt sie mit der Zahl der Personen am Tag der Veranstaltung (auch bei regelbasierten Gruppen).

### Lastschriftlauf: Datei erzeugen und Einreichung (Fachkonzept 8.3)

- Neu: Finanzen › Lastschrift: „Datei erzeugen“ nach der Freigabe. Fundus prüft jede Position erneut (Mandat, Kontowechsel, Mitgliedschaft, Vereinbarung, offener Betrag, Zeichensatz der Bank); was sich geändert hat, fällt mit Grund heraus und ist für einen späteren Lauf wieder frei (Fachkonzept 8.3, I46). Die Datei im SEPA-Format pain.008 (je Erst- und Folgelastschrift ein Sammelauftrag) wird mit Prüfsumme gespeichert und lässt sich herunterladen.
- Neu: „Eingereicht“ bestätigt den Tag der Einreichung bei der Bank; danach lässt sich der Lauf nicht mehr verwerfen.
- Neu: Vereinsparameter „Format der Lastschriftdatei“ (pain.008.001.08, Vorgabe, oder pain.008.001.02).
- Geändert: Folgelastschrift (RCUR) erst, wenn das Mandat in einem eingereichten Lauf stand, nicht schon nach der Freigabe.

### Antragsverwaltung: Anträge intern bearbeiten bis zur Entscheidung (13)

- Neu: Vorstand & Anträge › Anträge: Förderanträge von Schulen, Gruppen und Einzelpersonen erfassen, auch
  von Nichtmitgliedern (ein neuer Antragsteller wird dabei als Partner angelegt). Liste mit Status,
  offenen Rückfragen und Antragsbetreuer; Filter offen, Rückfrage überfällig, entschieden.
- Neu: Antragsakte: Status nach dem Lebenszyklus (eingereicht, Vorprüfung, Beratung, Abstimmung,
  Entscheidung, Zusage, zurückgezogen; unerlaubte Wechsel lehnt die Datenbank ab), Rückfragen mit
  Frist und Antwort, neue Versionen bei geänderten Inhalten, interne Notizen deutlich abgesetzt.
- Neu: Entscheidung eintragen (bewilligt, teilbewilligt, abgelehnt, vertagt): Fundus legt den Beschluss in
  der Entscheidungsdatenbank an und verknüpft ihn mit der Antragsversion.
- Neu: Hinweis, wenn der Antragsteller Mitglied ist (§ 55 AO) oder ein Amt hat (§ 34 BGB).
- Neu: Startseite: „Anträge offen“ und „Rückfragen überfällig“.
- Neu: Neues Recht „Anträge bearbeiten“ (Vorgabe: Vorsitz, Stellvertretung, Vorstand, Schriftführung) und
  Vereinsparameter für das Format der Antragsnummer und die Antwortfrist für Rückfragen.

### Gespeicherte Filter und regelbasierte Gruppen (Fachkonzept 6.4, 5.4.1)

- Neu: Mitglieder › Mitglieder (Fachkonzept 6.4): weitere Filter (Mitgliedsart, Zahlweise, Personen oder Organisationen, Gruppe, PLZ oder Ort, Eintrittsjahr von–bis). Über der Liste steht die Auswahl in Klartext mit Stichtag und Trefferzahl.
- Neu: Gespeicherte Filter: den aktuellen Filter unter einem Namen speichern, später anwenden, ab einem Datum ändern oder löschen (Recht „Freie Merkmale und Gruppen definieren“).
- Neu: Regelbasierte Gruppen (5.4.1): Eine Gruppe kann statt von Hand gepflegter Mitglieder einen gespeicherten Filter als Regel haben. Wer dazugehört, berechnet Fundus zu jedem Stichtag, mit der Regel, die an diesem Tag galt.

### Lastschriftlauf: Auswahl, Prüfung, Freigabe (Fachkonzept 8.3)

- Neu: Finanzen › Lastschrift: Lastschriftlauf mit Auswahl, Prüfung und Freigabe (Fachkonzept 8.3). Die Vorschau trennt einziehbare Forderungen von Problemfällen mit Grund (kein oder nicht aktives Mandat, ungültige IBAN, Mitgliedschaft nicht laufend, Verwendungszweck zu lang). „Lauf erstellen“ speichert je Forderung Mandat, Bankverbindung, Verwendungszweck und Erst- oder Folgelastschrift als Momentaufnahme; eine zweite Person gibt frei, ist die Freigabe abgeschaltet, mit Kennzeichen für die Nachkontrolle. Verwerfen mit Grund gibt die Forderungen wieder frei.
- Neu: Vereinsparameter „Verwendungszweck der Beitragslastschrift“ mit Platzhaltern für Mitgliedsnummer, Bezug und Name.
- Geändert: Ein Beitragslauf lässt sich erst stornieren, wenn kein offener Lastschriftlauf mehr seine Forderungen einzieht.

### Adressdienst: Kartendaten wahlweise nur für einen Umkreis einspielen

### Prüfliste „Beitrag nicht erhebbar“ auf der Startseite

- Neu: Startseite: Prüfliste „Beitrag nicht erhebbar“ zählt die Problemfälle des nächsten Beitragslaufs (keine Vereinbarung, kein Mandat, Betrag unter dem Mindestbeitrag) und öffnet die Vorschau mit genau diesen Fällen.

### Projekte als Auswertungsdimension (Fachkonzept 10.11)

- Neu: Finanzen › Projekte (Fachkonzept 10.11): Projekte wie „Schulfest 2027“ mit Projektnummer, Art, Laufzeit, Verantwortlichem und Beschluss anlegen, ab einem Datum ändern und beenden. Die Liste zeigt Einnahmen, Ausgaben und Ergebnis; die Abrechnung je Projekt trennt nach Sphäre und Kategorie und weist nicht festgeschriebene Buchungen gesondert aus.
- Neu: Kassenbuch: Jede Buchungszeile lässt sich einem Projekt zuordnen; außerhalb der Laufzeit bleibt die Auswahl möglich, mit Hinweis. Ein Storno übernimmt das Projekt.
- Neu: Veranstaltungen lassen sich einem Projekt zuordnen.
- Neu: Neues Recht „Projekte anlegen und ändern“ (Vorgabe: Vorsitz, Stellvertretung, Kasse) und Vereinsparameter „Format der Projektnummer“.

### Mitgliedskonto in der Partneransicht

- Neu: Partneransicht: Mitgliedskonto mit Forderungen, Gutschriften, offenem Betrag und Saldo. Forderungen, die ein abweichender Zahler für die Mitgliedschaft schuldet, stehen ausgegraut dabei.

### Einstellungen für Claude Code (erlaubte Befehle) angelegt

### Gruppen mit Zugehörigkeit von–bis (Fachkonzept 5.4.1, 6.4)

- Neu: Mitglieder › Gruppen (Fachkonzept 5.4.1, 6.4): Gruppen wie „Helferpool“ oder „Klassenvertretungen“ anlegen, ändern und auflösen; Mitglieder ab einem Datum aufnehmen (auch mehrere auf einmal, mit Rolle und optionalem Ende), austragen und die Rolle ändern. Mit Stichtag sieht man, wer damals dabei war.
- Neu: Neues Recht „Freie Merkmale und Gruppen definieren“ (Vorgabe nach Rechtematrix: Vorsitz, Mitgliederverwaltung).

### Storno eines Beitragslaufs mit Gutschriften

- Neu: Mitglieder › Beitragslauf: „Lauf stornieren“ mit Grund. Je Forderung entsteht eine Gutschrift über den vollen Betrag; Lauf und Forderungen bleiben sichtbar, und das Jahr lässt sich danach neu rechnen und ausführen.

### Veranstaltungen und Helferplanung (Fachkonzept 14.2)

- Neu: Vereinsleben › Veranstaltungen (Fachkonzept 14.2): Veranstaltungen anlegen, ändern oder verschieben (alte Planung bleibt im Verlauf) und mit Grund absagen.
- Neu: Anmeldungen mit Personenzahl und Warteliste bei erreichter Teilnehmergrenze; abmelden, nachrücken und am Tag die Teilnahme abhaken.
- Neu: Helferplan je Veranstaltung: Dienste mit Zeitfenster und Bedarf, Helfer eintragen, Absage oder Erscheinen erfassen.
- Neu: Teilnehmer- und Helferliste zum Drucken.
- Neu: Startseite: „Helferdienste unbesetzt“ und „Warteliste: Platz frei“.
- Neu: Neues Recht „Veranstaltungen und Helferdienste planen“ (Vorgabe nach Rechtematrix: Vorsitz, Stellvertretung, Vorstand, Schriftführung, Mitgliederverwaltung) und Funktionsschalter „Veranstaltungen und Helferplanung“.

### Beitragslauf mit Sollstellung

- Neu: Mitglieder › Beitragslauf: Vorschau der Soll-Liste eines Beitragsjahres, gegliedert nach Lastschrift, Überweisung, bar, beitragsfrei, zahlt über anderes Mitglied und Problemfall, mit Abstimmsumme. „Beitragslauf ausführen“ erzeugt die Forderungen und speichert je Mitglied, womit gerechnet wurde; beides ist unveränderlich.
- Neu: Vereinsparameter „Anteiliger Beitrag bei Eintritt im Jahr“ (voll, monatsanteilig, ab Folgequartal) und „Fälligkeit nach Beginn des Beitragszeitraums“ (Monate).

### Entscheidungsdatenbank: Stand, Beschlussketten, gültige Regelungen (12.4)

- Neu: Vorstand & Anträge › Beschlüsse ist jetzt die Entscheidungsdatenbank (Fachkonzept 12.4): Suche in
  Nummer, Titel, Wortlaut, Begründung und Schlagworten, Filter „Gültige Regelungen heute“,
  „Umsetzung offen“, Stand, Gremium, Schlagwort und Jahr.
- Neu: Beschlüsse mit Dauerwirkung (z. B. Erstattungsregeln) bekommen einen Regelungszeitraum, Beschlüsse
  mit finanzieller Wirkung Betrag und Haushaltsposten.
- Neu: Beschlussketten: Ein neuer Beschluss ändert, hebt auf, ergänzt oder setzt einen früheren um. Ändert
  oder hebt er ihn auf, gilt der frühere ab dem Wirksamwerden des neuen als aufgehoben. Die Ansicht
  zeigt die Kette in beide Richtungen und den Verlauf des Stands.
- Neu: Umsetzungskontrolle: Beschlüsse ohne Dauerwirkung lassen sich mit Datum und Vermerk als erledigt
  kennzeichnen; Schlagworte sind nachträglich pflegbar.

### Deploy: compose.yaml und Adressdienst ohne Checkout auf die VM

- Geändert: Deploy: Das Deploy-Skript übernimmt `compose.yaml`, `docker/postgres/` und `docker/adressdienst/` aus dem ausgelieferten Image, damit die VM keinen Checkout braucht, und startet den Adressdienst mit, wenn er eingerichtet ist. Eigene Anpassungen der VM gehören in `compose.override.yaml`.

### Lastschrift: Gläubiger-ID und Vereinsname für die Bank

- Neu: Verwaltung › Einrichtung › Lastschrift: Gläubiger-Identifikationsnummer (mit Prüfziffer) und Vereinsname, wie bei der Bank geführt. Änderungen brauchen eine zweite Person, solange die Freigabe „Bankverbindung des Vereins und Gläubigerangaben“ eingeschaltet ist.

### Lastschrift Teil 3: Beitragsvereinbarung mit SEPA-Mandat

- Neu: Mitglieder › Beiträge: Bei Lastschrift wird das SEPA-Mandat des Zahlers hinterlegt. Die Spalte Zahlweise zeigt die Mandatsreferenz und warnt, wenn das Mandat fehlt oder nicht aktiv ist; dazu gibt es den Filter „Lastschrift ohne aktives Mandat“. Ein Mandat einer anderen Person lehnt die Datenbank ab.

### Doku: konkrete Exportdatei für den Adressdienst nennen

### Lastschrift Teil 2: SEPA-Mandat

- Neu: Partneransicht: SEPA-Mandate mit Mandatsreferenz (fortlaufend nach Vereinsparameter oder übernommen, nie doppelt), Kontowechsel unter derselben Referenz, Sperren, Entsperren und Widerruf mit Grund und „gilt ab“. Ein aktives Mandat braucht immer eine gültige Bankverbindung des Zahlungspflichtigen; das prüft die Datenbank.

### Inventar: Gegenstände mit Standort, Verbleib und Leihvertrag (Fachkonzept 10.15)

- Neu: Vereinsleben › Inventar: Gegenstände im Vereinseigentum aufnehmen, Standort und Verbleib ab einem Datum
  ändern, überlassen oder verleihen (mit Leihvertrag als Dokument), zurücknehmen, Abgang mit Begründung und
  ab der Wertgrenze mit Beschluss; Liste mit Stichtag und Verlauf (Fachkonzept 10.15).
- Neu: Vereinsleben › Anschaffungen: Vorschlag „Inventar aufnehmen“ für Buchungen der Anschaffungskategorien ab der
  Wertgrenze, mit „kein Inventar“ und Begründung.
- Neu: Vereinsleben › Bestandsbestätigung: Liste je Leihnehmer zum Drucken, Rücklauf als Dokument mit Momentaufnahme.
- Neu: Startseite: Arbeitslisten „Inventar aufnehmen?“, „Leihgaben: Rückgabe fällig“, „Bestandsbestätigungen offen“.
- Neu: Vereinsparameter für Inventarnummer, Aufnahme- und Beschluss-Wertgrenze, Anschaffungskategorien und die
  jährliche Bestandsbestätigung.
- Neu: Rechte „Inventar sehen“ und „Inventar pflegen“ in der Rechtematrix (Vorgabe: sehen Vorstand, Kasse,
  Schriftführung, Kassenprüfung; pflegen Vorsitz, Kasse, Schriftführung).

### Beiträge Teil 2: Beitragsvereinbarung je Mitgliedschaft

- Neu: Mitglieder › Beiträge: je Mitgliedschaft die Beitragsvereinbarung mit „gilt ab“: Jahresbetrag (frei gewählt ab Mindestbeitrag oder laut Beitragssatz), Rhythmus, Zahlweise, abweichender Zahler oder Beitragsfreiheit mit Grund. Mitgliedschaften ohne Vereinbarung fallen auf; Verlauf je Vereinbarung.

### Gremien und Ämter: Besetzung mit Amtsfortführung, Wahl-Beschluss, Checkliste

- Neu: Vorstand & Anträge › Besetzung: Wer war am Stichtag in welchem Amt? Mit Stichtag in der Adresse,
  „im Amt bis zur Neuwahl“ bei Amtsfortführung und „Wahl erfassen“ (Wahl-Beschluss und Besetzung
  in einem Schritt). Rücktritt, Abberufung und Tod beenden die Amtsführung ab einem Tag.
- Neu: Vorstand & Anträge › Gremien & Ämter: Gremien (Vorstand, Mitgliederversammlung, Kassenprüfung,
  Beirat, Arbeitskreise) und ihre Ämter mit „gilt ab“, Kennzeichen „vertritt den Verein (§ 26 BGB)“,
  Stimmrecht und „höchstens eine Person“ (I7, von der Datenbank geprüft).
- Neu: Vorstand & Anträge › Nach der Wahl: Checkliste nach einer Vorstandswahl (Registeranmeldung,
  Bankvollmachten, Zugänge, Unterlagen, bei Bedarf Übergabe des Betriebs) als Arbeitsliste, auch
  auf der Startseite.
- Neu: Vorstand & Anträge › Beschlüsse: Beschlüsse erfassen und ansehen, unveränderlich, mit Nummer je
  Gremium und Jahr (z. B. V-2026-017).
- Neu: Neues Recht „Gremien und Ämter pflegen“ (Vorgabe: Vorsitz, Stellvertretung, Schriftführung) und
  Vereinsparameter für Amtsfortführung, Amtszeit, Wiedervorlage der Checkliste, Format der
  Beschlussnummer und Frist für die Übergabe des Betriebs.

### Lastschrift Teil 1: Bankverbindungen von Partnern

- Neu: Partneransicht: Bankverbindungen für Lastschriften (Kontoinhaber, IBAN mit Prüfziffer, BIC) mit „gilt ab“, Kontowechsel als Fortschreibung. Sichtbar nur mit „Bankdaten sehen“, ändern nur mit „Bankverbindung eines Mitglieds ändern“.

### Adressprüfung Teil 3: Massenabgleich mit Klärungsliste

- Neu: Adressprüfung, Teil 3: Mitglieder › Adressabgleich gleicht alle Anschriften eines Stichtags mit
  dem Adressdienst ab, mit Fortschrittsanzeige. Die Klärungsliste zeigt Abweichungen mit der
  Schreibweise aus dem Kartenauszug; „Übernehmen“ korrigiert die Anschrift mit Begründung
  „Adressabgleich“, „So lassen“ merkt sich die Entscheidung, bis sich die Anschrift ändert. Auch
  für mehrere Einträge auf einmal. Startseite: Arbeitsliste „Anschriften zu klären“.

### Adressprüfung Teil 2: Vorschläge und Hinweis im Partnerformular

- Neu: Adressprüfung, Teil 2: Beim Anlegen und Ändern einer Anschrift (Partner anlegen, Anschrift
  hinzufügen, ändern, korrigieren, Mitgliederliste) gibt es das Suchfeld „Anschrift suchen“ mit
  Vorschlägen aus dem Adressdienst. Passt eine eingegebene Anschrift nicht zum Kartenauszug,
  fragt Fundus vor dem Speichern: Vorschlag übernehmen oder so speichern, wie eingegeben.
  Nur bei eingeschalteter Adressprüfung; fällt der Dienst aus, speichert Fundus wie gewohnt.

### Adressprüfung Teil 1: Anbindung an Photon und Abgleichslogik

- Neu: Adressprüfung, Teil 1: Anbindung an den selbst betriebenen Adressdienst Photon (OpenStreetMap) als
  wahlweiser Compose-Dienst `adressdienst`, mit Vereinsparametern „Adressprüfung“ und „Gebiet der
  Adressprüfung“. Noch ohne Oberfläche; Vorschläge im Partnerformular und Massenabgleich folgen.
- Sicherheit: Tests können keine fremden Server mehr erreichen (`Http::preventStrayRequests()`).

### Vereinsparameter: Mehrfachauswahl und erlaubte Beitragsrhythmen

- Neu: Verwaltung › Einrichtung: Vereinsparameter können eine Mehrfachauswahl sein (Häkchenliste).
- Neu: Vereinsparameter „Erlaubte Beitragsrhythmen“ (jährlich, halbjährlich, vierteljährlich, monatlich; Vorgabe nur jährlich).

### Beiträge Teil 1: Beitragsarten und Beitragssätze

- Neu: Mitglieder › Beitragssätze: Beitragsarten anlegen und je Beitragsart und Mitgliedsart den Fest- bzw. Mindestbetrag je Jahr ab einem Datum mit Grundlage festlegen. Ein neuer Satz gilt erst, wenn eine zweite Person ihn umsetzt (Freigabe „finanzielle Parameter“); Arbeitsliste „Beitragssätze zur Freigabe“.
- Neu: Vereinsparameter „Beitragsmodell“ (fest oder frei ab Mindestbeitrag).

### Kassenzählprotokoll drucken und als Beleg nachreichen

- Neu: Finanzen › Kontoabgleich: „Zählprotokoll“ druckt zu einem Kassenbericht das Kassenzählprotokoll mit Stückelung, Summe, Bestand laut Fundus, Differenz und zwei Unterschriftsfeldern.
- Neu: Finanzen › Kontoabgleich: „Scan nachreichen“ legt das unterschriebene Zählprotokoll einmalig als Beleg „Kassenzählprotokoll“ am Kassenbericht ab; die Spalte „Beleg“ zeigt, wo es noch fehlt.

### Kassenzählung ohne Barbewegung mindestens monatlich

- Neu: Finanzen › Kontoabgleich und Startseite: Hinweis „Kassenzählung fällig“, wenn die Barkasse länger als einen Monat nicht gezählt wurde (Fachkonzept 10.7). Den Abstand legt der neue Vereinsparameter „Kassenzählung ohne Barbewegung spätestens nach“ fest (Vorgabe 1 Monat).

### Nacherfassen: Zuordnung alt → neu im Dialog

- Neu: Kassenbuch › Excel nacherfassen: Unbekannte Werte (umbenanntes Geldkonto, alte Kategorie, Sphäre, Aufteilungsschlüssel) werden direkt im Dialog „alt → neu“ zugeordnet. Die Vorschau rechnet sofort mit der Auswahl; gespeichert wird sie mit „Buchen“ und gilt für jedes weitere Einlesen.

### Bankverbindung des Vereins nur mit zweiter Person

- Neu: Finanzen › Geldkonten: IBAN, BIC und Bank des Vereins ändern sich über „Bankverbindung …“ mit Vier-Augen-Prinzip. Eine zweite Person aus Kasse oder Vorstand setzt den Antrag um oder lehnt ihn mit Grund ab; ist die Freigabe „Bankverbindung des Vereins“ aus, gilt die Änderung sofort und ist als „ohne Zweitfreigabe“ gekennzeichnet.
- Neu: Startseite: Arbeitsliste „Bankverbindungen zur Freigabe“.
- Geändert: Finanzen › Geldkonten: „Ändern ab …“ ändert nur noch Bezeichnung und Kündigungsfrist. Der Vorstand sieht die Seite auch ohne Kassenbuchrechte, um Anträge freizugeben.

### Ersteinrichtung: Datum laut Anwendung (main wieder grün)

- Behoben: Ersteinrichtung: Die Administratorrolle beginnt am Tag laut Anwendung statt laut Datenbankuhr. Ein Test schlug sonst ab dem Folgetag fehl.

### Nacherfassung der Excel-Tabelle 2027

- Neu: Kassenbuch › „Excel nacherfassen“ und `fundus:import kassenbuch … --buchen`: Die Excel-Tabelle der
  Übergangszeit 2027 wird gebucht (10.8 Schritt 3). Je Belegnummer eine Buchung, die sich die Nummer
  merkt; Bankzeilen gehen an die eingelesenen Kontoumsätze, Barkasse und Konten ohne Auszug werden als
  Umsatz erfasst. Was nicht passt, steht auf der Klärungsliste; dieselbe Datei darf wieder eingelesen
  werden. Ohne `--buchen` zeigt der Befehl einen Probelauf.

## 17. November 2026

### Geldkonten in der Oberfläche pflegen, IBAN mit Prüfziffer

- Neu: Finanzen › Geldkonten: Konten anlegen und Bezeichnung, IBAN (mit Prüfziffer), BIC, Bank und
  Kündigungsfrist „ab einem Datum“ ändern. Eine IBAN gehört an einem Tag nur zu einem Konto. Die
  Vorschau beim Einlesen eines Kontoauszugs verlinkt dorthin, wenn zur IBAN noch kein Konto passt.

### Kontoabgleich und Kassenbericht mit Zählung (I51)

- Neu: Finanzen › Kontoabgleich: Saldo laut Bank bzw. Kassenzählung gegen den Bestand in Fundus festhalten
  (10.7). Bei der Barkasse als Kassenbericht mit Zählung nach Stückelung; eine Differenz braucht eine
  Erklärung. Fehlende Kassenberichte an Tagen mit Barbewegung (I51) stehen über der Liste und als
  Arbeitsliste „Kassenberichte fehlen“ auf der Startseite.

### Arbeitsliste „Festschreibung überfällig“ (I50)

- Neu: Startseite: Arbeitsliste „Festschreibung überfällig“ (I50) für Buchungen, deren Festschreibungsfrist
  (Vereinsparameter, Vorgabe Ende des Folgemonats) abgelaufen ist; Kassenbuch mit Filter und gelber Markierung.

### Test Kündigung zum GJ-Ende: Bezug wirklich prüfen (Nachtrag zu PR 47)

### Dialoge bleiben bei einem Regelverstoß offen und behalten die Eingaben

- Behoben: Dialoge: Lehnt Fundus eine Eingabe aus fachlichen Gründen ab (z. B. Vereinsparameter rückwirkend ohne
  Begründung), bleibt der Dialog offen und behält alle Eingaben; die Meldung erscheint wie bisher oben rechts.
  Eine hochgeladene Datei bleibt dabei erhalten und muss nicht neu gewählt werden.

### Kontoauszug einlesen (camt.053) mit Vorschau und ohne Doppelte

- Neu: Finanzen › Kontoumsätze: „Kontoauszug einlesen“ übernimmt camt.053-Dateien (XML oder ZIP) aus dem
  Online-Banking als Kontoumsätze, mit Vorschau, Saldoprüfung und ohne Doppelte; die Datei wird als
  Dokument „Kontoauszug“ abgelegt. Demo-Datei: `resources/muster/kontoauszug-demo-maerz-2027.xml`.
- Geändert: Kontoumsätze: „Berichtigen“ und „Löschen“ als Symbole, damit „Buchen“ auch auf kleinen Bildschirmen sichtbar ist.

### Storno: festgeschriebene Buchung per Gegenbuchung aufheben und neu buchen

- Neu: Kassenbuch: „Stornieren“ für festgeschriebene Buchungen (Fachkonzept 10.8). Das Storno ist eine Gegenbuchung mit denselben Zeilen und umgekehrtem Vorzeichen, Begründung im Buchungstext, denselben Belegen, sofort festgeschrieben. Die Kontoumsätze stehen danach wieder in der Klärungsliste und werden neu gebucht. Storno und stornierte Buchung verlinken aufeinander („storniert durch Nr. …“, Spalte „Storno zu“, Fenster „Ansehen“).
- Neu: Datenbank: Ein Kontoumsatz gehört zu höchstens einer nicht stornierten Buchung (I16, Trigger statt UNIQUE); die Summenprüfung kennt die Form des Stornos.

### Verständliche Frage nach späteren Einträgen; Listen und Partneransicht kompakter

- Geändert: „Ändern ab …“ (Partneransicht, Mitgliederliste, Einrichtung): Die Frage nach späteren Einträgen erscheint nur noch, wenn es nach dem gewählten Datum wirklich einen gibt, und nennt ihn konkret, z. B. „Ab 01.03.2027 ist schon ‚Hauptstr. 5‘ eingetragen. Was soll damit passieren?“ mit „Behalten: meine Änderung gilt nur bis 28.02.2027“ oder „Verwerfen: meine Änderung gilt dauerhaft“.
- Geändert: Kompakter auch außerhalb von Dialogen: Tabellenzeilen mit Aktionen oder Auswahlkästchen sind nicht mehr höher als die übrigen (Einrichtung von rund 50 auf 30 Pixel), Kassenbuch und Dokumente brechen Texte nicht mehr um (gekürzt mit Tooltip), seltenere Dokumentaktionen stehen im Menü, die Rechtematrix zeigt lesend/schreibend als Symbol. Die Partneransicht ordnet ihre Abschnitte nebeneinander an und ist etwa ein Drittel kürzer.

### Querverweise zwischen den Listen und kurze Wege zur Aufnahme

- Neu: Querverweise zwischen den Listen, jeweils nur mit dem Recht für das Ziel (sonst steht nur der Text da):
  - Kontoumsätze: „gebucht (Nr. …)“ öffnet die Buchung im Kassenbuch.
  - Kassenbuch, „Ansehen“: der Tag eines Umsatzes führt zum Kontoumsatz, die Belegnummer zum Beleg, und Zeilen mit Partner zeigen ihn mit Link zur Partneransicht. Die Spalte „Beleg“ verlinkt, wenn es genau einen gibt.
  - Belege: die Spalte „Buchungen“ öffnet die Buchung, bei mehreren das Kassenbuch gefiltert auf diesen Beleg.
  - Dokumente: „Betrifft“ verlinkt auf den Partner, die neue Spalte „Beleg“ auf den Beleg.
- Neu: Dokumente: „Als Beleg erfassen“ bei Rechnung, Quittung, Kontoauszug und den anderen Arten, zu denen es eine Belegart gibt. Belegart, Datum und Geschäftsjahr sind vorbelegt; ist das Dokument schon Beleg, steht dort die Belegnummer.
- Neu: Partneransicht: Abschnitt „Dokumente“ mit allem, was den Partner betrifft (auch über seine Mitgliedschaften), soweit die Person die Dokumentart sehen darf, und „Dokument ablegen“ mit dem Partner schon als Bezug.
- Neu: Mitgliederliste: „Neues Mitglied“ sucht erst den Partner (gegen Dubletten) und öffnet dann in der Partneransicht „Mitgliedschaft aufnehmen“; „Neue Person anlegen“ von dort führt nach dem Anlegen ebenfalls gleich zur Aufnahme. Dazu der Knopf „Person anlegen“.
- Neu: Kontoumsätze und Belege haben einen Filter „nur dieser Eintrag“, das Kassenbuch einen Filter „zu Beleg“; die Links nutzen sie, und man leert sie im Filtermenü.

### Startseite: Mitgliederliste als Einstieg, Arbeitslisten mit Zahlen, Rollen in der Seitenleiste

- Geändert: Startseite: Knopf „Zur Mitgliederliste“ (nur mit dem Recht, Mitglieder zu sehen) und „Zu erledigen“ mit den Arbeitslisten und ihren Zahlen: Aufnahmeanträge, Kontoumsätze ohne Buchung, Buchungen ohne Beleg oder nicht festgeschrieben, Eigenbelege zu bestätigen, neue Dokumente, Scans ohne Sichtkontrolle, Rollen- und Parameteranträge zur Freigabe. Jede Liste erscheint nur mit dem Recht der Zielseite; der Klick öffnet die Liste schon gefiltert.
- Geändert: Die eigenen Rollen stehen als Schlagworte unten in der Seitenleiste über dem Stand des Codes. „Meine Rollen heute“ und „Meine Rechte heute“ sind von der Startseite verschwunden (die Rechte stehen weiter unter Verwaltung › Rechte).
- Geändert: Mitglieder, Kontoumsätze, Kassenbuch, Belege, Dokumente und Rollen merken ihre Filter in der Adresse: Links öffnen eine gefilterte Liste, und eine Ansicht lässt sich als Lesezeichen speichern.

### Oberfläche kompakter: zweispaltige Dialoge ohne Scrollen, dichte Tabellen

- Geändert: Oberfläche kompakter, für 14-Zoll-Laptops (1366×768): Dialoge legen Felder zweispaltig an,
  lange Felder (Textfelder, Dateien, Optionen, Gruppen) über die ganze Breite, Gruppen wie die
  Anschrift vierspaltig. Beschriftungen und Eingabefelder sind niedriger. Kein geprüfter Dialog
  muss mehr gescrollt werden („Person anlegen“ von 1.209 auf 551 Pixel Höhe).
- Geändert: Tabellen dicht wie eine Tabellenkalkulation: niedrige Zeilen, Schrift 13 px, Suche, Filter und
  Knöpfe in einer Zeile über der Tabelle, 50 Zeilen je Seite (wählbar 25, 50, 100, alle).

### Mitgliederliste: Werte per Klick auf die Zelle ändern (ab Datum oder Korrektur)

- Neu: Mitglieder › Mitglieder: Name, Anschrift, E-Mail und Telefon direkt in der Liste ändern. Ein Klick
  auf die Zelle öffnet ein kleines Formular: „geändert ab Datum“ (z. B. Umzug) schreibt die
  Zeitreihe fort, „Tippfehler“ korrigiert den bisherigen Wert mit Begründung. Gibt es noch keinen
  Eintrag, wird einer angelegt. Nur mit dem Recht „Mitglied anlegen und ändern“; sonst führt der
  Klick wie bisher zur Partneransicht.
- Neu: Mitgliederliste: neue Spalten Straße, E-Mail und Telefon (ein- und ausblendbar).

### Mitglieder: Schnellaktion „Kündigen zum GJ-Ende“

- Neu: Mitglieder › Partneransicht: Schnellaktion „Kündigen zum GJ-Ende“. Sie erfasst die Kündigung mit
  Eingang heute und den Austritt zum Ende des laufenden Geschäftsjahres. Reicht die Kündigungsfrist
  laut Satzung dafür nicht mehr, sagt die Maske das und verlangt einen Kommentar (z. B. Entscheidung
  des Vorstands), statt den Austritt still ins nächste Jahr zu schieben.
- Neu: Demodaten: Kündigungsfrist wie beim Beispielverein (ohne Frist zum Ende des Geschäftsjahres).

### Einrichtung: Vereinsparameter ändern (finanzielle mit zweiter Person), Erläuterungen als i-Tooltip

- Neu: Verwaltung › Einrichtung: Vereinsparameter lassen sich jetzt ändern, mit „gilt ab“, Grundlage und
  Kommentar, passend zum Werttyp. Finanzielle Parameter werden ein Antrag, den eine zweite Person
  umsetzt oder ablehnt (Vier-Augen-Prinzip, auch in der Datenbank gesichert). Je Parameter gibt es
  einen Verlauf mit allen Ständen und Anträgen.
- Geändert: Erläuterungen in allen Masken stehen jetzt hinter einem i-Symbol mit Tooltip statt als grauer
  Text unter dem Feld. Neue Hilfetexte kommen einheitlich über `->erlaeuterung()`.

### Finanzen › Geschäftsjahre: anlegen und Eröffnungssalden in der Oberfläche

- Neu: Finanzen › Geschäftsjahre: Liste der Geschäftsjahre mit Zeitraum, Stand, Zahl der Buchungen und Belege
  und den Eröffnungssalden. Die Kasse legt dort das nächste Geschäftsjahr an (bisher nur über
  `fundus:kassenbuch-startwerte`) und erfasst die Eröffnungssalden des ersten Jahres mit Nachweis.

### Eigenes Recht „Eigenbeleg bestätigen“

- Geändert: Einen Eigenbeleg bestätigt jetzt, wer das neue Recht „Eigenbeleg bestätigen“ hat (zum Start Vorsitz, Stellvertretung, Vorstand und Kasse; in der Rechtematrix änderbar), statt „Auslagen freigeben“.

### Belege und Festschreiben

- Neu: Belege (Finanzen › Belege): Belege mit Datei oder Ablageort erfassen; die Belegnummer vergibt Fundus je Geschäftsjahr lückenlos. Eigenbelege mit Begründung, bei eingeschalteter Freigabe bestätigt von einer zweiten Person mit „Auslagen freigeben“. Berichtigen mit Begründung, irrtümliche Belege stornieren (Nummer bleibt). Fachkonzept 10.6.
- Neu: Kassenbuch: Spalte und Filter „Beleg fehlt“, Belege zuordnen, direkt hochladen und lösen; Festschreiben einzeln oder für mehrere markierte Buchungen, nur mit gültigem Beleg (I18). Festgeschriebene Buchungen und ihre Belege sind unveränderlich (I19). Fachkonzept 10.7, 10.8.
- Neu: Belegarten als Katalog (10 Arten), Dokumentarten Kassenzählprotokoll und Systembeleg.

### DMS-Kern: Dokumente ablegen, versionieren, klassifizieren

- Neu: Dokumente (Post & Dokumente › Dokumente): Dateien ablegen (PDF, Bilder, XML), einer Dokumentart zuordnen, neue Versionen mit Grund hochladen, Sichtkontrolle beim ersetzenden Scannen vermerken, Bezüge zu Partnern herstellen, Titel und Eingangsdatum mit Begründung berichtigen. Jeder sieht nur Dokumente der Arten, für die er das Recht hat; Dateien werden nur nach Rechteprüfung und Abgleich der Prüfsumme ausgeliefert (Fachkonzept 11.7).
- Neu: Neues Recht „Dokumente ablegen und klassifizieren“ für Vorstand, Kasse, Schriftführung und Mitgliederverwaltung.
- Neu: Kataloge Dokumentart (17 Arten nach Fachkonzept 11.7) und Aufbewahrungsklasse (Fristen nach 17.4).

### Datenbank neu aufsetzen: Testdatenbanken der parallelen Tests vorher löschen

- Behoben: Entwicklung: `scripts/datenbank-neu-aufsetzen.sh` löscht vorher die Testdatenbanken der parallelen Tests (`<db>_test_<n>`). Sonst ließen sich die Rollen nicht neu anlegen, sobald einmal parallel getestet wurde.

### CI: Deploy läuft wieder nach jedem Merge auf main

- Behoben: CI: Der Deploy auf die Fundus-VM lief seit dem 17.11.2026 (PR 35) nach keinem Merge mehr, weil der auf `main` übersprungene Job „Container-Image“ ihn mit übersprungen hat. Er prüft jetzt ausdrücklich, ob das Image veröffentlicht wurde.

### Doku: gemessene Wirkung der parallelen Tests nachgetragen

### CI: Workflow „ghcr.io aufräumen“ zum Starten von Hand

- Neu: CI: Workflow „ghcr.io aufräumen“, nur von Hand zu starten. Er löscht das frühere Devcontainer-Cache-Paket und alte Versionen des Fundus-Images.

### Tests parallel mit ParaTest (eigene Datenbank je Prozess)

- Geändert: Tests: Die Tests laufen in der CI parallel (ParaTest), ein Prozess je Prozessorkern mit eigener Datenbank. In der CI spart das nur wenige Sekunden (28 statt 35), lokal mit 4 Kernen mehr als die Hälfte (24 statt 57 Sekunden). Die Datenbanken legt `scripts/testdatenbanken-parallel.sh` an; lokal geht es weiterhin auch ohne Parallelbetrieb mit `php artisan test`.

### CI: alte Image-Versionen auf ghcr.io aufräumen, Devcontainer-Cache wieder heraus

### CI: Devcontainer-Cache, Image auf main nur einmal, keine Tests bei reinen Doku-PRs

- Geändert: CI: Nach dem Veröffentlichen räumt die CI alte Versionen des Images auf ghcr.io auf (behalten werden die 10 neuesten mit Tag und `main`), damit der Speicher für private Pakete (500 MB bei GitHub Free) reicht. Einen Image-Cache für den Devcontainer auf ghcr.io gibt es aus demselben Grund nicht.
- Geändert: CI: Auf `main` wird das Container-Image nur noch einmal gebaut (im Job „veroeffentlichen“) statt zweimal; spart etwa 2 Minuten je Merge. Ein PR, der nur Doku ändert, überspringt die Tests (etwa 2 Minuten); die Doku-Prüfung läuft weiter.

### Kassenbuch-Oberfläche: Reiter Kontoumsätze und Kassenbuch

- Neu: Bereich Finanzen mit den Reitern **Kontoumsätze** und **Kassenbuch** (Fachkonzept 10.3 bis 10.7). Kontoumsätze: Liste mit Filter nach Konto und Stand (offen = Klärungsliste), Umsatz von Hand erfassen, berichtigen und löschen (nur offen, mit Begründung, E-30), buchen mit Vorschlag aus der Kategorie (Zeilen änderbar), mehrere markierte Umsätze als Geldtransfer buchen. Kassenbuch: Liste der Buchungen mit Betrag, Konten und Sphären, Ansicht mit Umsätzen und Zeilen, Zeilen ändern und Buchung verwerfen bis zum Festschreiben, Verrechnung ohne Geldfluss erfassen. Beträge in deutscher Schreibweise („-22,13“). Regelverstöße der Datenbank erscheinen als Meldung.
- Neu: Auswahl von Konten und Kategorien richtet sich nach dem Buchungsdatum, nicht nach heute. So lässt sich auch für 2027 erfassen, bevor das Jahr beginnt (Nacherfassung, E-19).

### Changelog-Einträge je PR als eigene Datei (keine CHANGELOG-Konflikte mehr)

- Geändert: Changelog-Einträge kommen je Pull Request als eigene Datei nach `changelog.d/` und werden vor einem Release mit `php scripts/changelog-sammeln.php` in `CHANGELOG.md` übernommen. So gibt es keine Merge-Konflikte mehr im CHANGELOG, wenn mehrere PRs offen sind.

### Knöpfe ohne Recht ausgegraut, Reiter über dem Seitenkopf

- Neu: Knöpfe für Aktionen, für die das Recht fehlt, sind jetzt sichtbar, aber ausgegraut und nennen beim Darüberfahren das fehlende Recht (statt ausgeblendet). Ausführen lassen sie sich weiterhin nicht.
- Geändert: Reiter (Unterseiten eines Bereichs) stehen jetzt über Überschrift und Aktionsknöpfen statt darunter.

### CI: befristete Ausnahme für npm-Warnung ohne Fix (picomatch)

- Geändert: CI: `npm audit` erlaubt einzelne, begründete und befristete Ausnahmen für Warnungen ohne verfügbaren Fix (`docs/sbom/schwachstellen-ausnahmen.json`); erster Fall picomatch (nur Bauwerkzeuge) bis 31.01.2027. Alle anderen Warnungen ab „hoch“ bleiben rot.

### Mitgliedsart beenden

- Neu: Mitgliedsart beenden („Beenden ab …“ im Reiter Mitgliedsarten): Die Art wird ab dem Tag nicht mehr angeboten, der Verlauf bleibt. Abgelehnt, solange ab dann noch eine Mitgliedschaft diese Art hat.

### Kontoumsatz und Buchung: Datenmodell, Integritätsregeln, Dienste

- Neu: Kontoumsatz und Buchung (Fachkonzept 10.3 bis 10.5, noch ohne Oberfläche): von Hand erfasste Umsätze mit Gegenpartei und Verwendungszweck, berichtigbar bis zum Buchen (E-30); Buchungen der Arten Einnahme/Ausgabe, Geldtransfer (ohne Zeilen, E-31) und Verrechnung mit Zeilen je Kategorie und Sphäre; Vorschlag aus der Kategorie, mit Aufteilungsschlüssel auf den Cent genau; Zeilen bis zum Festschreiben änderbar, Buchung verwerfbar; Vorjahreskorrektur; Klärungsliste; Bestand je Konto. Die Datenbank prüft I12, I15, I16, I17, I19 und I48 (Barkasse nie im Minus) selbst.

### Reiter linksbündig statt mittig

- Neu: Reiter (Unterseiten eines Bereichs) linksbündig statt mittig.

### CI: neuer Merge nach main bricht ältere Läufe ab, Deploy nie

- Geändert: CI: Ein neuer Merge nach `main` bricht die noch laufenden Prüfungen des vorherigen Merges ab, wie schon bei PR-Zweigen. Ein laufender Deploy wird nie abgebrochen.

### Regeln für Coding-Agenten: AGENTS.md, CLAUDE.md, Copilot-Hinweise

- Neu: Regeln für Coding-Agenten (`AGENTS.md`, eingebunden in `CLAUDE.md` und `.github/copilot-instructions.md`): GoBD und DSGVO, Gültigkeitszeit und Änderungsprotokoll, Vereinsparameter, deutsche Bezeichner, Dokumentationspflichten, Arbeitsweise.

### Deploy über Sprunghost: Schlüssel auch am Sprunghost, Image-Name klein

- Behoben: Deploy über einen Sprunghost: Die CI meldet sich jetzt auch am Sprunghost mit dem Deploy-Schlüssel an (vorher „Permission denied (publickey)“), und der Image-Name geht klein geschrieben an das Deploy-Skript (`ghcr.io/fundus-verein/…` statt `ghcr.io/fundus-verein/…`, das das Skript ablehnt).

### Oberfläche kompakter für kleine Bildschirme

- Neu: Kompakteres Layout für kleine Bildschirme (14-Zoll-Laptop): Inhalt über die ganze Breite, schmalere Seitenleiste und Kopfzeile, dichtere Abstände und Tabellenzeilen, Untertitel in einer Zeile. Schriftgröße unverändert.

### Abhängigkeit aktualisiert: laravel/tinker 3.1.0 → 3.2.0

### Abhängigkeit aktualisiert: ghcr.io/devcontainers/features/node 1.7.1 → 2.1.2

### Abhängigkeit aktualisiert: devcontainers/php 2-8.4-trixie → 8.5-trixie

### Gesamtstand nach main: PR 2 bis PR 19

- Neu: (PR 2) Änderungsprotokoll mit Hash-Kette: Datenbank-Trigger schreiben jede Änderung mit Wer, Was, Warum; Protokoll unveränderlich; Prüfung mit `php artisan fundus:protokoll-pruefen` (E-05).
- Neu: (PR 2) Zeitreihen-Dienst für die Gültigkeitszeit: Fortschreiben (mit Rückfrage bei späteren Zuständen) und Beenden (Fachkonzept 5.3).
- Neu: (PR 2) Vereinsparameter: Katalog der Plattform (`resources/katalog/vereinsparameter.json`), zeitabhängige Werte des Vereins mit Typ- und Leitplankenprüfung, Grundlage und Begründungspflicht bei Rückwirkung (5.12). Erste Parameter: Geschäftsjahr, Kassenbuch, Anmeldung, Freigaben.
- Neu: (PR 2) Vier-Augen-Freigaben je Aktion als Vereinsparameter (12 Aktionen, Plattform-Vorgabe „an“) und Empfänger der Nachkontrolle.
- Neu: (PR 3) Kassenbuch-Stammdaten: Geldkonten, fester Sphärenkatalog, Aufteilungsschlüssel (Anteile mit „gilt ab“, Summe 100 % von der Datenbank geprüft), Buchungskategorien mit Standard-Sphäre oder -Schlüssel, Geschäftsjahre (Beginn aus Vereinsparameter), Eröffnungssalden, lückenloser Belegnummernkreis (Fachkonzept 10.5, 10.6, 10.8, 10.9).
- Neu: (PR 3) `AnkerMitZustand`: gemeinsame Grundlage für Stammdaten mit „gilt ab“ (Anlegen, Fortschreiben, Beenden, Stand zum Stichtag).
- Neu: (PR 4) Kassenbuch-Tabellenformat (Formatversion 1) mit leerer Vorlage: `php artisan fundus:export kassenbuch --jahr=2027` erzeugt XLSX oder ODS mit den Blättern Buchungen, Info und Listen, Auswahllisten für Geldkonto, Kategorie, Sphäre und Aufteilungsschlüssel, Datums- und Betragsprüfung und Bestandsformeln (Fachkonzept 10.8, 18.3). Datenwörterbuch in `docs/technik/kassenbuch-tabellenformat.md`.
- Neu: (PR 4) Startwerte des Kassenbuchs aus einer Datei: `php artisan fundus:kassenbuch-startwerte` (Muster `resources/muster/kassenbuch-startwerte.json`).
- Neu: (PR 4) Vereinsparameter `verein.name`.
- Neu: (PR 4) Abhängigkeit PhpSpreadsheet (MIT) für XLSX und ODS.
- Neu: (PR 5) Kassenbuch-Tabelle einlesen und prüfen (Probelauf): `php artisan fundus:import kassenbuch <datei>` mit Prüfprotokoll (bereit, Klärung, Fehler, Summen je Geldkonto und Sphäre, fehlende Belegnummern), gespeicherter Zuordnung alt → neu (`--zuordnen`) und centgenauer Aufteilung nach Schlüssel; Rundreise-Test für XLSX und ODS (Fachkonzept 10.8, 18.3).
- Neu: (PR 6) Verwaltungsoberfläche unter `/verwaltung` (Filament 5) mit den Hauptbereichen des Mockups und Reitern; zunächst Start und Verwaltung (Einrichtung, Benutzer, Rollen, Rechte, Anmeldeprotokoll). Keine Inhalte von fremden Servern, Avatar aus Initialen.
- Neu: (PR 6) Anmeldung mit Zwei-Faktor-Pflicht für alle Verwaltungskonten (App-Code mit Wiederherstellungscodes), Sperre nach zu vielen Versuchen, Konten sperren, automatische Abmeldung nach Inaktivität laut Vereinsparameter, Anmeldeprotokoll (Fachkonzept 17.5).
- Neu: (PR 6) Rollen und Rechte als Daten: zwölf Verwaltungsrollen, 25 Rechte, Rechtematrix mit „gilt ab“ und Leitplanken in der Datenbank (Prüfrollen nur lesend, Administrator ohne Fachdaten); Rollen mit Zeitraum, Antrag und Freigabe durch eine andere Person (I63, I65), Unvereinbarkeit Kasse und Kassenprüfung im selben Zeitraum (I62) (Fachkonzept 4.1–4.3).
- Neu: (PR 6) Ersteinrichtung `php artisan fundus:ersteinrichtung`: Administrator und Vorsitz als zwei Personen, nur bei leerer Installation.
- Neu: (PR 6) Änderungsprotokoll kennt geschützte Spalten: Kennwort-Hash und Zwei-Faktor-Daten erscheinen nur als „(geschützt)“ bzw. „(geändert)“. Benutzerkonten sind jetzt protokolliert.
- Neu: (PR 6) Abhängigkeit Filament 5 (MIT) mit Livewire.
- Geändert: (PR 6) Datenbankverbindung in der Zeitzone der Anwendung (E-28).
- Geändert: (PR 6) `SESSION_LIFETIME` ist nur noch Obergrenze (240 Minuten); die Abmeldung nach Inaktivität steuert der Vereinsparameter.

### CI: weniger Actions-Minuten, Dependabot-PRs ohne Doku-Fehler

- Neu: CI spart Actions-Minuten: Stil, Analyse, Abhängigkeiten und Doku in einem Job; Stückliste und Image im PR nur, wenn Pakete bzw. der Bau betroffen sind; Dependabot bündelt Updates (PHP und npm wöchentlich, Actions, Docker und Devcontainer monatlich). Ein typischer Push auf einen PR kostet etwa 3 statt 11 Minuten. Dependabot-PRs scheitern nicht mehr an der Doku-Prüfung.

### Version (Release und Commit) unten in der Seitenleiste

- Neu: Stand des Codes unten in der Seitenleiste der Verwaltung: Release (sobald ein Tag `v*` gesetzt ist) und Commit. Im Docker-Image per Build-Args aus der CI, im Devcontainer aus Git.

### Mitgliedschaft: Nummer, Status, Mitgliedsarten, Kündigung

- Neu: Mitgliedschaft (Fachkonzept 5.4.2, 6.1–6.3): Mitgliedsnummer (nie wiederverwendet, Altnummern beim Import übernehmbar, Anzeigeformat als Vereinsparameter), Status mit Verlauf (beantragt, abgelehnt, aktiv, ruhend, beendet), Mitgliedsarten als Katalog mit „gilt ab“ und Wechsel der Art. Kündigung mit Eingangsdatum und vorgeschlagenem Austritt nach §§ 187, 188 BGB aus den neuen Vereinsparametern Kündigungsfrist und Kündigungstermin (Vorgabe „3 Monate zum Ende des Geschäftsjahres“, laut Satzung festzulegen); Tod, Streichung (nur wenn die Satzung sie vorsieht). Die Datenbank verhindert zwei laufende Mitgliedschaften eines Partners. Oberfläche: Reiter Mitglieder (Liste zum Stichtag mit Statusfilter) und Mitgliedsarten, Mitgliedschaften mit Schritten und Verlauf in der Partneransicht. Demo-Mitglieder im Devcontainer.
- Behoben: Partnerliste: Suche und Sortierung nach Name liefen ins Leere bzw. auf einen Fehler (Filament übergibt die Abfrage nur unter dem Parameternamen `$query`).

### Partner: Personen und Organisationen mit Verlauf

- Neu: Indizes auf `partner_id` von Anschrift, E-Mail und Telefon: Partnerliste und Suche mit 1.000 Partnern etwa zehnmal schneller (gemessen, docs/technik/datenmodell.md › Indizes).
- Neu: Partner (Personen und Organisationen) mit Name, Geburts- und Sterbedatum, Anschriften, E-Mail-Adressen und Telefonnummern, jede Angabe mit Gültigkeitszeit und Verlauf (Fachkonzept 5.4.1). Bereich Mitglieder › Partner: Liste zum Stichtag mit Suche (auch nach früheren Namen), Ansicht mit Verlauf, Ändern ab Datum, Korrigieren mit Begründung, Beenden. Demo-Partner im Devcontainer.
- Geändert: Fehlermeldungen der Oberfläche gemeinsam für alle Bereiche (`App\Filament\Concerns\MeldetRegelverstoesse`).

### Devcontainer: Fundus in Codespaces ausprobieren

- Neu: Devcontainer für GitHub Codespaces und VS Code: Fundus mit PostgreSQL 18 und Demo-Konten (`DemoDatenSeeder`), Port 8000, Claude Code, psql 18 und SQLTools mit Leserolle als Voreinstellung; eigener CI-Workflow prüft ihn ([docs/technik/devcontainer.md](docs/technik/devcontainer.md)).
- Neu: Demo-Anmeldung im Devcontainer (Kurzname statt E-Mail, ohne zweiten Faktor), nur wenn `AUTH_DEMO_ANMELDUNG` und die Container-Variable `FUNDUS_DEVCONTAINER` gesetzt sind und nie in Produktion; `artisan serve` reicht die Container-Variable an den Server durch.
- Neu: Devcontainer: `starten.sh` zieht vor dem Start Migrationen, Kataloge und fehlende Demo-Daten nach (nach `git pull` fehlten sonst neue Tabellen).
- Neu: Devcontainer: Xdebug verbindet sich nur noch auf Anforderung (`XDEBUG_TRIGGER`), keine Debugger-Meldung mehr bei jedem `artisan`-Aufruf.
- Neu: CI schneller: Image-Bau parallel zu den Prüfungen (Hochladen erst danach, aus dem Cache), Grype-Datenbank zwischengespeichert, Devcontainer-Läufe brechen ältere Läufe desselben Zweigs ab.
- Neu: Abhängigkeiten aktualisiert: alle GitHub Actions auf die neueste Version und auf Commit-SHA gepinnt (u. a. checkout v5→v7, setup-node v5→v7, build-push v6→v7, scan-action v6→v7), Node 22→26 (LTS), Devcontainer-Image v1/bookworm→v2/trixie; Dependabot deckt jetzt auch Devcontainer-Image, -Features und Compose-Dateien ab.
- Neu: `TRUSTED_PROXIES`: Reverse-Proxys, deren Weiterleitungs-Kopfzeilen gelten (für Codespaces und die VM).

### Grundgerüst: Laravel 13, PostgreSQL 18 mit Rollen, Docker, CI und Pflichtdoku

- Neu: Grundgerüst: Laravel 13, nur PostgreSQL 18, deutsche Sprache und Zeitzone Europe/Berlin.
- Neu: Datenbankrollen `fundus_owner` (Migrationen), `fundus_app` (Anwendung, kein DDL), `fundus_sicherung` (nur lesen) und eigenes Schema `fundus`; Rechte je Tabelle über `App\Support\Datenbank\Rechte`.
- Neu: Container-Image mit FrankenPHP (PHP 8.4), Docker Compose mit Anwendung, Warteschlange und PostgreSQL 18.
- Neu: CI-Pipeline: Stil, statische Analyse, Tests gegen PostgreSQL 18, Sicherheits- und Lizenzprüfung, Software-Stückliste (CycloneDX), Prüfung der Dokumentationspflichten, Image-Bau; Deploy auf die Fundus-VM vorbereitet und abgeschaltet.
- Neu: Pflichtdokumentation unter `docs/`: Technik, VVT-Bausteine und TOM, Verfahrensdokumentation (Gerüst), Schwellwertprüfung, SBOM.
- Neu: Lizenz EUPL-1.2.
- Entfernt: Ungenutzte Treiber (Redis, Memcached, SQS, Slack, Papertrail u. a.) aus den Laravel-Konfigurationen; alle Kommentare deutsch (E-24).
- Entfernt: Webfonts von fremden Servern aus dem Laravel-Grundgerüst (Datenschutz).

### Projektstart: Lizenz EUPL-1.2
