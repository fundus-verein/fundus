# Nachweis der Datenschutzinformation

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `partner_datenschutzinformation`.

```mermaid
erDiagram
    partner_datenschutzinformation {
        bigint id PK
        bigint partner_id FK, UK
        date fassung_ab UK
        date informiert_am
        text weg
        bigint nachricht_id FK
        bigint vermerkt_von FK
        timestamptz vermerkt_am
        text kommentar
    }
    nachricht
    partner
    users
    nachricht |o--o{ partner_datenschutzinformation : "nachricht_id"
    partner ||--o{ partner_datenschutzinformation : "partner_id"
    users |o--o{ partner_datenschutzinformation : "vermerkt_von"
```
