<?php

declare(strict_types=1);

namespace Tests\Feature\Lastschrift;

use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Lastschrift\Bankverbindungen;
use App\Models\Kontoumsatz;
use App\Partner\Partnerverwaltung;
use App\Support\Iban;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * IBANs verschlüsselt mit Suchwert (E-08) und Schlüsselwechsel mit fundus:neu-verschluesseln
 * (betrieb-sicherheit.md 6.3). Alle IBAN sind Testnummern mit gültiger Prüfziffer.
 *
 * Läuft ganz als Eigentümer der Datenbank in einer Transaktion: Der Befehl schaltet Sperr-Trigger ab,
 * was nur der Eigentümer darf, und muss die Testdaten derselben Transaktion sehen.
 */
final class IbanVerschluesselungTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    protected array $connectionsToTransact = ['pgsql_owner'];

    private const IBAN = 'DE89370400440532013000';

    private const IBAN_ZAHLER = 'DE02100500000054540402';

    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $app->make('config')->set('database.default', 'pgsql_owner');

        return $app;
    }

    /** @return array{bankverbindung: int, umsatz: int} */
    private function daten(): array
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Vera', 'nachname' => 'Schluessel']);
        $bankverbindung = app(Bankverbindungen::class)->anlegen($partner, '2026-01-01', 'Vera Schluessel', 'de89 3704 0044 0532 0130 00');
        $konto = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2020-01-01', 'Vereinskonto (Test)', 'DE02120300000000202051', 'BYLADEM1001');
        app(Geschaeftsjahre::class)->anlegen(2026);
        $umsatz = app(Kontoumsaetze::class)->erfassen($konto, '2026-12-07', '24.00', ['gegenpartei_name' => 'Zahler', 'gegenpartei_iban' => self::IBAN_ZAHLER]);

        return ['bankverbindung' => $bankverbindung, 'umsatz' => $umsatz];
    }

    private function zustand(int $bankverbindung): \stdClass
    {
        return DB::table('bankverbindung_zustand')->where('bankverbindung_id', $bankverbindung)->sole();
    }

    private function befehl(string $befehl): PendingCommand
    {
        $lauf = $this->artisan($befehl);
        $this->assertInstanceOf(PendingCommand::class, $lauf);

        return $lauf;
    }

    /**
     * Schlüssel austauschen, wie es ein Neustart mit geänderter .env täte
     *
     * @param  list<string>  $vorherige
     */
    private function schluessel(string $appKey, array $vorherige = [], ?string $suchwert = null): void
    {
        config(['app.key' => $appKey, 'app.previous_keys' => $vorherige]);
        if ($suchwert !== null) {
            config(['app.suchwert_key' => $suchwert]);
        }
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    }

    private static function neuerSchluessel(): string
    {
        return 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));
    }

    #[Test]
    public function in_tabellen_und_protokoll_steht_keine_iban_im_klartext(): void
    {
        $d = $this->daten();

        $z = $this->zustand($d['bankverbindung']);
        $this->assertStringNotContainsString('DE89', (string) $z->iban_verschluesselt);
        $this->assertSame(self::IBAN, Iban::entschluesseln($z->iban_verschluesselt));
        $this->assertSame(Iban::suchwert(self::IBAN), $z->iban_suchwert);
        $this->assertSame(self::IBAN, app(Bankverbindungen::class)->am($d['bankverbindung'], '2026-06-01')?->iban);

        $this->assertSame(self::IBAN_ZAHLER, Kontoumsatz::query()->findOrFail($d['umsatz'])->gegenpartei_iban);
        $this->assertSame(Iban::suchwert(self::IBAN_ZAHLER), DB::table('kontoumsatz')->where('id', $d['umsatz'])->value('gegenpartei_iban_suchwert'));

        foreach ([self::IBAN, self::IBAN_ZAHLER] as $iban) {
            $this->assertSame(0, (int) DB::scalar("select count(*) from aenderungsprotokoll where coalesce(alt::text, '') || coalesce(neu::text, '') like ?", ['%'.$iban.'%']));
        }
    }

    #[Test]
    public function gleiche_iban_bleibt_beim_aendern_des_inhabers_derselbe_chiffretext(): void
    {
        $d = $this->daten();
        $vorher = $this->zustand($d['bankverbindung'])->iban_verschluesselt;

        app(Bankverbindungen::class)->aendern($d['bankverbindung'], '2026-07-01', ['kontoinhaber' => 'Vera Schlüssel'], kommentar: 'Rückwirkend nachgetragen (Test)');

        $chiffren = DB::table('bankverbindung_zustand')->where('bankverbindung_id', $d['bankverbindung'])->pluck('iban_verschluesselt')->unique()->all();
        $this->assertSame([$vorher], array_values($chiffren), 'sonst sähe die Änderung im Protokoll wie ein Kontowechsel aus');
    }

    #[Test]
    public function dublette_wird_ueber_den_suchwert_erkannt(): void
    {
        $d = $this->daten();
        $partner = (int) DB::table('bankverbindung')->where('id', $d['bankverbindung'])->value('partner_id');

        $this->expectExceptionMessage('Diese IBAN ist bei diesem Partner schon erfasst');
        app(Bankverbindungen::class)->anlegen($partner, '2026-03-01', null, self::IBAN);
    }

    #[Test]
    public function angaben_eines_antrags_tragen_die_iban_verschluesselt(): void
    {
        $angaben = Iban::inAngabenVerschluesseln(['kontoinhaber' => 'Vera', 'iban' => self::IBAN, 'bic' => '']);

        $this->assertSame('Vera', $angaben['kontoinhaber']);
        $this->assertNotSame(self::IBAN, $angaben['iban']);
        $this->assertSame(self::IBAN, Iban::inAngabenEntschluesseln($angaben)['iban']);
        $this->assertSame(['iban' => ''], Iban::inAngabenVerschluesseln(['iban' => '']), 'leer bleibt leer');
    }

    #[Test]
    public function schluesselwechsel_schreibt_alles_mit_dem_neuen_app_key_neu(): void
    {
        $d = $this->daten();
        $alt = (string) config('app.key');
        $vorher = $this->zustand($d['bankverbindung']);

        $neu = self::neuerSchluessel();
        $this->schluessel($neu, [$alt]);
        $this->befehl('fundus:neu-verschluesseln')->assertSuccessful();

        // Ohne den alten Schlüssel lesbar: alles ist mit dem neuen geschrieben
        $this->schluessel($neu);
        $nachher = $this->zustand($d['bankverbindung']);
        $this->assertNotSame($vorher->iban_verschluesselt, $nachher->iban_verschluesselt);
        $this->assertSame(self::IBAN, Iban::entschluesseln($nachher->iban_verschluesselt));
        $this->assertSame($vorher->iban_suchwert, $nachher->iban_suchwert, 'Suchwert-Schlüssel unverändert');
        $this->assertSame(self::IBAN_ZAHLER, Kontoumsatz::query()->findOrFail($d['umsatz'])->gegenpartei_iban, 'auch eingelesene/gesperrte Tabellen');
        $this->assertNull(DB::selectOne('select * from protokoll_pruefen()')?->erste_abweichung);

        // Die Sperr-Trigger sind wieder an
        $this->assertSame(0, (int) DB::scalar("select count(*) from pg_trigger where tgrelid in ('kontoumsatz'::regclass, 'lastschriftlauf_position'::regclass) and not tgisinternal and tgenabled = 'D'"));
    }

    #[Test]
    public function schluesselwechsel_berechnet_die_suchwerte_neu(): void
    {
        $d = $this->daten();

        $this->schluessel((string) config('app.key'), [], 'base64:'.base64_encode(random_bytes(32)));
        $this->befehl('fundus:neu-verschluesseln')->assertSuccessful();

        $this->assertSame(Iban::suchwert(self::IBAN), $this->zustand($d['bankverbindung'])->iban_suchwert);
        $this->assertSame(Iban::suchwert(self::IBAN_ZAHLER), DB::table('kontoumsatz')->where('id', $d['umsatz'])->value('gegenpartei_iban_suchwert'));
    }

    #[Test]
    public function trocken_liest_alles_und_schreibt_nichts(): void
    {
        $d = $this->daten();
        $vorher = $this->zustand($d['bankverbindung'])->iban_verschluesselt;

        $this->befehl('fundus:neu-verschluesseln --trocken')->expectsOutputToContain('trocken')->assertSuccessful();

        $this->assertSame($vorher, $this->zustand($d['bankverbindung'])->iban_verschluesselt);
    }

    #[Test]
    public function ohne_suchwert_schluessel_gibt_es_eine_klare_meldung(): void
    {
        config(['app.suchwert_key' => '']);

        $this->expectExceptionMessage('FUNDUS_SUCHWERT_KEY fehlt');
        Iban::suchwert(self::IBAN);
    }
}
