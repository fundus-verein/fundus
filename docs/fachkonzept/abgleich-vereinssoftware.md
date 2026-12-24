# Abgleich: Fachkonzept v0.4 gegen gängige Vereinssoftware

Stand: 16.11.2026 · Bezug: [fachkonzept-foerderverein.md](README.md) (v0.4) · Das Fachkonzept selbst wurde **nicht** geändert.

## 1. Kurzfassung

Das Fachkonzept deckt den Kern einer Vereinsverwaltung vollständig ab und geht in mehreren Bereichen deutlich über das hinaus, was die Marktprodukte bewerben (Bitemporalität, Antragsverwaltung mit Externen, Entscheidungsdatenbank, Kassenbuch mit Sphäre je Buchungszeile, Rücklagen, Löschkonzept).

Für einen Förderverein mit ~1.000 Mitgliedern fehlen aber einige Dinge, die in **jeder** Broschüre stehen und im Alltag gebraucht werden. Die fünf wichtigsten:

1. **Freie Merkmale und Gruppen** an Partnern (z. B. „Schule/Klasse des Kindes“, „Helfer Schulfest“). Alle Produkte haben das, das Konzept nicht.
2. **Allgemeine Ausgangsrechnungen** (Sponsoring, Standgebühren, Anzeigen) mit Rechnungsnummernkreis und E-Rechnung. Das Konzept kennt Forderungen nur für Beiträge.
3. **Auslagenerstattung** für Vorstand und Helfer (Antrag mit Beleg, Freigabe, Auszahlung), ggf. Ehrenamtspauschale.
4. **Projekte/Kostenstellen und Haushaltsplan** (Plan-Ist) über die Fördertöpfe hinaus, z. B. „Schulfest 2027“ oder „Spendenaktion Schulgarten“.
5. **Einfache Veranstaltungen mit Anmeldung und Helferliste.** Das Konzept erwähnt Veranstaltungsanmeldungen im Portal, modelliert sie aber nicht.

Außerdem ein Sachhinweis: Das Steueränderungsgesetz 2025 hat ab 2026 Grenzen angehoben, die im Konzept noch mit alten Werten stehen (wGB-Freigrenze, Mittelverwendung). Siehe Abschnitt 6.

## 2. Untersuchte Produkte und Quellen

| Produkt | Typ | Quelle |
|---|---|---|
| easyVerein | Cloud, sehr breiter Funktionsumfang | [Funktionsübersicht](https://easyverein.com/vereinssoftware/funktionen/), [Seite für Fördervereine](https://easyverein.com/foerdervereine/) |
| WISO MeinVerein (Buhl) | Cloud/Desktop | [Alle Funktionen](https://meinverein.de/alle-funktionen), [Vereinsbuchhaltung](https://www.meinverein.de/funktionen/vereinsbuchhaltung/) |
| campai | Cloud, Fokus Finanzen | [Lösung für Fördervereine](https://www.campai.com/de/loesungen/software-fuer-foerdervereine), [Finanzen](https://www.campai.com/de/produkt/finanzen?page=1) |
| ClubDesk | Cloud, mit Website-Baukasten | [Startseite/Funktionen](https://www.clubdesk.de/de/startseite) |
| Netxp-Verein | Desktop/Netzwerk, oft über Sparkassen | [Produktblatt (PDF)](https://netxp-verein.de/media/1209/advnetxpvereinkomplett.pdf), [softwareabc24](https://www.softwareabc24.de/verein-software/netxp-verein) |
| (Open)JVerein | Open Source, Desktop (Jameica/Hibiscus) | [heise Download](https://www.heise.de/download/product/jverein-56980), [Doku OpenJVerein](https://openjverein.gitbook.io/doku/) |
| S-Verein | Cloud, Sparkassen-Vertrieb | Funktionsseite war beim Abruf nicht lesbar ([s-verein.de](https://s-verein.de/)); nicht ausgewertet |
| SPG-Verein | Desktop | keine aussagekräftige Funktionsseite gefunden; nicht ausgewertet |

Hinweis zur Methode: Ausgewertet wurden Marketing- und Funktionsseiten, keine Testinstallationen. Was eine Broschüre „kann“, ist oft flacher umgesetzt, als es klingt.

## 3. Funktionsmatrix (Überblick)

Legende: ✔ vorhanden · ◐ teilweise/angedeutet · – nicht vorhanden · ✘ bewusst ausgeschlossen

| Bereich | Fachkonzept v0.4 | easyVerein | MeinVerein | campai | ClubDesk |
|---|---|---|---|---|---|
| Mitglieder, Mitgliedsarten, Familie | ✔ | ✔ | ✔ | ✔ | ✔ |
| **Historie bitemporal** | ✔ (Kern) | ◐ „Mitgliedschaftsverlauf“ | ◐ „Mitgliedschaftshistorie“ | – | – |
| **Freie Felder / Gruppen** | – | ✔ | ✔ | ✔ | ✔ |
| Dublettenprüfung, Import | ✔ | ✔ | ✔ | ✔ | ◐ |
| Beiträge, Beitragslauf | ✔ | ✔ | ✔ | ✔ | ✔ |
| SEPA-Lastschrift, Mandate | ✔ (Vier-Augen, Momentaufnahme) | ✔ | ✔ | ✔ | ✔ |
| Rücklastschrift-Ablauf | ✔ (ausführlich) | ◐ | ✔ | ◐ | – |
| Direkte Bankanbindung (FinTS/XS2A/EBICS) | ✘ (Stufe 1) | ✔ | ✔ | ✔ | ◐ (Import) |
| **Allgemeine Ausgangsrechnungen** | ◐ (nur Beiträge) | ✔ | ✔ | ✔ | ✔ |
| **E-Rechnung (ZUGFeRD/XRechnung)** | – | ✔ | ✔ | ✔ | – |
| QR-Code (GiroCode) / Zahlungslink | – | ✔ | ◐ (PayPal-Link) | ✔ | – |
| Online-Zahlung (PayPal, Stripe, Spendenplattformen) | ◐ (Zahlungsdienst als Geldkonto) | ✔ (Twingle) | ✔ | ✔ | ✔ |
| Mahnwesen | ✔ | ✔ | ◐ | ✔ | ✔ |
| Spenden, Zuwendungsbestätigung | ✔ | ✔ | ✔ | ✔ | ✔ |
| Wiederkehrende Spenden / Dauerspender | – | – | ✔ | ◐ | – |
| Spenderbetreuung (Dankesbrief, Kampagne) | – | – | – | ✔ | ◐ |
| Kassenbuch, Belege | ✔ | ✔ | ✔ | ✔ | ✔ |
| Vier Sphären | ✔ (je Buchungszeile) | ◐ (über Konten) | ✔ (über SKR 42) | ✔ (über Kostenstelle) | – |
| Festschreibung | ✔ | – | – | ✔ | – |
| **Kontenrahmen / DATEV-Export** | ◐ (Exportschlüssel offen) | ✔ | ✔ (SKR 42) | ✔ | ◐ |
| **Kostenstellen / Projekte** | ◐ (Zweckbindung, Fördertopf) | ◐ (Budgets) | ◐ (Tags) | ✔ | – |
| **Haushaltsplan / Plan-Ist** | ◐ (nur Fördervolumen) | ✔ (Budgets) | – | ✔ | – |
| **Auslagen / Aufwandsentschädigung** | ◐ (nur Aufwandsspende) | ✔ (Auslagen einreichen) | – | ✔ (inkl. Ehrenamtspauschale) | – |
| Rücklagen (§ 62 AO), Mittelverwendung | ✔ | – | – | – | – |
| Kassenprüfer-Zugang | ✔ | – | – | ◐ (Rollen) | – |
| Zugang Steuerberatung | – | ✔ | – | – | – |
| Vorstand: Sitzungen, TOPs, Protokoll | ✔ | ✔ | – | ◐ | ◐ (Vorlagen) |
| Abstimmungen | ✔ (Mehrheitsregeln, Quorum, Befangenheit) | ✔ | – | ✔ (Umfragen) | – |
| **Entscheidungsdatenbank mit Beschlussketten** | ✔ | – | – | – | – |
| Aufgaben | ✔ | ✔ | ✔ | ✔ | – |
| **Antragsverwaltung (Externe, Rückfragen, Versionen)** | ✔ | – | – | – | – |
| Mitgliederversammlung (Frist, Stimmrecht) | ✔ | ◐ (Sitzungen) | – | – | – |
| **Veranstaltungen, Kalender, Anmeldung** | ◐ (nur erwähnt) | ✔ | ✔ | ✔ (Wartelisten) | ✔ |
| Helfer-/Schichtplanung | – | ◐ (Aufgaben) | – | ✔ | – |
| Inventar / Ausleihe | – | ✔ | ◐ (Listen) | ✔ | – |
| E-Mail, Serienbrief, Vorlagen | ✔ (Kanalwahl je Zweck) | ✔ | ✔ | ✔ | ✔ |
| Newsletter-Tool-Anbindung | – | ✔ (CleverReach) | ✔ | ✔ | – |
| Chat / App | ✘ | ✔ | ✔ | ✔ | – |
| Mitgliederportal, Self-Service | ✔ | ✔ | ✔ | ✔ | ✔ |
| Mitgliedsausweis | – | ✔ | – | ✔ | – |
| Dokumentenablage | ✔ (versioniert, bitemporal) | ✔ | ✔ | ✔ | ✔ |
| Website / CMS | ✘ | ◐ (Vereinsprofil) | ◐ | – | ✔ |
| Dashboard / Startseite | – | ✔ (Widgets) | ✔ | ✔ | – |
| Mandantenfähigkeit | ✔ (von Anfang an) | – | ◐ (mehrere Vereine je Login) | ✔ (Mandanten, Hierarchien) | – |
| Programmierschnittstelle (API) | – (rein fachlich) | ✔ | – | ✔ (inkl. Webhooks) | – |
| DSGVO-Löschkonzept trotz Historie | ✔ | – | – | – | ◐ (AVV) |

## 4. Lückenliste

### 4.1 Relevant für einen Förderverein mit ~1.000 Mitgliedern (Empfehlung: aufnehmen)

| Nr. | Lücke | Warum relevant | Vorschlag für das Konzept | Einordnung |
|---|---|---|---|---|
| L1 | **Freie Merkmale, Gruppen, Schlagworte an Partnern** | Jedes Produkt bietet „eigene Felder“ und Gruppen. Ein Schulförderverein braucht z. B. „Schule/Kind in Klasse“, „Helferbereitschaft“, „Ansprechpartner Firma“. Ohne das wird gespeicherten Filtern die Grundlage fehlen. | Katalog **Merkmalsdefinition** (Name, Typ, Auswahlwerte, Sichtbarkeit, Pflicht ja/nein) je Mandant; Werte als eigene bitemporale Merkmalsgruppe (Muster wie „Einwilligung“). Gruppen als Partnerbeziehung bzw. Zugehörigkeit mit Gültigkeit. Wichtig: frei definierte Felder **nicht** als ungeprüfte Zusatzspalten, sondern ebenfalls bitemporal und mit Aufbewahrungsklasse. | Datenmodell 5.4.1, Mitglieder 6.4; Stufe 1 |
| L2 | **Allgemeine Ausgangsrechnung** | Sponsoring mit Gegenleistung, Werbeanzeigen in der Schulfestzeitung, Standgebühren, Sachverkäufe: das sind Rechnungen an Firmen, oft im wGB, mit Umsatzsteuer-Fragen. Heute kennt das Modell Forderungen nur mit Beitragsart. | Forderung um **Leistungsart** (Katalog: Beitrag, Sponsoring, Verkauf, Gebühr, …) mit Sphäre und Steuersatz erweitern; **Rechnung** als Dokument mit eigenem Nummernkreis und Pflichtangaben; Gutschrift/Storno wie bei Beiträgen. | 5.4.3, 7; Stufe 2 |
| L3 | **E-Rechnung empfangen (und ggf. senden)** | Seit 01.01.2025 müssen inländische Unternehmer E-Rechnungen empfangen können. Ein Verein mit wGB oder Zweckbetrieb ist insoweit Unternehmer **[?]** mit Steuerberatung klären. Lieferanten schicken zunehmend nur noch XRechnung/ZUGFeRD. MeinVerein, easyVerein und campai werben aktiv damit. | Belegart „E-Rechnung“; der Beleg speichert die strukturierte Datei als Original und eine lesbare Ansicht. Beim Ausstellen von Rechnungen an Firmen (L2) optional ZUGFeRD. | 10.6; Stufe 2 |
| L4 | **Auslagenerstattung** | Vorstand und Helfer strecken laufend Geld vor (Kuchenzutaten, Porto, Material). Das Konzept kennt nur die Aufwandsspende (Verzicht), nicht den normalen Erstattungsweg. | Vorgang **Auslagenantrag** (Antragsteller, Betrag, Beleg, Zweck/Projekt) → Freigabe durch zweite Person → Auszahlung → Buchung. Aufwandsspende wird dann zur Variante „Verzicht statt Auszahlung“. Optional: Ehrenamtspauschale (§ 3 Nr. 26a EStG) je Person und Jahr überwachen, falls der Verein sie zahlt. | neu, Nähe 10.7 und 9.1; Stufe 2 |
| L5 | **Projekte / Kostenstellen** | „Was hat das Schulfest 2027 netto gebracht?“, „Wie viel ist für den Schulgarten eingegangen und ausgegeben?“ sind typische MV-Fragen. Zweckbindung gibt es nur an Spenden, Fördertöpfe nur an Anträgen. | Auswertungsdimension **Projekt** (A+Z, bitemporal: Laufzeit, Verantwortlicher) an jeder Buchungszeile, optional. Spende, Bewilligung und Auslage verweisen darauf. Sphäre bleibt davon getrennt (anders als campai, das die Sphäre an die Kostenstelle hängt). | 5.4.11, 10.10; Stufe 2 |
| L6 | **Haushaltsplan / Plan-Ist-Vergleich** | Viele Satzungen verlangen einen von der MV oder vom Vorstand beschlossenen Haushalt. easyVerein und campai bieten Budgets. | **Haushaltsplan** je Geschäftsjahr (Version, Beschluss), Planwerte je Kategorie und/oder Projekt; Bericht Plan/Ist/Vorjahr. Der Fördertopf (13.8) wird ein Sonderfall davon. | 10.10, 13.8; Stufe 3 |
| L7 | **Veranstaltungen mit Anmeldung und Helferliste** | Benefizabend, Schulfest, Einschulungscafé. Das Portal (15.2) nennt „Anmeldung zu Veranstaltungen“, das Datenmodell hat dafür nichts. Abgrenzung 20 schließt nur Ticketing aus. | Schlanke Entität **Veranstaltung** (Titel, Datum, Ort, Projekt) mit **Anmeldung** (Partner, Personenzahl, Status) und optional **Dienst/Schicht** (Helferbedarf, Zusage). Keine Preise, keine Tickets. | neu, Nähe Kap. 14; Stufe 4 |
| L8 | **Kontenrahmen-Zuordnung und DATEV-Export** | Steuerberatungen erwarten in der Regel DATEV-Format und einen Vereinskontenrahmen (SKR 42 bzw. SKR 49). MeinVerein und easyVerein bieten das als Standard. Offener Punkt 10 im Konzept. | Buchungskategorie bekommt eine **Kontenzuordnung je Kontenrahmen** (bitemporal); Export im DATEV-Buchungsstapelformat als Standardexport festlegen, CSV als Rückfall. | 10.10, 21.1 Nr. 10; Stufe 2 |
| L9 | **Zugang für Steuerberatung** | easyVerein hat eine eigene Rolle dafür. Spart Export-Mails mit Belegordnern. | Rolle **Steuerberatung**: lesend auf Kassenbuch, Belege, Auswertungen eines Geschäftsjahres, zeitlich begrenzt; analog Kassenprüfer. | 4.1, 4.3; Stufe 2 |
| L10 | **Dauerspenden / wiederkehrende Spenden** | Viele Förderer zahlen monatlich 5 € ohne Mitglied zu sein. MeinVerein bewirbt „wiederkehrende Spenden“. Das Konzept kennt nur Einmal-Lastschrift für Spenden. | **Spendenvereinbarung** (A+Z, analog Beitragsvereinbarung) mit Rhythmus und wiederkehrendem Mandat; sie nimmt am Lastschriftlauf teil, erzeugt aber Spenden statt Forderungen. | 9.1, 8; Stufe 5 |
| L11 | **GiroCode / Zahlungslink auf Rechnung und Mahnung** | Für die Überweiser (Firmen, Mitglieder ohne Mandat) erhöht ein EPC-QR-Code die Treffsicherheit von Betrag und Verwendungszweck und damit die automatische Zuordnung (7.5). | Platzhalter „QR-Überweisung“ in Vorlagen; Verwendungszweck enthält Forderungs- oder Mitgliedsnummer. | 11.3, 7.5; Stufe 2 |
| L12 | **Online-Zahlungsdienste und Spendenplattformen** | Spenden über PayPal, betterplace, Twingle o. ä. kommen netto (abzüglich Gebühr) und gesammelt an. Das Konzept hat den „Zahlungsdienst“ als Geldkonto, aber nicht den Ablauf. | Import der Transaktionsliste je Dienst als Kontoumsätze; Gebühren als Splitt (wie Rücklastschrift); Spender aus den Daten anlegen bzw. zuordnen (Dublettenprüfung). | 10.7; Stufe 5 |
| L13 | **Inventar / Sachförderung im Vereinseigentum** | Fördervereine kaufen oft Geräte (Beamer, Spielgeräte, Instrumente), die im Eigentum des Vereins bleiben und der Schule überlassen werden. Kassenprüfer und Versicherung fragen danach. | Einfaches **Inventarverzeichnis**: Gegenstand, Anschaffung (Buchung/Beleg), Wert, Standort, überlassen an (Partner, Zeitraum, Leihvertrag), Abgang. Bitemporal, damit „Wo stand der Beamer am 01.03.?“ beantwortbar ist. | neu; Stufe 5 |
| L14 | **Startseite mit Arbeitslisten** | Das Konzept erzeugt viele Arbeitslisten (Klärungsfälle, Belege fehlen, Wiedervorlagen, offene Rückfragen, Mandate laufen ab). Alle Produkte bündeln so etwas auf einem Dashboard. | Fachliche Anforderung „persönliche Startseite je Rolle“ mit Zählern und Links auf die Arbeitslisten. | 19 Bedienbarkeit; Stufe 1 |

### 4.2 Nachrangig (später oder optional)

| Nr. | Funktion | Bewertung |
|---|---|---|
| N1 | **Umfragen** (Mitgliederbefragung, Terminfindung) | easyVerein, campai. Für Vorstandsterminfindung nützlich; mit dem vorhandenen Abstimmungsmodell (12.3) als Variante „unverbindlich“ lösbar. |
| N2 | **Ehrungen** (Urkunde, Ehrennadel nach X Jahren) | Jubiläumsliste existiert (6.4). Ehrung als Ereignis an der Mitgliedschaft wäre klein, ist bei Fördervereinen aber selten gelebt. |
| N3 | **Mitgliedsausweis** | easyVerein, campai. Bei einem Förderverein ohne Leistungen für Mitglieder kaum Nutzen; Mitgliedsbescheinigung (15.2) reicht. |
| N4 | **Kalender-Abo (ICS)** für Sitzungen und Veranstaltungen | Kleiner Aufwand, hoher Komfort für den Vorstand. Gehört eher in die technische Konzeption. |
| N5 | **Newsletter-Tool-Anbindung** (CleverReach o. ä.) | Bei ~1.000 Empfängern und eigener Kanalsteuerung nicht nötig; Export der gefilterten Empfänger genügt. |
| N6 | **Programmierschnittstelle (API), Webhooks** | Technische Frage. Fachlich ist „Portabilität“ (19) schon gefordert; API in der technischen Konzeption bewerten. |
| N7 | **Belegerfassung per Smartphone-Foto / Beleg per E-Mail einwerfen** | Fachlich als Komfortanforderung an 10.7 Schritt 4 formulierbar; passt zur Anforderung „Mobil“ in Kapitel 19. |
| N8 | **Direkte Bankanbindung** (FinTS/HBCI, XS2A, EBICS) | Bewusst ausgeschlossen (20). Alle Marktprodukte haben sie. Für spätere Stufe vormerken; vorher Dateiformat festlegen (CAMT.053 empfohlen, siehe offener Punkt 14). |

### 4.3 Bewusst weglassen (bestätigt)

| Funktion | Wer hat es | Warum für diesen Verein nicht nötig |
|---|---|---|
| Chat, Gruppenchat, Vereins-App | easyVerein, MeinVerein, campai | Kommunikation läuft per E-Mail; Chat erzeugt Datenschutz- und Moderationsaufwand. Abgrenzung 20 bleibt richtig. Mobil nutzbare Weboberfläche (19) reicht. |
| Website-Baukasten / CMS | ClubDesk, easyVerein (Vereinsprofil) | Abgrenzung 20; öffentliche Formulare werden eingebettet. |
| Kurse, Platz- und Raumbuchung, Ticketing, Check-in | campai, easyVerein | Sport-/Kursvereins-Funktionen. |
| Arbeitsstunden / Pflichtstunden | campai | Typisch für Sport- und Kleingartenvereine, nicht für Fördervereine. |
| Abteilungen / Sparten, Verbandsmeldungen (DOSB/LSB) | MeinVerein, easyVerein | Kein Mehrspartenverein, kein Sportverband. Falls ein Dachverband kommt: offener Punkt 12. |
| Doppelte Buchführung mit Fremdwährung, Umsatzsteuer-Voranmeldung | ClubDesk, campai | Abgrenzung 20; Einnahmen-Ausgaben-Aufzeichnung reicht **[?]** (Steuerberatung). |
| Inkasso-Anbindung | easyVerein | Bei Mitgliedsbeiträgen unverhältnismäßig; Mahnstufe „Vorlage an Vorstand“ genügt. |
| Eigener Vereins-Mailserver | ClubDesk | Betrieb und Zustellbarkeit sind eine technische Entscheidung, keine fachliche. |
| SMS-Versand | Netxp-Verein | Kanal ausgeschlossen (11.1). |

## 5. Wo das Fachkonzept stärker ist als der Markt

Keines der untersuchten Produkte bewirbt eine dieser Eigenschaften. Sie sind der eigentliche Grund für eine Eigenentwicklung und sollten bei Kürzungen nicht geopfert werden.

1. **Bitemporale Stammdaten.** Die Produkte nennen bestenfalls einen „Mitgliedschaftsverlauf“ (easyVerein) oder eine „Mitgliedschaftshistorie“ (MeinVerein). Rückwirkende Korrekturen mit „Was wussten wir wann?“ und daraus abgeleitete Klärungsfälle (7.6) bietet niemand.
2. **Antragsverwaltung mit Externen.** Öffentliches Antragsformular, Antragsteller-Portal, Rückfragen mit Freigabe, Antragsversionen, Befangenheit, Bewilligung bis Verwendungsnachweis (Kap. 13). Kein Produkt hat das; easyVerein und campai haben nur Aufnahmeanträge für Mitglieder.
3. **Entscheidungsdatenbank.** easyVerein protokolliert Beschlüsse in Sitzungen. Beschlussnummern, Beschlussketten („ändert/hebt auf“), „gültige Regelungen heute“ und Umsetzungskontrolle (12.4) gibt es nirgends.
4. **Abstimmungen nach Satzungsregeln.** Mehrheitsregel, Quorum, Stimmberechtigte als Momentaufnahme der Gremienbesetzung, Umlaufverfahren mit Widerspruchsregel (12.3). Die Produkte bieten eher Umfragen.
5. **Kassenbuch-Modell.** Trennung Kontoumsatz / Buchung / Buchungszeile / Beleg, Sphäre je Zeile (Splitt bei Rücklastschrift), Belege n:m, Festschreibung, Kontoabgleich, Kassensturz-Protokoll. MeinVerein bildet Sphären nur über den Kontenrahmen ab, campai über die erste Kostenstelle.
6. **Rücklagen (§ 62 AO), Mittelverwendung, Überwachung der wGB-Grenze.** In keiner Broschüre erwähnt.
7. **Kassenprüfung als eigener Ablauf** mit Prüfvermerken und Kassenprüfungspaket.
8. **SEPA mit Vier-Augen-Freigabe, Momentaufnahme je Position und Rücklastschrift-Workflow nach Rückgabegrund.**
9. **Kanalwahl je Kommunikationszweck und Partner**, inklusive Briefstapel mit „zur Post gegeben am“ als Nachweis für die Einladungsfrist der MV.
10. **Mitgliederversammlung mit Fristprüfung und Stimmrecht zum Stichtag.**
11. **DSGVO-Löschkonzept, das mit der Historie vereinbar ist** (17.4), plus Zugriffsprotokoll.
12. **Mandantenfähigkeit im Datenmodell.** campai hat Mandanten und Hierarchien, MeinVerein mehrere Vereine je Login; die strikte Trennung inklusive Datenschutzrollen und Einzel-Mandanten-Sicherung (19) ist im Konzept genauer.

## 6. Sachhinweis: geänderte Grenzwerte ab 2026

Das Steueränderungsgesetz 2025 hat laut den Quellen unten ab 01.01.2026 unter anderem geändert ([Bundesregierung](https://www.bundesregierung.de/breg-de/bundesregierung/bundeskanzleramt/steueraenderungsgesetz-bundesrat-2383684), [für-gründer.de](https://www.fuer-gruender.de/blog/steueraenderungsgesetz-2025-das-aendert-sich-fuer-gemeinnuetzige-unternehmen-2026/), [DATEV magazin](https://www.datev-magazin.de/nachrichten-steuern-recht/steuern/steuerliche-vereinfachungen-im-gemeinnuetzigkeitsrecht-141673)):

| Wert | bisher | ab 2026 | Stelle im Konzept |
|---|---|---|---|
| Freigrenze wirtschaftlicher Geschäftsbetrieb | 45.000 € | 50.000 € | 10.5, 10.10 (dort 45.000 € mit **[?]**) |
| Befreiung von der zeitnahen Mittelverwendung | 45.000 € Einnahmen | 100.000 € Einnahmen | 10.9 (dort 45.000 €) |
| Ehrenamtspauschale (§ 3 Nr. 26a EStG) | 840 € | 960 € | neu, falls L4 aufgenommen wird |
| Übungsleiterpauschale (§ 3 Nr. 26 EStG) | 3.000 € | 3.300 € | für Förderverein kaum relevant |

**[?]** Endgültigen Gesetzesstand mit der Steuerberatung bestätigen. Fachlich spricht das für die Regel, solche Grenzen **nicht fest ins Konzept zu schreiben**, sondern als bitemporalen Katalog „Steuerliche Grenzwerte“ (Wert, gültig ab) zu führen. Dann bleiben Auswertungen früherer Jahre richtig.

## 7. Empfehlung für die nächste Fassung (v0.5)

Nach Aufwand und Nutzen geordnet:

1. **Stufe 1 ergänzen:** freie Merkmale und Gruppen (L1), Startseite mit Arbeitslisten (L14).
2. **Stufe 2 ergänzen:** Leistungsart und allgemeine Rechnung (L2), E-Rechnung als Belegart (L3), Auslagenerstattung (L4), Projekt als Dimension der Buchungszeile (L5), Kontenrahmen-Zuordnung und DATEV-Export (L8), Rolle Steuerberatung (L9), GiroCode (L11), Katalog steuerliche Grenzwerte (Abschnitt 6).
3. **Stufe 3:** Haushaltsplan mit Plan-Ist, Fördertopf als Sonderfall (L6).
4. **Stufe 4/5:** Veranstaltungen mit Anmeldung und Helferliste (L7), Dauerspenden (L10), Zahlungsdienste/Spendenplattformen (L12), Inventar (L13).
5. **Neue offene Fragen an den Verein:** Gibt es einen beschlossenen Haushaltsplan? Werden Auslagen erstattet oder Ehrenamtspauschalen gezahlt? Gibt es Sponsoringverträge mit Rechnungsstellung? Besitzt der Verein Inventar, das der Schule überlassen ist? Welche Steuerberatung, welcher Kontenrahmen?

Abschnitt 4.3 kann unverändert in Kapitel 20 (Abgrenzung) übernommen werden, damit die bewussten Auslassungen begründet sind.
