<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Filament\Seiten\Vorstand\Beschlussliste;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Entscheidungsdatenbank: Stand, Beschlussketten, gültige Regelungen, Schlagworte (Fachkonzept 12.4) */
final class EntscheidungsdatenbankTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $vorstand;

    private Beschluesse $beschluesse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        $this->beschluesse = app(Beschluesse::class);
    }

    /**
     * Fahrtkosten 0,30 €/km ab 01.02.2026, dann 0,35 €/km ab 01.01.2027 (der neue ändert den alten)
     *
     * @return array{int, int}
     */
    private function fahrtkosten(): array
    {
        $alt = $this->beschluesse->erfassen($this->vorstand, '2026-01-20', 'sitzung', 'Fahrtkosten', 'Erstattung 0,30 € je km.',
            dauerwirkung: true, regelungAb: '2026-02-01', schlagworte: ['Erstattung', ' Fahrtkosten ', '']);
        $neu = $this->beschluesse->erfassen($this->vorstand, '2026-11-10', 'umlauf', 'Fahrtkosten ab 2027', 'Erstattung 0,35 € je km.',
            dauerwirkung: true, regelungAb: '2027-01-01', verweise: [['bezug_id' => $alt, 'art' => 'aendert']]);

        return [$alt, $neu];
    }

    #[Test]
    public function aendernder_beschluss_hebt_den_alten_ab_seinem_wirksamwerden_auf(): void
    {
        [$alt, $neu] = $this->fahrtkosten();

        $this->assertSame('gueltig', $this->beschluesse->statusAm($alt, '2026-12-31'), 'bis zum Wirksamwerden gilt der alte');
        $this->assertSame('aufgehoben', $this->beschluesse->statusAm($alt, '2027-01-01'));
        $this->assertSame('geändert durch V-2026-002', DB::table('beschluss_zustand')->where('beschluss_id', $alt)->where('status', 'aufgehoben')->value('vermerk'));
        $this->assertNull($this->beschluesse->statusAm($neu, '2026-11-09'), 'vor dem Beschlusstag gibt es ihn nicht');

        $kette = $this->beschluesse->kette($alt);
        $this->assertSame([['zurueck', 'geändert durch', $neu]], array_map(fn (array $k): array => [$k['richtung'], $k['text'], $k['id']], $kette));
        $this->assertSame('ändert', $this->beschluesse->kette($neu)[0]['text']);
    }

    #[Test]
    public function gueltige_regelungen_am_stichtag(): void
    {
        [$alt, $neu] = $this->fahrtkosten();
        // Ohne Dauerwirkung (einmalige Förderung) ist es keine Regelung
        $this->beschluesse->erfassen($this->vorstand, '2026-03-01', 'sitzung', 'Förderung', 'Zuschuss 1.500 €.', betrag: '1500.00', haushaltsposten: 'Projektförderung');

        $this->assertSame([], $this->beschluesse->gueltigeRegelungen('2026-01-31'), 'Regelung gilt erst ab 01.02.');
        $this->assertSame([$alt], $this->beschluesse->gueltigeRegelungen('2026-06-30'));
        $this->assertSame([$alt], $this->beschluesse->gueltigeRegelungen('2026-12-31'));
        $this->assertSame([$neu], $this->beschluesse->gueltigeRegelungen('2027-01-01'));
    }

    #[Test]
    public function befristete_regelung_endet_mit_ihrem_zeitraum(): void
    {
        $id = $this->beschluesse->erfassen($this->vorstand, '2026-01-10', 'sitzung', 'Pilot', 'Testweise für das erste Halbjahr.',
            dauerwirkung: true, regelungAb: '2026-01-01', regelungBis: '2026-07-01');

        $this->assertSame([$id], $this->beschluesse->gueltigeRegelungen('2026-06-30'));
        $this->assertSame([], $this->beschluesse->gueltigeRegelungen('2026-07-01'));

        $this->expectException(\DomainException::class);
        $this->beschluesse->erfassen($this->vorstand, '2026-01-10', 'sitzung', 'Falsch', 'Ende vor Beginn.', dauerwirkung: true, regelungAb: '2026-03-01', regelungBis: '2026-03-01');
    }

    #[Test]
    public function erledigen_vermerkt_die_umsetzung(): void
    {
        $id = $this->beschluesse->erfassen($this->vorstand, '2026-03-01', 'sitzung', 'Förderung', 'Zuschuss 1.500 €.', betrag: '1500.00');
        $this->beschluesse->erledigen($id, '2026-04-15', 'Ausgezahlt');

        $this->assertSame('gueltig', $this->beschluesse->statusAm($id, '2026-04-14'));
        $this->assertSame('erledigt', $this->beschluesse->statusAm($id, '2026-04-15'));

        $this->expectException(\DomainException::class);
        $this->beschluesse->erledigen($id, '2026-05-01');
    }

    #[Test]
    public function aufheben_geht_nur_bei_einem_beschluss_in_kraft(): void
    {
        [$alt] = $this->fahrtkosten();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('nicht (mehr) in Kraft');
        $this->beschluesse->erfassen($this->vorstand, '2027-02-01', 'sitzung', 'Aufhebung', 'Hebt auf.', verweise: [['bezug_id' => $alt, 'art' => 'hebt_auf']]);
    }

    #[Test]
    public function verweis_nur_auf_einen_frueheren_beschluss(): void
    {
        $frueh = $this->beschluesse->erfassen($this->vorstand, '2026-01-10', 'sitzung', 'Früh', 'Früher Beschluss.');
        $spaet = $this->beschluesse->erfassen($this->vorstand, '2026-05-10', 'sitzung', 'Spät', 'Späterer Beschluss.');

        try {
            DB::insert("insert into beschluss_verweis (beschluss_id, bezug_id, art) values (?, ?, 'ergaenzt')", [$frueh, $spaet]);
            $this->fail('Verweis auf einen späteren Beschluss muss scheitern');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }
    }

    #[Test]
    public function schlagworte_werden_bereinigt_und_lassen_sich_nachpflegen(): void
    {
        [$alt] = $this->fahrtkosten();
        $schlagworte = fn (): array => DB::table('beschluss_schlagwort')->where('beschluss_id', $alt)->orderBy('schlagwort')->pluck('schlagwort')->all();

        $this->assertSame(['Erstattung', 'Fahrtkosten'], $schlagworte());
        $this->beschluesse->schlagworteSetzen($alt, ['Reisekosten', 'Reisekosten']);
        $this->assertSame(['Reisekosten'], $schlagworte());
    }

    #[Test]
    public function oberflaeche_erfasst_aenderung_und_zeigt_gueltige_regelungen(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($user);
        $this->travelTo('2027-03-01');

        $alt = $this->beschluesse->erfassen($this->vorstand, '2026-01-20', 'sitzung', 'Fahrtkosten', 'Erstattung 0,30 € je km.',
            dauerwirkung: true, regelungAb: '2026-02-01');

        Livewire::test(Beschlussliste::class)
            ->callAction(TestAction::make('erfassen')->table(), data: [
                'gremium_id' => $this->vorstand, 'gefasst_am' => '2027-02-10', 'verfahren' => 'sitzung',
                'titel' => 'Fahrtkosten neu', 'wortlaut' => 'Erstattung 0,35 € je km.', 'schlagworte' => ['Fahrtkosten'],
                'dauerwirkung' => true, 'regelung_ab' => '2027-02-15', 'regelung_letzter_tag' => '2027-12-31',
                'verweis_art' => 'aendert', 'verweis_auf' => $alt,
            ])
            ->assertHasNoActionErrors();

        $neu = DB::table('beschluss')->where('titel', 'Fahrtkosten neu')->first();
        $this->assertNotNull($neu);
        $this->assertSame('2028-01-01', $neu->regelung_bis, 'letzter Tag einschließlich, gespeichert halboffen');
        $this->assertSame('aufgehoben', $this->beschluesse->statusAm($alt, '2027-02-15'));

        Livewire::test(Beschlussliste::class)
            ->filterTable('regelung', 'heute')
            ->assertSee('V-2027-001')
            ->assertDontSee('V-2026-001');
    }
}
