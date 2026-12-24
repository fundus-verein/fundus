<?php

declare(strict_types=1);

namespace Tests\Feature\Formulare;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Dokumente\Dokumente;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragsformular;
use App\Filament\Seiten\BeitraegeUndLastschrift\Kontoaenderungsliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\PostUndDokumente\Formulareingangsliste;
use App\Formulare\Formulareingaenge;
use App\Formulare\Formularschutz;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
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

/** Öffentliches Formular „Mitgliedsantrag“ mit Online-SEPA-Mandat (Fachkonzept 6.1, 8.1, 15.1, 15.4) */
final class MitgliedsantragFormularTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string IBAN = 'DE89370400440532013000';

    /** @var list<array{an: string, text: string}> */
    private array $mails = [];

    private string $zeitstempel = '';

    private int $mitgliedsart;

    private ?bool $mandat = null;

    private function mandatEinrichtenEinmal(): bool
    {
        $this->mandatEinrichten();

        return true;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('dokumente');
        Event::listen(MessageSent::class, function (MessageSent $e): void {
            $an = $e->message->getTo();
            $this->mails[] = ['an' => $an === [] ? '' : $an[0]->getAddress(), 'text' => (string) $e->message->getHtmlBody()];
        });
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Ordentlich', stimmberechtigt: true, beitragspflichtig: true, erlaubtFuer: 'person');
        $this->parameter('formulare.mitgliedsantrag_aktiv', true);
        $this->parameter('verein.impressum', "Förderverein Testschule e. V.\nMusterweg 1");
        $this->parameter('verein.datenschutzhinweise', 'Wir verarbeiten Ihre Angaben nur für den Antrag.');
        $this->parameter('mitgliedschaft.mindestalter', 18);
    }

    /** Der Verein trägt Gläubiger-ID und Namen bei der Bank ein; der Wortlaut hat eine Vorgabe */
    private function mandatEinrichten(): void
    {
        $this->parameter('lastschrift.glaeubiger_id', 'DE98ZZZ09999999999');
        $this->parameter('lastschrift.name_bei_bank', 'Förderverein Testschule');
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        DB::transaction(function () use ($schluessel, $wert): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Satzung (Test)');
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Satzung (Test)', kommentar: 'Test', heute: '2020-01-01');
        });
    }

    /**
     * @param  array<string, mixed>  $ueberschreiben
     * @return array<string, mixed>
     */
    private function eingabe(array $ueberschreiben = []): array
    {
        return [
            'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1985-06-15',
            'strasse' => 'Parkweg', 'hausnummer' => '3', 'plz' => '68159', 'ort' => 'Mannheim',
            'email' => 'Eva.Beispiel@Example.org', 'telefon' => '0621 123456',
            'mitgliedsart_id' => (string) $this->mitgliedsart,
            'satzung' => '1', 'datenschutz' => '1',
            Formularschutz::FALLENFELD => '',
            ...$ueberschreiben,
        ];
    }

    /** @return array<string, mixed> */
    private function mandatFelder(): array
    {
        $this->mandat ??= $this->mandatEinrichtenEinmal();

        return ['mandat' => '1', 'mandat_bestaetigung' => '1', 'kontoinhaber' => 'Eva Beispiel', 'iban' => 'DE89 3704 0044 0532 0130 00'];
    }

    /**
     * @param  array<string, mixed>  $ueberschreiben
     * @return TestResponse<Response>
     */
    private function absenden(array $ueberschreiben = []): TestResponse
    {
        $this->travel(10)->seconds();

        return $this->post('/formulare/mitgliedsantrag', $this->eingabe([Formularschutz::ZEITFELD => $this->zeitstempel, ...$ueberschreiben]));
    }

    private function formularOeffnen(): void
    {
        $this->zeitstempel = Formularschutz::zeitstempel();
    }

    private function token(): string
    {
        $this->assertNotEmpty($this->mails, 'Es ging keine Mail raus');
        $letzte = array_slice($this->mails, -1)[0];

        return substr(Str::after($letzte['text'], '/formulare/bestaetigen/'), 0, 48);
    }

    private function eingang(): \stdClass
    {
        return DB::table('formulareingang')->orderByDesc('id')->firstOrFail();
    }

    /** @param  array<string, mixed>  $ueberschreiben */
    private function bestaetigterEingang(array $ueberschreiben = []): int
    {
        $this->formularOeffnen();
        $this->absenden($ueberschreiben)->assertRedirect(route('formulare.gesendet'));

        return (int) app(Formulareingaenge::class)->bestaetigen($this->token());
    }

    #[Test]
    public function ohne_schalter_bleibt_das_formular_zu(): void
    {
        $this->get('/formulare/mitgliedsantrag')->assertOk()->assertSee('Antrag absenden');

        $this->parameter('formulare.mitgliedsantrag_aktiv', false);
        $this->get('/formulare/mitgliedsantrag')->assertNotFound();
    }

    #[Test]
    public function das_mandat_wird_nur_angeboten_wenn_der_verein_es_eingerichtet_hat(): void
    {
        $this->get('/formulare/mitgliedsantrag')->assertDontSee('Ich möchte den Beitrag per SEPA-Lastschrift zahlen');
        // Wer das Mandat trotzdem schickt (altes Formular im Browser), wird abgewiesen
        $this->formularOeffnen();
        $this->absenden(['mandat' => '1', 'mandat_bestaetigung' => '1', 'kontoinhaber' => 'Eva Beispiel', 'iban' => self::IBAN])
            ->assertSessionHasErrors(['mandat']);
        $this->assertSame(0, DB::table('formulareingang')->count());

        $this->mandatEinrichten();
        $this->get('/formulare/mitgliedsantrag')->assertSee('Ich möchte den Beitrag per SEPA-Lastschrift zahlen');
    }

    #[Test]
    public function ohne_mandat_wird_nichts_ueber_bankdaten_verlangt_oder_gespeichert(): void
    {
        $this->formularOeffnen();
        $this->absenden()->assertRedirect(route('formulare.gesendet'));

        $angaben = json_decode((string) $this->eingang()->angaben, true);
        $this->assertSame('eva.beispiel@example.org', $this->eingang()->email);
        $this->assertSame('1985-06-15', $angaben['geburtsdatum']);
        $this->assertArrayNotHasKey('iban', $angaben);
        $this->assertArrayNotHasKey('mandat', $angaben);
    }

    #[Test]
    public function nach_dem_bestaetigungslink_geht_die_eingangsbestaetigung_hinaus(): void
    {
        // Anlass „antrag_eingang“ steht auf „automatisch“ (Fachkonzept 11.3): Systemmail an die Adresse aus dem Formular
        $this->bestaetigterEingang();
        $this->assertCount(2, $this->mails);
        $this->assertSame('eva.beispiel@example.org', $this->mails[1]['an']);
        $this->assertStringContainsString('Er ist bei uns eingegangen und liegt dem Vorstand zur Entscheidung vor', $this->mails[1]['text']);
        $this->assertStringNotContainsString('/formulare/bestaetigen/', $this->mails[1]['text']);
    }

    #[Test]
    public function ohne_eingangsbestaetigung_bleibt_es_beim_bestaetigungslink(): void
    {
        $this->parameter('kommunikation.anlass_antrag_eingang', 'aus');
        $this->bestaetigterEingang();
        $this->assertCount(1, $this->mails);
    }

    #[Test]
    public function mindestalter_und_pflichtangaben_werden_geprueft(): void
    {
        $this->formularOeffnen();
        $this->absenden(['geburtsdatum' => now()->subYears(17)->toDateString()])->assertSessionHasErrors(['geburtsdatum']);
        $this->absenden(['satzung' => '', 'datenschutz' => '', 'vorname' => ''])->assertSessionHasErrors(['satzung', 'datenschutz', 'vorname']);
        $this->absenden(['mitgliedsart_id' => '999999'])->assertSessionHasErrors(['mitgliedsart_id']);

        $this->assertSame(0, DB::table('formulareingang')->count());
        $this->assertSame([], $this->mails);
    }

    /** Audit 22.12.2026, N5: „Ehrenmitglied“ stand zur Wahl und war vorgewählt */
    #[Test]
    public function zur_wahl_stehen_nur_freigegebene_arten_und_keine_ist_vorgewaehlt(): void
    {
        $arten = app(Mitgliedsarten::class);
        $ehren = $arten->anlegen('2020-01-01', 'Ehrenmitglied', stimmberechtigt: true, beitragspflichtig: false, erlaubtFuer: 'person', imAntragWaehlbar: false);
        $arten->anlegen('2020-01-01', 'Firma', stimmberechtigt: true, beitragspflichtig: true, erlaubtFuer: 'organisation');

        // Nur eine Art übrig: kein Feld, und der Antrag geht ohne Angabe durch
        $this->get('/formulare/mitgliedsantrag')->assertOk()->assertDontSee('Ehrenmitglied')->assertDontSee('Firma')
            ->assertDontSee('name="mitgliedsart_id"', false)->assertSee('Sie beantragen die Mitgliedschaft als');
        $this->formularOeffnen();
        $this->absenden(['mitgliedsart_id' => ''])->assertRedirect(route('formulare.gesendet'));
        $this->assertSame((string) $this->mitgliedsart, json_decode((string) $this->eingang()->angaben, true)['mitgliedsart_id']);
        // Auch von Hand geschickt nicht
        $this->absenden(['mitgliedsart_id' => (string) $ehren])->assertSessionHasErrors(['mitgliedsart_id']);
        $this->flushSession();

        $arten->anlegen('2020-01-01', 'Fördermitglied', stimmberechtigt: false, beitragspflichtig: true);
        $html = (string) $this->get('/formulare/mitgliedsantrag')->assertSee('Bitte wählen')->assertSee('Fördermitglied')->getContent();
        $this->assertDoesNotMatchRegularExpression('/<option[^>]*selected/', $html);
        $this->formularOeffnen();
        $this->absenden(['mitgliedsart_id' => ''])->assertSessionHasErrors(['mitgliedsart_id']);
    }

    #[Test]
    public function ohne_freigegebene_art_verweist_die_seite_an_den_verein(): void
    {
        app(Mitgliedsarten::class)->fortschreiben($this->mitgliedsart, '2020-01-01', ['im_antrag_waehlbar' => false], kommentar: 'Test');
        $this->get('/formulare/mitgliedsantrag')->assertOk()->assertSee('Zurzeit können Sie die Mitgliedschaft hier nicht beantragen')->assertDontSee('Antrag absenden');
    }

    #[Test]
    public function beim_mandat_muss_der_wortlaut_bestaetigt_und_die_iban_gueltig_sein(): void
    {
        $this->formularOeffnen();
        $this->absenden([...$this->mandatFelder(), 'mandat_bestaetigung' => ''])->assertSessionHasErrors(['mandat_bestaetigung']);
        $this->absenden([...$this->mandatFelder(), 'iban' => 'DE89370400440532013001'])->assertSessionHasErrors(['iban']);
        $this->absenden([...$this->mandatFelder(), 'kontoinhaber' => ''])->assertSessionHasErrors(['kontoinhaber']);

        $this->assertSame(0, DB::table('formulareingang')->count());
    }

    #[Test]
    public function bankdaten_kommen_nicht_zurueck_ins_formular_und_nicht_ins_protokoll(): void
    {
        $this->formularOeffnen();
        $antwort = $this->absenden([...$this->mandatFelder(), 'strasse' => '']);
        $antwort->assertSessionHasErrors(['strasse']);
        $antwort->assertSessionMissing('_old_input.iban');

        // Auch wer zu schnell absendet, findet seine Bankdaten nicht in der Sitzung wieder (N1, Audit 22.12.2026)
        $this->flushSession();
        $this->post('/formulare/mitgliedsantrag', $this->eingabe([Formularschutz::ZEITFELD => Formularschutz::zeitstempel(), ...$this->mandatFelder()]))
            ->assertSessionHasErrors([Formularschutz::ZEITFELD])->assertSessionMissing('_old_input.iban')->assertSessionHasInput('vorname', 'Eva');
        $this->followingRedirects()->post('/formulare/mitgliedsantrag', $this->eingabe($this->mandatFelder()))->assertSee('Bitte tragen Sie sie noch einmal ein.');

        $this->absenden($this->mandatFelder())->assertRedirect(route('formulare.gesendet'));
        $json = (string) DB::table('aenderungsprotokoll')->where('tabelle', 'formulareingang')->orderByDesc('lfd_nr')->value('neu');
        $this->assertStringNotContainsString('DE89', $json);
        $this->assertStringNotContainsString('Beispiel', $json);
    }

    #[Test]
    public function die_bestaetigung_legt_die_beitrittserklaerung_ohne_bankdaten_und_ein_eigenes_mandat_dokument_ab(): void
    {
        $id = $this->bestaetigterEingang($this->mandatFelder());

        $eingang = DB::table('formulareingang')->where('id', $id)->sole();
        $this->assertNotNull($eingang->dokument_id);
        $this->assertNotNull($eingang->mandat_dokument_id);

        $beitritt = DB::table('dokument')->where('id', $eingang->dokument_id)->sole();
        $mandat = DB::table('dokument')->where('id', $eingang->mandat_dokument_id)->sole();
        $this->assertSame('beitrittserklaerung', $beitritt->dokumentklasse);
        $this->assertSame('sepa_mandat', $mandat->dokumentklasse);
        $this->assertSame('Portal', $beitritt->eingangsweg);

        $xml = fn (int $dokumentId): string => (string) Dokumente::ablage()->get(Dokumente::ablagepfad(
            (string) DB::table('dokument_version')->where('dokument_id', $dokumentId)->value('sha256')));
        $this->assertStringContainsString('<nachname>Beispiel</nachname>', $xml((int) $beitritt->id));
        $this->assertStringNotContainsString('DE89', $xml((int) $beitritt->id));
        $this->assertStringContainsString(self::IBAN, $xml((int) $mandat->id));
        $this->assertStringContainsString('DE98ZZZ09999999999', $xml((int) $mandat->id));
        $this->assertStringContainsString('Online-Mitgliedsantrag vom', $xml((int) $mandat->id));

        $this->assertSame(0, DB::table('mitgliedschaft')->count(), 'Ein Eingang legt nie von selbst eine Mitgliedschaft an');
    }

    #[Test]
    public function ohne_mandat_gibt_es_nur_ein_dokument(): void
    {
        $id = $this->bestaetigterEingang();

        $this->assertNull(DB::table('formulareingang')->where('id', $id)->value('mandat_dokument_id'));
    }

    #[Test]
    public function die_datenbank_haelt_das_mandat_dokument_fest(): void
    {
        $id = $this->bestaetigterEingang($this->mandatFelder());

        try {
            DB::transaction(fn () => DB::statement('update formulareingang set mandat_dokument_id = null where id = ?', [$id]));
            $this->fail('Sollte scheitern');
        } catch (QueryException $e) {
            $this->assertStringContainsString('bleiben, wie sie waren', $e->getMessage());
        }
    }

    #[Test]
    public function als_aufnahmeantrag_uebernehmen_legt_partner_mitgliedschaft_und_mandat_an(): void
    {
        $id = $this->bestaetigterEingang($this->mandatFelder());

        $mitgliedschaftId = app(Formulareingaenge::class)->alsMitgliedUebernehmen($id, null, true);

        $eingang = DB::table('formulareingang')->where('id', $id)->sole();
        $this->assertSame('uebernommen', $eingang->status);
        $this->assertSame($mitgliedschaftId, (int) $eingang->mitgliedschaft_id);
        $this->assertNull($eingang->angaben, 'Die Kopie der Angaben wird gelöscht');

        $this->assertSame((int) $eingang->partner_id, (int) DB::table('mitgliedschaft')->where('id', $mitgliedschaftId)->value('partner_id'));
        $mandat = DB::table('sepa_mandat')->where('partner_id', $eingang->partner_id)->sole();
        $this->assertSame('online', $mandat->erteilungsweg);
        $this->assertSame((int) $eingang->mandat_dokument_id, (int) $mandat->dokument_id);
        $this->assertStringContainsString('Online-Mitgliedsantrag vom', (string) $mandat->mandatstext_fassung);
        $this->assertTrue(DB::table('dokument_bezug')->where('dokument_id', $eingang->dokument_id)->where('partner_id', $eingang->partner_id)->exists());

        $this->expectException(\DomainException::class);
        app(Formulareingaenge::class)->alsMitgliedUebernehmen($id, null, true);
    }

    #[Test]
    public function ein_mandat_laesst_sich_nur_uebernehmen_wenn_der_antrag_eines_enthaelt(): void
    {
        $id = $this->bestaetigterEingang();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('kein Lastschriftmandat');
        app(Formulareingaenge::class)->alsMitgliedUebernehmen($id, null, true);
    }

    #[Test]
    public function ohne_mandat_oder_mit_vorhandenem_partner_wird_nur_die_mitgliedschaft_angelegt(): void
    {
        $id = $this->bestaetigterEingang();
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => 'Beispiel'], '1985-06-15');

        app(Formulareingaenge::class)->alsMitgliedUebernehmen($id, $partner, false);

        $this->assertSame($partner, (int) DB::table('formulareingang')->where('id', $id)->value('partner_id'));
        $this->assertSame(0, DB::table('sepa_mandat')->where('partner_id', $partner)->count());
    }

    #[Test]
    public function ablehnen_loescht_die_angaben_und_laesst_beide_dokumente_stehen(): void
    {
        $id = $this->bestaetigterEingang($this->mandatFelder());

        app(Formulareingaenge::class)->ablehnen($id, 'Dublette');

        $eingang = DB::table('formulareingang')->where('id', $id)->sole();
        $this->assertSame('abgelehnt', $eingang->status);
        $this->assertNull($eingang->angaben);
        $this->assertSame(2, DB::table('dokument')->whereIn('id', [$eingang->dokument_id, $eingang->mandat_dokument_id])->count());
        $this->assertSame(0, DB::table('sepa_mandat')->count());
    }

    #[Test]
    public function bei_freiem_beitragsmodell_gilt_der_mindestbeitrag_der_mitgliedsart(): void
    {
        $this->parameter('beitrag.modell', 'frei');
        $vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($vorsitz, Rolle::Vorsitz);
        $zweite = $this->mitZweitemFaktor($this->konto('Zweite'));
        $this->aktiveRolle($zweite, Rolle::Vorsitz);
        $art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Jahresbeitrag');
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($vorsitz->id, $art, $this->mitgliedsart, '2020-01-01', '10.22', '24.00', 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($zweite->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }

        $this->get('/formulare/mitgliedsantrag')->assertSee('10,22');
        $this->formularOeffnen();
        $this->absenden(['jahresbeitrag' => ''])->assertSessionHasErrors(['jahresbeitrag']);
        $this->absenden(['jahresbeitrag' => '5,00'])->assertSessionHasErrors(['jahresbeitrag']);
        $this->absenden(['jahresbeitrag' => '24,00'])->assertRedirect(route('formulare.gesendet'));

        $this->assertSame('24.00', json_decode((string) $this->eingang()->angaben, true)['jahresbeitrag']);
    }

    #[Test]
    public function die_liste_uebernimmt_einen_mitgliedsantrag_und_zeigt_keine_bankdaten(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung, '2020-01-01');
        $this->actingAs($user);

        $id = $this->bestaetigterEingang($this->mandatFelder());

        Livewire::test(Formulareingangsliste::class)
            ->assertSee('Mitgliedsantrag')
            ->assertSee('Beispiel')
            ->assertDontSee(self::IBAN)
            ->callAction(TestAction::make('mitglied')->table((string) $id), ['person' => 'neu', 'mandat' => false]);

        $this->assertSame('uebernommen', DB::table('formulareingang')->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('sepa_mandat')->count(), 'Ohne den Schalter wird kein Mandat angelegt');
    }

    /** Audit 22.12.2026, N2: Ohne Recht auf Bankdaten ging das Mandat bisher unter */
    #[Test]
    public function das_mandat_wartet_auf_die_kasse_wenn_es_bei_der_uebernahme_nicht_entsteht(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse, '2020-01-01');

        $id = $this->bestaetigterEingang([...$this->mandatFelder(), 'kontoinhaber' => 'Otto Beispiel']);
        $this->actingAs($schrift);
        Livewire::test(Formulareingangsliste::class)
            ->callAction(TestAction::make('mitglied')->table((string) $id), ['person' => 'neu'])
            ->assertNotified('Aufnahmeantrag angelegt')
            ->assertRedirect(PartnerAnsicht::getUrl(['partner' => DB::table('formulareingang')->where('id', $id)->value('partner_id')]));

        // Das Dokument hängt an der Person, die Bankdaten warten verschlüsselt auf die Kasse
        $eingang = DB::table('formulareingang')->where('id', $id)->sole();
        $this->assertTrue(DB::table('dokument_bezug')->where('dokument_id', $eingang->mandat_dokument_id)->where('partner_id', $eingang->partner_id)->exists());
        $antrag = DB::table('bankverbindung_aenderung')->where('formulareingang_id', $id)->sole();
        $this->assertSame('offen', $antrag->status);
        $this->assertStringNotContainsString(self::IBAN, (string) $antrag->angaben);
        $this->assertSame(0, DB::table('sepa_mandat')->count());

        // Eine Vereinbarung ohne Mandat, die in der Zwischenzeit entstanden ist, bekommt es bei der Übernahme
        $beitragsart = app(Beitragsarten::class)->anlegen('2020-01-01', 'Mitgliedsbeitrag', 'regelmaessig');
        $art = (int) DB::table('mitgliedschaft_mitgliedsart')->where('mitgliedschaft_id', $eingang->mitgliedschaft_id)->value('mitgliedsart_id');
        $saetze = app(Beitragssaetze::class);
        $antragsteller = $this->mitZweitemFaktor($this->konto('Vorsitz eins'));
        $this->aktiveRolle($antragsteller, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($antragsteller);
        if ($saetze->festlegen((int) $antragsteller->id, $beitragsart, $art, '2020-01-01', '10.00', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz zwei'));
            $this->aktiveRolle($vorsitz, Rolle::Vorsitz, '2020-01-01');
            $this->actingAs($vorsitz);
            $saetze->umsetzen((int) $vorsitz->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
        $vereinbarung = app(Beitragsvereinbarungen::class)->vereinbaren((int) $eingang->mitgliedschaft_id, $beitragsart, now()->toDateString(),
            ['jahresbetrag' => null, 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift', 'sepa_mandat_id' => null, 'befreiungsgrund' => null]);

        $this->actingAs($kasse);
        $aufgabe = fn (): int => collect(Arbeitslisten::fuer((int) $kasse->id))->firstWhere('titel', 'Mandat aus Online-Antrag anlegen')['anzahl'] ?? -1;
        $this->assertSame(1, $aufgabe());
        $mails = count($this->mails);
        Livewire::test(Kontoaenderungsliste::class)->assertSee('Online-Antrag')->assertSee('Beispiel')
            ->callAction(TestAction::make('uebernehmen')->table((string) $antrag->id))->assertNotified('Übernommen');

        $mandat = DB::table('sepa_mandat')->where('partner_id', $eingang->partner_id)->sole();
        $this->assertSame((int) $eingang->mandat_dokument_id, (int) $mandat->dokument_id);
        $this->assertSame('online', $mandat->erteilungsweg);
        $this->assertSame('Otto Beispiel', DB::table('bankverbindung_zustand')->value('kontoinhaber'));
        $this->assertSame((int) $mandat->id, (int) app(Beitragsvereinbarungen::class)->am($vereinbarung, now()->toDateString())?->sepa_mandat_id);
        $this->assertNull(DB::table('bankverbindung_aenderung')->where('id', $antrag->id)->value('angaben'));
        $this->assertSame(0, $aufgabe());
        $this->assertCount($mails, $this->mails, 'Keine Meldung „im Mitgliederportal“ an jemanden, der kein Portal kennt');
    }

    #[Test]
    public function wird_die_aufnahme_abgelehnt_erledigt_sich_das_wartende_mandat(): void
    {
        $this->actingAs($this->konto('Testperson'));
        $id = $this->bestaetigterEingang($this->mandatFelder());
        $mitgliedschaft = app(Formulareingaenge::class)->alsMitgliedUebernehmen($id, null, false);

        app(Mitgliederverwaltung::class)->ablehnen($mitgliedschaft, now()->toDateString());

        $antrag = DB::table('bankverbindung_aenderung')->where('formulareingang_id', $id)->sole();
        $this->assertSame(['abgelehnt', 'Der Aufnahmeantrag wurde abgelehnt.', null], [$antrag->status, $antrag->abgelehnt_grund, $antrag->angaben]);
    }

    #[Test]
    public function der_beitragswunsch_ist_in_der_vereinbarung_vorbelegt(): void
    {
        $beitragsart = app(Beitragsarten::class)->anlegen('2020-01-01', 'Mitgliedsbeitrag', 'regelmaessig');
        $vorbelegt = function (array $eingabe) use ($beitragsart): array {
            $id = $this->bestaetigterEingang($eingabe);
            $m = app(Formulareingaenge::class)->alsMitgliedUebernehmen($id, null, false);

            return array_intersect_key(Beitragsformular::vorbelegungNeu($m, $beitragsart, (int) DB::table('mitgliedschaft')->where('id', $m)->value('partner_id'), now()->toDateString()),
                ['jahresbetrag' => 1, 'zahlweise' => 1]);
        };

        $this->assertSame(['jahresbetrag' => '36,50', 'zahlweise' => 'ueberweisung'], $vorbelegt(['jahresbeitrag' => '36,50']));
        $this->assertSame(['jahresbetrag' => '40', 'zahlweise' => 'lastschrift'], $vorbelegt([...$this->mandatFelder(), 'jahresbeitrag' => '40']));
    }

    #[Test]
    public function die_mitgliederverwaltung_sieht_die_liste_wegen_der_mitgliedsantraege(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung, '2020-01-01');
        $this->actingAs($user);

        $this->assertTrue(Formulareingangsliste::canAccess(), 'Die Mitgliederverwaltung sieht die Liste jetzt (Mitgliedsanträge)');
    }
}
