<?php

declare(strict_types=1);

namespace Tests\Feature\Schnittstellen;

use App\Antraege\Antraege;
use App\Antraege\Antragsstatus;
use App\Filament\Seiten\PostUndDokumente\Formulareingangsliste;
use App\Filament\Seiten\Verwaltung\Schnittstellenliste;
use App\Formulare\Formulareingaenge;
use App\Schnittstellen\Beschlussuebernahme;
use App\Schnittstellen\Foerderantragsformat;
use App\Schnittstellen\Schnittstellen;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vorstand\Aemter;
use App\Vorstand\Besetzungen;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\RechtFehlt;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Vorstand\MitMitgliedern;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Schnittstelle für bewilligte Förderanträge einer Förderideen-Plattform (Fachkonzept 13.3, 13.7; 2.12.2026) */
final class FoerderantragSchnittstelleTest extends TestCase
{
    use DatabaseTransactions;
    use MitMitgliedern;
    use MitRollen;

    private const string IBAN = 'DE89370400440532013000';

    private int $schnittstelle;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->travelTo('2026-12-02 10:00');
        $this->anmelden(Rolle::Vorsitz);
        $this->schnittstelle = app(Schnittstellen::class)->anlegen('Förderideen-Plattform');
        $this->token = app(Schnittstellen::class)->token($this->schnittstelle);
        auth()->logout();

        $vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        $beisitz = app(Aemter::class)->anlegen($vorstand, '2020-01-01', 'Beisitz', false, true, false);
        foreach (['Anna', 'Ben', 'Cem'] as $vorname) {
            $partner = $this->mitgliedAnlegen($vorname, 'Vorstand');
            app(Besetzungen::class)->besetzen($beisitz, $partner, '2024-01-01');
        }
    }

    /**
     * @param  array<string, mixed>  $ueberschreiben  Punkt-Schlüssel wie „beschluss.ergebnis“
     * @return array<string, mixed>
     */
    private function antrag(array $ueberschreiben = []): array
    {
        $antrag = [
            'schema' => Foerderantragsformat::SCHEMA,
            'externe_id' => '2026-K7M2-Q4TX',
            'antragsart' => 'sachfoerderung',
            'titel' => 'Zwei Mikroskope für die Biologie-AG',
            'beschreibung' => 'Zwei zusätzliche Mikroskope für AG und Unterricht.',
            'begruendung' => 'Die AG wächst.',
            'eingegangen_am' => '2026-07-21',
            'antragsteller' => ['name' => 'Testgymnasium, Fachschaft Biologie', 'empfaengerart' => 'koerperschaft', 'ort' => 'Mannheim'],
            'ansprechpartner' => ['vorname' => 'Rita', 'nachname' => 'Lehrkraft', 'email' => 'Rita.Lehrkraft@example.org', 'rolle' => 'lehrkraft'],
            'betrag_beantragt' => '1240.00',
            'beschluss' => ['ergebnis' => 'bewilligt', 'betrag' => '1240.00', 'gefasst_am' => '2026-12-01', 'verfahren' => 'umlauf',
                'stimmen' => ['ja' => 3, 'nein' => 0, 'enthaltung' => 0, 'stimmberechtigt' => 3]],
            'auszahlung' => ['weg' => 'ueberweisung', 'kontoinhaber' => 'Stadt Mannheim', 'iban' => 'DE89 3704 0044 0532 0130 00', 'verwendungszweck' => 'Testgymnasium Biologie'],
        ];
        foreach ($ueberschreiben as $pfad => $wert) {
            data_set($antrag, $pfad, $wert);
        }

        return $antrag;
    }

    /**
     * @param  array<string, mixed>  $antrag
     * @return TestResponse<Response>
     */
    private function senden(array $antrag, ?string $token = null): TestResponse
    {
        return $this->postJson('/portal/api/v1/foerderantraege', $antrag, ['Authorization' => 'Bearer '.($token ?? $this->token)]);
    }

    private function eingang(): \stdClass
    {
        return DB::table('formulareingang')->where('schnittstelle_id', $this->schnittstelle)->orderByDesc('id')->first() ?? throw new \RuntimeException('Kein Eingang');
    }

    #[Test]
    public function ohne_gueltiges_token_geht_nichts(): void
    {
        $this->postJson('/portal/api/v1/foerderantraege', $this->antrag())->assertStatus(401)->assertHeader('WWW-Authenticate');
        $this->senden($this->antrag(), 'fundus_falsch')->assertStatus(401);
        $this->getJson('/portal/api/v1/foerderantraege/2026-K7M2-Q4TX?token='.$this->token)->assertStatus(401);

        app(Schnittstellen::class)->sperren($this->schnittstelle, 'Test');
        $this->senden($this->antrag())->assertStatus(403);
        $this->assertSame(0, DB::table('formulareingang')->where('schnittstelle_id', $this->schnittstelle)->count());
    }

    #[Test]
    public function nur_erlaubte_adressen(): void
    {
        app(Schnittstellen::class)->adressenAendern($this->schnittstelle, ['203.0.113.0/24']);
        $this->senden($this->antrag())->assertStatus(403);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);
        $this->senden($this->antrag())->assertStatus(201);

        $this->expectException(\DomainException::class);
        app(Schnittstellen::class)->adressenAendern($this->schnittstelle, ['203.0.113.5/24']);
    }

    #[Test]
    public function token_steht_verschluesselt_und_nie_im_protokoll(): void
    {
        $zeile = DB::table('schnittstelle')->where('id', $this->schnittstelle)->sole();
        $this->assertStringStartsWith(Schnittstellen::PRAEFIX, $this->token);
        $this->assertNotSame($this->token, $zeile->token);
        $this->assertSame(hash('sha256', $this->token), $zeile->token_hash);
        $this->assertSame(0, DB::table('aenderungsprotokoll')->where('tabelle', 'schnittstelle')
            ->where(fn ($query) => $query->where('neu', 'like', '%'.$this->token.'%')->orWhere('neu', 'like', '%'.$zeile->token_hash.'%'))->count());
        // Anzeigen steht im Zugriffsprotokoll
        $this->assertTrue(DB::table('zugriffsprotokoll')->where('gegenstand', 'like', '%Förderideen-Plattform%')->exists());

        // Aufrufe schreiben „zuletzt benutzt“, aber nicht ins Änderungsprotokoll
        $vorher = DB::table('aenderungsprotokoll')->where('tabelle', 'schnittstelle')->count();
        $this->getJson('/portal/api/v1/antragsarten', ['Authorization' => 'Bearer '.$this->token])->assertOk()
            ->assertJsonFragment(['schluessel' => 'sachfoerderung']);
        $this->assertNotNull(DB::table('schnittstelle')->where('id', $this->schnittstelle)->value('zuletzt_am'));
        $this->assertSame($vorher, DB::table('aenderungsprotokoll')->where('tabelle', 'schnittstelle')->count());
    }

    #[Test]
    public function bewilligter_antrag_landet_im_eingangskorb(): void
    {
        $this->senden($this->antrag())->assertStatus(201)->assertJson(['externe_id' => '2026-K7M2-Q4TX', 'stand' => 'eingegangen']);

        $e = $this->eingang();
        $this->assertSame('bestaetigt', $e->status);
        $this->assertSame('foerderantrag', $e->art);
        $this->assertSame('rita.lehrkraft@example.org', $e->email);
        $this->assertNull($e->bestaetigung_hash);
        $this->assertNotNull($e->dokument_id);
        $this->assertSame('Schnittstelle', DB::table('dokument')->where('id', $e->dokument_id)->value('eingangsweg'));
        // Die IBAN steht in den Angaben nur verschlüsselt
        $this->assertStringNotContainsString(self::IBAN, (string) $e->angaben);
        $angaben = Iban::inAngabenEntschluesseln(json_decode((string) $e->angaben, true));
        $this->assertSame(self::IBAN, $angaben['iban']);
        $this->assertSame("Zwei zusätzliche Mikroskope für AG und Unterricht.\n\nBegründung:\nDie AG wächst.", $angaben['beschreibung']);
        // Keine Fachdaten: Antrag erst durch die Übernahme
        $this->assertSame(0, DB::table('antrag')->count());
        $this->assertSame('Schnittstelle', DB::table('aenderungsprotokoll')->where('tabelle', 'formulareingang')->where('datensatz', (string) $e->id)->value('quelle'));
    }

    #[Test]
    public function wiederholung_ist_harmlos_anderer_inhalt_nicht(): void
    {
        $this->senden($this->antrag())->assertStatus(201);
        // Andere Reihenfolge der Schlüssel, gleicher Inhalt
        $this->senden(array_reverse($this->antrag(), true))->assertStatus(200)->assertJson(['stand' => 'eingegangen']);
        $this->assertSame(1, DB::table('formulareingang')->where('schnittstelle_id', $this->schnittstelle)->count());

        $this->senden($this->antrag(['beschluss.betrag' => '1200.00', 'beschluss.ergebnis' => 'teilbewilligt']))->assertStatus(409);

        // Nach einer Ablehnung darf die Plattform berichtigt neu schicken
        $this->anmelden(Rolle::Vorsitz);
        app(Formulareingaenge::class)->ablehnen((int) $this->eingang()->id, 'IBAN gehört nicht dem Schulträger');
        $this->getJson('/portal/api/v1/foerderantraege/2026-K7M2-Q4TX', ['Authorization' => 'Bearer '.$this->token])
            ->assertOk()->assertJson(['stand' => 'abgewiesen', 'grund' => 'IBAN gehört nicht dem Schulträger']);
        $this->senden($this->antrag(['auszahlung.iban' => 'DE02120300000000202051']))->assertStatus(201);
        $this->getJson('/portal/api/v1/foerderantraege/2026-K7M2-Q4TX', ['Authorization' => 'Bearer '.$this->token])->assertJson(['stand' => 'eingegangen']);
    }

    #[Test]
    public function falsche_angaben_werden_abgewiesen(): void
    {
        $faelle = [
            'beschluss.ergebnis' => ['beschluss.ergebnis' => 'abgelehnt'],
            'ansprechpartner.rolle' => ['ansprechpartner.rolle' => 'schueler'],
            'auszahlung.iban' => ['auszahlung.iban' => 'DE00123456780000000000'],
            'schema' => ['schema' => 'fundus.foerderantrag/9'],
            'antragsart' => ['antragsart' => 'gibtsnicht'],
            'beschluss.stimmen' => ['beschluss.stimmen.ja' => 4],
            'beschluss.betrag' => ['beschluss.betrag' => '1500.00'],
        ];
        foreach ($faelle as $feld => $aenderung) {
            $antwort = $this->senden($this->antrag($aenderung))->assertStatus(422);
            $this->assertNotEmpty($antwort->json('fehler')[$feld] ?? null, "Fehler zu {$feld} erwartet: ".$antwort->getContent());
        }
        $this->senden(['kein' => 'antrag'])->assertStatus(422);
        $this->assertSame(0, DB::table('formulareingang')->where('schnittstelle_id', $this->schnittstelle)->count());
    }

    #[Test]
    public function anlagen_kommen_mit_und_werden_am_inhalt_geprueft(): void
    {
        $pdf = UploadedFile::fake()->createWithContent('Angebot.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $antrag = $this->antrag(['anlagen' => [['name' => 'Angebot.pdf', 'sha256' => hash('sha256', (string) $pdf->getContent())]]]);
        $this->post('/portal/api/v1/foerderantraege', ['antrag' => json_encode($antrag), 'anlagen' => [$pdf]],
            ['Authorization' => 'Bearer '.$this->token, 'Accept' => 'application/json'])->assertStatus(201);
        $anlage = DB::table('formulareingang_anlage')->where('eingang_id', $this->eingang()->id)->sole();
        $this->assertSame('application/pdf', $anlage->mime);
        $this->assertSame('Schnittstelle', DB::table('dokument')->where('id', $anlage->dokument_id)->value('eingangsweg'));

        // Endung PDF, Inhalt Text
        $falsch = UploadedFile::fake()->createWithContent('Angebot2.pdf', 'nur Text');
        $this->post('/portal/api/v1/foerderantraege', ['antrag' => json_encode($this->antrag(['externe_id' => 'X-2'])), 'anlagen' => [$falsch]],
            ['Authorization' => 'Bearer '.$this->token, 'Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('fehler.anlagen.0', fn (string $m): bool => str_contains($m, 'weder PDF'));
        // Angekündigt, aber nicht mitgeschickt
        $this->post('/portal/api/v1/foerderantraege', ['antrag' => json_encode($this->antrag(['externe_id' => 'X-3', 'anlagen' => [['name' => 'a.pdf', 'sha256' => str_repeat('a', 64)]]]))],
            ['Authorization' => 'Bearer '.$this->token, 'Accept' => 'application/json'])->assertStatus(422);
    }

    #[Test]
    public function uebernahme_legt_antrag_beschluss_und_bankverbindung_an(): void
    {
        $this->senden($this->antrag())->assertStatus(201);
        $eingangId = (int) $this->eingang()->id;
        // Die Bankverbindung anlegen darf nur, wer Bankdaten ändern darf: Vorsitz und Kasse zusammen
        $this->anmelden(Rolle::Vorsitz, Rolle::Kasse);
        $uebernahme = app(Beschlussuebernahme::class);
        $this->assertSame([], $uebernahme->hinweise($uebernahme->angaben($eingangId)));

        $antragId = $uebernahme->uebernehmen($eingangId, null, 'koerperschaft', bankverbindungAnlegen: true);

        $antraege = app(Antraege::class);
        $this->assertSame(Antragsstatus::Bewilligt, $antraege->status($antragId));
        $this->assertSame(['eingereicht', 'in_vorpruefung', 'in_beratung', 'bewilligt'],
            DB::table('antrag_status')->where('antrag_id', $antragId)->orderBy('id')->pluck('status')->all());
        $antrag = $antraege->antrag($antragId);
        $this->assertSame('2026-07-21', (string) $antrag->eingang_am);
        $beschluss = DB::table('antrag_entscheidung as e')->join('beschluss as b', 'b.id', '=', 'e.beschluss_id')->where('e.antrag_id', $antragId)->sole();
        $this->assertSame('umlauf', $beschluss->verfahren);
        $this->assertSame('2026-12-01', (string) $beschluss->gefasst_am);
        $this->assertStringContainsString('3 Ja, 0 Nein, 0 Enthaltung von 3 Stimmberechtigten', (string) $beschluss->ergebnis);
        $this->assertStringContainsString('2026-K7M2-Q4TX', (string) DB::table('antrag_notiz')->where('antrag_id', $antragId)->value('text'));
        $this->assertTrue(DB::table('bankverbindung as b')->join('bankverbindung_zustand as z', 'z.bankverbindung_id', '=', 'b.id')
            ->where('b.partner_id', $antrag->antragsteller_id)->where('z.iban_suchwert', Iban::suchwert(self::IBAN))->exists());

        $e = $this->eingang();
        $this->assertSame('uebernommen', $e->status);
        $this->assertNull($e->angaben);

        auth()->logout();
        $this->getJson('/portal/api/v1/foerderantraege/2026-K7M2-Q4TX', ['Authorization' => 'Bearer '.$this->token])->assertOk()
            ->assertJson(['stand' => 'uebernommen', 'antragsnummer' => $antrag->nummer, 'bewilligt' => '1240.00', 'ausgezahlt' => '0.00'])
            ->assertJsonMissing(['iban' => self::IBAN]);
        $this->getJson('/portal/api/v1/foerderantraege/GIBTS-NICHT', ['Authorization' => 'Bearer '.$this->token])->assertNotFound();
    }

    #[Test]
    public function umlauf_ohne_alle_stimmen_braucht_eine_bestaetigung(): void
    {
        // Vorgabe des Vereinsparameters „Umlauf: alle müssen zustimmen“ ist an (§ 32 Abs. 3 BGB)
        $this->senden($this->antrag(['beschluss.stimmen' => ['ja' => 2, 'nein' => 0, 'enthaltung' => 0, 'stimmberechtigt' => 3]]))->assertStatus(201);
        $eingangId = (int) $this->eingang()->id;
        $this->anmelden(Rolle::Vorsitz);
        $uebernahme = app(Beschlussuebernahme::class);
        $this->assertStringContainsString('2 Ja von 3', (string) $uebernahme->regelVerletzt($uebernahme->angaben($eingangId)));

        try {
            $uebernahme->uebernehmen($eingangId, null, 'koerperschaft');
            $this->fail('Ohne Bestätigung darf nichts entstehen');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('bestätigen', $e->getMessage());
        }
        $this->assertSame('bestaetigt', $this->eingang()->status);

        $antragId = $uebernahme->uebernehmen($eingangId, null, 'koerperschaft', regelBestaetigt: true);
        $this->assertStringContainsString('übernommen trotz Hinweis', (string) DB::table('antrag_entscheidung as e')->join('beschluss as b', 'b.id', '=', 'e.beschluss_id')
            ->where('e.antrag_id', $antragId)->value('b.ergebnis'));
    }

    #[Test]
    public function bankverbindung_nur_mit_recht(): void
    {
        $this->senden($this->antrag())->assertStatus(201);
        $this->anmelden(Rolle::Vorsitz);
        $this->expectException(RechtFehlt::class);
        app(Beschlussuebernahme::class)->uebernehmen((int) $this->eingang()->id, null, 'koerperschaft', bankverbindungAnlegen: true);
    }

    #[Test]
    public function token_ersetzen_mit_uebergangszeit(): void
    {
        $this->anmelden(Rolle::Vorsitz);
        $alt = $this->token;
        app(Schnittstellen::class)->ersetzen($this->schnittstelle, 7);
        $neu = app(Schnittstellen::class)->token($this->schnittstelle);
        $this->assertNotSame($alt, $neu);
        $this->getJson('/portal/api/v1/antragsarten', ['Authorization' => 'Bearer '.$alt])->assertOk();
        $this->getJson('/portal/api/v1/antragsarten', ['Authorization' => 'Bearer '.$neu])->assertOk();
        $this->travel(8)->days();
        $this->getJson('/portal/api/v1/antragsarten', ['Authorization' => 'Bearer '.$alt])->assertStatus(401);

        app(Schnittstellen::class)->ersetzen($this->schnittstelle, 0);
        $this->getJson('/portal/api/v1/antragsarten', ['Authorization' => 'Bearer '.$neu])->assertStatus(401);
    }

    #[Test]
    public function herkunft_eines_eingangs_bleibt(): void
    {
        $this->senden($this->antrag())->assertStatus(201);
        $id = (int) $this->eingang()->id;
        $this->expectException(QueryException::class);
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            DB::table('formulareingang')->where('id', $id)->update(['externe_id' => 'ANDERS']);
        });
    }

    #[Test]
    public function verwaltung_legt_schnittstelle_an_und_zeigt_das_token(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Vorsitz);
        $this->assertTrue(Schnittstellenliste::canAccess());

        Livewire::test(Schnittstellenliste::class)
            ->assertSee('Förderideen-Plattform')
            ->callAction('anlegen', ['bezeichnung' => 'Zweite Plattform', 'adressen' => ['203.0.113.0/24']])
            ->assertHasNoActionErrors()
            ->assertSee('Zweite Plattform');
        $neu = DB::table('schnittstelle')->where('bezeichnung', 'Zweite Plattform')->sole();
        $this->assertSame('{203.0.113.0/24}', $neu->erlaubte_adressen);

        Livewire::test(Schnittstellenliste::class)
            ->mountAction(TestAction::make('token')->table((string) $this->schnittstelle))
            ->assertMountedActionModalSee($this->token)->assertMountedActionModalSee('/portal/api/v1/foerderantraege');
        // Jedes Anzeigen steht im Zugriffsprotokoll
        $this->assertGreaterThanOrEqual(2, DB::table('zugriffsprotokoll')->where('gegenstand', 'like', 'Sicherheitstoken%')->count());

        Livewire::test(Schnittstellenliste::class)
            ->callAction(TestAction::make('sperren')->table((string) $this->schnittstelle), ['grund' => 'Test'])
            ->assertHasNoActionErrors();
        $this->assertNotNull(DB::table('schnittstelle')->where('id', $this->schnittstelle)->value('gesperrt_am'));
    }

    #[Test]
    public function ohne_benutzerverwaltung_keine_schnittstellen(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Kasse);
        $this->assertFalse(Schnittstellenliste::canAccess());
    }

    #[Test]
    public function eingangskorb_uebernimmt_mit_beschluss(): void
    {
        $this->senden($this->antrag())->assertStatus(201);
        $eingangId = (int) $this->eingang()->id;
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Vorsitz);

        Livewire::test(Formulareingangsliste::class)
            ->assertSee('Zwei Mikroskope für die Biologie-AG')->assertSee('Förderideen-Plattform')
            ->assertActionHidden(TestAction::make('antrag')->table((string) $eingangId))
            ->callAction(TestAction::make('beschluss')->table((string) $eingangId), ['antragsteller_art' => 'neu', 'empfaengerart' => 'koerperschaft', 'empfaenger' => 'antragsteller'])
            ->assertHasNoActionErrors();

        $this->assertSame('uebernommen', $this->eingang()->status);
        $antragId = (int) DB::table('antrag')->orderByDesc('id')->value('id');
        $this->assertSame(Antragsstatus::Bewilligt, app(Antraege::class)->status($antragId));
    }
}
