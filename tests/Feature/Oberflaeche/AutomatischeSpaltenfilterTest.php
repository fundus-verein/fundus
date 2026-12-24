<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Seiten\Mitglieder\Mitgliedsartenliste;
use App\Filament\Seiten\Mitglieder\Partnerliste;
use App\Filament\Spaltenfilter\Spaltenfilter;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Automatische Spaltenfilter (Trichter in jeder Datentabelle, 20.11.2026): an einer Tabelle
 * aus einer Abfrage (Partner) und einer aus Zeilen (Mitgliedsarten). Alle Daten sind erfunden.
 */
final class AutomatischeSpaltenfilterTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung);
        $this->actingAs($user);
    }

    /**
     * @template T of object
     *
     * @param  Testable<Component>  $test
     * @param  class-string<T>  $klasse
     * @return T
     */
    private static function als(Testable $test, string $klasse): object
    {
        $seite = $test->instance();
        self::assertInstanceOf($klasse, $seite);

        return $seite;
    }

    /** @return list<mixed> Datensätze der angezeigten Seite */
    private static function datensaetze(HasTable $seite): array
    {
        $r = $seite->getTableRecords();

        return array_values($r instanceof Collection ? $r->all() : $r->items());
    }

    #[Test]
    public function abfrage_tabelle_filtert_nach_werten_und_text(): void
    {
        $partner = app(Partnerverwaltung::class);
        foreach (['Ada' => 'Filterhausen', 'Bert' => 'Filterhausen', 'Cleo' => 'Anderfeld'] as $vorname => $ort) {
            $partner->personAnlegen('2020-01-01', ['vorname' => $vorname, 'nachname' => 'Spaltenauto'],
                anschrift: ['strasse' => 'Teststraße', 'hausnummer' => '1', 'plz' => '99999', 'ort' => $ort]);
        }
        $test = Livewire::test(Partnerliste::class)->call('loadTable');
        $namen = function () use ($test): array {
            $n = collect(self::datensaetze(self::als($test, Partnerliste::class)))->map(fn (mixed $p): string => $p instanceof Model ? (string) $p->getAttribute('anzeigename') : '')
                ->filter(fn (string $n): bool => str_ends_with($n, 'Spaltenauto'))->values()->all();
            sort($n);

            return $n;
        };

        // Jede Spalte hat einen Trichter
        $this->assertSame(array_keys(self::als($test, Partnerliste::class)->getTable()->getColumns()), array_keys(self::als($test, Partnerliste::class)->spaltenfilter()));

        // Wenige verschiedene Werte (Typ): Häkchen; viele (Name) wären ein Suchfeld
        $this->assertSame(Spaltenfilter::WERTE, self::als($test, Partnerliste::class)->spaltenfilterWerte('typ')['art'] ?? null);

        $test->call('spaltenfilterSetzen', 'anzeigename', ['art' => 'text', 'text' => 'spaltenauto', 'leer' => false]);
        $this->assertSame(['Ada Spaltenauto', 'Bert Spaltenauto', 'Cleo Spaltenauto'], $namen());

        // Im Menü der Spalte „Ort“ zählen die anderen Filter mit, der eigene nicht
        $orte = array_column(self::als($test, Partnerliste::class)->spaltenfilterWerte('ort')['werte'], 'anzahl', 'wert');
        $this->assertSame(['99999 Anderfeld' => 1, '99999 Filterhausen' => 2], $orte);

        $test->call('spaltenfilterSetzen', 'ort', ['art' => 'werte', 'werte' => ['99999 Filterhausen']]);
        $this->assertSame(['Ada Spaltenauto', 'Bert Spaltenauto'], $namen());
        $this->assertTrue(self::als($test, Partnerliste::class)->spaltenfilterZustand('ort')['aktiv']);
        $this->assertSame(['art' => 'werte', 'werte' => ['99999 Filterhausen']], $test->get('spaltenauswahl')['ort']);

        // Leere Auswahl entfernt den Filter
        $test->call('spaltenfilterSetzen', 'ort', ['art' => 'werte', 'werte' => []]);
        $this->assertCount(3, $namen());
    }

    #[Test]
    public function zeilen_tabelle_filtert_und_sortiert_selbst(): void
    {
        $arten = app(Mitgliedsarten::class);
        $arten->anlegen('2010-01-01', 'Zeilentest Alpha', true, true);
        $arten->anlegen('2012-01-01', 'Zeilentest Beta', false, true);
        $test = Livewire::test(Mitgliedsartenliste::class)->call('loadTable');
        $bezeichnungen = fn (): array => array_values(array_filter(
            array_map(fn (mixed $z): string => is_array($z) ? (string) $z['bezeichnung'] : '', self::datensaetze(self::als($test, Mitgliedsartenliste::class))),
            fn (string $b): bool => str_starts_with($b, 'Zeilentest')));

        // Sortieren nach jeder Spalte, auch ohne sortable() (records() sortiert Filament nicht)
        $test->call('sortTable', 'bezeichnung', 'desc');
        $this->assertSame(['Zeilentest Beta', 'Zeilentest Alpha'], $bezeichnungen());

        // Wahrheitswerte als ja/nein, Datum nach Jahren
        $stimmrecht = array_column(self::als($test, Mitgliedsartenliste::class)->spaltenfilterWerte('stimmberechtigt')['werte'], 'text');
        $this->assertContains('nein', $stimmrecht);
        $this->assertSame(Spaltenfilter::JAHRE, self::als($test, Mitgliedsartenliste::class)->spaltenfilterWerte('ab')['art'] ?? null);

        $test->call('spaltenfilterSetzen', 'ab', ['art' => 'jahre', 'ab' => 2011, 'bis' => null]);
        $this->assertSame(['Zeilentest Beta'], $bezeichnungen());
    }

    #[Test]
    public function zeilen_tabelle_teilt_erst_nach_filtern_und_sortieren_in_seiten(): void
    {
        // records()-Listen bekamen vorher immer alle Zeilen (Soll-Liste: 10 MB HTML bei 1.000 Mitgliedern)
        $arten = app(Mitgliedsarten::class);
        foreach (range(1, 30) as $i) {
            $arten->anlegen('2010-01-01', sprintf('Seitentest %02d', $i), $i % 2 === 0, true);
        }
        $test = Livewire::test(Mitgliedsartenliste::class)->call('loadTable')
            ->set('tableRecordsPerPage', 25)
            ->call('sortTable', 'bezeichnung', 'desc')
            ->call('spaltenfilterSetzen', 'bezeichnung', ['art' => 'text', 'text' => 'Seitentest']);
        $seite = function () use ($test): LengthAwarePaginator {
            $r = self::als($test, Mitgliedsartenliste::class)->getTableRecords();
            $this->assertInstanceOf(LengthAwarePaginator::class, $r);

            return $r;
        };
        $bezeichnungen = fn (): array => array_values(array_map(fn (mixed $z): string => is_array($z) ? (string) $z['bezeichnung'] : '', $seite()->items()));

        // Seite 1: die ersten 25 der absteigend sortierten Liste, nicht 25 beliebige
        $this->assertSame(30, $seite()->total());
        $this->assertCount(25, $bezeichnungen());
        $this->assertSame('Seitentest 30', $bezeichnungen()[0]);

        // Seite 2 setzt die sortierte Liste fort
        $test->call('gotoPage', 2, 'page');
        $this->assertSame(['Seitentest 05', 'Seitentest 04', 'Seitentest 03', 'Seitentest 02', 'Seitentest 01'], $bezeichnungen());

        // Ein Filter verkleinert die Liste: die Seite rückt auf die letzte vorhandene
        $ja = collect(self::als($test, Mitgliedsartenliste::class)->spaltenfilterWerte('stimmberechtigt')['werte'])->firstWhere('text', 'ja');
        $this->assertIsArray($ja);
        $test->call('spaltenfilterSetzen', 'stimmberechtigt', ['art' => 'werte', 'werte' => [$ja['wert']]]);
        $this->assertSame(15, $seite()->total());
        $this->assertSame('Seitentest 30', $bezeichnungen()[0]);

        // „Alle“ zeigt alles ohne Seiten
        $test->set('tableRecordsPerPage', 'all');
        $alle = self::als($test, Mitgliedsartenliste::class)->getTableRecords();
        $this->assertInstanceOf(Collection::class, $alle);
    }
}
