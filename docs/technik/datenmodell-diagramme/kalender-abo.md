# Kalender-Abo

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `kalender_abo`.

```mermaid
erDiagram
    kalender_abo {
        bigint id PK
        bigint user_id FK
        text umfang
        text token_hash UK
        timestamptz angelegt_am
        timestamptz beendet_am
    }
    users
    users ||--o{ kalender_abo : "user_id"
```
