<?php

declare(strict_types=1);

/*
 * =============================================================================
 * NUR FÜR DIE CI: Die Testdateien auf mehrere gleich lange Teile verteilen
 * =============================================================================
 * Aufruf: php scripts/tests-aufteilen.php <Teil> <Anzahl> [--ohne-langsam]
 *
 * Schreibt phpunit.teil.xml: dieselbe Konfiguration wie phpunit.xml, aber nur mit den Testdateien dieses Teils.
 * Der Testjob läuft als Matrix in <Anzahl> Jobs gleichzeitig (30.11.2026, docs/technik/ci-und-deploy.md),
 * jeder führt mit --configuration=phpunit.teil.xml nur seinen Teil aus.
 *
 * Verteilung: Jede Datei wiegt so viel wie ihre Tests (#[Test]); Tests der Gruppe „langsam“ wiegen LANGSAM_GEWICHT,
 * weil sie im Mittel so viel länger dauern (Werkzeuge, große Dateien). Die schwersten Dateien zuerst, jede in den
 * gerade leichtesten Teil. Die Verteilung hängt nur am Inhalt der Testdateien: Jeder Job errechnet dieselbe, keine
 * Datei fehlt oder läuft doppelt. --ohne-langsam: Die Gruppe läuft in diesem Lauf nicht (Option B), ihre Tests
 * wiegen dann nichts.
 */

const LANGSAM_GEWICHT = 20;

$teil = (int) ($argv[1] ?? 0);
$anzahl = (int) ($argv[2] ?? 0);
$ohneLangsam = in_array('--ohne-langsam', $argv, true);
if ($anzahl < 1 || $teil < 1 || $teil > $anzahl) {
    fwrite(STDERR, "Aufruf: php scripts/tests-aufteilen.php <Teil> <Anzahl> [--ohne-langsam]\n");
    exit(2);
}

$wurzel = dirname(__DIR__);
$dateien = [];
foreach (['tests/Unit', 'tests/Feature'] as $ordner) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$wurzel}/{$ordner}", FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $datei) {
        if ($datei instanceof SplFileInfo && str_ends_with($datei->getFilename(), 'Test.php')) {
            $dateien[] = substr($datei->getPathname(), strlen($wurzel) + 1);
        }
    }
}
sort($dateien);

$gewichte = [];
foreach ($dateien as $datei) {
    $inhalt = (string) file_get_contents("{$wurzel}/{$datei}");
    $tests = preg_match_all('/#\[Test\]|function test\w*\s*\(/', $inhalt);
    // Gruppe an der Klasse: alle Tests der Datei sind langsam; sonst zählt jede markierte Methode
    $langsam = preg_match("/#\\[Group\\('langsam'\\)\\]\\s*(final\\s+|abstract\\s+)?class\\b/", $inhalt)
        ? $tests
        : preg_match_all("/#\\[Group\\('langsam'\\)\\]/", $inhalt);
    $gewichte[$datei] = max(1, $tests - $langsam) + ($ohneLangsam ? 0 : $langsam * LANGSAM_GEWICHT);
}

// Schwerste zuerst; bei gleichem Gewicht nach Name, damit jeder Job dieselbe Reihenfolge hat
uksort($gewichte, fn (string $a, string $b): int => [$gewichte[$b], $a] <=> [$gewichte[$a], $b]);
$teile = array_fill(1, $anzahl, ['gewicht' => 0, 'dateien' => []]);
foreach ($gewichte as $datei => $gewicht) {
    $leichtester = 1;
    foreach ($teile as $nummer => $t) {
        if ($t['gewicht'] < $teile[$leichtester]['gewicht']) {
            $leichtester = $nummer;
        }
    }
    $teile[$leichtester]['gewicht'] += $gewicht;
    $teile[$leichtester]['dateien'][] = $datei;
}

$eintraege = implode("\n", array_map(
    fn (string $datei): string => '            <file>'.htmlspecialchars($datei, ENT_XML1).'</file>',
    $teile[$teil]['dateien'],
));
$konfiguration = (string) file_get_contents("{$wurzel}/phpunit.xml");
$konfiguration = (string) preg_replace(
    '#<testsuites>.*</testsuites>#s',
    "<testsuites>\n        <testsuite name=\"Teil {$teil}\">\n{$eintraege}\n        </testsuite>\n    </testsuites>",
    $konfiguration,
    1,
    $ersetzt,
);
if ($ersetzt !== 1) {
    fwrite(STDERR, "phpunit.xml hat keinen Abschnitt <testsuites>\n");
    exit(1);
}
file_put_contents("{$wurzel}/phpunit.teil.xml", $konfiguration);

foreach ($teile as $nummer => $t) {
    printf("Teil %d: %d Dateien, Gewicht %d%s\n", $nummer, count($t['dateien']), $t['gewicht'], $nummer === $teil ? ' (dieser Job)' : '');
}
