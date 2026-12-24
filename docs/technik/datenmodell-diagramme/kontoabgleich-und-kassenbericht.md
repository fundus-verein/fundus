# Kontoabgleich und Kassenbericht

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `kontoabgleich`.

```mermaid
erDiagram
    kontoabgleich {
        bigint id PK
        bigint geldkonto_id FK
        date stichtag
        fundus.betrag saldo_ist
        fundus.betrag saldo_system
        jsonb zaehlung
        bigint beleg_id FK
        text kommentar
        bigint durchgefuehrt_von FK
        timestamptz angelegt_am
        fundus.betrag differenz
    }
    beleg
    geldkonto
    users
    beleg |o--o{ kontoabgleich : "beleg_id"
    users ||--o{ kontoabgleich : "durchgefuehrt_von"
    geldkonto ||--o{ kontoabgleich : "geldkonto_id"
```
