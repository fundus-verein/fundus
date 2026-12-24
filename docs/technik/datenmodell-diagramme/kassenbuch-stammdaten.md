# Kassenbuch-Stammdaten

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `aufteilungsschluessel`, `aufteilungsschluessel_zustand`, `belegnummernkreis`, `buchungskategorie`, `buchungskategorie_zustand`, `eroeffnungssaldo`, `geldkonto`, `geldkonto_aenderung`, `geldkonto_zustand`, `geschaeftsjahr`, `geschaeftsjahr_aenderung`, `kassenbuch_zuordnung`, `sphaere`.

Verwiesen wird hierher außerdem von: `auslagenantrag_position` (Auslagenerstattung), `beitragsart_zustand` (Mitgliedschaft), `beleg` (Belege), `buchung` (Kontoumsatz und Buchung), `buchung_zeile` (Kontoumsatz und Buchung), `haushaltsplan` (Haushaltsplan), `haushaltsplan_ansatz` (Haushaltsplan), `kontoabgleich` (Kontoabgleich und Kassenbericht), `kontoauszug` (Kontoumsatz und Buchung), `kontoumsatz` (Kontoumsatz und Buchung), `lastschriftdatei` (Lastschriftlauf), `leistungsart_zustand` (Ausgangsrechnungen), `rechnung` (Ausgangsrechnungen), `ueberweisungsdatei` (Überweisungsdatei).

```mermaid
erDiagram
    aufteilungsschluessel {
        bigint id PK
        timestamptz angelegt_am
    }
    aufteilungsschluessel_zustand {
        bigint id PK
        bigint aufteilungsschluessel_id FK, UK
        daterange gueltig UK
        text bezeichnung UK
        jsonb anteile
    }
    belegnummernkreis {
        bigint geschaeftsjahr_id FK, PK
        text format
        integer letzte_nummer
    }
    buchungskategorie {
        bigint id PK
        timestamptz angelegt_am
    }
    buchungskategorie_zustand {
        bigint id PK
        bigint buchungskategorie_id FK, UK
        daterange gueltig UK
        text bezeichnung UK
        text richtung
        text standard_sphaere FK
        bigint standard_aufteilungsschluessel_id FK
    }
    eroeffnungssaldo {
        bigint geschaeftsjahr_id FK, PK
        bigint geldkonto_id FK, PK
        fundus.betrag betrag
        text nachweis
    }
    geldkonto {
        bigint id PK
        text kontoart
        timestamptz angelegt_am
    }
    geldkonto_aenderung {
        bigint id PK
        bigint geldkonto_id FK
        date ab
        text iban
        text bic
        text bank
        text kommentar
        text status
        bigint beantragt_von FK
        timestamptz beantragt_am
        bigint entschieden_von FK
        timestamptz entschieden_am
        text ablehnungsgrund
        boolean ohne_zweitfreigabe
    }
    geldkonto_zustand {
        bigint id PK
        bigint geldkonto_id FK, UK
        daterange gueltig UK
        text bezeichnung UK
        text iban UK
        text bic
        text bank
        integer kuendigungsfrist_tage
        text auszugsformat
    }
    geschaeftsjahr {
        bigint id PK
        text bezeichnung UK
        daterange zeitraum
        text status
    }
    geschaeftsjahr_aenderung {
        bigint id PK
        bigint geschaeftsjahr_id FK
        text begruendung
        bigint beantragt_von FK
        timestamptz beantragt_am
        boolean ohne_zweitfreigabe
        boolean in_einrichtung
        timestamptz entschieden_am
        text entscheidung
        bigint entschieden_von FK
        text ablehnungsgrund
        text ergebnis
    }
    kassenbuch_zuordnung {
        bigint id PK
        text art UK
        text alter_wert UK
        bigint geldkonto_id FK
        bigint buchungskategorie_id FK
        text sphaere FK
        bigint aufteilungsschluessel_id FK
        timestamptz festgelegt_am
    }
    sphaere {
        text schluessel PK
        text bezeichnung UK
        boolean steuerlich
        smallint reihenfolge UK
    }
    users
    aufteilungsschluessel ||--o{ aufteilungsschluessel_zustand : "aufteilungsschluessel_id"
    geschaeftsjahr ||--o| belegnummernkreis : "geschaeftsjahr_id"
    buchungskategorie ||--o{ buchungskategorie_zustand : "buchungskategorie_id"
    aufteilungsschluessel |o--o{ buchungskategorie_zustand : "standard_aufteilungsschluessel_id"
    sphaere |o--o{ buchungskategorie_zustand : "standard_sphaere"
    geldkonto ||--o{ eroeffnungssaldo : "geldkonto_id"
    geschaeftsjahr ||--o{ eroeffnungssaldo : "geschaeftsjahr_id"
    users ||--o{ geldkonto_aenderung : "beantragt_von"
    users |o--o{ geldkonto_aenderung : "entschieden_von"
    geldkonto ||--o{ geldkonto_aenderung : "geldkonto_id"
    geldkonto ||--o{ geldkonto_zustand : "geldkonto_id"
    users ||--o{ geschaeftsjahr_aenderung : "beantragt_von"
    users |o--o{ geschaeftsjahr_aenderung : "entschieden_von"
    geschaeftsjahr ||--o{ geschaeftsjahr_aenderung : "geschaeftsjahr_id"
    aufteilungsschluessel |o--o{ kassenbuch_zuordnung : "aufteilungsschluessel_id"
    buchungskategorie |o--o{ kassenbuch_zuordnung : "buchungskategorie_id"
    geldkonto |o--o{ kassenbuch_zuordnung : "geldkonto_id"
    sphaere |o--o{ kassenbuch_zuordnung : "sphaere"
```
