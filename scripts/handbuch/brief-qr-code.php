<?php

declare(strict_types=1);

/**
 * Handbuch-Bild „Brief mit QR-Code“ (docs/handbuch/bilder/brief-qr-code.png, Fachkonzept 11.4).
 *
 * Ein Brief ist eine PDF-Datei und keine Maske; screenshots.cjs kann ihn darum nicht aufnehmen. Dieses Skript setzt
 * einen erfundenen Musterbrief mit derselben Vorlage wie der Briefstapel (Briefkopf und Fußzeile aus den
 * Handbuch-Daten) und einem festen Beispielcode, und macht daraus mit pdftoppm (poppler-utils) ein PNG der ersten Seite.
 *
 * Aufruf nach scripts/handbuch/daten-aufsetzen.sh:
 *   php scripts/handbuch/brief-qr-code.php
 */

use App\Kommunikation\Briefsatz;
use App\Kommunikation\Typst;
use App\Kommunikation\Umstellcodes;
use App\Rechnungen\Girocodeerzeugung;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$tag = date('Y-m-d');
$code = 'K7M2Q-9XRTB';
// Wie auf echten Briefen: Kurzweg /p mit https:// (routes/portal.php, Umstellcodes::kurzlink)
$kurzlink = 'https://foerderverein.example.org/p';
$link = $kurzlink.'/'.$code;
$satz = [
    'anschrift' => ['Frau', 'Lina Papier', 'Briefweg 3', '68161 Mannheim'],
    'plz' => '68161',
    'datum' => 'Mannheim, '.date('d.m.Y'),
    'betreff' => 'Einladung zur Mitgliederversammlung',
    'bloecke' => Briefsatz::bloecke("Sehr geehrte Frau Papier,\n\nwir laden Sie herzlich zur Mitgliederversammlung ein. Die Tagesordnung liegt bei.\n\nMit freundlichen Grüßen\nDer Vorstand", []),
    'anlagen' => [],
    'qr' => [
        'link' => $link,
        'kurzlink' => $kurzlink,
        'code' => $code,
        'text' => app(Umstellcodes::class)->platzhalter($tag, mandat: true)['text'],
        'datei' => 'qr-muster.svg',
    ],
    'giro' => ['datei' => 'giro-muster.svg'],
];
$pdf = Typst::pdf('brief.typ', ['titel' => 'Musterbrief', ...Briefsatz::rahmen($tag), 'brief' => $satz],
    [...Briefsatz::dateien($tag), 'qr-muster.svg' => Umstellcodes::svg($link),
        'giro-muster.svg' => Girocodeerzeugung::svg(Girocodeerzeugung::inhalt('Förderverein der Grundschule am Park e. V.', 'DE02120300000000202051', '24.00', 'Beitrag Mitglied 1004'))]);

$ordner = sys_get_temp_dir().'/fundus-brief-'.bin2hex(random_bytes(4));
mkdir($ordner);
file_put_contents("{$ordner}/brief.pdf", $pdf);
exec('pdftoppm -r 90 -png -singlefile '.escapeshellarg("{$ordner}/brief.pdf").' '.escapeshellarg("{$ordner}/brief"), $ausgabe, $status);
if ($status !== 0) {
    fwrite(STDERR, "pdftoppm fehlt oder ist fehlgeschlagen (sudo apt-get install poppler-utils)\n");
    exit(1);
}
$ziel = __DIR__.'/../../docs/handbuch/bilder/brief-qr-code.png';
copy("{$ordner}/brief.png", $ziel);
array_map('unlink', glob("{$ordner}/*") ?: []);
rmdir($ordner);
echo "docs/handbuch/bilder/brief-qr-code.png geschrieben\n";
