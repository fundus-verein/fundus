<?php

declare(strict_types=1);

/*
 * =============================================================================
 * Fundus: Fachkonzept in docs/fachkonzept/ pflegen
 * =============================================================================
 *
 * Das Fachkonzept liegt je Kapitel in docs/fachkonzept/kapitel/, damit man nur das nötige Kapitel liest.
 * Zwei Dateien entstehen daraus und werden nie von Hand bearbeitet:
 *
 *   README.md       Inhaltsverzeichnis mit allen Unterkapiteln
 *   KURZFASSUNG.md  die Blöcke „> **Kurzfassung** …“, mit denen jedes Kapitel beginnt
 *
 * Aufruf:
 *   php scripts/fachkonzept.php index            # beide Dateien neu schreiben (nach jeder Änderung)
 *   php scripts/fachkonzept.php kurz [7 8 05d]   # Kurzfassungen ausgeben, alle oder nur einzelne Kapitel
 *
 * Das PDF setzt scripts/pdf/doku-pdf.sh.
 */

const ORDNER = __DIR__.'/../docs/fachkonzept';

/** @return array<string, string> Dateiname => Inhalt, in Lesereihenfolge */
function kapitel(): array
{
    $dateien = glob(ORDNER.'/kapitel/*.md') ?: [];
    sort($dateien);
    $kapitel = [];
    foreach ($dateien as $datei) {
        $kapitel[basename($datei)] = (string) file_get_contents($datei);
    }

    return $kapitel;
}

/** Eine Zeile „| **Name** | Wert |“ aus der Tabelle in 00a-kopf.md */
function kopfwert(string $name): string
{
    $kopf = kapitel()['00a-kopf.md'] ?? '';
    if (preg_match('/\*\*'.$name.'\*\* \| ([^|\n]+)/u', $kopf, $treffer) !== 1) {
        fwrite(STDERR, "„{$name}“ fehlt in kapitel/00a-kopf.md\n");
        exit(1);
    }

    return trim($treffer[1]);
}

/** Erste Überschrift eines Kapitels */
function titel(string $name, string $text): string
{
    return preg_match('/^#{2,3} (.+)$/mu', $text, $treffer) === 1 ? $treffer[1] : $name;
}

/** @return list<string> Zeilen des Kurzfassungsblocks ohne das führende „> “; leer, wenn keiner da ist */
function kurzfassung(string $text): array
{
    $block = [];
    foreach (explode("\n", $text) as $zeile) {
        if ($block === [] && ! str_starts_with($zeile, '> **Kurzfassung')) {
            continue;
        }
        if (! str_starts_with($zeile, '>')) {
            break;
        }
        $block[] = trim(substr($zeile, 1));
    }

    return $block;
}

function kilobyte(string $text): string
{
    return (string) max(1, (int) round(strlen($text) / 1024));
}

function inhaltsverzeichnis(): string
{
    $version = kopfwert('Version');
    $stand = kopfwert('Stand');
    $zeilen = [];
    foreach (kapitel() as $name => $text) {
        $inhalt = match (true) {
            str_starts_with($name, '00a') => 'Titel, Version, Stand, Status',
            str_starts_with($name, '00c') => 'Inhaltsübersicht der Kapitel',
            default => null,
        };
        if ($inhalt === null) {
            preg_match_all('/^## (.+)$/mu', $text, $haupt);
            preg_match_all('/^### (\d+\.\d+.*)$/mu', $text, $unter);
            $inhalt = implode('; ', [...array_map(fn (string $t): string => "**{$t}**", $haupt[1]), ...$unter[1]]);
        }
        $zeilen[] = "| [`{$name}`](kapitel/{$name}) | ".kilobyte($text).' | '.str_replace('|', '/', $inhalt).' |';
    }
    $tabelle = implode("\n", $zeilen);

    return <<<MD
        # Fachkonzept Fundus: Inhaltsverzeichnis

        Version **{$version}**, Stand {$stand}. Diese Datei wird erzeugt (`php scripts/fachkonzept.php index`), nicht von Hand bearbeiten.

        ## So arbeitest du damit

        - **Erst die Kurzfassung.** [`KURZFASSUNG.md`](KURZFASSUNG.md) fasst jedes Kapitel in wenigen Zeilen zusammen. Derselbe Block steht oben in jeder Kapiteldatei.
        - **Dann nur lesen, was du brauchst.** Unten steht je Datei, welche Unterkapitel sie enthält. Verweise im Code („Fachkonzept 6.2“) findest du so direkt. Verbindlich ist der Kapiteltext, nicht die Kurzfassung.
        - **Ändern:** im selben Pull Request wie der Code.
          1. Kapiteldatei bearbeiten: den alten Satz ersetzen, keinen „Nachtrag“ anhängen. Nicht Gebautes heißt „**Nicht gebaut (Stand …)**“.
          2. Stimmt dadurch eine Aussage der **Kurzfassung** oben im Kapitel nicht mehr, sie mit anpassen (höchstens 10 Zeilen, keine neuen Inhalte).
          3. In `kapitel/00a-kopf.md` Version und Stand hochzählen und oben in [`aenderungshistorie.md`](aenderungshistorie.md) einen Absatz „Änderungen gegenüber v…“ ergänzen.
          4. `php scripts/fachkonzept.php index` aufrufen.
        - **Als PDF:** `bash scripts/pdf/doku-pdf.sh fachkonzept` ([Anleitung](../technik/doku-als-pdf.md)).
        - **Technik:** steht nicht hier, sondern in [`docs/technik/`](../technik/).

        ## Kapitel

        | Datei | KB | Inhalt |
        |---|---:|---|
        {$tabelle}

        ## Dazu

        | Datei | Inhalt |
        |---|---|
        | [`aenderungshistorie.md`](aenderungshistorie.md) | Was sich von Fassung zu Fassung geändert hat (v0.4 bis heute) |
        | [`nachtraege-bis-v1.54.md`](nachtraege-bis-v1.54.md) | Früherer Wortlaut der mit v1.55 aufgelösten Nachträge |
        | [`abgleich-vereinssoftware.md`](abgleich-vereinssoftware.md) | Abgleich mit gängiger Vereinssoftware (16.11.2026) |
        | [`inspiration-fuvwin.md`](inspiration-fuvwin.md) | Auswertung der Altsoftware FIRMA&VEREIN (18.11.2026) |

        MD;
}

function kurzfassungen(): string
{
    $text = '# Fachkonzept Fundus: Kurzfassung aller Kapitel'."\n\n"
        .'Version **'.kopfwert('Version').'**. Diese Datei wird erzeugt (`php scripts/fachkonzept.php index`), nicht von Hand '
        .'bearbeiten. Quelle ist der Block „Kurzfassung“ oben in jeder Kapiteldatei.'."\n\n"
        .'Zum Einlesen gedacht. **Verbindlich ist nur der Kapiteltext.** Wer etwas baut oder ändert, liest das betroffene '
        .'Kapitel (Unterkapitel siehe [README.md](README.md)).'."\n";
    foreach (kapitel() as $name => $inhalt) {
        if (str_starts_with($name, '00')) {
            continue;
        }
        $block = kurzfassung($inhalt);
        if ($block === []) {
            fwrite(STDERR, "Hinweis: {$name} hat keine Kurzfassung.\n");

            continue;
        }
        // Kapitel 5 ist auf vier Dateien verteilt; deren Block nennt seinen Teil („Kurzfassung 5.4 …“)
        $titel = preg_match('/Kurzfassung ([^*]+)\*\*/u', $block[0], $treffer) === 1
            ? $treffer[1].' (Teil von Kapitel 5)' : titel($name, $inhalt);
        $text .= "\n## {$titel}\n[`kapitel/{$name}`](kapitel/{$name}), ".kilobyte($inhalt)." KB\n\n"
            .implode("\n", array_slice($block, 1))."\n";
    }

    return $text;
}

$befehl = $argv[1] ?? '';
if ($befehl === 'index') {
    foreach (['README.md' => inhaltsverzeichnis(), 'KURZFASSUNG.md' => kurzfassungen()] as $datei => $text) {
        file_put_contents(ORDNER.'/'.$datei, $text);
        echo "docs/fachkonzept/{$datei} geschrieben\n";
    }
} elseif ($befehl === 'kurz') {
    $gesucht = array_map(fn (string $n): string => ctype_digit($n) ? str_pad($n, 2, '0', STR_PAD_LEFT) : $n, array_slice($argv, 2));
    foreach (kapitel() as $name => $text) {
        $passt = $gesucht === [] || array_filter($gesucht, fn (string $n): bool => str_starts_with($name, $n)) !== [];
        $block = kurzfassung($text);
        if ($passt && $block !== []) {
            echo '## '.titel($name, $text)." ({$name})\n".implode("\n", array_slice($block, 1))."\n\n";
        }
    }
} else {
    fwrite(STDERR, "Aufruf: php scripts/fachkonzept.php index | kurz [Kapitel …]\n");
    exit(1);
}
