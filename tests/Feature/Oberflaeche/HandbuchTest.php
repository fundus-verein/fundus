<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Handbuchhilfe;
use App\Filament\Seiten\Handbuch as Handbuchseite;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Handbuch\Handbuch;
use App\Zugang\Rolle;
use Filament\Clusters\Cluster;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Handbuch in Fundus: jede Seite springt zu einem Abschnitt, den es gibt; Links und Bilder zeigen auf Fundus */
final class HandbuchTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function jede_seite_hat_ein_ziel_und_jeder_anker_steht_im_handbuch(): void
    {
        $panel = Filament::getPanel('verwaltung');
        $seiten = array_values(array_filter($panel?->getPages() ?? [], fn (string $s): bool => ! is_subclass_of($s, Cluster::class)));
        // Die Profilseite (Zusammenfassung per E-Mail, 11.3) registriert das Panel selbst, nicht über getPages()
        $seiten[] = $panel?->getProfilePage();
        $this->assertNotEmpty($seiten);
        foreach ($seiten as $seite) {
            $this->assertArrayHasKey($seite, Handbuch::ZIELE, "Seite ohne Handbuch-Ziel: $seite (App\\Handbuch\\Handbuch::ZIELE)");
        }

        $handbuch = app(Handbuch::class);
        foreach (array_keys(Handbuch::ZIELE) as $seite) {
            $this->assertContains($seite, $seiten, "Ziel für eine Seite, die es nicht gibt: $seite");
            [$kapitel, $anker] = Handbuch::ziel($seite);
            $this->assertTrue(Handbuch::gibtEs($kapitel), "Kapitel fehlt: $kapitel ($seite)");
            if ($anker !== '') {
                $this->assertContains($anker, array_column($handbuch->kapitel($kapitel)['abschnitte'], 'anker'), "Anker fehlt: $kapitel#$anker ($seite)");
                $this->assertStringContainsString('id="'.$anker.'"', $handbuch->kapitel($kapitel)['html']);
            }
        }
    }

    #[Test]
    public function kapitel_verlinken_auf_fundus_und_zeigen_nur_helle_bilder(): void
    {
        $html = app(Handbuch::class)->kapitel('beitraege-und-lastschrift')['html'];

        $this->assertStringContainsString('handbuch?kapitel=kassenbuch"', $html);
        $this->assertStringContainsString('handbuch?kapitel=mitglieder#'.rawurlencode('beiträge').'-und-bank"', $html);
        $this->assertStringNotContainsString('.md', $html);
        $this->assertStringNotContainsString('-dunkel.png', $html);
        $this->assertStringContainsString('/verwaltung/handbuch/bilder/beitraege-beitragssaetze.png', $html);
        // Links auf Dateien außerhalb des Handbuchs (Anleitung für Mitwirkende) werden zu Text
        $this->assertStringContainsString('<span>Screenshots und Handbuch-Daten neu erzeugen</span>', app(Handbuch::class)->kapitel('README')['html']);
    }

    #[Test]
    public function seite_zeigt_kapitel_und_sucht(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        Livewire::withQueryParams(['kapitel' => 'kassenbuch'])->test(Handbuchseite::class)
            ->assertSee('4. Kassenbuch')->assertSee('Kassenprüfung')
            // Auf dem Handy klappt „Inhalt“ die Kapitelliste auf (anfangs zu, die Suche bleibt sichtbar)
            ->assertSeeHtml('class="hb-inhalt-knopf"')->assertSeeHtml('aria-controls="hb-liste"')
            ->set('suche', 'Rücklastschrift')->assertSee('Lastschrift')->assertSee('3. Beiträge & Lastschrift');

        // Unbekanntes Kapitel: Anfang des Handbuchs statt Fehler
        Livewire::withQueryParams(['kapitel' => '../.env'])->test(Handbuchseite::class)->assertSee('Handbuch für den Verein');
    }

    #[Test]
    public function fragezeichen_am_titel_zeigt_den_abschnitt_im_seitenpanel(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        $html = (string) $this->get(Mitgliederliste::getUrl(panel: 'verwaltung'))->assertOk()->getContent();
        // (?) direkt nach der Überschrift, ohne Tab-Stopp; kein Knopf „Handbuch“ mehr in der Aktionsleiste
        $titel = (int) strpos($html, '<h1 class="fi-header-heading">');
        $hilfe = (int) strpos($html, 'wire:key="handbuchhilfe"');
        $this->assertGreaterThan($titel, $hilfe);
        $this->assertLessThan(300, $hilfe - (int) strpos($html, '</h1>', $titel), 'Das (?) steht direkt nach der Überschrift');
        $this->assertStringContainsString('<button type="button" tabindex="-1" class="fu-hilfe-knopf"', $html);
        $this->assertStringNotContainsString('fi-handbuch-knopf', $html);

        // Der Abschnitt kommt erst beim Öffnen, mit seinen Unterabschnitten, aber ohne den nächsten Abschnitt
        Livewire::test(Handbuchhilfe::class, ['seite' => Mitgliederliste::class])
            ->assertDontSeeHtml('id="mitgliederliste"')
            ->call('laden')
            ->assertSeeHtml('id="mitgliederliste"')
            ->assertDontSeeHtml('id="neues-mitglied-aufnehmen"')
            ->assertSee('Handbuch › ')
            ->assertSeeHtml(e(Handbuchseite::getUrl(['kapitel' => 'mitglieder']).'#mitgliederliste'))
            ->call('ganzesKapitel')
            ->assertSeeHtml('id="partner"');

        $this->assertFalse(Handbuchhilfe::sichtbar(Handbuchseite::class));
    }

    #[Test]
    public function abschnitt_endet_vor_der_naechsten_ueberschrift_gleicher_ebene(): void
    {
        $handbuch = app(Handbuch::class);
        $abschnitt = $handbuch->abschnittHtml('mitglieder', 'mitgliederliste');

        $this->assertStringStartsWith('<h2 id="mitgliederliste">', $abschnitt);
        $this->assertStringNotContainsString('id="neues-mitglied-aufnehmen"', $abschnitt);
        // unbekannter Anker: das ganze Kapitel
        $this->assertSame($handbuch->kapitel('mitglieder')['html'], $handbuch->abschnittHtml('mitglieder', 'gibt-es-nicht'));
    }

    #[Test]
    public function bilder_nur_angemeldet_und_nur_hell(): void
    {
        $this->get('/verwaltung/handbuch/bilder/grundlagen-start.png')->assertRedirect();

        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->get('/verwaltung/handbuch/bilder/grundlagen-start.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/verwaltung/handbuch/bilder/grundlagen-start-dunkel.png')->assertNotFound();
        $this->get('/verwaltung/handbuch/bilder/gibt-es-nicht.png')->assertNotFound();
        $this->get('/verwaltung/handbuch/bilder/..%2F..%2F.env')->assertNotFound();
    }
}
