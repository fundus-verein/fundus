# Zahlungen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `zahlung`.

Verwiesen wird hierher außerdem von: `ruecklastschrift` (Rücklastschriften), `zuwendungsbestaetigung_position` (Spenden und Zuwendungsbestätigungen).

```mermaid
erDiagram
    zahlung {
        bigint id PK
        bigint forderung_id FK
        bigint kontoumsatz_id FK
        fundus.betrag betrag
        text zahlweg
        bigint lastschriftlauf_position_id FK
        bigint zugeordnet_von FK
        timestamptz zugeordnet_am
        bigint guthaben_id FK
        timestamptz aufgehoben_am
        bigint aufgehoben_von FK
        text aufhebungsgrund
    }
    forderung
    guthaben
    kontoumsatz
    lastschriftlauf_position
    users
    users |o--o{ zahlung : "aufgehoben_von"
    forderung ||--o{ zahlung : "forderung_id"
    guthaben |o--o{ zahlung : "guthaben_id"
    kontoumsatz ||--o{ zahlung : "kontoumsatz_id"
    lastschriftlauf_position |o--o{ zahlung : "lastschriftlauf_position_id"
    users ||--o{ zahlung : "zugeordnet_von"
```
