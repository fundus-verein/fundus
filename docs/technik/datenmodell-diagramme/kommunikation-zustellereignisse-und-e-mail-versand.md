# Kommunikation: Zustellereignisse und E-Mail-Versand

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `nachricht_zustellung`.

```mermaid
erDiagram
    nachricht_zustellung {
        bigint id PK
        bigint nachricht_id FK
        text ereignis
        timestamptz zeitpunkt
        text message_id
        text detail
    }
    nachricht
    nachricht ||--o{ nachricht_zustellung : "nachricht_id"
```
