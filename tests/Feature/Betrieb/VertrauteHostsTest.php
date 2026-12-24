<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Http\Middleware\VertrauteHosts;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Fundus antwortet nur unter dem Host aus APP_URL, Links entstehen nie aus dem Host der Anfrage (H1) */
final class VertrauteHostsTest extends TestCase
{
    #[Test]
    public function ein_fremder_host_wird_abgewiesen(): void
    {
        $this->get('http://angreifer.example/verwaltung/login')->assertStatus(400);
        $this->get('/verwaltung/login', ['X-Forwarded-Host' => 'angreifer.example'])->assertOk();
    }

    #[Test]
    public function localhost_bleibt_fuer_die_gesundheitspruefung_erreichbar(): void
    {
        $this->get('http://127.0.0.1:8080/up')->assertOk();
        $this->get('http://localhost/up')->assertOk();
    }

    #[Test]
    public function der_host_aus_app_url_steht_vorn_in_der_liste(): void
    {
        config(['app.url' => 'https://Fundus.Verein.example']);

        $this->assertSame(['^fundus\.verein\.example$', '^localhost$', '^127\.0\.0\.1$'], VertrauteHosts::muster());
    }

    #[Test]
    public function links_entstehen_aus_app_url_auch_bei_gefaelschtem_proxy_kopf(): void
    {
        // Ein gefälschtes X-Forwarded-Host eines vertrauten Proxys ändert die Links nicht
        $this->app['request']->headers->set('X-Forwarded-Host', 'angreifer.example');

        $this->assertStringStartsWith(rtrim((string) config('app.url'), '/').'/', URL::to('/portal'));
    }

    #[Test]
    public function mit_portal_url_steht_der_portalhost_in_der_liste(): void
    {
        config(['app.url' => 'https://Fundus.Verein.example', 'app.portal_url' => 'https://Portal.Verein.example/']);

        $this->assertSame(['^fundus\.verein\.example$', '^portal\.verein\.example$', '^localhost$', '^127\.0\.0\.1$'], VertrauteHosts::muster());

        // Derselbe Host wie APP_URL ist keine eigene Portaladresse
        config(['app.portal_url' => 'https://fundus.verein.example']);
        $this->assertSame(['^fundus\.verein\.example$', '^localhost$', '^127\.0\.0\.1$'], VertrauteHosts::muster());
    }

    #[Test]
    public function ohne_portal_url_entstehen_portallinks_aus_app_url(): void
    {
        $this->assertSame('', (string) config('app.portal_url'));
        $this->assertSame(rtrim((string) config('app.url'), '/').'/portal/anmelden', route('portal.anmelden'));
        $this->assertStringStartsWith(rtrim((string) config('app.url'), '/').'/portal/anmeldelink/7?expires=',
            URL::temporarySignedRoute('portal.anmeldelink', now()->addMinutes(5), ['user' => 7]));
    }
}
