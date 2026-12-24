# Anmeldung zur Versammlung im Portal

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `versammlung_anmeldung`.

```mermaid
erDiagram
    versammlung_anmeldung {
        bigint id PK
        bigint versammlung_id FK, UK
        bigint partner_id FK, UK
        text teilnahme
        timestamptz angemeldet_am
        timestamptz abgemeldet_am
    }
    partner
    versammlung
    partner ||--o{ versammlung_anmeldung : "partner_id"
    versammlung ||--o{ versammlung_anmeldung : "versammlung_id"
```
