# Systemmails im Kommunikationsverlauf

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `systemmail`.

```mermaid
erDiagram
    systemmail {
        bigint id PK
        bigint partner_id FK
        text an
        text betreff
        text inhalt_html
        timestamptz gesendet_am
    }
    partner
    partner ||--o{ systemmail : "partner_id"
```
