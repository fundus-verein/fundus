<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Betrieb\Installation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use RuntimeException;

/**
 * Neueinrichtung in einem Schritt, auf dem Server aus dem Image heraus:
 *
 *     mkdir -p /opt/fundus && cd /opt/fundus
 *     docker run --rm --user root -v "$PWD":/ziel ghcr.io/fundus-verein/fundus \
 *         php artisan fundus:installieren https://fundus.meinverein.de
 *
 * Das Ziel (/ziel) ist der gemountete Ordner des Servers. Siehe App\Betrieb\Installation.
 */
#[Signature('fundus:installieren {url : Adresse, unter der Fundus erreichbar sein wird, z. B. https://fundus.meinverein.de} {--ziel=/ziel : Zielordner} {--bind= : Adresse des Servers, auf der Fundus lauscht (Vorgabe 127.0.0.1; bei Proxy auf anderem Rechner dessen Zieladresse)} {--port= : Port auf dem Server (Vorgabe 8080), z. B. wenn 8080 belegt ist} {--proxy= : Adresse des Reverse-Proxys (Pflicht mit --bind), dem Fundus X-Forwarded-For glaubt}')]
#[Description('compose.yaml und eine fertige .env mit erzeugten Geheimnissen anlegen (überschreibt nie)')]
final class Installieren extends Command
{
    public function handle(): int
    {
        $installation = new Installation(new Filesystem, base_path());
        try {
            $ergebnis = $installation->einrichten((string) $this->argument('url'), (string) $this->option('ziel'), $this->option('port') === null ? null : (int) $this->option('port'), $this->option('bind') === null ? null : (string) $this->option('bind'), $this->option('proxy') === null ? null : (string) $this->option('proxy'));
        } catch (InvalidArgumentException|RuntimeException $fehler) {
            $this->error($fehler->getMessage());

            return self::FAILURE;
        }

        $this->info('Angelegt: compose.yaml, fundus (Werkzeug für Update und Sicherung), import/, .env und .env.owner mit erzeugten Schlüsseln und Kennwörtern.');
        foreach ($ergebnis['hinweise'] as $hinweis) {
            $this->warn($hinweis);
        }
        $this->line('');
        $this->warn('APP_KEY und FUNDUS_SUCHWERT_KEY aus der .env jetzt getrennt vom Server sichern (Passwortmanager). Ohne sie sind verschlüsselte Daten (IBANs) nicht wiederherstellbar.');
        $this->line('');
        $this->warn('Lief in diesem Ordner schon einmal eine Installation (auch ein abgebrochener Versuch), hat das alte Datenbank-Volume noch die früheren Kennwörter und die Datenbank startet nicht ("password authentication failed"). Dann zuerst `docker compose down -v` ausführen; das löscht die Datenbank dieses Versuchs. Bei einer Installation mit echten Daten NICHT tun, sondern die alte .env wiederherstellen.');
        $this->line('');
        $this->line('Weiter:');
        $this->line('  docker compose up -d          # Dienst "migration" richtet beim ersten Start die Datenbank ein');
        $this->line('  docker compose exec app php artisan fundus:ersteinrichtung');
        $this->line('  ./fundus sichern einrichten   # tägliche verschlüsselte Sicherung (docs/technik/sicherung.md)');

        return self::SUCCESS;
    }
}
