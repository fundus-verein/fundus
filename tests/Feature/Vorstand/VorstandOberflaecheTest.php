<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Filament\Seiten\Vorstand\Beschlussliste;
use App\Filament\Seiten\Vorstand\Besetzungsliste;
use App\Filament\Seiten\Vorstand\Checkliste;
use App\Filament\Seiten\Vorstand\Gremienliste;
use App\Vorstand\Aemter;
use App\Vorstand\Besetzungen;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Reiter unter „Vorstand & Anträge“: Gremien & Ämter, Besetzung, Nach der Wahl, Beschlüsse (12.1) */
final class VorstandOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitMitgliedern;
    use MitRollen;

    private int $vorstand;

    private int $mv;

    private int $vorsitz;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        $this->mv = app(Gremien::class)->anlegen(Gremienart::Mitgliederversammlung, '2020-01-01', 'Mitgliederversammlung', 'M');
        $this->vorsitz = app(Aemter::class)->anlegen($this->vorstand, '2020-01-01', 'Vorsitz', vertretungsberechtigt: true);
    }

    private function anmelden(Rolle $rolle): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, $rolle, '2020-01-01');
        $this->actingAs($user);
    }

    #[Test]
    public function wahl_erfassen_legt_beschluss_besetzung_und_checkliste_an(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $anna = $this->mitgliedAnlegen('Anna', 'Wahltest');

        Livewire::test(Besetzungsliste::class)
            ->callAction(TestAction::make('wahlErfassen')->table(), [
                'amt_id' => $this->vorsitz, 'partner_id' => $anna, 'gewaehlt_am' => '2026-03-15', 'beginn' => '2026-03-16',
                'amtszeit_letzter_tag' => '2028-03-14', 'beschlussart' => 'neu', 'gremium_id' => $this->mv,
                'verfahren' => 'sitzung', 'ergebnis' => '23 Ja, 0 Nein',
            ])
            ->assertHasNoActionErrors();

        $beschluss = DB::table('beschluss')->where('gremium_id', $this->mv)->first();
        $this->assertNotNull($beschluss);
        $this->assertSame('M-2026-001', $beschluss->nummer);
        $this->assertSame('Wahl: Vorsitz', $beschluss->titel);
        $this->assertStringContainsString('Anna Wahltest wird für die Amtszeit bis 14.03.2028', $beschluss->wortlaut);

        $besetzung = app(Besetzungen::class)->am('2026-03-16', Gremienart::Vorstand);
        $this->assertSame('Anna Wahltest', $besetzung[0]->name);
        $this->assertSame('2028-03-15', $besetzung[0]->amtszeit_bis, 'gespeichert halboffen: erster Tag danach');
        $this->assertSame('M-2026-001', $besetzung[0]->beschluss);

        Livewire::test(Besetzungsliste::class, ['stichtag' => '2026-04-01'])->assertSee('Anna Wahltest')->assertSee('gewählt bis 14.03.2028');
        Livewire::test(Checkliste::class)->assertSee('Vorstandsänderung zum Vereinsregister anmelden');
    }

    #[Test]
    public function stichtag_zeigt_die_besetzung_von_damals(): void
    {
        $this->anmelden(Rolle::Vorstand);
        $alt = $this->mitgliedAnlegen('Otto', 'Frueher');
        app(Besetzungen::class)->besetzen($this->vorsitz, $alt, '2021-01-01', '2023-01-01');

        Livewire::test(Besetzungsliste::class, ['stichtag' => '2022-06-01'])->assertSee('Otto Frueher')->assertSee('gewählt bis 31.12.2022');
        // Amtszeit vorbei, keine Neuwahl, Amtsfortführung ist Vorgabe
        Livewire::test(Besetzungsliste::class)->assertSee('Otto Frueher')->assertSee('im Amt bis zur Neuwahl');
    }

    #[Test]
    public function ohne_recht_sind_die_knoepfe_ausgegraut(): void
    {
        $this->anmelden(Rolle::Vorstand);

        Livewire::test(Besetzungsliste::class)->assertActionDisabled(TestAction::make('wahlErfassen')->table());
        Livewire::test(Gremienliste::class)->assertActionDisabled(TestAction::make('amtAnlegen')->table());
        Livewire::test(Beschlussliste::class)->assertActionDisabled(TestAction::make('erfassen')->table());
    }

    #[Test]
    public function amt_anlegen_und_checkliste_abhaken(): void
    {
        $this->anmelden(Rolle::Vorsitz);

        Livewire::test(Gremienliste::class)
            ->callAction(TestAction::make('amtAnlegen')->table(), [
                'gremium_id' => $this->vorstand, 'ab' => '2026-01-01', 'bezeichnung' => 'Kasse',
                'vertretungsberechtigt' => true, 'stimmberechtigt' => true, 'einzeln' => true, 'reihenfolge' => 3,
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Kasse');

        $kasse = (int) DB::table('amt_zustand')->where('bezeichnung', 'Kasse')->value('amt_id');
        $kai = $this->mitgliedAnlegen('Kai', 'Kasse');
        $besetzung = app(Besetzungen::class)->besetzen($kasse, $kai, '2026-03-16');
        $aufgabe = (string) DB::table('amtswechsel_aufgabe')->where('amt_besetzung_id', $besetzung)->where('art', 'bankvollmachten')->value('id');

        Livewire::test(Checkliste::class)
            ->callAction(TestAction::make('erledigt')->table($aufgabe), ['am' => '2026-03-20', 'vermerk' => 'Hausbank'])
            ->assertHasNoActionErrors();
        $this->assertSame('erledigt', DB::table('amtswechsel_aufgabe')->where('id', $aufgabe)->value('status'));
    }

    #[Test]
    public function doppelte_besetzung_wird_als_meldung_abgelehnt(): void
    {
        $this->anmelden(Rolle::Vorsitz);
        $erste = $this->mitgliedAnlegen('Erste', 'Person');
        $zweite = $this->mitgliedAnlegen('Zweite', 'Person');
        app(Besetzungen::class)->besetzen($this->vorsitz, $erste, '2026-01-01', '2028-01-01');

        Livewire::test(Besetzungsliste::class)
            ->callAction(TestAction::make('wahlErfassen')->table(), [
                'amt_id' => $this->vorsitz, 'partner_id' => $zweite, 'gewaehlt_am' => '2026-06-01', 'beginn' => '2026-06-01',
                'beschlussart' => 'keiner', 'bezug' => 'Test',
            ])
            ->assertNotified('Nicht möglich');
        $this->assertSame(0, DB::table('beschluss')->count(), 'nichts halb gespeichert');
    }
}
