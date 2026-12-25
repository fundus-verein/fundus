# Schnittstelle für bewilligte Förderanträge

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `schnittstelle`.

Verwiesen wird hierher außerdem von: `formulareingang` (Öffentliche Formulare: Formulareingänge).

```mermaid
erDiagram
    schnittstelle {
        bigint id PK
        text bezeichnung UK
        text zweck
        text token
        text token_hash UK
        text vorheriges_hash UK
        timestamptz vorheriges_bis
        cidr[] erlaubte_adressen
        timestamptz gesperrt_am
        timestamptz zuletzt_am
        inet zuletzt_ip
    }
```
