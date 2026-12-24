<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Schnellsuche;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Lastschrift\Bankverbindungen;
use App\Partner\Schnellsuche as Suche;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Vorstand\MitMitgliedern;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Schnellsuche „Person suchen“ oben in der Seitenleiste (28.11.2026, A11/T4, Fachkonzept 19.2).
 * Strg+K selbst wertet resources/js/tastatur.js aus; hier geprüft werden Suche, Rechte und Ausgabe.
 */
final class SchnellsucheTest extends TestCase
{
    use DatabaseTransactions;
    use MitMitgliedern;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    /** @return list<int> */
    private function treffer(string $text): array
    {
        return array_column(app(Suche::class)->finden($text), 'id');
    }

    #[Test]
    public function findet_nach_name_und_mitgliedsnummer(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $anna = $this->mitgliedAnlegen('Anna', 'Schnellfinder');
        $bernd = $this->mitgliedAnlegen('Bernd', 'Woanders');
        $nummer = (int) DB::table('mitgliedschaft')->where('partner_id', $bernd)->value('mitgliedsnummer');

        $this->assertSame([$anna], $this->treffer('schnellfind'));
        $this->assertSame([], $this->treffer('s'), 'Ein Buchstabe sucht noch nicht');
        $this->assertContains($bernd, $this->treffer((string) $nummer));
        // So, wie die Nummer angezeigt wird (Vereinsparameter mitgliedschaft.nummer_format)
        $angezeigt = app(Suche::class)->finden('Woanders')[0]['mitgliedsnummer'];
        $this->assertNotNull($angezeigt);
        $this->assertContains($bernd, $this->treffer($angezeigt));
    }

    #[Test]
    public function iban_nur_mit_recht_bankdaten_sehen(): void
    {
        $anna = $this->mitgliedAnlegen('Anna', 'Kontoinhaberin');
        app(Bankverbindungen::class)->anlegen($anna, '2020-01-01', null, 'DE89 3704 0044 0532 0130 00');

        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->assertSame([], $this->treffer('013000'), 'Ohne „Bankdaten sehen“ verriete ein Treffer die IBAN');

        $this->anmelden(Rolle::Kasse);
        $this->assertSame([$anna], $this->treffer('0130 00'));
        $this->assertSame([$anna], $this->treffer('de89370400440532013000'));
        $this->assertSame('IBAN DE89 … 3000', app(Suche::class)->finden('013000')[0]['hinweis']);
        $this->assertSame([], $this->treffer('999999'));
    }

    #[Test]
    public function seitenleiste_zeigt_feld_und_treffer_mit_link_zur_partneransicht(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $anna = $this->mitgliedAnlegen('Anna', 'Seitenleiste');

        Livewire::test(Schnellsuche::class)
            ->assertSeeHtml('id="fu-schnellsuche"')
            ->assertSeeHtml('aria-keyshortcuts="Control+K"')
            ->assertDontSee('Keine Person gefunden')
            ->set('suche', 'Seitenleis')
            ->assertSee('Anna Seitenleiste')
            ->assertSeeHtml('href="'.e(PartnerAnsicht::getUrl(['partner' => $anna])).'"')
            ->set('suche', 'Niemandheisstso')
            ->assertSee('Keine Person gefunden');

        $this->get(PartnerAnsicht::getUrl(['partner' => $anna]))->assertOk()->assertSee('fu-schnellsuche', false);
    }

    #[Test]
    public function ohne_recht_mitglieder_sehen_kein_feld(): void
    {
        $this->anmelden(Rolle::Datenschutz);
        $this->assertFalse(Schnellsuche::sichtbar());
    }
}
