# Freie Merkmale

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `merkmalsdefinition`, `merkmalsdefinition_zustand`, `merkmalswert`, `merkmalswert_zustand`.

```mermaid
erDiagram
    merkmalsdefinition {
        bigint id PK
        text datentyp
        text gilt_fuer
        timestamptz angelegt_am
    }
    merkmalsdefinition_zustand {
        bigint id PK
        bigint merkmalsdefinition_id FK, UK
        daterange gueltig UK
        text bezeichnung UK
        text[] auswahlwerte
        text recht_sehen FK
        boolean im_portal
        text aufbewahrungsklasse FK
        text erlaeuterung
    }
    merkmalswert {
        bigint id PK
        bigint partner_id FK, UK
        bigint merkmalsdefinition_id FK, UK
        timestamptz angelegt_am
        bigint mitgliedschaft_id FK, UK
    }
    merkmalswert_zustand {
        bigint id PK
        bigint merkmalswert_id FK, UK
        daterange gueltig UK
        text wert
    }
    aufbewahrungsklasse
    mitgliedschaft
    partner
    recht
    aufbewahrungsklasse ||--o{ merkmalsdefinition_zustand : "aufbewahrungsklasse"
    merkmalsdefinition ||--o{ merkmalsdefinition_zustand : "merkmalsdefinition_id"
    recht ||--o{ merkmalsdefinition_zustand : "recht_sehen"
    merkmalsdefinition ||--o{ merkmalswert : "merkmalsdefinition_id"
    mitgliedschaft |o--o{ merkmalswert : "mitgliedschaft_id"
    partner |o--o{ merkmalswert : "partner_id"
    merkmalswert ||--o{ merkmalswert_zustand : "merkmalswert_id"
```
