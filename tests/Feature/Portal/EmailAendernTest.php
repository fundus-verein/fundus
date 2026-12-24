<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Models\User;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Portal › Meine Kontaktdaten: E-Mail-Adresse ändern, erst nach Bestätigung per Link (Fachkonzept 15.2). */
final class EmailAendernTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $mia;

    private User $user;

    /** @var list<array{an: string, betreff: string, text: string}> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), true);
        });
        $partner = app(Partnerverwaltung::class);
        $this->mia = $partner->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Portal'], email: 'mia@example.org');
        $partner->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Fremd'], email: 'ben@example.org');
        $ben = app(Portalzugang::class)->registrieren((int) DB::table('personenname')->where('vorname', 'Ben')->value('partner_id'), 'ben@example.org', 'sehr-geheim-1');
        $this->assertSame('ben@example.org', $ben->email);

        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $an = $e->message->getTo();
            $this->mails[] = ['an' => $an === [] ? '' : $an[0]->getAddress(), 'betreff' => (string) $e->message->getSubject(), 'text' => (string) $e->message->getHtmlBody()];
        });
        $this->user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        $this->actingAs($this->user, 'portal');
    }

    private function adresse(): ?string
    {
        return DB::table('email_adresse as a')->join('email_adresse_zustand as z', 'z.email_adresse_id', '=', 'a.id')
            ->where('a.partner_id', $this->mia)->whereRaw('z.gueltig @> current_date')->value('z.adresse');
    }

    private function linkAn(string $adresse): string
    {
        foreach (array_reverse($this->mails) as $mail) {
            if ($mail['an'] === $adresse && preg_match('/href="([^"]+)"/', $mail['text'], $treffer) === 1) {
                return html_entity_decode($treffer[1]);
            }
        }
        $this->fail("Keine Mail mit Link an {$adresse}");
    }

    private function anfordern(string $neu = 'mia.neu@example.org'): void
    {
        $this->post('/portal/kontaktdaten/email', ['neue_email' => $neu])->assertRedirect('/portal/kontaktdaten')->assertSessionHas('status');
    }

    #[Test]
    public function die_anfrage_aendert_noch_nichts_und_benachrichtigt_beide_adressen(): void
    {
        $this->anfordern();

        $this->assertSame('mia@example.org', $this->adresse());
        $an = array_column($this->mails, 'an');
        $this->assertContains('mia.neu@example.org', $an);
        $this->assertContains('mia@example.org', $an);
        $this->assertStringContainsString('mia.neu@example.org', (collect($this->mails)->firstWhere('an', 'mia@example.org') ?? $this->fail('Keine Mail an die alte Adresse'))['text']);
    }

    #[Test]
    public function der_link_setzt_die_adresse_und_den_anmeldenamen(): void
    {
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aenderungen_melden_an', now()->toDateString(), 'kasse@verein.example');
        });
        $this->anfordern();
        $link = $this->linkAn('mia.neu@example.org');
        $this->mails = [];

        $this->get($link)->assertOk()->assertSee('Adresse bestätigen');
        $this->assertSame('mia@example.org', $this->adresse(), 'Das Öffnen allein ändert nichts (M2)');
        $this->post($link)->assertRedirect('/portal/kontaktdaten')->assertSessionHas('status');

        $this->assertSame('mia.neu@example.org', $this->adresse());
        $this->assertSame('mia.neu@example.org', $this->user->fresh()?->email);
        $eintrag = DB::table('aenderungsprotokoll')->where('tabelle', 'email_adresse_zustand')->orderByDesc('lfd_nr')->first();
        $this->assertSame('Portal', $eintrag?->quelle);
        // Die alte Adresse, die neue und die Verwaltung erfahren davon
        $an = array_column($this->mails, 'an');
        $this->assertEqualsCanonicalizing(['mia@example.org', 'mia.neu@example.org', 'kasse@verein.example'], $an);
    }

    #[Test]
    public function der_link_gilt_nur_einmal(): void
    {
        $this->anfordern();
        $link = $this->linkAn('mia.neu@example.org');
        $this->post($link)->assertSessionHas('status');

        $this->post($link)->assertRedirect('/portal/kontaktdaten')->assertSessionHasErrors('neue_email');
    }

    #[Test]
    public function ein_veraenderter_link_wird_abgelehnt(): void
    {
        $this->anfordern();
        $link = str_replace('mia.neu%40example.org', 'angreifer%40example.org', $this->linkAn('mia.neu@example.org'));

        $this->get($link)->assertForbidden();
        $this->post($link)->assertForbidden();
        $this->assertSame('mia@example.org', $this->adresse());
    }

    #[Test]
    public function ein_abgelaufener_link_wird_abgelehnt(): void
    {
        $this->anfordern();
        $link = $this->linkAn('mia.neu@example.org');
        $this->travel(25)->hours();

        $this->post($link)->assertForbidden();
    }

    #[Test]
    public function der_link_eines_anderen_kontos_wirkt_nicht(): void
    {
        $this->anfordern();
        $link = $this->linkAn('mia.neu@example.org');
        $ben = User::query()->where('email', 'ben@example.org')->firstOrFail();
        $this->actingAs($ben, 'portal');

        $this->post($link)->assertRedirect('/portal/kontaktdaten')->assertSessionHasErrors('neue_email');
        $this->assertSame('mia@example.org', $this->adresse());
    }

    #[Test]
    public function ohne_anmeldung_fuehrt_der_link_zur_anmeldung(): void
    {
        $this->anfordern();
        $link = $this->linkAn('mia.neu@example.org');
        $this->app->make('auth')->forgetGuards();

        $this->post($link)->assertRedirect('/portal/anmelden');
        $this->assertSame('mia@example.org', $this->adresse());
    }

    #[Test]
    public function eine_adresse_eines_anderen_zugangs_bekommt_keine_mail_und_dieselbe_antwort(): void
    {
        $this->anfordern('ben@example.org');

        $this->assertSame([], array_filter($this->mails, fn (array $m): bool => $m['an'] === 'ben@example.org'));
        $this->assertSame('mia@example.org', $this->adresse());
    }

    #[Test]
    public function ueberholt_ist_ein_link_wenn_sich_die_adresse_inzwischen_geaendert_hat(): void
    {
        $this->anfordern();
        $link = $this->linkAn('mia.neu@example.org');
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            $id = (int) DB::table('email_adresse')->where('partner_id', $this->mia)->value('id');
            app(Partnerverwaltung::class)->fortschreiben(Merkmalsgruppe::Email, $id, now()->toDateString(), ['adresse' => 'mia.dritte@example.org']);
        });

        $this->post($link)->assertSessionHasErrors('neue_email');
        $this->assertSame('mia.dritte@example.org', $this->adresse());
    }

    #[Test]
    public function eine_ungueltige_adresse_wird_abgelehnt(): void
    {
        $this->from('/portal/kontaktdaten')->post('/portal/kontaktdaten/email', ['neue_email' => 'kein-mail'])->assertSessionHasErrors('neue_email');
        $this->assertSame([], array_filter($this->mails, fn (array $m): bool => $m['an'] === 'kein-mail'));
    }

    #[Test]
    public function ein_konto_mit_rolle_aendert_die_adresse_nicht_im_portal(): void
    {
        // An diese Adresse gehen Kennwort-Reset und Prüfwert; im Portal fehlt der zweite Faktor (M1)
        $this->aktiveRolle($this->user, Rolle::Kasse);

        $this->get('/portal/kontaktdaten')->assertOk()->assertSee('ändert deshalb die Mitgliederverwaltung')->assertDontSee('Bestätigungslink schicken');
        $this->from('/portal/kontaktdaten')->post('/portal/kontaktdaten/email', ['neue_email' => 'mia.neu@example.org'])
            ->assertSessionHasErrors('neue_email');
        $this->assertSame([], $this->mails);
        $this->assertSame('mia@example.org', $this->adresse());
    }
}
