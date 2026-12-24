# Datenschutzvorgänge

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `betroffenenanfrage`, `datenschutzvorfall`.

Verwiesen wird hierher außerdem von: `partner_verarbeitungssperre` (Verarbeitungssperre).

```mermaid
erDiagram
    betroffenenanfrage {
        bigint id PK
        bigint partner_id FK
        text person
        text art
        date eingang_am
        text eingangsweg
        date frist_bis
        date verlaengert_bis
        text verlaengerungsgrund
        date identitaet_am
        text identitaet_wie
        bigint identitaet_von FK
        text massnahmen
        text empfaenger_informiert
        date abgeschlossen_am
        text ergebnis
        timestamptz angelegt_am
        bigint angelegt_von FK
        bigint antwort_nachricht_id FK
    }
    datenschutzvorfall {
        bigint id PK
        timestamptz gemeldet_am
        bigint gemeldet_von FK
        timestamptz kenntnis_seit
        text beschreibung
        text sofortmassnahmen
        text datenarten
        integer anzahl_personen
        text risiko
        text risiko_begruendung
        timestamptz bewertet_am
        bigint bewertet_von FK
        timestamptz behoerde_am
        text behoerde_aktenzeichen
        date betroffene_am
        text ursache
        text massnahmen
        date abgeschlossen_am
    }
    nachricht
    partner
    users
    users |o--o{ betroffenenanfrage : "angelegt_von"
    nachricht |o--o{ betroffenenanfrage : "antwort_nachricht_id"
    users |o--o{ betroffenenanfrage : "identitaet_von"
    partner |o--o{ betroffenenanfrage : "partner_id"
    users |o--o{ datenschutzvorfall : "bewertet_von"
    users |o--o{ datenschutzvorfall : "gemeldet_von"
```
