# Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `bankverbindung_aenderung`, `umstellcode`, `umstellcode_aufruf`.

```mermaid
erDiagram
    bankverbindung_aenderung {
        bigint id PK
        bigint partner_id FK
        bigint konto_id FK
        date gilt_ab
        timestamptz eingegangen_am
        jsonb angaben
        bigint dokument_id FK, UK
        text status
        timestamptz erledigt_am
        bigint erledigt_von FK
        text abgelehnt_grund
        bigint bankverbindung_id FK, UK
        bigint sepa_mandat_id FK, UK
        bigint umstellcode_id FK
        bigint formulareingang_id FK, UK
    }
    umstellcode {
        bigint id PK
        bigint nachricht_id FK
        bigint partner_id FK
        text code_hash UK
        date gueltig_bis
        timestamptz erzeugt_am
        timestamptz eingeloest_am
        bigint eingeloest_email_adresse_id FK
    }
    umstellcode_aufruf {
        integer jahr PK
        integer anzahl
    }
    bankverbindung
    dokument
    email_adresse
    formulareingang
    nachricht
    partner
    sepa_mandat
    users
    bankverbindung |o--o| bankverbindung_aenderung : "bankverbindung_id"
    dokument ||--o| bankverbindung_aenderung : "dokument_id"
    users |o--o{ bankverbindung_aenderung : "erledigt_von"
    formulareingang |o--o| bankverbindung_aenderung : "formulareingang_id"
    users |o--o{ bankverbindung_aenderung : "konto_id"
    partner ||--o{ bankverbindung_aenderung : "partner_id"
    sepa_mandat |o--o| bankverbindung_aenderung : "sepa_mandat_id"
    umstellcode |o--o{ bankverbindung_aenderung : "umstellcode_id"
    email_adresse |o--o{ umstellcode : "eingeloest_email_adresse_id"
    nachricht ||--o{ umstellcode : "nachricht_id"
    partner ||--o{ umstellcode : "partner_id"
```
