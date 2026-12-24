<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Datenschutz\Verarbeitungssperren;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Fehlerseiten 403, 404, 429 auf Deutsch und Zugriffsgrenzen je Zweck (Fachkonzept 15.4, 22.12.2026). Daten erfunden. */
final class FehlerseitenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), true);
        });
    }

    #[Test]
    public function unbekannte_adressen_zeigen_eine_deutsche_seite(): void
    {
        $this->get('/gibt-es-nicht')->assertNotFound()->assertSee('Seite nicht gefunden')->assertSee('oder der Verein bietet')->assertDontSee('Zur Startseite');
        $this->get('/portal/gibt-es-nicht')->assertNotFound()->assertSee('Zum Mitgliederportal');
        $this->get('/verwaltung/gibt-es-nicht')->assertNotFound()->assertSee('Zur Startseite')->assertDontSee('Ihnen');
    }

    #[Test]
    public function fehlendes_recht_in_der_verwaltung_duzt(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->get('/verwaltung/verwaltung/aenderungsprotokoll-gibt-es-nicht')->assertNotFound();
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Sperre']);
        app(Verarbeitungssperren::class)->sperren($partner, now()->toDateString(), 'alles', 'einschraenkung');
        $this->get(PartnerAnsicht::getUrl(['partner' => $partner], panel: 'verwaltung'))
            ->assertForbidden()->assertSee('Kein Zugriff')->assertSee('fehlt dir das Recht')->assertDontSee('Sperre');
    }

    #[Test]
    public function jeder_zweck_hat_seinen_eigenen_zaehler(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/portal/registrieren', ['email' => "niemand{$i}@example.org"])->assertRedirect();
        }
        $this->post('/portal/registrieren', ['email' => 'niemand@example.org'])->assertStatus(429)
            ->assertSee('Zu viele Versuche')->assertSee('Bitte warten Sie eine Minute')->assertSee('Zum Mitgliederportal');
        // Der Anmeldelink ist ein anderer Zweck
        $this->post('/portal/anmeldelink', ['email' => 'niemand@example.org'])->assertRedirect();
    }

    #[Test]
    public function im_portal_zaehlt_jedes_konto_fuer_sich(): void
    {
        $konten = [];
        foreach (['Mia', 'Ben'] as $name) {
            $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => $name, 'nachname' => 'Drossel'], email: "{$name}@example.org");
            $konten[] = app(Portalzugang::class)->registrieren($partner, "{$name}@example.org", 'sehr-geheim-1');
        }
        [$mia, $ben] = $konten;
        $this->assertInstanceOf(User::class, $mia);
        // Gleiche IP-Adresse (Schule, Familie): Mias Versuche bremsen Ben nicht
        $this->actingAs($mia, 'portal');
        foreach (range(1, 5) as $i) {
            $this->post('/portal/kennwort')->assertRedirect();
        }
        $this->post('/portal/kennwort')->assertStatus(429);
        $this->actingAs($ben, 'portal');
        $this->post('/portal/kennwort')->assertRedirect();
    }
}
