## 21. Offene Punkte und nächste Schritte

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - 21.1: Entscheidungen des Vereins Nr. 1 bis 56, jeweils mit „umgesetzt in“. Verbindliche Quelle, bevor eine Frage erneut gestellt wird.
> - 21.2: Einrichtungs-Checkliste E1 bis E22 mit Stand des Beispielvereins.
> - 21.3: offene Konzeptpunkte O11 bis O22 (O14 und O15 sind nicht vergeben; O11, O16 und O19 erledigt).
> - 21.4: Gesamtpaket (keine Ausbaustufen) und Bau-Reihenfolge. 21.5: nächste Schritte.

### 21.1 Entscheidungen des Vereins (Beginn 17.11.2026, seither fortgeschrieben)
Die offenen Fragen aus v0.5 sind beantwortet. Seit v0.8 sind die vereinsspezifischen Antworten **Startwerte des Beispielvereins** in den Vereinsparametern (5.12) und keine festen Eigenschaften des Systems:

| Nr. | Frage | Entscheidung | Umgesetzt in |
|---|---|---|---|
| 1 | Login | Zwei-Faktor optional für alle; Pflicht für alle Verwaltungskonten (seit v0.13, Nr. 36) | 17.5 |
| 2 | Datenschutzordnung, Verarbeitungsverzeichnis | beides vorhanden | 2.2, 17.2 |
| 3 | Aufnahme | Freigabe durch eine berechtigte Person (Antwort vom 16.11.2026). Die Satzung lässt den Vorstand entscheiden; er überträgt die Freigabe durch Beschluss (Beschluss steht aus, O22) | 6.2 |
| 4 | Beitragsordnung | Beitrag frei wählbar mit Mindestbeitrag | 7.2 |
| 5 | Beiträge bestätigungsfähig? | ja; Bestätigung für Beiträge aber optional, nicht automatisch an alle | 9.2 |
| 6 | Förderrichtlinie | keine vorhanden; Konzept schlägt eine vor | 13.9 |
| 7 | Löschfristen | gesetzliche Fristen vorschlagen | 17.4 |
| 8, 11 | Betrieb | durch den Kassenwart im Auftrag des Vorstands, ohne AV-Vertrag (Nr. 29) | 17.6, 18.2, 19 |
| 9 | Altdaten | Mitglieder mit Eintritts- und Austrittsdaten übernehmen | 6.5 |
| 10 | Steuerberatung, Export | keine Steuerberatung; Jahresberichte für Finanzamt und Kassenprüfung, kein DATEV | 10.14 |
| 12 | Hierarchien | vielleicht später; offenhalten, nicht bauen; seit v0.12 entfallen (Nr. 30) | 5.11 |
| 13 | Sphäre Bankgebühren | je Fall wählbar, mit einstellbarem Standard | 10.4 |
| 14 | Geldkonten | Girokonto, Kündigungsgeld 90 Tage, Barkasse | 10.9 |
| 15 | Rücklagen, Kleinunternehmer | Rücklagen nach § 62 AO vorhanden; Verein ist **Kleinunternehmer nach § 19 UStG**, Vereinswert `rechnung.steuerstatus` = Kleinunternehmer; die Software sieht weiter beide Fälle vor | 10.9, 7.9, 5.4.0 |
| 16 | Start Kassenbuch | zum 1.1. ohne Vorjahre, mit Eröffnungssalden | 10.8 |
| 17 | Haushaltsplan | keiner vorhanden; Funktion vorsehen | 10.12 |
| 18 | Auslagen, Ehrenamtspauschale | Auslagen werden erstattet; Ehrenamtspauschalen werden **nicht** gezahlt (Schalter aus, bleibt konfigurierbar) | 10.13 |
| 19 | Rechnungen | regelmäßig (Sponsoring, Anzeigen, Gebühren); Rechnungen und E-Rechnung voll ausbauen | 7.9 |
| 20 | Inventar | bei der Schule, mit Leihverträgen | 10.15 |
| 21 | Freie Merkmale und Gruppen | frei anlegbar, keine Vorgaben | 5.4.1 |
| 22 | Zahlungswege | Lastschrift, Überweisung, Bargeld bei Festen (Barkasse); kein PayPal | 9.1, 10.7 |
| 23 | Offsite-Sicherung | verschlüsselt in der Cloud, Schlüssel beim Vorstand | 18.2 |
| 24 | Brauchen wir Bitemporalität wirklich? | Nein: eine fachliche Zeitachse (Gültigkeit) plus lückenloses Änderungsprotokoll | 3.9, 5.3 |
| 25 | Vereinsregeln fest im Konzept? | Nein: alles Vereinsspezifische ist ein zeitabhängiger Vereinsparameter mit Vorgabe, weil sich Werte ändern und andere Fördervereine die Anwendung nutzen sollen | 5.12, 21.2 |
| 26 | Welches Postfach nutzt Fundus? | Eigenes Vereinspostfach mit eigener Domain bei einem EU-Anbieter; das Schul-Postfach leitet nur weiter | 11.6, E17 |
| 27 | Stufe 1 verkleinern (Review)? | *Überholt durch Nr. 37:* Es gibt keine Stufen mehr | 21.4 |
| 28 | Dürfen Einzelpersonen Fördergeld bekommen? | Nein: Fördergeld nur an Schule bzw. Schulträger und gemeinnützige Körperschaften; Einzelpersonen dürfen beantragen, Umsetzung über die Schule oder als Sachförderung | 13.9, I40 |
| 29 | Wie wird Fundus betrieben? | Durch den Kassenwart im Auftrag des Vorstands, auf eigener Hardware; der Verein ist Verantwortlicher, kein AV-Vertrag nötig; Vorstandsbeschluss und Übergaberegel | 17.6 |
| 30 | Mandantenfähigkeit? | Entfällt: eine Installation je Verein; andere Vereine betreiben eigene Installationen | 5.11, G11 |
| 31 | Wie stimmen Online-Teilnehmer einer hybriden MV ab? | Über ein externes Abstimmungswerkzeug; Fundus erfasst Teilnahme und Ergebnis | 14.1, 20 |
| 32 | SEPA-Mandat online ohne Unterschrift? | Zulässig; der Verein trägt das Erstattungsrisiko bewusst, Fundus speichert den Nachweis | 8.2 |
| 33 | Wie bekommen Mitglieder den Beitragsnachweis fürs Finanzamt? | Vereinfachter Nachweis: Pflichttext auf Beitragsinformation und Vorabankündigung; Bestätigung nur auf Wunsch oder über 300 € | 9.2 |
| 34 | Vorabankündigung bei gleichem Betrag? | Einmalig als Dauerankündigung, neu nur bei Änderung | 8.3 |
| 35 | Spendenaufrufe per E-Mail an Mitglieder? | Nur mit Einwilligung (Double-Opt-in) | 11.2, I53 |
| 36 | Ist die Verwaltungsoberfläche aus dem Internet erreichbar? | Ja, von Anfang an (Entscheidung im Technikkonzept); dafür Zwei-Faktor-Pflicht für alle Verwaltungskonten | 17.5, I42 |
| 37 | Ausbaustufen? | Nein: Fundus ist ein Gesamtpaket und geht als Ganzes in Betrieb; es gibt nur eine Bau-Reihenfolge nach fachlichen Abhängigkeiten | 21.4 |
| 38 | Regelwerke und Formulare hinterlegen? | Ja, versioniert mit Wortlaut, Beschluss und Gültigkeit; Vorgänge speichern die Fassung, nach der sie entstanden sind | 12.5 |
| 39 | Mindestbeitrag und Mitgliedsarten? | Derzeit eine Mitgliedsart, Mindestbeitrag 12 € im Jahr; frei konfigurierbar mit „gilt ab“ | 7.2, 5.12 |
| 40 | Rhythmus und anteiliger Beitrag? | Jährlich; bei Eintritt im Jahr der volle Jahresbeitrag; frei konfigurierbar | 7.3, 5.12 |
| 41 | Sphären bei Festen (Standgebühren, Mietkosten)? | Aufteilung nach Schlüssel als Standard; Schlüssel konfigurierbar und je Buchung änderbar | 10.5 |
| 42 | Start des Kassenbuchs? | Geschäftsjahr 2027 ab 01.01.2027; bis zur Inbetriebnahme (geplant Ende Februar/März 2027) Excel, danach Nacherfassung in Fundus als Regelfall; kein vorgezogener Kassenbuch-Betrieb | 10.8 |
| 43 | Klassifizierungsvorschläge? | An; externer Dienst erlaubt, nur EU-Anbieter mit AV-Vertrag; der Mensch bestätigt immer | 11.9 |
| 44 | Externes Ablageziel? | Nextcloud des Vereins (21.11.2026), Klartext, nur schreiben mit Löschliste, Import-Ordner | 18.5 |
| 45 | Lizenz von Fundus? | EUPL-1.2 | 18.6, O12 |
| 46 | Technikstack? | Laravel 13 mit Filament und PostgreSQL 18 (Einzelheiten in `docs/technik/architektur.md`) | 21.5 |
| 47 | Woher kommt die Excel-Vorlage für das Kassenbuch 2027? | Fundus exportiert sie selbst, aus einer Vorab-Installation, im selben Kassenbuch-Tabellenformat wie Export und Takeout; die Nacherfassung liest dieses Format wieder ein | 10.8, 18.3, 18.4 |
| 48 | Dürfen Rollen kombiniert werden? | Ja, frei, auch Kassenwart mit Administrator und Betreiber. Einzige Unvereinbarkeit: Kassenführung und Kassenprüfung für denselben Zeitraum (I62). Vier-Augen-Freigaben bleiben je Vorgang mit zwei verschiedenen Personen (I63) | 4.2, 4.3, 5.7 |
| 49 | Welche Vier-Augen-Freigaben verlangt der Verein? | Jede Freigabe einzeln einstellbar mit „gilt ab“; Lastschriftlauf ohne Freigabe, dafür Nachkontrolle an den Vorsitz (I64); übrige zunächst wie Plattform-Vorgabe (an) | 4.2, 5.12 |
| 50 | Wie viel soll einstellbar sein? | So viel wie möglich: jeder fachliche Wert als Vereinsparameter mit „gilt ab“, gesetzliche Werte bringen Updates mit; fest nur die Liste „Was fest bleibt und warum“ | 1.2, 5.12, 19.1 |
| 51 | Anschriften prüfen? | Ja, mit einem **eigenen Adressverzeichnis** in der Fundus-Datenbank auf Basis OpenStreetMap, bundesweit (E-55; löst Photon ab), kein Google und kein öffentlicher Dienst. Vorschläge beim Eingeben und Massenabgleich mit Klärungsliste, nie automatisch überschrieben; Fundus funktioniert auch ohne den Dienst | 18.7, 6.5, 5.12 |
| 52 | Was aus der Altsoftware FIRMA&VEREIN übernehmen? | Sechs Alltagsideen (Auswahl 18.11.2026): Arbeitslisten am Stück, Auswahl in Klartext, Prüfliste „Beitrag nicht erhebbar“, Soll-Liste mit Abstimmsumme, Verwendungszweck-Vorlage mit Längenprüfung, Hinderungsgründe auf der Löschliste. Weitere Ideen: Haushaltsversand, „Probe an mich“ und Ansicht „Wer bekommt was?“ **gestrichen**; Mitgliederentwicklung **erledigt** (Statistik vorhanden) | 6.4, 7.4, 8.3, 17.4, 20 |
| 53 | Was folgt aus der Satzung? | Keine Ehrenamtspauschale (Schalter aus), Mindestalter 18, Umlauf nur mit Zustimmung aller Vorstandsmitglieder, Schulleitung und Stellvertretung als geborene Stimmberechtigte der MV, Name, Anschrift und Geburtsjahr beim Austritt sofort aus dem Verzeichnis; übrige Satzungswerte als Startwerte in 5.12 | 5.12, 6.1, 10.13, 12.3, 14.1, 17.4 |
| 54 | Wie werden Familien- und Paareinträge aus dem Altsystem übernommen? | Die im Vornamen genannte Person ist Mitglied; „Familie“ oder die Paaranrede bleibt Briefanrede. Familienmitgliedschaft erst nach Satzungsänderung | 6.5, 6.6 |
| 55 | Dürfen Briefe und Mails vor dem Versand bearbeitet werden? (Grundsatzentscheidung E-48) | Ja, im Ausgang bis zur Freigabe oder zum Verwerfen (Betreff und Text), danach unveränderlich; Mahnungen und Vorabankündigungen zählen erst nach der Freigabe, Mahnabstand ab Freigabetag; überholte Nachrichten nicht freigebbar; Pflichtangaben bleiben erhalten; mit zweiter Person geben weder Ersteller noch Bearbeiter frei | 5.4.8, 7.7, 8.3, 11.3 |
| 56 | Dürfen nicht zugeordnete E-Mails im Eingang gelöscht werden? (Entscheidung E-49) | Ja, samt abgelegten Anhängen, wenn Status neu und weder bestätigter Partner, Beleg, Antwort, Weiterleitung noch eingeordneter oder verwendeter Anhang; Grund Pflicht, Nachweis bleibt; Message-ID aus dem Vereinspostfach bleibt gespeichert | 11.6, 11.7 |
| 57 | Gelten die technischen Grundsatzentscheidungen E-47 und E-51 bis E-55? | Ja, alle entschieden; Wortlaut in `docs/technik/entscheidungen.md` | 3.8, 5.4.2, 11.5, 18.7, 19.2 |

### 21.2 Einrichtungs-Checkliste (je Verein)
Was ein Verein beim Einrichten selbst entscheiden oder bestätigen muss. Das System führt als Assistent durch diese Liste, und jeder Punkt setzt Vereinsparameter (5.12). Solange ein Pflichtpunkt offen ist, bleibt der Verein „in Einrichtung“ (I33). Die rechte Spalte zeigt den Stand beim Beispielverein; **fett** ist, was dort noch zu entscheiden ist. Die früheren offenen Punkte O1 bis O10 sind in dieser Liste aufgegangen.

| Nr. | Punkt | Plattform-Vorgabe | Beispielverein |
|---|---|---|---|
| E1 | Vereinsstammdaten: Name, Sitz, Registergericht und -nummer, Anschrift, Erscheinungsbild (Logo, Briefbogen), begünstigte Einrichtung(en), **Impressum** | – | bekannt, zu erfassen; Logo hochladen; **Impressum erstellen** |
| E2 | Gemeinnützigkeit: Finanzamt, Steuernummer, Freistellungsbescheid, Anzeige maschineller Zuwendungsbestätigungen | – | zu erfassen; **Anzeige klären** |
| E3 | Umsatzsteuerlicher Status | ungeklärt | **geklärt: Kleinunternehmer nach § 19 UStG**; in `rechnung.steuerstatus` eintragen (Software-Vorgabe bleibt „ungeklärt“, 5.12) |
| E4 | Satzung als Regelwerksfassung erfassen (12.5) und Satzungsparameter bestätigen: Kündigung, Mehrheiten und Quorum, Zählweise Befangener, Umlaufverfahren, Einladungsfrist und ihr Beginn, Form der MV, Vollmachten, hybride oder virtuelle MV, Vergütung des Vorstands, Amtsfortführung bis zur Neuwahl, Aufnahme-, Ausschluss- und Streichungsverfahren, Umlage, Mindestalter, geborene Stimmberechtigte, Ämterhäufung, Löschung beim Austritt | gesetzlicher Regelfall (5.12) | Satzung ausgewertet, Startwerte in 5.12 eingetragen; hybride MV mit externem Abstimmungswerkzeug entschieden; **offen: Anhörung und Frist beim Ausschluss, Streichung, Amtsfortführung, Zählweise Befangener** |
| E5 | Beitragsmodell, Mitgliedsarten, Fest- oder Mindestbeiträge, Rhythmen, anteiliger Beitrag, Fälligkeit | fester Beitrag, jährlich, voller Beitrag | frei ab Mindestbeitrag; eine Mitgliedsart, Mindestbeitrag 12 € je Jahr, jährlich, voller Jahresbeitrag bei Eintritt; **Fälligkeit aus dem Altsystem übernehmen** |
| E6 | Beiträge zuwendungsbestätigungsfähig? Bestätigung für Beiträge automatisch, auf Wunsch oder nie; Pflichttext für den vereinfachten Nachweis | nein; auf Wunsch; Pflichttext an | ja; auf Wunsch; vereinfachter Nachweis als Normalweg (entschieden) |
| E7 | Gläubiger-ID, Vereinsname wie bei der Bank geführt, Vorlauf der Vorabankündigung, Dauerankündigung, Online-Mandate; mit der Hausbank: Formatversionen, Einreichungsvorlauf, Inkassovereinbarung und Einreicherlimit | 14 Tage; Dauerankündigung ja; Online-Mandate ja | Gläubiger-ID vorhanden; Dauerankündigung und Online-Mandate entschieden; **Formate, Vorlauf und Limit mit der Hausbank klären** und Vorlauf und Limit als Vereinsparameter eintragen (8.1) |
| E8 | Geschäftsjahr, Startjahr des Kassenbuchs, Geldkonten mit Eröffnungssalden, Kontoauszugsformat je Konto | Kalenderjahr, CAMT.053 | Kalenderjahr, Start 01.01.2027 mit Excel-Übergangszeit und Nacherfassung (10.8), drei Konten; **vor dem 01.01.2027 in einer Vorab-Installation einrichten (Geldkonten und Belegnummernformat), daraus die Kassenbuch-Vorlage exportieren; Belegnummern 2027 im Fundus-Format vergeben, Eröffnungssalden zum 31.12.2026 und Format offen** |
| E9 | Kategorien, Standard-Sphären und Aufteilungsschlüssel | Muster-Kategorien | Bankgebühren Vermögensverwaltung; Standgebühren und Mietkosten bei Festen nach Schlüssel „Fest“; **Startwerte für die Kassenbuch-Vorlage genügen; Anteile des Schlüssels jederzeit festlegbar und mit „gilt ab“ änderbar** |
| E10 | Förderstufen (Förderrichtlinie) | Vorschlag 13.9 | **Beschluss des Vorstands offen** |
| E11 | Erstattungsregeln und Ehrenamtspauschale | 0,30 € je km, 50 € ohne Absprache | keine Pauschalen (Schalter aus); **Erstattungsregeln beschließen** (Voraussetzung für Aufwandsspenden) |
| E12 | Aufbewahrungs- und Löschfristen | Vorschlag 17.4 | **Beschluss des Vorstands offen**, mit der Datenschutzordnung abgleichen; **Aufbewahrung der Kontoauszüge (8 oder 10 Jahre) mit dem Finanzamt klären** |
| E13 | Datenschutz: Datenschutzbeauftragter, Datenschutzhinweise, Aufsichtsbehörde, Rolle Datenschutz, Schwellwertprüfung zur Folgenabschätzung, gemeinsame Verantwortlichkeit mit dem Schulträger (Art. 26) | keiner, Muster, Zwei-Faktor für alle Verwaltungskonten (fest) | Datenschutzordnung vorhanden; **Datenschutzhinweise erstellen, Datenschutzbeauftragten klären** (vermutlich nicht nötig), **Schwellwertprüfung erstellen, Art. 26 mit dem Schulträger klären** |
| E14 | Funktionsschalter (Rechnungen, Haushaltsplan, Inventar, Veranstaltungen, Zahlungsdienste, Rücklagen, Ehrenamtspauschale) | siehe 5.12 | alle an außer Zahlungsdienste (nicht gebaut) und Ehrenamtspauschale (ohne Wirkung); der Haushaltsplan muss eingeschaltet werden (Vorgabe aus) |
| E15 | Rollen und erste Benutzer; Freigaben (Vier-Augen) je Aktion | Rollen frei kombinierbar, nur Kasse und Kassenprüfung unvereinbar (I62); alle Freigaben an | zu vergeben; eine Person ist Kassenwart, Administrator und Betreiber zugleich; Freigabe Lastschriftlauf **aus**, übrige Freigaben **mit dem Vorstand klären** |
| E16 | Altdatenübernahme: Wertetabellen (Mitgliedsart, Zahlweise), Übernahmestichtag | – | Wertetabelle Zahlmerkmal geklärt (6.5); erster Probelauf: fast alle Zeilen übernommen, einzelne Fehler und Klärungsfälle; Familien- und Paareinträge: genannte Person ist Mitglied (21.1 Nr. 54); zweiter Probelauf: Abgleich geht auf; Restfälle (Familie ohne Vorname, fehlender Eintritt, Lastschrift ohne Mandat, unklare Anrede, Straße ohne Hausnummer) werden übernommen und in Fundus nachgearbeitet (6.5); **offen: Übernahmestichtag** |
| E17 | E-Mail-Postfach: eigenes Vereinspostfach oder Postfach der begünstigten Einrichtung, Freigabe der Anmeldung, Versand darüber ja/nein, Vereinbarung mit dem Betreiber des Postfachs | keines | eigenes Vereinspostfach entschieden; **Anbieter in der EU und Domain wählen, AV-Vertrag schließen**, Weiterleitung vom Schul-Postfach einrichten |
| E18 | Dokumentklassen und Klassifizierungsvorschläge (an/aus, externer Dienst ja/nein) | Muster, Vorschläge aus | Vorschläge an, externer Dienst erlaubt; **EU-Anbieter wählen, AV-Vertrag schließen, Schwellwertprüfung wiederholen** |
| E19 | Externes Ablageziel: Adresse, Ablageplan, ausgeschlossene Dokumentklassen, lesbare Sicherung im Klartext oder verschlüsselt | keines | Nextcloud des Vereins, lesbare Sicherung im Klartext (seit 21.11.2026, 21.1 Nr. 44); **Ablageplan festlegen, Nextcloud in den Betriebsbeschluss aufnehmen** |
| E20 | Betrieb: Vorstandsbeschluss zum Betrieb (17.6), benannte Vertretung, Eigentum des Vereins an Domain, Postfach und Sicherungskonto, Versicherung des Vorstands, erster Ausfalltest | – | **offen** |
| E21 | Externes Abstimmungswerkzeug für hybride MV: Auswahl, Auftragsverarbeitungsvertrag | keines | **auswählen** |
| E22 | Regelwerke und Formulare erfassen: Satzung, Beitragsordnung, Datenschutzordnung, Geschäftsordnung des Vorstands, Förderrichtlinie und Erstattungsordnung (nach Beschluss), Datenschutzhinweise, Impressum; Formulare aus den Mustern übernehmen und anpassen | Musterformulare; keine Regelwerke | Satzung und Datenschutzordnung vorhanden, zu erfassen; **Förderrichtlinie und Erstattungsordnung nach Beschluss**; **Formulare anpassen** |

### 21.3 Offene Punkte zum Konzept
Was nicht einzelne Werte eines Vereins betrifft, sondern das Konzept selbst:

| Nr. | Punkt | Betrifft |
|---|---|---|
| O11 | ~~**Musterexport aus dem Altsystem**: Werte von *Zahlmerkmal*, Format von *Beträge*, Bedeutung von *Austritt* (letzter Tag oder Folgetag), Bedarf für *LieferantenNr*, Datum des letzten Lastschriftlaufs. Klärung über die teilbare Fassung des Prüfprotokolls aus einem Probelauf mit dem echten Export (6.5)~~ **Erledigt 19.11.2026** über die teilbare Fassung des Prüfprotokolls (6.5) | 6.5 |
| O12 | **Nutzung durch andere Fördervereine**: Jeder Verein betreibt eine eigene Installation (5.11). Entschieden ist die Lizenz: **EUPL-1.2** (21.1 Nr. 45). Offen sind Paket und Installationsanleitung, wer Updates und Plattform-Vorgaben (z. B. neue Grenzwerte) bereitstellt und wie Fragen anderer Vereine beantwortet werden. Betreibt jemand Installationen für fremde Vereine, ist er dort Auftragsverarbeiter (Vertrag, Haftung, Versicherung). Dazu gehören die Lizenzverträglichkeit der Abhängigkeiten (19.1) und, falls Fundus je gegen Geld weitergegeben wird, die Pflichten aus dem Cyber Resilience Act. | 5.11, 17.6, 18.6 |
| O13 | **Vorlagenpakete** für neue Vereine: Reichen die Plattform-Vorgaben aus 5.12, oder soll es Pakete je Vereinsart geben (z. B. Schulförderverein, Kita-Förderverein)? | 5.12 |
| O16 | **Review-Befunde**: in v0.13 erledigt. Alle fachlichen Befunde aus dem Review sind eingearbeitet. Offen bleiben die Rückfragen an Finanzamt, Hausbank, Schulträger und Datenschutzberatung; sie stehen als Punkte des Beispielvereins in 21.2. Die Befunde zu Technikdokumenten und Mockup werden dort bearbeitet. | mehrere |
| O17 | **Dauerspende per Lastschrift** (F5): Zurückgestellt (27.11.2026), nicht gebaut. | 9, 8 |
| O18 | **Löschfrist für Bankdaten bei offenen Auszahlungen** (28.11.2026): `bankverbindung_loeschbar_ab` berücksichtigt noch keine offene Auslage und keine offene Förder-Auszahlung. Eine wiederverwendete Bankverbindung mit abgelaufenem Mandat könnte deshalb vor der Überweisung geleert werden. | 10.13, 13.7, 17.4 |
| O19 | ~~**Eigenes Adressverzeichnis statt Photon**~~ **erledigt in v1.20** (gebaut, E-55; beschrieben in 18.7). Bisheriger Text: (bundesweit): Machbarkeit geprüft. Verzeichnis PLZ → Ort/Ortsteil → Straße → Hausnummern aus dem OSM-Auszug als eigenes Schema in der Fundus-Datenbank, bundesweit gut 300 MB, ohne Koordinaten; Hausnummern je Straße als Text. Klare Gründe (Hausnummer unbekannt, Straße nicht in dieser PLZ, PLZ passt nicht zum Ort, Straße gibt es im Ort nicht, Ort unbekannt); Gebiet, Umkreis und Randerkennung entfallen. | 18.7 |
| O20 | **Fehlertolerante Personensuche** (Idee aus dem Bau E-55, 30.11.2026, nicht beauftragt): Die Trigramm-Suche (`pg_trgm`), die jetzt für das Adressverzeichnis in der Datenbank ist, könnte auch die Personensuche fehlertolerant machen („Schmitt“ findet „Schmidt“) und die Dublettenprüfung verbessern. Nicht gebaut. | 6.4 |
| O21 | **Minderjährige** (22.12.2026): 6.6 ist bis auf das Mindestalter nicht gebaut und bleibt es vorerst; die Vorgabe des Mindestalters ist 18. Offen: Es lassen sich Schülerinnen und Schüler als Partner führen; dafür die Schwellwertprüfung wiederholen. | 6.6, 17.7 |
| O22 | **Aufnahme durch den Vorstand** (22.12.2026): Nach der Satzung entscheidet der Vorstand über jede Aufnahme; eine Übertragung auf einzelne Personen regelt sie nicht. In Fundus genügt die Freigabe durch eine berechtigte Person. **Entschieden:** Der Vorstand überträgt die Freigabe; an Fundus ändert sich nichts. Noch zu tun: den Beschluss fassen und in Fundus mit Dauerwirkung erfassen (12.4). Er nennt die berechtigten Rollen und regelt, ob auch Ablehnungen übertragen sind (Begründung und Beschwerde nach der Satzung). Ob die Satzung die Übertragung trägt, ist rechtlich nicht geprüft; die Satzungsänderung 2027 kann sie ausdrücklich zulassen. | 5.12, 6.2 |
| O23 | **Förderideen-Plattform** (2.12.2026), Aufgaben des Vereins: den Eintrag im Verzeichnis von Verarbeitungstätigkeiten für die Plattform anlegen (Hoster, Löschfrist nach der Übergabe); prüfen, ob die Satzung Umlaufbeschlüsse mit Mehrheit erlaubt. Solange im Umlauf alle zustimmen müssen, verlangt jede Übernahme ohne Zustimmung aller eine Bestätigung. | 13.3, 12.3, 17.6 |

### 21.4 Gesamtpaket und Bau-Reihenfolge
**Entscheidung des Beispielvereins (17.11.2026): Es gibt keine Ausbaustufen.** Fundus wird als ein Gesamtpaket gebaut und erst in Betrieb genommen, wenn alle Teile dieses Konzepts fertig sind (21.1 Nr. 37). Ausgenommen ist nur, was das Konzept ausdrücklich ausschließt (Kapitel 20).

Die Teile hängen aber fachlich voneinander ab. Für die Entwicklung gilt deshalb diese **Bau-Reihenfolge**. Sie ist eine Arbeitsreihenfolge und keine Liefer- oder Inbetriebnahmestufe:

| Reihenfolge | Teil | Warum zuerst bzw. danach |
|---|---|---|
| 1 | **Fundament:** Gültigkeitszeit und Änderungsprotokoll mit Prüfkette, Vereinsparameter, Partner und Mitgliedschaft, Rollen und Rechte mit Zwei-Faktor, Dokumente (DMS-Kern) | Alles andere baut darauf auf; nachträglich einzubauen wäre sehr teuer. |
| nach 1, vor der Altdatenübernahme | **Adressprüfung** mit eigenem Adressverzeichnis (18.7) | Der Massenabgleich soll die Altdaten im Probebetrieb bereinigen; die Vorschläge beim Eingeben brauchen nur Partner und Anschrift. Kann parallel zu 2 entstehen. |
| 2 | **Kassenbuch** mit Geldkonten, Belegen und Sphären | Einzige Quelle für Geldbewegungen; Beiträge, Lastschrift, Spenden, Auslagen und Förderungen buchen hinein. |
| 3 | **Beiträge, Rechnungen, SEPA-Lastschrift**, Zahlungsabgleich, Mahnwesen | Brauchen Mitgliedschaft und Kassenbuch. |
| 4 | **Kommunikation:** Vorlagen, Kanalwahl, Postfach, Briefstapel | Wird von Vorabankündigung, Mahnung, Einladung und Bescheiden gebraucht. Der Kern sollte deshalb parallel zu 3 entstehen. |
| 5 | **Posteingang, Einordnen, Klassifizierung, externe Ablage** | Brauchen Dokumente und die Fachobjekte, die Vorgänge ändern. |
| 6 | **Vorstand, Anträge, Förderung, Haushaltsplan** | Brauchen Gremien, Beschlüsse und Kassenbuch. |
| 7 | **Spenden und Zuwendungsbestätigungen, Versammlungen, Veranstaltungen, Inventar, Auslagen** | Brauchen Kassenbuch, Kommunikation und Gremien. |
| 8 | **Portal und öffentliche Formulare**, persönlicher Export, Berichte | Zeigen und erfassen, was die Fachteile bereitstellen. |
| durchgehend | Datenschutzvorfälle, Betroffenenanfragen, Löschkonzept, Datensicherung und Ausfalltest, Impressum und Datenschutzhinweise, Altdatenübernahme, Dokumentationspflichten nach 19.1 | Begleiten jeden Teil von Anfang an. |

**Zeitpunkt der Inbetriebnahme:** Das Kassenbuch beginnt immer mit einem Geschäftsjahr (10.8). Geht das Gesamtpaket im Laufe des Jahres in Betrieb, wird das Kassenbuch ab Jahresbeginn nacherfasst; beim Beispielverein ist das der Regelfall für 2027 (Inbetriebnahme geplant Ende Februar bzw. März 2027). Vorher läuft ein vollständiger Probebetrieb mit übernommenen Altdaten (6.5) und einem Probe-Lastschriftlauf ohne Einreichung.

### 21.5 Nächste Schritte
Mit dem Finanzamt Verfahren und Wortlaut der Zuwendungsbestätigungen sowie die Förderrichtlinie abstimmen (9.2, 13.9). Für den Beispielverein die offenen Punkte der Einrichtungs-Checkliste (21.2) klären; Förderrichtlinie, Löschfristen und Erstattungsregeln vom Vorstand beschließen lassen. Mit der Hausbank Formate, Vorlauf, Online-Mandate und Limit klären (E7), mit dem Schulträger die Frage der gemeinsamen Verantwortlichkeit (E13). Das Konzept selbst hängt davon nicht mehr ab.

---

