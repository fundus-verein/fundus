# Partnerrollen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `partner_rolle`, `partnerrolle`.

```mermaid
erDiagram
    partner_rolle {
        bigint id PK
        bigint partner_id FK, UK
        text partnerrolle FK, UK
        daterange gueltig UK
    }
    partnerrolle {
        text schluessel PK
        text bezeichnung UK
        text gilt_fuer
        integer reihenfolge
        boolean aktiv
    }
    partner
    partner ||--o{ partner_rolle : "partner_id"
    partnerrolle ||--o{ partner_rolle : "partnerrolle"
```
