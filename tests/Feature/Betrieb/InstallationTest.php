<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Betrieb\Erststart;
use App\Betrieb\Installation;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/** Neueinrichtung in einem Schritt (fundus:installieren) und Erststart-Entscheidung */
final class InstallationTest extends TestCase
{
    private string $wurzel;

    private string $quelle;

    private string $ziel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wurzel = sys_get_temp_dir().'/fundus-installation-'.bin2hex(random_bytes(4));
        $this->quelle = $this->wurzel.'/image';
        $this->ziel = $this->wurzel.'/ziel';
        $dateien = new Filesystem;
        $dateien->ensureDirectoryExists($this->quelle.'/docker/postgres');
        $dateien->ensureDirectoryExists($this->quelle.'/docker/ki');
        $dateien->ensureDirectoryExists($this->ziel);
        $dateien->ensureDirectoryExists($this->quelle.'/scripts/deploy');
        $dateien->put($this->quelle.'/scripts/deploy/fundus-aktualisieren.sh', "#!/bin/sh\n");
        $dateien->ensureDirectoryExists($this->quelle.'/scripts/sicherung');
        $dateien->put($this->quelle.'/scripts/sicherung/fundus-sichern.sh', "#!/bin/sh\n");
        $dateien->put($this->quelle.'/scripts/sicherung/fundus-wiederherstellen.sh', "#!/bin/sh\n");
        $dateien->ensureDirectoryExists($this->quelle.'/scripts/betrieb');
        $dateien->put($this->quelle.'/scripts/betrieb/fundus', "#!/bin/sh\n");
        $dateien->put($this->quelle.'/compose.yaml', "name: fundus\n");
        $dateien->put($this->quelle.'/docker/postgres/rollen.sql', '-- rollen');
        $dateien->put($this->quelle.'/docker/ki/modell-laden.sh', "#!/bin/sh\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->wurzel);
        parent::tearDown();
    }

    private function installation(): Installation
    {
        return new Installation(new Filesystem, $this->quelle);
    }

    /** @return array<string, string> */
    private function werte(string $datei = '.env'): array
    {
        $werte = [];
        foreach (explode("\n", (string) file_get_contents($this->ziel.'/'.$datei)) as $zeile) {
            if ($zeile !== '' && $zeile[0] !== '#' && str_contains($zeile, '=')) {
                [$name, $wert] = explode('=', $zeile, 2);
                $werte[$name] = $wert;
            }
        }

        return $werte;
    }

    #[Test]
    public function legt_dateien_und_env_mit_erzeugten_geheimnissen_an(): void
    {
        $this->installation()->einrichten('https://fundus.beispiel.test/', $this->ziel);

        $this->assertFileExists($this->ziel.'/compose.yaml');
        $this->assertDirectoryExists($this->ziel.'/import');
        $this->assertTrue(is_executable($this->ziel.'/fundus'), 'ein Werkzeug für Update und Sicherung (4.12.2026)');
        // Mehr braucht der Serverordner nicht: Abläufe holt ./fundus aus dem Image, Rollen legt migration an
        $this->assertDirectoryDoesNotExist($this->ziel.'/docker');
        foreach (['aktualisieren.sh', 'sichern.sh', 'wiederherstellen.sh'] as $alt) {
            $this->assertFileDoesNotExist($this->ziel.'/'.$alt);
        }

        $werte = $this->werte();
        $this->assertSame('https://fundus.beispiel.test', $werte['APP_URL']);
        $this->assertStringStartsWith('base64:', $werte['APP_KEY']);
        $this->assertSame(32, strlen((string) base64_decode(substr($werte['APP_KEY'], 7), true)));
        $this->assertSame(32, strlen((string) base64_decode(substr($werte['FUNDUS_SUCHWERT_KEY'], 7), true)), 'Suchwert-Schlüssel (E-08)');
        $this->assertNotSame($werte['APP_KEY'], $werte['FUNDUS_SUCHWERT_KEY']);

        // Die Anwendung kennt nur ihr eigenes Kennwort; die Eigentümer-Kennwörter stehen getrennt (E-06, H3)
        $eigentuemer = $this->werte('.env.owner');
        foreach (['POSTGRES_PASSWORD', 'DB_OWNER_PASSWORD', 'DB_SICHERUNG_PASSWORD'] as $name) {
            $this->assertArrayNotHasKey($name, $werte, "{$name} gehört nicht in die .env der Anwendung");
        }
        $kennwoerter = [$werte['DB_PASSWORD'], ...array_map(fn (string $name): string => $eigentuemer[$name], [
            'POSTGRES_PASSWORD', 'DB_OWNER_PASSWORD', 'DB_SICHERUNG_PASSWORD',
        ])];
        foreach ($kennwoerter as $kennwort) {
            $this->assertSame(40, strlen($kennwort));
        }
        $this->assertCount(4, array_unique($kennwoerter), 'Jedes Kennwort ist eigens erzeugt');
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->ziel.'/.env')), -4));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->ziel.'/.env.owner')), -4));
    }

    #[Test]
    public function ueberschreibt_nie_eine_vorhandene_env_und_fasst_dann_nichts_an(): void
    {
        file_put_contents($this->ziel.'/.env', 'APP_KEY=alt');

        try {
            $this->installation()->einrichten('https://fundus.beispiel.test', $this->ziel);
            $this->fail('Erwartet: Abbruch');
        } catch (RuntimeException $fehler) {
            $this->assertStringContainsString('gibt es schon', $fehler->getMessage());
        }

        $this->assertSame('APP_KEY=alt', file_get_contents($this->ziel.'/.env'));
        $this->assertFileDoesNotExist($this->ziel.'/compose.yaml');
    }

    #[Test]
    public function lehnt_eine_ungueltige_adresse_ab(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->installation()->einrichten('fundus.beispiel.test', $this->ziel);
    }

    #[Test]
    public function schreibt_den_gewaehlten_port_in_die_env(): void
    {
        $this->installation()->einrichten('https://fundus.beispiel.test', $this->ziel, 8109);

        $this->assertSame('8109', $this->werte()['FUNDUS_PORT']);
    }

    #[Test]
    public function lehnt_einen_ungueltigen_port_ab(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->installation()->einrichten('https://fundus.beispiel.test', $this->ziel, 80);
    }

    #[Test]
    public function schreibt_die_bind_adresse_und_lehnt_unsinn_ab(): void
    {
        $this->installation()->einrichten('https://fundus.beispiel.test', $this->ziel, null, '192.168.178.205', '192.168.178.10');

        $this->assertSame('192.168.178.205', $this->werte()['FUNDUS_BIND']);
        $this->assertSame('192.168.178.10', $this->werte()['TRUSTED_PROXIES'], 'Mit --bind gilt nur der genannte Proxy (H1)');
        $this->expectException(InvalidArgumentException::class);
        $this->installation()->einrichten('https://fundus.beispiel.test', $this->ziel.'x', null, 'kein-host', '192.168.178.10');
    }

    #[Test]
    public function mit_bind_ist_der_proxy_pflicht(): void
    {
        // Sonst vertraut Fundus jedem Rechner im LAN die weitergereichte Absenderadresse an (H1)
        $this->expectException(InvalidArgumentException::class);

        $this->installation()->einrichten('https://fundus.beispiel.test', $this->ziel, null, '192.168.178.205');
    }

    #[Test]
    public function lehnt_einen_ungueltigen_proxy_ab(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->installation()->einrichten('https://fundus.beispiel.test', $this->ziel, null, '192.168.178.205', '10.0.0.0/99');
    }

    #[Test]
    public function warnt_bei_http(): void
    {
        $ergebnis = $this->installation()->einrichten('http://localhost:8080', $this->ziel);

        $this->assertCount(1, $ergebnis['hinweise']);
    }

    #[Test]
    public function der_cookie_ist_bei_https_standardmaessig_nur_per_https(): void
    {
        // Gleiche Regel wie in config/session.php, aber mit der fertigen Konfiguration statt env()
        $this->assertSame(
            str_starts_with((string) config('app.url'), 'https://'),
            (bool) config('session.secure'),
        );
    }

    #[Test]
    public function erststart_ist_bei_eingerichteter_datenbank_nicht_noetig(): void
    {
        // Die Testdatenbank ist migriert (Eintraege in "migrations")
        $this->assertFalse((new Erststart)->noetig());
    }
}
