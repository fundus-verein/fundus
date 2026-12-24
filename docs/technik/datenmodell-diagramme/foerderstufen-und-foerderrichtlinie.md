# Förderstufen und Förderrichtlinie

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `foerderstufe`, `foerderstufe_zustand`.

Verwiesen wird hierher außerdem von: `antrag_entscheidung` (Anträge).

```mermaid
erDiagram
    foerderstufe {
        bigint id PK
        text schluessel UK
    }
    foerderstufe_zustand {
        bigint id PK
        bigint foerderstufe_id FK, UK
        daterange gueltig UK
        text bezeichnung UK
        fundus.betrag bis_betrag UK
        boolean einzelentscheidung
        integer hoechstzahl_jahr
        integer nachweis_frist_monate
    }
    foerderstufe ||--o{ foerderstufe_zustand : "foerderstufe_id"
```
