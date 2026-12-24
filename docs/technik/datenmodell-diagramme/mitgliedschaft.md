# Mitgliedschaft

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `beitragsart`, `beitragsart_zustand`, `beitragssatz`, `beitragssatz_aenderung`, `beitragsvereinbarung`, `beitragsvereinbarung_zustand`, `kuendigungsbestaetigung_vermerk`, `mitgliedsart`, `mitgliedsart_zustand`, `mitgliedschaft`, `mitgliedschaft_ausschluss`, `mitgliedschaft_mitgliedsart`, `mitgliedschaft_status`.

Verwiesen wird hierher außerdem von: `beitragskorrektur` (Beitragslauf und Forderungen), `beitragslauf` (Beitragslauf und Forderungen), `beitragslauf_position` (Beitragslauf und Forderungen), `dokument_bezug` (Dokumente), `forderung` (Beitragslauf und Forderungen), `formulareingang` (Öffentliche Formulare: Formulareingänge), `massenaenderung_position` (Partner zusammenführen und Massenänderungen), `merkmalswert` (Freie Merkmale), `vorgang_grundlage` (Regelwerke und Formularfassungen).

```mermaid
erDiagram
    beitragsart {
        bigint id PK
        timestamptz angelegt_am
    }
    beitragsart_zustand {
        bigint id PK
        bigint beitragsart_id FK, UK
        daterange gueltig UK
        text bezeichnung UK
        text kategorie
        bigint buchungskategorie_id FK
    }
    beitragssatz {
        bigint id PK
        bigint beitragsart_id FK, UK
        bigint mitgliedsart_id FK, UK
        daterange gueltig UK
        fundus.betrag mindestbetrag
        fundus.betrag vorschlagsbetrag
        text grundlage
        text kommentar
    }
    beitragssatz_aenderung {
        bigint id PK
        bigint beitragsart_id FK
        bigint mitgliedsart_id FK
        date ab
        fundus.betrag mindestbetrag
        fundus.betrag vorschlagsbetrag
        text grundlage
        text kommentar
        text status
        bigint beantragt_von FK
        timestamptz beantragt_am
        bigint entschieden_von FK
        timestamptz entschieden_am
        text ablehnungsgrund
        boolean ohne_zweitfreigabe
    }
    beitragsvereinbarung {
        bigint id PK
        bigint mitgliedschaft_id FK, UK
        bigint beitragsart_id FK, UK
        timestamptz angelegt_am
    }
    beitragsvereinbarung_zustand {
        bigint id PK
        bigint beitragsvereinbarung_id FK, UK
        daterange gueltig UK
        fundus.betrag jahresbetrag
        text rhythmus
        text zahlweise
        text befreiungsgrund
        bigint sepa_mandat_id FK
    }
    kuendigungsbestaetigung_vermerk {
        bigint id PK
        bigint mitgliedschaft_id FK, UK
        date eingang_am UK
        text weg
        date am
    }
    mitgliedsart {
        bigint id PK
        timestamptz angelegt_am
    }
    mitgliedsart_zustand {
        bigint id PK
        bigint mitgliedsart_id FK, UK
        daterange gueltig UK
        text bezeichnung UK
        boolean stimmberechtigt
        boolean beitragspflichtig
        text erlaubt_fuer
        boolean nachweis_erforderlich
        boolean im_antrag_waehlbar
    }
    mitgliedschaft {
        bigint id PK
        bigint mitgliedsnummer UK
        bigint partner_id FK
        timestamptz angelegt_am
    }
    mitgliedschaft_ausschluss {
        bigint id PK
        bigint mitgliedschaft_id FK
        date eingeleitet_am
        text begruendung
        date anhoerung_bis
        date anhoerung_am
        text stellungnahme
        bigint beschluss_id FK
        date wirksam_ab
        date eingestellt_am
        text einstellungsgrund
        date berufung_am
        text berufung_ergebnis
        bigint berufung_beschluss_id FK
        timestamptz angelegt_am
        bigint angelegt_von FK
    }
    mitgliedschaft_mitgliedsart {
        bigint id PK
        bigint mitgliedschaft_id FK, UK
        daterange gueltig UK
        bigint mitgliedsart_id FK
    }
    mitgliedschaft_status {
        bigint id PK
        bigint mitgliedschaft_id FK, UK
        daterange gueltig UK
        text status
        text beendigungsgrund
        date eingang_am
        text bezug
        boolean berufung_offen
    }
    beschluss
    buchungskategorie
    partner
    sepa_mandat
    users
    beitragsart ||--o{ beitragsart_zustand : "beitragsart_id"
    buchungskategorie |o--o{ beitragsart_zustand : "buchungskategorie_id"
    beitragsart ||--o{ beitragssatz : "beitragsart_id"
    mitgliedsart ||--o{ beitragssatz : "mitgliedsart_id"
    users ||--o{ beitragssatz_aenderung : "beantragt_von"
    beitragsart ||--o{ beitragssatz_aenderung : "beitragsart_id"
    users |o--o{ beitragssatz_aenderung : "entschieden_von"
    mitgliedsart ||--o{ beitragssatz_aenderung : "mitgliedsart_id"
    beitragsart ||--o{ beitragsvereinbarung : "beitragsart_id"
    mitgliedschaft ||--o{ beitragsvereinbarung : "mitgliedschaft_id"
    beitragsvereinbarung ||--o{ beitragsvereinbarung_zustand : "beitragsvereinbarung_id"
    sepa_mandat |o--o{ beitragsvereinbarung_zustand : "sepa_mandat_id"
    mitgliedschaft ||--o{ kuendigungsbestaetigung_vermerk : "mitgliedschaft_id"
    mitgliedsart ||--o{ mitgliedsart_zustand : "mitgliedsart_id"
    partner ||--o{ mitgliedschaft : "partner_id"
    users |o--o{ mitgliedschaft_ausschluss : "angelegt_von"
    beschluss |o--o{ mitgliedschaft_ausschluss : "berufung_beschluss_id"
    beschluss |o--o{ mitgliedschaft_ausschluss : "beschluss_id"
    mitgliedschaft ||--o{ mitgliedschaft_ausschluss : "mitgliedschaft_id"
    mitgliedsart ||--o{ mitgliedschaft_mitgliedsart : "mitgliedsart_id"
    mitgliedschaft ||--o{ mitgliedschaft_mitgliedsart : "mitgliedschaft_id"
    mitgliedschaft ||--o{ mitgliedschaft_status : "mitgliedschaft_id"
```
