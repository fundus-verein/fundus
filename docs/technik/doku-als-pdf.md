# Fachkonzept und Handbuch als PDF

Quelle bleibt das Markdown in `docs/fachkonzept/` und `docs/handbuch/`. Die PDFs entstehen daraus und liegen nicht im Repository.

```bash
bash scripts/pdf/doku-pdf.sh                # beide, nach build/pdf/
bash scripts/pdf/doku-pdf.sh fachkonzept    # nur das Fachkonzept
bash scripts/pdf/doku-pdf.sh handbuch       # nur das Handbuch
```

Mit `DOKU_ZIEL=/anderer/ordner` davor landen sie woanders. Ein Lauf dauert unter einer Minute.

## Was man braucht

- **pandoc** ab 3.1. Auf Debian: `sudo apt install pandoc` (Debian 13 liefert 3.1).
- **typst** 0.15, dasselbe Satzprogramm wie für die Briefe (E-14). In der Cloud-Umgebung ist es schon da, sonst installiert es `scripts/cloud-umgebung.sh`.

## Wie es funktioniert

1. `scripts/pdf/doku-pdf.sh` übersetzt jedes Kapitel mit pandoc nach Typst und hängt es an ein gemeinsames Dokument.
2. `scripts/pdf/filter.lua` passt dabei an, was im PDF sonst nicht ginge: Links zwischen Kapiteln werden Sprünge im PDF, `<img>` wird ein Bild, Tabellen bekommen passende Spaltenbreiten, das Mermaid-Diagramm in Fachkonzept 5.5 wird eine Tabelle, die Navigation „← Startseite · Weiter →“ entfällt.
3. `scripts/pdf/vorlage.typ` ist das Aussehen: Titelseite, Verzeichnis, Kopf- und Fußzeile, Hausschrift Inter (E-56).

Neue Kapitel kommen von selbst dazu: beim Fachkonzept alle Dateien in `kapitel/`, beim Handbuch alle aus dem Inhaltsverzeichnis in `docs/handbuch/README.md`. Die Änderungshistorie des Fachkonzepts ist bewusst nicht im PDF.

**Bricht der Lauf ab,** ist meist die Quelle schuld, und die Meldung nennt die Stelle: ein Link auf eine Überschrift, die es nicht mehr gibt, oder eine fehlende Leerzeile nach einem Bild (der Text darunter wäre auch in Fundus nicht richtig zu sehen).

Die CI erzeugt die PDFs noch nicht.
