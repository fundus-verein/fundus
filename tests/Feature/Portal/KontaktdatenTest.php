<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Partner\Partnerverwaltung;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Adressen\MitAdressverzeichnis;
use Tests\TestCase;

/** Portal › Meine Kontaktdaten: Anschrift selbst ändern, mit Adressprüfung und Bestätigung (Fachkonzept 15.2). */
final class KontaktdatenTest extends TestCase
{
    use DatabaseTransactions;
    use MitAdressverzeichnis;

    private int $mia;

    private int $ben;

    /** @var list<array{an: string, betreff: string, text: string}> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), true);
        });
        $partner = app(Partnerverwaltung::class);
        $this->mia = $partner->personAnlegen('2020-01-01', ['vorname' => 'Mia', 'nachname' => 'Portal'],
            anschrift: ['strasse' => 'Hauptstraße', 'hausnummer' => '5', 'plz' => '68159', 'ort' => 'Mannheim'], email: 'mia@example.org');
        $this->ben = $partner->personAnlegen('2020-01-01', ['vorname' => 'Ben', 'nachname' => 'Fremd'],
            anschrift: ['strasse' => 'Nebenweg', 'hausnummer' => '1', 'plz' => '68161', 'ort' => 'Mannheim'], email: 'ben@example.org');

        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $an = $e->message->getTo();
            $this->mails[] = ['an' => $an === [] ? '' : $an[0]->getAddress(), 'betreff' => (string) $e->message->getSubject(), 'text' => (string) $e->message->getHtmlBody()];
        });
        $this->actingAs(app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1'), 'portal');
    }

    /**
     * @param  array<string, string>  $ueberschreiben
     * @return array<string, string>
     */
    private function eingabe(array $ueberschreiben = []): array
    {
        return $ueberschreiben + ['anschrift_id' => (string) $this->anschriftId($this->mia), 'strasse' => 'Seitenweg', 'hausnummer' => '12',
            'plz' => '68199', 'ort' => 'Mannheim', 'land' => 'DE', 'ab' => now()->toDateString()];
    }

    private function anschriftId(int $partner): int
    {
        return (int) DB::table('anschrift')->where('partner_id', $partner)->value('id');
    }

    private function aktuell(int $partner, ?string $tag = null): \stdClass
    {
        return DB::table('anschrift as a')->join('anschrift_zustand as z', 'z.anschrift_id', '=', 'a.id')
            ->where('a.partner_id', $partner)->whereRaw('z.gueltig @> ?::date', [$tag ?? now()->toDateString()])->first(['z.strasse', 'z.hausnummer', 'z.plz']) ?? $this->fail('Keine Anschrift am Stichtag');
    }

    #[Test]
    public function zeigt_die_aktuelle_anschrift(): void
    {
        $this->get('/portal/kontaktdaten')->assertOk()->assertSee('Hauptstraße')->assertDontSee('Nebenweg');
    }

    #[Test]
    public function aendert_die_anschrift_mit_protokoll_und_bestaetigung(): void
    {
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aenderungen_melden_an', now()->toDateString(), 'kasse@verein.example');
        });

        $this->post('/portal/kontaktdaten/anschrift', $this->eingabe())
            ->assertRedirect('/portal/kontaktdaten')->assertSessionHas('status');

        $this->assertSame('Seitenweg', $this->aktuell($this->mia)->strasse);
        // Die Vorgeschichte bleibt
        $this->assertSame('Hauptstraße', $this->aktuell($this->mia, '2020-06-01')->strasse);
        $eintrag = DB::table('aenderungsprotokoll')->where('tabelle', 'anschrift_zustand')->orderByDesc('lfd_nr')->first() ?? $this->fail('Kein Protokolleintrag');
        $this->assertSame('Portal', $eintrag->quelle);
        $this->assertSame('Anschrift im Portal geändert', $eintrag->vorgang);

        $an = array_column($this->mails, 'an');
        $this->assertContains('mia@example.org', $an);
        $this->assertContains('kasse@verein.example', $an);
        $this->assertStringContainsString('Seitenweg 12', $this->mails[0]['text']);
    }

    #[Test]
    public function eine_spaetere_aenderung_gilt_erst_ab_dem_tag(): void
    {
        $spaeter = now()->addDays(10)->toDateString();
        $this->post('/portal/kontaktdaten/anschrift', $this->eingabe(['ab' => $spaeter]))->assertRedirect('/portal/kontaktdaten');

        $this->assertSame('Hauptstraße', $this->aktuell($this->mia)->strasse);
        $this->assertSame('Seitenweg', $this->aktuell($this->mia, $spaeter)->strasse);
    }

    #[Test]
    public function rueckwirkend_geht_im_portal_nicht(): void
    {
        $this->from('/portal/kontaktdaten')->post('/portal/kontaktdaten/anschrift', $this->eingabe(['ab' => now()->subDay()->toDateString()]))
            ->assertSessionHasErrors('ab');
        $this->assertSame('Hauptstraße', $this->aktuell($this->mia)->strasse);
    }

    #[Test]
    public function eine_fremde_anschrift_laesst_sich_nicht_aendern(): void
    {
        $this->from('/portal/kontaktdaten')->post('/portal/kontaktdaten/anschrift', $this->eingabe(['anschrift_id' => (string) $this->anschriftId($this->ben)]))
            ->assertSessionHasErrors('strasse');
        $this->assertSame('Nebenweg', $this->aktuell($this->ben)->strasse);
    }

    #[Test]
    public function die_datenbank_schuetzt_fremde_daten_auch_ohne_den_dienst(): void
    {
        $user = (int) DB::table('benutzer_partner')->where('partner_id', $this->mia)->value('user_id');
        Kontext::benutzer($user);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('nur die eigenen Angaben');
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Portal, 'Test');
            DB::update("update anschrift_zustand set strasse = 'Gehackt' where anschrift_id = ?", [$this->anschriftId($this->ben)]);
        });
    }

    #[Test]
    public function die_datenbank_laesst_im_portal_keine_vergangenheit_aendern(): void
    {
        $user = (int) DB::table('benutzer_partner')->where('partner_id', $this->mia)->value('user_id');
        Kontext::benutzer($user);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Vergangenheit');
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Portal, 'Test');
            DB::delete('delete from anschrift_zustand where anschrift_id = ?', [$this->anschriftId($this->mia)]);
        });
    }

    #[Test]
    public function ohne_anschrift_entsteht_eine_wohnanschrift(): void
    {
        $neu = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Lea', 'nachname' => 'Ohne'], email: 'lea@example.org');
        $this->actingAs(app(Portalzugang::class)->registrieren($neu, 'lea@example.org', 'sehr-geheim-1'), 'portal');

        $this->post('/portal/kontaktdaten/anschrift', $this->eingabe(['anschrift_id' => '']))->assertRedirect('/portal/kontaktdaten');

        $this->assertSame('Seitenweg', $this->aktuell($neu)->strasse);
        $this->assertSame('wohnanschrift', DB::table('anschrift')->where('partner_id', $neu)->value('art'));
    }

    #[Test]
    public function abweichende_schreibweise_wird_erst_gefragt_und_dann_uebernommen(): void
    {
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis([['68199', 'Mannheim', 'Neckarau', 'Seitenweg', '10,12'], ['68199', 'Mannheim', 'Neckarau', 'Hauptstraße', '1']]);

        // Tippfehler in der Straße: Rückfrage, noch nichts geändert
        $this->post('/portal/kontaktdaten/anschrift', $this->eingabe(['strasse' => 'Seitenwek']))
            ->assertOk()->assertSee('Übernehmen')->assertSee('Seitenweg 12, 68199 Mannheim');
        $this->assertSame('Hauptstraße', $this->aktuell($this->mia)->strasse);

        $this->post('/portal/kontaktdaten/anschrift', $this->eingabe(['strasse' => 'Seitenwek', 'entscheidung' => 'vorschlag-0']))
            ->assertRedirect('/portal/kontaktdaten');
        $this->assertSame('Seitenweg', $this->aktuell($this->mia)->strasse);
        $this->assertStringContainsString('Vorschlag übernommen', (string) DB::table('aenderungsprotokoll')->where('tabelle', 'anschrift_zustand')->orderByDesc('lfd_nr')->value('kommentar'));
    }

    #[Test]
    public function das_mitglied_kann_die_eigene_schreibweise_behalten(): void
    {
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis([['68199', 'Mannheim', 'Neckarau', 'Seitenweg', '10,12'], ['68199', 'Mannheim', 'Neckarau', 'Hauptstraße', '1']]);

        $this->post('/portal/kontaktdaten/anschrift', $this->eingabe(['strasse' => 'Seitenwek', 'entscheidung' => 'eingabe']))->assertRedirect('/portal/kontaktdaten');
        $this->assertSame('Seitenwek', $this->aktuell($this->mia)->strasse);
        $this->assertStringContainsString('Eingabe bestätigt', (string) DB::table('aenderungsprotokoll')->where('tabelle', 'anschrift_zustand')->orderByDesc('lfd_nr')->value('kommentar'));
    }

    #[Test]
    public function ohne_geladenes_verzeichnis_geht_die_aenderung_ohne_pruefung_durch(): void
    {
        $this->adressverzeichnisEinschalten();

        $this->post('/portal/kontaktdaten/anschrift', $this->eingabe())->assertRedirect('/portal/kontaktdaten');
        $this->assertSame('Seitenweg', $this->aktuell($this->mia)->strasse);
    }

    #[Test]
    public function das_suchfeld_erscheint_nur_mit_eingeschalteter_adresspruefung(): void
    {
        $this->get('/portal/kontaktdaten')->assertOk()->assertDontSee('data-adresssuche', false);

        $this->adressverzeichnisEinschalten();
        $this->verzeichnis();
        $this->get('/portal/kontaktdaten')->assertOk()->assertSee('data-adresssuche', false)->assertSee('Anschrift suchen');
    }

    #[Test]
    public function vorschlaege_beim_tippen_kommen_ueber_fundus(): void
    {
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis([['68199', 'Mannheim', 'Neckarau', 'Seitenweg', '10,12'], ['68199', 'Mannheim', 'Neckarau', 'Hauptstraße', '1']]);

        $this->getJson('/portal/kontaktdaten/adressvorschlaege?suche='.urlencode('Seitenweg 12 Mannh'))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson([['text' => 'Seitenweg 12, 68199 Mannheim (Neckarau)',
                'felder' => ['strasse' => 'Seitenweg', 'hausnummer' => '12', 'plz' => '68199', 'ort' => 'Mannheim', 'land' => 'DE']]]);
    }

    #[Test]
    public function ohne_adresspruefung_oder_verzeichnis_gibt_es_keine_vorschlaege(): void
    {
        $this->getJson('/portal/kontaktdaten/adressvorschlaege?suche=Seitenweg')->assertOk()->assertExactJson([]);

        $this->adressverzeichnisEinschalten();
        $this->getJson('/portal/kontaktdaten/adressvorschlaege?suche=Seitenweg')->assertOk()->assertExactJson([]);
    }

    #[Test]
    public function vorschlaege_nur_angemeldet_und_mit_freigeschalteter_anschriftaenderung(): void
    {
        $this->adressverzeichnisEinschalten();
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.anschrift_aendern', now()->toDateString(), false);
        });
        $this->getJson('/portal/kontaktdaten/adressvorschlaege?suche=Seitenweg')->assertNotFound();

        auth('portal')->logout();
        $this->get('/portal/kontaktdaten/adressvorschlaege?suche=Seitenweg')->assertRedirect('/portal/anmelden');
    }
}
