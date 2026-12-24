# Veranstaltungen und Helferplanung

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `dienst`, `dienst_zusage`, `veranstaltung`, `veranstaltung_anmeldung`, `veranstaltung_anmeldung_ereignis`.

Verwiesen wird hierher außerdem von: `dienst_erinnerung` (Helfererinnerung und kurze Formulare), `wiedervorlage` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang).

```mermaid
erDiagram
    dienst {
        bigint id PK
        bigint veranstaltung_id FK
        timestamptz angelegt_am
        text bezeichnung
        timestamp beginn
        timestamp ende
        integer benoetigt
        boolean gestrichen
    }
    dienst_zusage {
        bigint id PK
        bigint dienst_id FK
        bigint partner_id FK
        text status
        timestamptz zeitpunkt
        text bemerkung
    }
    veranstaltung {
        bigint id PK
        timestamptz angelegt_am
        text bezeichnung
        text art
        timestamp beginn
        timestamp ende
        text ort
        bigint verantwortlich_id FK
        text zielgruppe
        bigint gruppe_id FK
        boolean anmeldung_erforderlich
        integer teilnehmergrenze
        boolean abgesagt
        text absagegrund
        bigint projekt_id FK
    }
    veranstaltung_anmeldung {
        bigint id PK
        bigint veranstaltung_id FK, UK
        bigint partner_id FK, UK
        timestamptz angelegt_am
    }
    veranstaltung_anmeldung_ereignis {
        bigint id PK
        bigint anmeldung_id FK
        text status
        integer personen
        timestamptz zeitpunkt
        text bemerkung
    }
    gruppe
    partner
    projekt
    veranstaltung ||--o{ dienst : "veranstaltung_id"
    dienst ||--o{ dienst_zusage : "dienst_id"
    partner ||--o{ dienst_zusage : "partner_id"
    gruppe |o--o{ veranstaltung : "gruppe_id"
    projekt |o--o{ veranstaltung : "projekt_id"
    partner |o--o{ veranstaltung : "verantwortlich_id"
    partner ||--o{ veranstaltung_anmeldung : "partner_id"
    veranstaltung ||--o{ veranstaltung_anmeldung : "veranstaltung_id"
    veranstaltung_anmeldung ||--o{ veranstaltung_anmeldung_ereignis : "anmeldung_id"
```
