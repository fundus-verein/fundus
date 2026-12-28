# Freigabe zurücknehmen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `nachricht_ruecknahme`.

```mermaid
erDiagram
    nachricht_ruecknahme {
        bigint id PK
        bigint nachricht_id FK
        timestamptz freigegeben_am
        bigint freigegeben_von FK
        timestamptz zurueckgenommen_am
        bigint zurueckgenommen_von FK
        text grund
    }
    nachricht_ausgang
    users
    users ||--o{ nachricht_ruecknahme : "freigegeben_von"
    nachricht_ausgang ||--o{ nachricht_ruecknahme : "nachricht_id"
    users ||--o{ nachricht_ruecknahme : "zurueckgenommen_von"
```
