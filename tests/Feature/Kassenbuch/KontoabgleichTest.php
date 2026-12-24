<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Kassenbuch\Kontoabgleichliste;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoabgleiche;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Models\Kontoabgleich;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Kontoabgleich und Kassenbericht (Fachkonzept 10.7, I51) */
final class KontoabgleichTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $giro;

    private int $kasse;

    private string $heute;

    private Kontoabgleiche $abgleiche;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        // Ein Abgleich liegt nie in der Zukunft, darum hier im laufenden Jahr
        $this->heute = now()->toDateString();
        app(Geschaeftsjahre::class)->anlegen((int) now()->format('Y'));
        $konten = app(Geldkonten::class);
        $this->giro = $konten->anlegen(Kontoart::Girokonto, now()->startOfYear()->toDateString(), 'Testgiro');
        $this->kasse = $konten->anlegen(Kontoart::Barkasse, now()->startOfYear()->toDateString(), 'Testkasse');
        $this->abgleiche = app(Kontoabgleiche::class);

        $this->anmelden(Rolle::Kasse);
        app(Kontoumsaetze::class)->erfassen($this->giro, $this->heute, '250.00');
        app(Kontoumsaetze::class)->erfassen($this->kasse, $this->heute, '87.35');
    }

    private function anmelden(Rolle $rolle, ?string $bezug = null): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'.$rolle->value));
        $this->aktiveRolle($user, $rolle, bezug: $bezug);
        $this->actingAs($user);
    }

    private function abgleich(int $id): \stdClass
    {
        return DB::table('kontoabgleich')->where('id', $id)->sole();
    }

    #[Test]
    public function den_bestand_laut_fundus_rechnet_die_datenbank(): void
    {
        $a = $this->abgleich($this->abgleiche->erfassen($this->giro, $this->heute, '250.00'));

        $this->assertSame(['250.00', '250.00', '0.00'], [$a->saldo_ist, $a->saldo_system, $a->differenz]);
    }

    #[Test]
    public function eine_differenz_braucht_eine_erklaerung(): void
    {
        try {
            $this->abgleiche->erfassen($this->giro, $this->heute, '240.00');
            $this->fail('Differenz ohne Erklärung angenommen');
        } catch (QueryException $e) {
            $this->assertStringContainsString('kontoabgleich_differenz_erklaert', $e->getMessage());
        }

        $a = $this->abgleich($this->abgleiche->erfassen($this->giro, $this->heute, '240.00', kommentar: 'Gebühr fehlt, Buchung folgt'));
        $this->assertSame('-10.00', $a->differenz);
    }

    #[Test]
    public function kassenbericht_mit_zaehlung(): void
    {
        // 50 + 20 + 10 + 5 + 2 + 0,20 + 0,10 + 0,05 = 87,35
        $zaehlung = [5000 => 1, 2000 => 1, 1000 => 1, 500 => 1, 200 => 1, 20 => 1, 10 => 1, 5 => 1, 1 => 0];
        $id = $this->abgleiche->erfassen($this->kasse, $this->heute, Kontoabgleiche::summe($zaehlung), $zaehlung);

        $a = $this->abgleich($id);
        $this->assertSame('0.00', $a->differenz);
        $this->assertArrayNotHasKey('1', json_decode($a->zaehlung, true), 'leere Positionen fallen weg');
    }

    #[Test]
    public function die_datenbank_prueft_die_zaehlung(): void
    {
        foreach ([
            'Summe passt nicht' => [[5000 => 1], '87.35'],
            'keine Stückelung' => [[300 => 1], '3.00'],
            'negative Anzahl' => [[500 => -1], '-5.00'],
        ] as $fall => [$zaehlung, $saldo]) {
            try {
                DB::transaction(fn () => $this->abgleiche->erfassen($this->kasse, $this->heute, $saldo, $zaehlung, 'Test'));
                $this->fail($fall);
            } catch (QueryException $e) {
                $this->assertStringContainsString('Zählung', $e->getMessage(), $fall);
            }
        }
    }

    #[Test]
    public function barkasse_nur_mit_zaehlung_und_nie_in_der_zukunft(): void
    {
        foreach ([
            [$this->kasse, $this->heute, 'Zählung'],
            [$this->giro, now()->addDay()->toDateString(), 'Zukunft'],
        ] as [$konto, $tag, $text]) {
            try {
                DB::transaction(fn () => $this->abgleiche->erfassen($konto, $tag, '87.35'));
                $this->fail($text);
            } catch (QueryException $e) {
                $this->assertStringContainsString($text, $e->getMessage());
            }
        }
    }

    #[Test]
    public function i51_fehlender_kassenbericht_bis_gezaehlt_ist(): void
    {
        $fehlen = $this->abgleiche->fehlendeKassenberichte();
        $this->assertSame([[$this->kasse, 'Testkasse', $this->heute]], array_map(fn (\stdClass $f): array => [(int) $f->geldkonto_id, $f->geldkonto, $f->tag], $fehlen));
        $listen = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(1, $listen['Kassenberichte fehlen']['anzahl']);

        $this->abgleiche->erfassen($this->kasse, $this->heute, '87.35', [5000 => 1, 2000 => 1, 1000 => 1, 500 => 1, 200 => 1, 20 => 1, 10 => 1, 5 => 1]);
        $this->assertSame([], $this->abgleiche->fehlendeKassenberichte());
    }

    #[Test]
    public function zaehlprotokoll_zum_ausdrucken(): void
    {
        $id = $this->abgleiche->erfassen($this->kasse, $this->heute, '87.35', [5000 => 1, 2000 => 1, 1000 => 1, 500 => 1, 200 => 1, 20 => 1, 10 => 1, 5 => 1]);
        $bank = $this->abgleiche->erfassen($this->giro, $this->heute, '250.00');
        $url = fn (int $abgleich): string => route('filament.verwaltung.kassenbericht.zaehlprotokoll', ['abgleich' => $abgleich]);

        $this->get($url($id))->assertOk()
            ->assertSee('Kassenzählprotokoll')->assertSee('Testkasse')->assertSee('87,35 €')->assertSee('Zweite Person');
        // Ein Bankabgleich hat keine Zählung
        $this->get($url($bank))->assertNotFound();

        Livewire::test(Kontoabgleichliste::class)
            ->assertActionVisible(TestAction::make('zaehlprotokoll')->table(Kontoabgleich::findOrFail($id)))
            ->assertActionHidden(TestAction::make('zaehlprotokoll')->table(Kontoabgleich::findOrFail($bank)));

        // Ohne Recht auf Einzelbuchungen nicht abrufbar
        $this->anmelden(Rolle::Schriftfuehrung);
        $this->get($url($id))->assertNotFound();
    }

    #[Test]
    public function unterschriebenes_zaehlprotokoll_einmal_nachreichen(): void
    {
        Storage::fake('dokumente');
        Storage::fake('local');
        $id = $this->abgleiche->erfassen($this->kasse, $this->heute, '87.35', [5000 => 1, 2000 => 1, 1000 => 1, 500 => 1, 200 => 1, 20 => 1, 10 => 1, 5 => 1]);
        $abgleich = fn (): Kontoabgleich => Kontoabgleich::liste()->findOrFail($id);
        $scan = fn (): UploadedFile => UploadedFile::fake()->createWithContent('zaehlprotokoll.pdf', "%PDF-1.4\n%Testscan\n%%EOF\n");

        Livewire::test(Kontoabgleichliste::class)
            ->assertActionVisible(TestAction::make('nachreichen')->table($abgleich()))
            ->assertActionEnabled(TestAction::make('nachreichen')->table($abgleich()))
            ->callAction(TestAction::make('nachreichen')->table($abgleich()), ['datei' => $scan(), 'ablageort' => 'Kassenordner'])
            ->assertHasNoActionErrors()
            ->assertNotified('Zählprotokoll als Beleg abgelegt');

        $beleg = DB::table('beleg')->where('id', $abgleich()->beleg_id)->sole();
        $this->assertSame(['kassenzaehlprotokoll', $this->heute, '87.35', 'Kassenordner'], [$beleg->belegart, $beleg->belegdatum, $beleg->betrag, $beleg->ablageort]);
        $this->assertNotNull($beleg->dokument_id);
        $this->assertSame($beleg->belegnummer, $abgleich()->belegnummer);
        Livewire::test(Kontoabgleichliste::class)->assertActionHidden(TestAction::make('nachreichen')->table($abgleich()));

        // Einmalig: ein zweiter Beleg wird abgewiesen, auch an der Anwendung vorbei
        try {
            DB::table('kontoabgleich')->where('id', $id)->update(['beleg_id' => null]);
            $this->fail('Beleg wieder entfernt');
        } catch (QueryException $e) {
            $this->assertStringContainsString('ändert sich nie', $e->getMessage());
        }
    }

    #[Test]
    public function ausser_dem_beleg_aendert_sich_am_abgleich_nichts(): void
    {
        $id = $this->abgleiche->erfassen($this->giro, $this->heute, '250.00');

        $this->expectException(QueryException::class);
        DB::table('kontoabgleich')->where('id', $id)->update(['saldo_ist' => '251.00']);
    }

    #[Test]
    public function ohne_bewegung_wird_spaetestens_nach_einem_monat_gezaehlt(): void
    {
        $jahr = now()->format('Y');
        $faellig = fn (string $heute): array => array_values(array_map(fn (\stdClass $k): array => [$k->geldkonto, $k->letzte, $k->faellig],
            array_filter($this->abgleiche->faelligeZaehlungen($heute), fn (\stdClass $k): bool => (int) $k->geldkonto_id === $this->kasse)));

        // Noch nie gezählt: ab Beginn des Kontos läuft die Frist (Vorgabe 1 Monat)
        $this->assertSame([], $faellig("{$jahr}-01-15"));
        $this->assertSame([['Testkasse', null, "{$jahr}-02-01"]], $faellig("{$jahr}-02-02"));

        // Nach einer Zählung beginnt die Frist neu
        $this->abgleiche->erfassen($this->kasse, $this->heute, '87.35', [5000 => 1, 2000 => 1, 1000 => 1, 500 => 1, 200 => 1, 20 => 1, 10 => 1, 5 => 1]);
        $inEinemMonat = now()->addMonthNoOverflow()->toDateString();
        $this->assertSame([], $faellig($inEinemMonat));
        $this->assertSame([['Testkasse', $this->heute, $inEinemMonat]], $faellig(now()->addMonthNoOverflow()->addDay()->toDateString()));
        $listen = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(0, $listen['Kassenzählung fällig']['anzahl']);

        // Der Verein kann den Abstand verlängern (Vereinsparameter)
        app(Vereinsparameter::class)->festlegen('kassenbuch.kassenzaehlung_abstand_monate', $this->heute, 3, kommentar: 'Test', heute: $this->heute);
        $this->assertSame([], $faellig(now()->addMonthsNoOverflow(2)->toDateString()));
    }

    #[Test]
    public function kasse_zaehlt_in_der_oberflaeche(): void
    {
        Livewire::test(Kontoabgleichliste::class)
            ->assertSee('Kassenbericht fehlt')
            ->mountAction(TestAction::make('erfassen')->table())
            ->fillForm(['geldkonto_id' => $this->kasse, 'stichtag' => $this->heute, 'zaehlung' => ['s5000' => 1, 's2000' => 1, 's1000' => 1, 's500' => 1]], 'mountedActionSchema0')
            ->assertSee('Differenz')
            // 85,00 gezählt, 87,35 laut Fundus: ohne Erklärung nicht
            ->callMountedAction()
            ->assertHasFormErrors(['kommentar'])
            ->fillForm(['kommentar' => 'Kleingeld fehlt, Korrekturbuchung folgt'], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Kassenbericht erfasst');

        $a = DB::table('kontoabgleich')->where('geldkonto_id', $this->kasse)->sole();
        $this->assertSame(['85.00', '-2.35'], [$a->saldo_ist, $a->differenz]);
    }

    #[Test]
    public function abgleich_eines_bankkontos_in_der_oberflaeche(): void
    {
        Livewire::test(Kontoabgleichliste::class)
            ->callAction(TestAction::make('erfassen')->table(), ['geldkonto_id' => $this->giro, 'stichtag' => $this->heute, 'saldo_ist' => '250,00'])
            ->assertHasNoFormErrors()
            ->assertNotified('Abgleich erfasst');

        $this->assertSame('0.00', DB::table('kontoabgleich')->where('geldkonto_id', $this->giro)->value('differenz'));
    }

    #[Test]
    public function kassenpruefung_sieht_aber_erfasst_nicht(): void
    {
        $this->abgleiche->erfassen($this->giro, $this->heute, '250.00');
        $this->anmelden(Rolle::Kassenpruefung, '['.now()->startOfYear()->toDateString().','.now()->addYear()->startOfYear()->toDateString().')');

        Livewire::test(Kontoabgleichliste::class)
            ->assertCanSeeTableRecords(Kontoabgleich::all())
            ->assertActionDisabled(TestAction::make('erfassen')->table());
    }
}
