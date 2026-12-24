# Software-Stückliste (SBOM) und Lizenzprüfung

Fachkonzept 19.1 verlangt eine Stückliste aller direkten und indirekten Abhängigkeiten mit Version, Herkunft, Lizenz und Prüfsumme in einem maschinenlesbaren Standardformat, dazu das Ergebnis der Prüfung auf bekannte Sicherheitslücken und die Lizenzverträglichkeit für die Weitergabe.

## Wo die Stückliste liegt

**[`fundus-sbom.cdx.json`](fundus-sbom.cdx.json)** in diesem Ordner ist die Stückliste aller PHP- und npm-Pakete (direkt und indirekt) mit Version, Herkunft (Package-URL, Download-Adresse, bei PHP-Paketen Quell-Repository und Commit), Lizenz, Prüfsumme (bei npm SHA-512; bei PHP-Paketen, soweit `composer.lock` eine führt) und Verwendung (Laufzeit oder Entwicklung). Format: **CycloneDX 1.6 JSON**, lesbar mit jedem SBOM-Werkzeug (z. B. Dependency-Track, `grype sbom:docs/sbom/fundus-sbom.cdx.json`).

- Sie wird **nicht von Hand gepflegt**, sondern mit `composer sbom` (`scripts/sbom-erzeugen.php`) aus `composer.lock` und `package-lock.json` erzeugt.
- Sie enthält keinen Zeitstempel: Gleiche Pakete ergeben dieselbe Datei. Darum zeigt `git log -p docs/sbom/fundus-sbom.cdx.json`, wann welches Paket in welcher Version dazukam oder ging, und zu jedem Commit und jedem Release-Tag liegt die passende Stückliste im Repository.
- Die CI prüft in jedem Lauf, dass sie zu den Sperrdateien passt (Job „Prüfungen“). Ein PR, der Pakete ändert, muss sie also mit ändern. Bei Dependabot-PRs führt jemand im Zweig `composer sbom` aus und committet das Ergebnis.

Daneben erzeugt die CI weitere Stücklisten, die nicht im Repository liegen:

| Was | Wie | Wo zu finden |
|---|---|---|
| Stückliste im Repository | `composer sbom`, geprüft im CI-Job „Prüfungen“ | [`fundus-sbom.cdx.json`](fundus-sbom.cdx.json) |
| Stückliste des Quellcodes, zweite unabhängige Erzeugung als Grundlage der Schwachstellenprüfung | CI-Job „Software-Stückliste“ mit Syft, Format CycloneDX JSON (im PR nur bei geänderten Paketen, auf `main` immer) | Actions → Lauf → Artefakt `fundus-sbom.cdx.json` (von GitHub nach 90 Tagen gelöscht) |
| Stückliste des Container-Images (zusätzlich Betriebssystempakete) | CI-Job „Container-Image“, eingebettet als Attestation | `docker buildx imagetools inspect ghcr.io/fundus-verein/fundus:<tag> --format '{{ json .SBOM }}'` |
| Prüfung auf bekannte Sicherheitslücken | `composer audit`, `npm audit`, Grype auf der Stückliste | CI-Protokoll; ab Schweregrad „hoch“ schlägt die CI fehl. Ausnahme nur für eine einzelne, benannte Warnung ohne verfügbaren Fix, mit Begründung, Entscheider und Ablaufdatum in [schwachstellen-ausnahmen.json](schwachstellen-ausnahmen.json) (`scripts/npm-audit-pruefen.php`); nach Ablauf ist die CI wieder rot. PHP-Pakete: `config.audit.ignore` in `composer.json` und `.github/grype.yaml`. Zurzeit eine: GHSA-84qc-g7hh-cwgg in OpenSpout 4 (nur über Filament dabei, sein Leser wird nicht benutzt), bis Filament OpenSpout 5 zulässt |
| Wöchentliche Prüfung des fertigen Images auf Sicherheitslücken | Grype im Workflow „Image prüfen“; Ausnahmen mit Begründung und Ende in [`.github/grype.yaml`](../../.github/grype.yaml), je Lücke, Paket, Version und Programm. Zurzeit zwei: GO-2026-7051 in rclone 1.76.1, bis ein rclone mit dem Fix im Image steht, und die OpenSpout-Meldung aus der Zeile darüber | Actions → „Image prüfen“ |
| Lizenzprüfung | [`scripts/lizenzen-pruefen.php`](../../scripts/lizenzen-pruefen.php) gegen [`lizenzen-erlaubt.json`](lizenzen-erlaubt.json) | CI-Job „Prüfungen“ |

Bei jedem **Release** wird die Stückliste der Version an das GitHub-Release angehängt (19.1 Regel 2). *(Release-Ablauf folgt.)*

## Lizenzen

Fundus steht unter der **EUPL-1.2**. Erlaubt sind Abhängigkeiten unter freizügigen Lizenzen (MIT, BSD, Apache-2.0, ISC …) und unter Lizenzen aus der Kompatibilitätsliste der EUPL (z. B. LGPL, MPL-2.0). Jede erlaubte Lizenz steht mit kurzer Begründung in [`lizenzen-erlaubt.json`](lizenzen-erlaubt.json). Eine neue Lizenz wird erst nach Prüfung dort eingetragen.

Bekannte Stolpersteine aus der Technikplanung (Projektunterlagen `technik/betrieb-sicherheit.md`, Abschnitt Lizenzen): Ghostscript steht unter der AGPL; Llama- und Gemma-Modelle sind nicht frei im Sinne der OSI. Beides wird nicht ins Image aufgenommen, ohne die Folgen vorher zu prüfen.

## Stand

Abhängigkeiten zur Laufzeit (Auszug, vollständig in der Stückliste): Laravel Framework 13 (MIT), Laravel Tinker (MIT) und deren Unterabhängigkeiten (Symfony u. a., MIT). Entwicklungswerkzeuge: PHPUnit (BSD-3-Clause), PHPStan und Larastan (MIT), Pint (MIT), Vite und Tailwind CSS (MIT).

## Mitgelieferte Schriften

Nicht aus Composer oder npm, darum nicht in der Stückliste: die Hausschrift **Inter 4.1** (E-56) in [`resources/schriften/inter/`](../../resources/schriften/inter/), unter der **SIL Open Font License 1.1** (`OFL.txt` daneben). Die OFL erlaubt Einbetten in PDFs und Weitergabe mit Software, nur nicht den Verkauf der Schrift allein, und ist mit der EUPL-1.2 verträglich. Herkunft (Release-Archiv auf GitHub) und SHA-256 stehen in der `LIESMICH.md` des Ordners. Typst bringt außerdem eingebaut DejaVu Sans Mono mit (freie Bitstream-Vera-Lizenz), die Fundus für Prüfwerte nutzt.
