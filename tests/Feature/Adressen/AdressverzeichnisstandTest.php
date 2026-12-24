<?php

declare(strict_types=1);

namespace Tests\Feature\Adressen;

use App\Adressen\Adressverzeichnisstand;
use App\Filament\Seiten\Mitglieder\Adressabgleichliste;
use App\Filament\Seiten\Verwaltung\Einrichtung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Stand des Adressverzeichnisses in der Verwaltung (Fachkonzept 18.7, E-55; 30.11.2026) */
final class AdressverzeichnisstandTest extends TestCase
{
    use DatabaseTransactions;
    use MitAdressverzeichnis;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adressverzeichnisEinschalten();
        config(['services.adressverzeichnis.quelle' => 'https://nutzer:geheim@example.org/auszug.jsonl.zst']);
    }

    #[Test]
    public function stand_nennt_was_fehlt_und_was_geladen_ist(): void
    {
        $s = app(Adressverzeichnisstand::class)->stand();
        $this->assertTrue($s['eingeschaltet']);
        $this->assertTrue($s['eingerichtet']);
        $this->assertFalse($s['geladen']);
        $this->assertFalse($s['bereit']);
        $this->assertSame('https://example.org/auszug.jsonl.zst', $s['quelle'], 'ohne Zugangsdaten');
        $this->assertStringContainsString('noch nicht geladen', app(Adressverzeichnisstand::class)->kurz());

        $this->verzeichnis();
        DB::update('UPDATE adressverzeichnis SET hausnummern = 20, lauf_seit = now(), lauf_zeilen = 1500000');
        $s = app(Adressverzeichnisstand::class)->stand();
        $this->assertTrue($s['bereit']);
        $this->assertTrue($s['laeuft']);
        $this->assertFalse($s['haengt']);
        $this->assertSame('Adressverzeichnis: Stand 29.11.2026, 11 Straßen, 20 Hausnummern · lädt gerade (1.500.000 Zeilen gelesen)',
            app(Adressverzeichnisstand::class)->kurz());

        DB::update("UPDATE adressverzeichnis SET lauf_seit = now() - interval '7 hours'");
        $this->assertTrue(app(Adressverzeichnisstand::class)->stand()['haengt']);
    }

    #[Test]
    public function naechster_lauf_ist_heute_nacht_oder_einen_monat_nach_dem_letzten(): void
    {
        $this->travelTo('2026-11-30 12:00:00');
        $this->assertSame('2026-12-01 04:10', $this->naechster());

        $this->verzeichnis();
        DB::update("UPDATE adressverzeichnis SET geladen_am = '2026-11-15 04:30'");
        $this->assertSame('2026-12-16 04:10', $this->naechster());

        config(['services.adressverzeichnis.quelle' => '']);
        $this->assertNull(app(Adressverzeichnisstand::class)->stand()['naechster_lauf']);
    }

    /**
     * Seit 4.12.2026 steht die Adresse des deutschen Auszugs im Code; geladen wird erst, wenn der Verein die
     * Adressprüfung einschaltet. Eine leere ADRESSVERZEICHNIS_QUELLE schaltet das Laden ab.
     */
    #[Test]
    public function geladen_wird_nur_mit_quelle_und_eingeschalteter_pruefung(): void
    {
        $stand = app(Adressverzeichnisstand::class);
        $this->assertTrue($stand->ladenErwuenscht());

        config(['services.adressverzeichnis.quelle' => '']);
        $this->assertFalse($stand->ladenErwuenscht());

        config(['services.adressverzeichnis.quelle' => 'https://example.org/auszug.jsonl.zst']);
        app(Vereinsparameter::class)->festlegen('adresspruefung.aktiv', now()->toDateString(), false, kommentar: 'Test', heute: now()->toDateString());
        $this->assertFalse($stand->ladenErwuenscht());
        $this->assertNull($stand->stand()['naechster_lauf']);
    }

    #[Test]
    public function die_vorgabe_ist_der_deutsche_auszug(): void
    {
        $vorher = getenv('ADRESSVERZEICHNIS_QUELLE');
        putenv('ADRESSVERZEICHNIS_QUELLE');
        unset($_ENV['ADRESSVERZEICHNIS_QUELLE'], $_SERVER['ADRESSVERZEICHNIS_QUELLE']);
        try {
            $config = require base_path('config/services.php');
            $this->assertStringEndsWith('/europe/germany/photon-dump-germany-1.0-latest.jsonl.zst', (string) $config['adressverzeichnis']['quelle']);
        } finally {
            if ($vorher !== false) {
                putenv("ADRESSVERZEICHNIS_QUELLE={$vorher}");
                $_ENV['ADRESSVERZEICHNIS_QUELLE'] = $_SERVER['ADRESSVERZEICHNIS_QUELLE'] = $vorher;
            }
        }
    }

    #[Test]
    public function einrichtung_und_adressabgleich_zeigen_den_stand(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Vorsitz);
        $this->verzeichnis();
        DB::update("UPDATE adressverzeichnis SET lauf_fehler = 'Herunterladen gescheitert (Status 22).', lauf_fehler_am = now()");

        Livewire::withQueryParams(['reiter' => 'verein'])->test(Einrichtung::class)
            ->assertDontSee('Adressverzeichnis: Stand');
        Livewire::withQueryParams(['reiter' => 'mitglieder'])->test(Einrichtung::class)
            ->assertSee('Adressverzeichnis: Stand')
            ->assertSeeText('Adressprüfung: bereit')
            ->assertSeeText('Karte vom 29.11.2026')
            ->assertSeeText('11 Straßen')
            ->assertSeeText('Herunterladen gescheitert (Status 22).');

        Livewire::test(Adressabgleichliste::class)
            ->assertSeeText('Adressverzeichnis: Stand 29.11.2026, 11 Straßen, 0 Hausnummern · letzter Ladeversuch gescheitert');
    }

    private function naechster(): ?string
    {
        $lauf = app(Adressverzeichnisstand::class)->stand()['naechster_lauf'];

        return $lauf === null ? null : substr(str_replace('T', ' ', $lauf), 0, 16);
    }
}
