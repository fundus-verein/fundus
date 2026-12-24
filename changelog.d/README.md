# Changelog-Einträge je Pull Request

Jeder Pull Request, der Anwendungscode ändert, legt hier **eine eigene Datei** mit seinem Eintrag ab. Er schreibt nicht in [../CHANGELOG.md](../CHANGELOG.md) und committet sie auch nicht neu erzeugt: Nach jedem Merge erzeugt die CI sie auf `main` neu ([../docs/technik/ci-und-deploy.md](../docs/technik/ci-und-deploy.md)). Ein PR, der sie mitbringt, hätte sonst Konflikte mit diesem Commit.

**Warum:** Schreiben mehrere offene PRs in dieselbe Datei, hat nach jedem Merge der nächste PR einen Konflikt. Eigene Dateien überschneiden sich nie.

## Format

Dateiname: kurz und eindeutig, am besten wie der Zweig, z. B. `knoepfe-ausgegraut.md`.

Inhalt: eine oder mehrere Überschriften `### Neu`, `### Geändert`, `### Behoben`, `### Entfernt` oder `### Sicherheit`, darunter Punkte mit `- `. Ein Punkt darf über mehrere Zeilen gehen, wenn die Folgezeilen eingerückt sind. Geschrieben für Menschen im Verein: was sich für sie ändert, nicht wie es gebaut ist.

```markdown
### Neu
- Kassenbuch › Kontoumsätze: von Hand erfassen, berichtigen und buchen.

### Behoben
- Partnerliste: Suche nach Postleitzahl fand nichts.
```

## Aus den Dateien wird CHANGELOG.md

```bash
php scripts/changelog-erzeugen.php            # CHANGELOG.md neu schreiben (lokal ansehen; macht sonst die CI)
php scripts/changelog-erzeugen.php --pruefen  # nur prüfen, ob sie aktuell ist
```

Das Skript geht alle Merges auf `main` durch und schreibt je Tag einen Abschnitt, darin je Pull Request Nummer, Titel und Merge-Hash, darunter die Punkte aus den Dateien, die dieser PR hier angelegt hat. Darum **bleiben die Dateien liegen**; sie sind die Quelle. Was auf dem aktuellen Zweig liegt, aber noch nicht auf `main`, steht oben unter „Noch nicht auf main“. Das Skript braucht die volle Git-Historie (`git fetch --unshallow` in einem flachen Klon).

**Archiv:** Das öffentliche Repository beginnt mit einem einzigen Startcommit. Die Einträge aus der Zeit davor stehen fest in [archiv/](archiv/), ohne Nummern und Hashes; das Skript hängt sie unten an. Dort wird nichts mehr geändert.

**Nachtrag oder Berichtigung für einen alten PR:** eine neue Datei, deren erste Zeile `<!-- pr: N -->` ist. Sie gehört dann zu PR N.

Bis zum 2.12.2026 sollte `scripts/changelog-sammeln.php` die Dateien „vor einem Release“ in `CHANGELOG.md` übernehmen und löschen. Weil es kein Release gab, lief es nie, und `CHANGELOG.md` blieb ab dem 24.11. stehen. Das Skript ist entfernt.

Die Doku-Prüfung der CI (`scripts/doku-pruefen.php`) zählt eine neue oder geänderte Datei hier genauso wie eine Änderung an `CHANGELOG.md`. Diese README zählt nicht.
