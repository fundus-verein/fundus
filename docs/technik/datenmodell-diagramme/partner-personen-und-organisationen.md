# Partner: Personen und Organisationen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `anschrift`, `anschrift_zustand`, `email_adresse`, `email_adresse_zustand`, `organisationsname`, `partner`, `personendaten`, `personenname`, `telefonnummer`, `telefonnummer_zustand`.

Verwiesen wird hierher außerdem von: `abstimmung_stimmberechtigt` (Abstimmungen), `adressabgleich_ergebnis` (Adressabgleich), `amt_besetzung` (Gremien, Ämter und Beschlüsse), `antrag` (Anträge), `auslagenantrag` (Auslagenerstattung), `aussendung_empfaenger` (Kommunikation: Aussendungen und Nachrichten), `bankverbindung` (Bankverbindungen von Partnern), `bankverbindung_aenderung` (Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen), `beitragslauf_position` (Beitragslauf und Forderungen), `benutzer_partner` (Abstimmungen), `bestandsbestaetigung` (Inventar), `betroffenenanfrage` (Datenschutzvorgänge), `buchung_zeile` (Kontoumsatz und Buchung), `dienst_erinnerung` (Helfererinnerung und kurze Formulare), `dienst_zusage` (Veranstaltungen und Helferplanung), `dokument_bezug` (Dokumente), `eingangsmail` (E-Mail-Postfach: Eingangsmails), `einwilligung` (Kommunikation: Zwecke, Einwilligungen, Vorgaben), `forderung` (Beitragslauf und Forderungen), `formulareingang` (Öffentliche Formulare: Formulareingänge), `gemeinsamkeit_partner` (Stammdatenpflege: gleiche E-Mail und gleiche IBAN), `gruppe_partner` (Gruppen), `gruppe_zustand` (Gruppen), `guthaben` (Guthaben), `inventargegenstand_zustand` (Inventar), `ki_vorschlag` (Dokumente), `kommunikationsvorgabe` (Kommunikation: Zwecke, Einwilligungen, Vorgaben), `leistungsvereinbarung` (Ausgangsrechnungen), `mahnsperre` (Mahnwesen), `mahnung` (Mahnwesen), `massenaenderung_position` (Partner zusammenführen und Massenänderungen), `merkmalswert` (Freie Merkmale), `mitgliedschaft` (Mitgliedschaft), `nachricht` (Kommunikation: Aussendungen und Nachrichten), `notiz` (Notizen zur Person), `partner_datenschutzinformation` (Nachweis der Datenschutzinformation), `partner_name_aenderung` (Namensantrag und Zugriffsprotokoll), `partner_rolle` (Partnerrollen), `partner_verarbeitungssperre` (Verarbeitungssperre), `partner_zusammenfuehrung` (Partner zusammenführen und Massenänderungen), `projekt_zustand` (Projekte), `protokoll_schwaerzung` (Schwärzen im Änderungsprotokoll, Anonymisieren), `rechnung` (Ausgangsrechnungen), `sepa_mandat` (SEPA-Mandate), `sitzung_teilnahme` (Vorstandskommunikation), `spende` (Spenden und Zuwendungsbestätigungen), `spendenvereinbarung` (Spenden und Zuwendungsbestätigungen), `systemmail` (Systemmails im Kommunikationsverlauf), `umstellcode` (Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen), `veranstaltung` (Veranstaltungen und Helferplanung), `veranstaltung_anmeldung` (Veranstaltungen und Helferplanung), `versammlung_abstimmung` (Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll), `versammlung_anmeldung` (Anmeldung zur Versammlung im Portal), `versammlung_antrag` (Anträge zur Versammlung und Brief nach Rückläufer), `versammlung_geborene_stimmberechtigte` (Gremien, Ämter und Beschlüsse), `versammlung_teilnahme` (Mitgliederversammlung: Versammlung, Tagesordnung, Teilnehmerliste), `versammlung_vollmacht` (Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll), `wiedervorlage` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang), `zugriffsprotokoll` (Namensantrag und Zugriffsprotokoll), `zuwendungsbestaetigung` (Spenden und Zuwendungsbestätigungen).

```mermaid
erDiagram
    anschrift {
        bigint id PK
        bigint partner_id FK
        text art
        timestamptz angelegt_am
    }
    anschrift_zustand {
        bigint id PK
        bigint anschrift_id FK, UK
        daterange gueltig UK
        text c_o
        text strasse
        text hausnummer
        text adresszusatz
        text plz
        text ort
        text land
    }
    email_adresse {
        bigint id PK
        bigint partner_id FK
        timestamptz angelegt_am
    }
    email_adresse_zustand {
        bigint id PK
        bigint email_adresse_id FK, UK
        daterange gueltig UK
        text adresse
        date bestaetigt_am
        date unzustellbar_seit
    }
    organisationsname {
        bigint id PK
        bigint partner_id FK, UK
        daterange gueltig UK
        text name
        text namenszusatz
        text rechtsform
        text registernummer
        text briefanrede
    }
    partner {
        bigint id PK
        bigint partnernummer UK
        text typ
        timestamptz angelegt_am
    }
    personendaten {
        bigint id PK
        bigint partner_id FK, UK
        daterange gueltig UK
        date geburtsdatum
        date sterbedatum
    }
    personenname {
        bigint id PK
        bigint partner_id FK, UK
        daterange gueltig UK
        text anrede
        text titel
        text vorname
        text nachname
        text namenszusatz
        text briefanrede
    }
    telefonnummer {
        bigint id PK
        bigint partner_id FK
        timestamptz angelegt_am
    }
    telefonnummer_zustand {
        bigint id PK
        bigint telefonnummer_id FK, UK
        daterange gueltig UK
        text nummer
        text art
    }
    partner ||--o{ anschrift : "partner_id"
    anschrift ||--o{ anschrift_zustand : "anschrift_id"
    partner ||--o{ email_adresse : "partner_id"
    email_adresse ||--o{ email_adresse_zustand : "email_adresse_id"
    partner ||--o{ organisationsname : "partner_id"
    partner ||--o{ personendaten : "partner_id"
    partner ||--o{ personenname : "partner_id"
    partner ||--o{ telefonnummer : "partner_id"
    telefonnummer ||--o{ telefonnummer_zustand : "telefonnummer_id"
```
