<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingang\Eingangsleser;
use App\Dokumente\Eingang\KiLesungen;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Erkennung\KiDienststand;
use App\Dokumente\Erkennung\KiDienstwahl;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Dokumente\Erkennung\Texterkenner;
use App\Dokumente\Stapel\Stapelteilung;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Mitglieder\Aufnahmevorschlaege;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FesterTexterkenner;
use Tests\Support\MerkendeStapelerkennung;
use Tests\Support\NachgebautesSprachmodell;
use Tests\Support\Stapelscan;
use Tests\TestCase;

/**
 * Eingang in einem Aufruf (Fachkonzept 11.7, 11.9; E-43; 23.11.2026): Mit Mistral liest das Bildmodell die Seitenbilder, teilt,
 * ordnet ein und füllt die Felder; Belegvorschlag und Aufnahme nehmen die gemerkte Lesung ohne zweiten Aufruf.
 * Kein echter Aufruf (Http::fake); Texterkennung und Sprachmodell sind nachgebaut und dürfen gar nicht gefragt werden.
 */
final class EingangBildmodellTest extends TestCase
{
    use DatabaseTransactions;

    private FesterTexterkenner $text;

    private NachgebautesSprachmodell $modell;

    /** @var list<string> die Fragen an Mistral (Text der Nutzernachricht) */
    private array $fragen = [];

    /** @var list<list<array<string, mixed>>> Antworten je Aufruf: Schriftstücke */
    private array $antworten = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        MerkendeStapelerkennung::einschalten($this->app);
        $this->travelTo('2027-02-10 10:00');
        $this->text = new FesterTexterkenner;
        $this->app->instance(Texterkenner::class, $this->text);
        $this->modell = new NachgebautesSprachmodell;
        $this->app->instance(Sprachmodell::class, $this->modell);
        config(['services.mistral.schluessel' => 'test-schluessel', 'services.mistral.felder_modell' => null, 'services.ki.url' => null]);
        Cache::forget(KiDienststand::ZAEHLER.now()->format('Y-m'));
        foreach (['dokumente.ki_eingang' => true, 'dokumente.ki_vorbelegung' => true, 'dokumente.ki_ocr_dienst' => KiDienstwahl::MISTRAL] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2027-01-01', $wert, heute: '2027-01-01');
        }
        Http::fake(['api.mistral.ai/v1/chat/completions' => function (Request $r) {
            $this->fragen[] = (string) $r['messages'][1]['content'][0]['text'];

            return Http::response(['choices' => [['message' => ['content' => json_encode(['schriftstuecke' => array_shift($this->antworten) ?? []])]]]]);
        }]);
    }

    /**
     * @param  array<string, string>  $beleg
     * @param  array<string, string>  $aufnahme
     * @return array<string, mixed>
     */
    private static function schriftstueck(int $erste, int $letzte, string $klasse, string $titel, array $beleg = [], array $aufnahme = [], bool $fortsetzung = false): array
    {
        $felder = fn (array $werte): array => array_map(fn (string $w): array => ['wert' => $w, 'sicherheit' => 90], $werte);

        return ['erste_seite' => $erste, 'letzte_seite' => $letzte, 'fortsetzung' => $fortsetzung, 'dokumentklasse' => $klasse,
            'titel' => $titel, 'beleg' => $felder($beleg), 'aufnahme' => $felder($aufnahme)];
    }

    /** @param  list<array{qr?: string, leer?: bool, zeilen?: int}>  $seiten */
    private function scan(array $seiten): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'eingang');
        Stapelscan::schreiben($seiten, $pfad);
        try {
            $dokument = app(Dokumente::class)->ablegen($pfad, 'scan.pdf', 'Scan', Eingangsweg::Scan, '2027-02-09');
        } finally {
            unlink($pfad);
        }

        return (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');
    }

    private function befehl(string $name): void
    {
        $lauf = $this->artisan($name);
        $this->assertInstanceOf(PendingCommand::class, $lauf);
        $lauf->assertSuccessful()->run();
    }

    #[Test]
    #[Group('langsam')]
    public function ein_aufruf_teilt_ordnet_ein_und_fuellt_die_belegfelder(): void
    {
        // Ohne lernende Erkennung liest Mistral allein (E-43); mit ihr liest Tesseract zusätzlich, siehe unten
        app(Vereinsparameter::class)->festlegen('dokumente.lernende_erkennung', '2027-01-01', false, heute: '2027-01-01');
        $version = $this->scan([['zeilen' => 5], ['zeilen' => 7], ['zeilen' => 4]]);
        $this->antworten = [[
            self::schriftstueck(1, 2, 'rechnung', 'Rechnung Papierhaus RE-2027-0042', [
                'aussteller' => 'Papierhaus Beispiel GmbH', 'belegdatum' => '2027-01-15', 'betrag' => '84,50', 'rechnungsnummer' => 'RE-2027-0042',
            ]),
            self::schriftstueck(3, 3, 'kuendigung', 'Kündigung Erika Musterfrau'),
        ]];

        $this->befehl('fundus:eingang-erkennen');

        // Genau ein Aufruf: Teilung, Klasse und Felder in einem; weder Tesseract noch ein Textmodell
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r): bool => $r['model'] === 'mistral-medium-latest' && count($r['messages'][1]['content']) === 4
            && $r['messages'][1]['content'][3]['type'] === 'image_url' && $r['response_format']['json_schema']['strict'] === true);
        $this->assertSame(0, $this->text->aufrufe);
        $this->assertSame([], $this->modell->fragen);
        $this->assertStringContainsString('Seiten 1, 2, 3', $this->fragen[0]);

        $this->assertSame('Leerseiten + mistral-bild:mistral-medium-latest', DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('verfahren'));
        $teile = app(Stapelteilung::class)->teile($version);
        $this->assertSame([[1, 2], [3]], array_map(fn ($t) => $t->seiten, $teile));
        $this->assertSame(['rechnung', 'kuendigung'], array_map(fn ($t) => $t->dokumentklasse, $teile));
        $this->assertSame(['Rechnung Papierhaus RE-2027-0042', 'Kündigung Erika Musterfrau'],
            DB::table('ki_lesung')->where('dokument_version_id', $version)->orderBy('erste_seite')->pluck('titel')->all());

        // Der Belegvorschlag nimmt die Lesung aus dem Eingang, ohne Mistral noch einmal zu fragen
        $vorschlag = app(Belegerkennung::class)->zumTeil($version, [1, 2]);
        $this->assertNotNull($vorschlag);
        $this->assertSame(['84.50', 'ki', 90], [$vorschlag['felder']['betrag'], $vorschlag['quellen']['betrag'], $vorschlag['sicherheit']['betrag']]);
        $this->assertSame('mistral-bild:mistral-medium-latest (Eingang)', $vorschlag['verfahren']);
        // Klartext (E-43): dieselben Angaben stehen ohnehin unverschlüsselt im Seitenbild
        $this->assertStringContainsString('RE-2027-0042', (string) DB::table('ki_vorschlag')->value('felder'));
        $this->assertSame(['monat' => '2027-02', 'aufrufe' => 1, 'seiten' => 3], KiDienststand::zaehler());
    }

    #[Test]
    #[Group('langsam')]
    public function mit_lernender_erkennung_liest_tesseract_die_seiten_fuer_die_wortmerkmale_mit(): void
    {
        $version = $this->scan([['zeilen' => 5], ['zeilen' => 7], ['zeilen' => 4]]);
        $this->antworten = [[self::schriftstueck(1, 3, 'kuendigung', 'Kündigung')]];

        $this->befehl('fundus:eingang-erkennen');

        // Weiter genau ein Aufruf an Mistral, das Bildmodell bleibt maßgeblich; Tesseract liest nur fürs Lernen
        Http::assertSentCount(1);
        $this->assertSame(3, $this->text->aufrufe);
        $this->assertSame('Leerseiten + mistral-bild:mistral-medium-latest', DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('verfahren'));
        $this->assertSame([1, 2, 3], DB::table('stapelanalyse_merkmal')->where('dokument_version_id', $version)->orderBy('seite')->pluck('seite')->map(intval(...))->all());
        $this->assertSame(['kuendigung'], array_map(fn ($t) => $t->dokumentklasse, app(Stapelteilung::class)->teile($version)));
    }

    #[Test]
    #[Group('langsam')]
    public function grosse_stapel_gehen_in_paketen_und_ein_schriftstueck_bleibt_ueber_die_grenze_zusammen(): void
    {
        app(Vereinsparameter::class)->festlegen('dokumente.ki_seiten_je_aufruf', '2027-01-01', 2, heute: '2027-01-01');
        $version = $this->scan([['zeilen' => 5], ['zeilen' => 7], ['zeilen' => 4]]);
        $this->antworten = [
            [self::schriftstueck(1, 2, 'rechnung', 'Rechnung Papierhaus', ['aussteller' => 'Papierhaus Beispiel GmbH'])],
            [self::schriftstueck(3, 3, 'rechnung', '', ['betrag' => '84,50'], fortsetzung: true)],
        ];

        $this->befehl('fundus:eingang-erkennen');

        // Zwei Aufrufe für die Teilung; das zweite Paket erfährt, wie das erste endete
        $this->assertCount(2, $this->fragen);
        $this->assertStringContainsString('Das vorige Paket endete mit einem Schriftstück ab Seite 1', $this->fragen[1]);
        $this->assertSame([[1, 2, 3]], array_map(fn ($t) => $t->seiten, app(Stapelteilung::class)->teile($version)));
        $lesung = app(KiLesungen::class)->zuSeite($version, 3);
        $this->assertNotNull($lesung);
        $this->assertSame('Rechnung Papierhaus', $lesung['titel']);
        // Felder aus beiden Paketen: der Aussteller aus dem ersten, der Betrag aus dem zweiten
        $this->assertSame(['Papierhaus Beispiel GmbH', '84,50'], [$lesung['beleg']['aussteller']['wert'], $lesung['beleg']['betrag']['wert']]);
    }

    #[Test]
    public function die_aufnahme_nimmt_die_lesung_aus_dem_eingang(): void
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'scan');
        imagepng(imagecreatetruecolor(40, 20), $pfad);
        $dokument = app(Dokumente::class)->ablegen($pfad, 'Erklaerung.png', 'Beitrittserklärung', Eingangsweg::Scan, '2027-02-09', 'beitrittserklaerung');
        unlink($pfad);
        $version = (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');
        $aufnahme = ['wert' => 'Musterfrau', 'sicherheit' => 88];
        app(KiLesungen::class)->speichern($version, [[
            'erste_seite' => 1, 'letzte_seite' => 1, 'dokumentklasse' => 'beitrittserklaerung', 'titel' => 'Beitrittserklärung Erika Musterfrau',
            'beleg' => [], 'aufnahme' => ['vorname' => ['wert' => 'Erika', 'sicherheit' => 95], 'nachname' => $aufnahme],
        ]], 'mistral-bild:mistral-medium-latest');

        app(Aufnahmevorschlaege::class)->erstellen($version);

        Http::assertNothingSent();
        $vorschlag = app(Aufnahmevorschlaege::class)->zumDokument($dokument, mitBank: true);
        $this->assertNotNull($vorschlag);
        $this->assertSame(['fertig', 'mistral-bild:mistral-medium-latest (Eingang)'], [$vorschlag['status'], $vorschlag['verfahren']]);
        $this->assertSame(['Erika', 'Musterfrau', 88], [$vorschlag['felder']['vorname'], $vorschlag['felder']['nachname'], $vorschlag['sicherheit']['nachname']]);
    }

    #[Test]
    public function die_anweisung_ist_ein_vereinsparameter_und_die_antwortform_haengt_fundus_an(): void
    {
        // Ohne eigenen Wert gilt die Vorgabe aus dem Katalog; sie ist dieselbe wie im Code
        $this->assertSame(Eingangsleser::ANWEISUNG, app(Vereinsparameter::class)->wert('dokumente.ki_anweisung', '2027-01-15'));

        app(Vereinsparameter::class)->festlegen('dokumente.ki_anweisung', '2027-02-01', 'Lies nur Rechnungen vom Bäcker.', heute: '2027-02-01');
        $anweisung = app(Eingangsleser::class)->anweisung(['rechnung' => 'Rechnung'], '2027-02-10');

        $this->assertStringStartsWith('Lies nur Rechnungen vom Bäcker.', $anweisung);
        $this->assertStringContainsString('- rechnung: Rechnung', $anweisung);
        $this->assertStringContainsString('"schriftstuecke"', $anweisung);
        $this->assertStringNotContainsString('Teile die Seiten in Schriftstücke', $anweisung);
    }
}
