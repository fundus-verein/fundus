# Inventar

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `bestandsbestaetigung`, `bestandsbestaetigung_gegenstand`, `bestandsbestaetigung_leer`, `inventargegenstand`, `inventargegenstand_zustand`.

Verwiesen wird hierher außerdem von: `dokument_bezug` (Dokumente), `wiedervorlage` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang).

```mermaid
erDiagram
    bestandsbestaetigung {
        bigint id PK
        bigint partner_id FK, UK
        integer jahr UK
        date bestaetigt_am
        bigint dokument_id FK
        text bemerkung
        timestamptz angelegt_am
    }
    bestandsbestaetigung_gegenstand {
        bigint bestandsbestaetigung_id FK, PK
        bigint inventargegenstand_id FK, PK
        text bezeichnung
        boolean vorhanden
    }
    bestandsbestaetigung_leer {
        bigint buchung_id FK, PK
        text begruendung
        timestamptz angelegt_am
    }
    inventargegenstand {
        bigint id PK
        bigint inventarnummer UK
        text bezeichnung
        date anschaffungsdatum
        fundus.betrag anschaffungswert
        bigint buchung_id FK
        timestamptz angelegt_am
    }
    inventargegenstand_zustand {
        bigint id PK
        bigint inventargegenstand_id FK, UK
        daterange gueltig UK
        text standort
        text verbleib
        bigint partner_id FK
        bigint leihvertrag_id FK
        date rueckgabe_bis
        text begruendung
        text beschluss
    }
    buchung
    dokument
    partner
    dokument ||--o{ bestandsbestaetigung : "dokument_id"
    partner ||--o{ bestandsbestaetigung : "partner_id"
    bestandsbestaetigung ||--o{ bestandsbestaetigung_gegenstand : "bestandsbestaetigung_id"
    inventargegenstand ||--o{ bestandsbestaetigung_gegenstand : "inventargegenstand_id"
    buchung ||--o| bestandsbestaetigung_leer : "buchung_id"
    buchung |o--o{ inventargegenstand : "buchung_id"
    inventargegenstand ||--o{ inventargegenstand_zustand : "inventargegenstand_id"
    dokument |o--o{ inventargegenstand_zustand : "leihvertrag_id"
    partner |o--o{ inventargegenstand_zustand : "partner_id"
```
