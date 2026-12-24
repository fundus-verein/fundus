<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Mitglieder\Kuendigungsrechner;
use App\Mitglieder\Mitgliederauskunft;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Status;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Schnellaktion „Kündigen zum GJ-Ende“ (17.11.2026): Eingang heute, Austritt zum Ende des Geschäftsjahres */
final class KuendigungZumJahresendeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $mitgliedschaft;

    private int $partner;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Kündigungstest-Art', true, true);
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ole', 'nachname' => 'Kündigungstest']);
        $this->mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($this->partner, '2021-01-01', $art);
    }

    private function satzung(int $fristMonate, string $gjBeginn = '01-01'): void
    {
        $p = app(Vereinsparameter::class);
        $p->festlegen('mitgliedschaft.kuendigungsfrist_monate', '2020-01-01', $fristMonate, grundlage: 'Satzung § 5', kommentar: 'Test', heute: '2020-01-01');
        $p->festlegen('mitgliedschaft.kuendigungstermin', '2020-01-01', 'geschaeftsjahresende', grundlage: 'Satzung § 5', kommentar: 'Test', heute: '2020-01-01');
        $p->festlegen('verein.geschaeftsjahr_beginn', '2020-01-01', $gjBeginn, grundlage: 'Satzung § 1', kommentar: 'Test', heute: '2020-01-01');
    }

    private function anmelden(): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung);
        $this->actingAs($user);
    }

    private function schritt(): TestAction
    {
        return TestAction::make('schritt')->arguments(['mitgliedschaft' => $this->mitgliedschaft, 'schritt' => 'kuendigen_gj']);
    }

    #[Test]
    public function wie_beim_beispielverein_gilt_eine_kuendigung_im_dezember_noch_fuer_das_laufende_jahr(): void
    {
        $this->satzung(0);
        $this->travelTo('2026-12-15');
        $this->anmelden();

        Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->mountAction($this->schritt())
            ->assertMountedActionModalSee('Mitglied bis einschließlich 31.12.2026')
            ->assertMountedActionModalDontSee('Achtung')
            ->fillForm(['bezug' => 'E-Mail vom 15.12.2026'], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame('E-Mail vom 15.12.2026', DB::table('mitgliedschaft_status')
            ->where('mitgliedschaft_id', $this->mitgliedschaft)->where('status', 'beendet')->value('bezug'));

        $auskunft = app(Mitgliederauskunft::class);
        $this->assertSame(Status::Aktiv, $auskunft->statusAm($this->mitgliedschaft, '2026-12-31'));
        $this->assertSame(Status::Beendet, $auskunft->statusAm($this->mitgliedschaft, '2027-01-01'));

        // Bis zum Austritt zeigt die Ansicht die Kündigung, statt grün „aktiv“ (20.11.2026)
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->assertSee('heute aktiv/gekündigt')->assertDontSee('heute aktiv<');
    }

    #[Test]
    public function reicht_die_frist_nicht_gilt_der_austritt_trotzdem_zum_ende_des_laufenden_jahres(): void
    {
        $this->satzung(3);
        $this->travelTo('2026-11-17');
        $this->anmelden();

        // Ohne Kommentar, nur mit Hinweis; Fundus vermerkt die Abweichung selbst im Protokoll (9.12.2026)
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->mountAction($this->schritt())
            ->assertMountedActionModalSee('erst zum 31.12.2027')
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame(Status::Aktiv, app(Mitgliederauskunft::class)->statusAm($this->mitgliedschaft, '2026-12-31'));
        $this->assertSame(Status::Beendet, app(Mitgliederauskunft::class)->statusAm($this->mitgliedschaft, '2027-01-01'));
        $this->assertTrue(DB::table('aenderungsprotokoll')->where('kommentar', 'like', 'Austritt zum Ende des laufenden GJ trotz Frist%')->exists());
    }

    #[Test]
    public function abweichendes_geschaeftsjahr(): void
    {
        // Schuljahr als Geschäftsjahr: beginnt am 01.08.
        $this->satzung(0, '08-01');
        $rechner = app(Kuendigungsrechner::class);

        $this->assertSame('2027-08-01', $rechner->geschaeftsjahresende('2027-03-10'));
        $this->assertSame('2027-08-01', $rechner->geschaeftsjahresende('2027-07-31'));
        $this->assertSame('2028-08-01', $rechner->geschaeftsjahresende('2027-08-01'), 'Am ersten Tag des Jahres: Ende dieses Jahres');
    }
}
