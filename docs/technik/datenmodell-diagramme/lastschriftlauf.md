# Lastschriftlauf

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `lastschriftdatei`, `lastschriftlauf`, `lastschriftlauf_ereignis`, `lastschriftlauf_position`.

Verwiesen wird hierher außerdem von: `ruecklastschrift` (Rücklastschriften), `vorabankuendigung` (Vorabankündigung), `zahlung` (Zahlungen).

```mermaid
erDiagram
    lastschriftdatei {
        bigint id PK
        bigint lastschriftlauf_id FK
        text format
        text nachricht_id UK
        bigint geldkonto_id FK
        text iban
        text bic
        integer anzahl
        fundus.betrag summe
        text sha256
        bigint erzeugt_von FK
        timestamptz erzeugt_am
        text inhalt_verschluesselt
    }
    lastschriftlauf {
        bigint id PK
        date faelligkeit
        date auswahl_bis
        text glaeubiger_id
        text name_bei_bank
        integer anzahl
        fundus.betrag summe
        bigint erstellt_von FK
        timestamptz erstellt_am
    }
    lastschriftlauf_ereignis {
        bigint id PK
        bigint lastschriftlauf_id FK
        text ereignis
        bigint von FK
        timestamptz am
        boolean ohne_zweitfreigabe
        text bemerkung
        date tag
    }
    lastschriftlauf_position {
        bigint id PK
        bigint lastschriftlauf_id FK, UK
        bigint forderung_id FK, UK
        bigint sepa_mandat_id FK
        fundus.betrag betrag
        text sequenz
        text mandatsreferenz
        date mandat_erteilt_am
        text bic
        text kontoinhaber
        text verwendungszweck
        timestamptz ausgeschlossen_am
        bigint ausgeschlossen_von FK
        text ausschlussgrund
        text iban_verschluesselt
        text iban_suchwert
    }
    forderung
    geldkonto
    sepa_mandat
    users
    users ||--o{ lastschriftdatei : "erzeugt_von"
    geldkonto ||--o{ lastschriftdatei : "geldkonto_id"
    lastschriftlauf ||--o{ lastschriftdatei : "lastschriftlauf_id"
    users ||--o{ lastschriftlauf : "erstellt_von"
    lastschriftlauf ||--o{ lastschriftlauf_ereignis : "lastschriftlauf_id"
    users ||--o{ lastschriftlauf_ereignis : "von"
    users |o--o{ lastschriftlauf_position : "ausgeschlossen_von"
    forderung ||--o{ lastschriftlauf_position : "forderung_id"
    lastschriftlauf ||--o{ lastschriftlauf_position : "lastschriftlauf_id"
    sepa_mandat ||--o{ lastschriftlauf_position : "sepa_mandat_id"
```
