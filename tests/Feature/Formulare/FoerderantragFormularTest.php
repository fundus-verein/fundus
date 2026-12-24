<?php

declare(strict_types=1);

namespace Tests\Feature\Formulare;

use App\Antraege\Antragsarten;
use App\Antraege\Antragsstatus;
use App\Dokumente\Dokumente;
use App\Filament\Seiten\PostUndDokumente\Formulareingangsliste;
use App\Formulare\Foerderantragsformular;
use App\Formulare\Formulareingaenge;
use App\Formulare\Formularschutz;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Öffentliches Formular „Förderantrag“: Absenden, Bestätigen, Spamschutz, Übernahme (Fachkonzept 13.3, 15.1, 15.4) */
final class FoerderantragFormularTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** @var list<array{an: string, text: string}> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('dokumente');
        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $an = $e->message->getTo();
            $this->mails[] = ['an' => $an === [] ? '' : $an[0]->getAddress(), 'text' => (string) $e->message->getHtmlBody()];
        });
        $this->parameter('formulare.foerderantrag_aktiv', true);
        $this->parameter('verein.impressum', "Förderverein Testschule e. V.\nMusterweg 1");
        $this->parameter('verein.datenschutzhinweise', 'Wir verarbeiten Ihre Angaben nur für den Antrag.');
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        DB::transaction(function () use ($schluessel, $wert): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen($schluessel, now()->toDateString(), $wert);
        });
    }

    /**
     * @param  array<string, mixed>  $ueberschreiben
     * @return array<string, mixed>
     */
    private function eingabe(array $ueberschreiben = []): array
    {
        return [
            'antragsteller_art' => 'organisation',
            'organisation' => 'Grundschule am Park',
            'vorname' => 'Carla',
            'nachname' => 'Lehrer',
            'email' => 'Carla.Lehrer@Example.org',
            'telefon' => '0621 123456',
            'strasse' => 'Parkweg', 'hausnummer' => '3', 'plz' => '68159', 'ort' => 'Mannheim',
            'antragsart_id' => app(Antragsarten::class)->id('projektfoerderung'),
            'titel' => 'Hochbeete für den Schulgarten',
            'beschreibung' => 'Vier Hochbeete für die Klassen 3 und 4.',
            'betrag' => '1.234,50',
            'zeitraum_ab' => '2027-04-01', 'zeitraum_bis' => '2027-06-30',
            'datenschutz' => '1',
            Formularschutz::FALLENFELD => '',
            ...$ueberschreiben,
        ];
    }

    /**
     * Das Formular „öffnen“ (Zeitstempel holen), kurz warten und absenden wie ein Mensch
     *
     * @param  array<string, mixed>  $ueberschreiben
     * @return TestResponse<Response>
     */
    private function absenden(array $ueberschreiben = []): TestResponse
    {
        $this->travel(10)->seconds();

        return $this->post('/formulare/foerderantrag', $this->eingabe([Formularschutz::ZEITFELD => $this->zeitstempel, ...$ueberschreiben]));
    }

    private string $zeitstempel = '';

    private function formularOeffnen(): void
    {
        $this->zeitstempel = Formularschutz::zeitstempel();
    }

    private function token(): string
    {
        $this->assertNotEmpty($this->mails, 'Es ging keine Mail raus');
        $letzte = array_slice($this->mails, -1)[0];
        $this->assertMatchesRegularExpression('#/formulare/bestaetigen/[A-Za-z0-9]{48}#', $letzte['text']);

        return substr(Str::after($letzte['text'], '/formulare/bestaetigen/'), 0, 48);
    }

    private function eingang(): \stdClass
    {
        return DB::table('formulareingang')->orderByDesc('id')->firstOrFail();
    }

    /** Absenden und bestätigen; zurück kommt die ID des Eingangs */
    /** @param  array<string, mixed>  $ueberschreiben */
    private function bestaetigterEingang(array $ueberschreiben = []): int
    {
        $this->formularOeffnen();
        $this->absenden($ueberschreiben)->assertRedirect(route('formulare.gesendet'));

        return (int) app(Formulareingaenge::class)->bestaetigen($this->token());
    }

    #[Test]
    public function ohne_schalter_oder_impressum_bleibt_das_formular_zu(): void
    {
        $this->get('/formulare/foerderantrag')->assertOk()->assertSee('Antrag absenden');

        $this->parameter('formulare.foerderantrag_aktiv', false);
        $this->get('/formulare/foerderantrag')->assertNotFound();

        $this->parameter('formulare.foerderantrag_aktiv', true);
        $this->parameter('verein.impressum', ' ');
        $this->get('/formulare/foerderantrag')->assertNotFound();
    }

    #[Test]
    public function impressum_und_datenschutz_zeigen_den_text_des_vereins(): void
    {
        $this->get('/formulare/impressum')->assertOk()->assertSee('Musterweg 1');
        $this->get('/formulare/datenschutz')->assertOk()->assertSee('nur für den Antrag');
        $this->get('/formulare/foerderantrag')->assertSee(route('formulare.impressum'), false)->assertSee(route('formulare.datenschutz'), false);
    }

    #[Test]
    public function absenden_speichert_unbestaetigt_und_schickt_den_link_ohne_dokument(): void
    {
        $this->formularOeffnen();
        $this->absenden()->assertRedirect(route('formulare.gesendet'));

        $eingang = $this->eingang();
        $this->assertSame('unbestaetigt', $eingang->status);
        $this->assertSame('carla.lehrer@example.org', $eingang->email, 'Adresse kleingeschrieben');
        $this->assertNull($eingang->dokument_id, 'Noch nichts beim Verein eingegangen');
        $this->assertSame('1234.50', json_decode($eingang->angaben, true)['betrag'], 'Betrag mit Komma wird zu Dezimalpunkt');
        $this->assertSame(0, DB::table('antrag')->count());
        $this->assertCount(1, $this->mails);
        $this->assertSame('carla.lehrer@example.org', $this->mails[0]['an']);
        $this->token();
    }

    #[Test]
    public function der_wert_der_angaben_und_der_hash_stehen_nicht_im_aenderungsprotokoll(): void
    {
        $this->formularOeffnen();
        $this->absenden();

        $json = (string) DB::table('aenderungsprotokoll')->where('tabelle', 'formulareingang')->orderByDesc('lfd_nr')->value('neu');
        $this->assertStringNotContainsString('Hochbeete', $json);
        $this->assertStringNotContainsString($this->eingang()->bestaetigung_hash, $json);
    }

    #[Test]
    public function fehlende_pflichtangaben_werden_gemeldet_und_nichts_gespeichert(): void
    {
        $this->formularOeffnen();
        $this->absenden(['titel' => '', 'datenschutz' => '', 'email' => 'keine-adresse'])
            ->assertSessionHasErrors(['titel', 'datenschutz', 'email']);

        $this->assertSame(0, DB::table('formulareingang')->count());
        $this->assertSame([], $this->mails);
    }

    #[Test]
    public function automaten_bekommen_dieselbe_antwort_aber_es_passiert_nichts(): void
    {
        // verstecktes Feld ausgefüllt
        $this->formularOeffnen();
        $this->absenden([Formularschutz::FALLENFELD => 'http://spam.example'])->assertRedirect(route('formulare.gesendet'));
        $this->assertSame(0, DB::table('formulareingang')->count());
        $this->assertSame([], $this->mails);
    }

    /** Audit 22.12.2026, N1: An der Zeit scheitern auch Menschen. Sie sehen das und behalten ihre Eingaben. */
    #[Test]
    public function zu_schnell_oder_zu_alt_abgeschickt_kommt_das_ausgefuellte_formular_zurueck(): void
    {
        $zurueck = function (array $zeit): string {
            $html = (string) $this->followingRedirects()->post('/formulare/foerderantrag', $this->eingabe($zeit))->assertOk()
                ->assertSee('Bitte noch einmal absenden:')->assertSee($this->eingabe()['titel'])->getContent();
            $this->assertSame(1, preg_match('/name="zeitstempel" value="([^"]+)"/', $html, $treffer));

            return $treffer[1] ?? '';
        };

        $zurueck([]);
        $zurueck([Formularschutz::ZEITFELD => 'gefaelscht']);
        $zurueck([Formularschutz::ZEITFELD => Formularschutz::zeitstempel()]);
        $alt = Formularschutz::zeitstempel();
        $this->travel(Formularschutz::HOECHSTSTUNDEN + 1)->hours();
        $neu = $zurueck([Formularschutz::ZEITFELD => $alt]);
        $this->assertSame(0, DB::table('formulareingang')->count());
        $this->assertSame([], $this->mails);

        // Der neue Stempel gilt sofort: Wer gleich noch einmal klickt, kommt durch
        $this->flushSession();
        $this->post('/formulare/foerderantrag', $this->eingabe([Formularschutz::ZEITFELD => $neu]))->assertRedirect(route('formulare.gesendet'));
        $this->assertSame(1, DB::table('formulareingang')->count());
    }

    #[Test]
    public function nach_einem_eingabefehler_zaehlt_die_zeit_weiter(): void
    {
        $this->formularOeffnen();
        $this->absenden(['titel' => ''])->assertSessionHasErrors(['titel']);
        preg_match('/name="zeitstempel" value="([^"]+)"/', (string) $this->get('/formulare/foerderantrag')->getContent(), $treffer);

        // Ein Feld verbessert und in derselben Sekunde wieder abgeschickt
        $this->post('/formulare/foerderantrag', $this->eingabe([Formularschutz::ZEITFELD => $treffer[1] ?? '']))->assertRedirect(route('formulare.gesendet'));
        $this->assertSame(1, DB::table('formulareingang')->count());
    }

    #[Test]
    public function abgelaufene_sitzung_gibt_das_ausgefuellte_formular_zurueck_statt_419(): void
    {
        // Laravel prüft das Formular-Token im Testlauf nicht; hier soll es das
        $this->app['env'] = 'production';
        $this->formularOeffnen();
        $this->absenden()->assertRedirect(url('/formulare/foerderantrag'))->assertSessionHasErrors([Formularschutz::ZEITFELD])
            ->assertSessionHasInput('titel', $this->eingabe()['titel']);
        $this->assertSame(0, DB::table('formulareingang')->count());
    }

    #[Test]
    public function je_adresse_gibt_es_hoechstens_drei_offene_eingaenge_und_keine_weitere_mail(): void
    {
        $this->formularOeffnen();
        // Die Route lässt je Absender nur 5 Anfragen in 10 Minuten zu: 4 hier, 1 unten
        for ($i = 0; $i < Formulareingaenge::HOECHSTENS_UNBESTAETIGT + 1; $i++) {
            $this->absenden()->assertRedirect(route('formulare.gesendet')); // die Antwort bleibt immer gleich
        }

        $this->assertSame(Formulareingaenge::HOECHSTENS_UNBESTAETIGT, DB::table('formulareingang')->count());
        $this->assertCount(Formulareingaenge::HOECHSTENS_UNBESTAETIGT, $this->mails, 'Ein Fremder kann kein Postfach fluten');

        // eine andere Adresse ist nicht betroffen
        $this->absenden(['email' => 'andere@example.org']);
        $this->assertSame(Formulareingaenge::HOECHSTENS_UNBESTAETIGT + 1, DB::table('formulareingang')->count());
    }

    #[Test]
    public function der_link_bestaetigt_erst_nach_dem_knopf_und_legt_ein_dokument_ab(): void
    {
        $this->formularOeffnen();
        $this->absenden();
        $token = $this->token();

        // Ein Mail-Programm, das den Link nur abruft, bestätigt nichts
        $this->get("/formulare/bestaetigen/{$token}")->assertOk()->assertSee('Bestätigen und absenden');
        $this->assertSame('unbestaetigt', $this->eingang()->status);

        $this->post("/formulare/bestaetigen/{$token}")->assertOk()->assertSee('eingegangen');

        $eingang = $this->eingang();
        $this->assertSame('bestaetigt', $eingang->status);
        $this->assertNotNull($eingang->bestaetigt_am);
        $dokument = DB::table('dokument')->where('id', $eingang->dokument_id)->sole();
        $this->assertSame('Portal', $dokument->eingangsweg);
        $this->assertSame('foerderantrag', $dokument->dokumentklasse);
        $version = DB::table('dokument_version')->where('dokument_id', $dokument->id)->sole();
        $xml = Dokumente::ablage()->get(Dokumente::ablagepfad($version->sha256));
        $this->assertIsString($xml);
        $this->assertStringContainsString('<titel>Hochbeete für den Schulgarten</titel>', $xml);
        $this->assertStringContainsString('<formularfassung>'.Foerderantragsformular::FASSUNG.'</formularfassung>', $xml);

        $this->assertSame(0, DB::table('antrag')->count(), 'Ein Eingang legt nie von selbst einen Antrag an');
        $this->assertSame(0, DB::table('partner')->where('id', '>', 0)->whereExists(fn ($q) => $q->select(DB::raw(1))->from('organisationsname as o')
            ->whereColumn('o.partner_id', 'partner.id')->where('o.name', 'Grundschule am Park'))->count(), 'Auch keinen Partner');

        // ein zweites Mal geht nicht
        $this->post("/formulare/bestaetigen/{$token}")->assertStatus(410);
    }

    #[Test]
    public function ein_abgelaufener_oder_unbekannter_link_bestaetigt_nichts(): void
    {
        $this->formularOeffnen();
        $this->absenden();
        $token = $this->token();

        $this->post('/formulare/bestaetigen/'.str_repeat('a', 48))->assertStatus(410);
        $this->travel(49)->hours();
        $this->post("/formulare/bestaetigen/{$token}")->assertStatus(410);
        $this->assertSame('unbestaetigt', $this->eingang()->status);

        $this->assertSame(1, app(Formulareingaenge::class)->aufraeumen(), 'Abgelaufene unbestätigte Eingänge werden gelöscht');
        $this->assertSame(0, DB::table('formulareingang')->count());
    }

    #[Test]
    public function aufraeumen_loescht_nur_abgelaufene_unbestaetigte(): void
    {
        $bestaetigt = $this->bestaetigterEingang();
        $this->formularOeffnen();
        $this->absenden(['email' => 'zweite@example.org']);
        $this->travel(3)->days();

        $this->assertSame(1, app(Formulareingaenge::class)->aufraeumen());
        $this->assertSame([$bestaetigt], DB::table('formulareingang')->pluck('id')->map(fn ($i): int => (int) $i)->all());
    }

    #[Test]
    public function die_datenbank_schuetzt_bestaetigte_eingaenge(): void
    {
        $id = $this->bestaetigterEingang();

        foreach ([
            ['delete from formulareingang where id = ?', 'nie gelöscht'],
            ["update formulareingang set email = 'x@example.org' where id = ?", 'nicht nachträglich geändert'],
            ["update formulareingang set angaben = '{}'::jsonb where id = ?", 'nicht nachträglich geändert'],
            ["update formulareingang set status = 'unbestaetigt', bestaetigt_am = null, dokument_id = null where id = ?", 'nicht nach'],
        ] as [$sql, $teil]) {
            try {
                DB::transaction(fn () => DB::statement($sql, [$id]));
                $this->fail("Sollte scheitern: {$sql}");
            } catch (QueryException $e) {
                $this->assertStringContainsString($teil, $e->getMessage());
            }
        }
    }

    #[Test]
    public function als_antrag_uebernehmen_legt_antragsteller_und_antrag_an(): void
    {
        $id = $this->bestaetigterEingang();

        $antragId = app(Formulareingaenge::class)->alsAntragUebernehmen($id, null, 'koerperschaft');

        $antrag = DB::table('antrag')->where('id', $antragId)->sole();
        $version = DB::table('antrag_version')->where('antrag_id', $antragId)->sole();
        $this->assertSame('Hochbeete für den Schulgarten', $version->titel);
        $this->assertSame('1234.50', $version->betrag);
        $this->assertSame(['organisationsname' => 'Grundschule am Park'],
            ['organisationsname' => DB::table('organisationsname')->where('partner_id', $antrag->antragsteller_id)->value('name')]);
        $this->assertSame(Antragsstatus::Eingereicht->value, DB::table('antrag_status')->where('antrag_id', $antragId)->orderByDesc('id')->value('status'));
        $this->assertStringContainsString('Carla Lehrer', (string) DB::table('antrag_notiz')->where('antrag_id', $antragId)->value('text'));
        $this->assertTrue(DB::table('dokument_bezug')->where('dokument_id', $this->eingang()->dokument_id)->where('partner_id', $antrag->antragsteller_id)->exists());

        $eingang = $this->eingang();
        $this->assertSame('uebernommen', $eingang->status);
        $this->assertSame($antragId, (int) $eingang->antrag_id);
        $this->assertNull($eingang->angaben, 'Die Kopie der Angaben wird gelöscht: Sie stehen im Dokument und im Antrag');

        $this->expectException(\DomainException::class);
        app(Formulareingaenge::class)->alsAntragUebernehmen($id, null, 'koerperschaft');
    }

    #[Test]
    public function ablehnen_braucht_einen_grund_und_loescht_die_angaben(): void
    {
        $id = $this->bestaetigterEingang();

        try {
            app(Formulareingaenge::class)->ablehnen($id, '  ');
            $this->fail('Ohne Grund geht es nicht');
        } catch (\DomainException) {
        }
        app(Formulareingaenge::class)->ablehnen($id, 'Spam');

        $eingang = $this->eingang();
        $this->assertSame('abgelehnt', $eingang->status);
        $this->assertSame('Spam', $eingang->abgelehnt_grund);
        $this->assertNull($eingang->angaben);
        $this->assertSame(0, DB::table('antrag')->count());

        // Die Liste der erledigten Eingänge zeigt den Grund (Abgleich „Daten ohne Anzeige“)
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Vorstand, '2020-01-01');
        $this->actingAs($user);
        Livewire::test(Formulareingangsliste::class)->filterTable('ansicht', 'erledigt')
            ->assertSee('abgelehnt')->assertSee('Abgelehnt')->assertSee('Spam');
    }

    #[Test]
    public function die_liste_zeigt_bestaetigte_eingaenge_und_uebernimmt_sie(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Vorstand, '2020-01-01');
        $this->actingAs($user);

        $id = $this->bestaetigterEingang();
        // ein unbestätigter Eingang ist für den Verein noch nicht eingegangen
        $this->formularOeffnen();
        $this->absenden(['email' => 'offen@example.org', 'titel' => 'Noch nicht bestätigt']);

        Livewire::test(Formulareingangsliste::class)
            ->assertSee('Hochbeete für den Schulgarten')
            ->assertDontSee('Noch nicht bestätigt')
            ->callAction(TestAction::make('antrag')->table((string) $id), ['antragsteller_art' => 'neu', 'empfaengerart' => 'koerperschaft']);

        $this->assertSame('uebernommen', DB::table('formulareingang')->where('id', $id)->value('status'));
    }

    #[Test]
    public function ohne_passendes_recht_ist_die_liste_gesperrt(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Datenschutz, '2020-01-01');
        $this->actingAs($user);

        $this->assertFalse(Formulareingangsliste::canAccess());
    }
}
