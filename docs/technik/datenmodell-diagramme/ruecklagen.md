# Rücklagen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `ruecklage`, `ruecklage_bewegung`, `ruecklage_zustand`.

```mermaid
erDiagram
    ruecklage {
        bigint id PK
        text art
        timestamptz angelegt_am
    }
    ruecklage_bewegung {
        bigint id PK
        bigint ruecklage_id FK
        text art
        date stichtag
        fundus.betrag betrag
        bigint beschluss_id FK
        text begruendung
        bigint storno_von FK, UK
        bigint erfasst_von FK
        timestamptz erfasst_am
    }
    ruecklage_zustand {
        bigint id PK
        bigint ruecklage_id FK, UK
        daterange gueltig UK
        text bezeichnung
        text zweck
        bigint projekt_id FK
        bigint beschluss_id FK
        date verwendung_bis
    }
    beschluss
    projekt
    users
    beschluss |o--o{ ruecklage_bewegung : "beschluss_id"
    users |o--o{ ruecklage_bewegung : "erfasst_von"
    ruecklage ||--o{ ruecklage_bewegung : "ruecklage_id"
    ruecklage_bewegung |o--o| ruecklage_bewegung : "storno_von"
    beschluss |o--o{ ruecklage_zustand : "beschluss_id"
    projekt |o--o{ ruecklage_zustand : "projekt_id"
    ruecklage ||--o{ ruecklage_zustand : "ruecklage_id"
```
