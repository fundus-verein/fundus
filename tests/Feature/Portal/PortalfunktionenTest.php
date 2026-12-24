<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Jobs\SystemnachrichtSenden;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalfunktionen;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Portalfunktionen einzeln schaltbar (Fachkonzept 15.2; 27.11.2026): Ausgeschaltet verschwindet die Funktion aus
 * dem Portal, und ihre Adresse antwortet mit 404. Daten erfunden.
 */
final class PortalfunktionenTest extends TestCase
{
    use DatabaseTransactions;

    private int $mia;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        $this->travelTo('2026-03-01 10:00');
        $this->setzen('portal.aktiv', true);
        $this->mia = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Schalter'], email: 'mia@example.org');
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Mitglied', true, true);
        app(Mitgliederverwaltung::class)->aufnehmen($this->mia, '2020-01-01', $art);
        $this->user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
    }

    private function setzen(string $schluessel, bool|string $wert): void
    {
        DB::transaction(function () use ($schluessel, $wert): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen($schluessel, now()->toDateString(), $wert);
        });
    }

    #[Test]
    public function die_vorgaben_lassen_kuendigung_auslagen_und_mv_antraege_aus(): void
    {
        $funktionen = app(Portalfunktionen::class);

        $this->assertFalse($funktionen->an('kuendigung'));
        $this->assertFalse($funktionen->an('auslagen'));
        $this->assertFalse($funktionen->an('versammlung_antraege'));
        foreach (['beitraege', 'beitrag_aendern', 'name_aendern', 'einwilligungen', 'bescheinigung', 'datenexport', 'anschrift_aendern',
            'email_aendern', 'bank_aendern', 'spenden', 'versammlung', 'dateien', Portalfunktionen::KENNWORT, Portalfunktionen::ANMELDELINK] as $an) {
            $this->assertTrue($funktionen->an($an), $an);
        }

        $this->actingAs($this->user, 'portal');
        $this->get(route('portal.mitgliedschaft'))->assertOk()->assertDontSee('Mitgliedschaft kündigen')->assertSee('Meine Daten herunterladen');
        $this->post(route('portal.mitgliedschaft.kuendigen'), ['bestaetigt' => '1'])->assertNotFound();
        $this->get(route('portal.auslagen'))->assertNotFound();
    }

    #[Test]
    public function ausgeschaltet_verschwindet_die_kachel_und_die_adresse_antwortet_mit_404(): void
    {
        $this->actingAs($this->user, 'portal');
        $this->get(route('portal.start'))->assertSee('Meine Beiträge')->assertSee('Spenden und Bestätigungen');

        $this->setzen('portal.beitraege', false);
        $this->setzen('portal.spenden', false);

        $this->get(route('portal.start'))->assertOk()->assertDontSee('Meine Beiträge')->assertDontSee('Spenden und Bestätigungen');
        $this->get(route('portal.beitraege'))->assertNotFound();
        $this->get(route('portal.spenden'))->assertNotFound();
    }

    #[Test]
    public function kontaktdaten_verschwinden_erst_wenn_alle_drei_aenderungen_aus_sind(): void
    {
        $this->actingAs($this->user, 'portal');
        $this->setzen('portal.anschrift_aendern', false);
        $this->setzen('portal.bank_aendern', false);

        $this->get(route('portal.kontaktdaten'))->assertOk()->assertSee('E-Mail-Adresse')->assertDontSee('Anschrift speichern')->assertDontSee('IBAN');
        $this->post(route('portal.kontaktdaten.bank'), [])->assertNotFound();

        $this->setzen('portal.email_aendern', false);
        $this->get(route('portal.kontaktdaten'))->assertNotFound();
        $this->get(route('portal.start'))->assertDontSee('Meine Kontaktdaten');
    }

    #[Test]
    public function nur_anmeldelink_schaltet_kennwort_und_registrierung_ab(): void
    {
        $this->setzen('portal.zugang', Portalfunktionen::ZUGANG_NUR_LINK);

        $this->get(route('portal.anmelden'))->assertOk()->assertDontSee('Mit Kennwort anmelden')->assertSee('Anmeldelink per E-Mail')->assertDontSee('registrieren');
        $this->get(route('portal.registrieren'))->assertNotFound();
        $this->post(route('portal.anmelden'), ['email' => 'mia@example.org', 'password' => 'sehr-geheim-1'])->assertNotFound();
        $this->assertGuest('portal');
    }

    #[Test]
    public function nur_kennwort_schickt_bei_vergessenem_kennwort_einen_link_zum_neusetzen(): void
    {
        $this->setzen('portal.zugang', Portalfunktionen::ZUGANG_NUR_KENNWORT);

        $this->get(route('portal.anmelden'))->assertOk()->assertSee('Mit Kennwort anmelden')->assertDontSee('Link schicken');
        $this->post(route('portal.anmeldelink.anfordern'), ['email' => 'mia@example.org'])->assertNotFound();

        // Die Registrierung ist zugleich „Kennwort vergessen“: Für ein bestehendes Konto kommt der Link zum Neusetzen
        Queue::fake();
        app(Portalzugang::class)->registrierungAnfordern('mia@example.org');
        Queue::assertPushed(SystemnachrichtSenden::class, fn (SystemnachrichtSenden $job): bool => $job->ansicht === 'portal.mail.kennwort');
        Queue::assertNotPushed(SystemnachrichtSenden::class, fn (SystemnachrichtSenden $job): bool => $job->ansicht === 'portal.mail.anmeldelink');
    }

    #[Test]
    public function jeder_schalter_steht_im_katalog(): void
    {
        foreach (array_merge(array_values(Portalfunktionen::SCHALTER), ['portal.zugang']) as $schluessel) {
            $this->assertTrue(DB::table('parameter_definition')->where('schluessel', $schluessel)->exists(), $schluessel);
        }
    }
}
