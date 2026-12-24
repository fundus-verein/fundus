<?php

declare(strict_types=1);

/*
 * =============================================================================
 * Fundus: ER-Diagramme der Datenbank aus dem echten Schema
 * =============================================================================
 *
 * Erzeugt docs/technik/datenmodell-diagramme.md mit einer Gesamtübersicht, welche Abschnitte
 * von docs/technik/datenmodell.md aufeinander verweisen, und je Abschnitt eine eigene Seite
 * unter docs/technik/datenmodell-diagramme/ mit dem Mermaid-ER-Diagramm seiner Tabellen.
 *
 * Warum mehrere Seiten: GitHub zeichnet in einer Markdown-Datei nur eine begrenzte Zahl von
 * Mermaid-Diagrammen; bei rund 50 Diagrammen in einer Datei blieben die hinteren als Quelltext
 * stehen (19.11.2026). Eine Seite je Abschnitt hält jede Datei klein.
 *
 * Warum aus dem Schema und nicht von Hand: Ein gezeichnetes Diagramm veraltet mit der
 * nächsten Migration. Dieses Skript liest Tabellen, Spalten, Schlüssel und Fremdschlüssel
 * aus dem PostgreSQL-Katalog (Schema "fundus"), so wie die Migrationen sie angelegt
 * haben. Die CI führt es im Job „Tests“ nach den Migrationen mit --pruefen aus.
 *
 * Welche Tabelle zu welchem Abschnitt gehört, steht in datenmodell.md: Eine Tabelle
 * gehört zu dem Abschnitt (Überschrift ## oder ###), in dem sie in einer
 * Unterüberschrift (####) steht; sonst zu dem, der die Migration nennt, die sie anlegt;
 * sonst zu dem, der sie am häufigsten in `…` nennt.
 * Eine Tabelle, die datenmodell.md gar nicht nennt, landet unter „Ohne Abschnitt“:
 * Das ist ein Hinweis, dass ihre Beschreibung fehlt.
 *
 * Aufruf (Verbindung über die üblichen PG*-Umgebungsvariablen, z. B. PGHOST, PGPORT,
 * PGUSER, PGPASSWORD, PGDATABASE; die Datenbank muss frisch migriert sein):
 *   php scripts/er-diagramme.php            Datei neu schreiben
 *   php scripts/er-diagramme.php --pruefen  nur prüfen; Exit-Code 1, wenn sie veraltet ist
 */

const ZIEL = 'docs/technik/datenmodell-diagramme.md';
const ZIEL_ORDNER = 'docs/technik/datenmodell-diagramme';
const QUELLE = 'docs/technik/datenmodell.md';
const SCHEMA = 'fundus';

/** Abschnitte von datenmodell.md, die keine Tabellengruppe sind */
const KEINE_GRUPPE = ['Grundsätze', 'Tabellen', 'Indizes', 'Datenbankfunktionen und Trigger'];

$umgebung = fn (string $name, string $vorgabe): string => (string) (getenv($name) ?: $vorgabe);
$pdo = new PDO(
    sprintf('pgsql:host=%s;port=%s;dbname=%s', $umgebung('PGHOST', '127.0.0.1'), $umgebung('PGPORT', '5432'), $umgebung('PGDATABASE', 'fundus')),
    $umgebung('PGUSER', 'postgres'),
    $umgebung('PGPASSWORD', ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
);

// --- Schema lesen -------------------------------------------------------------------

/** @var list<array{tabelle: string, spalte: string, typ: string, pflicht: bool}> $spalten */
$spalten = $pdo->query(<<<'SQL'
    SELECT c.relname AS tabelle, a.attname AS spalte,
           format_type(a.atttypid, a.atttypmod) AS typ, a.attnotnull AS pflicht
    FROM pg_attribute a
    JOIN pg_class c ON c.oid = a.attrelid
    JOIN pg_namespace n ON n.oid = c.relnamespace
    WHERE n.nspname = 'fundus' AND c.relkind IN ('r', 'p') AND a.attnum > 0 AND NOT a.attisdropped
    ORDER BY c.relname, a.attnum
    SQL)->fetchAll();

/**
 * Schlüssel: Primärschlüssel (p), eindeutig (u) und Fremdschlüssel (f), mit den Spalten
 * in ihrer Reihenfolge.
 *
 * @var list<array{name: string, art: string, tabelle: string, spalten: string, ziel: ?string, zielspalten: ?string}> $schluessel
 */
$schluessel = $pdo->query(<<<'SQL'
    SELECT co.conname AS name, co.contype AS art, c.relname AS tabelle,
           (SELECT string_agg(a.attname, ',' ORDER BY k.i)
              FROM unnest(co.conkey) WITH ORDINALITY k(attnum, i)
              JOIN pg_attribute a ON a.attrelid = co.conrelid AND a.attnum = k.attnum) AS spalten,
           z.relname AS ziel,
           (SELECT string_agg(a.attname, ',' ORDER BY k.i)
              FROM unnest(co.confkey) WITH ORDINALITY k(attnum, i)
              JOIN pg_attribute a ON a.attrelid = co.confrelid AND a.attnum = k.attnum) AS zielspalten
    FROM pg_constraint co
    JOIN pg_class c ON c.oid = co.conrelid
    JOIN pg_namespace n ON n.oid = c.relnamespace
    LEFT JOIN pg_class z ON z.oid = co.confrelid
    WHERE n.nspname = 'fundus' AND co.contype IN ('p', 'u', 'f')
    ORDER BY c.relname, co.contype, co.conname
    SQL)->fetchAll();

/** Eindeutige Indizes zählen für „höchstens eins“ genauso wie UNIQUE-Constraints */
$eindeutigeIndizes = $pdo->query(<<<'SQL'
    SELECT c.relname AS tabelle,
           (SELECT string_agg(a.attname, ',' ORDER BY k.i)
              FROM unnest(ix.indkey::int2[]) WITH ORDINALITY k(attnum, i)
              JOIN pg_attribute a ON a.attrelid = ix.indrelid AND a.attnum = k.attnum) AS spalten
    FROM pg_index ix
    JOIN pg_class c ON c.oid = ix.indrelid
    JOIN pg_namespace n ON n.oid = c.relnamespace
    WHERE n.nspname = 'fundus' AND ix.indisunique AND ix.indpred IS NULL
    SQL)->fetchAll();

$tabellen = [];
foreach ($spalten as $s) {
    $tabellen[$s['tabelle']][$s['spalte']] = ['typ' => kurztyp($s['typ']), 'pflicht' => (bool) $s['pflicht'], 'marken' => []];
}
ksort($tabellen);

$eindeutig = [];   // tabelle => list of sortierten Spaltenlisten
$fremd = [];       // list of Fremdschlüsseln
foreach ($schluessel as $k) {
    $liste = explode(',', (string) $k['spalten']);
    $marke = ['p' => 'PK', 'u' => 'UK', 'f' => 'FK'][$k['art']];
    foreach ($liste as $spalte) {
        if (isset($tabellen[$k['tabelle']][$spalte]) && ! in_array($marke, $tabellen[$k['tabelle']][$spalte]['marken'], true)) {
            $tabellen[$k['tabelle']][$spalte]['marken'][] = $marke;
        }
    }
    if ($k['art'] === 'f') {
        $fremd[] = ['tabelle' => $k['tabelle'], 'spalten' => $liste, 'ziel' => (string) $k['ziel']];
    } else {
        $eindeutig[$k['tabelle']][] = sortiert($liste);
    }
}
foreach ($eindeutigeIndizes as $ix) {
    $eindeutig[$ix['tabelle']][] = sortiert(explode(',', (string) $ix['spalten']));
}

// --- Abschnitte aus datenmodell.md ----------------------------------------------------

// Welche Migration legt welche Tabelle an? (Laravel-Schema-Builder oder SQL)
$migrationVon = [];
foreach (glob('database/migrations/*.php') ?: [] as $datei) {
    preg_match_all("/Schema::create\\('([a-z0-9_]+)'|CREATE TABLE (?:IF NOT EXISTS )?(?:fundus\\.)?([a-z0-9_]+)/i", (string) file_get_contents($datei), $treffer, PREG_SET_ORDER);
    foreach ($treffer as $t) {
        $migrationVon[strtolower($t[1] !== '' ? $t[1] : $t[2])] ??= basename($datei, '.php');
    }
}

$abschnitte = [];   // Titel => ['ueberschrift' => [tabelle => true], 'nennungen' => [tabelle => n]]
$abschnittDerMigration = [];   // Migration => Titel des Abschnitts, der sie zuerst nennt
$aktuell = null;
foreach (file(QUELLE, FILE_IGNORE_NEW_LINES) ?: [] as $zeile) {
    if (preg_match('/^#{2,3} (.+)$/', $zeile, $t)) {
        $titel = trim((string) preg_replace('/\s*\(.*\)\s*$/u', '', $t[1]));
        $aktuell = in_array($titel, KEINE_GRUPPE, true) ? null : $titel;
        if ($aktuell !== null) {
            $abschnitte[$aktuell] ??= ['ueberschrift' => [], 'nennungen' => []];
        }
    }
    if ($aktuell === null) {
        continue;
    }
    // Ein Abschnitt stellt seine Migration in der Überschrift oder in einer Zeile
    // „Migration `…`“ vor; beiläufige Erwähnungen anderswo zählen nicht.
    if (preg_match('/^(#{2,3} |Migration(en)? `)/u', $zeile)) {
        preg_match_all('/`(\d{4}_\d{2}_\d{2}_\d{6}_[a-z0-9_]+)`/', $zeile, $treffer);
        foreach ($treffer[1] as $migration) {
            $abschnittDerMigration[$migration] ??= $aktuell;
        }
    }
    if (str_starts_with($zeile, '## ') || str_starts_with($zeile, '### ')) {
        continue;
    }
    preg_match_all('/`([a-z_][a-z0-9_]*)(?=[`.\s(])/', $zeile, $treffer);
    foreach ($treffer[1] as $name) {
        if (! isset($tabellen[$name])) {
            continue;
        }
        if (str_starts_with($zeile, '#### ')) {
            $abschnitte[$aktuell]['ueberschrift'][$name] = true;
        }
        $abschnitte[$aktuell]['nennungen'][$name] = ($abschnitte[$aktuell]['nennungen'][$name] ?? 0) + 1;
    }
}

$gruppeVon = [];
foreach (array_keys($tabellen) as $tabelle) {
    $beste = null;
    $besteZahl = 0;
    foreach ($abschnitte as $titel => $a) {
        if (isset($a['ueberschrift'][$tabelle])) {
            $beste = $titel;
            break;
        }
    }
    // Sonst der Abschnitt, der die Migration nennt, die die Tabelle anlegt
    $beste ??= $abschnittDerMigration[$migrationVon[$tabelle] ?? ''] ?? null;
    if ($beste === null) {
        foreach ($abschnitte as $titel => $a) {
            if (($a['nennungen'][$tabelle] ?? 0) > $besteZahl) {
                $beste = $titel;
                $besteZahl = $a['nennungen'][$tabelle];
            }
        }
    }
    $gruppeVon[$tabelle] = $beste ?? 'Ohne Abschnitt in datenmodell.md';
}

$gruppen = [];   // in der Reihenfolge von datenmodell.md
foreach (array_merge(array_keys($abschnitte), ['Ohne Abschnitt in datenmodell.md']) as $titel) {
    $mitglieder = array_keys(array_filter($gruppeVon, fn (string $g): bool => $g === $titel));
    if ($mitglieder !== []) {
        $gruppen[$titel] = $mitglieder;
    }
}

// --- Ausgabe ------------------------------------------------------------------------

$aus = [];
$aus[] = '# Datenmodell als Diagramm';
$aus[] = '';
$aus[] = '<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->';
$aus[] = '';
$aus[] = 'Diese Seite und die Seiten im Ordner [datenmodell-diagramme/](datenmodell-diagramme/) zeigen die Tabellen der Datenbank und ihre Fremdschlüssel als Diagramme: hier die Übersicht, je Abschnitt eine eigene Seite. Sie werden **nicht von Hand gepflegt**, sondern mit `php scripts/er-diagramme.php` aus dem migrierten Schema erzeugt; die CI prüft im Job „Tests“, dass sie zu den Migrationen passen. Was die Tabellen und Spalten bedeuten, steht im Datenwörterbuch [datenmodell.md](datenmodell.md); die Gliederung folgt dessen Abschnitten.';
$aus[] = '';
$aus[] = sprintf('Stand: %d Tabellen, %d Fremdschlüssel.', count($tabellen), count($fremd));
$aus[] = '';
$aus[] = '**Lesehilfe:** `PK` Primärschlüssel, `FK` Fremdschlüssel, `UK` Teil eines eindeutigen Schlüssels. Eine Linie führt von der verweisenden Tabelle zur Tabelle, auf die verwiesen wird; ihre Beschriftung nennt die Spalte. `||` bzw. `|o` an der Zieltabelle: der Verweis ist Pflicht bzw. darf leer sein. `o{` bzw. `o|` an der verweisenden Tabelle: viele bzw. höchstens eine Zeile je Ziel. Tabellen aus anderen Abschnitten stehen ohne Spalten im Diagramm.';
$aus[] = '';
$aus[] = 'Die Zeitlogik (Anker und Zustand mit `daterange`, `WITHOUT OVERLAPS`), Prüfregeln und Trigger zeigt das Diagramm nicht; sie stehen in [datenmodell.md](datenmodell.md).';
$aus[] = '';

// Gesamtübersicht der Abschnitte
$nummer = [];
$i = 0;
foreach (array_keys($gruppen) as $titel) {
    $nummer[$titel] = 'g'.(++$i);
}
$kanten = [];
foreach ($fremd as $f) {
    $von = $gruppeVon[$f['tabelle']];
    $nach = $gruppeVon[$f['ziel']] ?? null;
    // Verweise auf Anmeldekonten (wer hat erfasst, freigegeben …) hat fast jeder Abschnitt;
    // in der Übersicht würden sie alles andere verdecken.
    if ($nach !== null && $von !== $nach && $f['ziel'] !== 'users') {
        $kanten[$von][$nach] = ($kanten[$von][$nach] ?? 0) + 1;
    }
}
$aus[] = '## Übersicht: Welcher Abschnitt verweist auf welchen?';
$aus[] = '';
$aus[] = 'Jeder Kasten ist ein Abschnitt (Liste der Seiten darunter). Ein Pfeil heißt: Tabellen des einen Abschnitts verweisen per Fremdschlüssel auf Tabellen des anderen; die Zahl nennt, wie viele Fremdschlüssel es sind. Verweise auf Anmeldekonten (`users`: wer hat erfasst, geprüft, freigegeben) hat fast jeder Abschnitt; sie fehlen hier, damit die Übersicht lesbar bleibt, und stehen in den Diagrammen der Abschnitte.';
$aus[] = '';
$aus[] = '```mermaid';
$aus[] = 'flowchart LR';
foreach ($gruppen as $titel => $mitglieder) {
    $aus[] = sprintf('    %s["%s (%d)"]', $nummer[$titel], str_replace('"', "'", $titel), count($mitglieder));
}
foreach ($gruppen as $von => $_) {
    foreach ($gruppen as $nach => $__) {
        if (isset($kanten[$von][$nach])) {
            $aus[] = sprintf('    %s -->|%d| %s', $nummer[$von], $kanten[$von][$nach], $nummer[$nach]);
        }
    }
}
$aus[] = '```';
$aus[] = '';

// Eine Seite je Abschnitt; die Übersicht verlinkt sie
$dateien = [];
$aus[] = '## Abschnitte';
$aus[] = '';
$aus[] = 'Je Abschnitt eine eigene Seite mit dem Diagramm seiner Tabellen:';
$aus[] = '';
foreach ($gruppen as $titel => $mitglieder) {
    // Ohne laufende Nummer im Namen: Ein neuer Abschnitt in der Mitte soll keine anderen Seiten umbenennen
    $datei = kurzname($titel).'.md';
    $aus[] = sprintf('- [%s](%s/%s) (%d %s)', $titel, basename(ZIEL_ORDNER), $datei, count($mitglieder), count($mitglieder) === 1 ? 'Tabelle' : 'Tabellen');

    $seite = [];
    $seite[] = '# '.$titel;
    $seite[] = '';
    $seite[] = '<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->';
    $seite[] = '';
    $seite[] = 'Teil der [ER-Diagramme](../'.basename(ZIEL).'); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../'.basename(QUELLE).'). Lesehilfe auf der Übersichtsseite.';
    $seite[] = '';
    $fremdeZiele = [];
    $verweiseVonAussen = [];
    $linien = [];
    foreach ($fremd as $f) {
        $hier = in_array($f['tabelle'], $mitglieder, true);
        $zielHier = in_array($f['ziel'], $mitglieder, true);
        if ($hier) {
            $linien[] = linie($f, $tabellen, $eindeutig);
            if (! $zielHier) {
                $fremdeZiele[$f['ziel']] = true;
            }
        } elseif ($zielHier) {
            $verweiseVonAussen[$f['tabelle']] = true;
        }
    }
    ksort($verweiseVonAussen);
    $seite[] = 'Tabellen: '.implode(', ', array_map(fn (string $t): string => '`'.$t.'`', $mitglieder)).'.';
    if ($verweiseVonAussen !== []) {
        $seite[] = '';
        $seite[] = 'Verwiesen wird hierher außerdem von: '.implode(', ', array_map(fn (string $t): string => '`'.$t.'` ('.$gruppeVon[$t].')', array_keys($verweiseVonAussen))).'.';
    }
    $seite[] = '';
    $seite[] = '```mermaid';
    $seite[] = 'erDiagram';
    foreach ($mitglieder as $tabelle) {
        $seite[] = '    '.$tabelle.' {';
        foreach ($tabellen[$tabelle] as $spalte => $sp) {
            $seite[] = rtrim(sprintf('        %s %s %s', $sp['typ'], $spalte, implode(', ', $sp['marken'])));
        }
        $seite[] = '    }';
    }
    ksort($fremdeZiele);
    foreach (array_keys($fremdeZiele) as $ziel) {
        $seite[] = '    '.$ziel;
    }
    foreach ($linien as $l) {
        $seite[] = '    '.$l;
    }
    $seite[] = '```';
    $dateien[ZIEL_ORDNER.'/'.$datei] = implode("\n", $seite)."\n";
}
$dateien[ZIEL] = rtrim(implode("\n", $aus))."\n";

// Seiten im Ordner, die es nicht mehr gibt (Abschnitt umbenannt oder entfallen)
$veraltet = array_values(array_filter(
    glob(ZIEL_ORDNER.'/*.md') ?: [],
    fn (string $pfad): bool => ! isset($dateien[$pfad]),
));

if (in_array('--pruefen', $argv, true)) {
    $abweichend = array_keys(array_filter($dateien, fn (string $inhalt, string $pfad): bool => ! is_file($pfad) || file_get_contents($pfad) !== $inhalt, ARRAY_FILTER_USE_BOTH));
    if ($abweichend !== [] || $veraltet !== []) {
        fwrite(STDERR, "Die ER-Diagramme passen nicht zum migrierten Schema:\n"
            .implode('', array_map(fn (string $p): string => "  {$p}\n", [...$abweichend, ...$veraltet]))
            ."Bitte nach den Migrationen neu erzeugen und mit committen: php scripts/er-diagramme.php\n");
        exit(1);
    }
    echo ZIEL.' und '.(count($dateien) - 1).' Seiten sind aktuell ('.count($tabellen)." Tabellen).\n";
    exit(0);
}

if (! is_dir(ZIEL_ORDNER)) {
    mkdir(ZIEL_ORDNER, 0755, true);
}
foreach ($veraltet as $pfad) {
    unlink($pfad);
}
foreach ($dateien as $pfad => $inhalt) {
    file_put_contents($pfad, $inhalt);
}
echo ZIEL.' und '.(count($dateien) - 1).' Seiten geschrieben ('.count($tabellen).' Tabellen, '.count($fremd)." Fremdschlüssel).\n";

// --- Hilfsfunktionen ------------------------------------------------------------------

/**
 * Mermaid erlaubt im Typ keine Leerzeichen und Kommas; Längenangaben braucht das
 * Diagramm nicht.
 */
function kurztyp(string $typ): string
{
    $typ = (string) preg_replace('/\([^)]*\)/', '', $typ);
    $typ = strtr($typ, [
        'timestamp without time zone' => 'timestamp',
        'timestamp with time zone' => 'timestamptz',
        'time without time zone' => 'time',
        'character varying' => 'varchar',
        'double precision' => 'double',
        'bit varying' => 'varbit',
    ]);

    return str_replace(' ', '_', trim($typ));
}

/**
 * @param  list<string>  $spalten
 */
function sortiert(array $spalten): string
{
    sort($spalten);

    return implode(',', $spalten);
}

/**
 * Eine Linie im ER-Diagramm: Ziel (Eltern) links, verweisende Tabelle rechts.
 *
 * @param  array{tabelle: string, spalten: list<string>, ziel: string}  $f
 * @param  array<string, array<string, array{typ: string, pflicht: bool, marken: list<string>}>>  $tabellen
 * @param  array<string, list<string>>  $eindeutig
 */
function linie(array $f, array $tabellen, array $eindeutig): string
{
    $pflicht = true;
    foreach ($f['spalten'] as $spalte) {
        $pflicht = $pflicht && ($tabellen[$f['tabelle']][$spalte]['pflicht'] ?? false);
    }
    $hoechstensEins = in_array(sortiert($f['spalten']), $eindeutig[$f['tabelle']] ?? [], true);

    return sprintf('%s %s--%s %s : "%s"', $f['ziel'], $pflicht ? '||' : '|o', $hoechstensEins ? 'o|' : 'o{', $f['tabelle'], implode(', ', $f['spalten']));
}

/** Dateiname aus der Überschrift eines Abschnitts: klein, Umlaute umschrieben, sonst nur a–z, 0–9 und Bindestrich. */
function kurzname(string $titel): string
{
    $titel = strtr(mb_strtolower($titel), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    $titel = (string) preg_replace('/\(.*$/', '', $titel);

    return trim((string) preg_replace('/[^a-z0-9]+/', '-', $titel), '-') ?: 'abschnitt';
}
