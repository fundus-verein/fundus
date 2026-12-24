# Bearbeiten vor dem Versand

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `nachricht_bearbeitung`.

```mermaid
erDiagram
    nachricht_bearbeitung {
        bigint id PK
        bigint nachricht_id FK
        bigint bearbeitet_von FK
        timestamptz bearbeitet_am
        text grund
        text kanal_vorher
    }
    nachricht_ausgang
    users
    users ||--o{ nachricht_bearbeitung : "bearbeitet_von"
    nachricht_ausgang ||--o{ nachricht_bearbeitung : "nachricht_id"
```
