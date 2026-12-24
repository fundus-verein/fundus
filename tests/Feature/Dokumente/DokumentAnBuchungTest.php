<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Models\Buchung;
use App\Models\Dokument;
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
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/**
 * Dokumente als „Anlage zu“ einer Buchung, ohne Beleg zu sein (Fachkonzept 11.7; 23.11.2026), und der Bezug-Dialog
 * der Dokumentliste mit Zielauswahl und „Bezug lösen“.
 */
final class DokumentAnBuchungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string PDF = "%PDF-1.4\n% Testschreiben\n%%EOF\n";

    private int $giro;

    private int $beitrag;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        Storage::fake('local');

        app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->beitrag = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
    }

    private function anmelden(Rolle $rolle = Rolle::Kasse): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);
    }

    private function buchung(): int
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-03-01', '30.00');

        return app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-01', 'Testbuchung Spende', [$umsatz], [
            new Buchungszeile('30.00', $this->beitrag, Sphaere::Ideell),
        ]);
    }

    private function dokument(string $titel = 'Schreiben zur Spende', ?string $klasse = 'schriftverkehr'): int
    {
        $pfad = tempnam(sys_get_temp_dir(), 'fundus');
        file_put_contents($pfad, self::PDF.$titel);

        return app(Dokumente::class)->ablegen($pfad, $titel.'.pdf', $titel, Eingangsweg::Upload, '2027-03-02', $klasse);
    }

    private function zeile(int $buchungId): Buchung
    {
        $buchung = Buchung::liste()->find($buchungId);
        $this->assertInstanceOf(Buchung::class, $buchung);

        return $buchung;
    }

    #[Test]
    public function vorhandenes_dokument_haengt_als_anlage_an_der_buchung_ohne_beleg_zu_werden(): void
    {
        $this->anmelden();
        $buchung = $this->buchung();
        $dokument = $this->dokument();

        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('anhaengen')->table($this->zeile($buchung)), ['dokument_id' => $dokument, 'rolle' => Bezugsrolle::AnlageZu->value])
            ->assertHasNoActionErrors()
            ->assertNotified('Angehängt')
            // Kein Beleg: Festschreiben bleibt gesperrt (I18)
            ->assertActionDisabled(TestAction::make('festschreiben')->table($this->zeile($buchung)));

        $bezug = DB::table('dokument_bezug')->where('buchung_id', $buchung)->sole();
        $this->assertSame([$dokument, 'Anlage zu'], [(int) $bezug->dokument_id, $bezug->rolle]);
        $this->assertSame(0, DB::table('beleg')->count());
        // Die Klasse bleibt änderbar: eine Anlage ist kein Beleg
        $this->assertNull(DB::scalar('select fundus.dokument_klasse_fest(?)', [$dokument]));

        // „Ansehen“ zeigt das Dokument unter „Weitere Dokumente“, die Dokumentliste die Buchung unter „Betrifft“
        $this->assertStringContainsString('Weitere Dokumente', Buchungsliste::ansicht($buchung)->render());
        $this->assertStringContainsString('Schreiben zur Spende', Buchungsliste::ansicht($buchung)->render());
        $this->assertSame('Buchung Nr. '.$buchung, Dokument::liste()->find($dokument)?->bezuege);
    }

    #[Test]
    public function neue_datei_wird_abgelegt_und_angehaengt_auch_an_einer_festgeschriebenen_buchung(): void
    {
        $this->anmelden();
        $buchung = $this->buchung();
        $beleg = Kontextpflicht::testaufbau(fn () => DB::table('beleg')->insertGetId(['geschaeftsjahr_id' => DB::table('geschaeftsjahr')->value('id'), 'belegart' => 'quittung',
            'belegnummer' => '2027-0001', 'belegdatum' => '2027-03-01', 'ablageort' => 'Ordner']));
        Kontextpflicht::testaufbau(fn () => DB::table('belegverknuepfung')->insert(['beleg_id' => $beleg, 'buchung_id' => $buchung]));
        app(Buchungen::class)->festschreiben([$buchung]);

        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('anhaengen')->table($this->zeile($buchung)), [
                'datei' => UploadedFile::fake()->createWithContent('Vereinbarung.pdf', self::PDF.'Vereinbarung'),
                'dokumentklasse' => 'schriftverkehr',
                'rolle' => Bezugsrolle::AnlageZu->value,
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Abgelegt und angehängt');

        $dokument = DB::table('dokument')->where('titel', 'Vereinbarung')->sole();
        $this->assertSame('schriftverkehr', $dokument->dokumentklasse);
        $this->assertTrue(DB::table('dokument_bezug')->where(['buchung_id' => $buchung, 'dokument_id' => $dokument->id])->exists());
        $this->assertSame('festgeschrieben', DB::table('buchung')->where('id', $buchung)->value('status'));
    }

    #[Test]
    public function anlage_loesen_braucht_eine_begruendung_und_verwerfen_loest_alle_anlagen(): void
    {
        $this->anmelden();
        $buchung = $this->buchung();
        $erstes = $this->dokument('Erstes Schreiben');
        $zweites = $this->dokument('Zweites Schreiben');
        app(Dokumente::class)->buchungBezug($erstes, $buchung);
        app(Dokumente::class)->buchungBezug($zweites, $buchung);
        $bezug = (int) DB::table('dokument_bezug')->where('dokument_id', $erstes)->value('id');

        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('anlageLoesen')->table($this->zeile($buchung)), ['bezug_id' => $bezug, 'begruendung' => ''])
            ->assertHasActionErrors(['begruendung']);
        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('anlageLoesen')->table($this->zeile($buchung)), ['bezug_id' => $bezug, 'begruendung' => 'Falsche Buchung'])
            ->assertHasNoActionErrors()
            ->assertNotified('Gelöst');
        $this->assertSame([$zweites], DB::table('dokument_bezug')->where('buchung_id', $buchung)->pluck('dokument_id')->map(intval(...))->all());

        // Verwerfen löst die übrigen Anlagen; die Dokumente bleiben in der Ablage
        app(Buchungen::class)->verwerfen($buchung, 'Doppelt erfasst');
        $this->assertSame(0, DB::table('dokument_bezug')->where('buchung_id', $buchung)->count());
        $this->assertSame(2, DB::table('dokument')->whereIn('id', [$erstes, $zweites])->count());
    }

    #[Test]
    public function ein_dokument_haengt_hoechstens_einmal_an_derselben_buchung(): void
    {
        $this->anmelden();
        $buchung = $this->buchung();
        $dokument = $this->dokument();
        app(Dokumente::class)->buchungBezug($dokument, $buchung);

        $this->expectException(\DomainException::class);
        app(Dokumente::class)->buchungBezug($dokument, $buchung);
    }

    #[Test]
    public function die_datenbank_verlangt_genau_ein_ziel(): void
    {
        $this->anmelden();
        $buchung = $this->buchung();
        $dokument = $this->dokument();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('dokument_bezug_genau_ein_ziel');
        Kontextpflicht::testaufbau(fn () => DB::table('dokument_bezug')->insert(['dokument_id' => $dokument, 'rolle' => 'betrifft', 'buchung_id' => $buchung,
            'partner_id' => DB::table('partner')->insertGetId(['typ' => 'person'])]));
    }

    #[Test]
    public function bezug_dialog_der_dokumentliste_waehlt_die_buchung_und_loest_den_bezug_wieder(): void
    {
        $this->anmelden();
        $buchung = $this->buchung();
        $dokument = $this->dokument();
        $zeile = fn (): Dokument => Dokument::liste()->findOrFail($dokument);

        Livewire::test(Dokumentliste::class, ['reiter' => 'alle'])
            ->callAction(TestAction::make('bezug')->table($zeile()), ['ziel' => 'buchung', 'buchung_id' => $buchung, 'rolle' => Bezugsrolle::AnlageZu->value])
            ->assertHasNoActionErrors()
            ->assertNotified('Verknüpft');
        $bezug = (int) DB::table('dokument_bezug')->where(['dokument_id' => $dokument, 'buchung_id' => $buchung])->value('id');
        $this->assertGreaterThan(0, $bezug);

        Livewire::test(Dokumentliste::class, ['reiter' => 'alle'])
            ->callAction(TestAction::make('bezugLoesen')->table($zeile()), ['bezug_id' => $bezug, 'begruendung' => 'Falsch zugeordnet'])
            ->assertHasNoActionErrors()
            ->assertNotified('Gelöst');
        $this->assertFalse(DB::table('dokument_bezug')->where('id', $bezug)->exists());
        // Die Begründung steht im Änderungsprotokoll (G10)
        $this->assertTrue(DB::table('aenderungsprotokoll')->where('tabelle', 'dokument_bezug')->where('kommentar', 'Falsch zugeordnet')->exists());
    }

    #[Test]
    public function ohne_recht_auf_das_kassenbuch_steht_die_buchung_nicht_zur_wahl(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $buchung = $this->buchung();
        $dokument = $this->dokument();

        Livewire::test(Dokumentliste::class, ['reiter' => 'alle'])
            ->callAction(TestAction::make('bezug')->table(Dokument::liste()->findOrFail($dokument)), ['ziel' => 'buchung', 'buchung_id' => $buchung, 'rolle' => 'betrifft'])
            ->assertHasActionErrors(['ziel']);
        $this->assertSame(0, DB::table('dokument_bezug')->count());
    }
}
