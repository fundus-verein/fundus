# Verarbeitungssperre

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `partner_verarbeitungssperre`.

```mermaid
erDiagram
    partner_verarbeitungssperre {
        bigint id PK
        bigint partner_id FK, UK
        daterange gueltig UK
        text umfang
        text grund
        bigint betroffenenanfrage_id FK
    }
    betroffenenanfrage
    partner
    betroffenenanfrage |o--o{ partner_verarbeitungssperre : "betroffenenanfrage_id"
    partner ||--o{ partner_verarbeitungssperre : "partner_id"
```
