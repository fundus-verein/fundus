<?php

declare(strict_types=1);

/*
 * =============================================================================
 * Fundus: Software-Stückliste (SBOM) im Repository (Fachkonzept 19.1)
 * =============================================================================
 *
 * Fachkonzept 19.1 verlangt eine Stückliste aller direkten und indirekten Abhängigkeiten
 * mit Version, Herkunft, Lizenz und Prüfsumme in einem maschinenlesbaren Standardformat.
 * Die CI erzeugt dazu mit Syft eine Stückliste je Lauf. Die liegt aber nur befristet als
 * Artefakt am Lauf. Damit die Stückliste zu jedem Stand dauerhaft nachvollziehbar ist,
 * liegt sie zusätzlich versioniert im Repository: docs/sbom/fundus-sbom.cdx.json.
 *
 * Dieses Skript erzeugt sie aus composer.lock und package-lock.json, im Format
 * CycloneDX 1.6 (JSON). Es schreibt bewusst keinen Zeitstempel und keine Zufallskennung:
 * Gleiche Sperrdateien ergeben byte-gleich dieselbe Datei. So zeigt der Git-Verlauf genau,
 * wann welches Paket in welcher Version dazukam, und die CI kann prüfen, ob die Datei
 * zu den Sperrdateien passt.
 *
 * Aufruf:
 *   php scripts/sbom-erzeugen.php            Stückliste neu schreiben (composer sbom)
 *   php scripts/sbom-erzeugen.php --pruefen  nur prüfen; Exit-Code 1, wenn sie veraltet ist
 */

const ZIEL = 'docs/sbom/fundus-sbom.cdx.json';

/**
 * Package-URL nach https://github.com/package-url/purl-spec (Herkunft eines Pakets).
 */
function purl(string $typ, string $name, string $version): string
{
    $teile = array_map(rawurlencode(...), explode('/', $name));

    return sprintf('pkg:%s/%s@%s', $typ, implode('/', $teile), rawurlencode($version));
}

/**
 * Lizenzangaben im Format von CycloneDX. Mehrere Lizenzen in composer.lock bedeuten
 * „wahlweise“ (Doppellizenz); sie werden darum als SPDX-Ausdruck mit OR geschrieben,
 * ebenso ein Ausdruck, der schon OR/AND enthält. Eine einzelne Kennung bleibt eine Kennung.
 *
 * @param  list<string>  $lizenzen
 * @return list<array<string, mixed>>
 */
function lizenzen(array $lizenzen): array
{
    $lizenzen = array_values(array_filter(array_map('trim', $lizenzen), fn (string $l): bool => $l !== ''));
    if ($lizenzen === []) {
        return [];
    }
    if (count($lizenzen) === 1 && ! preg_match('/\s(OR|AND|WITH)\s/i', $lizenzen[0])) {
        return [['license' => ['id' => trim($lizenzen[0], '() ')]]];
    }

    return [['expression' => implode(' OR ', $lizenzen)]];
}

/**
 * @param  array<string, mixed>  $paket
 * @return array<string, mixed>
 */
function composerKomponente(array $paket, bool $entwicklung): array
{
    $name = (string) $paket['name'];
    $version = (string) $paket['version'];
    $purl = purl('composer', $name, $version);
    [$gruppe, $kurzname] = str_contains($name, '/') ? explode('/', $name, 2) : ['', $name];

    $komponente = [
        'type' => 'library',
        'bom-ref' => $purl,
        'group' => $gruppe,
        'name' => $kurzname,
        'version' => $version,
        // Entwicklungswerkzeuge kommen nicht ins Image (composer install --no-dev)
        'scope' => $entwicklung ? 'excluded' : 'required',
    ];
    if (($paket['description'] ?? '') !== '') {
        $komponente['description'] = (string) $paket['description'];
    }
    $lizenz = lizenzen($paket['license'] ?? []);
    if ($lizenz !== []) {
        $komponente['licenses'] = $lizenz;
    }
    // Prüfsumme: composer.lock enthält nur selten eine (SHA-1 des Archivs). Fehlt sie,
    // bestimmt der Commit des Quell-Repositorys den Stand eindeutig (externalReferences).
    $sha1 = (string) ($paket['dist']['shasum'] ?? '');
    if ($sha1 !== '') {
        $komponente['hashes'] = [['alg' => 'SHA-1', 'content' => $sha1]];
    }
    $komponente['purl'] = $purl;

    $verweise = [];
    if (($paket['dist']['url'] ?? '') !== '') {
        $verweise[] = ['type' => 'distribution', 'url' => (string) $paket['dist']['url']];
    }
    if (($paket['source']['url'] ?? '') !== '') {
        $verweise[] = [
            'type' => 'vcs',
            'url' => (string) $paket['source']['url'],
            'comment' => 'Commit '.(string) ($paket['source']['reference'] ?? ''),
        ];
    }
    if ($verweise !== []) {
        $komponente['externalReferences'] = $verweise;
    }
    $komponente['properties'] = [['name' => 'fundus:verwendung', 'value' => $entwicklung ? 'Entwicklung' : 'Laufzeit']];

    return $komponente;
}

/**
 * @param  array<string, mixed>  $paket
 * @return array<string, mixed>
 */
function npmKomponente(string $pfad, array $paket): array
{
    $name = (string) preg_replace('#^.*node_modules/#', '', $pfad);
    $version = (string) $paket['version'];
    $purl = purl('npm', $name, $version);
    [$gruppe, $kurzname] = str_starts_with($name, '@') ? explode('/', $name, 2) : ['', $name];

    $komponente = ['type' => 'library'];
    // Dasselbe Paket kann in mehreren Versionen verschachtelt vorkommen; der Pfad macht
    // die Kennung eindeutig.
    $komponente['bom-ref'] = 'npm:'.$pfad;
    if ($gruppe !== '') {
        $komponente['group'] = $gruppe;
    }
    $komponente['name'] = $kurzname;
    $komponente['version'] = $version;
    if (is_string($paket['license'] ?? null)) {
        $komponente['licenses'] = lizenzen([$paket['license']]);
    }
    // package-lock.json führt die Prüfsumme als Subresource Integrity (Base64);
    // CycloneDX erwartet Hex.
    if (preg_match('/^sha(512|384|256|1)-(.+)$/', (string) ($paket['integrity'] ?? ''), $treffer)) {
        $hex = bin2hex((string) base64_decode($treffer[2], true));
        $komponente['hashes'] = [['alg' => $treffer[1] === '1' ? 'SHA-1' : 'SHA-'.$treffer[1], 'content' => $hex]];
    }
    $komponente['purl'] = $purl;
    if (($paket['resolved'] ?? '') !== '') {
        $komponente['externalReferences'] = [['type' => 'distribution', 'url' => (string) $paket['resolved']]];
    }
    // npm-Pakete sind Bauwerkzeuge für CSS/JS. Ins Image kommt nur ihr Ergebnis
    // (public/build), nicht die Pakete selbst.
    $komponente['properties'] = [
        ['name' => 'fundus:pfad', 'value' => $pfad],
        ['name' => 'fundus:verwendung', 'value' => ($paket['dev'] ?? false) ? 'Entwicklung' : (($paket['optional'] ?? false) ? 'optional' : 'Laufzeit')],
    ];

    return $komponente;
}

$composer = json_decode((string) file_get_contents('composer.lock'), true, flags: JSON_THROW_ON_ERROR);
$npm = json_decode((string) file_get_contents('package-lock.json'), true, flags: JSON_THROW_ON_ERROR);

$komponenten = [];
foreach (['packages' => false, 'packages-dev' => true] as $schluessel => $entwicklung) {
    foreach ($composer[$schluessel] ?? [] as $paket) {
        $komponenten[] = composerKomponente($paket, $entwicklung);
    }
}
foreach ($npm['packages'] ?? [] as $pfad => $paket) {
    if ($pfad === '' || ! isset($paket['version'])) {
        continue; // das Projekt selbst bzw. ein lokaler Verweis
    }
    $komponenten[] = npmKomponente((string) $pfad, $paket);
}
usort($komponenten, fn (array $a, array $b): int => strcmp($a['bom-ref'], $b['bom-ref']));

$stueckliste = [
    'bomFormat' => 'CycloneDX',
    'specVersion' => '1.6',
    'version' => 1,
    'metadata' => [
        'tools' => ['components' => [['type' => 'application', 'name' => 'scripts/sbom-erzeugen.php']]],
        'component' => [
            'type' => 'application',
            'bom-ref' => 'pkg:composer/fundus-verein/fundus',
            'group' => 'fundus-verein',
            'name' => 'fundus',
            'licenses' => [['license' => ['id' => 'EUPL-1.2']]],
            'purl' => 'pkg:composer/fundus-verein/fundus',
        ],
        'properties' => [
            ['name' => 'fundus:quelle', 'value' => 'composer.lock, package-lock.json'],
            ['name' => 'fundus:composer-content-hash', 'value' => (string) ($composer['content-hash'] ?? '')],
        ],
    ],
    'components' => $komponenten,
];

$inhalt = json_encode($stueckliste, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";

if (in_array('--pruefen', $argv, true)) {
    $vorhanden = is_file(ZIEL) ? (string) file_get_contents(ZIEL) : '';
    if ($vorhanden !== $inhalt) {
        fwrite(STDERR, ZIEL." passt nicht zu composer.lock/package-lock.json.\n"
            ."Bitte neu erzeugen und mit committen: composer sbom\n");
        exit(1);
    }
    echo ZIEL.' ist aktuell ('.count($komponenten)." Pakete).\n";
    exit(0);
}

file_put_contents(ZIEL, $inhalt);
echo ZIEL.' geschrieben ('.count($komponenten)." Pakete).\n";
