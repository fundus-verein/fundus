# Spenden und Zuwendungsbestätigungen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `freistellungsbescheid`, `spende`, `spendenvereinbarung`, `spendenvereinbarung_zustand`, `zuwendungsbestaetigung`, `zuwendungsbestaetigung_position`.

Verwiesen wird hierher außerdem von: `spende_verrechnung` (Verrechnung von Spenden und Portal-Dateien).

```mermaid
erDiagram
    freistellungsbescheid {
        bigint id PK
        text art
        text finanzamt
        text steuernummer
        date bescheid_vom
        text veranlagung
        text zwecke
        date anzeige_am
        timestamptz angelegt_am
        bigint angelegt_von FK
    }
    spende {
        bigint id PK
        bigint partner_id FK
        text art
        fundus.betrag betrag
        date datum
        bigint projekt_id FK
        bigint spendenvereinbarung_id FK
        bigint buchung_zeile_id FK
        bigint guthaben_id FK
        bigint auslagenantrag_id FK
        text sache
        text wertnachweis
        text vermoegen
        text bemerkung
        timestamptz erfasst_am
        bigint erfasst_von FK
        timestamptz storniert_am
        bigint storniert_von FK
        text storno_grund
    }
    spendenvereinbarung {
        bigint id PK
        bigint partner_id FK
        timestamptz angelegt_am
    }
    spendenvereinbarung_zustand {
        bigint id PK
        bigint spendenvereinbarung_id FK, UK
        daterange gueltig UK
        fundus.betrag betrag
        text rhythmus
        text status
        bigint projekt_id FK
    }
    zuwendungsbestaetigung {
        bigint id PK
        integer jahr UK
        integer lfd UK
        text nummer UK
        bigint partner_id FK
        text art
        daterange zeitraum
        bigint freistellungsbescheid_id FK
        text form
        fundus.betrag betrag
        date ausgestellt_am
        bigint ausgestellt_von FK
        bigint dokument_id FK, UK
        text entscheidung
        timestamptz storniert_am
        bigint storniert_von FK
        text storno_grund
    }
    zuwendungsbestaetigung_position {
        bigint id PK
        bigint zuwendungsbestaetigung_id FK
        bigint spende_id FK
        bigint zahlung_id FK
        date datum
        fundus.betrag betrag
    }
    auslagenantrag
    buchung_zeile
    dokument
    guthaben
    partner
    projekt
    users
    zahlung
    users |o--o{ freistellungsbescheid : "angelegt_von"
    auslagenantrag |o--o{ spende : "auslagenantrag_id"
    buchung_zeile |o--o{ spende : "buchung_zeile_id"
    users |o--o{ spende : "erfasst_von"
    guthaben |o--o{ spende : "guthaben_id"
    partner |o--o{ spende : "partner_id"
    projekt |o--o{ spende : "projekt_id"
    spendenvereinbarung |o--o{ spende : "spendenvereinbarung_id"
    users |o--o{ spende : "storniert_von"
    partner ||--o{ spendenvereinbarung : "partner_id"
    projekt |o--o{ spendenvereinbarung_zustand : "projekt_id"
    spendenvereinbarung ||--o{ spendenvereinbarung_zustand : "spendenvereinbarung_id"
    users ||--o{ zuwendungsbestaetigung : "ausgestellt_von"
    dokument ||--o| zuwendungsbestaetigung : "dokument_id"
    freistellungsbescheid ||--o{ zuwendungsbestaetigung : "freistellungsbescheid_id"
    partner ||--o{ zuwendungsbestaetigung : "partner_id"
    users |o--o{ zuwendungsbestaetigung : "storniert_von"
    spende |o--o{ zuwendungsbestaetigung_position : "spende_id"
    zahlung |o--o{ zuwendungsbestaetigung_position : "zahlung_id"
    zuwendungsbestaetigung ||--o{ zuwendungsbestaetigung_position : "zuwendungsbestaetigung_id"
```
