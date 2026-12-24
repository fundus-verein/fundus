# Fundus

**Vereinsverwaltung für Fördervereine**: Mitglieder, Beiträge und SEPA-Lastschrift, Kassenbuch mit Belegen und steuerlichen Sphären, Spenden und Zuwendungsbestätigungen, Vorstand mit Entscheidungsdatenbank, Anträge, Kommunikation und Dokumente. Selbst gehostet, eine Installation je Verein.

> Status: **in Entwicklung**. Noch nicht für den Echtbetrieb geeignet.

## Grundideen

- **Gültigkeitszeit für alle Stammdaten:** Was galt am Tag X? Jede Adresse, jede Mitgliedschaft, jeder Beitragssatz hat ein „gilt ab“ und „gilt bis“. Die Datenbank verhindert Überschneidungen.
- **Unveränderliches Änderungsprotokoll mit Prüfkette:** Jede Änderung schreibt die Datenbank selbst mit, wer, wann, was und warum. Manipulationen fallen auf.
- **Vereinsspezifisches ist Einstellung:** Mindestbeitrag, Fristen, Mehrheiten, Konten … sind Vereinsparameter mit „gilt ab“, nicht im Programm festgelegt.
- **Zwei-Faktor-Anmeldung** ist für alle Verwaltungskonten Pflicht.

## Technik

PHP 8.4 · Laravel 13 · Filament · PostgreSQL 18 · Blade · Docker Compose mit FrankenPHP

## Loslegen

- **Handbuch für den Verein** (Bedienung mit Bildern): [docs/handbuch/](docs/handbuch/README.md)
- Installation mit Docker: [docs/technik/installation.md](docs/technik/installation.md), Abschnitt 2 (Image `ghcr.io/fundus-verein/fundus`)
- Entwicklung: [docs/technik/installation.md](docs/technik/installation.md)
- Alle Prüfungen lokal: `composer pruefen`
- CI und Auslieferung: [docs/technik/ci-und-deploy.md](docs/technik/ci-und-deploy.md)
- Dokumentation insgesamt: [docs/README.md](docs/README.md)

## Mitmachen

Fehler und Ideen bitte als [Issue](https://github.com/fundus-verein/fundus/issues), ohne echte Mitgliedsdaten und ohne Bildschirmfotos aus einer echten Installation. Sicherheitslücken nicht öffentlich melden, sondern wie in [SECURITY.md](SECURITY.md) beschrieben. Regeln für Änderungen stehen in [AGENTS.md](AGENTS.md); sie gelten für Menschen genauso.

## Lizenz

[EUPL-1.2](LICENSE) (Europäische Union Public Licence). Fundus darf von anderen Vereinen genutzt, angepasst und weitergegeben werden; Änderungen bleiben unter derselben Lizenz frei.
