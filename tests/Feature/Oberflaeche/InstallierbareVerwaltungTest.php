<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Schnellsuche;
use App\Filament\Seitenwechsel;
use App\Http\Controllers\Verwaltung\ServiceWorker;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Verwaltung als installierbare App mit Seitenwechsel ohne Neuladen (30.11.2026, E-54):
 * SPA-Modus samt Ausnahmen, Manifest, Symbole, Service Worker, Offline-Seite, Abmelden mit Clear-Site-Data,
 * Schnellsuche in der Titelleiste.
 */
final class InstallierbareVerwaltungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    // ---------------------------------------------------------------- SPA-Modus

    #[Test]
    public function seiten_wechseln_ohne_neuladen_aber_ohne_vorladen(): void
    {
        $panel = Filament::getPanel('verwaltung');
        $this->assertNotNull($panel);
        $this->assertTrue($panel->hasSpaMode());
        $this->assertFalse($panel->hasSpaPrefetching(), 'Vorladen beim Überfahren trüge Lesezugriffe ins Zugriffsprotokoll ein, die nie stattfanden');
        $this->assertSame(Seitenwechsel::AUSNAHMEN, $panel->getSpaUrlExceptions());
    }

    /**
     * Jede eigene Route, die keine Filament-Seite ist (Datei, PDF, Export, Weiterleitung nach außen), darf nicht per
     * wire:navigate geladen werden. Kommt eine neue hinzu, schlägt dieser Test an, bis sie in Seitenwechsel::AUSNAHMEN steht.
     */
    #[Test]
    public function dateien_portal_und_formulare_sind_vom_seitenwechsel_ausgenommen(): void
    {
        $this->anmelden(Rolle::Vorsitz);
        $this->get('/verwaltung')->assertOk(); // Panel bedient: FilamentView kennt SPA-Modus und Ausnahmen

        $geprueft = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            $controller = (string) ($route->getAction('controller') ?? '');
            $eigeneDatei = str_starts_with($uri, 'verwaltung/') && str_starts_with($controller, 'App\\Http\\Controllers\\');
            $aussen = preg_match('#^(portal|p|formulare|kalender)(/|$)#', $uri) === 1;
            if (! in_array('GET', $route->methods(), true) || (! $eigeneDatei && ! $aussen)) {
                continue;
            }
            $adresse = url((string) preg_replace('/\{[^}]+\}/', '1', $uri));
            $this->assertFalse(FilamentView::hasSpaMode($adresse), "{$adresse} würde per wire:navigate geladen; in App\\Filament\\Seitenwechsel::AUSNAHMEN aufnehmen");
            $geprueft++;
        }
        $this->assertGreaterThan(10, $geprueft);

        $this->assertTrue(FilamentView::hasSpaMode(url('verwaltung/mitglieder/partner')), 'Seiten der Verwaltung wechseln ohne Neuladen');
    }

    #[Test]
    public function seitenleiste_und_kopf_der_seite(): void
    {
        $this->anmelden(Rolle::Vorsitz);

        $this->get('/verwaltung')->assertOk()
            ->assertSee('wire:navigate', false)
            ->assertSee('<link rel="manifest" href="/verwaltung/app/manifest.webmanifest">', false)
            ->assertSee('<meta name="theme-color" content="#0f766e">', false)
            ->assertSee('rel="apple-touch-icon" href="/verwaltung/app/symbol-180.png"', false)
            ->assertSee('data-navigate-track', false)
            // Titelleiste mit zweitem Suchfeld (nur sichtbar, wenn das Overlay an ist)
            ->assertSee('class="fu-titelleiste-leiste"', false)
            ->assertSee('id="fu-schnellsuche-titel"', false);
    }

    #[Test]
    public function schnellsuche_in_der_titelleiste_hat_eigene_ids(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        Livewire::test(Schnellsuche::class, ['ort' => 'titel'])
            ->assertSeeHtml('id="fu-schnellsuche-titel"')
            ->assertSeeHtml('aria-controls="fu-schnellsuche-titel-treffer"')
            ->assertDontSeeHtml('id="fu-schnellsuche"')
            ->assertDontSeeHtml('$store.sidebar.isOpen');
    }

    // ---------------------------------------------------------------- Manifest und Symbole

    #[Test]
    public function manifest_ohne_anmeldung_und_ohne_sitzung(): void
    {
        $antwort = $this->get('/verwaltung/app/manifest.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json');
        $this->assertSame([], $antwort->headers->getCookies(), 'Das Manifest legt keine Sitzung an');

        $m = $antwort->json();
        $this->assertSame('/verwaltung/', $m['scope'], 'Portal und Formulare öffnen sich weiter im Browser');
        $this->assertSame('/verwaltung', $m['start_url']);
        $this->assertSame('standalone', $m['display']);
        $this->assertSame(['window-controls-overlay', 'standalone'], $m['display_override']);
        $this->assertSame('Fundus', $m['short_name']);
        $this->assertStringStartsWith('Fundus', $m['name']);
        $this->assertSame(['192x192', '192x192', '512x512', '512x512'], array_column($m['icons'], 'sizes'));
        $this->assertSame(['any', 'maskable', 'any', 'maskable'], array_column($m['icons'], 'purpose'));
    }

    #[Test]
    public function ohne_logo_das_fundus_symbol(): void
    {
        foreach (['symbol-192.png' => 192, 'symbol-512-maskable.png' => 512, 'symbol-180.png' => 192] as $datei => $kante) {
            $antwort = $this->get('/verwaltung/app/'.$datei)->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->assertSame($kante, getimagesizefromstring((string) $antwort->getContent())[0] ?? null, $datei);
        }
        $this->get('/verwaltung/app/symbol-100.png')->assertNotFound();
    }

    #[Test]
    public function mit_logo_das_vereinslogo_quadratisch(): void
    {
        Storage::fake('dokumente');
        $this->travelTo('2026-05-04 10:00');
        $this->actingAs($this->mitZweitemFaktor($this->konto('Schrift')));
        $bild = imagecreatetruecolor(600, 240);
        imagefill($bild, 0, 0, (int) imagecolorallocate($bild, 31, 95, 139));
        $pfad = (string) tempnam(sys_get_temp_dir(), 'logo');
        imagepng($bild, $pfad);
        $logo = app(Dokumente::class)->ablegen($pfad, 'logo.png', 'logo', Eingangsweg::Upload, '2026-05-04', 'erscheinungsbild');
        app(Vereinsparameter::class)->festlegen('verein.logo', '2026-01-01', $logo, kommentar: 'Test', heute: '2026-05-04');
        auth()->logout();

        $manifest = $this->get('/verwaltung/app/manifest.webmanifest')->json();
        $this->assertMatchesRegularExpression('#^/verwaltung/app/symbol-192\.png\?v=\d+$#', $manifest['icons'][0]['src'], 'Neues Logo, neue Adresse');

        $antwort = $this->get('/verwaltung/app/symbol-512.png')->assertOk();
        $png = (string) $antwort->getContent();
        [$breite, $hoehe] = getimagesizefromstring($png) ?: [0, 0];
        $this->assertSame([512, 512], [$breite, $hoehe]);
        // Mitte trägt das Logo (blau), die Ecke bleibt durchsichtig
        $this->assertSame(['red' => 31, 'green' => 95, 'blue' => 139, 'alpha' => 0], $this->farbe($png, 256, 256));
        $this->assertSame(127, $this->farbe($png, 2, 2)['alpha']);

        // maskable: weißer Rand, damit das System zuschneiden kann
        $this->assertSame(['red' => 255, 'green' => 255, 'blue' => 255, 'alpha' => 0],
            $this->farbe((string) $this->get('/verwaltung/app/symbol-512-maskable.png')->getContent(), 2, 2));

        $etag = (string) $antwort->headers->get('ETag');
        $this->get('/verwaltung/app/symbol-512.png', ['If-None-Match' => $etag])->assertStatus(304);
    }

    // ---------------------------------------------------------------- Service Worker und Offline-Seite

    #[Test]
    public function service_worker_speichert_nur_statische_dateien(): void
    {
        $antwort = $this->get('/verwaltung/app/sw.js')->assertOk()
            ->assertHeader('Service-Worker-Allowed', '/verwaltung/')
            ->assertHeader('Cache-Control', 'no-cache, private');
        $this->assertStringStartsWith('text/javascript', (string) $antwort->headers->get('Content-Type'));
        $js = (string) $antwort->getContent();

        $this->assertStringContainsString("const CACHE = '".ServiceWorker::cachename()."';", $js);
        $this->assertStringContainsString("const OFFLINE = '/verwaltung/app/offline';", $js);
        $this->assertStringNotContainsString('__CACHE__', $js);
        // Die Liste der gespeicherten Pfade nennt keine Seite der Verwaltung und nichts von Livewire
        $this->assertSame(1, preg_match('/const STATISCH = \[(.*?)\];/s', $js, $treffer));
        $muster = $treffer[1] ?? '';
        $this->assertStringNotContainsString('verwaltung', $muster);
        $this->assertStringNotContainsString('livewire', $muster);
        $this->assertStringContainsString('\/build\/assets\/', $muster);
    }

    #[Test]
    public function offline_seite_ohne_daten_und_ohne_fremde_dateien(): void
    {
        $antwort = $this->get('/verwaltung/app/offline')->assertOk()->assertSee('Keine Verbindung zum Server');
        $html = (string) $antwort->getContent();
        $this->assertDoesNotMatchRegularExpression('#(src|href)="(https?:)?//#', $html);
        $this->assertSame([], $antwort->headers->getCookies());
    }

    // ---------------------------------------------------------------- Abmelden

    #[Test]
    public function abmelden_leert_den_browser_zwischenspeicher(): void
    {
        $this->anmelden(Rolle::Vorsitz);

        $this->post(route('filament.verwaltung.auth.logout'))->assertRedirect()
            ->assertHeader('Clear-Site-Data', '"cache"');
        $this->assertGuest();
    }

    /** @return array{red: int, green: int, blue: int, alpha: int} */
    private function farbe(string $png, int $x, int $y): array
    {
        $bild = imagecreatefromstring($png);
        $this->assertNotFalse($bild);
        $index = imagecolorat($bild, $x, $y);
        $this->assertIsInt($index);

        return imagecolorsforindex($bild, $index);
    }
}
