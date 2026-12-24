# Berichte: Exportprotokoll und Jahresbericht

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `bericht_export`, `jahresbericht`.

Verwiesen wird hierher außerdem von: `ki_auftrag` (Dokumente).

```mermaid
erDiagram
    bericht_export {
        bigint id PK
        text art
        text zeitraum
        text format
        text dateiname
        bigint groesse
        text sha256
        bigint dokument_id FK
        bigint erstellt_von FK
        timestamptz erstellt_am
    }
    jahresbericht {
        bigint id PK
        integer jahr UK
        text text
        text ki_entwurf
        text ki_verfahren
    }
    dokument
    users
    dokument |o--o{ bericht_export : "dokument_id"
    users ||--o{ bericht_export : "erstellt_von"
```
