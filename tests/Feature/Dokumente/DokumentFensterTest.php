<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Eingangsweg;
use App\Dokumente\Sammelablage;
use App\Filament\Dokumentvorschau;
use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Postfach\Testmail;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Dokumente im Fundus-Betrachter über der Seite (Concerns\ZeigtDokument, 4.12.2026, B1): Antragsakte, Anhänge einer
 * Nachricht, Formular-Anlagen, Belege … öffnen dieselbe Vorschau wie Dokumente › Ansehen statt der rohen Datei im Tab.
 * Daten erfunden.
 */
final class DokumentFensterTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private string $pfad = '';

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        $this->travelTo('2027-02-10 10:00');
        $this->anmelden(Rolle::Schriftfuehrung, Rolle::Kasse);
    }

    protected function tearDown(): void
    {
        @unlink($this->pfad);
        parent::tearDown();
    }

    private function mailAblegen(): int
    {
        $this->pfad = (string) tempnam(sys_get_temp_dir(), 'eml');
        file_put_contents($this->pfad, Testmail::roh(von: 'Druckerei Beispiel <buchhaltung@example.org>', betreff: 'Angebot Flyer',
            messageId: '<angebot-1@example.org>', text: 'Guten Tag, anbei unser Angebot.'));
        app(Sammelablage::class)->ablegen([['pfad' => $this->pfad, 'name' => 'Angebot.eml']], Eingangsweg::Upload, '2027-02-10');

        return (int) DB::table('eingangsmail')->where('message_id', 'angebot-1@example.org')->value('dokument_id');
    }

    #[Test]
    public function eine_mail_zeigt_sich_lesbar_statt_als_download(): void
    {
        $dokument = $this->mailAblegen();

        Livewire::test(Belegliste::class)
            ->mountAction('dokumentFenster', ['dokument' => $dokument])
            ->assertMountedActionModalSee(['Angebot Flyer', 'anbei unser Angebot', 'buchhaltung@example.org'])
            ->assertMountedActionModalDontSee('keine Vorschau');
    }

    #[Test]
    public function ein_unbekanntes_dokument_zeigt_nichts(): void
    {
        $this->assertNull(Dokumentvorschau::eintrag(999999));

        Livewire::test(Belegliste::class)
            ->mountAction('dokumentFenster', ['dokument' => 999999])
            ->assertMountedActionModalSee('nicht sichtbar');
    }

    #[Test]
    public function der_link_in_blade_oeffnet_das_fenster_der_seite(): void
    {
        $this->assertSame('wire:click.prevent="mountAction(\'dokumentFenster\', { dokument: 7 })"', (string) Dokumentvorschau::klick(7));
    }
}
