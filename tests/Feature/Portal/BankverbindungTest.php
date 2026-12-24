<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Seiten\BeitraegeUndLastschrift\Kontoaenderungsliste;
use App\Kommunikation\Textsatz;
use App\Kommunikation\Umstellcodes;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Kontoaenderungen;
use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Session;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/**
 * Portal › Bankverbindung: neue IBAN mit neuem Online-Mandat (Fachkonzept 15.2, 8.2). Je nach Freigabe prüft die
 * Verwaltung den Antrag zuerst oder Fundus übernimmt ihn sofort.
 */
final class BankverbindungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string ALT = 'DE89370400440532013000';

    private const string NEU = 'DE02500105170137075030';

    private int $mia;

    private int $art;

    private int $mitgliedsart;

    private int $alteBank;

    private int $altesMandat;

    private int $vereinbarung;

    /** @var list<array{an: string, betreff: string, text: string}> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        $this->withoutVite();
        Filament::setCurrentPanel('verwaltung');
        $this->parameter('portal.aktiv', true);
        if ($this->name() !== 'ohne_mandatstext_des_vereins_gibt_es_keine_aenderung') {
            $this->parameter('lastschrift.glaeubiger_id', 'DE98ZZZ09999999999');
            $this->parameter('lastschrift.name_bei_bank', 'Förderverein Testschule');
        }

        $art = $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $mitgliedsart = $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Testmitglied', true, true);
        $this->parameter('beitrag.modell', 'frei');
        $this->parameter('beitrag.rhythmen', ['jaehrlich']);
        $antrag = $this->konto('Antrag');
        $this->aktiveRolle($this->mitZweitemFaktor($antrag), Rolle::Vorsitz);
        $umsetzung = $this->konto('Umsetzung');
        $this->aktiveRolle($this->mitZweitemFaktor($umsetzung), Rolle::Vorsitz);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($antrag->id, $art, $mitgliedsart, '2026-01-01', '10.22', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
        $this->mia = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Portal'], email: 'mia@example.org');
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($this->mia, '2026-01-01', $mitgliedsart);
        $this->alteBank = app(Bankverbindungen::class)->anlegen($this->mia, '2026-01-01', null, self::ALT);
        $this->altesMandat = app(Mandate::class)->erteilen($this->mia, $this->alteBank, '2026-01-01', 'Beitrittserklärung (Test)');
        $this->vereinbarung = app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $art, '2026-01-01', [
            'jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift', 'sepa_mandat_id' => $this->altesMandat,
        ]);

        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $an = $e->message->getTo();
            $this->mails[] = ['an' => $an === [] ? '' : $an[0]->getAddress(), 'betreff' => (string) $e->message->getSubject(), 'text' => (string) $e->message->getHtmlBody()];
        });
        $this->actingAs(app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1'), 'portal');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        DB::transaction(function () use ($schluessel, $wert): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Satzung (Test)');
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Satzung (Test)', kommentar: 'Test', heute: '2020-01-01');
        });
    }

    /**
     * @param  array<string, string>  $ueberschreiben
     * @return array<string, string>
     */
    private function eingabe(array $ueberschreiben = []): array
    {
        return $ueberschreiben + ['iban' => 'DE02 5001 0517 0137 0750 30', 'bic' => '', 'kontoinhaber' => '', 'ab' => '2026-11-18', 'mandat_bestaetigung' => '1'];
    }

    /** @param  array<string, string>  $ueberschreiben */
    private function beantragen(array $ueberschreiben = []): void
    {
        $this->post('/portal/kontaktdaten/bank', $this->eingabe($ueberschreiben))->assertRedirect('/portal/kontaktdaten')->assertSessionHasNoErrors();
    }

    /** @return array{iban: ?string, status: string}|null Status des Mandats am Tag und die IBAN seiner Bankverbindung zu diesem Tag */
    private function mandatAm(int $id, string $tag): ?array
    {
        $z = DB::table('sepa_mandat_zustand as z')->where('z.sepa_mandat_id', $id)->whereRaw('z.gueltig @> ?::date', [$tag])->first(['z.bankverbindung_id', 'z.status']);
        if ($z === null) {
            return null;
        }
        $iban = Iban::entschluesseln(DB::table('bankverbindung_zustand')->where('bankverbindung_id', $z->bankverbindung_id)->whereRaw('gueltig @> ?::date', [$tag])->value('iban_verschluesselt'));

        return ['iban' => $iban, 'status' => $z->status];
    }

    private function vereinbarungsMandat(string $tag): ?int
    {
        $id = DB::table('beitragsvereinbarung_zustand')->where('beitragsvereinbarung_id', $this->vereinbarung)->whereRaw('gueltig @> ?::date', [$tag])->value('sepa_mandat_id');

        return $id === null ? null : (int) $id;
    }

    private function antragId(): int
    {
        return (int) DB::table('bankverbindung_aenderung')->where('partner_id', $this->mia)->orderByDesc('id')->value('id');
    }

    private function kasse(): User
    {
        $user = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($user, Rolle::Kasse);

        return $user;
    }

    #[Test]
    public function mit_freigabe_bleibt_der_antrag_offen_und_nichts_aendert_sich(): void
    {
        $this->beantragen();

        $this->assertSame('offen', DB::table('bankverbindung_aenderung')->where('partner_id', $this->mia)->value('status'));
        $this->assertSame(self::ALT, $this->mandatAm($this->altesMandat, '2026-11-18')['iban'] ?? null);
        $this->assertSame($this->altesMandat, $this->vereinbarungsMandat('2026-11-18'));
        $this->assertSame(1, DB::table('bankverbindung')->where('partner_id', $this->mia)->count());
        // Das Mandat-Dokument mit dem Wortlaut liegt vor
        $dokumentId = (int) DB::table('bankverbindung_aenderung')->value('dokument_id');
        $this->assertSame('sepa_mandat', DB::table('dokument')->where('id', $dokumentId)->value('dokumentklasse'));
        $this->assertContains('mia@example.org', array_column($this->mails, 'an'));
        $this->get('/portal/kontaktdaten')->assertSee('wird noch vom Verein geprüft')->assertSee('DE89 … 3000');
    }

    #[Test]
    public function die_verwaltung_uebernimmt_und_alles_wird_umgestellt(): void
    {
        $this->beantragen(['kontoinhaber' => 'Ruth Portal']);
        $kasse = $this->kasse();

        Kontext::benutzer($kasse->id);
        app(Kontoaenderungen::class)->uebernehmen($this->antragId(), $kasse->id);

        $neuesMandat = (int) DB::table('bankverbindung_aenderung')->value('sepa_mandat_id');
        $this->assertNotSame($this->altesMandat, $neuesMandat);
        $this->assertSame(['iban' => self::NEU, 'status' => 'aktiv'], $this->mandatAm($neuesMandat, '2026-11-18'));
        $this->assertSame('online', DB::table('sepa_mandat')->where('id', $neuesMandat)->value('erteilungsweg'));
        $this->assertSame('Ruth Portal', DB::table('bankverbindung_zustand')->where('iban_suchwert', Iban::suchwert(self::NEU))->value('kontoinhaber'));
        // Beitragsvereinbarung zahlt künftig mit dem neuen Mandat; das alte ist widerrufen, die alte Verbindung beendet
        $this->assertSame($neuesMandat, $this->vereinbarungsMandat('2026-11-18'));
        $this->assertSame('widerrufen', $this->mandatAm($this->altesMandat, '2026-11-18')['status'] ?? null);
        $this->assertSame('aktiv', $this->mandatAm($this->altesMandat, '2026-11-17')['status'] ?? null);
        $this->assertSame(0, DB::table('bankverbindung_zustand')->where('bankverbindung_id', $this->alteBank)->whereRaw('gueltig @> ?::date', ['2026-11-18'])->count());
        // Die IBAN steht nicht doppelt im Antrag
        $this->assertNull(DB::table('bankverbindung_aenderung')->value('angaben'));
        $eintrag = DB::table('aenderungsprotokoll')->where('vorgang', 'Neue Bankverbindung aus dem Portal übernommen')->first() ?? $this->fail('Kein Protokolleintrag');
        $this->assertSame('Verwaltung', $eintrag->quelle);
        $this->assertSame('bankverbindung_aenderung:'.$this->antragId(), $eintrag->bezug);
        $this->assertStringContainsString('DE02 … 5030', implode(' ', array_column($this->mails, 'text')));
        $this->assertStringNotContainsString(self::NEU, implode(' ', array_column($this->mails, 'text')));
    }

    #[Test]
    public function ohne_freigabe_uebernimmt_fundus_sofort(): void
    {
        $this->parameter('freigabe.portal_bankverbindung', false);

        $this->beantragen();

        $antrag = DB::table('bankverbindung_aenderung')->where('partner_id', $this->mia)->first() ?? $this->fail('Kein Antrag');
        $this->assertSame('uebernommen', $antrag->status);
        $this->assertNull($antrag->erledigt_von);
        $this->assertSame(['iban' => self::NEU, 'status' => 'aktiv'], $this->mandatAm((int) $antrag->sepa_mandat_id, '2026-11-18'));
        $this->assertSame((int) $antrag->sepa_mandat_id, $this->vereinbarungsMandat('2026-11-18'));
        $this->assertSame('Portal', DB::table('aenderungsprotokoll')->where('vorgang', 'Neue Bankverbindung aus dem Portal übernommen')->value('quelle'));
    }

    #[Test]
    public function eine_spaetere_gueltigkeit_stellt_erst_zum_tag_um(): void
    {
        $this->parameter('freigabe.portal_bankverbindung', false);

        $this->beantragen(['ab' => '2026-12-01']);

        $neu = (int) DB::table('bankverbindung_aenderung')->value('sepa_mandat_id');
        $this->assertSame($this->altesMandat, $this->vereinbarungsMandat('2026-11-30'));
        $this->assertSame($neu, $this->vereinbarungsMandat('2026-12-01'));
        $this->assertSame('aktiv', $this->mandatAm($this->altesMandat, '2026-11-30')['status'] ?? null);
        $this->assertSame('widerrufen', $this->mandatAm($this->altesMandat, '2026-12-01')['status'] ?? null);
    }

    #[Test]
    public function ablehnen_braucht_einen_grund_und_laesst_alles_wie_es_war(): void
    {
        $this->beantragen();
        $kasse = $this->kasse();

        try {
            app(Kontoaenderungen::class)->ablehnen($this->antragId(), '  ', $kasse->id);
            $this->fail('Ohne Grund darf nichts abgelehnt werden');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Grund', $e->getMessage());
        }
        $this->mails = [];
        app(Kontoaenderungen::class)->ablehnen($this->antragId(), 'IBAN gehört nicht zum Mitglied', $kasse->id);

        $this->assertSame('abgelehnt', DB::table('bankverbindung_aenderung')->value('status'));
        $this->assertSame($this->altesMandat, $this->vereinbarungsMandat('2026-11-18'));
        $this->assertStringContainsString('IBAN gehört nicht zum Mitglied', implode(' ', array_column($this->mails, 'text')));
        // Danach ist ein neuer Antrag wieder möglich
        $this->beantragen();
    }

    #[Test]
    public function ein_erledigter_antrag_wird_nicht_noch_einmal_uebernommen(): void
    {
        $this->parameter('freigabe.portal_bankverbindung', false);
        $this->beantragen();

        $this->expectException(\DomainException::class);
        app(Kontoaenderungen::class)->uebernehmen($this->antragId(), null);
    }

    #[Test]
    public function ungueltige_eingaben_werden_abgelehnt(): void
    {
        $fehler = [
            'ungültige IBAN' => [['iban' => 'DE00 1234'], 'iban'],
            'gleiche IBAN' => [['iban' => self::ALT], 'iban'],
            'ohne Bestätigung' => [['mandat_bestaetigung' => ''], 'mandat_bestaetigung'],
            'rückwirkend' => [['ab' => '2026-11-17'], 'ab'],
            'BIC falsch' => [['bic' => 'XX'], 'iban'],
        ];
        foreach ($fehler as [$eingabe, $feld]) {
            $this->from('/portal/kontaktdaten')->post('/portal/kontaktdaten/bank', $this->eingabe($eingabe))->assertSessionHasErrors($feld);
        }
        $this->assertSame(0, DB::table('bankverbindung_aenderung')->count());
    }

    #[Test]
    public function ein_zweiter_antrag_waehrend_der_pruefung_geht_nicht(): void
    {
        $this->beantragen();

        $this->from('/portal/kontaktdaten')->post('/portal/kontaktdaten/bank', $this->eingabe(['iban' => 'DE75512108001245126199']))->assertSessionHasErrors('iban');
        $this->assertSame(1, DB::table('bankverbindung_aenderung')->count());
    }

    #[Test]
    public function ohne_mandatstext_des_vereins_gibt_es_keine_aenderung(): void
    {
        $this->get('/portal/kontaktdaten')->assertSee('zurzeit nicht eintragen');
        $this->from('/portal/kontaktdaten')->post('/portal/kontaktdaten/bank', $this->eingabe())->assertSessionHasErrors('iban');
    }

    #[Test]
    public function die_verwaltungsliste_zeigt_offene_antraege_und_uebernimmt(): void
    {
        $this->beantragen();
        $this->actingAs($this->kasse());

        $liste = Livewire::test(Kontoaenderungsliste::class)->assertSee('Mia Portal');
        $liste->callAction(TestAction::make('uebernehmen')->table((string) $this->antragId()))->assertNotified('Übernommen');

        $this->assertSame('uebernommen', DB::table('bankverbindung_aenderung')->value('status'));
        $liste->assertDontSee('Mia Portal');
    }

    #[Test]
    public function die_verwaltungsliste_lehnt_mit_grund_ab(): void
    {
        $this->beantragen();
        $this->actingAs($this->kasse());

        Livewire::test(Kontoaenderungsliste::class)
            ->callAction(TestAction::make('ablehnen')->table((string) $this->antragId()), ['grund' => 'Konto unbekannt'])->assertNotified('Abgelehnt');

        $this->assertSame('Konto unbekannt', DB::table('bankverbindung_aenderung')->value('abgelehnt_grund'));

        // Erledigte zeigen Ergebnis und Grund mit Person (Abgleich „Daten ohne Anzeige“)
        Livewire::test(Kontoaenderungsliste::class)->assertDontSee('Mia Portal')
            ->callAction(TestAction::make('ansicht')->table())
            ->assertSee('Mia Portal')->assertSee('abgelehnt')->assertSee('Abgelehnt von Kasse am')->assertSee('Konto unbekannt');
    }

    #[Test]
    public function die_datenbank_haelt_den_verlauf_ein(): void
    {
        $this->beantragen();
        $this->expectException(QueryException::class);
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Test', kommentar: 'Test');
            DB::update("update bankverbindung_aenderung set status = 'uebernommen', erledigt_am = now(), angaben = null");
        });
    }

    #[Test]
    public function mandat_ueber_den_code_im_brief_stellt_selbstzahler_auf_lastschrift_um(): void
    {
        $code = 'ABCDE-FGHJK';
        $vorlage = (int) Kontextpflicht::testaufbau(fn () => DB::table('vorlage')->insertGetId(['zweck' => 'einladung_mv', 'kanal' => 'brief']));
        $fassung = (int) Kontextpflicht::testaufbau(fn () => DB::table('vorlage_fassung')->insertGetId(['vorlage_id' => $vorlage, 'version' => 1, 'gilt_ab' => '2026-01-01', 'bezeichnung' => 'E', 'betreff' => 'E', 'text' => 'E', 'erstellt_von' => $this->konto('Schreibt')->id]));
        $nachricht = (int) Kontextpflicht::testaufbau(fn () => DB::table('nachricht')->insertGetId(['partner_id' => $this->mia, 'zweck' => 'einladung_mv', 'kanal' => 'brief', 'ziel' => 'Weg 1', 'vorlage_fassung_id' => $fassung,
            'betreff' => 'E', 'inhalt_text' => 'E', 'inhalt_satz' => '{}']));
        Kontextpflicht::testaufbau(fn () => DB::table('umstellcode')->insert(['nachricht_id' => $nachricht, 'partner_id' => $this->mia, 'code_hash' => Umstellcodes::hash($code), 'gueltig_bis' => '2027-11-18']));
        $codes = app(Umstellcodes::class);

        // Mit Mandat fragt der Code nicht nach der Lastschrift, und ein Antrag geht nicht durch
        $this->assertSame(['email' => false, 'mandat' => false], $codes->angebot($this->mia, '2026-11-18'));
        $this->get('/portal/email-statt-brief/'.$code)->assertOk()->assertSee('nichts mehr offen')->assertDontSee('IBAN');
        $this->post('/portal/email-statt-brief', ['code' => $code, 'auswahl' => '1', 'mandat' => '1', 'iban' => self::NEU])->assertSessionHasErrors('iban');

        app(Beitragsvereinbarungen::class)->aendern($this->vereinbarung, '2026-11-01', ['zahlweise' => 'ueberweisung', 'sepa_mandat_id' => null]);
        app(Mandate::class)->widerrufen($this->altesMandat, '2026-11-01', 'Test');
        $this->assertSame(['email' => false, 'mandat' => true], $codes->angebot($this->mia, '2026-11-18'));
        $this->get('/portal/email-statt-brief/'.$code)->assertOk()->assertSee('Beitrag lieber per Lastschrift?')->assertDontSee('E-Mail-Adresse');
        // Ohne Code zuerst nur der Code, dann weiter mit ihm
        $this->get('/portal/email-statt-brief')->assertOk()->assertDontSee('IBAN');
        $this->post('/portal/email-statt-brief', ['code' => 'abcde fghjk'])->assertRedirect('/portal/email-statt-brief/'.$code);
        $this->post('/portal/email-statt-brief', ['code' => $code, 'auswahl' => '1', 'mandat' => '1'])->assertSessionHasErrors('iban');

        // Auch ohne verlangte Freigabe prüft die Verwaltung: Der Code beweist nur, dass jemand den Brief hat
        $this->parameter('freigabe.portal_bankverbindung', false);
        $this->post('/portal/email-statt-brief', ['code' => $code, 'auswahl' => '1', 'mandat' => '1', 'iban' => self::NEU])->assertRedirect('/portal/gesendet');
        $antrag = DB::table('bankverbindung_aenderung')->where('partner_id', $this->mia)->first();
        $this->assertNotNull($antrag);
        $this->assertSame(['offen', null], [$antrag->status, $antrag->konto_id]);
        $this->assertFalse($codes->angebot($this->mia, '2026-11-18')['mandat'], 'Läuft ein Antrag, fragt kein Brief mehr');
        $this->assertStringNotContainsString(self::NEU, (string) json_encode(Session::all()));

        $kasse = $this->konto('Prueft');
        app(Kontoaenderungen::class)->uebernehmen((int) $antrag->id, $kasse->id);
        $z = DB::table('beitragsvereinbarung_zustand')->where('beitragsvereinbarung_id', $this->vereinbarung)->whereRaw("gueltig @> '2026-11-18'::date")->first();
        $this->assertSame('lastschrift', $z?->zahlweise);
        $this->assertNotNull($z->sepa_mandat_id);
    }

    #[Test]
    public function code_einer_anderen_person_traegt_keinen_antrag(): void
    {
        $vorlage = (int) Kontextpflicht::testaufbau(fn () => DB::table('vorlage')->insertGetId(['zweck' => 'einladung_mv', 'kanal' => 'brief']));
        $fassung = (int) Kontextpflicht::testaufbau(fn () => DB::table('vorlage_fassung')->insertGetId(['vorlage_id' => $vorlage, 'version' => 1, 'gilt_ab' => '2026-01-01', 'bezeichnung' => 'E', 'betreff' => 'E', 'text' => 'E', 'erstellt_von' => $this->konto('Schreibt')->id]));
        $fremd = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Uli', 'nachname' => 'Fremd']);
        $nachricht = (int) Kontextpflicht::testaufbau(fn () => DB::table('nachricht')->insertGetId(['partner_id' => $fremd, 'zweck' => 'einladung_mv', 'kanal' => 'brief', 'ziel' => 'Weg 1', 'vorlage_fassung_id' => $fassung,
            'betreff' => 'E', 'inhalt_text' => 'E', 'inhalt_satz' => '{}']));
        $id = (int) Kontextpflicht::testaufbau(fn () => DB::table('umstellcode')->insertGetId(['nachricht_id' => $nachricht, 'partner_id' => $fremd, 'code_hash' => Umstellcodes::hash('ABCDE-FGHJK'), 'gueltig_bis' => '2027-11-18']));
        app(Beitragsvereinbarungen::class)->aendern($this->vereinbarung, '2026-11-01', ['zahlweise' => 'ueberweisung', 'sepa_mandat_id' => null]);
        $this->expectExceptionMessage('Der Code gehört zu einer anderen Person');
        app(Kontoaenderungen::class)->mitCodeBeantragen($id, $this->mia, ['iban' => self::NEU]);
    }

    #[Test]
    public function der_mail_fuss_bietet_selbstzahlern_die_lastschrift_an(): void
    {
        // 27.11.2026: Mitglieder ohne Lastschrift bekommen im Fuß ihrer Mails einen Link ins Portal
        $ben = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Ueberweiser'], email: 'ben@example.org');
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($ben, '2026-01-01', $this->mitgliedsart);
        app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $this->art, '2026-01-01', ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        $heute = now()->toDateString();
        $link = route('portal.kontaktdaten').'#bank';

        $this->assertSame($link, Textsatz::lastschriftLink($ben, 'rundbrief', $heute));
        $this->assertStringContainsString('Beitrag bequem per Lastschrift?', Textsatz::email('<p>Hallo</p>', 'Rundbrief', $heute, $ben, 'rundbrief'));
        $this->assertNull(Textsatz::lastschriftLink($this->mia, 'rundbrief', $heute), 'Mia zahlt schon per Lastschrift');
        $this->assertNull(Textsatz::lastschriftLink($ben, null, $heute), 'Systemmails ohne Zweck nie');

        $this->parameter('portal.bank_aendern', false);
        $this->assertNull(Textsatz::lastschriftLink($ben, 'rundbrief', $heute), 'Im Portal abgeschaltet');
        $this->parameter('portal.bank_aendern', true);
        $this->parameter('kommunikation.lastschrift_hinweis_mail', false);
        $this->assertNull(Textsatz::lastschriftLink($ben, 'rundbrief', $heute), 'Vom Verein abgeschaltet');
    }

    #[Test]
    public function nach_der_anmeldung_geht_es_zur_angeklickten_seite(): void
    {
        auth('portal')->logout();
        $this->get('/portal/kontaktdaten')->assertRedirect('/portal/anmelden');
        $this->post('/portal/anmelden', ['email' => 'mia@example.org', 'password' => 'sehr-geheim-1'])->assertRedirect(route('portal.kontaktdaten'));
    }
}
