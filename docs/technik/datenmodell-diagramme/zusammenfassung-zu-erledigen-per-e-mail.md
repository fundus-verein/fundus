# Zusammenfassung „Zu erledigen“ per E-Mail

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `benutzer_zusammenfassung`.

```mermaid
erDiagram
    benutzer_zusammenfassung {
        bigint user_id FK, PK
        timestamptz geprueft_am
        timestamptz gesendet_am
        jsonb zaehler
    }
    users
    users ||--o| benutzer_zusammenfassung : "user_id"
```
