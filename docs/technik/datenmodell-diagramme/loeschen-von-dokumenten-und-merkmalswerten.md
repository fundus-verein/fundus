# Löschen von Dokumenten und Merkmalswerten

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `dokument_loeschung`, `eingangsmail_anlage`, `eingangsmail_loeschung`.

```mermaid
erDiagram
    dokument_loeschung {
        bigint dokument_id PK
        text dokumentklasse FK
        date eingangsdatum
        integer versionen
        text grund
        timestamptz geloescht_am
        text anlass
    }
    eingangsmail_anlage {
        bigint id PK
        bigint eingangsmail_id FK
        bigint dokument_id FK, UK
        text dateiname
        text mime
        bigint groesse
        text uebersprungen_grund
    }
    eingangsmail_loeschung {
        text message_id PK
        bigint dokument_id FK, UK
        timestamptz geloescht_am
    }
    dokument
    dokumentklasse
    eingangsmail
    dokumentklasse |o--o{ dokument_loeschung : "dokumentklasse"
    dokument |o--o| eingangsmail_anlage : "dokument_id"
    eingangsmail ||--o{ eingangsmail_anlage : "eingangsmail_id"
    dokument_loeschung ||--o| eingangsmail_loeschung : "dokument_id"
```
