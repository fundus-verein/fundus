# Regelwerke und Formularfassungen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `formular_fassung`, `formular_fassung_grundlage`, `regelwerk`, `regelwerk_fassung`, `regelwerk_fassung_parameter`, `vorgang_grundlage`.

```mermaid
erDiagram
    formular_fassung {
        bigint id PK
        text art UK
        integer nummer UK
        text einleitung
        text erklaerung
        timestamptz angelegt_am
        bigint angelegt_von FK
        date gilt_ab
        timestamptz freigegeben_am
        bigint freigegeben_von FK
        timestamptz zweite_am
        bigint zweite_von FK
    }
    formular_fassung_grundlage {
        bigint formular_fassung_id FK, PK
        bigint regelwerk_fassung_id FK, PK
    }
    regelwerk {
        bigint id PK
        text art
        text bezeichnung UK
        text organ
        boolean oeffentlich
        timestamptz angelegt_am
    }
    regelwerk_fassung {
        bigint id PK
        bigint regelwerk_id FK, UK
        integer nummer UK
        bigint dokument_id FK
        text aenderungen
        timestamptz angelegt_am
        bigint angelegt_von FK
        date gilt_ab UK
        bigint beschluss_id FK
        text beschluss_hinweis
        date beschlossen_am
        date eingetragen_am
        bigint eingetragen_von FK
    }
    regelwerk_fassung_parameter {
        bigint id PK
        bigint regelwerk_fassung_id FK
        text parameter_schluessel FK
        text fundstelle
        timestamptz geprueft_am
        bigint geprueft_von FK
    }
    vorgang_grundlage {
        bigint id PK
        bigint regelwerk_fassung_id FK, UK
        date stichtag
        bigint mitgliedschaft_id FK, UK
        bigint antrag_id FK, UK
        bigint sepa_mandat_id FK, UK
        bigint auslagenantrag_id FK, UK
        bigint beitragslauf_id FK, UK
        bigint abstimmung_id FK, UK
    }
    abstimmung
    antrag
    auslagenantrag
    beitragslauf
    beschluss
    dokument
    mitgliedschaft
    parameter_definition
    sepa_mandat
    users
    users ||--o{ formular_fassung : "angelegt_von"
    users |o--o{ formular_fassung : "freigegeben_von"
    users |o--o{ formular_fassung : "zweite_von"
    formular_fassung ||--o{ formular_fassung_grundlage : "formular_fassung_id"
    regelwerk_fassung ||--o{ formular_fassung_grundlage : "regelwerk_fassung_id"
    users ||--o{ regelwerk_fassung : "angelegt_von"
    beschluss |o--o{ regelwerk_fassung : "beschluss_id"
    dokument ||--o{ regelwerk_fassung : "dokument_id"
    users |o--o{ regelwerk_fassung : "eingetragen_von"
    regelwerk ||--o{ regelwerk_fassung : "regelwerk_id"
    users ||--o{ regelwerk_fassung_parameter : "geprueft_von"
    parameter_definition ||--o{ regelwerk_fassung_parameter : "parameter_schluessel"
    regelwerk_fassung ||--o{ regelwerk_fassung_parameter : "regelwerk_fassung_id"
    abstimmung |o--o{ vorgang_grundlage : "abstimmung_id"
    antrag |o--o{ vorgang_grundlage : "antrag_id"
    auslagenantrag |o--o{ vorgang_grundlage : "auslagenantrag_id"
    beitragslauf |o--o{ vorgang_grundlage : "beitragslauf_id"
    mitgliedschaft |o--o{ vorgang_grundlage : "mitgliedschaft_id"
    regelwerk_fassung ||--o{ vorgang_grundlage : "regelwerk_fassung_id"
    sepa_mandat |o--o{ vorgang_grundlage : "sepa_mandat_id"
```
