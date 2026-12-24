# Schwärzen im Änderungsprotokoll, Anonymisieren

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `protokoll_schwaerzung`.

```mermaid
erDiagram
    protokoll_schwaerzung {
        bigint id PK
        bigint partner_id FK
        text grund
        bigint[] lfd_nrn
        timestamptz angelegt_am
        bigint dokument_id
        text anlass
    }
    partner
    partner |o--o{ protokoll_schwaerzung : "partner_id"
```
