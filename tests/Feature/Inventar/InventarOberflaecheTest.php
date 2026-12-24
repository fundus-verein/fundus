<?php

declare(strict_types=1);

namespace Tests\Feature\Inventar;

use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Vereinsleben\Anschaffungsliste;
use App\Filament\Seiten\Vereinsleben\Bestandsbestaetigungsliste;
use App\Filament\Seiten\Vereinsleben\Bestandsliste;
use App\Filament\Seiten\Vereinsleben\Inventarliste;
use App\Inventar\Inventarverzeichnis;
use App\Inventar\Verbleib;
use App\Models\Inventargegenstand;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Vereinsleben › Inventar, Bestandsbestätigung und Druckliste; Arbeitslisten der Startseite.
 */
final class InventarOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string PDF = "%PDF-1.4\n% Leihvertrag\n%%EOF\n";

    private int $schule;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        Storage::fake('local');
        $this->schule = app(Partnerverwaltung::class)->organisationAnlegen('2020-01-01', ['name' => 'Grundschule Beispielstadt']);
    }

    #[Test]
    public function kasse_nimmt_auf_und_ueberlaesst_mit_neuem_leihvertrag(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Inventarliste::class)
            ->callAction(TestAction::make('aufnehmen')->table(), [
                'bezeichnung' => 'Beamer', 'anschaffungsdatum' => '2026-02-01', 'anschaffungswert' => '529,00', 'ab' => '2026-02-01', 'standort' => 'Raum 104',
            ])
            ->assertHasNoFormErrors();
        $id = (int) DB::table('inventargegenstand')->where('bezeichnung', 'Beamer')->value('id');
        $this->assertSame('529.00', DB::table('inventargegenstand')->where('id', $id)->value('anschaffungswert'));

        Livewire::test(Inventarliste::class)
            ->assertCanSeeTableRecords(Inventargegenstand::zumStichtag(now()->toDateString())->whereKey($id)->get())
            ->callAction(TestAction::make('ueberlassen')->table(Inventargegenstand::zumStichtag(now()->toDateString())->find($id)), [
                'ab' => now()->toDateString(), 'verbleib' => Verbleib::Ueberlassen->value, 'partner_id' => $this->schule, 'standort' => 'Aula',
                'datei' => UploadedFile::fake()->createWithContent('Leihvertrag.pdf', self::PDF), 'titel' => 'Leihvertrag Beamer', 'eingangsweg' => 'Scan',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Gespeichert');

        $g = Inventargegenstand::zumStichtag(now()->toDateString())->find($id);
        $this->assertNotNull($g);
        $this->assertSame(['überlassen', 'Aula', 'Leihvertrag Beamer'], [$g->verbleib, $g->standort, $g->leihvertrag]);
    }

    #[Test]
    public function abgang_ueber_der_wertgrenze_ohne_beschluss_bleibt_im_dialog(): void
    {
        $this->anmelden(Rolle::Kasse);
        $id = app(Inventarverzeichnis::class)->aufnehmen('Beamer', '2026-02-01', '529.00', null, '2026-02-01');

        Livewire::test(Inventarliste::class)
            ->callAction(TestAction::make('abgang')->table(Inventargegenstand::zumStichtag(now()->toDateString())->find($id)), [
                'ab' => now()->toDateString(), 'art' => Verbleib::Ausgesondert->value, 'begruendung' => 'defekt',
            ])
            ->assertNotified('Nicht möglich');
        $this->assertSame('in Nutzung', Inventargegenstand::zumStichtag(now()->toDateString())->find($id)?->verbleib);
    }

    #[Test]
    public function eigene_rechte_sehen_und_pflegen(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->get(Inventarliste::getUrl())->assertForbidden();

        $this->anmelden(Rolle::Vorstand);
        Livewire::test(Inventarliste::class)->assertActionDisabled(TestAction::make('aufnehmen')->table());

        // Schriftführung pflegt das Inventar, sieht aber keine Buchungen (Anschaffungen)
        $this->anmelden(Rolle::Schriftfuehrung);
        Livewire::test(Inventarliste::class)->assertActionEnabled(TestAction::make('aufnehmen')->table());
        $this->get(Anschaffungsliste::getUrl())->assertForbidden();
    }

    #[Test]
    public function druckliste_und_bestandsbestaetigung(): void
    {
        $this->anmelden(Rolle::Kasse);
        $inventar = app(Inventarverzeichnis::class);
        $wippe = $inventar->aufnehmen('Wippe', '2026-10-01', '620.00', null, '2026-10-01', kommentar: 'Test: rückwirkend erfasst');
        $inventar->ueberlassen($wippe, '2026-10-28', Verbleib::Ueberlassen, $this->schule, 'Pausenhof', kommentar: 'Test: rückwirkend erfasst');

        $jahr = (int) now()->format('Y');
        $this->get(Bestandsliste::getUrl(['partner' => $this->schule, 'jahr' => $jahr]))
            ->assertOk()->assertSee('Bestandsbestätigung '.$jahr)->assertSee('Wippe')->assertSee('Grundschule Beispielstadt');

        $listen = array_column(Arbeitslisten::fuer((int) auth()->id()), 'anzahl', 'titel');
        $this->assertSame(1, $listen['Bestandsbestätigungen offen']);

        Livewire::test(Bestandsbestaetigungsliste::class)
            ->callAction(TestAction::make('ruecklauf')->table((string) $this->schule), [
                'datei' => UploadedFile::fake()->createWithContent('Bestaetigung.pdf', self::PDF), 'bestaetigt_am' => now()->toDateString(), 'eingangsweg' => 'Scan',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Bestandsbestätigung abgelegt');

        $listen = array_column(Arbeitslisten::fuer((int) auth()->id()), 'anzahl', 'titel');
        $this->assertSame(0, $listen['Bestandsbestätigungen offen']);
        $this->assertSame(0, $listen['Inventar aufnehmen?']);
        $this->assertSame(0, $listen['Leihgaben: Rückgabe fällig']);
    }
}
