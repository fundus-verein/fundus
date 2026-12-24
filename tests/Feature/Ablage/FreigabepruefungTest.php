<?php

declare(strict_types=1);

namespace Tests\Feature\Ablage;

use App\Ablage\AblageNichtErreichbar;
use App\Ablage\Freigabepruefung;
use App\Ablage\RcloneKennwort;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Verwaltung\Sicherung;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Freigabeprüfung der externen Ablage (18.5, 25.11.2026): Fundus liest die Rechte der Nextcloud-Freigaben
 * mit PROPFIND und gibt Hinweise. Die Nextcloud ist hier ein Http::fake; geprüft wird auch, dass nur PROPFIND
 * gesendet wird, also nichts angelegt oder gelöscht.
 */
final class FreigabepruefungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const array UMGEBUNG = [
        'RCLONE_CONFIG_NEXTCLOUD_TYPE' => 'webdav',
        'RCLONE_CONFIG_NEXTCLOUD_URL' => 'https://cloud.example.org/remote.php/dav/files/fundus',
        'RCLONE_CONFIG_NEXTCLOUD_USER' => 'fundus',
        'RCLONE_CONFIG_NEXTCLOUD_PASS' => 'verschleiert',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::UMGEBUNG as $name => $wert) {
            putenv("{$name}={$wert}");
        }
        config(['ablage.ziele' => ['dokumente' => 'nextcloud:Fundus/Dokumente', 'export' => 'nextcloud:Fundus/Export', 'import' => 'nextcloud:Fundus/Import']]);
        $this->app->instance(RcloneKennwort::class, new class extends RcloneKennwort
        {
            public function entschleiern(string $verschleiert): string
            {
                return $verschleiert === 'verschleiert' ? 'app-kennwort' : throw new AblageNichtErreichbar('kaputt');
            }
        });
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::UMGEBUNG) as $name) {
            putenv($name);
        }
        putenv('RCLONE_CONFIG_SFTP_TYPE');
        parent::tearDown();
    }

    #[Test]
    public function passende_freigaben_ergeben_ok_und_es_wird_nur_gelesen(): void
    {
        $this->nextcloud(['Dokumente' => [5, 'verein'], 'Export' => [5, 'verein'], 'Import' => [15, 'verein']]);

        $ergebnisse = app(Freigabepruefung::class)->allePruefen();

        $this->assertSame(['ok', 'ok', 'ok'], array_column($ergebnisse, 'ergebnis'));
        $this->assertSame('Lesen, Erstellen', $ergebnisse['dokumente']['rechte']);
        $this->assertSame(3, (int) DB::table('ablage_pruefung')->count());
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r): bool => $r->method() === 'PROPFIND' && $r->hasHeader('Depth', '0')
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('fundus:app-kennwort'))
            && $r->url() === 'https://cloud.example.org/remote.php/dav/files/fundus/Fundus/Dokumente');
        Http::assertNotSent(fn (Request $r): bool => $r->method() !== 'PROPFIND');
    }

    #[Test]
    public function zu_viele_und_zu_wenige_rechte_werden_benannt(): void
    {
        // Dokumente: Bearbeiten und Löschen zu viel; Export: Erstellen fehlt; Import: Löschen fehlt
        $this->nextcloud(['Dokumente' => [15, 'verein'], 'Export' => [1, 'verein'], 'Import' => [7, 'verein']]);

        $e = app(Freigabepruefung::class)->allePruefen();

        $this->assertSame('falsch', $e['dokumente']['ergebnis']);
        $this->assertStringContainsString('„Bearbeiten“ und „Löschen“', $e['dokumente']['meldung']);
        $this->assertSame('Lesen, Erstellen, Bearbeiten, Löschen', $e['dokumente']['rechte']);
        $this->assertSame('falsch', $e['export']['ergebnis']);
        $this->assertStringContainsString('„Erstellen“ anhaken', $e['export']['meldung']);
        $this->assertSame('falsch', $e['import']['ergebnis']);
        $this->assertStringContainsString('„Löschen“ anhaken', $e['import']['meldung']);
        $this->assertSame(3, app(Freigabepruefung::class)->anzahlFalsch());
    }

    #[Test]
    public function eigener_ordner_des_ablagekontos_ist_falsch_teilen_nur_ein_hinweis(): void
    {
        $this->nextcloud(['Dokumente' => [31, 'fundus'], 'Export' => [21, 'verein'], 'Import' => [31, 'fundus']]);

        $e = app(Freigabepruefung::class)->allePruefen();

        $this->assertSame('falsch', $e['dokumente']['ergebnis']);
        $this->assertStringContainsString('gehört dem Ablagekonto selbst', $e['dokumente']['meldung']);
        $this->assertSame('hinweis', $e['export']['ergebnis']);
        // Im Import-Ordner darf Fundus ohnehin alles: eigener Ordner ist dort kein Fehler
        $this->assertSame('hinweis', $e['import']['ergebnis']);
    }

    #[Test]
    public function buchstaben_am_freigabeordner_sind_kein_fehlalarm(): void
    {
        // So antwortet Nextcloud 31 für eine Freigabe „nur Erstellen“: D und NV stehen am Freigabeordner immer in
        // oc:permissions, maßgeblich ist ocs:share-permissions (Hauptinstallation, 25.11.2026)
        Http::fake(['*' => Http::response($this->antwort(5, 'verein', 'SMGDNVCK'), 207)]);

        $e = app(Freigabepruefung::class)->pruefen('dokumente');

        $this->assertSame(['ergebnis' => 'ok', 'rechte' => 'Lesen, Erstellen'], array_intersect_key($e, ['ergebnis' => 1, 'rechte' => 1]));
        Http::assertSent(fn (Request $r): bool => str_contains($r->body(), '<ocs:share-permissions/>'));
    }

    #[Test]
    public function ohne_share_permissions_ist_eine_freigabe_nur_ungefaehr_pruefbar(): void
    {
        Http::fake([
            '*/Fundus/Dokumente' => Http::response($this->antwort(null, 'verein', 'SMGDNVCK'), 207),
            '*/Fundus/Export' => Http::response($this->antwort(null, 'verein', 'SMGDNV'), 207),
            '*/Fundus/Import' => Http::response($this->antwort(null, 'verein', 'SMGDNVCK'), 207),
        ]);

        $e = app(Freigabepruefung::class)->allePruefen();

        // D und NV zählen nicht: kein „zu viel“, aber auch kein „passt“
        $this->assertSame('nicht_pruefbar', $e['dokumente']['ergebnis']);
        $this->assertSame('Lesen, Erstellen', $e['dokumente']['rechte']);
        $this->assertStringContainsString('meldet diese Nextcloud nicht', $e['dokumente']['meldung']);
        // Fehlt „Erstellen“, ist das auch ohne Freigabe-Rechte sicher falsch
        $this->assertSame('falsch', $e['export']['ergebnis']);
        $this->assertSame('nicht_pruefbar', $e['import']['ergebnis']);
    }

    #[Test]
    public function ohne_share_permissions_gelten_bei_eigenem_speicher_alle_buchstaben(): void
    {
        // Kein S und kein M: kein Freigabeordner, die Buchstaben sind dann genau
        Http::fake(['*' => Http::response($this->antwort(null, 'verein', 'GDNVCK'), 207)]);

        $e = app(Freigabepruefung::class)->pruefen('dokumente');

        $this->assertSame('falsch', $e['ergebnis']);
        $this->assertSame('Lesen, Erstellen, Bearbeiten, Löschen', $e['rechte']);
    }

    #[Test]
    public function http_fehler_ergeben_verstaendliche_hinweise_ohne_adresse(): void
    {
        Http::fake([
            '*/Fundus/Dokumente' => Http::response('', 401),
            '*/Fundus/Export' => Http::response('', 404),
            '*/Fundus/Import' => Http::response('', 503),
        ]);

        $e = app(Freigabepruefung::class)->allePruefen();

        $this->assertSame('falsch', $e['dokumente']['ergebnis']);
        $this->assertStringContainsString('App-Kennwort', $e['dokumente']['meldung']);
        $this->assertSame('falsch', $e['export']['ergebnis']);
        $this->assertStringContainsString('Freigabe angenommen', $e['export']['meldung']);
        $this->assertSame('nicht_erreichbar', $e['import']['ergebnis']);
        foreach ($e as $ergebnis) {
            $this->assertStringNotContainsString('cloud.example.org', $ergebnis['meldung']);
        }
        // Nicht erreichbar ist kein Fall für die Arbeitsliste, das meldet „Ablage gestört“ nach 24 Stunden
        $this->assertSame(2, app(Freigabepruefung::class)->anzahlFalsch());
    }

    #[Test]
    public function andere_ziele_sind_nicht_pruefbar_ordner_werden_angesehen(): void
    {
        Http::fake();
        putenv('RCLONE_CONFIG_SFTP_TYPE=sftp');
        $ordner = sys_get_temp_dir().'/fundus-freigabe-'.bin2hex(random_bytes(4));
        mkdir($ordner);
        config(['ablage.ziele' => ['dokumente' => 'sftp:ablage', 'export' => $ordner, 'import' => $ordner.'/fehlt']]);

        $e = app(Freigabepruefung::class)->allePruefen();
        rmdir($ordner);

        $this->assertSame('nicht_pruefbar', $e['dokumente']['ergebnis']);
        $this->assertStringContainsString('„sftp“', $e['dokumente']['meldung']);
        $this->assertSame('nicht_pruefbar', $e['export']['ergebnis']);
        $this->assertSame('falsch', $e['import']['ergebnis']);
        Http::assertNothingSent();
    }

    #[Test]
    public function befehl_meldet_falsche_freigabe_mit_fehlercode(): void
    {
        $this->nextcloud(['Dokumente' => [15, 'verein'], 'Export' => [5, 'verein'], 'Import' => [15, 'verein']]);

        $this->befehl()
            ->expectsOutputToContain('✖ Dokumentablage: Die Freigabe erlaubt auch')
            ->expectsOutputToContain('✔ Vereins-Export: Freigabe passt')
            ->assertFailed();
    }

    #[Test]
    public function ohne_ziel_tut_der_befehl_nichts(): void
    {
        Http::fake();
        config(['ablage.ziele' => ['dokumente' => null, 'export' => '', 'import' => null]]);

        $this->befehl()->expectsOutputToContain('Keine externe Ablage eingerichtet')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame(0, (int) DB::table('ablage_pruefung')->count());
    }

    #[Test]
    public function sicherung_zeigt_freigabe_knopf_prueft_arbeitsliste_zaehlt(): void
    {
        $user = $this->anmelden(Rolle::Administrator);
        $this->nextcloud(['Dokumente' => [13, 'verein'], 'Export' => [5, 'verein'], 'Import' => [15, 'verein']]);

        Livewire::test(Sicherung::class)
            ->assertSee('Noch nicht geprüft.')
            ->callAction('freigabenPruefen')
            ->assertNotified('Eine Freigabe ist falsch')
            ->assertSee('Freigabe passt: Fundus kann neue Dateien anlegen')
            ->assertSee('Rechte: Lesen, Erstellen, Löschen');

        $this->assertContains(['titel' => 'Ablage-Freigabe falsch', 'anzahl' => 1, 'url' => Sicherung::getUrl()], Arbeitslisten::fuer($user->id));
    }

    #[Test]
    public function ein_abgeschaltetes_ziel_zaehlt_nicht_mehr(): void
    {
        DB::table('ablage_pruefung')->insert(['art' => 'export', 'ergebnis' => 'falsch', 'meldung' => 'alt']);
        $this->assertSame(1, app(Freigabepruefung::class)->anzahlFalsch());

        config(['ablage.ziele.export' => null]);
        $this->assertSame(0, app(Freigabepruefung::class)->anzahlFalsch());
    }

    private function befehl(): PendingCommand
    {
        $lauf = $this->artisan('fundus:ablage-pruefen');
        $this->assertInstanceOf(PendingCommand::class, $lauf);

        return $lauf;
    }

    /** @param  array<string, array{0: int, 1: string}>  $ordner  Ordnername => [share-permissions, Besitzer] */
    private function nextcloud(array $ordner): void
    {
        $antworten = [];
        foreach ($ordner as $name => [$rechte, $besitzer]) {
            $antworten["*/Fundus/{$name}"] = Http::response($this->antwort($rechte, $besitzer, 'SMGDNVCK'), 207);
        }
        Http::fake($antworten);
    }

    /**
     * Antwort einer Nextcloud auf PROPFIND mit Tiefe 0, wie sie für einen freigegebenen Ordner kommt. Sabre vergibt
     * für unbekannte Namensräume eigene Kürzel (x1:), darum liest Fundus über den Namensraum, nicht über das Kürzel.
     */
    private function antwort(?int $rechte, string $besitzer, string $buchstaben): string
    {
        $freigabe = $rechte === null ? '' : "<x1:share-permissions>{$rechte}</x1:share-permissions>";
        $fehlt = $rechte === null ? '<d:propstat><d:prop><x1:share-permissions/></d:prop><d:status>HTTP/1.1 404 Not Found</d:status></d:propstat>' : '';

        return <<<XML
            <?xml version="1.0"?>
            <d:multistatus xmlns:d="DAV:" xmlns:s="http://sabredav.org/ns" xmlns:oc="http://owncloud.org/ns" xmlns:nc="http://nextcloud.org/ns" xmlns:x1="http://open-collaboration-services.org/ns">
              <d:response>
                <d:href>/remote.php/dav/files/fundus/Fundus/</d:href>
                <d:propstat>
                  <d:prop><d:resourcetype><d:collection/></d:resourcetype><oc:permissions>{$buchstaben}</oc:permissions>{$freigabe}<oc:owner-id>{$besitzer}</oc:owner-id></d:prop>
                  <d:status>HTTP/1.1 200 OK</d:status>
                </d:propstat>
                {$fehlt}
              </d:response>
            </d:multistatus>
            XML;
    }
}
