<?php

declare(strict_types=1);

namespace Tests\Feature\Adressen;

use App\Adressen\Adressverzeichnisladung;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * Laden des Adressverzeichnisses aus dem Photon-Auszug (Fachkonzept 18.7, E-55): Bestände A und B, Umschalten erst
 * nach vollständigem Laden, Hausnummern als Text.
 */
final class AdressverzeichnisladungTest extends TestCase
{
    use DatabaseTransactions;

    private string $datei;

    protected function setUp(): void
    {
        parent::setUp();
        $this->datei = tempnam(sys_get_temp_dir(), 'auszug').'.jsonl';

        // Jeder Test beginnt ohne geladenes Verzeichnis (die Transaktion stellt den Stand danach wieder her)
        DB::update('UPDATE adressverzeichnis SET aktiv = NULL, geladen_am = NULL, lauf_fehler = NULL, lauf_fehler_am = NULL');
        DB::select("SELECT adressverzeichnis_leeren('a'), adressverzeichnis_leeren('b')");
    }

    protected function tearDown(): void
    {
        @unlink($this->datei);
        parent::tearDown();
    }

    #[Test]
    public function laedt_strassen_mit_hausnummern_und_schaltet_um(): void
    {
        $this->auszug('2026-11-29T00:03:24.000+00:00', [
            self::strasse('68199', 'Mannheim', 'Neckarau', 'Trützschlerstraße'),
            self::haus('68199', 'Mannheim', 'Neckarau', 'Trützschlerstraße', '23'),
            self::haus('68199', 'Mannheim', 'Neckarau', 'Trützschlerstraße', '5 A'),
            self::haus('68199', 'Mannheim', 'Neckarau', 'Trützschlerstraße', '7;9'),
            self::haus('68199', 'Mannheim', 'Neckarau', 'Trützschlerstraße', '23'),
            self::strasse('68159', 'Mannheim', null, 'Q 7'),
            // ohne Postleitzahl, im Ausland, kein Ort: bleiben draußen
            self::haus('', 'Mannheim', null, 'Ohneplatz', '1'),
            self::haus('68159', 'Mannheim', null, 'Auslandsweg', '1', 'fr'),
            '{"type":"Place","content":[{"country_code":"de","address_type":"other","name":{"name":"Luisenpark"}}]}',
        ]);

        $ergebnis = app(Adressverzeichnisladung::class)->laden($this->datei);

        $this->assertSame(['bestand' => 'a', 'stand' => '2026-11-29', 'strassen' => 2, 'hausnummern' => 4], array_diff_key($ergebnis, ['zeilen' => 0]));
        $this->assertSame('23,5a,7,9', $this->hausnummern('Trützschlerstraße'));
        $this->assertSame('', $this->hausnummern('Q 7'));
        $this->assertSame('truetzschlerstrasse', DB::scalar("SELECT schluessel FROM adressverzeichnis_strasse WHERE name = 'Trützschlerstraße'"));

        $stand = DB::selectOne('SELECT aktiv, stand, strassen, hausnummern, lauf_seit, lauf_fehler FROM adressverzeichnis');
        $this->assertSame('a', $stand->aktiv);
        $this->assertSame('2026-11-29', $stand->stand);
        $this->assertNull($stand->lauf_seit);
        $this->assertNull($stand->lauf_fehler);
        $this->assertSame(0, DB::table('adressverzeichnis_ladung')->count());
    }

    /**
     * Über eine Adresse liest Fundus aus einem eigenen Prozess (curl, bei .zst dazu zstd) statt aus einer Datei. Die
     * Hauptinstallation scheiterte daran mit „fgets(): … Bad file descriptor“ (30.11.2026): PHP las aus dem Ende
     * der Röhre, in das der Prozess schreibt. curl kann auch file://, darum geht der Test ohne Netz.
     */
    #[Test]
    public function laedt_ueber_eine_adresse_aus_dem_prozess(): void
    {
        $this->auszug('2026-11-29T00:03:24.000+00:00', [
            self::haus('68199', 'Mannheim', 'Neckarau', 'Trützschlerstraße', '23'),
        ]);

        $ergebnis = app(Adressverzeichnisladung::class)->laden('file://'.$this->datei);

        $this->assertSame(1, $ergebnis['strassen']);
        $this->assertSame('23', $this->hausnummern('Trützschlerstraße'));
    }

    /**
     * Wie auf dem Server: ein mit zstd gepackter Auszug, einmal als Datei (zstd allein) und einmal über eine Adresse
     * (curl | zstd). zstd steht im Image, in der CI und in der Entwicklungsumgebung.
     */
    #[Test]
    public function laedt_einen_gepackten_auszug_als_datei_und_ueber_eine_adresse(): void
    {
        $this->auszug('2026-11-29T00:03:24.000+00:00', [
            self::strasse('68159', 'Mannheim', null, 'Q 7'),
            self::haus('68199', 'Mannheim', 'Neckarau', 'Trützschlerstraße', '23'),
            self::haus('68199', 'Mannheim', 'Neckarau', 'Trützschlerstraße', '25'),
        ]);
        $gepackt = $this->datei.'.zst';
        exec('zstd -q -f '.escapeshellarg($this->datei).' -o '.escapeshellarg($gepackt).' 2>&1', $ausgabe, $ergebnis);
        $this->assertSame(0, $ergebnis, 'zstd fehlt: '.implode("\n", $ausgabe));

        try {
            $datei = app(Adressverzeichnisladung::class)->laden($gepackt);
            $adresse = app(Adressverzeichnisladung::class)->laden('file://'.$gepackt);
        } finally {
            @unlink($gepackt);
        }

        $this->assertSame(['a', '2026-11-29', 2, 2], [$datei['bestand'], $datei['stand'], $datei['strassen'], $datei['hausnummern']]);
        $this->assertSame(['b', '2026-11-29', 2, 2], [$adresse['bestand'], $adresse['stand'], $adresse['strassen'], $adresse['hausnummern']]);
        $this->assertSame('23,25', $this->hausnummern('Trützschlerstraße'));
    }

    /** Eine kaputte .zst-Datei (abgebrochener Download) bricht den Lauf ab, statt einen kleinen Bestand gelten zu lassen */
    #[Test]
    public function ein_kaputter_gepackter_auszug_ist_ein_fehler(): void
    {
        $gepackt = $this->datei.'.zst';
        file_put_contents($gepackt, "kein zstd\n");
        try {
            $this->expectExceptionMessageMatches('/zstd|unknown|format/i');
            app(Adressverzeichnisladung::class)->laden($gepackt);
        } finally {
            @unlink($gepackt);
        }
    }

    #[Test]
    public function ein_abgebrochener_download_ist_ein_fehler_mit_meldung(): void
    {
        $this->expectExceptionMessageMatches('/curl/i');
        app(Adressverzeichnisladung::class)->laden('file:///gibt/es/nicht.jsonl');
    }

    #[Test]
    public function der_naechste_lauf_fuellt_den_anderen_bestand_und_leert_den_alten(): void
    {
        $this->auszug(null, [self::haus('68199', 'Mannheim', null, 'Alte Straße', '1')]);
        app(Adressverzeichnisladung::class)->laden($this->datei);

        $this->auszug(null, [self::haus('68199', 'Mannheim', null, 'Neue Straße', '2')]);
        $ergebnis = app(Adressverzeichnisladung::class)->laden($this->datei);

        $this->assertSame('b', $ergebnis['bestand']);
        $this->assertSame('b', DB::scalar('SELECT aktiv FROM adressverzeichnis'));
        $this->assertSame(0, DB::table('adressverzeichnis_strasse_a')->count());
        $this->assertSame(['Neue Straße'], DB::table('adressverzeichnis_strasse_b')->pluck('name')->all());
    }

    #[Test]
    public function ein_gescheiterter_lauf_laesst_den_geltenden_bestand_stehen(): void
    {
        $this->auszug(null, [self::haus('68199', 'Mannheim', null, 'Alte Straße', '1')]);
        app(Adressverzeichnisladung::class)->laden($this->datei);

        $this->auszug(null, ['{"type":"Place","content":[{"country_code":"de","address_type":"other"}]}']);
        try {
            app(Adressverzeichnisladung::class)->laden($this->datei);
            $this->fail('Ein leerer Auszug darf nicht umschalten.');
        } catch (RuntimeException $fehler) {
            $this->assertStringContainsString('keine Straße', $fehler->getMessage());
        }

        $stand = DB::selectOne('SELECT aktiv, lauf_seit, lauf_fehler FROM adressverzeichnis');
        $this->assertSame('a', $stand->aktiv);
        $this->assertNull($stand->lauf_seit);
        $this->assertStringContainsString('keine Straße', $stand->lauf_fehler);
        $this->assertSame(['Alte Straße'], DB::table('adressverzeichnis_strasse')->where('bestand', 'a')->pluck('name')->all());
    }

    #[Test]
    public function den_geltenden_bestand_leert_auch_die_funktion_nicht(): void
    {
        $this->auszug(null, [self::haus('68199', 'Mannheim', null, 'Alte Straße', '1')]);
        app(Adressverzeichnisladung::class)->laden($this->datei);

        $this->expectExceptionMessage('Der geltende Bestand wird nicht geleert.');
        DB::select("SELECT adressverzeichnis_leeren('a')");
    }

    #[Test]
    public function eine_fehlende_datei_ist_ein_fehler_mit_meldung(): void
    {
        $this->expectExceptionMessage('nicht lesbar');
        app(Adressverzeichnisladung::class)->laden('/gibt/es/nicht.jsonl');
    }

    #[Test]
    public function der_befehl_tut_ohne_quelle_nichts(): void
    {
        config(['services.adressverzeichnis.quelle' => '']);

        $this->befehl('fundus:adressverzeichnis-laden')->expectsOutputToContain('Kein Adressverzeichnis eingerichtet')->assertSuccessful();
    }

    #[Test]
    public function der_befehl_laedt_nur_wenn_faellig(): void
    {
        $this->auszug(null, [self::haus('68199', 'Mannheim', null, 'Alte Straße', '1')]);
        config(['services.adressverzeichnis.quelle' => $this->datei]);

        $this->befehl('fundus:adressverzeichnis-laden --wenn-faellig')->expectsOutputToContain('Bestand A gilt: 1 Straßen, 1 Hausnummern')->assertSuccessful();
        $this->befehl('fundus:adressverzeichnis-laden --wenn-faellig')->expectsOutputToContain('aktuell')->assertSuccessful();

        $this->travel(32)->days();
        $this->befehl('fundus:adressverzeichnis-laden --wenn-faellig')->expectsOutputToContain('Bestand B gilt')->assertSuccessful();
    }

    #[Test]
    public function zugangsdaten_in_der_adresse_werden_nicht_gespeichert(): void
    {
        $this->assertSame('https://example.org/a.jsonl.zst', Adressverzeichnisladung::ohneZugangsdaten('https://nutzer:geheim@example.org/a.jsonl.zst'));
    }

    private function befehl(string $befehl): PendingCommand
    {
        $lauf = $this->artisan($befehl);
        $this->assertInstanceOf(PendingCommand::class, $lauf);

        return $lauf;
    }

    /** @param  list<string>  $zeilen */
    private function auszug(?string $zeit, array $zeilen): void
    {
        $kopf = json_encode(['type' => 'NominatimDumpFile', 'content' => ['version' => '0.1.0', 'data_timestamp' => $zeit]]);
        file_put_contents($this->datei, implode("\n", [$kopf, '{"type":"CountryInfo","content":[]}', ...$zeilen])."\n");
    }

    private function hausnummern(string $strasse): string
    {
        return (string) DB::scalar('SELECT hausnummern FROM adressverzeichnis_strasse WHERE name = ?', [$strasse]);
    }

    private static function strasse(string $plz, string $ort, ?string $teil, string $name): string
    {
        return self::ort(['address_type' => 'street', 'name' => ['name' => $name], 'postcode' => $plz], $ort, $teil);
    }

    private static function haus(string $plz, string $ort, ?string $teil, string $strasse, string $nummer, string $land = 'de'): string
    {
        return self::ort(['address_type' => 'house', 'housenumber' => $nummer, 'postcode' => $plz, 'address' => ['street' => $strasse]], $ort, $teil, $land);
    }

    /** @param  array<string, mixed>  $ort */
    private static function ort(array $ort, string $stadt, ?string $teil, string $land = 'de'): string
    {
        $ort['country_code'] = $land;
        $ort['address'] = ($ort['address'] ?? []) + ['city' => $stadt] + ($teil !== null ? ['suburb' => $teil] : []);
        $ort['centroid'] = [8.47, 49.45];

        return (string) json_encode(['type' => 'Place', 'content' => [$ort]], JSON_UNESCAPED_UNICODE);
    }
}
