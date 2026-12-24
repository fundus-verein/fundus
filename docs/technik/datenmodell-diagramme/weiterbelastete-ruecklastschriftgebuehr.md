# Weiterbelastete Rücklastschriftgebühr

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `ruecklastschrift_gebuehr`.

```mermaid
erDiagram
    ruecklastschrift_gebuehr {
        bigint ruecklastschrift_id FK, PK
        bigint forderung_id FK, UK
        timestamptz erfasst_am
    }
    forderung
    ruecklastschrift
    forderung ||--o| ruecklastschrift_gebuehr : "forderung_id"
    ruecklastschrift ||--o| ruecklastschrift_gebuehr : "ruecklastschrift_id"
```
