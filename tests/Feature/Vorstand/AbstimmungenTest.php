<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Verwaltung\Benutzer;
use App\Filament\Seiten\Vorstand\Abstimmungsliste;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Abstimmungen;
use App\Vorstand\Aemter;
use App\Vorstand\Besetzungen;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Benutzerkonten;
use App\Zugang\Rolle;
use App\Zugang\RollenvergabeNichtMoeglich;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Abstimmungen in Gremien: Stimmberechtigte, eigene Stimme, Befangenheit, Mehrheit, Beschluss (Fachkonzept 12.3) */
final class AbstimmungenTest extends TestCase
{
    use DatabaseTransactions;
    use MitMitgliedern;
    use MitRollen;

    private Abstimmungen $abstimmungen;

    private int $vorstand;

    private User $leitung;

    private User $admin;

    /** @var array<string, User> Vorname => Konto der Person im Vorstand */
    private array $konten = [];

    /** @var array<string, int> Vorname => Partner */
    private array $partner = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $this->abstimmungen = app(Abstimmungen::class);
        $this->vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        $beisitz = app(Aemter::class)->anlegen($this->vorstand, '2020-01-01', 'Beisitz', false, true, false);
        $kasse = app(Aemter::class)->anlegen($this->vorstand, '2020-01-01', 'Kasse', true, true, true);
        $ohneStimme = app(Aemter::class)->anlegen($this->vorstand, '2020-01-01', 'Ehrenvorsitz', false, false, true);

        $this->leitung = $this->mitZweitemFaktor($this->konto('Leitung'));
        $this->aktiveRolle($this->leitung, Rolle::Schriftfuehrung, '2020-01-01');
        // Administration auf eigenem Konto (E-40): ordnet die Konten den Personen zu
        $this->admin = $this->mitZweitemFaktor($this->konto('Administration'));
        $this->aktiveRolle($this->admin, Rolle::Administrator, '2020-01-01');
        $this->actingAs($this->leitung);

        foreach (['Anna', 'Ben', 'Cem', 'Dora'] as $i => $vorname) {
            $partner = $this->mitgliedAnlegen($vorname, 'Test');
            app(Besetzungen::class)->besetzen($i === 0 ? $kasse : $beisitz, $partner, '2024-01-01');
            $this->partner[$vorname] = $partner;
            $this->konten[$vorname] = $this->konto($vorname);
            app(Benutzerkonten::class)->partnerZuordnen($this->admin->id, $this->konten[$vorname]->id, $partner, '2024-01-01');
        }
        // Anna hat zwei Ämter, eines ohne Stimmrecht: Sie zählt einmal
        app(Besetzungen::class)->besetzen($ohneStimme, $this->partner['Anna'], '2024-01-01');
    }

    private function eroeffnen(string $verfahren = 'sitzung', ?string $mehrheit = null): int
    {
        $this->actingAs($this->leitung);

        return $this->abstimmungen->eroeffnen($this->vorstand, $verfahren, 'Neues Vereinszelt', 'Der Vorstand beschließt den Kauf eines Zelts.',
            '2026-05-04', mehrheit: $mehrheit);
    }

    private function stimmen(int $id, string $vorname, string $stimme): void
    {
        $this->actingAs($this->konten[$vorname]);
        $this->abstimmungen->stimmeAbgeben($id, $stimme);
    }

    #[Test]
    public function stimmberechtigt_ist_die_besetzung_bei_eroeffnung_je_person_einmal(): void
    {
        $id = $this->eroeffnen();

        $this->assertSame(4, DB::table('abstimmung_stimmberechtigt')->where('abstimmung_id', $id)->count());
        $this->assertSame('2026-05-04', $this->abstimmungen->abstimmung($id)->frist, 'Sitzung: Frist am selben Tag');
        $this->assertSame('abgegeben', $this->abstimmungen->abstimmung($id)->mehrheit);

        $umlauf = $this->eroeffnen('umlauf');
        $this->assertSame('2026-05-11', $this->abstimmungen->abstimmung($umlauf)->frist, 'Umlauf: Vorgabe 7 Tage');
    }

    #[Test]
    public function jede_person_stimmt_selbst_und_kann_aendern(): void
    {
        $id = $this->eroeffnen();
        $this->stimmen($id, 'Anna', 'nein');
        $this->stimmen($id, 'Anna', 'ja');
        $this->stimmen($id, 'Ben', 'ja');
        $this->stimmen($id, 'Cem', 'enthaltung');

        $stand = $this->abstimmungen->stand($id);
        $this->assertSame([2, 0, 1], [$stand['ja'], $stand['nein'], $stand['enthaltung']], 'es zählt die letzte Stimme');
        $this->assertSame(['Dora Test'], $stand['offen']);
        $this->assertTrue($stand['angenommen']);
        $this->assertSame(2, DB::table('abstimmung_stimme')->where('partner_id', $this->partner['Anna'])->count(), 'Verlauf bleibt');

        // Fremde Stimme lehnt die Datenbank ab
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('stimmberechtigte Person selbst');
        Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
        DB::insert("insert into abstimmung_stimme (abstimmung_id, partner_id, stimme, abgegeben_von) values (?, ?, 'ja', ?)",
            [$id, $this->partner['Dora'], $this->konten['Ben']->id]);
    }

    #[Test]
    public function ohne_zuordnung_oder_nach_der_frist_keine_stimme(): void
    {
        $id = $this->eroeffnen();
        $this->actingAs($this->konto('Fremd'));
        try {
            $this->abstimmungen->stimmeAbgeben($id, 'ja');
            $this->fail('ohne Zuordnung');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('keiner Person zugeordnet', $e->getMessage());
        }

        $this->travelTo('2026-05-05');
        $this->expectExceptionMessage('Frist');
        $this->stimmen($id, 'Ben', 'ja');
    }

    #[Test]
    public function befangene_stimmen_nicht_und_zaehlen_nicht(): void
    {
        $id = $this->eroeffnen();
        $this->stimmen($id, 'Ben', 'ja');
        $this->actingAs($this->konten['Ben']);
        $this->abstimmungen->befangenheit($id, $this->partner['Ben'], 'freiwillig', 'Mein Bruder verkauft das Zelt.');
        $this->actingAs($this->leitung);
        $this->abstimmungen->befangenheit($id, $this->partner['Cem'], 'ausschluss', 'Rechtsgeschäft mit Cem (§ 34 BGB).');

        $stand = $this->abstimmungen->stand($id);
        $this->assertSame(0, $stand['ja'], 'Bens frühere Stimme zählt nicht mehr');
        $this->assertSame('0 Ja, 0 Nein, 0 Enthaltung, 1 befangen, 1 ausgeschlossen', $stand['text']);

        try {
            $this->stimmen($id, 'Ben', 'ja');
            $this->fail('Befangene stimmen nicht');
        } catch (QueryException $e) {
            $this->assertStringContainsString('befangen', $e->getMessage());
        }

        // Fremde Befangenheit nur mit Leitungsrecht
        $this->actingAs($this->konten['Dora']);
        $this->expectExceptionMessage('Gremien und Ämter pflegen');
        $this->abstimmungen->befangenheit($id, $this->partner['Anna'], 'freiwillig', 'Test');
    }

    #[Test]
    public function beschlussfaehigkeit_und_mehrheitsregeln(): void
    {
        // 1 von 4 nimmt teil: nicht beschlussfähig (Vorgabe 50 %)
        $id = $this->eroeffnen();
        $this->stimmen($id, 'Anna', 'ja');
        $stand = $this->abstimmungen->stand($id);
        $this->assertFalse($stand['beschlussfaehig']);
        $this->assertFalse($stand['angenommen']);

        // Zwei Drittel: 2 Ja, 1 Nein reicht, 1 Ja, 1 Nein nicht
        $zweiDrittel = $this->eroeffnen(mehrheit: 'zwei_drittel');
        $this->stimmen($zweiDrittel, 'Anna', 'ja');
        $this->stimmen($zweiDrittel, 'Ben', 'nein');
        $this->assertFalse($this->abstimmungen->stand($zweiDrittel)['angenommen']);
        $this->stimmen($zweiDrittel, 'Cem', 'ja');
        $this->assertTrue($this->abstimmungen->stand($zweiDrittel)['angenommen']);

        // Mehrheit der Stimmberechtigten: 2 Ja von 4 reicht nicht, auch wenn niemand Nein sagt
        $mitglieder = $this->eroeffnen(mehrheit: 'mitglieder');
        $this->stimmen($mitglieder, 'Anna', 'ja');
        $this->stimmen($mitglieder, 'Ben', 'ja');
        $this->stimmen($mitglieder, 'Cem', 'enthaltung');
        $this->assertFalse($this->abstimmungen->stand($mitglieder)['angenommen']);
    }

    #[Test]
    public function regeln_des_gremiums_vor_dem_vereinsparameter(): void
    {
        // Geschäftsordnung: im Vorstand ab Juni zwei Drittel, beschlussfähig ab 75 %
        app(Gremien::class)->fortschreiben($this->vorstand, '2026-06-01', ['mehrheit' => 'zwei_drittel', 'beschlussfaehigkeit_prozent' => 75],
            kommentar: 'Geschäftsordnung (Test)');

        $vorher = $this->eroeffnen();
        $this->assertSame('abgegeben', $this->abstimmungen->abstimmung($vorher)->mehrheit, 'vor Juni: Vereinsparameter');

        $this->actingAs($this->leitung);
        $id = $this->abstimmungen->eroeffnen($this->vorstand, 'sitzung', 'Satzungsänderung vorbereiten', 'Der Vorstand beschließt …', '2026-06-02', frist: '2026-06-02');
        $abstimmung = $this->abstimmungen->abstimmung($id);
        $this->assertSame('zwei_drittel', $abstimmung->mehrheit);
        $this->assertSame(75, (int) $abstimmung->quorum_prozent);
        $this->assertSame(['mehrheit' => null, 'beschlussfaehigkeit_prozent' => null], app(Gremien::class)->abstimmungsregeln($this->vorstand, '2026-05-04'));
    }

    #[Test]
    public function umlauf_braucht_alle_ausser_ausgeschlossene(): void
    {
        $id = $this->eroeffnen('umlauf');
        foreach (['Anna', 'Ben', 'Cem'] as $vorname) {
            $this->stimmen($id, $vorname, 'ja');
        }
        $this->assertFalse($this->abstimmungen->stand($id)['angenommen'], 'Dora fehlt');

        $this->actingAs($this->leitung);
        $this->abstimmungen->befangenheit($id, $this->partner['Dora'], 'ausschluss', 'Dora ist Vertragspartnerin.');
        $this->assertTrue($this->abstimmungen->stand($id)['angenommen']);

        // Erlaubt die Satzung Mehrheiten im Umlauf, gilt die Regel der Sitzung
        app(Vereinsparameter::class)->festlegen('abstimmung.umlauf_alle_zustimmen', '2026-05-01', false, grundlage: 'Satzung § 9', kommentar: 'Test', heute: '2026-05-04');
        $mehrheit = $this->eroeffnen('umlauf');
        $this->stimmen($mehrheit, 'Anna', 'ja');
        $this->stimmen($mehrheit, 'Ben', 'ja');
        $this->stimmen($mehrheit, 'Cem', 'nein');
        $this->assertTrue($this->abstimmungen->stand($mehrheit)['angenommen']);
    }

    #[Test]
    public function mehrheit_alle_mitglieder_zaehlt_fehlende_stimme_und_enthaltung_als_nein(): void
    {
        // Beispielverein: Umlauf im Vorstand nur bei Zustimmung aller Mitglieder (Satzung § 10, Fachkonzept 12.3)
        $id = $this->eroeffnen('sitzung', 'alle');
        foreach (['Anna', 'Ben', 'Cem'] as $vorname) {
            $this->stimmen($id, $vorname, 'ja');
        }
        $this->assertFalse($this->abstimmungen->stand($id)['angenommen'], 'Dora hat nicht abgestimmt: zählt wie Nein');

        $this->stimmen($id, 'Dora', 'enthaltung');
        $this->assertFalse($this->abstimmungen->stand($id)['angenommen'], 'Enthaltung ist keine Zustimmung');

        $this->stimmen($id, 'Dora', 'ja');
        $this->assertTrue($this->abstimmungen->stand($id)['angenommen']);

        // Wer nach § 34 BGB ausgeschlossen ist, zählt nicht mit (wie beim Umlauf mit Zustimmung aller)
        $zweite = $this->eroeffnen('sitzung', 'alle');
        foreach (['Anna', 'Ben', 'Cem'] as $vorname) {
            $this->stimmen($zweite, $vorname, 'ja');
        }
        $this->actingAs($this->leitung);
        $this->abstimmungen->befangenheit($zweite, $this->partner['Dora'], 'ausschluss', 'Dora ist Vertragspartnerin.');
        $this->assertTrue($this->abstimmungen->stand($zweite)['angenommen']);
    }

    #[Test]
    public function mehrheit_alle_ist_als_vereinsparameter_waehlbar(): void
    {
        app(Vereinsparameter::class)->festlegen('abstimmung.mehrheit', '2026-05-01', 'alle Mitglieder', grundlage: 'Satzung § 10', kommentar: 'Test', heute: '2026-05-04');
        $id = $this->eroeffnen();
        $this->assertSame('alle', $this->abstimmungen->abstimmung($id)->mehrheit);
    }

    #[Test]
    public function schliessen_legt_beschluss_an_und_sperrt(): void
    {
        $id = $this->eroeffnen();
        foreach (['Anna', 'Ben', 'Cem'] as $vorname) {
            $this->stimmen($id, $vorname, 'ja');
        }
        $this->stimmen($id, 'Dora', 'nein');

        $this->actingAs($this->leitung);
        $beschluss = $this->abstimmungen->schliessen($id, '2026-05-04');
        $this->assertNotNull($beschluss);
        $zeile = DB::table('beschluss')->where('id', $beschluss)->first();
        $this->assertNotNull($zeile);
        $this->assertSame('V-2026-001', $zeile->nummer);
        $this->assertSame('3 Ja, 1 Nein, 0 Enthaltung', $zeile->ergebnis);
        $this->assertTrue((bool) DB::table('abstimmung')->where('id', $id)->value('angenommen'));

        try {
            $this->stimmen($id, 'Dora', 'ja');
            $this->fail('nach dem Schluss keine Stimme');
        } catch (QueryException $e) {
            $this->assertStringContainsString('geschlossen', $e->getMessage());
        }

        // Abgelehnt: kein Beschluss
        $abgelehnt = $this->eroeffnen();
        $this->stimmen($abgelehnt, 'Anna', 'nein');
        $this->stimmen($abgelehnt, 'Ben', 'nein');
        $this->actingAs($this->leitung);
        $this->assertNull($this->abstimmungen->schliessen($abgelehnt, '2026-05-04'));
    }

    #[Test]
    public function ein_umlauf_schliesst_vor_fristende_nur_mit_begruendung(): void
    {
        $id = $this->eroeffnen('umlauf');
        try {
            $this->abstimmungen->schliessen($id, '2026-05-04');
            $this->fail('Vor Fristende ohne Begründung geschlossen');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Die Frist läuft noch bis 11.05.2026', $e->getMessage());
        }
        // Am letzten Tag darf noch abgestimmt werden, danach schließt der Umlauf ohne Begründung
        $this->travelTo('2026-05-11 20:00');
        $this->assertTrue(Abstimmungen::fristLaeuft($this->abstimmungen->abstimmung($id)));
        $this->travelTo('2026-05-12 08:00');
        $this->assertNull($this->abstimmungen->schliessen($id, '2026-05-12'));
    }

    #[Test]
    public function konto_und_partner_je_tag_eindeutig(): void
    {
        // Ein zweites gewöhnliches Konto für dieselbe Person lehnt schon der Dienst ab …
        try {
            app(Benutzerkonten::class)->partnerZuordnen($this->admin->id, $this->konto('Zweitkonto')->id, $this->partner['Anna'], '2025-01-01');
            $this->fail('Zweites Konto für dieselbe Person angenommen');
        } catch (RollenvergabeNichtMoeglich $e) {
            $this->assertStringContainsString('Zweitkonto nur für die Administration', $e->getMessage());
        }
        // … und die Datenbank auch, wenn jemand am Dienst vorbei schreibt
        $zweites = $this->konto('Zweitkonto 2')->id;
        Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
        $this->expectExceptionMessage('benutzer_partner_ein_konto_je_partner');
        DB::insert('insert into benutzer_partner (user_id, partner_id, gueltig) values (?, ?, daterange(?::date, null))',
            [$zweites, $this->partner['Anna'], '2025-01-01']);
    }

    #[Test]
    public function oberflaeche_eroeffnen_abstimmen_schliessen(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->actingAs($this->leitung);
        Livewire::test(Abstimmungsliste::class)
            ->callAction(TestAction::make('eroeffnen')->table(), data: [
                'gremium_id' => $this->vorstand, 'verfahren' => 'umlauf', 'titel' => 'Sommerfest-Budget',
                'wortlaut' => 'Für das Sommerfest stehen 500 € bereit.', 'eroeffnet_am' => '2026-05-04',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Sommerfest-Budget')
            ->assertSee('Eröffnet von '.$this->leitung->name);
        $id = (int) DB::table('abstimmung')->value('id');

        $anna = $this->mitZweitemFaktor($this->konten['Anna']);
        $this->aktiveRolle($anna, Rolle::Vorstand, '2020-01-01');
        $this->actingAs($anna);
        $this->assertSame(1, collect(Arbeitslisten::fuer($anna->id))->firstWhere('titel', 'Abstimmungen offen')['anzahl'] ?? null);
        Livewire::test(Abstimmungsliste::class)
            ->assertActionVisible(TestAction::make('abstimmen')->table($id))
            ->callAction(TestAction::make('abstimmen')->table($id), data: ['stimme' => 'ja'])
            ->assertHasNoActionErrors()
            ->assertActionDisabled(TestAction::make('schliessen')->table($id));
        $this->assertSame('ja', $this->abstimmungen->eigeneStimme($id));
        $this->assertNull(collect(Arbeitslisten::fuer($anna->id))->firstWhere('titel', 'Abstimmungen offen'));

        $this->actingAs($this->leitung);
        Livewire::test(Abstimmungsliste::class)
            ->assertActionHidden(TestAction::make('abstimmen')->table($id))
            // Frist läuft noch: nur mit Begründung (Audit 22.12.2026, N7)
            ->mountAction(TestAction::make('schliessen')->table($id))
            ->assertMountedActionModalSee(['Die Frist läuft noch bis 11.05.2026, 3 Stimmen fehlen.', 'Endgültig schließen'])
            ->fillForm(['am' => '2026-05-04'])->callMountedAction()->assertHasActionErrors(['grund' => 'required'])
            ->fillForm(['grund' => 'Angebot läuft heute ab (Test)'])->callMountedAction()
            ->assertHasNoActionErrors()->assertNotified('Abstimmung geschlossen');
        $this->assertSame('Angebot läuft heute ab (Test)', DB::table('aenderungsprotokoll')->where('tabelle', 'abstimmung')->where('datensatz', (string) $id)->where('aktion', 'UPDATE')->value('kommentar'));
        $this->assertFalse((bool) DB::table('abstimmung')->where('id', $id)->value('angenommen'), 'im Umlauf fehlen drei Stimmen');
    }

    #[Test]
    public function benutzerverwaltung_ordnet_konto_einer_person_zu(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->actingAs($this->admin);
        $neu = $this->konto('Neues Konto');
        $person = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Emil', 'nachname' => 'Test']);

        Livewire::test(Benutzer::class)
            ->callAction(TestAction::make('personZuordnen')->table($neu), data: ['partner_id' => $person, 'ab' => '2026-05-04'])
            ->assertHasNoActionErrors()
            ->assertSee('Emil Test');
        $this->assertSame($person, app(Benutzerkonten::class)->partnerVon($neu->id, '2026-05-04'));
    }
}
