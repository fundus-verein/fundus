# Nachkontrolle bei abgeschalteter Zweitfreigabe

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `massenloeschung`, `nachkontrolle_ereignis`.

```mermaid
erDiagram
    massenloeschung {
        bigint id PK
        text art
        bigint[] datensaetze
        text begruendung
        bigint beantragt_von FK
        timestamptz beantragt_am
        boolean ohne_zweitfreigabe
        boolean in_einrichtung
        timestamptz entschieden_am
        text entscheidung
        bigint entschieden_von FK
        text ablehnungsgrund
        text ergebnis
    }
    nachkontrolle_ereignis {
        text art PK
        bigint vorgang_id PK
        timestamptz gemeldet_am
        text empfaenger
    }
    users
    users ||--o{ massenloeschung : "beantragt_von"
    users |o--o{ massenloeschung : "entschieden_von"
```
