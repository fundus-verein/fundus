<?php

declare(strict_types=1);

namespace Tests\Feature\Listen;

use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\Mitglieder\Partnerliste;
use App\Filament\Tabelle\Stammdatenspalten;
use App\Lastschrift\Bankverbindungen;
use App\Listen\Stammdatenfelder;
use App\Mitglieder\GespeicherteFilter;
use App\Mitglieder\Mitgliederfilter;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Mitgliedschaft;
use App\Partner\Partnerverwaltung;
use App\Protokoll\Protokollzeilen;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Feldkatalog der Stammdaten in den Listen (30.11.2026): Felder wie die Briefanrede lassen sich einblenden,
 * im Spaltenkopf filtern, exportieren und als gespeicherter Filter nutzen. Bankdaten nur mit Recht, die IBAN nie im
 * Export. Alle Daten sind erfunden.
 */
final class StammdatenfelderTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** @var array<string, int> Vorname => Partner */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->als(Rolle::Mitgliederverwaltung);

        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Feldtest ordentlich', true, true);
        foreach (['Anna' => 'Liebe Anna', 'Ben' => null] as $vorname => $briefanrede) {
            $this->p[$vorname] = app(Partnerverwaltung::class)->personAnlegen('2010-01-01',
                ['anrede' => 'Person', 'vorname' => $vorname, 'nachname' => 'Feldtest', 'briefanrede' => $briefanrede],
                geburtsdatum: $vorname === 'Anna' ? '1980-05-17' : null,
                anschrift: ['strasse' => 'Teststraße', 'hausnummer' => '7a', 'plz' => '99999', 'ort' => 'Feldhausen']);
            app(Mitgliederverwaltung::class)->aufnehmen($this->p[$vorname], '2020-01-01', $art);
        }
        app(Bankverbindungen::class)->anlegen($this->p['Anna'], '2020-01-01', 'Anna Feldtest', 'DE89370400440532013000', kommentar: 'Test');
    }

    private function als(Rolle $rolle): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Feldtest '.$rolle->value));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);
    }

    #[Test]
    public function die_kassenpruefung_sieht_kein_geburtsdatum(): void
    {
        $felder = app(Stammdatenfelder::class);
        $tag = now()->toDateString();
        $this->assertArrayHasKey('geburtsdatum', $felder->sichtbar($tag, true));
        Livewire::test(Mitgliederliste::class)->assertTableFilterVisible('alter');
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->p['Anna']])->assertSee('17.05.1980');

        $pruefer = $this->mitZweitemFaktor($this->konto('Prüfer'));
        $this->aktiveRolle($pruefer, Rolle::Kassenpruefung, bezug: '[2026-01-01,2027-01-01)');
        $this->actingAs($pruefer);
        $this->assertArrayNotHasKey('geburtsdatum', $felder->sichtbar($tag, true));
        $this->assertArrayHasKey('sterbetag', $felder->sichtbar($tag, true));
        $liste = Livewire::test(Mitgliederliste::class)->assertOk();
        /** @var Mitgliederliste $seite */
        $seite = $liste->instance();
        $this->assertArrayNotHasKey('alter', $seite->getTable()->getFilters());
        // Auch ein von Hand gesetzter Filter wirkt nicht
        $liste->set('tableFilters.alter.von', 200)->assertCanSeeTableRecords(Mitgliedschaft::query()->where('partner_id', $this->p['Anna'])->get());
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->p['Anna']])->assertOk()->assertDontSee('17.05.1980')->assertSee('(nicht angezeigt)');

        // Auch das Änderungsprotokoll nennt es nicht; die übrigen Angaben schon
        $zeilen = app(Protokollzeilen::class);
        $this->assertSame('(nicht angezeigt)', $zeilen->text('personendaten', 'geburtsdatum', '1980-05-17'));
        $this->assertSame('Anna', $zeilen->text('personenname', 'vorname', 'Anna'));
    }

    /**
     * @param  Testable<Mitgliederliste>  $test
     * @return list<string>
     */
    private static function namen(Testable $test): array
    {
        /** @var Mitgliederliste $seite */
        $seite = $test->instance();

        return array_map(fn (Model $z): string => (string) $z->getAttribute('anzeigename'), self::zeilen($seite));
    }

    /** @return list<Model> Zeilen der Liste wie gefiltert und sortiert */
    private static function zeilen(Mitgliederliste $seite): array
    {
        $zeilen = (fn (): array => $this->alleZeilen())->call($seite);

        return array_values(array_filter(array_column($zeilen, 1), fn (mixed $z): bool => $z instanceof Model));
    }

    #[Test]
    public function briefanrede_ist_spalte_mit_filter_und_export(): void
    {
        $test = Livewire::test(Mitgliederliste::class);
        /** @var Mitgliederliste $seite */
        $seite = $test->instance();
        $spalte = $seite->getTable()->getColumn('briefanrede');
        $this->assertNotNull($spalte);
        $this->assertTrue($spalte->isToggledHiddenByDefault(), 'Neue Spalten sind zunächst ausgeblendet (1280 px)');
        $this->assertNotNull($seite->getTable()->getColumn('geburtsdatum'));
        $this->assertNotNull($seite->getTable()->getColumn('hausnummer'));

        $test->call('spaltenfilterSetzen', 'briefanrede', ['art' => 'text', 'text' => 'liebe', 'leer' => false]);
        $this->assertSame(['Anna Feldtest'], self::namen($test));
        $test->call('spaltenfilterSetzen', 'briefanrede', ['art' => 'text', 'text' => '', 'leer' => true]);
        $this->assertSame(['Ben Feldtest'], self::namen($test));
        $test->call('spaltenfilterSetzen', 'briefanrede', ['art' => 'text', 'text' => '', 'leer' => false]);

        $test->callAction(TestAction::make('listeExportieren')->table(), ['format' => 'csv', 'spalten' => ['anzeigename', 'briefanrede', 'geburtsdatum', 'hausnummer']])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('liste-mitgliederliste-'.now()->format('d-m-Y').'.csv',
                "\xEF\xBB\xBFName;\"Briefanrede (abweichend)\";Geburtsdatum;Hausnummer\n\"Anna Feldtest\";\"Liebe Anna\";17.05.1980;7a\n\"Ben Feldtest\";;;7a\n");
    }

    #[Test]
    public function partnerliste_hat_die_felder_des_partners(): void
    {
        $test = Livewire::test(Partnerliste::class);
        /** @var Partnerliste $seite */
        $seite = $test->instance();
        $this->assertNotNull($seite->getTable()->getColumn('briefanrede'));
        // Felder der Mitgliedschaft gibt es dort nicht
        $this->assertNull($seite->getTable()->getColumn('beendigungsgrund'));
        $test->call('spaltenfilterSetzen', 'ortsname', ['art' => 'werte', 'werte' => ['Feldhausen']])
            ->assertCanSeeTableRecords([$this->p['Anna'], $this->p['Ben']]);
    }

    #[Test]
    public function bankdaten_nur_mit_recht_und_iban_nie_im_export(): void
    {
        $ohne = Livewire::test(Mitgliederliste::class)->instance();
        $this->assertInstanceOf(Mitgliederliste::class, $ohne);
        $this->assertNull($ohne->getTable()->getColumn('kontoinhaber'));
        $this->assertNull($ohne->getTable()->getColumn(Stammdatenspalten::IBAN));

        $this->als(Rolle::Kasse);
        $test = Livewire::test(Mitgliederliste::class);
        /** @var Mitgliederliste $seite */
        $seite = $test->instance();
        $this->assertNotNull($seite->getTable()->getColumn('kontoinhaber'));
        $iban = $seite->getTable()->getColumn(Stammdatenspalten::IBAN);
        $this->assertNotNull($iban);

        // Gekürzt angezeigt, nie im Export angeboten (Fachkonzept 18.3)
        $anna = DB::table('mitgliedschaft')->where('partner_id', $this->p['Anna'])->value('id');
        $zeile = collect(self::zeilen($seite))->first(fn (Model $z): bool => (int) $z->getKey() === (int) $anna);
        $this->assertNotNull($zeile);
        $this->assertSame('DE89 … 3000', $iban->record($zeile)->getState());
        $angebot = (fn (): array => $this->exportSpalten())->call($seite);
        $this->assertArrayHasKey('kontoinhaber', $angebot);
        $this->assertArrayNotHasKey(Stammdatenspalten::IBAN, $angebot);

        // Bankfelder filtern in der Liste, kommen aber nicht in gespeicherte Filter
        $test->call('spaltenfilterSetzen', 'kontoinhaber', ['art' => 'text', 'text' => 'Anna', 'leer' => false]);
        $this->assertSame(['Anna Feldtest'], self::namen($test));
        $test->callAction(TestAction::make('filterSpeichern')->table(), ['bezeichnung' => 'Mit Konto Anna', 'ab' => '2020-01-01'])
            ->assertNotified('Filter gespeichert');
        $id = (int) DB::table('gespeicherter_filter_zustand')->where('bezeichnung', 'Mit Konto Anna')->value('gespeicherter_filter_id');
        $this->assertArrayNotHasKey('felder', app(GespeicherteFilter::class)->definitionAm($id, now()->toDateString()) ?? []);

        $this->expectException(\DomainException::class);
        Mitgliederfilter::pruefen(['felder' => ['kontoinhaber' => ['art' => 'text', 'text' => 'Anna', 'leer' => false]]]);
    }

    #[Test]
    public function gespeicherter_filter_nimmt_trichter_auf_stammdatenfelder_mit(): void
    {
        $test = Livewire::test(Mitgliederliste::class)
            ->call('spaltenfilterSetzen', 'briefanrede', ['art' => 'text', 'text' => 'Liebe', 'leer' => false])
            ->assertSee('Briefanrede (abweichend) enthält „Liebe“')
            ->callAction(TestAction::make('filterSpeichern')->table(), ['bezeichnung' => 'Mit eigener Anrede', 'ab' => '2020-01-01'])
            ->assertNotified('Filter gespeichert');
        $id = (int) DB::table('gespeicherter_filter_zustand')->where('bezeichnung', 'Mit eigener Anrede')->value('gespeicherter_filter_id');
        $definition = app(GespeicherteFilter::class)->definitionAm($id, now()->toDateString()) ?? [];
        $this->assertSame(['briefanrede' => ['art' => 'text', 'text' => 'Liebe', 'leer' => false]], $definition['felder'] ?? null);

        // Aussendungen und regelbasierte Gruppen rechnen mit derselben Definition
        $this->assertSame([$this->p['Anna']], Mitgliederfilter::partnerAm($definition, now()->toDateString()));
        $this->assertSame([$this->p['Ben']], Mitgliederfilter::partnerAm(['felder' => ['briefanrede' => ['art' => 'text', 'text' => '', 'leer' => true]]], now()->toDateString()));
        $this->assertSame([$this->p['Anna']], Mitgliederfilter::partnerAm(['felder' => ['geburtsdatum' => ['art' => 'jahre', 'ab' => 1980, 'bis' => 1980]]], now()->toDateString()));

        // Anwenden öffnet die Liste mit dem Trichter in der Adresse
        $test->callAction(TestAction::make('filterLaden')->table(), ['filter' => $id])->assertRedirectContains('spalten');
    }
}
