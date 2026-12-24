# Beitragslauf und Forderungen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `beitragskorrektur`, `beitragslauf`, `beitragslauf_position`, `forderung`, `gutschrift`.

Verwiesen wird hierher außerdem von: `ausbuchung` (Ausbuchung uneinbringlicher Forderungen), `lastschriftlauf_position` (Lastschriftlauf), `mahnung_forderung` (Mahnwesen), `rechnung` (Ausgangsrechnungen), `ruecklastschrift_gebuehr` (Weiterbelastete Rücklastschriftgebühr), `vorgang_grundlage` (Regelwerke und Formularfassungen), `zahlung` (Zahlungen).

```mermaid
erDiagram
    beitragskorrektur {
        bigint id PK
        bigint mitgliedschaft_id FK
        bigint beitragsart_id FK
        integer beitragsjahr
        fundus.betrag soll
        fundus.betrag ist
        text entscheidung
        text grund
        bigint forderung_id FK, UK
        bigint entschieden_von FK
        timestamptz entschieden_am
    }
    beitragslauf {
        bigint id PK
        bigint beitragsart_id FK
        integer beitragsjahr
        daterange zeitraum
        bigint ausgefuehrt_von FK
        timestamptz ausgefuehrt_am
        jsonb parameter
        integer anzahl_mitgliedschaften
        integer anzahl_forderungen
        fundus.betrag summe
        timestamptz storniert_am
        bigint storniert_von FK
        text storno_grund
    }
    beitragslauf_position {
        bigint id PK
        bigint beitragslauf_id FK, UK
        bigint mitgliedschaft_id FK, UK
        text gruppe
        date stichtag
        bigint mitgliedsart_id FK
        bigint beitragsvereinbarung_id FK
        fundus.betrag vereinbarter_betrag
        fundus.betrag mindestbetrag
        fundus.betrag jahresbetrag
        text rhythmus
        text zahlweise
        bigint schuldner_partner_id FK
        bigint sepa_mandat_id FK
        text befreiungsgrund
        text[] hinweise
    }
    forderung {
        bigint id PK
        bigint schuldner_partner_id FK
        bigint mitgliedschaft_id FK
        bigint beitragsart_id FK
        daterange leistungszeitraum
        fundus.betrag betrag
        date faellig_am
        text entstehungsgrund
        bigint beitragslauf_id FK
        text zahlweise
        bigint sepa_mandat_id FK
        text bezug
        timestamptz angelegt_am
    }
    gutschrift {
        bigint id PK
        bigint forderung_id FK
        fundus.betrag betrag
        text grund
        bigint erstellt_von FK
        timestamptz erstellt_am
        bigint beitragskorrektur_id FK
        bigint storno_beitragslauf_id FK
    }
    beitragsart
    beitragsvereinbarung
    mitgliedsart
    mitgliedschaft
    partner
    sepa_mandat
    users
    beitragsart ||--o{ beitragskorrektur : "beitragsart_id"
    users ||--o{ beitragskorrektur : "entschieden_von"
    forderung |o--o| beitragskorrektur : "forderung_id"
    mitgliedschaft ||--o{ beitragskorrektur : "mitgliedschaft_id"
    users ||--o{ beitragslauf : "ausgefuehrt_von"
    beitragsart ||--o{ beitragslauf : "beitragsart_id"
    users |o--o{ beitragslauf : "storniert_von"
    beitragslauf ||--o{ beitragslauf_position : "beitragslauf_id"
    beitragsvereinbarung |o--o{ beitragslauf_position : "beitragsvereinbarung_id"
    mitgliedsart |o--o{ beitragslauf_position : "mitgliedsart_id"
    mitgliedschaft ||--o{ beitragslauf_position : "mitgliedschaft_id"
    partner |o--o{ beitragslauf_position : "schuldner_partner_id"
    sepa_mandat |o--o{ beitragslauf_position : "sepa_mandat_id"
    beitragsart |o--o{ forderung : "beitragsart_id"
    beitragslauf |o--o{ forderung : "beitragslauf_id"
    mitgliedschaft |o--o{ forderung : "mitgliedschaft_id"
    partner ||--o{ forderung : "schuldner_partner_id"
    sepa_mandat |o--o{ forderung : "sepa_mandat_id"
    beitragskorrektur |o--o{ gutschrift : "beitragskorrektur_id"
    users ||--o{ gutschrift : "erstellt_von"
    forderung ||--o{ gutschrift : "forderung_id"
    beitragslauf |o--o{ gutschrift : "storno_beitragslauf_id"
```
