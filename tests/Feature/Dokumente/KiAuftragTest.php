<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingang\KiAuftraege;
use App\Dokumente\Eingang\KiAuslesen;
use App\Dokumente\Eingang\KiStatus;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Jobs\DokumentMitKiLesen;
use App\Models\Dokument;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\Support\NachgebautesSprachmodell;
use Tests\TestCase;

/**
 * Stand der KI je Dokument (ki_auftrag) und die Spalte „KI“ der Dokumentliste (Fachkonzept 11.9; 23.11.2026). Daten erfunden.
 */
final class KiAuftragTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        $this->travelTo('2027-03-02 10:00');
        app(Vereinsparameter::class)->festlegen('dokumente.ki_eingang', '2027-01-01', true, heute: '2027-01-01');
        $this->app->instance(Sprachmodell::class, new NachgebautesSprachmodell);
    }

    private function ablegen(string $titel, ?string $klasse = null): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'kia');
        file_put_contents($pfad, "%PDF-1.4\n% {$titel}\n%%EOF\n");
        try {
            return app(Dokumente::class)->ablegen($pfad, $titel.'.pdf', $titel, Eingangsweg::Upload, '2027-03-01', $klasse);
        } finally {
            unlink($pfad);
        }
    }

    private function kiStand(int $dokumentId, int $dauer = 60): KiStatus
    {
        return KiStatus::zu(Dokument::liste()->where('dokument.id', $dokumentId)->firstOrFail(), $dauer);
    }

    #[Test]
    public function der_knopf_traegt_den_auftrag_sofort_als_wartend_ein(): void
    {
        Queue::fake();
        $erstes = $this->ablegen('Brief eins');
        $zweites = $this->ablegen('Brief zwei');
        $ohne = $this->ablegen('Brief drei');

        app(KiAuslesen::class)->anfordern([$erstes, $zweites]);

        Queue::assertPushed(DokumentMitKiLesen::class, fn (DokumentMitKiLesen $job): bool => $job->dokumentId === $zweites && $job->auftragId !== null);
        $this->assertSame('wartet (Platz 1)', $this->kiStand($erstes)->text);
        $this->assertSame('wartet (Platz 2)', $this->kiStand($zweites)->text);
        $this->assertSame(KiStatus::OHNE, $this->kiStand($ohne)->text);
        $this->assertTrue(app(KiAuftraege::class)->inArbeit());
    }

    #[Test]
    public function der_hintergrund_fuehrt_den_auftrag_bis_fertig_oder_nichts(): void
    {
        Queue::fake();
        $brief = $this->ablegen('Brief');
        $protokoll = $this->ablegen('Protokoll', 'protokoll');
        $auftraege = app(KiAuftraege::class);

        // Läuft: Balken wächst mit der Zeit gegen die typische Dauer und bleibt unter 100 %
        $auftrag = $auftraege->anfordern($brief);
        $auftraege->beginnen($auftrag);
        $this->travel(30)->seconds();
        $laeuft = $this->kiStand($brief, 60);
        $this->assertSame(KiStatus::LAEUFT, $laeuft->zustand);
        $this->assertSame(50, $laeuft->prozent);
        $this->travel(300)->seconds();
        $this->assertSame(95, $this->kiStand($brief, 60)->prozent);

        // Bei einem Protokoll gibt es nichts zu lesen: „nichts zu lesen“
        $nichts = $auftraege->anfordern($protokoll);
        (new DokumentMitKiLesen($protokoll, $nichts))->handle(app(KiAuslesen::class), $auftraege);
        $this->assertSame('nichts', DB::table('ki_auftrag')->where('id', $nichts)->value('status'));
        $this->assertSame(KiStatus::NICHTS, $this->kiStand($protokoll)->zustand);
    }

    #[Test]
    public function ein_absturz_wird_zum_fehler_mit_verstaendlicher_meldung(): void
    {
        $brief = $this->ablegen('Brief');
        $auftraege = app(KiAuftraege::class);
        $auftrag = $auftraege->anfordern($brief);
        $auftraege->beginnen($auftrag);

        // So meldet Laravel einen Auftrag, dessen Prozess abgestürzt ist (Speicher), beim nächsten Abholen
        (new DokumentMitKiLesen($brief, $auftrag))->failed(new MaxAttemptsExceededException('attempted too many times'));

        $status = $this->kiStand($brief);
        $this->assertSame(KiStatus::FEHLER, $status->zustand);
        $this->assertSame(KiAuftraege::ABBRUCH, $status->hinweis);
        $this->assertFalse($auftraege->inArbeit());
    }

    #[Test]
    public function ein_haengender_zeitplanlauf_gilt_spaeter_als_abgebrochen(): void
    {
        $brief = $this->ablegen('Brief');
        $version = (int) DB::table('dokument_version')->where('dokument_id', $brief)->value('id');
        $auftraege = app(KiAuftraege::class);
        // Ein Lauf, der nie zurückkommt (der Prozess wurde beendet): von Hand als „läuft“ hinterlassen
        DB::table('ki_auftrag')->insert(['dokument_id' => $brief, 'anlass' => 'zeitplan', 'status' => 'laeuft', 'begonnen_am' => now()]);
        $this->assertSame(KiStatus::LAEUFT, $this->kiStand($brief)->zustand);

        $this->travel(KiAuftraege::ABGEBROCHEN_NACH + 1)->seconds();
        $this->assertSame(KiStatus::FEHLER, $this->kiStand($brief)->zustand, 'zeigt schon vor dem Aufräumen „Fehler“');
        $this->assertSame(1, $auftraege->aufraeumen());

        // Ein normaler Zeitplanlauf hinterlässt „fertig“
        $auftraege->zeitplan($version, fn (): null => null);
        $this->assertSame('fertig', DB::table('ki_auftrag')->where('dokument_id', $brief)->orderByDesc('id')->value('status'));
    }

    #[Test]
    public function ein_langer_lauf_mit_lebenszeichen_zeigt_den_echten_fortschritt_und_bricht_nicht_ab(): void
    {
        // 26.11.2026: Ein großer Stapel stand nach 16 Minuten auf „Fehler“, obwohl er noch las
        $stapel = $this->ablegen('Stapel');
        $auftraege = app(KiAuftraege::class);
        $id = (int) DB::table('ki_auftrag')->insertGetId(['dokument_id' => $stapel, 'anlass' => 'zeitplan', 'status' => 'laeuft', 'begonnen_am' => now(), 'lebenszeichen_am' => now()]);
        $melden = $auftraege->melder($id);

        $this->travel(KiAuftraege::ABGEBROCHEN_NACH - 60)->seconds();
        $melden(12, 23, 'Texterkennung');
        $this->travel(KiAuftraege::ABGEBROCHEN_NACH - 60)->seconds();

        // Läuft länger als ABGEBROCHEN_NACH, hat sich aber vor einer Minute gemeldet
        $status = $this->kiStand($stapel);
        $this->assertSame([KiStatus::LAEUFT, 52, '12/23', false], [$status->zustand, $status->prozent, $status->stand, $status->geschaetzt]);
        $this->assertStringStartsWith('Texterkennung: 12 von 23 fertig, seit 30 min', (string) $status->hinweis);
        $this->assertSame(0, $auftraege->aufraeumen());

        // Erst wer ABGEBROCHEN_NACH lang schweigt, gilt als abgebrochen
        $this->travel(61)->seconds();
        $this->assertSame(KiStatus::FEHLER, $this->kiStand($stapel)->zustand);
        $this->assertSame(1, $auftraege->aufraeumen());
    }

    #[Test]
    public function ein_offener_vorschlag_ist_neu_bis_jemand_das_dokument_oeffnet(): void
    {
        $quittung = $this->ablegen('Quittung', 'quittung');
        $version = (int) DB::table('dokument_version')->where('dokument_id', $quittung)->value('id');
        Kontextpflicht::testaufbau(fn () => DB::table('ki_vorschlag')->insert(['art' => 'beleg', 'dokument_version_id' => $version, 'seiten' => '{1}', 'status' => 'fertig',
            'verfahren' => 'tesseract+ollama:qwen3:4b', 'felder' => '{"felder": {"betrag": "12,00"}}']));
        DB::table('ki_auftrag')->insert(['dokument_id' => $quittung, 'anlass' => 'knopf', 'status' => 'fertig',
            'begonnen_am' => now()->subMinute(), 'beendet_am' => now()]);

        $status = $this->kiStand($quittung);
        $this->assertSame([KiStatus::GELESEN, true, true], [$status->zustand, $status->vorschlag, $status->neu]);
        $this->assertSame(60, app(KiAuftraege::class)->typischeDauer());

        app(KiAuftraege::class)->gesehen($quittung);
        $status = $this->kiStand($quittung);
        $this->assertSame([true, false], [$status->vorschlag, $status->neu]);
    }

    #[Test]
    public function die_liste_zeigt_die_spalte_ki_und_laedt_nur_waehrend_der_arbeit_nach(): void
    {
        Queue::fake();
        $this->anmelden(Rolle::Schriftfuehrung);
        $brief = $this->ablegen('Brief');

        Livewire::test(Dokumentliste::class, ['activeTab' => 'eingang'])
            ->assertTableColumnExists('ki')
            ->assertDontSeeHtml('wire:poll');

        app(KiAuslesen::class)->anfordern([$brief]);
        Livewire::test(Dokumentliste::class, ['activeTab' => 'eingang'])->call('loadTable')
            ->assertSee('wartet (Platz 1)')
            ->assertSeeHtml('wire:poll.5s');
    }
}
