<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Filament\Seiten\KennwortAnfordern;
use App\Filament\Seiten\KennwortSetzen;
use App\Models\User;
use App\Zugang\KennwortLink;
use App\Zugang\KennwortNachricht;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/**
 * Kennwort zurücksetzen in der Verwaltung, der ganze Ablauf: Link anfordern, E-Mail, Link öffnen, absenden
 * (19.11.2026: Zurücksetzen scheiterte, Meldungen kamen als rohe Schlüssel).
 */
final class KennwortZuruecksetzenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string NEU = 'ein-neues-kennwort-1';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Filament::setCurrentPanel('verwaltung');
    }

    private function verwaltungskonto(): User
    {
        $u = $this->konto('Heike Muster');
        $this->aktiveRolle($u, Rolle::Administrator);

        return $u;
    }

    /** Link der zuletzt verschickten E-Mail */
    private function link(User $u): string
    {
        $url = '';
        Notification::assertSentTo($u, KennwortNachricht::class, function (KennwortNachricht $n) use (&$url): bool {
            $url = $n->url;

            return true;
        });

        return $url;
    }

    /** @return array<string, string> */
    private function parameter(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        /** @var array<string, string> $q */
        return $q;
    }

    /** @return Testable<Component> */
    private function absenden(string $url, string $kennwort, ?string $wiederholung = null): Testable
    {
        return Livewire::withQueryParams($this->parameter($url))->test(KennwortSetzen::class)
            ->set('password', $kennwort)
            ->set('passwordConfirmation', $wiederholung ?? $kennwort)
            ->call('resetPassword');
    }

    #[Test]
    public function mit_dem_link_aus_der_mail_klappt_es_auch_wenn_die_seite_zweimal_geoeffnet_wird(): void
    {
        $u = $this->verwaltungskonto();
        $this->assertSame(Password::RESET_LINK_SENT, app(KennwortLink::class)->senden($u->email));
        $url = $this->link($u);

        // Zweimal öffnen ändert nichts
        $this->get($url)->assertOk()->assertSee('Kennwort');
        $this->get($url)->assertOk();

        $this->absenden($url, self::NEU)->assertHasNoErrors()->assertRedirect();
        $this->assertTrue(Hash::check(self::NEU, (string) $u->fresh()?->password));
    }

    #[Test]
    public function der_link_meldet_alle_konten_im_browser_ab(): void
    {
        // Wunsch 20.11.2026: Vorher leitete die Seite eine angemeldete Person einfach auf die Startseite um
        $admin = $this->verwaltungskonto();
        $neu = $this->konto('Nora Neu');
        app(KennwortLink::class)->senden($neu->email);
        $url = $this->link($neu);

        $this->actingAs($admin, 'web')->actingAs($admin, 'portal');
        $this->get($url)->assertOk()->assertSee('Kennwort');

        $this->assertGuest('web');
        $this->assertGuest('portal');
        $this->absenden($url, self::NEU)->assertHasNoErrors();
        $this->assertTrue(Hash::check(self::NEU, (string) $neu->fresh()?->password));
    }

    #[Test]
    public function die_mail_ist_deutsch_und_sagt_dass_nur_der_neueste_link_gilt(): void
    {
        $u = $this->verwaltungskonto();
        app(KennwortLink::class)->senden($u->email);
        $nachricht = null;
        Notification::assertSentTo($u, KennwortNachricht::class, function (KennwortNachricht $n) use (&$nachricht): bool {
            $nachricht = $n;

            return true;
        });
        $this->assertInstanceOf(KennwortNachricht::class, $nachricht);
        $mail = $nachricht->toMail($u);
        $html = (string) $mail->render();

        $this->assertStringStartsWith('Kennwort für Fundus setzen', (string) $mail->subject);
        $this->assertStringContainsString('Kennwort jetzt setzen', $html);
        $this->assertStringContainsString('gilt nur noch der neueste', $html);
        $this->assertStringNotContainsString('Reset Password', $html);
    }

    #[Test]
    public function ein_zweiter_link_macht_den_ersten_ungueltig_und_die_seite_sagt_das_klar(): void
    {
        $u = $this->verwaltungskonto();
        app(KennwortLink::class)->senden($u->email);
        $erster = $this->link($u);

        // Eine Minute später fordert die Person noch einmal an
        $this->travel(2)->minutes();
        Notification::fake();
        $this->assertSame(Password::RESET_LINK_SENT, app(KennwortLink::class)->senden($u->email));
        $zweiter = $this->link($u);

        // Der erste Link führt gleich zur Seite „Link anfordern“, mit Meldung in Klartext
        Livewire::withQueryParams($this->parameter($erster))->test(KennwortSetzen::class)
            ->assertRedirect(Filament::getRequestPasswordResetUrl())
            ->assertNotified(__(Password::INVALID_TOKEN));
        $this->assertStringContainsString('durch einen neueren Link ersetzt', __(Password::INVALID_TOKEN));

        // Der zweite Link geht
        $this->absenden($zweiter, self::NEU)->assertHasNoErrors();
        $this->assertTrue(Hash::check(self::NEU, (string) $u->fresh()?->password));
    }

    #[Test]
    public function abgelaufener_link_wird_beim_oeffnen_erkannt(): void
    {
        $u = $this->verwaltungskonto();
        app(KennwortLink::class)->senden($u->email);
        $url = $this->link($u);
        $this->travel(61)->minutes();

        Livewire::withQueryParams($this->parameter($url))->test(KennwortSetzen::class)
            ->assertRedirect(Filament::getRequestPasswordResetUrl());
    }

    #[Test]
    public function tippfehler_verbrauchen_keinen_versuch(): void
    {
        $u = $this->verwaltungskonto();
        app(KennwortLink::class)->senden($u->email);
        $url = $this->link($u);

        // Zu kurz, dann ungleich, dann richtig: Die Bremse (zwei Versuche je Minute) zählt nur den letzten
        $this->absenden($url, 'kurz')->assertHasErrors(['password']);
        $this->absenden($url, self::NEU, self::NEU.'x')->assertHasErrors(['password']);
        $this->absenden($url, self::NEU)->assertHasNoErrors();
        $this->assertTrue(Hash::check(self::NEU, (string) $u->fresh()?->password));
    }

    #[Test]
    public function fehlermeldungen_am_feld_sind_deutsch(): void
    {
        $u = $this->verwaltungskonto();
        app(KennwortLink::class)->senden($u->email);
        $url = $this->link($u);

        $fehler = $this->absenden($url, self::NEU, self::NEU.'x')->errors()->get('password');
        $this->assertNotEmpty($fehler);
        $this->assertStringContainsString('übereinstimmen', (string) $fehler[0]);
        $fehler = $this->absenden($url, 'kurz')->errors()->get('password');
        $this->assertStringContainsString('mindestens 12 Zeichen', (string) $fehler[0]);
    }

    #[Test]
    public function anfordern_verraet_nicht_ob_es_ein_konto_gibt(): void
    {
        $u = $this->verwaltungskonto();

        Livewire::test(KennwortAnfordern::class)->set('data.email', 'niemand@example.org')->call('request')
            ->assertNotified(__(Password::RESET_LINK_SENT));
        Livewire::test(KennwortAnfordern::class)->set('data.email', $u->email)->call('request')
            ->assertNotified(__(Password::RESET_LINK_SENT));
        Notification::assertSentTo($u, KennwortNachricht::class);
    }

    #[Test]
    public function sofort_nochmal_anfordern_erklaert_die_wartezeit(): void
    {
        $u = $this->verwaltungskonto();
        app(KennwortLink::class)->senden($u->email);

        $this->assertSame(Password::RESET_THROTTLED, app(KennwortLink::class)->senden($u->email));
        $this->assertStringContainsString('frühestens nach einer Minute', __(Password::RESET_THROTTLED));
        $this->assertFalse(Str::contains(__(Password::RESET_THROTTLED), 'passwords.'));
    }

    #[Test]
    public function neues_konto_ohne_freigegebene_rolle_setzt_sein_kennwort_schon(): void
    {
        $u = $this->konto('Neu Angelegt');
        app(KennwortLink::class)->senden($u->email);

        $this->absenden($this->link($u), self::NEU)->assertHasNoErrors()
            ->assertNotified(__(Password::PASSWORD_RESET));
        $this->assertTrue(Hash::check(self::NEU, (string) $u->fresh()?->password));
    }

    #[Test]
    public function gesperrtes_konto_bekommt_kein_neues_kennwort(): void
    {
        $u = $this->verwaltungskonto();
        app(KennwortLink::class)->senden($u->email);
        $url = $this->link($u);
        Kontextpflicht::testaufbau(fn () => $u->forceFill(['gesperrt_ab' => now()->subMinute()])->save());
        $vorher = (string) $u->fresh()?->password;

        $this->absenden($url, self::NEU)->assertNotified(__(Password::INVALID_USER));
        $this->assertSame($vorher, (string) $u->fresh()?->password);
    }
}
