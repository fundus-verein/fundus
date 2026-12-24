<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Mitglieder\Mitgliederauskunft;
use App\Mitglieder\Mitgliederfilter;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Statusanzeige;
use App\Models\Mitgliedschaft;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Spaltenfilter wie in Excel (Trichter im Spaltenkopf, 20.11.2026) an der Mitgliederliste.
 * Sie schreiben in dieselben Filter wie das Filterfeld; geprüft wird darum auch die Definition für
 * gespeicherte Filter. Alle Daten sind erfunden.
 */
final class SpaltenfilterTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $ordentlich;

    private int $ermaessigt;

    /** @var array<string, int> Vorname => Mitgliedschaft */
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung);
        $this->actingAs($user);

        $arten = app(Mitgliedsarten::class);
        $this->ordentlich = $arten->anlegen('2010-01-01', 'Spaltentest ordentlich', true, true);
        $this->ermaessigt = $arten->anlegen('2010-01-01', 'Spaltentest ermäßigt', true, true);
        $this->mitglied('Anna', 'Testhausen', '2015-03-01', $this->ordentlich, 'anna@example.org');
        $this->mitglied('Ben', 'Testhausen', '2021-06-01', $this->ermaessigt, null);
        $this->mitglied('Cem', 'Anderstadt', '2021-01-01', $this->ermaessigt, 'cem@example.org');
        $this->mitglied('Dora', 'Testhausen', '2018-01-01', $this->ermaessigt, null);
        app(Mitgliederverwaltung::class)->ruhenLassen($this->m['Dora'], '2025-01-01', bezug: 'Testfall', kommentar: 'Rückwirkend nachgetragen (Test)');
    }

    private function mitglied(string $vorname, string $ort, string $ab, int $art, ?string $email): void
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2010-01-01', ['vorname' => $vorname, 'nachname' => 'Spaltentest'],
            anschrift: ['strasse' => 'Teststraße', 'hausnummer' => '1', 'plz' => '99999', 'ort' => $ort], email: $email);
        $this->m[$vorname] = app(Mitgliederverwaltung::class)->aufnehmen($partner, $ab, $art);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return list<string>
     */
    private function treffer(array $definition): array
    {
        $namen = Mitgliederfilter::anwenden(Mitgliedschaft::zumStichtag(now()->toDateString()), $definition, now()->toDateString())
            ->where('anzeigename', 'like', '% Spaltentest')->pluck('anzeigename')->map(fn (string $n): string => explode(' ', $n)[0])->all();
        sort($namen);

        return $namen;
    }

    /** @param  Testable<Mitgliederliste>  $test */
    private function liste(Testable $test): Mitgliederliste
    {
        $seite = $test->instance();
        $this->assertInstanceOf(Mitgliederliste::class, $seite);

        return $seite;
    }

    #[Test]
    public function neue_kriterien_wirken_und_stehen_im_klartext(): void
    {
        $this->assertSame(['Anna', 'Ben', 'Cem'], $this->treffer(['status' => ['aktiv']]));
        $this->assertSame(['Dora'], $this->treffer(['status' => 'ruhend']), 'ein einzelner Status aus älteren Filtern');
        $this->assertSame(['Ben', 'Dora'], $this->treffer(['ohne' => ['email']]));
        $this->assertSame(['Cem'], $this->treffer(['email' => 'CEM@']));
        $this->assertSame(['Anna'], $this->treffer(['name' => 'anna spalten']));
        $this->assertSame([], $this->treffer(['austritt_ab' => 2020]));

        // Genau die laufenden Status werden wieder zum Kürzel „laufend“ (lesbare gespeicherte Filter)
        $this->assertSame(['status' => 'laufend'], Mitgliederfilter::pruefen(['status' => ['ruhend', 'aktiv', 'beantragt']]));
        $this->assertSame(['status' => ['aktiv', 'ruhend']], Mitgliederfilter::pruefen(['status' => ['ruhend', 'aktiv', 'aktiv']]));

        $this->assertSame('Mitglieder am 01.01.2026 · aktiv oder ruhend · Name enthält „Anna“ · E-Mail enthält „@“ · ohne Telefon · Eintritt ab 2020 · 3 Treffer',
            Mitgliederfilter::klartext(['status' => ['aktiv', 'ruhend'], 'name' => 'Anna', 'email' => '@', 'ohne' => ['telefon'], 'eintritt_ab' => 2020], '2026-01-01', 3));
    }

    #[Test]
    public function tabellenfilter_und_definition_lassen_sich_hin_und_zurueck_rechnen(): void
    {
        $definition = ['ohne' => ['email'], 'ort' => 'Test', 'status' => ['aktiv'], 'austritt_ab' => 2024, 'telefon' => '0621'];
        $this->assertSame(Mitgliederfilter::pruefen($definition), Mitgliederfilter::ausTabellenfiltern(Mitgliederfilter::zuTabellenfiltern($definition)));
        // Links und Lesezeichen aus der Zeit vor den Spaltenfiltern (ein Status als „value“)
        $this->assertSame(['status' => ['beantragt']], Mitgliederfilter::ausTabellenfiltern(['status' => ['value' => 'beantragt']]));
    }

    #[Test]
    public function haekchen_im_spaltenkopf_setzen_den_filter_der_liste(): void
    {
        $seite = Livewire::test(Mitgliederliste::class)->call('loadTable')
            ->assertSeeHtml('fu-trichter')
            ->assertSee('Anna Spaltentest')->assertSee('Dora Spaltentest');

        // Die Werte zählen ohne den eigenen Filter: auch „beendet“ steht zur Wahl, wenn es das gibt
        $werte = $this->liste($seite)->spaltenfilterWerte('statusanzeige');
        $anzahl = array_column($werte['werte'], 'anzahl', 'wert');
        $this->assertGreaterThanOrEqual(3, $anzahl['aktiv_ungekuendigt']);
        $this->assertGreaterThanOrEqual(1, $anzahl['ruhend_ungekuendigt']);

        // Mitgliedsart: die Liste zeigt Namen, gefiltert wird nach ID
        $arten = array_column($this->liste($seite)->spaltenfilterWerte('mitgliedsart')['werte'], 'anzahl', 'text');
        $this->assertSame(1, $arten['Spaltentest ordentlich'] ?? null);
        $this->assertSame(3, $arten['Spaltentest ermäßigt'] ?? null);
        $seite->call('spaltenfilterSetzen', 'mitgliedsart', ['werte' => [(string) $this->ordentlich]])
            ->assertSee('Anna Spaltentest')->assertDontSee('Ben Spaltentest')
            ->call('spaltenfilterSetzen', 'mitgliedsart', ['werte' => []]);

        // Unbekannte Werte aus dem Browser fallen weg
        $seite->call('spaltenfilterSetzen', 'statusanzeige', ['werte' => ['ruhend_ungekuendigt', 'erfunden']])
            ->assertSet('tableFilters.status.values', ['ruhend_ungekuendigt'])
            ->assertSee('Dora Spaltentest')->assertDontSee('Anna Spaltentest');

        $seite->call('spaltenfilterSetzen', 'statusanzeige', ['werte' => []])
            ->assertSee('Anna Spaltentest')->assertSee('Dora Spaltentest');

        // Ältere Links und Lesezeichen setzen einen Status als „value“; der gilt weiter
        Livewire::withQueryParams(['tableFilters' => ['status' => ['value' => 'ruhend']]])->test(Mitgliederliste::class)
            ->call('loadTable')->assertSee('Dora Spaltentest')->assertDontSee('Anna Spaltentest');
    }

    #[Test]
    public function gekuendigte_zeigen_aktiv_gekuendigt_und_lassen_sich_getrennt_filtern(): void
    {
        // Ben kündigt heute; laut Satzung endet die Mitgliedschaft erst später, bis dahin bleibt er aktiv
        $austritt = app(Mitgliederverwaltung::class)->kuendigen($this->m['Ben'], now()->toDateString());
        $this->assertGreaterThan(now()->toDateString(), $austritt);

        $heute = now()->toDateString();
        $zeile = Mitgliedschaft::zumStichtag($heute)->where('id', $this->m['Ben'])->firstOrFail();
        $this->assertSame('aktiv', $zeile->status, 'fachlich bleibt er aktiv');
        $this->assertSame('aktiv_gekuendigt', $zeile->statusanzeige);
        $this->assertSame(Statusanzeige::AktivGekuendigt, app(Mitgliederauskunft::class)->statusanzeigeAm($this->m['Ben'], $heute));
        $this->assertSame(Statusanzeige::Aktiv, app(Mitgliederauskunft::class)->statusanzeigeAm($this->m['Anna'], $heute));
        $this->assertSame('beendet', app(Mitgliederauskunft::class)->statusanzeigeAm($this->m['Ben'], $austritt)?->value);
        $this->assertSame(['aktiv/gekündigt', 'orange'], [Statusanzeige::AktivGekuendigt->bezeichnung(), Statusanzeige::AktivGekuendigt->farbe()]);

        // „aktiv“ (auch aus älteren gespeicherten Filtern) heißt weiter alle Aktiven, „laufend“ ebenso
        $this->assertSame(['Anna', 'Ben', 'Cem'], $this->treffer(['status' => ['aktiv']]));
        $this->assertSame(['Anna', 'Ben', 'Cem', 'Dora'], $this->treffer(['status' => 'laufend']));
        // Die Häkchen im Spaltenkopf trennen
        $this->assertSame(['Anna', 'Cem'], $this->treffer(['status' => ['aktiv_ungekuendigt']]));
        $this->assertSame(['Ben'], $this->treffer(['status' => ['aktiv_gekuendigt']]));

        // Beide Hälften zusammen werden wieder „aktiv“, alle laufenden wieder „laufend“
        $this->assertSame(['status' => ['aktiv']], Mitgliederfilter::pruefen(['status' => ['aktiv_gekuendigt', 'aktiv_ungekuendigt']]));
        $this->assertSame(['status' => 'laufend'], Mitgliederfilter::ausTabellenfiltern(Mitgliederfilter::zuTabellenfiltern(['status' => 'laufend'])));
        $this->assertSame('Mitglieder am 01.01.2026 · aktiv, nicht gekündigt oder ruhend/gekündigt',
            Mitgliederfilter::klartext(['status' => ['aktiv_ungekuendigt', 'ruhend_gekuendigt']], '2026-01-01'));

        // In der Liste: eigenes Häkchen und eigene Plakette
        $seite = Livewire::test(Mitgliederliste::class)->call('loadTable')->assertSee('aktiv/gekündigt')->assertSeeHtml('fi-color-orange');
        $this->assertSame(1, array_column($this->liste($seite)->spaltenfilterWerte('statusanzeige')['werte'], 'anzahl', 'wert')['aktiv_gekuendigt'] ?? null);
        $seite->call('spaltenfilterSetzen', 'statusanzeige', ['werte' => ['aktiv_gekuendigt']])
            ->assertSee('Ben Spaltentest')->assertDontSee('Anna Spaltentest');
    }

    #[Test]
    public function text_mit_leer_und_jahre_im_spaltenkopf(): void
    {
        $seite = Livewire::test(Mitgliederliste::class)
            ->call('spaltenfilterSetzen', 'email', ['text' => '', 'leer' => true])
            ->assertSet('tableFilters.ohne.values', ['email'])
            ->assertSee('Ben Spaltentest')->assertDontSee('Cem Spaltentest');
        $this->assertTrue($this->liste($seite)->spaltenfilterZustand('email')['leer']);

        // Vorschau zum Suchfeld: passende Werte und Anzahl der leeren, ohne den eigenen „(leer)“-Haken
        $vorschau = $this->liste($seite)->spaltenfilterWerte('ort', 'hausen');
        $this->assertContains('99999 Testhausen', array_column($vorschau['werte'], 'wert'));
        $this->assertNotContains('99999 Anderstadt', array_column($vorschau['werte'], 'wert'));

        // Jahre: verkehrt herum eingegeben wird getauscht, Unsinn ignoriert
        $seite->call('spaltenfilterSetzen', 'email', ['text' => '', 'leer' => false])
            ->call('spaltenfilterSetzen', 'eintritt', ['ab' => 2022, 'bis' => 2020])
            ->assertSet('tableFilters.eintritt', ['ab' => 2020, 'bis' => 2022])
            ->assertSee('Ben Spaltentest')->assertSee('Cem Spaltentest')->assertDontSee('Anna Spaltentest');
        $seite->call('spaltenfilterSetzen', 'eintritt', ['ab' => 'drop table', 'bis' => 99999])
            ->assertSet('tableFilters.eintritt', ['ab' => null, 'bis' => null]);

        $jahr2021 = array_values(array_filter($this->liste($seite)->spaltenfilterWerte('eintritt')['werte'], fn (array $w): bool => $w['wert'] === '2021'));
        $this->assertGreaterThanOrEqual(2, $jahr2021[0]['anzahl'] ?? 0);
    }

    #[Test]
    public function nur_spalten_mit_spaltenfilter_nehmen_eingaben_an(): void
    {
        // Jedes Menü lässt sich öffnen (Werte laden ohne Fehler)
        $seite = Livewire::test(Mitgliederliste::class);
        foreach (array_keys($this->liste($seite)->spaltenfilter()) as $spalte) {
            $this->assertGreaterThanOrEqual(0, array_sum(array_column($this->liste($seite)->spaltenfilterWerte($spalte)['werte'], 'anzahl')), $spalte);
        }

        Livewire::test(Mitgliederliste::class)
            ->call('spaltenfilterSetzen', 'gibtEsNicht', ['werte' => ['1']])
            ->assertStatus(404);
    }

    #[Test]
    public function ausgeblendete_spalten_gelten_nur_bis_zum_seitenwechsel(): void
    {
        // Wunsch 20.11.2026: Die Spaltenauswahl merkt sich Fundus nicht mehr bis zum Abmelden
        $seite = Livewire::test(Mitgliederliste::class);
        $this->assertFalse($this->liste($seite)->getTable()->persistsColumnsInSession());

        $this->liste($seite)->applyTableColumnManager([['type' => 'column', 'name' => 'email', 'label' => 'E-Mail', 'isHidden' => false, 'isToggled' => false, 'isToggleable' => true, 'isToggledHiddenByDefault' => false]]);
        $this->assertTrue($this->liste($seite)->isTableColumnToggledHidden('email'), 'auf der Seite selbst bleibt die Auswahl');
        $this->assertFalse($this->app->make(Session::class)->has($this->liste($seite)->getTableColumnsSessionKey()));

        $this->assertFalse($this->liste(Livewire::test(Mitgliederliste::class))->isTableColumnToggledHidden('email'), 'neue Seite: Standardspalten');
    }
}
