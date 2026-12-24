# Externe Ablage: Dokumentablage, Vereins-Export, Import-Ordner

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `ablage_datei`, `ablage_lauf`, `ablage_loeschung`, `ablage_pruefung`, `dokument_pdfschutz`, `import_datei`, `vereinsexport`.

```mermaid
erDiagram
    ablage_datei {
        bigint id PK
        text ziel UK
        text pfad UK
        bigint dokument_version_id UK
        bigint vereinsexport_id FK
        text sha256
        bigint groesse
        timestamptz uebertragen_am
    }
    ablage_lauf {
        bigint id PK
        text art
        timestamptz beginn
        timestamptz ende
        boolean erfolg
        integer dateien
        text meldung
    }
    ablage_loeschung {
        bigint id PK
        text ziel
        text pfad
        bigint dokument_id
        bigint vereinsexport_id FK
        text grund
        timestamptz angefordert_am
        timestamptz erledigt_am
        bigint erledigt_von FK
    }
    ablage_pruefung {
        bigint id PK
        text art
        timestamptz zeitpunkt
        text ergebnis
        text rechte
        text meldung
    }
    dokument_pdfschutz {
        bigint dokument_version_id PK
        timestamptz festgestellt_am
    }
    import_datei {
        bigint id PK
        text dateiname
        text sha256
        bigint groesse
        timestamptz gefunden_am
        text ergebnis
        bigint dokument_id
        text grund
    }
    vereinsexport {
        bigint id PK
        date stichtag
        text ordner UK
        integer dateien
        bigint groesse
        text pruefsumme
        timestamptz erstellt_am
    }
    users
    vereinsexport |o--o{ ablage_datei : "vereinsexport_id"
    users |o--o{ ablage_loeschung : "erledigt_von"
    vereinsexport |o--o{ ablage_loeschung : "vereinsexport_id"
```
