<?php

declare(strict_types=1);

/*
 * =============================================================================
 * Fundus: Lizenzprüfung aller Abhängigkeiten (Fachkonzept 19.1, SBOM)
 * =============================================================================
 *
 * Fundus steht unter der EUPL-1.2 und soll an andere Vereine weitergegeben werden.
 * Jede Abhängigkeit muss deshalb eine Lizenz haben, die das erlaubt.
 * Die erlaubten Lizenzen stehen in docs/sbom/lizenzen-erlaubt.json, mit Begründung.
 *
 * Geprüft werden:
 *   - PHP-Pakete aus composer.lock (Laufzeit und Entwicklung getrennt)
 *   - npm-Pakete aus package-lock.json (Werkzeuge für CSS/JS; ihr Ergebnis landet im Image)
 *
 * Aufruf: php scripts/lizenzen-pruefen.php
 * Ausgabe: Liste unbekannter oder nicht erlaubter Lizenzen; Exit-Code 1 bei Fund.
 */

$liste = json_decode((string) file_get_contents('docs/sbom/lizenzen-erlaubt.json'), true, flags: JSON_THROW_ON_ERROR);
$erlaubt = array_keys($liste['erlaubt']);
$ausnahmen = $liste['ausnahmen_je_paket'] ?? [];

/**
 * Ein Paket ist in Ordnung, wenn mindestens eine seiner Lizenzen erlaubt ist
 * (bei "MIT OR GPL-2.0" darf man wählen). Bei "A AND B" müssen beide erlaubt sein.
 *
 * @param  list<string>  $lizenzen
 * @param  list<string>  $erlaubt
 */
function lizenzOk(array $lizenzen, array $erlaubt): bool
{
    foreach ($lizenzen as $ausdruck) {
        $ausdruck = trim($ausdruck, '() ');
        foreach (preg_split('/\s+OR\s+/i', $ausdruck) ?: [] as $variante) {
            $teile = array_map(fn (string $t): string => trim($t, '() '), preg_split('/\s+AND\s+/i', $variante) ?: []);
            if ($teile !== [] && array_diff($teile, $erlaubt) === []) {
                return true;
            }
        }
    }

    return false;
}

$probleme = [];
$anzahl = 0;

// --- Composer -------------------------------------------------------------------
$lock = json_decode((string) file_get_contents('composer.lock'), true, flags: JSON_THROW_ON_ERROR);
foreach (['packages' => 'Laufzeit', 'packages-dev' => 'Entwicklung'] as $schluessel => $art) {
    foreach ($lock[$schluessel] ?? [] as $paket) {
        $anzahl++;
        $name = $paket['name'];
        $lizenzen = $paket['license'] ?? [];
        if (isset($ausnahmen[$name]) || lizenzOk($lizenzen, $erlaubt)) {
            continue;
        }
        $probleme[] = sprintf('composer  %-45s %-12s %s', $name, $art, $lizenzen === [] ? '(keine Angabe)' : implode(', ', $lizenzen));
    }
}

// --- npm --------------------------------------------------------------------------
$npm = json_decode((string) file_get_contents('package-lock.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($npm['packages'] ?? [] as $pfad => $paket) {
    if ($pfad === '') {
        continue; // das Projekt selbst
    }
    $anzahl++;
    $name = preg_replace('#^.*node_modules/#', '', $pfad);
    $lizenz = $paket['license'] ?? null;
    $lizenzen = is_string($lizenz) ? [$lizenz] : [];
    if (isset($ausnahmen[$name]) || lizenzOk($lizenzen, $erlaubt)) {
        continue;
    }
    $probleme[] = sprintf('npm       %-45s %-12s %s', $name, ($paket['dev'] ?? false) ? 'Entwicklung' : 'Laufzeit', $lizenzen === [] ? '(keine Angabe)' : implode(', ', $lizenzen));
}

echo "Geprüfte Pakete: {$anzahl}\n";
if ($probleme !== []) {
    echo "\nNicht erlaubte oder unbekannte Lizenzen:\n";
    foreach ($probleme as $p) {
        echo "  {$p}\n";
    }
    echo "\nWas tun? Lizenz prüfen. Ist sie mit der EUPL-1.2 vereinbar, in docs/sbom/lizenzen-erlaubt.json\n";
    echo "unter \"erlaubt\" (allgemein) oder \"ausnahmen_je_paket\" (nur dieses Paket) mit Begründung eintragen.\n";
    exit(1);
}
echo "Alle Lizenzen sind erlaubt.\n";
