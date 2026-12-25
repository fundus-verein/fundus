<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Kommunikation\Textsatz;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Mitgliederportal unter eigener Adresse (PORTAL_URL, App\Portal\Portaladresse): Portallinks entstehen aus PORTAL_URL,
 * alles andere aus APP_URL, nie aus dem Host der Anfrage (Sicherheitsprüfung 19.11.2026, H1). Ohne PORTAL_URL
 * prüft das VertrauteHostsTest.
 */
final class PortaladresseTest extends TestCase
{
    use DatabaseTransactions;

    private const string VERWALTUNG = 'https://fundus.example.org';

    private const string PORTAL = 'https://portal.example.org';

    /** @var list<string> HTML der verschickten E-Mails */
    private array $mails = [];

    /**
     * Die Portalrouten lesen PORTAL_URL beim Registrieren (im Container bei route:cache). Darum stehen beide Adressen
     * schon in der Umgebung, bevor die Anwendung startet, und danach wieder wie vorher.
     */
    public function createApplication(): Application
    {
        $vorher = ['APP_URL' => getenv('APP_URL'), 'PORTAL_URL' => getenv('PORTAL_URL')];
        self::umgebung(['APP_URL' => self::VERWALTUNG, 'PORTAL_URL' => self::PORTAL]);
        // Laravel merkt sich je Prozess, welche Variablen aus der .env kamen, und überschreibt genau die beim nächsten
        // Start wieder. Mit einem frischen Speicher gelten sie als von außen gesetzt und bleiben stehen.
        Env::enablePutenv();
        try {
            return parent::createApplication();
        } finally {
            self::umgebung($vorher);
            Env::enablePutenv();
        }
    }

    /** @param  array<string, string|false>  $werte  false: Variable entfernen */
    private static function umgebung(array $werte): void
    {
        foreach ($werte as $name => $wert) {
            if ($wert === false) {
                putenv($name);
                unset($_ENV[$name], $_SERVER[$name]);
            } else {
                putenv("{$name}={$wert}");
                $_ENV[$name] = $_SERVER[$name] = $wert;
            }
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), true);
        });
        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $this->mails[] = (string) $e->message->getHtmlBody();
        });
    }

    #[Test]
    public function portallinks_entstehen_aus_portal_url_alle_anderen_aus_app_url(): void
    {
        $this->assertSame(self::PORTAL.'/portal/anmelden', route('portal.anmelden'));
        $this->assertSame(self::PORTAL.'/portal', route('portal.start'));
        $this->assertStringStartsWith(self::PORTAL.'/portal/anmeldelink/7?expires=',
            URL::temporarySignedRoute('portal.anmeldelink', now()->addMinutes(5), ['user' => 7]));
        $this->assertSame(self::VERWALTUNG.'/formulare/impressum', route('formulare.impressum'));
        $this->assertSame(self::VERWALTUNG.'/verwaltung', url('/verwaltung'));
    }

    #[Test]
    public function der_portalhost_ist_vertraut_ein_fremder_host_nicht(): void
    {
        $this->get(self::PORTAL.'/portal/anmelden')->assertOk()->assertSee('Mitgliederportal')
            // CSS und Symbole kommen vom Portalhost, sonst sperrt sie die Content-Security-Policy
            ->assertSee(self::PORTAL.'/favicon.svg', false);
        $this->get(self::VERWALTUNG.'/verwaltung/login')->assertOk();
        $this->get('https://angreifer.example/portal/anmelden')->assertStatus(400);
        // Ein gefälschter X-Forwarded-Host ändert die Links nicht
        $this->get(self::PORTAL.'/portal/anmelden', ['X-Forwarded-Host' => 'angreifer.example'])->assertOk()
            ->assertDontSee('angreifer.example');
    }

    #[Test]
    public function unter_dem_portalhost_gibt_es_nur_das_portal(): void
    {
        $this->get(self::PORTAL.'/')->assertRedirect(self::PORTAL.'/portal');
        $this->get(self::PORTAL.'/up')->assertOk();
        $this->get(self::PORTAL.'/verwaltung/login')->assertNotFound();
        $this->get(self::PORTAL.'/formulare/impressum')->assertNotFound();
        // Die Startseite der Verwaltung bleibt, wie sie war
        $this->get(self::VERWALTUNG.'/')->assertOk();
    }

    #[Test]
    public function der_kurzweg_p_liegt_unter_dem_portalhost(): void
    {
        $this->get(self::PORTAL.'/p/ABCDE-FGHJK')->assertRedirect(self::PORTAL.'/portal/email-statt-brief/ABCDE-FGHJK');
        $this->get(self::PORTAL.'/p')->assertRedirect(self::PORTAL.'/portal/email-statt-brief');
        $this->assertSame(self::PORTAL.'/p/ABCDE-FGHJK', route('portal.kurzweg', ['code' => 'ABCDE-FGHJK']));
    }

    #[Test]
    public function alte_portaladressen_unter_app_url_leiten_auf_die_portaladresse(): void
    {
        $this->get(self::VERWALTUNG.'/portal/anmelden?hinweis=1')->assertStatus(302)->assertRedirect(self::PORTAL.'/portal/anmelden?hinweis=1');
        $this->get(self::VERWALTUNG.'/portal')->assertRedirect(self::PORTAL.'/portal');
        $this->get(self::VERWALTUNG.'/portal/email-statt-brief/ABCDE-FGHJK')->assertRedirect(self::PORTAL.'/portal/email-statt-brief/ABCDE-FGHJK');
    }

    #[Test]
    public function signierter_link_aus_der_mail_gilt_unter_dem_portalhost(): void
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Pia', 'nachname' => 'Portal']);
        DB::transaction(function () use ($partner): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            $id = DB::table('email_adresse')->insertGetId(['partner_id' => $partner]);
            DB::insert("insert into email_adresse_zustand (email_adresse_id, gueltig, adresse) values (?, daterange('2020-01-01', null), ?)", [$id, 'pia@example.org']);
        });
        $user = app(Portalzugang::class)->registrieren($partner, 'pia@example.org', 'sehr-geheim-1');

        $this->post(self::PORTAL.'/portal/anmeldelink', ['email' => 'pia@example.org'])->assertRedirect(self::PORTAL.'/portal/gesendet');
        $this->assertCount(1, $this->mails);
        $treffer = [];
        preg_match('/href="([^"]+anmeldelink[^"]+)"/', $this->mails[0], $treffer);
        $link = html_entity_decode($treffer[1] ?? '');
        $this->assertStringStartsWith(self::PORTAL.'/portal/anmeldelink/'.$user->id.'?', $link);

        $this->get($link)->assertOk()->assertSee('Jetzt anmelden');
        $this->post($link)->assertRedirect(self::PORTAL.'/portal');
        $this->assertAuthenticatedAs($user, 'portal');

        // Derselbe Link unter der Verwaltungsadresse führt unverändert auf die Portaladresse
        $alt = str_replace(self::PORTAL, self::VERWALTUNG, $link);
        $this->get($alt)->assertRedirect($link);
    }

    #[Test]
    public function pflichtseiten_des_portals_bleiben_auf_dem_portalhost(): void
    {
        // Sonst verriete die Fußzeile den Host der Verwaltung (27.11.2026)
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('verein.impressum', now()->toDateString(), 'Impressum des Vereins');
            app(Vereinsparameter::class)->festlegen('verein.datenschutzhinweise', now()->toDateString(), 'Hinweise');
        });

        $this->get(self::PORTAL.'/portal/anmelden')->assertOk()
            ->assertSee(self::PORTAL.'/portal/impressum', false)->assertSee(self::PORTAL.'/portal/datenschutz', false)
            ->assertDontSee(self::VERWALTUNG.'/formulare', false);
        $this->get(self::PORTAL.'/portal/impressum')->assertOk()->assertSee('Impressum des Vereins')->assertDontSee(self::VERWALTUNG.'/formulare', false);
        $this->assertSame([['Impressum', self::PORTAL.'/portal/impressum'], ['Datenschutzhinweise', self::PORTAL.'/portal/datenschutz']],
            Textsatz::fusslinks(null, null, now()->toDateString()));
    }
}
