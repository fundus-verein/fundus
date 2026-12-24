### 5.12 Vereinsparameter: Vereinsspezifisches ist Einstellung

> **Kurzfassung 5.12** (zum Einlesen; verbindlich ist der Text darunter)
> - Alles Vereinsspezifische ist ein **Vereinsparameter** mit „gilt ab“ und Grundlage. Drei Arten: Einzelwert, Regelliste, Funktionsschalter. Leitlinie: so viel wie möglich einstellbar.
> - Abgegrenzt davon sind gesetzliche Werte (kommen mit Updates) und Betriebseinstellungen der Installation.
> - Neun Regeln, unter anderem: Es gilt der Wert am Stichtag des Vorgangs, Ergebnisse speichern die verwendeten Werte, Zukunftswerte sind normal, Rückwirkung braucht Begründung, jeder Wert nennt seine Grundlage (I31), Leitplanken begrenzen Werte (I32), Vorgaben bleiben erkennbar (I33).
> - Die große Parameterübersicht nennt je Parameter die Plattform-Vorgabe und den Wert des Beispielvereins. Vor einem neuen Parameter hier nachsehen.
> - Am Ende: abschließende Liste „Was fest bleibt und warum“ und der Einrichtungsassistent. Die historische Tabelle „Was vorher fest im Konzept stand“ steht im Anhang 23.3.

**Warum.** Bis v0.7 standen viele Antworten des Vereins direkt im Konzept: Aufnahme ohne Vorstandsbeschluss, Kündigung zum Jahresende, Beitrag frei ab Mindestbeitrag, Kassenbuch ab 1.1., Girokonto plus Kündigungsgeld plus Barkasse, Förderstufen bis 300 € und so weiter. Das hat zwei Schwächen. Erstens ändern sich solche Werte: Die Satzung wird geändert, die MV erhöht den Mindestbeitrag, der Vorstand beschließt eine neue Förderrichtlinie. Zweitens soll die Anwendung auch anderen Fördervereinen dienen können, und die haben andere Satzungen, andere Konten und andere Beitragsmodelle. Deshalb gilt seit v0.8 (Grundsatz G13): Alles, was ein Verein selbst regelt, ist eine **Einstellung mit Gültigkeitszeit**, keine Eigenschaft des Programms. Die bisherigen Entscheidungen des Vereins sind die **Startwerte des ersten Vereins** (im Folgenden „Beispielverein“).

**Drei Arten von Einstellungen.**

| Art | Was | Beispiele | Wo im Modell |
|---|---|---|---|
| **Einzelwert** | ein Wert je Verein und Zeitraum | Kündigungsfrist, Einladungsfrist der MV, umsatzsteuerlicher Status, Kilometersatz | Parameterwert (unten) |
| **Regelliste** | mehrere gleichartige Einträge, jeder mit eigener Gültigkeit | Mitgliedsarten mit Mindestbeitrag, Förderstufen, Aufbewahrungsfristen, Mahnstufen, Mehrheitsregeln je Gremium | eigener Katalog (G7), z. B. Beitragssatz, Förderstufe, Aufbewahrungsfrist |
| **Funktionsschalter** | ein Teil des Systems an oder aus | Rechnungen, Haushaltsplan, Ehrenamtspauschale, Inventar, Veranstaltungen, Zahlungsdienste, Rücklagen | Parameterwert vom Typ Ja/Nein |

*Abgrenzung nach oben:* **Gesetzliche und Regelwerks-Werte** (steuerliche Grenzwerte, SEPA-Fristen, gesetzliche Mindest-Aufbewahrungsfristen) setzt nicht der Verein. Sie kommen als zeitabhängige Vereinsparameter mit den Updates der Software (10.16); einen getrennten Plattformkatalog gibt es nicht. **Gesetzliche Werte gelten automatisch** ab ihrem Gültigkeitsdatum, sobald das Update eingespielt ist; der Verein bestätigt nur die Kenntnisnahme (Hinweis auf der Startseite bis zur Bestätigung). Abweichen kann er nur dort, wo das Gesetz Spielraum lässt. *Warum:* Ein Verein, der eine Aktualisierung übersieht, soll nicht mit veralteten Grenzen rechnen.

*Plattform-Vorgaben* für Vereinsentscheidungen (z. B. Löschfristen, Förderstufen, Mustertexte, Muster für Impressum und Datenschutzhinweise) sind dagegen **unverbindliche Muster**. Sie erleichtern den Start, ersetzen aber keine Prüfung durch den Verein und keine Rechts- oder Steuerberatung.

*Abgrenzung nach unten:* **Betriebseinstellungen der Installation** (Sicherungsziel, Schlüssel, Mailserver, Quelle des Adressverzeichnisses, Betreiber) gehören nicht zu den Vereinsparametern, sondern zur Installation (17.6, 18.2). Die **Quelle des Adressverzeichnisses** ist der Ort des Photon-Dumps, aus dem Fundus sein eigenes Verzeichnis im Datenbankschema `adressen` lädt; sie steht in der Betriebskonfiguration (`.env`: `ADRESSVERZEICHNIS_QUELLE`). Einen laufenden Photon-Dienst gibt es nicht mehr (18.7). Auch sie sind einstellbar und nicht fest im Code, z. B. Rhythmus und Empfänger der Prüfkette (5.3), Häufigkeit und Generationen der Sicherung, Rhythmus des Ausfalltests und Frist für den Hinweis bei fehlendem Test (18.6), Übergabefrist beim Betreiberwechsel (17.6). Sie werden protokolliert wie Vereinsparameter.

**Entitäten** (ergänzen 5.4.0):

| Entität | Art | Merkmale | Hinweise |
|---|---|---|---|
| **Parameterdefinition** | K (Plattform) | Schlüssel* (unveränderlich), Bereich*, Bezeichnung*, Erklärtext*, Werttyp* (Betrag, Anzahl, Frist, Datum, Auswahl, Ja/Nein, Text, Verweis auf Partner oder Dokument), erlaubte Werte bzw. Leitplanken*, Plattform-Vorgabe, Herkunft der Vorgabe (Gesetz, Regelwerk, übliche Praxis, Annahme), Stichtagsregel* (welches Datum eines Vorgangs entscheidet), Grundlage erforderlich (keine, Beschluss, Satzung), Pflicht bei Einrichtung (ja/nein) | wird mit der Software ausgeliefert; neue Parameter kommen mit Updates und starten mit ihrer Vorgabe |
| **Parameterwert** | Z | Parameter*, Wert*, Herkunft* (Vorgabe übernommen, vom Verein bestätigt, vom Verein festgelegt), Grundlage (Verweis auf Beschluss 12.4 oder Regelwerksfassung mit Fundstelle, z. B. „Satzung Fassung 3, § 5 Abs. 2“), Kommentar | zeitabhängig; je Parameter keine Überschneidung (I2) |
| *(Regelwerksfassung)* | – | siehe 5.4.6 und 12.5 | die Satzung und die Ordnungen als Fassungen; Parameter mit Satzungs- oder Ordnungsbezug verweisen auf die Fassung, aus der sie stammen |

**Leitlinie: so viel wie möglich einstellbar**. Jeder fachliche Wert ist eine Einstellung und kein Programmcode: Beträge, Fristen, Schwellen, Prozentsätze, Rhythmen, Auswahllisten, Texte, Rollen und Rechte, Freigaben, Empfänger von Meldungen. Dabei gilt:
- **Prüffrage** für jede neue Anforderung: Könnte ein anderer Verein oder dieser Verein später das anders wollen? Wenn ja, wird es ein Parameter mit Plattform-Vorgabe, „gilt ab“ und, wo nötig, Leitplanke.
- **Gesetzliche Werte nie im Code.** Steuerliche Grenzen, SEPA-Fristen, Mindestaufbewahrung und DSGVO-Fristen stehen als Vereinsparameter mit Gültigkeit im Katalog und kommen mit Updates (10.16). Wo das Gesetz es erlaubt, darf der Verein strenger sein (z. B. längere Aufbewahrung, frühere Erinnerung), nie lockerer.
- **Leitplanke statt Verbot.** Wo ein Wert eine Grenze hat, wird die Grenze als Leitplanke hinterlegt und der Wert bleibt innerhalb davon frei.
- **Fest bleibt nur**, was die Integrität der Daten oder eine Rechtspflicht verlangt. Die abschließende Liste steht unten unter „Was fest bleibt und warum“; was dort nicht steht, ist einstellbar.
- **Mahnstufen und Erkennungsregeln als Kataloge:** Die Mahnstufen (7.7) und die Erkennungsregeln mit ihren Stichwörtern je Dokumentklasse (11.7) sind Kataloge, die der Verein selbst pflegt, keine festen Vorgaben.

**Regeln.**
1. **Der Stichtag des Vorgangs entscheidet.** Jeder Vorgang liest den Wert, der an seinem fachlichen Stichtag gilt. Welcher Stichtag das ist, legt die Parameterdefinition fest. Beispiele: Kündigungsfrist → Eingangsdatum der Kündigung; Mindestbeitrag → Leistungszeitraum; Förderstufe → Eingangsdatum des Antrags; Mehrheitsregel → Eröffnung der Abstimmung; Einladungsfrist → Tag der Versammlung.
2. **Ergebnisse speichern die verwendeten Werte** (G6, 3.8 Regel 6). Ein Beitragslauf, eine Abstimmung oder eine Kündigungsbestätigung hält fest, mit welchen Parameterwerten sie entstanden ist. Eine spätere Änderung ändert nichts an abgeschlossenen Vorgängen.
3. **Zukünftige Änderungen sind der Normalfall.** Die MV beschließt am 15.11. einen neuen Mindestbeitrag ab 01.01. (Beispiel 3.5). Der Wert wird mit Gültigkeit ab 01.01. erfasst; bis dahin gilt der alte.
4. **Rückwirkende Änderungen** sind möglich, verlangen eine Begründung und erzeugen Klärungsfälle für die offenen Vorgänge im betroffenen Zeitraum (5.8). Festgeschriebene Ergebnisse bleiben, wie sie sind.
5. **Grundlage nachweisen.** Parameter, die Satzung, Beitragsordnung oder eine Ordnung des Vorstands abbilden, lassen sich nur mit Verweis auf den Beschluss oder die Regelwerksfassung mit Fundstelle ändern (I31, 12.5). So ist jeder Wert begründet und auffindbar.
6. **Leitplanken.** Werte außerhalb der erlaubten Spanne werden abgewiesen, z. B. eine Aufbewahrungsfrist für Buchungsbelege unter der gesetzlichen Frist oder eine Ehrenamtspauschale über dem Grenzwert des Jahres (I32).
7. **Vorgaben bleiben als Vorgaben erkennbar.** Solange ein Pflichtparameter nur die Plattform-Vorgabe trägt und der Verein ihn nicht bestätigt hat, steht er auf der Einrichtungs-Checkliste (21.2). Der Verein wird erst „aktiv“, wenn alle Pflichtparameter bestätigt sind (I33).
8. **Rechte.** Parameter ändert nur der Administrator oder eine dafür berechtigte Vorstandsrolle; finanzielle Parameter mit Vier-Augen-Freigabe, wenn diese eingeschaltet ist (Gruppe „Freigaben“). Das Abschalten einer Freigabe ist selbst eine Änderung eines finanziellen Parameters und wird dem Vorsitz gemeldet. Jede Änderung steht im Änderungsprotokoll (G12).
9. **Export.** Vereinsparameter mit ihrer ganzen Gültigkeitshistorie gehören zum Vereins-Export (18.4) und zum Datenwörterbuch. Ein Verein, der das System wechselt, nimmt seine Regeln mit.

**Parameterübersicht.** Vollständig ist der Katalog (`resources/katalog/vereinsparameter.json`, beschrieben in `docs/technik/vereinsparameter.md`, 248 Parameter am 22.12.2026). Diese Übersicht nennt die fachlich wichtigen; bei einer abweichenden Vorgabe gilt der Katalog. „Fest“ heißt: Das Verhalten ist gebaut, aber nicht einstellbar. „Nicht gebaut“ heißt: Weder Parameter noch Verhalten gibt es. Die Tabelle nennt die Parameter, die das Konzept heute braucht, mit Plattform-Vorgabe und Startwert des Beispielvereins. „Pflicht“ heißt: muss beim Einrichten bestätigt werden. Werte mit **[A]** sind Annahmen und vor Inbetriebnahme zu prüfen; „offen“ heißt, der Beispielverein hat noch nicht entschieden (21.2).

| Parameter | Plattform-Vorgabe | Beispielverein | Pflicht | Kapitel |
|---|---|---|---|---|
| ***Verein und Organisation*** | | | | |
| Vereinsstammdaten (Name, Sitz, Register, Anschrift) | – | zu erfassen | ja | 5.4.0 |
| Absenderzeile im Sichtfenster (`verein.absenderzeile`, Text bis 120 Zeichen; ersetzt Name · Anschrift, zu lange Zeilen werden automatisch bis 6 pt verkleinert) | leer (= Name · Anschrift) | leer | nein | 11.5 |
| Erscheinungsbild (Logo mit Varianten, Briefbogen, Absenderzeile, Akzentfarbe, Schriftgröße in Briefen) | neutrales Muster ohne Logo; Schriftgröße 11 pt (Hausschrift Inter) | Vereinslogo hochladen | nein | 5.4.0, 11.3 |
| Begünstigte Einrichtung(en), z. B. Schule oder Kita (Verweis auf Partner) | – | die geförderte Schule | ja | 10.15, 13, 11 |
| Beginn des Geschäftsjahres | 01.01. | 01.01. | ja | 10.8 |
| Nummernkreise (Mitglieds-, Beschluss-, Antrags-, Rechnungs-, Belegnummer) | Muster je Art | Mitgliedsnummer aus Altsystem weiterführen (6.5) | ja | 6.3, 7.9, 10.6 |
| Absenderadresse und Antwortadresse für E-Mails | – | zu erfassen | ja | 11 |
| Schwelle für Begründungspflicht bei Rückwirkung | 30 Tage | wie Vorgabe | nein | 3.8 |
| ***Gemeinnützigkeit und Steuern*** | | | | |
| Finanzamt, Steuernummer, Freistellungsbescheid (Datum, Zeitraum, begünstigte Zwecke) | – | zu erfassen | ja | 9.2, 10.14 |
| Zuwendungsbestätigungen freigegeben (`spenden.bestaetigung_freigegeben`; bis dahin gesperrt) | nein | offen | ja | 9.2 |
| Maschinelle Zuwendungsbestätigung beim Finanzamt angezeigt (`spenden.bestaetigung_elektronisch`) | nein | offen | ja | 9.2 |
| Umsatzsteuerlicher Status | **ungeklärt** (`rechnung.steuerstatus`); bis zur Auswahl lassen sich keine Rechnungen ausstellen | offen | ja | 7.9 |
| Mitgliedsbeiträge zuwendungsbestätigungsfähig | nein (hängt vom Satzungszweck ab, § 10b Abs. 1 Satz 8 EStG) | ja | ja | 9.2 |
| Zuwendungsbestätigung für Beiträge | nur auf Wunsch | nur auf Wunsch | nein | 9.2 |
| Pflichttext für den vereinfachten Zuwendungsnachweis auf Beitragsinformation und Vorabankündigung | an | an (entschieden 17.11.2026) | nein | 9.2 |
| Rücklagen nach § 62 AO führen (Schalter) | an | an | nein | 10.9 |
| ***Mitgliedschaft*** | | | | |
| Mitgliedsarten (Regelliste) | ordentlich, Familie, Firma/Fördermitglied, Ehrenmitglied; je Art einstellbar, ob sie im öffentlichen Antrag wählbar ist (Ehrenmitglied nicht) | derzeit nur eine Mitgliedsart (ordentliches Mitglied); weitere jederzeit anlegbar | ja | 6.1 |
| Aufnahmeverfahren | **Fest:** Freigabe durch eine berechtigte Person (6.2) | Freigabe durch berechtigte Personen, vom Vorstand **übertragen** (Beschluss steht aus, O22). Nach der Satzung entscheidet der Vorstand über die schriftliche Eintrittserklärung | ja | 6.2 |
| Familienmodell | **Nicht gebaut** (6.6); jede Person ist eigenes Mitglied; vorgesehen: Beitragsgemeinschaft (jede erwachsene Person eigenes Mitglied) | keine Familienmitgliedschaft in der Satzung; jede Person ab 18 ist eigenes Mitglied **[?]** | ja | 6.6 |
| Stimmrecht ab Alter | **Anders gelöst:** Das Stimmrecht hängt an der Mitgliedsart (ja/nein), nicht am Alter; vorgesehen: 18 Jahre **[A]** | jedes Mitglied (Mindestalter ohnehin 18) | ja | 6.6, 14.1 |
| Mindestalter für die Mitgliedschaft natürlicher Personen | **18** (`mitgliedschaft.mindestalter`, **ein Wert für alle Mitgliedsarten**, 0 = keines, vorher 0). Beim Senken warnt Fundus nicht (6.6) | **18 Jahre** (laut Satzung) | ja | 6.1, 6.6 |
| Kündigungsfrist und -termin (Leitplanke: höchstens 2 Jahre, § 39 Abs. 2 BGB) | 3 Monate zum Ende des Geschäftsjahres **[A]** | ohne Frist zum Ende des Geschäftsjahres: eine Kündigung bis einschließlich Dezember gilt noch für das laufende Jahr; so regelt es die Satzung | ja | 6.2 |
| Begründung bei Ablehnung eines Aufnahmeantrags, Beschwerde | **Nicht gebaut** als Parameter; eine Begründung lässt sich eintragen, ist aber keine Pflicht; vorgesehen: nein (gesetzlich nicht nötig); keine Beschwerde | **ja, mit Gründen**; Beschwerde schriftlich binnen 1 Monat ab Zugang beim Vorstand, Entscheidung durch die nächste ordentliche MV (laut Satzung) | nein | 6.2 |
| Ausschlussverfahren: zuständiges Organ, Anhörungsfrist, vereinsinternes Rechtsmittel; Berufungsfrist ab dem Beschluss (`mitgliedschaft.ausschluss_*`) | Vorstand; 2 Wochen Anhörung; Berufung an die MV binnen 1 Monat **[A]** | Vorstand, wenn das Mitglied die Interessen des Vereins schädigt; Berufung an die MV (laut Satzung); Anhörung und Berufungsfrist nicht geregelt, Vorgabe übernehmen **[?]** | ja | 6.2 |
| Streichung von der Mitgliederliste (Voraussetzungen) | nicht vorgesehen | in der Satzung genannt, Voraussetzungen nicht geregelt; vorerst nicht vorgesehen **[?]** | nein | 6.2 |
| Form der Kündigung | **Fest:** Erfasst wird jeder Weg; ob die Form genügt, prüft der Mensch | Textform, gegenüber Vorsitz oder Stellvertretung (laut Satzung) | ja | 6.2 |
| Vorlage an den Vorstand wegen Beitragsrückstand | **Fest:** letzte Mahnstufe (7.7) | laut Satzung | nein | 7.7 |
| ***Beiträge*** | | | | |
| Beitragsmodell | fester Beitrag je Mitgliedsart | frei wählbar ab Mindestbeitrag | ja | 7.2 |
| Fest- bzw. Mindestbeiträge je Mitgliedsart (Regelliste Beitragssatz) | – | Mindestbeitrag 12 € je Jahr | ja | 7.2 |
| Vorschlagsbetrag im Aufnahmeformular | **Nicht gebaut** als Parameter; vorgesehen: keiner | offen | nein | 7.2 |
| Erlaubte Rhythmen | jährlich | jährlich | ja | 7.3 |
| Anteiliger Beitrag bei Eintritt im Jahr | voller Jahresbeitrag | voller Jahresbeitrag | ja | 7.3 |
| Fälligkeit | erster Tag des Beitragszeitraums | aus dem bisherigen Lastschrifttermin (6.5) | ja | 7.4 |
| Stichtag des Beitrags `beitrag.stichtag` (Auswahl „jahresbeginn“ oder „faelligkeit“; finanziell, Grundlage Satzung oder Ordnung, Stichtagsregel Beginn des Beitragsjahres) | jahresbeginn | faelligkeit **[?]** | nein | 7.4 |
| Anhebung bei höherem Mindestbeitrag | **Nicht gebaut** als Parameter; vorgesehen: automatisch, mit Information an das Mitglied | wie Vorgabe **[A]** | nein | 7.2 |
| Aufnahmegebühr | **Nicht gebaut** als Parameter; vorgesehen: keine | keine **[A]** | nein | 7.2 |
| Umlage zulässig (Satzungsgrundlage, Obergrenze) | **Nicht gebaut** als Parameter; vorgesehen: nein | nein (Satzung sieht keine Umlage vor) | nein | 7.2 |
| Mahnstufen (Regelliste: Abstand) | Erinnerung nach 14 Tagen, Mahnung nach weiteren 14 Tagen **[A]**; Mahngebühren sind nicht gebaut (7.7) | wie Vorgabe | nein | 7.7 |
| ***SEPA-Lastschrift*** | | | | |
| Gläubiger-Identifikationsnummer | – | zu erfassen | ja, wenn Lastschrift | 8 |
| Vorlauf der Vorabankündigung | 14 Tage | wie Vorgabe **[A]** | nein | 8.3 |
| Dauer-Vorabankündigung bei gleichem Betrag und Termin | ja | ja (entschieden 17.11.2026) | nein | 8.3 |
| Verwendungszweck-Vorlagen je Beitragsart, Spendenvereinbarung und Rechnung (Platzhalter z. B. Mitgliedsnummer, Rechnungsnummer, Jahr, Leistungszeitraum, Name; die Nummer steht vorn) | „{mitgliedsnummer} {bezug}“ (`lastschrift.verwendungszweck`), eine Vorlage für alle Einzüge | wie Vorgabe **[A]** | nein | 8.3 |
| Online-Mandat ohne Unterschrift zulassen | **Kein eigener Parameter**; vorgesehen: ja, mit gespeichertem Mandatstext und Bestätigung | ja (entschieden 17.11.2026, Risiko bewusst getragen) | ja, wenn Lastschrift | 8.2 |
| Bankformate, Einreichungsvorlauf, Einreicherlimit | Lastschrift pain.008.001.08, Kontoauszug camt.053.001.08 **[?]**; Vorlauf 2 Bankarbeitstage (1 bis 10) | mit der Hausbank klären | ja, wenn Lastschrift | 8.1 |
| Vereinsname, wie bei der Bank geführt | – | zu erfassen | ja | 7.9, 8.1 |
| Rücklastschriftgebühr weiterbelasten | nein | offen | nein | 8.4 |
| Mahnsperre nach Mitteilung zur Rücklastschrift (`lastschrift.ruecklastschrift_mahnsperre_tage`, Tage 0–90, 0 = keine; Stichtag Tag des Anschreibens) | 14 | wie Vorgabe | nein | 8.4 |
| Regelwerkswerte (Mandatsverfall 36 Monate, Erstattungsfristen 8 Wochen und 13 Monate) | kommen mit Updates, für Vereine nicht änderbar | – | – | 8.2, 8.5 |
| Format neuer Mandatsreferenzen (`lastschrift.mandatsreferenz_format`) | „MANDAT-{nummer:6}“ | wie Vorgabe | nein | 8.2 |
| ***Gremien, Beschlüsse, Versammlung*** | | | | |
| Mehrheitsregel und Quorum je Gremium und Beschlussart (Regelliste, mit Stichentscheid bei Stimmengleichheit) | einfache Mehrheit der abgegebenen Stimmen; beschlussfähig, wenn die Hälfte teilnimmt; kein Stichentscheid **[A]** | **Vorstand:** Mehrheit der abgegebenen gültigen Stimmen, bei Gleichheit entscheidet die Sitzungsleitung; beschlussfähig ab 2 Anwesenden, darunter Vorsitz oder Stellvertretung. **MV:** einfache Mehrheit der Erschienenen, bei Gleichheit entscheidet der Vorsitz; Satzungsänderung und Auflösung 2/3 der Erschienenen; kein Quorum | ja | 12.3 |
| Umlaufverfahren | nur gültig, wenn alle Stimmberechtigten in Textform zustimmen (§ 32 Abs. 3 BGB) | Vorstand schriftlich oder per E-Mail, nur wenn **alle Vorstandsmitglieder zustimmen**; entspricht der Vorgabe | ja | 12.3 |
| Zählweise Befangener und nach § 34 BGB Ausgeschlossener | zählen für die Beschlussfähigkeit, nicht für die Mehrheit **[A]** | nicht geregelt, Vorgabe übernehmen **[?]** | nein | 12.3 |
| Amtsfortführung bis zur Neuwahl | ja **[A]** | nicht geregelt (Amtszeit laut Satzung); mit dem Vorstand klären **[?]** | ja | 4.2, 12.1 |
| Mehrere Vorstandsämter in einer Person (Ämterhäufung; betrifft nur Ämter, nicht Rollen in Fundus, 4.2) | **Nicht gebaut** als Parameter; vorgesehen: zulässig | **unzulässig** (laut Satzung) | ja | 12.1, I7 |
| Ladungsfrist für Vorstandssitzungen | **Nicht gebaut** als Parameter; vorgesehen: keine | 2 Wochen, schriftlich, fernmündlich oder elektronisch, möglichst mit Tagesordnung (laut Satzung) | nein | 12.2 |
| Standardfrist im Umlauf | 7 Tage | wie Vorgabe | nein | 12.3 |
| Geheime Abstimmung im Vorstand | **Nicht gebaut** als Parameter; vorgesehen: nein | nein **[A]** | nein | 12.3 |
| Einladungsfrist der MV | 2 Wochen **[A]** | 2 Wochen, mit Ort, Zeit und Tagesordnung (laut Satzung) | ja | 14.1 |
| Beginn der Einladungsfrist | ab Absendung | ab Absendung; die Ladung gilt als zugegangen, wenn sie an die letzte bekannte Adresse gerichtet wurde (laut Satzung) | ja | 14.1 |
| Form der Einladung | **Nicht gebaut** als Parameter; vorgesehen: Textform (E-Mail), Brief für Mitglieder ohne E-Mail | wie Vorgabe | ja | 11.4, 14.1 |
| Frist für Anträge zur MV | 1 Woche vor der MV **[A]** | 3 Tage vor der MV, schriftlich beim Vorsitz (laut Satzung) | nein | 14.1 |
| Form der MV | **Nicht gebaut** als Parameter; vorgesehen: Präsenz, hybrid zulässig (§ 32 Abs. 2 BGB) | Präsenz, hybrid zulässig; Online-Teilnehmer stimmen über ein externes Werkzeug ab (entschieden 17.11.2026) | ja | 14.1 |
| Externes Abstimmungswerkzeug für hybride oder virtuelle MV | keines | auszuwählen | ja, wenn hybrid oder virtuell | 14.1 |
| Stimmrechtsvollmachten (zulässig, Form, Höchstzahl fremder Stimmen je Person) | **höchstens 3** fremde Stimmen je Person (0 bis 20; 0 = keine Vollmachten) | **zulässig**, schriftlich an ein anderes Mitglied, für jede MV gesondert, höchstens 3 fremde Stimmen (laut Satzung) | ja | 14.1 |
| Stichentscheid der Versammlungsleitung bei Stimmengleichheit in der MV (nur einfache Mehrheit) | kein Stichentscheid, Gleichstand ist abgelehnt (§ 32 BGB) | **Vorsitz** entscheidet bei Gleichheit (laut Satzung) | ja | 14.1 |
| Geborene Stimmberechtigte der MV ohne Mitgliedschaft (Regelliste: Funktion, Person als Verweis auf einen Partner, gilt ab) | keine | **Schulleitung und stellvertretende Schulleitung** der begünstigten Schule; je eine Stimme, auch wenn zugleich Mitglied (laut Satzung) | nein | 14.1, I71 |
| Vergütung von Vorstandsmitgliedern zulässig (§ 27 Abs. 3 BGB) | **Nicht gebaut**, weil es keine Pauschalen gibt (10.13); vorgesehen: nein | **nein**: keine Vergütung, Aufwandsentschädigung oder geldwerten Vorteile (laut Satzung); Auslagenersatz bleibt möglich | ja, wenn Pauschalen an den Vorstand | 10.13 |
| ***Anträge und Förderung*** | | | | |
| Förderstufen (Regelliste: Grenzbetrag, entscheidende Rollen, Verfahren, Nachweisfrist) | Vorschlag 13.9 | Vorschlag 13.9, Beschluss offen | ja | 13.9 |
| Zulässige Empfänger von Fördergeld | **Nicht gebaut** (I40, 13.9); vorgesehen: Körperschaften und öffentliche Hand; Einzelpersonen nur gegen Beleg | nur Körperschaften und öffentliche Hand | ja | 13.9 |
| Höchstzahl Kleinförderungen je Antragsteller und Jahr | 3 | wie Vorgabe **[A]** | nein | 13.9 |
| Fördervolumen ohne Festlegung fortschreiben | **Fest: ja**; `foerderung.jahresvolumen` gilt, bis ein neuer Wert eingetragen wird | ja **[A]** | nein | 13.9 |
| Öffentliches Antragsformular (Schalter) | **aus** | an | nein | 13.3 |
| ***Kassenbuch*** | | | | |
| Startjahr des Kassenbuchs | Geschäftsjahr der Einrichtung | 2027 (Start 01.01.2027) | ja | 10.8 |
| Geldkonten (Stammdaten: Art, Kündigungsfrist, Anfangsbestand) | – | Girokonto, Kündigungsgeld 90 Tage, Barkasse | ja | 10.9 |
| Kontoauszugsformat je Geldkonto | CAMT.053 | offen | ja | 10.7 |
| Standard-Sphäre je Kategorie | aus den Muster-Kategorien | Bankgebühren: Vermögensverwaltung; Standgebühren, Mietkosten und gemischte Kosten bei Festen: Aufteilungsschlüssel | ja | 10.4, 10.5 |
| Aufteilungsschlüssel (Regelliste: Bezeichnung, Anteile je Sphäre) | keiner | Schlüssel „Fest“, Anteile **offen** | nein | 10.5 |
| Vier-Augen-Freigabe für Auszahlungen ab (nur wenn die Freigabe „Auszahlungen“ an ist) | **Fest:** immer, wenn die Freigabe an ist | wie Vorgabe **[A]** | nein | 10.13, 13.7 |
| Kassenbericht der Barkasse | an jedem Tag mit Barbewegung, sonst mindestens monatlich | wie Vorgabe | nein | 10.7 |
| Festschreibungsfrist (Leitplanke: höchstens Ende des Folgemonats) | Ende des Folgemonats | wie Vorgabe | ja | 10.8 |
| Bankabruf: Uhrzeiten (`kassenbuch.bankabruf_uhrzeiten`, Text; leer = nur auf Knopfdruck) | 06:30, 18:30 | wie Vorgabe | nein | 10.7 |
| Bankabruf: Zeitraum in Tagen (`kassenbuch.bankabruf_tage`, Ganzzahl 1–90) | 14 | wie Vorgabe | nein | 10.7 |
| Kategorien für Entgelte der Bank, die „Umsatz buchen“ als zweite Zeile vorschlägt (`kassenbuch.kategorie_bankgebuehr`, Text, Bezeichnungen mit Semikolon, es gilt die erste vorhandene; maßgeblich ist der Stand am Buchungstag des Umsatzes) | „Bankgebühr; Bankgebühr Rücklastschrift“ | wie Vorgabe (Beispielverein: Kategorie „Bankgebühr“) | nein | 8.4, 10.4, 10.7 |
| Zahlungsdienste (Schalter) | **Nicht gebaut**; vorgesehen: aus | aus | nein | 9.1, 10.7 |
| Zeitraum für passende Kontoumsätze um das Belegdatum (Tage) | 60 | wie Vorgabe | nein | 10.6.1 |
| Unterschriftsfelder auf dem Eigenbeleg-PDF (`kassenbuch.eigenbeleg_unterschriftsfelder`, Ja/Nein, Stichtag Tag, an dem das PDF entsteht; bei Nein Hinweis „elektronisch in Fundus erstellt, gültig ohne Unterschrift, Nachweis im Änderungsprotokoll“; abgelegte PDFs bleiben unverändert) | Nein **[A]** (papierlos) | wie Vorgabe | nein | 10.6 |
| ***Auslagen und Ehrenamt*** | | | | |
| Auslagenerstattung (Schalter) | an | an | nein | 10.13 |
| Fahrtkostensatz je km | 0,30 € | offen | ja, wenn Auslagen | 10.13 |
| Betrag ohne vorherige Absprache | 50 € **[A]** | offen | ja, wenn Auslagen | 10.13 |
| Einreichungsfrist nach der Ausgabe | **keine** (0; einstellbar bis 36 Monate) | offen | nein | 10.13 |
| Ehrenamtspauschale (Schalter, Höchstbetrag je Person höchstens Grenzwert 10.16) | Parameter vorhanden, **noch ohne Wirkung** (10.13); vorgesehen: aus | **aus** (es werden keine Pauschalen gezahlt; Schalter bleibt) | nein | 10.13 |
| ***Datenschutz*** | | | | |
| Aufbewahrungs- und Löschfristen (Regelliste) | Vorschlag 17.4; gesetzliche Fristen als Untergrenze | Vorschlag 17.4, Beschluss offen | ja | 17.4 |
| Löschung der Verzeichnisdaten beim Austritt (welche Merkmale, wann) | nach der Frist für Mitgliederstammdaten (17.4) | **Name, Anschrift und Geburtsjahr sofort mit Wirksamwerden des Austritts** aus dem Mitgliederverzeichnis; Daten der Kassenverwaltung bis zu 10 Jahre gesperrt aufbewahren (laut Satzung) | nein | 17.4 |
| Datenschutzbeauftragter | **Kein Parameter**; steht in `docs/datenschutz/`; vorgesehen: nicht benannt | offen (vermutlich nicht nötig) | ja | 17.7 |
| Zwei-Faktor-Anmeldung Pflicht | alle Verwaltungskonten (Leitplanke, nicht abwählbar); für Mitglieder wählbar | alle Verwaltungskonten | nein | 17.5 |
| Spendenaufrufe und Werbung per E-Mail | nur mit Einwilligung (Double-Opt-in) | nur mit Einwilligung (entschieden 17.11.2026) | nein | 11.2 |
| Schwellwertprüfung zur Folgenabschätzung (Dokument) | **Kein Parameter**; steht in `docs/datenschutz/`; vorgesehen: Muster | zu erstellen | ja | 17.7, 19.1 |
| Impressum und Datenschutzhinweise (Dokumente, versioniert) | Muster | zu erstellen | ja | 15.4 |
| Zuständige Aufsichtsbehörde und Meldeweg für Datenschutzvorfälle (`datenschutz.aufsichtsbehoerde`) | – | Landesbehörde am Sitz des Vereins | ja | 17.8 |
| Datenschutzhinweise (Dokument, versioniert) | Muster | aus der vorhandenen Datenschutzordnung | ja | 17.7 |
| ***Weitere Module (Schalter)*** | | | | |
| Rechnungen und E-Rechnung (`rechnung.aktiv`) | an | an | nein | 7.9 |
| Zahlungsziel der Rechnung (`rechnung.zahlungsziel_tage`) | 14 Tage | wie Vorgabe | nein | 7.9 |
| Rechnungsnummer (`rechnung.nummer_format`) | „R-{jahr}-{nummer:4}“ | wie Vorgabe | nein | 7.9 |
| GiroCode für Selbstzahler (`kommunikation.girocode_selbstzahler`: auf der Beitragsinformation oder auf allen Pflichtschreiben) | aus | wie Vorgabe | nein | 7.9, 11.3 |
| GiroCode auf Mahnungen, Brief und E-Mail (`kommunikation.girocode_mahnung`) | an | wie Vorgabe | nein | 7.7, 7.9 |
| Haushaltsplan | aus | an | nein | 10.12 |
| Inventar mit Leihverträgen | **an** | an | nein | 10.15 |
| Jährliche Bestandsbestätigung durch den Leihnehmer | an | an **[A]** | nein | 10.15 |
| Veranstaltungen und Helferplanung | an | an | nein | 14.2 |
| Portal: was Mitglieder selbst tun können (je Funktion ein Schalter; Anmeldeweg „Kennwort und Anmeldelink“, „nur Anmeldelink“, „nur Kennwort“) | Vorgaben siehe 15.2 | wie Vorgabe | nein | 15.2 |
| Kategorien, bei denen „Umsatz buchen“ die Geldspende anbietet (`spenden.kategorien`, Text, Kategorien mit Semikolon getrennt; maßgeblich ist der Stand am Buchungsdatum) | „Spenden“ | wie Vorgabe | nein | 9.1, 10.7 |
| Lastschrift-Hinweis im Mail-Fuß an Selbstzahler (`kommunikation.lastschrift_hinweis_mail`, Ja/Nein; Stichtag Versandtag; Bereich Mitgliederportal › Codes) | ja | wie Vorgabe | nein | 11.3, 15.2 |
| Hinweis im nachgesandten Brief (`kommunikation.nachsendung_hinweis`, Text bis 300 Zeichen, Platzhalter `{datum}`, `{email}`; leer = kein Hinweis; Stichtag Tag des Nachsendens; Gruppe Texte › Briefe; 10.12.2026) | „Dieses Schreiben haben wir Ihnen am {datum} bereits per E-Mail an {email} geschickt.“ | wie Vorgabe **[A]** | nein | 11.3 |
| Automatische Nachricht beim Ausschluss (`kommunikation.anlass_ausschluss`) | anbieten | wie Vorgabe | nein | 6.2, 11.3 |
| ***Dokumente, Posteingang, externe Ablage*** | | | | |
| E-Mail-Postfächer (Eingang, Versand) | keines | eigenes Vereinspostfach mit eigener Domain (entschieden 17.11.2026); Anbieter offen | nein | 11.6 |
| Übernommene E-Mails im Postfach | in Ordner „übernommen“ verschieben, nach 90 Tagen löschen | wie Vorgabe | nein | 11.6 |
| Protokoll der Postfachabrufe aufbewahren | 30 Tage (mindestens 7), letzter Abruf bleibt | wie Vorgabe | nein | 11.6, 18.1 |
| Dokumentklassen (Regelliste: Bereich, Sichtbarkeit, Aufbewahrung, externe Ablage) | Muster 11.7 | wie Vorgabe **[A]** | ja | 11.7 |
| Klassifizierungsvorschläge (Schalter) | aus | an | nein | 11.9 |
| Externer Dienst für Vorschläge zulässig | nein | ja: nur Anbieter in der EU mit AV-Vertrag; Anbieter offen | nein | 11.9 |
| KI-Dienst für Dokumente (lokal Tesseract + Ollama / Mistral als EU-Dienst für Seiten und Felder aller Dokumente; je Seite, ungeschwärzt; bis 23.11.2026) | lokal | Mistral OCR, nach AV-Vertrag und Schwellwertprüfung **[A]** | nein | 11.9 |
| KI-Vorschläge: Sicherheit, ab der ein Feld nicht markiert wird (%, 0 bis 100) | 80 **[A]** | 80 | nein | 11.9 |
| Anrede aus dem Vornamen vorschlagen (lokales Modell) | aus | an **[A]** | nein | 11.9 |
| KI im Eingang: Seitengrenzen, Dokumentklasse und Belegfelder vorschlagen (lokales Modell) | aus | an **[A]** | nein | 11.9, 10.6.1 |
| Automatische Ablage von Dokumenten ohne Vorgang ab Sicherheit | **Nicht gebaut**; jeden Vorschlag bestätigt ein Mensch (I35); vorgesehen: aus | offen | nein | 11.9 |
| Externes Ablageziel mit Ablageplan und ausgeschlossenen Dokumentklassen | keines | Nextcloud des Vereins, nur schreiben, Löschliste; Ablageplan nach Bereich/Jahr (21.11.2026) | nein | 18.5 |
| Personennamen in Ablagepfaden | **Anders gelöst:** Vorlage je Bereich; die Vorgabe `ablage.vorlage_mitglieder` **enthält den Namen**; vorgesehen: nein | offen | nein | 18.5 |
| Lesbare Sicherung auf dem Ablageziel (Rhythmus, Generationen, Klartext oder verschlüsselt) | aus; monatlich, 12 Generationen, verschlüsselt | an, **verschlüsselt** (18.5) | nein | 18.5 |
| ***Rollen, Rechte, Anmeldung*** | | | | |
| Rollen und Rechte (Regelliste: eigene Rollen, Rechte je Funktion, feldgenaue Sichtbarkeit; Leitplanke: Prüfrollen nur lesend) | Rechtematrix 4.3 | wie Vorgabe, vom Vorstand festzulegen **[?]** | ja | 4.2, 4.3 |
| Zugriffsdauer der Prüfrollen (Kassenprüfer, Steuerberatung, Betriebsprüfung) | **Kein Parameter**; das Ende der Rolle wird bei der Vergabe eingetragen; vorgesehen: bis 3 Monate nach Ende des Prüfungszeitraums **[A]** | wie Vorgabe | nein | 4.1 |
| Automatische Abmeldung nach Inaktivität (Leitplanke: 5 bis 240 Minuten) | **30 Minuten, ein Wert für Verwaltung und Portal** | wie Vorgabe | nein | 17.5 |
| Zweckangabe bei Exporten ab Personenzahl (`export.zweck_ab_personen`) | mehr als 50 Personen | wie Vorgabe **[A]** | nein | 18.3 |
| Gültigkeit des Download-Links für Komplett-Exporte (`export.link_tage`) | 7 Tage | wie Vorgabe | nein | 18.4 |
| ***Listen und Texte*** | | | | |
| Auswahllisten (Regelliste: Anreden, Kommunikationswege, Beendigungs- und Ablehnungsgründe, Klärungsfallarten, Spendenzwecke, Gruppen u. a.; Leitplanke: Grundwerte, an denen Regeln hängen, sind umbenennbar, aber nicht löschbar) | Musterlisten | wie Vorgabe | nein | 5.4 |
| Texte und Vorlagen (alle Briefe, E-Mails, Formular-, Portal- und Hinweistexte; Leitplanke: gesetzliche Pflichtbestandteile wie amtliches Muster und SEPA-Pflichtangaben bleiben enthalten) | Mustertexte | Muster übernehmen und anpassen | nein | 5.4.8, 11.3 |
| Dublettenprüfung: Vergleichsschärfe (Prozent, ab der Name, Straße und E-Mail als gleich gelten) | 80 % (50–100); verglichene Merkmale Name, Geburtsdatum, E-Mail, Anschrift, IBAN. Die frühere „Empfindlichkeit“ (niedrig/mittel/hoch) ist seit 2.12.2026 ohne Wirkung; „gleicher Name allein genügt“ entfällt (ein Verdacht braucht immer ein gemeinsames Merkmal) | wie Vorgabe | nein | 6.4 |
| Suche: Ähnlichkeit (Prozent, ab der ein Suchfeld auch ähnlich Geschriebenes findet; höher heißt strenger; Schlüssel `suche.aehnlichkeit`, v1.37) | 60 % (30–100) | wie Vorgabe | nein | 19.2 |
| Adressprüfung (Funktionsschalter; Vorschläge beim Eingeben, Massenabgleich; Schwelle, ab der eine Abweichung als „sicher“ oder nur als „unsicher“ gilt; Gebiet, auf das Vorschläge beschränkt werden). Die Quelle des Adressverzeichnisses (`ADRESSVERZEICHNIS_QUELLE`) ist Betriebseinstellung | aus; wenn an: beides, Schwellen nach Erprobung **[A]**, kein Gebiet | **an** | nein | 18.7 |
| ***Fristen, Erinnerungen, Warnschwellen*** | | | | |
| Wiedervorlage vor Volljährigkeit (Alter, Vorlauf) | **Nicht gebaut** (6.6); vorgesehen: 18 Jahre, 4 Wochen vorher | wie Vorgabe | nein | 6.6 |
| Vorwarnung vor Mandatsverfall (Verfall selbst nach Regelwerk) | 3 Monate vorher | wie Vorgabe | nein | 8.2 |
| Wiedervorlage vor Ablauf des Freistellungsbescheids (Ablauf selbst nach § 63 Abs. 5 AO) | 6 Monate vorher | wie Vorgabe | nein | 9.2 |
| Jahreslauf Zuwendungsbestätigungen (Monat, Empfängerkreis) | **Kein Parameter**; der Lauf wird von Hand gestartet; vorgesehen: Januar; alle Spender des Vorjahres | wie Vorgabe | nein | 9.2 |
| Warnschwelle für wGB-Besteuerungsgrenze und Umsatzsteuer-Grenzen | 80 % der Grenze | wie Vorgabe **[A]** | nein | 10.10, 10.14 |
| Markierung einer Überschreitung des Haushaltsansatzes ab | Warnung ab **100 % des Ansatzes** (50 bis 200 %) | wie Vorgabe **[A]** | nein | 10.12 |
| Information des Vorstands über Kleinförderungen | sofort und als Liste zur nächsten Sitzung | wie Vorgabe | nein | 13.9 |
| Erinnerung an Helferdienste | 1 Tag vorher | wie Vorgabe | nein | 14.2 |
| Zusammenfassung „Zu erledigen“ per E-Mail: Rollen mit werktäglicher und mit wöchentlicher Mail, Uhrzeit, Wochentag (jede Person kann im Profil abweichen) | werktags: Kasse, Mitgliederverwaltung; wöchentlich: keine; 7 Uhr; Montag **[A]** | wie Vorgabe | nein | 11.3 |
| Erinnerung bei unbewertetem Datenschutzvorfall (`datenschutz.vorfall_erinnerung_stunden`; Leitplanke: deutlich unter 72 Stunden) | 48 Stunden nach Kenntnis | wie Vorgabe | nein | 17.8 |
| Warnung bei offener Betroffenenanfrage (`datenschutz.anfrage_warnung_tage`; Leitplanke: vor Ablauf der Monatsfrist) | 3 Wochen nach Eingang | wie Vorgabe | nein | 17.3 |
| ***Freigaben (Vier-Augen-Prinzip, 4.2)*** | | | | |
| Freigabe Lastschriftlauf | an | **aus** (beim Verein unüblich; Nachkontrolle an Vorsitz) | ja | 4.2, 8.3 |
| Freigabe Änderung der Bankverbindung des Vereins und der Gläubigerangaben | an | wie Vorgabe **[A]** | ja | 4.2, 5.4.4 |
| Freigabe Auszahlungen und Auslagenerstattungen | an | wie Vorgabe **[A]** | ja | 10.13, 13.7 |
| Freigabe Auszahlung einer Kleinförderung | an | wie Vorgabe **[A]** | ja | 13.9 |
| Freigabe Eigenbeleg | an | wie Vorgabe **[A]** | ja | 10.6 |
| Freigabe Ausbuchung einer Forderung | an | wie Vorgabe **[A]** | ja | 7.10 |
| Freigabe Abschluss des Geschäftsjahres | an | wie Vorgabe **[A]** | ja | 10.8 |
| Freigabe Rollenvergabe an andere | an | wie Vorgabe **[A]** | ja | 4.2 |
| Freigabe Massenlöschung | an | wie Vorgabe **[A]** | ja | 17.4 |
| Freigabe Export mit Bankdaten | **ohne Wirkung** (Parameter bleibt im Katalog) | **ohne Wirkung** (Export ohne Freigabe, jeder Abruf im Zugriffsprotokoll) | ja | 18.3 |
| Freigabe Komplett-Export des Vereins | **ohne Wirkung**, im Katalog aus | **ohne Wirkung** | ja | 18.4 |
| Freigabe Änderung finanzieller Vereinsparameter | an | wie Vorgabe **[A]** | ja | 5.12 |
| Freigabe neue Bankverbindung aus dem Portal (`freigabe.portal_bankverbindung`) | an | wie Vorgabe **[A]** | ja | 15.2 |
| Empfänger der Nachkontrolle (bei abgeschalteter Freigabe) | Vorsitz, bei eigener Aktion die Stellvertretung | wie Vorgabe | ja | 4.2 |

Ein ausgeschalteter Teil verschwindet aus Menüs und Arbeitslisten. Seine Daten bleiben erhalten und sind lesbar; Schalter wirken ab ihrem Gültigkeitsdatum.

**Was vorher fest im Konzept stand (Verallgemeinerung).** Die Gegenüberstellung der früher auf den Beispielverein zugeschnittenen Stellen steht im Anhang 23.3.

**Was fest bleibt und warum.** Abschließende Liste; alles andere ist einstellbar (Leitlinie oben).

| Bleibt fest | Warum |
|---|---|
| Gültigkeitszeit, lückenloses Änderungsprotokoll mit Prüfkette, unveränderliche Ereignisse (3, 5.3) | Kern des Datenmodells; Unveränderbarkeit nach § 146 Abs. 4 AO und GoBD |
| Festschreibung, lückenlose Belegnummern, keine Buchung in abgeschlossenen Jahren (I12, I20, I50; die Festschreibungsfrist selbst ist einstellbar) | GoBD: Vollständigkeit, Unveränderbarkeit, zeitgerechte Erfassung |
| Belegpflicht (I18; Eigenbeleg als Ausweg) | Belegprinzip der GoBD |
| Amtliches Muster der Zuwendungsbestätigung, Ausstellung nur mit gültigem Bescheid (I39), Sachspenden nur einzeln (I49) | § 50 EStDV, § 63 Abs. 5 AO; die Muster selbst kommen mit Updates |
| Gesetzliche und Regelwerks-Werte (steuerliche Grenzen, SEPA-Fristen und Mandatsverfall, Mindestaufbewahrung, DSGVO-Fristen) | setzt nicht der Verein; Vereinsparameter mit Gültigkeit, die ein Update mitbringt, nie im Code; strengere Vereinswerte sind möglich |
| Stimmrechtsausschluss nach § 34 BGB (I44) | zwingendes Recht, nach § 40 BGB nicht durch die Satzung abdingbar |
| Zwei-Faktor-Pflicht für Verwaltungskonten (I42) | Verwaltung ist aus dem Internet erreichbar (Entscheidung des Beispielvereins); Art. 32 DSGVO |
| Kasse und Kassenprüfung für denselben Zeitraum unvereinbar (I62) | Eine Prüfung der eigenen Arbeit wäre wertlos |
| Zwei verschiedene Personen bei eingeschalteter Freigabe (I63), Nachkontrolle bei abgeschalteter Freigabe (I64), keine Selbstvergabe von Rollen (I65) | Mindestkontrolle des internen Kontrollsystems (19.1); ohne sie wäre jede Freigabe abschaltbar, ohne dass es jemand merkt |
| Grundwerte der Statusmodelle (z. B. Mitgliedschaft beantragt, aktiv, ruhend, beendet; Status von Lastschrift, Antrag und Beleg) | Integritätsregeln, Abläufe und Auswertungen hängen daran; Bezeichnungen, Gründe und Unterarten sind einstellbar |

*Warum diese Liste kurz bleibt:* Jeder Eintrag ist eine Schutzregel oder Rechtspflicht. Ein Schalter dafür würde genau die Fehler ermöglichen, vor denen sie schützt. Alles, was nur Gewohnheit oder Vorliebe ist, gehört nicht hierher.

**Einrichtung eines neuen Vereins.** Ein Assistent führt durch die Einrichtungs-Checkliste (21.2). Er übernimmt die Plattform-Vorgaben, zeigt zu jedem Pflichtparameter den Erklärtext und die gesetzliche Grundlage und fragt nur ab, was der Verein selbst entscheiden muss.

---

