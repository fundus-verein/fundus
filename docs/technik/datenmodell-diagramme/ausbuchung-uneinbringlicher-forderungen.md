# Ausbuchung uneinbringlicher Forderungen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `ausbuchung`.

```mermaid
erDiagram
    ausbuchung {
        bigint id PK
        bigint forderung_id FK
        fundus.betrag betrag
        text grund
        bigint beschluss_id FK
        boolean ohne_zweitfreigabe
        bigint beantragt_von FK
        timestamptz beantragt_am
        timestamptz entschieden_am
        bigint entschieden_von FK
        text entscheidung
        text entscheidung_bemerkung
    }
    beschluss
    forderung
    users
    users ||--o{ ausbuchung : "beantragt_von"
    beschluss |o--o{ ausbuchung : "beschluss_id"
    users |o--o{ ausbuchung : "entschieden_von"
    forderung ||--o{ ausbuchung : "forderung_id"
```
