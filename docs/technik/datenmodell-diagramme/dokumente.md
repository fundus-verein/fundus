# Dokumente

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `aufbewahrungsklasse`, `dokument`, `dokument_bezug`, `dokument_klasse`, `dokument_teil`, `dokument_version`, `dokumentklasse`, `eingangserkennung`, `erkennungsregel`, `ki_auftrag`, `ki_lesung`, `ki_vorschlag`, `stapelanalyse`, `stapelanalyse_merkmal`, `stapelanalyse_seite`.

Verwiesen wird hierher außerdem von: `auslagenantrag_position` (Auslagenerstattung), `aussendung_anlage` (Kommunikation: Anhänge an Mails und Briefen), `bankverbindung_aenderung` (Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen), `beleg` (Belege), `belegart` (Belege), `bericht_export` (Berichte: Exportprotokoll und Jahresbericht), `bestandsbestaetigung` (Inventar), `dokument_loeschung` (Löschen von Dokumenten und Merkmalswerten), `eingangsmail` (E-Mail-Postfach: Eingangsmails), `eingangsmail_anlage` (Löschen von Dokumenten und Merkmalswerten), `formulareingang` (Öffentliche Formulare: Formulareingänge), `formulareingang_anlage` (Öffentliche Formulare: Formulareingänge), `guthaben_rueckzahlung` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang), `inventargegenstand_zustand` (Inventar), `kontoauszug` (Kontoumsatz und Buchung), `merkmalsdefinition_zustand` (Freie Merkmale), `nachricht_anlage` (Kommunikation: Anhänge an Mails und Briefen), `portal_datei` (Verrechnung von Spenden und Portal-Dateien), `rechnung` (Ausgangsrechnungen), `regelwerk_fassung` (Regelwerke und Formularfassungen), `rueckfrage_antwort_anlage` (Anträge), `sepa_mandat` (SEPA-Mandate), `thema_beitrag` (Vorstandskommunikation), `versammlung_abstimmung` (Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll), `versammlung_vollmacht` (Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll), `vorlage_fassung_anlage` (Kommunikation: Anhänge an Mails und Briefen), `wiedervorlage` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang), `zuwendungsbestaetigung` (Spenden und Zuwendungsbestätigungen).

```mermaid
erDiagram
    aufbewahrungsklasse {
        text schluessel PK
        text bezeichnung UK
        integer frist_monate
        text beginn
        text grundlage
    }
    dokument {
        bigint id PK
        text titel
        text dokumentklasse FK
        text eingangsweg
        date eingangsdatum
        text status
        timestamptz angelegt_am
    }
    dokument_bezug {
        bigint id PK
        bigint dokument_id FK, UK
        text rolle
        bigint partner_id FK, UK
        bigint mitgliedschaft_id FK, UK
        timestamptz angelegt_am
        bigint inventargegenstand_id FK, UK
        bigint antrag_id FK, UK
        bigint buchung_id FK, UK
    }
    dokument_klasse {
        bigint dokument_id FK, PK
        text dokumentklasse FK, PK
    }
    dokument_teil {
        bigint dokument_id FK, PK
        bigint quelle_version_id FK
        integer[] seiten
    }
    dokument_version {
        bigint id PK
        bigint dokument_id FK, UK
        integer nummer UK
        text dateiname
        text mime
        bigint groesse
        text sha256
        text grund
        bigint hochgeladen_von FK
        timestamptz hochgeladen_am
        bigint sichtkontrolle_von FK
        timestamptz sichtkontrolle_am
        integer seitenzahl
    }
    dokumentklasse {
        text schluessel PK
        text bezeichnung UK
        text bereich
        text recht_sehen FK
        text aufbewahrungsklasse FK
        boolean extern_ausgeschlossen
        boolean aktiv
        integer reihenfolge UK
        boolean fest
        boolean nur_ordnung
    }
    eingangserkennung {
        bigint dokument_version_id FK, PK
        text status
        text verfahren
        text fehler
        smallint versuche
        timestamptz naechster_versuch
        integer dauer_ms
    }
    erkennungsregel {
        bigint id PK
        text dokumentklasse FK, UK
        text stichwort UK
        boolean aktiv
    }
    ki_auftrag {
        bigint id PK
        bigint dokument_id FK
        text anlass
        text status
        timestamptz angefordert_am
        timestamptz begonnen_am
        timestamptz beendet_am
        text fehler
        timestamptz gesehen_am
        bigint jahresbericht_id FK
        bigint angefordert_von FK
        integer fortschritt_fertig
        integer fortschritt_gesamt
        text fortschritt_schritt
        timestamptz lebenszeichen_am
    }
    ki_lesung {
        bigint id PK
        bigint dokument_version_id FK, UK
        integer erste_seite UK
        integer letzte_seite
        text dokumentklasse
        text titel
        jsonb antwort
        text verfahren
        timestamptz gelesen_am
    }
    ki_vorschlag {
        bigint id PK
        text art
        bigint dokument_version_id FK
        integer[] seiten
        text status
        text verfahren
        jsonb felder
        text fehler
        smallint versuche
        timestamptz naechster_versuch
        integer dauer_ms
        text ergebnis
        text[] geaenderte_felder
        bigint partner_id FK
        bigint beleg_id FK
    }
    stapelanalyse {
        bigint dokument_version_id FK, PK
        integer seitenzahl
        text verfahren
        timestamptz analysiert_am
        bigint analysiert_von FK
        timestamptz uebernommen_am
        bigint uebernommen_von FK
        timestamptz fertig_am
    }
    stapelanalyse_merkmal {
        bigint dokument_version_id FK, PK
        integer seite FK, PK
        jsonb merkmale
        text schluessel
    }
    stapelanalyse_seite {
        bigint dokument_version_id FK, PK
        integer seite PK
        text rolle
        text dokumentklasse FK
        boolean beginnt_dokument
        boolean ausgeschlossen
        boolean beginnt_dokument_vorschlag
        boolean ausgeschlossen_vorschlag
        text erkannt_stichwort
        boolean ki_beginnt
        text ki_dokumentklasse FK
        text art_gewaehlt FK
        text gelernt_dokumentklasse FK
        smallint gelernt_sicherheit
        boolean gelernt_beginnt
        text lesestand
        boolean von_hand
    }
    antrag
    beleg
    buchung
    inventargegenstand
    jahresbericht
    mitgliedschaft
    partner
    recht
    users
    dokumentklasse |o--o{ dokument : "dokumentklasse"
    antrag |o--o{ dokument_bezug : "antrag_id"
    buchung |o--o{ dokument_bezug : "buchung_id"
    dokument ||--o{ dokument_bezug : "dokument_id"
    inventargegenstand |o--o{ dokument_bezug : "inventargegenstand_id"
    mitgliedschaft |o--o{ dokument_bezug : "mitgliedschaft_id"
    partner |o--o{ dokument_bezug : "partner_id"
    dokument ||--o{ dokument_klasse : "dokument_id"
    dokumentklasse ||--o{ dokument_klasse : "dokumentklasse"
    dokument ||--o| dokument_teil : "dokument_id"
    dokument_version ||--o{ dokument_teil : "quelle_version_id"
    dokument ||--o{ dokument_version : "dokument_id"
    users |o--o{ dokument_version : "hochgeladen_von"
    users |o--o{ dokument_version : "sichtkontrolle_von"
    aufbewahrungsklasse |o--o{ dokumentklasse : "aufbewahrungsklasse"
    recht |o--o{ dokumentklasse : "recht_sehen"
    dokument_version ||--o| eingangserkennung : "dokument_version_id"
    dokumentklasse ||--o{ erkennungsregel : "dokumentklasse"
    users |o--o{ ki_auftrag : "angefordert_von"
    dokument |o--o{ ki_auftrag : "dokument_id"
    jahresbericht |o--o{ ki_auftrag : "jahresbericht_id"
    dokument_version ||--o{ ki_lesung : "dokument_version_id"
    beleg |o--o{ ki_vorschlag : "beleg_id"
    dokument_version ||--o{ ki_vorschlag : "dokument_version_id"
    partner |o--o{ ki_vorschlag : "partner_id"
    users |o--o{ stapelanalyse : "analysiert_von"
    dokument_version ||--o| stapelanalyse : "dokument_version_id"
    users |o--o{ stapelanalyse : "uebernommen_von"
    stapelanalyse_seite ||--o| stapelanalyse_merkmal : "dokument_version_id, seite"
    dokumentklasse |o--o{ stapelanalyse_seite : "art_gewaehlt"
    stapelanalyse ||--o{ stapelanalyse_seite : "dokument_version_id"
    dokumentklasse |o--o{ stapelanalyse_seite : "dokumentklasse"
    dokumentklasse |o--o{ stapelanalyse_seite : "gelernt_dokumentklasse"
    dokumentklasse |o--o{ stapelanalyse_seite : "ki_dokumentklasse"
```
