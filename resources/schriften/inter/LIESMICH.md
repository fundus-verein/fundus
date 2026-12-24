# Inter, die Hausschrift von Fundus

Eine Schrift für alles (13.12.2026): Briefe, Rechnungen, Zuwendungsbestätigungen, Berichte und Listen als PDF
(Typst), Diagramme, Portal und Druckansichten. Die Verwaltung (Filament) nutzt Inter ohnehin.

- **Herkunft:** Inter 4.1 von Rasmus Andersson, Release-Archiv `Inter-4.1.zip` von
  https://github.com/rsms/inter/releases/tag/v4.1 (SHA-256 des Archivs
  `9883fdd4a49d4fb66bd8177ba6625ef9a64aa45899767dde3d36aa425756b11e`).
- **Lizenz:** SIL Open Font License 1.1 ([OFL.txt](OFL.txt)). Einbetten in PDFs und Mitliefern mit der Software sind
  erlaubt; die Schrift darf nur nicht allein verkauft werden. Verträglich mit der EUPL-1.2 von Fundus.
- **`Inter-*.ttf`** (aus `extras/ttf/`): statische Schnitte für Typst (`--font-path`, `App\Kommunikation\Typst`).
  Regular, Italic, SemiBold und Bold, jeweils mit Kursiv. Statisch statt variabel, weil Typst bei variablen Schriften nur
  den Grundschnitt sicher setzt.
- **`InterVariable*.woff2`** (aus `web/`): für das Portal und die Formulare (`resources/css/app.css`), von Vite
  ins Build gelegt und von Fundus selbst ausgeliefert, nie von einem fremden Server.

Ein Update der Schrift: Archiv laden, Prüfsumme hier eintragen, Dateien ersetzen, alle Typst-Vorlagen neu setzen und
ansehen (`php scripts/handbuch/brief-qr-code.php`).
