<?php

declare(strict_types=1);

namespace Tests\Feature\Auslagen;

use App\Auslagen\Auslagenantraege;
use App\Datenschutz\Bankdatenloeschung;
use App\Filament\Seiten\Kassenbuch\Auslagenliste;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sammelueberweisungen;
use App\Kassenbuch\Sphaere;
use App\Lastschrift\Bankverbindungen;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalzugang;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Auslagen zahlen an eine Bankverbindung des Partners aus, wie die Förder-Auszahlung (Fachkonzept 10.13, A9; 28.11.2026).
 * Ältere Anträge mit IBAN-Momentaufnahme laufen lesend weiter. Daten erfunden.
 */
final class AuslagenBankverbindungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string IBAN = 'DE89370400440532013000';

    private const string ANDERE = 'DE12500105170648489890';

    private Auslagenantraege $dienst;

    private int $mia;

    private User $portal;

    private User $kasse;

    private User $vorsitz;

    private int $kategorie;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('dokumente');
        $this->travelTo('2026-03-01 10:00');
        $this->dienst = app(Auslagenantraege::class);
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), true);
            app(Vereinsparameter::class)->festlegen('portal.auslagen', now()->toDateString(), true);
        });
        app(Geschaeftsjahre::class)->anlegen(2026);
        $this->kategorie = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Testmaterial', Richtung::Beides, Sphaere::Ideell);
        $this->mia = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Auslage'], email: 'mia@example.org');
        $this->portal = app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1');
        $this->kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($this->kasse, Rolle::Kasse);
        $this->vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz);
    }

    /** @param  array<string, mixed>  $angaben */
    private function imPortal(array $angaben): void
    {
        $this->actingAs($this->portal, 'portal');
        $this->post(route('portal.auslagen'), ['art' => 'erstattung', ...$angaben, 'position' => [
            ['datum' => '2026-02-10', 'zweck' => 'Porto', 'betrag' => '12,50', 'beleg' => UploadedFile::fake()->image('bon.jpg')],
        ]])->assertRedirect(route('portal.auslagen'))->assertSessionHasNoErrors();
    }

    #[Test]
    public function belege_haben_zusammen_eine_grenze(): void
    {
        $this->actingAs($this->portal, 'portal');
        $zeile = fn (): array => ['datum' => '2026-02-10', 'zweck' => 'Porto', 'betrag' => '12,50', 'beleg' => UploadedFile::fake()->create('bon.pdf', 9000, 'application/pdf')];
        $this->get(route('portal.auslagen'))->assertOk()->assertSee('zusammen höchstens 25 MB');
        $this->post(route('portal.auslagen'), ['art' => 'verzicht', 'position' => [$zeile(), $zeile(), $zeile()]])
            ->assertSessionHasErrors(['auslagen' => 'Die Belege sind zusammen größer als 25 MB. Bitte auf zwei Anträge aufteilen.']);
        $this->assertSame(0, DB::table('auslagenantrag')->count());
    }

    private function freigeben(int $id): void
    {
        $this->actingAs($this->kasse);
        $zuordnung = [];
        foreach ($this->dienst->positionen($id) as $p) {
            $zuordnung[(int) $p->id] = ['kategorie' => $this->kategorie, 'projekt' => null];
        }
        $this->dienst->pruefen($id, $zuordnung);
        $this->actingAs($this->vorsitz);
        $this->dienst->freigeben($id);
        $this->actingAs($this->kasse);
    }

    #[Test]
    public function portal_legt_die_bankverbindung_an_und_nutzt_sie_beim_naechsten_mal_wieder(): void
    {
        $this->imPortal(['iban' => 'DE89 3704 0044 0532 0130 00', 'kontoinhaber' => 'Mia Auslage-Muster']);
        $antrag = DB::table('auslagenantrag')->orderByDesc('id')->first();
        $this->assertNotNull($antrag?->bankverbindung_id);
        $this->assertNull($antrag->iban_verschluesselt, 'keine IBAN-Kopie am Antrag');
        $this->assertNull($antrag->kontoinhaber);
        $bv = app(Bankverbindungen::class)->am((int) $antrag->bankverbindung_id, '2026-03-01');
        $this->assertSame([$this->mia, self::IBAN, 'Mia Auslage-Muster'], [(int) DB::table('bankverbindung')->where('id', $antrag->bankverbindung_id)->value('partner_id'), $bv?->iban, $bv?->kontoinhaber]);

        // Gleiche IBAN noch einmal: dieselbe Bankverbindung
        $this->imPortal(['iban' => self::IBAN]);
        $this->assertSame(1, DB::table('bankverbindung')->where('partner_id', $this->mia)->count());

        // Das Formular bietet das Konto an; gewählt braucht es keine IBAN
        $this->get(route('portal.auslagen'))->assertOk()->assertSee(Iban::gekuerzt(self::IBAN))->assertSee('ein anderes Konto');
        $this->imPortal(['bankverbindung' => (string) $antrag->bankverbindung_id]);
        $this->assertSame([(int) $antrag->bankverbindung_id], DB::table('auslagenantrag')->distinct()->pluck('bankverbindung_id')->map(intval(...))->all());
    }

    #[Test]
    public function antrag_erfassen_bietet_die_bankverbindungen_der_person_an(): void
    {
        $bv = app(Bankverbindungen::class)->anlegen($this->mia, '2026-01-01', null, self::IBAN);
        $this->actingAs($this->kasse);
        Filament::setCurrentPanel('verwaltung');
        $zurueck = Repeater::fake();
        try {
            Livewire::test(Auslagenliste::class)
                ->mountAction(TestAction::make('erfassen')->table())
                ->fillForm(['partner' => $this->mia, 'art' => 'erstattung', 'bankverbindung' => $bv,
                    'positionen' => [['datum' => '2026-02-11', 'zweck' => 'Fahrt', 'kilometer' => 10]]])
                ->assertFormFieldIsHidden('iban')
                ->callMountedAction()->assertHasNoFormErrors()->assertNotified('Erfasst');
        } finally {
            $zurueck();
        }
        $this->assertSame($bv, (int) DB::table('auslagenantrag')->value('bankverbindung_id'));
        $this->assertSame(1, DB::table('bankverbindung')->where('partner_id', $this->mia)->count());
    }

    #[Test]
    public function fremde_bankverbindung_lehnt_der_dienst_ab(): void
    {
        $tom = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Tom', 'nachname' => 'Fremd']);
        $fremd = app(Bankverbindungen::class)->anlegen($tom, '2026-01-01', null, self::ANDERE);

        $this->expectException(\DomainException::class);
        $this->dienst->einreichen((int) $this->portal->id, $this->mia, 'erstattung',
            [['datum' => '2026-02-11', 'zweck' => 'Fahrt', 'kilometer' => 10]], null, null, bankverbindungId: $fremd);
    }

    #[Test]
    public function ueberweisungsdatei_liest_iban_und_inhaber_aus_der_bankverbindung(): void
    {
        $id = $this->dienst->einreichen((int) $this->portal->id, $this->mia, 'erstattung',
            [['datum' => '2026-02-11', 'zweck' => 'Fahrt zum Großmarkt', 'kilometer' => 25]], self::IBAN, null);
        $this->freigeben($id);

        $zeile = app(Sammelueberweisungen::class)->offene()['a'.$id];
        $this->assertSame([self::IBAN, 'Mia Auslage'], [$zeile['iban'], $zeile['name']], 'ohne abweichenden Inhaber der Name der Person');
        $this->assertSame(['iban' => self::IBAN, 'kontoinhaber' => null], $this->dienst->auszahlungskonto($id));
    }

    #[Test]
    public function aeltere_antraege_laufen_mit_ihrer_momentaufnahme_weiter(): void
    {
        // So stand ein Antrag vor der Umstellung in der Datenbank: IBAN und Inhaber am Antrag selbst
        $id = DB::transaction(function (): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Portal, 'Auslagen einreichen');
            $id = (int) DB::table('auslagenantrag')->insertGetId(['partner_id' => $this->mia, 'art' => 'erstattung', 'eingereicht_von' => $this->portal->id,
                'iban_verschluesselt' => Iban::verschluesseln(self::ANDERE), 'kontoinhaber' => 'Familie Auslage']);
            DB::table('auslagenantrag_position')->insert(['auslagenantrag_id' => $id, 'datum' => '2026-02-11', 'zweck' => 'Fahrt', 'kilometer' => 10, 'betrag' => '3.00']);

            return $id;
        });
        $this->freigeben($id);

        $zeile = app(Sammelueberweisungen::class)->offene()['a'.$id];
        $this->assertSame([self::ANDERE, 'Familie Auslage'], [$zeile['iban'], $zeile['name']]);
        $this->assertSame(['iban' => self::ANDERE, 'kontoinhaber' => 'Familie Auslage'], $this->dienst->auszahlungskonto($id));

        // Beides zugleich lässt die Datenbank nicht zu
        $bv = app(Bankverbindungen::class)->anlegen($this->mia, '2026-01-01', null, self::IBAN);
        $this->expectExceptionMessage('auslagenantrag_konto_einmal');
        DB::transaction(function () use ($id, $bv): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            DB::table('auslagenantrag')->where('id', $id)->update(['bankverbindung_id' => $bv]);
        });
    }

    #[Test]
    public function geloeschte_bankdaten_loeschen_auch_das_konto_des_antrags(): void
    {
        // Die IBAN liegt nur an der Bankverbindung: Überschreibt die Löschung (Anonymisierung, 17) sie, ist sie auch am Antrag weg
        $id = $this->dienst->einreichen((int) $this->portal->id, $this->mia, 'erstattung',
            [['datum' => '2026-02-11', 'zweck' => 'Fahrt', 'kilometer' => 10]], self::IBAN, null);
        $bv = (int) DB::table('auslagenantrag')->where('id', $id)->value('bankverbindung_id');

        $this->actingAs($this->kasse);
        DB::transaction(function () use ($bv): void {
            Kontext::vorgang(Aenderungsart::Anonymisierung, Quelle::Verwaltung, 'Person anonymisieren', kommentar: 'Test');
            app(Bankdatenloeschung::class)->ueberschreiben($bv, (int) $this->kasse->id, 'Aufbewahrungsfrist abgelaufen (Test)');
        });

        $this->assertSame(['iban' => Bankdatenloeschung::IBAN, 'kontoinhaber' => Bankdatenloeschung::KONTOINHABER], $this->dienst->auszahlungskonto($id));
        $this->assertNull(DB::table('auslagenantrag')->where('id', $id)->value('iban_verschluesselt'));
    }
}
