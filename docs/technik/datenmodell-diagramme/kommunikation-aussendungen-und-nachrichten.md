# Kommunikation: Aussendungen und Nachrichten

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `aussendung`, `aussendung_empfaenger`, `nachricht`.

Verwiesen wird hierher außerdem von: `aussendung_anlage` (Kommunikation: Anhänge an Mails und Briefen), `betroffenenanfrage` (Datenschutzvorgänge), `briefstapel` (Kommunikation: Briefe und Briefstapel), `briefstapel_brief` (Kommunikation: Briefe und Briefstapel), `eingangsmail` (E-Mail-Postfach: Eingangsmails), `mahnung` (Mahnwesen), `nachricht_anlage` (Kommunikation: Anhänge an Mails und Briefen), `nachricht_ausgang` (Kommunikation: Ausgang mit Freigabe für Einzelnachrichten), `nachricht_neufassung` (Kommunikation: Briefstapel ersetzen), `nachricht_zustellung` (Kommunikation: Zustellereignisse und E-Mail-Versand), `partner_datenschutzinformation` (Nachweis der Datenschutzinformation), `ruecklastschrift_mitteilung` (Rücklastschriften), `umstellcode` (Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen), `versammlung` (Mitgliederversammlung: Versammlung, Tagesordnung, Teilnehmerliste), `vorabankuendigung` (Vorabankündigung).

```mermaid
erDiagram
    aussendung {
        bigint id PK
        text zweck FK
        text titel
        bigint fassung_email_id FK
        bigint fassung_brief_id FK
        text auswahl_art
        bigint gruppe_id FK
        bigint filter_id FK
        text auswahl_klartext
        date stichtag
        date versandtag
        bigint vorbereitet_von FK
        timestamptz vorbereitet_am
        bigint versammlung_id FK
        timestamptz entschieden_am
        bigint entschieden_von FK
        text entscheidung
        text entscheidungsgrund
    }
    aussendung_empfaenger {
        bigint aussendung_id FK, PK
        bigint partner_id FK, PK
        text kanal
        text ziel
        text begruendung
        boolean klaerung
        text ausgeschlossen
        bigint anschrift_id FK
        text eigener_betreff
        text eigener_text
        text herausgenommen_grund
    }
    nachricht {
        bigint id PK
        bigint aussendung_id FK
        bigint partner_id FK
        text zweck FK
        text kanal
        text ziel
        bigint vorlage_fassung_id FK
        text betreff
        text inhalt_html
        text inhalt_text
        timestamptz erzeugt_am
        jsonb inhalt_satz
        text in_antwort_auf
        text[] referenzen
        bigint eingangsmail_id FK
        text quelltext
        jsonb platzhalterwerte
        boolean eigener_text
        bigint user_id FK
        bigint formulareingang_id FK
        bigint nachgesandt_von FK
    }
    anschrift
    eingangsmail
    formulareingang
    gespeicherter_filter
    gruppe
    kommunikationszweck
    partner
    users
    versammlung
    vorlage_fassung
    users |o--o{ aussendung : "entschieden_von"
    vorlage_fassung |o--o{ aussendung : "fassung_brief_id"
    vorlage_fassung |o--o{ aussendung : "fassung_email_id"
    gespeicherter_filter |o--o{ aussendung : "filter_id"
    gruppe |o--o{ aussendung : "gruppe_id"
    versammlung |o--o{ aussendung : "versammlung_id"
    users ||--o{ aussendung : "vorbereitet_von"
    kommunikationszweck ||--o{ aussendung : "zweck"
    anschrift |o--o{ aussendung_empfaenger : "anschrift_id"
    aussendung ||--o{ aussendung_empfaenger : "aussendung_id"
    partner ||--o{ aussendung_empfaenger : "partner_id"
    aussendung |o--o{ nachricht : "aussendung_id"
    eingangsmail |o--o{ nachricht : "eingangsmail_id"
    formulareingang |o--o{ nachricht : "formulareingang_id"
    nachricht |o--o{ nachricht : "nachgesandt_von"
    partner |o--o{ nachricht : "partner_id"
    users |o--o{ nachricht : "user_id"
    vorlage_fassung |o--o{ nachricht : "vorlage_fassung_id"
    kommunikationszweck ||--o{ nachricht : "zweck"
```
