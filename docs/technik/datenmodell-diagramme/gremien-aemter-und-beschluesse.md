# Gremien, Ämter und Beschlüsse

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `amt`, `amt_besetzung`, `amt_zustand`, `amtswechsel_aufgabe`, `beschluss`, `gremium`, `gremium_zustand`, `versammlung_geborene_stimmberechtigte`.

Verwiesen wird hierher außerdem von: `abstimmung` (Abstimmungen), `antrag_entscheidung` (Anträge), `ausbuchung` (Ausbuchung uneinbringlicher Forderungen), `auslagenantrag` (Auslagenerstattung), `beschluss_schlagwort` (Entscheidungsdatenbank), `beschluss_verweis` (Entscheidungsdatenbank), `beschluss_zustand` (Entscheidungsdatenbank), `haushaltsplan` (Haushaltsplan), `mitgliedschaft_ausschluss` (Mitgliedschaft), `projekt_zustand` (Projekte), `regelwerk_fassung` (Regelwerke und Formularfassungen), `ruecklage_bewegung` (Rücklagen), `ruecklage_zustand` (Rücklagen), `sitzung` (Vorstandskommunikation), `sitzung_punkt` (Vorstandskommunikation), `versammlung_abstimmung` (Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll), `wiedervorlage` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang).

```mermaid
erDiagram
    amt {
        bigint id PK
        bigint gremium_id FK
        timestamptz angelegt_am
    }
    amt_besetzung {
        bigint id PK
        bigint amt_id FK, UK
        bigint partner_id FK, UK
        daterange gueltig UK
        date amtszeit_bis
        boolean kommissarisch
        bigint beschluss_id FK
        text bezug
        text ende_grund
    }
    amt_zustand {
        bigint id PK
        bigint amt_id FK, UK
        daterange gueltig UK
        text bezeichnung
        boolean vertretungsberechtigt
        boolean stimmberechtigt
        boolean einzeln
        integer reihenfolge
    }
    amtswechsel_aufgabe {
        bigint id PK
        bigint amt_besetzung_id FK
        text art
        text titel
        date faellig_am
        text status
        date erledigt_am
        text vermerk
        timestamptz angelegt_am
    }
    beschluss {
        bigint id PK
        text nummer UK
        bigint gremium_id FK, UK
        integer jahr UK
        integer lfd UK
        date gefasst_am
        text verfahren
        text titel
        text wortlaut
        text ergebnis
        text begruendung
        bigint angelegt_von FK
        timestamptz angelegt_am
        boolean dauerwirkung
        date regelung_ab
        date regelung_bis
        fundus.betrag betrag
        text haushaltsposten
    }
    gremium {
        bigint id PK
        text art
        timestamptz angelegt_am
    }
    gremium_zustand {
        bigint id PK
        bigint gremium_id FK, UK
        daterange gueltig UK
        text bezeichnung UK
        text kuerzel UK
        text mehrheit
        integer beschlussfaehigkeit_prozent
    }
    versammlung_geborene_stimmberechtigte {
        bigint id PK
        text funktion UK
        bigint partner_id FK
        daterange gueltig UK
        text bezug
    }
    partner
    users
    gremium ||--o{ amt : "gremium_id"
    amt ||--o{ amt_besetzung : "amt_id"
    beschluss |o--o{ amt_besetzung : "beschluss_id"
    partner ||--o{ amt_besetzung : "partner_id"
    amt ||--o{ amt_zustand : "amt_id"
    amt_besetzung ||--o{ amtswechsel_aufgabe : "amt_besetzung_id"
    users |o--o{ beschluss : "angelegt_von"
    gremium ||--o{ beschluss : "gremium_id"
    gremium ||--o{ gremium_zustand : "gremium_id"
    partner ||--o{ versammlung_geborene_stimmberechtigte : "partner_id"
```
