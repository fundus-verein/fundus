# Gruppen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `gruppe`, `gruppe_partner`, `gruppe_zustand`.

Verwiesen wird hierher außerdem von: `aussendung` (Kommunikation: Aussendungen und Nachrichten), `veranstaltung` (Veranstaltungen und Helferplanung).

```mermaid
erDiagram
    gruppe {
        bigint id PK
        timestamptz angelegt_am
    }
    gruppe_partner {
        bigint id PK
        bigint gruppe_id FK, UK
        bigint partner_id FK, UK
        daterange gueltig UK
        text rolle
    }
    gruppe_zustand {
        bigint id PK
        bigint gruppe_id FK, UK
        daterange gueltig UK
        text bezeichnung UK
        text zweck
        bigint verantwortlich_id FK
        text art
        bigint filter_id FK
    }
    gespeicherter_filter
    partner
    gruppe ||--o{ gruppe_partner : "gruppe_id"
    partner ||--o{ gruppe_partner : "partner_id"
    gespeicherter_filter |o--o{ gruppe_zustand : "filter_id"
    gruppe ||--o{ gruppe_zustand : "gruppe_id"
    partner |o--o{ gruppe_zustand : "verantwortlich_id"
```
