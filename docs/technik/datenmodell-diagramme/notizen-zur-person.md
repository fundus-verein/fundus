# Notizen zur Person

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `notiz`.

```mermaid
erDiagram
    notiz {
        bigint id PK
        bigint partner_id FK
        date datum
        text text
        text sichtbarkeit
    }
    partner
    partner ||--o{ notiz : "partner_id"
```
