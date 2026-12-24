# Mitgliederversammlung: Versammlung, Tagesordnung, Teilnehmerliste

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `versammlung`, `versammlung_teilnahme`, `versammlung_top`.

Verwiesen wird hierher außerdem von: `aussendung` (Kommunikation: Aussendungen und Nachrichten), `versammlung_abstimmung` (Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll), `versammlung_anmeldung` (Anmeldung zur Versammlung im Portal), `versammlung_antrag` (Anträge zur Versammlung und Brief nach Rückläufer), `versammlung_protokoll` (Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll), `versammlung_vollmacht` (Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll).

```mermaid
erDiagram
    versammlung {
        bigint id PK
        text art
        date datum
        time beginn
        text ort
        text form
        text zugangsweg
        date stichtag_stimmrecht
        text status
        integer einladungsfrist_tage
        text einladungsfrist_beginn
        bigint aussendung_id FK, UK
        timestamptz eingeladen_am
        bigint eingeladen_von FK
        timestamptz durchgefuehrt_am
    }
    versammlung_teilnahme {
        bigint id PK
        bigint versammlung_id FK, UK
        bigint partner_id FK, UK
        boolean stimmberechtigt
        text grund
        timestamptz angemeldet_am
        text anwesenheit
        bigint vermerkt_von FK
    }
    versammlung_top {
        bigint id PK
        bigint versammlung_id FK, UK
        integer nummer UK
        text titel
        text beschreibung
    }
    aussendung
    partner
    users
    aussendung |o--o| versammlung : "aussendung_id"
    users |o--o{ versammlung : "eingeladen_von"
    partner ||--o{ versammlung_teilnahme : "partner_id"
    users |o--o{ versammlung_teilnahme : "vermerkt_von"
    versammlung ||--o{ versammlung_teilnahme : "versammlung_id"
    versammlung ||--o{ versammlung_top : "versammlung_id"
```
