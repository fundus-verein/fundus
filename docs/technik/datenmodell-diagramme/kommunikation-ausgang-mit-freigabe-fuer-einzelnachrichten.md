# Kommunikation: Ausgang mit Freigabe für Einzelnachrichten

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `nachricht_ausgang`.

Verwiesen wird hierher außerdem von: `nachricht_bearbeitung` (Bearbeiten vor dem Versand), `nachricht_ruecknahme` (Freigabe zurücknehmen).

```mermaid
erDiagram
    nachricht_ausgang {
        bigint nachricht_id FK, PK
        bigint erstellt_von FK
        timestamptz abgelegt_am
        timestamptz erinnert_am
        timestamptz entschieden_am
        bigint entschieden_von FK
        text entscheidung
        text entscheidungsgrund
    }
    nachricht
    users
    users |o--o{ nachricht_ausgang : "entschieden_von"
    users ||--o{ nachricht_ausgang : "erstellt_von"
    nachricht ||--o| nachricht_ausgang : "nachricht_id"
```
