# Kommunikation: Briefstapel ersetzen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `nachricht_neufassung`.

```mermaid
erDiagram
    nachricht_neufassung {
        bigint id PK
        bigint nachricht_id FK
        bigint briefstapel_id FK
        bigint neu_von FK
        timestamptz neu_am
        timestamptz freigegeben_am
        bigint freigegeben_von FK
    }
    briefstapel
    nachricht
    users
    briefstapel ||--o{ nachricht_neufassung : "briefstapel_id"
    users |o--o{ nachricht_neufassung : "freigegeben_von"
    nachricht ||--o{ nachricht_neufassung : "nachricht_id"
    users ||--o{ nachricht_neufassung : "neu_von"
```
