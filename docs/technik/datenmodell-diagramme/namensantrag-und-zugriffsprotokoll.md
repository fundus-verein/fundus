# Namensantrag und Zugriffsprotokoll

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `partner_name_aenderung`, `zugriffsprotokoll`.

```mermaid
erDiagram
    partner_name_aenderung {
        bigint id PK
        bigint partner_id FK
        text vorname
        text nachname
        date gilt_ab
        text begruendung
        timestamptz eingegangen_am
        text status
        timestamptz erledigt_am
        bigint erledigt_von FK
        text ablehnungsgrund
    }
    zugriffsprotokoll {
        bigint id PK
        timestamptz zeitpunkt
        bigint user_id FK
        text art
        text gegenstand
        bigint partner_id FK
        integer anzahl
        text zweck
        text empfaenger
    }
    partner
    users
    users |o--o{ partner_name_aenderung : "erledigt_von"
    partner ||--o{ partner_name_aenderung : "partner_id"
    partner |o--o{ zugriffsprotokoll : "partner_id"
    users |o--o{ zugriffsprotokoll : "user_id"
```
