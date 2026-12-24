# Partner zusammenführen und Massenänderungen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `massenaenderung`, `massenaenderung_position`, `partner_zusammenfuehrung`.

```mermaid
erDiagram
    massenaenderung {
        bigint id PK
        text art
        jsonb werte
        text beschreibung
        date gilt_ab
        text auswahl
        date stichtag
        integer trefferzahl
        timestamptz angelegt_am
        bigint angelegt_von FK
        timestamptz ausgefuehrt_am
        bigint ausgefuehrt_von FK
    }
    massenaenderung_position {
        bigint id PK
        bigint massenaenderung_id FK, UK
        bigint partner_id FK
        bigint mitgliedschaft_id FK, UK
        text alt
        text neu
        text hindernis
        text ergebnis
        text fehler
    }
    partner_zusammenfuehrung {
        bigint id PK
        bigint uebernommen_id FK
        bigint ziel_id FK
        text grund
        timestamptz am
        bigint durch FK
        timestamptz aufgehoben_am
        bigint aufgehoben_von FK
        text aufhebungsgrund
    }
    mitgliedschaft
    partner
    users
    users ||--o{ massenaenderung : "angelegt_von"
    users |o--o{ massenaenderung : "ausgefuehrt_von"
    massenaenderung ||--o{ massenaenderung_position : "massenaenderung_id"
    mitgliedschaft ||--o{ massenaenderung_position : "mitgliedschaft_id"
    partner ||--o{ massenaenderung_position : "partner_id"
    users |o--o{ partner_zusammenfuehrung : "aufgehoben_von"
    users ||--o{ partner_zusammenfuehrung : "durch"
    partner ||--o{ partner_zusammenfuehrung : "uebernommen_id"
    partner ||--o{ partner_zusammenfuehrung : "ziel_id"
```
