# Projekte

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `projekt`, `projekt_zustand`.

Verwiesen wird hierher außerdem von: `auslagenantrag_position` (Auslagenerstattung), `buchung_zeile` (Kontoumsatz und Buchung), `haushaltsplan_ansatz` (Haushaltsplan), `ruecklage_zustand` (Rücklagen), `spende` (Spenden und Zuwendungsbestätigungen), `spendenvereinbarung_zustand` (Spenden und Zuwendungsbestätigungen), `veranstaltung` (Veranstaltungen und Helferplanung).

```mermaid
erDiagram
    projekt {
        bigint id PK
        bigint projektnummer UK
        timestamptz angelegt_am
    }
    projekt_zustand {
        bigint id PK
        bigint projekt_id FK, UK
        daterange gueltig UK
        text bezeichnung
        text art
        bigint verantwortlich_id FK
        bigint beschluss_id FK
    }
    beschluss
    partner
    beschluss |o--o{ projekt_zustand : "beschluss_id"
    projekt ||--o{ projekt_zustand : "projekt_id"
    partner |o--o{ projekt_zustand : "verantwortlich_id"
```
