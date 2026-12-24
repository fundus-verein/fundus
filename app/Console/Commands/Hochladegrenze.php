<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Dokumente\Hochladegrenzen;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Die PHP-Grenzen fürs Hochladen, passend zu FUNDUS_HOCHLADEN_MB (Fachkonzept 11.7, 30.11.2026). Das Startskript
 * des Containers (docker/frankenphp/start.sh) gibt sie vor dem Start von FrankenPHP in die Umgebung; fundus.ini liest
 * sie mit ${…}. So steht die Grenze nur in der .env und nicht zusätzlich fest im Image.
 *
 *     php artisan fundus:hochladegrenze                       # Übersicht
 *     php artisan fundus:hochladegrenze upload_max_filesize   # nur der Wert, z. B. 251M
 */
#[Signature('fundus:hochladegrenze {einstellung? : upload_max_filesize oder post_max_size; dann nur der Wert}')]
#[Description('Zeigen, wie groß hochgeladene Dateien sein dürfen, und die PHP-Einstellungen dazu')]
final class Hochladegrenze extends Command
{
    public function handle(): int
    {
        $ini = Hochladegrenzen::phpIni();
        $einstellung = $this->argument('einstellung');
        if (is_string($einstellung)) {
            if (! array_key_exists($einstellung, $ini)) {
                $this->error('Unbekannte Einstellung: '.$einstellung);

                return self::FAILURE;
            }
            $this->line($ini[$einstellung]);

            return self::SUCCESS;
        }

        $this->line('Dokument: '.Hochladegrenzen::mb(Hochladegrenzen::dokument()).' MB (FUNDUS_HOCHLADEN_MB)');
        $this->line('E-Mail (.eml): '.Hochladegrenzen::mb(Hochladegrenzen::mail()).' MB (POSTFACH_HOECHSTGROESSE_MB)');
        $this->line('ZIP-Datei: '.Hochladegrenzen::mb(Hochladegrenzen::zip()).' MB');
        $this->line('Livewire je Datei: '.Hochladegrenzen::mb(Hochladegrenzen::anfrage()).' MB, höchstens '
            .(int) config('livewire.temporary_file_upload.max_upload_time').' Minuten (FUNDUS_HOCHLADEN_MINUTEN)');
        $this->line('PHP soll: upload_max_filesize '.$ini['upload_max_filesize'].', post_max_size '.$ini['post_max_size']);
        $this->line('PHP hat:  upload_max_filesize '.ini_get('upload_max_filesize').', post_max_size '.ini_get('post_max_size')
            .' (in diesem Prozess)');

        return self::SUCCESS;
    }
}
