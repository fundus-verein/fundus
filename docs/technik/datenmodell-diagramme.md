# Datenmodell als Diagramm

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Diese Seite und die Seiten im Ordner [datenmodell-diagramme/](datenmodell-diagramme/) zeigen die Tabellen der Datenbank und ihre Fremdschlüssel als Diagramme: hier die Übersicht, je Abschnitt eine eigene Seite. Sie werden **nicht von Hand gepflegt**, sondern mit `php scripts/er-diagramme.php` aus dem migrierten Schema erzeugt; die CI prüft im Job „Tests“, dass sie zu den Migrationen passen. Was die Tabellen und Spalten bedeuten, steht im Datenwörterbuch [datenmodell.md](datenmodell.md); die Gliederung folgt dessen Abschnitten.

Stand: 278 Tabellen, 589 Fremdschlüssel.

**Lesehilfe:** `PK` Primärschlüssel, `FK` Fremdschlüssel, `UK` Teil eines eindeutigen Schlüssels. Eine Linie führt von der verweisenden Tabelle zur Tabelle, auf die verwiesen wird; ihre Beschriftung nennt die Spalte. `||` bzw. `|o` an der Zieltabelle: der Verweis ist Pflicht bzw. darf leer sein. `o{` bzw. `o|` an der verweisenden Tabelle: viele bzw. höchstens eine Zeile je Ziel. Tabellen aus anderen Abschnitten stehen ohne Spalten im Diagramm.

Die Zeitlogik (Anker und Zustand mit `daterange`, `WITHOUT OVERLAPS`), Prüfregeln und Trigger zeigt das Diagramm nicht; sie stehen in [datenmodell.md](datenmodell.md).

## Übersicht: Welcher Abschnitt verweist auf welchen?

Jeder Kasten ist ein Abschnitt (Liste der Seiten darunter). Ein Pfeil heißt: Tabellen des einen Abschnitts verweisen per Fremdschlüssel auf Tabellen des anderen; die Zahl nennt, wie viele Fremdschlüssel es sind. Verweise auf Anmeldekonten (`users`: wer hat erfasst, geprüft, freigegeben) hat fast jeder Abschnitt; sie fehlen hier, damit die Übersicht lesbar bleibt, und stehen in den Diagrammen der Abschnitte.

```mermaid
flowchart LR
    g1["Technische Tabellen von Laravel (8)"]
    g2["Änderungsprotokoll (1)"]
    g3["Vereinsparameter (3)"]
    g4["Kassenbuch-Stammdaten (13)"]
    g5["Kontoumsatz und Buchung (5)"]
    g6["Anmeldung, Rollen und Rechte (7)"]
    g7["Partner: Personen und Organisationen (10)"]
    g8["Mitgliedschaft (13)"]
    g9["Dokumente (15)"]
    g10["Kontoabgleich und Kassenbericht (1)"]
    g11["Belege (3)"]
    g12["Bankverbindungen von Partnern (2)"]
    g13["SEPA-Mandate (4)"]
    g14["Beitragslauf und Forderungen (5)"]
    g15["Lastschriftlauf (4)"]
    g16["Zahlungen (1)"]
    g17["Rücklastschriften (2)"]
    g18["Guthaben (1)"]
    g19["Vorabankündigung (1)"]
    g20["Gremien, Ämter und Beschlüsse (8)"]
    g21["Inventar (5)"]
    g22["Adressabgleich (2)"]
    g23["Adressverzeichnis (5)"]
    g24["Entscheidungsdatenbank (3)"]
    g25["Anträge (11)"]
    g26["Förderstufen und Förderrichtlinie (2)"]
    g27["Auszahlung und Verwendungsnachweis (2)"]
    g28["Abstimmungen (5)"]
    g29["Veranstaltungen und Helferplanung (5)"]
    g30["Gruppen (3)"]
    g31["Projekte (2)"]
    g32["Rücklagen (3)"]
    g33["Partnerrollen (2)"]
    g34["Gespeicherte Filter und regelbasierte Gruppen (2)"]
    g35["Freie Merkmale (4)"]
    g36["Kommunikation: Zwecke, Einwilligungen, Vorgaben (4)"]
    g37["Schwärzen im Änderungsprotokoll, Anonymisieren (1)"]
    g38["Kommunikation: Vorlagen (2)"]
    g39["Kommunikation: Aussendungen und Nachrichten (3)"]
    g40["Löschen von Dokumenten und Merkmalswerten (3)"]
    g41["Kommunikation: Zustellereignisse und E-Mail-Versand (1)"]
    g42["E-Mail-Postfach: Eingangsmails (2)"]
    g43["Mitgliederversammlung: Versammlung, Tagesordnung, Teilnehmerliste (3)"]
    g44["Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll (3)"]
    g45["Öffentliche Formulare: Formulareingänge (3)"]
    g46["Schnittstelle für bewilligte Förderanträge (1)"]
    g47["Kommunikation: Briefe und Briefstapel (2)"]
    g48["Kommunikation: Briefstapel ersetzen (1)"]
    g49["Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen (3)"]
    g50["Kommunikation: Anhänge an Mails und Briefen (3)"]
    g51["Kommunikation: Ausgang mit Freigabe für Einzelnachrichten (1)"]
    g52["Bearbeiten vor dem Versand (1)"]
    g53["Freigabe zurücknehmen (1)"]
    g54["Mahnwesen (5)"]
    g55["Anmeldung zur Versammlung im Portal (1)"]
    g56["Anträge zur Versammlung und Brief nach Rückläufer (1)"]
    g57["Helfererinnerung und kurze Formulare (1)"]
    g58["Partner zusammenführen und Massenänderungen (3)"]
    g59["Stammdatenpflege: gleiche E-Mail und gleiche IBAN (2)"]
    g60["Haushaltsplan (2)"]
    g61["Regelwerke und Formularfassungen (6)"]
    g62["Vorstandskommunikation (5)"]
    g63["Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang (4)"]
    g64["Weiterbelastete Rücklastschriftgebühr (1)"]
    g65["Überweisungsdatei (2)"]
    g66["Ausbuchung uneinbringlicher Forderungen (1)"]
    g67["Betriebsphase und Abnahme (1)"]
    g68["Nachkontrolle bei abgeschalteter Zweitfreigabe (2)"]
    g69["Sicherungsläufe (1)"]
    g70["Notizen zur Person (1)"]
    g71["Externe Ablage: Dokumentablage, Vereins-Export, Import-Ordner (7)"]
    g72["Systemmails im Kommunikationsverlauf (1)"]
    g73["Berichte: Exportprotokoll und Jahresbericht (2)"]
    g74["Zusammenfassung „Zu erledigen“ per E-Mail (1)"]
    g75["Einheitliche Tabellennamen (1)"]
    g76["Datenschutzvorgänge (2)"]
    g77["Nachweis der Datenschutzinformation (1)"]
    g78["Verpflichtung auf Vertraulichkeit (1)"]
    g79["Auslagenerstattung (2)"]
    g80["Verarbeitungssperre (1)"]
    g81["Namensantrag und Zugriffsprotokoll (2)"]
    g82["Exportvorlagen (1)"]
    g83["Vereins-Export auf Anforderung (1)"]
    g84["Spenden und Zuwendungsbestätigungen (6)"]
    g85["Ausgangsrechnungen (6)"]
    g86["Verrechnung von Spenden und Portal-Dateien (2)"]
    g87["Kalender-Abo (1)"]
    g5 -->|6| g4
    g5 -->|1| g7
    g5 -->|1| g9
    g5 -->|1| g31
    g8 -->|1| g4
    g8 -->|1| g7
    g8 -->|1| g13
    g8 -->|2| g20
    g9 -->|1| g5
    g9 -->|1| g6
    g9 -->|2| g7
    g9 -->|1| g8
    g9 -->|1| g11
    g9 -->|1| g21
    g9 -->|1| g25
    g9 -->|1| g73
    g10 -->|1| g4
    g10 -->|1| g11
    g11 -->|1| g4
    g11 -->|1| g5
    g11 -->|2| g9
    g12 -->|1| g7
    g13 -->|1| g7
    g13 -->|1| g9
    g13 -->|1| g12
    g13 -->|1| g19
    g14 -->|2| g7
    g14 -->|8| g8
    g14 -->|2| g13
    g15 -->|1| g4
    g15 -->|1| g13
    g15 -->|1| g14
    g16 -->|1| g5
    g16 -->|1| g14
    g16 -->|1| g15
    g16 -->|1| g18
    g17 -->|1| g5
    g17 -->|1| g15
    g17 -->|1| g16
    g17 -->|1| g39
    g18 -->|1| g5
    g18 -->|1| g7
    g19 -->|1| g12
    g19 -->|1| g13
    g19 -->|1| g15
    g19 -->|1| g39
    g20 -->|2| g7
    g21 -->|2| g5
    g21 -->|2| g7
    g21 -->|2| g9
    g22 -->|1| g7
    g24 -->|4| g20
    g25 -->|2| g7
    g25 -->|1| g9
    g25 -->|1| g20
    g25 -->|1| g26
    g27 -->|1| g5
    g27 -->|1| g12
    g27 -->|2| g25
    g28 -->|2| g7
    g28 -->|2| g20
    g28 -->|1| g25
    g29 -->|3| g7
    g29 -->|1| g30
    g29 -->|1| g31
    g30 -->|2| g7
    g30 -->|1| g34
    g31 -->|1| g7
    g31 -->|1| g20
    g32 -->|2| g20
    g32 -->|1| g31
    g33 -->|1| g7
    g35 -->|1| g6
    g35 -->|1| g7
    g35 -->|1| g8
    g35 -->|1| g9
    g36 -->|4| g7
    g37 -->|1| g7
    g38 -->|1| g36
    g39 -->|3| g7
    g39 -->|1| g30
    g39 -->|1| g34
    g39 -->|2| g36
    g39 -->|3| g38
    g39 -->|1| g42
    g39 -->|1| g43
    g39 -->|1| g45
    g40 -->|2| g9
    g40 -->|1| g42
    g41 -->|1| g39
    g42 -->|1| g7
    g42 -->|1| g9
    g42 -->|1| g39
    g43 -->|1| g7
    g43 -->|1| g39
    g44 -->|3| g7
    g44 -->|2| g9
    g44 -->|3| g20
    g44 -->|4| g43
    g45 -->|1| g7
    g45 -->|1| g8
    g45 -->|3| g9
    g45 -->|1| g25
    g45 -->|1| g46
    g47 -->|2| g39
    g48 -->|1| g39
    g48 -->|1| g47
    g49 -->|3| g7
    g49 -->|1| g9
    g49 -->|1| g12
    g49 -->|1| g13
    g49 -->|1| g39
    g49 -->|1| g45
    g50 -->|3| g9
    g50 -->|1| g38
    g50 -->|2| g39
    g51 -->|1| g39
    g52 -->|1| g51
    g53 -->|1| g51
    g54 -->|2| g7
    g54 -->|1| g14
    g54 -->|1| g39
    g55 -->|1| g7
    g55 -->|1| g43
    g56 -->|1| g7
    g56 -->|1| g43
    g57 -->|1| g7
    g57 -->|1| g29
    g58 -->|3| g7
    g58 -->|1| g8
    g59 -->|1| g7
    g60 -->|2| g4
    g60 -->|1| g20
    g60 -->|1| g31
    g61 -->|1| g3
    g61 -->|1| g8
    g61 -->|1| g9
    g61 -->|1| g13
    g61 -->|1| g14
    g61 -->|1| g20
    g61 -->|1| g25
    g61 -->|1| g28
    g61 -->|1| g79
    g62 -->|1| g7
    g62 -->|1| g9
    g62 -->|2| g20
    g62 -->|2| g25
    g63 -->|2| g5
    g63 -->|1| g6
    g63 -->|1| g7
    g63 -->|2| g9
    g63 -->|1| g18
    g63 -->|1| g20
    g63 -->|1| g21
    g63 -->|2| g25
    g63 -->|1| g29
    g63 -->|2| g62
    g64 -->|1| g14
    g64 -->|1| g17
    g65 -->|1| g4
    g65 -->|1| g27
    g65 -->|1| g63
    g65 -->|1| g79
    g66 -->|1| g14
    g66 -->|1| g20
    g70 -->|1| g7
    g72 -->|1| g7
    g73 -->|1| g9
    g76 -->|1| g7
    g76 -->|1| g39
    g77 -->|1| g7
    g77 -->|1| g39
    g79 -->|1| g4
    g79 -->|1| g5
    g79 -->|1| g7
    g79 -->|1| g9
    g79 -->|1| g12
    g79 -->|1| g20
    g79 -->|1| g31
    g80 -->|1| g7
    g80 -->|1| g76
    g81 -->|2| g7
    g84 -->|1| g5
    g84 -->|3| g7
    g84 -->|1| g9
    g84 -->|1| g16
    g84 -->|1| g18
    g84 -->|2| g31
    g84 -->|1| g79
    g85 -->|2| g4
    g85 -->|2| g7
    g85 -->|2| g9
    g85 -->|1| g14
    g86 -->|1| g5
    g86 -->|1| g9
    g86 -->|1| g84
```

## Abschnitte

Je Abschnitt eine eigene Seite mit dem Diagramm seiner Tabellen:

- [Technische Tabellen von Laravel](datenmodell-diagramme/technische-tabellen-von-laravel.md) (8 Tabellen)
- [Änderungsprotokoll](datenmodell-diagramme/aenderungsprotokoll.md) (1 Tabelle)
- [Vereinsparameter](datenmodell-diagramme/vereinsparameter.md) (3 Tabellen)
- [Kassenbuch-Stammdaten](datenmodell-diagramme/kassenbuch-stammdaten.md) (13 Tabellen)
- [Kontoumsatz und Buchung](datenmodell-diagramme/kontoumsatz-und-buchung.md) (5 Tabellen)
- [Anmeldung, Rollen und Rechte](datenmodell-diagramme/anmeldung-rollen-und-rechte.md) (7 Tabellen)
- [Partner: Personen und Organisationen](datenmodell-diagramme/partner-personen-und-organisationen.md) (10 Tabellen)
- [Mitgliedschaft](datenmodell-diagramme/mitgliedschaft.md) (13 Tabellen)
- [Dokumente](datenmodell-diagramme/dokumente.md) (15 Tabellen)
- [Kontoabgleich und Kassenbericht](datenmodell-diagramme/kontoabgleich-und-kassenbericht.md) (1 Tabelle)
- [Belege](datenmodell-diagramme/belege.md) (3 Tabellen)
- [Bankverbindungen von Partnern](datenmodell-diagramme/bankverbindungen-von-partnern.md) (2 Tabellen)
- [SEPA-Mandate](datenmodell-diagramme/sepa-mandate.md) (4 Tabellen)
- [Beitragslauf und Forderungen](datenmodell-diagramme/beitragslauf-und-forderungen.md) (5 Tabellen)
- [Lastschriftlauf](datenmodell-diagramme/lastschriftlauf.md) (4 Tabellen)
- [Zahlungen](datenmodell-diagramme/zahlungen.md) (1 Tabelle)
- [Rücklastschriften](datenmodell-diagramme/ruecklastschriften.md) (2 Tabellen)
- [Guthaben](datenmodell-diagramme/guthaben.md) (1 Tabelle)
- [Vorabankündigung](datenmodell-diagramme/vorabankuendigung.md) (1 Tabelle)
- [Gremien, Ämter und Beschlüsse](datenmodell-diagramme/gremien-aemter-und-beschluesse.md) (8 Tabellen)
- [Inventar](datenmodell-diagramme/inventar.md) (5 Tabellen)
- [Adressabgleich](datenmodell-diagramme/adressabgleich.md) (2 Tabellen)
- [Adressverzeichnis](datenmodell-diagramme/adressverzeichnis.md) (5 Tabellen)
- [Entscheidungsdatenbank](datenmodell-diagramme/entscheidungsdatenbank.md) (3 Tabellen)
- [Anträge](datenmodell-diagramme/antraege.md) (11 Tabellen)
- [Förderstufen und Förderrichtlinie](datenmodell-diagramme/foerderstufen-und-foerderrichtlinie.md) (2 Tabellen)
- [Auszahlung und Verwendungsnachweis](datenmodell-diagramme/auszahlung-und-verwendungsnachweis.md) (2 Tabellen)
- [Abstimmungen](datenmodell-diagramme/abstimmungen.md) (5 Tabellen)
- [Veranstaltungen und Helferplanung](datenmodell-diagramme/veranstaltungen-und-helferplanung.md) (5 Tabellen)
- [Gruppen](datenmodell-diagramme/gruppen.md) (3 Tabellen)
- [Projekte](datenmodell-diagramme/projekte.md) (2 Tabellen)
- [Rücklagen](datenmodell-diagramme/ruecklagen.md) (3 Tabellen)
- [Partnerrollen](datenmodell-diagramme/partnerrollen.md) (2 Tabellen)
- [Gespeicherte Filter und regelbasierte Gruppen](datenmodell-diagramme/gespeicherte-filter-und-regelbasierte-gruppen.md) (2 Tabellen)
- [Freie Merkmale](datenmodell-diagramme/freie-merkmale.md) (4 Tabellen)
- [Kommunikation: Zwecke, Einwilligungen, Vorgaben](datenmodell-diagramme/kommunikation-zwecke-einwilligungen-vorgaben.md) (4 Tabellen)
- [Schwärzen im Änderungsprotokoll, Anonymisieren](datenmodell-diagramme/schwaerzen-im-aenderungsprotokoll-anonymisieren.md) (1 Tabelle)
- [Kommunikation: Vorlagen](datenmodell-diagramme/kommunikation-vorlagen.md) (2 Tabellen)
- [Kommunikation: Aussendungen und Nachrichten](datenmodell-diagramme/kommunikation-aussendungen-und-nachrichten.md) (3 Tabellen)
- [Löschen von Dokumenten und Merkmalswerten](datenmodell-diagramme/loeschen-von-dokumenten-und-merkmalswerten.md) (3 Tabellen)
- [Kommunikation: Zustellereignisse und E-Mail-Versand](datenmodell-diagramme/kommunikation-zustellereignisse-und-e-mail-versand.md) (1 Tabelle)
- [E-Mail-Postfach: Eingangsmails](datenmodell-diagramme/e-mail-postfach-eingangsmails.md) (2 Tabellen)
- [Mitgliederversammlung: Versammlung, Tagesordnung, Teilnehmerliste](datenmodell-diagramme/mitgliederversammlung-versammlung-tagesordnung-teilnehmerliste.md) (3 Tabellen)
- [Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll](datenmodell-diagramme/mitgliederversammlung-durchfuehren-vollmachten-ergebnisse-protokoll.md) (3 Tabellen)
- [Öffentliche Formulare: Formulareingänge](datenmodell-diagramme/oeffentliche-formulare-formulareingaenge.md) (3 Tabellen)
- [Schnittstelle für bewilligte Förderanträge](datenmodell-diagramme/schnittstelle-fuer-bewilligte-foerderantraege.md) (1 Tabelle)
- [Kommunikation: Briefe und Briefstapel](datenmodell-diagramme/kommunikation-briefe-und-briefstapel.md) (2 Tabellen)
- [Kommunikation: Briefstapel ersetzen](datenmodell-diagramme/kommunikation-briefstapel-ersetzen.md) (1 Tabelle)
- [Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen](datenmodell-diagramme/kommunikation-qr-code-post-lieber-per-e-mail-auf-briefen.md) (3 Tabellen)
- [Kommunikation: Anhänge an Mails und Briefen](datenmodell-diagramme/kommunikation-anhaenge-an-mails-und-briefen.md) (3 Tabellen)
- [Kommunikation: Ausgang mit Freigabe für Einzelnachrichten](datenmodell-diagramme/kommunikation-ausgang-mit-freigabe-fuer-einzelnachrichten.md) (1 Tabelle)
- [Bearbeiten vor dem Versand](datenmodell-diagramme/bearbeiten-vor-dem-versand.md) (1 Tabelle)
- [Freigabe zurücknehmen](datenmodell-diagramme/freigabe-zuruecknehmen.md) (1 Tabelle)
- [Mahnwesen](datenmodell-diagramme/mahnwesen.md) (5 Tabellen)
- [Anmeldung zur Versammlung im Portal](datenmodell-diagramme/anmeldung-zur-versammlung-im-portal.md) (1 Tabelle)
- [Anträge zur Versammlung und Brief nach Rückläufer](datenmodell-diagramme/antraege-zur-versammlung-und-brief-nach-ruecklaeufer.md) (1 Tabelle)
- [Helfererinnerung und kurze Formulare](datenmodell-diagramme/helfererinnerung-und-kurze-formulare.md) (1 Tabelle)
- [Partner zusammenführen und Massenänderungen](datenmodell-diagramme/partner-zusammenfuehren-und-massenaenderungen.md) (3 Tabellen)
- [Stammdatenpflege: gleiche E-Mail und gleiche IBAN](datenmodell-diagramme/stammdatenpflege-gleiche-e-mail-und-gleiche-iban.md) (2 Tabellen)
- [Haushaltsplan](datenmodell-diagramme/haushaltsplan.md) (2 Tabellen)
- [Regelwerke und Formularfassungen](datenmodell-diagramme/regelwerke-und-formularfassungen.md) (6 Tabellen)
- [Vorstandskommunikation](datenmodell-diagramme/vorstandskommunikation.md) (5 Tabellen)
- [Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang](datenmodell-diagramme/tests-wiedervorlagen-rueckzahlungen-antragstellerzugang.md) (4 Tabellen)
- [Weiterbelastete Rücklastschriftgebühr](datenmodell-diagramme/weiterbelastete-ruecklastschriftgebuehr.md) (1 Tabelle)
- [Überweisungsdatei](datenmodell-diagramme/ueberweisungsdatei.md) (2 Tabellen)
- [Ausbuchung uneinbringlicher Forderungen](datenmodell-diagramme/ausbuchung-uneinbringlicher-forderungen.md) (1 Tabelle)
- [Betriebsphase und Abnahme](datenmodell-diagramme/betriebsphase-und-abnahme.md) (1 Tabelle)
- [Nachkontrolle bei abgeschalteter Zweitfreigabe](datenmodell-diagramme/nachkontrolle-bei-abgeschalteter-zweitfreigabe.md) (2 Tabellen)
- [Sicherungsläufe](datenmodell-diagramme/sicherungslaeufe.md) (1 Tabelle)
- [Notizen zur Person](datenmodell-diagramme/notizen-zur-person.md) (1 Tabelle)
- [Externe Ablage: Dokumentablage, Vereins-Export, Import-Ordner](datenmodell-diagramme/externe-ablage-dokumentablage-vereins-export-import-ordner.md) (7 Tabellen)
- [Systemmails im Kommunikationsverlauf](datenmodell-diagramme/systemmails-im-kommunikationsverlauf.md) (1 Tabelle)
- [Berichte: Exportprotokoll und Jahresbericht](datenmodell-diagramme/berichte-exportprotokoll-und-jahresbericht.md) (2 Tabellen)
- [Zusammenfassung „Zu erledigen“ per E-Mail](datenmodell-diagramme/zusammenfassung-zu-erledigen-per-e-mail.md) (1 Tabelle)
- [Einheitliche Tabellennamen](datenmodell-diagramme/einheitliche-tabellennamen.md) (1 Tabelle)
- [Datenschutzvorgänge](datenmodell-diagramme/datenschutzvorgaenge.md) (2 Tabellen)
- [Nachweis der Datenschutzinformation](datenmodell-diagramme/nachweis-der-datenschutzinformation.md) (1 Tabelle)
- [Verpflichtung auf Vertraulichkeit](datenmodell-diagramme/verpflichtung-auf-vertraulichkeit.md) (1 Tabelle)
- [Auslagenerstattung](datenmodell-diagramme/auslagenerstattung.md) (2 Tabellen)
- [Verarbeitungssperre](datenmodell-diagramme/verarbeitungssperre.md) (1 Tabelle)
- [Namensantrag und Zugriffsprotokoll](datenmodell-diagramme/namensantrag-und-zugriffsprotokoll.md) (2 Tabellen)
- [Exportvorlagen](datenmodell-diagramme/exportvorlagen.md) (1 Tabelle)
- [Vereins-Export auf Anforderung](datenmodell-diagramme/vereins-export-auf-anforderung.md) (1 Tabelle)
- [Spenden und Zuwendungsbestätigungen](datenmodell-diagramme/spenden-und-zuwendungsbestaetigungen.md) (6 Tabellen)
- [Ausgangsrechnungen](datenmodell-diagramme/ausgangsrechnungen.md) (6 Tabellen)
- [Verrechnung von Spenden und Portal-Dateien](datenmodell-diagramme/verrechnung-von-spenden-und-portal-dateien.md) (2 Tabellen)
- [Kalender-Abo](datenmodell-diagramme/kalender-abo.md) (1 Tabelle)
