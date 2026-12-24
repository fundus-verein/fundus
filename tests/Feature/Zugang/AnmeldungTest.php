<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Filament\Seiten\Anmeldung;
use App\Filament\Seiten\Verwaltung\Benutzer;
use App\Filament\Seiten\Verwaltung\Rollen;
use App\Http\Middleware\AbmeldungNachInaktivitaet;
use App\Models\User;
use App\Zugang\GemerkteSeite;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Anmeldung, Zwei-Faktor-Pflicht, Abmeldung nach Inaktivität, Oberfläche (Fachkonzept 17.5) */
final class AnmeldungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-17 10:00:00');
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function ohne_anmeldung_geht_es_zur_anmeldeseite(): void
    {
        $this->get('/verwaltung')->assertRedirect('/verwaltung/login');
        $this->get('/verwaltung/login')->assertOk()->assertSee('Anmelden');
    }

    #[Test]
    public function ein_konto_ohne_rolle_kommt_nicht_hinein_und_das_wird_protokolliert(): void
    {
        $ohne = User::factory()->create(['email' => 'ohne@example.org']);

        Livewire::test(Anmeldung::class)
            ->fillForm(['email' => 'ohne@example.org', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
        $this->assertSame('fehlversuch', DB::table('anmeldeprotokoll')->where('user_id', $ohne->id)->value('ereignis'));
    }

    #[Test]
    public function zur_gemerkten_seite_geht_es_nur_mit_recht(): void
    {
        // 21.11.2026: Der Administrator landete nach der Erstanmeldung über ein altes Lesezeichen auf
        // Post › Vorlagen (403; die Seite „Texte“ darf er seit 25.11.2026). Ohne Recht geht es jetzt auf die Startseite, mit Recht wie gewohnt zur Seite.
        $admin = User::factory()->create(['email' => 'admin@example.org']);
        $this->aktiveRolle($admin, Rolle::Administrator);
        session(['url.intended' => url('/verwaltung/kassenbuch/kassenbuch')]);
        Livewire::test(Anmeldung::class)
            ->fillForm(['email' => 'admin@example.org', 'password' => 'password'])
            ->call('authenticate')
            ->assertRedirect(url('/verwaltung'));
        $this->assertAuthenticatedAs($admin);

        auth()->logout();
        $kasse = User::factory()->create(['email' => 'kasse-gemerkt@example.org']);
        $this->aktiveRolle($kasse, Rolle::Kasse);
        session(['url.intended' => url('/verwaltung/post/vorlagen')]);
        Livewire::test(Anmeldung::class)
            ->fillForm(['email' => 'kasse-gemerkt@example.org', 'password' => 'password'])
            ->call('authenticate')
            ->assertRedirect(url('/verwaltung/post/vorlagen'));
        $this->assertAuthenticatedAs($kasse);

        // Unbekannte Adressen gelten nicht
        $this->assertFalse(GemerkteSeite::erlaubt(url('/verwaltung/gibt-es-nicht')));
    }

    #[Test]
    public function nach_zehn_fehlversuchen_ist_das_konto_gesperrt_auch_von_wechselnden_adressen(): void
    {
        // Die Drossel je IP (5 je Minute) umgeht, wer die Adresse wechselt; darum zählt Fundus je Konto (M3)
        $konto = $this->mitZweitemFaktor(User::factory()->create(['email' => 'kasse@example.org']));
        $this->aktiveRolle($konto, Rolle::Kasse);
        for ($i = 0; $i < 10; $i++) {
            $this->travel(61)->seconds();
            Livewire::test(Anmeldung::class)
                ->fillForm(['email' => 'Kasse@example.org', 'password' => 'falsch-'.$i])
                ->call('authenticate')
                ->assertHasFormErrors(['email']);
        }

        $this->travel(61)->seconds();
        Livewire::test(Anmeldung::class)
            ->fillForm(['email' => 'kasse@example.org', 'password' => 'password'])
            ->call('authenticate')
            ->assertNotified()
            ->assertSet('userUndertakingMultiFactorAuthentication', null);
        $this->assertSame('gesperrt', DB::table('anmeldeprotokoll')->latest('id')->value('ereignis'));
    }

    #[Test]
    public function falsches_kennwort_wird_mit_eingegebener_adresse_protokolliert(): void
    {
        Livewire::test(Anmeldung::class)
            ->fillForm(['email' => 'gibt-es-nicht@example.org', 'password' => 'falsch'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $zeile = DB::table('anmeldeprotokoll')->latest('id')->first();
        $this->assertNotNull($zeile);
        $this->assertSame(['fehlversuch', 'gibt-es-nicht@example.org', null], [$zeile->ereignis, $zeile->email, $zeile->user_id]);
    }

    #[Test]
    public function mit_rolle_aber_ohne_zweiten_faktor_geht_es_zuerst_zur_einrichtung(): void
    {
        $admin = $this->konto('Admin');
        $this->aktiveRolle($admin, Rolle::Administrator);

        $this->actingAs($admin)->get('/verwaltung')
            ->assertRedirect('/verwaltung/multi-factor-authentication/set-up');
    }

    #[Test]
    public function mit_zweitem_faktor_zeigt_die_startseite_rollen_und_bereiche(): void
    {
        $admin = $this->mitZweitemFaktor($this->konto('Admin'));
        $this->aktiveRolle($admin, Rolle::Administrator);

        $this->actingAs($admin)->get('/verwaltung')->assertOk()
            ->assertDontSee('Meine Rollen heute')->assertDontSee('Meine Rechte heute')
            ->assertSee('fi-sidebar-rollen', false)->assertSee('Administrator')  // Rollen als Tags in der Seitenleiste
            ->assertSee('Verwaltung')                // Hauptbereich mit sichtbaren Seiten
            ->assertDontSee('Vorstand &amp; Anträge', false)  // noch keine Seite darin: ausgeblendet
            ->assertDontSee('ui-avatars.com')                 // nichts von fremden Servern
            ->assertSee('data:image/svg+xml;base64,', false);

        $this->get('/verwaltung/verwaltung/benutzer')->assertOk()->assertSee('Rollen')->assertSee('Rechte');
        $this->get('/verwaltung/verwaltung/rechte')->assertOk()->assertSee('Kassenbuch buchen, Belege erfassen');
        $this->get('/verwaltung/verwaltung/einrichtung?reiter=sicherheit')->assertOk()->assertSee('Automatische Abmeldung nach Inaktivität');
        // Das Anmeldeprotokoll gehört zu den Protokollen, die der Administrator nicht sieht (4.3)
        $this->get('/verwaltung/verwaltung/anmeldeprotokoll')->assertForbidden();
    }

    #[Test]
    public function ohne_recht_auf_benutzerverwaltung_bleibt_der_reiter_zu(): void
    {
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);

        $this->actingAs($kasse)->get('/verwaltung/verwaltung/benutzer')->assertForbidden();
        $this->get('/verwaltung/verwaltung/anmeldeprotokoll')->assertOk();
    }

    #[Test]
    public function ein_gesperrtes_konto_kommt_nicht_mehr_hinein(): void
    {
        $admin = $this->mitZweitemFaktor($this->konto('Admin'));
        $this->aktiveRolle($admin, Rolle::Administrator);
        Kontextpflicht::testaufbau(fn () => DB::update('update users set gesperrt_ab = ? where id = ?', [now()->subHour(), $admin->id]));

        $this->actingAs($admin->refresh())->get('/verwaltung')->assertForbidden();
    }

    #[Test]
    public function nach_der_eingestellten_inaktivitaet_wird_abgemeldet(): void
    {
        $admin = $this->mitZweitemFaktor($this->konto('Admin'));
        $this->aktiveRolle($admin, Rolle::Administrator);

        // Vorgabe: 30 Minuten. 29 Minuten Pause gehen, 31 nicht.
        $this->actingAs($admin)->get('/verwaltung')->assertOk();
        $this->travel(29)->minutes();
        $this->get('/verwaltung')->assertOk();
        $this->travel(31)->minutes();
        $this->get('/verwaltung')->assertRedirect('/verwaltung/login');

        $this->assertGuest();
        $this->assertSame(
            ['zeitablauf'],
            DB::table('anmeldeprotokoll')->where('user_id', $admin->id)->pluck('ereignis')->all(),
            'eine Zeile "Zeitablauf", keine zusätzliche "Abmeldung"',
        );
        $this->assertNull(session(AbmeldungNachInaktivitaet::SCHLUESSEL));
    }

    #[Test]
    public function markierte_konten_sperren_ausser_dem_eigenen(): void
    {
        $admin = $this->mitZweitemFaktor($this->konto('Admin'));
        $this->aktiveRolle($admin, Rolle::Administrator);
        $a = $this->konto('Alt Eins');
        $b = $this->konto('Alt Zwei');
        $this->actingAs($admin);
        Livewire::test(Benutzer::class)->selectTableRecords([$a->id, $b->id, $admin->id])
            ->callAction(TestAction::make('alleSperren')->table()->bulk(), ['grund' => 'Vorstandswechsel (Test)'])
            ->assertNotified('2 Konten gesperrt');
        $this->assertSame(2, DB::table('users')->whereIn('id', [$a->id, $b->id])->whereNotNull('gesperrt_ab')->count());
        $this->assertNull(DB::table('users')->where('id', $admin->id)->value('gesperrt_ab'));
    }

    #[Test]
    public function rolle_beantragen_und_freigeben_ueber_die_oberflaeche(): void
    {
        $admin = $this->mitZweitemFaktor($this->konto('Admin'));
        $this->aktiveRolle($admin, Rolle::Administrator);
        $vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($vorsitz, Rolle::Vorsitz);
        $kasse = $this->konto('Neue Kasse');

        $this->actingAs($admin);
        Livewire::test(Benutzer::class)
            ->callTableAction('rolleBeantragen', $kasse, ['rolle' => 'kasse', 'ab' => '2027-01-01', 'begruendung' => 'Wahl'])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Rolle wartet auf Freigabe');
        $id = (int) DB::table('rolle_zuweisung')->where('user_id', $kasse->id)->value('id');
        $this->assertSame('beantragt', DB::table('rolle_zuweisung')->where('id', $id)->value('status'));

        // Wer beantragt hat, sieht "Freigeben" nicht
        Livewire::test(Rollen::class)->assertTableActionHidden('freigeben', $id);

        $this->actingAs($vorsitz);
        Livewire::test(Rollen::class)->assertTableActionVisible('freigeben', $id)->callTableAction('freigeben', $id);
        $this->assertSame('aktiv', DB::table('rolle_zuweisung')->where('id', $id)->value('status'));
    }
}
