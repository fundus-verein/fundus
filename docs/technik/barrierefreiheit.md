# Barrierefreiheit (WCAG 2.1 AA)

Fachkonzept 15.4 und 19: Öffentliche Formulare und Mitgliederportal erfüllen WCAG 2.1 Stufe AA (Abnahmekriterium). Die Verwaltungsoberfläche ist mit der Tastatur bedienbar (Tastenkürzel, siehe [architektur.md](architektur.md)).

## Was Fundus dafür tut

| Anforderung (WCAG 2.1) | Umsetzung |
|---|---|
| 1.1.1 Alternativtexte | Vereinslogo mit Alternativtext aus `verein.logo_alt` (sonst Vereinsname) |
| 1.3.1, 4.1.2 Beschriftungen | Jedes Feld steckt in seinem `<label>`; Autovervollständigung (`autocomplete`) für Name, Anschrift, E-Mail |
| 1.4.3 Kontrast | Seiten in Zink-Grautönen mit mindestens 4,5 : 1. Die einstellbare Akzentfarbe (`verein.akzentfarbe`, Mails und Briefe) lehnt Fundus ab, wenn sie auf Weiß unter 4,5 : 1 liegt (Leitplanke `kontrast`, `App\Support\Farbkontrast`) |
| 1.4.10 Umbruch | Seiten kommen bei 320 px Breite (400 % Zoom) ohne Querscrollen aus |
| 2.4.7 Fokus sichtbar | 2 px breiter blauer Ring bei Tastaturbedienung (`resources/css/app.css`) |
| 3.1.1 Sprache | `<html lang="de">` |
| 3.3.1, 4.1.3 Fehler | Nach dem Absenden steht oben eine Fehlerliste mit `role="alert"` (der Screenreader liest sie sofort vor); jedes betroffene Feld trägt `aria-invalid="true"` und verweist mit `aria-describedby` auf die Liste (`resources/views/components/fehlerliste.blade.php`) |
| Datenschutz (15.4) | Nur eigene Ressourcen, die mitgelieferte Hausschrift Inter (E-56), kein CAPTCHA eines Drittdienstes |

## Prüfen

**Automatisch in jedem Testlauf:** `tests/Feature/Barrierefreiheit/OeffentlicheSeitenTest.php` prüft ohne Browser Sprache, Hauptüberschrift, Beschriftung jedes Felds, Alternativtexte und die Fehlerliste mit markierten Feldern. Wer ein Formular um ein Feld ohne Beschriftung erweitert, bekommt einen roten Test.

**Von Hand mit axe-core** (vor einer Abnahme und nach größeren Änderungen an Formularen oder Portal). axe-core prüft im echten Browser auch Kontraste, Rollen und Namen. Alles läuft lokal:

```bash
bash scripts/handbuch/daten-aufsetzen.sh                 # Handbuch-Daten samt Portal-Konto
npm run build
cd public && FUNDUS_DEVCONTAINER=1 php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &
cd ..
```

```bash
npm install --no-save playwright axe-core
BASIS_URL=http://127.0.0.1:8000 node scripts/barrierefreiheit/axe-pruefen.cjs
```

Wichtig: `php -S` aus dem Ordner `public` mit dem Router von Laravel starten. Leitet man alles über `public/index.php`, kommt das CSS als HTML an, und die Kontrastprüfung läuft ohne Farben ins Leere.

Das Skript prüft 23 Seiten (öffentliche Formulare, Pflichtseiten, Portal-Anmeldung und alle Portalseiten angemeldet), schickt drei Formulare leer ab und misst den Umbruch bei 320 px. Es endet mit Code 1, wenn es etwas findet.

## Prüfprotokoll

| Datum | Stand | Ergebnis |
|---|---|---|
| 27.11.2026 | Zweig der Lückenliste vom 27.11. | axe-core 4.10, Regeln WCAG 2.0/2.1 A und AA: 23 Seiten ohne Verstoß, auch im Fehlerzustand. Umbruch bei 320 px auf allen öffentlichen Seiten ohne Querscrollen. Behoben: Felder im Fehlerzustand waren nicht als ungültig markiert (nur die Liste oben); Tastaturfokus war nur die dünne Browser-Linie; die Akzentfarbe ließ sich beliebig hell einstellen. |

Nicht automatisch prüfbar und bei der Abnahme von Hand anzusehen: Bedienung nur mit der Tastatur in sinnvoller Reihenfolge, Vorlesen mit einem Screenreader (NVDA oder VoiceOver), Zoom auf 200 % im Browser, verständliche Texte.
