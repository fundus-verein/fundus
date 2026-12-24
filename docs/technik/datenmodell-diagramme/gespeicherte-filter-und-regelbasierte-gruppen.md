# Gespeicherte Filter und regelbasierte Gruppen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `gespeicherter_filter`, `gespeicherter_filter_zustand`.

Verwiesen wird hierher außerdem von: `aussendung` (Kommunikation: Aussendungen und Nachrichten), `gruppe_zustand` (Gruppen).

```mermaid
erDiagram
    gespeicherter_filter {
        bigint id PK
        text liste
        timestamptz angelegt_am
        bigint besitzer_id FK
    }
    gespeicherter_filter_zustand {
        bigint id PK
        bigint gespeicherter_filter_id FK, UK
        daterange gueltig UK
        text bezeichnung
        text beschreibung
        jsonb definition
    }
    users
    users |o--o{ gespeicherter_filter : "besitzer_id"
    gespeicherter_filter ||--o{ gespeicherter_filter_zustand : "gespeicherter_filter_id"
```
