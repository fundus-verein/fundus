# Adressabgleich

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `adressabgleich_ergebnis`, `adressabgleich_lauf`.

```mermaid
erDiagram
    adressabgleich_ergebnis {
        bigint id PK
        bigint adressabgleich_lauf_id FK, UK
        bigint anschrift_id FK, UK
        bigint anschrift_zustand_id
        text fingerabdruck
        text ergebnis
        smallint aehnlichkeit
        jsonb vorschlaege
        text entscheidung
        bigint entschieden_von FK
        timestamptz entschieden_am
        text grund
    }
    adressabgleich_lauf {
        bigint id PK
        date stichtag
        integer anzahl
        bigint gestartet_von FK
        timestamptz gestartet_am
        timestamptz abgeschlossen_am
    }
    anschrift
    users
    adressabgleich_lauf ||--o{ adressabgleich_ergebnis : "adressabgleich_lauf_id"
    anschrift ||--o{ adressabgleich_ergebnis : "anschrift_id"
    users |o--o{ adressabgleich_ergebnis : "entschieden_von"
    users ||--o{ adressabgleich_lauf : "gestartet_von"
```
