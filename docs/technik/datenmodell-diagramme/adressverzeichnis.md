# Adressverzeichnis

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `adressverzeichnis`, `adressverzeichnis_ladung`, `adressverzeichnis_strasse`, `adressverzeichnis_strasse_a`, `adressverzeichnis_strasse_b`.

```mermaid
erDiagram
    adressverzeichnis {
        smallint id PK
        character aktiv
        text quelle
        date stand
        timestamptz geladen_am
        integer strassen
        integer hausnummern
        timestamptz lauf_seit
        bigint lauf_zeilen
        text lauf_fehler
        timestamptz lauf_fehler_am
    }
    adressverzeichnis_ladung {
        text plz
        text ort
        text ortsteil
        text strasse
        text hausnummer
    }
    adressverzeichnis_strasse {
        character bestand
        text plz
        text ort
        text ortsteil
        text name
        text hausnummern
        text schluessel
        text ort_schluessel
        text teil_schluessel
    }
    adressverzeichnis_strasse_a {
        character bestand
        text plz
        text ort
        text ortsteil
        text name
        text hausnummern
        text schluessel
        text ort_schluessel
        text teil_schluessel
    }
    adressverzeichnis_strasse_b {
        character bestand
        text plz
        text ort
        text ortsteil
        text name
        text hausnummern
        text schluessel
        text ort_schluessel
        text teil_schluessel
    }
```
