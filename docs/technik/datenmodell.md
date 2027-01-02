# Datenmodell und Datenwörterbuch

Dieses Dokument beschreibt jede Tabelle der Datenbank: wozu sie da ist, welche Spalten sie hat, welche Regeln die Datenbank selbst durchsetzt und welche Rechte die Anwendung darauf hat. Es ist das **Datenwörterbuch** aus Fachkonzept 19.1 und 18.4 und wird bei jeder Migration mitgepflegt (die CI prüft das).

Fachliche Grundlage: Fachkonzept Kapitel 3 (Gültigkeitszeit und Änderungsprotokoll) und Kapitel 5 (Datenmodell).

**Als Diagramm:** [datenmodell-diagramme.md](datenmodell-diagramme.md) zeigt eine Übersicht, welche Abschnitte dieses Dokuments aufeinander verweisen, und verlinkt je Abschnitt eine eigene Seite mit dem ER-Diagramm seiner Tabellen und Fremdschlüssel (eine Datei je Abschnitt, weil GitHub in einer großen Datei nicht alle Diagramme zeichnet). Die Seiten werden mit `php scripts/er-diagramme.php` aus dem migrierten Schema erzeugt (nicht von Hand); die CI prüft, dass sie aktuell ist. Die Zuordnung der Tabellen zu den Abschnitten kommt aus diesem Dokument: aus den Unterüberschriften (`####`), sonst aus der Zeile „Migration `…`“ eines Abschnitts.

## Grundsätze

- **Schema:** Alle Tabellen liegen im Schema `fundus`.
- **Rechte:** Jede Tabelle sagt ausdrücklich, was die Anwendung (`fundus_app`) darf: *schreiben* (lesen, anlegen, ändern, löschen), *anfügen* (lesen, anlegen), *verknüpfen* (lesen, anlegen, löschen, für reine Verknüpfungen wie `dokument_bezug`) oder *lesen* (E-23).
- **Zeitlogik** (E-01): Stammdaten haben eine fachliche **Gültigkeitszeit** als `daterange` (tagesgenau, halboffen `[ab, bis)`, „offen“ = ohne Ende). Überschneidungen verhindert die Datenbank mit `WITHOUT OVERLAPS`. Wann etwas *erfasst* wurde, steht im unveränderlichen Änderungsprotokoll mit Hash-Kette, nicht in der Tabelle selbst.
- **Protokollpflicht** (G12): Jede Tabelle mit Stammdaten, Beziehungen oder Katalogen wird in ihrer Migration mit `Protokoll::fuehren('tabelle')` angeschlossen. Ab dann schreibt die Datenbank jede Änderung mit; `TRUNCATE` ist gesperrt.
- **Zeitreihen** werden nie von Hand geschnitten, sondern mit `App\Support\Gueltigkeit\Zeitreihe` (Fortschreiben, Beenden; 5.3). Rückwirkend vor dem Beginn: `fortschreiben` mit gleichen Werten wie der nächste Zustand lässt diesen früher beginnen (ohne Nachfrage), `amOderDanach` liefert dafür die Grundlage, `grenzeVerschieben` korrigiert eine Grenze zwischen zwei Zuständen oder den Beginn (z. B. Eintritt verlegen). Ein „ungültig“-Kennzeichen gibt es bewusst nicht: Den vorher erfassten Zeitraum hält das Änderungsprotokoll fest (Erfassungszeit, E-05).
- **Namen** (Namensschema, E-46): deutsch und wie im Fachkonzept, Einzahl, klein mit Unterstrich, Umlaute umschrieben, keine Abkürzungen außer `ki` und `sepa`. Die Tabellen von Laravel bleiben englisch (E-24).
  1. Eine Hauptsache ist ein Wort (`antrag`, `geldkonto`, `beitragslauf`). Feste Fachwörter bleiben zusammengeschrieben (`kontoumsatz`, `kontoauszug`, `beitragssatz`).
  2. Ein Teil oder eine Folge einer Hauptsache heißt `<hauptsache>_<teil>`, immer mit Unterstrich (`antrag_version`, `buchung_zeile`, `lastschriftlauf_position`).
  3. Feste Endungen: `_zustand` (Zeitreihe zum Anker), `_ereignis` (angefügter Verlauf), `_lauf` (technischer Durchlauf), `_anlage` (Datei an etwas), `_aenderung` (beantragte Änderung, etwa mit Zweitfreigabe oder aus dem Portal, und Korrektur mit Begründung wie `sepa_mandat_aenderung`; nicht `_antrag`, das ist der Förderantrag, `TabellennamenTest` prüft das), `_loeschung` (Nachweis einer Löschung); Kataloge enden auf `art`, `klasse` oder `zweck`.
  4. Eine Verknüpfung zweier Dinge heißt `<a>_<b>` in fachlicher Leserichtung (`buchung_kontoumsatz`, `rolle_recht`).
  5. Eine Verweisspalte heißt wie ihre Zieltabelle plus `_id` (`dokument_version_id`). Constraints, Indizes und Sequenzen beginnen mit dem Tabellennamen.
  6. Jede Tabelle hat einen Kommentar „Bereich: Zweck“ (`COMMENT ON TABLE`, in ihrer Migration), Bereich wie in der Oberfläche (E-25), dazu „Protokoll“ und „Technik“. Den zeigen DBeaver, pgAdmin und `\dt+` an; er ersetzt Präfixe wie `kb_`. `TabellennamenTest` prüft, dass keiner fehlt.
- **Geldbeträge** haben den Typ `betrag` (Domäne über `numeric(14,2)`, Euro mit zwei Nachkommastellen; Migration `2027_03_15_120000_betrag_ki_auftrag_tote_spalten`). Wo unten noch `numeric(…)` steht, ist `betrag` gemeint. Vorzeichen und Grenzen regelt ein CHECK der jeweiligen Tabelle. `SchemaInvariantenTest` lässt keine Spalte `numeric` ohne die Domäne zu. Beträge in Cent (`porto_cent`) bleiben `integer`.

## Tabellen

### Technische Tabellen von Laravel

Diese Tabellen bringt das Framework mit. Sie enthalten keine Fachdaten des Vereins.

| Tabelle | Zweck | Rechte `fundus_app` | Personenbezug |
|---|---|---|---|
| `migrations` | welche Migrationen gelaufen sind | keine | nein |
| `users` | Anmeldekonten (siehe unten „Anmeldung, Rollen und Rechte“). Die Verknüpfung mit einer Person (Partner, Fachkonzept 5.4.0) folgt mit den Mitgliedern. | schreiben | ja: Name, E-Mail, Kennwort-Hash, Zweitfaktor |
| `password_reset_tokens` | Einmal-Codes zum Zurücksetzen des Kennworts | schreiben | ja: E-Mail |
| `sessions` | angemeldete Sitzungen (verschlüsselt, `SESSION_ENCRYPT=true`) | schreiben | ja: Benutzerkennung, IP-Adresse, Browserkennung |
| `cache`, `cache_locks` | Zwischenspeicher | schreiben | nein (vorgesehen) |
| `jobs`, `job_batches`, `failed_jobs` | Warteschlange für Hintergrundaufgaben | schreiben | möglich (Aufgabeninhalt) |

### Änderungsprotokoll

#### `aenderungsprotokoll`

Unveränderliches Protokoll jeder Änderung an angeschlossenen Tabellen (Fachkonzept 5.3, G10, G12; E-05). Geschrieben **nur** vom Trigger `protokolliere()`; niemand kann Einträge ändern oder löschen, auch der Eigentümer nicht.

| Spalte | Typ | Bedeutung |
|---|---|---|
| `lfd_nr` | bigint, Schlüssel | fortlaufend und lückenlos ab 1 |
| `tabelle` | text | betroffene Tabelle |
| `datensatz` | text | Schlüssel der Zeile (Spalte `id` oder die beim Anschließen genannte Spalte) |
| `aktion` | text | `INSERT`, `UPDATE` oder `DELETE` |
| `alt`, `neu` | jsonb | ganze Zeile vorher bzw. nachher, einschließlich Gültigkeit |
| `benutzer_id` | bigint | wer (Kennung des Benutzerkontos); leer bei Konsole und System |
| `aenderungsart` | text | Ersterfassung, Fortschreibung, Korrektur, Beendigung, Import, Nacherfassung, Zusammenführung, Anonymisierung, Softwareupdate (`App\Support\Protokoll\Aenderungsart`). **Leer = „technisch“**: Änderung ohne Kontext, z. B. direkt per SQL; solche Einträge gehören auf eine Prüfliste. In den Tests verboten (Kontextpflicht, siehe unten). |
| `quelle` | text | Verwaltung, Portal, Formular, Import, Konsole, System |
| `vorgang` | text | fasst die Einträge einer fachlichen Aktion zusammen |
| `bezug` | text | Beleg der Änderung (Beschluss, Brief, Satzungsstelle …) |
| `kommentar` | text | Begründung; Pflicht bei Korrektur und Anonymisierung |
| `zeitpunkt` | timestamptz | sekundengenau (Mikrosekunden), von der Datenbank gesetzt |
| `transaktion` | bigint | Nummer der Datenbanktransaktion |
| `vorher_hash` | bytea | Hash des vorigen Eintrags (beim ersten `0x00`) |
| `hash` | bytea | SHA-256 über `vorher_hash` und den kanonischen Inhalt (`protokoll_hash()`) |

Rechte `fundus_app`: **lesen**. Personenbezug: ja, enthält die vollständigen Zeilen der angeschlossenen Tabellen.

**Tempo (Migration `2027_01_08_100000_protokoll_tempo`):** `protokolliere()` liest den letzten Eintrag der Kette über den Primärschlüssel und läuft dafür mit `SET enable_seqscan = off`. Ohne diese Einstellung plante PostgreSQL bei einer Statistik „Tabelle leer“ einen Seq Scan mit Sortierung, den PL/pgSQL für die ganze Sitzung behielt; im Altdatenimport (eine Transaktion) las so jeder INSERT das ganze, wachsende Protokoll (Release-Test-VM 19.11.2026: rund 90 ms je INSERT). Die Einstellung gilt nur innerhalb des Triggers; ein Test prüft, dass sie bei einer Neufassung der Funktion nicht verloren geht.

**Kontextpflicht (Migration `2027_04_19_100000_protokoll_kontextpflicht`, E-52):** Steht in der Sitzung `fundus.kontext_pflicht = 'an'`, lehnt `protokolliere()` jede Änderung ohne Änderungsart ab (Fehlercode `FU001`, „Änderung an … ohne Vorgang: Kontext::vorgang() fehlt“). Die Tests setzen den Schalter für ihre Verbindung (`Tests\Support\Kontextpflicht`), damit jeder neue Schreibpfad ohne Vorgang sofort rot wird. Im Betrieb ist er vorerst aus; dort bleibt es bei Einträgen mit leerer Änderungsart, wenn eine Lücke übersehen wurde. Laravels neu berechneter Kennwort-Hash läuft über `App\Zugang\Kontoanbieter`, der zweite Faktor über `User::saveAppAuthenticationSecret`/`…RecoveryCodes`, jeweils mit eigenem Vorgang. Inhalt und Hash der Einträge ändern sich durch die Migration nicht.

**Merk-Token nicht im Protokoll (Migration `2027_04_19_120000_protokoll_ohne_merktoken`, 30.11.2026):** An `users` ist der Protokoll-Trigger geteilt: `protokoll` für INSERT und DELETE, `protokoll_aenderung` für UPDATE mit der Bedingung, dass sich außer `remember_token` und `updated_at` etwas ändert. Laravel schreibt das Merk-Token („angemeldet bleiben“) bei jeder solchen Anmeldung und jeder Abmeldung neu; das waren Einträge ohne Aussage, die nie gelöscht werden dürfen. An- und Abmeldungen stehen im `anmeldeprotokoll`. Gleiches Vorgehen wie bei `postfach_lauf` (E-45).

### Vereinsparameter (Fachkonzept 5.12)

#### `parameter_definition` (Katalog der Plattform)

Was es einzustellen gibt. Kommt mit der Software aus [`resources/katalog/vereinsparameter.json`](../../resources/katalog/vereinsparameter.json) und wird mit `php artisan fundus:katalog-abgleichen` eingespielt (läuft als Eigentümer). Nichts wird gelöscht; Schlüssel werden nie umbenannt oder wiederverwendet. Protokolliert, Schlüsselspalte `schluessel`.

| Spalte | Bedeutung |
|---|---|
| `schluessel` | unveränderlicher Name, z. B. `kassenbuch.festschreibungsfrist_monate` |
| `bereich`, `bezeichnung`, `erklaerung` | Gruppe, Name und Erklärtext für die Oberfläche |
| `gruppe`, `reihenfolge` | Ordnungsmerkmal: Gruppe aus `App\Vereinsparameter\Themen` und Platz darin; alle Listen sortieren danach (`ohne` = noch nicht abgeglichen) |
| `werttyp` | Betrag, Ganzzahl, Tage, Monate, Datum, Monatstag, Ja/Nein, Auswahl, Mehrfachauswahl (Liste, `vorgabe` und `wert` als JSON-Array), Text, Verweis auf Partner, Verweis auf Dokument (`App\Vereinsparameter\Werttyp`) |
| `leitplanken` | jsonb: `min`/`max`, `werte` (Auswahl), `max_laenge`/`muster`/`format` (Text) |
| `vorgabe` | jsonb, Plattform-Vorgabe; leer = der Verein muss selbst festlegen |
| `herkunft_vorgabe` | Gesetz, Regelwerk, übliche Praxis, Annahme, keine |
| `stichtagsregel` | welches Datum eines Vorgangs entscheidet (5.12 Regel 1) |
| `grundlage_erforderlich` | keine, Beschluss, Satzung oder Ordnung (Regel 5) |
| `pflicht` | muss bei der Einrichtung bestätigt werden (Regel 7) |
| `finanziell` | Änderung unterliegt der Freigabe „finanzielle Parameter“ |
| `kapitel` | Fundstelle im Fachkonzept |

Rechte `fundus_app`: **lesen**. Personenbezug: nein.

#### `parameter_wert` (Werte des Vereins)

Welcher Wert ab wann gilt. Gibt es für einen Tag keinen Wert, gilt die Plattform-Vorgabe. Protokolliert.

| Spalte | Bedeutung |
|---|---|
| `id` | technischer Schlüssel der Zeile |
| `schluessel` | Verweis auf `parameter_definition` |
| `gueltig` | daterange `[ab, bis)`; muss einen Anfang haben |
| `wert` | jsonb; Beträge als Text mit zwei Nachkommastellen (`"10.22"`) |
| `herkunft` | Vorgabe übernommen, vom Verein bestätigt, vom Verein festgelegt |
| `grundlage` | Beschluss oder Regelwerksfassung mit Fundstelle |
| `kommentar` | Begründung, Pflicht bei starker Rückwirkung |

Regeln in der Datenbank: `UNIQUE (schluessel, gueltig WITHOUT OVERLAPS)` (je Parameter an jedem Tag höchstens ein Wert, I2), Gültigkeit nicht leer und mit Anfang.
Regeln im Dienst `App\Vereinsparameter\Vereinsparameter`: Typ und Leitplanken (Regel 6), Grundlage (Regel 5), Begründung bei Rückwirkung über der Schwelle `aenderung.rueckwirkung_begruendung_ab_tagen` (3.8; nur wenn der Verein den Parameter schon einmal bestätigt oder festgelegt hat, der erste eigene Wert darf ohne Begründung rückwirkend gelten).

Rechte `fundus_app`: **schreiben**. Personenbezug: in Einzelfällen (Verweis auf Partner).

#### `parameter_aenderung` (Änderungsanträge für finanzielle Parameter)

Ein finanzieller Parameter (`parameter_definition.finanziell`) gilt erst, wenn eine zweite, andere Person den Antrag umsetzt, solange der Verein die Freigabe `freigabe.finanzielle_parameter` verlangt (Fachkonzept 5.12 Regel 8, I63). Ist sie abgeschaltet, gilt die Änderung sofort und steht hier als „umgesetzt, ohne Zweitfreigabe“ für die Nachkontrolle (I64). Nicht finanzielle Parameter brauchen keinen Antrag. Protokolliert.

| Spalte | Bedeutung |
|---|---|
| `id` | technischer Schlüssel |
| `schluessel` | Verweis auf `parameter_definition` |
| `ab` | erster Tag des neuen Werts |
| `wert` | jsonb, wie `parameter_wert.wert` |
| `grundlage`, `kommentar` | wie bei `parameter_wert`; werden beim Umsetzen übernommen |
| `folge` | `erhalten` oder `ersetzen`: was mit schon erfassten späteren Werten geschieht (5.3); leer, wenn es keine gab |
| `status` | beantragt, umgesetzt, abgelehnt, zurueckgezogen |
| `beantragt_von`, `beantragt_am` | wer wann beantragt hat |
| `entschieden_von`, `entschieden_am` | zweite Person, die umgesetzt oder abgelehnt hat |
| `ablehnungsgrund` | Pflicht bei Ablehnung |
| `ohne_zweitfreigabe` | Freigabe war abgeschaltet: sofort umgesetzt, für die Nachkontrolle |

Regeln in der Datenbank: CHECK `parameter_aenderung_vier_augen` (entscheidende Person nie die beantragende), CHECK `parameter_aenderung_entscheidung` (Status passt zu Entscheidung und Kennzeichen), Ablehnung nur mit Grund, eindeutiger Teilindex `parameter_aenderung_ein_offener` (je Parameter höchstens ein offener Antrag), Trigger `parameter_antrag_schuetzen` (Inhalt unveränderlich, Status ändert sich nur einmal von „beantragt“ aus, kein Löschen).
Dienst: `App\Vereinsparameter\Parameteraenderungen` (aendern, umsetzen, ablehnen, zurueckziehen).

Rechte `fundus_app`: **schreiben** (Löschen verhindert der Trigger). Personenbezug: Benutzerkonten der Beteiligten.

### Kassenbuch-Stammdaten (Fachkonzept 5.4.11, 10.5, 10.8, 10.9)

Muster **Anker + Zustand**: Der Anker trägt die Identität und was sich nie ändert, der Zustand alles mit „gilt ab“ als Zeitreihe. Für jede Zustandstabelle gilt: `gueltig` ist eine daterange `[ab, bis)` mit Anfang, je Anker an jedem Tag höchstens ein Zustand (`UNIQUE (<anker>_id, gueltig WITHOUT OVERLAPS)`) und **die Bezeichnung ist an jedem Tag eindeutig** (`UNIQUE (bezeichnung, gueltig WITHOUT OVERLAPS)`), weil die Kassenbuch-Vorlage Konten, Kategorien und Schlüssel als Text in Auswahllisten führt und das Einlesen jeden Text eindeutig zuordnen muss. Alle Tabellen sind protokolliert. Dienste: `App\Kassenbuch\{Geldkonten, Buchungskategorien, Aufteilungsschluessel, Geschaeftsjahre}` auf Grundlage von `App\Support\Gueltigkeit\AnkerMitZustand`.

#### `sphaere` (fester Katalog)

| Spalte | Bedeutung |
|---|---|
| `schluessel` | `ideell`, `vermoegensverwaltung`, `zweckbetrieb`, `wirtschaftlich`, `neutral`, `durchlaufend` (gleich dem Enum `App\Kassenbuch\Sphaere`) |
| `bezeichnung` | Text für Oberfläche und Vorlage, z. B. „Wirtschaftlicher Geschäftsbetrieb“ |
| `steuerlich` | `true` für die vier Sphären der AO; `false` für die technischen Kennzeichen neutral (Geldtransfer) und durchlaufend (fremdes Geld) |
| `reihenfolge` | Anzeigereihenfolge |

Gesetzlich vorgegeben, deshalb von der Migration eingespielt. Rechte `fundus_app`: **lesen**. Kein Personenbezug.

#### `geldkonto` und `geldkonto_zustand`

| Spalte | Bedeutung |
|---|---|
| `geldkonto.kontoart` | Girokonto, Tagesgeld, Kündigungsgeld, Barkasse, Zahlungsdienst, Verrechnungskonto; unveränderlich |
| `geldkonto.angelegt_am` | technischer Zeitpunkt |
| `bezeichnung` | z. B. „Girokonto“, je Tag eindeutig |
| `iban`, `bic`, `bank` | Bankverbindung des Vereins; IBAN ohne Leerzeichen, Großbuchstaben. Eine IBAN gehört an einem Tag zu höchstens einem Konto (`geldkonto_iban_eindeutig`), weil eingelesene Kontoauszüge ihr Konto über die IBAN finden |
| `kuendigungsfrist_tage` | z. B. 90 beim Kündigungsgeld |
| `auszugsformat` | Format der Kontoauszugsdateien; leer = Vorgabe aus den Vereinsparametern |

Rechte **schreiben**. Gepflegt im Reiter Kassenbuch › Geldkonten (Recht „Kassenbuch buchen“); IBAN, BIC und Bank ändern sich dort nur über `geldkonto_aenderung`. Kein Personenbezug (Konten des Vereins). Der Kontoverantwortliche (Verweis auf Partner) kommt mit dem Partnermodell.

#### `geldkonto_aenderung` (Änderung der Bankverbindung des Vereins)

IBAN, BIC und Bank eines Geldkontos gelten erst, wenn eine zweite, andere Person mit dem Recht „Bankverbindung des Vereins ändern“ den Antrag umsetzt, solange der Verein die Freigabe `freigabe.bankverbindung_verein` verlangt (Fachkonzept 4.2, 4.3, I63). Ist sie abgeschaltet, gilt die Änderung sofort und steht hier als „umgesetzt, ohne Zweitfreigabe“ für die Nachkontrolle (I64). Aufbau wie `parameter_aenderung`. Protokolliert.

| Spalte | Bedeutung |
|---|---|
| `id` | technischer Schlüssel |
| `geldkonto_id` | Verweis auf `geldkonto` |
| `ab` | erster Tag der neuen Bankverbindung |
| `iban`, `bic`, `bank` | neue Bankverbindung; leer = entfällt ab `ab` |
| `kommentar` | Anlass; wird beim Umsetzen ins Änderungsprotokoll übernommen |
| `status` | beantragt, umgesetzt, abgelehnt, zurueckgezogen |
| `beantragt_von`, `beantragt_am` | wer wann beantragt hat |
| `entschieden_von`, `entschieden_am` | zweite Person, die umgesetzt oder abgelehnt hat |
| `ablehnungsgrund` | Pflicht bei Ablehnung |
| `ohne_zweitfreigabe` | Freigabe war abgeschaltet: sofort umgesetzt, für die Nachkontrolle |

Regeln in der Datenbank: Format-CHECK der IBAN, CHECK `geldkonto_aenderung_vier_augen`, CHECK `geldkonto_aenderung_entscheidung`, CHECK `geldkonto_aenderung_ablehnung_begruendet`, eindeutiger Teilindex `geldkonto_aenderung_ein_offener` (je Konto höchstens ein offener Antrag), Trigger `geldkonto_antrag_schuetzen` (Inhalt unveränderlich, Status ändert sich nur einmal von „beantragt“ aus, kein Löschen). Rechte **schreiben**. Kein Personenbezug außer den Benutzerverweisen.
Dienst: `App\Kassenbuch\Bankverbindungen` (beantragen, umsetzen, ablehnen, zurueckziehen).

#### `aufteilungsschluessel` und `aufteilungsschluessel_zustand`

| Spalte | Bedeutung |
|---|---|
| `bezeichnung` | z. B. „Fest“ |
| `anteile` | jsonb, Sphäre → Prozent, z. B. `{"wirtschaftlich": 60, "ideell": 40}` |

Trigger `pruefe_anteile`: nur steuerliche Sphären, jeder Anteil über 0 mit höchstens zwei Nachkommastellen, Summe genau 100. Rechte **schreiben**.

#### `buchungskategorie` und `buchungskategorie_zustand`

| Spalte | Bedeutung |
|---|---|
| `bezeichnung` | z. B. „Zinserträge“ |
| `richtung` | Einnahme, Ausgabe, beides |
| `standard_sphaere` | vorgeschlagene Sphäre (Verweis auf `sphaere`) |
| `standard_aufteilungsschluessel_id` | stattdessen vorgeschlagener Schlüssel |

Bedingung `buchungskategorie_ein_vorschlag`: genau eines von Sphäre und Schlüssel. Der Vorschlag wird später als Momentaufnahme in die Buchungszeile übernommen und bleibt händisch änderbar (10.5). Rechte **schreiben**.

#### `geschaeftsjahr`

| Spalte | Bedeutung |
|---|---|
| `bezeichnung` | „2027“, bei abweichendem Geschäftsjahr „2027/28“ |
| `zeitraum` | daterange `[beginn, beginn + 1 Jahr)`; Beginn aus dem Vereinsparameter `verein.geschaeftsjahr_beginn` |
| `status` | offen, in Prüfung, abgeschlossen |

Bedingung: begrenzt, nicht leer, **keine Überschneidung** (`EXCLUDE USING gist (zeitraum WITH &&)`). Rechte **schreiben**.

Statusfolge (Trigger `geschaeftsjahr_status_pruefen`, Migrationen `2027_05_03_100000_jahresabschluss_massenloeschung` und `2027_05_09_120000_geschaeftsjahr_erst_nach_ende`): offen ⇄ in Prüfung → abgeschlossen. „In Prüfung“ und „abgeschlossen“ gibt es erst nach dem letzten Tag des Jahres. Abgeschlossen wird nur aus „in Prüfung“ und nur, wenn keine Buchung des Jahres mehr „erfasst“ ist; ein abgeschlossenes Jahr lässt sich weder ändern noch löschen. Buchungen und Umsätze in abgeschlossenen Jahren verhindert weiter I12. Dienst `App\Kassenbuch\Jahresabschluss`.

#### `geschaeftsjahr_aenderung` (Antrag auf Abschluss eines Geschäftsjahres, Fachkonzept 10.8, I63)

| Spalte | Bedeutung |
|---|---|
| `geschaeftsjahr_id` | welches Jahr (Index `geschaeftsjahr_aenderung_geschaeftsjahr`) |
| `begruendung` | Pflicht: Grundlage des Abschlusses, z. B. Kassenprüfung ohne Beanstandung |
| `beantragt_von`, `beantragt_am` | Antrag |
| `ohne_zweitfreigabe`, `in_einrichtung` | Freigabe `freigabe.jahresabschluss` war aus bzw. Einrichtung (E-38): sofort umgesetzt, Nachkontrolle (I64) |
| `entschieden_am`, `entscheidung`, `entschieden_von`, `ablehnungsgrund`, `ergebnis` | Abschluss-Spalten (E-37): `umgesetzt`, `abgelehnt`, `zurueckgezogen`; `ergebnis` z. B. „3 Buchungen festgeschrieben“ |

Bedingungen wie bei `rolle_recht_aenderung`: wer entscheidet, hat nicht beantragt (I63, außer ohne Zweitfreigabe); Ablehnung nur mit Grund; je Jahr höchstens ein offener Antrag (Index `geschaeftsjahr_aenderung_ein_offener`). Steht mit `ohne_zweitfreigabe` in der Sicht `nachkontrolle` (Art `jahresabschluss`). Rechte: **anfügen**, Abschluss-Spalten einmal setzbar. Protokolliert.

#### `eroeffnungssaldo`

Bestand je Geldkonto zu Beginn des **ersten** Geschäftsjahres in Fundus (`geschaeftsjahr_id`, `geldkonto_id`, `betrag` numeric(14,2), `nachweis`). Spätere Anfangsbestände werden abgeleitet, nicht erfasst. Der Dienst lehnt Salden in späteren Jahren und negative Barkassen (I48) ab. Rechte **schreiben**.

#### `belegnummernkreis`

| Spalte | Bedeutung |
|---|---|
| `geschaeftsjahr_id` | Schlüssel; ein Kreis je Geschäftsjahr |
| `format` | Muster, beim Anlegen des Jahres aus `kassenbuch.belegnummer_format` übernommen (Momentaufnahme) |
| `letzte_nummer` | zuletzt vergebene Nummer |

Lückenlos (I20): Die Nummer wird per `UPDATE … RETURNING` in der Transaktion des Belegs vergeben; scheitert sie, ist auch die Nummer nicht verbraucht. Trigger `belegnummer_nur_steigend`: `letzte_nummer` sinkt nie, das Format ist fest, sobald eine Nummer vergeben ist. Rechte: lesen, anfügen und nur die Spalten `letzte_nummer` und `format` ändern, nie löschen.

#### `kassenbuch_zuordnung` (Zuordnung alt → neu beim Einlesen)

| Spalte | Bedeutung |
|---|---|
| `art` | geldkonto, kategorie, sphaere, aufteilungsschluessel |
| `alter_wert` | der Text genau so, wie er in der eingelesenen Tabelle stand |
| `geldkonto_id`, `buchungskategorie_id`, `sphaere`, `aufteilungsschluessel_id` | das Ziel; genau eines, passend zur Art |
| `festgelegt_am` | Zeitpunkt |

Bedingungen: je Art und altem Wert eine Zuordnung; Ziel passt zur Art. Gespeichert wird die Anker-ID, damit eine spätere Umbenennung des Ziels die Zuordnung nicht zerstört. Dienst `App\Kassenbuch\Tabellenformat\Zuordnungen`. Protokolliert. Rechte **schreiben**. Kein Personenbezug.

### Kontoumsatz und Buchung (Fachkonzept 5.4.11, 10.3–10.5, 10.8)

Migration `2026_11_17_170000_create_kontoumsatz_buchung`. Kontoumsatz = Sicht der Bank, Buchung = Sicht des Vereins, Buchungszeile = Verteilung auf Kategorie und Sphäre. Dienste `App\Kassenbuch\Kontoumsaetze` und `App\Kassenbuch\Buchungen`; Beträge als Dezimaltext oder Cent (`App\Kassenbuch\Betrag`), nie als Gleitkommazahl. Belege und Festschreiben siehe unten; Storno: Migration `2026_11_18_150000_create_storno`.

#### `kontoumsatz`

| Spalte | Bedeutung |
|---|---|
| `geldkonto_id` | Geldkonto |
| `buchungstag`, `wertstellung` | Tag laut Bank; Wertstellung optional |
| `betrag` | numeric(14,2) mit Vorzeichen (+ Zugang, − Abgang), nie 0 |
| `gegenpartei_name`, `gegenpartei_iban_verschluesselt`, `gegenpartei_iban_suchwert`, `verwendungszweck`, `bankreferenz` | **Momentaufnahme** wie auf dem Auszug (G6); die IBAN verschlüsselt mit Suchwert (E-08, siehe „Verschlüsselte IBAN“), beide leer oder beide gesetzt (`CHECK`); Personenbezug, siehe VVT |
| `herkunft` | `Import` (Kontoauszugsdatei) oder `manuell` |
| `kontoauszug_id`, `importschluessel` | nur bei `Import`: der eingelesene Auszug und der Schlüssel, an dem Fundus den Umsatz wiedererkennt (`ref:<Bankreferenz>` oder `inhalt:<SHA-256 aus Tag, Betrag, IBAN, Zweck, EndToEndId>#<n>`); `kontoumsatz_import_mit_auszug`: beide gesetzt genau bei Herkunft Import; `kontoumsatz_einmal_eingelesen`: `UNIQUE (geldkonto_id, importschluessel)` |
| `ende_zu_ende_referenz`, `rueckgabegrund` | aus dem Auszug: EndToEndId der einzelnen Zahlung und bei einer Rückgabe der Grund der Bank (`RtrInf/Rsn/Cd`, vier Zeichen, `CHECK`). Daran erkennt Fundus Rücklastschriften der eigenen Lastschriften (`FUNDUS-L{Lauf}-P{Position}`, 8.4). Migration `2026_11_19_210000_kontoumsatz_ruecklastschrift` |
| `bankgebuehr` | Entgelt der Bank am Posten (`Chrgs`), falls ausgewiesen, größer null (`CHECK`); Vorschlag für die Weiterbelastung (8.4). Migration `2027_03_29_190000_kontoumsatz_bankgebuehr` |
| `angelegt_am` | Zeitpunkt der Erfassung |

Trigger `kontoumsatz_pruefen`: Für den Buchungstag gibt es ein Geschäftsjahr, und es ist nicht abgeschlossen (I12). Eingelesene Umsätze ändern sich nie; von Hand erfasste dürfen geändert oder gelöscht werden, solange sie in keiner Buchung stecken (E-30, Korrektur mit Begründung). Die Herkunft ändert sich nie. Aufgeschobener Trigger `barkasse_nie_negativ` (I48). Protokolliert. Rechte **schreiben** (begrenzt durch die Trigger).

#### `kontoauszug`

Migration `2026_11_18_160000_create_kontoauszug`, Dienst `App\Kassenbuch\Kontoauszuege`, Leser `App\Kassenbuch\Kontoauszug\Camt053` (Fachkonzept 10.7). Ein eingelesener Kontoauszug (camt.053, ein `Stmt`-Block; oder ein Umsatzbericht camt.052, ein `Rpt`-Block, seit 20.11.2026).

| Spalte | Bedeutung |
|---|---|
| `geldkonto_id` | Geldkonto, gefunden über die IBAN im Auszug |
| `art` | `camt` = eingelesene Bankdatei mit Umsätzen (Vorgabe), `pdf` = Auszug der Bank als Nachweis, ohne eigene Umsätze (Migration `2027_05_12_100000_kontoauszug_pdf`) |
| `dokument_id` | die XML-Datei bzw. PDF im DMS (Dokumentklasse `kontoauszug`) |
| `kennung`, `auszugsnummer` | Auszugs-ID der Bank (`Stmt/Id`) und laufende Nummer (`ElctrncSeqNb`, bei `pdf` die Zahl vom Auszug ohne führende Null) |
| `auszugsjahr` | nur bei `pdf`: Jahr zur Nummer, wie es auf dem Auszug steht |
| `von`, `bis` | Zeitraum laut Auszug; `kontoauszug_zeitraum`: `von <= bis` |
| `anfangssaldo`, `endsaldo` | Salden laut Bank (`PRCD`/`OPBD`, `CLBD`), numeric(14,2) |
| `eingelesen_am` | Zeitpunkt des Einlesens; wer, steht im Änderungsprotokoll |

Bei `pdf` verlangt `kontoauszug_pdf_vollstaendig` Nummer, Jahr und Endsaldo. Eindeutige Teilindizes: `kontoauszug_pdf_nummer` (Konto, Jahr, Nummer) und `kontoauszug_pdf_dokument` (je PDF ein Auszug). Dienst `App\Kassenbuch\PdfKontoauszuege`, Leser `App\Kassenbuch\Kontoauszug\PdfAuszugleser` (pdftotext). Die Umsätze zu einer PDF verweisen nicht auf sie, sondern ergeben sich aus Konto und Zeitraum (`Kontoauszugansicht`); so gehören auch später eingelesene dazu.

Unveränderlich. Protokolliert. Rechte **anfügen**.

#### `buchung`

| Spalte | Bedeutung |
|---|---|
| `geschaeftsjahr_id` | Geschäftsjahr, in dem `buchungsdatum` liegt (Trigger prüft) |
| `buchungsdatum` | fachliches Datum |
| `buchungsart` | `Einnahme/Ausgabe`, `Geldtransfer`, `Verrechnung`, `Storno` |
| `storno_von` | nur beim Storno: die Buchung, die es aufhebt; `UNIQUE` (höchstens ein Storno je Buchung), `buchung_storno_verweis`: gesetzt genau bei Buchungsart Storno |
| `buchungstext` | Pflicht |
| `status` | `erfasst` oder `festgeschrieben` |
| `festgeschrieben_von`, `festgeschrieben_am` | wer und wann festgeschrieben hat (10.8); `festgeschrieben_am` genau dann gesetzt, wenn der Status `festgeschrieben` ist |
| `vorjahreskorrektur_von` | Buchung aus einem früheren Geschäftsjahr, die hiermit berichtigt wird (10.8) |
| `nacherfasst_belegnummer` | nur bei der Nacherfassung 2027 (E-19): Belegnummer aus der Excel-Tabelle; je Geschäftsjahr höchstens einmal (`buchung_einmal_nacherfasst`), ändert sich nie (Trigger `buchung_nacherfassung_fest`). Migration `2026_11_18_180000_buchung_nacherfassung`, Dienst `App\Kassenbuch\Nacherfassung` |
| `beschreibung` | „Informationen zur Buchung“, freier Text (nicht leer, `CHECK`). Eine Notiz, kein Buchungsinhalt: auch an festgeschriebenen und stornierten Buchungen und im abgeschlossenen Jahr änderbar (Fachkonzept 10.7). Migration `2027_03_09_100000_buchung_beschreibung`, Dienst `Buchungen::beschreiben` |
| `angelegt_am` | Zeitpunkt der Erfassung; wer, steht im Änderungsprotokoll |

Trigger `buchung_schuetzen`: Ein Update, das nur `beschreibung` ändert, geht immer durch (Vergleich `to_jsonb(NEW) - 'beschreibung' = to_jsonb(OLD) - 'beschreibung'`, erfasst auch spätere Spalten). Sonst: Datum im Geschäftsjahr, Jahr nicht abgeschlossen (I12), festgeschrieben = unveränderlich (I19), Vorjahreskorrektur nur auf ein früheres Jahr. Trigger `buchung_belegpflicht`: festgeschrieben wird nur mit mindestens einem gültigen Beleg (I18, siehe Belege). Protokolliert. Rechte **schreiben**.

**Storno (10.8):** `pruefe_buchung` verlangt für ein Storno beim COMMIT: es ist festgeschrieben, hat keine Kontoumsätze, liegt nicht vor der Buchung, die es aufhebt, diese ist festgeschrieben und selbst kein Storno, und seine Zeilen sind genau deren Zeilen mit umgekehrtem Vorzeichen (gleiche Kategorie und Sphäre). Die Belege der stornierten Buchung werden mit dem Storno verknüpft.

#### `buchung_kontoumsatz`

Welche Umsätze eine Buchung erklärt (`buchung_id`, `kontoumsatz_id`). Ein Umsatz steckt in höchstens einer **nicht stornierten** Buchung (I16, Trigger `kontoumsatz_einmal_gebucht`, sperrt den Umsatz mit `FOR UPDATE`). Die stornierte Buchung behält ihre Zeile hier, damit nachvollziehbar bleibt, was gebucht war. Die Sicht `buchung_kontoumsatz_gueltig` liefert nur die Zuordnungen nicht stornierter Buchungen (Recht: lesen); Umsätze ohne gültige Zuordnung bilden die Klärungsliste. Trigger `buchungsteil_schuetzen` (I19). Protokolliert (Schlüssel `kontoumsatz_id`). Rechte **schreiben**.

#### `buchung_zeile`

| Spalte | Bedeutung |
|---|---|
| `buchung_id` | Buchung |
| `betrag` | numeric(14,2) mit Vorzeichen, nie 0 |
| `buchungskategorie_id` | Kategorie; muss am Buchungsdatum gelten |
| `sphaere` | **Momentaufnahme** der gewählten Sphäre; nie `neutral` (I17) |
| `aufteilungsschluessel_id` | nur zur Information: aus welchem Schlüssel die Aufteilung kam |
| `partner_id` | Bezug auf einen Partner (optional) |
| `text` | optional |

Bis zum Festschreiben frei änderbar (10.5), danach sperrt `buchungsteil_schuetzen` (I19). Protokolliert. Rechte **schreiben**. Index `buchung_zeile (buchung_id)` (Migration `2027_01_18_100000_indizes_nach_messung`): Kassenbuch, Storno, Festschreiben und Buchungsauskunft lesen die Zeilen je Buchung (Messung siehe Abschnitt Indizes).

**Form je Buchungsart** (aufgeschobener Trigger `buchung_summen_pruefen` → `pruefe_buchung`, beim COMMIT):

| Buchungsart | Kontoumsätze | Zeilen | Summe |
|---|---|---|---|
| Einnahme/Ausgabe | mindestens 1 | mindestens 1 | Zeilen = Umsätze (I15) |
| Geldtransfer | mindestens 2 | keine (I17) | Umsätze = 0 |
| Verrechnung | keine | mindestens 2 | Zeilen = 0 |

Außerdem liegen alle Umsätze im Geschäftsjahr der Buchung (über den Jahreswechsel läuft Geld über das Verrechnungskonto „Geld unterwegs“, 10.5). Die Dienste lösen die aufgeschobenen Prüfungen am Ende ihrer Transaktion sofort aus (`Kassenbuchregeln::jetztPruefen`), damit ein Fehler zum Vorgang gehört.

### Anmeldung, Rollen und Rechte (Fachkonzept 4.1–4.3, 17.5)

Migration `2026_11_17_130000_create_anmeldung_und_rollen`. Dienste in `app/Zugang/`.

#### `users` (Ergänzungen)

| Spalte | Bedeutung |
|---|---|
| `app_authentication_secret` | Geheimnis für den App-Code (TOTP), verschlüsselt mit `APP_KEY` |
| `app_authentication_recovery_codes` | Wiederherstellungscodes, einzeln gehasht und als Liste verschlüsselt |
| `gesperrt_ab` | ab diesem Zeitpunkt keine Anmeldung mehr, auch laufende Sitzungen enden |
| `zusammenfassung_takt` | eigene Wahl für die Zusammenfassung „Zu erledigen“ per E-Mail: `aus`, `werktags`, `taeglich`, `woechentlich` (CHECK `users_zusammenfassung_takt`); leer = Vorgabe der Rollen. Migration `2027_03_10_120000_zusammenfassung` |

Eindeutiger Index auf `lower(email)`. Ab jetzt **protokolliert**, aber mit geschützten Spalten: `password`, `remember_token` und die beiden Zwei-Faktor-Spalten stehen im Protokoll nur als „(geschützt)“ oder „(geändert)“.

#### `rolle` (fester Katalog)

| Spalte | Bedeutung |
|---|---|
| `schluessel` | z. B. `kasse`, `kassenpruefung`; im Code `App\Zugang\Rolle` |
| `bezeichnung`, `beschreibung` | für die Oberfläche |
| `fachdaten` | false bei Administrator und Betreiber: nie Rechte auf Fachdaten |
| `nur_lesend` | Prüfrollen (Kassenprüfung, Betriebsprüfung, Steuerberatung): nie schreibende Rechte |
| `mit_bezugszeitraum` | die Zuweisung nennt den geprüften Zeitraum |
| `reihenfolge` | Anzeige |
| `eigene` | vom Verein angelegte Rolle (Fachkonzept 4.3, z. B. „Festausschuss“); Schlüssel beginnt mit `eigen_` |

Zwölf Rollen: Vorsitz, Stellvertretender Vorsitz, Vorstandsmitglied, Kasse, Schriftführung, Mitgliederverwaltung, Kassenprüfung, Datenschutz, Betriebsprüfung, Steuerberatung, Administrator, Betreiber. Mitglied, Spender, Antragsteller und Helfer sind keine vergebenen Rollen (E-26). Dazu kommen eigene Rollen des Vereins (`App\Zugang\Rechtematrix::rolleAnlegen`). Rechte: **lesen**, dazu `INSERT` und `UPDATE (bezeichnung, beschreibung)`; der Trigger `eigene_rollen` lässt die Anwendung nur eigene Rollen anlegen und ändern. CHECK `rolle_eigene_ohne_bezugszeitraum`: eigene Rollen haben keinen Prüfungszeitraum. Protokolliert.

#### `recht` (fester Katalog)

| Spalte | Bedeutung |
|---|---|
| `schluessel` | z. B. `kassenbuch_buchen`; im Code `App\Zugang\Recht`, zugleich Name des Laravel-Gates |
| `bezeichnung`, `bereich`, `kapitel` | für die Oberfläche und die Fundstelle im Fachkonzept |
| `art` | `lesen` oder `schreiben` |
| `fachdaten` | berührt Daten von Mitgliedern, Geld, Anträgen; nur `vereinsparameter_aendern` und `benutzer_verwalten` nicht |

25 Rechte nach der Rechtematrix 4.3, dazu später angefügt: `dokumente_bearbeiten` (Migration `create_dokumente`) und `eigenbeleg_bestaetigen` (Migration `2026_11_18_130000_recht_eigenbeleg_bestaetigen`, Vorgabe Vorsitz, Stellvertretung, Vorstand, Kasse). Neue Rechte stehen im Enum `App\Zugang\Recht` hinten, in der Reihenfolge von `reihenfolge`. Rechte: **lesen**. Protokolliert.

#### `rolle_recht` (Rechtematrix mit „gilt ab“)

| Spalte | Bedeutung |
|---|---|
| `id` | technischer Schlüssel für die Zeitreihe (seit `2027_04_14_100000_rechtematrix_aendern`) |
| `rolle`, `recht` | Fremdschlüssel |
| `gueltig` | Zeitraum; die Vorgabe gilt ohne Anfang (von der Einrichtung an) |

Bedingungen: je Rolle und Recht an jedem Tag höchstens eine Zeile (`PRIMARY KEY … WITHOUT OVERLAPS`). Trigger `pruefe_rollenrecht`: Prüfrollen nur lesende Rechte, Rollen ohne Fachdaten keine Fachdaten-Rechte. Vorgabe nach 4.3; „Über Anträge abstimmen“ hat nur, wer Vorstand ist (Kasse und Schriftführung bekommen dafür zusätzlich die Rolle Vorstandsmitglied). Rechte: **schreiben**, geschrieben nur über `App\Zugang\Rechtematrix` nach einem umgesetzten Antrag in `rolle_recht_aenderung`. Protokolliert.

#### `rolle_recht_aenderung` (Antrag auf geänderte Rechte einer Rolle)

| Spalte | Bedeutung |
|---|---|
| `rolle`, `ab` | welche Rolle ab welchem Tag |
| `erteilen`, `entziehen` | Schlüssel der Rechte, die dazukommen bzw. wegfallen (`text[]`) |
| `begruendung` | Pflicht, z. B. Vorstandsbeschluss |
| `beantragt_von`, `beantragt_am` | Antrag |
| `ohne_zweitfreigabe`, `in_einrichtung` | Freigabe „Rollenvergabe“ war aus bzw. Einrichtung (E-38): sofort umgesetzt, Nachkontrolle (I64) |
| `entschieden_am`, `entscheidung`, `entschieden_von`, `ablehnungsgrund` | Abschluss-Spalten (E-37): `umgesetzt`, `abgelehnt`, `zurueckgezogen` |

Bedingungen: mindestens ein Recht, keines zugleich dazu und weg; wer entscheidet, hat nicht beantragt (I63); Ablehnung nur mit Grund; je Rolle höchstens ein offener Antrag (Index `rolle_recht_aenderung_ein_offener`). Trigger `i65`: Wer Rechte einer eigenen Rolle erweitert, setzt nicht ohne zweite Person um (außer in der Einrichtung). Steht mit `ohne_zweitfreigabe` in der Sicht `nachkontrolle` (Art `rechtematrix`). Rechte: **anfügen**, Abschluss-Spalten einmal setzbar. Protokolliert.

#### `rolle_zuweisung`

| Spalte | Bedeutung |
|---|---|
| `user_id`, `rolle` | wer welche Rolle |
| `gueltig` | `[ab, bis)`, Anfang Pflicht, Ende offen = bis auf Weiteres |
| `bezugszeitraum` | `[von, bis)` geprüfter Zeitraum; Pflicht genau bei Rollen mit `mit_bezugszeitraum` |
| `status` | `beantragt`, `aktiv`, `abgelehnt`, `zurueckgezogen`; nur `aktiv` gibt Rechte |
| `beantragt_von`, `beantragt_am`, `begruendung` | Antrag |
| `entschieden_von`, `entschieden_am` | Freigabe oder Ablehnung |
| `ohne_zweitfreigabe` | Freigabe war abgeschaltet: sofort aktiv, Nachkontrolle (I64) |
| `ersteinrichtung` | Administrator und Vorsitz bei der Installation (I65) |

Bedingungen (Datenbank):
- `rolle_zuweisung_vier_augen`: wer entscheidet, ist weder Antragsteller noch Begünstigter (I63, I65).
- `rolle_zuweisung_aktiv_nur_mit_freigabe`: aktiv nur mit Freigabe, mit abgeschalteter Freigabe für andere oder als Ersteinrichtung.
- `rolle_zuweisung_ersteinrichtung`: nur Administrator oder Vorsitz, ohne Antragsteller; Trigger: je Rolle einmal, zwei verschiedene Personen, nur solange es sonst keine Zuweisung gibt.
- `rolle_zuweisung_keine_ueberschneidung`: dieselbe Rolle hat eine Person an jedem Tag höchstens einmal aktiv.
- Trigger `pruefe_rollenzuweisung`: Prüfungszeitraum passend zur Rolle; I62 (Kasse und Kassenprüfung desselben Zeitraums schließen sich aus, in beiden Richtungen); ein Antrag ändert sich nicht, eine aktive Zuweisung kann nur früher enden, eine abgeschlossene gar nicht.

Rechte: **anfügen** und nur die Spalten `gueltig`, `status`, `entschieden_von`, `entschieden_am` ändern; nie löschen. Protokolliert.

#### `anmeldeprotokoll`

| Spalte | Bedeutung |
|---|---|
| `zeitpunkt` | von der Datenbank gesetzt |
| `ereignis` | `anmeldung`, `fehlversuch`, `zweiter_faktor_falsch`, `gesperrt`, `abmeldung`, `zeitablauf`, `kennwort_zurueckgesetzt` |
| `user_id` | bekanntes Konto, sonst leer |
| `email` | eingegebene Adresse, nur bei Fehlversuch und Sperre |
| `ip`, `user_agent` | Herkunft |

Nicht im Änderungsprotokoll (eigene, kürzere Löschfrist, VVT V-01). Rechte: **anfügen**. Personenbezug: ja.

### Partner: Personen und Organisationen (Fachkonzept 5.4.1)

Migration `2026_11_17_140000_create_partner`. Dienste in `app/Partner/` (`Partnerverwaltung` schreibt, `Partnerauskunft` liest).

Aufbau nach G1 und G2: ein **Anker** `partner` mit der Identität und daneben **Merkmalsgruppen**, jede eine eigene Zeitreihe. Ändert sich der Name, entsteht kein neuer Partner und keine Kopie aller Felder, sondern nur ein neuer Zustand in `personenname`. Alles, was später auf eine Person verweist (Mitgliedschaft, Zahlung, Antrag), zeigt auf `partner.id`.

Gemeinsam für alle Zustandstabellen: `gueltig` als `[ab, bis)` mit Anfang, Überschneidungen je Reihe verbietet `UNIQUE (…, gueltig WITHOUT OVERLAPS)` (I2). Geändert wird nur mit den drei Grundoperationen aus 5.3: fortschreiben (ab Datum), korrigieren (Kommentar Pflicht), beenden (nicht für Pflichtgruppen, I1).

#### Name zum Stichtag (Migration `2027_04_26_100000_partner_stichtagsfunktionen`, E-53)

Den Namen eines Partners schrieb jede Abfrage selbst aus `personenname` und `organisationsname` zusammen, an rund 110 Stellen in drei Spielarten. Die Spielart „nur `personenname`“ vergaß Familien und Organisationen (E-39), etwa bei den Mitgliedsjubiläen. Jetzt gibt es dafür eine SQL-Funktion in der Form, die vorher `Partner::zumStichtag` ausschrieb; die Anwendung darf sie nur ausführen (`EXECUTE`):

| Funktion | Ergebnis |
|---|---|
| `partner_name_am(p_partner_id, p_stichtag)` | eine Zeile mit `anzeigename` („Titel Vorname Nachname Namenszusatz“ bzw. bei Organisation und Familie „Name Namenszusatz“) und `sortiername` („Nachname, Vorname“ bzw. „Name“) am Tag; vor der Erfassung des Partners leer |

Aufruf für viele Zeilen: `left join lateral partner_name_am(p.id, ?::date) pn on true` (so in `Partner::zumStichtag`), für einen Wert `(select pn.anzeigename from partner_name_am(x.partner_id, current_date) pn)`. Bewusst eine Tabellenfunktion: Eine skalare SQL-Funktion mit Unterabfragen setzt PostgreSQL nie in die Abfrage ein, eine Tabellenfunktion schon. Gemessen am 2.12.2026 mit 1.000 Partnern: per lateral join 5 ms wie der ausgeschriebene Join, als skalare Funktion 22 ms (`StichtagsfunktionenTest` prüft, dass im Plan kein „Function Scan“ steht).

Neue Abfragen nehmen diese Funktion statt eines eigenen Joins. Umgestellt sind `Partner::zumStichtag` und die Stellen, die nur `personenname` lasen oder den jüngsten Namen suchten; die übrigen Joins mit Stichtag folgen, wenn eine Datei ohnehin angefasst wird.

#### `partner`

| Spalte | Bedeutung |
|---|---|
| `id` | technischer Schlüssel, Ziel aller Verweise |
| `partnernummer` | fachliche Nummer zum Nennen und Drucken, aus der Sequenz `partnernummer_seq`, eindeutig, nie wiederverwendet (I14) |
| `typ` | `person`, `organisation` oder `familie`, unveränderlich (Familie: Ehepaar oder Familie mit freiem Namen; Migration `2026_12_31_110000_partnerart_familie`) |
| `angelegt_am` | Zeitpunkt des Anlegens |

Rechte: **anfügen** (der Anker ändert sich nie). Protokolliert. Personenbezug: ja (über die Merkmalsgruppen).

#### `personenname` (nur Personen, Pflichtgruppe)

| Spalte | Bedeutung |
|---|---|
| `partner_id`, `gueltig` | Reihe je Partner |
| `anrede` | `Frau`, `Herr`, `Person` (bewusst neutral: keine Anrede im Anschriftfeld, Briefanrede „Guten Tag Vorname Nachname“; Migration `2027_01_09_100000_anrede_person`) oder leer (keine) |
| `titel`, `namenszusatz` | z. B. „Dr.“, „von“ |
| `vorname`, `nachname` | Pflicht, nicht leer |
| `briefanrede` | nur, wenn sie von der Standardanrede abweicht („Liebe Familie Weber“) |

#### `personendaten` (nur Personen)

`geburtsdatum`, `sterbedatum` (nicht vor dem Geburtsdatum). Das Sterbedatum beendet den Partner nicht; es sperrt später Nachrichten und Lastschriften (I11).

#### `organisationsname` (Organisationen und Familien, Pflichtgruppe)

`name` (Pflicht), `namenszusatz`, `rechtsform`, `registernummer`, `briefanrede` (nur, wenn sie von der Regel abweicht). Eine **Familie** führt ihren frei geschriebenen Namen („Anna u. Ben Muster“) hier, ohne Rechtsform und Registernummer, ohne Geschlecht und Geburtsdatum (kein neuer Tabellensatz, E-37). Briefanrede: leer bei Organisationen „Sehr geehrte Damen und Herren“, bei Familien „Sehr geehrte Familie <letztes Wort des Namens>“; im Anschriftfeld steht „Familie “ vor dem Namen. Eine Familie ist ein Mitglied mit einer Stimme; Mindestalter und Geburtsdatum-Prüfungen gelten nur für Personen. Die Mitgliedsart „für Personen“ gilt auch für Familien.

Trigger `pruefe_partnertyp` (Argumente je Trigger): Personenname und Personendaten nur an Partnern vom Typ `person`, Organisationsname nur an `organisation` oder `familie`. Freie Merkmale mit `gilt_fuer = beide` gelten für alle drei Typen.

#### `anschrift` und `anschrift_zustand`

| Spalte | Bedeutung |
|---|---|
| `anschrift.partner_id`, `anschrift.art` | Anker: wessen Anschrift und welche Art (`wohnanschrift`, `postanschrift`, `rechnungsanschrift`), unveränderlich |
| `c_o`, `strasse`, `hausnummer`, `adresszusatz` | Straße und Nummer getrennt (Import 6.5, Brief nach DIN 5008); Mannheimer Quadrate („Q 7“) sind eine Straße |
| `plz`, `ort` | Ort Pflicht; in Deutschland fünfstellige PLZ (Bedingung `anschrift_plz_deutschland`) |
| `land` | ISO-3166-Kennung, Vorgabe `DE` |

Je Partner und Art gilt an einem Tag höchstens eine Anschrift; das prüft `Partnerverwaltung` beim Hinzufügen. Ein Umzug ist eine Fortschreibung derselben Anschrift. Rechte: Anker **anfügen**, Zustand **schreiben**. Protokolliert.

#### `email_adresse` und `email_adresse_zustand`

Anker je Adresse, Zustand: `adresse` (einfache Formprüfung, ein @, kein Leerzeichen), `bestaetigt_am`, `unzustellbar_seit`. Mehrere Adressen je Partner möglich. Rechte wie Anschrift. Protokolliert.

#### `telefonnummer` und `telefonnummer_zustand`

Anker je Nummer, Zustand: `nummer` (Ziffern, Leerzeichen, `+ / ( ) -`), `art` (`mobil`, `fest` oder leer). Rechte wie Anschrift. Protokolliert.

Noch nicht gebaut (folgen mit eigenen Schritten): Partnerbeziehungen, Kommunikationsvorgaben, Einwilligungen, freie Merkmale, Gruppen, Zusammenführung.

### Mitgliedschaft (Fachkonzept 5.4.2, 6.1–6.3)

Migration `2026_11_17_160000_create_mitgliedschaft`. Dienste in `app/Mitglieder/` (`Mitgliederverwaltung` schreibt, `Mitgliederauskunft` liest, `Mitgliedsarten` pflegt den Katalog, `Kuendigungsrechner` schlägt das Austrittsdatum vor). Die Liste liest über das Modell `App\Models\Mitgliedschaft::zumStichtag()`, das nur liest.

Die Mitgliedschaft ist ein **eigener Anker** am Partner, kein Merkmal des Partners: Sie hat einen eigenen Lebenszyklus, und Beiträge, Mandate und das Mitgliedskonto hängen später an ihr. Wer austritt und wieder eintritt, bekommt eine **zweite** Mitgliedschaft (neue Nummer); die alte bleibt mit ihrer Geschichte unverändert.

#### Stichtagsfunktionen (Migration `2027_04_19_110000_mitgliedschaft_stichtagsfunktionen`, E-53)

Dieselben Fragen an die Mitgliedschaft standen vorher als gleichartige Joins in vielen Dateien. Jetzt beantworten sie vier SQL-Funktionen, die Anwendung darf sie nur ausführen (`EXECUTE`, E-23):

| Funktion | Ergebnis |
|---|---|
| `ist_mitglied(p_partner_id, p_stichtag)` | `boolean`: Der Partner hat am Tag eine Mitgliedschaft mit Status „aktiv“ oder „ruhend“. |
| `mitgliedschaft_am(p_stichtag)` | Tabelle mit `mitgliedschaft_id`, `partner_id`, `mitgliedsnummer`, `status`, `beendigungsgrund`, `mitgliedsart_id` (leer, wenn am Tag keine Art gilt) und `mitglied` (Status „aktiv“ oder „ruhend“, seit Migration `2027_04_26_160000_mitgliedschaft_am_mitglied`) je Mitgliedschaft, die am Tag einen Status hat. Mitglieder zählt man mit `where mitglied`; wer nur „aktiv“ zählt (Stimmrecht), filtert selbst (`where status = 'aktiv'`). |
| `mitgliedschaft_eintritt(p_mitgliedschaft_id)` | erster Tag mit Status „aktiv“, sonst leer |
| `mitgliedschaft_austritt(p_mitgliedschaft_id)` | erster Tag mit Status „beendet“, sonst leer; der Tag davor ist der letzte als Mitglied (halboffen, E-01) |

Alle sind `LANGUAGE sql STABLE` ohne eigenes `search_path` und nennen die Tabellen mit Schema (`fundus.…`). So bettet PostgreSQL sie in die aufrufende Abfrage ein: Filter und Indizes wirken wie beim ausgeschriebenen Join (geprüft in `StichtagsfunktionenTest`). Sie laufen mit den Rechten des Aufrufers (`SECURITY INVOKER`) und lesen also nichts, was die Anwendung nicht ohnehin lesen darf. Materialized Views sind dafür bewusst nicht gewählt (E-53).

#### `mitgliedsart` und `mitgliedsart_zustand`

Katalog des Vereins, jede Angabe mit „gilt ab“: `bezeichnung` (an jedem Tag eindeutig), `stimmberechtigt`, `beitragspflichtig`, `erlaubt_fuer` (`person`, `organisation`, `beide`; z. B. Ehrenmitglied nur für Personen), `nachweis_erforderlich` (für ermäßigte Arten, Nachweis folgt), `im_antrag_waehlbar` (steht im öffentlichen Mitgliedsantrag und auf dem Papiervordruck zur Wahl; Migration `2027_05_09_100000_mitgliedsart_im_antrag_waehlbar`, dort für Arten mit „Ehrenmitglied“ im Namen ausgeschaltet). Rechte **schreiben**. Protokolliert.

#### `beitragsart` und `beitragsart_zustand`

Katalog der Beitragsarten mit „gilt ab“ (Fachkonzept 5.4.3, 7.2). Migration `2026_11_18_210000_create_beitragssaetze`, Dienst `App\Beitraege\Beitragsarten`.

| Spalte | Bedeutung |
|---|---|
| `bezeichnung` | z. B. „Mitgliedsbeitrag“, je Tag eindeutig |
| `kategorie` | regelmaessig, einmalig (Aufnahmegebühr), umlage |
| `buchungskategorie_id` | Vorschlag für die Buchung von Beitragseingängen (optional) |

Rechte **schreiben**. Protokolliert. Kein Personenbezug.

#### `beitragssatz` (Regelliste)

Je Beitragsart und Mitgliedsart der Fest- bzw. Mindestbetrag **je Jahr** ab einem Datum (5.4.3, 7.2). Zeitreihe je (`beitragsart_id`, `mitgliedsart_id`), `UNIQUE … WITHOUT OVERLAPS`. Ein später schon festgelegter Satz bleibt beim Ändern des heutigen erhalten.

| Spalte | Bedeutung |
|---|---|
| `mindestbetrag` | Betrag je Jahr, nicht negativ |
| `vorschlagsbetrag` | im Aufnahmeformular vorbelegt, nicht unter dem Mindestbetrag (optional) |
| `grundlage` | Pflicht: Beitragsordnung bzw. MV-Beschluss (5.12 Regel 5) |
| `kommentar` | Anlass |

Rechte **schreiben** (nur über `App\Beitraege\Beitragssaetze`). Protokolliert. Kein Personenbezug.

#### `beitragssatz_aenderung`

Ein Beitragssatz ist ein finanzieller Wert (5.12 Regel 8): Er gilt erst, wenn eine zweite Person mit dem Recht „Vereinsparameter ändern“ den Antrag umsetzt, solange die Freigabe `freigabe.finanzielle_parameter` eingeschaltet ist; sonst sofort, gekennzeichnet „ohne Zweitfreigabe“ (I64). Spalten und Regeln wie `parameter_aenderung` (`beitragssatz_aenderung_vier_augen`, `_entscheidung`, `_ablehnung_begruendet`, Teilindex `beitragssatz_aenderung_ein_offener`, Trigger `beitragssatz_antrag_schuetzen`), dazu `beitragsart_id`, `mitgliedsart_id`, `mindestbetrag`, `vorschlagsbetrag`. Rechte **schreiben**. Protokolliert.

#### `beitragsvereinbarung` und `beitragsvereinbarung_zustand`

Was dieses Mitglied je Beitragsart zahlt, mit „gilt ab“ (Fachkonzept 5.4.3, 7.1 bis 7.3). Migration `2026_11_19_100000_create_beitragsvereinbarung`, Dienst `App\Beitraege\Beitragsvereinbarungen`.

Anker `beitragsvereinbarung`: `mitgliedschaft_id`, `beitragsart_id`, je Paar genau eine Vereinbarung (`beitragsvereinbarung_einmal_je_art`; der Index dient zugleich dem Fremdschlüssel auf die Mitgliedschaft). Rechte **anfügen**.

| Spalte (Zustand) | Bedeutung |
|---|---|
| `jahresbetrag` | vom Mitglied gewählter Betrag je Jahr (freies Beitragsmodell); leer = laut Beitragssatz (festes Modell), folgt dann jeder Änderung des Satzes |
| `rhythmus` | `jaehrlich`, `halbjaehrlich`, `vierteljaehrlich`, `monatlich`; erlaubt sind die laut Vereinsparameter `beitrag.rhythmen` |
| `zahlweise` | `lastschrift`, `ueberweisung`, `bar` |
| `befreiungsgrund` | gesetzt = beitragsfrei (Ehrenmitglied, Härtefall); dann sind Betrag, Rhythmus und Zahlweise leer |
| `sepa_mandat_id` | Mandat, über das per Lastschrift gezahlt wird (Migration `2026_11_19_130000_beitragsvereinbarung_mandat`); nur bei Zahlweise Lastschrift (`beitragsvereinbarung_mandat_nur_bei_lastschrift`), darf fehlen (Klärungsfall im Beitragslauf) |

`beitragsvereinbarung_zahlend_oder_befreit` sichert: entweder Rhythmus und Zahlweise oder nur der Befreiungsgrund. Mindestbeitrag, erlaubter Rhythmus, Beitragsmodell und „liegt in einer laufenden Mitgliedschaft“ (I4) prüft der Dienst beim Erfassen, nicht die Datenbank: Steigt der Mindestbeitrag später, bleibt eine bestehende Vereinbarung gültig; das meldet der Beitragslauf (I28). Der Trigger `beitragsvereinbarung_mandat_pruefen` sichert, dass das Mandat dem Mitglied gehört (ein abweichender Zahler steht nur als Kontoinhaber an der Bankverbindung, seit `2026_12_31_100000_kontoinhaber_als_text` gibt es kein `zahler_partner_id` mehr), für Mitgliedsbeiträge erteilt und zu Beginn des Zustands schon erteilt ist. Ob es am Stichtag aktiv ist, prüft erst der Beitragslauf, weil sich der Status später ändert. Zustand Rechte **schreiben**. Beide protokolliert. **Personenbezogen** (VVT V-04).

#### `mitgliedschaft`

| Spalte | Bedeutung |
|---|---|
| `mitgliedsnummer` | eindeutig, nie wiederverwendet (6.3), aus der Sequenz `mitgliedsnummer_seq`. Beim Import bleibt die alte Nummer; danach wird die Sequenz über die höchste Nummer gestellt (die Anwendung hat dafür `UPDATE` auf die Sequenz). Gespeichert wird nur die Zahl, die Anzeige formt der Vereinsparameter `mitgliedschaft.nummer_format` (z. B. `M-{nummer:5}` → `M-00042`) |
| `partner_id` | wessen Mitgliedschaft, unveränderlich |

Rechte **anfügen** (Anker ändern sich nie). Protokolliert.

#### `mitgliedschaft_status`

Zeitreihe je Mitgliedschaft (`UNIQUE (mitgliedschaft_id, gueltig WITHOUT OVERLAPS)`), Zeiträume halboffen `[ab, bis)`.

| Spalte | Bedeutung |
|---|---|
| `status` | `beantragt`, `abgelehnt`, `aktiv`, `ruhend`, `beendet`. Eintritt = erster Tag `aktiv`; „beendet ab 01.01.“ heißt Mitglied bis einschließlich 31.12. |
| `beendigungsgrund` | `kuendigung`, `ausschluss`, `tod`, `streichung`, `unbekannt`, `zusammenfuehrung`; genau bei `beendet` gesetzt (Bedingung `…_grund_nur_bei_beendet`). `unbekannt` („unbekannt (Übernahme)“) kommt nur aus der Altdatenübernahme: Im Altsystem stand ein Austritt ohne Kündigung (Fachkonzept 6.5); Tod oder Ausschluss werden nachgetragen. `zusammenfuehrung` (Migration `2027_04_04_100000_zusammenfuehrung_mitgliedschaft`): doppelte Mitgliedschaft beim Zusammenführen zweier Einträge derselben Person beendet (Fachkonzept 6.4); kein Austritt, die Austrittsstatistik zählt ihn nicht |
| `eingang_am` | Eingang der Kündigung; nur bei Kündigung. Die Kündigung wird am Eingangstag erfasst, wirkt aber erst zum Termin |
| `bezug` | woraus der Wechsel folgt („Schreiben vom 12.09.2026“) |
| `berufung_offen` | nur bei Ausschluss (Ausschluss selbst folgt mit Beschlüssen, I54) |

Erlaubte Schritte (prüft `Mitgliederverwaltung`): beantragt → aktiv oder abgelehnt; aktiv ↔ ruhend; aktiv oder ruhend → beendet (Kündigung, Tod ab dem Folgetag, Streichung nur wenn `mitgliedschaft.streichung_erlaubt`). Der Austritt nach Kündigung wird nach §§ 187, 188 BGB aus `mitgliedschaft.kuendigungsfrist_monate` und `mitgliedschaft.kuendigungstermin` am Eingangstag vorgeschlagen; ein früherer Austritt braucht einen Kommentar. Rechte **schreiben**. Protokolliert.

**Ausschlussverfahren (6.2, I54), Tabelle `mitgliedschaft_ausschluss`:** ein Vorgang je Verfahren, keine Zeitreihe: `eingeleitet_am`, `begruendung`, `anhoerung_bis`, `anhoerung_am` mit `stellungnahme`, `beschluss_id` mit `wirksam_ab`, `eingestellt_am` mit `einstellungsgrund`, `berufung_am`, `berufung_ergebnis` mit `berufung_beschluss_id`. Je Mitgliedschaft höchstens ein offenes Verfahren (Teilindex). Der Constraint-Trigger `ausschlussregeln` lehnt einen Status „beendet (Ausschluss)“ ohne Beschluss und dokumentierte Anhörung ab. Löschen ist gesperrt; die Texte überschreibt und schwärzt die Anonymisierung. Geschrieben nur über `App\Mitglieder\Ausschlussverfahren`.

Trigger `pruefe_eine_mitgliedschaft_je_partner`: Ein Partner hat an keinem Tag zwei laufende (beantragt, aktiv, ruhend) Mitgliedschaften. Ein `WITHOUT OVERLAPS` geht hier nicht, weil Partner und Zeitraum in verschiedenen Tabellen stehen; Fehlercode 23P01 wie bei einer Überschneidung.

#### `mitgliedschaft_mitgliedsart`

Zeitreihe je Mitgliedschaft: welche Mitgliedsart gilt (Wechsel ermäßigt → ordentlich ab Datum). Endet die Mitgliedschaft oder wird der Antrag abgelehnt, endet die Zuordnung am selben Tag. Rechte **schreiben**. Protokolliert.

Eine Beendigung (`status = 'beendet'`) ersetzt Zustände, die danach schon erfasst sind (`Folgezustaende::Ersetzen`), z. B. Tod vor einer erfassten Kündigung zum Jahresende. **Kündigung zurücknehmen** (`Mitgliederverwaltung::kuendigungZuruecknehmen`, 23.11.2026) nimmt die letzte Zeile „beendet (Kündigung)“ mit `Zeitreihe::zuruecknehmen` zurück und öffnet Zuordnung und Beitragsvereinbarungen, die genau am Austritt endeten, wieder (`Zeitreihe::wiederOeffnen`); Beitragsmandate, die mit Grund „Mitgliedschaft beendet …“ ab dem Austritt widerrufen wurden, gelten über `Mandate::widerrufZuruecknehmen` wieder.

#### `kuendigungsbestaetigung_vermerk`

Migration `2027_02_12_100000_anders_erledigt`, Dienst `App\Mitglieder\Kuendigungsbestaetigungen` (Fachkonzept 6.2, 11.3; 23.11.2026). Vermerk „Kündigungsbestätigung anders erledigt“: `mitgliedschaft_id`, `eingang_am` (Eingang der Kündigung, für die er gilt), `weg` (`CHECK`, Werte wie `App\Kommunikation\AndererWeg`), `am`. `UNIQUE (mitgliedschaft_id, eingang_am)`. Ereignis: Trigger `unveraenderlich`, Rechte **anfügen**, protokolliert. Kein Freitext, damit die Tabelle keine Personendaten enthält; der Kommentar steht im Änderungsprotokoll. Der Filter „ohne Kündigungsbestätigung“ (`Mitgliederfilter::OHNE_KUENDIGUNGSBESTAETIGUNG`) schließt Kündigungen mit Vermerk aus. Kein Index auf `mitgliedschaft_id`: wenige Zeilen, gelesen nur je gekündigter Mitgliedschaft.

Noch nicht gebaut (folgen mit eigenen Schritten): Ausschluss mit Beschluss und Anhörung, Ermäßigungsnachweis, Familienzugehörigkeit, Momentaufnahme der Dokumente beim Beitritt.

### Dokumente (Fachkonzept 5.4.13, 11.7)

Migration `2026_11_18_100000_create_dokumente`. Dienst `App\Dokumente\Dokumente` (einziger Weg, auf dem Dokumente und Dateien entstehen), Sichtbarkeit `App\Dokumente\Sichtbarkeit`, Liste über das Modell `App\Models\Dokument::liste()`, das nur liest. Das ist der **Kern** des DMS (Bau-Reihenfolge 21.4 Nr. 1); Posteingang, Teildokumente, Texterkennung und Volltextsuche, Klassifizierungsvorschläge, Vorgänge (11.8), externe Ablage (18.5) und Löschliste (17.4) folgen.

**Dateien** liegen nicht in der Datenbank, sondern in der Ablage `dokumente` (`storage/app/private/dokumente`, im Betrieb das Speicher-Volume), benannt nach ihrem SHA-256 (`ab/cd/abcd…`). Gleicher Inhalt liegt nur einmal auf der Platte; eine Datei wird nie überschrieben oder gelöscht. Abgerufen wird sie nur über die Route `verwaltung/dokumente/version/{id}`, die Sichtbarkeit und Prüfsumme bei jedem Abruf prüft.

#### `aufbewahrungsklasse` (Katalog)

Wie lange eine Art von Unterlagen aufbewahrt wird (17.4): `frist_monate` (leer = dauerhaft), `beginn` (`Ende des Kalenderjahres`, `Eingang`), `grundlage`. Vorgabe: Buchungsbelege 96 Monate, Bücher 120, Geschäftsbriefe 72, Mitgliedsunterlagen 36, Förderanträge 120, Vereinsgedächtnis dauerhaft, nicht zugeordnete Eingänge 6 ab Eingang; für die Löschliste außerdem nicht angenommene Aufnahmeanträge 6 ab Ereignis, Spender ohne Mitgliedschaft 36, Helfer ohne Mitgliedschaft 12, abgelehnte oder zurückgezogene Förderanträge 36 (Migration `2027_04_10_100000`). Rechte **lesen**. Protokolliert.

#### `dokumentklasse` (Katalog des Vereins)

| Spalte | Bedeutung |
|---|---|
| `schluessel`, `bezeichnung`, `bereich` | Vorgabe aus 11.7 (Beitrittserklärung … Sonstiges, 17 Arten) |
| `recht_sehen` | Recht der Matrix, das zum Sehen nötig ist, z. B. Rechnung → `kassenbuch_einzeln_sehen`, Kündigung → `mitglieder_sehen`, SEPA-Mandat → `bankdaten_sehen`, Protokoll → `beschluesse_sehen`, Schriftverkehr → `dokumente_bearbeiten` |
| `aufbewahrungsklasse` | Frist nach 17.4 |
| `extern_ausgeschlossen` | nicht auf die externe Ablage spiegeln (Bankunterlagen, 18.5) |
| `aktiv`, `reihenfolge` | in Gebrauch; Anzeige |

Rechte **lesen** (Pflege durch den Verein folgt mit einer eigenen Seite). Protokolliert.

Migration `2026_12_15_100000_dokumentart_erscheinungsbild`: neue Art `erscheinungsbild` („Erscheinungsbild (Logo)“, Bereich Allgemein, sehen mit `dokumente_bearbeiten`, Aufbewahrung `vereinsgedaechtnis` = dauerhaft). Auf ihr liegt das Vereinslogo; der Vereinsparameter `verein.logo` (Typ „Verweis auf Dokument“) hält die Dokument-ID mit „gilt ab“. Dauerhaft, damit das Logo nicht nach Fristablauf auf die Löschliste kommt, solange ältere Briefe es noch brauchen. `App\Kommunikation\Erscheinungsbild` nimmt die letzte Version des Dokuments, nur wenn sie PNG oder JPEG ist.

#### `dokument`

| Spalte | Bedeutung |
|---|---|
| `titel` | nicht leer |
| `dokumentklasse` | leer, solange nicht klassifiziert |
| `eingangsweg` | `Upload`, `Scan`, `E-Mail`, `Portal`, `System`, `Import-Ordner` (seit Migration `2027_01_25_100000_ablage`) |
| `eingangsdatum` | maßgeblich für Fristen (I37); bei Papier der Tag des Eingangs. Ändern nur mit Begründung |
| `status` | `neu`, `klassifiziert`, `in Bearbeitung`, `erledigt`. Bedingung `dokument_art_passt_zum_status`: genau die neuen haben keine Art |

Rechte **anfügen** und nur `titel`, `dokumentklasse`, `eingangsdatum`, `status` ändern; **kein Löschen** (nur über die Löschliste, 17.4). Protokolliert.

#### `dokument_klasse` (weitere Klassen, Migration `2027_05_05_110000_mehrere_dokumentklassen`)

Mehrere Klassen je Dokument (18.12.2026). `dokument.dokumentklasse` bleibt die **Hauptklasse**: Sie steuert wie bisher Beleg, Kündigung, Stapel, KI-Vorschlag und die Sperre `dokument_klasse_fest`. Hier stehen die **weiteren** Klassen: `dokument_id`, `dokumentklasse`, Primärschlüssel aus beiden. Trigger `dokument_klasse_pruefen`: nur an einem eingeordneten Dokument und nie die Hauptklasse; Trigger `dokument_hauptklasse_fachlich` an `dokument`: Die Hauptklasse ist nie eine Ordnungsklasse und nie zugleich eine weitere Klasse. Rechte **verknüpfen** (anfügen, löschen). Protokolliert mit dem Dokument als Schlüssel.

Strengste Klasse: `dokument_loeschbar_ab` nimmt die späteste Frist aller fachlichen Klassen (dauerhaft, sobald eine dauerhaft ist); sehen darf nur, wer das Recht jeder fachlichen Klasse hat (`App\Dokumente\Sichtbarkeit`); eine weitere Klasse mit `extern_ausgeschlossen` hält das Dokument von der externen Ablage fern; `dokument_loeschen` löscht die weiteren Klassen mit und schwärzt ihre Protokolleinträge.

Neu an `dokumentklasse`: `nur_ordnung` (Ordnungsklasse, z. B. „Sommerfest 2026“). CHECK `dokumentklasse_ordnung_ohne_recht_und_frist`: genau die Ordnungsklassen haben weder `recht_sehen` noch `aufbewahrungsklasse` (beide Spalten seitdem optional); nie `fest`, nie `extern_ausgeschlossen`. Trigger `dokumentklasse_ordnung_bleibt`: Ob eine Klasse nur der Ordnung dient, steht beim Anlegen fest. Ordnungsklassen sieht jede Person, die Dokumente sieht; sie ändern weder Sicht noch Frist und werden nie als Klasse vorgeschlagen.

#### `dokument_version`

Die Datei selbst: `nummer` (je Dokument lückenlos ab 1), `dateiname`, `mime` (aus dem Inhalt bestimmt, nicht aus der Endung; erlaubt PDF, JPEG, PNG, TIFF, XML), `groesse`, `sha256`, `grund` (genau ab Version 2 Pflicht), `hochgeladen_von`/`_am`, `sichtkontrolle_von`/`_am` (ersetzendes Scannen, 11.7; beide oder keins), `seitenzahl` (leer: noch nicht ermittelt oder ohne Seiten; 0: ließ sich nicht zählen; sonst die Seiten, Foto 1).

Trigger `dokumentversion_schuetzen`: kein Löschen; beim Anlegen die nächste Nummer und noch keine Sichtkontrolle; danach unveränderlich bis auf die Sichtkontrolle, die genau einmal gesetzt wird, und die Seitenzahl, die genau einmal von leer auf eine Zahl gesetzt wird. Rechte **anfügen** und nur die beiden Sichtkontroll-Spalten und `seitenzahl` ändern. Protokolliert.

#### Stapel aufteilen: `stapelanalyse`, `stapelanalyse_seite`, `dokument_teil` (Fachkonzept 11.7, 11.9)

Ein Scan-PDF mit mehreren Schriftstücken wird gelesen und in Teildokumente geteilt. Der Vorschlag steht in der Datenbank, damit ein Mensch ihn Seite für Seite korrigieren kann; Dokumente entstehen erst beim Übernehmen (I35).

| Tabelle | Inhalt |
|---|---|
| `stapelanalyse` | je Stapel-Version eine Zeile: `seitenzahl`, `verfahren` (`Leerseiten`, `Leerseiten + Text`, mit Sprachmodell z. B. `Leerseiten + Text + ollama:qwen3:4b`, mit Mistral `Leerseiten + mistral-bild:…`, bei einer E-Rechnung `XML`; Lesungen bis 24.11.2026 stehen mit `QR` statt `Leerseiten` darin), `analysiert_am/_von` (leer, wenn der Hintergrund gelesen hat), `uebernommen_am/_von` (beide oder keins). Rechte anfügen; änderbar sind das Übernehmen sowie `fertig_am`, `verfahren`, `seitenzahl` (seitenweises Lesen, siehe unten) |
| `stapelanalyse_seite` | je Seite: `rolle` (`Anfang`, `Leer`, `Ohne Kennung`; `Folge` und `Trenner` nur aus Lesungen mit QR-Code bis 24.11.2026), `dokumentklasse` (aus der Erkennungsregel oder der E-Rechnung), `erkannt_stichwort` (Stichwort der Regel, wenn die Seite am Text erkannt wurde; der gelesene Text selbst wird nicht gespeichert), `beginnt_dokument` und `ausgeschlossen` (gilt jetzt) sowie `*_vorschlag` (was das System vorschlug, bleibt für die Trefferquote). Ein ausgeschlossenes Blatt mit `beginnt_dokument` trennt trotzdem. Rechte anfügen; änderbar sind `beginnt_dokument`, `ausgeschlossen` und die beim seitenweisen Lesen fortgeschriebenen Vorschlagsspalten (siehe unten) |
| `dokument_teil` | Teildokument → Stapel: `dokument_id` (das Teil, ein normales Dokument mit eigener Datei), `quelle_version_id`, `seiten` (Liste, Lücken bei weggelassenen Seiten). Rechte anfügen |

Alle drei sind protokolliert und hängen mit `ON DELETE CASCADE` am Dokument bzw. an der Version: Löscht die Löschliste (17.4) einen Stapel, gehen Analyse und Verweise mit; die Teile bleiben, ihre Dateien sind eigenständig. Seit 24.11.2026 liest die Stapelteilung keine QR-Codes mehr (Fachkonzept 11.7); die Spalten dazu (`dokumentklasse.qr_kennung`, `stapelanalyse_seite.kennung`) sind mit der Migration `2027_03_15_120000_betrag_ki_auftrag_tote_spalten` entfallen.

#### Texterkennung: `erkennungsregel`, Klasse `scanstapel` (Fachkonzept 11.8, 11.9)

Migration `2026_12_14_110000_texterkennung_stapel`. Seiten mit Inhalt werden mit Tesseract gelesen und gegen die Regeln des Vereins verglichen; ein Treffer ist wie ein Code nur ein Vorschlag (I35).

| Tabelle | Inhalt |
|---|---|
| `erkennungsregel` | `dokumentklasse`, `stichwort` (Wort oder Wendung wie auf dem Vordruck; verglichen wird nur über Buchstaben und Ziffern ohne Groß-/Kleinschreibung, mindestens 4 davon), `aktiv`; je Art und Stichwort einmal. Vorgabe für Beitrittserklärung, Kündigung, Stammdatenänderung, SEPA-Mandat. Die Regeln gelten für jede Art und dienen später auch der Rechnungserkennung (10.6.1). Rechte lesen und schreiben, protokolliert; die Pflegemaske folgt |
| `aufbewahrungsklasse` `scanstapel` | 3 Monate ab Eingang. Der Original-Stapel wird nach dem Aufteilen als Dokumentklasse `scanstapel` („Scan-Stapel“) abgelegt; die Teile behalten die Frist ihrer Art |

#### KI-Vorschläge: `ki_vorschlag` (Fachkonzept 11.9 Stufe 3, 6.2, 10.6.1, E-15, E-43)

Migration `2027_03_15_100000_ki_vorschlag`; bis dahin zwei fast gleiche Tabellen `aufnahmevorschlag` (Migration `2027_01_28_100000_create_aufnahmevorschlag`) und `belegvorschlag` (Migration `2027_02_05_100000_eingang_erkennen`). Der Hintergrund liest neue Beitrittserklärungen (`fundus:aufnahmevorschlaege`) und Belege im Eingang (`fundus:eingang-erkennen`) und speichert hier, was er für die Maske vorschlägt. Dienste `App\Mitglieder\Aufnahmevorschlaege` (Art `aufnahme`) und `App\Kassenbuch\Erkennung\Belegerkennung` (Art `beleg`). Ein Vorschlag ändert nie selbst Fachdaten (I35).

| Spalte | Bedeutung |
|---|---|
| `art` | `aufnahme` (Vorbelegung der Aufnahmemaske) oder `beleg` (Vorbelegung des Belegs) |
| `dokument_version_id` | die gelesene Version, `ON DELETE CASCADE` |
| `seiten` | nur bei `beleg`: der Teil des Eingangs als `integer[]` in Seitenreihenfolge. Eindeutig je Art: eine Aufnahme je Version (`ki_vorschlag_aufnahme_einmal`), ein Beleg je Version und Seiten (`ki_vorschlag_beleg_einmal`) |
| `status` | `in_arbeit` (das Modell rechnet), `fertig`, `fehler` |
| `verfahren` | z. B. `tesseract+ollama:qwen3:4b`, `mistral-ocr+…` oder `zugferd+girocode+…` (11.9: Verfahren am Vorschlag; wer die Seiten gelesen hat, E-41) |
| `felder` | `jsonb` (Objekt) mit den Feldern der Maske, bei Belegen mit Quelle je Feld und Kategorie, dazu Hinweise und `sicherheit`; leer bei Fehler und **nach dem Ergebnis** (Datenminimierung). **Steht nicht im Änderungsprotokoll** (geschützte Spalte): Dort erscheint nur „(geschützt)“ bzw. „(geändert)“, sonst bliebe der Inhalt samt IBAN nach dem Leeren im Protokoll stehen |
| `fehler`, `versuche`, `naechster_versuch` | warum es nicht ging; nach 10, 20, 40, 80 Minuten neuer Versuch, höchstens 5. Bei `in_arbeit` ist `naechster_versuch` die Frist, nach der ein abgebrochener Lauf neu beginnt |
| `dauer_ms` | Rechenzeit (Texterkennung und Modell) |
| `ergebnis`, `geaenderte_felder` | nach dem Speichern: `uebernommen` oder `geaendert` und die Namen der Felder, die der Mensch anders gespeichert hat (keine Werte). Daraus die Trefferquote (11.9) |
| `partner_id`, `beleg_id` | das Ziel nach der Übernahme: der Partner bei `aufnahme`, der Beleg bei `beleg` (`ki_vorschlag_ziel`) |

**Änderungsprotokoll** (Migration `2027_04_19_140000_protokoll_ohne_arbeitsstand`): Anlegen und Löschen über den Trigger `protokoll`, ein UPDATE über `protokoll_aenderung` nur, wenn sich mehr als der Arbeitsstand (`status`, `verfahren`, `fehler`, `versuche`, `naechster_versuch`, `dauer_ms`) ändert oder der Vorschlag `fertig` wird. Wiederholungen bei ausgefallenem Dienst erzeugen so keine Einträge; Ergebnis, Übernahme und das Leeren der Felder schon.

Regeln in der Datenbank: `ki_vorschlag_seiten` (Seiten genau bei `beleg`), `ki_vorschlag_ergebnis` (Ergebnis, geänderte Felder und Ziel nur zusammen und nur bei `fertig` mit geleerten `felder`), `ki_vorschlag_fehler` (ein Fehler hat eine Meldung und keine Felder), Trigger `ki_vorschlag_schuetzen` (ein festgestelltes Ergebnis wird nicht umgeschrieben, Version, Art und Seiten nicht getauscht). Rechte `fundus_app`: lesen, anfügen, ändern, **nicht löschen** (gelöscht wird nur mit der Dokumentversion). Teilindex `ki_vorschlag_offen_index` auf `naechster_versuch` für die minütliche Suche nach fälligen Versuchen. Der gelesene Text wird nirgends gespeichert.

Die Migration hat die Zeilen beider Tabellen übernommen. Offene Vorschläge, deren Felder noch mit dem `APP_KEY` verschlüsselt waren (vor E-43), wurden nicht übernommen; der Hintergrund liest diese Dokumente neu. Die alten Protokolleinträge von `aufnahmevorschlag` und `belegvorschlag` hat die Migration über die Schwärzfunktion geleert (Anlass `vorschlag`, siehe Schwärzen im Änderungsprotokoll), weil sie die Vorschlagsfelder seit E-43 im Klartext enthielten.

#### Eingang erkennen und vorbelegen: `eingangserkennung` (Fachkonzept 10.6.1, 11.7, 11.9)

Migration `2027_02_05_100000_eingang_erkennen` (21.11.2026). Der Hintergrund (`fundus:eingang-erkennen`, jede Minute) liest jeden neuen Eingang ohne Art (PDF, PNG, JPEG, XML; höchstens 90 Tage alt, nicht verschlüsselt, kein Teil eines Stapels) mit der Stapelanalyse (`stapelanalyse`, `stapelanalyse_seite`) und schlägt danach für jeden Teil mit einer Belegart (Rechnung, E-Rechnung, Quittung) die Belegfelder vor. Dienste `App\Dokumente\Eingang\Eingangserkennung` und `App\Kassenbuch\Erkennung\Belegerkennung`, Oberfläche Post & Dokumente › Eingang › „Eingang bearbeiten“. Ein Vorschlag ändert nie selbst Fachdaten (I35). Der gelesene Text wird nirgends gespeichert, nur gehashte Wortzähler für die lernende Erkennung (`stapelanalyse_merkmal`). Seit 26.11.2026 bleibt ein aufgeteilter Stapel im Eingang, bis alle Teile eingeordnet sind; erst dann bekommt er die Klasse `scanstapel` (`Dokumente::stapelAblegenWennFertig`). Die Teile entstehen ohne Klasse im Eingang.

| Tabelle / Spalte | Bedeutung |
|---|---|
| `eingangserkennung` | je Dokumentversion ein Lauf (Primärschlüssel `dokument_version_id`, `ON DELETE CASCADE`): `status` (`in_arbeit`, `fertig`, `fehler`), `verfahren` (wie in `stapelanalyse`, z. B. `Leerseiten + Text + ollama:qwen3:4b`), `fehler`, `versuche` (1–10), `naechster_versuch` (nach 10, 20, 40 … Minuten; ab dem dritten Versuch ohne Sprachmodell; eine nicht lesbare Datei wird nicht wiederholt), `dauer_ms`. Rechte lesen, anfügen, ändern, nicht löschen. **Nicht im Änderungsprotokoll** (seit Migration `2027_04_19_140000_protokoll_ohne_arbeitsstand`): nur Arbeitsstand des Hintergrunds, das Ergebnis steht in `stapelanalyse`, `stapelseite` und `ki_vorschlag`; TRUNCATE bleibt gesperrt |
| `stapelanalyse_seite.ki_beginnt`, `ki_dokumentklasse` | Hinweis des Sprachmodells für Seiten mit Inhalt, deren Titel keine Regel getroffen hat: beginnt hier ein Schriftstück, und welche Art ist es (`dokumentklasse`, Fremdschlüssel). Nur bei eingeschaltetem `dokumente.ki_eingang` |
| `stapelanalyse_seite.art_gewaehlt` | Art, die der Mensch in der Eingangsmaske für den Teil ab dieser Seite gewählt hat; geht vor Erkennungsregel und Sprachmodell. Sofort gespeichert (Recht: nur diese Spalte ändern) |
| `stapelanalyse_seite.gelernt_dokumentklasse`, `gelernt_sicherheit`, `gelernt_beginnt` | seit `2027_04_02_100000_eingang_fortschritt_und_lernen`: Vorschlag der lernenden Erkennung (Fachkonzept 11.9, E-50) für diese Seite: Klasse mit Sicherheit 0–100 (beide oder keins, `stapelanalyse_seite_gelernt`) und ob hier ein Schriftstück beginnt. Nur gesetzt, wenn die Sicherheit `dokumente.ki_sicherheit_schwelle` erreicht. Reihenfolge der Klasse: gewählt, Erkennungsregel, Sprachmodell, gelernt |
| `stapelanalyse.fertig_am`, `stapelanalyse_seite.lesestand`, `von_hand` | seit `2027_04_03_100000_stapel_seitenweise_lesen` (Fachkonzept 11.7): Die Seiten werden beim Öffnen der Maske oder zu Beginn des Lesens angelegt (`verfahren` = `wird gelesen`), das Lesen schreibt die Vorschlagsspalten danach Seite für Seite fort. `fertig_am` ist leer, solange gelesen wird; Aufteilen geht erst danach (ältere Zeilen: `fertig_am = analysiert_am`). `lesestand` (`wartet`, `bild`, `text`, `fertig`) zeigt je Kachel, wie weit die Seite gelesen ist. `von_hand`: Beginn oder Weglassen dieser Seite hat der Mensch gesetzt; das Lesen ändert dann nur noch die `*_vorschlag`-Spalten. Seit „Haken = fertig“ (26.11.2026) setzt auch das Einordnen eines einzelnen Schriftstücks `von_hand` an seinen Seiten und bis zur nächsten Trennstelle: Ein `dokument_teil` kann dann schon vor `uebernommen_am` bestehen, und seine Seiten stehen fest (`Stapelteilung::festeSeiten`). `uebernommen_am` wird gesetzt, sobald alle Schriftstücke angelegt sind; erst danach wird der Scan zum Scan-Stapel. Recht: die Anwendung darf genau diese Spalten sowie `fertig_am`, `verfahren`, `seitenzahl` und die Vorschlagsspalten ändern; geschrieben wird nur, was sich geändert hat |
| `stapelanalyse_merkmal` | seit derselben Migration: das Lernmaterial der lernenden Erkennung, je gelesener Seite (Primärschlüssel `dokument_version_id, seite`, Fremdschlüssel auf `stapelanalyse_seite` mit `ON DELETE CASCADE`). `merkmale` (jsonb-Objekt Fach → Anzahl) sind gehashte Wortzähler: Wörter ohne Ziffern mit 3 bis 30 Buchstaben, die Wörter der ersten 8 Textzeilen zusätzlich als Kopfwort, mit HMAC-SHA-256 (Schlüssel aus `APP_KEY`) auf 2^18 Fächer verteilt (`App\Dokumente\Erkennung\Wortmerkmale`). Kein lesbarer Text, keine Zahlen (Beträge, IBAN, Datum). `schluessel` ist die Kennung des Hash-Schlüssels; nach einem neuen `APP_KEY` zählen alte Zeilen nicht mehr. Rechte lesen, anfügen, löschen, nie ändern. **Kein Änderungsprotokoll:** eine Ableitung der Maschine wie `ki_lesung`, nichts davon hat ein Mensch eingegeben |
| `beleg.rechnungsnummer` | Rechnungsnummer des Ausstellers (nicht leer). Daran erkennt Fundus den passenden Kontoumsatz (Verwendungszweck) und doppelt eingereichte Rechnungen |
| `beleg.iban_verschluesselt`, `iban_suchwert` | IBAN des Zahlungsempfängers, verschlüsselt mit Suchwert wie am Kontoumsatz (E-08); beide oder keins (`beleg_iban_mit_suchwert`). Für Abgleich, Kategorie aus der Vorgeschichte und die Warnung „geänderte IBAN“ (Schutz vor Rechnungsbetrug) |
| `beleg.zahlungsreferenz` | seit `2027_04_28_100000_beleg_bezahlen` (Fachkonzept 10.6.2): Kundennummer oder Verwendungszweck laut Rechnung (nicht leer). Kommt aus der Belegerkennung (KI, GiroCode auf der Rechnung) und wird Verwendungszweck des GiroCodes zum Bezahlen; zählt beim Abgleich mit dem Kontoumsatz wie die Rechnungsnummer |
| `beleg.bezahlt_am`, `bezahlt_von` | seit derselben Migration: Die Kasse hat die Überweisung angewiesen (Knopf „Als bezahlt kennzeichnen“ nach dem GiroCode). Merkhilfe gegen doppeltes Bezahlen bis zum Kontoumsatz, kein Zahlungsnachweis (I18); beide oder keins (`beleg_bezahlt_vollstaendig`). Mit Begründung zurücknehmbar (beide wieder leer, Kommentar im Änderungsprotokoll). Keine Abschluss-Spalten, weil der Beleg bis zum Festschreiben berichtigbar bleibt; `bezahlt_von` ohne Index (Verweis auf `users`, E-47). In `Beleg::liste()` ergibt ein gesetztes `bezahlt_am` ohne Verknüpfung den Stand „überwiesen“ |
| `ki_vorschlag` (Art `beleg`) | je Teil eines Eingangs ein Vorschlag, siehe oben „KI-Vorschläge“ (bis `2027_03_15_100000_ki_vorschlag` Tabelle `belegvorschlag`) |

Regeln in der Datenbank: Trigger `beleg_zahlung_schuetzen` (Rechnungsnummer, Zahlungsreferenz und IBAN eines Belegs zu einer festgeschriebenen Buchung ändern sich nicht mehr, I19), die Regeln von `ki_vorschlag` (oben). Teilindex `eingangserkennung_offen_index` auf `naechster_versuch` für die minütliche Suche.

Abgleich mit dem Kassenbuch (`App\Kassenbuch\Belegabgleich`, nur lesend): passende Kontoumsätze haben denselben Betrag und liegen zwischen 7 Tage vor und `kassenbuch.belegabgleich_tage` nach dem Belegdatum; Punkte für Rechnungsnummer oder Zahlungsreferenz im Verwendungszweck (3), gleiche IBAN (3), passenden Namen (2) und höchstens 14 Tage Abstand (1). Umsätze, deren Buchung schon einen Fremdbeleg hat, fallen weg. `App\Kassenbuch\Belegzuordnung` verknüpft einen Beleg mit der Buchung des Umsatzes oder bucht den offenen Umsatz mit der gewählten Kategorie, in einer Transaktion.

#### KI-Aufträge: `ki_auftrag` (Fachkonzept 11.9, 10.14)

Migration `2027_03_05_100000_ki_auftrag` (23.11.2026). Jedes Lesen mit dem Sprachmodell bekommt eine Zeile, ob über den Knopf „Mit KI auslesen“ oder durch den Zeitplan. Daraus zeigt die Dokumentliste die Spalte „KI“. Dienste `App\Dokumente\Eingang\KiAuftraege` (schreiben) und `KiStatus` (Anzeige), Abfragen `Dokument::KI_AUFTRAG`, `KI_VORSCHLAG`, `KI_NEU`.

| Spalte | Bedeutung |
|---|---|
| `dokument_id` | das Dokument (`ON DELETE CASCADE`: geht mit dem Dokument); leer bei einem Auftrag zum Jahresbericht |
| `jahresbericht_id` | seit `2027_03_15_120000_betrag_ki_auftrag_tote_spalten`: der Jahresbericht, dessen KI-Entwurf geschrieben wird (10.14). Genau eins von beiden ist gesetzt (`ki_auftrag_gegenstand`) |
| `angefordert_von` | wer den Knopf gedrückt hat; leer beim Zeitplan |
| `anlass` | `knopf` („Mit KI auslesen“) oder `zeitplan` (minütlicher Lauf) |
| `status` | `wartet` (in der Warteschlange) → `laeuft` → `fertig`, `fehler` oder `nichts` (beim Start gab es nichts mehr zu lesen) |
| `angefordert_am`, `begonnen_am`, `beendet_am` | Zeiten des Ablaufs; aus `beendet_am − begonnen_am` der letzten 20 fertigen Läufe schätzt die Liste den Balken |
| `fehler` | technische Meldung, nur bei `fehler` (`ki_auftrag_fehler`); bei einem Absturz des Hintergrunds (z. B. Speicher) „Abgebrochen …“ |
| `gesehen_am` | wann jemand das Dokument nach diesem Lauf im Einordnen-Dialog geöffnet hat; leer = Vorschlag „neu“ (Entscheidung 23.11.2026, nicht je Benutzer) |
| `fortschritt_fertig`, `fortschritt_gesamt`, `fortschritt_schritt` | seit `2027_04_02_100000_eingang_fortschritt_und_lernen`: echter Fortschritt des Laufs, z. B. „Texterkennung: 12 von 23“ (26.11.2026). Ohne Meldung schätzt die Liste wie bisher. `fertig` höchstens `gesamt` (`ki_auftrag_fortschritt`) |
| `lebenszeichen_am` | wann der Lauf zuletzt etwas gemeldet hat (Beginn, jeder Fortschritt) |

Regeln in der Datenbank: `ki_auftrag_ablauf` (wartet ohne Zeiten, läuft mit Beginn ohne Ende, abgeschlossen mit Ende), `ki_auftrag_fehler` (Meldung genau bei `fehler`). Rechte `fundus_app`: lesen, anfügen, ändern nur `status`, `begonnen_am`, `beendet_am`, `fehler`, `gesehen_am` und die Fortschrittsspalten samt `lebenszeichen_am`; nicht löschen. Index `ki_auftrag_dokument_index` (`dokument_id, id DESC`): Jede Zeile der Dokumentliste fragt den jüngsten Auftrag ab. Für `jahresbericht_id` kein Index: wenige Zeilen je Jahr. **Kein Änderungsprotokoll:** ein Arbeitsstand wie die Warteschlange `jobs`, keine Stamm-, Beziehungs- oder Katalogtabelle; die Vorschläge selbst sind in ihren Tabellen protokolliert. Ein Lauf, der 960 Sekunden lang kein Lebenszeichen gegeben hat, gilt als abgebrochen (`KiAuftraege::aufraeumen`, jeder Zeitplanlauf); bis 26.11.2026 zählte die Laufzeit seit Beginn, und große Stapel standen fälschlich auf „Fehler“.

#### Lesung des Bildmodells: `ki_lesung` (Fachkonzept 11.7, 11.9, E-43)

Migration `2027_03_06_100000_ki_lesung` (23.11.2026). Steht „KI-Dienst für Dokumente“ auf Mistral und ist „KI im Posteingang“ an, schickt die Stapelanalyse die Seitenbilder (ohne Leerseiten und Trennblätter) in Paketen an das Bildmodell (`App\Dokumente\Eingang\Eingangsleser`, `App\Dokumente\Erkennung\Bildleser`). Die Antwort nennt je Schriftstück Seiten, Klasse, Titel und alle Beleg- und Aufnahmefelder. Teilung und Klasse landen wie bisher in `stapelanalyse_seite.ki_beginnt` und `ki_dokumentklasse`; die Felder stehen hier, eine Zeile je Schriftstück. Belegerkennung und Aufnahmevorschläge nehmen sie ohne zweiten Aufruf (`App\Dokumente\Eingang\KiLesungen`): ein Teil gehört zu der Lesung, deren Seitenbereich seine erste Seite enthält, auch nachdem er als eigenes Dokument abgelegt ist (über `dokument_teil`).

| Spalte | Bedeutung |
|---|---|
| `dokument_version_id` | der Eingang (`ON DELETE CASCADE`) |
| `erste_seite`, `letzte_seite` | Seitenbereich des Schriftstücks im Eingang (`ki_lesung_seiten`: letzte ≥ erste ≥ 1; eindeutig je Eingang und erster Seite) |
| `dokumentklasse` | Schlüssel der vorgeschlagenen Klasse; kein Fremdschlüssel, eine Klasse darf später wegfallen |
| `titel` | vorgeschlagener Titel, z. B. „Rechnung Papierhaus RE-2027-0815“ |
| `antwort` | `jsonb` `{ "beleg": {...}, "aufnahme": {...} }`, je Feld `{ "wert", "sicherheit" }` |
| `verfahren` | z. B. `mistral-bild:mistral-medium-latest` |
| `gelesen_am` | Zeitpunkt; nach 90 Tagen löscht der Zeitplan die Zeile (`ki-lesungen-aufraeumen`, täglich 03:45) |

Rechte `fundus_app`: lesen, anfügen, löschen (neu lesen ersetzt), nie ändern. **Unverschlüsselt und ohne Änderungsprotokoll** (E-43): ein Zwischenstand der Maschine wie `ki_auftrag`; dieselben Angaben stehen ohnehin unverschlüsselt im Seitenbild. Was übernommen wird, steht im Beleg bzw. in der Mitgliedschaft und ist dort protokolliert.

Die Felder der Vorschläge (`ki_vorschlag.felder`) stehen seit E-43 (23.11.2026) im Klartext, seit `2027_03_15_100000_ki_vorschlag` als `jsonb` und außerhalb des Änderungsprotokolls (`App\Dokumente\Erkennung\Vorschlagsfelder`). Sie enthalten seit 23.11.2026 zusätzlich `sicherheit`: je Feld, das die KI geliefert hat, ihre Selbsteinschätzung in Prozent (`App\Dokumente\Erkennung\Feldantwort`). Schlüssel wie in der Maske (Anschrift als `anschrift.ort`).

#### `dokument_bezug`

Worum es geht (n:m): `rolle` (`betrifft`, `Anlage zu`, `Nachweis für`) und genau ein Ziel mit echtem Fremdschlüssel (`partner_id` oder `mitgliedschaft_id`; Bedingung `dokument_bezug_genau_ein_ziel`), je Dokument und Ziel einmal. Weitere Ziele kommen als Spalte dazu: `inventargegenstand_id`, `antrag_id`, `buchung_id` (Abschnitte unten). Belege hängen über `belegverknuepfung` an Buchungen; `dokument_bezug.buchung_id` ist für Dokumente, die kein Beleg sind. Rechte lesen, anlegen, **löschen** (ein falscher Bezug wird mit Begründung gelöst, nicht geändert). Protokolliert.

### Kontoabgleich und Kassenbericht (Fachkonzept 10.7, I51)

Migration `2026_11_18_170000_create_kontoabgleich`, Dienst `App\Kassenbuch\Kontoabgleiche`. Je Geldkonto wird der Saldo laut Bank bzw. Zählung mit dem Bestand in Fundus verglichen. Bei der Barkasse ist das der Kassenbericht mit Zählung, an jedem Tag mit Barbewegung.

#### `kontoabgleich`

| Spalte | Bedeutung |
|---|---|
| `geldkonto_id`, `stichtag` | welches Konto, Stand am Ende welchen Tages; nie in der Zukunft |
| `saldo_ist` | laut Kontoauszug bzw. Zählung |
| `saldo_system` | Bestand in Fundus am Stichtag als **Momentaufnahme**; setzt der Trigger mit der Funktion `geldkonto_bestand(konto, tag)` (Eröffnungssaldo + Umsätze bis einschließlich Stichtag), nie die Anwendung |
| `differenz` | berechnet: Ist minus Fundus. Ungleich 0 nur mit `kommentar` (`kontoabgleich_differenz_erklaert`) |
| `zaehlung` | jsonb, Stückelung in Cent → Anzahl (`{"5000": 2, "200": 3}`); muss `saldo_ist` ergeben. Bei der Barkasse Pflicht |
| `beleg_id` | Zählprotokoll als Beleg (optional) |
| `kommentar` | Erklärung einer Differenz |
| `durchgefuehrt_von`, `angelegt_am` | wer und wann |

Trigger `kontoabgleich_pruefen` (vor dem Anlegen): Stichtag nicht in der Zukunft, Zählung bei der Barkasse, nur gültige Stückelungen mit ganzen, nicht negativen Anzahlen, Summe = `saldo_ist`, setzt `saldo_system`. Ein Abgleich ist ein Ereignis: Rechte **anfügen**, ein falscher wird durch einen neuen ersetzt. Einzige Ausnahme (Migration `2026_11_18_200000_kontoabgleich_beleg_nachreichen`): `beleg_id` darf genau einmal von leer auf einen Beleg gesetzt werden, damit das unterschriebene Kassenzählprotokoll nachgereicht werden kann; die Anwendung hat nur auf diese Spalte UPDATE, und der Trigger `kontoabgleich_beleg_nachreichen` weist jede andere Änderung und jedes Löschen ab. Protokolliert. Index `(geldkonto_id, stichtag)` für die Liste je Konto und die Suche nach fehlenden Kassenberichten (I51).

### Belege (Fachkonzept 5.4.11, 10.6, 10.8)

Migration `2026_11_18_110000_create_belege`. Ein Beleg weist eine oder mehrere Buchungen nach; die Datei dazu ist ein Dokument aus dem DMS. Dafür kommen zwei Dokumentklassen dazu: `kassenzaehlprotokoll` und `systembeleg` (Finanzen, sichtbar mit `kassenbuch_einzeln_sehen`, Aufbewahrung `buchungsbeleg`).

#### `belegart` (Katalog)

| Spalte | Bedeutung |
|---|---|
| `schluessel` | z. B. `rechnung`, `eigenbeleg` |
| `bezeichnung` | eindeutig |
| `dokumentklasse` | Dokumentklasse, mit der eine hochgeladene Datei abgelegt wird; leer beim Eigenbeleg (keine Datei nötig) |
| `aktiv`, `reihenfolge` | Auswahl in der Oberfläche |

Startwerte nach 10.6: Rechnung, E-Rechnung, Quittung, Kontoauszug, Bankmitteilung, Vertrag, Bescheid, Eigenbeleg, Kassenzählprotokoll, Systembeleg. Protokolliert. Rechte **lesen**.

#### `beleg`

| Spalte | Bedeutung |
|---|---|
| `geschaeftsjahr_id`, `belegnummer` | Nummer aus dem `belegnummernkreis` des Jahres, `UNIQUE (geschaeftsjahr_id, belegnummer)` (I14, I20) |
| `belegart` | Katalog `belegart` |
| `belegdatum` | Datum auf dem Beleg |
| `aussteller`, `betrag` | optional; Betrag nie 0. Beim Eigenbeleg ist der Aussteller Pflicht, der Betrag darf fehlen: leer heißt „kein Geldfluss“, etwa beim Ausgleich eines irrtümlich erfassten Umsatzes auf 0 (CHECK `beleg_eigenbeleg`, Migration `2027_03_16_100000_eigenbeleg_ohne_betrag`) |
| `dokument_id` | die Datei im DMS. Je Dokument höchstens ein **gültiger** Beleg (weder storniert noch ersetzt): Ausschlussbedingung `beleg_ein_gueltiger_je_dokument`, aufschiebbar (Migration `2027_03_12_100000_beleg_ersetzen`); stornierte und ersetzte Belege zum selben Dokument bleiben daneben stehen |
| `ersetzt_durch` | nach „Buchung stornieren und neu erfassen“ (10.6, 11.7): der neue Beleg zum selben Dokument, `UNIQUE`, nie der Beleg selbst (`beleg_nicht_sich_selbst`). Genau einmal gesetzt, siehe Trigger |
| `ablageort` | Papier: Ordner, Fach (wie die Excel-Spalte „abgelegt“) |
| `beschreibung` | „Informationen zum Beleg“, freier Text (nicht leer); ohne Eingabe der Dateiname der neuesten Dokumentversion. Eine Notiz, kein Beleginhalt: auch an festgeschriebenen Buchungen änderbar. Migration `2027_03_04_100000_beleg_beschreibung` |
| `eigenbeleg_begruendung` | genau beim Eigenbeleg gesetzt (10.6) |
| `ohne_zweitfreigabe` | Eigenbeleg bei ausgeschalteter Freigabe: gilt ohne Bestätigung, Nachkontrolle (I64) |
| `bestaetigt_von`, `bestaetigt_am` | zweite Person beim Eigenbeleg; nie die, die ihn angelegt hat (I63, CHECK `beleg_vier_augen`) |
| `storniert_von`, `storniert_am`, `storno_grund` | irrtümlicher Beleg; behält seine Nummer (I20) |
| `angelegt_von`, `angelegt_am` | wer und wann |

Bedingungen: ein Beleg hat eine Datei, einen Ablageort oder ist ein Eigenbeleg (`beleg_nachweis`); ein Eigenbeleg hat Begründung und Aussteller (`beleg_eigenbeleg`). Trigger `beleg_schuetzen`: nie löschen; im abgeschlossenen Jahr kein neuer Beleg (I12); Nummer, Jahr, Art und Eigenbeleg-Angaben ändern sich nie; ein stornierter Beleg ändert sich nicht mehr; Bestätigung genau einmal, danach bleiben Datum, Aussteller und Betrag; ein verknüpfter Beleg lässt sich nicht stornieren; gehört der Beleg zu einer festgeschriebenen Buchung, ändern sich nur noch Ablageort und `beschreibung` (I19); ein Eigenbeleg ohne Datei bekommt einmal sein erzeugtes PDF (Migration `2027_03_03_100000_eigenbeleg_pdf`); `ersetzt_durch` wird genau einmal gesetzt, ohne dass sich sonst etwas ändert, nur auf einen gültigen Beleg zum selben Dokument und nur, wenn jede Buchung des alten Belegs festgeschrieben und storniert (oder selbst ein Storno) ist; danach ändern sich am ersetzten Beleg nur noch Ablageort und `beschreibung` (Migration `2027_03_12_100000_beleg_ersetzen`). Protokolliert. Rechte **anfügen** und nur die Spalten `belegdatum`, `aussteller`, `betrag`, `dokument_id`, `ablageort`, `beschreibung`, `ersetzt_durch`, Bestätigung und Storno ändern (dazu `rechnungsnummer`, `zahlungsreferenz`, IBAN, `bezahlt_am` und `bezahlt_von`, siehe Belegvorschlag und „Rechnung bezahlen“).

Index `beleg_dokument_index` auf `dokument_id`: ersetzt den früheren eindeutigen Index für die Suche „Beleg zum Dokument“ (Dokumentliste je Zeile, Fremdschlüssel); die Ausschlussbedingung deckt nur gültige Belege ab. Dienste: `App\Kassenbuch\Belege::ersetzen`, `App\Dokumente\Dokumentaenderung` (schaltet die Ausschlussbedingung für das Ersetzen kurz auf `DEFERRED` und prüft danach sofort).

#### `belegverknuepfung`

Beleg ↔ Buchung, n:m (`beleg_id`, `buchung_id`, `verknuepft_von`, `verknuepft_am`, `UNIQUE (beleg_id, buchung_id)`). Lösen ist das Gegenereignis aus 5.4.11: Die Zeile wird gelöscht, mit Begründung im Änderungsprotokoll. Trigger `belegverknuepfung_schuetzen`: kein stornierter Beleg; an einer festgeschriebenen Buchung nichts lösen (I19), dazukommen darf ein weiterer Beleg (z. B. der später eintreffende Kontoauszug). Protokolliert. Rechte: lesen, anfügen, löschen.

**Gültiger Beleg (I18):** nicht storniert, und ein Eigenbeleg ist bestätigt oder `ohne_zweitfreigabe`. Dieselbe Bedingung steht im Trigger `buchung_belegpflicht` und in der Liste (`App\Models\Buchung::BELEG_FEHLT`).

### Bankverbindungen von Partnern (Fachkonzept 5.4.4, 8.2)

Migration `2026_11_19_110000_create_bankverbindung` (Änderung des Kontoinhabers: `2026_12_31_100000_kontoinhaber_als_text`), Dienst `App\Lastschrift\Bankverbindungen`. Konten, von denen per Lastschrift eingezogen wird; die Konten des Vereins sind `geldkonto`.

#### `bankverbindung` und `bankverbindung_zustand`

Anker `bankverbindung`: `partner_id` = das Mitglied, dem die Bankverbindung zugeordnet ist (Zahlungspflichtiger gegenüber dem Verein). Ein eigener Anker, weil mehrere Mandate desselben Mitglieds dasselbe Konto nutzen können. Zahlt jemand anderes (Eltern, Großeltern), ist er **kein eigener Partner**, sondern steht als Text im Feld `kontoinhaber` (18.11.2026). Rechte **anfügen**: Das Mitglied ändert sich nie. Index `bankverbindung (partner_id)` (Migration `2027_01_01_100000_import_tempo`): Die Dubletten-Prüfung der IBAN liest bei jedem Mandat die Bankverbindungen eines Partners; im Altdatenimport mit 1.000 Mitgliedern machte der Seq Scan daraus den größten wachsenden Posten (Messung siehe Abschnitt Indizes).

| Spalte (Zustand) | Bedeutung |
|---|---|
| `kontoinhaber` | „Kontoinhaber, falls abweichend“: so, wie die Bank den Inhaber führt (Empfängerüberprüfung, 8.1), höchstens 70 Zeichen; **leer = das Mitglied selbst**. Daraus wird der Debitorname in der Lastschriftdatei (pain.008): abweichender Inhaber, sonst der Name des Mitglieds. Fundus schreibt den Kontoinhaber nicht selbst an; Vorabankündigung und Informationspflichten (Art. 14) gehen an das Mitglied |
| `iban_verschluesselt` | IBAN ohne Leerzeichen, verschlüsselt mit dem `APP_KEY`; Format und Prüfziffer prüft der Dienst (E-08, siehe „Verschlüsselte IBAN“) |
| `iban_suchwert` | HMAC-SHA256 der IBAN (64 Hex-Zeichen, `CHECK`), für Dubletten, den Hinweis „Dieses Konto nutzen auch“ und die Zuordnung von Zahlungseingängen; Index |
| `bic` | optional, 8 oder 11 Zeichen |

Ein Kontowechsel oder ein neuer Kontoinhaber ist eine Fortschreibung (`UNIQUE … WITHOUT OVERLAPS`). Dasselbe Mitglied hat dieselbe IBAN nicht zweimal zur selben Zeit (Dienst). Zustand Rechte **schreiben**. Beide protokolliert. **Personenbezogen, Bankdaten** (VVT V-04; sehen nur mit „Bankdaten sehen“).

### SEPA-Mandate (Fachkonzept 5.4.4, 8.2)

Migration `2026_11_19_120000_create_sepa_mandat`, Dienst `App\Lastschrift\Mandate`.

#### `sepa_mandat`

Anker, unveränderlich (Trigger `sepa_mandat_schuetzen`, dazu Spaltenrecht: die Anwendung darf nur `dokument_id`, `erteilt_am` und `erteilungsweg` ändern). Rechte **anfügen**. Protokolliert. **Personenbezogen** (VVT V-04). Erteilungsdatum und -weg ändern sich nur als Korrektur mit einer Zeile in `sepa_mandat_aenderung` (unten).

| Spalte | Bedeutung |
|---|---|
| `mandatsreferenz` | eindeutig, nie wiederverwendet (I14), SEPA-Zeichensatz, höchstens 35 Zeichen (`CHECK`). Fundus vergibt sie nach `lastschrift.mandatsreferenz_format` aus der Sequenz `mandatsreferenz_seq`; übernommene oder vorgedruckte Referenzen bleiben unverändert |
| `partner_id` | Zahlungspflichtiger: das Mitglied. Ist der Kontoinhaber ein anderer, steht er als Text an der Bankverbindung |
| `erteilt_am` | Datum der Unterschrift bzw. des Online-Formulars |
| `mandatsart` | `wiederkehrend` oder `einmalig` |
| `erteilungsweg` | `papier` oder `online` |
| `mandatstext_fassung` | welcher Vordruck oder welches Formular (Pflicht, 12.5) |
| `zweck` | `beitrag`, `dauerspende`, `sonstige` |
| `dokument_id` | Scan bzw. Nachweis; darf einmal nachgereicht werden |
| `uebernahme_genutzt`, `uebernahme_letzte_nutzung` | nur bei Übernahme aus dem Altsystem (6.5); bis Lastschriftpositionen existieren, Grundlage für Erst- oder Folgelastschrift und Verfall |
| `bisherige_mandatsreferenz` | nur bei einer Mandatsänderung: die Referenz, unter der das Mandat vorher lief (Altdatenimport bei doppelter Referenz, 6.5). Format wie `mandatsreferenz`, nie gleich ihr. Die erste Vorabankündigung danach nennt beide (8.2) |

#### `sepa_mandat_zustand`

Mit „gilt ab“ (`UNIQUE … WITHOUT OVERLAPS`, Beginn nie offen). Rechte **schreiben**. Protokolliert.

| Spalte | Bedeutung |
|---|---|
| `bankverbindung_id` | genutztes Konto; ein Kontowechsel ändert nur diese Spalte, die Referenz bleibt |
| `status` | `aktiv`, `gesperrt`, `widerrufen`, `verfallen` |
| `grund` | Pflicht bei `gesperrt` und `widerrufen` (`CHECK`) |

Der aufgeschobene Constraint-Trigger `sepa_mandat_bankverbindung_pruefen` (an `sepa_mandat_zustand` und `bankverbindung_zustand`) ruft `pruefe_sepa_mandat(id)`: kein Zustand vor der Erteilung, die Bankverbindung gehört dem Zahlungspflichtigen (dem Mitglied), und ein aktives Mandat hat für den ganzen Zeitraum eine gültige Bankverbindung (I5). Darum lässt sich eine genutzte Bankverbindung nicht beenden, solange das Mandat aktiv ist. Die Dienste prüfen am Ende ihrer Transaktion sofort (`App\Lastschrift\Mandatsregeln`). Widerrufen ist endgültig (Dienst); nur ein irrtümlich erfasster Widerruf lässt sich als Korrektur mit Begründung zurücknehmen (`Mandate::widerrufZuruecknehmen`, 21.11.2026): `Zeitreihe::zuruecknehmen` löscht den Widerrufszustand und verlängert den direkt anschließenden Vorgänger, das Änderungsprotokoll hält beides fest. Nicht bei verfallenem Mandat oder gelöschten Bankdaten; I5 prüft die Datenbank wie immer. Kein Index: gelesen nur je Partner und je Bankverbindung, bei Vereinsgröße wenige hundert Zeilen.

#### `sepa_mandat_aenderung`

Migration `2027_04_15_100000_mandat_und_ankuendigung_korrigieren`, Dienst `Mandate::erteilungKorrigieren` (Fachkonzept 8.2, 27.11.2026). Korrektur eines falsch erfassten Erteilungsdatums oder -wegs. Unveränderlich (Trigger `unveraenderlich`, Rechte **anfügen**), protokolliert. Index auf `sepa_mandat_id` (E-47).

| Spalte | Bedeutung |
|---|---|
| `sepa_mandat_id` | das Mandat |
| `erteilt_am_alt`, `erteilt_am` | bisheriger und neuer Erteilungstag; der neue nicht in der Zukunft (Trigger `sepa_mandat_aenderung_pruefen`) |
| `erteilungsweg_alt`, `erteilungsweg` | bisheriger und neuer Weg; mindestens eins der beiden ändert sich (`CHECK`) |
| `begruendung` | Pflicht (`CHECK`) |
| `geaendert_von`, `geaendert_am` | wer, wann |

Der Trigger prüft, dass der alte Wert der Zeile dem gespeicherten entspricht. `sepa_mandat_schuetzen` lässt `erteilt_am` und `erteilungsweg` am Anker nur ändern, wenn in derselben Transaktion (`geaendert_am = now()`) eine passende Zeile entstand, und lehnt ab, wenn danach ein Zustand des Mandats oder eine Beitragsvereinbarung es vor dem neuen Erteilungstag nutzt. Begann der erste Zustand am bisherigen Erteilungstag, verschiebt der Dienst ihn mit (`Zeitreihe::grenzeVerschieben`), nach vorn aber nur, wenn die Bankverbindung dann schon galt (I5); sonst ist das Mandat früher erteilt und erst ab dem bisherigen Tag aktiv. Lastschriftpositionen behalten ihr Erteilungsdatum als Momentaufnahme (`mandat_erteilt_am`).

### Beitragslauf und Forderungen (Fachkonzept 5.4.3, 7.4)

Migration `2026_11_19_140000_create_beitragslauf`, Dienst `App\Beitraege\Beitragslauf`, Seite Beiträge & Lastschrift › Beitragslauf. Die Vorschau wird nicht gespeichert. Erst die Bestätigung schreibt die drei Tabellen. Alle drei sind **unveränderlich** (Trigger `unveraenderlich`, Rechte **anfügen**) und protokolliert. Korrekturen laufen als Gutschrift bzw. Storno des ganzen Laufs (7.10, unten).

#### `beitragslauf`

| Spalte | Bedeutung |
|---|---|
| `beitragsart_id`, `beitragsjahr` | je Beitragsart und Jahr ein nicht stornierter Lauf (Trigger `beitragslauf_einmal_je_jahr`, Migration `2026_11_19_150000_beitragslauf_storno`; Index `beitragslauf_art_jahr_index` für diese Prüfung) |
| `zeitraum` | Beitragsjahr: zwölf Monate ab Beginn des Geschäftsjahres (`verein.geschaeftsjahr_beginn`) |
| `ausgefuehrt_von`, `ausgefuehrt_am` | wer bestätigt hat |
| `parameter` | die Vereinsparameter, mit denen gerechnet wurde (Beitragsmodell, anteilig, Fälligkeit, Geschäftsjahresbeginn) |
| `anzahl_mitgliedschaften` | Abstimmsumme (I66): alle im Jahr aktiven Mitgliedschaften, jede genau einmal |
| `anzahl_forderungen`, `summe` | was entstanden ist |

#### `beitragslauf_position`

Momentaufnahme je Mitgliedschaft (G6), genau eine je Lauf (`beitragslauf_position_einmal`). **Personenbezogen** (VVT V-02).

| Spalte | Bedeutung |
|---|---|
| `gruppe` | `lastschrift`, `ueberweisung`, `bar`, `beitragsfrei`, `problemfall` (`abweichender_zahler` erlaubt der `CHECK` noch für alte Läufe, vergeben wird er nicht mehr) |
| `stichtag` | Beginn des Beitragsjahres oder, bei Eintritt im Jahr, der erste aktive Tag |
| `mitgliedsart_id`, `beitragsvereinbarung_id` | was am Stichtag galt |
| `vereinbarter_betrag`, `mindestbetrag` | Betrag der Vereinbarung (leer = laut Beitragssatz) und Mindestbeitrag |
| `jahresbetrag` | Soll im Jahr nach Anteil bei Eintritt |
| `rhythmus`, `zahlweise`, `schuldner_partner_id`, `sepa_mandat_id`, `befreiungsgrund` | wie am Stichtag vereinbart |
| `hinweise` | Auffälligkeiten (Eintritt, Austritt, I28, Mandat fehlt oder nicht aktiv, keine Vereinbarung) |

#### `forderung`

Das Soll (7.1). **Personenbezogen** (VVT V-02).

| Spalte | Bedeutung |
|---|---|
| `schuldner_partner_id` | wer schuldet: das Mitglied (ein abweichender Zahler ist nur Kontoinhaber-Text, kein Schuldner) |
| `mitgliedschaft_id`, `beitragsart_id` | wofür. Die Leistungsart (Rechnung, 7.9) kommt später als Alternative (I23) |
| `leistungszeitraum` | Zeitraum des Rhythmus, z. B. das Jahr oder ein Quartal |
| `betrag` | größer null |
| `faellig_am` | Beginn des Zeitraums plus `beitrag.faelligkeit_monate`, höchstens im letzten Monat des Zeitraums, nie vor dem Eintritt |
| `entstehungsgrund` | `beitragslauf`, `aufnahme`, `umlage`, `korrektur`, `ruecklastschriftgebuehr`, `rechnung`; `beitragslauf_id` genau bei `beitragslauf` (`CHECK`) |
| `zahlweise`, `sepa_mandat_id` | vorgesehener Zahlweg zur Zeit der Sollstellung, Grundlage für den Lastschriftlauf (8.3); Mandat nur bei Lastschrift (`CHECK`) |
| `bezug` | Text wie „Mitgliedsbeitrag 2027“ oder „Mitgliedsbeitrag 01/2027–03/2027“ |

Indizes `forderung (schuldner_partner_id)` und `forderung (beitragslauf_id)`: Mitgliedskonto und Lastschriftlauf lesen je Schuldner bzw. je Lauf, rund 1.000 Forderungen im Jahr und mehr bei kürzerem Rhythmus. Index `forderung (mitgliedschaft_id)` (Migration `2027_01_18_100000_indizes_nach_messung`): Die Klärungsliste „Beitrag geändert“ (7.6) rechnet das Ist je Mitgliedschaft und Beitragsjahr. Messung siehe Abschnitt Indizes.

#### Storno eines Beitragslaufs und `gutschrift`

Migration `2026_11_19_150000_beitragslauf_storno`, seit E-37 (Migration `2026_12_20_100000_abschluesse_als_spalten`) als einmal setzbare Spalten am Lauf statt Tabelle `beitragslauf_storno`. Dienst `Beitragslauf::stornieren`. `gutschrift` unveränderlich (Trigger `unveraenderlich`, Rechte **anfügen**), beides protokolliert.

| Spalte | Bedeutung |
|---|---|
| `beitragslauf.storniert_am`, `.storniert_von`, `.storno_grund` | wann, wer, warum; einmal setzbar, alle oder keine (`beitragslauf_storno_vollstaendig`); Änderungsart „Korrektur“ im Protokoll |
| `gutschrift.forderung_id`, `.betrag` | mindert die Forderung; eine Gutschrift höchstens so hoch wie der offene Betrag, also Betrag minus Gutschriften minus gültige Zahlungen (Trigger `gutschrift_hoechstens_forderung`, seit Migration `2026_12_10_110000_beitragskorrektur`) |
| `gutschrift.grund` | bei Storno „Storno Beitragslauf: …“ |
| `gutschrift.storno_beitragslauf_id` | der stornierte Lauf, wenn die Gutschrift aus einem Storno stammt (Trigger `gutschrift_storno_pruefen`: der Lauf ist storniert) |
| `gutschrift.beitragskorrektur_id` | gesetzt, wenn die Gutschrift aus einer Erstattung (7.6) stammt; höchstens einer der beiden Anlässe (`gutschrift_ein_anlass`) |
| `gutschrift.erstellt_von`, `.erstellt_am` | wer, wann |

Index `gutschrift (forderung_id)`: der offene Betrag einer Forderung und das Mitgliedskonto lesen die Gutschriften je Forderung.

#### `beitragskorrektur` (Fachkonzept 7.6)

Migration `2026_12_10_110000_beitragskorrektur`, Dienst `App\Beitraege\Beitragskorrekturen`, Seite Beiträge & Lastschrift › Beitrag geändert. Die Entscheidung über einen Klärungsfall: Für Mitgliedschaft, Beitragsart und Beitragsjahr weicht der heute berechnete Beitrag vom erhobenen ab. Unveränderlich (Trigger `unveraenderlich`, Rechte **anfügen**) und protokolliert (Änderungsart „Korrektur“).

| Spalte | Bedeutung |
|---|---|
| `mitgliedschaft_id`, `beitragsart_id`, `beitragsjahr` | der Fall |
| `soll`, `ist` | neu berechnet und erhoben (Forderungen aus Beitragslauf und Korrektur im Jahr minus Gutschriften, Verzichte als angenommen) zur Zeit der Entscheidung; nie gleich |
| `entscheidung` | `nachforderung` (nur bei soll > ist), `erstattung` (nur bei soll < ist) oder `verzicht` |
| `grund` | Pflicht |
| `forderung_id` | die neue Forderung (Entstehungsgrund `korrektur`), genau bei Nachforderung |
| `entschieden_von`, `entschieden_am` | wer, wann |

Eine Erstattung schreibt Gutschriften mit `beitragskorrektur_id` auf die offenen Forderungen des Jahres, jüngste zuerst. Index `beitragskorrektur (mitgliedschaft_id, beitragsart_id, beitragsjahr)`: die Klärungsliste liest die Verzichte je Fall.

### Lastschriftlauf (Fachkonzept 5.4.4, 8.3)

Migration `2026_11_19_160000_create_lastschriftlauf`, Dienst `App\Lastschrift\Lastschriftlaeufe`, Seite Beiträge & Lastschrift › Lastschrift. Die Vorschau wird nicht gespeichert; „Lauf erstellen“ schreibt Kopf, Positionen und das erste Ereignis. Alle drei Tabellen sind **unveränderlich** (Trigger `unveraenderlich`, Rechte **anfügen**) und protokolliert. Der Status ist das letzte Ereignis (Funktion `lastschriftlauf_status`).

#### `lastschriftlauf`

| Spalte | Bedeutung |
|---|---|
| `faelligkeit` | Einzugstermin; beim Erstellen in der Zukunft |
| `auswahl_bis` | Forderungen fällig bis zu diesem Tag |
| `glaeubiger_id`, `name_bei_bank` | Vereinsparameter am Einzugstermin, als Momentaufnahme |
| `anzahl`, `summe` | einziehbare Positionen; größer null |
| `erstellt_von`, `erstellt_am` | wer, wann |

#### `lastschriftlauf_ereignis`

| Spalte | Bedeutung |
|---|---|
| `ereignis` | `erstellt`, `freigegeben`, `verworfen`. Reihenfolge per Trigger `lastschriftlauf_ereignis_pruefen`: zuerst `erstellt`, dann `freigegeben` oder `verworfen`, nach `freigegeben` nur noch `verworfen`, nach `verworfen` nichts. Datei, Einreichung und Gutschrift kommen als weitere Ereignisse dazu |
| `von`, `am` | wer, wann. Bei `freigegeben` nie der Ersteller (I8, I63), außer `ohne_zweitfreigabe` |
| `ohne_zweitfreigabe` | Freigabe war am Einzugstermin abgeschaltet und der Ersteller gab selbst frei; Grundlage der Nachkontrolle (I64). Nur bei `freigegeben` (`CHECK`) |
| `bemerkung` | bei `verworfen` Pflicht (`CHECK`) |

Index `lastschriftlauf_ereignis (lastschriftlauf_id)`: der Status liest das letzte Ereignis je Lauf.

#### `lastschriftlauf_position`

Je Forderung eine Position mit Momentaufnahme (G6). **Personenbezogen mit Bankdaten** (VVT V-02).

| Spalte | Bedeutung |
|---|---|
| `forderung_id` | einmal je Lauf (`UNIQUE`) und in höchstens einem Lauf, der nicht verworfen ist (Trigger `lastschriftposition_einmal`) |
| `sepa_mandat_id`, `mandatsreferenz`, `mandat_erteilt_am`, `sequenz` | Mandat am Einzugstermin; `FRST`, solange das Mandat in keinem freigegebenen Lauf stand und nicht als übernommen-genutzt markiert ist, sonst `RCUR`. Mit dem Vereinsparameter `lastschrift.nur_rcur` (am Einzugstermin) immer `RCUR` |
| `iban_verschluesselt`, `iban_suchwert`, `bic`, `kontoinhaber` | Bankverbindung des Mandats am Einzugstermin; IBAN verschlüsselt mit Suchwert (E-08). Die erneute Prüfung vor der Datei vergleicht Suchwerte (Kontowechsel) |
| `betrag` | offener Betrag: Forderung minus Gutschriften |
| `verwendungszweck` | aus der Vorlage `lastschrift.verwendungszweck`, 1 bis 140 Zeichen (`CHECK`, I67) |

Index `lastschriftlauf_position (forderung_id)`: Auswahl und Trigger prüfen je Forderung, ob sie schon in einem Lauf steht.

Trigger `gutschrift_nicht_im_lastschriftlauf` an `gutschrift`: keine Gutschrift auf eine Forderung in einem erstellten oder freigegebenen Lauf, sonst würde trotz Gutschrift der volle Betrag eingezogen. Ein Beitragslauf lässt sich darum erst stornieren, wenn der Lastschriftlauf verworfen ist.

#### Datei und Einreichung

Migration `2026_11_19_170000_lastschrift_datei`, Dienst `App\Lastschrift\Lastschriftdateien`, Datei `App\Lastschrift\Pain008`. Neue Ereignisse `datei_erzeugt` (nach der Freigabe, mehrmals bis zur Einreichung) und `eingereicht`; danach kein `verworfen` mehr. Spalte `lastschriftlauf_ereignis.tag`: Tag der Einreichung, genau bei `eingereicht` (`CHECK`). `lastschriftdatei` ist unveränderlich (Trigger `unveraenderlich`, Rechte **anfügen**) und protokolliert; der Ausschluss einer Position steht seit E-37 als einmal setzbare Spalten an der Position.

| Spalte | Bedeutung |
|---|---|
| `lastschriftdatei.format` | `pain.008.001.08` oder `pain.008.001.02` (Vereinsparameter `lastschrift.dateiformat`) |
| `lastschriftdatei.nachricht_id` | `FUNDUS-L<Lauf>-D<Nummer>`, eindeutig (`UNIQUE`), höchstens 35 Zeichen |
| `lastschriftdatei.geldkonto_id`, `.iban`, `.bic` | Einzugskonto des Vereins (Girokonto mit IBAN), als Momentaufnahme |
| `lastschriftdatei.anzahl`, `.summe` | was in der Datei steht |
| `lastschriftdatei.inhalt_verschluesselt`, `.sha256` | die Datei selbst, verschlüsselt mit dem `APP_KEY` (sie enthält alle IBANs des Laufs, E-08), und die Prüfsumme des Klartexts. Im Änderungsprotokoll steht der Inhalt nur als „(geschützt)“; die Bankdaten sind schon an den Positionen protokolliert |
| `lastschriftdatei.erzeugt_von`, `.erzeugt_am` | wer, wann |
| `lastschriftlauf_position.ausgeschlossen_am`, `.ausgeschlossen_von`, `.ausschlussgrund` | wann, wer, warum die Position bei der erneuten Prüfung herausfiel (I46); einmal setzbar, nur vor der Einreichung eines freigegebenen Laufs (Trigger `lastschriftposition_ausschluss_pruefen`) |

Funktion `lastschriftposition_bindet(position)`: eine Position hält ihre Forderung fest, solange ihr Lauf nicht verworfen, sie nicht ausgeschlossen und ihre Zahlung nicht aufgehoben ist (Migration `2026_11_19_180000_create_zahlung`). Auswahl, `lastschriftposition_einmal` und `gutschrift_nicht_im_lastschriftlauf` (jetzt bis einschließlich „eingereicht“) rechnen damit. Index `lastschriftdatei (lastschriftlauf_id)`: Seite und Einreichung lesen die letzte Datei je Lauf.

### Zahlungen (Fachkonzept 7.5, 8.3 Schritt 7, I47, E-34)

Migration `2026_11_19_180000_create_zahlung`, Dienst `App\Lastschrift\Sammelgutschriften`. Neues Ereignis `gutgeschrieben` nach `eingereicht`; der Trigger lässt es erst zu, wenn jede eingezogene Position eine Zahlung hat. `zahlung` ist unveränderlich bis auf die einmal setzbare Aufhebung (E-37: Trigger `einmal_setzen`, Rechte **anfügen** plus UPDATE nur auf diese Spalten) und protokolliert.

| Spalte | Bedeutung |
|---|---|
| `zahlung.forderung_id`, `.betrag` | was bezahlt wird; je Forderung zusammen höchstens Betrag minus Gutschriften minus andere Zahlungen (Trigger `zahlung_pruefen`) |
| `zahlung.kontoumsatz_id` | woher das Geld kam; nur Eingänge, je Umsatz zusammen höchstens sein Betrag (Trigger) |
| `zahlung.zahlweg` | `lastschrift`, `ueberweisung`, `bar` |
| `zahlung.lastschriftlauf_position_id` | genau bei Lastschrift (`CHECK`), höchstens eine Zahlung je Position (`zahlung_position_einmal`), nur aus einem eingereichten Lauf |
| `zahlung.zugeordnet_von`, `.zugeordnet_am` | wer, wann |
| `zahlung.aufgehoben_am`, `.aufgehoben_von`, `.aufhebungsgrund` | Aufhebung (falsch zugeordnet, Rücklastschrift), einmal setzbar, alle oder keine (`zahlung_aufhebung_vollstaendig`); die Forderung ist danach wieder offen. Bis E-37 Tabelle `zahlung_aufhebung` |

Indizes `zahlung (forderung_id)` und `zahlung (kontoumsatz_id)`: Mitgliedskonto und offener Betrag lesen je Forderung, die Prüfung „höchstens der Umsatz“ je Umsatz.

### Rücklastschriften (Fachkonzept 8.4)

Migration `2026_11_19_190000_create_ruecklastschrift`, Dienst `App\Lastschrift\Ruecklastschriften`. Unveränderlich (Trigger `unveraenderlich`, Rechte **anfügen**) und protokolliert.

| Spalte | Bedeutung |
|---|---|
| `lastschriftlauf_position_id` | die zurückgegebene Position, höchstens einmal (`UNIQUE`) |
| `zahlung_id` | die aufgehobene Zahlung genau dieser Position, höchstens einmal (`ruecklastschrift_zahlung_einmal`, Trigger `ruecklastschrift_pruefen`); dadurch ist die Forderung wieder offen und die Position hält sie nicht mehr. Bis E-37 `zahlung_aufhebung_id` |
| `grund_code`, `grund` | Rückgabegrund der Bank (ISO-20022-Code wie `AC04`, `MD06`) und Klartext |
| `rueckgabetag` | Tag der Rückgabe, nicht vor dem Einzugstermin |
| `kontoumsatz_id` | die Rückbuchung auf dem Vereinskonto, falls schon erfasst; eine Abbuchung (Trigger), höchstens einmal (`UNIQUE`) |
| `mandat_gesperrt` | ob das Mandat ab dem Rückgabetag gesperrt wurde |
| `bemerkung`, `erfasst_von`, `erfasst_am` | Notiz, wer, wann |

**Mitteilung an den Zahler** (4.12.2026): Migration `2027_04_30_100000_ruecklastschrift_mitteilung`, Dienst `App\Lastschrift\Ruecklastschriftmitteilungen`. `ruecklastschrift_mitteilung` (anfügen, unveränderlich, protokolliert) verknüpft eine Rücklastschrift mit der Nachricht, die sie dem Zahler mitteilt: `ruecklastschrift_id`, `nachricht_id`, Primärschlüssel aus beiden, Index auf `nachricht_id`. Ein Schreiben kann mehrere Rücklastschriften eines Zahlers nennen; ist es im Ausgang verworfen, zählt es nicht, und derselbe Fall darf erneut angeschrieben werden (darum eine angefügte Zuordnung statt einer einmal setzbaren Spalte, E-37). Der Trigger `ruecklastschrift_mitteilung_pruefen` lässt nur Nachrichten des Zwecks `ruecklastschrift` zu. Das Anschreiben setzt eine `mahnsperre` für `lastschrift.ruecklastschrift_mahnsperre_tage` Tage, wenn in der Zeit noch keine gilt.

### Abschluss eines Lastschriftlaufs (Fachkonzept 8.3 Schritt 9, 8.5)

Migration `2026_11_19_200000_lastschriftlauf_abschluss`, Dienst `App\Lastschrift\Lastschriftlaeufe::abschliessen`. Keine neue Tabelle. Neues Ereignis `abgeschlossen` nach `gutgeschrieben`; `lastschriftlauf_ereignis.tag` ist jetzt genau bei `eingereicht` und `abgeschlossen` gesetzt (`CHECK lastschriftlauf_ereignis_tag_bei_einreichung_und_abschluss`). Der Trigger `lastschriftlauf_ereignis_pruefen` lässt den Abschluss frühestens 56 Tage (acht Wochen Widerspruchsfrist, § 675x BGB) nach dem Einzugstermin zu. Bis dahin gilt eine Lastschriftzahlung im Mitgliedskonto als vorläufig.

### Guthaben (Fachkonzept 7.10, 7.5)

Migration `2026_11_19_220000_create_guthaben`, Dienst `App\Beitraege\Guthaben`. Unveränderlich bis auf die einmal setzbare Aufhebung (E-37) und protokolliert.

| Spalte | Bedeutung |
|---|---|
| `guthaben.partner_id`, `.kontoumsatz_id`, `.betrag` | der Teil eines gebuchten Eingangs, den keine Forderung braucht, als Guthaben des Zahlers; Eingänge plus Zahlungen ohne Guthaben zusammen höchstens der Betrag des Umsatzes (Trigger `guthaben_pruefen`) |
| `guthaben.bemerkung`, `.angelegt_von`, `.angelegt_am` | Anlass, wer, wann |
| `guthaben.aufgehoben_am`, `.aufgehoben_von`, `.aufhebungsgrund` | Aufhebung, einmal setzbar, nur solange nichts verrechnet ist (Trigger `guthaben_aufhebung_pruefen`). Bis E-37 Tabelle `guthaben_aufhebung` |
| `zahlung.guthaben_id` | eine Verrechnung: Zahlung aus demselben Eingang wie das Guthaben, nur für Forderungen desselben Partners, zusammen höchstens der Rest (Trigger `zahlung_pruefen`); nie bei Lastschrift (`CHECK zahlung_guthaben_nicht_bei_lastschrift`) |

Funktionen `kontoumsatz_vergeben(umsatz)` (Zahlungen ohne Guthaben plus gültige Guthaben, ohne Aufgehobenes) und `guthaben_rest(guthaben)` (Betrag minus gültige Verrechnungen, 0 wenn aufgehoben). Indizes `guthaben (partner_id)` (Mitgliedskonto, Vorschläge je Partner), `guthaben (kontoumsatz_id)` (Prüfung je Umsatz) und `zahlung (guthaben_id)` teilweise (Rest je Guthaben).

### Vorabankündigung (Fachkonzept 8.3 Schritt 4, 5.4.4)

Migration `2026_11_19_230000_create_vorabankuendigung`, Dienst `App\Lastschrift\Vorabankuendigungen`. Unveränderlich (Trigger `unveraenderlich`, Rechte **anfügen**) und protokolliert.

| Spalte | Bedeutung |
|---|---|
| `lastschriftlauf_id`, `sepa_mandat_id` | je Lauf und Mandat höchstens eine, im Ausgang verworfene nicht mitgezählt (Trigger `vorabankuendigung_einmal`); nur, solange der Lauf `freigegeben` oder `datei_erzeugt` ist (Trigger `vorabankuendigung_pruefen`). `lastschriftlauf_id` ist leer bei der Mandatsbestätigung aus der Aufnahme (siehe unten) |
| `bankverbindung_id` | die des Mandats am Termin (Trigger) |
| `art` | `einzeln` oder `dauer` (Vereinsparameter `lastschrift.dauerankuendigung`) |
| `betrag`, `termin` | Summe der bindenden Positionen des Mandats im Lauf und Einzugstermin des Laufs (Trigger) |
| `angekuendigt_am` | Tag der Ankündigung, nicht nach dem Termin (`CHECK`) |
| `kanal`, `ziel` | Ergebnis der Kanalwahl (Zweck `vorabankuendigung`); Ziel ist E-Mail-Adresse oder Anschrift, beim Portal leer (`CHECK`). Kanal `anders` (Migration `2027_02_12_100000_anders_erledigt`, 23.11.2026): Die Kasse hat selbst informiert (`Vorabankuendigungen::andersVermerken`); Ziel ist dann der Weg aus `App\Kommunikation\AndererWeg` („persönlich“ usw.) |
| `nachricht` | Text als Momentaufnahme, wenn keine Nachricht verknüpft ist. Mit `nachricht_id` leer: Der Wortlaut steht dann nur an der Nachricht (CHECK `vorabankuendigung_mit_wortlaut`; ältere Zeilen tragen noch eine Kopie des Stands beim Erzeugen) |
| `vermerkt_von`, `vermerkt_am` | wer, wann |

Eine Dauerankündigung deckt einen späteren Lauf ab, wenn sie die letzte Ankündigung des Mandats aus einem früheren Lauf ist und Betrag, Tag und Monat des Termins und Bankverbindung gleich sind (Dienst, nicht Datenbank, weil es eine Auswahl ist und keine Integritätsregel). Index `vorabankuendigung (sepa_mandat_id)`: diese Prüfung liest je Mandat die letzte Ankündigung.

**Korrektur einer Ankündigung** (Migration `2027_04_15_100000_mandat_und_ankuendigung_korrigieren`, `Vorabankuendigungen::korrigieren`, Fachkonzept 8.3; 27.11.2026): Tabelle `vorabankuendigung_aenderung` mit `vorabankuendigung_id`, `angekuendigt_am`, `kanal`, `ziel` (wie oben, beim Portal leer, `CHECK`), `begruendung` (Pflicht), `geaendert_von`, `geaendert_am`. Unveränderlich, Rechte **anfügen**, protokolliert, Index auf `vorabankuendigung_id`. Die Ankündigung bleibt, wie sie vermerkt wurde; Anzeige und Stand des Mandats nehmen die jüngste Korrektur. Der Trigger `vorabankuendigung_aenderung_pruefen` verlangt ein Datum vor dem Termin und nicht in der Zukunft.

**Ankündigung ohne Lauf** (Migration `2027_01_14_100000_mandatsbestaetigung_bei_aufnahme`, Fachkonzept 8.1, 8.3 Schritt 4; 20.11.2026): Die Begrüßung mit Mandatsbestätigung bei der Aufnahme (`App\Mitglieder\Aufnahme`, Kommunikationszweck `mandatsbestaetigung`) nennt Betrag und ersten Termin und wird als Dauerankündigung ohne Lauf vermerkt (`Vorabankuendigungen::ohneLaufVermerken`). `CHECK vorabankuendigung_ohne_lauf_nur_dauer`: ohne Lauf nur `art = 'dauer'`. Der Trigger verlangt dann ein Beitragsmandat, das am Termin erteilt und aktiv ist und genau diese Bankverbindung hat; den Betrag (Jahresbeitrag der Vereinbarung) prüft der Dienst. Für die Abdeckung eines späteren Laufs zählt sie wie eine Dauerankündigung aus einem früheren Lauf.

**Bestätigung eines Mandats** (Migration `2027_01_30_100000_mandat_bestaetigung`, Fachkonzept 8.2, 8.3 Schritt 4; 21.11.2026): neuer Kommunikationszweck `mandat_bestaetigung` (Pflichtkommunikation, keine Einwilligung, E-Mail oder Brief) für die Bestätigung eines Mandats, das in der Partneransicht erfasst wird (`App\Lastschrift\Mandatsbestaetigungen`). Zahlt am ersten erreichbaren Fälligkeitstag eine Beitragsvereinbarung jährlich über das Mandat (`Vorabankuendigungen::beitragseinzug`), wird sie wie die Begrüßung als Dauerankündigung ohne Lauf vermerkt; sonst nicht. Keine neue Tabelle. Den Stand je Mandat für die Partneransicht liefert `Vorabankuendigungen::standFuerMandat` mit derselben Regel wie der Lauf.

**Verfall übernommener Mandate** (Migration `2027_01_31_100000_mandatsverfall_uebernahme`, Fachkonzept 6.5, 8.2; 21.11.2026): `sepa_mandat_verfaellt_am(mandat)` rechnet bei übernommenen Mandaten mit `uebernahme_genutzt = false` (Lastschrift ohne Referenz im Altsystem, doppelte Referenz, nach dem letzten Lauf unterschrieben) ohne Nutzung in Fundus ab dem späteren Tag aus `erteilt_am` und der Anlage (`angelegt_am`, Berlin), nicht mehr ab `erteilt_am`. Anlass: ein 2020 unterschriebenes, im Altsystem eingezogenes Mandat galt sofort als verfallen. Der Anker bleibt unverändert, keine neue Tabelle.

### Mandatsverfall (Fachkonzept 8.2)

Migration `2026_11_19_235000_mandatsverfall`, keine neue Tabelle. Funktionen `sepa_mandat_letzte_nutzung(mandat)` (Einzugstermin der letzten eingereichten, nicht ausgeschlossenen Lastschriftposition, sonst `uebernahme_letzte_nutzung`; leer, wenn nie genutzt) und `sepa_mandat_verfaellt_am(mandat)` (letzte Nutzung, sonst `erteilt_am`, plus 36 Monate; Regelwerkswert, fest; für übernommene Mandate ohne bekannte Nutzung siehe `2027_01_31_100000_mandatsverfall_uebernahme`). Trigger `lastschriftposition_mandat_nicht_verfallen`: keine Position, deren Einzugstermin am oder nach dem Verfallstag liegt. Den Status `verfallen` setzt `App\Lastschrift\Mandate::verfallVermerken()` ab dem Verfallstag; der Lastschriftlauf ruft es beim Erstellen auf. Index `lastschriftlauf_position (sepa_mandat_id)`: letzte Nutzung je Mandat (Auswahl, Beitragslauf, Prüfung beim Einfügen).

## Indizes

Grundsatz: Indizes dort, wo sie Integrität sichern oder eine tatsächliche Abfrage messbar schneller machen, und **auf jedem Fremdschlüssel**, außer auf Benutzerkonten und Kataloge (E-47, seit 25.11.2026). Darüber hinaus nichts vorsorglich, denn jeder Index kostet bei jedem Schreiben.

**Fremdschlüssel (E-47, Migration `2027_03_30_110000_fremdschluessel_indizes`):** Jeder Fremdschlüssel hat einen Index, dessen erste Spalten seine Spalten sind. Ohne ihn liest jede Abfrage „alle Zeilen zu diesem Partner, Dokument, Antrag …“ die ganze Kindtabelle, und Löschen oder Ändern einer Elternzeile prüft die Kinder per Seq Scan. Die Messung vom 20.11.2026 (unten) fand bei Vereinsgröße nur zwei langsame Stellen; die übrigen Indizes kommen als Vorsorge für wachsende Tabellen und damit niemand je Fremdschlüssel neu abwägen muss (Entscheidung Audit B-11). Die Migration legte 144 Indizes an, vor allem für Verweise auf Partner (41), Beschluss, Dokument, Antrag, Projekt, Mandat und Mitgliedschaft. **Ausgenommen** sind Verweise auf `users` (reine Herkunftsangaben wie `erstellt_von`, `festgeschrieben_von`; Konten werden nie gelöscht) und auf Kataloge (`App\Support\Datenbank\Fremdschluesselindizes::OHNE_INDEX`: Arten, Klassen, Zwecke, Stufen, Rechte und Rollen, Parameterdefinitionen, Geldkonten, Gremien, Ämter). Eine neue Migration mit Fremdschlüssel legt den Index mit an; `SchemaInvariantenTest::jeder_fremdschluessel_hat_einen_index` meldet jeden fehlenden. Die Abschnitte unten beschreiben den Stand vor E-47 und die Messungen; wo sie „bleibt ohne Index“ sagen, gilt das nur noch für Verweise auf Konten und Kataloge.

**Schon durch Constraints vorhanden:** Primärschlüssel und `UNIQUE` (z. B. Partnernummer, Belegnummernkreis, Rollen- und Rechteschlüssel). Jede Sperre gegen überlappende Gültigkeit (`UNIQUE (…_id, gueltig WITHOUT OVERLAPS)`) ist ein GiST-Index mit dem Anker vorn. Er deckt damit alle Stichtagsabfragen der Art `…_id = ? and gueltig @> ?` ab, also auch Personenname, Anschrift-Zustand und E-Mail-Zustand.

**Fremdschlüssel:** PostgreSQL legt dafür keinen Index an. Stand 17.11.2026 hatten 14 Fremdschlüssel keinen. Indiziert sind die drei, über die Partnerliste und Suche laufen (Migration `2026_11_17_150000_partner_indizes`):

| Index | Messung (1.005 Partner, ein Viertel mit Namensverlauf, EXPLAIN ANALYZE) |
|---|---|
| `anschrift (partner_id)`, `email_adresse (partner_id)`, `telefonnummer (partner_id)` | Partnerliste, erste Seite sortiert: 228 ms → 16 ms. Suche „schmi“: 231 ms → 24 ms. Ohne Index liest jede Listenzeile die ganze Anschrift- und E-Mail-Tabelle (Seq Scan). |
| `mitgliedschaft (partner_id)` | Mitgliedschaften eines Partners (Partneransicht) und der Trigger „eine laufende Mitgliedschaft je Partner“, der bei jedem Statuswechsel sucht (Migration `2026_11_17_160000_create_mitgliedschaft`). |
| `belegverknuepfung (buchung_id)` | Festschreiben (Trigger `buchung_belegpflicht`) und die Spalte „Beleg“ im Kassenbuch suchen die Belege einer Buchung. `beleg_id` deckt schon `UNIQUE (beleg_id, buchung_id)` ab, `beleg.dokument_id` der einfache Index `beleg_dokument_index` (seit Migration `2027_03_12_100000_beleg_ersetzen` an Stelle des `UNIQUE`). |
| `rueckfrage_antwort_anlage (antwort_id)` | Die Antragsakte und die Antwortseite lesen die Anlagen einer Antwort zusammen; die Tabelle bleibt klein (höchstens zehn Anlagen je Antwort). |
| `dokument_bezug (antrag_id)`, `formulareingang_anlage (entwurf_id)`, `formulareingang_anlage (eingang_id)` | Antragsakte: Dokumente eines Antrags (wie die anderen Ziele von `dokument_bezug`); Anlagen eines Entwurfs bzw. Eingangs beim Anzeigen, Einreichen und Aufräumen. Beide Tabellen bleiben klein (einige Dutzend Entwürfe, höchstens zehn Anlagen je Entwurf), der Index sichert vor allem das schnelle Löschen über den Fremdschlüssel. |
| `dokument (dokumentklasse)`, `dokument_bezug (partner_id)`, `dokument_bezug (mitgliedschaft_id)` | Die Dokumentliste schränkt jede Abfrage auf die sichtbaren Arten ein; Partner- und Mitgliedsansicht zeigen die Dokumente eines Objekts (11.7 „am Objekt sichtbar“). Gemessen wird, sobald es Dokumente in Vereinsgröße gibt (einige tausend im Jahr). |

`notiz.partner_id` bleibt ohne Index: Die Partneransicht liest die Notizen eines Partners, das sind wenige Zeilen in einer kleinen Tabelle (beim Beispielverein vor allem die Hinweise aus dem Altsystem). Gemessen wird, sobald Notizen im Alltag in Vereinsgröße anfallen.

Bewusst **ohne** Index bleiben Fremdschlüssel auf kleine Kataloge und Stammdaten, die nie in großer Zahl gelesen werden: `rolle_recht.recht`, `rolle_zuweisung.rolle`, `.beantragt_von`, `.entschieden_von`, `eroeffnungssaldo.geldkonto_id`, `buchungskategorie_zustand.standard_sphaere`, `.standard_aufteilungsschluessel_id` `mitgliedschaft_mitgliedsart.mitgliedsart_id` (Katalog mit einer Handvoll Arten) und die vier Spalten von `kassenbuch_zuordnung` (Zuordnung alter Excel-Werte, einige Dutzend Zeilen). Ein Index hilft dort nur beim Löschen eines Katalogeintrags, und das kommt praktisch nicht vor.

**Altdatenimport (Migration `2027_01_01_100000_import_tempo`):** Der Import läuft in einer Transaktion; darin kennt die Datenbank die neuen Zeilen nicht in ihrer Planerstatistik und plant die Prüfregeln (z. B. `pruefe_eine_mitgliedschaft_je_partner`) für leere Tabellen. Gemessen mit 1.000 erfundenen Mitgliedern im Probelauf: 150 s ohne Maßnahmen, 72 s mit dem Index `bankverbindung (partner_id)` (die IBAN-Dubletten-Prüfung wuchs von 0,1 s auf fast 1 s je 330 Zeilen) und der Funktion `import_statistik_aktualisieren()`. Sie führt `ANALYZE` für `mitgliedschaft`, `mitgliedschaft_status`, `bankverbindung` und `bankverbindung_zustand` aus; der Import ruft sie alle 100 Zeilen auf. `SECURITY DEFINER`, ohne Parameter, ändert keine Daten; die Anwendung selbst hat kein `ANALYZE` (E-06). Zusätzlich setzt der Import zu Beginn seiner Transaktion `SET LOCAL enable_seqscan = off` (19.11.2026): Die Fremdschlüssel-Prüfungen (z. B. `anschrift` → `partner`) plante PostgreSQL bei veralteter Statistik als Seq Scan und behielt den Plan für die Sitzung; nachgestellt stieg die Zeit je 200 Partner von 26 auf 118 ms, mit der Einstellung blieb sie bei 15 ms. Die Einstellung endet mit der Transaktion. Dritte Bremse (19.11.2026): offene Savepoints. Laravel gibt den Savepoint einer verschachtelten Transaktion nicht frei, im Import blieben so rund 12 Subtransaktionen je Mitglied gestapelt, und PostgreSQL ging bei jeder selbst geschriebenen Zeile den Stapel durch (Profil: `TransactionIdIsCurrentTransactionId`). Mit 1.000 erfundenen Mitgliedern dauerte `select count(*) from mitgliedschaft` am Ende 350 ms und ein `ANALYZE` 700 ms, das letzte Päckchen der Mandate 2,8 s statt 1,3 s. Mit `App\Support\Datenbank\SavepointFreigabe` (`RELEASE SAVEPOINT` nach jedem verschachtelten Ende, siehe [architektur.md](architektur.md) › Grundsätze im Code) sind es 7 ms, 2 ms und gleichbleibend rund 1 s; der ganze Probelauf braucht 42 s statt 68 s.

**Kassenbuch:** `kontoumsatz.geldkonto_id` deckt die Sperre `kontoumsatz_einmal_eingelesen (geldkonto_id, importschluessel)` ab, `buchung_kontoumsatz` hat über den Primärschlüssel und `buchung_kontoumsatz_kontoumsatz_id_index` beide Richtungen indiziert (der Index ersetzt seit dem Storno die frühere `UNIQUE`-Sperre; Trigger und Klärungsliste suchen je Umsatz). `buchung_zeile (buchung_id)` ist seit der Messung vom 20.11.2026 indiziert (unten). Die Katalog-Fremdschlüssel der Buchungszeile (`buchungskategorie_id`, `sphaere`, `aufteilungsschluessel_id`) bleiben ohne Index wie die anderen Kataloge.

**Gleiche Datei (Migration `2027_03_09_100000_buchung_beschreibung`):** `dokument_version (sha256)`. Dokumentliste, Buchungsliste und Buchungsansicht suchen je Zeile Versionen mit demselben Fingerabdruck (Join `sha256 = sha256`), der Hinweis beim Hochladen sucht nach einem Wert. Gemessen am 24.11.2026 mit 24.000 erfundenen Versionen (20.000 Dokumente, einige Jahre Vereinsbetrieb), Abfrage von `Dokumente::gleicheDateien` für eine Seite mit 50 Dokumenten, `EXPLAIN ANALYZE` ohne JIT: ohne Index 3,4 ms (die ganze Tabelle wird je Seite gelesen, Seq Scan, wächst mit jeder Datei), mit Index 0,2 bis 0,5 ms (Index Scan je Version).

**Änderungsprotokoll (Migration `2027_05_08_100000_protokoll_benutzer_index`):** `aenderungsprotokoll_benutzer (benutzer_id, lfd_nr)`. Die Kachel „Zuletzt bearbeitet“ der Startseite sucht die letzten 300 Einträge des angemeldeten Kontos (`App\Protokoll\ZuletztBearbeitet`). Ohne Index las sie das ganze Protokoll, das nie kleiner wird: 16 ms bei 46.000 Einträgen, mit Index 0,02 ms (Messung 22.12.2026). `benutzer_id` verweist zwar auf ein Konto, hier sucht aber eine Abfrage danach.

**Suche:** Die Suche mit `ilike '%…%'` über Namen samt früheren Namen, Ort, PLZ und E-Mail braucht bei Vereinsgröße keinen Trigramm-Index (`pg_trgm`). Nachgemessen am 20.11.2026 mit Mitgliedschaften, Beiträgen und Kassenbuch (unten): Suche „schmi“ in Partner- und Mitgliederliste und „Thiel“ in Kassenbuch und Kontoumsätzen, keine Abfrage über 18 ms. Jeder neue Fremdschlüssel, über den eine Liste oder ein Bericht läuft, bekommt einen Index, mit Messung hier.

### Messung vom 20.11.2026 (Audit B-11)

Anlass: Das Audit vom 20.11.2026 zählte 183 Fremdschlüssel ohne Index und empfahl, mit Daten aus mehreren Jahren zu messen, bevor indiziert wird.

**Daten:** erfunden, über die echten Dienste erzeugt (Partnerverwaltung, Mitgliederverwaltung, Mandate, Beitragsvereinbarungen, Beitragslauf, Kontoumsätze, Buchungen, Zahlungsabgleich), also mit Prüfregeln und Änderungsprotokoll wie im Betrieb: 1.012 Partner (ein Viertel mit Umzug, ein Zehntel mit Namensänderung), 1.006 Mitgliedschaften, 666 Mandate, Beitragsläufe 2022 bis 2026 mit 4.782 Forderungen, 4.049 Zahlungen, 3.492 Kontoumsätze und 3.400 Buchungen (rund 700 im Jahr), 44.242 Zeilen im Änderungsprotokoll. Danach `ANALYZE`, wie es Autovacuum im Betrieb tut. Nicht dabei: Lastschriftläufe (die Mandate der erfundenen Mitglieder waren nach 36 Monaten ohne Nutzung verfallen), Gutschriften, Belege, Dokumente; deren Fremdschlüssel sind schon indiziert oder bleiben klein.

**Vorgehen:** PostgreSQL 18 mit `auto_explain` (`log_min_duration = 3ms`, `log_analyze`, `log_nested_statements`). 35 Seiten der Verwaltung als Kasse und Administrator aufgerufen: Startseite mit Arbeitslisten, Partner- und Mitgliederliste mit und ohne Suche, Partneransicht in allen Reitern, Beiträge, Zahlungseingänge, Mahnungen, „Beitrag geändert“, Beitragslauf (Prüfpunkte und Soll-Liste), Lastschrift, Kassenbuch, Kontoumsätze, Belege, Kataloge, Vorstand. Dazu ein Beitragslauf und das Festschreiben als schreibende Vorgänge. Gesucht wurden Pläne, die eine große Tabelle je Zeile ganz lesen (Seq Scan mit vielen Schleifen). Die Werte unten sind `EXPLAIN ANALYZE` derselben Abfrage, jeweils der Median aus drei Läufen ohne JIT.

| Index | Abfrage | ohne Index | mit Index |
|---|---|---|---|
| `forderung (mitgliedschaft_id)` | Ist je Mitgliedschaft für ein Beitragsjahr (`Beitragskorrekturen`, Klärungsliste „Beitrag geändert“) | 830 ms | 8 ms |
| `buchung_zeile (buchung_id)` | Kassenbuch, erste Seite: Summe und Sphären der 50 angezeigten Buchungen | 12 ms | 1 ms |

Die Klärungsliste rechnet jedes Beitragsjahr, für das es einen Lauf gibt, und sie läuft auf der Startseite, im Reiter „Beitrag geändert“ und in den Prüfpunkten des Beitragslaufs. Ganze Seite (mit PHP und Oberfläche, `artisan serve`): Startseite 5,1 s → 2,5 s, „Beitrag geändert“ 4,2 s → 1,5 s, Beitragslauf › Prüfpunkte 5,8 s → 1,7 s. Ohne Index wächst die Zeit mit jedem Beitragsjahr und jedem Mitglied (je Jahr Mitglieder × Forderungen).

**Gemessen und ohne Index gelassen:**

- Die übrigen Listen bleiben bei dieser Datenmenge unter 25 ms je Abfrage; ihre Pläne nutzen vorhandene Indizes (Gültigkeitssperren, `anschrift (partner_id)`, `zahlung (forderung_id)`, `bankverbindung (partner_id)`).
- `kontoumsatz.kontoauszug_id` wird nur geschrieben, nie gesucht; Kontoauszüge werden nie gelöscht.
- `buchung_zeile.partner_id` und `.projekt_id`: Keine Abfrage sucht nach dem Partner einer Buchungszeile; die Projektliste summiert je Projekt, bei einer Handvoll Projekten genügt der Seq Scan. Wieder messen, wenn Projekte in größerer Zahl gebucht werden.
- `beitragslauf_position` (Mitgliedschaft, Mandat, Vereinbarung, Schuldner): Die Momentaufnahme wird nur je Lauf gelesen (`UNIQUE (beitragslauf_id, mitgliedschaft_id)`).
- Fremdschlüssel auf `users` (`zugeordnet_von`, `festgeschrieben_von` usw.): reine Herkunftsangaben, Konten werden nicht gelöscht.

**Was kein Index löst:** Drei Abfragen lesen bewusst alle Zeilen und wachsen darum linear. Die offenen Forderungen für Mahnungen und Zahlungsabgleich (52 bis 68 ms bei 4.800 Forderungen; filtert auf den berechneten offenen Betrag), die Namen aller Partner für die Soll-Liste (22 ms) und die Grundlagen des Beitragslaufs (8 bis 12 ms). Auf der Startseite laufen sie mehrfach, weil jede Arbeitsliste und jedes Beitragsjahr sie neu rechnet; dort steckt der Rest der 2,5 s. Abhilfe wäre ein Zwischenspeicher je Anfrage, kein Index. Wieder messen, wenn es rund 10.000 Forderungen gibt.

## Zentrale Abfragefunktionen (E-53, Analyse 2.12.2026)

Fragen, die an vielen Stellen gestellt werden, beantwortet die Datenbank einmal. Vorher standen sie als Handabfragen mit abweichenden Regeln im Code (offener Betrag 18-mal, Anschrift 10-mal, E-Mail rund 19-mal). Die Anwendung darf die Funktionen ausführen (`EXECUTE`) bzw. die Sicht lesen (E-23). `HandabfragenTest` meldet neue Handabfragen; Ausnahmen (Schreiben, ganze Geschichte, eine bestimmte Zeile) stehen dort mit Grund.

| Funktion / Sicht | Migration | Ergebnis |
|---|---|---|
| `forderung_stand` (Sicht) | `2027_04_26_120000_forderung_stand` | je Forderung `forderung_id`, `gutgeschrieben`, `gezahlt` (ohne aufgehobene Zahlungen), `ausgebucht` (nur wirksame Ausbuchung), `ausbuchung` (`wirksam`, `wartet` oder leer), `offen_vor_ausbuchung`, `offen` (Betrag minus Gutschriften, Zahlungen und wirksame Ausbuchung) und `laufstatus` (Status des Lastschriftlaufs, der die Forderung gerade hält: `erstellt` bis `eingereicht`, sonst leer). Eine wartende Ausbuchung mindert `offen` nicht; Mahnung und Lastschriftlauf lassen solche Forderungen liegen (Fachkonzept 7.10, 2.12.2026). |
| `partner_anschrift(p_partner_id, p_stichtag, p_zweck = 'post')` | `2027_04_26_130000_partner_anschrift` | alle Anschriften am Tag mit `rang`, `anschrift_id`, `anschrift_zustand_id`, `art`, `c_o`, `strasse`, `hausnummer`, `adresszusatz`, `plz`, `ort`, `land`; `rang = 1` ist die geltende. Reihenfolge: Post-, Wohn-, Rechnungsanschrift (2.12.2026); Zweck `rechnung`: Rechnungsanschrift zuerst; Zweck `wohn`: Wohnanschrift zuerst (Statistik nach Wohnort). Gleiche Art mehrfach: die neueste zuerst. |
| `partner_email(p_partner_id, p_stichtag)` | `2027_04_26_140000_partner_email` | alle E-Mail-Adressen am Tag mit `rang`, `email_adresse_id`, `email_adresse_zustand_id`, `adresse`, `bestaetigt_am`, `unzustellbar_seit`, `zustellbar`; `rang = 1` ist die Versandadresse der Kanalwahl: zustellbare vor unzustellbaren, bestätigte vor unbestätigten, dann die neueste (Fachkonzept 11.1). |
| `partner_zur_email(p_adresse, p_stichtag)` | `2027_04_26_140000_partner_email` | `partner_id`, `email_adresse_id` aller Partner, denen die Adresse am Tag gehört (ohne Rücksicht auf Groß-/Kleinschreibung und Leerzeichen am Rand) |
| `sepa_mandat_am(p_stichtag)` | `2027_04_26_150000_sepa_mandat_am` | je Mandat mit Zustand am Tag `sepa_mandat_id`, `partner_id`, `zweck`, `mandatsreferenz`, `erteilt_am`, `status`, `bankverbindung_id`, `verfaellt_am` (aus `sepa_mandat_verfaellt_am`) und `nutzbar` (Status „aktiv“ und Tag vor dem Verfallstag, Fachkonzept 8.2) |
| `partner_rollen_am(p_stichtag)` | `2027_05_05_120000_partnerrollen` | alle Rollen aller Partner am Tag mit `partner_id`, `rolle`, `bezeichnung`, `abgeleitet`, `reihenfolge`: abgeleitet `organisation` (Partnertyp), `mitglied` (`mitgliedschaft_am(…).mitglied`), `vorstand` (Amt im Gremium der Art `vorstand`), dazu die gepflegten aus `partner_rolle` ([Partnerrollen](#partnerrollen-fachkonzept-52-migration-2027_05_05_120000_partnerrollen)). |
| `nachricht_stand(p_nachricht_id, p_heute, p_versuche)` | `2027_04_27_100000_ausgehende_post_zusammenlegen` | eine Zeile je Nachricht: `stand` (wo die Post gerade ist, vom Ausgang bis „zur Post“ oder „unzustellbar“), `stand_am`, `fehlversuche`, `versendet_am`; `p_versuche` ist die Zahl der Versuche, ab der ein Fehlschlag endgültig ist. Aufruf per `cross join lateral` (Postausgang, Eingang des Kontaktformulars) |

**Bauart:** Tabellenfunktionen `LANGUAGE sql STABLE` ohne eigenes `search_path` mit Tabellen samt Schema, bzw. eine normale Sicht. Beides bettet PostgreSQL in die aufrufende Abfrage ein (geprüft in `AbfragefunktionenTest`: kein „Function Scan“ im Plan); Spalten, die die Abfrage nicht liest, rechnet er nicht aus. Die geltende Zeile holt man mit `left join lateral partner_anschrift(p.id, ?) a on a.rang = 1`; der Planer bricht dann nach der ersten Zeile ab. Skalare SQL-Funktionen mit Unterabfrage bettet PostgreSQL nie ein (gemessen 2.12.2026 mit 20.000 Forderungen: skalar 191 ms, ausgeschrieben 51 ms, Tabellenfunktion 46 ms).

## Datenbankfunktionen und Trigger

| Name | Art | Zweck |
|---|---|---|
| `fundus_kontext(name)` | Funktion | liest einen Kontextwert der Sitzung (`set_config('fundus.<name>', …)`) |
| `protokoll_hash(eintrag)` | Funktion | SHA-256 eines Protokolleintrags |
| `protokolliere(schluessel, geschuetzt)` | Trigger-Funktion, `SECURITY DEFINER` | schreibt den Protokolleintrag; läuft als Eigentümer, weil die Anwendung das Protokoll nur lesen darf. Das zweite Argument nennt geschützte Spalten (kommagetrennt), deren Wert nur als „(geschützt)“ bzw. „(geändert)“ erscheint |
| `protokoll_pruefen()` | Funktion | prüft Inhalt, Verkettung und Lückenlosigkeit; liefert erste Abweichung, Anzahl, letzten Hash (Prüfwert). Auch per `php artisan fundus:protokoll-pruefen`. |
| `unveraenderlich()` | Trigger-Funktion | verbietet UPDATE, DELETE, TRUNCATE |
| Trigger `protokoll` | AFTER INSERT/UPDATE/DELETE je Zeile | an jeder angeschlossenen Tabelle |
| Trigger `kein_truncate` | BEFORE TRUNCATE | an jeder angeschlossenen Tabelle und am Protokoll |
| Trigger `unveraenderlich` | BEFORE UPDATE/DELETE | am Protokoll, an `beitragslauf_position`, `forderung`, `gutschrift`, `beitragskorrektur`, `lastschriftlauf`, `lastschriftlauf_ereignis`, `lastschriftdatei`, `ruecklastschrift` und `ruecklastschrift_mitteilung`; an Tabellen mit einmal setzbarem Abschluss (E-37) nur BEFORE DELETE |
| `einmal_setzen(kennspalte, spalten …)` | Trigger-Funktion, BEFORE UPDATE (E-37) | an `zahlung`, `guthaben`, `beitragslauf`, `lastschriftlauf_position`, `ausbuchung`, `abstimmung`, `antrag`, `bankverbindung`, `aussendung`, `umstellcode`, `rueckfrage`: ein UPDATE darf nur die genannten Spalten ändern und nur, solange die Kennspalte leer ist; danach ist die Zeile fest. Eingerichtet mit `App\Support\Datenbank\Abschluss::spalten` (dazu `GRANT UPDATE` nur auf diese Spalten) |
| `einmal_setzen_gruppen('kenn,spalte…', 'kenn,spalte…')` | Trigger-Funktion, BEFORE UPDATE (E-37) | an `nachricht_ausgang` (erinnern, entscheiden), `briefstapel` (gedruckt, zur Post) und `antrag_auszahlung` (Freigabe, Buchung): wie `einmal_setzen`, aber mehrere Abschlüsse an einer Tabelle, jeder mit eigener Kennspalte und für sich genau einmal setzbar. Eingerichtet mit `Abschluss::gruppen` |
| `pruefe_anteile()` | Trigger-Funktion | prüft die Anteile eines Aufteilungsschlüssels |
| `ruecklage_stand(ruecklage, tag)`, `ruecklagenbewegung_pruefen()` | Funktion, Trigger-Funktion | Stand einer Rücklage am Ende eines Tages (Summe der Bewegungen); neue Bewegung: Storno passend zur aufgehobenen, kein Tag mit negativem Stand ([Rücklagen](#rücklagen-fachkonzept-109-1010-migration-2027_03_14_100000_create_ruecklagen)) |
| `belegnummer_nur_steigend()` | Trigger-Funktion | Belegnummern werden nie zurückgegeben |
| `pruefe_rollenrecht()` | Trigger-Funktion | Leitplanken der Rechtematrix |
| `pruefe_rollenzuweisung()` | Trigger-Funktion | Prüfungszeitraum, Ersteinrichtung, I62, Unveränderlichkeit entschiedener Zuweisungen |
| `pruefe_partnertyp()` | Trigger-Funktion | Personenname und Personendaten nur an Personen, Organisationsname nur an Organisationen und Familien (erlaubte Typen als Trigger-Argumente) |
| `pruefe_eine_mitgliedschaft_je_partner()` | Trigger-Funktion | ein Partner hat an keinem Tag zwei laufende Mitgliedschaften |
| `ist_mitglied(partner, tag)`, `mitgliedschaft_am(tag)`, `mitgliedschaft_eintritt(mitgliedschaft)`, `mitgliedschaft_austritt(mitgliedschaft)` | Funktionen (Stichtag, E-53) | Mitgliedschaft am Stichtag: ob ein Partner Mitglied ist (aktiv oder ruhend), alle Mitgliedschaften mit Status und Mitgliedsart am Tag, erster Tag „aktiv“ und erster Tag „beendet“ ([Mitgliedschaft](#mitgliedschaft-fachkonzept-542-6163)) |
| `partner_name_am(partner, tag)` | Funktion (Stichtag, E-53) | Anzeige- und Sortiername eines Partners (Person, Organisation, Familie) am Stichtag ([Partner](#partner-personen-und-organisationen-fachkonzept-541)) |
| `suchform(text)` | Funktion (IMMUTABLE, Migration `2027_05_02_100000_suchform`) | Text in einer Schreibweise für die Suche: klein, ä/ö/ü → ae/oe/ue, ß → ss, æ/œ → ae/oe, Akzente weg (über `translate`, ohne die Erweiterung unaccent). `App\Support\Suche\Suchmuster` vergleicht beide Seiten damit (Suchsprache V14, 6.12.2026); `Suchmuster::form()` rechnet in PHP gleich (`SuchmusterTest`). Ähnliche Treffer über `word_similarity` aus `pg_trgm` mit dem Vereinsparameter `suche.aehnlichkeit`. Kein Index: Listen mit rund 1.000 Partnern durchsucht PostgreSQL ohne in wenigen Millisekunden; ein Index auf `suchform(spalte)` ist möglich, wenn eine Messung ihn verlangt |
| `dokumentversion_schuetzen()` | Trigger-Funktion | Versionen lückenlos nummeriert, unveränderlich, nicht löschbar; Sichtkontrolle genau einmal |
| `kontoumsatz_pruefen()` | Trigger-Funktion | Geschäftsjahr vorhanden und offen (I12); nur von Hand erfasste, ungebuchte Umsätze ändern (E-30) |
| `buchung_schuetzen()`, `buchungsteil_schuetzen()` | Trigger-Funktionen | Buchungsdatum im Geschäftsjahr, I12, I19, Vorjahreskorrektur |
| `pruefe_buchung(id)`, `buchung_summen_pruefen()` | Funktion, aufgeschobener Constraint-Trigger | Form je Buchungsart, I15, I17, Umsätze im Geschäftsjahr, Kategorie gültig |
| `pruefe_barkasse(konto, ab)`, `barkasse_nie_negativ()` | Funktion, aufgeschobener Constraint-Trigger | Barkasse an keinem Tag im Minus (I48) |
| `beleg_schuetzen()` | Trigger-Funktion | Belege nie löschen, Nummer fest (I20), Bestätigung einmal, Belege festgeschriebener Buchungen fest (I19) |
| `belegverknuepfung_schuetzen()` | Trigger-Funktion | kein stornierter Beleg; an festgeschriebenen Buchungen nichts lösen (I19) |
| `buchung_belegpflicht()` | Trigger-Funktion | Festschreiben nur mit gültigem Beleg (I18) |
| `beitragsvereinbarung_mandat_pruefen()` | Trigger-Funktion | Mandat einer Beitragsvereinbarung gehört dem Mitglied, Zweck Beitrag, schon erteilt |
| `sepa_mandat_schuetzen()` | Trigger-Funktion | SEPA-Mandat unveränderlich, nur das Dokument einmal nachreichen |
| `import_statistik_aktualisieren()` | Funktion, `SECURITY DEFINER` | `ANALYZE` für vier feste Tabellen; der Altdatenimport ruft sie in seiner Transaktion alle 100 Zeilen auf |
| `pruefe_sepa_mandat(id)`, `sepa_mandat_bankverbindung_pruefen()` | Funktion, aufgeschobener Constraint-Trigger | I5 und Kontoinhaber = Zahlungspflichtiger |
| `beitragslauf_einmal_je_jahr()` | Trigger-Funktion | je Beitragsart und Jahr nur ein nicht stornierter Lauf |
| `gutschrift_hoechstens_forderung()` | Trigger-Funktion | eine Gutschrift nie höher als der offene Betrag der Forderung (Betrag minus Gutschriften minus gültige Zahlungen) |
| `lastschriftlauf_status(lauf)` | Funktion | Status eines Lastschriftlaufs = letztes Ereignis |
| `lastschriftlauf_ereignis_pruefen()` | Trigger-Funktion | Reihenfolge der Ereignisse; Freigabe durch eine andere Person (I8, I63); gutgeschrieben erst mit Zahlungen (I47); Abschluss erst nach der Widerspruchsfrist (8.5) |
| `lastschriftposition_einmal()` | Trigger-Funktion | eine Forderung in höchstens einem nicht verworfenen Lastschriftlauf |
| `gutschrift_nicht_im_lastschriftlauf()` | Trigger-Funktion | keine Gutschrift auf Forderungen eines offenen Lastschriftlaufs |
| `lastschriftposition_bindet(position)` | Funktion | Position hält ihre Forderung fest (Lauf nicht verworfen, Position nicht ausgeschlossen, Zahlung nicht aufgehoben) |
| `lastschriftposition_ausschluss_pruefen()`, `lastschriftdatei_pruefen()` | Trigger-Funktionen | Ausschluss (beim Setzen von `lastschriftlauf_position.ausgeschlossen_am`) und Datei nur nach der Freigabe und vor der Einreichung |
| `ruecklastschrift_pruefen()` | Trigger-Funktion | Rücklastschrift hebt die Zahlung ihrer Position auf; Rückbuchung ist eine Abbuchung |
| `pruefe_ruecklastschrift_mitteilung()` | Trigger-Funktion | an einer Rücklastschrift hängen nur Nachrichten des Zwecks `ruecklastschrift` |
| `zahlung_pruefen()` | Trigger-Funktion | Zahlung nur aus Eingängen, höchstens offen bzw. höchstens der Umsatz, Lastschrift nur aus eingereichter Position |

**Ehrliche Grenze (Review K3):** Ein Datenbank-Superuser oder der Eigentümer kann Trigger abschalten und Einträge ändern. Verhindern lässt sich das technisch nicht, aber **nicht unbemerkt**: Die Hash-Kette bricht, `protokoll_pruefen()` zeigt die Stelle, und der täglich versandte Prüfwert macht auch ein vollständiges Neuschreiben der Kette erkennbar. Ein Test (`AenderungsprotokollTest::eine_manipulation_am_trigger_vorbei_faellt_auf`) spielt genau das durch.

## Gremien, Ämter und Beschlüsse (Fachkonzept 5.4.6, 12.1, 12.4)

Migrationen `2026_11_22_100000_create_gremien` und `2026_11_22_100100_recht_gremien_pflegen`. Dienste in `app/Vorstand/`: `Gremien` und `Aemter` (Anker mit Zustand), `Besetzungen` (Besetzung, Ende, Stichtagsabfrage, Checkliste), `Beschluesse` (erfassen mit Nummer), `Gremienregeln` (aufgeschobene Prüfungen sofort ausführen). Oberfläche unter Vorstand & Anträge (Reiter Besetzung, Gremien & Ämter, Nach der Wahl, Beschlüsse).

Bewusst nicht gebaut: die Kopplung Amt → Rollen in Fundus (Rollenzuweisung „abgeleitet aus Amtsbesetzung“, 5.4.6). Rollen werden weiter unter Verwaltung › Rollen vergeben.

#### `gremium` und `gremium_zustand`

Anker: `art` (`vorstand`, `mitgliederversammlung`, `kassenpruefung`, `beirat`, `arbeitskreis`, `sonstiges`), unveränderlich. Vorstand und Mitgliederversammlung gibt es je Verein höchstens einmal (Teilindex `gremium_organ_einmal`, sichert Integrität). Zustand mit „gilt ab“: `bezeichnung` und `kuerzel` (Präfix der Beschlussnummer, `^[A-Z0-9]{1,5}$`), beide an jedem Tag eindeutig. Eigene Abstimmungsregeln laut Satzung oder Geschäftsordnung (12.3, Migration `2026_11_22_190000_gremium_abstimmungsregeln`): `mehrheit` (`abgegeben`, `mitglieder`, `zwei_drittel`, `einstimmig`, `alle`; `alle` = jede stimmberechtigte Person muss mit Ja stimmen, fehlende Stimme und Enthaltung zählen wie Nein, Migration `2026_12_11_100000_mehrheit_alle_mitglieder`) und `beschlussfaehigkeit_prozent` (1 bis 100), leer = Vereinsparameter `abstimmung.mehrheit` bzw. `abstimmung.beschlussfaehigkeit_prozent`; eine Abstimmung übernimmt die Regeln vom Eröffnungstag. Rechte: Anker **anfügen**, Zustand **schreiben**. Protokolliert.

#### `amt` und `amt_zustand`

Anker: `gremium_id`, unveränderlich. Zustand mit „gilt ab“:

| Spalte | Bedeutung |
|---|---|
| `bezeichnung` | z. B. Vorsitz, Kasse, Beisitz |
| `vertretungsberechtigt` | Vorstand im Sinne des § 26 BGB: vertritt den Verein, steht im Vereinsregister. Steuert die Registerpunkte der Checkliste |
| `stimmberechtigt` | zählt bei Abstimmungen des Gremiums (12.3, folgt) |
| `einzeln` | höchstens eine Person zur selben Zeit (I7); Beisitz `false` |
| `reihenfolge` | Sortierung wie in der Satzung |

Rechte: Anker **anfügen**, Zustand **schreiben**. Protokolliert. Kein Index auf `amt.gremium_id`: wenige Ämter je Verein.

#### `amt_besetzung`

Beziehung Amt ↔ Partner. Zeitlicher Schlüssel `UNIQUE (amt_id, partner_id, gueltig WITHOUT OVERLAPS)`: Dieselbe Person hat ein Amt nicht zweimal gleichzeitig; eine Wiederwahl ist eine neue Zeile, die am Ende der alten beginnt.

| Spalte | Bedeutung |
|---|---|
| `gueltig` | **tatsächliche** Amtsführung `[Annahme der Wahl, Ende)`. Offen = noch im Amt. „Wer war am Tag X im Vorstand?“ ist darum `gueltig @> X` |
| `amtszeit_bis` | reguläres Ende der Amtszeit laut Wahl, halboffen wie `gueltig` (erster Tag danach). Leer = unbefristet. Die Oberfläche zeigt den letzten Tag |
| `kommissarisch` | ohne Wahl eingesetzt |
| `beschluss_id` | Wahl-Beschluss, falls in Fundus erfasst |
| `bezug` | sonst ein Text, z. B. „Protokoll der MV vom 12.03.2025, TOP 5“ (Altdaten) |
| `ende_grund` | `amtszeit`, `nachfolge`, `ruecktritt`, `abberufung`, `tod`, `sonstiges`; nur, wenn ein Ende feststeht |

**Amtsfortführung (12.1):** Ist `vorstand.amtsfortfuehrung` am Tag `amtszeit_bis` eingeschaltet, bleibt eine Besetzung im Vorstand offen (`gueltig` ohne Ende). Ab `amtszeit_bis` zeigt Fundus „im Amt bis zur Neuwahl“. Beginnt eine neue Besetzung desselben Amtes, endet jede Besetzung, deren Amtszeit vorbei ist, an diesem Tag mit Grund `nachfolge`. Ist der Parameter aus, endet `gueltig` mit `amtszeit_bis` (Grund `amtszeit`). Maßgeblich ist der Parameter beim Erfassen der Besetzung; wird er später geändert, bleiben erfasste Besetzungen, wie sie sind, und werden bei Bedarf von Hand beendet.

Rechte **schreiben** (das Ende wird über `Zeitreihe::beenden` gesetzt). Protokolliert. `amt_id` ist durch den zeitlichen Schlüssel indiziert; kein Index auf `partner_id` (wenige Dutzend Zeilen).

#### `beschluss`

Ereignis, unveränderlich (12.4): Die Anwendung darf nur **anfügen**. `nummer` ist der fertige Text nach `beschluss.nummer_format` am Beschlusstag (Vorgabe `{kuerzel}-{jahr}-{nummer:3}`, z. B. `V-2026-017`), eindeutig. `jahr` und `lfd` sind je Gremium lückenlos (`UNIQUE (gremium_id, jahr, lfd)`, CHECK `jahr` = Jahr von `gefasst_am`). Weiter: `gremium_id`, `gefasst_am`, `verfahren` (`sitzung`, `umlauf`, `einzelentscheidung`), `titel`, `wortlaut`, `ergebnis`, `begruendung`, `angelegt_von`. Status, Beschlussketten, Regelungszeitraum, finanzielle Wirkung und Schlagworte: siehe [Entscheidungsdatenbank](#entscheidungsdatenbank-fachkonzept-124-migration-2026_11_22_110000_create_entscheidungsdatenbank). Protokolliert.

#### `versammlung_geborene_stimmberechtigte`

Regelliste der geborenen Stimmberechtigten der Mitgliederversammlung (14.1, 5.12, I71): Funktionen, die laut Satzung auch ohne Mitgliedschaft stimmen, beim Beispielverein Schulleitung und stellvertretende Schulleitung. Migration `2026_12_11_110000_create_mv_geborene_stimmberechtigte`, Dienst `App\Vorstand\GeboreneStimmberechtigte`. Spalten: `funktion` (nicht leer), `partner_id` (Verweis auf den Partner, kein Mitglied nötig), `gueltig` (`daterange`, mit Beginn), `bezug` (z. B. „Satzung § 12 Abs. 2“). Je Funktion zu jedem Tag höchstens eine Person (`UNIQUE (funktion, gueltig WITHOUT OVERLAPS)`); ein Wechsel beendet die alte Zeile und legt eine neue an. Wer zugleich Mitglied ist, zählt in `stimmberechtigte()` trotzdem einmal (I71). Rechte: **schreiben**. Protokolliert.

#### `amtswechsel_aufgabe`

Checkliste nach der Wahl (12.1) als Arbeitsliste, ohne Workflow-Engine. Je Besetzung im Vorstand legt `Besetzungen::besetzen` an: bei vertretungsberechtigten Ämtern Registeranmeldung (§ 67 BGB), Registereintragung und Bankvollmachten, bei allen Zugänge (Online-Banking, Postfach, Rollen in Fundus) und Unterlagen. Fällig nach `vorstand.checkliste_frist_tage`. Beim Beenden mit „betreibt Fundus“ kommt die Übergabe des Betriebs dazu (17.6, Frist `betrieb.uebergabe_frist_monate`). Eigene Punkte: Art `sonstige`. `status` `offen`, `erledigt`, `entfaellt`; erledigt und entfällt immer mit `erledigt_am` (CHECK). Nie gelöscht. Rechte **schreiben**. Protokolliert. Index `amtswechsel_aufgabe (amt_besetzung_id)` für Arbeitsliste und Besetzung.

#### Prüfungen über Tabellen hinweg (I7)

Funktionen `pruefe_amt_im_gremium(amt)`, `pruefe_besetzungen_im_amt(amt)` und aufgeschobener Constraint-Trigger `gremienregeln` (Trigger-Funktion `pruefe_gremienregeln()`) an `gremium_zustand`, `amt_zustand` und `amt_besetzung`: Ein Amt gilt nur, solange sein Gremium besteht; eine Besetzung nur, solange ihr Amt besteht; ein Amt mit `einzeln` hat an keinem Tag zwei Besetzungen. Geprüft wird in beide Richtungen (auch beim Kürzen des Übergeordneten). Aufgeschoben, weil `Zeitreihe::fortschreiben` einen Zustand löscht und neu einfügt; die Dienste rufen am Ende `Gremienregeln::jetztPruefen()`. Fehlercode 23P01, die Oberfläche zeigt die Meldung im offenen Dialog.

## Inventar (Fachkonzept 10.15)

Migration `2026_11_23_100000_create_inventar`. Sie legt auch die Rechte `inventar_sehen` (lesen) und `inventar_pflegen` (schreiben) in `recht` und `rolle_recht` an. Geschrieben wird nur über `App\Inventar\Inventarverzeichnis`, `Bestandsbestaetigungen` und `Anschaffungsvorschlaege`.

#### `inventargegenstand` (Anker)

| Spalte | Typ | Bedeutung |
|---|---|---|
| `id` | bigint | technischer Schlüssel |
| `inventarnummer` | bigint, eindeutig | fortlaufend aus `inventarnummer_seq`, nie wiederverwendet; Anzeige nach `inventar.nummer_format` |
| `bezeichnung` | text | z. B. „Beamer Epson EB-W51“ |
| `anschaffungsdatum` | date | |
| `anschaffungswert` | numeric(14,2) ≥ 0 | maßgeblich für Aufnahme- und Beschluss-Wertgrenze |
| `buchung_id` | → `buchung` | „angeschafft durch“, optional |

Rechte: anfügen; ändern nur `bezeichnung`, `anschaffungsdatum`, `anschaffungswert`, `buchung_id` (Berichtigung mit Begründung). Kein Löschen.

#### `inventargegenstand_zustand` (Zeitreihe, `WITHOUT OVERLAPS`)

| Spalte | Typ | Bedeutung |
|---|---|---|
| `inventargegenstand_id`, `gueltig` | | Zeitreihe je Gegenstand |
| `standort` | text | z. B. „Raum 104“, „Lager Hausmeister“ |
| `verbleib` | text | `in Nutzung`, `überlassen`, `verliehen`, `ausgesondert`, `verkauft`, `verschenkt` |
| `partner_id` | → `partner` | überlassen an, verliehen an, Empfänger bei Verkauf oder Schenkung |
| `leihvertrag_id` | → `dokument` | Leihvertrag (Dokument mit Bezug zum Gegenstand) |
| `rueckgabe_bis` | date | vereinbarte Rückgabe; Arbeitsliste „Rückgabe fällig“ |
| `begruendung` | text | Pflicht genau beim Abgang |
| `beschluss` | text | nur beim Abgang; Pflicht ab `inventar.abgang_beschluss_ab` (prüft der Dienst) |

Regeln (`CHECK`): `inventar_partner_beim_partner`, `inventar_partner_nicht_im_verein`, `inventar_leihvertrag_beim_partner`, `inventar_rueckgabe_beim_partner`, `inventar_abgang_begruendet`, `inventar_beschluss_nur_bei_abgang`, `inventar_abgang_endgueltig` (ein Abgang gilt offen, danach kommt kein Zustand mehr). Rechte: schreiben (Zeitreihe).

#### `bestandsbestaetigung` und `bestandsbestaetigung_gegenstand`

| Spalte | Typ | Bedeutung |
|---|---|---|
| `partner_id`, `jahr` | eindeutig zusammen | eine Bestätigung je Leihnehmer und Jahr |
| `bestaetigt_am` | date | Tag der Unterschrift |
| `dokument_id` | → `dokument` | Rücklauf, Dokumentklasse „Bestandsbestätigung“ (neu im Katalog `dokumentklasse`) |
| `bemerkung` | text | Pflicht, wenn etwas fehlt (Dienst) |
| `bestandsbestaetigung_gegenstand` | | Momentaufnahme: Gegenstand, Bezeichnung zum Zeitpunkt, `vorhanden` |

Rechte: anfügen (unveränderlich).

#### `bestandsbestaetigung_leer`

Anschaffungsbuchung (`buchung_id`, Primärschlüssel), die bewusst nicht ins Inventar kommt, mit `begruendung`. Rechte: anfügen.

#### Ergänzung `dokument_bezug`

Neue Spalte `inventargegenstand_id` (→ `inventargegenstand`), `UNIQUE (dokument_id, inventargegenstand_id)`. Die Regel `dokument_bezug_genau_ein_ziel` wird aus ihrer bestehenden Fassung um die Spalte erweitert (nicht neu geschrieben), damit Ziele anderer Migrationen erhalten bleiben.

#### Indizes

| Index | Begründung |
|---|---|
| `inventargegenstand_zustand (partner_id)` | Bestandsbestätigung und „seit wann hat der Leihnehmer …“ suchen die Gegenstände eines Partners. |
| `dokument_bezug (inventargegenstand_id)` | Leihverträge eines Gegenstands (Auswahl beim Überlassen), wie die anderen Bezugsspalten. |

Bewusst ohne Index: `inventargegenstand.buchung_id` (die Vorschlagsliste prüft je Buchung mit `NOT EXISTS`; ein Verein hat einige Dutzend Gegenstände) und `inventargegenstand_zustand.leihvertrag_id` (wird nie vom Dokument aus gesucht).

## Adressabgleich (Fachkonzept 18.7, Migration `2026_11_21_100000_create_adressabgleich`)

Massenabgleich der Anschriften mit dem eigenen Adressverzeichnis (E-55, bis 30.11.2026 mit Photon, E-33). Fundus ändert hier nie selbst eine Anschrift: Übernehmen schreibt Straße, PLZ und Ort ab heute fort (die bisherige Schreibweise endet gestern und bleibt im Verlauf; Begründung „Adressabgleich“ im Änderungsprotokoll; seit 20.11.2026, vorher eine Korrektur des ganzen Zustands); diese Tabellen halten nur fest, was geprüft und wie entschieden wurde. Dienst: `App\Adressen\Massenabgleich`, Oberfläche Mitglieder › Adressabgleich.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `adressabgleich_lauf` | Ereignis (Lauf) | schreiben | ein Lauf zum Stichtag: `stichtag`, `anzahl` (Anschriften, die am Stichtag gelten), `gestartet_von`, `gestartet_am`, `abgeschlossen_am`. Höchstens ein offener Lauf (eindeutiger Teilindex `adressabgleich_lauf_ein_offener`) |
| `adressabgleich_ergebnis` | Ereignis mit einmaliger Entscheidung | schreiben | je Lauf und Anschrift (`UNIQUE (adressabgleich_lauf_id, anschrift_id)`): `anschrift_id` (Anker, FK), `anschrift_zustand_id` (geprüfter Zustand, ohne FK, weil ein Zustand beim Ersetzen späterer Einträge entfallen kann), `fingerabdruck` (MD5 der Felder Straße, Hausnummer, PLZ, Ort, Land zum Zeitpunkt der Prüfung), `ergebnis` (`bestaetigt`, `sicher_abweichend`, `unsicher`, `nicht_gefunden`, `nicht_geprueft`, `nicht_pruefbar` = nur alte Läufe: Photon lehnte die Anfrage ab, Lauf ging weiter), `grund` (nur bei `nicht_gefunden`, seit Migration `2027_04_20_100000_adressabgleich_grund`: `strasse_fehlt` = Ort oder PLZ bekannt, Straße gibt es dort nicht; `ort_unbekannt`; `unvollstaendig`; seit Migration `2027_04_21_110000_adressabgleich_grund_verzeichnis` dazu `hausnummer_fehlt` = Straße stimmt, Hausnummer dort unbekannt, und `plz_passt_nicht` = Ort unbekannt, PLZ gehört zu einem anderen Ort ohne diese Straße; seit Migration `2027_04_22_100000_adressabgleich_grund_unplausibel` dazu `hausnummer_unplausibel` = Straße stimmt, die Hausnummer sieht nicht wie eine aus (`hausnummer_fehlt` zählt seitdem nicht mehr zu „zu klären“); nur alte Läufe mit Photon: `rand` = Ort nur teilweise im Kartenauszug, `ausserhalb` = Ort außerhalb des Kartenauszugs; leer bei älteren Läufen; `App\Adressen\Fundgrund`), `aehnlichkeit` (0–100), `vorschlaege` (JSON-Liste mit Straße, PLZ, Ort, Land; seit 2.12.2026 je Eintrag mit `aehnlichkeit` und auch schwächere Treffer unter der Schwelle „Treffer“ bis 40 %, damit der Regler der Abgleichliste ohne neuen Lauf wirkt; `ergebnis` bleibt, was der Lauf mit den Vereinsparametern bestimmt hat), `entscheidung` (`uebernommen`, `so_lassen`), `entschieden_von`, `entschieden_am` |

Regeln in der Datenbank:

- `adressabgleich_ergebnis_entscheidung`: Entscheidung, wer und wann gibt es nur zusammen.
- `adressabgleich_ergebnis_uebernehmen_mit_vorschlag`: „übernommen“ nur bei „sicher abweichend“ oder „unsicher“.
- `adressabgleich_ergebnis_grund_check`, `adressabgleich_ergebnis_grund_nur_nicht_gefunden`: erlaubte Gründe, und ein Grund nur bei „nicht gefunden“.
- Trigger-Funktion `adressabgleich_schuetzen()` an beiden Tabellen: nichts löschen; Ergebnis, Grund, Vorschläge und Fingerabdruck nicht umschreiben; genau einmal entscheiden; ein Lauf wird genau einmal abgeschlossen.

Änderungsprotokoll: `adressabgleich_lauf` ja, `adressabgleich_ergebnis` **nicht** (seit Migration `2027_03_18_100000_protokoll_entlasten`, E-45). Ein Lauf schrieb je Anschrift einen Eintrag mit den Adressvorschlägen, bei rund 1.000 Mitgliedern etwa 1.000 Einträge je Lauf. Die Ergebnisse schützen sich selbst (Trigger oben), wer und wann entschieden hat, steht in der Zeile, und eine Übernahme ist eine Korrektur von `anschrift_zustand` und steht dort im Protokoll. Ältere Einträge bleiben im Protokoll. `TRUNCATE` bleibt gesperrt.

„So lassen“ gilt, solange der Fingerabdruck gleich bleibt: Ein neuer Lauf übernimmt die frühere Entscheidung für eine unveränderte Anschrift und legt sie nicht erneut vor; eine geänderte Anschrift kommt wieder auf die Liste. Index `adressabgleich_ergebnis_anschrift_index` auf `anschrift_id` für genau diese Suche je Anschrift (Integrität des „so lassen“, nicht gemessen; bei ~1.000 Anschriften je Lauf klein).

## Adressverzeichnis (Fachkonzept 18.7, E-55, Migration `2027_04_21_100000_create_adressverzeichnis`)

Eigenes Verzeichnis der Anschriften für Adressprüfung, Adressabgleich und das Suchfeld „Anschrift suchen“, statt Photon. Bundesweit aus dem OpenStreetMap-Auszug (Photon-Dump), ohne Koordinaten. Referenzdaten: kein Änderungsprotokoll, nicht in der Datensicherung, jederzeit neu ladbar; das Zurücksetzen der Einrichtung lässt sie stehen (`Zuruecksetzen::BEHALTEN`). Dienste: `App\Adressen\Adressverzeichnis` (Abfragen), `App\Adressen\Adressverzeichnisladung` (Laden).

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `adressverzeichnis` | Steuerzeile (genau eine, `id = 1`) | fortführen | `aktiv` (`a`, `b` oder leer = nichts geladen), `quelle`, `stand` (Datum der Kartendaten), `geladen_am`, `strassen`, `hausnummern`; Ladelauf für die Anzeige: `lauf_seit` (läuft seit, leer = kein Lauf), `lauf_zeilen` (gelesene Zeilen), `lauf_fehler` mit `lauf_fehler_am` (letzter Fehlschlag, leer nach Erfolg) |
| `adressverzeichnis_strasse` | Referenzdaten, nach `bestand` aufgeteilt (`LIST`-Partitionen `adressverzeichnis_strasse_a` und `_b`) | anfügen (Partitionen: lesen) | je Bestand, Postleitzahl, Ort, Ortsteil und Straße eine Zeile: `plz`, `ort`, `ortsteil`, `name`, `hausnummern` (Text „1,2,3,5a,38/1“, klein und ohne Leerzeichen, leer = keine bekannt), erzeugt: `schluessel`, `ort_schluessel`, `teil_schluessel` |
| `adressverzeichnis_ladung` | Zwischentabelle, `UNLOGGED` | anfügen | beim Laden ein Haus oder eine Straße je Zeile (`plz`, `ort`, `ortsteil`, `strasse`, `hausnummer`); danach leer |

Funktionen:

- `adressverzeichnis_schluessel(text)`, `IMMUTABLE`: Vergleichsschlüssel. Klein, ä/ö/ü/ß ausgeschrieben, Akzente weg, „Str.“ und „Straße“ als `strasse`, ohne Leerzeichen, Bindestriche und Satzzeichen. „Trützschler-Str.“ → `truetzschlerstrasse`, „Q 7“ → `q7`. Die erzeugten Spalten und jede Anfrage nutzen dieselbe Funktion, damit Daten und Suche nie verschieden normalisieren.
- `adressverzeichnis_leeren(bestand)`, `SECURITY DEFINER`: leert den genannten Bestand (nie den geltenden) und die Zwischentabelle.
- `adressverzeichnis_auswerten()`, `SECURITY DEFINER`: `ANALYZE` nach dem Laden. Die Anwendung hat kein `TRUNCATE` und kein `ANALYZE` (E-06).

Laden (`php artisan fundus:adressverzeichnis-laden`, im Hintergrund jede Nacht mit `--wenn-faellig`: beim ersten Mal, danach monatlich und wenn der geltende Bestand leer ist): den Bestand, der nicht gilt, und die Zwischentabelle leeren, den Auszug zeilenweise lesen und per `COPY` in die Zwischentabelle schreiben, dann gruppiert in den freien Bestand, `ANALYZE`, in der Steuerzeile umschalten und den alten Bestand leeren. Abfragen lesen nur den Bestand aus `aktiv`. Wer gerade prüft, merkt vom Laden nichts. Scheitert ein Schritt, bleibt der geltende Bestand und der Fehler steht in `lauf_fehler`. Die Sicherung (`fundus-sichern.sh`, Sicherung vor dem Update) lässt die Daten von `adressverzeichnis_strasse_a`, `_b` und `adressverzeichnis_ladung` aus; nach dem Wiederherstellen lädt die nächste Nacht neu.

Indizes (B-Baum, `text_pattern_ops` für Präfixsuche `LIKE 'x%'`): `adressverzeichnis_strasse_schluessel` auf `(bestand, schluessel)` für „gibt es die Straße?“ und das Suchfeld, `adressverzeichnis_strasse_ort` auf `(bestand, ort_schluessel)` für die Straßen eines Orts, `adressverzeichnis_strasse_plz` auf `(bestand, plz)`, `adressverzeichnis_strasse_ortsteil` auf `(bestand, teil_schluessel)` für einen Ortsteil, der als Ort erfasst ist. Dazu GIN mit Trigrammen (`pg_trgm`) für Tippfehler bundesweit: `adressverzeichnis_strasse_schluessel_trgm` auf `schluessel` (53 MB, „Trutzschlerstr“ bundesweit 150–270 ms) und `adressverzeichnis_strasse_ort_trgm` auf `ort_schluessel` (29 MB, „Manheim“ 65 ms), ohne `bestand`, das trennen die Partitionen. Gemessen in der Probe (1,66 Mio. Straßen): Straße in PLZ 0,5 ms, Straße im Ort 2 ms, Präfix bundesweit 4 ms; ohne gespeicherten Schlüssel 1,6 s. Platz bundesweit rund 300 MB, davon Hausnummern 60 MB.

## Entscheidungsdatenbank (Fachkonzept 12.4, Migration `2026_11_22_110000_create_entscheidungsdatenbank`)

Baut auf `beschluss` auf. Grundsatz aus 12.4: Ein Beschluss wird nie geändert, sondern durch einen neuen ersetzt. Wortlaut und die neuen Spalten bleiben darum unveränderlich (die Anwendung darf `beschluss` weiter nur anfügen); was sich ändert, ist nur der **Stand**, und der folgt aus späteren Beschlüssen oder dem Erledigungsvermerk. Dienst: `App\Vorstand\Beschluesse`, Oberfläche Vorstand & Anträge › Beschlüsse.

| Tabelle / Spalten | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `beschluss` + `dauerwirkung`, `regelung_ab`, `regelung_bis`, `betrag`, `haushaltsposten` | Ereignis (wie bisher) | anfügen | `dauerwirkung`: Regelung, die über den Tag hinaus gilt (Erstattungsregeln, Zuständigkeiten). `regelung_ab`/`regelung_bis`: Zeitraum der Regelung, halboffen `[ab, bis)`, `bis` leer = unbefristet. `betrag` (≥ 0) und `haushaltsposten`: finanzielle Wirkung, z. B. 1.500 € „Projektförderung“ |
| `beschluss_zustand` | Zeitreihe (`WITHOUT OVERLAPS`) | schreiben | Stand je Beschluss ab einem Tag: `gueltig`, `erledigt` (umgesetzt), `aufgehoben` (durch einen späteren Beschluss geändert oder aufgehoben), mit `vermerk` (z. B. „geändert durch V-2026-003“). Beginnt am Beschlusstag; schon erfasste Beschlüsse bekamen bei der Migration „gültig“ ab `gefasst_am`, Wahl-Beschlüsse werden seither als „erledigt“ erfasst |
| `beschluss_verweis` | Ereignis | anfügen | Beschlusskette: der neue Beschluss (`beschluss_id`) `aendert`, `hebt_auf`, `ergaenzt` oder `setzt_um` einen früheren (`bezug_id`), `UNIQUE (beschluss_id, bezug_id)`. „Ändert“ und „hebt auf“ setzen den früheren ab dem Wirksamwerden des neuen (`regelung_ab`, sonst Beschlusstag) auf „aufgehoben“ |
| `beschluss_schlagwort` | Zuordnung | schreiben | Schlagworte für die Suche, nachträglich pflegbar, `PRIMARY KEY (beschluss_id, schlagwort)`; protokolliert unter dem Beschluss |

Regeln in der Datenbank:

- `beschluss_regelung_nur_mit_dauerwirkung`: Zeitraum genau dann, wenn Dauerwirkung (Beginn Pflicht, Ende optional); `beschluss_regelung_zeitraum`: Ende nach Beginn.
- `beschluss_zustand_mit_beginn`: kein offener Anfang, kein leerer Zeitraum.
- `beschluss_verweis_nicht_auf_sich` und Trigger-Funktion `pruefe_beschlussverweis()`: Ein Beschluss verweist nur auf einen früher oder am selben Tag gefassten.

**Gültige Regelungen am Stichtag:** `dauerwirkung`, der Regelungszeitraum enthält den Tag und der Stand an dem Tag ist `gueltig`. Index `beschluss_verweis_bezug_index` auf `bezug_id` für die Rückrichtung der Kette („geändert durch“ in der Ansicht); die Vorwärtsrichtung deckt das `UNIQUE`. Nicht gemessen, ein Verein hat einige Hundert Beschlüsse.

## Anträge (Fachkonzept 5.4.7, 13; Migrationen `2026_11_22_120000_create_antraege`, `2027_04_26_170000_antrag_ohne_zustand`)

Förderanträge, auch von Nichtmitgliedern (13.1), intern bearbeitet bis zur Entscheidung (13.4 bis 13.6). Alles außer Betreuer und Empfängerart ist Ereignis oder unveränderlicher Anker: Die Anwendung darf nur **anfügen**, korrigiert wird durch einen neuen Eintrag (neue Version, neuer Status, neue Notiz). Dienst: `App\Antraege\Antraege`, Oberfläche Vorstand & Anträge › Anträge und Antragsakte. Recht „Anträge bearbeiten“ (Migration `2026_11_22_120100_recht_antraege_bearbeiten`).

**Übernahme beim Update:** `antrag_ohne_zustand` ersetzt den Trigger `einmal_setzen` durch die Fassung, die Betreuer und Empfängerart zulässt, bevor sie beide Angaben aus `antrag_zustand` übernimmt. Mit dem alten Trigger bräche das Update ab, sobald es Anträge gibt.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `antragsart` und `antragsart_zustand` | Katalog (Anker + Zustand) | anfügen / schreiben | Projektförderung, Sachförderung, Kleinförderung, Sonstiges Anliegen (Plattform-Vorgabe 13.2, ab 2000-01-01); `schluessel` fest, `bezeichnung` und `reihenfolge` mit „gilt ab“. Formular, Pflichtanlagen und Förderstufen folgen mit der Förderrichtlinie (13.9) |
| `antrag` | Anker | anfügen, dazu `UPDATE (betreuer_id, empfaengerart)` | `nummer` (fertiger Text nach `antrag.nummer_format`, Vorgabe `A-{jahr}-{nummer:3}`), `jahr` und `lfd` lückenlos (`UNIQUE (jahr, lfd)`, CHECK `jahr` = Jahr von `eingang_am`), `antragsteller_id` (Partner, FK, Index `antrag_antragsteller_index` für „Anträge dieses Partners“), `antragsart_id`, `eingang_am`, `angelegt_von`; änderbar `betreuer_id` (Partner, Antragsbetreuer 13.6, Index `antrag_betreuer_index`) und `empfaengerart` (`koerperschaft`, `einzelperson_gruppe`, 13.9). Bei beiden zählt nur der heutige Stand, nichts gilt rückwirkend (2.12.2026); der Verlauf steht im Änderungsprotokoll. Der Trigger `einmal_setzen` des Abschlusses Verwendungsnachweis greift nur bei Updates, die noch andere Spalten ändern (`WHEN`), so bleiben beide auch nach der Prüfung änderbar, aber nie im selben Update mit dem Abschluss. Bis Migration `2027_04_26_170000` standen sie als Zeitreihe in `antrag_zustand` (wie `veranstaltung_zustand`, E-37) |
| `antrag_version` | Ereignis | anfügen | je inhaltlicher Änderung eine Version (13.5), `UNIQUE (antrag_id, version)`: `titel`, `beschreibung`, `zielgruppe`, `zeitraum` (daterange, halboffen), `betrag` (> 0, leer möglich), `finanzierungsplan`, `eingereicht_am`, `aenderungsgrund` (ab Version 2 Pflicht), `erfasst_von` |
| `antrag_status` | Ereignis | anfügen | Lebenszyklus 13.4: `status`, `zeitpunkt`, `durch`, `kommentar` (Pflicht bei `formal_abgelehnt` und `zurueckgezogen`); aktueller Status = Ereignis mit der höchsten `id`. Index `antrag_status_antrag_index (antrag_id, id)` für genau diese Abfrage |
| `antrag_status_uebergang` | Katalog | lesen | erlaubte Wechsel `von` → `nach` (`neu` = noch kein Status); Zurückziehen aus jedem offenen Status und nach der Bewilligung bis zur ersten Auszahlung. Auszahlung und Verwendungsnachweis siehe unten (13.7) |
| `rueckfrage` und `rueckfrage_antwort` | Ereignis | anfügen | Rückfrage mit `frage`, `gestellt_am`, `frist` (Vorgabe `antrag.rueckfrage_frist_tage`), `gestellt_von`; beantwortet, sobald es eine Antwort gibt (`antwort`, `eingegangen_am`, `erfasst_von`). Indizes auf `antrag_id` bzw. `rueckfrage_id` |
| `antrag_notiz` | Ereignis | anfügen | interne Notiz (`text`, `autor`); eigene Tabelle statt Sichtbarkeitsfeld, damit eine Verwechslung mit Nachrichten an den Antragsteller strukturell ausgeschlossen ist (5.4.7) |
| `antrag_entscheidung` | Ereignis | anfügen | `ergebnis` (`bewilligt`, `teilbewilligt`, `abgelehnt`, `vertagt`) zu einer bestimmten `antrag_version_id`, mit `beschluss_id` (eindeutig, Entscheidungsdatenbank 12.4), `betrag`, `auflagen`, `frist_verwendungsnachweis`, `begruendung`. Index auf `antrag_id` |

Regeln in der Datenbank:

**Antragstellerzugang für Rückfragen** (Migration `2027_01_04_100000_rueckfrage_portal`, Fachkonzept 13.5, 15.3). Die Verwaltung stellt die Rückfrage wie bisher; Fundus schickt der antragstellenden Person (auch Nichtmitglied) einen Link, über den sie antwortet und Anlagen hochlädt. Dienst `App\Antraege\Rueckfragezugang`, Seite `/formulare/rueckfrage/{token}`.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `rueckfrage.zugang_*` | einmal setzbare Spalten (E-37) | UPDATE nur diese Spalten | der Antwortlink je Rückfrage, einmal verschickt: `zugang_versendet_am`, `zugang_email` (klein geschrieben, wohin der Link ging), `zugang_hash` (SHA-256 des Links, eindeutig; steht nicht im Änderungsprotokoll), `zugang_gueltig_bis` (Vereinsparameter `antrag.rueckfrage_link_tage`, Vorgabe 60 Tage ab der Rückfrage). Alle oder keine (`rueckfrage_zugang_vollstaendig`). Hat der Antragsteller keine E-Mail-Adresse, bleiben sie leer und die Verwaltung erfasst die Antwort selbst. Bis `2027_03_15_110000_folgetabellen_als_spalten` Tabelle `rueckfrage_zugang` |
| `rueckfrage_antwort.ueber_portal` | (Spalte) | wie die Tabelle | die Person hat selbst geantwortet; CHECK `rueckfrage_antwort_portal_ohne_benutzer` (dann ist `erfasst_von` leer). Auch der Statuswechsel „Rückfragen beantwortet“ trägt dann keine Person der Verwaltung; die Quelle im Änderungsprotokoll ist „Portal“ |
| `rueckfrage_antwort_anlage` | Ereignis | anfügen | `antwort_id`, `dokument_id` (eindeutig): die Anlagen einer Antwort als Dokumente im DMS-Kern (Art „Förderantrag“, Eingangsweg „Portal“); zusätzlich hängen sie als „Anlage zu“ am Antrag (`dokument_bezug.antrag_id`). Index auf `antwort_id` (Anlagen einer Antwort in Akte und Link-Seite) |

Der Link gilt für genau eine Rückfrage und eine Antwort; zwei gleichzeitige Antworten verhindert eine Sperre je Rückfrage (`rueckfrage` ist nur anfügbar, `FOR UPDATE` ginge nicht). Die Anlagen kommen direkt ins DMS, ohne Zwischenablage wie beim Entwurf, weil der Link die Adresse schon bewiesen hat; die Prüfung (Typ am Inhalt, Anzahl, Größe) teilen sich beide in `App\Formulare\Anlagen`.

- Trigger-Funktion `pruefe_antragsstatus()`: nur Wechsel aus `antrag_status_uebergang`, ausgehend vom letzten Status; eine Advisory-Sperre je Antrag verhindert zwei gleichzeitige Wechsel vom selben Status.
- `antrag_entscheidung_betrag`: Betrag genau bei bewilligt und teilbewilligt; `antrag_entscheidung_ablehnung_begruendet`. Trigger-Funktion `pruefe_antrag_entscheidung()`: Die Version gehört zum selben Antrag.
- Im Dienst: Teilbewilligung unter dem beantragten Betrag; neue Versionen nur, solange der Antrag offen ist; Rückfragen nur in Vorprüfung und Beratung. Die laufende Nummer sperrt je Jahr mit einer Advisory-Sperre, weil die Anwendung `antrag` nicht sperren darf.

### Förderstufen und Förderrichtlinie (Fachkonzept 13.8, 13.9, 5.12; Migration `2026_11_22_130000_create_foerderstufen`)

Die Förderstufen sind eine frei definierbare Regelliste des Vereins (Entscheidung 18.11.2026). Dienste `App\Antraege\Foerderstufen` (Katalog) und `App\Antraege\Foerderrichtlinie` (Zählung, Volumen, Frist); Oberfläche Vorstand & Anträge › Förderstufen (ändern mit „Vereinsparameter ändern“, Grundlage Pflicht).

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `foerderstufe` und `foerderstufe_zustand` | Katalog (Anker + Zustand, `WITHOUT OVERLAPS`) | anfügen / schreiben | `schluessel` fest; mit „gilt ab“: `bezeichnung` (je Tag eindeutig), `bis_betrag` (Obergrenze je Vorhaben, leer = ohne Grenze, je Tag eindeutig), `einzelentscheidung` (eine Person mit „Kleinförderung entscheiden“ darf allein entscheiden), `hoechstzahl_jahr` (Stückelungsschutz, leer = keine Grenze), `nachweis_frist_monate` (0 bis 60). Plattform-Vorgabe ab 2000-01-01: Kleinförderung bis 300 € allein, höchstens 3; Regelförderung bis 2.000 €; Großförderung ohne Grenze; Nachweis je 3 Monate (Annahmen 13.9) |
| `antrag_entscheidung.foerderstufe_id` | Spalte | (wie Tabelle) | Stufe, nach der bewilligt wurde; nur mit Betrag (CHECK `antrag_entscheidung_stufe_nur_mit_betrag`). Gespeichert, damit spätere Änderungen der Liste alte Einordnungen nicht verschieben; ältere Entscheidungen ohne Stufe bleiben gültig |

Regeln im Dienst (`Antraege::entscheiden`):

- Stufe eines Betrags: die mit der kleinsten Obergrenze, die ihn umfasst, in der Fassung am Eingangstag des Antrags. Passt keine, lehnt Fundus die Bewilligung ab.
- Einzelentscheidung (Verfahren `einzelentscheidung`) nur mit dem Recht „Kleinförderung entscheiden“, nur in einer Stufe mit `einzelentscheidung` (bei Ablehnung zählt der beantragte Betrag), nicht zum Vertagen, und nur bis `hoechstzahl_jahr` Bewilligungen derselben Stufe je Antragsteller und Kalenderjahr des Beschlusses. Sie geht auch ohne Beratung: Fundus trägt die Zwischenstände „in Vorprüfung“ und „in Beratung“ nach, damit der Trigger jeden Wechsel prüfen kann.
- Fördervolumen (Vereinsparameter `foerderung.jahresvolumen`, leer = keine Grenze): Die Summe der Bewilligungen mit Beschlussdatum im Jahr darf es nicht übersteigen. Beschlüsse, die (auch künftig) aufgehoben sind, zählen nicht.
- Ohne angegebene Frist: Verwendungsnachweis `nachweis_frist_monate` der Stufe nach dem letzten Tag des Vorhabens, ohne Zeitraum nach dem Beschlusstag.

### Auszahlung und Verwendungsnachweis (Fachkonzept 13.4, 13.7; Migration `2026_11_22_180000_create_antrag_auszahlung`)

Nach der Zusage: Auszahlung, auch in Raten, mit Zweitfreigabe, dann Verwendungsnachweis, Prüfung und Abschluss. Fundus überweist nicht selbst: Die Kasse überweist von Hand im Online-Banking oder lädt die Überweisungsdatei hoch, in die eine freigegebene Auszahlung mit Bankverbindung kommt (seit Migration `2027_04_17_100000_foerderauszahlung_ueberweisen`, Abkürzung A9); gebucht wird im Kassenbuch. Dienste `App\Antraege\Auszahlungen` und `App\Antraege\Verwendungsnachweise`, Oberfläche in der Antragsakte. Neue Status: `ausgezahlt` (erste Rate freigegeben), `nachweis_offen` (alles ausgezahlt, Beschluss erledigt), `nachweis_geprueft`, `abgeschlossen` (von Hand). Übergänge in `antrag_status_uebergang`, CHECK `antrag_status_status_check` erweitert.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `antrag_auszahlung` | Ereignis mit zwei einmal setzbaren Abschlussgruppen (E-37: Freigabe, dann Buchung) | anfügen, UPDATE nur `freigabe_*` und `buchung_id` | `betrag` (> 0), `ausgezahlt_am`, `kommentar` (z. B. „1. Rate“), `erfasst_von`, `ohne_zweitfreigabe` (Freigabe abgeschaltet, Nachkontrolle I64), `bankverbindung_id` (Konto des Empfängers, eine Bankverbindung des Antragstellers oder eines anderen Partners; leer = Überweisung von Hand; Verweis statt IBAN-Kopie, damit die Löschregeln der Bankdaten greifen; Index), `buchung_id` (Buchung des Kontoumsatzes, eindeutig, CHECK `antrag_auszahlung_buchung`: nur nach der Freigabe). Entscheidung genau einmal: `freigabe_ergebnis` (`freigegeben`, `abgelehnt`), `freigabe_von`, `freigabe_am`, `freigabe_grund` (Pflicht bei Ablehnung). Erst freigegeben zählt die Auszahlung. Index auf `antrag_id`. Bis E-37 Tabelle `antrag_auszahlung_freigabe` |
| `antrag_verwendungsnachweis` | Ereignis | anfügen | was eingegangen ist (`inhalt`, `eingegangen_am`, `erfasst_von`); Nachgereichtes ist ein weiterer Eintrag. Index auf `antrag_id` |
| `antrag.nachweis_*` | einmal setzbare Spalten (E-37) | UPDATE nur diese Spalten | je Antrag eine Prüfung: `nachweis_geprueft_am`, `nachweis_ergebnis` (`in_ordnung`, `rueckforderung`), `rueckforderung` (Betrag genau bei Rückforderung, CHECK `antrag_nachweispruefung_rueckforderung`), `nachweis_bemerkung`, `nachweis_geprueft_von`. Bis E-37 Tabelle `antrag_nachweispruefung` |

Regeln in der Datenbank: Trigger-Funktion `pruefe_antrag_auszahlung()`: nur im Status „Zusage versandt“ oder „ausgezahlt“, und alle nicht abgelehnten Auszahlungen zusammen höchstens der bewilligte Betrag (letzte Entscheidung mit Betrag); dieselbe Advisory-Sperre je Antrag wie beim Status. `pruefe_auszahlung_freigabe()` (beim Setzen von `freigabe_am`): Wer erfasst hat, gibt nicht selbst frei, außer die Auszahlung ist als `ohne_zweitfreigabe` erfasst (I63). Im Dienst: erfassen mit „Anträge bearbeiten“ oder „Kassenbuch buchen“, freigeben und ablehnen mit „Auslagen freigeben“; ob eine Zweitfreigabe nötig ist, entscheidet `freigabe.kleinfoerderung` (Bewilligung als Einzelentscheidung) bzw. `freigabe.auszahlung`. Nachweis und Prüfung mit „Anträge bearbeiten“, nur in „ausgezahlt“ oder „Verwendungsnachweis offen“; Rückforderung höchstens der ausgezahlte Betrag. Überfällig ist ein Nachweis, wenn die Frist der Entscheidung abgelaufen und noch nichts eingegangen ist (Arbeitsliste „Verwendungsnachweise überfällig“).

### Abstimmungen (Fachkonzept 12.3; Migrationen `2026_11_22_140000_create_konto_partner`, `2026_11_22_150000_create_abstimmungen`)

Jede stimmberechtigte Person stimmt selbst mit ihrem Konto ab (Entscheidung 18.11.2026). Dienste `App\Vorstand\Abstimmungen` und `App\Zugang\Benutzerkonten::partnerZuordnen`; Oberfläche Vorstand & Anträge › Abstimmungen und Verwaltung › Benutzer › Person zuordnen. Die Mitgliederversammlung stimmt nicht in Fundus ab.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `benutzer_partner` | Zeitreihe (`WITHOUT OVERLAPS` je Konto) | schreiben | `user_id` → `partner_id` mit `gueltig`; je Tag ein Partner je Konto. `zweitkonto` (E-40): Konto nur für die Administration derselben Person. Je Partner und Tag höchstens ein gewöhnliches und ein Zweitkonto (`EXCLUDE USING gist (partner_id, zweitkonto, gueltig)`) |
| `abstimmung` | Ereignis mit einmal setzbarem Schluss (E-37) | anfügen, UPDATE nur Schluss-Spalten | `gremium_id`, `verfahren` (`sitzung`, `umlauf`), `titel`, `wortlaut`, `eroeffnet_am`, `frist` (≥ Eröffnung), Regeln als Momentaufnahme der Vereinsparameter: `mehrheit` (`abgegeben`, `mitglieder`, `zwei_drittel`, `einstimmig`, `alle`), `quorum_prozent`, `umlauf_alle`, `befangene_anwesend`; optional `antrag_id` (Teilindex), `eroeffnet_von` |
| `abstimmung_stimmberechtigt` | Ereignis | anfügen | wer bei Eröffnung ein Amt mit Stimmrecht im Gremium hatte, je Person einmal (`PRIMARY KEY (abstimmung_id, partner_id)`) |
| `abstimmung_befangenheit` | Ereignis | anfügen | `art` (`freiwillig`, `ausschluss` nach § 34 BGB), `begruendung`, `erfasst_von`; je Person einmal, nur für Stimmberechtigte (FK) |
| `abstimmung_stimme` | Ereignis | anfügen | `stimme` (`ja`, `nein`, `enthaltung`), `abgegeben_von`, `abgegeben_um`; es zählt die letzte je Person, frühere bleiben als Verlauf. Index `(abstimmung_id, partner_id, id)` für genau diese Abfrage |
| `abstimmung` (Schluss) | einmal setzbare Spalten (E-37) | UPDATE nur diese Spalten | je Abstimmung einmal: `geschlossen_um`, `geschlossen_von`, Zahlen (`ja`, `nein`, `enthaltung`, `befangen`), `beschlussfaehig`, `angenommen` (CHECK: nur wenn beschlussfähig), `beschluss_id` (eindeutig); alle oder keine (`abstimmung_schluss_vollstaendig`). Bis E-37 Tabelle `abstimmung_schluss` |

Regeln in der Datenbank: Trigger-Funktion `pruefe_abstimmung_offen()` auf Stimme und Befangenheit (nicht nach dem Schluss; eine Stimme nur von Nicht-Befangenen und nur vom Konto, das am Eröffnungstag der Person zugeordnet war); `sperre_abstimmung_schluss()` ordnet Schluss und Stimmen über eine Advisory-Sperre je Abstimmung. Im Dienst: Frist, Recht „Gremien und Ämter pflegen“ für Eröffnen, Schließen und fremde Befangenheit; Ergebnis nach Mehrheit, Beschlussfähigkeit (Prozent der Stimmberechtigten, Befangene je nach Parameter anwesend) und im Umlauf nach § 32 Abs. 3 BGB (alle Nicht-Ausgeschlossenen stimmen mit Ja), sofern der Parameter das verlangt. Ein Umlauf schließt vor Ablauf der Frist nur mit Begründung (Kommentar im Änderungsprotokoll).

Abstimmung über einen Antrag (13.6, Migration `2026_11_22_160000_abstimmung_antrag_betrag`): `abstimmung.antrag_betrag` (> 0, nur mit `antrag_id`, CHECK `abstimmung_betrag_nur_mit_antrag`) ist der Betrag, über den abgestimmt wird (Vorgabe: der beantragte, höchstens dieser). Eröffnen geht nur in Beratung, je Antrag läuft höchstens eine Abstimmung; der Antrag geht auf „in Abstimmung“. Ist der Antragsteller stimmberechtigt, trägt Fundus seinen Ausschluss nach § 34 BGB ein. Der Schluss trägt die Entscheidung über `Antraege::entscheiden` ein: angenommen = bewilligt (unter dem beantragten Betrag teilbewilligt), nicht beschlussfähig = vertagt, sonst abgelehnt; `abstimmung.beschluss_id` zeigt auf den Beschluss der Entscheidung.

Getrennte Konten für Administration und Facharbeit (E-40, Migration `2027_01_11_100000_getrennte_konten_administration`): Trigger `konten_trennen` (Funktion `rollenzuweisung_konten_trennen()`) auf `rolle_zuweisung`, wenn eine Zuweisung aktiv wird: Ein Konto hat an keinem Tag zugleich eine Rolle mit und eine ohne Fachdaten (`rolle.fachdaten`), und ein Zweitkonto (`benutzer_partner.zweitkonto`) bekommt nur Rollen ohne Fachdaten. Früher beenden geht immer. Wer Fundus administriert und zugleich eine Fachrolle hat, bekommt so zwei Logins; das Zweitkonto zählt nicht für Portal, Abstimmungen und Anmeldelinks (Partner → Konto sucht nur gewöhnliche Konten).

Ämter nur für Mitglieder, Konten nur mit Person (Entscheidung 18.11.2026; Migration `2026_11_22_170000_amt_nur_fuer_mitglieder`): Trigger-Funktion `pruefe_amt_mitgliedschaft()` auf `amt_besetzung` (beim Anlegen und wenn sich Person oder Beginn ändern): Am ersten Tag der Besetzung hat die Person eine aktive Mitgliedschaft. Gilt für jedes Gremium. Endet die Mitgliedschaft später, bleibt die Besetzung bestehen und erscheint auf der Startseite als „Amtsträger ohne Mitgliedschaft“ (`Besetzungen::ohneMitgliedschaft`). Jedes neue Konto bekommt im Dienst eine Person (`benutzer_partner`); die Ersteinrichtung legt für Administrator und Vorsitz je eine Person an. Konten ohne Person zeigt die Startseite („Konten ohne Person“, `Benutzerkonten::ohnePerson`).

## Veranstaltungen und Helferplanung (Fachkonzept 5.4.12, 14.2, Migrationen `2026_11_24_100000_create_veranstaltungen`, `2026_12_20_110000_veranstaltung_ohne_zustand`)

Veranstaltungen mit Anmeldung, Warteliste und Helferdiensten. Geschrieben wird nur über `App\Veranstaltungen\Veranstaltungen`, `Anmeldungen` und `Dienste`; Oberfläche Vereinsleben › Veranstaltungen (Recht `veranstaltungen_planen`, Funktionsschalter `veranstaltungen.aktiv`).

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `veranstaltung` | Stammdaten ohne Zeitreihe (E-37) | schreiben | `bezeichnung` (Titel), `art` (`fest`, `benefiz`, `infoabend`, `arbeitseinsatz`, `sonstiges`), `beginn`, `ende` (`timestamp(0)` ohne Zeitzone, Ortszeit), `ort`, `verantwortlich_id` (→ `partner`), `zielgruppe` (`oeffentlich`, `mitglieder`, `gruppe`), `gruppe_id`, `anmeldung_erforderlich`, `teilnehmergrenze` (Personen), `abgesagt`, `absagegrund`, `projekt_id`, `angelegt_am`. Eine Verschiebung ändert die Zeile; frühere Planungsstände stehen im Änderungsprotokoll und erscheinen im Verlauf (`Veranstaltungen::verlauf`). Bis E-37 Anker mit `veranstaltung_zustand`, deren „gilt ab“ nur der Tag der Planung war (Erfassungszeit, E-01) |
| `veranstaltung_anmeldung` | Anker | anfügen | `veranstaltung_id`, `partner_id`; `UNIQUE (veranstaltung_id, partner_id)`: erneutes Anmelden nach einer Abmeldung ist ein neues Ereignis an derselben Anmeldung |
| `veranstaltung_anmeldung_ereignis` | Ereignis | anfügen | `anmeldung_id`, `status` (`angemeldet`, `warteliste`, `abgemeldet`, `teilgenommen`), `personen` (1–99), `zeitpunkt` (aus der Anwendung), `bemerkung`. Es gilt das letzte Ereignis (höchste `id`) |
| `dienst` | Stammdaten ohne Zeitreihe (E-37) | schreiben | `veranstaltung_id`, `bezeichnung`, `beginn`, `ende` (Zeitfenster), `benoetigt` (1–999), `gestrichen` (statt löschen; Zusagen bleiben). Bis E-37 Anker mit `dienst_zustand` |
| `dienst_zusage` | Ereignis | anfügen | `dienst_id`, `partner_id`, `status` (`zugesagt`, `abgesagt`, `erschienen`), `zeitpunkt`, `bemerkung`. Je Dienst und Helfer gilt das letzte Ereignis |

Regeln in der Datenbank: `veranstaltung_ende_nach_beginn`, `veranstaltung_grenze_nur_mit_anmeldung`, `veranstaltung_absage_begruendet`, `veranstaltung_grund_nur_bei_absage`, `dienst_ende_nach_beginn`, `veranstaltung_gruppe_nur_bei_zielgruppe_gruppe`. Die Warteliste (Grenze erreicht → `warteliste`) prüft der Dienst unter einer Zeilensperre auf die Veranstaltung (`SELECT … FOR UPDATE`; bis E-37 eine Advisory-Sperre, weil die Anwendung den Anker nicht ändern durfte). Nachrücken entscheidet ein Mensch.

Projekt-Bezug: `veranstaltung.projekt_id`, siehe [Projekte](#projekte-fachkonzept-1011-migration-2026_11_26_100000_create_projekte). Zielgruppe „Gruppe“ (Migration `2026_11_28_100000_veranstaltung_zielgruppe_gruppe`): `zielgruppe = 'gruppe'` mit `veranstaltung.gruppe_id` (→ `gruppe`, manuell oder regelbasiert), `CHECK ((zielgruppe = 'gruppe') = (gruppe_id IS NOT NULL))`; wer gemeint ist, ergibt sich am Tag der Veranstaltung.

Indizes: keine zusätzlichen. Die Anmeldungen einer Veranstaltung findet der eindeutige Schlüssel (führende Spalte `veranstaltung_id`); Ereignisse, Dienste und Zusagen sind je Verein wenige (Mengenabschätzung 5.10: ~8 Veranstaltungen, ~400 Anmeldungen, ~150 Zusagen im Jahr, ~10-mal so viele nach 10 Jahren).

## Gruppen (Fachkonzept 5.4.1, 6.4, Migration `2026_11_25_100000_create_gruppen`)

Benannte Personenkreise wie „Helferpool“, „Klassenvertretungen“, „Sponsoren“; später Empfängerkreise für Aussendungen und Einladungen. Geschrieben wird nur über `App\Gruppen\Gruppen`; Oberfläche Mitglieder › Gruppen. Recht `merkmale_gruppen_definieren` (Gruppen anlegen, ändern, auflösen; Vorgabe Vorsitz und Mitgliederverwaltung), Zugehörigkeit mit `mitglied_aendern`, Ansehen mit `mitglieder_sehen`.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `gruppe` | Anker | anfügen | nur `id`, `angelegt_am` |
| `gruppe_zustand` | Zustand (A+Z) | schreiben | `bezeichnung` (je Tag eindeutig: `gruppe_bezeichnung_eindeutig`), `zweck`, `verantwortlich_id` (→ `partner`), `art` (vorerst nur `manuell`) |
| `gruppe_partner` | Beziehung (B) | schreiben | `gruppe_id`, `partner_id`, `gueltig` = Zeitraum der Zugehörigkeit, `rolle` (z. B. „Sprecherin“). `UNIQUE (gruppe_id, partner_id, gueltig WITHOUT OVERLAPS)`: je Tag höchstens einmal; Wiedereintritt ist eine neue Zeile, Rollenwechsel eine Fortschreibung |

Auflösen beendet die Gruppe und alle Zugehörigkeiten am selben Tag; „Wer war am Tag X dabei?“ bleibt eine Abfrage auf `gueltig`.

Regelbasierte Gruppen (`art = 'regelbasiert'`, `filter_id`): siehe [Gespeicherte Filter](#gespeicherte-filter-und-regelbasierte-gruppen-fachkonzept-64-migration-2026_11_27_100000_create_gespeicherte_filter).

Indizes: keine zusätzlichen; der eindeutige Schlüssel beginnt mit `gruppe_id` und deckt die Mitgliederliste einer Gruppe ab. „Gruppen eines Partners“ durchsucht wenige hundert Zeilen.

## Projekte (Fachkonzept 10.11, Migration `2026_11_26_100000_create_projekte`)

Auswertungsdimension neben der Sphäre: „Schulfest 2027“, „Spendenaktion Schulgarten“, „Anschaffung Tablets“. Die Sphäre hängt bewusst nicht am Projekt, weil ein Schulfest Verkauf (wirtschaftlicher Geschäftsbetrieb) und Spenden (ideell) hat. Geschrieben wird nur über `App\Projekte\Projekte`; Oberfläche Kassenbuch › Projekte. Recht `projekte_pflegen` (Vorgabe Vorsitz, Stellvertretung, Kasse; die Rechtematrix 4.3 nennt Projekte nicht), Ansehen mit `finanzen_summen_sehen`.

| Tabelle / Spalte | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `projekt` | Anker | anfügen | `projektnummer` (fortlaufend aus `projektnummer_seq`, nie wiederverwendet; Anzeige nach `projekt.nummer_format`, Vorgabe `P-{nummer:3}`), `angelegt_am` |
| `projekt_zustand` | Zustand (A+Z) | schreiben | `bezeichnung`, `art` (`veranstaltung`, `spendenaktion`, `foerderprojekt`, `anschaffung`, `sonstiges`), `verantwortlich_id` (→ `partner`), `beschluss_id` (→ `beschluss`). **Laufzeit = Gültigkeit**: erster Beginn bis Ende des letzten Zustands; „beenden“ setzt das Ende |
| `buchung_zeile.projekt_id` | Spalte | wie `buchung_zeile` | Zuordnung einer Buchungszeile. Wird mit der Buchung festgeschrieben (I19); ein Storno übernimmt sie mit umgekehrtem Vorzeichen. Zuordnung außerhalb der Laufzeit ist erlaubt, die Oberfläche warnt (I27) |
| `veranstaltung.projekt_id` | Spalte | wie `veranstaltung` | „Veranstaltung gehört zu Projekt“ (5.4.12) |

Projektabrechnung (`Projekte::abrechnung`): Summen je Sphäre und Kategorie (Bezeichnung am Buchungsdatum), Einnahmen und Ausgaben getrennt; eine Stornozeile zählt in die Spalte der stornierten Zeile. Nicht festgeschriebene Buchungen zählen mit und werden als „offen“ ausgewiesen.

Noch nicht: Projektbezug von Forderung, Spende, Auslage, Bewilligung und Inventar; die Spalten kommen mit diesen Teilen.

Indizes: keiner auf `buchung_zeile.projekt_id` (~1.000 Buchungszeilen im Jahr, siehe Kassenbuch oben). Gemessen wird mit der Projektliste, wenn mehrere Jahre zusammenkommen.

## Rücklagen (Fachkonzept 10.9, 10.10; Migration `2027_03_14_100000_create_ruecklagen`)

Rücklagen nach § 62 AO sind Zweckbindungen eines Teils des Vermögens, keine Geldkonten (Anhang 23). Geld bewegt sich nur im Kassenbuch; hier steht, welcher Teil wofür gebunden ist. Der Stand ist immer die Summe der Bewegungen (abgeleitet, Funktion `ruecklage_stand`). Geschrieben wird nur über `App\Ruecklagen\Ruecklagen`; Oberfläche Kassenbuch › Rücklagen. Recht `ruecklagen_pflegen` „Rücklagen bilden und auflösen“ (Vorgabe Vorsitz, Stellvertretung, Kasse), Ansehen auch mit `finanzen_summen_sehen`. Funktionsschalter `kassenbuch.ruecklagen_aktiv`.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `ruecklage` | Anker, unveränderlich | anfügen | `art` (`zweck` § 62 Abs. 1 Nr. 1, `wiederbeschaffung` Nr. 2, `frei` Nr. 3), `angelegt_am`. Die Art ändert sich nie, weil sie bestimmt, nach welcher Vorschrift die Mittel gebunden sind |
| `ruecklage_zustand` | Zustand (A+Z) | schreiben | `bezeichnung`, `zweck`, `projekt_id` (→ `projekt`, optional), `beschluss_id` (→ `beschluss`, optional), `verwendung_bis` (bei Zweckrücklagen Pflicht im Dienst: „Verwendung geplant bis“) |
| `ruecklage_bewegung` | Ereignis, unveränderlich | anfügen | `ruecklage_id`, `art` (`eroeffnung`, `bildung`, `aufloesung_verwendung`, `aufloesung_wegfall`, `storno`), `stichtag` (bestimmt das Geschäftsjahr der Mittel), `betrag` (Bildung und Eröffnung positiv, Auflösung negativ, Storno umgekehrt zur aufgehobenen Bewegung), `beschluss_id`, `begruendung` (bei Eröffnung der Nachweis), `storno_von` (UNIQUE: höchstens ein Storno je Bewegung), `erfasst_von`, `erfasst_am` |

Regeln in der Datenbank: Vorzeichen passend zur Art (`ruecklage_bewegung_vorzeichen`), Bildung und Auflösung wegen Wegfall nur mit Beschluss (`ruecklage_bewegung_bildung_mit_beschluss`), Eröffnung mit Beschluss oder Nachweis, Storno mit Begründung und nur mit `storno_von`. Trigger `ruecklagenbewegung_pruefen` (BEFORE INSERT, Sperre je Rücklage per `pg_advisory_xact_lock`): ein Storno hebt genau eine Bewegung derselben Rücklage mit gleichem Stichtag und umgekehrtem Betrag auf; die laufende Summe darf ab dem Stichtag der neuen Bewegung an keinem Tag unter 0 fallen (auch rückwirkend).

Abgeleitet im Dienst: Höchstbetrag der freien Rücklage je Geschäftsjahr (⅓ Überschuss Vermögensverwaltung + 10 % der übrigen Mittel, Nachholung aus zwei Vorjahren, älteste zuerst), Vorschlag beim Auflösen aus den Ausgaben des Projekts seit der ersten Bindung, Rücklagenspiegel, Zuführung und Auflösung je Geschäftsjahr für die Mittelverwendungsrechnung (`App\Berichte\Mittelverwendung`, reine Rechnung ohne eigene Tabelle). Die Projektliste zeigt `ruecklage_stand` aller Rücklagen, deren heutiger Zustand auf das Projekt verweist.

Indizes: `ruecklage_bewegung_ruecklage_index (ruecklage_id, stichtag)`, weil der Trigger bei jeder neuen Bewegung und jede Standabfrage die Bewegungen einer Rücklage nach Stichtag liest (Integrität). Sonst keine: eine Handvoll Rücklagen.

## Partnerrollen (Fachkonzept 5.2, Migration `2027_05_05_120000_partnerrollen`)

Ein Partner kann mehrere Rollen zugleich haben (18.12.2026, Entscheidung „Abgeleitet + Katalog“). Organisation, Mitglied und Vorstand stehen schon in Fundus und werden nie gepflegt, sondern zum Stichtag abgeleitet (`partner_rollen_am`); so gibt es keine zweite Wahrheit neben Partnertyp, Mitgliedschaft und Amtsbesetzung. Alle anderen Rollen pflegt der Verein mit von–bis. Geschrieben wird nur über `App\Partner\Partnerrollen`; Oberfläche Mitglieder › Einstellungen › Partnerrollen (Katalog, Recht `merkmale_gruppen_definieren`) und Partneransicht, Zeile „Rollen“ (geben und beenden, Recht `mitglied_aendern`). Spalte „Rollen“ in Partner- und Mitgliederliste über den Feldkatalog (`Stammdatenfelder`, Feld `rollen`).

| Tabelle | Art | Rechte | Inhalt |
|---|---|---|---|
| `partnerrolle` | Katalog | schreiben | `schluessel` (Kleinbuchstaben, nie `organisation`, `mitglied`, `vorstand`), `bezeichnung` (eindeutig), `gilt_fuer` (`person`, `organisation`, `beide`), `reihenfolge`, `aktiv`. Vorgegeben: `lehrkraft` (Lehrer/in), `schueler` (Schüler/in) |
| `partner_rolle` | Beziehung mit Gültigkeit | schreiben | `partner_id`, `partnerrolle`, `gueltig`; `UNIQUE (partner_id, partnerrolle, gueltig WITHOUT OVERLAPS)`, der zugleich als Index des Fremdschlüssels dient. Wiederaufnahme = neue Zeile, Zeitreihe über `App\Support\Gueltigkeit\Zeitreihe` |

Regel in der Datenbank (Trigger `partner_rolle_pruefen`): Die Rolle passt zum Partnertyp (`gilt_fuer`); Familien haben keine gepflegten Rollen.

## Gespeicherte Filter und regelbasierte Gruppen (Fachkonzept 6.4, Migration `2026_11_27_100000_create_gespeicherte_filter`)

Gespeicherte Filter der Mitgliederliste („Ermäßigte in Mannheim“), vereinsweit (persönliche siehe unten). Geschrieben wird nur über `App\Mitglieder\GespeicherteFilter`; Oberfläche Mitglieder › Mitglieder › „Gespeicherte Filter“; gespeichert wird, was Filterfeld und Spaltenfilter (Trichter im Spaltenkopf, `App\Filament\Spaltenfilter`) gerade setzen. Anlegen, ändern, löschen mit `merkmale_gruppen_definieren`, anwenden mit `mitglieder_sehen`.

| Tabelle / Spalte | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `gespeicherter_filter` | Anker | anfügen | `liste` (vorerst nur `mitglieder`), `angelegt_am` |
| `gespeicherter_filter_zustand` | Zustand (A+Z) | schreiben | `bezeichnung` (je Tag eindeutig: `gespeicherter_filter_bezeichnung_eindeutig`), `beschreibung`, `definition` (jsonb-Objekt). Eine geänderte Regel gilt ab einem Datum; „Löschen“ = beenden |
| `gruppe_zustand.filter_id` | Spalte | wie `gruppe_zustand` | Regel einer regelbasierten Gruppe; `CHECK ((art = 'regelbasiert') = (filter_id IS NOT NULL))` |

Die Definition enthält nur feste Kriterien, nie SQL: `status` (`laufend` oder eine Liste von Status; ein einzelner Status älterer Filter gilt als Liste mit einem), `mitgliedsart` (IDs), `typ`, `ort` (Text in PLZ/Ort), `name`, `strasse`, `email`, `telefon` (Text „enthält“), `ohne` (Liste aus `strasse`, `email`, `telefon`: Angabe fehlt), `eintritt_ab`, `eintritt_bis`, `austritt_ab`, `austritt_bis` (Jahre; beim Austritt das Jahr des letzten Tags), `zahlweise` (`lastschrift`, `ueberweisung`, `bar`, `befreit`), `gruppe` (ID einer manuellen Gruppe). `App\Mitglieder\Mitgliederfilter` prüft sie (unbekanntes Kriterium = Fehler), wendet sie zum Stichtag an und beschreibt sie im Klartext (6.4, I69). Der Stichtag gehört nicht zur Definition.

Regelbasierte Gruppen speichern keine Zugehörigkeit: Mitglieder am Stichtag = Mitgliederliste am Stichtag mit der Regel (und deren Fassung), die an diesem Tag galt. Regeln in der Datenbank: Trigger `gruppe_art_fest` (die Art einer Gruppe ändert sich nie) und `gruppenzugehoerigkeit_nur_manuell` (keine gespeicherte Zugehörigkeit an einer regelbasierten Gruppe). Ein Filter, den eine Gruppe nutzt, lässt sich nicht löschen (Dienst).

Indizes: keine; wenige Dutzend Filter je Verein.

## Freie Merkmale (Fachkonzept 5.4.1, 6.4, I24, Migration `2026_11_29_100000_create_freie_merkmale`)

Zusatzangaben, die der Verein selbst definiert („Kind in Klasse“, „Helferbereitschaft“, „Branche“), als eigene Zeitreihe je Definition statt Zusatzspalten am Partner (Abwägung 5.5). Fundus gibt keine Merkmale vor. Geschrieben wird nur über `App\Merkmale\Merkmale` (Definitionen) und `App\Merkmale\Merkmalswerte` (Werte); Oberfläche Mitglieder › Merkmale und Partneransicht. Definieren mit `merkmale_gruppen_definieren`, Werte pflegen mit `mitglied_aendern`, sehen mit dem Recht, das die Definition nennt.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `merkmalsdefinition` | Anker | anfügen | `datentyp` (`text`, `zahl`, `datum`, `janein`, `auswahl`) und `gilt_fuer` (`person`, `organisation`, `beide`); beide ändern sich nie, damit alte Werte lesbar bleiben |
| `merkmalsdefinition_zustand` | Zustand (A+Z) | schreiben | `bezeichnung` (je Tag eindeutig), `auswahlwerte` (text[], genau bei Auswahl; Trigger `merkmalsdefinition_auswahl`), `recht_sehen` (→ `recht`), `im_portal`, `aufbewahrungsklasse` (→ `aufbewahrungsklasse`), `erlaeuterung`. Auslaufen = beenden; alle Werte enden am selben Tag |
| `merkmalswert` | Anker | anfügen | `partner_id`, `merkmalsdefinition_id`; `UNIQUE (partner_id, merkmalsdefinition_id)` |
| `merkmalswert_zustand` | Zustand (A+Z) | schreiben | `wert` als Text in fester Schreibweise: Zahl mit Punkt, Datum `JJJJ-MM-TT`, `ja`/`nein`, bei Auswahl einer der Auswahlwerte |

Regeln in der Datenbank (Trigger `merkmalswert_pruefen`): Partnertyp passt zu `gilt_fuer`; die Definition gilt im ganzen Zeitraum des Werts (I24, über `range_agg` der Definitionszustände); der Wert passt zum Datentyp und bei Auswahl zu den Auswahlwerten am Beginn des Zeitraums.

Noch nicht: „erforderliche Einwilligung“ und Pflege im Portal. Merkmale als Filterkriterium: siehe unten (Migration `2026_12_01_100000_merkmale_im_filter`).

Indizes: keine zusätzlichen; der eindeutige Schlüssel beginnt mit `partner_id` und deckt die Partneransicht ab.

## Persönliche gespeicherte Filter (Fachkonzept 6.4, Migration `2026_11_30_100000_persoenliche_filter`)

Neben den vereinsweiten Filtern kann jede Person eigene Filter speichern, die nur sie sieht und ändert (18.11.2026). Dafür braucht es kein weiteres Recht; anwenden setzt weiter `mitglieder_sehen` voraus.

| Tabelle / Spalte | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `gespeicherter_filter.besitzer_id` | Spalte → `users` | wie `gespeicherter_filter` | leer = vereinsweit; sonst der persönliche Filter dieser Person |

- Die Bezeichnung ist nicht mehr vereinsweit eindeutig, sondern je Besitzer (vereinsweit zählt als ein Besitzer). Der Constraint `gespeicherter_filter_bezeichnung_eindeutig` entfällt; `App\Mitglieder\GespeicherteFilter` prüft das.
- Eine regelbasierte Gruppe rechnet nur mit einem vereinsweiten Filter, sonst hinge eine gemeinsame Gruppe am privaten Filter einer Person: Trigger `gruppe_regel_vereinsweit` auf `gruppe_zustand` (SQLSTATE 23514).
- Der Besitzer eines Filters ändert sich nie; aus einem persönlichen wird kein vereinsweiter. Wer einen persönlichen Filter für alle haben will, speichert ihn neu als vereinsweit.

Indizes: keine; wenige Filter je Person.

## Freie Merkmale im Mitgliederfilter (Fachkonzept 6.4, 5.4.1, Migration `2026_12_01_100000_merkmale_im_filter`)

Neues Kriterium `merkmal` in der Filterdefinition (`App\Mitglieder\Mitgliederfilter`): `{"id": <merkmalsdefinition>, "wert": "<Text>"}`; ohne `wert` heißt es „irgendein Wert gesetzt“. Verglichen wird mit dem gespeicherten Wert am Stichtag; Zahl, Datum und ja/nein werden vorher in die gespeicherte Schreibweise gebracht.

Ein Merkmal kann ein eigenes Recht zum Sehen haben (`merkmalsdefinition_zustand.recht_sehen`). Damit keine Gruppe ein geschütztes Merkmal verrät (18.11.2026):

- Vereinsweite Filter (und damit regelbasierte Gruppen) nutzen nur Merkmale mit `recht_sehen = 'mitglieder_sehen'`, solange der Filter gilt. Trigger `filter_merkmal_fuer_alle` auf `gespeicherter_filter_zustand`.
- Umgekehrt bleibt ein Merkmal für alle sichtbar, solange ein vereinsweiter Filter es nutzt. Trigger `merkmal_recht_in_filtern` auf `merkmalsdefinition_zustand`.
- Persönliche Filter dürfen jedes Merkmal nutzen. Die Mitgliederliste bietet nur Merkmale an, die die Person sieht, und wendet keinen Filter mit einem anderen an (auch nicht über die Adresse).

Beide Trigger melden SQLSTATE 23514; die Dienste `GespeicherteFilter` und `Merkmale` prüfen vorher mit verständlicher Meldung. Keine neue Tabelle, darum weder Protokoll noch Rechte.

## Freie Merkmale an der Mitgliedschaft (Fachkonzept 5.4.1, Migration `2026_12_02_100000_merkmale_an_mitgliedschaft`)

Ein Merkmal kann statt am Partner an einer Mitgliedschaft hängen, zum Beispiel „Beitritt über“. Nach einem Wiedereintritt hat die neue Mitgliedschaft dann ihren eigenen Wert, und die alte behält ihren.

| Tabelle / Spalte | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `merkmalsdefinition.gilt_fuer` | Spalte | wie bisher | zusätzlich `mitgliedschaft` |
| `merkmalswert.mitgliedschaft_id` | Spalte → `mitgliedschaft` | wie `merkmalswert` | Träger des Werts, wenn das Merkmal für Mitgliedschaften gilt |

- Genau ein Träger je Wert: `CHECK (num_nonnulls(partner_id, mitgliedschaft_id) = 1)` (`merkmalswert_ein_traeger`); eindeutig je Mitgliedschaft und Definition (`merkmalswert_einmal_je_mitgliedschaft`).
- Der Trigger `merkmalswert_pruefen` prüft zusätzlich, dass Träger und „gilt für“ zusammenpassen: Merkmale für Mitgliedschaften nur an einer Mitgliedschaft, alle anderen nur am Partner.
- Der Filter der Mitgliederliste (`merkmal`) findet Werte am Partner und an der jeweiligen Mitgliedschaft.

Indizes: keine zusätzlichen; der eindeutige Schlüssel beginnt mit `mitgliedschaft_id`.

## Löschliste (Fachkonzept 17.4, I68, Migration `2026_12_03_100000_loeschliste`)

Erster Schritt der Löschliste: Sie zeigte nur an; das Anonymisieren kam später dazu. Dienst `App\Datenschutz\Loeschliste` (liest nur), Oberfläche Verwaltung › Löschliste mit dem Recht `loeschliste_freigeben` (Vorsitz, Datenschutz).

| Tabelle / Spalte | Änderung |
|---|---|
| `aufbewahrungsklasse.beginn` | zusätzlich `Ereignis`: Die Frist läuft ab einem fachlichen Ereignis (z. B. der Ablehnung) |
| `aufbewahrungsklasse` | neue Zeile `aufnahmeantrag`: nicht angenommene Aufnahmeanträge, 6 Monate ab Ablehnung |

Wer auf die Liste kommt (keine Mitgliedschaft läuft am Tag oder beginnt noch):

- **ehemalige Mitglieder:** Frist `mitgliedsunterlage` ab dem 1. Januar nach dem letzten Austritt;
- **abgelehnte Aufnahmeanträge**, wenn die Person nie Mitglied war: Frist `aufnahmeantrag` ab der Ablehnung.

Hinderungsgründe (I68), bei jedem Aufruf neu ermittelt:

- offener Saldo im Mitgliedskonto (Forderung oder Guthaben);
- ein laufendes Amt;
- ein zugeordnetes Benutzerkonto.

Offene Klärungsfälle und Betroffenenanfragen kommen mit ihren Bereichen dazu, ebenso Spender, Helfer und Interessenten ohne Mitgliedschaft.

Indizes: keine; die Liste rechnet über wenige tausend Partner.

## Kommunikation: Zwecke, Einwilligungen, Vorgaben (Fachkonzept 5.6, 11.2, 11.4, Migration `2026_12_04_100000_kommunikation_kanalwahl`)

Erster Teil des Kommunikations-Kerns: alles, was die Kanalwahl braucht. Vorlagen, Aussendungen, Nachrichten und Briefstapel folgen.

| Tabelle | Art | Inhalt |
|---|---|---|
| `einwilligungszweck` | K | Schlüssel, Bezeichnung, `double_opt_in` (wirksam erst nach Bestätigung), Erläuterung. Muster: Vereinsinformation, Werbung und Spendenaufrufe (beide mit Double-Opt-in), Fotos, Veröffentlichung, Geburtstag |
| `kommunikationszweck` | K | Schlüssel, Bezeichnung, `pflicht`, `einwilligung_noetig` (`nie`, `nichtmitglieder`, `immer`) mit `einwilligungszweck`, `kanaele` (Teilmenge von `email`, `brief`, `portal`), `standardkanal`, `gruppe` und `reihenfolge` (Thema und Platz auf der Seite „Texte“, `App\Kommunikation\Textthemen`). Der Zweck `alle` trägt die allgemeine Vorgabe. Der Zweck `antwort` („Antwort auf eine E-Mail“, nur E-Mail, ohne Einwilligung) gilt für Antworten aus dem Vereinspostfach; Platzhalter `antworttext` und `betreff_original`. Der Zweck `mandatsbestaetigung` („Begrüßung mit Mandatsbestätigung“, Pflicht, E-Mail oder Brief) begrüßt ein neues Mitglied und bestätigt das Mandat; Platzhalter wie bei der Vorabankündigung plus `erteilt_am`. Der Zweck `persoenlich` („Persönliche Nachricht“, E-Mail oder Brief, ohne Einwilligung; Migration `2027_01_16_100000_persoenliche_nachricht`) ist die Mail oder der Brief an eine einzelne Person aus der Partneransicht; Platzhalter `betreff` und `nachrichtentext`, den Kanal wählt die schreibende Person (`App\Kommunikation\PersoenlicheNachrichten`). Die Zwecke `begruessung` („Begrüßung“, Pflicht, E-Mail oder Brief; Platzhalter `mandatshinweis`) und `aufnahme_abgelehnt` („Ablehnung des Aufnahmeantrags“, Pflicht, E-Mail oder Brief) kommen mit Migration `2027_02_06_100000_anlass_nachrichten` dazu, `mandat_widerruf` („Bestätigung des Mandatswiderrufs“; Platzhalter `mandatsreferenz`, `widerruf_ab`), `mandat_kontowechsel` („Mitteilung zum Kontowechsel“; `mandatsreferenz`, `wechsel_ab`, `iban_gekuerzt`, `kontoinhaber`, `einzug`), `beitragsaenderung` („Mitteilung zur Beitragsänderung“; `jahresbeitrag`, `aenderung_ab`, `einzug`) und `streichung` („Mitteilung über die Streichung“) mit `2027_02_07_100000_anlass_nachrichten_teil_b`, alle Pflicht, E-Mail oder Brief; ob Fundus sie bei Aufnahme, Annehmen oder Ablehnen eines Antrags vorschlägt, steht in den Vereinsparametern `kommunikation.anlass_*` (`App\Kommunikation\Anlaesse`, `App\Kommunikation\Anlassnachrichten`). Der Zweck `mandat_erbitten` („Bitte um ein neues SEPA-Mandat“, Pflicht, E-Mail oder Brief; Migration `2027_04_17_100000_kommunikationszweck_mandat_erbitten`) bittet den Zahler eines verfallenen oder gesperrten Mandats um ein neues; Platzhalter `mandatsreferenz`, `mandat_verfallen` (Bedingung) und `portal_link`, die Werte liefert `App\Lastschrift\Mandatsbitten`, die Nachricht entsteht als persönliche Nachricht. Der Zweck `ruecklastschrift` („Mitteilung zur Rücklastschrift“, Pflicht, E-Mail oder Brief; Migration `2027_04_30_100000_ruecklastschrift_mitteilung`) schreibt Zahler nach einer Rücklastschrift an; Platzhalter `rueckgabegrund`, `rueckgabetag`, `mandatsreferenz`, `forderungen`, `betrag`, `gebuehr`, die Bedingungen `konto_ungueltig`, `widerspruch`, `erneuter_einzug`, `bitte_ueberweisen` und `portal_link`, die Werte liefert `App\Lastschrift\Ruecklastschriftmitteilungen`. Eine Einzelnachricht kann auch von einer anderen Vorlage ausgehen; dann tragen `nachricht.zweck` und `nachricht.vorlage_fassung_id` deren Zweck und Fassung, der gespeicherte Inhalt ist der bearbeitete Text |
| `einwilligung` | B, Zeitreihe je Partner und Einwilligungszweck | `erteilt`, `weg` (Formular, schriftlich, Portal, E-Mail, mündlich, Altdatenübernahme), `wortlaut`, `bestaetigt_am`. Widerruf = Fortschreibung auf `erteilt = false` |
| `kommunikationsvorgabe` | B, Zeitreihe je Partner und Kommunikationszweck | `kanal`, optional `anschrift_id` (nur bei Brief) bzw. `email_adresse_id` (nur bei E-Mail) |

Integrität in der Datenbank:

- Standardkanal muss zulässig sein; Pflichtkommunikation braucht nie eine Einwilligung; Einwilligungszweck genau dann, wenn eine nötig sein kann (CHECK).
- Eine erteilte Einwilligung hat einen Wortlaut; bestätigt werden kann nur eine erteilte (CHECK).
- Trigger `kommunikationsvorgabe_pruefen`: Kanal für den Zweck zulässig, Anschrift und E-Mail-Adresse gehören dem Partner.
- Keine Überschneidungen je Partner und Zweck (`WITHOUT OVERLAPS`). Alle vier Tabellen im Änderungsprotokoll, Recht *schreiben*.

**Schnittstelle Kanalwahl** (`App\Kommunikation\Kanalwahl::fuer($partnerId, $zweck, $versandtag)`): Jeder Bereich, der Nachrichten erzeugt (Vorabankündigung im Lastschriftlauf: Zweck `vorabankuendigung`; Mahnung: `mahnung`; Kündigungsbestätigung: `kuendigungsbestaetigung` …), fragt hier nach dem Weg. Ergebnis ist ein `Zustellweg`:

| Feld | Bedeutung |
|---|---|
| `kanal` | `email`, `brief`, `portal` oder `null` (kein Versand) |
| `email`, `emailAdresseId` / `anschrift`, `anschriftId` | Ziel als Text und als Verweis; für die Momentaufnahme an der Nachricht (5.4.8) |
| `begruendung` | Liste in Klartext, z. B. „Standardkanal: E-Mail“, „keine zustellbare E-Mail-Adresse“, „Rückfall auf Brief“ |
| `klaerung` | E-Mail war gewünscht, fehlt aber oder ist unzustellbar (Klärungsfall, 11.3) |
| `ausgeschlossen` | Grund für „kein Versand“: verstorben, keine Einwilligung (…), nicht zustellbar |

Regeln in der Reihenfolge von 5.6: verstorben → kein Versand; Einwilligung, wenn der Zweck sie verlangt (bei `nichtmitglieder` nur, wenn am Versandtag keine aktive oder ruhende Mitgliedschaft besteht; bei Double-Opt-in erst ab `bestaetigt_am`); Vorgabe für den Zweck, sonst allgemeine Vorgabe, sonst Standardkanal (eine Vorgabe mit unzulässigem Kanal wird übergangen); ohne gültiges Ziel Rückfall in der Reihenfolge E-Mail, Brief, Portal, soweit für den Zweck zulässig. E-Mail ohne Vorgabe: bestätigte Adresse vor unbestätigter, neuere vor älterer. Brief ohne Vorgabe: Postanschrift, Wohnanschrift, Rechnungsanschrift. Portal: Partner hat am Versandtag ein Benutzerkonto. Kommunikationssperre und „Mitgliedschaft beendet“ kommen mit den Aussendungen.

Indizes: keine zusätzlichen; die zeitlichen Schlüssel beginnen mit `partner_id`.

## Schwärzen im Änderungsprotokoll, Anonymisieren (Fachkonzept 17.4 Nr. 3 bis 5, E-35, Migration `2026_12_05_100000_protokoll_schwaerzen`)

| Tabelle / Funktion | Inhalt |
|---|---|
| `protokoll_schwaerzung` | Nachweis je Löschvorgang: Partner, Grund, `lfd_nrn` (geschwärzte Einträge), angelegt am. Anwendung nur lesen, unveränderlich, selbst im Änderungsprotokoll |
| `protokoll_schwaerzen(partner, grund, lfd_nrn)` | SECURITY DEFINER: legt den Nachweis an und ersetzt bei den Einträgen `alt`/`neu` (wo nicht leer) durch `{"geschwaerzt": true}`, `kommentar` und `bezug` durch NULL |
| Trigger `unveraenderlich` am Protokoll | jetzt Funktion `protokoll_nur_schwaerzen()`: UPDATE nur in genau dieser Form und nur für Einträge, die ein Nachweis nennt; nie für Einträge von `protokoll_schwaerzung`; DELETE und TRUNCATE weiter verboten |
| `protokoll_pruefen()` | ein Eintrag gilt als in Ordnung, wenn sein Inhalt zum Hash passt **oder** er genau geschwärzt ist und ein Nachweis ihn nennt. Kette (`vorher_hash`) und Lückenlosigkeit werden immer geprüft; der tägliche Prüfwert ändert sich durch Schwärzen nicht |

Anonymisieren (`App\Datenschutz\Anonymisierung`, Verwaltung › Löschliste › „Anonymisieren …“, Recht `loeschliste_freigeben`): nur für Personen, die heute „jetzt löschbar“ sind. In einer Transaktion mit Änderungsart „Anonymisierung“ (Kommentar = Grund):

- `personenname` aller Zeitstände: Vorname „Anonymisiert“, Nachname „Partner <Nummer>“, Rest leer; `organisationsname` entsprechend (auch `briefanrede` geleert);
- gelöscht: `personendaten`, `anschrift_zustand`, `adressabgleich_ergebnis`, `email_adresse_zustand`, `telefonnummer_zustand`, `merkmalswert_zustand` (am Partner und an seinen Mitgliedschaften), `einwilligung`, `kommunikationsvorgabe`, `notiz` (seit Migration `2027_01_15_100000_notiz`);
- geschwärzt: alle Protokolleinträge dieser Tabellen zum Partner bzw. zu seinen Ankern, auch die gerade entstandenen.

Es bleiben Anker (Partner, Anschrift, E-Mail, Telefon, Merkmalswert ohne Wert), Mitgliedschaften, Beiträge, Forderungen, Kassenbuch und Lastschrift (längere Fristen, § 147 AO). Bankverbindungen, SEPA-Mandate und Dokumente folgen mit ihren eigenen Fristen. Anonymisierte Personen stehen nicht mehr auf der Löschliste.

Indizes: keine zusätzlichen; die Suche nach den Einträgen läuft selten und über wenige Tabellen.

## Kommunikation: Vorlagen (Fachkonzept 5.4.8, 11.3, Migration `2026_12_05_100000_create_vorlagen`)

Texte für E-Mails und Briefe, je Zweck, für einen oder beide Kanäle, in Markdown mit Platzhaltern `{{name}}` (Abwägung „Brief- und Mail-Layout“: eine Quelle für E-Mail und Brief). Dienste `App\Kommunikation\Vorlagen`, `Platzhalter`, `Textsatz`; Oberfläche Post & Dokumente › Texte. Pflegen mit „Rundmail an alle“.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `vorlage` | Anker | anfügen | `zweck` (FK `kommunikationszweck`, nicht `alle`), `kanal` (`email`, `brief`, `beide`); beides fest. `abgeloest_am` einmal setzbar (E-37): durch Trennen oder Zusammenlegen abgelöst; Fassungen bleiben, neue gibt es keine (`pruefe_vorlage_fassung`). Wählbar für einen Kanal: Sicht `vorlage_je_kanal` (`id`, `zweck`, `kanal`, `fuer_beide`). Migration `2027_03_30_140000` legt gleiche Paare zusammen: neue Vorlage mit allen Fassungen der E-Mail-Vorlage, beide alten abgelöst. **Eigene Vorlagen** (Migration `2027_05_01_100000_eigene_vorlagen`, 5.12.2026): `eigen boolean NOT NULL DEFAULT false`. Eine eigene Vorlage hat einen eigenen Namen, steht nur in der Auswahl der Schreib-Dialoge und wird nie vorbelegt oder von einer Automatik genommen; anlegen darf sie, wer Nachrichten an einzelne Personen schreibt. `vorlage_je_kanal` zeigt nur Standardvorlagen (`NOT eigen`). Sicht `vorlage_waehlbar` (`id`, `zweck`, `kanal`, `fuer_beide`, `eigen`; Rechte lesen): alle nicht abgelösten Vorlagen für die Auswahl. Die Migration macht je Zweck und Kanal die älteste zur Standardvorlage; weitere werden als eigene Vorlage kopiert (alle Fassungen und Anlagen) und das Original abgelöst |
| `vorlage_fassung` | Ereignis | anfügen | `version` (lückenlos je Vorlage), `gilt_ab` (seit `2027_03_29_240000_vorlage_mehrmals_am_tag` auch mehrfach am selben Tag, dann gilt die höhere Version), `bezeichnung`, `betreff`, `text` (Markdown), `aenderungsgrund` (ab Fassung 2 Pflicht, CHECK `vorlage_fassung_grund`), `erstellt_von`, `erstellt_am`. Es gilt die Fassung mit dem spätesten `gilt_ab` bis zum Stichtag |

Mustertexte aktualisieren (`Mustertexte::vergleich`): Ob der Verein eine Vorlage nie geändert hat, sagt ein Vergleich der neuesten Fassung mit den Prüfsummen aller je mitgelieferten Mustertexte (`resources/katalog/mustertexte-fassungen.json`). Wer ein Muster ändert, ergänzt dort die neue Prüfsumme; die alten bleiben, ein Test achtet darauf.

Regeln in der Datenbank: Trigger-Funktion `pruefe_vorlage_kanal()` (der Kanal ist für den Zweck zulässig, laut `kommunikationszweck.kanaele`; `beide` nur, wenn der Zweck beide kennt); `pruefe_vorlage_fassung()` (nächste Version = bisher höchste + 1, Advisory-Sperre je Vorlage). Im Dienst: nur Platzhalter aus `Platzhalter::KATALOG` (Name, Anrede, Mitgliedsnummer, Verein, Datum) und `Platzhalter::JE_ZWECK` (z. B. für `vorabankuendigung`: Gläubiger-ID, Mandatsreferenz, Betrag, Fälligkeit, IBAN gekürzt, Kontoinhaber; die Werte liefert der auslösende Bereich). Platzhalter liefern nur Werte, keine Sätze (23.11.2026); was vom Fall abhängt, wählt die Vorlage mit `{{#wenn name}} … {{#sonst}} … {{/wenn}}` (gilt, wenn der Wert nicht leer ist; Ja/Nein-Werte sind „ja“ oder leer). `Platzhalter::bedingungen()` löst sie vor dem Markdown-Satz auf, `Platzhalter::bedingungsfehler()` prüft beim Speichern, dass sie geschlossen sind und keine unbekannte Marke vorkommt. Die Briefanrede ist die eigene des Partners, sonst nach dem Vereinsparameter `kommunikation.anrede_stil`. `Textsatz` löst erst die Bedingungen auf, setzt dann das Markdown (HTML im Vorlagentext maskiert, unsichere Links entfernt) und zuletzt die HTML-maskierten Werte ein; der Textteil der E-Mail ist das Markdown mit eingesetzten Werten.

Indizes: keine zusätzlichen; Fassungen werden über den eindeutigen Schlüssel `(vorlage_id, gilt_ab)` gefunden.

## Kommunikation: Aussendungen und Nachrichten (Fachkonzept 5.4.8, 11.3, I69, Migration `2026_12_05_110000_create_aussendungen`)

Eine Aussendung ist eine Rundmail oder ein Serienbrief an eine Gruppe oder an die Treffer eines gespeicherten Filters. Dienst `App\Kommunikation\Aussendungen`; Oberfläche Post & Dokumente › Postausgang › Aussendungen. Vorbereiten, Freigeben und Verwerfen mit „Rundmail an alle“. Alles nur anfügen, bis auf die einmal setzbare Entscheidung: eine falsche Aussendung wird verworfen und neu vorbereitet.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `aussendung` | Ereignis | anfügen | `zweck`, `titel`, `fassung_email_id` / `fassung_brief_id` (die Vorlagenfassung je Kanal, mindestens eine), `auswahl_art` (`gruppe` oder `filter`, mit genau der passenden ID; `beitrag_offen` ohne ID, nur beim Zweck `beitragsinformation`, CHECK `aussendung_beitrag_offen_nur_beitragsinformation`, Migration `2027_04_16_100000_aussendung_beitragsinformation`: Schuldner offener Beitragsforderungen zur Überweisung ohne Beitragsinformation oder Mahnung seit dem Entstehen der Forderung, `App\Beitraege\Beitragsinformationen`, Fachkonzept 7.4 Schritt 5), `auswahl_klartext` (inkl. Empfängerzahl, I69), `stichtag` (Auswahl), `versandtag` (Kanalwahl, Adressen, Anrede, Fassung), `vorbereitet_von`, `vorbereitet_am`, `versammlung_id` (nur beim Zweck `einladung_mv`, CHECK `aussendung_versammlung_nur_einladung`; Migration `2026_12_30_110000_aussendung_versammlung`: Ort, Zeit und Tagesordnung dieser Versammlung gehen in die Platzhalter der Vorlage ein) |
| `aussendung_empfaenger` | Ereignis | anfügen, UPDATE nur eigener Text und Herausnahme | je Partner das Ergebnis der Kanalwahl am Versandtag: `kanal` (`email`, `brief`, `portal`), `ziel` (Adresse in Klartext), `begruendung`, `klaerung`, sonst `ausgeschlossen` mit Grund (CHECK: genau eins von Kanal und Grund). Schlüssel `(aussendung_id, partner_id)` |
| `aussendung.entschieden_am`, `.entschieden_von`, `.entscheidung`, `.entscheidungsgrund` | einmal setzbare Spalten (E-37) | UPDATE nur diese Spalten | `freigegeben` oder `verworfen` (mit Grund, `aussendung_verworfen_begruendet`); alle oder keine (`aussendung_entscheidung_vollstaendig`). Je Aussendung genau eine Entscheidung, auch bei gleichzeitigen Klicks (Trigger `einmal_setzen`). Bis `2027_03_15_110000_folgetabellen_als_spalten` Tabelle `aussendung_ereignis` |
| `nachricht` | Ereignis | anfügen, UPDATE nur Inhalt | Momentaufnahme, unveränderlich, sobald sie im Ausgang entschieden ist (E-48), „was hat wer wohin bekommen“ (5.4.8): `partner_id`, `zweck`, `kanal` (`email`, `brief`), `ziel`, `vorlage_fassung_id`, `betreff`, `inhalt_html` (Pflicht bei E-Mail), `inhalt_text`, `erzeugt_am`; `aussendung_id` optional (Einzelnachrichten anderer Bereiche folgen); Antworten aus dem Vereinspostfach (Migration `2026_12_23_100000_antworten_mit_fadenbezug`): `eingangsmail_id` (die beantwortete Mail, höchstens eine Antwort je Mail; seit `2027_05_01_110000_antwort_mit_zweck` auch mit dem Zweck der gewählten Vorlage, z. B. `kuendigungsbestaetigung`), `in_antwort_auf` und `referenzen` (Kennungen für die Kopfzeilen In-Reply-To und References). CHECK `nachricht_antwort_mit_mail` (Zweck `antwort` genau mit Mail; seit `2027_04_27_100000_ausgehende_post_zusammenlegen` ersetzt durch `nachricht_eingangsmail_passt`), `nachricht_antwort_nur_per_email`, `nachricht_referenzen_mit_antwort`. Seit derselben Migration auch Weiterleitungen und Kontaktantworten ohne Partner und ohne Vorlage (Abschnitt „Ausgehende Post in einer Struktur“) |

Regeln in der Datenbank: `pruefe_aussendung_vorlage()` (die Fassung je Kanal gehört zu einer Vorlage mit demselben Zweck und genau diesem Kanal); `pruefe_nachricht_aussendung()` (Nachrichten einer Aussendung erst nach ihrer Freigabe, nur an Partner, die mit diesem Kanal in der Empfängerliste stehen, mit Zweck und Fassung der Aussendung). Im Dienst: Versandtag nicht in der Vergangenheit (auch bei der Freigabe); Zwecke mit eigenen Platzhaltern (z. B. Vorabankündigung) laufen nicht als Aussendung, mit Ausnahme der Einladung zur Mitgliederversammlung (`Platzhalter::MIT_BEZUG`): Sie bringt ihre Versammlung mit, und `Versammlungen::platzhalter` liefert `versammlung_art`, `versammlung_datum`, `versammlung_beginn`, `versammlung_ort`, `versammlung_form`, `versammlung_zugang` und `tagesordnung` bei Vorschau und Freigabe. Eine Vorlage mit diesen Platzhaltern lässt sich nur mit Versammlung vorbereiten; nach der Freigabe ändern sich Ort, Zeit und Tagesordnung der Versammlung nicht mehr (`Versammlungen::geplante`), und `Versammlungen::pruefen` meldet eine Einladung, die zu einer anderen Versammlung gehört; Portal-Empfänger und Empfänger ohne Vorlage für ihren Kanal bekommen keinen Versand, mit Grund.

Indizes: `nachricht_partner_index (partner_id, id)` für den Kommunikationsverlauf je Person (11.3); `nachricht_aussendung_eindeutig (aussendung_id, partner_id)` (eindeutig, nur mit Aussendung) sichert eine Nachricht je Empfänger und dient den Nachrichten einer Aussendung.

## Kommunikation: Einzelnachrichten (Fachkonzept 5.4.8, Migration `2026_12_05_120000_vorabankuendigung_nachricht`)

Nachrichten ohne Aussendung legt `App\Kommunikation\Nachrichten::erzeugen()` an, in der Transaktion des auslösenden Dienstes (eigenes Recht und `Kontext::vorgang` des Aufrufers). Die Werte der Platzhalter des Zwecks (`Platzhalter::JE_ZWECK`) müssen vollständig sein. Kein Kanal, Portal oder keine Vorlage für den Kanal: keine Nachricht.

| Tabelle | Änderung |
|---|---|
| `vorabankuendigung` | neue Spalte `nachricht_id` (FK `nachricht`, eindeutig, optional): die Nachricht, die die Ankündigung versendet. Ältere Ankündigungen und solche im Portal haben keine |

Indizes: der eindeutige Schlüssel auf `nachricht_id`, sonst keine.

## Löschen von Dokumenten und Merkmalswerten (Fachkonzept 17.4, 11.7, E-35, Migration `2026_12_06_100000_loeschen_dokumente_merkmale`)

| Tabelle / Funktion | Änderung |
|---|---|
| `protokoll_schwaerzung` | `partner_id` oder neu `dokument_id` (genau eins); `anlass`: `anonymisierung`, `merkmalswerte` oder `dokument`. Die Löschliste blendet nur Partner mit Anlass `anonymisierung` aus |
| `dokument_loeschung` | Nachweis je gelöschtem Dokument: `dokument_id`, Art, Eingang, Zahl der Versionen, Grund, Zeitpunkt, `anlass` (`frist` nach Aufbewahrungsfrist oder `eingang` für ein nicht zugeordnetes Dokument im Eingang); ohne Titel und Dateinamen. Anwendung nur lesen, unveränderlich, im Protokoll |
| `dokument_loeschbar_ab(id)` | frühester Löschtag nach der Aufbewahrungsklasse der Dokumentklasse (ohne Art: `posteingang`); NULL = dauerhaft. Seit `2027_05_05_110000_mehrere_dokumentklassen` die späteste Frist aus Haupt- und weiteren fachlichen Klassen |
| `dokument_loeschen(id, grund)` | SECURITY DEFINER: prüft die Frist gegen das Datum der Datenbank, schreibt den Nachweis, löscht Bezüge, Versionen und Dokument und schwärzt deren Protokolleinträge. Verweist noch etwas auf das Dokument, verhindern es die Fremdschlüssel |
| `dokument_eingang_loeschen(id, grund)` | SECURITY DEFINER (Fachkonzept 11.7, 23.11.2026): löscht ein Dokument im Eingang, wenn `dokument_eingang_sperrgrund(id)` leer ist. Eine eingegangene Mail geht mit ihren Anhängen, `eingangsmail`, `eingangsmail_anlage` und dem ungeprüften Partner-Vorschlag (E-49, Migration `2027_04_01_100000_mail_im_eingang_loeschen`). Grund Pflicht, Nachweis mit Anlass `eingang`, keine Schwärzung. Ist es Anhang einer eingegangenen Mail, wird dort `dokument_id` leer und `uebersprungen_grund` „Im Eingang gelöscht: …“. Alle anderen Verweise (Beleg, Formular, versandte Nachricht …) halten die Fremdschlüssel fest |
| `dokument_eingang_sperrgrund(id)` | warum ein Dokument im Eingang nicht löschbar ist, NULL = löschbar; fragt die Liste und `dokument_eingang_loeschen()`. Ein Bezug zählt nicht, wenn er der ungeprüfte Vorschlag der Mail ist: gleicher Partner, Quelle `Absenderadresse`, ungeprüft und zum selben Zeitpunkt wie die Mail entstanden (`angelegt_am` = `empfangen_am`). Bei einer Mail prüft sie danach jeden Anhang einzeln in einer Schleife (Migration `2027_04_19_130000_sperrgrund_ohne_rekursion`: vorher konnte ein ungünstiger Abfrageplan die Funktion endlos in sich selbst aufrufen) |
| `eingangsmail_loeschung` | Message-ID einer im Eingang gelöschten Mail aus dem Postfach mit Verweis auf den Nachweis, damit ein Abruf sie nicht neu anlegt; hochgeladene Mails stehen nicht darin. Anwendung nur lesen, unveränderlich, im Protokoll |
| `dokumentversion_schuetzen()` | DELETE nur für Dokumente mit Löschnachweis |
| `protokoll_schwaerzen_merkmale(partner, grund, lfd_nrn)` | wie `protokoll_schwaerzen`, Anlass `merkmalswerte` |

Dienste: `App\Datenschutz\Dokumentloeschung` (Liste mit Hinderungsgründen: Verweise aus `beleg`, `kontoauszug`, `sepa_mandat`, `inventargegenstand_zustand`, `bestandsbestaetigung`; bei Mitgliedsunterlagen eine betroffene Person, deren eigene Frist noch läuft; die Dateien entfernt die Anwendung nach dem Commit, wenn keine andere Version denselben Inhalt hat) und `App\Datenschutz\Merkmalsloeschung` (beendete Zustände, deren Frist ab dem Ende des Jahres ihres letzten Tages abgelaufen ist; Klasse wie die Definition an diesem Tag).

Indizes: keine zusätzlichen.

## Bankdaten nach Frist löschen (Fachkonzept 17.4, E-35; Migration `2026_12_10_100000_bankdaten_loeschen`)

Dienst `App\Datenschutz\Bankdatenloeschung`, Aktion in Verwaltung › Löschliste.

| Tabelle / Spalte / Funktion | Bedeutung |
|---|---|
| `aufbewahrungsklasse` `sepa_mandat` | 14 Monate ab Ereignis (letzte Lastschrift, sonst Ende des Mandats); SEPA-Regelwerk |
| `bankverbindung_loeschbar_ab(bv)` | frühester Löschtag: alle Mandate, die die Bankverbindung je genutzt haben, sind widerrufen oder verfallen; dann das späteste Ende plus Frist. Leer, solange ein Mandat aktiv oder gesperrt ist oder es nie eins gab |
| `bankverbindung.geloescht_am`, `.geloescht_von`, `.loeschgrund` | Nachweis je gelöschter Bankverbindung, ohne Inhalte; einmal setzbar (E-37), protokolliert. Bis E-37 Tabelle `bankverbindung_loeschung` |
| `protokoll_schwaerzung.anlass` | zusätzlich `bankdaten`; Hülle `protokoll_schwaerzen_bankdaten()` (SECURITY DEFINER) um `protokoll_schwaerzen_kern` |
| `protokoll_schwaerzung.anlass` `vorschlag` | seit `2027_03_15_100000_ki_vorschlag`: einmaliges Leeren der Protokolleinträge der aufgelösten Tabellen `aufnahmevorschlag` und `belegvorschlag` (KI-Vorschlagsfelder im Klartext, E-43). Ohne Partner und Dokument (`protokoll_schwaerzung_betrifft`); der Kern lässt den Anlass nur für diese beiden Tabellen zu und nur, wenn es sie nicht mehr gibt. Die Anwendung kann ihn nicht aufrufen |

Gelöscht wird durch Überschreiben aller Zeitstände von `bankverbindung_zustand` (IBAN `XX00GELOESCHT0000`, BIC leer, Kontoinhaber „gelöscht“); die Zeiträume bleiben, damit I5 für die Vergangenheit stimmt. `Anonymisierung` löscht die übrigen Bankverbindungen der Person mit; eine Bankverbindung mit Mandat in Frist ist ein Hinderungsgrund auf der Löschliste. Die Momentaufnahme in `lastschriftlauf_position` bleibt (Bücher, 10 Jahre).

### `massenloeschung` (Antrag auf Sammellöschung, Fachkonzept 17.4, I63; Migration `2027_05_03_100000_jahresabschluss_massenloeschung`)

„Bankdaten nach Frist löschen“ und „Abgelaufene Merkmalswerte löschen“ in Verwaltung › Löschliste laufen über diesen Antrag (Dienst `App\Datenschutz\Massenloeschungen`).

| Spalte | Bedeutung |
|---|---|
| `art` | `bankdaten` oder `merkmalswerte` |
| `datensaetze` | Momentaufnahme beim Antrag (`bigint[]`, nicht leer): `bankverbindung.id` bzw. `merkmalswert_zustand.id`. Gelöscht wird nur, was davon bei der Freigabe noch fällig ist |
| `begruendung`, `beantragt_von`, `beantragt_am`, `ohne_zweitfreigabe`, `in_einrichtung` | wie bei `geschaeftsjahr_aenderung`; Freigabe `freigabe.massenloeschung` |
| `entschieden_am`, `entscheidung`, `entschieden_von`, `ablehnungsgrund`, `ergebnis` | Abschluss-Spalten (E-37); `ergebnis` z. B. „12 gelöscht“ |

Bedingungen wie bei `geschaeftsjahr_aenderung`; je Art höchstens ein offener Antrag (Index `massenloeschung_ein_offener`). Sicht `nachkontrolle`, Art `massenloeschung`. Rechte: **anfügen**, Abschluss-Spalten einmal setzbar. Protokolliert. Die Momentaufnahme enthält nur Schlüssel, keine Inhalte.

## Kommunikation: Zustellereignisse und E-Mail-Versand (Fachkonzept 11.3, Migration `2026_12_05_130000_create_nachricht_zustellung`)

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `nachricht_zustellung` | Ereignis | anfügen | je Versuch: `ereignis` (`versendet` mit `message_id`, `fehlgeschlagen` mit Fehlermeldung in `detail`, `unzustellbar` für Rückläufer), `zeitpunkt` |

Regeln in der Datenbank: Trigger-Funktion `pruefe_nachricht_zustellung()` (nur E-Mail-Nachrichten); eindeutiger Teilindex `nachricht_zustellung_einmal_versendet` (je Nachricht höchstens ein „versendet“); CHECK `nachricht_zustellung_fehler_mit_detail`. Der Dienst `App\Kommunikation\Versand` nimmt je Welle die ältesten offenen E-Mails (nicht versendet, nicht unzustellbar, weniger Fehlversuche als `kommunikation.versand_versuche`, Versandtag der Aussendung erreicht), sperrt jede mit einer Advisory-Sperre und hält jeden Versuch in eigener Transaktion fest. Die gespeicherte `nachricht.inhalt_html` ist die vollständige E-Mail mit Rahmen.

Indizes: der eindeutige Teilindex oben; `nachricht_zustellung_nachricht_index (nachricht_id)` für die Suche nach offenen E-Mails und das Zählen der Fehlversuche.

## E-Mail-Postfach: Eingangsmails (Fachkonzept 11.6, E-16, Migration `2026_12_22_100000_create_eingangsmail`)

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `eingangsmail` | Ereignis mit berichtigbarer Zuordnung | anfügen; ändern nur `partner_id`, `partner_quelle`, `partner_geprueft_am` | eine aus dem Vereinspostfach abgeholte oder als .eml hochgeladene Mail: `dokument_id` (die .eml im DMS, Eingangsweg „E-Mail“, hochgeladen „Upload“), `message_id` (ohne spitze Klammern; fehlt sie, `sha256:` und die Prüfsumme der Mail), `postfach` (Name des Postfachs, `hochgeladen` für hochgeladene Mails), `uid_validity`/`uid` (Ort beim Abruf, leer bei hochgeladenen), `absender_adresse` (klein geschrieben), `absender_name`, `betreff`, `gesendet_am` (laut Kopfzeile, nur Anzeige), `empfangen_am`, `in_antwort_auf`, `referenzen` (Fadenbezug), `partner_id` mit `partner_quelle` (`Absenderadresse` = Vorschlag von Fundus, `manuell`) und `partner_geprueft_am`, `art` (`normal`, `zustellfehler`, `abwesenheit`, `automatisch`), `nachricht_id` (die Nachricht von Fundus, auf die diese Mail laut In-Reply-To/References antwortet, bei einem Rückläufer die laut Zustellbericht nicht zugestellte Nachricht; nur ein Hinweis für die Anzeige, keine Zuordnung. Darüber steht ein Rückläufer in der Korrespondenz des Partners) |
| `eingangsmail_anlage` | Ereignis | anfügen | je Anlage `dateiname`, `mime`, `groesse` und entweder `dokument_id` (als eigenes Dokument abgelegt) oder `uebersprungen_grund` (z. B. Word-Datei, kleines Signaturbild; die Datei bleibt in der .eml erhalten). Einzige Änderung: Wird das Anhang-Dokument im Eingang gelöscht, setzt `dokument_eingang_loeschen()` den Grund |
| `postfach_lauf` | Ereignis | anfügen | ein Abruf: `postfach`, `begonnen_am`, `beendet_am`, `neu`, `doppelt`, `fehlgeschlagen`, `aufgeraeumt`, `fehler` (Fehler des ganzen Laufs, z. B. Anmeldung). Daraus zeigt die Liste „E-Mails“ den Stand und warnt nach drei fehlgeschlagenen Läufen. **Betriebsprotokoll ohne Änderungsprotokoll** (seit Migration `2027_03_18_100000_protokoll_entlasten`, E-45): Der Abruf läuft alle fünf Minuten, das wären rund 105.000 Protokolleinträge im Jahr. Nur die Funktion `postfach_lauf_aufraeumen(tage)` (SECURITY DEFINER) löscht, und zwar Läufe, die älter als `postfach.lauf_aufbewahrung_tage` sind (Vorgabe 30, mindestens 7 Tage fest in der Funktion); der jüngste Lauf je Postfach bleibt immer. Täglich über `fundus:postfach-laeufe-aufraeumen` |

Regeln in der Datenbank: `message_id` eindeutig (jede Mail genau einmal, I36); `dokument_id` eindeutig; `eingangsmail_partner_mit_quelle` (ein Partner hat immer eine Quelle); `eingangsmail_pruefung_mit_partner` (geprüft nur mit Partner); `eingangsmail_anlage_dokument_oder_grund` (Anlage ist abgelegt oder hat einen Grund). Der Dienst `App\Postfach\Postfachabruf` legt je Mail in einer Transaktion .eml-Dokument, Anlagen-Dokumente, Partnerbezug und `eingangsmail` an (über `App\Postfach\Mailablage`) und verschiebt die Mail im Postfach erst danach. Hochgeladene .eml-Dateien (Sammelablage, 24.11.2026) gehen denselben Weg über `Mailablage::hochladen`: erkannt am Inhalt (`Mailablage::istMail`), eine schon bekannte Message-ID wird abgelehnt, ein beim Hochladen gewählter Partner gilt als geprüft (`partner_quelle` `manuell`), Zustellberichte werden nicht verbucht. Damit gehört jede .eml im DMS zu genau einer Eingangsmail; die Vorschau eines Dokuments (`App\Filament\Dokumentvorschau`) liest sie darüber mit `Mailansicht`; `App\Postfach\Eingangsmails` bestätigt oder berichtigt die Zuordnung (Korrektur nur mit Begründung, die Dokumentbezüge ziehen mit). Die .eml hat den Typ `message/rfc822` und wird nie im Browser angezeigt, nur heruntergeladen; lesbar zeigt sie die gesicherte Mailansicht (keine Migration für das Hochladen nötig).

Indizes: keine außer denen der Eindeutigkeit. Eine Abfrage über die Mails eines Partners oder die Liste nach Eingang liest bei einigen tausend Mails im Jahr alles in Millisekunden; ein Index kommt erst nach einer Messung (Abschnitt Indizes).

## Mitgliederversammlung: Versammlung, Tagesordnung, Teilnehmerliste (Fachkonzept 14.1, 5.4.9, I71; Migration `2026_12_29_100000_create_versammlung`)

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `versammlung` | Ereignis mit Statusverlauf | schreiben; Trigger lässt nur den Vorwärtsverlauf zu und das Löschen nur im Stand `geplant` | eine Mitgliederversammlung: `art` (ordentlich, außerordentlich), `datum`, `beginn`, `ort`, `form` (präsenz, hybrid, virtuell), `zugangsweg`, `stichtag_stimmrecht`, `status` (`geplant` → `eingeladen` → `durchgefuehrt`), bei der Einladung festgehalten `aussendung_id` (die Einladung als Aussendung, eindeutig), `einladungsfrist_tage`, `einladungsfrist_beginn`, `eingeladen_am`, `eingeladen_von`, `durchgefuehrt_am` |
| `versammlung_top` | Zeile mit Nummer | schreiben; Trigger: nur im Stand `geplant` änderbar | Tagesordnungspunkt: `nummer` (eindeutig je Versammlung), `titel`, `beschreibung` |
| `versammlung_teilnahme` | Momentaufnahme | schreiben; Trigger siehe unten | Teilnehmerliste: `partner_id` (je Versammlung einmal, I71), `stimmberechtigt`, `grund` (z. B. „Mitglied, Schulleitung“), `angemeldet_am` (aus der Portalanmeldung übernommen, siehe `versammlung_anmeldung`), `anwesenheit` (`praesenz`, `online`), `vermerkt_von` |

Regeln in der Datenbank: `versammlung_einladung_komplett` (geplant genau dann, wenn Aussendung, Frist und Einladungszeitpunkt fehlen), `versammlung_zugangsweg_bei_online` (nach der Einladung braucht eine hybride oder virtuelle Versammlung einen Zugangsweg), `versammlung_stichtag_vor_termin`, `versammlung_durchgefuehrt_mit_zeit`. Trigger `versammlung_pruefen`: nach der Einladung ändern sich Art, Termin, Ort, Form, Zugangsweg, Stichtag, Aussendung und die festgehaltene Frist nie (eine Änderung wäre eine neue Einladung), eine durchgeführte Versammlung bleibt, wie sie ist. `versammlung_top_pruefen`: die Tagesordnung ändert sich nur im Stand `geplant`. `versammlung_teilnahme_pruefen`: Person, Stimmrecht und Grund stehen als Momentaufnahme fest, stimmberechtigte Personen lassen sich nicht entfernen, nur Gäste, und nach der Versammlung ändert sich nichts mehr. Alle drei Tabellen sind protokolliert. Der Dienst `App\Vorstand\Versammlungen` prüft die Einladungsfrist gegen die Vereinsparameter (`versammlung.*`) und hält sie mit der Einladung fest; die Teilnehmerliste kommt aus `GeboreneStimmberechtigte::stimmberechtigte`. Index nur die der Eindeutigkeit: wenige Versammlungen, einige Hundert Zeilen je Liste.

## Mitgliederversammlung durchführen: Vollmachten, Ergebnisse, Protokoll (Fachkonzept 14.1, 12.4; Migration `2026_12_30_100000_create_versammlung_abstimmung`)

Dienst `App\Vorstand\Versammlungsergebnisse`; Oberfläche Vorstand & Anträge › Versammlungen › Akte. Fundus stimmt nicht selbst online ab: Wer online teilnimmt, stimmt im externen Werkzeug (Vereinsparameter `versammlung.abstimmungswerkzeug`); Fundus erfasst dessen Ergebnis.

| Tabelle | Art | Rechte | Inhalt |
|---|---|---|---|
| `versammlung_vollmacht` | Zeile | schreiben; Trigger siehe unten | Vollmacht für genau diese Versammlung: `vollmachtgeber_id`, `bevollmaechtigter_id`, `dokument_id` (die unterschriebene Vollmacht, optional), `erfasst_am`, `erfasst_von`. Je Versammlung höchstens eine Vollmacht je Vollmachtgeber (`UNIQUE`), nie an sich selbst (`CHECK`) |
| `versammlung_abstimmung` | unveränderliches Ereignis | anfügen | Ergebnis einer Abstimmung oder Wahl: `art` (`beschluss`, `wahl`), `top_id`, `titel`, `wortlaut`, `geheim`, die Zählregeln `mehrheit` und `quorum_prozent` (festgehalten, spätere Parameteränderungen wirken nicht zurück), Stimmen getrennt `praesenz_*` und `online_*` (ja, nein, enthaltung), die Momentaufnahme `stimmen_gesamt` und `stimmen_anwesend` (mit Vollmachten), `beschlussfaehig`, `angenommen`, `werkzeug_dokument_id` (Ergebnisprotokoll des Werkzeugs), `beschluss_id`, bei einer Wahl `amt_id`, `kandidat_id`, `amtszeit_bis`, `besetzung_id`; seit `2027_02_10_100000_versammlung_berichtigung_stichentscheid` auch `stichentscheid` (`ja`, `nein`: Stimme der Versammlungsleitung bei Stimmengleichheit), `berichtigt_id` (das Ergebnis, das diese Zeile berichtigt, eindeutig) und `begruendung` (Pflicht genau bei einer Berichtigung) |
| `versammlung_protokoll` | unveränderliche Fassungen | anfügen | `fassung` (lückenlos ab 1), `text`, `begruendung` (ab Fassung 2 Pflicht), `erstellt_am`, `erstellt_von`; die letzte Fassung gilt |

Regeln in der Datenbank: `versammlung_abstimmung_summe` (die Summe aller Stimmen übersteigt `stimmen_anwesend` nie), `versammlung_abstimmung_angenommen` (ein nicht beschlussfähiges Ergebnis ist nie angenommen), `versammlung_abstimmung_beschluss` (angenommen genau dann, wenn ein Beschluss besteht), `versammlung_abstimmung_wahl` (Amt und Kandidat genau bei einer Wahl; eine angenommene Wahl hat ihre Besetzung), `versammlung_abstimmung_online_dokument`, `versammlung_abstimmung_stichentscheid` (nur bei Mehrheit `abgegeben`, beschlussfähig, gleich vielen Ja und Nein, mindestens einem Ja; `angenommen` folgt dem Stichentscheid), `versammlung_abstimmung_berichtigung` (Verweis und Begründung nur zusammen). `beschluss_id` und `besetzung_id` sind seit der Berichtigung nicht mehr eindeutig: Bleibt ein Ergebnis angenommen, übernimmt die Berichtigung Beschluss und Besetzung; der Trigger lässt das nur bei der Berichtigung genau dieser Zeile zu. Trigger `versammlung_vollmacht_pruefen`: nur bei einer eingeladenen, noch nicht abgeschlossenen Versammlung; Vollmachtgeber und Bevollmächtigter sind stimmberechtigt auf der Teilnehmerliste; keine Ketten (wer vertreten wird, vertritt niemanden). Trigger `versammlung_abstimmung_pruefen`: Ergebnisse nur bei einer eingeladenen, nicht abgeschlossenen Versammlung, der Tagesordnungspunkt gehört dazu; eine Berichtigung hat dieselbe Versammlung, Art, denselben Tagesordnungspunkt, Titel, Wortlaut, Amt, Kandidaten, dieselbe Amtszeit und dieselbe Momentaufnahme (`stimmen_gesamt`, `stimmen_anwesend`, `quorum_prozent`) wie die berichtigte Zeile. Trigger `versammlung_protokoll_pruefen`: kein Protokoll vor der Einladung, Fassungen zählen lückenlos. Alle drei Tabellen sind protokolliert.

Im Dienst (weil Vereinsparameter): Höchstzahl fremder Stimmen (`versammlung.vollmacht_hoechstzahl`, 0 = keine Vollmachten), Online-Stimmen nur mit eingetragenem Werkzeug und Ergebnisprotokoll als Dokument, geheime Online-Abstimmung nur mit `versammlung.abstimmungswerkzeug_geheim`. Eine Vollmacht zählt, wenn der Bevollmächtigte anwesend ist und der Vollmachtgeber nicht, im Kanal (Präsenz oder online) des Bevollmächtigten. Regeln: Mehrheit und Beschlussfähigkeit des Gremiums „Mitgliederversammlung“, sonst `abstimmung.mehrheit` und `abstimmung.beschlussfaehigkeit_prozent` am Tag der Versammlung; die Mehrheit lässt sich je Ergebnis wählen. Bei Stimmengleichheit gilt ein Antrag als abgelehnt, außer der Verein kennt den Stichentscheid der Versammlungsleitung (`versammlung.stichentscheid`, am Tag der Versammlung) und sie hat mit Ja entschieden. `ergebnisBerichtigen` legt eine Berichtigung an (Änderungsart Korrektur mit Begründung); wird ein bisher angenommenes Ergebnis nicht angenommen, setzt `Beschluesse::nichtGefasst` den Beschluss ab dem Beschlusstag auf „aufgehoben“ (spätere Stände entfallen), eine angenommene Wahl lässt sich so nicht zurückdrehen. Ein angenommenes Ergebnis legt über `Beschluesse::erfassen` den Beschluss im Gremium „Mitgliederversammlung“ an (Präfix M); eine angenommene Wahl besetzt über `Besetzungen::besetzen` das Amt ab dem Tag der Versammlung und setzt den Beschluss auf „erledigt“. Alles in einer Transaktion: scheitert die Besetzung (z. B. Kandidat ist kein Mitglied), bleibt nichts zurück. Index nur die der Eindeutigkeit.


## Öffentliche Formulare: Formulareingänge (Fachkonzept 15.1, 15.4, 13.3, 11.6; Migration `2026_12_28_100000_create_formulareingang`)

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `formulareingang` | Ereignis mit Statusverlauf | schreiben; Trigger lässt nur den Vorwärtsverlauf und das Löschen unbestätigter Zeilen zu | ein Eingang aus einem öffentlichen Formular: `art` (zurzeit `foerderantrag`), `email` (klein geschrieben, dorthin ging der Bestätigungslink), `formularfassung`, `angaben` (jsonb, nur solange der Eingang offen ist), `bestaetigung_hash` (SHA-256 des Links, der Link selbst steht nur in der Mail), `eingegangen_am`, `gueltig_bis` (Ablauf des Links), `status` (`unbestaetigt` → `bestaetigt` → `uebernommen` oder `abgelehnt`), `bestaetigt_am`, `dokument_id` (die Angaben als XML-Dokument im DMS), `antrag_id`, `erledigt_am`, `erledigt_von`, `abgelehnt_grund` |

Regeln in der Datenbank: `formulareingang_unbestaetigt_ohne_dokument` (ein unbestätigter Eingang hat weder Bestätigung noch Dokument, jeder andere beides); `formulareingang_offen_mit_angaben` (Angaben nur bei offenen Eingängen: Beim Übernehmen oder Ablehnen werden sie gelöscht, sie stehen dann nur noch im Dokument und im Antrag, Datensparsamkeit); `formulareingang_erledigt_mit_zeit`, `formulareingang_uebernommen_mit_ziel` (übernommen nur mit Antrag), `formulareingang_ablehnung_mit_grund`. Trigger `formulareingang_pruefen`: Art, Adresse, Fassung, Link-Hash und Fristen ändern sich nie, die Angaben nur durch das Löschen beim Abschluss, der Status geht nur vorwärts, ein erledigter Eingang bleibt, wie er ist, und nur ein **unbestätigter** Eingang darf gelöscht werden (das Aufräumen nach Ablauf des Links). `angaben` und `bestaetigung_hash` stehen nicht im Änderungsprotokoll (geschützte Spalten): Das Protokoll ist unveränderlich und dürfte die Angaben nie wieder hergeben. Der Dienst `App\Formulare\Formulareingaenge` geht jeden Schritt in einer eigenen Transaktion; Grenzen je Adresse und insgesamt zählt er unter einer Sperre.

**Entwurf und Anlagen des Förderantrags** (Migration `2027_01_03_100000_foerderantrag_entwurf_und_anlagen`, Fachkonzept 13.3, 15.4). Ein Entwurf ist eine Arbeitskopie, kein Ereignis; erst das Einreichen erzeugt einen `formulareingang`.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `formularentwurf` | Arbeitskopie | schreiben | `art` (zurzeit `foerderantrag`), `email` (klein geschrieben, bestätigt durch den Link), `formularfassung`, `angaben` (jsonb), `zugang_hash` (SHA-256 des Links aus der Mail, eindeutig), `angelegt_am`, `geaendert_am`, `gueltig_bis` (Vereinsparameter `formulare.entwurf_tage`, Vorgabe 14 Tage, jedes Speichern verlängert). Trigger `formularentwurf_pruefen`: Art, Adresse, Zugang und Anlagezeitpunkt ändern sich nie. Gelöscht wird beim Einreichen und nach Ablauf (täglich). `angaben` und `zugang_hash` stehen nicht im Änderungsprotokoll |
| `formulareingang_anlage` | Arbeitskopie, nach dem Einreichen Ereignis | schreiben | `dateiname`, `mime` (aus dem Inhalt erkannt: PDF, JPEG, PNG), `groesse`, `hochgeladen_am`. Entweder `entwurf_id` (löschbar, `ON DELETE CASCADE`, Datei in der Ablage `formularanlagen` unter der ID) oder `eingang_id` mit `dokument_id` (eingereicht, Datei als Dokument im DMS-Kern); Regeln `formulareingang_anlage_entwurf_oder_eingang` und `formulareingang_anlage_dokument_nach_einreichen`. Trigger `formularanlage_pruefen`: Eine eingereichte Anlage wird nie gelöscht oder geändert, am Entwurf ändern sich Name, Typ und Größe nie. Indizes auf `entwurf_id` und `eingang_id` (Anlagen eines Entwurfs bzw. Eingangs zusammen lesen, beim Aufräumen löschen) |
| `dokument_bezug.antrag_id` | (Spalte) | wie die Tabelle | Neues Ziel (→ `antrag`), `UNIQUE (dokument_id, antrag_id)`, Index `dokument_bezug_antrag_id_index` (die Antragsakte zeigt die Dokumente eines Antrags, wie Partner- und Mitgliedsansicht). Die Regel `dokument_bezug_genau_ein_ziel` wird aus ihrer bestehenden Fassung erweitert. Bei „Als Antrag übernehmen“ hängt die Angaben-Datei (`betrifft`) und jede Anlage (`Anlage zu`) am Antrag |

Bewusst getrennt von `dokument`: Eine Datei, die ein ungeprüfter Absender hochlädt, soll nicht in den unveränderlichen DMS-Kern, solange niemand den Antrag eingereicht hat. Deshalb liegt sie bis dahin löschbar in der Ablage `formularanlagen` (`config/filesystems.php`); beim Einreichen legt `Foerderantragsentwuerfe::einreichen` sie über `Dokumente::ablegen` ab (Art `foerderantrag`, Eingangsweg „Portal“) und löscht die Zwischenkopie erst nach dem Festschreiben. Dienst: `App\Formulare\Foerderantragsentwuerfe`.

**Erweiterung für den Mitgliedsantrag** (Migration `2026_12_28_110000_formulareingang_mitgliedsantrag`): `art` kennt zusätzlich `mitgliedsantrag`. Neue Spalten: `mandat_dokument_id` (das Dokument mit Bankdaten und Mandatstext, Dokumentklasse `sepa_mandat`, eindeutig; nur bei Mitgliedsanträgen mit Mandat, `formulareingang_mandat_nur_mitgliedsantrag`; nach der Bestätigung ändert es sich nie), `partner_id` und `mitgliedschaft_id` (das Ergebnis der Übernahme als Aufnahmeantrag). `formulareingang_uebernommen_mit_ziel` und `formulareingang_ziel_nur_uebernommen` verlangen je nach Art das passende Ziel (Förderantrag: `antrag_id`, Mitgliedsantrag: `mitgliedschaft_id` und `partner_id`), `formulareingang_ziel_passt_zur_art` verbietet das jeweils andere. Der Trigger `formulareingang_pruefen` wurde um `mandat_dokument_id` erweitert.

## E-Mail-Postfach: Mails weiterleiten (Fachkonzept 11.6; 24.11.2026; Migration `2027_03_11_100000_mailweiterleitung`)

Eine eingegangene Mail geht unverändert als Anlage (.eml) mit kurzem Begleittext an einen Benutzer, einen Partner oder eine frei eingetippte Adresse (etwa den Steuerberater), erst nach der Freigabe im Ausgang. Bis zur Migration `2027_04_27_100000_ausgehende_post_zusammenlegen` standen Weiterleitungen in eigenen Tabellen `mailweiterleitung` und `mailweiterleitung_ereignis`; seitdem ist jede Weiterleitung eine `nachricht` mit dem Zweck `weiterleitung` (Abschnitt „Ausgehende Post in einer Struktur“).

## Öffentliche Formulare: Antwort auf eine Kontaktanfrage (Fachkonzept 11.6, 15.1; 1.12.2026; Migration `2027_04_24_100000_formulareingang_antwort`)

Die Verwaltung beantwortet eine Kontaktanfrage aus dem öffentlichen Formular aus Fundus statt mit dem eigenen Mailprogramm, an `formulareingang.email` (die Adresse, an die schon der Bestätigungslink ging), erst nach der Freigabe im Ausgang. Bis zur Migration `2027_04_27_100000_ausgehende_post_zusammenlegen` standen die Antworten in eigenen Tabellen `formulareingang_antwort` und `formulareingang_antwort_ereignis`; seitdem ist jede Antwort eine `nachricht` mit dem Zweck `kontaktantwort` (Abschnitt „Ausgehende Post in einer Struktur“).

## Schnittstelle für bewilligte Förderanträge (Fachkonzept 13.3, 15.1; 2.12.2026; Migration `2027_05_10_100000_schnittstelle_foerderantraege`)

Eine Förderideen-Plattform des Vereins schickt Anträge, über die der Vorstand dort schon im Umlauf entschieden hat ([Beschreibung für den Betreiber](schnittstelle-foerderantraege.md)). Sie landen als bestätigter `formulareingang` im Eingangskorb; Antrag und Beschluss entstehen erst durch einen Menschen (11.6). Dienste: `App\Schnittstellen\Schnittstellen` (Token), `Foerderantragseingang` (Annahme, Stand), `Beschlussuebernahme` (Übernahme).

| Tabelle / Spalte | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `schnittstelle` | Anker | schreiben | Zugang einer fremden Anwendung: `bezeichnung` (eindeutig), `zweck` (zurzeit `foerderantraege`), `token` (mit Laravel Crypt verschlüsselt, damit die Verwaltung es wieder anzeigen kann), `token_hash` (SHA-256, eindeutig, darüber wird gesucht), `vorheriges_hash` und `vorheriges_bis` (das ersetzte Token gilt bis dahin weiter), `erlaubte_adressen` (`cidr[]`, leer = jede Adresse), `gesperrt_am`, `zuletzt_am`, `zuletzt_ip` |
| `formulareingang.schnittstelle_id` | (Spalte) | wie die Tabelle | Herkunft (→ `schnittstelle`), Index `formulareingang_schnittstelle_index` (E-47) |
| `formulareingang.externe_id` | (Spalte) | wie die Tabelle | Nummer des Antrags auf der Plattform (Buchstaben, Ziffern, `._-`, höchstens 100 Zeichen) |
| `formulareingang.inhalt_hash` | (Spalte) | wie die Tabelle | SHA-256 über die Angaben und die Prüfsummen der Anlagen: Eine Wiederholung mit gleichem Inhalt ist harmlos, ein anderer Inhalt unter derselben Nummer wird abgewiesen |
| `dokument.eingangsweg` | (Spalte) | wie die Tabelle | kennt zusätzlich `Schnittstelle` |

Regeln in der Datenbank: `schnittstelle_vorheriges_mit_frist` (voriges Token nur mit Frist) und `schnittstelle_vorheriges_nicht_aktuell`; `formulareingang_herkunft_vollstaendig` (Schnittstelle, Nummer und Prüfsumme nur zusammen); `formulareingang_schnittstelle_nur_foerderantrag`; `formulareingang_link_oder_schnittstelle` (Eingänge über die Schnittstelle haben keinen Bestätigungslink, darum dürfen `bestaetigung_hash` und `gueltig_bis` seitdem leer sein, alle anderen haben beides); eindeutiger Teilindex `formulareingang_externe_id_eindeutig` auf `(schnittstelle_id, externe_id)` außer bei abgelehnten Eingängen (nach einer Ablehnung darf die Plattform berichtigt neu schicken); Trigger `formulareingang_herkunft_pruefen`: Herkunft und Prüfsumme ändern sich nie. Änderungsprotokoll: `token`, `token_hash` und `vorheriges_hash` sind geschützte Spalten; eine Änderung nur an `zuletzt_am`/`zuletzt_ip` (bei jedem Aufruf) erzeugt keinen Eintrag (Rauschen, wie `remember_token`). Kein `TRUNCATE`.

## Kommunikation: Briefe und Briefstapel (Fachkonzept 11.5, E-14, Migration `2026_12_05_140000_create_briefstapel`)

Briefe entstehen wie E-Mails als Nachricht (Momentaufnahme). Für den Satz hält `nachricht.inhalt_satz` den Brief als Daten fest; der Briefstapel setzt daraus mit Typst eine PDF/A-2b-Datei (`App\Kommunikation\Briefstapel`, Vorlage `resources/typst/`). Oberfläche Post & Dokumente › Postausgang › Briefstapel; Recht „Rundmail an alle“. Briefkopf (Name, Kontakt, Logo) und Fußzeile (Anschrift, Bank, Register, Steuer, Vertretung) liefert `App\Kommunikation\Erscheinungsbild` aus den Vereinsparametern `verein.*` am Erstellungstag des Briefs (keine eigene Tabelle).

| Tabelle / Spalte | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `nachricht.inhalt_satz` | (Spalte) | wie `nachricht` | jsonb: `anschrift` (Zeilen des Anschriftfelds nach DIN 5008, höchstens sechs), `plz` (Sortierung), `datum` („Mannheim, 04.05.2026“), `betreff`, `bloecke` (Absätze, Überschriften, Listen mit Textstücken fett/kursiv/Link, `App\Kommunikation\Briefsatz`), `qr` (trägt der gedruckte Brief den Code „Post lieber per E-Mail?“, seit `2027_03_13_100000_umstellcode`). CHECK `nachricht_brief_mit_satz` (für neue Briefe, NOT VALID) |
| `aussendung_empfaenger.anschrift_id` | (Spalte) | wie die Tabelle | die Anschrift, die die Kanalwahl gewählt hat; aus ihr entsteht bei der Freigabe das Anschriftfeld |
| `briefstapel` | Ereignis | anfügen | `bezeichnung`, `aussendung_id` (leer = Einzelbriefe), `datei` (Pfad im Speicher, nach der Prüfsumme benannt), `sha256`, `erstellt_von`, `erstellt_am` |
| `briefstapel_brief` | Ereignis | anfügen | `nachricht_id`, `briefstapel_id` (Primärschlüssel beide; jeder Brief in höchstens einem gültigen Stapel, seit `2027_04_04_100000_briefstapel_neu_setzen`), `nr` (Reihenfolge nach PLZ, je Stapel eindeutig) |
| `briefstapel.gedruckt_am`, `.gedruckt_von` und `.zur_post_am`, `.zur_post_von`, `.porto_cent` | zwei einmal setzbare Gruppen (E-37) | UPDATE nur diese Spalten | gedruckt und zur Post gegeben, je einmal (Trigger `einmal_setzen` mit `einmal_setzen_gruppen`). Erst „zur Post“ gilt als versendet. Bis `2027_03_15_110000_folgetabellen_als_spalten` Tabelle `briefstapel_ereignis`; wann das Ereignis erfasst wurde, steht im Änderungsprotokoll |

Regeln in der Datenbank: `pruefe_briefstapel_brief()` (nur Briefe; gehört der Stapel zu einer Aussendung, nur ihre Briefe, sonst nur Einzelbriefe); CHECK `briefstapel_zur_post_nach_druck` („zur Post“ erst nach „gedruckt“ und nicht vor dessen Datum), `briefstapel_gedruckt_vollstaendig`, `briefstapel_zur_post_vollstaendig` (Porto nur mit „zur Post“). Im Dienst: Datum nicht in der Zukunft; die Datei wird beim Abruf gegen ihre Prüfsumme geprüft.

Indizes: keine zusätzlichen; Primär- und eindeutige Schlüssel decken die Abfragen ab.

## Kommunikation: Briefstapel ersetzen (Fachkonzept 11.5, E-51, Migration `2027_04_04_100000_briefstapel_neu_setzen`)

Bis „zur Post“ lässt sich ein Briefstapel ersetzen (Post & Dokumente › Postausgang › Briefstapel › Aktualisieren, Dienst `App\Kommunikation\Briefstapel`): **neu setzen** (dieselben Briefe, Text wie freigegeben, Briefkopf, Fußzeile und Logo von heute) oder gewählte Briefe **neu aus der Vorlage** fassen. Neu gefasste Briefe bleiben dieselbe Nachricht, brauchen aber eine neue Freigabe; die übrigen Briefe kommen sofort in einen neuen Stapel.

**Übernahme beim Update:** Die Migration trägt `nachricht.eigener_text` für vorhandene Aussendungen nach. Der Prüftrigger `nachricht_bearbeiten_pruefen` kennt die Spalte dabei noch nicht, deshalb legt die Migration ihn erst nach dem Nachtragen wieder an, in derselben Transaktion. Das Änderungsprotokoll läuft mit.

| Tabelle / Spalte | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `nachricht.platzhalterwerte` | (Spalte) | wie `nachricht` | jsonb-Objekt: die Werte der Platzhalter des Zwecks (`Platzhalter::JE_ZWECK`, z. B. `betrag`, `faelligkeit`, `forderungen`), mit denen die Nachricht entstand. Leer bei älteren Nachrichten; dann lassen sich nur Briefe ohne solche Platzhalter neu fassen |
| `nachricht.eigener_text` | (Spalte) | UPDATE nur bei Neufassung | die Nachricht entstand aus einem eigenen Text statt aus der Fassung (persönlicher Brief, eigener Text je Empfänger einer Aussendung). Leer: unbekannt (ältere Einzelnachrichten). Solche Briefe sind bei „Neu aus Vorlage“ abgewählt |
| `nachricht.vorlage_fassung_id` | (Spalte) | UPDATE nur bei Neufassung | wechselt bei der Neufassung auf die heute gültige Fassung derselben Vorlage |
| `nachricht.nachgesandt_von` | (Spalte, Verweis auf `nachricht`, Index `nachricht_nachgesandt_von_index`) | wie `nachricht`, nie UPDATE | die E-Mail, die dieser Brief nachsendet („Als Brief nachsenden …“, `App\Kommunikation\Briefnachsendung`, auch der Einladungsnachlauf; Migration `2027_05_04_100000_nachricht_nachsendung`, 10.12.2026). CHECK `nachricht_nachsendung_als_brief` (nur Briefe; darum wechselt so ein Brief im Ausgang nicht zur Mail), Trigger `nachricht_nachsendung_pruefen` → `pruefe_nachricht_nachsendung()` (die Nachricht davor ist eine E-Mail an dieselbe Person). Die Mail bleibt unverändert |
| `briefstapel.ersetzt_am`, `.ersetzt_von` | dritte einmal setzbare Gruppe (E-37) | UPDATE nur diese Spalten | der Stapel gilt nicht mehr; Datei und Prüfsumme bleiben als Nachweis. CHECK `briefstapel_ersetzt_nicht_nach_post` (nie zusammen mit „zur Post“), `briefstapel_ersetzt_vollstaendig` |
| `briefstapel.vorgaenger_id` | (Spalte, eindeutig) | wie `briefstapel` | der ersetzte Stapel, aus dem dieser neu gesetzt wurde; Trigger `briefstapel_vorgaenger_pruefen` (Vorgänger ersetzt, nicht zur Post, gleiche Aussendung) |
| `nachricht_neufassung` | Ereignis mit einmal setzbarer Freigabe (`freigegeben_am`, `freigegeben_von`, E-37) | anfügen, UPDATE nur Freigabe | `nachricht_id`, `briefstapel_id` (aus welchem ersetzten Stapel), `neu_von`, `neu_am`. Offen (ohne Freigabe) ist der Brief nicht freigegeben |
| `umstellcode.nachricht_id` | (Spalte) | wie `umstellcode` | nicht mehr eindeutig: je Druckdatei ein neuer Code; Index `umstellcode_nachricht_index` |

Regeln in der Datenbank:
- `nachricht_gestapelt(id)`: steht der Brief in einem nicht ersetzten Stapel. Die Liste offener Briefe und `pruefe_briefstapel_brief()` (höchstens ein gültiger Stapel je Brief, mit Sperre je Nachricht) nutzen sie.
- `nachricht_freigegeben(id)` zusätzlich: keine offene Neufassung.
- `pruefe_nachricht_neufassung()`: nur aus einem ersetzten, nicht zur Post gegebenen Stapel, in dem der Brief stand; nicht, solange er in einem gültigen Stapel steht; nie zwei offene Neufassungen.
- `pruefe_nachricht_bearbeiten()`: Inhalt, Vorlagenfassung und `eigener_text` ändern sich auch in der Transaktion, die die Neufassung anlegt (`neu_am = now()`), sonst wie bei E-48.
- `pruefe_briefstapel_ersetzt()`: ein ersetzter Stapel wird weder gedruckt noch zur Post gegeben.
- `pruefe_umstellcode_einloesung()`: eingelöst wird nur der neueste Code eines Briefs.

Im Dienst: Neufassung freigeben mit demselben Gegenlesen wie im Ausgang (`kommunikation.ausgang_zweite_person`) und der Prüfung auf überholte Mahnungen und Vorabankündigungen. Indizes: `nachricht_neufassung_nachricht_index`, `nachricht_neufassung_briefstapel_index` (Fremdschlüssel, E-47); `vorgaenger_id` ist eindeutig.

## Kommunikation: QR-Code „Post lieber per E-Mail?“ auf Briefen (Fachkonzept 11.4, 15.2; 24.11.2026; Migration `2027_03_13_100000_umstellcode`)

Jeder gedruckte Brief an eine Person, die nicht schon allgemein E-Mail bekommt, trägt unten rechts auf Seite 1 einen persönlichen Einmal-Code als QR-Code mit Kurzlink (Vereinsparameter `kommunikation.qr_email_statt_brief`, `kommunikation.qr_gueltig_monate`, `kommunikation.qr_text`; nur bei eingeschaltetem Portal). Ob ein Brief den Code trägt, steht als `qr` (Ja/Nein) in `nachricht.inhalt_satz`; der Code selbst entsteht erst beim Briefstapel und steht nur im gedruckten Brief und in der Druckdatei. Mit ihm gibt die Person auf der öffentlichen Seite `/portal/email-statt-brief` eine E-Mail-Adresse an; nach der Bestätigung per Link (24 Stunden, signiert) kommt die Adresse bestätigt an die Person, und die allgemeine Kommunikationsvorgabe (Zweck `alle`) ist ab heute „E-Mail“. Quelle im Änderungsprotokoll: „Formular“ (öffentliche Seite ohne Anmeldung).

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `umstellcode` | Ereignis | anfügen | `nachricht_id` (je Druckdatei ein Code; gültig ist nur der neueste, seit `2027_04_04_100000_briefstapel_neu_setzen`, E-51), `partner_id`, `code_hash` (SHA-256 des Codes, nie der Code selbst; seit `2027_03_15_100000_ki_vorschlag` auch nicht mehr im Änderungsprotokoll), `gueltig_bis`, `erzeugt_am` |
| `umstellcode.eingeloest_am`, `.eingeloest_email_adresse_id` | einmal setzbare Spalten (E-37) | UPDATE nur diese Spalten | jeder Code höchstens einmal; die angegebene Adresse. Bis `2027_03_15_110000_folgetabellen_als_spalten` Tabelle `umstellcode_einloesung` |

Regeln in der Datenbank: `code_hash` hat die Form eines SHA-256 (CHECK) und ist eindeutig; Trigger `umstellcode_pruefen`: nur für einen Brief (`nachricht.kanal = 'brief'`) an dieselbe Person; Trigger `umstellcode_einloesung_pruefen` (beim Setzen der Einlösung): die Adresse gehört zur Person des Codes, der Code ist nicht abgelaufen. Dienst: `App\Kommunikation\Umstellcodes` (vorgesehen, erzeugen, finden, einloesen); Seite `App\Http\Controllers\Portal\EmailStattBrief`.

#### `umstellcode_aufruf` (Aufrufe der Seite hinter dem Code auf Briefen)

`jahr` (Schlüssel) und `anzahl`, sonst nichts: kein Personenbezug. Bewusst ohne Änderungsprotokoll, weil dort der Zeitpunkt jedes Aufrufs stünde. Rechte `fundus_app`: fortführen.

Seit `2027_03_29_220000_mandat_ueber_umstellcode` fragt derselbe Code auch nach einem Lastschriftmandat (`Umstellcodes::angebot()`); der Antrag steht in `bankverbindung_aenderung` mit `umstellcode_id` statt `konto_id` (genau eines, `CHECK`). Trigger `bankverbindung_aenderung_code`: der Code gehört zur Person und ändert sich nicht. `CHECK`: ein Antrag über den Code wird nur von einem Menschen erledigt. In `inhalt_satz` stehen dazu `qr_email` und `qr_mandat`.

Indizes: nur die eindeutigen Schlüssel; der auf `code_hash` ist zugleich der Weg, über den die Portalseite einen Code findet.

## Kommunikation: Anhänge an Mails und Briefen (Fachkonzept 5.4.8, 11.3, 11.5, 11.7; Migration `2027_01_19_100000_nachricht_anhaenge`)

Ein Anhang ist immer ein Dokument der Ablage: im Dialog hochgeladen (dann Dokumentklasse `schriftverkehr`, am Partner verknüpft) oder aus den Dokumenten gewählt. So bleibt nachweisbar, wer was bekommen hat, und dieselbe Satzung liegt nicht hundertfach als Kopie herum.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `vorlage_fassung_anlage` | Ereignis | anfügen | feste Anhänge einer Vorlagenfassung: `vorlage_fassung_id`, `dokument_id`, `reihenfolge`. Verweist auf das Dokument, nicht auf eine Version: Bekommt die Satzung eine neue Version, geht die neue mit. Wie die Fassung selbst nie geändert, nur mit der nächsten Fassung neu festgelegt |
| `aussendung_anlage` | Ereignis | anfügen | Anhänge einer Aussendung: `aussendung_id`, `dokument_version_id`, `reihenfolge`. Die Version, die die vorbereitende Person gesehen hat (dieselbe Regel wie Auswahl und Fassung) |
| `nachricht_anlage` | Momentaufnahme | anfügen | Anhänge einer Nachricht: `nachricht_id`, `dokument_version_id`, `reihenfolge`. Teil der Momentaufnahme „was hat wer wann bekommen“ (5.4.8, G6), darum die genaue Version |

Regeln in der Datenbank: Primärschlüssel je (Bezug, Dokument bzw. Version) und eindeutige `reihenfolge` je Bezug, CHECK `reihenfolge > 0`; Trigger `nachricht_anlage_pruefen` (`pruefe_nachricht_anlage()`): Ein Brief trägt nur PDF-Anhänge, denn nur die druckt der Briefstapel hinter den Brief. Alle drei protokolliert und nur anfügbar (G5). `App\Datenschutz\Dokumentloeschung` löscht kein Dokument, auf das eine dieser Tabellen zeigt.

Im Dienst `App\Kommunikation\Anhaenge`: Sichtbarkeit wie in der Dokumentenliste (Recht der Dokumentklasse; eigene Uploads und feste Anhänge der gewählten Vorlage sind freigestellt), Gesamtgröße nach Vereinsparameter `kommunikation.anhaenge_hoechstgroesse_mb`, Prüfsumme beim Versand. Briefe mit Anhängen setzt Typst als normales PDF statt PDF/A-2b, weil PDF/A keine eingebetteten PDF-Seiten zulässt.

Das Logo im Mailkopf ist kein Anhang und hat keine Spalte: Seine Dokumentversion steht im gespeicherten HTML der Nachricht selbst (`cid:vereinslogo-<Version>.png`, `App\Kommunikation\Mailanhaenge`) und wird beim Versand aus dieser Version eingebettet.

Indizes: nur die der Eindeutigkeit. Gelesen wird je Nachricht, Aussendung oder Fassung über den Primärschlüssel.

## Kommunikation: Ausgang mit Freigabe für Einzelnachrichten (Fachkonzept 11.3; Migration `2027_01_20_100000_nachricht_ausgang`)

Einzelnachrichten (persönliche Mail oder persönlicher Brief, Antwort aus dem Postfach, Begrüßung bei der Aufnahme, Mitteilung aus dem Altdatenimport) entstehen wie bisher als Momentaufnahme in `nachricht`, gehen aber erst nach der Freigabe hinaus. Seit `2027_03_31_100000_nachricht_bearbeiten` gilt das auch für Vorabankündigungen und Mahnungen. Aussendungen haben ihre eigene Freigabe (`aussendung.entscheidung`); Systemmails (Anmeldelink, Kennwort) sind keine Nachrichten.

| Tabelle / Funktion | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `nachricht_ausgang` | Ereignis mit einmal setzbarer Erinnerung und Entscheidung (E-37) | anfügen, UPDATE nur diese Spalten | die Nachricht liegt im Ausgang: `nachricht_id` (Primärschlüssel), `erstellt_von` (Benutzer), `abgelegt_am` |
| `nachricht_ausgang.entschieden_am`, `.entschieden_von`, `.entscheidung`, `.entscheidungsgrund` | einmal setzbare Spalten (E-37) | UPDATE nur diese Spalten | die Entscheidung, je Nachricht einmal: `freigegeben` oder `verworfen`, Grund nur beim Verwerfen, freiwillig. Bis `2027_03_15_110000_folgetabellen_als_spalten` Tabelle `nachricht_freigabe` |
| `nachricht_ausgang.erinnert_am` | einmal setzbare Spalte (E-37) | UPDATE nur diese Spalte | der Ersteller wurde an die noch offene Nachricht erinnert, je Nachricht einmal. Bis `2027_03_15_110000_folgetabellen_als_spalten` Tabelle `nachricht_ausgang_erinnerung` |
| `nachricht_freigegeben(id)` | Funktion | ausführen | wahr, wenn die Nachricht keinen Ausgang-Eintrag hat (alle älteren Nachrichten, Aussendungen, Läufe) oder freigegeben ist |

Regeln in der Datenbank: Trigger `nachricht_ausgang_pruefen` (keine Nachricht einer Aussendung, keine, die schon zugestellt oder gestapelt ist); CHECK `nachricht_ausgang_freigabe_ohne_grund` (eine Freigabe trägt keinen Grund) und `nachricht_ausgang_entscheidung_vollstaendig`; Trigger `nachricht_ausgang_erinnerung_pruefen` (erinnert wird nur an Unentschiedenes). `pruefe_nachricht_zustellung()` weist ein Zustellereignis für eine nicht freigegebene Nachricht zurück, der neue Trigger `briefstapel_brief_freigabe_pruefen` einen solchen Brief im Stapel. So geht nichts am Ausgang vorbei, auch nicht über einen fehlerhaften Aufruf. Der Versandlauf (`App\Kommunikation\Versand`), der Briefstapel und die Vorabankündigungs-Frist (`App\Lastschrift\Vorabankuendigungen`: eine Begrüßung zählt als Dauerankündigung erst nach der Freigabe) lesen nur freigegebene Nachrichten. Protokolliert (Schlüssel `nachricht_id`); Erinnerung und Entscheidung erscheinen dort als UPDATE.

Im Dienst `App\Kommunikation\Ausgang`: wer entscheiden darf (`hindernis()`: der Ersteller selbst, wenn `kommunikation.ausgang_zweite_person` aus ist; Nachrichten anderer mit Mitglied ändern, Dokumente bearbeiten oder Rundmail; verwerfen darf der Ersteller immer), eine Advisory-Sperre gegen doppelte Klicks und die Erinnerung nach `kommunikation.ausgang_erinnerung_stunden` (Befehl `fundus:ausgang-erinnern`, alle zehn Minuten). Das Gegenlesen ist keine Vier-Augen-Freigabe nach 4.2: keine Nachkontrolle, kein Antrag.

Neuer Kommunikationszweck `uebernahme_mitteilung` („Mitteilung zur Übernahme aus dem Altsystem“): Pflichtkommunikation aus dem Mitgliedschaftsverhältnis wie die Mandatsbestätigung, Kanäle E-Mail und Brief. Der Altdatenimport schreibt damit Mitgliedern, deren Mitgliedschaften er zusammengefasst oder deren Mandat er ergänzt hat ([altdatenimport.md](altdatenimport.md)).

Indizes: nur die Primärschlüssel. Der Ausgang enthält wenige offene Nachrichten; die Liste liest ihn ganz.

### Bearbeiten vor dem Versand (E-48, Migration `2027_03_31_100000_nachricht_bearbeiten`)

| Tabelle / Spalte / Funktion | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `nachricht.betreff`, `.inhalt_html`, `.inhalt_text`, `.inhalt_satz`, `.quelltext` | änderbar bis zur Entscheidung im Ausgang | UPDATE nur diese Spalten | der Inhalt einer offenen Nachricht. `quelltext` ist das Markdown mit eingesetzten Werten, aus dem beim Bearbeiten neu gesetzt wird (ältere Nachrichten: leer, dann gilt `inhalt_text`) |
| `nachricht_bearbeitung` | Ereignis, unveränderlich | anfügen | wer (`bearbeitet_von`) die Nachricht wann (`bearbeitet_am`) und warum (`grund`, freiwillig) bearbeitet hat; `kanal_vorher` (`email` oder `brief`) nur beim Wechsel des Versandwegs, der Kanal davor (Migration `2027_04_30_110000_nachricht_versandweg`, 4.12.2026) |
| `aussendung_empfaenger.eigener_betreff`, `.eigener_text` | änderbar bis zur Entscheidung über die Aussendung | UPDATE nur diese Spalten | eigener Text für einen Empfänger, beide oder keiner (CHECK `aussendung_empfaenger_eigener_text`) |
| `aussendung_empfaenger.herausgenommen_grund` | änderbar bis zur Entscheidung über die Aussendung | UPDATE nur diese Spalte | Begründung, warum der Empfänger herausgenommen ist; gesetzt = bei der Freigabe keine Nachricht, Kanal und Ziel bleiben für „wieder aufnehmen“ stehen; wer und wann im Änderungsprotokoll (Migration `2027_04_16_110000_aussendung_empfaenger_herausnehmen`, Fachkonzept 11.3) |
| `nachricht_verworfen(id)` | Funktion | ausführen | wahr, wenn die Nachricht im Ausgang verworfen ist |

Regeln in der Datenbank: Trigger `nachricht_bearbeiten_pruefen` (nur die Inhaltsspalten, nur solange die Nachricht unentschieden im Ausgang liegt, nur mit einem Eintrag in `nachricht_bearbeitung` aus derselben Transaktion; sperrt gegen eine gleichzeitige Freigabe; `kanal`, `ziel` und die Vorlagenfassung nur beim Wechsel des Versandwegs zum anderen Kanal, mit einem Eintrag, dessen `kanal_vorher` der bisherige Kanal ist; Dienst `App\Kommunikation\Versandwegwechsel`, das Ziel kommt aus `Kanalwahl::fuerKanal`, Vorabankündigungen und Aussendungen ausgenommen); Trigger `aussendung_empfaenger_text_pruefen` (nur der eigene Text und `herausgenommen_grund`, nur vor der Entscheidung); Löschen bleibt verboten. Frühere Fassungen stehen im Änderungsprotokoll. Im Dienst `App\Kommunikation\Nachrichtbearbeitung`: Pflichtangaben zu Mandat und Vorabankündigung bleiben stehen; `Ausgang::ueberholt()` hält Mahnungen und Vorabankündigungen zurück, deren Betrag oder Lauf sich geändert hat.

### Freigabe zurücknehmen (E-57, Migration `2027_05_11_100000_nachricht_freigabe_zuruecknehmen`)

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `nachricht_ruecknahme` | Ereignis, unveränderlich, im Änderungsprotokoll | anfügen | die Freigabe eines Briefs wurde zurückgenommen: `nachricht_id`, die Freigabe davor (`freigegeben_am`, `freigegeben_von`), `zurueckgenommen_am`, `zurueckgenommen_von`, `grund` (freiwillig) |

Regeln in der Datenbank: Der Trigger `einmal_setzen` an `nachricht_ausgang` gilt weiter für alles außer dem Leeren einer Entscheidung. Das prüft `nachricht_ausgang_ruecknahme_pruefen` → `pruefe_nachricht_ausgang_ruecknahme()`: nur eine Freigabe, nie ein Verwerfen; nur ein Brief; nicht, solange er in einem gültigen Briefstapel steht (mit derselben Sperre wie beim Stapeln); nur mit einem Eintrag in `nachricht_ruecknahme` aus derselben Transaktion, der die bisherige Freigabe nennt. Im Dienst `App\Kommunikation\Freigaberuecknahme`: nicht nach „gedruckt“, nicht bei offener Neufassung, nicht, wenn der Einzug schon in einer Lastschriftdatei steht oder es eine höhere Mahnstufe gibt; ein ungedruckter Stapel wird vorher mit `Briefstapel::ohneBrief()` ersetzt. Die Erinnerung an den Ersteller zählt ab der letzten Rücknahme. Index: `nachricht_ruecknahme_nachricht_index` (Fremdschlüssel, E-47).

Indizes zum Bearbeiten: `nachricht_bearbeitung_nachricht_index (nachricht_id)`, `vorabankuendigung_lauf_mandat_index` und `mahnung_forderung_forderung_index` (Fremdschlüssel, E-47; die beiden letzten ersetzen eindeutige Schlüssel).

## Pflege von Dokumentklassen und Belegarten (Fachkonzept 11.7, 10.6, 5.12, Migration `2026_12_07_100000_katalogpflege_dokumente_belege`)

Bisher durfte die Anwendung beide Kataloge nur lesen; jetzt **schreiben** (DELETE lehnen die Trigger ab). Dienste `App\Dokumente\Dokumentklassen` und `App\Kassenbuch\Belegarten`; neue Schlüssel bildet `App\Support\Datenbank\Katalogschluessel` einmal aus der Bezeichnung.

| Tabelle / Funktion | Änderung |
|---|---|
| `dokumentklasse` | neu `fest` (Fundus legt selbst Dokumente dieser Art an: Kontoauszug, SEPA-Mandat, Leihvertrag, Bestandsbestätigung, Kassenzählprotokoll, Systembeleg); CHECK Bezeichnung und Bereich nicht leer |
| `belegart` | neu `fest` (Eigenbeleg, Kassenzählprotokoll, Systembeleg); CHECK Bezeichnung nicht leer |
| `aufbewahrung_nicht_kuerzer(alt, neu)` | wahr, wenn die neue Klasse dauerhaft ist oder mindestens so viele Monate hat und nicht früher beginnt |
| Trigger `dokumentklasse_pflegen` | kein DELETE; Schlüssel und `fest` bleiben; feste Arten bleiben aktiv; Aufbewahrung nie kürzer; nicht abschalten, solange eine aktive Belegart sie nutzt |
| Trigger `belegart_pflegen` | kein DELETE; Schlüssel und `fest` bleiben; feste Arten bleiben aktiv und behalten ihre Dokumentklasse; eine aktive Belegart hat eine aktive Dokumentklasse |

Indizes: keine zusätzlichen.

## Mahnwesen (Fachkonzept 7.7, Migration `2026_12_10_120000_mahnwesen`)

Dienst `App\Beitraege\Mahnungen`, Seite Beiträge & Lastschrift › Mahnungen, Arbeitslisten „Mahnungen fällig“ und „Beitragsrückstand: Vorlage an den Vorstand“.

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `mahnstufe` (+ `_zustand`) | Katalog (Regelliste, 5.12) | anfügen / schreiben | `bezeichnung`, `reihenfolge` (1–9, eindeutig je Zeitpunkt), `abstand_tage` (Stufe 1 ab Fälligkeit, sonst ab der vorigen Mahnung). Vorgabe: Zahlungserinnerung und 1. Mahnung, je 14 Tage, keine Gebühr |
| `mahnung` | Ereignis, unveränderlich | anfügen | je Schuldner und Stufe: `tag`, `betrag` (Summe der gemahnten offenen Beträge), Momentaufnahme `reihenfolge` und `bezeichnung` der Stufe, `nachricht_id` (leer, wenn ohne Nachricht vermerkt), `erstellt_von` |
| `mahnung_forderung` | Ereignis, unveränderlich | anfügen | die gemahnten Forderungen mit `offen` am Mahntag; Trigger `mahnung_forderung_einmal`: je Forderung eine Mahnung je Stufe, im Ausgang verworfene nicht mitgezählt |
| `mahnsperre` | Zeitraum je Person | schreiben | `partner_id`, `gueltig`, `grund`; Sperren einer Person überschneiden sich nie (`WITHOUT OVERLAPS`). Beendet wird nur durch Verkürzen |

Trigger `mahnung_forderung_pruefen`: die Stufe passt zur Mahnung, und eine Mahnung mahnt nur Forderungen ihres Schuldners. Mahngebühren folgen mit den sonstigen Forderungen (Leistungsart, 7.9).

Index `mahnung (schuldner_partner_id)`: Mitgliedskonto und Partneransicht lesen die Mahnungen je Schuldner. Die Abfrage der fälligen Mahnungen liest `mahnung_forderung` über den Index `(forderung_id, reihenfolge)`.

## Freie Merkmale im Portal (Fachkonzept 15.2, 5.4.1, Migration `2026_12_07_110000_merkmale_im_portal`)

Ein Mitglied pflegt im Portal die Merkmale, deren Definition „im Portal pflegbar“ ist (`im_portal`), für sich selbst bzw. seine laufende Mitgliedschaft, ab heute. Dienst `App\Portal\EigeneMerkmale` (schreibt über `Merkmalswerte` mit Quelle „Portal“ und lässt spätere Werte der Verwaltung stehen).

| Funktion | Zweck |
|---|---|
| Trigger `merkmalswert_portal` auf `merkmalswert_zustand` | nur wenn die Quelle im Kontext „Portal“ ist: Das angemeldete Konto (`benutzer_id`) ist heute über `benutzer_partner` dem Partner des Werts zugeordnet (bei Mitgliedschaften deren Partner), und die Definition ist am betroffenen Tag im Portal pflegbar. Gilt auch für Ändern und Löschen von Zuständen |

Indizes: keine zusätzlichen.

## Anschrift und E-Mail im Portal selbst ändern (Fachkonzept 15.2, Migration `2027_01_02_100000_portal_kontaktdaten`)

Ein Mitglied ändert im Portal seine Anschrift (Dienst `App\Portal\EigeneKontaktdaten`) und seine E-Mail-Adresse (`App\Portal\EigeneEmail`, erst nach Bestätigung per Link; gespeichert wird nichts vor der Bestätigung, der Link ist signiert) selbst, ab einem Tag, frühestens heute, über `Partnerverwaltung::fortschreiben` mit Quelle „Portal“. Die bestätigte Adresse setzt auch `users.email`, den Anmeldenamen; die Person kommt immer aus dem Konto (`benutzer_partner`), nie aus der Anfrage. Keine neuen Tabellen.

| Funktion | Zweck |
|---|---|
| Trigger `anschrift_portal`, `anschrift_zustand_portal`, `email_adresse_portal`, `email_adresse_zustand_portal` (Funktion `portal_nur_eigene_kontaktdaten`) | nur wenn die Quelle im Kontext „Portal“ ist: Das angemeldete Konto (`benutzer_id`) ist heute über `benutzer_partner` dem Partner zugeordnet. Zustände beginnen frühestens heute, bestehende werden höchstens verkürzt (nie vor heute) oder nach vorn verlängert, nie gelöscht oder umgeschrieben, wenn sie in der Vergangenheit beginnen. Die Anker `anschrift` und `email_adresse` legt das Portal nur an |

Indizes: keine.

## Neue Bankverbindung aus dem Portal (Fachkonzept 15.2, 8.1, 8.2; Migration `2027_01_02_110000_create_kontoaenderung`; Online-Mitgliedsantrag `2027_05_09_110000_mandat_aus_online_antrag`)

Ein Mitglied meldet im Portal eine neue IBAN und erteilt dafür ein neues Online-Mandat. Je nach Freigabe `freigabe.portal_bankverbindung` prüft die Verwaltung den Antrag zuerst oder Fundus übernimmt ihn sofort. Dieselbe Tabelle führt Mandate über den Code im Brief und Mandate aus Online-Mitgliedsanträgen, die bei der Übernahme des Antrags noch nicht angelegt wurden; beide prüft immer ein Mensch. Dienst `App\Lastschrift\Kontoaenderungen`; Verwaltungsliste Beiträge & Lastschrift › Kontoänderungen.

| Tabelle | Zweck | Rechte | Personenbezug |
|---|---|---|---|
| `bankverbindung_aenderung` | der Antrag: `partner_id`, `konto_id` (Portalkonto), `umstellcode_id` (Code im Brief) oder `formulareingang_id` (Online-Mitgliedsantrag, je Antrag einmal), `gilt_ab`, `eingegangen_am`, `angaben` (jsonb: Kontoinhaber falls abweichend, IBAN, BIC, Wortlaut, Fassung, Gläubiger-ID; nur solange offen), `dokument_id` (Mandat-Dokument, Dokumentklasse „SEPA-Mandat“), `status` (offen, übernommen, abgelehnt), `erledigt_am`, `erledigt_von` (leer bei Übernahme ohne Freigabe), `abgelehnt_grund`, `bankverbindung_id` und `sepa_mandat_id` (das Ergebnis) | schreiben | ja: Bankdaten in `angaben`, nicht im Änderungsprotokoll |

Hart in der Datenbank: Je Partner höchstens ein offener Antrag (Teilindex `bankverbindung_aenderung_ein_offener_antrag`); `angaben` gibt es genau beim offenen Antrag; eine Übernahme nennt Bankverbindung und Mandat, eine Ablehnung Grund und Person; der Verlauf geht nur vorwärts, ein erledigter Antrag ändert sich nie, es wird nie gelöscht (Trigger `kontoaenderung_pruefen`). Übernahme: neue Bankverbindung und neues Mandat (Erteilungsweg `online`, Fassung „Mitgliederportal vom …“), `beitragsvereinbarung_zustand.sepa_mandat_id` wechselt ab dem Stichtag auf das neue Mandat, das alte Mandat wird widerrufen und die alte Bankverbindung beendet, sofern kein anderes Mandat sie nutzt. Das Änderungsprotokoll nennt den Vorgang „Neue Bankverbindung aus dem Portal übernommen“ mit Bezug `bankverbindung_aenderung:<id>`.

Genau eine Herkunft je Antrag (CHECK `bankverbindung_aenderung_herkunft`). Für den Online-Mitgliedsantrag prüft der Trigger `bankverbindung_aenderung_formular`, dass Person und Mandat-Dokument zum Eingang gehören und die Herkunft sich nie ändert; der CHECK `bankverbindung_aenderung_formular_geprueft` verlangt eine Person, die entschieden hat. `gilt_ab` ist hier der Tag, an dem die Person ihre E-Mail-Adresse bestätigt und das Mandat damit erteilt hat. Wird der Aufnahmeantrag abgelehnt, schließt Fundus den wartenden Antrag mit.

Indizes: der Teilindex zur Eindeutigkeit des offenen Antrags und die Eindeutigkeit von `formulareingang_id`.


## Anmeldung zur Versammlung im Portal (Fachkonzept 14.1, 15.2; Migration `2027_01_03_100000_create_versammlung_anmeldung`)

Die Teilnehmerliste entsteht erst zum Stichtag des Stimmrechts, angemeldet wird aber schon nach der Einladung. Darum ist die Anmeldung eine eigene Tabelle. Sie verleiht kein Stimmrecht; das legt allein die Teilnehmerliste fest (I71). Beim Erzeugen der Liste übernimmt `Versammlungen::teilnehmerlisteErzeugen` den Zeitpunkt der Anmeldung nach `versammlung_teilnahme.angemeldet_am`. Dienst `App\Portal\EigeneVersammlungsanmeldung`.

| Tabelle | Zweck | Rechte | Personenbezug |
|---|---|---|---|
| `versammlung_anmeldung` | wer kommt wie: `versammlung_id`, `partner_id` (je Versammlung einmal, UNIQUE), `teilnahme` (`praesenz`, `online`), `angemeldet_am`, `abgemeldet_am` | schreiben; Trigger siehe unten | Person und Teilnahmewunsch |

Trigger `versammlung_anmeldung_pruefen`: Zeilen werden nie gelöscht (man meldet sich ab; erneutes Anmelden nimmt `abgemeldet_am` zurück, die Vorgeschichte steht im Änderungsprotokoll). Anmelden und Abmelden gehen nur, solange die Versammlung „eingeladen“ ist und noch nicht stattgefunden hat. „Vor Ort“ gibt es nicht bei einer virtuellen, „online“ nicht bei einer Präsenzversammlung. Bei Quelle „Portal“ prüft die Datenbank, dass das Konto aus dem Kontext heute dem Partner zugeordnet ist (nur die eigene Anmeldung). Protokolliert (`Protokoll::fuehren`). Indizes: nur die der Eindeutigkeit (wenige Versammlungen, höchstens einige Hundert Zeilen je Versammlung).

Die Beitragsansicht im Portal (`App\Portal\EigeneBeitraege`) liest nur, über dieselben Rechenwege wie die Verwaltung (`Mitgliedskonto`, `Beitragsvereinbarungen`); es gibt dafür keine neue Tabelle.

## Anträge zur Versammlung und Brief nach Rückläufer (Fachkonzept 14.1; Migration `2027_03_29_100000_versammlung_antrag`)

| Tabelle | Zweck | Rechte | Personenbezug |
|---|---|---|---|
| `versammlung_antrag` | Antrag eines Mitglieds: `versammlung_id`, `partner_id`, `titel`, `wortlaut`, `eingang_am`, `frist_bis` (Frist zum Zeitpunkt des Eingangs), `status` (`offen`, `zugelassen`, `abgelehnt`), `begruendung`, `entschieden_am`, `entschieden_von`, `erfasst_am` | fortführen | Antragsteller, Freitext |

`versammlung_antrag_begruendet`: Nichtzulassen und Zulassen nach Fristende nur mit Begründung. Dienst `App\Vorstand\Versammlungsantraege`. Der Brief nach einer unzustellbaren Einladung (`App\Vorstand\Einladungsnachlauf`, alle zehn Minuten und nach jedem Zustellbericht) braucht keine Tabelle: Er ist eine `nachricht` mit Zweck `einladung_mv`, Kanal `brief`, angelegt nach der zurückgekommenen Mail. Die Frist rechnet ab dem Tag, an dem der Briefstapel zur Post ging, sonst ab heute, dazu die Postlaufzeit bei Fristbeginn „Zugang“.

## Helfererinnerung und kurze Formulare (Fachkonzept 14.2, 15.1; Migration `2027_03_29_110000_veranstaltungen_portal_und_formulare`)

| Tabelle | Zweck | Rechte | Personenbezug |
|---|---|---|---|
| `dienst_erinnerung` | verschickte Erinnerung: `dienst_id`, `partner_id`, `beginn` (zusammen Primärschlüssel, darum nach einer Verschiebung erneut), `gesendet_am` | anfügen | Person |

`formulareingang.art` kennt auch `kontakt`, `spende` und `veranstaltung`. Anmeldungen (`veranstaltung`) haben kein Dokument und dürfen nach der Erledigung gelöscht werden (Trigger `formulareingang_loeschen_pruefen`, Frist `veranstaltungen.gaeste_loeschen_tage`). `email` ist seither eine im Protokoll geschützte Spalte. `App\Datenschutz\Loeschliste` führt Gäste, die in keiner anderen Tabelle mit Personenbezug stehen.

## Partner zusammenführen und Massenänderungen (Fachkonzept 5.4.1, 6.4, I69; Migration `2027_03_29_120000_partner_zusammenfuehrung`)

| Tabelle | Zweck | Rechte | Personenbezug |
|---|---|---|---|
| `partner_zusammenfuehrung` | `uebernommen_id` verweist auf `ziel_id`, `grund`, `am`, `durch`; einmal setzbar `aufgehoben_am`, `aufgehoben_von`, `aufhebungsgrund` | anfügen, UPDATE nur Aufhebung | Person |
| `massenaenderung` | `art`, `werte`, `beschreibung`, `gilt_ab`, festgehaltene `auswahl`, `stichtag`, `trefferzahl` (I69); einmal setzbar `ausgefuehrt_am`, `ausgefuehrt_von` | anfügen, UPDATE nur Ausführung | nein |
| `massenaenderung_position` | je Mitgliedschaft `alt`, `neu` (im Protokoll geschützt), `hindernis`, `ergebnis`, `fehler` | fortführen | Person, Werte; bei der Anonymisierung geleert |

Nichts wird umgehängt: Fremdschlüssel zeigen weiter auf den übernommenen Partner. Trigger `partner_zusammenfuehrung_pruefen` verlangt denselben Typ und verhindert Ketten; der Index `partner_zusammenfuehrung_einmal` erlaubt je Partner eine geltende Zusammenführung. Suche und Partnerliste blenden übernommene aus (`Partner::ohneUebernommene`), der persönliche Export nimmt alle Einträge derselben Person (`Zusammenfuehrung::alle`).

**Doppelte Mitgliedschaft (26.11.2026, Migration `2027_04_04_100000_zusammenfuehrung_mitgliedschaft`):** Sind beide Einträge Mitglied, beendet `Zusammenfuehrung::mitFolgen` die Mitgliedschaft des übernommenen Eintrags am Tag des Zusammenführens mit `beendigungsgrund = 'zusammenfuehrung'` (`Mitgliederverwaltung::beendenWegenZusammenfuehrung`, Folgen wie bei jedem Ende über `NachAustritt`). Der Jahresbetrag der Beitragsvereinbarung des Ziels wird ab dem Tag nach Wahl fortgeschrieben (Summe, höherer, unverändert; nur beim freien Beitragsmodell), ein früherer Eintritt über `Mitgliederverwaltung::eintrittVerlegen` übernommen. Keine neue Tabelle: Was vorher galt, steht als `notiz` am Ziel und im Änderungsprotokoll. Die Migration ergänzt außerdem den Kommunikationszweck `zusammenfuehrung_mitteilung`.

**Gemeinsames Konto:** `Dublettensuche` vergleicht die IBAN über `bankverbindung_zustand.iban_suchwert`, ohne zu entschlüsseln; der Suchwert der Platzhalter-IBAN gelöschter Bankdaten (`Bankdatenloeschung::IBAN`) zählt nie. Bei ähnlichem Namen ist die gleiche IBAN ein Dublettenmerkmal, sonst nur ein Hinweis (`gleichesKonto`, `kontoteiler`).

**Offene Posten der Dublette (30.11.2026):** `Zusammenfuehrung::mitFolgen` überträgt, was auf dem Mitgliedskonto des übernommenen Eintrags offen ist, auf das Ziel. Keine neue Tabelle und keine Änderung an bestehenden Forderungen (unveränderlich, 10.8): Zuerst wird ein Guthaben der Dublette mit ihren eigenen offenen Forderungen verrechnet (`Guthaben::verrechnenNachVorschlag`). Für jeden übrigen offenen Posten ohne Lastschriftlauf entsteht eine `gutschrift` (Grund „Zusammenführung …“) und eine neue `forderung` mit `art = 'korrektur'`, gleicher Mitgliedschaft, Beitragsart und Leistungszeitraum, Schuldner = Ziel und `bezug` „Übertrag aus Zusammenführung: …“; die Zahlweise folgt der Beitragsvereinbarung des Ziels (Lastschrift nur mit Mandat). Ein übriges Guthaben wird aufgehoben und am Ziel vermerkt. Weil die Mitgliedschaft bleibt, sieht die Beitragskorrektur (7.6) Ist = Soll und legt keinen neuen Fall an. Posten in einem Lastschriftlauf (`lastschriftlauf_position`) sperren nur, solange der Lauf nicht `eingereicht` ist; kommt ein eingereichter Posten als Rücklastschrift zurück, ruft `Ruecklastschriften::erfassen` `Zusammenfuehrung::offenePostenNachholen` auf.

### Stammdatenpflege: gleiche E-Mail und gleiche IBAN (Fachkonzept 6.4; Migrationen `2027_04_23_100000_gemeinsamkeit`, `2027_04_26_110000_gemeinsamkeit_partner`)

| Tabelle | Zweck | Rechte | Personenbezug |
|---|---|---|---|
| `gemeinsamkeit` | geprüfte Gruppe („So lassen“): `art` (`email`, `iban`), `suchwert` (HMAC-SHA256, 64 Hex-Zeichen, `CHECK`; im Protokoll geschützt), `entschieden_von`, `entschieden_am`; einmal setzbar `aufgehoben_am`, `aufgehoben_von` (`Abschluss::spalten`). Mindestens zwei Partner prüft der Trigger `gemeinsamkeit_mindestens_zwei` am Ende der Transaktion | anfügen, UPDATE nur Aufhebung | Person (nur Suchwert, keine Adresse oder IBAN im Klartext) |
| `gemeinsamkeit_partner` | die Partner, die beim „So lassen“ zur Gruppe gehörten: `gemeinsamkeit_id`, `partner_id` (Fremdschlüssel, Index), Schlüssel beide. Anfügen nur in der Transaktion, die die Gruppe anlegt (`entschieden_am = now()`, Trigger `gemeinsamkeit_partner_pruefen`). Bis 2.12.2026 stand das als Array `gemeinsamkeit.partner_ids` ohne Fremdschlüssel (Durchsicht Datenmodell) | anfügen | Person (Verweis) |

`App\Partner\Gemeinsamkeiten` bildet die Gruppen bei jedem Aufruf aus den gültigen Zuständen (`email_adresse_zustand`, `bankverbindung_zustand.iban_suchwert`), ohne übernommene und anonymisierte Partner und ohne die Platzhalter-IBAN gelöschter Bankdaten. Eine Gruppe bleibt ausgeblendet, solange eine nicht aufgehobene `gemeinsamkeit` mit demselben Suchwert alle ihre heutigen Partner enthält; kommt jemand dazu, erscheint sie wieder. Der Suchwert der E-Mail ist `App\Support\Suchwert::von('email:' . kleingeschrieben)` mit demselben Schlüssel `FUNDUS_SUCHWERT_KEY` wie bei der IBAN. Die IBAN wird nur für die Anzeige der Gruppen entschlüsselt und gekürzt gezeigt; die Seite verlangt das Recht „Bankdaten sehen“.

**Seitenpanel (`?eingebettet=1`):** Die Listen der Stammdatenpflege öffnen die Partneransicht in einem `iframe`. Nur für diese Antwort setzt die Middleware `PartnerEinbetten` `X-Frame-Options: SAMEORIGIN` und dieselbe CSP wie der Caddyfile mit `frame-ancestors 'self'`; alle anderen Seiten bleiben bei `DENY` (siehe [../vvt/toms.md](../vvt/toms.md)).

## Haushaltsplan (Fachkonzept 10.12, I25; Migration `2027_03_29_130000_haushaltsplan`)

| Tabelle | Zweck | Rechte | Personenbezug |
|---|---|---|---|
| `haushaltsplan` | Version je Geschäftsjahr: `version`, `status` (`entwurf`, `beschlossen`, `ersetzt`, `verworfen`), `beschluss_id`, `beschlossen_am`, `beschlossen_von`, `bemerkung` | fortführen | nein |
| `haushaltsplan_ansatz` | Planbetrag `einnahmen`, `ausgaben` je `buchungskategorie_id` und/oder `projekt_id`; `foerdervolumen` höchstens einmal je Version | schreiben, nur im Entwurf (Trigger) | nein |

I25 sichert der Index `haushaltsplan_ein_geltender`; `haushaltsplan_ein_entwurf` lässt einen Entwurf je Jahr zu. Das Ist steht nirgends, `App\Haushalt\Haushaltsplaene::vergleich` rechnet es aus den Buchungszeilen mit der Regel aus `Steuerauswertung::EINNAHME_SQL`.

## Regelwerke und Formularfassungen (Fachkonzept 12.5, I56 bis I61; Migration `2027_03_29_140000_regelwerke`)

| Tabelle | Zweck | Rechte | Personenbezug |
|---|---|---|---|
| `regelwerk` | `art`, `bezeichnung`, `organ`, `oeffentlich`; je Art eines, außer Geschäfts- und sonstigen Ordnungen | fortführen | nein |
| `regelwerk_fassung` | `nummer`, Wortlaut `dokument_id`, `aenderungen`; einmal setzbar `gilt_ab` mit `beschluss_id` oder `beschluss_hinweis` und `beschlossen_am`, danach `eingetragen_am` (Satzung) | anfügen, UPDATE nur Abschlüsse | nein |
| `regelwerk_fassung_parameter` | auf welcher Fassung und `fundstelle` ein Parameter beruht; es gilt der letzte Eintrag | anfügen | nein |
| `formular_fassung` | `art`, `nummer`, `einleitung`, `erklaerung`; einmal setzbar Freigabe mit `gilt_ab`, zweite Freigabe | anfügen, UPDATE nur Freigaben | nein |
| `formular_fassung_grundlage` | Regelwerksfassungen einer Formularfassung | anfügen | nein |
| `vorgang_grundlage` | Regelwerksfassungen, die am `stichtag` eines Vorgangs galten (genau eine Vorgangsspalte) | anfügen | über den Vorgang |

Der Stand einer Fassung wird nicht gespeichert: `regelwerk_fassung_wirksam(f)` und `regelwerk_fassung_am(regelwerk, tag)` rechnen ihn (Satzung: spätestes aus „gilt ab“ und Eintragung). Das Ende einer Fassung ist der Beginn der nächsten, darum sind Lücken und Überschneidungen ausgeschlossen (I57). `vorgang_grundlage` füllt der Trigger `vorgang_grundlage` an `mitgliedschaft_status`, `antrag`, `sepa_mandat`, `auslagenantrag_position`, `beitragslauf` und `abstimmung` (I60).

## Vorstandskommunikation (Fachkonzept 12.2; Migration `2027_03_29_150000_vorstandskommunikation`)

| Tabelle | Zweck | Rechte | Personenbezug |
|---|---|---|---|
| `thema` | `titel`, `beschreibung`, `antrag_id`; einmal setzbar `geschlossen_am`, `geschlossen_von`, `ergebnis` | anfügen, UPDATE nur Abschluss | Verfasser, Freitext |
| `thema_beitrag` | `text`, `dokument_id`, `verfasst_von`, `verfasst_am`; unveränderlich | anfügen | Verfasser, Freitext |
| `sitzung` | `gremium_id`, `beginn`, `ort`, `abgesagt_grund`, `protokoll`, `abgeschlossen_am`; danach fest (Trigger `sitzung_fest`, auch für Punkte und Teilnahme) | fortführen | Freitext |
| `sitzung_punkt` | `nummer`, `titel`, `thema_id`, `antrag_id`, `niederschrift`, `beschluss_id` | schreiben | Freitext |
| `sitzung_teilnahme` | `partner_id`, `status` | schreiben | Person |
| ~~`aufgabe`~~ | seit `2027_04_25_100000_wiedervorlage_fuer_alles` in `wiedervorlage` aufgegangen (`vorstand = true`) | – | – |

## Tests, Wiedervorlagen, Rückzahlungen, Antragstellerzugang (Fachkonzept 18.2, 18.6, 6.4, 7.10, 6.2, 13.3; Migration `2027_03_29_160000_kleine_luecken`)

| Tabelle | Zweck | Rechte | Personenbezug |
|---|---|---|---|
| `sicherung_test` | `art`, `am`, `ergebnis`, `beteiligt`, `bemerkung` | anfügen | Namen der Beteiligten |
| `wiedervorlage` | `partner_id`, `titel`, `datum`, `verantwortlich`, `bemerkung`, `erledigt_am` (erweitert 2027-04-25, siehe unten) | fortführen | Person, Freitext; bei der Anonymisierung geleert |
| `guthaben_rueckzahlung` | `betrag`, `kontoinhaber`, IBAN verschlüsselt, `an_erben` mit Nachweis; Entscheidung und Auszahlung je einmal | anfügen, UPDATE nur Abschlüsse | Kontoinhaber, IBAN |
| `antrag_zugang` | Link des Antragstellers als `hash`, `gueltig_bis`, `email` | anfügen | E-Mail-Adresse (im Protokoll geschützt) |

`guthaben_rest` zieht beantragte und freigegebene Rückzahlungen ab. Zwei Personen und den Nachweis bei Erben erzwingt die Datenbank.

## Weiterbelastete Rücklastschriftgebühr (Fachkonzept 8.4; Migration `2027_03_29_180000_gebuehr_und_auslagen`)

`ruecklastschrift_gebuehr` (anfügen): `ruecklastschrift_id` (Primärschlüssel, höchstens eine Gebühr je Rückläufer) und `forderung_id`. Die Forderung hat den Entstehungsgrund `ruecklastschriftgebuehr`, Zahlweise Überweisung und die Beitragsart der zurückgegebenen Forderung.

## Überweisungsdatei (Fachkonzept 10.13, 7.10; Migration `2027_03_29_170000_reste`)

| Tabelle | Zweck | Rechte | Personenbezug |
|---|---|---|---|
| `ueberweisungsdatei` | `nachricht_id`, `geldkonto_id`, `summe`, `anzahl`, `sha256`; einmal setzbar `verworfen_am` mit Grund | anfügen, UPDATE nur Verwerfen | nein |
| `ueberweisungsdatei_position` | `auslagenantrag_id`, `guthaben_rueckzahlung_id` oder `antrag_auszahlung_id` (genau eins; Index auf `antrag_auszahlung_id`), `betrag`; je Auszahlung höchstens eine geltende Datei (Trigger) | anfügen | über die Auszahlung |

Die Datei selbst wird nicht gespeichert, nur ihre Prüfsumme. Format pain.001.001.09 mit Einzelbuchung. Gegen ein XML-Schema geprüft wird sie nicht, weil dafür keines im Repository liegt.

## Ausbuchung uneinbringlicher Forderungen (Fachkonzept 7.10, I63, I64; Migration `2026_12_10_130000_ausbuchung`)

Dienst `App\Beitraege\Ausbuchungen`, Aktionen auf Beiträge & Lastschrift › Mahnungen, Arbeitsliste „Ausbuchungen freizugeben“, neues Recht `ausbuchung_freigeben` (Vorgabe Vorsitz, Stellvertretung, Vorstand, Kasse).

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `ausbuchung` | Ereignis mit einmal setzbarer Entscheidung (E-37) | anfügen, UPDATE nur Entscheidungs-Spalten | `forderung_id`, `betrag` (offener Betrag, höchstens dieser), `grund`, `beschluss_id` (optional), `ohne_zweitfreigabe` (I64), `beantragt_von`, `beantragt_am`; Entscheidung genau einmal: `entscheidung` (`freigegeben`, `abgelehnt` mit Pflicht-Bemerkung `entscheidung_bemerkung`), `entschieden_von`, `entschieden_am`. Bis E-37 Tabelle `ausbuchung_entscheidung` |

Funktion `ausbuchung_stand(id)`: `wirksam` (mit Beschluss, ohne Zweitfreigabe oder freigegeben), `wartet` oder `abgelehnt`. Trigger `ausbuchung_pruefen`: höchstens der offene Betrag, je Forderung nur eine Ausbuchung, die wirksam ist oder wartet. Trigger `ausbuchung_entscheidung_pruefen` (beim Setzen von `entschieden_am`): nur Ausbuchungen, die eine Freigabe brauchen, nie durch die beantragende Person (I63).

Die Forderung bleibt unverändert und offen; das Mitgliedskonto zeigt den ausgebuchten Betrag und zählt ihn nicht im Saldo. Mahnungen übergehen Forderungen mit wirksamer oder wartender Ausbuchung. Index `ausbuchung (forderung_id)`: Mitgliedskonto und Mahnungen lesen die Ausbuchung je Forderung.

## Einmalige Abschlüsse als Spalten (E-37; Migrationen `2026_12_20_100000_abschluesse_als_spalten`, `2026_12_20_110000_veranstaltung_ohne_zustand`)

Neun Tabellen hielten je Hauptzeile höchstens eine Zeile, das einmalige Ende eines Vorgangs. Sie sind jetzt Spalten der Haupttabelle, wie `storniert_*` am Beleg. Die Daten wurden übernommen, die Tabellen gelöscht; ihre alten Einträge im Änderungsprotokoll bleiben.

| bisher | jetzt |
|---|---|
| `zahlung_aufhebung` | `zahlung.aufgehoben_am`, `aufgehoben_von`, `aufhebungsgrund` |
| `guthaben_aufhebung` | `guthaben.aufgehoben_am`, `aufgehoben_von`, `aufhebungsgrund` |
| `beitragslauf_storno` | `beitragslauf.storniert_am`, `storniert_von`, `storno_grund` |
| `lastschriftposition_ausschluss` | `lastschriftlauf_position.ausgeschlossen_am`, `ausgeschlossen_von`, `ausschlussgrund` |
| `ausbuchung_entscheidung` | `ausbuchung.entschieden_am`, `entschieden_von`, `entscheidung`, `entscheidung_bemerkung` |
| `antrag_auszahlung_freigabe` | `antrag_auszahlung.freigabe_am`, `freigabe_von`, `freigabe_ergebnis`, `freigabe_grund` |
| `abstimmung_schluss` | `abstimmung.geschlossen_um`, `geschlossen_von`, `ja`, `nein`, `enthaltung`, `befangen`, `beschlussfaehig`, `angenommen`, `beschluss_id` |
| `antrag_nachweispruefung` | `antrag.nachweis_geprueft_von`, `nachweis_geprueft_am`, `nachweis_ergebnis`, `rueckforderung`, `nachweis_bemerkung` |
| `bankverbindung_loeschung` | `bankverbindung.geloescht_am`, `geloescht_von`, `loeschgrund` |
| `gutschrift.beitragslauf_storno_id` | `gutschrift.storno_beitragslauf_id` (→ `beitragslauf`) |
| `ruecklastschrift.zahlung_aufhebung_id` | `ruecklastschrift.zahlung_id` (→ `zahlung`, eindeutig) |
| `veranstaltung_zustand`, `dienst_zustand` | Spalten von `veranstaltung` und `dienst` (siehe Veranstaltungen); `dienst.gestrichen` statt beendetem Zustand |

So sicher wie eine angefügte Zeile: Trigger `einmal_setzen` (nur die Spalten der Gruppe, nur solange die Kennspalte leer ist), CHECK „alle oder keine“ je Gruppe (`…_vollstaendig`), `unveraenderlich` gegen DELETE, `GRANT UPDATE` der Anwendung nur auf diese Spalten, Protokoll als UPDATE. Prüfungen, die beim Anfügen der Folgezeile liefen, laufen beim Setzen der Kennspalte (`BEFORE UPDATE OF … WHEN (OLD.… IS NULL AND NEW.… IS NOT NULL)`). Neue Abschlüsse dieser Art richtet eine Migration mit `App\Support\Datenbank\Abschluss::spalten($tabelle, [$kennspalte, …])` ein.

Wann eigene Tabelle, wann Spalten: Spalten, wenn es je Hauptzeile höchstens einen Abschluss gibt und er nie wieder geändert wird. Eine eigene Tabelle bleibt, wenn es mehrere Ereignisse je Hauptzeile geben kann (z. B. `lastschriftlauf_ereignis`, `antrag_status`) oder die Folgezeile selbst Ziel von Verweisen mit eigener Bedeutung ist.

Indizes: keine neuen. Die Abschluss-Spalten werden immer mit der Hauptzeile gelesen (`… IS NULL` statt `NOT EXISTS` auf die Folgetabelle).

**Zweite Runde** (Migration `2027_03_15_110000_folgetabellen_als_spalten`, Durchsicht der Tabellenstruktur am 24.11.2026): Sechs seither entstandene Folgetabellen derselben Art sind ebenfalls Spalten geworden.

| bisher | jetzt |
|---|---|
| `aussendung_ereignis` | `aussendung.entschieden_am`, `entschieden_von`, `entscheidung`, `entscheidungsgrund` |
| `nachricht_freigabe` | `nachricht_ausgang.entschieden_am`, `entschieden_von`, `entscheidung`, `entscheidungsgrund` |
| `nachricht_ausgang_erinnerung` | `nachricht_ausgang.erinnert_am` |
| `umstellcode_einloesung` | `umstellcode.eingeloest_am`, `eingeloest_email_adresse_id` |
| `briefstapel_ereignis` | `briefstapel.gedruckt_am`, `gedruckt_von` und `zur_post_am`, `zur_post_von`, `porto_cent` |
| `rueckfrage_zugang` | `rueckfrage.zugang_versendet_am`, `zugang_email`, `zugang_hash`, `zugang_gueltig_bis` |

`nachricht_ausgang` und `briefstapel` haben zwei Abschlüsse nacheinander; dafür gibt es `einmal_setzen_gruppen` und `Abschluss::gruppen($tabelle, [[$kennspalte, …], [$kennspalte, …]])`. Die Reihenfolge der Gruppen regelt ein CHECK oder Trigger der Tabelle. `dokument_teil` bleibt eine Tabelle: Ihre Zeile verschwindet mit dem Quellstapel (`ON DELETE CASCADE`), das kann eine Spalte am Dokument nicht nachbilden.

## Betriebsphase und Abnahme (E-38; Migrationen `2026_12_24_100000_create_betriebsphase`, `2026_12_24_110000_rollenzuweisung_in_einrichtung`)

`betriebsphase` hält die Ereignisse der Phase des Vereins, nur angefügt (Trigger `unveraenderlich`, Protokoll, die Anwendung darf nur lesen und anfügen). Die Phase ist abgeleitet: **in Einrichtung**, wenn es ein Ereignis `einrichtung_begonnen` gibt und noch kein `abgenommen`; sonst **aktiv**. Funktion `betriebsphase()`.

| Spalte | Bedeutung |
|---|---|
| `art` | `einrichtung_begonnen` (setzt `fundus:ersteinrichtung`), `zur_abnahme_vorgelegt`, `abnahme_abgelehnt`, `abgenommen`, `zurueckgesetzt` |
| `durch` | Konto, das das Ereignis ausgelöst hat |
| `vorlage_id` | bei Abnahme und Ablehnung: die Vorlage, über die entschieden wird |
| `grundlage` | Begründung (Abnahme: z. B. Vorstandsbeschluss, Pflicht; Ablehnung: Grund, Pflicht) |
| `stand`, `stand_hash` | bei der Vorlage: der Einrichtungsstand als JSON und seine SHA-256-Prüfsumme; bei der Abnahme die Prüfsumme des heutigen Stands |
| `umfang` | bei `zurueckgesetzt`: `mitgliederdaten` oder `alles` (nur dieser Vermerk bleibt vom Zurücksetzen) |

Regeln in der Datenbank (Trigger `regeln`): Die Einrichtung beginnt nur einmal. Ereignisse außer `einrichtung_begonnen` gibt es nur in der Einrichtung. Abnehmen oder Ablehnen verlangt eine Vorlage, eine andere Person als die, die vorgelegt hat (I63), und dass seit der Vorlage nichts mehr vorgelegt, entschieden oder zurückgesetzt wurde. Abnehmen verlangt dieselbe Prüfsumme wie die Vorlage: Ändert sich der Stand nach dem Vorlegen, muss neu vorgelegt werden.

`rolle_zuweisung.in_einrichtung` kennzeichnet Rollen, die der Administrator in der Einrichtung ohne Zweitfreigabe vergeben hat, auch sich selbst. CHECK `rolle_zuweisung_in_einrichtung` verlangt dazu `ohne_zweitfreigabe`; der Trigger `einrichtung` lässt das Kennzeichen nur zu, solange der Verein in Einrichtung ist. Danach gilt I65 wieder ohne Ausnahme.

Recht `einrichtung_abnehmen` (Vorgabe: Vorsitz und Stellvertretung).

**Zurücksetzen.** `einrichtung_reset_tabellen(umfang, wurzeln, behalten)` nennt die Tabellen, die ein Zurücksetzen leert (auch für die Vorschau im Dialog): bei `mitgliederdaten` die Wurzel `partner` und alles, was über Fremdschlüssel daran hängt; bei `alles` jede Tabelle außer den behaltenen (`App\Einrichtung\Zuruecksetzen::BEHALTEN`: Konten, Rollen, Rechte, Parameterdefinitionen, Anmeldeprotokoll, die Phase selbst und die Plattformkataloge mit Startwerten; ein Test sorgt dafür, dass die Liste vollständig bleibt). `einrichtung_zuruecksetzen(...)` läuft als Eigentümer der Tabellen (SECURITY DEFINER, E-06), prüft selbst, dass der Verein in Einrichtung ist, schaltet die Anwender-Trigger kurz ab, leert die Tabellen samt `aenderungsprotokoll` (`RESTART IDENTITY`, dazu `mandatsreferenz_seq`) und hängt den Vermerk `zurueckgesetzt` an. Danach legt der Dienst für jedes Konto wieder eine Person an; Dokumentdateien und Briefstapel-PDFs bei „alles“ werden von der Platte gelöscht.

Dienste: `App\Einrichtung\Betriebsphase` (vorlegen, abnehmen, ablehnen), `Einrichtungsstand` (Übersicht und Prüfsumme), `Zuruecksetzen` (auch als Befehl `fundus:zuruecksetzen`, Quelle `Konsole` im neuen Protokoll). Oberfläche: Verwaltung › Abnahme mit Schrittleiste, dazu ein Band über allen Seiten, solange der Verein in Einrichtung ist, und der Eintrag „Einrichtung abnehmen“ auf der Startseite. Den nächsten Schritt mit Namen ermittelt `Abnahmeschritt` für alle drei Stellen.

## Nachkontrolle bei abgeschalteter Zweitfreigabe (Fachkonzept 4.2, I64; Migration `2027_01_05_100000_nachkontrolle`)

Ist eine Vier-Augen-Freigabe abgeschaltet, kennzeichnen die Dienste den Vorgang mit `ohne_zweitfreigabe` in seiner eigenen Tabelle. Die Nachkontrolle liest diese Kennzeichen, statt sie doppelt zu speichern.

| Tabelle / Sicht | Art | Rechte | Inhalt |
|---|---|---|---|
| `nachkontrolle` | Sicht (VIEW) | lesen | alle Vorgänge ohne Zweitfreigabe: `art` (`rollenvergabe`, `eigenbeleg`, `finanzielle_parameter`, `beitragssaetze`, `bankverbindung_verein`, `lastschriftlauf`, `ausbuchung`, `auszahlung`, `portal_bankverbindung`, `rechtematrix`, `jahresabschluss`, `massenloeschung`), `vorgang_id` (Zeile der Quelltabelle), `ausgeloest_von` (Konto; leer bei der Bankverbindung aus dem Portal), `ausgeloest_am`, `eckdaten` (Text für Liste und Mail). Quellen: `rolle_zuweisung`, `beleg`, `parameter_aenderung`, `beitragssatz_aenderung`, `geldkonto_aenderung`, `lastschriftlauf_ereignis` (Freigabe), `ausbuchung`, `antrag_auszahlung`, `bankverbindung_aenderung` (ohne Prüfung übernommen), `geschaeftsjahr_aenderung`, `massenloeschung` |
| `nachkontrolle_ereignis` | Ereignis | anfügen | je Vorgang (`art`, `vorgang_id`, Primärschlüssel) die Meldung: `gemeldet_am`, `empfaenger` (Namen und Adressen, an die zugestellt wurde). Unveränderlich (Trigger), protokolliert |

Wer gemeldet wird, steht im Vereinsparameter `freigabe.nachkontrolle_empfaenger` zum Zeitpunkt des Vorgangs; die ausführende Person bekommt nie die eigene Meldung, dann geht sie an die Stellvertretung. Eine Meldung, die niemanden erreicht hat, bleibt offen und wird beim nächsten Lauf versucht. Neues Recht `nachkontrolle_sehen` (lesen; Vorgabe Vorsitz, Stellvertretung, Kassenprüfung). Dienst `App\Freigaben\Nachkontrolle`, Befehl `fundus:nachkontrolle-melden` (Zeitplan alle zehn Minuten), Oberfläche Kassenbuch › Nachkontrolle.

Dieselbe Migration schließt den Katalog `antrag_status_uebergang` ans Änderungsprotokoll an (Schlüssel `von`).

## Prüfwert im Dokumentenarchiv (Fachkonzept 5.3, 11.7; Migration `2027_01_06_100000_dokumentart_pruefwert`)

Neue Dokumentklasse `pruefwert` („Prüfwert des Änderungsprotokolls“, Bereich Verwaltung, sichtbar mit `protokoll_sehen`, Aufbewahrungsklasse `buecher`, vom externen Dienst ausgeschlossen). Ist im Vereinsparameter `protokoll.pruefwert_weg` die Ablage im Dokumentenarchiv gewählt, legt `fundus:protokoll-pruefen --melden` den Prüfwert als PDF/A (Typst-Vorlage `resources/typst/pruefwert.typ`) mit Eingangsweg „System“ ab. Keine neue Tabelle, keine neuen Rechte. Ob und wie oft gemeldet wird, steht in `protokoll.pruefwert_melden` und `protokoll.pruefwert_intervall`.

## Verschlüsselte IBAN (E-08; Migration `2027_01_07_100000_iban_verschluesseln`)

IBANs von Personen stehen nie im Klartext in der Datenbank, im Änderungsprotokoll oder in einem Dump. `App\Support\Iban` verschlüsselt mit dem `APP_KEY` (Laravel-Crypt: AES-256-CBC, Zufalls-IV, MAC) und bildet einen **Suchwert** (HMAC-SHA256) mit eigenem Schlüssel `FUNDUS_SUCHWERT_KEY`. Weil derselbe Klartext jedes Mal einen anderen Chiffretext ergibt, vergleicht Fundus nur Suchwerte (Dubletten, Kontowechsel vor der Lastschriftdatei, Zuordnung Kontoumsatz ↔ Bankverbindung). Bleibt die IBAN beim Fortschreiben gleich (z. B. neuer Kontoinhaber), bleibt auch der Chiffretext gleich; sonst sähe jede Änderung im Protokoll wie ein Kontowechsel aus.

| Tabelle | Spalten | vorher |
|---|---|---|
| `bankverbindung_zustand` | `iban_verschluesselt`, `iban_suchwert` (beide Pflicht, Index auf dem Suchwert) | `iban` |
| `lastschriftlauf_position` | `iban_verschluesselt`, `iban_suchwert` (beide Pflicht) | `iban` |
| `kontoumsatz` | `gegenpartei_iban_verschluesselt`, `gegenpartei_iban_suchwert` (beide leer oder beide gesetzt) | `gegenpartei_iban` |
| `lastschriftdatei` | `inhalt_verschluesselt` (pain.008 mit allen IBANs des Laufs) | `inhalt` |
| `bankverbindung_aenderung`, `formulareingang` | in der JSON-Spalte `angaben` der Wert `iban` (offene Anträge) | Klartext |

**Nicht verschlüsselt:** die IBAN der Vereinskonten (`geldkonto_zustand`, `geldkonto_aenderung`, `lastschriftdatei.iban`). Sie sind keine personenbezogenen Daten, stehen auf jedem Briefkopf und ordnen eingelesene Kontoauszüge per `UNIQUE` zu. Dateien im Dokumentenarchiv (Mandat-Scans, Kontoauszugsdateien) schützt die verschlüsselte VM und die verschlüsselte Sicherung, nicht diese Spalten.

Das IBAN-Format prüft jetzt der Dienst (vorher `CHECK` auf dem Klartext); die Datenbank prüft das Format des Suchwerts (`^[0-9a-f]{64}$`).

**Umstellung der Bestandsdaten** (Entscheidung 19.11.2026): Die Migration schlüsselt alle vorhandenen Werte einmalig um, auch in den gesperrten Tabellen (Lastschriftposition, Lastschriftdatei, eingelesene Kontoumsätze, Antragsangaben). Nur dafür schaltet sie als `fundus_owner` deren Sperr- und Prüf-Trigger ab und gleich wieder an; das Änderungsprotokoll bleibt an und hält jede Zeile als UPDATE mit Änderungsart „Softwareupdate“ fest, die alte Klartextspalte dabei als „(geschützt)“. Ältere Protokolleinträge mit Klartext bleiben unverändert und verschwinden mit der Schwärzung nach Fristablauf (E-35). Ohne `FUNDUS_SUCHWERT_KEY` bricht die Migration ab, wenn es Bestandsdaten gibt; die Update-Skripte tragen den Schlüssel vorher in die `.env` ein.

**Schlüsselwechsel:** `php artisan fundus:neu-verschluesseln` (als Eigentümer, eine Transaktion, Sperr-Trigger wie oben) liest alle verschlüsselten Felder, auch das Zwei-Faktor-Geheimnis in `users`, mit aktuellem oder früherem Schlüssel (`APP_PREVIOUS_KEYS`), schreibt sie mit dem aktuellen neu und berechnet die Suchwerte mit dem aktuellen `FUNDUS_SUCHWERT_KEY`. `--trocken` liest nur (Lesetest bei der Wiederherstellung). Beide Schlüssel gehören in jede Sicherung und in den Umschlag beim Vorstand (`docs/technik/sicherung.md`).


## Schwärzen prüft die Datenbank selbst (Sicherheitsprüfung 19.11.2026, H2; Migration `2027_01_10_100000_protokoll_schwaerzen_absichern`)

Bisher prüfte nur der PHP-Dienst, welche Protokolleinträge geschwärzt werden dürfen. `protokoll_schwaerzen_kern()` prüft das jetzt selbst, bevor es etwas ändert, und bricht sonst ab:

| Prüfung | Regel |
|---|---|
| Tabelle | feste Liste je Anlass: `anonymisierung` nur Stammdaten der Person (Name, Personendaten, Anschriften, Adressabgleich, E-Mail, Telefon, Einwilligungen, Kommunikationsvorgaben, Merkmalswerte); `merkmalswerte` nur `merkmalswert_zustand`; `bankdaten` nur `bankverbindung_zustand`; `dokument` nur `dokument`, `dokument_version`, `dokument_bezug`. Buchführung (Buchung, Beleg, Forderung, Zahlung, Lastschrift, Zuwendung, Kontoumsatz …) steht in keiner Liste |
| Person | jeder Eintrag gehört über `partner_id` der Zeile oder ihres Ankers zum genannten Partner (`protokoll_inhalt_partner(tabelle, inhalt)`) |
| Löschbarkeit | `anonymisierung`: keine Mitgliedschaft läuft oder beginnt, die Stammdaten der Person sind schon gelöscht bzw. anonymisiert. `merkmalswerte`: der Zustand ist gelöscht, sein Zeitraum beendet und die Frist der Merkmalsdefinition abgelaufen. `bankdaten`: die Bankverbindung ist als gelöscht vermerkt, mit Mandat erst nach `bankverbindung_loeschbar_ab`. `dokument`: nur über `dokument_loeschen()`, das die Frist prüft |

Schon geschwärzte Einträge prüft sie nicht erneut. Keine neue Tabelle, keine geänderten Rechte.

## Einrichtung nur bei frischer Installation (Sicherheitsprüfung 19.11.2026, M8; Migration `2027_01_10_110000_betriebsphase_nur_frisch`)

Eine Bestandsinstallation ohne Eintrag in `betriebsphase` gilt als aktiv. Damit niemand sie nachträglich in die Einrichtung versetzt und dann mit `einrichtung_zuruecksetzen('alles')` samt Änderungsprotokoll leert, lehnt `betriebsphase_pruefen()` den Eintrag `einrichtung_begonnen` ab, sobald das Änderungsprotokoll Einträge zu `partner`, `rolle_zuweisung`, `mitgliedschaft`, `kontoumsatz` oder `buchung` aus einer früheren Transaktion enthält. Die Ersteinrichtung legt ihre Personen und Rollen in derselben Transaktion an und bleibt möglich. Keine neue Tabelle, keine geänderten Rechte.

**Aufruf nur durch die Anwendung (Audit 20.11.2026, B-15).** PostgreSQL erlaubt das Ausführen einer neuen Funktion zunächst jeder Rolle (`PUBLIC`). Bei `einrichtung_zuruecksetzen(...)` fehlte der Entzug; die Migration `zuruecksetzen_nicht_fuer_public` holt ihn nach (`REVOKE ALL … FROM PUBLIC`, `GRANT EXECUTE … TO fundus_app`). `SchemaInvariantenTest` prüft seitdem für jede Funktion mit `SECURITY DEFINER`, dass `PUBLIC` sie nicht ausführen darf. Keine neue Tabelle.

## Löschfrist des Anmeldeprotokolls (Fachkonzept 17.4, 17.5; Sicherheitsprüfung 19.11.2026, M10; Migration `2027_01_10_120000_anmeldeprotokoll_loeschfrist`)

`fundus_app` darf am `anmeldeprotokoll` weiter nur anfügen. Löschen kann nur die Funktion `anmeldeprotokoll_aufraeumen(tage)` (SECURITY DEFINER, ausführbar für `fundus_app`): Sie löscht Einträge, deren `zeitpunkt` älter als die angegebene Zahl von Tagen ist, und lehnt weniger als sieben Tage ab. Die Frist kommt aus dem Vereinsparameter `anmeldung.protokoll_aufbewahren_tage`; der Zeitplan ruft sie täglich über `fundus:anmeldeprotokoll-aufraeumen` auf. Keine neue Tabelle, keine geänderten Tabellenrechte.

## Mandatsänderung: bisherige Mandatsreferenz (Fachkonzept 6.5, 8.2; Migration `2027_01_12_100000_mandat_bisherige_referenz`)

Neue Spalte `sepa_mandat.bisherige_mandatsreferenz` (leer erlaubt) mit Prüfregel `sepa_mandat_bisherige_referenz`: gleiches Zeichenformat wie die Mandatsreferenz, ohne Leerraum am Rand, nie gleich der eigenen Referenz. Sie gehört zum unveränderlichen Anker. Der Altdatenimport setzt sie, wenn er für eine doppelte Referenz eine neue vergibt; `App\Lastschrift\Vorabankuendigungen` nennt dann in der ersten Ankündigung den Grund „Mandatsänderung“ und füllt den Platzhalter `mandatsaenderung`. Kein neuer Index, Protokoll und Rechte der Tabelle gelten weiter.

## Sicherungsläufe (Fachkonzept 18.2, 19.11.2026; Migration `2027_01_12_110000_sicherungslauf`)

Jeder Lauf von `sichern.sh` trägt sich über `php artisan fundus:sicherung-melden` ein (`App\Betrieb\Sicherungslaeufe`); **Verwaltung › Sicherung** zeigt daraus den Stand ([sicherung.md](sicherung.md) › Überwachung).

#### `sicherung_lauf`

| Spalte | Bedeutung |
|---|---|
| `zeitpunkt` | Zeitpunkt der Meldung (Uhr der Anwendung) |
| `erfolg` | erfolgreich oder Fehler |
| `buendel` | Dateiname des Tagesbündels, z. B. `fundus-2027-03-01.tar.age` (Pflicht bei Erfolg) |
| `groesse` | Größe des Bündels in Byte |
| `dokumente` | Zahl der Dateien im Dokumentenspeicher |
| `migrationen` | Zahl der gelaufenen Migrationen in der gesicherten Datenbank (Pflicht bei Erfolg) |
| `letzte_migration` | Name der jüngsten gelaufenen Migration; die Seite vergleicht ihn mit den Migrationen der laufenden Anwendung |
| `ausser_haus` | wohin die Kopie außer Haus ging (`PBS`, `Cloud`), leer = nur lokal |
| `meldung` | Fehlermeldung des Skripts (Pflicht bei Fehler) |

`CHECK`: Ein Erfolg nennt Bündel und Migrationsstand, ein Fehler eine Meldung. Betriebsprotokoll wie `anmeldeprotokoll`, nicht im Änderungsprotokoll, keine Personendaten. Rechte: **anfügen** (ein Eintrag lässt sich nachträglich nicht schönen). Beim Zurücksetzen der Einrichtung bleibt die Tabelle (`Zuruecksetzen::BEHALTEN`).

Die Tabelle `migrations` darf die Anwendung nicht lesen (E-06). Den Migrationsstand der Sicherung liest `sichern.sh` als `fundus_sicherung` und legt ihn zusätzlich als `migrationen.txt` ins Bündel; den Stand der Anwendung nimmt die Seite aus `database/migrations/`.

## Notizen zur Person (Fachkonzept 5.4.10, 6.4, 6.5; 20.11.2026; Migration `2027_01_15_100000_notiz`)

Freier Text am Partner, zum Beispiel der „Hinweis“ aus dem Altsystem oder ein Kündigungsdatum, das nicht vor dem Austritt liegt. Dienst `App\Partner\Notizen`; anzeigen und anlegen in der Partneransicht, Reiter Übersicht, Zeilen „Notizen“ (sehen: `mitglieder_sehen`, anlegen: `mitglied_aendern`).

#### `notiz`

| Spalte | Bedeutung |
|---|---|
| `partner_id` | Partner, zu dem die Notiz gehört |
| `datum` | Tag, auf den sich die Notiz bezieht; beim Import der Importtag. Wann und von wem sie erfasst wurde, steht nur im Änderungsprotokoll (E-01) |
| `text` | Text, nicht leer (`CHECK`), Zeilenumbrüche erlaubt |
| `sichtbarkeit` | Sichtbarkeitsstufe (5.4.10); vorerst nur `intern` (`CHECK`) = wer Mitglieder sehen darf |

Ereignisdaten (6.4): Die Anwendung darf **anfügen und lesen, aber nie ändern**; ein Irrtum wird mit einer weiteren Notiz richtiggestellt. Löschen darf sie nur, weil die Anonymisierung die Notizen mit den übrigen Stammdaten der Person entfernt (die Oberfläche bietet kein Löschen). Im Änderungsprotokoll. Weil der Text Personendaten enthält, steht `notiz` in den Schwärzungslisten von `protokoll_inhalt_partner` und `protokoll_schwaerzen_kern` (Anlass `anonymisierung`); die Datenbank schwärzt erst, wenn keine Notiz der Person mehr da ist. Kein Index (siehe Indizes).


## Externe Ablage: Dokumentablage, Vereins-Export, Import-Ordner (Fachkonzept 18.4, 18.5, 11.7; E-17 in der Fassung vom 21.11.2026; Migration `2027_01_25_100000_ablage`)

Fundus schreibt klassifizierte Dokumente und den monatlichen Vereins-Export in eine Nextcloud (oder ein anderes rclone-Ziel bzw. einen eingehängten Ordner) und holt Dateien aus einem Import-Ordner in den Posteingang. Dienste in `app/Ablage/` (`Dokumentspiegel`, `Exportablage`, `Vereinsexport`, `Importordner`, `AblageLoeschliste`), Einrichtung in [ablage.md](ablage.md). Fundus darf auf dem Ziel **nur schreiben** (21.11.2026): kein Umbenennen, kein Überschreiben, kein Löschen. Darum bekommt jede Datei ihren Namen genau einmal, und was weg muss, steht auf der Löschliste.

Alle sechs Tabellen sind **Betriebstabellen ohne Änderungsprotokoll** wie `sicherung_lauf`: Sie enthalten Dateipfade, in denen Namen stehen. Im Protokoll blieben diese Pfade nach einer Löschung stehen; so verschwinden sie mit der Zeile. Keine Indizes außer denen, die Eindeutigkeit sichern.

#### `ablage_datei`

| Spalte | Bedeutung |
|---|---|
| `ziel` | `dokumente` oder `export` |
| `pfad` | Pfad relativ zum Ziel, mit Endung; je Ziel eindeutig (`ablage_datei_pfad_eindeutig`), ohne `..` |
| `dokument_version_id` | abgelegte Dokumentversion (eindeutig, **ohne** Fremdschlüssel: beim Löschen des Dokuments wandert der Pfad auf die Löschliste) |
| `vereinsexport_id` | Export, zu dem die Datei gehört |
| `sha256`, `groesse` | Prüfsumme und Größe der geschriebenen Datei |
| `uebertragen_am` | Zeitpunkt des Schreibens |

`CHECK ablage_datei_herkunft`: eine Dokumentdatei hat eine Version, eine Exportdatei einen Export. Rechte: **verknüpfen** (anfügen und löschen, nie ändern).

#### `ablage_lauf`

Jeder Lauf von Dokumentablage, Export und Import mit `art`, `beginn`, `ende`, `erfolg`, `dateien` und `meldung` (Pflicht bei Fehler, ohne Pfade und Adressen). **Verwaltung › Sicherung** zeigt daraus den Stand; länger als 24 Stunden ohne Erfolg bei ausstehender Arbeit heißt „gestört“ (Arbeitsliste). Rechte: **anfügen**.

#### `ablage_pruefung` (Migration `2027_03_30_100000_ablage_pruefung`)

Ergebnis der Freigabeprüfung (25.11.2026, nur lesend): je Prüfung und eingerichtetem Ziel eine Zeile mit `art`, `zeitpunkt`, `ergebnis` (`ok`, `hinweis`, `falsch`, `nicht_pruefbar`, `nicht_erreichbar`), `rechte` (gelesene Rechte in Worten wie im Freigabedialog der Nextcloud, z. B. „Lesen, Erstellen“; leer, wenn das Ziel keine meldet) und `meldung` (Pflicht, ohne Pfade und Adressen). **Verwaltung › Sicherung** zeigt je Ziel die jüngste Zeile; „falsch“ zählt in der Arbeitsliste „Ablage-Freigabe falsch“. Betriebstabelle ohne Änderungsprotokoll wie `ablage_lauf`. Rechte: **anfügen**.

#### `ablage_loeschung` (Löschliste Ablage)

| Spalte | Bedeutung |
|---|---|
| `ziel` | `dokumente` oder `export` |
| `pfad` | Datei (oder beim Export der Ordner), die von Hand gelöscht werden muss; beim Abhaken geleert |
| `dokument_id`, `vereinsexport_id` | Anlass (ohne Fremdschlüssel zum Dokument, das ja gelöscht ist) |
| `grund` | Grund, z. B. „Dokument in Fundus gelöscht: Frist abgelaufen“ oder „Einrichtung zurückgesetzt“ |
| `angefordert_am` | wann der Eintrag entstand |
| `erledigt_am`, `erledigt_von` | wann und von wem abgehakt (beide oder keins) |

Ein offener Pfad steht je Ziel nur einmal auf der Liste (Teilindex `ablage_loeschung_offen_eindeutig`). Trigger `ablage_loeschung_schuetzen`: ein Eintrag wird nie gelöscht und nur einmal abgehakt; das einzige erlaubte Ändern setzt `erledigt_am`/`erledigt_von` und leert `pfad`. Rechte: **schreiben** (der Trigger begrenzt es). Abhaken darf, wer `loeschliste_freigeben` hat.

#### `vereinsexport`

Jeder monatliche Vereins-Export (18.4): `stichtag`, `ordner` (eindeutig, `JJJJ-MM-TT` mit optionalem ` (n)`), `dateien`, `groesse` und `pruefsumme` (SHA-256 über `pruefsummen.sha256` im Export). Rechte: **anfügen**.

#### `import_datei`

Jede Datei, die Fundus im Import-Ordner gesehen hat: `dateiname`, `sha256`, `groesse`, `gefunden_am`, `ergebnis` (`übernommen`, `doppelt`, `abgewiesen`), `dokument_id` (genau bei „übernommen“, ohne Fremdschlüssel) und `grund` (Pflicht bei „abgewiesen“). Rechte: **anfügen**.

#### `dokument_pdfschutz`

PDF-Versionen mit Kennwort, die Fundus mit keinem hinterlegten Kennwort öffnen konnte (`dokument_version_id`, `festgestellt_am`). Daraus entsteht die Arbeitsliste „PDF mit Kennwort“; mit „Kennwort eingeben“ entsteht eine entsperrte Version. Rechte: **verknüpfen**.

Beim Zurücksetzen der Einrichtung (E-38) bleiben `ablage_datei`, `ablage_lauf`, `ablage_loeschung`, `ablage_pruefung` und `vereinsexport` stehen (`Zuruecksetzen::BEHALTEN`), weil die Dateien auf dem Ziel bleiben. Vorher kommen bei „alles“ alle abgelegten Dokumente auf die Löschliste.

## Systemmails im Kommunikationsverlauf (Fachkonzept 11.3; 23.11.2026, Backlog 17; Migration `2027_02_07_100000_anlass_nachrichten_teil_b`)

Systemmails (Portal-Zugang, Anmeldelink, Bestätigung einer neuen E-Mail-Adresse, Änderungsmeldung des Portals) gingen bisher ohne Spur hinaus. Kennt der Aufrufer den Partner, schreibt `App\Kommunikation\Systemnachricht::verschicken` nach dem erfolgreichen Versand eine Zeile in `systemmail`; `App\Kommunikation\Korrespondenz` zeigt sie im Verlauf des Partners (Zusatz „Systemmail“).

#### `systemmail`

| Spalte | Bedeutung |
|---|---|
| `partner_id` | Empfänger (FK `partner`) |
| `an` | Zieladresse, nicht leer |
| `betreff` | Betreff mit Vereinsnamen |
| `inhalt_html` | Text der Mail ohne Rahmen und Logo; Links mit Schlüssel durch „(Link unkenntlich)“ ersetzt (`Systemnachricht::unkenntlich`) |
| `gesendet_am` | Zeitpunkt des Versands |

Regel in der Datenbank: `systemmail_links_unkenntlich` lehnt eine Adresse mit einem Block aus 32 oder mehr Zeichen ab (Token, Signatur), damit niemand mit einem gültigen Anmeldelink aus dem Verlauf heraus ins Portal kommt. Rechte: anfügen und löschen, nie ändern (`Rechte::verknuepfen`). **Ohne Änderungsprotokoll** wie die Ablage-Tabellen: Der Inhalt enthält Namen und wird mit der Anonymisierung des Partners gelöscht (`App\Datenschutz\Anonymisierung`); im Protokoll bliebe er stehen. Kein Index außer dem Primärschlüssel.


## Berichte: Exportprotokoll und Jahresbericht (Fachkonzept 10.14, 16; Backlog 15; Migration `2027_03_01_100000_berichte`)

Der Bereich **Berichte** (Statistik, Steuer und Finanzen, Kassenprüfung, Jahresbericht) rechnet alles aus den vorhandenen Tabellen; gespeichert werden nur das Exportprotokoll und der Text des Jahresberichts. Dienste in `app/Berichte/` (`Statistik`, `Steuerauswertung`, `Kassenpruefungspaket`, `Jahresberichte`, `Berichtsausgabe`, `Pruefzeitraum`).

#### `bericht_export` (Exportprotokoll)

Jede erzeugte Berichtsdatei (10.14: „jeder Bericht ist ein protokollierter Exportvorgang“).

| Spalte | Bedeutung |
|---|---|
| `art` | `statistik`, `steuer`, `kassenpruefung`, `jahresbericht`, `vermoegen` oder `system` (`CHECK`; `vermoegen` seit Migration `2027_03_17_100000_bericht_export_vermoegen`, Vermögensstatistik; `system` seit `2027_05_02_110000_bericht_export_system`, Systemstatistik) |
| `zeitraum` | Jahr oder Geschäftsjahr, z. B. „2027“ oder „2027/28“; bei der Vermögensstatistik die Tage, z. B. „01.01.2027 – 31.12.2027“ |
| `format` | `pdf`, `xlsx`, `ods` oder `zip` (`CHECK`) |
| `dateiname`, `groesse` | Name und Größe der herausgegebenen Datei |
| `sha256` | Prüfsumme der Datei (64 Hexzeichen, `CHECK`); damit lässt sich eine vorgelegte Datei später zuordnen |
| `dokument_id` | Dokument, wenn das PDF abgelegt wurde (Dokumentklassen `finanzbericht`, `jahresbericht`) |
| `erstellt_von`, `erstellt_am` | wer, wann |

Unveränderlich (Trigger `bericht_export_unveraenderlich`), Rechte: **anfügen**. Im Änderungsprotokoll. Die Datei selbst speichert Fundus nicht, außer sie wird als Dokument abgelegt.

#### `jahresbericht`

Arbeitsstand des Jahresberichts, eine Zeile je Kalenderjahr (`jahr` eindeutig).

| Spalte | Bedeutung |
|---|---|
| `text` | Text des Vorstands (Markdown wie in Briefvorlagen); frühere Fassungen stehen im Änderungsprotokoll |
| `ki_entwurf` | Entwurf des Sprachmodells; ersetzt `text` erst mit „Entwurf übernehmen“ |
| `ki_verfahren` | welches Modell, z. B. `mistral:mistral-small-latest` |

Der Stand des Auftrags (angefordert, fertig, Fehler mit Meldung, Zeiten, wer) steht seit `2027_03_15_120000_betrag_ki_auftrag_tote_spalten` in `ki_auftrag` (`jahresbericht_id`), nach demselben Muster wie bei den Dokumenten; bis dahin fünf weitere `ki_*`-Spalten hier. `App\Berichte\Jahresberichte::stand()` liest den jüngsten Auftrag dazu. Rechte: **schreiben**. Im Änderungsprotokoll.

Neues Recht `jahresbericht_erstellen` (Vorsitz, stellvertretender Vorsitz, Kasse, Schriftführung): Jahresbericht schreiben, KI-Entwurf anfordern, Finanz- und Jahresbericht als Dokument ablegen. Die übrigen Reiter brauchen kein neues Recht: Statistik je Teil das jeweilige Leserecht, Steuer und Finanzen `finanzen_summen_sehen`, Kassenprüfung `kassenbuch_einzeln_sehen`. Rollen mit Bezugszeitraum (Kassenprüfung) sehen nur Jahre, die ihn überschneiden (`App\Berichte\Pruefzeitraum`). Keine Indizes außer Primärschlüssel und Eindeutigkeit.

## Eigenbeleg als PDF (Fachkonzept 10.6; 23.11.2026; Migration `2027_03_03_100000_eigenbeleg_pdf`)

Keine neue Tabelle. Zu jedem Eigenbeleg legt `App\Kassenbuch\Eigenbelegdruck` ein PDF (Typst, `resources/typst/eigenbeleg.typ`) als Dokument der Art `systembeleg` mit Eingangsweg `System` ab und trägt es in `beleg.dokument_id` ein. Bestätigung und Berichtigung legen eine neue `dokument_version` mit Grund an; die alte bleibt.

| Funktion | Änderung |
|---|---|
| `beleg_schuetzen()` | I19 lässt an einem Eigenbeleg ohne Datei **einmal** `dokument_id` zu, auch an einer festgeschriebenen Buchung, wenn sonst nichts geändert wird und das Dokument ein Systembeleg mit Eingangsweg `System` ist. Inhalt, Betrag und Bestätigung bleiben geschützt. |

Für Eigenbelege von vorher setzt der Befehl `fundus:eigenbelege-nacherstellen` (Zeitplan stündlich) das PDF nach, jeden Beleg in eigener Transaktion mit Quelle `System`. Indizes: keine zusätzlichen. Die Zuordnung eines Belegs zu vielen Buchungen (`App\Kassenbuch\Belege::verknuepfenAlle`) schreibt weiter nur `belegverknuepfung`, je Paar eine Zeile.

## Informationen zum Beleg (Fachkonzept 10.6; 23.11.2026; Migration `2027_03_04_100000_beleg_beschreibung`)

Neue Spalte `beleg.beschreibung` (text, `CHECK btrim(beschreibung) <> ''`), Recht `fundus_app`: UPDATE nur auf diese Spalte dazu. `beleg_schuetzen` und `beleg_zahlung_schuetzen` zählen sie bewusst nicht zum geschützten Inhalt (Entscheidung 23.11.2026: Notiz wie der Ablageort); ein stornierter Beleg ändert sich weiter gar nicht. Protokolliert über den vorhandenen Trigger.

Bestand: Die Migration setzt an jedem nicht stornierten Beleg mit Datei einmal den Dateinamen der neuesten `dokument_version`, in einer Transaktion mit Änderungsart „Softwareupdate“, Quelle „System“. Neue Belege bekommen ihn in `App\Kassenbuch\Belege::anlegen`, wenn kein Text übergeben wird; `beschreiben()` ändert ihn ohne Begründung.

Suche: `Belege::suchen()` verlangt jedes Wort der Eingabe (`ilike`) in Nummer, Art, Aussteller, `beschreibung`, Rechnungsnummer, Datum (deutsch und ISO) und Betrag (deutsch mit und ohne Tausenderpunkt, mit Punkt). Genutzt von der Belegauswahl (`Buchungsliste::belegsuche`, auch in „Umsatz buchen“) und der Suche der Belegliste. Indizes: keine, die Abfrage läuft über wenige hundert Belege je Jahr und ist auf 50 Treffer begrenzt.

## Seitenzahl je Dokumentversion (Fachkonzept 11.7; 23.11.2026; Migration `2027_03_04_110000_dokumentversion_seitenzahl`)

Neue Spalte `dokument_version.seitenzahl` (integer, `CHECK >= 0`), Recht `fundus_app`: UPDATE nur auf diese Spalte dazu. Sie füllt die Spalte „Seiten“ der Dokumentlisten. Neue Versionen bekommen sie beim Ablegen (`Dokumente::seitenzahlErmitteln`: PDF über `Pdfwerkzeug::seitenzahl`, JPEG und PNG 1, sonst leer). Eine Migration liest keine Dateien; den Bestand zählt der Befehl `fundus:seitenzahlen-nachtragen` (Zeitplan stündlich, je Lauf 500 Versionen, Änderungsart „Softwareupdate“, Quelle „System“). `dokumentversion_schuetzen` lässt genau einen Wechsel von leer auf eine Zahl zu, auch nach der Sichtkontrolle, sonst bleibt die Version unveränderlich (G5): Die Zahl ist nur aus der Datei abgeleitet.

## Dokumentklasse statt Dokumentart (Fachkonzept 11.7; 23.11.2026; Migration `2027_03_04_120000_dokumentklasse`)

Umbenannt: Tabelle `dokumentart` → `dokumentklasse`; Spalten `dokument`, `belegart`, `dokument_loeschung`, `stapelanalyse_seite`, `erkennungsregel`: `dokumentart` → `dokumentklasse`, dazu `stapelanalyse_seite.ki_dokumentart` → `ki_dokumentklasse`; Constraints, Indizes, Trigger und Funktionen mit „dokumentart“ im Namen ebenso. Funktionstexte schreibt die Migration aus `pg_get_functiondef` mit den neuen Namen neu. Rechte, Protokoll-Trigger und Fremdschlüssel wandern mit. Nicht umbenannt: ältere Einträge im Änderungsprotokoll (unveränderlich, G12; sie nennen Tabelle und Spalte „dokumentart“) und der Platzhalter `{dokumentart}` im Ablageplan (eingetragene Vorlagen gelten weiter).

Sperre: Funktion `dokument_klasse_fest(bigint, text) RETURNS text` nennt den Grund, warum die Klasse nicht in die gewünschte (zweiter Parameter) wechseln darf, sonst NULL; `dokument_klasse_fest(bigint)` fragt ohne gewünschte Klasse (für die Oberfläche). Trigger `dokument_klasse_schuetzen` (BEFORE UPDATE OF `dokumentklasse` ON `dokument`) lehnt dann die Änderung ab. Fest steht sie bei einem gültigen `beleg` zum Dokument (weder storniert noch ersetzt), außer die neue Klasse gehört zu dessen Belegart (seit Migration `2027_03_12_100000_beleg_ersetzen`, damit ein Dokument mit seinem neuen Beleg die Klasse wechseln kann); war das Dokument Beleg einer festgeschriebenen Buchung, nur in eine Klasse mit Aufbewahrung `buchungsbeleg` (§ 147 AO); weiter bei einer Beitrittserklärung mit `dokument_bezug` und wenn `kontoauszug`, `sepa_mandat`, `formulareingang.mandat_dokument_id`, `bankverbindung_aenderung`, `bestandsbestaetigung`, `bericht_export`, `versammlung_vollmacht` oder `inventargegenstand_zustand.leihvertrag_id` auf das Dokument verweisen. `fundus_app` darf die Funktion ausführen; die Dokumentliste zeigt den Grund am ausgegrauten Knopf „Klassifizieren“.

## Dokumente als Anlage an Buchungen (Fachkonzept 11.7; 23.11.2026; Migration `2027_03_07_100000_dokumentbezug_buchung`)

Neue Spalte `dokument_bezug.buchung_id` (→ `buchung`), `UNIQUE (dokument_id, buchung_id)`, Index `dokument_bezug_buchung_id_index` (das Fenster „Ansehen“ einer Buchung zeigt ihre Anlagen, wie Partner- und Mitgliedsansicht). Die Regel `dokument_bezug_genau_ein_ziel` wird aus ihrer bestehenden Fassung erweitert. Rechte und Protokoll-Trigger hat `dokument_bezug` schon.

Eine Anlage ist kein Beleg: keine Belegnummer, sie zählt nicht für I18 (Festschreiben) und sperrt die Dokumentklasse nicht (`dokument_klasse_fest` unverändert). Weil sie die Buchung nicht ändert, geht sie auch an festgeschriebenen und stornierten Buchungen. `Buchungen::verwerfen` löscht die Bezüge der verworfenen Buchung einzeln vor der Buchung (protokolliert); die Dokumente bleiben. Dienst: `App\Dokumente\Dokumente::buchungBezug`, `anlagenZurBuchung` (nur sichtbare Klassen, 4.3), `bezuegeVon`; `bezugAnlegen` meldet einen doppelten Bezug als Fachfehler statt als Verletzung von `UNIQUE`. Die Spalte „Betrifft“ der Dokumentliste (`Dokument::BEZUG_ZIEL`) nennt jetzt alle Ziele: Partner, Mitgliedschaft, Antrag, Buchung, Inventargegenstand.

## Informationen zur Buchung und gleiche Datei (Fachkonzept 10.7, 11.7; 24.11.2026; Migration `2027_03_09_100000_buchung_beschreibung`)

Neue Spalte `buchung.beschreibung` (siehe `buchung`); `buchung_schuetzen` lässt sie als einzige Spalte an festgeschriebenen Buchungen zu. Rechte: `buchung` ist schon **schreiben**, Protokoll-Trigger schon angeschlossen; jeder Stand steht im Änderungsprotokoll (Vorgang „Informationen zur Buchung ändern“, Fortschreibung, ohne Kommentar).

Gleiche Datei: keine neue Tabelle. `Dokumente::gleicheDateien` sucht je Dokument andere Dokumente mit einer Version gleichen `sha256` (nur sichtbare Klassen, 4.3), `Dokumente::hinweisGleicheDatei` prüft eine Datei vor dem Ablegen, `Buchung::liste()` liefert `gleiche_belegdatei` (Paare von Belegen derselben Buchung mit gleicher Datei). Dafür neuer Index `dokument_version_sha256_index` (Messung unter Indizes).

## Platzhalter nur mit Werten (Fachkonzept 11.3; 23.11.2026; Migration `2027_03_08_110000_platzhalter_nur_werte`)

Keine Änderung an der Struktur. Die Prosa-Platzhalter `{{einzug}}`, `{{mandatshinweis}}`, `{{zusammenfassung}}`, `{{mandatsaenderung}}` und `{{zuwendungshinweis}}` entfallen; `{{termin}}` heißt jetzt `{{faelligkeit}}` (nur der Tag), `{{jahresbeitrag}}` der Beitragsänderung ist nur noch der Betrag. Neue Werte je Zweck in `Platzhalter::JE_ZWECK`: für den Beitragseinzug `betrag`, `faelligkeit`, `faelligkeit_jaehrlich`, `dauerankuendigung` (gemeinsam über `Vorabankuendigungen::einzugswerte()`), dazu `bisherige_mandatsreferenz`, `rhythmus`, `beitragsfrei`, `lastschrift`, `bisherige_mitgliedsnummern`, `mandatsreferenz_neu`, `entfallene_mandatsreferenzen`.

Bestand: Die Migration legt für jede Vorlage, deren neueste `vorlage_fassung` einen der alten Platzhalter enthält, eine neue Fassung an (Version + 1, `gilt_ab` = Tag der Migration bzw. Tag nach der neuesten Fassung, wenn diese erst heute oder später beginnt; `aenderungsgrund` „Softwareupdate: …“, `erstellt_von` leer). Der alte Platzhalter wird durch den Text ersetzt, den Fundus bisher eingesetzt hat, als Bedingung mit den neuen Werten. Feste Anhänge (`vorlage_fassung_anlage`) werden mitgenommen. Eine Transaktion, Änderungsart „Softwareupdate“, Quelle „System“. Bisherige Fassungen und Nachrichten bleiben unverändert. Indizes: keine.

## Zusammenfassung „Zu erledigen“ per E-Mail (Fachkonzept 11.3; 24.11.2026; Migration `2027_03_10_120000_zusammenfassung`)

Neue Spalte `users.zusammenfassung_takt` (siehe `users`; Protokoll hat `users` schon) und neue Tabelle:

| Tabelle | Muster | Rechte `fundus_app` | Zweck |
|---|---|---|---|
| `benutzer_zusammenfassung` | Arbeitsstand, eine Zeile je Konto | schreiben | `user_id` (Primärschlüssel, → `users`, löschen mit dem Konto), `geprueft_am` (letzte Prüfung, auch ohne Mail), `gesendet_am` (letzte Mail, leer bis zur ersten), `zaehler` (jsonb-Objekt Titel der Arbeitsliste → Anzahl, CHECK auf `object`) |

Ohne Änderungsprotokoll (Ausnahme in `SchemaInvariantenTest` begründet): ein täglich überschriebener Arbeitsstand der Maschine wie `ki_auftrag`, keine Fachdaten, keine Personendaten außer dem Konto.

Dienst `App\Kommunikation\Zusammenfassungen`: Takt des Kontos (eigene Wahl, sonst aus den Rollen über `kommunikation.zusammenfassung_werktags` vor `…_woechentlich`; ohne Verwaltungsrolle nie), `istDran()` (Tag des Takts, ab `kommunikation.zusammenfassung_stunde`, heute ab dieser Stunde noch nicht geprüft; wöchentlich am `kommunikation.zusammenfassung_wochentag`), `arbeitslistenFuer()` (wertet `App\Filament\Arbeitslisten::fuer` als dieses Konto aus, weil die Listen ihre Rechte über die angemeldete Person prüfen) und `versenden()`. Je Konto in einer Transaktion: Stand überschreiben, bei offenen Listen die Systemmail `mail.zusammenfassung` nach dem Commit in die Warteschlange (`Systemnachricht::senden`). Befehl `fundus:zusammenfassungen-versenden`, Zeitplan alle zehn Minuten. Die Gruppierung nach Bereich teilen Startseite und Mail (`Arbeitslisten::nachBereich`).

Indizes: nur der Primärschlüssel; der Lauf liest die wenigen Zeilen ganz.

## Einheitliche Tabellennamen (E-46; 24.11.2026; Migrationen `2027_03_19_100000_tabellen_einheitlich_benennen`, `2027_03_19_110000_tabellenkommentare`)

31 Tabellen und 5 Verweisspalten sind nach dem Namensschema (oben unter Grundsätze) umbenannt (Namen in der Liste ohne Code-Schrift, damit die ER-Diagramme die Tabellen in ihrem fachlichen Abschnitt lassen), ihre Constraints, Indizes und Sequenzen mit. Die Namen von Datenbankfunktionen und der Trigger, die wie ihre Funktion heißen (z. B. `dokumentversion_schuetzen`, `pruefe_rollenzuweisung`), bleiben.

| früher | heute | früher | heute |
|---|---|---|---|
| geldkonto_antrag | geldkonto_aenderung | dienstzusage | dienst_zusage |
| beitragssatz_antrag | beitragssatz_aenderung | stapelseite | stapelanalyse_seite |
| parameter_antrag | parameter_aenderung | mitgliedschaftsstatus | mitgliedschaft_status |
| kontoaenderung | bankverbindung_aenderung | mitgliedsart_zuordnung | mitgliedschaft_mitgliedsart |
| antragsversion | antrag_version | gruppenzugehoerigkeit | gruppe_partner |
| antragsstatus | antrag_status | lastschriftposition | lastschriftlauf_position |
| antragsstatus_uebergang | antrag_status_uebergang | rollenrecht | rolle_recht |
| beschlussverweis | beschluss_verweis | rollenzuweisung | rolle_zuweisung |
| buchungszeile | buchung_zeile | konto_partner | benutzer_partner |
| dokumentversion | dokument_version | zusammenfassung_stand | benutzer_zusammenfassung |
| dokumentbezug | dokument_bezug | eingangsmail_anhang | eingangsmail_anlage |
| dokumentteil | dokument_teil | formularanlage | formulareingang_anlage |
| ruecklagenbewegung | ruecklage_bewegung | sicherungslauf | sicherung_lauf |
| amtsbesetzung | amt_besetzung | adressabgleich | adressabgleich_lauf |
| mv_geborene_stimmberechtigte | versammlung_geborene_stimmberechtigte | inventar_kein_gegenstand | bestandsbestaetigung_leer |
| nachkontrolle_meldung | nachkontrolle_ereignis | | |

Verweisspalten: `dokumentversion_id` → `dokument_version_id`, `lastschriftposition_id` → `lastschriftlauf_position_id`, `adressabgleich_id` → `adressabgleich_lauf_id`, `amtsbesetzung_id` → `amt_besetzung_id`, `antragsversion_id` → `antrag_version_id`.

#### `protokoll_tabellenname`

| Spalte | Bedeutung |
|---|---|
| `alt` | früherer Name (Primärschlüssel) |
| `neu` | heutiger Name |
| `umbenannt_am` | Tag der Umbenennung |

Das Änderungsprotokoll wird nie geändert (E-05): Ein Eintrag von vor der Umbenennung trägt in `tabelle` weiter den alten Namen. Wer Einträge nach Tabellennamen sucht, nimmt die früheren Namen mit: in PHP über `App\Protokoll\FruehereTabellennamen::mit()` (Protokollsuche, Buchungsverlauf, Einrichtungsstand), die Anzeige des Protokolls über `FruehereTabellennamen::heute()`, in der Datenbank nennen `betriebsphase_pruefen`, `dokument_loeschen` und `protokoll_schwaerzen_kern` beide Namen. In Einträgen von vor der Umbenennung stehen auch die alten Spaltennamen (`dokumentversion_id` …); keine Abfrage liest sie. Rechte **lesen**. Protokolliert (Schlüssel `alt`). Bleibt beim Zurücksetzen der Einrichtung stehen (gehört zum Schema).

**Vereins-Export:** Die CSV-Dateien heißen wie die Tabellen; ab diesem Stand also mit den neuen Namen.


## Datenschutzvorgänge (Fachkonzept 17.3, 17.8, 5.4.10, I38, I43; Migration `2027_03_21_100000_datenschutz_vorgaenge`)

`betroffenenanfrage` (Anfragen nach Art. 15 bis 21 DSGVO) und `datenschutzvorfall` (Vorfälle mit 72-Stunden-Frist) sind Register ohne Zeitreihe. Löschen ist gesperrt. CHECKs sichern: Verlängerung höchstens zwei Monate, Abschluss einer Anfrage nur mit geprüfter Identität, Abschluss eines Vorfalls nur mit Bewertung, Ursache, Maßnahmen und, je nach Risiko, Meldung und Benachrichtigung. Geschrieben über `App\Datenschutz\Betroffenenanfragen` und `Datenschutzvorfaelle`. Beim Anonymisieren verliert eine Anfrage Name und Freitexte. `antwort_nachricht_id` (Migration `2027_03_29_200000_betroffenenanfrage_antwort`) verweist auf die Antwort im Kommunikationsverlauf, nur an abgeschlossenen Anfragen (`CHECK`).

## Nachweis der Datenschutzinformation (Fachkonzept 17.3, 6.5 Schritt 6; Migration `2027_04_11_100000_datenschutzinformation`)

`partner_datenschutzinformation`: Ereignis je Person und Fassung der Datenschutzhinweise (`fassung_ab` = Beginn des Werts von `verein.datenschutzhinweise` in `parameter_wert`), mit `informiert_am`, `weg` (`email`, `brief`, `portal`, `formular`, `persoenlich`, `sonstiger`), bei Mails `nachricht_id`, sonst `vermerkt_von` und `kommentar`. `UNIQUE (partner_id, fassung_ab)`: Der erste Nachweis zählt, weitere Mails ändern nichts. CHECKs: nicht vor Beginn der Fassung, `nachricht_id` nur mit Weg E-Mail, ohne Mail nur mit `vermerkt_von`. Nur anfügen, protokolliert; Index auf `nachricht_id` (E-47), `partner_id` deckt die Sperre ab. Geschrieben über `App\Datenschutz\Datenschutzinformation`: von selbst nach dem Versand einer Mail mit dem Link im Fuß (`Versand`), sonst von Hand in Verwaltung › Datenschutz › Datenschutzinformation.

## Verpflichtung auf Vertraulichkeit (Fachkonzept 17.7; Migration `2027_04_13_100000_vertraulichkeitsverpflichtung`)

`vertraulichkeitsverpflichtung`: Ereignis je Konto (`user_id`) und Fassung (`fassung_ab` = Beginn des Werts von `verein.vertraulichkeitsverpflichtung` in `parameter_wert`) mit `bestaetigt_am`. `UNIQUE (user_id, fassung_ab)`. Nur anfügen, protokolliert; kein weiterer Index (users ist ausgenommen, E-47). Geschrieben über `App\Zugang\Vertraulichkeit`; die Middleware `VertraulichkeitBestaetigen` lässt ohne Bestätigung der geltenden Fassung keine Verwaltungsseite zu.

## Auslagenerstattung (Fachkonzept 10.13, I21; Migration `2027_03_22_100000_auslagenantrag`)

`auslagenantrag` (Vorgang: eingereicht, geprüft, freigegeben oder abgelehnt, ausgezahlt, gebucht) und `auslagenantrag_position` (Datum, Zweck, Betrag, Beleg oder Kilometer). Das Auszahlungskonto ist seit Migration `2027_04_18_100000_auslagenantrag_bankverbindung` ein Verweis `bankverbindung_id` auf eine Bankverbindung des Partners (wie `antrag_auszahlung`, A9; Index nach E-47): Die IBAN liegt dann nur dort und folgt den Löschregeln der Bankdaten. Ältere Anträge behalten ihre verschlüsselte Momentaufnahme `kontoinhaber`, `iban_verschluesselt` (E-08, im Änderungsprotokoll geschützt) und werden lesend weitergeführt. CHECKs `auslagenantrag_konto` (Erstattung mit Verweis oder Momentaufnahme), `auslagenantrag_konto_einmal` (nie beides), `auslagenantrag_konto_nur_erstattung`. Positionen sind nach dem Einreichen fest, nur Kategorie und Projekt lassen sich setzen. Trigger `auslagenantrag_pruefen`: Den eigenen Antrag gibt niemand frei, auch nicht mit Zweitkonto (I21). CHECKs: Prüfung vor Freigabe, zwei Personen außer bei abgeschalteter Freigabe (dann in der Sicht `nachkontrolle`, I64), Verzicht nur mit Beschluss. Geschrieben über `App\Auslagen\Auslagenantraege`.

## Verarbeitungssperre (Fachkonzept 5.4.10, 17.3; Migration `2027_03_23_100000_verarbeitungssperre`)

`partner_verarbeitungssperre`: Zeitreihe je Partner mit `umfang` (`alles`, `kommunikation`), `grund` und Bezug zur Betroffenenanfrage. `App\Datenschutz\Verarbeitungssperren::ausblenden()` nimmt Gesperrte aus Partner-, Mitglieder- und Gruppenlisten und aus der Suche, die Partneransicht antwortet mit 403; ausgenommen sind Kasse und Datenschutz. Alle übrigen Listen, Akten und Dialoge deckt die zentrale Regel in [architektur.md](architektur.md) ab („Gesperrte Personen“). Die Kanalwahl lässt nur Pflichtkommunikation, Antworten und persönliche Nachrichten zu.

## Namensantrag und Zugriffsprotokoll (Fachkonzept 15.2, 18.1, 18.3; Migration `2027_03_24_100000_portal_mitglied_und_zugriffsprotokoll`)

`partner_name_aenderung` (bis 2.12.2026 `partner_namensantrag`, Migration `2027_04_26_120000_partner_name_aenderung`, E-46): Antrag auf Namensänderung aus dem Portal, je Person höchstens ein offener; die Verwaltung übernimmt ihn als Fortschreibung des Namens oder lehnt ihn mit Grund ab. `zugriffsprotokoll`: Ansicht und Export sensibler Daten (wer, wann, was, bei Exporten Anzahl, Zweck, Empfänger); nur anfügen, nie ändern (`App\Protokoll\Zugriffe`). Löschen kann seit Migration `2027_04_12_100000_zugriffsprotokoll_loeschfrist` nur die Funktion `zugriffsprotokoll_aufraeumen(tage_ansicht, tage_export)` (SECURITY DEFINER, ausführbar für `fundus_app`, Untergrenzen 30 bzw. 365 Tage) nach den Fristen aus `datenschutz.zugriffsprotokoll_ansicht_tage` und `_export_tage` (17.4). Der Trigger `unveraenderlich` (Funktion `pruefe_zugriffsprotokoll_loeschen`) verbietet UPDATE immer und DELETE außerhalb dieser Funktion; `kein_truncate` verbietet TRUNCATE.

## Exportvorlagen (Fachkonzept 5.4.10, 18.3; Migration `2027_03_25_100000_exportvorlage`)

`exportvorlage`: gemerkte Spaltenauswahl je Konto und Liste. Den Export selbst baut `App\Filament\Spaltenfilter\Listenexport` aus der angezeigten Tabelle; er steht in `zugriffsprotokoll`.

## Vereins-Export auf Anforderung (Fachkonzept 18.4 a; 25.11.2026; Migration `2027_03_26_100000_vereinsexport_anforderung`)

`vereinsexport_anforderung`: wer wann welche Auswahl mit welchem Zweck angefordert hat, Stand, Prüfsumme, Frist und Zahl der Downloads; Löschen nicht möglich. Das ZIP (AES-256) liegt bis zum Ablauf unter `storage/app/private/takeout`, das Kennwort nur verschlüsselt im Auftrag der Warteschlange. Die Bereichsauswahl folgt dem Tabellenkommentar „Bereich: Zweck“ (E-46).

## Spenden und Zuwendungsbestätigungen (Fachkonzept Kapitel 9, 5.4.5; I10, I29, I39, I49; Migration `2027_03_27_100000_spenden`)

`freistellungsbescheid` (nur anfügen), `spendenvereinbarung` mit `_zustand` (Dauerspende, Zeitreihe), `spende` (Geld aus einer Buchungszeile oder einem Guthaben, Sache, Aufwand aus einem Auslagenverzicht; nur Storno), `zuwendungsbestaetigung` (fortlaufend je Jahr, nur Storno) mit `zuwendungsbestaetigung_position` (je genau eine Spende oder Beitragszahlung). Trigger: Bescheid nicht zu alt und elektronisch nur mit Anzeige (I39), jede Zuwendung höchstens einmal (I10), nur Zugeflossenes und nicht Zurückgebuchtes (I29), Sachspenden nur einzeln (I49). Teilindizes sichern, dass eine Einnahme, ein Guthaben und ein Verzicht höchstens eine nicht stornierte Spende sind. Geschrieben über `App\Spenden`.

## Ausgangsrechnungen (Fachkonzept 7.9, 5.4.3, I22; Migration `2027_03_28_100000_rechnungen`)

`leistungsart` und `leistungsvereinbarung` (je Anker mit Zustand), `rechnung` mit `rechnung_position` (unveränderlich, nur anfügen). Die Forderung einer Rechnung ist eine gewöhnliche `forderung` mit `entstehungsgrund = 'rechnung'` und ohne `beitragsart_id` (seit dieser Migration nur dafür leer). Trigger `rechnung_pruefen`: Nummern je Geschäftsjahr lückenlos (I22), Storno in voller Höhe, Rechnung und Forderung passen zusammen. Trigger `zuwendungsbestaetigung_position_nur_beitrag`: Zuwendungsbestätigungen nehmen nur Zahlungen auf Beiträge. `App\Rechnungen\Erechnung` schreibt CII-XML (EN 16931, mit Leitweg-ID als XRechnung), das PDF ist PDF/A-3b mit eingebettetem XML. Die ZUGFeRD-Kennung in den XMP-Metadaten ergänzt Fundus nach dem Satz selbst (unten „ZUGFeRD-Metadaten“).

## Verrechnung von Spenden und Portal-Dateien (Fachkonzept 9.1, 10.3, 15.2; Migration `2027_03_29_210000_verrechnung_und_portal_dateien`)

`spende_verrechnung` (verknüpfen): `buchung_id` (Primärschlüssel) und `spende_id`. Wird die Buchung im Kassenbuch verworfen, fällt die Zeile weg (protokolliert); nach einem Storno der Buchung gilt die Spende wieder als nicht verrechnet. Index auf `spende_id` für den Fremdschlüssel. Dienst `App\Spenden\Verrechnungen`.

`portal_datei` (fortführen): `dokument_id`, `titel`, `beschreibung`, `nur_mitglieder`, `sichtbar` (`daterange`, tagesgenau, mit Beginn), `angelegt_am`, `angelegt_von`. Das Portal zeigt die neueste Version des Dokuments, nur PDF. Ein Dokument mit einem Eintrag wird nicht gelöscht (`Dokumentloeschung`). Dienst `App\Portal\Portaldateien`.

## Recht „Geburtsdatum und Alter von Personen sehen“ (Fachkonzept 4.2, 4.3; Migration `2027_05_07_100000_recht_geburtsdatum_sehen`)

Neues Recht `geburtsdatum_sehen` (22.12.2026). Vorher sah das Geburtsdatum jede Rolle mit `mitglieder_sehen`, auch die Kassenprüfung. Es bekommen alle Rollen mit `mitglieder_sehen` samt deren Gültigkeit, außer `kassenpruefung`; dazu `datenschutz`, der Auskünfte am Änderungsprotokoll prüft. Ohne das Recht fehlen Spalte, Filter und Export des Geburtsdatums und der Filter „Alter“, die Partneransicht und das Änderungsprotokoll zeigen „(nicht angezeigt)“, und die Altersgruppen der Statistik verlinken nicht auf die Liste. Das Sterbedatum bleibt sichtbar.

## Recht „Nachrichten an einzelne Personen schreiben“ (Fachkonzept 4.3, 11.3; Migration `2027_03_29_230000_recht_nachricht_schreiben`)

Neues Recht `nachricht_schreiben` für persönliche Mails und Briefe (`PersoenlicheNachrichten`) und den Briefstapel. Es bekommen alle Rollen, die `mitglied_aendern` oder `rundmail` hatten, mit deren Gültigkeit, und die Kasse.

## Kalender-Abo (Fachkonzept 14.2; Migration `2027_03_30_100000_kalender_abo`)

`kalender_abo` (fortführen): `user_id`, `umfang` (`portal`, `verwaltung`), `token_hash` (SHA-256 des Schlüssels, nie der Schlüssel; geschützte Spalte im Protokoll), `angelegt_am`, `beendet_am`. Teilindex: höchstens ein laufendes Abo je Konto und Umfang; der eindeutige Index auf `token_hash` ist der Weg beim Abruf. Dienst `App\Veranstaltungen\Kalenderabos`.

## ZUGFeRD-Metadaten (Fachkonzept 7.9)

Ohne Tabelle: `App\Rechnungen\Zugferdmetadaten` hängt an das von Typst gesetzte PDF/A-3 die XMP-Angaben zur eingebetteten Rechnung an (inkrementelle Änderung). Datei und Profil: `factur-x.xml`/`EN 16931`, mit Leitweg-ID `xrechnung.xml`/`XRECHNUNG`.

## Anonymisieren vervollständigt (Fachkonzept 17.4; Migration `2027_03_30_110000_anonymisieren_vervollstaendigen`)

`protokoll_inhalt_partner` und `protokoll_schwaerzen_kern` kennen jetzt auch `betroffenenanfrage`, `partner_namensantrag` (heute `partner_name_aenderung`; beide Funktionen nennen seit 2.12.2026 beide Namen), `wiedervorlage`, `mitgliedschaft_ausschluss` und `users` (nur Konten, die nie eine Rolle in der Verwaltung hatten). Geprüft wird vorher, dass diese Daten schon anonymisiert sind. Gäste ohne Mitgliedschaft lassen sich anonymisieren, wenn alle ihre Veranstaltungen vorbei sind. Auslagenanträge bleiben ausgenommen (§ 147 AO).

## Wiedervorlagen für alles (Fachkonzept 5b, 6.4, 12.2; Migration `2027_04_25_100000_wiedervorlage_fuer_alles`)

`wiedervorlage` (fortführen) ist jetzt die eine Wiedervorlage für alle Bereiche; die Aufgaben des Vorstands (`aufgabe`) sind darin aufgegangen und die Tabelle ist entfallen (1.12.2026).

| Spalte | Bedeutung |
|---|---|
| `titel`, `bemerkung` | Was zu tun ist (Freitext) |
| `datum` | Wann es wieder vorliegt; leer = ohne Datum (aus Aufgaben ohne Termin) |
| `verantwortlich` / `rolle` | Zuständig ist **genau eins**: ein Konto oder eine Rolle (`rolle(schluessel)`, Katalog, darum ohne Index). Bei einer Rolle sehen alle Inhaber sie als eigene. |
| `status`, `abgeschlossen_am`, `abgeschlossen_von`, `grund` | `offen`, `erledigt` oder `entfallen`; abgeschlossen immer mit Zeitpunkt und Person, `grund` nur bei `entfallen` (beim Entfallen-Lassen Pflicht; übernommene Aufgaben haben keinen) |
| `wiederholung` | `monatlich`, `vierteljaehrlich`, `jaehrlich`; beim Erledigen entsteht die nächste (Monatsende bleibt Monatsende). Nur mit Datum. |
| `vorstand` | „nur Vorstand“: sehen und bearbeiten nur Vorstandsmitglieder; Vorstand › Aufgaben zeigt nur diese |
| `partner_id`, `antrag_id`, `thema_id`, `beschluss_id`, `sitzung_id`, `dokument_id`, `buchung_id`, `veranstaltung_id`, `inventargegenstand_id` | Bezug (woran sie hängt), je Art eine Verweisspalte mit Index (E-47), mehrere zugleich möglich |

CHECKs: `wiedervorlage_zustaendig` (`num_nonnulls(verantwortlich, rolle) = 1`), `wiedervorlage_abgeschlossen`, `wiedervorlage_grund_nur_entfallen`, `wiedervorlage_wiederholung_mit_datum`, `wiedervorlage_vorstandssachen` (an Thema, Beschluss oder Sitzung immer `vorstand`). Die Übernahme der Aufgaben läuft als Softwareupdate-Vorgang: `beschreibung` → `bemerkung`, `termin` → `datum`, `status` → `status`, Abschluss aus dem letzten Protokolleintrag der Aufgabe. Sichtbarkeit (Dienst `App\Wiedervorlagen\Wiedervorlagen`): eigene immer; fremde nur, wenn die Person alle Akten des Bezugs sehen darf (`Bezug::sehen()`). Anlegen und Ändern nur mit einer fachlichen, nicht nur lesenden Rolle. Die Anonymisierung leert Titel, Bemerkung und Grund.

## Pflichtenkalender (Fachkonzept 12.2; 3.12.2026; Migration `2027_04_29_100000_wiedervorlage_pflicht`)

Abgabe-, Melde- und Zahlungspflichten (GEMA, Künstlersozialkasse, Steuererklärung …) bringt Fundus als Katalog mit, als Datei `resources/katalog/pflichten.json` und nicht als Tabelle: Er enthält nur Texte und Vorschläge (Erklärung, Link, Erinnerungstermin `MM-TT`, Wiederholung, Rolle), und eine neue Fassung soll ihn ohne Migration ergänzen können. Übernimmt der Verein eine Pflicht, entsteht eine gewöhnliche `wiedervorlage` (E-44, kein eigenes Modell).

| Spalte | Bedeutung |
|---|---|
| `wiedervorlage.pflicht` | Schlüssel der Pflicht aus dem Katalog, sonst leer. Kein Fremdschlüssel (Datei der Plattform); `CHECK` auf die Form des Schlüssels, der Dienst `App\Wiedervorlagen\Pflichtenkalender` prüft, dass es ihn gibt. Beim Erledigen einer Wiederholung wandert er auf die nächste. |

Index: `wiedervorlage_pflicht_offen` (eindeutig, Teilindex `WHERE status = 'offen' AND pflicht IS NOT NULL`) sichert, dass es je Pflicht höchstens eine offene Wiedervorlage gibt; „Wieder öffnen“ einer alten lehnt der Dienst darum verständlich ab.

## Ausgehende Post in einer Struktur (Fachkonzept 11.3, 11.6, 15.1; Datenmodell-Durchsicht 1.12.2026, Befund 3; 2.12.2026; Migration `2027_04_27_100000_ausgehende_post_zusammenlegen`)

Bis hierher lag ausgehende Post in vier Strukturen: `nachricht` (mit `nachricht_ausgang` und `nachricht_zustellung`), `mailweiterleitung`, `formulareingang_antwort` und `systemmail`. Weiterleitung und Kontaktantwort hatten je eine eigene Freigabe, einen eigenen Versand und eine eigene Ansicht. Jetzt sind beide eine `nachricht`: Freigabe über `nachricht_ausgang`, Versand nur über `App\Kommunikation\Versand` (Versandwelle), Zustellung, Rückläufer und Antworten über `nachricht_zustellung` und die `message_id`, Bearbeiten im Ausgang über `nachricht_bearbeitung`. `systemmail` bleibt getrennt: sie braucht keine Freigabe, ihre Links werden unkenntlich gemacht, sie steht nicht im Änderungsprotokoll und wird beim Anonymisieren gelöscht.

| Spalte von `nachricht` | Bedeutung |
|---|---|
| `zweck` | neu `weiterleitung` (Weiterleitung einer E-Mail) und `kontaktantwort` (Antwort auf eine Kontaktanfrage) im Katalog `kommunikationszweck`; nur Kanal E-Mail, keine Einwilligung nötig, in den Listen der Vorlagen, Textthemen, Aussendungen und Kommunikationsvorgaben ausgeblendet (`Nachrichten::OHNE_VORLAGE`) |
| `partner_id` | jetzt leer erlaubt: bei einer Weiterleitung an einen Benutzer oder eine freie Adresse und bei jeder Kontaktantwort. Ist der Empfänger einer Weiterleitung ein Partner, steht sie in seinem Kommunikationsverlauf und in der Auskunft (2.12.2026) |
| `vorlage_fassung_id` | leer genau bei Weiterleitung und Kontaktantwort (`nachricht_ohne_vorlage`) |
| `user_id` | neu, der Benutzer als Empfänger einer Weiterleitung (`nachricht_benutzer_nur_weiterleitung`; auf `users`, darum ohne Index, E-47) |
| `formulareingang_id` | neu, der beantwortete Eingang des Kontaktformulars; Pflicht genau bei `kontaktantwort` (`nachricht_kontaktantwort_mit_eingang`), Teilindex `nachricht_formulareingang_index` |
| `eingangsmail_id` | die beantwortete oder weitergeleitete (`weiterleitung`) Mail. Pflicht bei `antwort` und `weiterleitung`, verboten bei `kontaktantwort`; seit Migration `2027_05_01_110000_antwort_mit_zweck` (5.12.2026) darf auch eine Antwort mit einem anderen Zweck daran hängen, etwa die Kündigungsbestätigung als Antwort auf die Kündigungsmail (`nachricht_eingangsmail_passt`, ersetzt `nachricht_antwort_mit_mail`). „Höchstens eine Antwort je Mail“ gilt für alle Zwecke außer `weiterleitung` (`nachricht_je_mail_eine_antwort`), Teilindex `nachricht_eingangsmail_index` |
| `quelltext` | der Begleittext der Weiterleitung bzw. der Text der Antwort (Markdown), Ausgangspunkt beim Bearbeiten |

Weitere Regeln in der Datenbank: Nachrichten ohne Vorlage gehen nur per E-Mail und nie in einer Aussendung (`nachricht_ohne_vorlage_nur_email`), ihr `ziel` ist eine E-Mail-Adresse (`nachricht_ohne_vorlage_adresse`); ohne Partner nur diese beiden Zwecke (`nachricht_ohne_partner`), eine Kontaktantwort hat nie einen Partner (`nachricht_kontaktantwort_ohne_partner`); seit `2027_05_05_100000_antwort_ohne_partner` auch die Antwort (Zweck `antwort`) auf eine Mail ohne bestätigten Partner: dann ohne Vorlage, an die Absenderadresse, mit Fadenbezug. `nachricht_ohne_vorlage` lässt die Vorlage genau bei Weiterleitung, Kontaktantwort und Antwort ohne Partner weg; `nachricht_ohne_vorlage_nur_email` und `nachricht_ohne_vorlage_adresse` gelten seitdem für jede Nachricht ohne Vorlage. Im Verlauf und in der Auskunft eines Partners steht so eine Antwort, sobald ihre Mail ihm zugeordnet ist; Trigger `nachricht_kontaktantwort_pruefen`: nur auf einen bestätigten Eingang des Kontaktformulars. Die .eml einer Weiterleitung hängt als genaue Dokumentversion in `nachricht_anlage`; der Versand prüft die Prüfsumme und schickt bei Abweichung nichts.

**`nachricht_stand(p_nachricht_id, p_heute, p_versuche)`** (Tabellenfunktion, E-53, wird eingebettet): der Stand einer Nachricht in einer Zeile: `stand` (`ausgang`, `verworfen`, `aussendung_offen`, `geplant`, `wartet`, `fehlgeschlagen`, `versendet`, `unzustellbar`, `brief_offen`, `im_stapel`, `gedruckt`, `zur_post`), `stand_am`, `fehlversuche`, `versendet_am`. `p_versuche` ist der Vereinsparameter der Versuche, ab dem ein Fehlschlag endgültig ist. Der Postausgang (`App\Kommunikation\Postausgang`) und der Eingang des Kontaktformulars (`Kontaktantworten::zumEingang`) lesen den Stand nur darüber.

Übernahme: Die Migration legt jede alte Weiterleitung und Kontaktantwort als `nachricht` an (Text der Weiterleitung wie beim damaligen Versand gebaut), überträgt Entscheidung und Zustellereignisse nach `nachricht_ausgang` und `nachricht_zustellung` (Änderungsart Softwareupdate, Kommentar „übernommen aus …“), vergleicht die Anzahl je Art und Stand und bricht bei einer Abweichung ab. Erst danach entfallen `mailweiterleitung`, `mailweiterleitung_ereignis`, `formulareingang_antwort`, `formulareingang_antwort_ereignis` und ihre Triggerfunktionen. `dokument_eingang_sperrgrund` liest „schon weitergeleitet“ seitdem aus `nachricht`; „schon beantwortet“ zählt nur Antworten.

## E-Rechnungen prüfen

Mit `FUNDUS_ZUGFERD_AUSGABE=<Ordner> php artisan test --filter=ZugferdTest` entstehen Beispiele als PDF und XML. Geprüft am 25.11.2026 mit Mustang 2.26.0 (`java -jar Mustang-CLI-2.26.0.jar --action validate --source <Datei>`): alle gültig, PDF/A-3b, EN 16931 und XRechnung 3.0. Nach einem Typst-Update wiederholen.
