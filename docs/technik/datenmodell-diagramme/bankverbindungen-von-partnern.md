# Bankverbindungen von Partnern

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `bankverbindung`, `bankverbindung_zustand`.

Verwiesen wird hierher außerdem von: `antrag_auszahlung` (Auszahlung und Verwendungsnachweis), `auslagenantrag` (Auslagenerstattung), `bankverbindung_aenderung` (Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen), `sepa_mandat_zustand` (SEPA-Mandate), `vorabankuendigung` (Vorabankündigung).

```mermaid
erDiagram
    bankverbindung {
        bigint id PK
        bigint partner_id FK
        timestamptz angelegt_am
        timestamptz geloescht_am
        bigint geloescht_von FK
        text loeschgrund
    }
    bankverbindung_zustand {
        bigint id PK
        bigint bankverbindung_id FK, UK
        daterange gueltig UK
        text kontoinhaber
        text bic
        text iban_verschluesselt
        text iban_suchwert
    }
    partner
    users
    users |o--o{ bankverbindung : "geloescht_von"
    partner ||--o{ bankverbindung : "partner_id"
    bankverbindung ||--o{ bankverbindung_zustand : "bankverbindung_id"
```
