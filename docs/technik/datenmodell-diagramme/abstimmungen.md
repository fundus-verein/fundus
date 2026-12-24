# Abstimmungen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `abstimmung`, `abstimmung_befangenheit`, `abstimmung_stimmberechtigt`, `abstimmung_stimme`, `benutzer_partner`.

Verwiesen wird hierher außerdem von: `vorgang_grundlage` (Regelwerke und Formularfassungen).

```mermaid
erDiagram
    abstimmung {
        bigint id PK
        bigint gremium_id FK
        text verfahren
        text titel
        text wortlaut
        date eroeffnet_am
        date frist
        text mehrheit
        integer quorum_prozent
        boolean umlauf_alle
        boolean befangene_anwesend
        bigint antrag_id FK
        bigint eroeffnet_von FK
        timestamptz eroeffnet_um
        fundus.betrag antrag_betrag
        timestamptz geschlossen_um
        bigint geschlossen_von FK
        integer ja
        integer nein
        integer enthaltung
        integer befangen
        boolean beschlussfaehig
        boolean angenommen
        bigint beschluss_id FK, UK
    }
    abstimmung_befangenheit {
        bigint id PK
        bigint abstimmung_id FK, UK
        bigint partner_id FK, UK
        text art
        text begruendung
        bigint erfasst_von FK
        timestamptz erfasst_um
    }
    abstimmung_stimmberechtigt {
        bigint abstimmung_id FK, PK
        bigint partner_id FK, PK
    }
    abstimmung_stimme {
        bigint id PK
        bigint abstimmung_id FK
        bigint partner_id FK
        text stimme
        bigint abgegeben_von FK
        timestamptz abgegeben_um
    }
    benutzer_partner {
        bigint id PK
        bigint user_id FK, UK
        bigint partner_id FK
        daterange gueltig UK
        boolean zweitkonto
    }
    antrag
    beschluss
    gremium
    partner
    users
    antrag |o--o{ abstimmung : "antrag_id"
    beschluss |o--o| abstimmung : "beschluss_id"
    users |o--o{ abstimmung : "eroeffnet_von"
    users |o--o{ abstimmung : "geschlossen_von"
    gremium ||--o{ abstimmung : "gremium_id"
    abstimmung_stimmberechtigt ||--o| abstimmung_befangenheit : "abstimmung_id, partner_id"
    users |o--o{ abstimmung_befangenheit : "erfasst_von"
    abstimmung ||--o{ abstimmung_stimmberechtigt : "abstimmung_id"
    partner ||--o{ abstimmung_stimmberechtigt : "partner_id"
    users ||--o{ abstimmung_stimme : "abgegeben_von"
    abstimmung_stimmberechtigt ||--o{ abstimmung_stimme : "abstimmung_id, partner_id"
    partner ||--o{ benutzer_partner : "partner_id"
    users ||--o{ benutzer_partner : "user_id"
```
