<?php

declare(strict_types=1);

namespace Tests\Feature\Berichte;

use App\Berichte\Statistik;
use App\Berichte\Tabelle;
use App\Filament\Listenverweis;
use App\Filament\Querverweise;
use App\Filament\Seiten\BeitraegeUndLastschrift\Forderungsliste;
use App\Filament\Seiten\BeitraegeUndLastschrift\Lastschriftlaufliste;
use App\Filament\Seiten\Berichte\Statistikseite;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Vorstand\Antragsliste;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Database\Seeders\HandbuchDatenSeeder;
use Filament\Facades\Filament;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Zahlen der Statistik führen auf die Liste mit genau dieser Menge (6.12.2026; Fachkonzept 16). Der Test öffnet
 * jede verlinkte Liste mit den Filtern aus der Adresse und vergleicht ihre Zeilen mit der Zahl. Läuft ein Filter
 * anders als die Statistik, fällt das hier auf.
 */
final class StatistikverweiseTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** @var array<string, list<array<string, mixed>>> Verweis => Zeilen der Liste; die Daten ändern sich zwischen den Vergleichen nicht */
    private array $gelesen = [];

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        // Die Handbuch-Daten richten den Verein selbst ein; mit schon vergebenen Rollen ginge das nicht mehr
        if ($this->name() !== 'mit_den_handbuch_daten_stimmt_jede_verlinkte_zahl') {
            $this->anmelden(Rolle::Kasse, Rolle::Vorsitz);
        }
    }

    /** Austritte, Zusammenführung, vorgemerkter Austritt: wie BerichteTest, jetzt über die Links nachgezählt */
    #[Test]
    public function austritte_und_bestand_stimmen_mit_der_verlinkten_mitgliederliste_ueberein(): void
    {
        $this->travelTo('2026-12-06 10:00');
        $art = app(Mitgliedsarten::class)->anlegen('2000-01-01', 'Statistiktest-Art', true, true);
        $partner = app(Partnerverwaltung::class);
        $verwaltung = app(Mitgliederverwaltung::class);
        $m = [];
        foreach (['Anna', 'Ben', 'Cem', 'Dora', 'Emil'] as $vorname) {
            $m[$vorname] = $verwaltung->aufnehmen($partner->personAnlegen('2019-01-01', ['vorname' => $vorname, 'nachname' => 'Statistiktest']), '2020-01-01', $art);
        }
        $verwaltung->kuendigen($m['Anna'], '2026-03-01', '2026-04-01', kommentar: 'Test: Beschluss des Vorstands');
        $verwaltung->kuendigen($m['Ben'], '2026-10-01', '2027-01-01', kommentar: 'Test');
        $verwaltung->beendenWegenZusammenfuehrung($m['Cem'], '2026-06-01', 'test', 'Test: Dublette');
        $verwaltung->beendenOhneGrund($m['Dora'], '2026-02-01', kommentar: 'Test: Altdaten');

        $statistik = app(Statistik::class);
        $geprueft = $this->vergleichen($statistik->mitgliederentwicklung([2025, 2026], '2026-12-06'))
            + $this->vergleichen($statistik->austrittsgruende([2025, 2026], '2026-12-06'))
            + $this->vergleichen($statistik->nachMitgliedsart('2026-12-06'));

        // 7 Zeilen × 2 Jahre, 5 Gründe × 2 Jahre, Mitgliedsart + Summe
        $this->assertSame(26, $geprueft);
    }

    #[Test]
    public function verweis_nur_mit_recht_und_vorgaben_lassen_sich_in_der_adresse_aufheben(): void
    {
        $verweis = Listenverweis::auf(Antragsliste::class)->ohne('ansicht')->wert('jahr', 2026);
        $this->assertSame($verweis->url(), Listenverweis::ausDaten($verweis->alsDaten())?->url());
        $this->assertSame($verweis->url(), Querverweise::ausBericht(['liste' => $verweis->alsDaten()]));
        // null fiele beim Bauen der Adresse weg und die Vorgabe „offen“ griffe wieder
        $this->assertStringContainsString('tableFilters%5Bansicht%5D%5Bvalue%5D=', (string) $verweis->url());
        Livewire::withQueryParams(['tableFilters' => $verweis->alsDaten()['filter']])->test(Antragsliste::class)
            ->assertSet('tableFilters.ansicht.value', '')->assertSet('tableFilters.jahr.value', '2026');

        $this->assertNull(Listenverweis::ausDaten(['seite' => \stdClass::class]));
        $this->anmelden(Rolle::Administrator);
        $this->assertNull(Listenverweis::auf(Mitgliederliste::class)->url());
    }

    #[Test]
    public function statistikseite_zeigt_links_auf_listen(): void
    {
        $this->travelTo('2026-12-06 10:00');
        Livewire::test(Statistikseite::class)->assertOk()
            ->assertSee('Liste mit diesen Filtern öffnen')
            ->assertSee(Mitgliederliste::getUrl(), escape: false);
    }

    #[Test]
    public function forderungen_und_laeufe_lassen_sich_oeffnen(): void
    {
        Livewire::test(Forderungsliste::class)->assertOk()->assertSet('tableFilters.stand.values', ['offen']);
        Livewire::test(Lastschriftlaufliste::class)->assertOk();
    }

    /**
     * Mit den Handbuch-Daten (Beiträge, Lastschrift, Anträge, Veranstaltungen, Beschlüsse): jede verlinkte Anzahl gleich
     * den Zeilen der Liste; bei Lastschrift und Beiträgen die Summe der passenden Spalte. Gruppe „langsam“ (Seeder).
     */
    #[Test]
    #[Group('langsam')]
    public function mit_den_handbuch_daten_stimmt_jede_verlinkte_zahl(): void
    {
        Storage::fake('dokumente');
        $this->seed(HandbuchDatenSeeder::class);
        $this->anmelden(Rolle::Kasse, Rolle::Vorsitz);
        $jahr = (int) date('Y');
        $bericht = app(Statistik::class)->bericht($jahr, date('Y-m-d'), ['mitglieder' => true, 'beitraege' => true, 'lastschrift' => true,
            'spenden' => true, 'foerderungen' => true, 'vereinsleben' => true]);

        $geprueft = 0;
        foreach ($bericht->tabellen as $tabelle) {
            $geprueft += $this->vergleichen($tabelle, match ($tabelle->titel) {
                // Lastschrift: Läufe als Zeilen; Lastschriften, Summe und Rückläufer als Spaltensummen
                'Lastschrift' => [1 => 'lastschriften', 2 => 'summe', 3 => 'rueck'],
                'Beiträge und Forderungen (Soll und Ist)' => [0 => 'betrag', 1 => 'gutgeschrieben', 2 => 'gezahlt', 3 => 'ausgebucht', 4 => 'offen'],
                default => [],
            });
        }
        $this->assertGreaterThan(60, $geprueft);
        $this->assertGreaterThan(0, DB::table('forderung')->count());
    }

    /**
     * Jede Zelle mit Listenverweis: Zeilen der Liste = Zahl (Anzahlen), oder Summe einer Spalte = Betrag.
     *
     * @param  array<int, string>  $spaltensummen  Zeile => Spalte der Liste, deren Summe zählt
     * @return int Anzahl verglichener Zellen
     */
    private function vergleichen(Tabelle $tabelle, array $spaltensummen = []): int
    {
        $anzahl = 0;
        foreach ($tabelle->verweise as $z => $spalten) {
            foreach ($spalten as $s => $verweis) {
                $daten = $verweis['liste'] ?? null;
                if (! is_array($daten)) {
                    continue;
                }
                $summe = $spaltensummen[$z] ?? null;
                if ($summe === null && $tabelle->art($z, $s) !== Tabelle::ANZAHL) {
                    continue;
                }
                $zeilen = $this->zeilen($daten);
                $ist = $summe === null ? count($zeilen) : round(array_sum(array_map(fn (array $r): float => (float) $r[$summe], $zeilen)), 2);
                $soll = $summe === null ? (int) $tabelle->zeilen[$z][$s] : round((float) $tabelle->zeilen[$z][$s], 2);
                $this->assertEquals($soll, $ist, "{$tabelle->titel} › {$tabelle->zeilen[$z][0]} › {$tabelle->spalten[$s][0]}");
                $anzahl++;
            }
        }

        return $anzahl;
    }

    /**
     * Zeilen der Liste, wie sie sich über die Adresse des Verweises öffnet (alle Seiten).
     *
     * @param  array<string, mixed>  $daten
     * @return list<array<string, mixed>>
     */
    private function zeilen(array $daten): array
    {
        // Mehrere Zellen einer Tabelle führen oft auf dieselbe Liste (nur eine andere Spaltensumme): je Liste einmal öffnen
        $schluessel = serialize($daten);
        if (isset($this->gelesen[$schluessel])) {
            return $this->gelesen[$schluessel];
        }
        $this->assertNotNull(Listenverweis::ausDaten($daten)?->url(), 'Liste ohne Zugang: '.$daten['seite']);
        $klasse = $daten['seite'];
        $this->assertTrue(is_string($klasse) && is_subclass_of($klasse, Component::class));
        $seite = Livewire::withQueryParams(array_filter([
            'tableFilters' => $daten['filter'] ?: null, 'spalten' => $daten['spalten'] ?: null, ...$daten['parameter'],
        ], fn (mixed $wert): bool => $wert !== null))->test($klasse)->set('tableRecordsPerPage', 'all');
        $instanz = $seite->instance();
        $this->assertInstanceOf(HasTable::class, $instanz);
        $zeilen = $instanz->getTableRecords();
        $liste = $zeilen instanceof Collection ? $zeilen->all() : $zeilen->items();

        return $this->gelesen[$schluessel] = array_values(array_map(fn (mixed $r): array => is_array($r) ? $r : $r->toArray(), $liste));
    }
}
