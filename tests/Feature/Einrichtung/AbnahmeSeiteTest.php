<?php

declare(strict_types=1);

namespace Tests\Feature\Einrichtung;

use App\Einrichtung\Abnahmeschritt;
use App\Einrichtung\Betriebsphase;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Verwaltung\Abnahme;
use App\Filament\Seiten\Verwaltung\Benutzer;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Zugang\Ersteinrichtung;
use App\Zugang\Rolle;
use App\Zugang\Rollenvergabe;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Die Seite „Abnahme“ (E-38): Übersicht, Vorlegen, Abnehmen und Zurücksetzen mit ihren Knöpfen. */
final class AbnahmeSeiteTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $vorsitz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-18 10:00:00');
        Notification::fake();
        $this->admin = app(Ersteinrichtung::class)->einrichten('Lena Brandt', 'lena@example.org', 'ein-langes-kennwort')['administrator'];
        $this->vorsitz = User::factory()->create(['name' => 'Thomas Vogt']);
        app(Rollenvergabe::class)->beantragen($this->admin->id, $this->vorsitz->id, Rolle::Vorsitz, '2026-11-18');
    }

    #[Test]
    public function die_seite_zeigt_status_konten_und_pruefpunkte(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(Abnahme::class)
            ->assertSuccessful()
            ->assertSee('Der Verein ist in Einrichtung')
            ->assertSee('Thomas Vogt')
            ->assertSee('Prüfpunkte');
    }

    #[Test]
    public function vorlegen_abnehmen_und_danach_der_nachweis(): void
    {
        $this->actingAs($this->admin);
        $seite = Livewire::test(Abnahme::class);
        // Ohne das Recht ausgegraut statt versteckt; ohne Vorlage kann niemand abnehmen
        $seite->assertActionVisible('abnehmen')->assertActionDisabled('abnehmen');
        $seite->callAction('vorlegen')->assertNotified('Zur Abnahme vorgelegt');
        $this->assertNotNull(app(Betriebsphase::class)->offeneVorlage());

        $this->actingAs($this->vorsitz);
        Livewire::test(Abnahme::class)
            ->assertActionEnabled('abnehmen')
            ->callAction('abnehmen', ['grundlage' => 'Vorstandsbeschluss vom 20.11.2026'])
            ->assertNotified('Einrichtung abgenommen');
        $this->assertFalse(app(Betriebsphase::class)->inEinrichtung());

        Livewire::test(Abnahme::class)
            ->assertSee('Abgenommen')
            ->assertSee('Vorstandsbeschluss vom 20.11.2026')
            ->assertActionDoesNotExist('zuruecksetzen');
    }

    #[Test]
    public function wer_vorlegt_nimmt_nicht_selbst_ab(): void
    {
        // Der Vorsitz darf auch einrichten; legt er selbst vor, nimmt ein anderes Konto ab
        $vorsitz = User::factory()->create(['name' => 'Thomas Vogt']);
        app(Rollenvergabe::class)->beantragen($this->admin->id, $vorsitz->id, Rolle::Vorsitz, '2026-11-18');
        $this->actingAs($vorsitz);
        Livewire::test(Abnahme::class)
            ->callAction('vorlegen')
            ->assertActionDisabled('abnehmen');
    }

    #[Test]
    public function zuruecksetzen_ueber_den_knopf_loescht_die_mitgliederdaten(): void
    {
        app(Partnerverwaltung::class)->personAnlegen('2026-11-18', ['vorname' => 'Max', 'nachname' => 'Muster'], email: 'max@example.org');
        $this->actingAs($this->admin);

        Livewire::test(Abnahme::class)
            ->callAction('zuruecksetzen', ['umfang' => 'mitgliederdaten', 'bestaetigung' => 'falsch'])
            ->assertNotified('Nicht möglich');
        $this->assertSame(1, DB::table('personenname')->where('nachname', 'Muster')->count());

        Livewire::test(Abnahme::class)
            ->callAction('zuruecksetzen', ['umfang' => 'mitgliederdaten', 'bestaetigung' => 'ZURÜCKSETZEN'])
            ->assertNotified('Zurückgesetzt');
        $this->assertSame(0, DB::table('personenname')->where('nachname', 'Muster')->count());
    }

    #[Test]
    public function die_seite_sagt_schritt_fuer_schritt_wer_jetzt_dran_ist(): void
    {
        // ① Einrichten: der Administrator ist dran
        $this->actingAs($this->admin);
        Livewire::test(Abnahme::class)
            ->assertSee('Nächster Schritt')
            ->assertSee('Jetzt richtet Lena Brandt alles ein');
        $this->assertSame(0, $this->startseitenzahl($this->vorsitz, 'Einrichtung abnehmen'));

        // ③ Abnehmen: nach dem Vorlegen nennt die Seite das Konto, das abnehmen kann, und die Startseite zeigt es dort
        Livewire::test(Abnahme::class)->callAction('vorlegen');
        Livewire::test(Abnahme::class)->assertSee('Jetzt nimmt Thomas Vogt mit dem eigenen Konto ab');
        $this->assertSame(1, $this->startseitenzahl($this->vorsitz, 'Einrichtung abnehmen'));
        $this->assertSame(Abnahmeschritt::ABNEHMEN, app(Abnahmeschritt::class)->naechster()['schritt'] ?? null);

        // Ändert sich der Stand, heißt es „neu vorlegen“
        $kasse = User::factory()->create(['name' => 'Karl Kasse']);
        app(Rollenvergabe::class)->beantragen($this->admin->id, $kasse->id, Rolle::Kasse, '2026-11-18');
        Livewire::test(Abnahme::class)->assertSee('Der Stand hat sich seit der Vorlage geändert. Jetzt legt Lena Brandt neu vor.');

        // Abgelehnt: Grund steht da, der Administrator ist wieder dran
        Livewire::test(Abnahme::class)->callAction('vorlegen');
        $this->actingAs($this->vorsitz);
        Livewire::test(Abnahme::class)->callAction('ablehnen', ['grund' => 'Beitrag fehlt noch']);
        Livewire::test(Abnahme::class)
            ->assertSee('Die Abnahme wurde abgelehnt. Jetzt bessert Lena Brandt nach')
            ->assertSee('Beitrag fehlt noch');
    }

    #[Test]
    public function ohne_konto_mit_vorsitz_sagt_die_seite_was_fehlt(): void
    {
        // Der einzige Vorsitz legt selbst vor: Dann bleibt niemand, der abnehmen kann
        $this->actingAs($this->vorsitz);
        Livewire::test(Abnahme::class)->callAction('vorlegen');

        $this->assertStringContainsString('Es fehlt noch ein Konto mit Vorsitz oder Stellvertretung',
            app(Abnahmeschritt::class)->naechster()['text'] ?? '');
    }

    #[Test]
    public function in_der_einrichtung_meldet_die_rollenvergabe_dass_die_rolle_sofort_gilt(): void
    {
        $kasse = User::factory()->create(['name' => 'Karl Kasse']);
        $this->actingAs($this->admin);

        Livewire::test(Benutzer::class)
            ->callTableAction('rolleBeantragen', $kasse, ['rolle' => 'kasse', 'ab' => '2026-11-18'])
            ->assertNotified('Rolle gilt ab sofort');
        $this->assertSame('aktiv', DB::table('rolle_zuweisung')->where('user_id', $kasse->id)->value('status'));
    }

    private function startseitenzahl(User $u, string $titel): int
    {
        $this->actingAs($u);
        $liste = collect(Arbeitslisten::fuer($u->id))->firstWhere('titel', $titel);
        $this->actingAs($this->admin);

        return (int) ($liste['anzahl'] ?? 0);
    }
}
