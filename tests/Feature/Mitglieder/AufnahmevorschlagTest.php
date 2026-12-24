<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Erkennung\MistralTexterkenner;
use App\Dokumente\Erkennung\OllamaSprachmodell;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Dokumente\Erkennung\Texterkenner;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Mitglieder\Aufnahmevorschlaege;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\FesterTexterkenner;
use Tests\Support\NachgebautesSprachmodell;
use Tests\TestCase;

/**
 * KI-Vorbelegung der Aufnahmemaske (Fachkonzept 11.9 Stufe 3, E-15; 21.11.2026): Beitrittserklärung im
 * Hintergrund auslesen, Felder prüfen, Maske aus der Dokumentliste vorbelegen, Ergebnis vermerken.
 * Das Sprachmodell und die Texterkennung sind nachgebaut; alle Namen, Anschriften und IBANs sind erfunden
 * (DE89370400440532013000 ist die übliche Beispiel-IBAN).
 */
final class AufnahmevorschlagTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** Antwort, wie Qwen3 sie für eine ordentlich ausgefüllte Beitrittserklärung gibt */
    private const array ANTWORT = [
        'anrede' => 'Frau', 'titel' => '', 'vorname' => 'Erika', 'nachname' => 'Mustermann', 'geburtsdatum' => '1985-04-12',
        'email' => 'erika@example.org', 'telefon' => '0621 123456',
        'strasse' => 'Musterweg', 'hausnummer' => '1', 'adresszusatz' => '', 'plz' => '68159', 'ort' => 'Mannheim', 'land' => 'DE',
        'ab' => '2026-12-01', 'jahresbetrag' => '24,00', 'zahlweise' => '',
        'iban' => 'DE89 3704 0044 0532 0130 00', 'bic' => '', 'kontoinhaber' => 'Erika Mustermann', 'erteilt_am' => '2026-11-15',
    ];

    private int $art;

    private int $mitgliedsart;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-21 10:00:00');
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        Storage::fake('local');
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Mitglied', true, true);
        foreach (['beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich'], 'dokumente.ki_vorbelegung' => true] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        }
        $antrag = $this->mitZweitemFaktor($this->konto('Antrag'));
        $this->aktiveRolle($antrag, Rolle::Vorsitz);
        $umsetzung = $this->mitZweitemFaktor($this->konto('Umsetzung'));
        $this->aktiveRolle($umsetzung, Rolle::Vorsitz);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($antrag->id, $this->art, $this->mitgliedsart, '2026-01-01', '10.22', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
        $this->app->instance(Texterkenner::class, new FesterTexterkenner);
        $this->modell(self::ANTWORT);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>|\RuntimeException  $antwort */
    private function modell(array|\RuntimeException $antwort): NachgebautesSprachmodell
    {
        $modell = new NachgebautesSprachmodell($antwort);
        $this->app->instance(Sprachmodell::class, $modell);

        return $modell;
    }

    private function anmelden(Rolle ...$rollen): void
    {
        $user = $this->mitZweitemFaktor($this->konto(implode('-', array_map(fn (Rolle $r): string => $r->name, $rollen))));
        foreach ($rollen as $rolle) {
            $this->aktiveRolle($user, $rolle);
        }
        $this->actingAs($user);
    }

    /** Ein „Scan“ als PNG ablegen; den Text liefert der nachgebaute Texterkenner */
    private function scan(?string $art = Aufnahmevorschlaege::DOKUMENTKLASSE): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'scan');
        $bild = imagecreatetruecolor(40, 20);
        imagepng($bild, $pfad);
        try {
            return app(Dokumente::class)->ablegen($pfad, 'Beitrittserklaerung.png', 'Beitrittserklärung', Eingangsweg::Scan, '2026-11-20', $art);
        } finally {
            unlink($pfad);
        }
    }

    private function befehl(): PendingCommand
    {
        $lauf = $this->artisan('fundus:aufnahmevorschlaege');
        $this->assertInstanceOf(PendingCommand::class, $lauf);

        return $lauf;
    }

    private function vorschlag(int $dokumentId): \stdClass
    {
        $zeile = DB::table('ki_vorschlag as a')->join('dokument_version as v', 'v.id', '=', 'a.dokument_version_id')
            ->where('v.dokument_id', $dokumentId)->first(['a.*']);
        $this->assertInstanceOf(\stdClass::class, $zeile);

        return $zeile;
    }

    #[Test]
    public function der_hintergrund_liest_eine_neue_beitrittserklaerung_und_speichert_den_vorschlag(): void
    {
        $dokument = $this->scan();

        $this->befehl()->expectsOutputToContain('1 Beitrittserklärung(en) ausgelesen')->assertSuccessful();

        $zeile = $this->vorschlag($dokument);
        $this->assertSame(['fertig', 'tesseract+ollama:qwen3:4b', 1], [$zeile->status, $zeile->verfahren, (int) $zeile->versuche]);
        // Der Vorschlag steht im Klartext wie der Scan selbst (E-43), der gelesene Text gar nicht
        $this->assertStringContainsString('Mustermann', (string) $zeile->felder);
        $this->assertStringNotContainsString('Beitrittserklärung', (string) $zeile->felder);

        $vorschlag = app(Aufnahmevorschlaege::class)->zumDokument($dokument, mitBank: true);
        $this->assertNotNull($vorschlag);
        $this->assertSame('Erika', $vorschlag['felder']['vorname']);
        // assertEquals: jsonb bewahrt die Reihenfolge der Schlüssel nicht
        $this->assertEquals(['strasse' => 'Musterweg', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim', 'land' => 'DE'], $vorschlag['felder']['anschrift']);
        // Die gelesenen Felder stehen nie im Änderungsprotokoll: Dort blieben sie auch nach dem Leeren stehen (17.4, E-08)
        $protokoll = DB::table('aenderungsprotokoll')->where('tabelle', 'ki_vorschlag')->get(['alt', 'neu'])
            ->map(fn (\stdClass $e): string => $e->alt.' '.$e->neu)->implode(' ');
        $this->assertStringContainsString('(geändert)', $protokoll);
        $this->assertStringNotContainsString('Erika', $protokoll);
        $this->assertStringNotContainsString('0532', $protokoll);
        // Die IBAN bleibt lesbar (21.11.2026), in Viererblöcken wie auf dem Formular
        $this->assertSame('DE89 3704 0044 0532 0130 00', $vorschlag['felder']['iban']);
        // Mit IBAN ist die Zahlweise Lastschrift, auch wenn das Modell sie leer ließ
        $this->assertSame('lastschrift', $vorschlag['felder']['zahlweise']);
        // Der eigene Name ist kein abweichender Kontoinhaber
        $this->assertArrayNotHasKey('kontoinhaber', $vorschlag['felder']);
        $this->assertSame([], $vorschlag['hinweise']);

        // Ohne Recht auf Bankdaten fehlen Konto und Mandat ganz
        $ohneBank = app(Aufnahmevorschlaege::class)->zumDokument($dokument, mitBank: false);
        $this->assertArrayNotHasKey('iban', $ohneBank['felder'] ?? []);
        $this->assertArrayNotHasKey('erteilt_am', $ohneBank['felder'] ?? []);

        // Ein zweiter Lauf liest nichts doppelt
        $this->befehl()->expectsOutputToContain('0 Beitrittserklärung(en)')->assertSuccessful();
    }

    #[Test]
    public function die_ki_nennt_ihre_sicherheit_je_feld_mit_den_schluesseln_der_maske(): void
    {
        // 23.11.2026: genaue JSON-Struktur im Prompt, Sicherheit in Prozent je Feld
        $antwort = array_map(fn (string $wert): array => ['wert' => $wert, 'sicherheit' => $wert === '' ? 0 : 95], self::ANTWORT);
        $antwort['ort'] = ['wert' => 'Mannheim', 'sicherheit' => 40];
        $modell = $this->modell($antwort);
        $dokument = $this->scan();

        $this->befehl()->assertSuccessful();

        $this->assertStringContainsString('"vorname": {"wert": "", "sicherheit": 0}', $modell->fragen[0]['anweisung']);
        $vorschlag = $this->vorgeschlagen($dokument);
        $this->assertSame('Mannheim', $vorschlag['felder']['anschrift']['ort']);
        $this->assertSame(40, $vorschlag['sicherheit']['anschrift.ort']);
        $this->assertSame(95, $vorschlag['sicherheit']['vorname']);
        // Leere oder verworfene Felder haben keine Sicherheit
        $this->assertArrayNotHasKey('titel', $vorschlag['sicherheit']);
        $this->assertArrayNotHasKey('kontoinhaber', $vorschlag['sicherheit']);
    }

    #[Test]
    public function fundus_prueft_die_antwort_selbst_und_markiert_was_nicht_passt(): void
    {
        [$felder, $hinweise] = app(Aufnahmevorschlaege::class)->pruefen([
            'anrede' => 'Fräulein', 'vorname' => '  Erika ', 'nachname' => 'Mustermann', 'geburtsdatum' => '2030-01-01',
            'email' => 'erika at example', 'plz' => '6815', 'ort' => 'Mannheim', 'land' => 'Deutschland',
            'ab' => '12.01.2027', 'jahresbetrag' => '5,00 €', 'iban' => 'DE89 3704 0044 0532 0130 01', 'bic' => 'COBADEFFXXX',
            'kontoinhaber' => 'Max Mustermann', 'erteilt_am' => 'gestern',
        ], '2026-11-21');

        $this->assertArrayNotHasKey('anrede', $felder);
        $this->assertSame('Erika', $felder['vorname']);
        $this->assertArrayNotHasKey('geburtsdatum', $felder);
        $this->assertArrayNotHasKey('email', $felder);
        $this->assertSame('2027-01-12', $felder['ab']);
        $this->assertSame('5,00', $felder['jahresbetrag']);
        // Auch mit falscher Prüfziffer bleibt die IBAN stehen: Der Mensch korrigiert die eine Ziffer am Scan
        $this->assertSame('DE89 3704 0044 0532 0130 01', $felder['iban']);
        $this->assertSame('COBADEFFXXX', $felder['bic']);
        $this->assertSame('Max Mustermann', $felder['kontoinhaber']);
        $this->assertSame('DE', $felder['anschrift']['land']);
        $this->assertArrayNotHasKey('erteilt_am', $felder);

        $text = implode("\n", $hinweise);
        $this->assertStringContainsString('Geburtsdatum 01.01.2030 ist unwahrscheinlich', $text);
        $this->assertStringContainsString('E-Mail-Adresse nicht sicher gelesen', $text);
        $this->assertStringContainsString('Postleitzahl „6815“', $text);
        $this->assertStringContainsString('unter dem Mindestbeitrag von 10,22 €', $text);
        $this->assertStringContainsString('Konto: Die Prüfziffer der IBAN passt nicht', $text);
        $this->assertStringContainsString('Konto: Datum des Mandats nicht lesbar', $text);
    }

    #[Test]
    public function nur_eingeschaltet_mit_modell_und_nur_offene_beitrittserklaerungen(): void
    {
        $andere = $this->scan('sonstiges');
        $offen = $this->scan();
        $zugeordnet = $this->scan();
        $this->anmelden(Rolle::Vorsitz);
        $partner = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Max', 'nachname' => 'Muster']);
        app(Dokumente::class)->partnerBezug($zugeordnet, $partner);

        $this->assertSame([(int) DB::table('dokument_version')->where('dokument_id', $offen)->value('id')], app(Aufnahmevorschlaege::class)->faellige());
        $this->assertNotContains((int) DB::table('dokument_version')->where('dokument_id', $andere)->value('id'), app(Aufnahmevorschlaege::class)->faellige());

        app(Vereinsparameter::class)->festlegen('dokumente.ki_vorbelegung', '2026-11-21', false, kommentar: 'Test', heute: '2026-11-21');
        $this->assertSame(0, app(Aufnahmevorschlaege::class)->abarbeiten());
        $this->assertFalse(DB::table('ki_vorschlag')->exists());
    }

    /** @param  array<string, mixed>  $werte */
    private function parameter(array $werte): void
    {
        foreach ($werte as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2026-11-21', $wert, kommentar: 'Test', heute: '2026-11-21');
        }
    }

    /** @return array{id: int, status: string, verfahren: string, fehler: ?string, felder: array<string, mixed>, hinweise: list<string>, sicherheit: array<string, int>} */
    private function vorgeschlagen(int $dokumentId): array
    {
        $vorschlag = app(Aufnahmevorschlaege::class)->zumDokument($dokumentId, mitBank: true);
        $this->assertNotNull($vorschlag);

        return $vorschlag;
    }

    #[Test]
    public function mistral_liest_die_seitenbilder_nur_wenn_der_verein_es_einstellt(): void
    {
        $dokument = $this->scan();
        $fest = new FesterTexterkenner;
        $this->app->instance(Texterkenner::class, $fest);
        config(['services.mistral.schluessel' => 'geheim-test']);
        Http::fake(['api.mistral.ai/v1/ocr' => Http::response(['pages' => [['index' => 0, 'markdown' => "# Beitrittserklärung\nErika Mustermann\nIBAN DE89 3704 0044 0532 0130 00"]]])]);

        // Schlüssel allein genügt nicht: Die Vorgabe „lokal“ hält die Seiten auf dem Server
        $this->befehl()->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame(1, $fest->aufrufe);
        $this->assertSame('tesseract+ollama:qwen3:4b', $this->vorschlag($dokument)->verfahren);

        // Eingestellt: Das Bildmodell liest die Seitenbilder in einem Aufruf (E-43), ohne Schwärzung; weder Tesseract noch
        // ein Sprachmodell für Text wird gefragt
        $dokument = $this->scan();
        $this->parameter(['dokumente.ki_ocr_dienst' => Aufnahmevorschlaege::OCR_MISTRAL]);
        $modell = $this->modell(self::ANTWORT);
        $felder = array_map(fn (string $w): array => ['wert' => $w, 'sicherheit' => $w === '' ? 0 : 92], self::ANTWORT);
        Http::fake(['api.mistral.ai/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode(['schriftstuecke' => [[
            'erste_seite' => 1, 'letzte_seite' => 1, 'fortsetzung' => false, 'dokumentklasse' => 'beitrittserklaerung',
            'titel' => 'Beitrittserklärung Erika Mustermann', 'beleg' => [], 'aufnahme' => $felder,
        ]]])]]]])]);
        $this->befehl()->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://api.mistral.ai/v1/chat/completions'
            && $r->hasHeader('Authorization', 'Bearer geheim-test')
            && $r['model'] === 'mistral-medium-latest'
            && $r['messages'][1]['content'][1]['type'] === 'image_url'
            && str_starts_with($r['messages'][1]['content'][1]['image_url'], 'data:image/jpeg;base64,'));
        $this->assertSame(1, $fest->aufrufe, 'Tesseract wurde nicht noch einmal gefragt');
        $this->assertSame([], $modell->fragen, 'kein zweiter Aufruf für die Felder');
        $zeile = $this->vorschlag($dokument);
        $this->assertSame(['fertig', 'mistral-bild:mistral-medium-latest'], [$zeile->status, $zeile->verfahren]);
        $this->assertSame('Mustermann', $this->vorgeschlagen($dokument)['felder']['nachname']);
        $this->assertSame(92, $this->vorgeschlagen($dokument)['sicherheit']['nachname']);
    }

    #[Test]
    public function antwortet_mistral_nicht_oder_fehlt_der_schluessel_liest_tesseract(): void
    {
        $fest = new FesterTexterkenner;
        $this->app->instance(Texterkenner::class, $fest);
        $this->parameter(['dokumente.ki_ocr_dienst' => Aufnahmevorschlaege::OCR_MISTRAL]);

        // Kein Schlüssel: gar kein Aufruf nach draußen
        config(['services.mistral.schluessel' => '']);
        Http::fake();
        $erste = $this->scan();
        $this->befehl()->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame('tesseract+ollama:qwen3:4b', $this->vorschlag($erste)->verfahren);

        // Mistral antwortet mit 429 (Kontingent): lokal weiter, der Vorschlag kommt trotzdem
        config(['services.mistral.schluessel' => 'geheim-test']);
        Http::fake(['api.mistral.ai/*' => Http::response(['message' => 'rate limit'], 429)]);
        $zweite = $this->scan();
        $this->befehl()->assertSuccessful();
        Http::assertSentCount(1);
        $zeile = $this->vorschlag($zweite);
        $this->assertSame(['fertig', 'tesseract+ollama:qwen3:4b'], [$zeile->status, $zeile->verfahren]);
    }

    #[Test]
    public function die_mistral_anbindung_meldet_schluessel_kontingent_und_unerwartete_antworten(): void
    {
        $bild = (string) tempnam(sys_get_temp_dir(), 'ocr');
        imagepng(imagecreatetruecolor(10, 10), $bild);
        $mistral = new MistralTexterkenner;
        $meldung = function () use ($mistral, $bild): string {
            try {
                $mistral->lesen($bild);
            } catch (\RuntimeException $e) {
                return $e->getMessage();
            }

            return '';
        };

        try {
            config(['services.mistral.schluessel' => '']);
            $this->assertFalse($mistral->eingerichtet());
            $this->assertStringContainsString('MISTRAL_API_KEY', $meldung());

            config(['services.mistral.schluessel' => 'k']);
            Http::fake(['api.mistral.ai/*' => Http::sequence()->push([], 401)->push([], 429)->push([], 500)->push(['pages' => 'x'])
                ->push(['pages' => [['markdown' => 'Seite A'], ['markdown' => 'Seite B']]])]);
            $this->assertStringContainsString('lehnt den Schlüssel ab', $meldung());
            $this->assertStringContainsString('429', $meldung());
            $this->assertStringContainsString('HTTP 500', $meldung());
            $this->assertStringContainsString('kein erwartetes Format', $meldung());
            $this->assertSame("Seite A\n\nSeite B", $mistral->lesen($bild));
        } finally {
            unlink($bild);
        }
    }

    #[Test]
    public function die_anrede_wird_nur_bei_fehlender_angabe_aus_dem_vornamen_abgeleitet(): void
    {
        $leer = ['anrede' => ''] + self::ANTWORT;
        $dokument = $this->scan();

        // Schalter aus (Vorgabe): keine Anrede, das Modell wird nicht danach gefragt
        $modell = $this->modell($leer);
        $modell->anredeAntwort = ['anrede' => 'Frau'];
        $this->befehl()->assertSuccessful();
        $this->assertArrayNotHasKey('anrede', $this->vorgeschlagen($dokument)['felder']);
        $this->assertCount(1, $modell->fragen);

        // Eingeschaltet: Vorschlag mit Hinweis; gefragt wird nur der Vorname
        $dokument = $this->scan();
        $this->parameter(['dokumente.ki_anrede' => true]);
        $modell = $this->modell($leer);
        $modell->anredeAntwort = ['anrede' => 'Frau'];
        $this->befehl()->assertSuccessful();
        $vorschlag = $this->vorgeschlagen($dokument);
        $this->assertSame('Frau', $vorschlag['felder']['anrede']);
        $this->assertStringContainsString('aus dem Vornamen abgeleitet', implode(' ', $vorschlag['hinweise']));
        $this->assertCount(2, $modell->fragen);
        $this->assertSame('Erika', $modell->fragen[1]['text']);

        // Steht die Anrede auf dem Scan, bleibt sie, und das Modell wird nicht gefragt
        $dokument = $this->scan();
        $modell = $this->modell(['anrede' => 'Herr'] + self::ANTWORT);
        $modell->anredeAntwort = ['anrede' => 'Frau'];
        $this->befehl()->assertSuccessful();
        $this->assertSame('Herr', $this->vorgeschlagen($dokument)['felder']['anrede']);
        $this->assertCount(1, $modell->fragen);

        // Uneindeutiger Vorname: Feld bleibt leer, kein Hinweis
        $dokument = $this->scan();
        $modell = $this->modell($leer);
        $modell->anredeAntwort = ['anrede' => ''];
        $this->befehl()->assertSuccessful();
        $vorschlag = $this->vorgeschlagen($dokument);
        $this->assertArrayNotHasKey('anrede', $vorschlag['felder']);
        $this->assertSame([], $vorschlag['hinweise']);

        // Fällt das Modell bei der Anrede aus, bleibt der übrige Vorschlag bestehen
        $dokument = $this->scan();
        $modell = $this->modell($leer);
        $modell->anredeAntwort = new \RuntimeException('Das Sprachmodell antwortet nicht');
        $this->befehl()->assertSuccessful();
        $this->assertSame('fertig', $this->vorschlag($dokument)->status);
        $this->assertSame('Erika', $this->vorgeschlagen($dokument)['felder']['vorname']);
    }

    #[Test]
    public function antwortet_das_modell_nicht_versucht_es_ein_spaeterer_lauf_wieder(): void
    {
        $dokument = $this->scan();
        $this->modell(new \RuntimeException('Das Sprachmodell antwortet nicht: Connection refused'));

        $this->befehl()->assertSuccessful();
        $zeile = $this->vorschlag($dokument);
        $this->assertSame(['fehler', 1], [$zeile->status, (int) $zeile->versuche]);
        $this->assertStringContainsString('Connection refused', (string) $zeile->fehler);
        $this->assertSame([], app(Aufnahmevorschlaege::class)->faellige(), 'erst nach der Wartezeit wieder');

        Carbon::setTestNow('2026-11-21 10:11:00');
        $this->modell(self::ANTWORT);
        $this->befehl()->assertSuccessful();
        $zeile = $this->vorschlag($dokument);
        $this->assertSame(['fertig', 2, null], [$zeile->status, (int) $zeile->versuche, $zeile->fehler]);
    }

    #[Test]
    public function ollama_bekommt_schema_und_rechnet_ohne_nachdenken(): void
    {
        config(['services.ki.url' => 'http://ki:11434/', 'services.ki.modell' => 'qwen3:4b', 'services.ki.haltezeit' => '2m']);
        Http::fake(['ki:11434/api/chat' => Http::sequence()
            ->push(['message' => ['role' => 'assistant', 'content' => '{"vorname":"Erika"}']])
            ->push(['error' => 'model not found'], 404)]);

        $modell = new OllamaSprachmodell;
        $this->assertSame(['vorname' => 'Erika'], $modell->auslesen('Anweisung', 'Text', Aufnahmevorschlaege::schema()));
        Http::assertSent(fn (Request $r): bool => $r->url() === 'http://ki:11434/api/chat'
            && $r['model'] === 'qwen3:4b' && $r['think'] === false && $r['stream'] === false && $r['keep_alive'] === '2m'
            && $r['options']['temperature'] === 0 && $r['format'] === Aufnahmevorschlaege::schema()
            // Qwen3 denkt trotz think false vorab nach (Messung 21.11.2026); das Schaltwort stellt das ab
            && $r['messages'][1] === ['role' => 'user', 'content' => "Text\n\n/no_think"]);

        // Ohne geladenes Modell sagt die Meldung, wie es geladen wird
        $meldung = null;
        try {
            $modell->auslesen('Anweisung', 'Text', []);
        } catch (\RuntimeException $e) {
            $meldung = $e->getMessage();
        }
        $this->assertStringContainsString('./fundus ki-modell', (string) $meldung);

        config(['services.ki.url' => '']);
        $this->assertFalse($modell->eingerichtet());
    }

    #[Test]
    public function aus_der_dokumentliste_vorbelegt_aufnehmen_und_ergebnis_vermerken(): void
    {
        $dokument = $this->scan();
        app(Aufnahmevorschlaege::class)->abarbeiten();
        $this->anmelden(Rolle::Kasse, Rolle::Schriftfuehrung);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('alsMitglied')->table($dokument))
            ->assertSchemaStateSet(['vorname' => 'Erika', 'nachname' => 'Mustermann', 'iban' => 'DE89 3704 0044 0532 0130 00',
                'ab' => '2026-12-01', 'jahresbetrag' => '24,00', 'erteilt_am' => '2026-11-15', 'anschrift.ort' => 'Mannheim',
                'dokument_id' => $dokument], 'mountedActionSchema0')
            ->assertSet('kiFelder', fn (array $felder): bool => in_array('iban', $felder, true) && in_array('anschrift.ort', $felder, true))
            ->assertMountedActionModalSee(['Vorbelegt aus der Beitrittserklärung', 'qwen3:4b', 'Scan öffnen'])
            // Der Mensch korrigiert den Vornamen am Scan
            ->fillForm(['vorname' => 'Erica', 'mitgliedsart' => $this->mitgliedsart, 'beitragsart' => $this->art,
                'fassung' => 'Beitrittserklärung (Test)', 'senden' => false], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $partner = (int) DB::table('personenname')->where('nachname', 'Mustermann')->where('vorname', 'Erica')->value('partner_id');
        $this->assertGreaterThan(0, $partner);
        // Die Beitrittserklärung gehört jetzt zur Mitgliedschaft
        $this->assertTrue(DB::table('dokument_bezug as b')->join('mitgliedschaft as m', 'm.id', '=', 'b.mitgliedschaft_id')
            ->where('b.dokument_id', $dokument)->where('m.partner_id', $partner)->exists());
        $this->assertTrue(DB::table('sepa_mandat')->where('partner_id', $partner)->exists());
        // Ergebnis für die Trefferquote, die vorgeschlagenen Werte sind geleert
        $zeile = $this->vorschlag($dokument);
        $this->assertSame(['geaendert', '{vorname}', $partner, null], [$zeile->ergebnis, $zeile->geaenderte_felder, (int) $zeile->partner_id, $zeile->felder]);
        $this->assertSame(['uebernommen' => 0, 'geaendert' => 1, 'offen' => 0, 'fehler' => 0], app(Aufnahmevorschlaege::class)->trefferquote());
        // Danach ist die Aktion an diesem Dokument weg (es gehört jemandem)
        Livewire::test(Dokumentliste::class)->assertActionHidden(TestAction::make('alsMitglied')->table($dokument));
    }

    #[Test]
    public function ohne_recht_auf_bankdaten_kommt_die_iban_nicht_ins_formular(): void
    {
        $dokument = $this->scan();
        app(Aufnahmevorschlaege::class)->abarbeiten();
        $this->anmelden(Rolle::Schriftfuehrung);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('alsMitglied')->table($dokument))
            ->assertSchemaStateSet(['vorname' => 'Erika', 'iban' => null], 'mountedActionSchema0')
            ->assertSet('kiFelder', fn (array $felder): bool => ! in_array('iban', $felder, true))
            ->assertMountedActionModalDontSee('DE89');
    }

    #[Test]
    public function ohne_vorschlag_oeffnet_die_maske_leer_mit_hinweis(): void
    {
        $dokument = $this->scan();
        $this->anmelden(Rolle::Schriftfuehrung);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('alsMitglied')->table($dokument))
            ->assertSchemaStateSet(['vorname' => null, 'dokument_id' => $dokument], 'mountedActionSchema0')
            ->assertSet('kiFelder', [])
            ->assertMountedActionModalSee('Noch kein Vorschlag');
    }
}
