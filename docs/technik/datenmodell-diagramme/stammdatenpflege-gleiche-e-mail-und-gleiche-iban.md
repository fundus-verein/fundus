# Stammdatenpflege: gleiche E-Mail und gleiche IBAN

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `gemeinsamkeit`, `gemeinsamkeit_partner`.

```mermaid
erDiagram
    gemeinsamkeit {
        bigint id PK
        text art
        text suchwert
        bigint entschieden_von FK
        timestamptz entschieden_am
        timestamptz aufgehoben_am
        bigint aufgehoben_von FK
    }
    gemeinsamkeit_partner {
        bigint gemeinsamkeit_id FK, PK
        bigint partner_id FK, PK
    }
    partner
    users
    users |o--o{ gemeinsamkeit : "aufgehoben_von"
    users ||--o{ gemeinsamkeit : "entschieden_von"
    gemeinsamkeit ||--o{ gemeinsamkeit_partner : "gemeinsamkeit_id"
    partner ||--o{ gemeinsamkeit_partner : "partner_id"
```
