# Haushaltsplan

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `haushaltsplan`, `haushaltsplan_ansatz`.

```mermaid
erDiagram
    haushaltsplan {
        bigint id PK
        bigint geschaeftsjahr_id FK, UK
        integer version UK
        text bemerkung
        timestamptz angelegt_am
        bigint angelegt_von FK
        text status
        bigint beschluss_id FK
        timestamptz beschlossen_am
        bigint beschlossen_von FK
    }
    haushaltsplan_ansatz {
        bigint id PK
        bigint haushaltsplan_id FK, UK
        bigint buchungskategorie_id FK, UK
        bigint projekt_id FK, UK
        fundus.betrag einnahmen
        fundus.betrag ausgaben
        boolean foerdervolumen
        text bemerkung
    }
    beschluss
    buchungskategorie
    geschaeftsjahr
    projekt
    users
    users ||--o{ haushaltsplan : "angelegt_von"
    users |o--o{ haushaltsplan : "beschlossen_von"
    beschluss |o--o{ haushaltsplan : "beschluss_id"
    geschaeftsjahr ||--o{ haushaltsplan : "geschaeftsjahr_id"
    buchungskategorie |o--o{ haushaltsplan_ansatz : "buchungskategorie_id"
    haushaltsplan ||--o{ haushaltsplan_ansatz : "haushaltsplan_id"
    projekt |o--o{ haushaltsplan_ansatz : "projekt_id"
```
