# Anträge

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `antrag`, `antrag_entscheidung`, `antrag_notiz`, `antrag_status`, `antrag_status_uebergang`, `antrag_version`, `antragsart`, `antragsart_zustand`, `rueckfrage`, `rueckfrage_antwort`, `rueckfrage_antwort_anlage`.

Verwiesen wird hierher außerdem von: `abstimmung` (Abstimmungen), `antrag_auszahlung` (Auszahlung und Verwendungsnachweis), `antrag_verwendungsnachweis` (Auszahlung und Verwendungsnachweis), `antrag_zugang` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang), `dokument_bezug` (Dokumente), `formulareingang` (Öffentliche Formulare: Formulareingänge), `sitzung_punkt` (Vorstandskommunikation), `thema` (Vorstandskommunikation), `vorgang_grundlage` (Regelwerke und Formularfassungen), `wiedervorlage` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang).

```mermaid
erDiagram
    antrag {
        bigint id PK
        text nummer UK
        integer jahr UK
        integer lfd UK
        bigint antragsteller_id FK
        bigint antragsart_id FK
        date eingang_am
        bigint angelegt_von FK
        bigint nachweis_geprueft_von FK
        date nachweis_geprueft_am
        text nachweis_ergebnis
        fundus.betrag rueckforderung
        text nachweis_bemerkung
        bigint betreuer_id FK
        text empfaengerart
    }
    antrag_entscheidung {
        bigint id PK
        bigint antrag_id FK
        bigint antrag_version_id FK
        bigint beschluss_id FK, UK
        text ergebnis
        fundus.betrag betrag
        text auflagen
        date frist_verwendungsnachweis
        text begruendung
        bigint foerderstufe_id FK
    }
    antrag_notiz {
        bigint id PK
        bigint antrag_id FK
        text text
        bigint autor FK
        timestamptz angelegt_am
    }
    antrag_status {
        bigint id PK
        bigint antrag_id FK
        text status
        timestamptz zeitpunkt
        bigint durch FK
        text kommentar
    }
    antrag_status_uebergang {
        text von PK
        text nach PK
    }
    antrag_version {
        bigint id PK
        bigint antrag_id FK, UK
        integer version UK
        text titel
        text beschreibung
        text zielgruppe
        daterange zeitraum
        fundus.betrag betrag
        text finanzierungsplan
        date eingereicht_am
        text aenderungsgrund
        bigint erfasst_von FK
    }
    antragsart {
        bigint id PK
        text schluessel UK
    }
    antragsart_zustand {
        bigint id PK
        bigint antragsart_id FK, UK
        daterange gueltig UK
        text bezeichnung
        integer reihenfolge
    }
    rueckfrage {
        bigint id PK
        bigint antrag_id FK
        text frage
        date gestellt_am
        date frist
        bigint gestellt_von FK
        timestamptz angelegt_am
        timestamptz zugang_versendet_am
        text zugang_email
        text zugang_hash UK
        timestamptz zugang_gueltig_bis
    }
    rueckfrage_antwort {
        bigint id PK
        bigint rueckfrage_id FK
        text antwort
        date eingegangen_am
        bigint erfasst_von FK
        timestamptz angelegt_am
        boolean ueber_portal
    }
    rueckfrage_antwort_anlage {
        bigint id PK
        bigint antwort_id FK
        bigint dokument_id FK, UK
    }
    beschluss
    dokument
    foerderstufe
    partner
    users
    users |o--o{ antrag : "angelegt_von"
    antragsart ||--o{ antrag : "antragsart_id"
    partner ||--o{ antrag : "antragsteller_id"
    partner |o--o{ antrag : "betreuer_id"
    users |o--o{ antrag : "nachweis_geprueft_von"
    antrag ||--o{ antrag_entscheidung : "antrag_id"
    antrag_version ||--o{ antrag_entscheidung : "antrag_version_id"
    beschluss ||--o| antrag_entscheidung : "beschluss_id"
    foerderstufe |o--o{ antrag_entscheidung : "foerderstufe_id"
    antrag ||--o{ antrag_notiz : "antrag_id"
    users |o--o{ antrag_notiz : "autor"
    antrag ||--o{ antrag_status : "antrag_id"
    users |o--o{ antrag_status : "durch"
    antrag ||--o{ antrag_version : "antrag_id"
    users |o--o{ antrag_version : "erfasst_von"
    antragsart ||--o{ antragsart_zustand : "antragsart_id"
    antrag ||--o{ rueckfrage : "antrag_id"
    users |o--o{ rueckfrage : "gestellt_von"
    users |o--o{ rueckfrage_antwort : "erfasst_von"
    rueckfrage ||--o{ rueckfrage_antwort : "rueckfrage_id"
    rueckfrage_antwort ||--o{ rueckfrage_antwort_anlage : "antwort_id"
    dokument ||--o| rueckfrage_antwort_anlage : "dokument_id"
```
