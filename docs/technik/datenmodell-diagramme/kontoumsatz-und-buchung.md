# Kontoumsatz und Buchung

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `buchung`, `buchung_kontoumsatz`, `buchung_zeile`, `kontoauszug`, `kontoumsatz`.

Verwiesen wird hierher außerdem von: `antrag_auszahlung` (Auszahlung und Verwendungsnachweis), `auslagenantrag` (Auslagenerstattung), `belegverknuepfung` (Belege), `bestandsbestaetigung_leer` (Inventar), `dokument_bezug` (Dokumente), `guthaben` (Guthaben), `guthaben_rueckzahlung` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang), `inventargegenstand` (Inventar), `ruecklastschrift` (Rücklastschriften), `spende` (Spenden und Zuwendungsbestätigungen), `spende_verrechnung` (Verrechnung von Spenden und Portal-Dateien), `wiedervorlage` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang), `zahlung` (Zahlungen).

```mermaid
erDiagram
    buchung {
        bigint id PK
        bigint geschaeftsjahr_id FK, UK
        date buchungsdatum
        text buchungsart
        text buchungstext
        text status
        bigint vorjahreskorrektur_von FK
        timestamptz angelegt_am
        bigint festgeschrieben_von FK
        timestamptz festgeschrieben_am
        bigint storno_von FK, UK
        text nacherfasst_belegnummer UK
        text beschreibung
    }
    buchung_kontoumsatz {
        bigint buchung_id FK, PK
        bigint kontoumsatz_id FK, PK
    }
    buchung_zeile {
        bigint id PK
        bigint buchung_id FK
        fundus.betrag betrag
        bigint buchungskategorie_id FK
        text sphaere FK
        bigint aufteilungsschluessel_id FK
        bigint partner_id FK
        text text
        bigint projekt_id FK
    }
    kontoauszug {
        bigint id PK
        bigint geldkonto_id FK
        bigint dokument_id FK
        text kennung
        text auszugsnummer
        date von
        date bis
        fundus.betrag anfangssaldo
        fundus.betrag endsaldo
        timestamptz eingelesen_am
        text art
        smallint auszugsjahr
    }
    kontoumsatz {
        bigint id PK
        bigint geldkonto_id FK, UK
        date buchungstag
        date wertstellung
        fundus.betrag betrag
        text gegenpartei_name
        text verwendungszweck
        text bankreferenz
        text herkunft
        timestamptz angelegt_am
        bigint kontoauszug_id FK
        text importschluessel UK
        text ende_zu_ende_referenz
        text rueckgabegrund
        text gegenpartei_iban_verschluesselt
        text gegenpartei_iban_suchwert
        fundus.betrag bankgebuehr
    }
    aufteilungsschluessel
    buchungskategorie
    dokument
    geldkonto
    geschaeftsjahr
    partner
    projekt
    sphaere
    users
    users |o--o{ buchung : "festgeschrieben_von"
    geschaeftsjahr ||--o{ buchung : "geschaeftsjahr_id"
    buchung |o--o| buchung : "storno_von"
    buchung |o--o{ buchung : "vorjahreskorrektur_von"
    buchung ||--o{ buchung_kontoumsatz : "buchung_id"
    kontoumsatz ||--o{ buchung_kontoumsatz : "kontoumsatz_id"
    aufteilungsschluessel |o--o{ buchung_zeile : "aufteilungsschluessel_id"
    buchung ||--o{ buchung_zeile : "buchung_id"
    buchungskategorie ||--o{ buchung_zeile : "buchungskategorie_id"
    partner |o--o{ buchung_zeile : "partner_id"
    projekt |o--o{ buchung_zeile : "projekt_id"
    sphaere ||--o{ buchung_zeile : "sphaere"
    dokument ||--o{ kontoauszug : "dokument_id"
    geldkonto ||--o{ kontoauszug : "geldkonto_id"
    geldkonto ||--o{ kontoumsatz : "geldkonto_id"
    kontoauszug |o--o{ kontoumsatz : "kontoauszug_id"
```
