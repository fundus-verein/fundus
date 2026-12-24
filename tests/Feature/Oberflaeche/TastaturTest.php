<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\Vorstand\Beschlussliste;
use App\Filament\Tabelle\Blaetterliste;
use App\Filament\Tastatur;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Models\Kontoumsatz;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Vorstand\MitMitgliedern;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Tastenkürzel (26.11.2026, Fachkonzept 19.2). Die Tasten selbst wertet resources/js/tastatur.js im Browser
 * aus; hier geprüft wird, was PHP dazu liefert: die markierten Knöpfe und das Blättern dahinter.
 */
final class TastaturTest extends TestCase
{
    use DatabaseTransactions;
    use MitMitgliedern;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    /** @return list<int> drei Beschlüsse, in der Liste neueste zuerst */
    private function dreiBeschluesse(): array
    {
        $vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        $ids = [];
        foreach (['2026-01-10' => 'Erster', '2026-02-10' => 'Zweiter', '2026-03-10' => 'Dritter'] as $am => $titel) {
            $ids[] = app(Beschluesse::class)->erfassen($vorstand, $am, 'sitzung', $titel, 'Wortlaut '.$titel.'.');
        }

        return array_reverse($ids);
    }

    #[Test]
    public function fenster_blaettert_in_der_reihenfolge_der_liste_und_ueber_die_seitengrenze(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        [$dritter, $zweiter, $erster] = array_map(strval(...), $this->dreiBeschluesse());

        // Eine Zeile je Seite: Der zweite Beschluss steht erst auf Seite 2 (records()-Tabelle findet ihn nur dort)
        Livewire::test(Beschlussliste::class)
            ->set('tableRecordsPerPage', 1)
            ->assertActionDisabled([TestAction::make('ansehen')->table($dritter), TestAction::make('vorige')])
            ->assertActionEnabled([TestAction::make('ansehen')->table($dritter), TestAction::make('naechste')])
            ->callAction([TestAction::make('ansehen')->table($dritter), TestAction::make('naechste')])
            ->assertActionMounted(TestAction::make('ansehen')->table($zweiter))
            ->assertMountedActionModalSee('Zweiter')
            ->assertSet('paginators.page', 2)
            ->call('unmountAction')
            ->callAction([TestAction::make('ansehen')->table($zweiter), TestAction::make('naechste')])
            ->assertActionMounted(TestAction::make('ansehen')->table($erster))
            ->call('unmountAction')
            ->assertActionDisabled([TestAction::make('ansehen')->table($erster), TestAction::make('naechste')])
            ->callAction([TestAction::make('ansehen')->table($erster), TestAction::make('vorige')])
            ->assertActionMounted(TestAction::make('ansehen')->table($zweiter));
    }

    #[Test]
    public function knoepfe_tragen_ihre_taste_fuer_skript_und_screenreader(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $this->dreiBeschluesse();

        Livewire::test(Beschlussliste::class)
            ->assertSeeHtml('data-fundus-taste="neu"')          // „Beschluss erfassen“: Taste N
            ->assertSeeHtml('aria-keyshortcuts="N"')
            ->assertSeeHtml('data-fundus-taste="oeffnen"');     // „Ansehen“ je Zeile: Enter auf der markierten Zeile

        $this->assertSame('ArrowRight', Tastatur::TASTEN['naechste']);
    }

    #[Test]
    public function enter_oeffnet_in_kontoumsaetzen_buchen_und_in_belegen_den_naechsten_schritt(): void
    {
        // Listen ohne Fenster „Ansehen“: Enter auf der markierten Zeile klickt den Hauptschritt der Zeile
        $this->anmelden(Rolle::Kasse);
        $jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        app(Kontoumsaetze::class)->erfassen($giro, '2027-02-01', '24.00', ['verwendungszweck' => 'Testzweck']);
        app(Belege::class)->anlegen($jahr, 'rechnung', '2027-01-28', aussteller: 'Testdruckerei', betrag: '-12.00', ablageort: 'Ordner 2027');

        Livewire::test(Kontoumsatzliste::class)
            ->assertSeeHtml('data-fundus-taste="oeffnen"')
            ->assertSeeHtml('aria-keyshortcuts="Enter"');
        Livewire::test(Belegliste::class)
            ->assertSeeHtml('data-fundus-taste="oeffnen"');
    }

    #[Test]
    public function strg_enter_loest_im_fenster_den_schritt_und_naechste_aus(): void
    {
        // Die Knöpfe „… und nächste“ tragen die Rolle „weiter“; tastatur.js klickt sie bei Strg+Enter statt zu speichern
        $this->anmelden(Rolle::Kasse);
        app(Geschaeftsjahre::class)->anlegen(2027);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $umsatz = Kontoumsatz::liste()->findOrFail(app(Kontoumsaetze::class)->erfassen($giro, '2027-02-01', '24.00', ['verwendungszweck' => 'Testzweck']));

        Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($umsatz))
            ->assertMountedActionModalSeeHtml('data-fundus-taste="weiter"')
            ->assertMountedActionModalSeeHtml('aria-keyshortcuts="Control+Enter"');
        $this->assertSame('Control+Enter', Tastatur::TASTEN['weiter']);
    }

    #[Test]
    public function partneransicht_blaettert_durch_die_mitgliederliste(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $anna = $this->mitgliedAnlegen('Anna', 'Albers');
        $bernd = $this->mitgliedAnlegen('Bernd', 'Bauer');
        $clara = $this->mitgliedAnlegen('Clara', 'Conrad');

        // Die Liste merkt sich beim Zeichnen ihre Reihenfolge (nach Name), hier mit Suche nur zwei davon
        Livewire::test(Mitgliederliste::class)->searchTable('a')->assertSee('Anna Albers');
        Livewire::test(Mitgliederliste::class);
        $this->assertSame($bernd, Blaetterliste::nachbar('mitglieder', $anna, 1));
        $this->assertNull(Blaetterliste::nachbar('mitglieder', $anna, -1));
        $this->assertSame('2 von 3', Blaetterliste::stelle('mitglieder', $bernd));

        Livewire::test(PartnerAnsicht::class, ['partner' => $bernd, 'liste' => 'mitglieder', 'reiter' => 'uebersicht'])
            ->assertActionVisible('naechste')
            ->callAction('naechste')
            ->assertRedirect(PartnerAnsicht::getUrl(['partner' => $clara, 'reiter' => 'uebersicht', 'liste' => 'mitglieder']));

        Livewire::test(PartnerAnsicht::class, ['partner' => $clara, 'liste' => 'mitglieder'])
            ->assertActionDisabled('naechste')
            ->assertActionEnabled('vorige');

        // Direkt geöffnet (ohne Liste): keine Knöpfe
        Livewire::test(PartnerAnsicht::class, ['partner' => $bernd])
            ->assertActionHidden('naechste')
            ->assertActionHidden('vorige');
    }

    #[Test]
    public function reiter_tragen_ihre_nummer_fuer_alt_ziffer(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        $html = (string) $this->get(Mitgliederliste::getUrl(panel: 'verwaltung'))->assertOk()->getContent();
        // Erster Reiter Mitglieder = Alt+1, zweiter Partner = Alt+2; das Zahnrad zählt nicht mit
        $this->assertMatchesRegularExpression('/data-fundus-reiter="1"[^>]*aria-keyshortcuts="Alt\+1"|aria-keyshortcuts="Alt\+1"[^>]*data-fundus-reiter="1"/', $html);
        $this->assertSame(1, substr_count($html, 'data-fundus-reiter="2"'));
        $this->assertStringNotContainsString('data-fundus-reiter="10"', $html);
        preg_match('/<a[^>]*data-fundus-reiter="2"[^>]*>.*?<\/a>/s', $html, $zweiter);
        $this->assertStringContainsString('Partner', $zweiter[0] ?? '');
    }
}
