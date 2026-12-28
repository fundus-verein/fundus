# Anmeldung, Rollen und Rechte

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `anmeldeprotokoll`, `recht`, `rolle`, `rolle_recht`, `rolle_recht_aenderung`, `rolle_zuweisung`, `users`.

Verwiesen wird hierher außerdem von: `ablage_loeschung` (Externe Ablage: Dokumentablage, Vereins-Export, Import-Ordner), `abstimmung` (Abstimmungen), `abstimmung_befangenheit` (Abstimmungen), `abstimmung_stimme` (Abstimmungen), `adressabgleich_ergebnis` (Adressabgleich), `adressabgleich_lauf` (Adressabgleich), `antrag` (Anträge), `antrag_auszahlung` (Auszahlung und Verwendungsnachweis), `antrag_notiz` (Anträge), `antrag_status` (Anträge), `antrag_version` (Anträge), `antrag_verwendungsnachweis` (Auszahlung und Verwendungsnachweis), `antrag_zugang` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang), `ausbuchung` (Ausbuchung uneinbringlicher Forderungen), `auslagenantrag` (Auslagenerstattung), `aussendung` (Kommunikation: Aussendungen und Nachrichten), `bankverbindung` (Bankverbindungen von Partnern), `bankverbindung_aenderung` (Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen), `beitragskorrektur` (Beitragslauf und Forderungen), `beitragslauf` (Beitragslauf und Forderungen), `beitragssatz_aenderung` (Mitgliedschaft), `beleg` (Belege), `belegverknuepfung` (Belege), `benutzer_partner` (Abstimmungen), `benutzer_zusammenfassung` (Zusammenfassung „Zu erledigen“ per E-Mail), `bericht_export` (Berichte: Exportprotokoll und Jahresbericht), `beschluss` (Gremien, Ämter und Beschlüsse), `betriebsphase` (Betriebsphase und Abnahme), `betroffenenanfrage` (Datenschutzvorgänge), `briefstapel` (Kommunikation: Briefe und Briefstapel), `buchung` (Kontoumsatz und Buchung), `datenschutzvorfall` (Datenschutzvorgänge), `dokument_version` (Dokumente), `dokumentklasse` (Dokumente), `exportvorlage` (Exportvorlagen), `formular_fassung` (Regelwerke und Formularfassungen), `formulareingang` (Öffentliche Formulare: Formulareingänge), `freistellungsbescheid` (Spenden und Zuwendungsbestätigungen), `geldkonto_aenderung` (Kassenbuch-Stammdaten), `gemeinsamkeit` (Stammdatenpflege: gleiche E-Mail und gleiche IBAN), `geschaeftsjahr_aenderung` (Kassenbuch-Stammdaten), `gespeicherter_filter` (Gespeicherte Filter und regelbasierte Gruppen), `guthaben` (Guthaben), `guthaben_rueckzahlung` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang), `gutschrift` (Beitragslauf und Forderungen), `haushaltsplan` (Haushaltsplan), `kalender_abo` (Kalender-Abo), `ki_auftrag` (Dokumente), `kontoabgleich` (Kontoabgleich und Kassenbericht), `lastschriftdatei` (Lastschriftlauf), `lastschriftlauf` (Lastschriftlauf), `lastschriftlauf_ereignis` (Lastschriftlauf), `lastschriftlauf_position` (Lastschriftlauf), `mahnung` (Mahnwesen), `massenaenderung` (Partner zusammenführen und Massenänderungen), `massenloeschung` (Nachkontrolle bei abgeschalteter Zweitfreigabe), `merkmalsdefinition_zustand` (Freie Merkmale), `mitgliedschaft_ausschluss` (Mitgliedschaft), `nachricht` (Kommunikation: Aussendungen und Nachrichten), `nachricht_ausgang` (Kommunikation: Ausgang mit Freigabe für Einzelnachrichten), `nachricht_bearbeitung` (Bearbeiten vor dem Versand), `nachricht_neufassung` (Kommunikation: Briefstapel ersetzen), `nachricht_ruecknahme` (Freigabe zurücknehmen), `parameter_aenderung` (Vereinsparameter), `partner_datenschutzinformation` (Nachweis der Datenschutzinformation), `partner_name_aenderung` (Namensantrag und Zugriffsprotokoll), `partner_zusammenfuehrung` (Partner zusammenführen und Massenänderungen), `portal_datei` (Verrechnung von Spenden und Portal-Dateien), `rechnung` (Ausgangsrechnungen), `regelwerk_fassung` (Regelwerke und Formularfassungen), `regelwerk_fassung_parameter` (Regelwerke und Formularfassungen), `rueckfrage` (Anträge), `rueckfrage_antwort` (Anträge), `ruecklage_bewegung` (Rücklagen), `ruecklastschrift` (Rücklastschriften), `sepa_mandat_aenderung` (SEPA-Mandate), `sicherung_test` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang), `sitzung` (Vorstandskommunikation), `spende` (Spenden und Zuwendungsbestätigungen), `stapelanalyse` (Dokumente), `thema` (Vorstandskommunikation), `thema_beitrag` (Vorstandskommunikation), `ueberweisungsdatei` (Überweisungsdatei), `vereinsexport_anforderung` (Vereins-Export auf Anforderung), `versammlung` (Mitgliederversammlung: Versammlung, Tagesordnung, Teilnehmerliste), `versammlung_abstimmung` (Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll), `versammlung_antrag` (Anträge zur Versammlung und Brief nach Rückläufer), `versammlung_protokoll` (Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll), `versammlung_teilnahme` (Mitgliederversammlung: Versammlung, Tagesordnung, Teilnehmerliste), `versammlung_vollmacht` (Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll), `vertraulichkeitsverpflichtung` (Verpflichtung auf Vertraulichkeit), `vorabankuendigung` (Vorabankündigung), `vorabankuendigung_aenderung` (SEPA-Mandate), `vorlage_fassung` (Kommunikation: Vorlagen), `wiedervorlage` (Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang), `zahlung` (Zahlungen), `zugriffsprotokoll` (Namensantrag und Zugriffsprotokoll), `zuwendungsbestaetigung` (Spenden und Zuwendungsbestätigungen).

```mermaid
erDiagram
    anmeldeprotokoll {
        bigint id PK
        timestamptz zeitpunkt
        text ereignis
        bigint user_id
        text email
        inet ip
        text user_agent
    }
    recht {
        text schluessel PK
        text bezeichnung UK
        text art
        boolean fachdaten
        text bereich
        text kapitel
        integer reihenfolge UK
    }
    rolle {
        text schluessel PK
        text bezeichnung UK
        text beschreibung
        boolean fachdaten
        boolean nur_lesend
        boolean mit_bezugszeitraum
        integer reihenfolge UK
        boolean eigene
    }
    rolle_recht {
        text rolle FK, PK
        text recht FK, PK
        daterange gueltig PK
        bigint id UK
    }
    rolle_recht_aenderung {
        bigint id PK
        text rolle FK
        date ab
        text[] erteilen
        text[] entziehen
        text begruendung
        bigint beantragt_von FK
        timestamptz beantragt_am
        boolean ohne_zweitfreigabe
        boolean in_einrichtung
        timestamptz entschieden_am
        text entscheidung
        bigint entschieden_von FK
        text ablehnungsgrund
    }
    rolle_zuweisung {
        bigint id PK
        bigint user_id FK
        text rolle FK
        daterange gueltig
        daterange bezugszeitraum
        text status
        bigint beantragt_von FK
        timestamptz beantragt_am
        text begruendung
        bigint entschieden_von FK
        timestamptz entschieden_am
        boolean ohne_zweitfreigabe
        boolean ersteinrichtung
        boolean in_einrichtung
    }
    users {
        bigint id PK
        varchar name
        varchar email UK
        timestamp email_verified_at
        varchar password
        varchar remember_token
        timestamp created_at
        timestamp updated_at
        text app_authentication_secret
        text app_authentication_recovery_codes
        timestamptz gesperrt_ab
        text zusammenfassung_takt
    }
    recht ||--o{ rolle_recht : "recht"
    rolle ||--o{ rolle_recht : "rolle"
    users ||--o{ rolle_recht_aenderung : "beantragt_von"
    users |o--o{ rolle_recht_aenderung : "entschieden_von"
    rolle ||--o{ rolle_recht_aenderung : "rolle"
    users |o--o{ rolle_zuweisung : "beantragt_von"
    users |o--o{ rolle_zuweisung : "entschieden_von"
    rolle ||--o{ rolle_zuweisung : "rolle"
    users ||--o{ rolle_zuweisung : "user_id"
```
