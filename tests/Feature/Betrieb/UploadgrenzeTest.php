<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Dokumente\Hochladegrenzen;
use App\Filament\Zwischenablage;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Eine Upload-Grenze an allen drei Stellen: Fundus, Livewire, PHP (Sicherheitsprüfung 19.11.2026, M7). Seit 30.11.2026
 * steht die Grenze je Dokument in der .env (FUNDUS_HOCHLADEN_MB); alles andere rechnet Hochladegrenzen daraus.
 */
final class UploadgrenzeTest extends TestCase
{
    private function megabyte(string $wert): int
    {
        if (preg_match('/^(\d+)M$/', $wert, $treffer) !== 1) {
            $this->fail("Erwartet: Angabe in M, war {$wert}");
        }

        return (int) $treffer[1];
    }

    private function befehl(string $einstellung): PendingCommand
    {
        $lauf = $this->artisan('fundus:hochladegrenze', ['einstellung' => $einstellung]);
        $this->assertInstanceOf(PendingCommand::class, $lauf);

        return $lauf;
    }

    #[Test]
    public function livewire_laesst_genau_die_groesste_datei_zu(): void
    {
        // Größer als ein Dokument darf nur die ZIP-Datei im Dialog „Dokumente ablegen“ sein (23.11.2026); jedes
        // einzelne Dokument prüft Dokumente::ablegen weiter selbst, und die Felder für eine Datei bleiben dabei
        $this->assertContains('max:'.intdiv(Hochladegrenzen::anfrage(), 1024), (array) config('livewire.temporary_file_upload.rules'));
        $this->assertSame(intdiv(Hochladegrenzen::dokument(), 1024), Zwischenablage::feld()->getMaxSize());
        $this->assertSame(intdiv(Hochladegrenzen::zip(), 1024), Zwischenablage::mehrere()->getMaxSize());
    }

    #[Test]
    public function die_vorgaben(): void
    {
        // 100 MB je Dokument (30.11.2026); ZIP-Datei, Mail und PHP bleiben wie vorher
        $this->assertSame(100, Hochladegrenzen::VORGABE_MB);
        $this->assertSame(100, Hochladegrenzen::mb(Hochladegrenzen::dokument(Hochladegrenzen::VORGABE_MB)));
        $this->assertSame(250, Hochladegrenzen::mb(Hochladegrenzen::zip(Hochladegrenzen::VORGABE_MB)));
        $this->assertSame(25, Hochladegrenzen::mb(Hochladegrenzen::dokument(25)));
        $this->assertSame(40, Hochladegrenzen::mb(Hochladegrenzen::mail(40)));
        $this->assertSame(250, Hochladegrenzen::mb(Hochladegrenzen::zip(25)));
        $this->assertSame(['upload_max_filesize' => '251M', 'post_max_size' => '255M'], Hochladegrenzen::phpIni(25, 40));
    }

    #[Test]
    public function eine_hoehere_grenze_zieht_zip_livewire_und_php_mit_aber_nicht_die_mail(): void
    {
        config(['hochladen.dokument_mb' => 400, 'postfach.hoechstgroesse_mb' => 40]);

        $this->assertSame(400, Hochladegrenzen::mb(Hochladegrenzen::dokument()));
        $this->assertSame(400, Hochladegrenzen::mb(Hochladegrenzen::zip()), 'Eine ZIP-Datei muss mindestens ein ganzes Dokument fassen');
        $this->assertSame(400, Hochladegrenzen::mb(Hochladegrenzen::anfrage()));
        // Mails liest Fundus ganz in den Speicher: Sie folgen der Grenze des Postfachs, nicht der für Dokumente
        $this->assertSame(40, Hochladegrenzen::mb(Hochladegrenzen::mail()));
        $this->assertSame(['upload_max_filesize' => '401M', 'post_max_size' => '405M'], Hochladegrenzen::phpIni());
        $this->assertSame(400 * 1024, Zwischenablage::feld()->getMaxSize());
    }

    #[Test]
    public function unsinnige_werte_werden_begrenzt(): void
    {
        $this->assertSame(1, Hochladegrenzen::mb(Hochladegrenzen::dokument(0)));
        $this->assertSame(Hochladegrenzen::HOECHSTENS_MB, Hochladegrenzen::mb(Hochladegrenzen::dokument(25_000)));
    }

    #[Test]
    public function der_befehl_fuer_das_startskript_gibt_nur_den_wert_aus(): void
    {
        config(['hochladen.dokument_mb' => 300]);

        $this->befehl('upload_max_filesize')->expectsOutput('301M')->assertSuccessful();
        $this->befehl('post_max_size')->expectsOutput('305M')->assertSuccessful();
        $this->befehl('memory_limit')->assertFailed();
    }

    #[Test]
    public function php_im_container_liest_die_grenze_aus_der_umgebung_mit_passender_vorgabe(): void
    {
        $roh = parse_ini_file(base_path('docker/frankenphp/fundus.ini'), false, INI_SCANNER_RAW);
        $this->assertIsArray($roh);
        $this->assertSame('${FUNDUS_PHP_UPLOAD_MAX:-251M}', $roh['upload_max_filesize']);
        $this->assertSame('${FUNDUS_PHP_POST_MAX:-255M}', $roh['post_max_size']);

        // Die Vorgabe hinter ":-" gilt ohne Startskript und muss zur Vorgabe von Fundus passen
        $vorgabe = Hochladegrenzen::phpIni(Hochladegrenzen::VORGABE_MB, Hochladegrenzen::MAIL_VORGABE_MB);
        $this->assertSame(['upload_max_filesize' => '251M', 'post_max_size' => '255M'], $vorgabe);
        $this->assertGreaterThanOrEqual(Hochladegrenzen::mb(Hochladegrenzen::anfrage(Hochladegrenzen::VORGABE_MB, Hochladegrenzen::MAIL_VORGABE_MB)), $this->megabyte($vorgabe['upload_max_filesize']));
        $this->assertGreaterThan($this->megabyte($vorgabe['upload_max_filesize']), $this->megabyte($vorgabe['post_max_size']));
    }

    #[Test]
    public function das_startskript_gibt_beide_werte_an_php(): void
    {
        $skript = (string) file_get_contents(base_path('docker/frankenphp/start.sh'));
        $this->assertStringContainsString('fundus:hochladegrenze upload_max_filesize', $skript);
        $this->assertStringContainsString('fundus:hochladegrenze post_max_size', $skript);
        $this->assertStringContainsString('export FUNDUS_PHP_UPLOAD_MAX FUNDUS_PHP_POST_MAX', $skript);
        $this->assertLessThan(strpos($skript, 'exec frankenphp'), strpos($skript, 'export FUNDUS_PHP_UPLOAD_MAX'));
    }
}
