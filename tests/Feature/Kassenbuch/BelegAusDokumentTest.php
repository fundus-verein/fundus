<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Geschaeftsjahre;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** „Beleg erfassen“ mit einem Dokument, das schon in Fundus liegt (10.6, 23.11.2026). Daten erfunden. */
final class BelegAusDokumentTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $jahr;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
    }

    private function dokument(string $titel, ?string $art = null): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'bad');
        file_put_contents($pfad, "%PDF-1.4\n% {$titel}\n%%EOF\n");
        try {
            return app(Dokumente::class)->ablegen($pfad, $titel.'.pdf', $titel, Eingangsweg::Upload, '2027-03-01', $art);
        } finally {
            unlink($pfad);
        }
    }

    #[Test]
    public function ein_dokument_aus_dem_eingang_wird_beleg_und_bekommt_die_art(): void
    {
        $this->anmelden(Rolle::Kasse);
        $id = $this->dokument('Rechnung aus dem Eingang');

        $beleg = app(Belege::class)->ausDokumentAnlegen($this->jahr, 'rechnung', '2027-03-01', $id, 'Bäckerei Beispiel', '12.50');

        $this->assertSame($id, (int) DB::table('beleg')->where('id', $beleg)->value('dokument_id'));
        $this->assertSame(['rechnung', 'klassifiziert'], array_values((array) DB::table('dokument')->where('id', $id)->select('dokumentklasse', 'status')->first()));
    }

    #[Test]
    public function ein_dokument_mit_beleg_wird_nicht_noch_einmal_beleg(): void
    {
        $this->anmelden(Rolle::Kasse);
        $id = $this->dokument('Quittung', 'quittung');
        app(Belege::class)->ausDokumentAnlegen($this->jahr, 'quittung', '2027-03-01', $id);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('schon einen Beleg');
        app(Belege::class)->ausDokumentAnlegen($this->jahr, 'quittung', '2027-03-02', $id);
    }

    #[Test]
    public function der_dialog_nimmt_ein_vorhandenes_dokument_statt_einer_datei(): void
    {
        $this->anmelden(Rolle::Kasse);
        $id = $this->dokument('Getränkemarkt Mai');

        Livewire::test(Belegliste::class)
            ->mountAction(TestAction::make('anlegen')->table())
            ->setActionData(['dokument_id' => $id])
            ->assertFormFieldHidden('datei')
            ->setActionData([
                'geschaeftsjahr_id' => $this->jahr,
                'belegart' => 'quittung',
                'belegdatum' => '2027-03-01',
                'betrag' => '23,40',
                'dokument_id' => $id,
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Beleg angelegt');

        $this->assertSame(1, DB::table('beleg')->where('dokument_id', $id)->count());
    }
}
