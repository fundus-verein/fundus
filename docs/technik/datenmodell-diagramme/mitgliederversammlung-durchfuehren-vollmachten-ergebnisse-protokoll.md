# Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `versammlung_abstimmung`, `versammlung_protokoll`, `versammlung_vollmacht`.

```mermaid
erDiagram
    versammlung_abstimmung {
        bigint id PK
        bigint versammlung_id FK
        bigint top_id FK
        text art
        text titel
        text wortlaut
        boolean geheim
        text mehrheit
        integer quorum_prozent
        integer praesenz_ja
        integer praesenz_nein
        integer praesenz_enthaltung
        integer online_ja
        integer online_nein
        integer online_enthaltung
        integer stimmen_gesamt
        integer stimmen_anwesend
        boolean beschlussfaehig
        boolean angenommen
        bigint werkzeug_dokument_id FK
        bigint beschluss_id FK
        bigint amt_id FK
        bigint kandidat_id FK
        date amtszeit_bis
        bigint besetzung_id FK
        timestamptz erfasst_am
        bigint erfasst_von FK
        text stichentscheid
        bigint berichtigt_id FK, UK
        text begruendung
    }
    versammlung_protokoll {
        bigint id PK
        bigint versammlung_id FK, UK
        integer fassung UK
        text text
        text begruendung
        timestamptz erstellt_am
        bigint erstellt_von FK
    }
    versammlung_vollmacht {
        bigint id PK
        bigint versammlung_id FK, UK
        bigint vollmachtgeber_id FK, UK
        bigint bevollmaechtigter_id FK
        bigint dokument_id FK
        timestamptz erfasst_am
        bigint erfasst_von FK
    }
    amt
    amt_besetzung
    beschluss
    dokument
    partner
    users
    versammlung
    versammlung_top
    amt |o--o{ versammlung_abstimmung : "amt_id"
    versammlung_abstimmung |o--o| versammlung_abstimmung : "berichtigt_id"
    beschluss |o--o{ versammlung_abstimmung : "beschluss_id"
    amt_besetzung |o--o{ versammlung_abstimmung : "besetzung_id"
    users |o--o{ versammlung_abstimmung : "erfasst_von"
    partner |o--o{ versammlung_abstimmung : "kandidat_id"
    versammlung_top |o--o{ versammlung_abstimmung : "top_id"
    versammlung ||--o{ versammlung_abstimmung : "versammlung_id"
    dokument |o--o{ versammlung_abstimmung : "werkzeug_dokument_id"
    users |o--o{ versammlung_protokoll : "erstellt_von"
    versammlung ||--o{ versammlung_protokoll : "versammlung_id"
    partner ||--o{ versammlung_vollmacht : "bevollmaechtigter_id"
    dokument |o--o{ versammlung_vollmacht : "dokument_id"
    users |o--o{ versammlung_vollmacht : "erfasst_von"
    versammlung ||--o{ versammlung_vollmacht : "versammlung_id"
    partner ||--o{ versammlung_vollmacht : "vollmachtgeber_id"
```
