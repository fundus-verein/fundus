# Öffentliche Formulare: Formulareingänge

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `formulareingang`, `formulareingang_anlage`, `formularentwurf`.

Verwiesen wird hierher außerdem von: `bankverbindung_aenderung` (Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen), `nachricht` (Kommunikation: Aussendungen und Nachrichten).

```mermaid
erDiagram
    formulareingang {
        bigint id PK
        text art
        text email
        text formularfassung
        jsonb angaben
        text bestaetigung_hash UK
        timestamptz eingegangen_am
        timestamptz gueltig_bis
        text status
        timestamptz bestaetigt_am
        bigint dokument_id FK, UK
        bigint antrag_id FK, UK
        timestamptz erledigt_am
        bigint erledigt_von FK
        text abgelehnt_grund
        bigint mandat_dokument_id FK, UK
        bigint partner_id FK
        bigint mitgliedschaft_id FK, UK
        bigint schnittstelle_id FK
        text externe_id
        text inhalt_hash
    }
    formulareingang_anlage {
        bigint id PK
        bigint entwurf_id FK
        bigint eingang_id FK
        bigint dokument_id FK, UK
        text dateiname
        text mime
        bigint groesse
        timestamptz hochgeladen_am
    }
    formularentwurf {
        bigint id PK
        text art
        text email
        text formularfassung
        jsonb angaben
        text zugang_hash UK
        timestamptz angelegt_am
        timestamptz geaendert_am
        timestamptz gueltig_bis
    }
    antrag
    dokument
    mitgliedschaft
    partner
    schnittstelle
    users
    antrag |o--o| formulareingang : "antrag_id"
    dokument |o--o| formulareingang : "dokument_id"
    users |o--o{ formulareingang : "erledigt_von"
    dokument |o--o| formulareingang : "mandat_dokument_id"
    mitgliedschaft |o--o| formulareingang : "mitgliedschaft_id"
    partner |o--o{ formulareingang : "partner_id"
    schnittstelle |o--o{ formulareingang : "schnittstelle_id"
    dokument |o--o| formulareingang_anlage : "dokument_id"
    formulareingang |o--o{ formulareingang_anlage : "eingang_id"
    formularentwurf |o--o{ formulareingang_anlage : "entwurf_id"
```
