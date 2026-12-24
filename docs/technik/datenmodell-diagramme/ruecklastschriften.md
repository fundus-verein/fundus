# Rücklastschriften

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `ruecklastschrift`, `ruecklastschrift_mitteilung`.

Verwiesen wird hierher außerdem von: `ruecklastschrift_gebuehr` (Weiterbelastete Rücklastschriftgebühr).

```mermaid
erDiagram
    ruecklastschrift {
        bigint id PK
        bigint lastschriftlauf_position_id FK, UK
        text grund_code
        text grund
        date rueckgabetag
        bigint kontoumsatz_id FK, UK
        boolean mandat_gesperrt
        text bemerkung
        bigint erfasst_von FK
        timestamptz erfasst_am
        bigint zahlung_id FK, UK
    }
    ruecklastschrift_mitteilung {
        bigint ruecklastschrift_id FK, PK
        bigint nachricht_id FK, PK
    }
    kontoumsatz
    lastschriftlauf_position
    nachricht
    users
    zahlung
    users ||--o{ ruecklastschrift : "erfasst_von"
    kontoumsatz |o--o| ruecklastschrift : "kontoumsatz_id"
    lastschriftlauf_position ||--o| ruecklastschrift : "lastschriftlauf_position_id"
    zahlung ||--o| ruecklastschrift : "zahlung_id"
    nachricht ||--o{ ruecklastschrift_mitteilung : "nachricht_id"
    ruecklastschrift ||--o{ ruecklastschrift_mitteilung : "ruecklastschrift_id"
```
