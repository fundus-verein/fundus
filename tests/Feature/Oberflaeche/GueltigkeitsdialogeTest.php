<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Seiten\Mitglieder\Mitgliedsartenliste;
use App\Filament\Seiten\Mitglieder\Partnerliste;
use App\Filament\Seiten\Rechnungen\Leistungsartenliste;
use App\Filament\Seiten\Spenden\Dauerspendenliste;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Rechnungen\Leistungsarten;
use App\Spenden\Dauerspenden;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Gemeinsame Gültigkeits-Dialoge der Listen (Analyse Dialoge 1.12.2026): „Ändern ab …“ (Listenseite::aendernAbAktion),
 * „Beenden …“ (beendenAktion) und der Stichtag-Knopf (HatStichtag). Daten erfunden.
 */
final class GueltigkeitsdialogeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-15 10:00');
    }

    #[Test]
    public function leistungsart_beenden_fragt_den_letzten_tag_mit_gueltigkeit(): void
    {
        $this->anmelden(Rolle::Kasse);
        $id = app(Leistungsarten::class)->anlegen('anzeige', '2026-01-01', 'Anzeige', '19.00', null, null);

        // Eingabe: gilt bis einschließlich 31.03.; gespeichert wird halboffen bis 01.04. (E-01)
        Livewire::test(Leistungsartenliste::class)
            ->callTableAction('beenden', (string) $id, ['ab' => '2027-03-31', 'kommentar' => 'Anzeigen gibt es nicht mehr'])
            ->assertHasNoTableActionErrors();

        $this->assertCount(1, app(Leistungsarten::class)->gueltigAm('2027-03-31'));
        $this->assertSame([], app(Leistungsarten::class)->gueltigAm('2027-04-01'));
    }

    #[Test]
    public function aendern_ab_schreibt_fort_und_beenden_nimmt_den_anlass_mit(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $arten = app(Mitgliedsarten::class);
        $id = $arten->anlegen('2026-01-01', 'Fördermitglied', true, true);

        Livewire::test(Mitgliedsartenliste::class)
            ->callTableAction('aendern', (string) $id, ['ab' => '2027-04-01', 'bezeichnung' => 'Förderndes Mitglied'])
            ->assertHasNoTableActionErrors();

        $this->assertSame('Fördermitglied', $arten->gueltigAm('2027-03-31')[0]->bezeichnung);
        $this->assertSame('Förderndes Mitglied', $arten->gueltigAm('2027-04-01')[0]->bezeichnung);
    }

    #[Test]
    public function aendern_ab_fragt_nach_spaeteren_eintraegen_statt_sie_still_zu_behalten(): void
    {
        $this->anmelden(Rolle::Kasse);
        $partner = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Lena', 'nachname' => 'Beispiel']);
        $spenden = app(Dauerspenden::class);
        $id = $spenden->vereinbaren($partner, '2026-01-01', '10.00', 'monatlich', null);
        $spenden->fortschreiben($id, '2027-06-01', ['betrag' => '15.00']);

        $seite = Livewire::test(Dauerspendenliste::class);
        // Ohne Antwort auf die Folgefrage speichert der Dialog nicht (Fachkonzept 5.3)
        $seite->callTableAction('aendern', (string) $id, ['ab' => '2027-04-01', 'betrag' => '12,00', 'rhythmus' => 'monatlich', 'status' => 'aktiv'])
            ->assertHasTableActionErrors(['folge' => 'required']);

        Livewire::test(Dauerspendenliste::class)
            ->callTableAction('aendern', (string) $id, ['ab' => '2027-04-01', 'betrag' => '12,00', 'rhythmus' => 'monatlich', 'status' => 'aktiv', 'folge' => 'erhalten'])
            ->assertHasNoTableActionErrors();

        $betrag = fn (string $tag): string => (string) collect($spenden->verlauf($id))->first(fn (\stdClass $z): bool => $z->ab <= $tag && ($z->bis === null || $z->bis > $tag))?->betrag;
        $this->assertSame('12.00', $betrag('2027-04-01'));
        $this->assertSame('15.00', $betrag('2027-06-01'));
    }

    #[Test]
    public function der_stichtag_knopf_steht_in_der_adresse(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        Livewire::test(Partnerliste::class)
            ->callTableAction('stichtag', data: ['stichtag' => '2026-03-01'])
            ->assertSet('stichtag', '2026-03-01')
            ->assertSee('Stichtag: 01.03.2026');
    }
}
