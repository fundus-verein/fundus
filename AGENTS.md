# Regeln für Coding-Agenten in Fundus

Diese Datei gilt für jeden Agenten, der in diesem Repository arbeitet (Claude Code, GitHub Copilot, Codex …). `CLAUDE.md` und `.github/copilot-instructions.md` verweisen hierher. Die Regeln kommen aus dem Fachkonzept und aus `docs/technik/entscheidungen.md` (E-xx). Bei Widerspruch gelten diese beiden Quellen, nicht diese Zusammenfassung.

Fundus ist die Vereinssoftware eines Fördervereins (Mitglieder, Beiträge, Kassenbuch, Spenden). Sie verarbeitet **personenbezogene und steuerlich relevante Daten**. Darum gelten Regeln, die über guten Stil hinausgehen: GoBD und §§ 145–147 AO (Unveränderbarkeit, Nachvollziehbarkeit) und DSGVO (Art. 30, 32).

## Nie tun

- **Keine echten Vereinsdaten** in Code, Tests, Seedern, Issues, PRs oder im Codespace. Testdaten sind erfunden (`database/seeders/DemoDatenSeeder.php`).
- **Keine Namen echter Personen und keine Chatverläufe**, nirgends: nicht in Commit-Texten, Code und Kommentaren, Hilfetexten und anderen Texten der Oberfläche, im Fachkonzept, im Handbuch, in der übrigen Doku, in `changelog.d/`, in Zweignamen, PRs und Issues. Das Repository ist öffentlich. Erlaubt sind nur die erfundenen Namen aus den Demo- und Handbuch-Daten. Nicht „X möchte …“, sondern was gilt und warum, wo nötig mit Datum. Entscheidet jemand, heißt das „Projektleitung“. Der Verein in Beispielen heißt „Beispielverein“; seine Satzung wird nicht mit Paragrafen zitiert. In Commit-Texten keine Links auf Claude-Sitzungen; `Co-Authored-By` ist in Ordnung.
- **Keine Geheimnisse committen** (`.env`, Schlüssel, Kennwörter). `.env.example` enthält nur Platzhalter.
- **Das Änderungsprotokoll nie umgehen:** keine Trigger abschalten, kein `TRUNCATE`, kein direktes `UPDATE`/`DELETE` am Protokoll, keine Schreibzugriffe am Dienst vorbei (E-05, G12). Einzige Ausnahme: das Zurücksetzen in der Einrichtung über `einrichtung_zuruecksetzen`, das nur vor der Abnahme geht (E-38); sonst nie.
- **Festgeschriebene Buchungen und unveränderliche Ereignisse nie ändern oder löschen.** Korrekturen laufen als Storno oder als Korrektur mit Begründung (G5, 10.8).
- **Keine Prüfung abschalten**, um die CI grün zu bekommen: keine Tests überspringen, keine PHPStan-Ausnahmen ohne Begründung, keine Lizenz pauschal freigeben.
- **Nichts von fremden Servern laden** (Schriften, Skripte, Avatare, CDNs). Grund: Datenschutz (TOMs).
- **Nicht auf `main` pushen und nicht deployen.** Änderungen kommen als Pull Request; mergen und ausliefern tut ein Mensch (E-21).

## Datenmodell und Zeitlogik

- **Gültigkeitszeit:** Stammdaten bestehen aus einem Anker und einer Zeitreihe von Zuständen mit `daterange` (tagesgenau, halboffen `[ab, bis)`). Überschneidungen verhindert die Datenbank mit `WITHOUT OVERLAPS` (E-01).
- Zeitreihen nie von Hand schneiden. Dafür gibt es `App\Support\Gueltigkeit\Zeitreihe` und `AnkerMitZustand` (fortschreiben, beenden).
- **Erfassungszeit** steht nur im Änderungsprotokoll (Trigger mit Hash-Kette), nicht in den Tabellen. Jede neue Stamm-, Beziehungs- oder Katalogtabelle wird in ihrer Migration mit `Protokoll::fuehren('tabelle')` angeschlossen.
- Schreibende Arbeit läuft in einem Dienst mit eigener Transaktion und `Kontext::vorgang(...)` (wer, Änderungsart, Quelle, Kommentar) (E-07).
- **Rechte je Tabelle:** Jede Migration vergibt der Anwendungsrolle `fundus_app` ausdrücklich *schreiben*, *anfügen* oder *lesen* (`App\Support\Datenbank\Rechte`, E-23). Die Anwendung hat kein DDL. Migrationen laufen als `fundus_owner` (E-06).
- **Ein Muster je Sache** (E-44, E-37): Geldbeträge haben den Typ `betrag`, nie `numeric(…)`. Ein einmaliger Abschluss steht als Spalten in der Haupttabelle (`Abschluss::spalten`, `Abschluss::gruppen`), nicht in einer 1:1-Folgetabelle. Hashes und Inhalte, die später geleert werden, sind im Protokoll geschützte Spalten (`Protokoll::fuehren(…, geschuetzt: [...])`).
- **Tabellennamen** folgen dem Namensschema (E-46, `docs/technik/datenmodell.md` › Grundsätze): Einzahl, Teil einer Hauptsache als `<hauptsache>_<teil>`, feste Endungen (`_zustand`, `_ereignis`, `_lauf`, `_anlage`, `_aenderung`), Verweisspalte = Zieltabelle + `_id`. Jede neue Tabelle bekommt in ihrer Migration `COMMENT ON TABLE … IS 'Bereich: Zweck'`. Wer im Änderungsprotokoll nach Tabellennamen sucht, nimmt frühere Namen mit (`FruehereTabellennamen::mit()`).
- **Jedes Stammdatenfeld ist in einer Liste erreichbar** (Spalte, Trichter, Export; 30.11.2026): Eine neue Spalte einer Stammdatentabelle kommt in den Feldkatalog `App\Listen\Stammdatenfelder` oder wird dort in `ABDECKUNG` einer anderen Liste oder mit Grund „ohne“ zugeordnet. `StammdatenfelderErreichbarTest` prüft das.
- **Wiederkehrende Stichtagsfragen nur über die zentralen Funktionen** (E-53): offener Betrag einer Forderung `forderung_stand`, geltende Anschrift `partner_anschrift`, Versandadresse `partner_email` / `partner_zur_email`, nutzbares Mandat `sepa_mandat_am`, Mitglied `mitgliedschaft_am(…).mitglied` / `ist_mitglied`. Neue Funktionen dieser Art als Tabellenfunktion (`RETURNS TABLE`, `LANGUAGE sql STABLE`, ohne `SET search_path`) oder Sicht, nicht als skalare Funktion mit Unterabfrage: Die bettet PostgreSQL nie ein. `HandabfragenTest` meldet neue Handabfragen.
- **Integrität in der Datenbank:** Regeln, die nie verletzt werden dürfen, sind `CHECK`, Constraint oder Trigger, nicht nur PHP.
- **Indizes:** Jeder Fremdschlüssel bekommt in seiner Migration einen Index, außer auf `users` und Kataloge (E-47, `Fremdschluesselindizes::OHNE_INDEX`, geprüft von `SchemaInvariantenTest`). Andere Indizes nur, wo sie Integrität sichern oder eine gemessene Abfrage schneller machen. Die Messung kommt nach `docs/technik/datenmodell.md` › Indizes.
- Nur PostgreSQL 18, auch in Tests. Keine SQLite-Attrappe (E-22).

## Konfigurierbar statt hart codiert

Fachliche Werte (Fristen, Beträge, Termine, Formate, Freigaben) sind **Vereinsparameter** mit „gilt ab“ und kommen nicht in den Code. Dafür gibt es `resources/katalog/vereinsparameter.json` und `App\Vereinsparameter\Vereinsparameter::wert($schluessel, $stichtag)`. Ein neuer Parameter folgt `docs/technik/vereinsparameter.md`. Hart codiert werden nur Integritätsregeln und gesetzliche Pflichten.

## Sprache und Stil

- **Deutsch** (E-24): Fachliche Bezeichner (Klassen, Methoden, Tabellen, Spalten) heißen wie im Fachkonzept, zum Beispiel `Mitgliedschaft`, `beendetAb`, `geldkonto`. Auch Kommentare, Doku, Commit-Nachrichten, PR-Texte und die Oberfläche sind deutsch.
- Kommentare erklären das **Warum**, mit Verweis auf Fachkonzept-Kapitel („Fachkonzept 6.2“) oder Entscheidung („E-23“).
- `declare(strict_types=1)`, Laravel-Stil (Pint), PHPStan Stufe 8.
- Filament-Closures bekommen Werte **über den Parameternamen**: `$query`, `$data`, `$search`, `$direction`, nicht `$q`.
- Die Verwaltung wechselt Seiten ohne Neuladen (SPA-Modus, E-54): Skripte nach `resources/js/verwaltung.js`, kein `<script>` im Body ohne `data-navigate-once`; jede neue Route, die eine Datei statt einer Seite liefert, gehört in `App\Filament\Seitenwechsel::AUSNAHMEN`.

## Dokumentationspflichten (Definition of Done)

Eine Änderung ist erst fertig, wenn die betroffene Doku mitgeändert ist (Fachkonzept 19.1, `docs/README.md`):

| Wenn du … änderst | dann ergänze … |
|---|---|
| Anwendungscode | eine eigene Datei in `changelog.d/` (Format: `changelog.d/README.md`), nicht `CHANGELOG.md` direkt |
| eine Migration | `docs/technik/datenmodell.md`, dazu die ER-Diagramme `docs/technik/datenmodell-diagramme.md` und `docs/technik/datenmodell-diagramme/` neu erzeugen (`php scripts/er-diagramme.php` nach dem Migrieren) |
| personenbezogene Daten, Zwecke, Empfänger, Fristen | `docs/vvt/` (VVT-Baustein), ggf. `docs/datenschutz/` |
| Anmeldung, Rollen, Rechte, Sicherheit | `docs/vvt/toms.md` |
| Kassenbuch, Belege, Beiträge, Lastschrift, Spenden | `docs/verfahrensdoku/` (für Kassenprüfung verständlich, ohne Code) |
| Docker, Compose, CI | `docs/technik/installation.md`, `ci-und-deploy.md` oder `architektur.md` |
| eine Maske oder einen Ablauf | `docs/handbuch/` im selben PR, dazu die betroffenen Screenshots (nur hell, `--geaendert`). |
| etwas Fachliches (Regel, Ablauf, Vorgabe) | `docs/fachkonzept/kapitel/` im selben PR, dazu Version, `aenderungshistorie.md` und Inhaltsverzeichnis (Ablauf: `docs/fachkonzept/README.md`) |
| eine Grundsatzentscheidung | `docs/technik/entscheidungen.md` (neue E-Nummer, Status „vorgeschlagen“, bis die Projektleitung zustimmt) |

Die CI prüft das mit `scripts/doku-pruefen.php`. Das Label `doku-nicht-betroffen` setzt ein Mensch, nicht der Agent.

## Arbeitsweise

- **Zusammengehöriges bündeln:** lieber ein größerer Pull Request als viele kleine, darin je Punkt mindestens ein eigener Commit, damit sich die Änderungen einzeln durchgehen lassen (19.11. und 27.11.2026). Deutsche Beschreibung nach `.github/pull_request_template.md`. Eine Grundsatzfrage wird erst gestellt und dann gebaut.
- **Screenshots nur für geänderte Masken:** `node scripts/handbuch/screenshots.cjs --geaendert` (`docs/handbuch/screenshots.md`).
- **Vor dem PR lokal prüfen:** `composer pruefen`. Das führt Stil, Analyse, Doku, Lizenzen und alle Tests aus (parallel, wenn es die Testdatenbanken aus `scripts/testdatenbanken-parallel.sh` gibt). Die Tests brauchen eine leere Datenbank (`scripts/datenbank-neu-aufsetzen.sh`), keine Demo-Daten.
- **Neue Abhängigkeiten** nur mit EUPL-1.2-verträglicher Lizenz (`docs/sbom/lizenzen-erlaubt.json`). Actions werden auf Commit-SHA gepinnt.
- **Pull Requests als Entwurf öffnen** und erst „bereit“ stellen, wenn lokal alles grün ist: In Entwürfen läuft keine CI. Für weitere Zwischenstände den PR wieder auf Entwurf stellen (`docs/technik/ci-und-deploy.md`).
- **Pflicht vor jedem „bereit“ und vor jedem Push in einen bereiten PR: `composer bereit`** (24.12.2026), nach dem letzten Commit, unter einer Minute. Es prüft gegen `origin/main`, ob die Doku zu den Änderungen passt, ob die Stückliste stimmt, und lässt PHPStan laufen. Daran scheiterten die meisten roten PR-Läufe; jeder kostete rund 6 Minuten. Ist es rot, bleibt der PR Entwurf.
- **CI schlank halten:** keine zusätzlichen Workflows oder Jobs ohne Grund (`docs/technik/ci-und-deploy.md` › Laufzeit und Minuten).

## Wo was steht

- Architektur und Ordner: `docs/technik/architektur.md`
- Datenwörterbuch: `docs/technik/datenmodell.md`
- Entscheidungen: `docs/technik/entscheidungen.md`
- Devcontainer und Demo-Zugänge: `docs/technik/devcontainer.md`
- Cloud-Umgebung von Claude Code (PHP 8.4, PostgreSQL 18, Werkzeuge, Testdatenbanken kommen fertig aus dem Abbild): `docs/technik/cloud-umgebung.md`. Nicht von Hand neu aufsetzen. Beim Thread-Start ruft ein SessionStart-Hook `bash scripts/cloud-umgebung.sh --sitzung` auf (PostgreSQL starten, Composer, Datenbanken und Oberfläche nachholen); nach einem Zweigwechsel mit neuer Migration selbst aufrufen.
- Fachkonzept: `docs/fachkonzept/`, je Kapitel eine Datei in `kapitel/`. Zuerst `docs/fachkonzept/README.md` (Inhaltsverzeichnis mit Unterkapiteln) lesen, für den Überblick `KURZFASSUNG.md`, und dann nur die nötigen Kapitel, nie alle. `aenderungshistorie.md` braucht man fast nie. Verbindlich ist der Kapiteltext. Code und Doku verweisen mit Kapitelnummern darauf.
- Fachkonzept und Handbuch als PDF: `docs/technik/doku-als-pdf.md`
