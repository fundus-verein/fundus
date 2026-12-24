# Guthaben

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `guthaben`.

Verwiesen wird hierher außerdem von: `guthaben_rueckzahlung` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang), `spende` (Spenden und Zuwendungsbestätigungen), `zahlung` (Zahlungen).

```mermaid
erDiagram
    guthaben {
        bigint id PK
        bigint partner_id FK
        bigint kontoumsatz_id FK
        fundus.betrag betrag
        text bemerkung
        bigint angelegt_von FK
        timestamptz angelegt_am
        timestamptz aufgehoben_am
        bigint aufgehoben_von FK
        text aufhebungsgrund
    }
    kontoumsatz
    partner
    users
    users ||--o{ guthaben : "angelegt_von"
    users |o--o{ guthaben : "aufgehoben_von"
    kontoumsatz ||--o{ guthaben : "kontoumsatz_id"
    partner ||--o{ guthaben : "partner_id"
```
