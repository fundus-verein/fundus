# Betriebsphase und Abnahme

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `betriebsphase`.

```mermaid
erDiagram
    betriebsphase {
        bigint id PK
        text art
        timestamptz zeitpunkt
        bigint durch FK
        bigint vorlage_id FK
        text grundlage
        text umfang
        jsonb stand
        text stand_hash
    }
    users
    users |o--o{ betriebsphase : "durch"
    betriebsphase |o--o{ betriebsphase : "vorlage_id"
```
