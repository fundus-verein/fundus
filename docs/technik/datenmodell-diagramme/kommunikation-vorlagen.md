# Kommunikation: Vorlagen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `vorlage`, `vorlage_fassung`.

Verwiesen wird hierher außerdem von: `aussendung` (Kommunikation: Aussendungen und Nachrichten), `nachricht` (Kommunikation: Aussendungen und Nachrichten), `vorlage_fassung_anlage` (Kommunikation: Anhänge an Mails und Briefen).

```mermaid
erDiagram
    vorlage {
        bigint id PK
        text zweck FK
        text kanal
        timestamptz angelegt_am
        timestamptz abgeloest_am
        boolean eigen
    }
    vorlage_fassung {
        bigint id PK
        bigint vorlage_id FK, UK
        integer version UK
        date gilt_ab
        text bezeichnung
        text betreff
        text text
        text aenderungsgrund
        bigint erstellt_von FK
        timestamptz erstellt_am
    }
    kommunikationszweck
    users
    kommunikationszweck ||--o{ vorlage : "zweck"
    users |o--o{ vorlage_fassung : "erstellt_von"
    vorlage ||--o{ vorlage_fassung : "vorlage_id"
```
