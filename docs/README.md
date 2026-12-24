# Dokumentation von Fundus

Fundus muss sechs Dokumentationen (dazu das Fachkonzept, auf dem sie beruhen) **ab der ersten Zeile Code** mitführen (Fachkonzept 19.1). Sie entstehen nicht am Ende, sondern mit jeder Änderung. Eine Änderung ist erst fertig, wenn alle betroffenen Dokumentationen angepasst sind (Definition of Done).

| Dokumentation | Ort | Zielgruppe |
|---|---|---|
| **Technische Dokumentation** | [technik/](technik/) | fachkundige Person, die den Betrieb übernehmen soll |
| **Bausteine Verzeichnis von Verarbeitungstätigkeiten** (Art. 30 DSGVO) und technische und organisatorische Maßnahmen (Art. 32) | [vvt/](vvt/) | Vorstand, Datenschutz |
| **Verfahrensdokumentation** (GoBD, §§ 145–147 AO) | [verfahrensdoku/](verfahrensdoku/) | Kassenprüfung, Betriebsprüfung, Vorstand |
| **Schwellwertprüfung** und ggf. Datenschutz-Folgenabschätzung (Art. 35 DSGVO) | [datenschutz/](datenschutz/) | Vorstand, Datenschutz |
| **Fachkonzept:** was Fundus fachlich tut und warum | [fachkonzept/](fachkonzept/README.md) | Vorstand, alle, die an Fundus arbeiten |
| **Benutzerhandbuch** mit Screenshots aus erfundenen Daten | [handbuch/](handbuch/README.md); wie die Bilder entstehen: [handbuch/screenshots.md](handbuch/screenshots.md) | alle, die im Verein mit Fundus arbeiten |
| **Software-Stückliste** (SBOM) und Lizenzprüfung | [sbom/fundus-sbom.cdx.json](sbom/fundus-sbom.cdx.json) (versioniert im Repository), Erläuterung in [sbom/](sbom/) | Betrieb, Weitergabe an andere Vereine |

Dazu kommt die Änderungshistorie je Version in [../CHANGELOG.md](../CHANGELOG.md).

## Wie die Pflichten eingehalten werden

1. **Vorlage für Pull Requests** ([../.github/pull_request_template.md](../.github/pull_request_template.md)): Jeder PR hat eine Checkliste der Dokumentationen.
2. **Automatische Prüfung in der CI** ([../scripts/doku-pruefen.php](../scripts/doku-pruefen.php)):
   - Alle Pflichtdokumente sind vorhanden und nicht leer.
   - Wer Anwendungscode ändert, legt einen Eintrag für `CHANGELOG.md` als eigene Datei in [../changelog.d/](../changelog.d/README.md) an. So überschneiden sich offene PRs nicht im CHANGELOG. Die Dateien bleiben liegen; `php scripts/changelog-erzeugen.php` schreibt `CHANGELOG.md` daraus und aus der Git-Historie neu, je Tag und PR mit Merge-Hash.
   - Wer eine Migration ändert, ergänzt [technik/datenmodell.md](technik/datenmodell.md) und erzeugt die ER-Diagramme [technik/datenmodell-diagramme.md](technik/datenmodell-diagramme.md) mit einer Seite je Abschnitt neu (`php scripts/er-diagramme.php`).
   - Wer eine Maske ändert (Filament-Seiten, Portal, Formulare), ergänzt das [Handbuch](handbuch/README.md). Die Prüfung meldet das nur als Hinweis, weil nicht jede Änderung an einer Seite im Handbuch sichtbar ist.
   - Wer steuerlich relevante Teile ändert (Kassenbuch, Belege, Beiträge, Lastschrift, Spenden, Rechnungen), ergänzt die [Verfahrensdokumentation](verfahrensdoku/).
   - Wer personenbezogene Daten neu einführt oder ändert, ergänzt [vvt/](vvt/) oder [datenschutz/](datenschutz/).
   - Wer Docker, Compose oder die CI ändert, ergänzt Installation, CI oder Architektur.
   - Betrifft eine Änderung die Doku wirklich nicht, bekommt der PR das Label `doku-nicht-betroffen` und eine Begründung in der Beschreibung. Die Prüfung meldet dann nur Hinweise.
3. **Stückliste und Lizenzen:** Ändern sich Pakete, wird die Stückliste mit `composer sbom` neu erzeugt und mit committet; die CI prüft, dass sie aktuell ist, und prüft Lizenzen und Schwachstellen ([sbom/README.md](sbom/README.md)).
4. **Regeln für Coding-Agenten** ([../AGENTS.md](../AGENTS.md), eingebunden in `CLAUDE.md` und `.github/copilot-instructions.md`): Auch KI-Agenten in VS Code oder Codespaces kennen diese Pflichten und die Regeln zu Unveränderbarkeit, Gültigkeitszeit und Datenschutz.
5. **Vor jedem Release** prüft eine zweite Person, dass die Dokumentationen zur Version passen (19.1 Regel 2). Das hält ein Tag `v…` fest; `CHANGELOG.md` zeigt die Version beim zugehörigen Merge.

## Versionierung und Gültigkeit

Die Dokumentation liegt im selben Repository wie der Code. Damit gehört jede Fassung automatisch zu einer Softwareversion (Git-Tag). Das „gültig ab“ einer Fassung ist der Tag, an dem diese Version in Betrieb ging; das steht in `CHANGELOG.md` beim Release (19.1 Regel 3).

## Sprache

Deutsch. Die Verfahrensdokumentation und die VVT-Bausteine müssen ohne Programmierkenntnisse verständlich sein (19.1 Regel 6).

## Fachkonzept

Das **Fachkonzept** liegt seit dem 23.12.2026 in [fachkonzept/](fachkonzept/README.md), je Kapitel eine Datei, und wird im selben Pull Request wie der Code geändert. Das Inhaltsverzeichnis nennt alle Unterkapitel, damit man nur das nötige liest; [fachkonzept/KURZFASSUNG.md](fachkonzept/KURZFASSUNG.md) fasst jedes Kapitel in wenigen Zeilen zusammen. Verbindlich ist der Kapiteltext. Die Änderungen von Fassung zu Fassung stehen in [fachkonzept/aenderungshistorie.md](fachkonzept/aenderungshistorie.md). Code und Doku verweisen mit Kapitelnummern darauf, z. B. „Fachkonzept 5.12“.

Die **Technik-Abwägungen** vom 16./17.11.2026 liegen als Planungsstände weiter in den Projektunterlagen (`fachkonzept/technik/`) und werden nicht fortgeschrieben; aktuell und verbindlich ist [technik/](technik/).

## Als PDF

Fachkonzept und Handbuch lassen sich je als ein PDF erzeugen: [technik/doku-als-pdf.md](technik/doku-als-pdf.md).
