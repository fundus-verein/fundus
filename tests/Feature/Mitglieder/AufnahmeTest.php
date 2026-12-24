<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragssaetze;
use App\Filament\Erlaeuterung;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Mustertexte;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Lastschriftlaeufe;
use App\Lastschrift\Vorabankuendigungen;
use App\Mitglieder\Aufnahme;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Icon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * „Neues Mitglied“ in einer Maske (20.11.2026): Person, Mitgliedschaft, Beitrag, Konto und Mandat in einem
 * Vorgang, Dublettenhinweis statt Partnersuche, Begrüßung mit Mandatsbestätigung als Dauer-Vorabankündigung.
 */
final class AufnahmeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $art;

    private int $mitgliedsart;

    private int $kasse;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        Filament::setCurrentPanel('verwaltung');
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Testmitglied', true, true);
        foreach ([
            'beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich'], 'beitrag.faelligkeit_monate' => 11,
            'lastschrift.glaeubiger_id' => 'DE98ZZZ09999999999', 'lastschrift.name_bei_bank' => 'Testverein Förderverein e. V.',
            'freigabe.lastschriftlauf' => false,
        ] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        }
        $antrag = $this->mitZweitemFaktor($this->konto('Antrag'));
        $this->aktiveRolle($antrag, Rolle::Vorsitz);
        $umsetzung = $this->mitZweitemFaktor($this->konto('Umsetzung'));
        $this->aktiveRolle($umsetzung, Rolle::Vorsitz);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($antrag->id, $this->art, $this->mitgliedsart, '2026-01-01', '10.22', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
        $this->kasse = $this->konto('Kasse')->id;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function anmelden(Rolle ...$rollen): void
    {
        $user = $this->mitZweitemFaktor($this->konto(implode('-', array_map(fn (Rolle $r): string => $r->name, $rollen))));
        foreach ($rollen as $rolle) {
            $this->aktiveRolle($user, $rolle);
        }
        $this->actingAs($user);
    }

    private function vorlagenAnlegen(): void
    {
        $this->anmelden(Rolle::Vorsitz);
        app(Mustertexte::class)->uebernehmen(['mandatsbestaetigung', 'mandatsbestaetigung'], '2026-01-01');
    }

    /**
     * @return array{name: array<string, mixed>, email: string, ab: string, mitgliedsart_id: int, beitragsart_id: int, jahresbetrag: string,
     *     rhythmus: string, zahlweise: string, iban: string, erteilt_am: string, fassung: string, senden: bool}
     */
    private function daten(string $ab = '2026-11-18', string $erteiltAm = '2026-11-18', string $jahresbetrag = '24.00', bool $senden = true): array
    {
        return [
            'name' => ['anrede' => 'Frau', 'vorname' => 'Neele', 'nachname' => 'Neumitglied'], 'email' => 'neele@example.org',
            'ab' => $ab, 'mitgliedsart_id' => $this->mitgliedsart, 'beitragsart_id' => $this->art,
            'jahresbetrag' => $jahresbetrag, 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift',
            'iban' => 'DE89370400440532013000', 'erteilt_am' => $erteiltAm, 'fassung' => 'Beitrittserklärung (Test)', 'senden' => $senden,
        ];
    }

    #[Test]
    public function alles_in_einem_vorgang_mit_begruessung_als_dauerankuendigung(): void
    {
        $this->vorlagenAnlegen();
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten());

        $vereinbarung = DB::selectOne('select z.jahresbetrag::text as betrag, z.zahlweise, z.sepa_mandat_id from beitragsvereinbarung v
            join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id where v.mitgliedschaft_id = ?', [$e['mitgliedschaft_id']]);
        $this->assertSame(['24.00', 'lastschrift', $e['mandat_id']], [$vereinbarung->betrag, $vereinbarung->zahlweise, (int) $vereinbarung->sepa_mandat_id]);
        $this->assertTrue($e['angekuendigt']);

        // 1.12.2026 ist mit 14 Tagen Vorlauf nicht mehr zu schaffen: erster Termin 1.12.2027
        $v = DB::table('vorabankuendigung')->where('sepa_mandat_id', $e['mandat_id'])->first();
        $this->assertNotNull($v);
        $this->assertSame([null, 'dauer', '24.00', '2027-12-01', 'email', 'neele@example.org', $e['nachricht_id']],
            [$v->lastschriftlauf_id, $v->art, $v->betrag, $v->termin, $v->kanal, $v->ziel, (int) $v->nachricht_id]);
        $text = (string) DB::table('nachricht')->where('id', $e['nachricht_id'])->value('inhalt_text');
        $this->assertStringContainsString('Fälligkeit: jährlich am 01.12., erstmals am 01.12.2027', $text);
        $this->assertStringContainsString('DE89 **** 3000 (Neele Neumitglied)', $text);
        $this->assertStringContainsString('Gläubiger-ID des Vereins: DE98ZZZ09999999999', $text);

        // Der Lauf am Termin ist durch die Begrüßung schon angekündigt, aber erst, wenn sie aus dem Ausgang
        // freigegeben ist (21.11.2026): Vorher hat sie niemand bekommen
        Carbon::setTestNow('2027-11-01 10:00:00');
        // Beitrags- und Lastschriftlauf prüfen das Recht der angemeldeten Person (Audit B-06): jetzt die Kasse
        $this->anmelden(Rolle::Kasse);
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2027, null);
        $lauf = app(Lastschriftlaeufe::class)->erstellen($this->kasse, '2027-12-01', '2027-12-31');
        $this->assertSame('erste Ankündigung', app(Vorabankuendigungen::class)->offen($lauf)[0]['grund']);
        app(Ausgang::class)->freigeben($this->kasse, [(int) $e['nachricht_id']]);
        $this->assertSame([], app(Vorabankuendigungen::class)->offen($lauf));
        $this->assertSame(1, app(Vorabankuendigungen::class)->stand($lauf)['durch_dauer']);

        // Ein anderer Tag braucht eine neue Ankündigung
        app(Lastschriftlaeufe::class)->verwerfen($this->kasse, $lauf, 'Termin falsch (Test)');
        $lauf = app(Lastschriftlaeufe::class)->erstellen($this->kasse, '2027-12-03', '2027-12-31');
        $this->assertSame('Termin geändert (bisher 01.12.)', app(Vorabankuendigungen::class)->offen($lauf)[0]['grund']);
    }

    #[Test]
    public function spaeter_erteiltes_mandat_gilt_ab_seinem_tag_und_ohne_vorlage_geht_nichts_hinaus(): void
    {
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(ab: '2026-09-01', erteiltAm: '2026-11-10'));

        $zustaende = DB::select('select lower(z.gueltig)::text as ab, z.sepa_mandat_id from beitragsvereinbarung v
            join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id where v.mitgliedschaft_id = ? order by z.gueltig', [$e['mitgliedschaft_id']]);
        $this->assertSame([['2026-09-01', null], ['2026-11-10', $e['mandat_id']]],
            array_map(fn (\stdClass $z): array => [$z->ab, $z->sepa_mandat_id === null ? null : (int) $z->sepa_mandat_id], $zustaende));
        $this->assertNull($e['nachricht_id']);
        $this->assertStringContainsString('Vorlage', (string) $e['hinweis']);
        $this->assertFalse(DB::table('vorabankuendigung')->exists());
    }

    #[Test]
    public function scheitert_ein_schritt_gibt_es_gar_nichts(): void
    {
        try {
            app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(jahresbetrag: '5.00'));
            $this->fail('Mindestbeitrag');
        } catch (\DomainException) {
        }
        $this->assertFalse(DB::table('personenname')->where('nachname', 'Neumitglied')->exists());
        $this->assertFalse(DB::table('bankverbindung_zustand')->exists() && DB::table('sepa_mandat')->where('mandatstext_fassung', 'Beitrittserklärung (Test)')->exists());
    }

    #[Test]
    public function datenbank_erlaubt_ohne_lauf_nur_dauerankuendigungen_eines_aktiven_mandats(): void
    {
        $e = app(Aufnahme::class)->aufnehmen($this->kasse, $this->daten(senden: false));
        $bank = (int) DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $e['mandat_id'])->value('bankverbindung_id');
        $zeile = ['sepa_mandat_id' => $e['mandat_id'], 'bankverbindung_id' => $bank, 'betrag' => '24.00', 'termin' => '2027-12-01',
            'angekuendigt_am' => '2026-11-18', 'kanal' => 'email', 'ziel' => 'x@example.org', 'nachricht' => 'Test', 'vermerkt_von' => $this->kasse];
        foreach ([['art' => 'einzeln'], ['art' => 'dauer', 'termin' => '2026-11-17', 'angekuendigt_am' => '2026-11-01']] as $falsch) {
            try {
                DB::transaction(fn () => DB::table('vorabankuendigung')->insert($falsch + $zeile));
                $this->fail('ohne Lauf: '.json_encode($falsch));
            } catch (QueryException $ex) {
                $this->assertMatchesRegularExpression('/ohne_lauf_nur_dauer|kein aktives Beitragsmandat/', $ex->getMessage());
            }
        }
    }

    #[Test]
    public function maske_weist_auf_ein_konto_hin_das_schon_jemand_nutzt(): void
    {
        // Familienkonto (26.11.2026): nur Hinweis, aufnehmen geht trotzdem
        $vater = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Gustav', 'nachname' => 'Kontoteiler']);
        app(Bankverbindungen::class)->anlegen($vater, '2020-01-01', null, 'DE89370400440532013000');

        $this->anmelden(Rolle::Schriftfuehrung, Rolle::Kasse);
        Livewire::test(Mitgliederliste::class)
            ->mountAction(TestAction::make('neuesMitglied')->table())
            ->fillForm(['vorname' => 'Ida', 'nachname' => 'Kontoteiler', 'mitgliedsart' => $this->mitgliedsart, 'beitragsart' => $this->art, 'jahresbetrag' => '12,00',
                'zahlweise' => 'lastschrift', 'iban' => 'DE89 3704 0044 0532 0130 00'], 'mountedActionSchema0')
            ->assertMountedActionModalSee(['Dieses Konto nutzen auch', 'Gustav Kontoteiler']);
    }

    #[Test]
    public function maske_mit_dublettenhinweis_und_ohne_bankrecht_ausgegraut(): void
    {
        app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Hanna', 'nachname' => 'Doppelname']);

        // Schriftführung: aufnehmen ja, Bankdaten nein; dann Lastschrift ohne Mandat (Klärungsfall)
        $this->anmelden(Rolle::Schriftfuehrung);
        Livewire::test(Mitgliederliste::class)
            ->mountAction(TestAction::make('neuesMitglied')->table())
            ->fillForm(['vorname' => 'Hanna', 'nachname' => 'Doppel', 'mitgliedsart' => $this->mitgliedsart, 'beitragsart' => $this->art, 'jahresbetrag' => '12,00'], 'mountedActionSchema0')
            ->assertMountedActionModalSee(['Ähnliche Partner gibt es schon', 'Hanna Doppelname', 'Diesen Partner aufnehmen'])
            ->assertFormFieldIsDisabled('iban', 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $neu = (int) DB::table('personenname')->where('nachname', 'Doppel')->value('partner_id');
        $this->assertGreaterThan(0, $neu);
        $this->assertFalse(DB::table('sepa_mandat')->where('partner_id', $neu)->exists());
        $this->assertSame('lastschrift', DB::table('beitragsvereinbarung_zustand as z')->join('beitragsvereinbarung as v', 'v.id', '=', 'z.beitragsvereinbarung_id')
            ->join('mitgliedschaft as m', 'm.id', '=', 'v.mitgliedschaft_id')->where('m.partner_id', $neu)->value('z.zahlweise'));

        // Kasse mit Schriftführung: mit Konto und Mandat, weiter zur Partneransicht
        $this->anmelden(Rolle::Kasse, Rolle::Schriftfuehrung);
        Livewire::test(Mitgliederliste::class)
            ->callAction(TestAction::make('neuesMitglied')->table(), [
                'vorname' => 'Kai', 'nachname' => 'Kontomitglied', 'mitgliedsart' => $this->mitgliedsart, 'beitragsart' => $this->art,
                'jahresbetrag' => '12,00', 'iban' => 'DE12500105170648489890', 'fassung' => 'Beitrittserklärung (Test)',
            ])
            ->assertHasNoActionErrors()
            ->assertRedirect(PartnerAnsicht::getUrl(['partner' => (int) DB::table('personenname')->where('nachname', 'Kontomitglied')->value('partner_id')]));
        $this->assertTrue(DB::table('sepa_mandat')->where('partner_id', (int) DB::table('personenname')->where('nachname', 'Kontomitglied')->value('partner_id'))->exists());
    }

    #[Test]
    public function erlaeuterungen_sind_nicht_per_tab_erreichbar(): void
    {
        $html = Icon::make(Erlaeuterung::SYMBOL)->tooltip('Hilfe')->toEmbeddedHtml();
        $this->assertStringContainsString('tabindex="-1"', $html);
        $this->assertNotNull(TextInput::make('ab')->erlaeuterung('Hilfe')->getHintIcon());
    }
}
