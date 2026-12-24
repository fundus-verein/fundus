# Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `antrag_zugang`, `guthaben_rueckzahlung`, `sicherung_test`, `wiedervorlage`.

Verwiesen wird hierher außerdem von: `ueberweisungsdatei_position` (Überweisungsdatei).

```mermaid
erDiagram
    antrag_zugang {
        bigint id PK
        bigint antrag_id FK
        text email
        text hash UK
        timestamptz gueltig_bis
        timestamptz versendet_am
        bigint versendet_von FK
    }
    guthaben_rueckzahlung {
        bigint id PK
        bigint guthaben_id FK
        fundus.betrag betrag
        text kontoinhaber
        text iban_verschluesselt
        boolean an_erben
        bigint nachweis_dokument_id FK
        timestamptz beantragt_am
        bigint beantragt_von FK
        timestamptz entschieden_am
        bigint entschieden_von FK
        text ergebnis
        text grund
        date ausgezahlt_am
        bigint kontoumsatz_id FK, UK
        text abweichung
    }
    sicherung_test {
        bigint id PK
        text art
        date am
        text ergebnis
        text beteiligt
        text bemerkung
        timestamptz erfasst_am
        bigint erfasst_von FK
    }
    wiedervorlage {
        bigint id PK
        bigint partner_id FK
        text titel
        date datum
        bigint verantwortlich FK
        text bemerkung
        timestamptz angelegt_am
        bigint angelegt_von FK
        timestamptz abgeschlossen_am
        bigint abgeschlossen_von FK
        text rolle FK
        text status
        text grund
        text wiederholung
        boolean vorstand
        bigint thema_id FK
        bigint beschluss_id FK
        bigint antrag_id FK
        bigint sitzung_id FK
        bigint dokument_id FK
        bigint buchung_id FK
        bigint veranstaltung_id FK
        bigint inventargegenstand_id FK
        text pflicht
    }
    antrag
    beschluss
    buchung
    dokument
    guthaben
    inventargegenstand
    kontoumsatz
    partner
    rolle
    sitzung
    thema
    users
    veranstaltung
    antrag ||--o{ antrag_zugang : "antrag_id"
    users |o--o{ antrag_zugang : "versendet_von"
    users ||--o{ guthaben_rueckzahlung : "beantragt_von"
    users |o--o{ guthaben_rueckzahlung : "entschieden_von"
    guthaben ||--o{ guthaben_rueckzahlung : "guthaben_id"
    kontoumsatz |o--o| guthaben_rueckzahlung : "kontoumsatz_id"
    dokument |o--o{ guthaben_rueckzahlung : "nachweis_dokument_id"
    users ||--o{ sicherung_test : "erfasst_von"
    users ||--o{ wiedervorlage : "angelegt_von"
    antrag |o--o{ wiedervorlage : "antrag_id"
    beschluss |o--o{ wiedervorlage : "beschluss_id"
    buchung |o--o{ wiedervorlage : "buchung_id"
    dokument |o--o{ wiedervorlage : "dokument_id"
    users |o--o{ wiedervorlage : "abgeschlossen_von"
    inventargegenstand |o--o{ wiedervorlage : "inventargegenstand_id"
    partner |o--o{ wiedervorlage : "partner_id"
    rolle |o--o{ wiedervorlage : "rolle"
    sitzung |o--o{ wiedervorlage : "sitzung_id"
    thema |o--o{ wiedervorlage : "thema_id"
    veranstaltung |o--o{ wiedervorlage : "veranstaltung_id"
    users |o--o{ wiedervorlage : "verantwortlich"
```
