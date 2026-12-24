# Anträge zur Versammlung und Brief nach Rückläufer

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `versammlung_antrag`.

```mermaid
erDiagram
    versammlung_antrag {
        bigint id PK
        bigint versammlung_id FK
        bigint partner_id FK
        text titel
        text wortlaut
        date eingang_am
        date frist_bis
        text status
        text begruendung
        timestamptz entschieden_am
        bigint entschieden_von FK
        timestamptz erfasst_am
    }
    partner
    users
    versammlung
    users |o--o{ versammlung_antrag : "entschieden_von"
    partner ||--o{ versammlung_antrag : "partner_id"
    versammlung ||--o{ versammlung_antrag : "versammlung_id"
```
