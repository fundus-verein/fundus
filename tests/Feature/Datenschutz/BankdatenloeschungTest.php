<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use App\Datenschutz\Anonymisierung;
use App\Datenschutz\Bankdatenloeschung;
use App\Datenschutz\Loeschliste;
use App\Filament\Seiten\Verwaltung\Loeschliste as Seite;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Support\Iban;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Bankverbindungen nach der Frist des SEPA-Mandats löschen (17.4, E-35). Daten erfunden. */
final class BankdatenloeschungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string IBAN_ANNA = 'DE89370400440532013000';

    private const string IBAN_OHNE_MANDAT = 'DE12500105170648489890';

    /** @var array{partner: int, bankverbindung: int, ohne_mandat: int} */
    private array $anna;

    private int $carl;

    private int $ben;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->travelTo('2026-06-15 10:00:00');
        $user = $this->mitZweitemFaktor($this->konto('Datenschutz'));
        $this->aktiveRolle($user, Rolle::Datenschutz);
        $this->actingAs($user);

        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Bankdatentest-Art', true, true);
        $v = app(Mitgliederverwaltung::class);
        $p = app(Partnerverwaltung::class);
        $konten = app(Bankverbindungen::class);
        $mandate = app(Mandate::class);

        // Anna: ausgetreten Ende 2020, Mandat nie genutzt und zum 1.12.2020 widerrufen: Frist bis 1.2.2022
        $anna = $p->personAnlegen('2010-01-01', ['vorname' => 'Anna', 'nachname' => 'Bankdatentest']);
        $m = $v->aufnehmen($anna, '2015-01-01', $art);
        $v->kuendigen($m, '2020-10-01', '2021-01-01', kommentar: 'Kündigung (Test)');
        $konto = $konten->anlegen($anna, '2015-01-01', 'Anna Bankdatentest', self::IBAN_ANNA);
        $mandate->widerrufen($mandate->erteilen($anna, $konto, '2015-01-01', 'Beitrittserklärung (Test)'), '2020-12-01', 'Austritt (Test)', kommentar: 'Rückwirkend nachgetragen (Test)');
        $ohne = $konten->anlegen($anna, '2019-01-01', 'Anna Bankdatentest', self::IBAN_OHNE_MANDAT);
        $this->anna = ['partner' => $anna, 'bankverbindung' => $konto, 'ohne_mandat' => $ohne];

        // Carl: ebenfalls ausgetreten, Mandat aber erst 2026 widerrufen: Frist bis 1.3.2027
        $this->carl = $p->personAnlegen('2010-01-01', ['vorname' => 'Carl', 'nachname' => 'Bankdatentest']);
        $m = $v->aufnehmen($this->carl, '2015-01-01', $art);
        $v->kuendigen($m, '2020-10-01', '2021-01-01', kommentar: 'Kündigung (Test)');
        $konto = $konten->anlegen($this->carl, '2015-01-01', 'Carl Bankdatentest', 'DE02120300000000202051');
        $mandate->widerrufen($mandate->erteilen($this->carl, $konto, '2015-01-01', 'Beitrittserklärung (Test)'), '2026-01-01', 'Nachgereicht (Test)', kommentar: 'Rückwirkend nachgetragen (Test)');

        // Ben: Mandat aktiv
        $this->ben = $p->personAnlegen('2010-01-01', ['vorname' => 'Ben', 'nachname' => 'Bankdatentest']);
        $v->aufnehmen($this->ben, '2015-01-01', $art);
        $mandate->erteilen($this->ben, $konten->anlegen($this->ben, '2015-01-01', 'Ben Bankdatentest', 'DE02100500000054540402'), '2015-01-01', 'Beitrittserklärung (Test)');
    }

    /**
     * Protokolleinträge mit Spuren dieser IBAN. Im Klartext steht sie dort nie (E-08), wohl aber ihr Suchwert;
     * den entfernt die Schwärzung mit dem übrigen Inhalt.
     */
    private function imProtokoll(string $iban): int
    {
        $treffer = fn (string $text): int => (int) DB::scalar(
            "select count(*) from aenderungsprotokoll where coalesce(alt::text, '') || coalesce(neu::text, '') || coalesce(kommentar, '') like ?",
            ['%'.$text.'%'],
        );
        $this->assertSame(0, $treffer($iban), 'IBAN im Klartext im Änderungsprotokoll');

        return $treffer(Iban::suchwert($iban));
    }

    #[Test]
    public function bankdaten_nach_frist_loeschen_und_mit_der_person_anonymisieren(): void
    {
        $dienst = app(Bankdatenloeschung::class);
        $faellig = $dienst->faellig('2026-06-15');
        $this->assertSame([$this->anna['bankverbindung']], array_map(fn (\stdClass $f): int => (int) $f->bankverbindung_id, $faellig));
        $this->assertSame('2022-02-01', $faellig[0]->faellig_ab);
        $this->assertSame('DE89 … 3000', $faellig[0]->iban);

        // Carl steht auf der Löschliste, ist aber gesperrt, solange die Frist seines Mandats läuft
        $carl = collect(app(Loeschliste::class)->am('2026-06-15'))->firstWhere('partner_id', $this->carl);
        $this->assertNotNull($carl);
        $this->assertContains('Bankverbindung mit SEPA-Mandat noch in Frist (bis 01.03.2027)', $carl->gruende);

        // Über die Löschliste: alle fälligen auf einmal; ohne Zweitfreigabe (freigabe.massenloeschung aus) gleich gelöscht
        $this->assertGreaterThan(0, $this->imProtokoll(self::IBAN_ANNA));
        app(Vereinsparameter::class)->festlegen('freigabe.massenloeschung', '2020-01-01', false, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        Livewire::test(Seite::class)
            ->callAction(TestAction::make('bankdatenLoeschen'))
            ->assertNotified('Gelöscht: 1 (Bankdaten nach Frist)');

        $zustand = DB::table('bankverbindung_zustand')->where('bankverbindung_id', $this->anna['bankverbindung'])->first();
        $this->assertNotNull($zustand);
        $this->assertSame([Bankdatenloeschung::IBAN, Bankdatenloeschung::KONTOINHABER, null], [Iban::entschluesseln($zustand->iban_verschluesselt), $zustand->kontoinhaber, $zustand->bic]);
        $this->assertSame(0, $this->imProtokoll(self::IBAN_ANNA));
        $this->assertNull(DB::selectOne('select * from protokoll_pruefen()')?->erste_abweichung);
        $this->assertSame('bankdaten', DB::table('protokoll_schwaerzung')->orderByDesc('id')->value('anlass'));
        $this->assertSame([], $dienst->faellig('2026-06-15'));

        // Das Mandat bleibt (Referenz, Status); Anna bleibt auf der Löschliste, die Bankverbindung ohne Mandat auch
        $this->assertSame(1, DB::table('sepa_mandat')->where('partner_id', $this->anna['partner'])->count());
        $this->assertNotNull(collect(app(Loeschliste::class)->am('2026-06-15'))->firstWhere('partner_id', $this->anna['partner']));
        $this->assertGreaterThan(0, $this->imProtokoll(self::IBAN_OHNE_MANDAT));

        // Anonymisieren löscht die Bankverbindung ohne Mandat mit
        app(Anonymisierung::class)->anonymisieren($this->anna['partner'], 'Aufbewahrungsfrist abgelaufen (Test)', '2026-06-15');
        $this->assertSame(Bankdatenloeschung::IBAN, Iban::entschluesseln(DB::table('bankverbindung_zustand')->where('bankverbindung_id', $this->anna['ohne_mandat'])->value('iban_verschluesselt')));
        $this->assertSame(0, $this->imProtokoll(self::IBAN_OHNE_MANDAT));
        $this->assertNull(DB::selectOne('select * from protokoll_pruefen()')?->erste_abweichung);

        // Ben (aktives Mandat) bleibt unberührt
        $this->assertSame('DE02100500000054540402', Iban::entschluesseln(DB::table('bankverbindung_zustand')->join('bankverbindung as b', 'b.id', '=', 'bankverbindung_zustand.bankverbindung_id')
            ->where('b.partner_id', $this->ben)->value('iban_verschluesselt')));
    }
}
