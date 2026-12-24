# SEPA-Mandate

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `sepa_mandat`, `sepa_mandat_aenderung`, `sepa_mandat_zustand`, `vorabankuendigung_aenderung`.

Verwiesen wird hierher außerdem von: `bankverbindung_aenderung` (Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen), `beitragslauf_position` (Beitragslauf und Forderungen), `beitragsvereinbarung_zustand` (Mitgliedschaft), `forderung` (Beitragslauf und Forderungen), `lastschriftlauf_position` (Lastschriftlauf), `vorabankuendigung` (Vorabankündigung), `vorgang_grundlage` (Regelwerke und Formularfassungen).

```mermaid
erDiagram
    sepa_mandat {
        bigint id PK
        text mandatsreferenz UK
        bigint partner_id FK
        date erteilt_am
        text mandatsart
        text erteilungsweg
        text mandatstext_fassung
        text zweck
        bigint dokument_id FK
        boolean uebernahme_genutzt
        date uebernahme_letzte_nutzung
        timestamptz angelegt_am
        text bisherige_mandatsreferenz
    }
    sepa_mandat_aenderung {
        bigint id PK
        bigint sepa_mandat_id FK
        date erteilt_am_alt
        date erteilt_am
        text erteilungsweg_alt
        text erteilungsweg
        text begruendung
        bigint geaendert_von FK
        timestamptz geaendert_am
    }
    sepa_mandat_zustand {
        bigint id PK
        bigint sepa_mandat_id FK, UK
        daterange gueltig UK
        bigint bankverbindung_id FK
        text status
        text grund
    }
    vorabankuendigung_aenderung {
        bigint id PK
        bigint vorabankuendigung_id FK
        date angekuendigt_am
        text kanal
        text ziel
        text begruendung
        bigint geaendert_von FK
        timestamptz geaendert_am
    }
    bankverbindung
    dokument
    partner
    users
    vorabankuendigung
    dokument |o--o{ sepa_mandat : "dokument_id"
    partner ||--o{ sepa_mandat : "partner_id"
    users ||--o{ sepa_mandat_aenderung : "geaendert_von"
    sepa_mandat ||--o{ sepa_mandat_aenderung : "sepa_mandat_id"
    bankverbindung ||--o{ sepa_mandat_zustand : "bankverbindung_id"
    sepa_mandat ||--o{ sepa_mandat_zustand : "sepa_mandat_id"
    users ||--o{ vorabankuendigung_aenderung : "geaendert_von"
    vorabankuendigung ||--o{ vorabankuendigung_aenderung : "vorabankuendigung_id"
```
