# Mahnwesen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `mahnsperre`, `mahnstufe`, `mahnstufe_zustand`, `mahnung`, `mahnung_forderung`.

```mermaid
erDiagram
    mahnsperre {
        bigint id PK
        bigint partner_id FK, UK
        daterange gueltig UK
        text grund
    }
    mahnstufe {
        bigint id PK
        text schluessel UK
    }
    mahnstufe_zustand {
        bigint id PK
        bigint mahnstufe_id FK, UK
        daterange gueltig UK
        text bezeichnung
        smallint reihenfolge UK
        smallint abstand_tage
    }
    mahnung {
        bigint id PK
        bigint schuldner_partner_id FK
        bigint mahnstufe_id FK
        smallint reihenfolge
        text bezeichnung
        date tag
        fundus.betrag betrag
        bigint nachricht_id FK, UK
        bigint erstellt_von FK
        timestamptz erstellt_am
    }
    mahnung_forderung {
        bigint mahnung_id FK, PK
        bigint forderung_id FK, PK
        smallint reihenfolge
        fundus.betrag offen
    }
    forderung
    nachricht
    partner
    users
    partner ||--o{ mahnsperre : "partner_id"
    mahnstufe ||--o{ mahnstufe_zustand : "mahnstufe_id"
    users ||--o{ mahnung : "erstellt_von"
    mahnstufe ||--o{ mahnung : "mahnstufe_id"
    nachricht |o--o| mahnung : "nachricht_id"
    partner ||--o{ mahnung : "schuldner_partner_id"
    forderung ||--o{ mahnung_forderung : "forderung_id"
    mahnung ||--o{ mahnung_forderung : "mahnung_id"
```
