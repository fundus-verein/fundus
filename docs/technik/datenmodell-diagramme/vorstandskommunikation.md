# Vorstandskommunikation

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `sitzung`, `sitzung_punkt`, `sitzung_teilnahme`, `thema`, `thema_beitrag`.

Verwiesen wird hierher außerdem von: `wiedervorlage` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang).

```mermaid
erDiagram
    sitzung {
        bigint id PK
        bigint gremium_id FK
        timestamp beginn
        text ort
        timestamptz angelegt_am
        bigint angelegt_von FK
        text abgesagt_grund
        text protokoll
        timestamptz abgeschlossen_am
        bigint abgeschlossen_von FK
    }
    sitzung_punkt {
        bigint id PK
        bigint sitzung_id FK, UK
        integer nummer UK
        text titel
        bigint thema_id FK
        bigint antrag_id FK
        text niederschrift
        bigint beschluss_id FK
    }
    sitzung_teilnahme {
        bigint sitzung_id FK, PK
        bigint partner_id FK, PK
        text status
    }
    thema {
        bigint id PK
        text titel
        text beschreibung
        bigint antrag_id FK
        timestamptz angelegt_am
        bigint angelegt_von FK
        timestamptz geschlossen_am
        bigint geschlossen_von FK
        text ergebnis
    }
    thema_beitrag {
        bigint id PK
        bigint thema_id FK
        text text
        bigint dokument_id FK
        timestamptz verfasst_am
        bigint verfasst_von FK
    }
    antrag
    beschluss
    dokument
    gremium
    partner
    users
    users |o--o{ sitzung : "abgeschlossen_von"
    users ||--o{ sitzung : "angelegt_von"
    gremium ||--o{ sitzung : "gremium_id"
    antrag |o--o{ sitzung_punkt : "antrag_id"
    beschluss |o--o{ sitzung_punkt : "beschluss_id"
    sitzung ||--o{ sitzung_punkt : "sitzung_id"
    thema |o--o{ sitzung_punkt : "thema_id"
    partner ||--o{ sitzung_teilnahme : "partner_id"
    sitzung ||--o{ sitzung_teilnahme : "sitzung_id"
    users ||--o{ thema : "angelegt_von"
    antrag |o--o{ thema : "antrag_id"
    users |o--o{ thema : "geschlossen_von"
    dokument |o--o{ thema_beitrag : "dokument_id"
    thema ||--o{ thema_beitrag : "thema_id"
    users ||--o{ thema_beitrag : "verfasst_von"
```
