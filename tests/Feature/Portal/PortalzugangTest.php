<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Jobs\PortalanfrageBearbeiten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Auth\AuthManager;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Zugang zum Mitgliederportal (Fachkonzept 15.2, E-36): selbst registrieren mit der hinterlegten
 * E-Mail-Adresse und Anmeldelink, gleichberechtigt zum Kennwort.
 */
final class PortalzugangTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $mia;

    /** @var list<array{an: string, betreff: string, text: string}> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        if ($this->name() !== 'ausgeschaltet_ist_das_portal_nicht_erreichbar') {
            $this->portalSchalten(true);
        }
        $this->mia = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Portal']);
        $this->email($this->mia, 'mia@example.org');

        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $an = $e->message->getTo();
            $this->mails[] = [
                'an' => $an === [] ? '' : $an[0]->getAddress(),
                'betreff' => (string) $e->message->getSubject(),
                'text' => (string) $e->message->getHtmlBody(),
            ];
        });
    }

    private function portalSchalten(bool $an): void
    {
        DB::transaction(function () use ($an): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), $an);
        });
    }

    private function email(int $partner, string $adresse): void
    {
        DB::transaction(function () use ($partner, $adresse): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            $id = DB::table('email_adresse')->insertGetId(['partner_id' => $partner]);
            DB::insert("insert into email_adresse_zustand (email_adresse_id, gueltig, adresse) values (?, daterange('2020-01-01', null), ?)", [$id, $adresse]);
        });
    }

    private function link(): string
    {
        $treffer = [];
        preg_match('/href="([^"]+)"/', $this->letzteMail()['text'], $treffer);

        return html_entity_decode($treffer[1] ?? '');
    }

    /** @return array{an: string, betreff: string, text: string} */
    private function letzteMail(): array
    {
        $letzte = end($this->mails);
        if ($letzte === false) {
            $this->fail('Keine E-Mail verschickt');
        }

        return $letzte;
    }

    #[Test]
    public function ausgeschaltet_ist_das_portal_nicht_erreichbar(): void
    {
        // Vorgabe: aus
        $this->get('/portal/anmelden')->assertNotFound();
    }

    #[Test]
    public function registrieren_mit_der_hinterlegten_adresse_und_kennwort_setzen(): void
    {
        $this->post('/portal/registrieren', ['email' => 'MIA@example.org'])->assertRedirect('/portal/gesendet');
        $this->assertCount(1, $this->mails);
        $this->assertSame('mia@example.org', $this->mails[0]['an']);

        $link = $this->link();
        $this->get($link)->assertOk()->assertSee('Kennwort festlegen');
        $this->post($link, ['password' => 'sehr-geheim-1', 'password_confirmation' => 'sehr-geheim-1'])->assertRedirect('/portal');

        $user = User::query()->where('email', 'mia@example.org')->sole();
        $this->assertTrue(Hash::check('sehr-geheim-1', $user->password));
        $this->assertSame($this->mia, (int) DB::table('benutzer_partner')->where('user_id', $user->id)->value('partner_id'));
        $this->assertAuthenticatedAs($user, 'portal');
        $this->assertGuest('web');
        $this->assertSame('Portal', DB::table('aenderungsprotokoll')->where('tabelle', 'benutzer_partner')->orderByDesc('lfd_nr')->value('quelle'));

        $this->get('/portal')->assertOk()->assertSee('Willkommen, Mia Portal');
    }

    #[Test]
    public function unbekannte_adresse_bekommt_dieselbe_antwort_aber_keine_mail(): void
    {
        $this->post('/portal/registrieren', ['email' => 'niemand@example.org'])->assertRedirect('/portal/gesendet');
        $this->post('/portal/anmeldelink', ['email' => 'niemand@example.org'])->assertRedirect('/portal/gesendet');

        $this->assertSame([], $this->mails);
    }

    #[Test]
    public function die_anfrage_verschickt_nichts_selbst_sondern_ueber_die_warteschlange(): void
    {
        // Gleiche Antwortzeit für bekannte und unbekannte Adressen (Sicherheitsprüfung N1)
        Queue::fake();

        $this->post('/portal/registrieren', ['email' => 'mia@example.org'])->assertRedirect('/portal/gesendet');
        $this->post('/portal/anmeldelink', ['email' => 'niemand@example.org'])->assertRedirect('/portal/gesendet');

        $this->assertSame([], $this->mails);
        Queue::assertPushed(PortalanfrageBearbeiten::class, fn (PortalanfrageBearbeiten $job): bool => $job->art === PortalanfrageBearbeiten::REGISTRIERUNG && $job->email === 'mia@example.org');
        Queue::assertPushed(PortalanfrageBearbeiten::class, fn (PortalanfrageBearbeiten $job): bool => $job->art === PortalanfrageBearbeiten::ANMELDELINK);
        // Mit Vorrang, damit der Link nicht hinter einer Versandwelle wartet (27.11.2026)
        Queue::assertPushedOn('eilig', PortalanfrageBearbeiten::class);
    }

    #[Test]
    public function eine_adresse_bei_zwei_personen_ist_nicht_eindeutig(): void
    {
        $ben = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Portal']);
        $this->email($ben, 'mia@example.org');

        $this->post('/portal/registrieren', ['email' => 'mia@example.org'])->assertRedirect('/portal/gesendet');

        // Kein Registrierungslink, aber ein Hinweis an die Adresse statt stillem Abbruch (Sicherheitsprüfung N2)
        $this->assertCount(1, $this->mails);
        $this->assertSame('mia@example.org', $this->letzteMail()['an']);
        $this->assertStringContainsString('für mehrere Personen hinterlegt', $this->letzteMail()['text']);
        $this->assertStringNotContainsString('href=', $this->letzteMail()['text']);
        $this->assertStringNotContainsString('Ben', $this->letzteMail()['text']);
    }

    #[Test]
    public function manipulierter_registrierungslink_wird_abgelehnt(): void
    {
        $this->post('/portal/registrieren', ['email' => 'mia@example.org']);
        $link = str_replace('/registrieren/'.$this->mia, '/registrieren/'.($this->mia + 1), $this->link());

        $this->get($link)->assertForbidden();
    }

    #[Test]
    public function anmeldelink_funktioniert_genau_einmal(): void
    {
        $user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');

        $this->post('/portal/anmeldelink', ['email' => 'mia@example.org'])->assertRedirect('/portal/gesendet');
        $link = $this->link();
        // Abrufen (wie ein Mail-Scanner) verbraucht den Link nicht, erst der Knopf (M2)
        $this->get($link)->assertOk()->assertSee('Jetzt anmelden');
        $this->get($link)->assertOk();
        $this->assertGuest('portal');
        $this->post($link)->assertRedirect('/portal');
        $this->assertAuthenticatedAs($user, 'portal');

        $this->post('/portal/abmelden')->assertRedirect('/portal/anmelden');
        $this->post($link)->assertRedirect('/portal/anmelden');
        $this->assertGuest('portal');
    }

    #[Test]
    public function abmelden_im_portal_laesst_die_verwaltung_angemeldet(): void
    {
        // Verwaltung und Portal teilen sich im selben Browser die Sitzung (Sicherheitsprüfung N3)
        $user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        // Sitzungsschlüssel der beiden Guards, wie SessionGuard::getName() sie bildet
        $verwaltung = 'login_web_'.sha1(SessionGuard::class);
        $portal = 'login_portal_'.sha1(SessionGuard::class);

        $this->withSession([$verwaltung => $user->id, $portal => $user->id])
            ->post('/portal/abmelden')->assertRedirect('/portal/anmelden')
            ->assertSessionHas($verwaltung)
            ->assertSessionMissing($portal);
    }

    #[Test]
    public function ein_abgelaufener_link_zeigt_eine_verstaendliche_seite(): void
    {
        // Statt „403 Invalid signature“ (27.11.2026); der Statuscode bleibt
        $user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        $link = URL::temporarySignedRoute('portal.anmeldelink', now()->subMinute(), ['user' => $user->id]);

        $this->get($link)->assertForbidden()->assertSee('Dieser Link ist abgelaufen')
            ->assertSee('Neuen Anmeldelink anfordern')->assertSee(route('portal.anmelden'), false);
        $this->post($link)->assertForbidden()->assertSee('Dieser Link ist abgelaufen');
        $this->get('/portal/email-statt-brief-bestaetigen?code=1&signature=falsch')->assertForbidden()
            ->assertSee('Noch einmal mit dem Code aus dem Brief');
        $this->assertGuest('portal');
    }

    #[Test]
    public function die_anmeldeseite_meldet_einen_noch_angemeldeten_portalnutzer_ab(): void
    {
        // Familien-Tablet: Wer die Anmeldeseite öffnet, soll nicht in den Daten der vorigen Person bleiben (27.11.2026)
        $user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        $this->actingAs($user, 'portal')->get('/portal/anmelden')->assertOk()->assertSee('zur Sicherheit abgemeldet');
        $this->assertGuest('portal');

        // Ohne Anmeldung kein Hinweis
        $this->get('/portal/anmelden')->assertOk()->assertDontSee('zur Sicherheit abgemeldet');
    }

    #[Test]
    public function die_anmeldeseite_laesst_die_verwaltung_angemeldet(): void
    {
        $user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        $verwaltung = 'login_web_'.sha1(SessionGuard::class);
        $portal = 'login_portal_'.sha1(SessionGuard::class);

        $this->withSession([$verwaltung => $user->id, $portal => $user->id])
            ->get('/portal/anmelden')->assertOk()
            ->assertSessionHas($verwaltung)
            ->assertSessionMissing($portal);
    }

    #[Test]
    public function wer_schon_ein_konto_hat_bekommt_bei_der_registrierung_einen_anmeldelink(): void
    {
        app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');

        $this->post('/portal/registrieren', ['email' => 'mia@example.org']);

        $this->assertStringContainsString('Anmeldelink', $this->letzteMail()['betreff']);
    }

    /** N-02: Eine weitere Adresse der Person, etwa über den Code auf einem abgefangenen Brief, öffnet das Konto nicht */
    #[Test]
    public function anmeldelink_zum_bestehenden_konto_geht_nur_an_die_kontoadresse(): void
    {
        app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        $this->email($this->mia, 'fremd@example.org');

        $this->post('/portal/registrieren', ['email' => 'fremd@example.org'])->assertRedirect('/portal/gesendet');
        $this->assertSame(['mia@example.org'], array_column($this->mails, 'an'));
        $this->post('/portal/anmeldelink', ['email' => 'fremd@example.org'])->assertRedirect('/portal/gesendet');
        $this->assertCount(1, $this->mails);
    }

    #[Test]
    public function anmelden_mit_kennwort_und_gesperrtes_konto(): void
    {
        $user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');

        $this->post('/portal/anmelden', ['email' => 'mia@example.org', 'password' => 'falsch-falsch'])->assertSessionHasErrors('email');
        $this->assertGuest('portal');
        $this->post('/portal/anmelden', ['email' => 'Mia@Example.org', 'password' => 'sehr-geheim-1'])->assertRedirect('/portal');
        $this->assertAuthenticatedAs($user, 'portal');

        // Gesperrt: Die laufende Sitzung endet mit der nächsten Anfrage
        DB::transaction(function () use ($user): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            DB::table('users')->where('id', $user->id)->update(['gesperrt_ab' => now()->subMinute()]);
        });
        $this->get('/portal')->assertRedirect('/portal/anmelden');
        $this->assertGuest('portal');
    }

    #[Test]
    public function zehn_fehlversuche_sperren_das_konto_fuer_das_kennwort_auch_von_anderen_adressen(): void
    {
        $user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');

        // Jeder Versuch von einer anderen IP-Adresse: Die Drossel der Route (je IP) greift so nie
        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"])
                ->post('/portal/anmelden', ['email' => 'mia@example.org', 'password' => 'falsch-falsch'])->assertSessionHasErrors('email');
        }

        // Jetzt hilft auch das richtige Kennwort nicht, und die Sperre steht im Anmeldeprotokoll
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->post('/portal/anmelden', ['email' => 'Mia@Example.org', 'password' => 'sehr-geheim-1'])->assertSessionHasErrors('email');
        $this->assertGuest('portal');
        $this->assertSame(1, DB::table('anmeldeprotokoll')->where('ereignis', 'gesperrt')->where('email', 'mia@example.org')->count());

        // Nach Ablauf der Sperre geht es wieder; eine geglückte Anmeldung setzt den Zähler zurück
        $this->travel(16)->minutes();
        $this->post('/portal/anmelden', ['email' => 'mia@example.org', 'password' => 'sehr-geheim-1'])->assertRedirect('/portal');
        $this->assertAuthenticatedAs($user, 'portal');
    }

    #[Test]
    public function ohne_anmeldung_geht_es_zur_anmeldung(): void
    {
        $this->get('/portal')->assertRedirect('/portal/anmelden');
        $this->get('/portal/anmelden')->assertOk()->assertSee('Anmeldelink per E-Mail');
    }

    #[Test]
    public function anmeldelink_ohne_konto_legt_es_erst_beim_einloesen_an(): void
    {
        $this->post('/portal/anmeldelink', ['email' => 'MIA@example.org'])->assertRedirect('/portal/gesendet');
        $this->assertSame('mia@example.org', $this->letzteMail()['an']);
        $this->assertStringContainsString('Anmeldelink', $this->letzteMail()['betreff']);
        $link = $this->link();
        // Im Kommunikationsverlauf steht der Link nicht
        $this->assertStringNotContainsString('signature=', (string) DB::table('systemmail')->where('partner_id', $this->mia)->value('inhalt_html'));

        $this->get($link)->assertOk()->assertSee('Jetzt anmelden');
        $this->assertFalse(User::query()->where('email', 'mia@example.org')->exists());

        $this->post($link)->assertRedirect('/portal');
        $user = User::query()->where('email', 'mia@example.org')->sole();
        $this->assertAuthenticatedAs($user, 'portal');
        $this->assertGuest('web');
        $this->assertSame($this->mia, (int) DB::table('benutzer_partner')->where('user_id', $user->id)->value('partner_id'));
        $this->get('/portal')->assertOk()->assertSee('Willkommen, Mia Portal');

        // Nur einmal; der nächste Link ist der gewöhnliche für ein Konto
        $this->post('/portal/abmelden');
        $this->post($link)->assertRedirect('/portal/anmelden');
        $this->assertGuest('portal');
        $this->post('/portal/anmeldelink', ['email' => 'mia@example.org']);
        $this->post($this->link())->assertRedirect('/portal');
        $this->assertAuthenticatedAs($user, 'portal');
    }

    #[Test]
    public function anmeldelink_ohne_konto_laeuft_ab_und_laesst_sich_nicht_aendern(): void
    {
        $this->post('/portal/anmeldelink', ['email' => 'mia@example.org']);
        $link = $this->link();

        $this->post(str_replace('/anmeldelink-person/'.$this->mia, '/anmeldelink-person/'.($this->mia + 1), $link))->assertForbidden();
        $this->travel(16)->minutes();
        $this->post($link)->assertForbidden();
        $this->assertFalse(User::query()->where('email', 'mia@example.org')->exists());
    }

    #[Test]
    public function anmeldelink_ohne_konto_prueft_die_adresse_beim_einloesen_noch_einmal(): void
    {
        $this->post('/portal/anmeldelink', ['email' => 'mia@example.org']);
        $link = $this->link();
        // Inzwischen gehört die Adresse auch einer zweiten Person
        $ben = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Portal']);
        $this->email($ben, 'mia@example.org');

        $this->post($link)->assertRedirect('/portal/anmelden')->assertSessionHasErrors('email');
        $this->assertGuest('portal');
        $this->assertFalse(User::query()->where('email', 'mia@example.org')->exists());

        // Und ein neuer Anmeldelink kommt nicht, sondern der Hinweis
        $this->post('/portal/anmeldelink', ['email' => 'mia@example.org']);
        $this->assertStringContainsString('für mehrere Personen hinterlegt', $this->letzteMail()['text']);
        $this->assertStringNotContainsString('href=', $this->letzteMail()['text']);
    }

    #[Test]
    public function anmeldelink_ohne_konto_geht_nicht_mehr_wenn_es_inzwischen_einen_zugang_gibt(): void
    {
        $this->post('/portal/anmeldelink', ['email' => 'mia@example.org']);
        $link = $this->link();
        app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');

        $this->post($link)->assertRedirect('/portal/anmelden')->assertSessionHasErrors('email');
        $this->assertGuest('portal');
    }

    #[Test]
    public function gesperrtes_konto_bekommt_keinen_anmeldelink_und_kein_zweites_konto(): void
    {
        $user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        DB::transaction(function () use ($user): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            DB::table('users')->where('id', $user->id)->update(['gesperrt_ab' => now()->subMinute()]);
        });
        // Auch nicht über eine zweite Adresse derselben Person
        $this->email($this->mia, 'mia2@example.org');

        $this->post('/portal/anmeldelink', ['email' => 'mia@example.org'])->assertRedirect('/portal/gesendet');
        $this->post('/portal/anmeldelink', ['email' => 'mia2@example.org'])->assertRedirect('/portal/gesendet');

        $this->assertSame([], $this->mails);
    }

    #[Test]
    public function kennwort_nach_dem_anmeldelink_setzen(): void
    {
        $this->post('/portal/anmeldelink', ['email' => 'mia@example.org']);
        $this->post($this->link())->assertRedirect('/portal');
        $user = User::query()->where('email', 'mia@example.org')->sole();

        $this->post('/portal/kennwort')->assertRedirect('/portal')->assertSessionHas('status');
        $this->assertSame('mia@example.org', $this->letzteMail()['an']);
        $link = $this->link();
        $this->get($link)->assertOk()->assertSee('Kennwort speichern');
        $this->post($link, ['password' => 'sehr-geheim-2', 'password_confirmation' => 'sehr-geheim-2'])->assertRedirect('/portal');
        $this->assertTrue(Hash::check('sehr-geheim-2', (string) $user->fresh()?->password));
        $this->assertSame(1, DB::table('anmeldeprotokoll')->where('user_id', $user->id)->where('ereignis', 'kennwort_zurueckgesetzt')->count());

        // Nur einmal
        $this->post($link, ['password' => 'sehr-geheim-3', 'password_confirmation' => 'sehr-geheim-3'])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('sehr-geheim-2', (string) $user->fresh()?->password));
    }

    #[Test]
    public function ein_neues_kennwort_meldet_andere_geraete_ab_und_schickt_einen_hinweis(): void
    {
        $user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        $this->post('/portal/anmelden', ['email' => 'mia@example.org', 'password' => 'sehr-geheim-1'])->assertRedirect('/portal');
        $this->get('/portal')->assertOk();
        $anderesGeraet = request()->session()->all();
        $this->assertStringContainsString('login_portal_', implode(' ', array_keys($anderesGeraet)));

        $this->post('/portal/kennwort');
        $this->post($this->link(), ['password' => 'sehr-geheim-2', 'password_confirmation' => 'sehr-geheim-2'])->assertRedirect('/portal');
        $this->get('/portal')->assertOk();
        $this->assertSame('mia@example.org', $this->letzteMail()['an']);
        $this->assertStringContainsString('Kennwort', $this->letzteMail()['betreff']);
        $this->assertStringContainsString('Waren Sie das nicht?', $this->letzteMail()['text']);

        // Das andere Gerät hat noch die alte Sitzung
        app(AuthManager::class)->forgetGuards();
        $this->flushSession();
        $this->withSession($anderesGeraet)->get('/portal')->assertRedirect('/portal/anmelden');
        app(AuthManager::class)->forgetGuards();
        $this->get('/portal')->assertRedirect('/portal/anmelden');
        $this->assertTrue(Hash::check('sehr-geheim-2', (string) $user->fresh()?->password));
    }

    #[Test]
    public function ein_konto_mit_rolle_setzt_das_kennwort_nicht_im_portal(): void
    {
        $user = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->actingAs($user, 'portal');

        $this->post('/portal/kennwort')->assertRedirect('/portal')->assertSessionHasErrors('kennwort');
        $this->assertSame([], $this->mails);
    }
}
