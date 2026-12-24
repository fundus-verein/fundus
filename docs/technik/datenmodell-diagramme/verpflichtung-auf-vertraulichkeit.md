# Verpflichtung auf Vertraulichkeit

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `vertraulichkeitsverpflichtung`.

```mermaid
erDiagram
    vertraulichkeitsverpflichtung {
        bigint id PK
        bigint user_id FK, UK
        date fassung_ab UK
        timestamptz bestaetigt_am
    }
    users
    users ||--o{ vertraulichkeitsverpflichtung : "user_id"
```
