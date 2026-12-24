# Verrechnung von Spenden und Portal-Dateien

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `portal_datei`, `spende_verrechnung`.

```mermaid
erDiagram
    portal_datei {
        bigint id PK
        bigint dokument_id FK
        text titel
        text beschreibung
        boolean nur_mitglieder
        daterange sichtbar
        timestamptz angelegt_am
        bigint angelegt_von FK
    }
    spende_verrechnung {
        bigint buchung_id FK, PK
        bigint spende_id FK
    }
    buchung
    dokument
    spende
    users
    users ||--o{ portal_datei : "angelegt_von"
    dokument ||--o{ portal_datei : "dokument_id"
    buchung ||--o| spende_verrechnung : "buchung_id"
    spende ||--o{ spende_verrechnung : "spende_id"
```
