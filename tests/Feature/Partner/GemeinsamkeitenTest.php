<?php

declare(strict_types=1);

namespace Tests\Feature\Partner;

use App\Filament\Seiten\Mitglieder\GleicheEmailliste;
use App\Filament\Seiten\Mitglieder\GleicheIbanliste;
use App\Lastschrift\Bankverbindungen;
use App\Partner\Gemeinsamkeiten;
use App\Partner\Partnerverwaltung;
use App\Partner\Zusammenfuehrung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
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

/** Stammdatenpflege: gleiche E-Mail-Adresse und gleiche IBAN mit „So lassen“ (Fachkonzept 6.4, 30.11.2026). Daten erfunden. */
final class GemeinsamkeitenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string KONTO = 'DE89 3704 0044 0532 0130 00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        Filament::setCurrentPanel('verwaltung');
        $konto = $this->mitZweitemFaktor($this->konto('Pflege'));
        $this->aktiveRolle($konto, Rolle::Mitgliederverwaltung, '2020-01-01');
        $this->aktiveRolle($konto, Rolle::Kasse, '2020-01-01');
        $this->actingAs($konto);
    }

    private function person(string $vorname, ?string $email, ?string $iban = null): int
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => $vorname, 'nachname' => 'Familie'], null, null, $email);
        if ($iban !== null) {
            app(Bankverbindungen::class)->anlegen($id, '2020-01-01', null, $iban);
        }

        return $id;
    }

    #[Test]
    public function gruppen_so_lassen_und_wieder_zeigen(): void
    {
        $mutter = $this->person('Anna', 'familie@example.org', self::KONTO);
        $vater = $this->person('Bernd', 'Familie@Example.org ', self::KONTO);
        $this->person('Clara', 'clara@example.org');
        $dienst = app(Gemeinsamkeiten::class);

        $email = $dienst->gruppen('email', '2026-05-04');
        $this->assertCount(1, $email);
        $this->assertSame('familie@example.org', $email[0]['wert']);
        $this->assertSame([$mutter, $vater], array_column($email[0]['partner'], 'id'));
        $iban = $dienst->gruppen('iban', '2026-05-04');
        $this->assertSame('DE89 … 3000', $iban[0]['wert'], 'IBAN nur gekürzt');

        // So lassen: ausgeblendet, gespeichert ist nur der Suchwert, nicht die Adresse
        $id = $dienst->soLassen('email', $email[0]['suchwert'], [$mutter, $vater], (int) auth()->id());
        $this->assertCount(0, $dienst->gruppen('email', '2026-05-04'));
        $this->assertStringNotContainsString('familie', (string) json_encode(DB::table('gemeinsamkeit')->where('id', $id)->first()));
        $this->assertSame([$mutter, $vater], DB::table('gemeinsamkeit_partner')->where('gemeinsamkeit_id', $id)->orderBy('partner_id')->pluck('partner_id')->map(intval(...))->all());
        // Kommt jemand dazu, erscheint die Gruppe wieder
        $kind = $this->person('Dora', 'familie@example.org');
        $this->assertCount(3, $dienst->gruppen('email', '2026-05-04')[0]['partner']);

        $dienst->wiederZeigen($id, (int) auth()->id());
        $this->assertNotNull(DB::table('gemeinsamkeit')->where('id', $id)->value('aufgehoben_am'));
        $this->expectException(QueryException::class);
        DB::table('gemeinsamkeit')->where('id', $id)->delete();
        unset($kind);
    }

    #[Test]
    public function die_datenbank_haelt_die_partner_einer_gruppe_fest(): void
    {
        $a = $this->person('Eva', null);
        $b = $this->person('Udo', null);
        $c = $this->person('Ina', null);
        Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
        $alt = (int) DB::table('gemeinsamkeit')->insertGetId(['art' => 'email', 'suchwert' => str_repeat('c', 64), 'entschieden_von' => auth()->id(), 'entschieden_am' => '2026-01-01 10:00']);
        // Partner nur in der Transaktion, die die Gruppe anlegt (Durchsicht Datenmodell 2.12.2026, statt Array)
        try {
            DB::transaction(fn () => DB::table('gemeinsamkeit_partner')->insert(['gemeinsamkeit_id' => $alt, 'partner_id' => $c]));
            $this->fail('Später angefügt');
        } catch (QueryException $e) {
            $this->assertStringContainsString('stehen mit ihr fest', $e->getMessage());
        }
        // Mindestens zwei Partner, geprüft am Ende der Transaktion (hier vorgezogen)
        $id = (int) DB::table('gemeinsamkeit')->insertGetId(['art' => 'email', 'suchwert' => str_repeat('d', 64), 'entschieden_von' => auth()->id()]);
        DB::table('gemeinsamkeit_partner')->insert(['gemeinsamkeit_id' => $id, 'partner_id' => $a]);
        $this->expectExceptionMessage('mindestens zwei Partner');
        DB::statement('SET CONSTRAINTS gemeinsamkeit_mindestens_zwei IMMEDIATE');
        unset($b);
    }

    #[Test]
    public function zusammengefuehrte_zaehlen_nicht(): void
    {
        $a = $this->person('Eva', 'eva@example.org');
        $b = $this->person('Eva', 'eva@example.org');
        app(Zusammenfuehrung::class)->zusammenfuehren($b, $a, 'doppelt');
        $this->assertSame([], app(Gemeinsamkeiten::class)->gruppen('email', '2026-05-04'));
    }

    #[Test]
    public function die_listen_zeigen_gruppen_und_merken_so_lassen(): void
    {
        $this->person('Anna', 'familie@example.org', self::KONTO);
        $this->person('Bernd', 'familie@example.org', self::KONTO);

        $seite = Livewire::test(GleicheEmailliste::class)->assertOk()->assertSee('familie@example.org')->assertSee('Anna Familie')
            ->assertSee('Gleiche IBAN');
        $suchwert = app(Gemeinsamkeiten::class)->gruppen('email', '2026-05-04')[0]['suchwert'];
        $seite->selectTableRecords([$suchwert])->callAction(TestAction::make('alleSoLassen')->table()->bulk())->assertNotified('1 Gruppe gemerkt')->assertDontSee('Anna Familie');
        $seite->set('tableFilters.zeigen.value', 'alle')->assertSee('Anna Familie')->assertSee('Wieder zeigen');

        Livewire::test(GleicheIbanliste::class)->assertOk()->assertSee('DE89 … 3000')->assertSee('Zusammenführen');
    }

    #[Test]
    public function der_regler_fasst_aehnliche_email_adressen_zusammen(): void
    {
        // 2.12.2026: auch in den anderen Pflegeansichten soll der Regler die Schärfe ändern
        $anna = $this->person('Anna', 'familie.muster@example.org');
        $bernd = $this->person('Bernd', 'familie.mustr@example.org');
        $this->person('Clara', 'familie.muster@example.com');
        $dienst = app(Gemeinsamkeiten::class);

        $this->assertSame([], $dienst->gruppen('email', '2026-05-04'), '100 % = nur gleiche Adressen');
        $gruppen = $dienst->gruppen('email', '2026-05-04', schaerfe: 90);
        $this->assertCount(1, $gruppen, 'andere Domain gehört nie dazu');
        $this->assertSame([$anna, $bernd], array_column($gruppen[0]['partner'], 'id'));
        $this->assertSame('familie.muster@example.org, familie.mustr@example.org', $gruppen[0]['wert']);

        // „So lassen“ gilt für die Gruppe auch beim nächsten Öffnen mit demselben Regler
        $dienst->soLassen('email', $gruppen[0]['suchwert'], [$anna, $bernd], (int) auth()->id());
        $this->assertSame([], $dienst->gruppen('email', '2026-05-04', schaerfe: 90));

        Livewire::test(GleicheEmailliste::class)->assertSee('Vergleichsschärfe')->set('schaerfe', 90)->set('tableFilters.zeigen.value', 'alle')
            ->assertSee('familie.mustr@example.org');
        Livewire::test(GleicheIbanliste::class)->assertSee('Vergleich immer exakt')->assertDontSee('Vergleichsschärfe');
    }

    #[Test]
    public function iban_nur_mit_recht_bankdaten_sehen(): void
    {
        $konto = $this->mitZweitemFaktor($this->konto('Nur Mitglieder'));
        $this->aktiveRolle($konto, Rolle::Mitgliederverwaltung, '2020-01-01');
        $this->actingAs($konto);
        $this->assertTrue(GleicheEmailliste::canAccess());
        $this->assertFalse(GleicheIbanliste::canAccess());
    }
}
