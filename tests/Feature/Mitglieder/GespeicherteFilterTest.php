<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Filament\Seiten\Mitglieder\Gruppenliste;
use App\Filament\Seiten\Mitglieder\Gruppenmitglieder;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Gruppen\Gruppen;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Mitglieder\GespeicherteFilter;
use App\Mitglieder\Mitgliederfilter;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Mitgliedschaft;
use App\Partner\Partnerverwaltung;
use App\Zugang\Recht;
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

/** Gespeicherte Filter und regelbasierte Gruppen (Fachkonzept 6.4, 5.4.1). Alle Daten sind erfunden. */
final class GespeicherteFilterTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $ordentlich;

    private int $ermaessigt;

    /** @var array<string, int> Name => Mitgliedschaft */
    private array $m = [];

    /** @var array<string, int> Name => Partner */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $arten = app(Mitgliedsarten::class);
        $this->ordentlich = $arten->anlegen('2010-01-01', 'Filtertest ordentlich', true, true);
        $this->ermaessigt = $arten->anlegen('2010-01-01', 'Filtertest ermäßigt', true, true);

        $this->mitglied('Anna', 'Testhausen', '2015-03-01', $this->ordentlich);
        $this->mitglied('Ben', 'Testhausen', '2021-06-01', $this->ermaessigt);
        $this->mitglied('Cem', 'Anderstadt', '2021-01-01', $this->ermaessigt);
        // Dora tritt Ende 2024 aus
        $this->mitglied('Dora', 'Testhausen', '2018-01-01', $this->ermaessigt);
        app(Mitgliederverwaltung::class)->kuendigen($this->m['Dora'], '2024-10-01', '2025-01-01', kommentar: 'Testfall');
    }

    private function mitglied(string $vorname, string $ort, string $ab, int $art): void
    {
        $this->p[$vorname] = app(Partnerverwaltung::class)->personAnlegen('2010-01-01', ['vorname' => $vorname, 'nachname' => 'Filtertest'],
            anschrift: ['strasse' => 'Teststraße', 'hausnummer' => '1', 'plz' => '99999', 'ort' => $ort]);
        $this->m[$vorname] = app(Mitgliederverwaltung::class)->aufnehmen($this->p[$vorname], $ab, $art);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return list<string>
     */
    private function treffer(array $definition, string $tag): array
    {
        $namen = array_flip($this->m);

        $ids = Mitgliederfilter::anwenden(Mitgliedschaft::zumStichtag($tag), $definition, $tag)
            ->whereIn('id', $this->m)->orderBy('id')->pluck('id')->all();

        return array_values(array_map(fn (mixed $id): string => $namen[(int) $id], $ids));
    }

    #[Test]
    public function kriterien_wirken_zum_stichtag_und_stehen_im_klartext(): void
    {
        $heute = now()->toDateString();
        $this->assertSame(['Anna', 'Ben'], $this->treffer(['status' => 'laufend', 'ort' => 'testhausen'], $heute));
        $this->assertSame(['Ben', 'Dora'], $this->treffer(['status' => 'laufend', 'ort' => 'Testhausen', 'mitgliedsart' => [$this->ermaessigt]], '2023-01-01'));
        $this->assertSame(['Ben', 'Cem'], $this->treffer(['eintritt_ab' => 2021, 'eintritt_bis' => 2021], $heute));
        $this->assertSame(['Dora'], $this->treffer(['status' => 'beendet'], $heute));

        $text = Mitgliederfilter::klartext(['status' => 'laufend', 'ort' => 'Testhausen', 'mitgliedsart' => [$this->ermaessigt]], '2023-01-01', 2);
        $this->assertSame('Mitglieder am 01.01.2023 · laufend (beantragt, aktiv, ruhend) · Mitgliedsart Filtertest ermäßigt · Ort enthält „Testhausen“ · 2 Treffer', $text);

        // Hin und zurück über die Tabellenfilter, ohne dass sich etwas verschiebt
        $definition = ['mitgliedsart' => [$this->ermaessigt, $this->ordentlich], 'ort' => 'Testhausen', 'eintritt_ab' => 2015];
        $this->assertSame(Mitgliederfilter::pruefen($definition), Mitgliederfilter::ausTabellenfiltern(Mitgliederfilter::zuTabellenfiltern($definition)));

        $this->expectException(\DomainException::class);
        Mitgliederfilter::pruefen(['sql' => 'drop table partner']);
    }

    #[Test]
    public function regelbasierte_gruppe_rechnet_mit_der_regel_des_stichtags(): void
    {
        $filter = app(GespeicherteFilter::class);
        $id = $filter->anlegen('Ermäßigte in Testhausen', ['status' => 'laufend', 'ort' => 'Testhausen', 'mitgliedsart' => [$this->ermaessigt]], '2020-01-01');
        $gruppen = app(Gruppen::class);
        $gruppe = $gruppen->anlegen('Testhausener Ermäßigte', '2020-01-01', filterId: $id);

        $partner = fn (string $tag): array => array_map(fn (\stdClass $z): int => $z->partner_id, $gruppen->mitgliederAm($gruppe, $tag));
        $this->assertSame([$this->p['Dora']], $partner('2020-06-01'));
        $this->assertSame([$this->p['Ben'], $this->p['Dora']], $partner('2023-01-01'));
        $this->assertSame([$this->p['Ben']], $partner(now()->toDateString()));

        // Neue Regel ab 2024: nur noch der Ort. Für 2023 gilt weiter die alte.
        $filter->aendern($id, '2024-01-01', 'Ermäßigte in Testhausen', ['status' => 'laufend', 'ort' => 'Testhausen'], null, kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->assertSame([$this->p['Ben'], $this->p['Dora']], $partner('2023-01-01'));
        $this->assertSame([$this->p['Anna'], $this->p['Ben']], $partner(now()->toDateString()));

        // Aufnehmen geht nicht, auch nicht am Dienst vorbei; die Art ist fest; der Filter ist in Gebrauch
        try {
            $gruppen->aufnehmen($gruppe, [$this->p['Cem']], '2025-01-01');
            $this->fail('Aufnehmen in eine regelbasierte Gruppe hätte scheitern müssen.');
        } catch (\DomainException) {
        }
        try {
            $filter->loeschen($id, '2026-01-01');
            $this->fail('Ein Filter in Gebrauch hätte nicht gelöscht werden dürfen.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Testhausener Ermäßigte', $e->getMessage());
        }
        foreach ([
            fn () => DB::insert("insert into gruppe_partner (gruppe_id, partner_id, gueltig) values (?, ?, daterange('2025-01-01', null))", [$gruppe, $this->p['Cem']]),
            fn () => DB::insert("insert into gruppe_zustand (gruppe_id, gueltig, bezeichnung, art) values (?, daterange('2010-01-01', '2011-01-01'), 'x', 'manuell')", [$gruppe]),
        ] as $verboten) {
            try {
                DB::transaction($verboten);
                $this->fail('Die Datenbank hätte ablehnen müssen.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('23514', $e->getMessage());
            }
        }
    }

    #[Test]
    public function filter_speichern_anwenden_und_gruppe_in_der_oberflaeche(): void
    {
        $liste = Livewire::test(Mitgliederliste::class)
            ->filterTable('ort', ['ort' => 'Testhausen'])
            ->filterTable('mitgliedsart', [$this->ermaessigt])
            ->assertSee('Ort enthält „Testhausen“')
            ->callAction(TestAction::make('filterSpeichern')->table(), ['bezeichnung' => 'Ermäßigte Testhausen', 'ab' => '2020-01-01', 'vereinsweit' => true])
            ->assertHasNoFormErrors()
            ->assertNotified('Filter gespeichert');
        $id = (int) DB::table('gespeicherter_filter_zustand')->where('bezeichnung', 'Ermäßigte Testhausen')->value('gespeicherter_filter_id');
        $this->assertSame(['mitgliedsart' => [$this->ermaessigt], 'ort' => 'Testhausen', 'status' => 'laufend'], app(GespeicherteFilter::class)->definitionAm($id, '2020-01-01'));

        $liste->callAction(TestAction::make('filterLaden')->table(), ['filter' => $id])
            ->assertRedirectContains('tableFilters');

        Livewire::test(Gruppenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), ['bezeichnung' => 'Regelgruppe', 'ab' => '2020-01-01', 'filter_id' => $id])
            ->assertHasNoFormErrors()
            ->assertNotified('Angelegt')
            ->assertSee('Ermäßigte Testhausen');
        $gruppe = (int) DB::table('gruppe_zustand')->where('bezeichnung', 'Regelgruppe')->value('gruppe_id');
        Livewire::test(Gruppenmitglieder::class, ['gruppe' => $gruppe])
            ->assertSee('berechnet aus dem Filter')
            ->assertSee('Ben Filtertest')->assertDontSee('Anna Filtertest')
            ->assertActionHidden(TestAction::make('aufnehmen')->table());

        // Ohne „Freie Merkmale und Gruppen definieren“: anwenden ja, speichern nur persönlich
        $this->anmelden(Rolle::Schriftfuehrung);
        Livewire::test(Mitgliederliste::class)
            ->assertActionEnabled(TestAction::make('filterLaden')->table())
            ->assertActionEnabled(TestAction::make('filterSpeichern')->table());
    }

    #[Test]
    public function persoenliche_filter_sieht_und_aendert_nur_ihr_besitzer(): void
    {
        $filter = app(GespeicherteFilter::class);
        $vereinsweit = $filter->anlegen('Alle in Testhausen', ['ort' => 'Testhausen'], '2020-01-01');

        // Schriftführung speichert ohne das Recht; auch mit dem Schalter wird der Filter persönlich
        $this->anmelden(Rolle::Schriftfuehrung);
        $ich = (int) auth()->id();
        Livewire::test(Mitgliederliste::class)
            ->filterTable('ort', ['ort' => 'Anderstadt'])
            ->callAction(TestAction::make('filterSpeichern')->table(), ['bezeichnung' => 'Alle in Testhausen', 'ab' => '2020-01-01', 'vereinsweit' => true])
            ->assertHasNoFormErrors()
            ->assertNotified('Filter gespeichert');
        $meiner = (int) DB::table('gespeicherter_filter')->where('besitzer_id', $ich)->value('id');
        $this->assertNotSame(0, $meiner, 'Gleiche Bezeichnung wie ein vereinsweiter Filter ist erlaubt');
        $this->assertEquals([$vereinsweit => 'Alle in Testhausen', $meiner => 'Alle in Testhausen (persönlich)'], array_intersect_key($filter->auswahl(now()->toDateString(), $ich), [$vereinsweit => 1, $meiner => 1]));

        // Den vereinsweiten Filter darf sie anwenden, aber nicht löschen
        Livewire::test(Mitgliederliste::class)
            ->callAction(TestAction::make('filterLoeschen')->table(), ['filter' => $vereinsweit, 'ab' => '2025-12-31', 'kommentar' => 'Rückwirkend nachgetragen (Test)'])
            ->assertNotNotified('Filter gelöscht');
        $this->assertNotNull($filter->definitionAm($vereinsweit, '2026-06-01'));

        // Eine andere Person sieht den persönlichen Filter nicht und darf ihn nicht anwenden
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $andere = (int) auth()->id();
        $this->assertNotSame($ich, $andere);
        $this->assertArrayNotHasKey($meiner, $filter->auswahl(now()->toDateString(), $andere));
        $this->assertFalse($filter->darfAnwenden($meiner, $andere));
        $this->assertTrue($filter->darfAnwenden($vereinsweit, $andere));

        // Gruppen rechnen nur mit vereinsweiten Filtern, im Dienst und in der Datenbank
        $gruppen = app(Gruppen::class);
        try {
            $gruppen->anlegen('Private Regel', '2020-01-01', filterId: $meiner);
            $this->fail('Ein persönlicher Filter hätte als Regel scheitern müssen.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('vereinsweiten', $e->getMessage());
        }
        $gruppe = $gruppen->anlegen('Öffentliche Regel', '2020-01-01', filterId: $vereinsweit);
        try {
            DB::transaction(fn () => DB::update('update gruppe_zustand set filter_id = ? where gruppe_id = ?', [$meiner, $gruppe]));
            $this->fail('Die Datenbank hätte ablehnen müssen.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('23514', $e->getMessage());
        }
    }

    #[Test]
    public function freie_merkmale_im_filter_nur_fuer_alle_sichtbare_vereinsweit(): void
    {
        $merkmale = app(Merkmale::class);
        $helfer = $merkmale->anlegen('Helferbereitschaft', Datentyp::JaNein, 'beide', '2020-01-01', Recht::MitgliederSehen->value, 'mitgliedsunterlage');
        $geheim = $merkmale->anlegen('Filtertest geheim', Datentyp::Text, 'beide', '2020-01-01', Recht::KassenbuchEinzelnSehen->value, 'mitgliedsunterlage');
        $werte = app(Merkmalswerte::class);
        $werte->setzen($this->p['Anna'], $helfer, '2020-01-01', 'ja');
        $werte->setzen($this->p['Ben'], $helfer, '2022-01-01', 'nein');
        $werte->setzen($this->p['Cem'], $geheim, '2022-01-01', 'x');

        $heute = now()->toDateString();
        $this->assertSame(['Anna'], $this->treffer(['merkmal' => ['id' => $helfer, 'wert' => 'Ja']], $heute));
        $this->assertSame(['Anna', 'Ben'], $this->treffer(['merkmal' => ['id' => $helfer]], $heute));
        $this->assertSame(['Anna'], $this->treffer(['merkmal' => ['id' => $helfer]], '2021-01-01'));
        $this->assertStringContainsString('Merkmal „Helferbereitschaft“ = Ja', Mitgliederfilter::klartext(['merkmal' => ['id' => $helfer, 'wert' => 'Ja']], $heute));

        // Vereinsweit nur Merkmale für alle mit der Mitgliederliste; persönlich geht auch das geschützte
        $filter = app(GespeicherteFilter::class);
        try {
            $filter->anlegen('Geheim', ['merkmal' => ['id' => $geheim]], '2020-01-01');
            $this->fail('Ein vereinsweiter Filter mit geschütztem Merkmal hätte scheitern müssen.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('alle mit der Mitgliederliste', $e->getMessage());
        }
        $persoenlich = $filter->anlegen('Geheim', ['merkmal' => ['id' => $geheim]], '2020-01-01', besitzerId: (int) auth()->id());
        $helferFilter = $filter->anlegen('Helfer', ['merkmal' => ['id' => $helfer, 'wert' => 'ja']], '2020-01-01');

        // Das Merkmal eines vereinsweiten Filters bleibt sichtbar, im Dienst und in der Datenbank
        try {
            $merkmale->aendern($helfer, '2026-01-01', 'Helferbereitschaft', Recht::KassenbuchEinzelnSehen->value, 'mitgliedsunterlage');
            $this->fail('Das Recht hätte sich nicht ändern dürfen.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('„Helfer“', $e->getMessage());
        }
        foreach ([
            fn () => DB::update('update merkmalsdefinition_zustand set recht_sehen = ? where merkmalsdefinition_id = ?', [Recht::KassenbuchEinzelnSehen->value, $helfer]),
            fn () => DB::update("update gespeicherter_filter_zustand set definition = jsonb_build_object('merkmal', jsonb_build_object('id', ?::bigint)) where gespeicherter_filter_id = ?", [$geheim, $helferFilter]),
        ] as $verboten) {
            try {
                DB::transaction($verboten);
                $this->fail('Die Datenbank hätte ablehnen müssen.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('23514', $e->getMessage());
            }
        }

        // Oberfläche: filtern nach Merkmal; ein Filter mit nicht sichtbarem Merkmal wird nicht angewendet
        Livewire::test(Mitgliederliste::class)
            ->filterTable('merkmal', ['merkmal' => (string) $helfer, 'wert' => 'ja'])
            ->assertSee('Anna Filtertest')->assertDontSee('Ben Filtertest')
            ->callAction(TestAction::make('filterLaden')->table(), ['filter' => $persoenlich])
            ->assertNotified('Dieser Filter nutzt ein Merkmal, für das das Recht zum Sehen fehlt.')
            ->assertNoRedirect();
    }

    #[Test]
    public function partneransicht_zeigt_manuelle_und_berechnete_gruppen(): void
    {
        $gruppen = app(Gruppen::class);
        $regel = app(GespeicherteFilter::class)->anlegen('Testhausener', ['status' => 'laufend', 'ort' => 'Testhausen'], '2020-01-01');
        $berechnet = $gruppen->anlegen('Alle Testhausener', '2020-01-01', filterId: $regel);
        $pool = $gruppen->anlegen('Filtertest-Helferpool', '2020-01-01');
        $heute = now()->toDateString();

        $this->assertSame([], $gruppen->zugehoerigkeitenVon($this->p['Cem'], $heute));
        $ben = $gruppen->zugehoerigkeitenVon($this->p['Ben'], $heute);
        $this->assertSame([[$berechnet, 'regelbasiert']], array_map(fn (\stdClass $g): array => [$g->gruppe_id, $g->art], $ben));

        // Aufnehmen und austragen direkt in der Partneransicht; die berechnete Gruppe steht ohne Knopf da
        $seite = Livewire::test(PartnerAnsicht::class, ['partner' => $this->p['Ben']])
            ->assertSee('Alle Testhausener')->assertSee('berechnet aus der Regel der Gruppe')
            ->callAction('gruppeAufnehmen', ['gruppe' => $pool, 'ab' => '2025-01-01', 'rolle' => 'Kuchen'])
            ->assertHasNoActionErrors()
            ->assertSee('Filtertest-Helferpool')->assertSee('Kuchen');
        $this->assertSame([$this->p['Ben']], array_map(fn (\stdClass $m): int => (int) $m->partner_id, $gruppen->mitgliederAm($pool, $heute)));

        $seite->callAction(TestAction::make('gruppeAustragen')->arguments(['gruppe' => $pool]), ['ab' => now()->subDay()->toDateString()])
            ->assertHasNoActionErrors();
        $this->assertSame([], $gruppen->mitgliederAm($pool, $heute));
        $this->assertCount(1, $gruppen->mitgliederAm($pool, now()->subDay()->toDateString()));

        // Ohne „Mitglied anlegen und ändern“ ausgegraut
        $this->anmelden(Rolle::Kasse);
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->p['Ben']])
            ->assertSee('Alle Testhausener')
            ->assertActionDisabled('gruppeAufnehmen');
    }
}
