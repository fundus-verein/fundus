# Überweisungsdatei

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `ueberweisungsdatei`, `ueberweisungsdatei_position`.

```mermaid
erDiagram
    ueberweisungsdatei {
        bigint id PK
        text nachricht_id UK
        bigint geldkonto_id FK
        fundus.betrag summe
        integer anzahl
        text sha256
        timestamptz erzeugt_am
        bigint erzeugt_von FK
        timestamptz verworfen_am
        bigint verworfen_von FK
        text verwerfungsgrund
    }
    ueberweisungsdatei_position {
        bigint id PK
        bigint ueberweisungsdatei_id FK
        bigint auslagenantrag_id FK
        bigint guthaben_rueckzahlung_id FK
        fundus.betrag betrag
        bigint antrag_auszahlung_id FK
    }
    antrag_auszahlung
    auslagenantrag
    geldkonto
    guthaben_rueckzahlung
    users
    users ||--o{ ueberweisungsdatei : "erzeugt_von"
    geldkonto ||--o{ ueberweisungsdatei : "geldkonto_id"
    users |o--o{ ueberweisungsdatei : "verworfen_von"
    antrag_auszahlung |o--o{ ueberweisungsdatei_position : "antrag_auszahlung_id"
    auslagenantrag |o--o{ ueberweisungsdatei_position : "auslagenantrag_id"
    guthaben_rueckzahlung |o--o{ ueberweisungsdatei_position : "guthaben_rueckzahlung_id"
    ueberweisungsdatei ||--o{ ueberweisungsdatei_position : "ueberweisungsdatei_id"
```
