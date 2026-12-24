# Sicherungsläufe

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `sicherung_lauf`.

```mermaid
erDiagram
    sicherung_lauf {
        bigint id PK
        timestamptz zeitpunkt
        boolean erfolg
        text buendel
        bigint groesse
        integer dokumente
        integer migrationen
        text letzte_migration
        text ausser_haus
        text meldung
    }
```
