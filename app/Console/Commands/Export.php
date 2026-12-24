<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Kassenbuch\Tabellenformat\KassenbuchdatenLaden;
use App\Kassenbuch\Tabellenformat\KassenbuchTabelle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Exporte auf der Kommandozeile. Bisher nur das Kassenbuch (Fachkonzept 18.3):
 *
 *     php artisan fundus:export kassenbuch --jahr=2027
 *     php artisan fundus:export kassenbuch --jahr=2027 --format=ods --datei=/tmp/kassenbuch.ods
 *
 * Solange das Jahr keine Buchungen hat, ist das Ergebnis die leere Vorlage mit Auswahllisten.
 */
#[Signature('fundus:export {was : was exportiert wird (kassenbuch)} {--jahr= : Geschäftsjahr, z. B. 2027} {--format=xlsx : xlsx oder ods} {--datei= : Zieldatei, Vorgabe: storage/app/private/exporte/...}')]
#[Description('Daten im Austauschformat exportieren (Kassenbuch-Tabellenformat)')]
final class Export extends Command
{
    public function handle(KassenbuchdatenLaden $laden, KassenbuchTabelle $tabelle): int
    {
        if ($this->argument('was') !== 'kassenbuch') {
            $this->error('Bisher gibt es nur: kassenbuch');

            return self::FAILURE;
        }

        $jahr = $this->option('jahr');
        $format = $this->option('format');
        if (! is_string($jahr) || $jahr === '') {
            $this->error('Bitte --jahr angeben, z. B. --jahr=2027');

            return self::FAILURE;
        }
        if ($format !== 'xlsx' && $format !== 'ods') {
            $this->error('--format muss xlsx oder ods sein.');

            return self::FAILURE;
        }

        try {
            $daten = $laden->fuerJahr($jahr, new \DateTimeImmutable);
        } catch (\DomainException $fehler) {
            $this->error($fehler->getMessage());

            return self::FAILURE;
        }

        $datei = $this->option('datei');
        if (! is_string($datei) || $datei === '') {
            $verzeichnis = storage_path('app/private/exporte');
            if (! is_dir($verzeichnis)) {
                mkdir($verzeichnis, 0o750, true);
            }
            $art = $daten->istVorlage() ? 'vorlage' : 'export';
            $datei = sprintf('%s/kassenbuch-%s-%s-%s.%s', $verzeichnis, str_replace('/', '-', $jahr), $art, date('Ymd-His'), $format);
        }

        if (! is_dir(dirname($datei))) {
            $this->error('Zielordner '.dirname($datei).' gibt es nicht.');

            return self::FAILURE;
        }

        $tabelle->speichern($daten, $datei, $format);
        $this->info(($daten->istVorlage() ? 'Leere Vorlage' : 'Kassenbuch')." geschrieben: {$datei}");

        return self::SUCCESS;
    }
}
