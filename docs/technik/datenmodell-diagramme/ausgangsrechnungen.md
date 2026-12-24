# Ausgangsrechnungen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `leistungsart`, `leistungsart_zustand`, `leistungsvereinbarung`, `leistungsvereinbarung_zustand`, `rechnung`, `rechnung_position`.

```mermaid
erDiagram
    leistungsart {
        bigint id PK
        text kategorie
        timestamptz angelegt_am
    }
    leistungsart_zustand {
        bigint id PK
        bigint leistungsart_id FK, UK
        daterange gueltig UK
        text bezeichnung
        bigint buchungskategorie_id FK
        fundus.prozentsatz steuersatz
        text steuerhinweis
    }
    leistungsvereinbarung {
        bigint id PK
        bigint partner_id FK
        bigint leistungsart_id FK
        timestamptz angelegt_am
    }
    leistungsvereinbarung_zustand {
        bigint id PK
        bigint leistungsvereinbarung_id FK, UK
        daterange gueltig UK
        fundus.betrag betrag
        text beschreibung
        text leitweg_id
    }
    rechnung {
        bigint id PK
        bigint geschaeftsjahr_id FK, UK
        integer lfd UK
        text nummer UK
        bigint partner_id FK
        jsonb empfaenger
        date rechnungsdatum
        daterange leistungszeitraum
        date faellig_am
        text steuerstatus
        fundus.betrag netto
        fundus.betrag steuer
        fundus.betrag brutto
        text leitweg_id
        bigint leistungsvereinbarung_id FK
        bigint forderung_id FK, UK
        bigint storno_von FK, UK
        text storno_grund
        bigint dokument_id FK, UK
        bigint xml_dokument_id FK, UK
        bigint erstellt_von FK
        timestamptz erstellt_am
    }
    rechnung_position {
        bigint id PK
        bigint rechnung_id FK, UK
        integer nr UK
        bigint leistungsart_id FK
        text text
        fundus.menge menge
        fundus.betrag einzelpreis
        fundus.prozentsatz steuersatz
        text steuerhinweis
        fundus.betrag netto
    }
    buchungskategorie
    dokument
    forderung
    geschaeftsjahr
    partner
    users
    buchungskategorie |o--o{ leistungsart_zustand : "buchungskategorie_id"
    leistungsart ||--o{ leistungsart_zustand : "leistungsart_id"
    leistungsart ||--o{ leistungsvereinbarung : "leistungsart_id"
    partner ||--o{ leistungsvereinbarung : "partner_id"
    leistungsvereinbarung ||--o{ leistungsvereinbarung_zustand : "leistungsvereinbarung_id"
    dokument ||--o| rechnung : "dokument_id"
    users ||--o{ rechnung : "erstellt_von"
    forderung |o--o| rechnung : "forderung_id"
    geschaeftsjahr ||--o{ rechnung : "geschaeftsjahr_id"
    leistungsvereinbarung |o--o{ rechnung : "leistungsvereinbarung_id"
    partner ||--o{ rechnung : "partner_id"
    rechnung |o--o| rechnung : "storno_von"
    dokument ||--o| rechnung : "xml_dokument_id"
    leistungsart ||--o{ rechnung_position : "leistungsart_id"
    rechnung ||--o{ rechnung_position : "rechnung_id"
```
