# Exportvorlagen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `exportvorlage`.

```mermaid
erDiagram
    exportvorlage {
        bigint id PK
        bigint user_id FK, UK
        text liste UK
        text bezeichnung UK
        jsonb spalten
    }
    users
    users ||--o{ exportvorlage : "user_id"
```
