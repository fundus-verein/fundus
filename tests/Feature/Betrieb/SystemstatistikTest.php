<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Betrieb\Systemstatistik;
use App\Filament\Seiten\Berichte\Systemstatistikseite;
use App\Filament\Seiten\Verwaltung\Sicherung;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Berichte › System (24.11.2026): Dokumente, Mails, Speicherplatz, Datenbestand */
final class SystemstatistikTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function die_statistik_zaehlt_dokumente_nach_dateityp(): void
    {
        $vorher = (int) DB::table('dokument_version')->where('mime', 'application/pdf')->count();
        $dokument = (int) Kontextpflicht::testaufbau(fn () => DB::table('dokument')->insertGetId(['titel' => 'Test', 'eingangsweg' => 'Upload', 'eingangsdatum' => '2026-11-24']));
        Kontextpflicht::testaufbau(fn () => DB::table('dokument_version')->insert(['dokument_id' => $dokument, 'nummer' => 1, 'dateiname' => 'a.pdf', 'mime' => 'application/pdf',
            'groesse' => 2 * 1048576, 'sha256' => str_repeat('a', 64), 'seitenzahl' => 3]));

        $tabelle = app(Systemstatistik::class)->bericht('2026-11-24')->tabellen[0];
        $pdf = collect($tabelle->zeilen)->first(fn (array $zeile): bool => $zeile[0] === 'PDF');

        $this->assertNotNull($pdf);
        $this->assertSame($vorher + 1, $pdf[2], 'Versionen');
        $this->assertGreaterThanOrEqual(2.0, $pdf[4], 'MB');
        $this->assertSame('Gesamt', $tabelle->zeilen[count($tabelle->zeilen) - 1][0]);
    }

    #[Test]
    public function die_seite_sieht_nur_wer_auch_die_sicherung_sieht(): void
    {
        $this->anmelden(Rolle::Administrator);
        Livewire::test(Systemstatistikseite::class)->assertOk()
            ->assertSee('Dokumente nach Dateityp')->assertSee('Speicherplatz')->assertSee('E-Mails und Briefe');

        foreach ([Rolle::Kasse, Rolle::Schriftfuehrung, Rolle::Mitgliederverwaltung] as $rolle) {
            $this->anmelden($rolle);
            $this->assertSame(Sicherung::canAccess(), Systemstatistikseite::canAccess(), $rolle->value);
        }
    }

    #[Test]
    public function die_statistik_laesst_sich_wie_jeder_bericht_herunterladen(): void
    {
        $this->anmelden(Rolle::Administrator);
        Livewire::test(Systemstatistikseite::class)->assertActionEnabled('xlsx')->callAction('xlsx')->assertNotNotified()->assertFileDownloaded();

        // Exportprotokoll wie bei allen Berichten (Fachkonzept 10.14), Berichtsart „system“
        $this->assertSame(['system', 'xlsx'], array_values((array) DB::selectOne('select art, format from bericht_export order by id desc limit 1')));
    }
}
