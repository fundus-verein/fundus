# Vereins-Export auf Anforderung

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `vereinsexport_anforderung`.

```mermaid
erDiagram
    vereinsexport_anforderung {
        bigint id PK
        bigint angefordert_von FK
        timestamptz angefordert_am
        jsonb bereiche
        jsonb jahre
        boolean mit_dokumenten
        text zweck
        text status
        text dateiname
        bigint groesse
        text sha256
        timestamptz gueltig_bis
        text fehler
        timestamptz zuletzt_geladen_am
        integer geladen
    }
    users
    users ||--o{ vereinsexport_anforderung : "angefordert_von"
```
