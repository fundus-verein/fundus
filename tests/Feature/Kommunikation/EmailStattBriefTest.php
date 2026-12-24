<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Berichte\Statistik;
use App\Gruppen\Gruppen;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Briefsatz;
use App\Kommunikation\Briefstapel;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Kommunikationsvorgaben;
use App\Kommunikation\Umstellcodes;
use App\Kommunikation\Vorlagen;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Portal\Portalzugang;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** QR-Code „Post lieber per E-Mail?“ auf Briefen und die Portalseite dahinter (Fachkonzept 11.4, 15.2). Daten erfunden. */
final class EmailStattBriefTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $schrift;

    /** Person ohne E-Mail-Adresse: bekommt Briefe */
    private int $lina;

    /** Person mit E-Mail-Adresse: bekommt allgemein E-Mail */
    private int $tom;

    /** @var list<array{an: string, betreff: string, text: string}> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);
        $this->parameter('portal.aktiv', true);
        $partner = app(Partnerverwaltung::class);
        $this->lina = $partner->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Lina', 'nachname' => 'Papier'],
            anschrift: ['strasse' => 'Briefweg', 'hausnummer' => '3', 'plz' => '68161', 'ort' => 'Mannheim']);
        $this->tom = $partner->personAnlegen('2020-01-01', ['anrede' => 'Herr', 'vorname' => 'Tom', 'nachname' => 'Digital'],
            email: 'tom@example.org', anschrift: ['strasse' => 'Mailweg', 'hausnummer' => '4', 'plz' => '68163', 'ort' => 'Mannheim']);
        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $an = $e->message->getTo();
            $this->mails[] = ['an' => $an === [] ? '' : $an[0]->getAddress(), 'betreff' => (string) $e->message->getSubject(), 'text' => (string) $e->message->getHtmlBody()];
        });
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        DB::transaction(function () use ($schluessel, $wert): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen($schluessel, now()->toDateString(), $wert);
        });
    }

    /** Ein freigegebener Brief an Lina (Aussendung „Einladung“ nur per Brief), gestapelt; gibt die Nachricht zurück */
    private function briefAnLina(): int
    {
        $v = app(Vorlagen::class);
        $brief = $v->anlegen('einladung_mv', 'brief', '2026-01-01', 'Einladung (Brief)', 'Einladung', "{{briefanrede}},\n\nwir laden ein.");
        $email = $v->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung', 'Einladung', 'Hallo');
        $gruppe = app(Gruppen::class)->anlegen('QR-Test', '2020-01-01');
        app(Gruppen::class)->aufnehmen($gruppe, [$this->lina], '2020-01-01');
        $heute = now()->toDateString();
        $id = app(Aussendungen::class)->vorbereiten('einladung_mv', 'QR 2026', ['gruppe' => $gruppe], ['email' => $email, 'brief' => $brief], $heute, $heute);
        app(Aussendungen::class)->freigeben($id);

        return (int) DB::table('nachricht')->where('aussendung_id', $id)->where('partner_id', $this->lina)->value('id');
    }

    /** Ein Code für Linas Brief, wie ihn der Briefstapel erzeugt; gibt den lesbaren Code zurück */
    private function codeFuerLina(): string
    {
        $nachricht = $this->briefAnLina();

        return DB::transaction(function () use ($nachricht): string {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');

            return app(Umstellcodes::class)->erzeugen($nachricht, $this->lina, now()->toDateString())['satz']['code'];
        });
    }

    private function linkAn(string $adresse): string
    {
        foreach (array_reverse($this->mails) as $mail) {
            if ($mail['an'] === $adresse && preg_match('/href="([^"]+)"/', $mail['text'], $treffer) === 1) {
                return html_entity_decode($treffer[1]);
            }
        }
        $this->fail("Keine Mail mit Link an {$adresse}");
    }

    #[Test]
    public function code_nur_bei_briefempfaengern_eingeschaltetem_schalter_und_portal(): void
    {
        $codes = app(Umstellcodes::class);
        $heute = now()->toDateString();
        $this->assertTrue($codes->vorgesehen($this->lina, $heute), 'Vorgabe: eingeschaltet');
        $this->assertFalse($codes->vorgesehen($this->tom, $heute), 'Wer allgemein E-Mail bekommt, braucht keinen Code');

        $this->parameter('kommunikation.qr_email_statt_brief', false);
        $this->assertFalse($codes->vorgesehen($this->lina, $heute));
        $this->parameter('kommunikation.qr_email_statt_brief', true);
        $this->parameter('portal.aktiv', false);
        $this->assertFalse($codes->vorgesehen($this->lina, $heute), 'Ohne Portal führte der Code ins Leere');
    }

    #[Test]
    public function der_stapel_druckt_den_code_und_speichert_nur_den_hash(): void
    {
        $nachricht = $this->briefAnLina();
        $satz = json_decode((string) DB::table('nachricht')->where('id', $nachricht)->value('inhalt_satz'), true);
        $this->assertTrue($satz['qr'], 'Die Momentaufnahme merkt sich nur, dass ein Code gedruckt wird');

        $stapel = app(Briefstapel::class);
        $pdf = $stapel->datei($stapel->erstellen((int) DB::table('nachricht')->where('id', $nachricht)->value('aussendung_id')));
        $this->assertStringStartsWith('%PDF-', $pdf);

        $code = DB::table('umstellcode')->where('nachricht_id', $nachricht)->first();
        $this->assertNotNull($code);
        $this->assertSame($this->lina, (int) $code->partner_id);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $code->code_hash);
        $this->assertSame(now()->addMonths(12)->toDateString(), (string) $code->gueltig_bis, 'Vorgabe 12 Monate');
        // Nirgends sonst steht ein Code: weder im Satz noch im Protokoll
        $this->assertStringNotContainsString('"code"', (string) DB::table('nachricht')->where('id', $nachricht)->value('inhalt_satz'));
    }

    #[Test]
    public function vorschau_und_verlauf_zeigen_keinen_code(): void
    {
        $nachricht = $this->briefAnLina();
        $satz = json_decode((string) DB::table('nachricht')->where('id', $nachricht)->value('inhalt_satz'), true);
        $pdf = Briefsatz::pdf($satz, 'Vorschau', now()->toDateString());

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(0, DB::table('umstellcode')->count(), 'Eine Vorschau erzeugt keinen Code');
    }

    #[Test]
    public function die_datenbank_laesst_codes_nur_fuer_briefe_derselben_person_zu(): void
    {
        $nachricht = $this->briefAnLina();
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Brief an dieselbe Person');
        DB::transaction(function () use ($nachricht): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            app(Umstellcodes::class)->erzeugen($nachricht, $this->tom, now()->toDateString());
        });
    }

    #[Test]
    public function mit_dem_code_auf_email_umstellen(): void
    {
        $this->parameter('portal.aenderungen_melden_an', 'kasse@verein.example');
        $code = $this->codeFuerLina();
        app(Partnerverwaltung::class)->emailHinzufuegen($this->lina, '2020-01-01', 'lina.alt@example.org');
        app(Kommunikationsvorgaben::class)->setzen($this->lina, 'alle', '2020-01-01', 'brief', kommentar: 'Möchte Briefe');
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            $konto = User::create(['name' => 'Lina', 'email' => 'lina.konto@example.org', 'password' => 'unbekannt-123']);
            new Zeitreihe('benutzer_partner', ['user_id' => $konto->id])->fortschreiben(now()->toDateString(), ['partner_id' => $this->lina]);
        });
        auth()->logout();

        // Der QR-Code öffnet die Seite mit eingetragenem Code und gekürztem Namen
        $this->get('/portal/email-statt-brief/'.$code)->assertOk()->assertSee('L. P. in Mannheim')->assertSee($code)->assertDontSee('Papier');
        // Ohne Häkchen geht nichts (15.4: nichts vorbelegt)
        $this->post('/portal/email-statt-brief', ['code' => $code, 'auswahl' => '1', 'email' => 'lina@example.org'])->assertSessionHasErrors('einverstanden');
        // Kleinbuchstaben und ohne Bindestrich abgetippt
        $this->post('/portal/email-statt-brief', ['code' => strtolower(str_replace('-', ' ', $code)), 'email' => 'Lina@Example.org', 'einverstanden' => '1'])
            ->assertRedirect('/portal/gesendet');
        $this->assertNull(app(Kanalwahl::class)->fuer($this->lina, 'alle', now()->toDateString())->email, 'Die Anfrage allein ändert nichts');

        $link = $this->linkAn('lina@example.org');
        $this->get($link)->assertOk()->assertSee('Ja, Post per E-Mail');
        $this->post($link)->assertOk()->assertSee('Post kommt per E-Mail')->assertSee('lina@example.org');

        $weg = app(Kanalwahl::class)->fuer($this->lina, 'alle', now()->toDateString());
        $this->assertSame('email', $weg->kanal);
        $this->assertSame('lina@example.org', $weg->email);
        $this->assertSame('email', app(Kommunikationsvorgaben::class)->am($this->lina, 'alle', now()->toDateString())?->kanal);
        $this->assertSame(1, DB::table('umstellcode')->whereNotNull('eingeloest_am')->count());
        $this->assertFalse(app(Umstellcodes::class)->vorgesehen($this->lina, now()->toDateString()), 'Der nächste Brief hat keinen Code mehr');
        $protokoll = DB::table('aenderungsprotokoll')->where('tabelle', 'kommunikationsvorgabe')->orderByDesc('lfd_nr')->first();
        $this->assertSame('Formular', $protokoll?->quelle, 'Öffentliche Seite ohne Anmeldung');
        $this->assertContains('kasse@verein.example', array_column($this->mails, 'an'), 'Die Verwaltung bekommt eine Änderungsmeldung');

        // Das bestehende Konto und jede andere Adresse der Person erfahren davon (N-02)
        foreach (['lina.konto@example.org', 'lina.alt@example.org', 'lina@example.org'] as $adresse) {
            $meldung = array_filter($this->mails, fn (array $m): bool => $m['an'] === $adresse && str_contains($m['text'], 'Neue Adresse für Post vom Verein: lina@example.org'));
            $this->assertCount(1, $meldung, $adresse);
        }

        // Der Link und der Code gelten nur einmal
        $this->post($link)->assertOk()->assertSee('schon benutzt');
        $this->get('/portal/email-statt-brief/'.$code)->assertOk()->assertSee('kennen wir nicht');
    }

    #[Test]
    public function falscher_code_und_veraenderter_link_werden_abgelehnt(): void
    {
        $code = $this->codeFuerLina();
        auth()->logout();

        $this->post('/portal/email-statt-brief', ['code' => 'ABCDE-FGHJK', 'email' => 'x@example.org', 'einverstanden' => '1'])->assertSessionHasErrors('code');
        $this->assertSame([], $this->mails);

        $this->post('/portal/email-statt-brief', ['code' => $code, 'email' => 'lina@example.org', 'einverstanden' => '1']);
        $link = str_replace('lina%40example.org', 'fremd%40example.org', $this->linkAn('lina@example.org'));
        $this->post($link)->assertForbidden();
        $this->assertSame(0, DB::table('umstellcode')->whereNotNull('eingeloest_am')->count());
    }

    #[Test]
    public function ein_abgelaufener_code_gilt_nicht(): void
    {
        $code = $this->codeFuerLina();
        $this->travel(13)->months();

        $this->assertNull(app(Umstellcodes::class)->finden($code));
    }

    #[Test]
    public function brief_zeigt_den_kurzweg_p_mit_https_und_der_qr_code_fuehrt_darueber_zur_seite(): void
    {
        $nachricht = $this->briefAnLina();
        $satz = DB::transaction(function () use ($nachricht): array {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');

            return app(Umstellcodes::class)->erzeugen($nachricht, $this->lina, now()->toDateString())['satz'];
        });

        // Zum Abtippen kurz und als Adresse erkennbar (27.11.2026); der QR-Code trägt den Code dahinter
        $this->assertSame(url('/p'), $satz['kurzlink']);
        $this->assertStringStartsWith('http', $satz['kurzlink']);
        $this->assertSame(url('/p/'.$satz['code']), $satz['link']);
        $this->assertSame(url('/p'), app(Umstellcodes::class)->platzhalter(now()->toDateString())['kurzlink']);

        $this->get('/p/'.$satz['code'])->assertRedirect(route('portal.email-statt-brief', ['code' => $satz['code']]));
        $this->get('/p')->assertRedirect(route('portal.email-statt-brief'));
        $this->get('/p/<script>')->assertNotFound();
    }

    #[Test]
    public function die_statistik_zaehlt_nur_anzahlen(): void
    {
        $code = $this->codeFuerLina();
        $jahr = now()->year;
        $zahl = fn (): int => (int) DB::table('umstellcode_aufruf')->where('jahr', $jahr)->value('anzahl');

        $this->get('/portal/email-statt-brief/XXXXX-XXXXX')->assertOk();
        $this->get('/portal/email-statt-brief')->assertOk();
        $this->assertSame(0, $zahl(), 'Ohne gültigen Code zählt nichts.');
        $this->get('/portal/email-statt-brief/'.$code)->assertOk();
        $this->get('/portal/email-statt-brief/'.$code)->assertOk();
        $this->assertSame(1, $zahl(), 'Neu laden zählt nicht noch einmal.');
        $this->flushSession();
        $this->get('/portal/email-statt-brief/'.$code)->assertOk();
        $this->assertSame(2, $zahl());

        // Nur Jahr und Anzahl, kein Eintrag im Änderungsprotokoll
        $this->assertSame(['jahr', 'anzahl'], DB::getSchemaBuilder()->getColumnListing('umstellcode_aufruf'));

        // Erstes Geschäftsjahr der Buchführung; Banken brechen den Text mitten im Wort um
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse, '2020-01-01');
        $this->actingAs($kasse);
        app(Geschaeftsjahre::class)->anlegen(2027);
        $konto = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        foreach ([['24.00', "Beitrag 2027, Mitglied 42 v\nia QR"], ['24.00', 'Beitrag 2027, Mitglied 42'], ['-24.00', 'Beitrag 2027, Mitglied 42 via QR'], ['5.00', 'Spende via QR']] as [$betrag, $zweck]) {
            app(Kontoumsaetze::class)->erfassen($konto, '2027-02-01', $betrag, ['verwendungszweck' => $zweck]);
        }
        $this->assertSame([['Briefe mit persönlichem Code', 1], ['Seite zum Code geöffnet', 2], ['auf E-Mail umgestellt', 0], ['Lastschrift darüber beantragt', 0]],
            app(Statistik::class)->briefcodes([$jahr], true, false)->zeilen);
        $this->assertSame([['Zahlungen über den GiroCode', 1]], app(Statistik::class)->briefcodes([2027], false, true)->zeilen);
    }

    #[Test]
    public function ein_fremder_code_meldet_den_angemeldeten_portalnutzer_ab(): void
    {
        // Tom ist am Familien-Tablet noch im Portal; Lina scannt ihren Brief (27.11.2026)
        $code = $this->codeFuerLina();
        $tom = app(Portalzugang::class)->registrieren($this->tom, 'tom@example.org', 'sehr-geheim-1');

        $this->actingAs($tom, 'portal')->get('/p/'.$code)->assertRedirect();
        $this->assertAuthenticatedAs($tom, 'portal');
        $this->get('/portal/email-statt-brief/'.$code)->assertOk()->assertSee('zur Sicherheit abgemeldet');
        $this->assertGuest('portal');
    }

    #[Test]
    public function der_eigene_code_laesst_die_anmeldung_bestehen(): void
    {
        $code = $this->codeFuerLina();
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            $id = DB::table('email_adresse')->insertGetId(['partner_id' => $this->lina]);
            DB::insert("insert into email_adresse_zustand (email_adresse_id, gueltig, adresse) values (?, daterange('2020-01-01', null), ?)", [$id, 'lina@example.org']);
        });
        $lina = app(Portalzugang::class)->registrieren($this->lina, 'lina@example.org', 'sehr-geheim-1');

        $this->actingAs($lina, 'portal')->get('/portal/email-statt-brief/'.$code)->assertOk()->assertDontSee('zur Sicherheit abgemeldet');
        $this->assertAuthenticatedAs($lina, 'portal');

        // Ohne Code weiß Fundus nicht, wessen Brief das ist: abmelden
        $this->get('/portal/email-statt-brief')->assertOk()->assertSee('zur Sicherheit abgemeldet');
        $this->assertGuest('portal');
    }
}
