# E-Mail-Postfach: Eingangsmails

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `eingangsmail`, `postfach_lauf`.

Verwiesen wird hierher außerdem von: `eingangsmail_anlage` (Löschen von Dokumenten und Merkmalswerten), `nachricht` (Kommunikation: Aussendungen und Nachrichten).

```mermaid
erDiagram
    eingangsmail {
        bigint id PK
        bigint dokument_id FK, UK
        text message_id UK
        text postfach
        bigint uid_validity
        bigint uid
        text absender_adresse
        text absender_name
        text betreff
        timestamptz gesendet_am
        timestamptz empfangen_am
        text in_antwort_auf
        text[] referenzen
        bigint partner_id FK
        text partner_quelle
        timestamptz partner_geprueft_am
        text art
        bigint nachricht_id FK
    }
    postfach_lauf {
        bigint id PK
        text postfach
        timestamptz begonnen_am
        timestamptz beendet_am
        integer neu
        integer doppelt
        integer fehlgeschlagen
        integer aufgeraeumt
        text fehler
    }
    dokument
    nachricht
    partner
    dokument ||--o| eingangsmail : "dokument_id"
    nachricht |o--o{ eingangsmail : "nachricht_id"
    partner |o--o{ eingangsmail : "partner_id"
```
