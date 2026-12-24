<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Betrieb\Betriebshinweise;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Filament\Seiten\Start;
use App\Kassenbuch\Bankabruf;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Bankabruf (Fachkonzept 10.7, 8.12.2026): Fundus und der Bank-Container tauschen nur Dateien aus. Hier spielt der
 * Test den Container: Er berührt bank.lebt, schreibt status.json und legt camt-Dateien in eingang/.
 */
final class BankabrufTest extends TestCase
{
    use DatabaseTransactions;
    use ErfundeneKontoauszuege;
    use MitRollen;

    private string $ordner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 12:00:00');
        Storage::fake('dokumente');
        $this->ordner = sys_get_temp_dir().'/bankabruf-test-'.bin2hex(random_bytes(4));
        config(['fundus.bankabruf_ordner' => $this->ordner]);
        app(Geschaeftsjahre::class)->anlegen(2027);
        app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro', iban: 'DE02 1203 0000 0000 2020 51');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->ordner);
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Der Container meldet sich (Herzschlag), optional mit Status und Dateien
     *
     * @param  array<string, mixed>|null  $status
     * @param  array<string, string>  $dateien  Name => Inhalt in eingang/
     */
    private function container(?array $status = null, array $dateien = [], int $vorSekunden = 0): void
    {
        File::ensureDirectoryExists($this->ordner.'/eingang');
        touch($this->ordner.'/bank.lebt', now()->getTimestamp() - $vorSekunden);
        if ($status !== null) {
            file_put_contents($this->ordner.'/status.json', json_encode($status));
        }
        foreach ($dateien as $name => $inhalt) {
            file_put_contents($this->ordner.'/eingang/'.$name, $inhalt);
        }
    }

    /** @return list<array{tag: string, betrag: string, name?: string, zweck?: string, ref?: string}> */
    private static function posten(): array
    {
        return [
            ['tag' => '2027-02-01', 'betrag' => '10.22', 'name' => 'Erika Beispiel', 'zweck' => 'Beitrag', 'ref' => 'BANK-0001'],
            ['tag' => '2027-02-02', 'betrag' => '-4.90', 'name' => 'Testbank', 'zweck' => 'Entgelt', 'ref' => 'BANK-0002'],
        ];
    }

    #[Test]
    public function ohne_container_passiert_nichts(): void
    {
        $bankabruf = app(Bankabruf::class);

        $this->assertFalse($bankabruf->eingerichtet());
        $this->assertNull($bankabruf->zeitplan());
        $this->assertNull($bankabruf->stoerung());
        $lauf = $this->artisan('fundus:bankabruf');
        $this->assertInstanceOf(PendingCommand::class, $lauf);
        $lauf->expectsOutputToContain('Kein Bank-Container')->assertSuccessful();
        $this->assertDirectoryDoesNotExist($this->ordner);
    }

    #[Test]
    public function abholen_liest_ein_loescht_und_legt_kaputte_dateien_beiseite(): void
    {
        $this->container(['zustand' => 'fertig'], [
            '20261208-060000-051-01.xml' => self::camt053(self::posten(), version: 8, bericht: true),
            '20261208-060000-051-02.xml' => self::camt053(self::posten(), version: 8, bericht: true),   // derselbe Tag noch einmal
            '20261208-060000-999-01.xml' => self::camt053(self::posten(), iban: 'DE89370400440532013000', bericht: true),   // Konto fehlt in Fundus
        ]);

        $ergebnis = app(Bankabruf::class)->abholen();

        $this->assertSame(3, $ergebnis['dateien']);
        $this->assertSame(2, $ergebnis['neu']);
        $this->assertSame(2, $ergebnis['doppelt']);
        $this->assertCount(1, $ergebnis['fehler']);
        $this->assertSame([], glob($this->ordner.'/eingang/*.xml'));
        $this->assertFileExists($this->ordner.'/fehler/20261208-060000-999-01.xml');
        // Abgelegt wie ein hochgeladener Auszug, aber als vom System gekommen
        $this->assertSame('System', DB::table('dokument')->where('id', DB::table('kontoauszug')->value('dokument_id'))->value('eingangsweg'));
        $this->assertSame(2, app(Bankabruf::class)->letztesAbholen()['ergebnis']['neu'] ?? null);
    }

    #[Test]
    public function zeitplan_fordert_zu_den_uhrzeiten_einmal_an(): void
    {
        $this->assertSame([[6, 30], [18, 5]], Bankabruf::uhrzeiten('06:30, 18.05; 25:00 quatsch'));
        $this->container(['zustand' => 'bereit']);
        $bankabruf = app(Bankabruf::class);

        // Vorgabe „06:30, 18:30“: um 12:00 ist 06:30 fällig
        $this->assertSame('2026-12-08 06:30', $bankabruf->faelligSeit()?->format('Y-m-d H:i'));
        $bankabruf->zeitplan();
        $this->assertTrue($bankabruf->angefordert());
        $anforderung = json_decode((string) file_get_contents($this->ordner.'/anforderung.json'), true);
        $this->assertSame(14, $anforderung['tage']);
        // Nur die IBANs der Geldkonten in Fundus gehen an den Container (8.12.2026: zweites, fremdes Girokonto im Zugang)
        $this->assertSame(['DE02120300000000202051'], $anforderung['ibans']);
        $this->assertNotContains(self::MITGLIED_IBAN, $anforderung['ibans']);
        $this->assertNull($bankabruf->faelligSeit());

        // Der Container nimmt die Anforderung weg; bis 18:30 fordert der Zeitplan nichts mehr an
        unlink($this->ordner.'/anforderung.json');
        Carbon::setTestNow('2026-12-08 18:29:00');
        $bankabruf->zeitplan();
        $this->assertFalse($bankabruf->angefordert());
        Carbon::setTestNow('2026-12-08 18:31:00');
        $this->container(['zustand' => 'fertig']);
        $bankabruf->zeitplan();
        $this->assertTrue($bankabruf->angefordert());

        // Leere Uhrzeiten: nur noch über den Knopf
        unlink($this->ordner.'/anforderung.json');
        app(Vereinsparameter::class)->festlegen('kassenbuch.bankabruf_uhrzeiten', '2026-12-08', '', kommentar: 'Test', heute: '2026-12-08');
        Carbon::setTestNow('2026-12-09 07:00:00');
        $this->container(['zustand' => 'fertig']);
        $this->assertNull($bankabruf->faelligSeit());
    }

    #[Test]
    public function streifen_nur_wenn_der_container_bei_automatischem_abruf_schweigt(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->container(['zustand' => 'bereit']);
        $this->assertNull(app(Bankabruf::class)->stoerung());

        $this->container(vorSekunden: 600);
        $this->assertStringContainsString('Der Bankabruf meldet sich seit 11:50 Uhr nicht', implode(' ', Betriebshinweise::fuerSeite(false)));

        app(Vereinsparameter::class)->festlegen('kassenbuch.bankabruf_uhrzeiten', '2026-12-08', '', kommentar: 'Test', heute: '2026-12-08');
        $this->assertNull(app(Bankabruf::class)->stoerung());
    }

    #[Test]
    public function knopf_fordert_an_und_zeigt_das_ergebnis(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);

        // Ohne Container kein Knopf
        Livewire::test(Kontoumsatzliste::class)->assertActionHidden(TestAction::make('umsaetzeAbrufen')->table());

        $this->container(['zustand' => 'bereit']);
        $seite = Livewire::test(Kontoumsatzliste::class)
            ->callAction(TestAction::make('umsaetzeAbrufen')->table())
            ->assertSee('Umsätze werden von der Bank abgerufen');
        $this->assertTrue(app(Bankabruf::class)->angefordert());

        // Der Container verlangt eine Freigabe in der App
        unlink($this->ordner.'/anforderung.json');
        $this->container(['zustand' => 'freigabe', 'beginn' => now()->toIso8601String()]);
        $seite->call('bankabrufPruefen')->assertSee('Bitte den Abruf in der TAN-App der Bank freigeben');

        // Fertig: Die Seite holt sofort ab
        Carbon::setTestNow('2026-12-08 12:01:00');
        $this->container(['zustand' => 'fertig', 'ende' => now()->toIso8601String(), 'konten' => [['konto' => '…051', 'ergebnis' => 'ok', 'meldung' => '']]],
            ['20261208-120100-051-01.xml' => self::camt053(self::posten(), version: 8, bericht: true)]);
        $seite->call('bankabrufPruefen')->assertNotified('2 neue Umsätze')->assertSet('bankabrufSeit', null)
            ->assertSee('Zuletzt von der Bank abgerufen am 08.12.2026 12:01 Uhr: 2 neue Umsätze');
        $this->assertSame(2, DB::table('kontoumsatz')->where('herkunft', 'Import')->count());
    }

    /** Startseite (8.12.2026): derselbe Knopf, Fortschritt nur nach dem Knopfdruck */
    #[Test]
    public function knopf_auch_auf_der_startseite(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);

        Livewire::test(Start::class)->assertActionHidden('umsaetzeAbrufen');

        $this->container(['zustand' => 'bereit']);
        Livewire::test(Start::class)->assertActionVisible('umsaetzeAbrufen')->assertDontSee('Umsätze werden von der Bank abgerufen')
            ->callAction('umsaetzeAbrufen')->assertSee('Umsätze werden von der Bank abgerufen');
        $this->assertTrue(app(Bankabruf::class)->angefordert());
    }

    /** Ohne Rückfrage (11.12.2026): Der Knopf startet sofort; ohne Recht „Kassenbuch buchen“ ausgegraut und wirkungslos */
    #[Test]
    public function knopf_startet_ohne_rueckfrage_und_braucht_das_recht(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->container(['zustand' => 'bereit']);
        $pruefung = $this->mitZweitemFaktor($this->konto('Prüfung'));
        $this->aktiveRolle($pruefung, Rolle::Kassenpruefung, bezug: '[2026-01-01,2027-01-01)');
        $this->actingAs($pruefung);
        Livewire::test(Start::class)->assertActionVisible('umsaetzeAbrufen')->assertActionDisabled('umsaetzeAbrufen')
            ->callAction('umsaetzeAbrufen');
        $this->assertFalse(app(Bankabruf::class)->angefordert());

        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);
        Livewire::test(Start::class)->mountAction('umsaetzeAbrufen')->assertActionNotMounted('umsaetzeAbrufen')
            ->assertSee('Umsätze werden von der Bank abgerufen');
        $this->assertTrue(app(Bankabruf::class)->angefordert());
    }
}
