# Entscheidungsdatenbank

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `beschluss_schlagwort`, `beschluss_verweis`, `beschluss_zustand`.

```mermaid
erDiagram
    beschluss_schlagwort {
        bigint beschluss_id FK, PK
        text schlagwort PK
    }
    beschluss_verweis {
        bigint id PK
        bigint beschluss_id FK, UK
        bigint bezug_id FK, UK
        text art
        timestamptz angelegt_am
    }
    beschluss_zustand {
        bigint id PK
        bigint beschluss_id FK, UK
        daterange gueltig UK
        text status
        text vermerk
    }
    beschluss
    beschluss ||--o{ beschluss_schlagwort : "beschluss_id"
    beschluss ||--o{ beschluss_verweis : "beschluss_id"
    beschluss ||--o{ beschluss_verweis : "bezug_id"
    beschluss ||--o{ beschluss_zustand : "beschluss_id"
```
