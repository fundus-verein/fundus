<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingang\KiAuslesen;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Jobs\DokumentMitKiLesen;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Geschaeftsjahre;
use App\Models\Dokument;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\NachgebautesSprachmodell;
use Tests\Support\Stapelscan;
use Tests\TestCase;

/**
 * Dokumentklasse (vormals „Dokumentart“), ihre Sperre, Sammelaktionen, „Mit KI auslesen“ und die Spalte „Seiten“
 * (Fachkonzept 11.7, 11.9; 23.11.2026). Daten erfunden.
 */
final class DokumentklasseTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        $this->travelTo('2027-03-02 10:00');
    }

    private function ablegen(string $titel, ?string $klasse = null): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'kla');
        file_put_contents($pfad, "%PDF-1.4\n% {$titel}\n%%EOF\n");
        try {
            return app(Dokumente::class)->ablegen($pfad, $titel.'.pdf', $titel, Eingangsweg::Upload, '2027-03-01', $klasse);
        } finally {
            unlink($pfad);
        }
    }

    /** @return array{0: int, 1: int} */
    private function mitBeleg(string $titel): array
    {
        $dokument = $this->ablegen($titel, 'quittung');
        $jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $beleg = app(Belege::class)->ausDokumentAnlegen($jahr, 'quittung', '2027-03-01', $dokument, 'Bäckerei Beispiel', '4.20');

        return [$dokument, $beleg];
    }

    #[Test]
    public function die_datenbank_heisst_jetzt_dokumentklasse(): void
    {
        $this->assertTrue((bool) DB::scalar("select to_regclass('dokumentklasse') is not null"));
        $this->assertFalse((bool) DB::scalar("select to_regclass('dokumentart') is not null"));
        $this->assertSame(0, (int) DB::scalar("select count(*) from information_schema.columns
                                                where table_schema = 'fundus' and column_name like '%dokumentart%'"));
        $this->assertSame(0, (int) DB::scalar("select count(*) from pg_proc p join pg_namespace n on n.oid = p.pronamespace
                                                where n.nspname = 'fundus' and (p.prosrc ilike '%dokumentart%' or p.proname ilike '%dokumentart%')"));
    }

    #[Test]
    public function mit_beleg_steht_die_klasse_fest_bis_zum_storno(): void
    {
        [$dokument, $beleg] = $this->mitBeleg('Quittung Brötchen');

        $this->assertSame('Zum Dokument gibt es einen Beleg im Kassenbuch.', Dokumente::klasseFest($dokument));
        try {
            app(Dokumente::class)->klassifizieren($dokument, 'rechnung');
            $this->fail('Die Klasse ließ sich trotz Beleg ändern.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('steht fest', $e->getMessage());
        }

        // Auch am Dienst vorbei sperrt die Datenbank
        $this->expectException(QueryException::class);
        try {
            DB::transaction(function () use ($dokument): void {
                Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'am Dienst vorbei');
                DB::table('dokument')->where('id', $dokument)->update(['dokumentklasse' => 'rechnung']);
            });
        } finally {
            // Nach dem Storno ist sie wieder frei
            app(Belege::class)->stornieren($beleg, 'falsch erfasst');
            $this->assertNull(Dokumente::klasseFest($dokument));
            app(Dokumente::class)->klassifizieren($dokument, 'rechnung');
            $this->assertSame('rechnung', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));
        }
    }

    #[Test]
    public function eine_zugeordnete_beitrittserklaerung_steht_fest(): void
    {
        $dokument = $this->ablegen('Beitritt Muster', 'beitrittserklaerung');
        $this->assertNull(Dokumente::klasseFest($dokument));

        $partner = app(Partnerverwaltung::class)->personAnlegen('2027-01-01', ['vorname' => 'Erika', 'nachname' => 'Muster']);
        app(Dokumente::class)->partnerBezug($dokument, $partner, Bezugsrolle::Betrifft);

        $this->assertSame('Die Beitrittserklärung ist schon einem Partner zugeordnet.', Dokumente::klasseFest($dokument));
    }

    #[Test]
    public function feste_hauptklasse_bleibt_und_die_sammelaktion_ueberspringt(): void
    {
        // Schriftführung bearbeitet Dokumente, die Kasse sieht die Quittungen
        $this->anmelden(Rolle::Schriftfuehrung, Rolle::Kasse);
        [$fest] = $this->mitBeleg('Quittung Kaffee');
        $frei = $this->ablegen('Quittung lose', 'quittung');
        $neu = $this->ablegen('Unbekannt');

        // Mit Beleg ist das Dokument erledigt; der Filter zeigt hier alle
        // Der Dialog „Klassen“ geht immer (weitere Klassen); nur die feste Hauptklasse ist gesperrt (18.12.2026)
        Livewire::test(Dokumentliste::class, ['activeTab' => 'alle'])->filterTable('erledigt', '')
            ->mountAction(TestAction::make('klassifizieren')->table(Dokument::find($fest)))
            ->assertFormFieldDisabled('dokumentklasse')
            ->callMountedAction(['dokumentklasse' => 'rechnung', 'weitere' => []])
            ->assertHasNoFormErrors()
            ->selectTableRecords([$fest, $frei])
            ->callAction(TestAction::make('klasseSetzen')->table()->bulk(), ['dokumentklasse' => 'rechnung'])
            ->assertNotified('1 Dokument übersprungen');

        $this->assertSame('quittung', DB::table('dokument')->where('id', $fest)->value('dokumentklasse'));
        $this->assertSame('rechnung', DB::table('dokument')->where('id', $frei)->value('dokumentklasse'));

        // Im Eingang klassifiziert die Sammelaktion; das Dokument wandert in die übrigen Reiter
        Livewire::test(Dokumentliste::class, ['activeTab' => 'eingang'])
            ->assertCanSeeTableRecords([Dokument::find($neu)])
            ->selectTableRecords([$neu])
            ->callAction(TestAction::make('klasseSetzen')->table()->bulk(), ['dokumentklasse' => 'protokoll'])
            ->assertCanNotSeeTableRecords([Dokument::find($neu)]);
        $this->assertSame('klassifiziert', DB::table('dokument')->where('id', $neu)->value('status'));
    }

    #[Test]
    public function mit_ki_auslesen_stellt_nur_lesbares_in_die_warteschlange(): void
    {
        Queue::fake();
        $this->anmelden(Rolle::Schriftfuehrung);
        $eingang = $this->ablegen('Brief');
        $protokoll = $this->ablegen('Protokoll', 'protokoll');

        // KI aus: nichts zu lesen, Knopf ausgegraut
        $this->assertFalse(app(KiAuslesen::class)->bereit());
        Livewire::test(Dokumentliste::class, ['activeTab' => 'eingang'])
            ->assertActionDisabled(TestAction::make('kiAuslesen')->table()->bulk());

        app(Vereinsparameter::class)->festlegen('dokumente.ki_eingang', '2027-01-01', true, heute: '2027-01-01');
        $this->app->instance(Sprachmodell::class, new NachgebautesSprachmodell);

        $this->assertSame(KiAuslesen::EINGANG, app(KiAuslesen::class)->was($eingang));
        $this->assertNull(app(KiAuslesen::class)->was($protokoll));
        $this->assertSame(['angefordert' => 1, 'uebersprungen' => 1], app(KiAuslesen::class)->anfordern([$eingang, $protokoll]));
        Queue::assertPushed(DokumentMitKiLesen::class, fn (DokumentMitKiLesen $job): bool => $job->dokumentId === $eingang);
        Queue::assertPushed(DokumentMitKiLesen::class, 1);
    }

    #[Test]
    public function die_seitenzahl_kommt_beim_ablegen_und_wird_einmal_nachgetragen(): void
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'sei');
        Stapelscan::schreiben([['zeilen' => 2], ['zeilen' => 3], ['leer' => true]], $pfad);
        try {
            $stapel = app(Dokumente::class)->ablegen($pfad, 'scan.pdf', 'Scan', Eingangsweg::Scan, '2027-03-01');
        } finally {
            unlink($pfad);
        }
        $kaputt = $this->ablegen('Kaputt');

        $this->assertSame(3, (int) DB::table('dokument_version')->where('dokument_id', $stapel)->value('seitenzahl'));
        // Die erfundene „PDF“ ist keine: zählt als 0, in der Liste „?“
        $this->assertSame(0, (int) DB::table('dokument_version')->where('dokument_id', $kaputt)->value('seitenzahl'));
        $this->assertSame(3, Dokument::liste()->where('dokument.id', $stapel)->firstOrFail()->seiten);

        // Bestand ohne Zahl (wie vor dem Update): dieselbe Datei als Version 2, eingetragen ohne Seitenzahl
        $erste = DB::table('dokument_version')->where('dokument_id', $stapel)->sole();
        $version = DB::transaction(function () use ($erste): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::System, 'Bestand wie vor dem Update');

            return (int) DB::table('dokument_version')->insertGetId([
                'dokument_id' => $erste->dokument_id, 'nummer' => 2, 'dateiname' => $erste->dateiname, 'mime' => $erste->mime,
                'groesse' => $erste->groesse, 'sha256' => $erste->sha256, 'grund' => 'Bestand', 'hochgeladen_von' => $erste->hochgeladen_von,
                'hochgeladen_am' => $erste->hochgeladen_am,
            ]);
        });
        $this->assertNull(DB::table('dokument_version')->where('id', $version)->value('seitenzahl'));

        $lauf = $this->artisan('fundus:seitenzahlen-nachtragen');
        $this->assertInstanceOf(PendingCommand::class, $lauf);
        $lauf->expectsOutput('1 Dokumentversion(en) gezählt.')->assertSuccessful()->run();
        $this->assertSame(3, (int) DB::table('dokument_version')->where('id', $version)->value('seitenzahl'));
        $this->assertSame(0, app(Dokumente::class)->seitenzahlenNachtragen());

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($version): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::System, 'Seitenzahl ändern');
            DB::table('dokument_version')->where('id', $version)->update(['seitenzahl' => 4]);
        });
    }
}
