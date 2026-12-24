# Kommunikation: Zwecke, Einwilligungen, Vorgaben

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `einwilligung`, `einwilligungszweck`, `kommunikationsvorgabe`, `kommunikationszweck`.

Verwiesen wird hierher außerdem von: `aussendung` (Kommunikation: Aussendungen und Nachrichten), `nachricht` (Kommunikation: Aussendungen und Nachrichten), `vorlage` (Kommunikation: Vorlagen).

```mermaid
erDiagram
    einwilligung {
        bigint id PK
        bigint partner_id FK, UK
        text einwilligungszweck FK, UK
        daterange gueltig UK
        boolean erteilt
        text weg
        text wortlaut
        date bestaetigt_am
    }
    einwilligungszweck {
        text schluessel PK
        text bezeichnung UK
        boolean double_opt_in
        text erlaeuterung
    }
    kommunikationsvorgabe {
        bigint id PK
        bigint partner_id FK, UK
        text kommunikationszweck FK, UK
        daterange gueltig UK
        text kanal
        bigint anschrift_id FK
        bigint email_adresse_id FK
    }
    kommunikationszweck {
        text schluessel PK
        text bezeichnung UK
        boolean pflicht
        text einwilligung_noetig
        text einwilligungszweck FK
        text[] kanaele
        text standardkanal
        text gruppe
        integer reihenfolge
    }
    anschrift
    email_adresse
    partner
    einwilligungszweck ||--o{ einwilligung : "einwilligungszweck"
    partner ||--o{ einwilligung : "partner_id"
    anschrift |o--o{ kommunikationsvorgabe : "anschrift_id"
    email_adresse |o--o{ kommunikationsvorgabe : "email_adresse_id"
    kommunikationszweck ||--o{ kommunikationsvorgabe : "kommunikationszweck"
    partner ||--o{ kommunikationsvorgabe : "partner_id"
    einwilligungszweck |o--o{ kommunikationszweck : "einwilligungszweck"
```
