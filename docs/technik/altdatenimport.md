# Altdatenübernahme aus FIRMA&VEREIN

Fachkonzept 6.5 beschreibt die Feldzuordnung, dieses Dokument den Befehl, die Regeln im Code und was beim Echtlauf zu tun ist. Der Code liegt in `app/Altdaten/`, der Befehl in `app/Console/Commands/Import.php`.

## Ablauf in vier Befehlen

**Wohin mit der Datei:** Im Serverordner (neben `compose.yaml`) gibt es einen Ordner `import`; er ist im Container als `storage/import` eingebunden. Die Exportdatei dort ablegen (`cp export.xlsx import/`) und im Befehl nur den Namen angeben. Relative Dateinamen werden in diesem Ordner gesucht, ebenso wird die Prüfliste (`--bericht=…`) dort abgelegt. Darf der Container bei rootless Docker nicht in den Ordner schreiben, landet die Prüfliste in `storage/app` und der Befehl nennt den `docker compose cp`-Aufruf zum Abholen. Bei einer Installation aus der Zeit vor dieser Änderung einmal `mkdir import` im Serverordner und `docker compose up -d` ausführen. Die Befehle unten laufen jeweils mit `docker compose exec app …`.

```bash
# 1. Probelauf: schreibt nichts, zeigt den Prüfbericht und speichert die Prüfliste als CSV
#    (pruefliste.csv, echte Daten) und die teilbare Fassung (pruefliste-teilbar.md, anonymisiert)
php artisan fundus:import firmaverein export.xlsx --letzter-lauf=2025-12-01 --bericht=pruefliste.csv

# 2. Mängel im Altsystem oder in der Exportdatei beheben, Schritt 1 wiederholen

# 3. Echtlauf
php artisan fundus:import firmaverein export.xlsx --letzter-lauf=2025-12-01 --uebernehmen

# 4. Abgleich: Zahlen laut Datei und in Fundus stehen im Bericht nebeneinander
```

Der Probelauf läuft **wirklich durch die Datenbank** (alle Regeln, Trigger und Prüfungen greifen) und wird am Ende zurückgerollt. Der Bericht ist deshalb genau das, was der Echtlauf täte. Auch die Zählung der Mitgliedsnummern wird danach zurückgesetzt, weil eine Sequenz bei `ROLLBACK` sonst stehen bliebe.

**Echtlauf missglückt?** Solange der Verein „in Einrichtung“ ist (vor der Abnahme, E-38), nimmt `fundus:zuruecksetzen` die übernommenen Daten wieder heraus: Es löscht die Personen und alles, was daran hängt (Mitgliedschaften, Anschriften, Bankverbindungen, Mandate, Beitragsvereinbarungen), samt Änderungsprotokoll. Einstellungen, Beitragsarten, Konten und Rollen bleiben, also kann der Echtlauf danach gleich neu laufen. Dasselbe geht in der Oberfläche unter Verwaltung › Abnahme › Zurücksetzen. Nach der Abnahme geht beides nicht mehr.

```bash
php artisan fundus:zuruecksetzen --konto=admin@example.org --vorschau   # zeigt nur, was gelöscht würde
php artisan fundus:zuruecksetzen --konto=admin@example.org              # fragt nach dem Wort ZURÜCKSETZEN
```

Das Konto braucht das Recht „Vereinsparameter ändern“ oder „Benutzer verwalten“ und steht im Vermerk der Betriebsphase. `fundus:zuruecksetzen alles` löscht zusätzlich alle Einstellungen.

**Voraussetzungen** (Einrichtung): eine Mitgliedsart und eine regelmäßige Beitragsart, **gültig ab vor dem frühesten Eintritt in der Datei**, sowie ein Beitragssatz (Mindestbeitrag) für den Beitragsstart. Der Befehl nennt vorhandene Mitgliedsarten, wenn der Name nicht passt, und warnt im Bericht, wenn eine Art zu spät beginnt.

| Option | Bedeutung |
|---|---|
| `--letzter-lauf=JJJJ-MM-TT` | Datum des letzten Lastschriftlaufs im Altsystem. Ohne Angabe bleibt die Nutzung der Mandate unbekannt, und der Bericht warnt. |
| `--beitrag-ab=2027-01-01` | „gilt ab“ der Beitragsvereinbarungen (Vorgabe: Start des neuen Kassenbuchs). Zieht Fundus schon den laufenden Jahresbeitrag ein, den Jahresbeginn angeben, z. B. `--beitrag-ab=2026-01-01`. Bei späterem Eintritt beginnt die Vereinbarung am Eintritt. Ist das Mandat erst danach erteilt, beginnt sie mit Überweisung und wechselt am Erteilungstag auf Lastschrift (Meldung `mandat_spaeter`); der Beitragslauf liest die Zahlweise am Fälligkeitstag und zieht dann schon per Lastschrift ein |
| `--stichtag=` | Importtag (Vorgabe: heute) für Merkmalswerte und die Löschfrist-Prüfung |
| `--art-person=`, `--art-organisation=` | Mitgliedsart für Personen bzw. Organisationen (Vorgabe „Mitglied“) |
| `--beitragsart=` | Beitragsart der Vereinbarungen (Vorgabe „Mitgliedsbeitrag“) |
| `--austritt-folgetag` | „Austritt“ ist der erste Tag ohne Mitgliedschaft. Vorgabe: letzter Tag der Mitgliedschaft |
| `--zahlmerkmal="alter Wert=lastschrift\|ueberweisung\|bar\|befreit"` | Wertetabelle für *Zahlmerkmal*, mehrfach möglich |
| `--bericht=datei.csv` | Prüfliste als CSV (Semikolon, UTF-8 mit BOM): eine Zeile je Meldung, mit echten Daten. Daneben entsteht die teilbare Fassung `datei-teilbar.md` |
| `--teilbar=datei.md` | nur die teilbare Fassung speichern (oder unter einem anderen Namen) |
| `--ersteller=mail@verein.de` | Benutzer (E-Mail-Adresse des Kontos), in dessen Namen die Mitteilungen an zusammengefasste Mitglieder und an Mitglieder mit ergänztem Mandat im [Ausgang](../handbuch/post-und-dokumente.md#ausgang) liegen. Er gibt sie frei und bekommt die Erinnerung. Ohne Angabe entstehen keine Mitteilungen (Klärung `mitteilung_fehlt`) |

## Teilbare Fassung des Prüfprotokolls

Fachkonzept 6.5, Schritt 2: Die Prüfliste enthält echte Mitgliederdaten und darf das Haus nicht verlassen. Um Formatfragen zum Altsystem trotzdem mit anderen klären zu können, schreibt der Befehl eine **teilbare Fassung** als Markdown (`App\Altdaten\TeilbareFassung`). Sie enthält nur:

- die Zähler des Prüfberichts (Ergebnis, Abgleich, Austrittsdaten nach Tag.Monat),
- die Werte von *Zahlmerkmal*, *Beträge* und *Land* mit Anzahl (Klartext, ohne Personenbezug),
- die **Formen** von PersNr, PLZ, HausNr, IBAN, BIC, Mandatsreferenz und den Datumsspalten mit Anzahl (z. B. „9999 (Zahl)“ → 12, „99999“ → 980),
- je Prüfgrund die Anzahl und bis zu drei **anonymisierte Beispielzeilen** mit verschiedenen Meldungstexten.

Die Anonymisierung (`App\Altdaten\Anonymisierung`) erhält die Form: Buchstaben werden „X“/„x“, Ziffern „9“, Satz- und Leerzeichen bleiben („Q 7, 24“ → „X 9, 99“). Mitgliedsnummern werden zu Ersatznummern E1, E2 … (dieselbe Nummer bleibt dieselbe Ersatznummer). Datumsangaben behalten Format und Reihenfolge, werden aber um einen zufälligen, im Protokoll gleichen Versatz von 4 bis 20 ganzen Jahren (Vielfaches von 4, damit ein 29.02. gültig bleibt) verschoben. Tag und Monat bleiben, weil gerade sie die Formatfrage sind und die Austrittsdaten nach Tag.Monat ohnehin gezählt werden; aus dieser Zählung ließe sich ein Versatz in Tagen zurückrechnen. Die Daten der Einstellungen (Stichtag, Beitragsstart, letzter Lauf) bleiben. Excel-Zahlen tragen den Zusatz „(Zahl)“, damit sichtbar bleibt, ob z. B. eine Postleitzahl als Zahl ankam. Excel-Datumszahlen und Datumswerte erscheinen verschoben als TT.MM.JJJJ ohne Zusatz, weil die Zahl selbst beim Lesen nichts sagt; wie die Zelle ankam, zeigt die Zählung „Formen“ („(Datumszelle aus Excel)“). Gesetzesverweise in Erklärtexten („Art. 14“, „§ 31a“) werden nie maskiert. Titel und Briefanrede behalten Anredewörter („Sehr geehrte Frau Dr. Xxxxx“), auch wenn eine Meldung sie zitiert; Anredewörter wie „Frau“, „Herr“, „Familie“ werden in Meldungstexten nie maskiert. Der Hinweis erscheint nur als „(Text, 42 Zeichen)“. Der Dateiname des Exports wird weggelassen.

Die Meldungstexte zitieren Werte der Person. Darum werden zitierte Werte („…“) maskiert, außer sie stammen aus einer Klartext-Spalte; Mitgliedsnummern und Daten im Fließtext werden ersetzt bzw. verschoben, und jedes Wort, das in einer personenbezogenen Spalte der Zeile vorkommt, wird maskiert. Das fängt auch Fehlertexte der Datenbank ab.

## Was mit jeder Spalte passiert

Die Spalten werden an der Überschrift erkannt (Groß-/Kleinschreibung und Umlaute egal, die Reihenfolge auch). XLSX-Zellen werden roh gelesen: Excel macht aus Postleitzahlen und Hausnummern Zahlen, aus Datumszellen Seriennummern und aus Beträgen Text; `Bereinigung` bringt alles in Form. CSV darf UTF-8 oder Windows-1252 sein und mit Semikolon, Komma oder Tabulator getrennt.

| Altsystem | Regel im Code |
|---|---|
| PersNr | wird die Mitgliedsnummer (`mitgliedschaft.mitgliedsnummer` ist frei beschreibbar, nur eindeutig und positiv). Danach wird die Sequenz über die höchste Nummer gestellt, neue Nummern folgen ab Maximum + 1. Zusätzlich Merkmal „Nr. im Altsystem“. |
| Name, Vorname, Titel | Ohne Vorname: Organisation (Klärung, wenn keine Rechtsform oder typisches Wort erkannt wird). **Familien- und Paareinträge** (mit „und“, „u.“, „&“, „+“, „Familie“, „Eheleute“ im Namen oder in der Briefanrede) werden **eine** Mitgliedschaft (Fachkonzept 21.1 Nr. 54; eine Familienmitgliedschaft gibt die Satzung des Beispielvereins nicht her). Der **Vorname wird 1:1 übernommen**, auch wenn er mehrere Personen nennt („Renate & Wolf“); Fundus teilt ihn nicht auf und bereinigt ihn nicht (19.11.2026). Vom Namen fallen nur „Familie“, „Fam.“, „Eheleute“ am Anfang weg (`Bereinigung::ohneFamilienwort`), sonst bleibt auch er unverändert. Die Briefanrede an Familie oder Paar bleibt als abweichende Briefanrede; Hinweis `familie`. Ohne Vorname („Familie Muster“, „Karl u. Lisa Beispiel“) wird nicht geraten und nichts aufgeteilt: Die Zeile wird als **Familie** (Partnertyp Familie, eine Mitgliedschaft, eine Stimme) mit dem Namen aus dem Altsystem übernommen, Hinweis `familie_ohne_vorname`; die Person wird in Fundus nachgetragen. |
| BriefAnrede | Frau/Herr daraus; lässt sich keins ableiten, wird die neutrale Anrede **„Person“** eingetragen (Hinweis `anrede_unklar`; Briefe beginnen dann mit „Guten Tag Vorname Nachname“). Stimmt sie mit der Standardanrede überein, bleibt das Feld leer. Bei Familieneinträgen bleibt die Briefanrede („Sehr geehrte Familie Muster“) als abweichende Briefanrede der Person; dass sich Frau oder Herr daraus nicht ableiten lässt, ist dann kein Klärungsfall. |
| Land, PLZ, Ort | Land → Ländercode (leer = DE). Die Schreibweisen („D“, „Deutschland“, „Schweiz“, „Grossbritanien“ …) stehen im Vereinsparameter **„Länder-Schreibweisen im Altdatenimport“** (`altdaten.laender`, Verwaltung › Einrichtung, Bereich Mitglieder) als „Schreibweise=Code; …“; Groß-/Kleinschreibung, ß/ss und Punkte am Rand zählen nicht. Ein zweibuchstabiger Code geht auch ohne Eintrag (Hinweis). Unbekannte Schreibweise: Klärung `land_unbekannt`; dann den Parameter ergänzen und den Probelauf wiederholen. Deutsche PLZ auf 5 Stellen aufgefüllt (Hinweis). Fehlt Ort oder PLZ oder ist das Land unbekannt: Klärung, Anschrift nicht übernommen. Gar keine Anschrift: nur ein Hinweis, das Mitglied kommt ohne Anschrift. |
| Strasse, HausNr, StrasseHausNr | Steht die Hausnummer schon im Feld Strasse („Hauptstr. 12“) und ist HausNr leer oder gleich, wird sie dort abgetrennt (kein Widerspruch). Sind Strasse und HausNr gefüllt, gelten sie; sonst wird am letzten Teil getrennt, der mit einer Ziffer beginnt. Mannheimer Quadrate (Buchstabe A–U ohne I und J, Zahl 1–8) werden erkannt: „Q 7, 24“, „N 3 15“ und „Q7,24“ ergeben „Q 7“ und „24“. Postfach hat keine Hausnummer. Widerspruch zwischen beiden Darstellungen: Klärung. Straße ohne Hausnummer: Anschrift wird ohne Hausnummer übernommen, Klärung `hausnummer_fehlt`. |
| eMail | mehrere durch `;` `,` Leerzeichen getrennt, Dubletten ohne Beachtung der Schreibweise zusammengefasst, ungültige: Klärung |
| KontoInhaber, IBAN, BIC | IBAN mit Prüfziffer (Fehler: Klärung, keine Bankverbindung, kein Mandat). BIC ohne Leerzeichen. Als dasselbe wie das Mitglied gilt der Kontoinhaber, wenn er alle Namensteile des Mitglieds enthält („Müller, Hans“) oder nur aus dem Namen des Mitglieds mit dem ganzen Nachnamen besteht („Müller“, „Müller, H.“, „Hans Müller“; bei einem Paar im Vornamen „Renate & Wolf Muster“ auch „Renate Muster“ oder „Muster, Wolf“); im echten Probelauf stand oft nur der Nachname. Weicht der Kontoinhaber vom Mitglied ab, steht er als Text „Kontoinhaber, falls abweichend“ an der Bankverbindung des Mitglieds (Hinweis `kontoinhaber_abweichend` im Prüfbericht); einen Partner „nur Zahler“ legt der Import nicht an. Ein Konto, mehrere Mandate des Mitglieds. |
| MandatsRef, MandatsDat | Referenz unverändert, wiederkehrend, Papier, Fassung „Übernahme aus FIRMA&VEREIN“. Fehlt das Datum: Eintritt, mit Klärung. Doppelte Referenz: Das erste Mandat behält sie, das zweite bekommt eine neue Referenz nach `lastschrift.mandatsreferenz_format` (eine Klärung `referenz_neu` mit alter und neuer Referenz und der Zeile, in der die alte zuerst steht). Die bisherige Referenz steht am Mandat (`bisherige_mandatsreferenz`, Mandatsänderung); die nächste Vorabankündigung nennt neue und bisherige Referenz (Grund „Mandatsänderung“, Platzhalter `mandatsaenderung`, 8.2). Das Mandat gilt als noch nie genutzt, die erste Lastschrift darauf ist eine Erstlastschrift. |
| Zahlmerkmal | Wertetabelle `Zeilenpruefung::ZAHLMERKMALE`; bekannt ist nur „Abwicklung über Konto“ (Lastschrift), die übrigen Einträge sind Vermutungen. „Nichtzahler“ gilt als beitragsfrei (Hinweis `zahlmerkmal_nichtzahler`). Unbekannt oder fehlend: Klärung; die Zahlweise wird aus dem Mandat abgeleitet (Überweisung bei fehlendem Mandat und fehlender IBAN nur als Hinweis `zahlweise_abgeleitet`, Lastschrift als Klärung). Lastschrift mit gültiger IBAN, aber ohne Mandatsreferenz: Ein unterschriebenes Mandat liegt vor (21.11.2026), der Import **ergänzt** es mit einer neuen Referenz nach `lastschrift.mandatsreferenz_format`, Mandatsdatum wie oben, noch nie genutzt (Klärung `mandat_ergaenzt`, Zähler „Mandate ergänzt“). Das Mitglied bekommt eine Mitteilung mit Referenz und Betrag (siehe unten). Lastschrift ohne gültige IBAN: Beitragsvereinbarung mit Zahlweise Lastschrift **ohne Mandat**, Klärung `lastschrift_ohne_mandat`; das Mandat wird in Fundus nachgeholt (bis dahin Klärungsfall im Beitragslauf). |
| Beträge | als Jahresbetrag. Mehrere verschiedene Werte: Klärung, keine Vereinbarung. 0: Befreiung (Klärung). Unter Mindestbeitrag oder festes Beitragsmodell mit abweichendem Betrag: Meldung vom Dienst, nicht geraten. |
| Eintritt | Mitgliedschaft aktiv ab Eintritt. Fehlt er oder ist er unlesbar, wird die Zeile trotzdem übernommen: Eintritt ist dann der Vereinsparameter **„Eintritt bei fehlendem Eintrittsdatum im Altdatenimport“** (`altdaten.eintritt_ersatz`, Vorgabe 01.01.2025), Klärung `eintritt_ersatz`; das richtige Datum wird in Fundus berichtigt. |
| Kündigung, Austritt | Kündigung = Eingang, Austritt wirkt am Folgetag (Annahme „letzter Tag“; der Bericht zählt, auf welche Tage die Austritte fallen, zur Gegenprobe). Austritt ohne Kündigung: Grund „unbekannt (Übernahme)“. Kündigung ohne Austritt: Austritt nach Satzung vorgeschlagen. Das Kündigungsdatum ist im Altsystem mal der Eingang, mal der Tag der Erfassung (20.11.2026): Liegt es vor dem Austritt, wird es Eingang der Kündigung am Status „beendet“; liegt es nicht davor oder ist es unlesbar, wird es **Notiz am Partner** (Klärung `kuendigung_nach_austritt` bzw. `kuendigung_unlesbar`), der Grund bleibt „unbekannt“. **Austritt aus der Datei** (Importregel 20.11.2026): Die Beitragsvereinbarung endet zum Austritt und das Mandat wird ab dem Austritt widerrufen, Grund „Mitgliedschaft beendet (Altsystem)“ (Hinweis `mandat_beendet`, Zähler „davon wegen Austritt widerrufen“); das ist derselbe Schritt wie in der Prüfliste „Nach Austritt“. Ein Austritt, den Fundus nur aus der Kündigung berechnet (`austritt_vorgeschlagen`), ändert am Mandat nichts, weil er noch zu klären ist und ein Widerruf endgültig ist. |
| Hinweis | wird **Notiz am Partner** (Fachkonzept 6.5, 20.11.2026): Text „Hinweis aus dem Altsystem:“ und der Freitext mit seinen Zeilenumbrüchen, Datum = Importtag, Sichtbarkeit intern. Hinweis `hinweis_als_notiz` im Prüfbericht, ohne den Text. Was darin eigentlich Struktur ist („verstorben“, „nur Brief“, „zahlt für …“), wird danach in Fundus nachgetragen. Ehemalige, die nur anonym übernommen werden, bekommen keine Notiz. |
| LieferantenNr | Merkmal „Lieferantennummer (Altsystem)“ |

**Ehemalige.** Läuft ihre Löschfrist (17.4, wie in der Löschliste) schon bei der Übernahme ab, werden sie nur anonym übernommen („Anonymisiert / Altmitglied <Nummer>“, Eintritt, Austritt, Mitgliedsart); die Nummer bleibt reserviert. Die übrigen Ehemaligen kommen mit Stammdaten, aber ohne Bankverbindung, Mandat und Beitragsvereinbarung, wenn ihre Mitgliedschaft vor dem Beitragsstart endet.

## Dieselbe Person mehrfach Mitglied

Im Altsystem sind manche Eltern je Kind einmal Mitglied (21.11.2026). Fundus legt dafür **einen** Partner an (`App\Altdaten\Dubletten`):

- **Erkannt** wird dieselbe Person an gleichem Vor- und Nachnamen (ohne Beachtung der Schreibweise) und zusätzlich mindestens einem gemeinsamen Merkmal: gleiche Anschrift (Straße, Hausnummer, PLZ), gleiche IBAN oder eine gleiche E-Mail-Adresse. Nur Personenzeilen ohne Fehler; Organisationen, Familieneinträge und Ehemalige, die nur noch anonym übernommen würden, nicht. Gleicher Name ohne gemeinsames Merkmal: Klärung `dublette_verdacht`, nicht zusammengefasst.
- **Eine Mitgliedschaft** je zusammenhängendem Zeitraum: Zeilen, die sich überschneiden oder lückenlos aneinander anschließen, werden eine Mitgliedschaft unter der niedrigsten PersNr, mit dem frühesten Eintritt und dem Ende der am längsten laufenden Zeile. Getrennte Zeiträume bleiben eigene Mitgliedschaften desselben Partners (ein Partner hat nie zwei laufende).
- **Beitrag** ist die Summe der Beiträge aller Zeilen, die am Beitragsstart laufen; **Konto und Mandat** kommen von der Zeile, die per Lastschrift mit Mandat zahlt (niedrigste PersNr zuerst). Die übrigen Mandate werden nicht angelegt, weil es nur noch einen Beitrag gibt. Alle E-Mail-Adressen und Hinweise werden übernommen.
- **Nachvollziehbar:** Klärung `zusammengefasst` an der Hauptzeile, Hinweis `aufgegangen` an den übrigen; das Merkmal „Nr. im Altsystem“ nennt alle PersNr, und eine Notiz am Partner listet je zusammengefasster Zeile Eintritt, Beitrag und Mandat. Zähler „zusammengefasst“ im Ergebnis.

**Mitteilung an das Mitglied.** Wer zusammengefasst wurde oder ein ergänztes Mandat bekam und am Beitragsstart Mitglied ist, bekommt eine Mitteilung (Zweck `uebernahme_mitteilung`, Pflichtkommunikation; Mustertext „Mitteilung zur Übernahme aus dem Altsystem“) mit Mitgliedsnummer, dem zusammengefassten Jahresbeitrag und gegebenenfalls Mandatsreferenz, Gläubiger-ID und der **gekürzten** IBAN (`DE89 **** 3000`). Sie wird im Echtlauf erzeugt, liegt im Ausgang und geht erst nach der Freigabe hinaus (`--ersteller`). Fehlt die Vorlage für den Kanal, meldet der Bericht `mitteilung_fehlt`. Die Mitteilung bekommt nur Werte (`bisherige_mitgliedsnummern`, `jahresbeitrag`, `mandatsreferenz`, `mandatsreferenz_neu`, `entfallene_mandatsreferenzen`, `bisherige_mandatsreferenz` und die Einzugswerte); die Sätze dazu stehen als Bedingungen in der Vorlage (23.11.2026). Läuft am ersten Termin eine jährliche Lastschrift-Vereinbarung über das Mandat und nutzt der Verein Dauerankündigungen (`lastschrift.dauerankuendigung`), ist die Mitteilung zugleich **Dauer-Vorabankündigung** wie die Begrüßung bei der Aufnahme (21.11.2026): Sie nennt Betrag und Termin („jährlich am 01.12., erstmals am …“, erster Fälligkeitstag ab Beitragsstart, der vom Importtag aus den Vorlauf einhält), und Fundus vermerkt sie als Vorabankündigung ohne Lauf. Sie zählt erst nach der Freigabe im Ausgang; bis dahin kündigt der Lastschriftlauf selbst an. Sonst kündigt wie immer der Beitragslauf an.

## Abgleich

Der Bericht zählt beide Seiten zum Beitragsstart (`--beitrag-ab`, Vorgabe 01.01.2027): laufende Mitglieder (wer zum 31.12. austritt, ist übernommen, zählt aber nicht mit), Lastschriftzahler mit Mandat (laut Datei: Zahlweise Lastschrift; in Fundus: Beitragsvereinbarung mit Lastschrift und Mandat) und die Summe der Jahresbeiträge. Unter der Tabelle stehen die Gründe der Prüfliste, die eine Differenz bei den Lastschriftzahlern erklären (z. B. `lastschrift_ohne_mandat`), und die Zahl der Mandate mit neuer Referenz. „Mandate angelegt“ steht weiter im Ergebnis, zählt aber auch Mandate von Rechnungszahlern.

## Fehler und Klärung

Jede Meldung hat eine Stufe und einen Code, die der Bericht zählt:

- **fehler**: Die Zeile (oder der Teil, z. B. die Mitgliedschaft) wird nicht übernommen, bis der Fehler behoben ist.
- **klaerung**: Übernommen, aber ein Mensch soll hinsehen (Prüfliste).
- **hinweis**: nur zur Kenntnis.

Fehler in der Mitgliedschaft rollen die Zeile ganz zurück (Savepoint). Danach wird der Savepoint in beiden Fällen freigegeben (`SavepointFreigabe`), damit der Lauf nicht mit jeder Zeile langsamer wird. Fehler bei Bankverbindung, Mandat oder Beitragsvereinbarung lassen das Mitglied bestehen und kommen als Klärung auf die Liste.

## Nach der Übernahme: Dateien löschen

Exportdatei, Prüfliste (`pruefliste.csv`) und Prüfprotokoll enthalten echte Mitgliederdaten: Namen, Anschriften, bei der Exportdatei auch IBANs. In der Prüfliste ist eine ungültige IBAN nur gekürzt genannt (erste und letzte vier Zeichen). Fundus legt Prüfliste und Protokoll mit Rechten 0600 ab. Nach der Kontrolle gehören die Dateien gelöscht, sonst landen sie in jedem Abbild der VM (Sicherheitsprüfung 19.11.2026, M5). Der Befehl nennt das am Ende einer Übernahme:

```bash
shred -u import/* 2>/dev/null || rm -f import/*
```

Lagen Dateien ersatzweise im Container (`storage/app`, rootless Docker), dort ebenso löschen: `docker compose exec app sh -c 'rm -f storage/app/pruef*'`.

## Offene Punkte (Fachkonzept O11)

Die Formatfragen (*Zahlmerkmal*, *Beträge* mit mehreren Werten, Bedeutung von *Austritt*) sind mit dem echten Probelauf vom 19.11.2026 geklärt; Restfälle werden übernommen und auf der Prüfliste geführt (siehe oben). Offen bleibt:

- Die gefilterte Exportdatei als Dokument ablegen (6.5, Schritt 4) und die anonyme Statistik der übersprungenen Ehemaligen als eigene Auswertung sind nicht Teil dieses Befehls. Der Bericht zählt die Ehemaligen nach Austrittsjahr.
- Die Adressprüfung (18.7) läuft danach als Massenabgleich über die übernommenen Anschriften (Mannheimer Quadrate werden dort gesondert geprüft).
- Das Mandat verfeinern mit der pain.008-Datei des letzten Laufs (Abgleich über die Mandatsreferenz) bleibt möglich, falls das Datum des letzten Laufs nicht reicht.
