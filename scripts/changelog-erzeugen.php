<?php

declare(strict_types=1);

/*
 * =============================================================================
 * Fundus: CHANGELOG.md vollständig aus der Git-Historie erzeugen
 * =============================================================================
 *
 * Warum: Bis 2.12.2026 sammelte scripts/changelog-sammeln.php die Einträge aus
 * changelog.d/ nur „vor einem Release“ ein. Weil es noch kein Release gab, lief es
 * nie, und CHANGELOG.md blieb ab dem 24.11. stehen, obwohl täglich gemergt wurde.
 * Außerdem stand bei keinem Eintrag, wann und mit welchem Commit er kam.
 *
 * Jetzt ist die Git-Historie von main die einzige Quelle. Dieses Skript geht jeden
 * Commit auf main durch (nur die Merges, nicht die Zwischenstände der Zweige) und
 * schreibt je Tag einen Abschnitt, darin je Pull Request Nummer, Titel und
 * Merge-Hash, darunter die Punkte aus den changelog.d-Dateien, die dieser PR
 * angelegt hat. PRs aus der Zeit vor changelog.d (bis #32) bringen ihre Punkte als
 * Zeilen mit, die sie damals direkt in CHANGELOG.md geschrieben haben. Fehlen beide,
 * steht nur der Titel da.
 *
 * Die Dateien in changelog.d/ bleiben darum dauerhaft liegen. Ein Eintrag, der auf
 * dem aktuellen Zweig liegt, aber noch nicht auf main, erscheint oben unter
 * „Noch nicht auf main“.
 *
 * Das öffentliche Repository beginnt mit einem einzigen Startcommit. Er bekommt keinen Eintrag;
 * was davor geschah, steht fest in changelog.d/archiv/ und wird unten angehängt.
 *
 * Braucht die volle Historie (kein flacher Klon): git fetch --unshallow.
 *
 * Aufruf:
 *   php scripts/changelog-erzeugen.php             # CHANGELOG.md neu schreiben
 *   php scripts/changelog-erzeugen.php --pruefen   # nur prüfen, ob sie aktuell ist (Exit 1, wenn nicht)
 *   php scripts/changelog-erzeugen.php --bis=REF   # Stand von main (Vorgabe: origin/main, sonst main)
 */

const ABSCHNITTE = ['Neu', 'Geändert', 'Behoben', 'Entfernt', 'Sicherheit'];
const REPOSITORY = 'https://github.com/fundus-verein/fundus';
const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

$wurzel = dirname(__DIR__);
$pruefen = in_array('--pruefen', $argv, true);
$bis = null;
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--bis=')) {
        $bis = substr($argument, 6);
    }
}

/** Führt git im Repository aus und gibt die Ausgabe zurück (bricht bei Fehler ab). */
function git(string $wurzel, string ...$argumente): string
{
    $befehl = 'git -C '.escapeshellarg($wurzel);
    foreach ($argumente as $argument) {
        $befehl .= ' '.escapeshellarg($argument);
    }
    exec($befehl.' 2>/dev/null', $zeilen, $status);
    if ($status !== 0) {
        fwrite(STDERR, "git-Aufruf gescheitert: {$befehl}\n");
        exit(2);
    }

    return implode("\n", $zeilen);
}

/** Ob git den Verweis kennt. */
function gibtEs(string $wurzel, string $ref): bool
{
    exec('git -C '.escapeshellarg($wurzel).' rev-parse --verify --quiet '.escapeshellarg($ref.'^{commit}').' 2>/dev/null', $aus, $status);

    return $status === 0;
}

/**
 * Liest einen changelog.d-Eintrag: "### Abschnitt" und darunter Punkte "- …"
 * (Folgezeilen eingerückt). Ergebnis: Liste von [Abschnitt, Text].
 *
 * @return list<array{0: string, 1: string}>
 */
function punkteLesen(string $text): array
{
    $punkte = [];
    $abschnitt = 'Geändert';
    $text = (string) preg_replace('/<!--.*?-->/s', '', $text); // Kommentare (z. B. Nachtrags-Kennung) gehören nicht dazu
    foreach (preg_split('/\r?\n/', $text) ?: [] as $zeile) {
        if (preg_match('/^#{2,4}\s+(.+?)\s*$/', $zeile, $m) === 1) {
            $abschnitt = abschnitt($m[1]);
        } elseif (preg_match('/^\s{0,1}[-*]\s+(.*)$/', $zeile, $m) === 1) {
            $punkte[] = [$abschnitt, $m[1]];
        } elseif (trim($zeile) !== '' && $punkte !== []) {
            // Fortsetzungszeile gehört zum vorigen Punkt, Einrückung vereinheitlichen
            $punkte[array_key_last($punkte)][1] .= "\n  ".trim($zeile);
        }
    }

    return $punkte;
}

/** Einheitliche Abschnittsnamen (einzelne Einträge schrieben „Hinzugefügt“ statt „Neu“). */
function abschnitt(string $name): string
{
    return ['Hinzugefügt' => 'Neu', 'Behoben ' => 'Behoben'][$name] ?? $name;
}

/** Dependabot-Titel auf Deutsch: „Bump x from 1 to 2 in the php group“. */
function titelEindeutschen(string $titel): string
{
    if (preg_match('/^Bump (\S+) from (\S+) to (\S+)(?: in (\S+))?(?: in the (\S+) group)?$/', $titel, $m) === 1) {
        return "Abhängigkeit aktualisiert: {$m[1]} {$m[2]} → {$m[3]}";
    }
    if (preg_match('/^Bump the (\S+) group(?: across \d+ director(?:y|ies))? with (\d+) updates?/', $titel, $m) === 1) {
        return "Abhängigkeiten aktualisiert: {$m[2]} Pakete der Gruppe {$m[1]}";
    }
    if ($titel === 'Add settings.json for permissions configuration') {
        return 'Einstellungen für Claude Code (erlaubte Befehle) angelegt';
    }

    return $titel;
}

if ($bis === null) {
    $bis = gibtEs($wurzel, 'origin/main') ? 'origin/main' : 'main';
}
if (trim(git($wurzel, 'rev-parse', '--is-shallow-repository')) === 'true') {
    fwrite(STDERR, "Flacher Klon: Erst „git fetch --unshallow“, sonst fehlt der Anfang der Historie.\n");
    exit(2);
}

// --- 1. Commits auf main, älteste zuerst -------------------------------------------------
// Format je Commit: Hash, Datum (Ortszeit Berlin), Betreff, Text; getrennt durch Steuerzeichen.
putenv('TZ=Europe/Berlin');
$roh = git($wurzel, 'log', '--first-parent', '--reverse', '--date=format-local:%Y-%m-%d', '--format=%H%x1f%cd%x1f%s%x1f%b%x1e', $bis);
$tags = [];
foreach (array_filter(explode("\n", git($wurzel, 'tag', '--list', 'v*', '--format=%(objectname) %(*objectname) %(refname:short)'))) as $zeile) {
    $teile = explode(' ', $zeile);
    $tags[$teile[1] !== '' ? $teile[1] : $teile[0]][] = $teile[2];
}

// Nachträge: Eine changelog.d-Datei, die mit „<!-- pr: N -->“ beginnt, gehört zu PR N,
// egal mit welchem Commit sie kam. So lassen sich Einträge alter PRs nachtragen oder
// berichtigen; sie ersetzen dann die Zeilen, die der PR damals direkt in CHANGELOG.md schrieb.
/** @var array<int, list<array{0: string, 1: string}>> $nachtraege */
$nachtraege = [];
$verbucht = []; // changelog.d-Dateien, die einem Commit oder PR auf main zugeordnet sind
foreach (glob($wurzel.'/changelog.d/*.md') ?: [] as $pfad) {
    $inhalt = (string) file_get_contents($pfad);
    if (preg_match('/^<!--\s*pr:\s*(\d+)\s*-->/', $inhalt, $m) === 1) {
        $nachtraege[(int) $m[1]] = array_merge($nachtraege[(int) $m[1]] ?? [], punkteLesen($inhalt));
        $verbucht['changelog.d/'.basename($pfad)] = true;
    }
}

/**
 * Nummer, Titel und Punkte eines Commits auf main gegenüber seinem Vorgänger.
 *
 * @param  array<string, bool>  $verbucht
 * @param  array<int, list<array{0: string, 1: string}>>  $nachtraege
 * @return array{nummer: ?int, titel: string, punkte: list<array{0: string, 1: string}>}
 */
function eintragLesen(string $wurzel, string $bis, string $hash, ?string $vorher, array &$verbucht, array $nachtraege): array
{
    $betreff = git($wurzel, 'log', '-1', '--format=%s', $hash);
    $text = trim(git($wurzel, 'log', '-1', '--format=%b', $hash));

    // PR-Nummer und Titel: Merge-Commit („Merge pull request #N …“, Titel in der ersten
    // Textzeile) oder Squash-Commit („Titel (#N)“).
    $nummer = null;
    $titel = $betreff;
    if (preg_match('/^Merge pull request #(\d+)/', $betreff, $m) === 1) {
        $nummer = (int) $m[1];
        $titel = trim(strtok($text, "\n") ?: $betreff);
    } elseif (preg_match('/^(.*) \(#(\d+)\)$/', $betreff, $m) === 1) {
        $nummer = (int) $m[2];
        $titel = $m[1];
    }

    $punkte = [];
    if ($vorher !== null) {
        // a) changelog.d-Dateien, die dieser Commit angelegt hat. Text aus dem Stand von
        //    main, damit spätere Berichtigungen gelten.
        $dateien = array_filter(explode("\n", git($wurzel, 'diff', '--name-only', '--diff-filter=A', $vorher, $hash, '--', 'changelog.d/')));
        sort($dateien);
        foreach ($dateien as $datei) {
            if (basename($datei) === 'README.md' || isset($verbucht[$datei])) {
                continue;
            }
            $verbucht[$datei] = true;
            $inhalt = gibtEsDatei($wurzel, $bis, $datei)
                ? git($wurzel, 'show', $bis.':'.$datei)
                : git($wurzel, 'show', $hash.':'.$datei);
            array_push($punkte, ...punkteLesen($inhalt));
        }

        // b) Zeilen, die dieser Commit direkt in CHANGELOG.md eingefügt hat (PRs bis #32),
        //    außer es gibt einen Nachtrag für den PR.
        if ($nummer === null || ! isset($nachtraege[$nummer])) {
            array_push($punkte, ...changelogZeilen($wurzel, $vorher, $hash));
        }
    }
    if ($nummer !== null && isset($nachtraege[$nummer])) {
        array_push($punkte, ...$nachtraege[$nummer]);
    }

    return ['nummer' => $nummer, 'titel' => titelEindeutschen($titel), 'punkte' => $punkte];
}

/** @var array<string, list<array{nummer: ?int, titel: string, hash: string, punkte: list<array{0: string, 1: string}>, tags: list<string>}>> $tage */
$tage = [];

foreach (array_filter(array_map('trim', explode("\x1e", $roh))) as $zeile) {
    [$hash, $datum] = explode("\x1f", $zeile);
    // Die Commits der CI, die nur diese Datei neu schreiben, sind kein eigener Eintrag
    if (str_starts_with(explode("\x1f", $zeile)[2] ?? '', 'Änderungshistorie neu erzeugt')) {
        continue;
    }
    $eltern = array_values(array_filter(explode(' ', git($wurzel, 'log', '-1', '--format=%P', $hash))));

    // Der Startcommit hat keinen Vorgänger und keinen Eintrag; davor gilt das Archiv
    if ($eltern === []) {
        continue;
    }

    // Gestapelte PRs: Kam ein PR-Zweig mit weiteren gemergten PRs auf main (z. B. #20 mit
    // #7, #8, #16, #18, #19), bekommt jeder davon einen eigenen Eintrag. Der äußere PR
    // behält nur, was keiner der inneren mitbrachte.
    $innere = [];
    if (count($eltern) > 1) {
        $zweig = array_filter(explode("\n", git($wurzel, 'log', '--first-parent', '--reverse', '--format=%H%x1f%s', $eltern[1], '^'.$eltern[0])));
        foreach ($zweig as $z) {
            [$innerHash, $innerBetreff] = explode("\x1f", $z, 2);
            if (preg_match('/^Merge pull request #\d+|\(#\d+\)$/', $innerBetreff) === 1) {
                $innerVorher = trim(git($wurzel, 'log', '-1', '--format=%P', $innerHash));
                $innere[] = ['hash' => $innerHash] + eintragLesen($wurzel, $bis, $innerHash, explode(' ', $innerVorher)[0], $verbucht, $nachtraege);
            }
        }
    }

    $e = eintragLesen($wurzel, $bis, $hash, $eltern[0] ?? null, $verbucht, $nachtraege);
    $schonDa = [];
    foreach ($innere as $i) {
        foreach ($i['punkte'] as $p) {
            $schonDa[$p[1]] = true;
        }
    }
    $e['punkte'] = array_values(array_filter($e['punkte'], fn (array $p): bool => ! isset($schonDa[$p[1]])));

    // Innere zuerst, damit sie in der Ausgabe (neueste oben) unter dem äußeren PR stehen
    foreach ($innere as $i) {
        $i['titel'] .= $e['nummer'] !== null ? ' (mit #'.$e['nummer'].' auf main)' : '';
        $tage[$datum][] = $i + ['tags' => []];
    }
    $tage[$datum][] = $e + ['hash' => $hash, 'tags' => $tags[$hash] ?? []];
}

/** Ob die Datei im Stand $ref existiert. */
function gibtEsDatei(string $wurzel, string $ref, string $datei): bool
{
    exec('git -C '.escapeshellarg($wurzel).' cat-file -e '.escapeshellarg($ref.':'.$datei).' 2>/dev/null', $aus, $status);

    return $status === 0;
}

/**
 * Punkte, die ein Commit in CHANGELOG.md hinzugefügt hat, mit dem Abschnitt, unter
 * dem sie im neuen Stand stehen. Umformulierungen bestehender Zeilen zählen nicht.
 *
 * @return list<array{0: string, 1: string}>
 */
function changelogZeilen(string $wurzel, string $vorher, string $hash): array
{
    $diff = git($wurzel, 'diff', '-U0', $vorher, $hash, '--', 'CHANGELOG.md');
    if ($diff === '') {
        return [];
    }
    $alt = gibtEsDatei($wurzel, $vorher, 'CHANGELOG.md') ? git($wurzel, 'show', $vorher.':CHANGELOG.md') : '';
    $altePunkte = array_flip(array_map('trim', explode("\n", $alt)));
    $neuText = git($wurzel, 'show', $hash.':CHANGELOG.md');
    // Ab #359 ist CHANGELOG.md selbst erzeugt; ihre Zeilen sind Abbild, keine Quelle
    if (str_contains($neuText, 'scripts/changelog-erzeugen.php')) {
        return [];
    }
    $neu = explode("\n", $neuText);

    $punkte = [];
    foreach (explode("\n", $diff) as $zeile) {
        if (preg_match('/^@@ -\S+ \+(\d+)(?:,(\d+))? @@/', $zeile, $m) !== 1) {
            continue;
        }
        $start = (int) $m[1];
        $anzahl = isset($m[2]) ? (int) $m[2] : 1;
        for ($i = $start; $i < $start + $anzahl; $i++) {
            $text = $neu[$i - 1] ?? '';
            if (! str_starts_with($text, '- ') || isset($altePunkte[trim($text)])) {
                continue;
            }
            // Umformulierung statt neuer Punkt: gleicher Anfang wie eine entfernte Zeile
            if (umformuliert($text, $alt)) {
                continue;
            }
            $abschnitt = 'Geändert';
            for ($j = $i - 1; $j >= 1; $j--) {
                if (preg_match('/^###\s+(.+?)\s*$/', $neu[$j - 1], $k) === 1) {
                    $abschnitt = abschnitt($k[1]);
                    break;
                }
            }
            $punkte[] = [$abschnitt, substr($text, 2)];
        }
    }

    return $punkte;
}

/** Eine neue Zeile gilt als Umformulierung, wenn es im alten Stand eine Zeile mit denselben ersten 40 Zeichen gab. */
function umformuliert(string $text, string $alt): bool
{
    $anfang = mb_substr($text, 0, 40);

    return mb_strlen($text) > 40 && str_contains($alt, "\n".$anfang);
}

// --- 2. Einträge, die noch nicht auf main sind (aktueller Arbeitsstand) ------------------
$offen = [];
foreach (glob($wurzel.'/changelog.d/*.md') ?: [] as $pfad) {
    $datei = 'changelog.d/'.basename($pfad);
    if (basename($pfad) !== 'README.md' && ! isset($verbucht[$datei])) {
        array_push($offen, ...punkteLesen((string) file_get_contents($pfad)));
    }
}

// --- 3. Schreiben ------------------------------------------------------------------------
/** @param list<array{0: string, 1: string}> $punkte */
function punkteSchreiben(array $punkte): string
{
    // Reihenfolge im PR: Neu, Geändert, Behoben, Entfernt, Sicherheit, dann Sonstiges
    usort($punkte, function (array $a, array $b): int {
        $ra = array_search($a[0], ABSCHNITTE, true);
        $rb = array_search($b[0], ABSCHNITTE, true);

        return ($ra === false ? 99 : $ra) <=> ($rb === false ? 99 : $rb);
    });
    $aus = '';
    foreach ($punkte as [$abschnitt, $text]) {
        $aus .= "- {$abschnitt}: {$text}\n";
    }

    return $aus;
}

$aus = <<<'MD'
# Änderungshistorie

Alle Änderungen an Fundus, neueste oben, je Tag und je Pull Request mit dem Merge-Commit auf `main`. Die Datei wird mit `php scripts/changelog-erzeugen.php` aus der Git-Historie erzeugt; bitte nicht von Hand bearbeiten. Neue Einträge kommen als eigene Datei nach [changelog.d/](changelog.d/README.md).

Jede Version bekommt beim Release ein **„in Betrieb ab“-Datum** und den Namen der Person, die die Dokumentation geprüft hat (Fachkonzept 19.1 Regeln 2 und 3). Versionen erscheinen hier, sobald ein Tag `v…` gesetzt ist.

MD;

if ($offen !== []) {
    $aus .= "\n## Noch nicht auf main\n\n".punkteSchreiben($offen);
}

krsort($tage);
foreach ($tage as $datum => $eintraege) {
    [$jahr, $monat, $tag] = array_map('intval', explode('-', $datum));
    $aus .= "\n## ".$tag.'. '.MONATE[$monat].' '.$jahr."\n";
    foreach (array_reverse($eintraege) as $e) {
        $kurz = substr($e['hash'], 0, 8);
        $commit = '[`'.$kurz.'`]('.REPOSITORY.'/commit/'.$e['hash'].')';
        $kopf = $e['nummer'] !== null
            ? '[#'.$e['nummer'].']('.REPOSITORY.'/pull/'.$e['nummer'].') '.$e['titel']
            : $e['titel'];
        $aus .= "\n### {$kopf}\n\n";
        foreach ($e['tags'] as $tag) {
            $aus .= "**Version {$tag}**\n\n";
        }
        $aus .= "Commit {$commit}\n";
        if ($e['punkte'] !== []) {
            $aus .= "\n".punkteSchreiben($e['punkte']);
        }
    }
}

// Eingefrorener Stand aus der Zeit vor dem öffentlichen Repository, neuestes Archiv zuerst
$archive = glob($wurzel.'/changelog.d/archiv/*.md') ?: [];
rsort($archive);
foreach ($archive as $pfad) {
    $aus .= "\n".trim((string) file_get_contents($pfad))."\n";
}

$ziel = $wurzel.'/CHANGELOG.md';
if ($pruefen) {
    if ((string) @file_get_contents($ziel) !== $aus) {
        fwrite(STDERR, "CHANGELOG.md ist nicht aktuell: php scripts/changelog-erzeugen.php\n");
        exit(1);
    }
    echo "CHANGELOG.md ist aktuell.\n";
    exit(0);
}
file_put_contents($ziel, $aus);
$anzahl = array_sum(array_map('count', $tage));
echo "CHANGELOG.md geschrieben: {$anzahl} Einträge an ".count($tage).' Tagen, '.count($offen)." Punkte noch nicht auf main.\n";
