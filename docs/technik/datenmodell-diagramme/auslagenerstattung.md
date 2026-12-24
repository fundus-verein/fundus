# Auslagenerstattung

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `auslagenantrag`, `auslagenantrag_position`.

Verwiesen wird hierher außerdem von: `spende` (Spenden und Zuwendungsbestätigungen), `ueberweisungsdatei_position` (Überweisungsdatei), `vorgang_grundlage` (Regelwerke und Formularfassungen).

```mermaid
erDiagram
    auslagenantrag {
        bigint id PK
        bigint partner_id FK
        text art
        timestamptz eingereicht_am
        bigint eingereicht_von FK
        text kontoinhaber
        text iban_verschluesselt
        bigint beschluss_id FK
        timestamptz geprueft_am
        bigint geprueft_von FK
        timestamptz entschieden_am
        bigint entschieden_von FK
        text ergebnis
        text ablehnungsgrund
        boolean ohne_zweitfreigabe
        date ausgezahlt_am
        bigint ausgezahlt_von FK
        bigint buchung_id FK, UK
        bigint bankverbindung_id FK
    }
    auslagenantrag_position {
        bigint id PK
        bigint auslagenantrag_id FK
        date datum
        text zweck
        fundus.betrag betrag
        integer kilometer
        bigint dokument_id FK, UK
        bigint buchungskategorie_id FK
        bigint projekt_id FK
    }
    bankverbindung
    beschluss
    buchung
    buchungskategorie
    dokument
    partner
    projekt
    users
    users |o--o{ auslagenantrag : "ausgezahlt_von"
    bankverbindung |o--o{ auslagenantrag : "bankverbindung_id"
    beschluss |o--o{ auslagenantrag : "beschluss_id"
    buchung |o--o| auslagenantrag : "buchung_id"
    users ||--o{ auslagenantrag : "eingereicht_von"
    users |o--o{ auslagenantrag : "entschieden_von"
    users |o--o{ auslagenantrag : "geprueft_von"
    partner ||--o{ auslagenantrag : "partner_id"
    auslagenantrag ||--o{ auslagenantrag_position : "auslagenantrag_id"
    buchungskategorie |o--o{ auslagenantrag_position : "buchungskategorie_id"
    dokument |o--o| auslagenantrag_position : "dokument_id"
    projekt |o--o{ auslagenantrag_position : "projekt_id"
```
