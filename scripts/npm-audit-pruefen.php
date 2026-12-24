<?php

declare(strict_types=1);

/**
 * npm audit mit benannten, befristeten Ausnahmen (docs/sbom/schwachstellen-ausnahmen.json).
 *
 * Aufruf in der CI:  npm audit --json | php scripts/npm-audit-pruefen.php
 *
 * Rot, sobald eine Warnung der Stufe "high" oder "critical" auftaucht, die nicht als Ausnahme
 * eingetragen ist, oder deren Ausnahme abgelaufen ist. npm selbst kennt keine Ausnahmen; ohne
 * dieses Skript bliebe nur, die Prüfung ganz abzuschalten oder die Bauwerkzeuge auszunehmen.
 */
$ausnahmen = [];
$heute = date('Y-m-d');
$datei = json_decode((string) file_get_contents(__DIR__.'/../docs/sbom/schwachstellen-ausnahmen.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($datei['npm'] ?? [] as $a) {
    foreach (['warnung', 'paket', 'grund', 'entschieden', 'bis'] as $pflicht) {
        if (trim((string) ($a[$pflicht] ?? '')) === '') {
            fwrite(STDERR, "Ausnahme ohne „{$pflicht}“: ".json_encode($a, JSON_UNESCAPED_UNICODE)."\n");
            exit(1);
        }
    }
    $ausnahmen[$a['warnung']] = $a;
}

$bericht = json_decode((string) stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$fehler = 0;
$gesehen = [];

foreach ($bericht['vulnerabilities'] ?? [] as $paket => $eintrag) {
    // "via" enthält Warnungen (Objekte) oder Namen anderer Pakete (Text, nur weitergereicht)
    foreach ($eintrag['via'] ?? [] as $via) {
        if (! is_array($via) || ! in_array($via['severity'] ?? '', ['high', 'critical'], true)) {
            continue;
        }
        $kennung = basename((string) ($via['url'] ?? ''));
        $gesehen[$kennung] = true;
        $ausnahme = $ausnahmen[$kennung] ?? null;

        if ($ausnahme === null) {
            echo "FEHLER: {$paket}: {$via['title']} ({$kennung}, {$via['severity']})\n";
            $fehler++;
        } elseif ($ausnahme['bis'] < $heute) {
            echo "FEHLER: Ausnahme für {$kennung} ({$paket}) ist am {$ausnahme['bis']} abgelaufen, bitte neu bewerten.\n";
            $fehler++;
        } else {
            echo "Ausnahme bis {$ausnahme['bis']}: {$paket}: {$kennung} ({$ausnahme['entschieden']})\n";
        }
    }
}

foreach (array_diff_key($ausnahmen, $gesehen) as $kennung => $a) {
    echo "Hinweis: Die Ausnahme {$kennung} ({$a['paket']}) wird nicht mehr gebraucht und kann raus.\n";
}

echo $fehler === 0 ? "Keine offenen Sicherheitswarnungen (high/critical).\n" : "{$fehler} offene Sicherheitswarnung(en).\n";
exit($fehler === 0 ? 0 : 1);
