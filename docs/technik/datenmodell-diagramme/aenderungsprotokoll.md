# Änderungsprotokoll

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `aenderungsprotokoll`.

```mermaid
erDiagram
    aenderungsprotokoll {
        bigint lfd_nr PK
        text tabelle
        text datensatz
        text aktion
        jsonb alt
        jsonb neu
        bigint benutzer_id
        text aenderungsart
        text quelle
        text vorgang
        text bezug
        text kommentar
        timestamptz zeitpunkt
        bigint transaktion
        bytea vorher_hash
        bytea hash
    }
```
