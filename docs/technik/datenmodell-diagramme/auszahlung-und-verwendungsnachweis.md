# Auszahlung und Verwendungsnachweis

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `antrag_auszahlung`, `antrag_verwendungsnachweis`.

Verwiesen wird hierher außerdem von: `ueberweisungsdatei_position` (Überweisungsdatei).

```mermaid
erDiagram
    antrag_auszahlung {
        bigint id PK
        bigint antrag_id FK
        fundus.betrag betrag
        date ausgezahlt_am
        text kommentar
        bigint erfasst_von FK
        boolean ohne_zweitfreigabe
        timestamptz freigabe_am
        bigint freigabe_von FK
        text freigabe_ergebnis
        text freigabe_grund
        bigint bankverbindung_id FK
        bigint buchung_id FK, UK
    }
    antrag_verwendungsnachweis {
        bigint id PK
        bigint antrag_id FK
        date eingegangen_am
        text inhalt
        bigint erfasst_von FK
    }
    antrag
    bankverbindung
    buchung
    users
    antrag ||--o{ antrag_auszahlung : "antrag_id"
    bankverbindung |o--o{ antrag_auszahlung : "bankverbindung_id"
    buchung |o--o| antrag_auszahlung : "buchung_id"
    users ||--o{ antrag_auszahlung : "erfasst_von"
    users |o--o{ antrag_auszahlung : "freigabe_von"
    antrag ||--o{ antrag_verwendungsnachweis : "antrag_id"
    users ||--o{ antrag_verwendungsnachweis : "erfasst_von"
```
