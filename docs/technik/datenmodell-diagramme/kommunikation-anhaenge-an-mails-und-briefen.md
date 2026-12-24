# Kommunikation: Anhänge an Mails und Briefen

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `aussendung_anlage`, `nachricht_anlage`, `vorlage_fassung_anlage`.

```mermaid
erDiagram
    aussendung_anlage {
        bigint aussendung_id FK, PK, UK
        bigint dokument_version_id FK, PK
        smallint reihenfolge UK
    }
    nachricht_anlage {
        bigint nachricht_id FK, PK, UK
        bigint dokument_version_id FK, PK
        smallint reihenfolge UK
    }
    vorlage_fassung_anlage {
        bigint vorlage_fassung_id FK, PK, UK
        bigint dokument_id FK, PK
        smallint reihenfolge UK
    }
    aussendung
    dokument
    dokument_version
    nachricht
    vorlage_fassung
    aussendung ||--o{ aussendung_anlage : "aussendung_id"
    dokument_version ||--o{ aussendung_anlage : "dokument_version_id"
    dokument_version ||--o{ nachricht_anlage : "dokument_version_id"
    nachricht ||--o{ nachricht_anlage : "nachricht_id"
    dokument ||--o{ vorlage_fassung_anlage : "dokument_id"
    vorlage_fassung ||--o{ vorlage_fassung_anlage : "vorlage_fassung_id"
```
