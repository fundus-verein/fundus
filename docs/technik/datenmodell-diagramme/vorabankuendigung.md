# Vorabankündigung

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `vorabankuendigung`.

Verwiesen wird hierher außerdem von: `vorabankuendigung_aenderung` (SEPA-Mandate).

```mermaid
erDiagram
    vorabankuendigung {
        bigint id PK
        bigint lastschriftlauf_id FK
        bigint sepa_mandat_id FK
        bigint bankverbindung_id FK
        text art
        fundus.betrag betrag
        date termin
        date angekuendigt_am
        text kanal
        text ziel
        text nachricht
        bigint vermerkt_von FK
        timestamptz vermerkt_am
        bigint nachricht_id FK, UK
    }
    bankverbindung
    lastschriftlauf
    nachricht
    sepa_mandat
    users
    bankverbindung ||--o{ vorabankuendigung : "bankverbindung_id"
    lastschriftlauf |o--o{ vorabankuendigung : "lastschriftlauf_id"
    nachricht |o--o| vorabankuendigung : "nachricht_id"
    sepa_mandat ||--o{ vorabankuendigung : "sepa_mandat_id"
    users ||--o{ vorabankuendigung : "vermerkt_von"
```
