# Belege

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `beleg`, `belegart`, `belegverknuepfung`.

Verwiesen wird hierher außerdem von: `ki_vorschlag` (Dokumente), `kontoabgleich` (Kontoabgleich und Kassenbericht).

```mermaid
erDiagram
    beleg {
        bigint id PK
        bigint geschaeftsjahr_id FK, UK
        text belegnummer UK
        text belegart FK
        date belegdatum
        text aussteller
        fundus.betrag betrag
        bigint dokument_id FK
        text ablageort
        text eigenbeleg_begruendung
        boolean ohne_zweitfreigabe
        bigint bestaetigt_von FK
        timestamptz bestaetigt_am
        bigint storniert_von FK
        timestamptz storniert_am
        text storno_grund
        bigint angelegt_von FK
        timestamptz angelegt_am
        text rechnungsnummer
        text iban_verschluesselt
        text iban_suchwert
        text beschreibung
        bigint ersetzt_durch FK, UK
        text zahlungsreferenz
        timestamptz bezahlt_am
        bigint bezahlt_von FK
    }
    belegart {
        text schluessel PK
        text bezeichnung UK
        text dokumentklasse FK
        boolean aktiv
        integer reihenfolge UK
        boolean fest
    }
    belegverknuepfung {
        bigint id PK
        bigint beleg_id FK, UK
        bigint buchung_id FK, UK
        bigint verknuepft_von FK
        timestamptz verknuepft_am
    }
    buchung
    dokument
    dokumentklasse
    geschaeftsjahr
    users
    users |o--o{ beleg : "angelegt_von"
    belegart ||--o{ beleg : "belegart"
    users |o--o{ beleg : "bestaetigt_von"
    users |o--o{ beleg : "bezahlt_von"
    dokument |o--o{ beleg : "dokument_id"
    beleg |o--o| beleg : "ersetzt_durch"
    geschaeftsjahr ||--o{ beleg : "geschaeftsjahr_id"
    users |o--o{ beleg : "storniert_von"
    dokumentklasse |o--o{ belegart : "dokumentklasse"
    beleg ||--o{ belegverknuepfung : "beleg_id"
    buchung ||--o{ belegverknuepfung : "buchung_id"
    users |o--o{ belegverknuepfung : "verknuepft_von"
```
