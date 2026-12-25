<?php

declare(strict_types=1);

/*
 * =============================================================================
 * Sind alle Programme da, die die Tests aufrufen? (erster Schritt von "composer pruefen")
 * =============================================================================
 * Fehlt eines, scheitert sonst nach Minuten ein einzelner Test mit einer Meldung, die nach einem Fehler in Fundus
 * aussieht: Ohne tiff2pdf kam eine TIFF-Datei als Download statt als PDF (25.12.2026). In der CI installiert
 * .github/workflows/ci.yml dieselben Pakete. Braucht ein Test ein neues Programm, kommt es hier, in ci.yml, in
 * scripts/cloud-umgebung.sh und in .devcontainer/Dockerfile dazu.
 *
 * Aufruf: php scripts/testwerkzeuge-pruefen.php; Exit-Code 1, wenn etwas fehlt.
 */

/** Programm => Debian-Paket */
const PROGRAMME = [
    'pdfinfo' => 'poppler-utils',
    'pdftotext' => 'poppler-utils',
    'pdftoppm' => 'poppler-utils',
    'pdfseparate' => 'poppler-utils',
    'pdfunite' => 'poppler-utils',
    'qpdf' => 'qpdf',
    'tesseract' => 'tesseract-ocr',
    'zstd' => 'zstd',
    'tiff2pdf' => 'libtiff-tools',
];
const SCHRIFT = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';

$vorhanden = fn (string $programm): bool => trim((string) shell_exec('command -v '.escapeshellarg($programm).' 2>/dev/null')) !== '';

$fehlt = array_filter(PROGRAMME, fn (string $paket, string $programm): bool => ! $vorhanden($programm), ARRAY_FILTER_USE_BOTH);
if (preg_match('/^deu$/m', (string) shell_exec('tesseract --list-langs 2>&1')) !== 1) {
    $fehlt['tesseract (deutsch)'] = 'tesseract-ocr-deu';
}
if (! is_file(SCHRIFT)) {
    $fehlt['Schrift DejaVu Sans'] = 'fonts-dejavu-core';
}

// Typst gibt es nicht als Debian-Paket; der Pfad darf in der .env stehen (TYPST_PROGRAMM)
$umgebung = is_file('.env') ? (string) file_get_contents('.env') : '';
$typst = getenv('TYPST_PROGRAMM') ?: (preg_match('/^TYPST_PROGRAMM=["\']?([^"\'\s]+)/m', $umgebung, $treffer) === 1 ? $treffer[1] : 'typst');
$ohneTypst = ! $vorhanden($typst);

if ($fehlt === [] && ! $ohneTypst) {
    echo "Alle Programme für die Tests sind da.\n";
    exit(0);
}
if ($fehlt !== []) {
    fwrite(STDERR, 'Für die Tests fehlt: '.implode(', ', array_keys($fehlt)).".\n");
    fwrite(STDERR, '  sudo apt-get install -y --no-install-recommends '.implode(' ', array_unique($fehlt))."\n");
}
if ($ohneTypst) {
    fwrite(STDERR, "Für die Tests fehlt: typst (Briefe). Version und Quelle stehen im Dockerfile, Einbau wie in scripts/cloud-umgebung.sh.\n");
}
exit(1);
