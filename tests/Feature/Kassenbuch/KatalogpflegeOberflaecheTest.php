<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Aufteilungsschluesselliste;
use App\Filament\Seiten\Kassenbuch\Kategorienliste;
use App\Kassenbuch\Aufteilungsschluessel;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Models\User;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Kassenbuch › Kategorien und Aufteilungsschlüssel: Pflege mit „gilt ab“ durch die Kasse
 * (Fachkonzept 10.5, 21.2 E8, E9).
 */
final class KatalogpflegeOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    private function anmelden(Rolle $rolle, string $name = 'Testperson'): User
    {
        $user = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);

        return $user;
    }

    /** @return array<string, mixed> */
    private function zustand(string $tabelle, string $fk, int $id, string $stichtag): array
    {
        return (array) DB::table($tabelle)->where($fk, $id)->whereRaw('gueltig @> ?::date', [$stichtag])->sole();
    }

    #[Test]
    public function kasse_legt_einen_schluessel_und_eine_kategorie_damit_an(): void
    {
        $this->anmelden(Rolle::Kasse);
        $heute = now()->toDateString();

        Livewire::test(Aufteilungsschluesselliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'ab' => $heute, 'bezeichnung' => 'Fest', 'anteil_wirtschaftlich' => '60', 'anteil_ideell' => '40', 'anteil_zweckbetrieb' => '',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Gespeichert');
        $fest = (int) DB::table('aufteilungsschluessel_zustand')->where('bezeichnung', 'Fest')->value('aufteilungsschluessel_id');
        $this->assertEquals(['wirtschaftlich' => 60.0, 'ideell' => 40.0], app(Aufteilungsschluessel::class)->anteileAm($fest, $heute));

        Livewire::test(Kategorienliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'ab' => $heute, 'bezeichnung' => 'Standgebühren', 'richtung' => Richtung::Einnahme->value,
                'vorschlagsart' => 'schluessel', 'standard_aufteilungsschluessel_id' => $fest,
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Gespeichert');

        $kategorie = (int) DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Standgebühren')->value('buchungskategorie_id');
        $z = $this->zustand('buchungskategorie_zustand', 'buchungskategorie_id', $kategorie, $heute);
        $this->assertSame([null, $fest], [$z['standard_sphaere'], (int) $z['standard_aufteilungsschluessel_id']]);

        Livewire::test(Kategorienliste::class)->assertSee('Schlüssel „Fest“');
        Livewire::test(Aufteilungsschluesselliste::class)->assertSee('60 %');
    }

    #[Test]
    public function anteile_ungleich_100_lehnt_die_datenbank_ab_und_der_dialog_bleibt_offen(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Aufteilungsschluesselliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'ab' => now()->toDateString(), 'bezeichnung' => 'Schief', 'anteil_wirtschaftlich' => '60', 'anteil_ideell' => '30',
            ])
            ->assertNotified('Nicht möglich');

        $this->assertFalse(DB::table('aufteilungsschluessel_zustand')->where('bezeichnung', 'Schief')->exists());
    }

    #[Test]
    public function aendern_ab_einem_tag_laesst_den_alten_stand_davor_stehen(): void
    {
        $this->anmelden(Rolle::Kasse);
        $id = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Zinsen', Richtung::Einnahme, Sphaere::Vermoegensverwaltung);
        $morgen = now()->addDay()->toDateString();

        Livewire::test(Kategorienliste::class)
            ->callAction(TestAction::make('aendern')->table((string) $id), [
                'ab' => $morgen, 'bezeichnung' => 'Zinserträge', 'richtung' => Richtung::Einnahme->value,
                'vorschlagsart' => 'sphaere', 'standard_sphaere' => Sphaere::Ideell->value,
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Gespeichert');

        $vorher = $this->zustand('buchungskategorie_zustand', 'buchungskategorie_id', $id, now()->toDateString());
        $nachher = $this->zustand('buchungskategorie_zustand', 'buchungskategorie_id', $id, $morgen);
        $this->assertSame(['Zinsen', 'vermoegensverwaltung'], [$vorher['bezeichnung'], $vorher['standard_sphaere']]);
        $this->assertSame(['Zinserträge', 'ideell'], [$nachher['bezeichnung'], $nachher['standard_sphaere']]);
    }

    #[Test]
    public function beenden_nimmt_die_kategorie_aus_der_liste(): void
    {
        $this->anmelden(Rolle::Kasse);
        $id = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Altlast', Richtung::Ausgabe, Sphaere::Ideell);

        Livewire::test(Kategorienliste::class)
            ->assertCanSeeTableRecords([(string) $id])
            ->callAction(TestAction::make('beenden')->table((string) $id), ['ab' => now()->subDay()->toDateString()])  // letzter gültiger Tag
            ->assertNotified('Gespeichert');

        Livewire::test(Kategorienliste::class)->assertCanNotSeeTableRecords([(string) $id]);
        $this->assertNotNull(DB::table('buchungskategorie_zustand')->where('buchungskategorie_id', $id)->value('gueltig'));
    }

    #[Test]
    public function vorstand_sieht_die_kataloge_kann_aber_nicht_pflegen(): void
    {
        $this->anmelden(Rolle::Vorstand);
        $id = app(Aufteilungsschluessel::class)->anlegen('2026-01-01', 'Fest', ['wirtschaftlich' => 50, 'ideell' => 50]);

        Livewire::test(Aufteilungsschluesselliste::class)
            ->assertCanSeeTableRecords([(string) $id])
            ->assertActionDisabled(TestAction::make('anlegen')->table())
            ->assertActionDisabled(TestAction::make('aendern')->table((string) $id));
        Livewire::test(Kategorienliste::class)->assertActionDisabled(TestAction::make('anlegen')->table());
    }

    #[Test]
    public function ohne_finanzrechte_kein_zugang(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        $this->assertFalse(Kategorienliste::canAccess());
        $this->assertFalse(Aufteilungsschluesselliste::canAccess());
    }
}
