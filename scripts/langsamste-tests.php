<?php

declare(strict_types=1);

/*
 * NUR FÜR ENTWICKLUNG UND CI: Die langsamsten Tests aus einer JUnit-Datei zeigen.
 *
 * Aufruf: php scripts/langsamste-tests.php [Datei] [Anzahl]
 *   Datei:   JUnit-XML von "php artisan test --log-junit=..." (Vorgabe: build/junit.xml)
 *   Anzahl:  wie viele Tests und Testklassen gezeigt werden (Vorgabe: 20)
 *
 * In der CI landet die Liste in der Zusammenfassung des Laufs ($GITHUB_STEP_SUMMARY), damit man
 * die Laufzeit messen kann, statt zu raten. Fehlt die Datei (Tests nicht gelaufen), endet das
 * Skript ohne Fehler.
 */

$datei = $argv[1] ?? 'build/junit.xml';
$anzahl = (int) ($argv[2] ?? 20);

if (! is_file($datei)) {
    fwrite(STDERR, "Keine JUnit-Datei: {$datei}\n");
    exit(0);
}

$xml = simplexml_load_file($datei);
if ($xml === false) {
    fwrite(STDERR, "JUnit-Datei nicht lesbar: {$datei}\n");
    exit(0);
}

/** @var array<string, float> $tests */
$tests = [];
/** @var array<string, float> $klassen */
$klassen = [];
$gesamt = 0.0;

foreach ($xml->xpath('//testcase') ?: [] as $fall) {
    $klasse = (string) ($fall['classname'] ?? $fall['class'] ?? '');
    $zeit = (float) $fall['time'];
    $tests[$klasse.'::'.(string) $fall['name']] = $zeit;
    $klassen[$klasse] = ($klassen[$klasse] ?? 0.0) + $zeit;
    $gesamt += $zeit;
}

arsort($tests);
arsort($klassen);

$zeilen = [];
$zeilen[] = sprintf('### Langsamste Tests (Summe aller Testzeiten %.1f s, %d Tests)', $gesamt, count($tests));
$zeilen[] = '';
$zeilen[] = '| Sekunden | Test |';
$zeilen[] = '|---:|---|';
foreach (array_slice($tests, 0, $anzahl, true) as $name => $zeit) {
    $zeilen[] = sprintf('| %.2f | `%s` |', $zeit, $name);
}
$zeilen[] = '';
$zeilen[] = '### Langsamste Testklassen';
$zeilen[] = '';
$zeilen[] = '| Sekunden | Klasse |';
$zeilen[] = '|---:|---|';
foreach (array_slice($klassen, 0, $anzahl, true) as $name => $zeit) {
    $zeilen[] = sprintf('| %.2f | `%s` |', $zeit, $name);
}

$text = implode("\n", $zeilen)."\n";
echo $text;

$zusammenfassung = getenv('GITHUB_STEP_SUMMARY');
if (is_string($zusammenfassung) && $zusammenfassung !== '') {
    file_put_contents($zusammenfassung, $text, FILE_APPEND);
}
