# Kommunikation: Briefe und Briefstapel

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `briefstapel`, `briefstapel_brief`.

Verwiesen wird hierher außerdem von: `nachricht_neufassung` (Kommunikation: Briefstapel ersetzen).

```mermaid
erDiagram
    briefstapel {
        bigint id PK
        text bezeichnung
        bigint aussendung_id FK
        text datei
        text sha256
        bigint erstellt_von FK
        timestamptz erstellt_am
        date gedruckt_am
        bigint gedruckt_von FK
        date zur_post_am
        bigint zur_post_von FK
        integer porto_cent
        timestamptz ersetzt_am
        bigint ersetzt_von FK
        bigint vorgaenger_id FK, UK
    }
    briefstapel_brief {
        bigint nachricht_id FK, PK
        bigint briefstapel_id FK, PK, UK
        integer nr UK
    }
    aussendung
    nachricht
    users
    aussendung |o--o{ briefstapel : "aussendung_id"
    users |o--o{ briefstapel : "ersetzt_von"
    users ||--o{ briefstapel : "erstellt_von"
    users |o--o{ briefstapel : "gedruckt_von"
    briefstapel |o--o| briefstapel : "vorgaenger_id"
    users |o--o{ briefstapel : "zur_post_von"
    briefstapel ||--o{ briefstapel_brief : "briefstapel_id"
    nachricht ||--o{ briefstapel_brief : "nachricht_id"
```
