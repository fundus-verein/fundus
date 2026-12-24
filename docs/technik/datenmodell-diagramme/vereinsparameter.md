# Vereinsparameter

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `parameter_aenderung`, `parameter_definition`, `parameter_wert`.

Verwiesen wird hierher außerdem von: `regelwerk_fassung_parameter` (Regelwerke und Formularfassungen).

```mermaid
erDiagram
    parameter_aenderung {
        bigint id PK
        text schluessel FK
        date ab
        jsonb wert
        text grundlage
        text kommentar
        text folge
        text status
        bigint beantragt_von FK
        timestamptz beantragt_am
        bigint entschieden_von FK
        timestamptz entschieden_am
        text ablehnungsgrund
        boolean ohne_zweitfreigabe
    }
    parameter_definition {
        text schluessel PK
        text bereich
        text bezeichnung
        text erklaerung
        text werttyp
        jsonb leitplanken
        jsonb vorgabe
        text herkunft_vorgabe
        text stichtagsregel
        text grundlage_erforderlich
        boolean pflicht
        boolean finanziell
        text kapitel
        text gruppe
        integer reihenfolge
    }
    parameter_wert {
        bigint id PK
        text schluessel FK, UK
        daterange gueltig UK
        jsonb wert
        text herkunft
        text grundlage
        text kommentar
    }
    users
    users ||--o{ parameter_aenderung : "beantragt_von"
    users |o--o{ parameter_aenderung : "entschieden_von"
    parameter_definition ||--o{ parameter_aenderung : "schluessel"
    parameter_definition ||--o{ parameter_wert : "schluessel"
```
