# Helfererinnerung und kurze Formulare

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `dienst_erinnerung`.

```mermaid
erDiagram
    dienst_erinnerung {
        bigint dienst_id FK, PK
        bigint partner_id FK, PK
        timestamp beginn PK
        timestamptz gesendet_am
    }
    dienst
    partner
    dienst ||--o{ dienst_erinnerung : "dienst_id"
    partner ||--o{ dienst_erinnerung : "partner_id"
```
