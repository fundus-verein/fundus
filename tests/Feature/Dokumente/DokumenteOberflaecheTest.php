<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Models\Dokument;
use App\Models\User;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Post & Dokumente › Dokumente: ablegen, sehen nach Recht, herunterladen nur mit Recht */
final class DokumenteOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string PDF = "%PDF-1.4\n% Testrechnung\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        Storage::fake('local');
    }

    private function anmelden(Rolle $rolle, ?string $bezug = null): int
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, $rolle, bezug: $bezug);
        $this->actingAs($user);

        return $user->id;
    }

    /** Ein Dokument direkt über den Dienst ablegen (für Tests, die nicht das Hochladen prüfen) */
    private function dokument(string $titel, ?string $art = null, string $inhalt = self::PDF, Eingangsweg $weg = Eingangsweg::Upload): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'dok');
        file_put_contents($pfad, $inhalt);
        try {
            return app(Dokumente::class)->ablegen($pfad, 'datei.pdf', $titel, $weg, '2027-01-15', $art);
        } finally {
            unlink($pfad);
        }
    }

    private function version(int $dokumentId): int
    {
        return (int) DB::table('dokument_version')->where('dokument_id', $dokumentId)->max('id');
    }

    #[Test]
    public function kasse_legt_ein_dokument_ab_und_die_zwischenablage_ist_danach_leer(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Dokumentliste::class)
            ->callAction(TestAction::make('ablegen')->table(), [
                'dateien' => [UploadedFile::fake()->createWithContent('Rechnung.pdf', self::PDF)],
                'titel' => 'Rechnung Bäckerei',
                'eingangsweg' => 'Upload',
                'eingangsdatum' => '2027-01-15',
                'dokumentklasse' => 'rechnung',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('1 Dokument abgelegt');

        $dokument = DB::table('dokument')->where('titel', 'Rechnung Bäckerei')->sole();
        $this->assertSame(['rechnung', 'klassifiziert'], [$dokument->dokumentklasse, $dokument->status]);
        $this->assertSame('Rechnung.pdf', DB::table('dokument_version')->where('dokument_id', $dokument->id)->value('dateiname'));
        $this->assertSame([], Storage::disk('local')->allFiles('hochladen'));
    }

    #[Test]
    public function die_liste_zeigt_nur_was_die_rolle_sehen_darf(): void
    {
        $neu = $this->dokument('Unklarer Brief');
        $rechnung = $this->dokument('Rechnung', 'rechnung', "%PDF-1.4\n% 2\n");
        $protokoll = $this->dokument('Vorstandsprotokoll', 'protokoll', "%PDF-1.4\n% 3\n");

        $this->anmelden(Rolle::Kassenpruefung, '[2027-01-01,2028-01-01)');

        Livewire::test(Dokumentliste::class, ['activeTab' => 'alle'])
            ->filterTable('erledigt', '')
            ->assertCanSeeTableRecords(Dokument::query()->whereIn('id', [$rechnung, $protokoll])->get())
            ->assertCanNotSeeTableRecords(Dokument::query()->whereKey($neu)->get())
            ->assertActionDisabled(TestAction::make('ablegen')->table());
    }

    #[Test]
    public function erledigte_sind_zunaechst_ausgeblendet_und_der_filter_bereich_ersetzt_die_bereichsreiter(): void
    {
        $neu = $this->dokument('Unklarer Brief');
        $rechnung = $this->dokument('Rechnung ohne Beleg', 'rechnung', "%PDF-1.4\n% 2\n");
        $protokoll = $this->dokument('Vorstandsprotokoll', 'protokoll', "%PDF-1.4\n% 3\n");
        $scan = $this->dokument('Vertrag vom Papier', 'vertrag', "%PDF-1.4\n% 4\n", Eingangsweg::Scan);
        $beitritt = $this->dokument('Beitrittserklärung', 'beitrittserklaerung', "%PDF-1.4\n% 5\n");
        $alle = fn (array $ids) => Dokument::query()->whereIn('id', $ids)->get();

        // Vorsitz sieht Protokolle und Verträge, Kasse die Rechnungen
        $this->aktiveRolle(User::query()->findOrFail($this->anmelden(Rolle::Vorsitz)), Rolle::Kasse);

        // Offen: ohne Beleg, ohne Sichtkontrolle, Beitrittserklärung ohne Partner. Das Protokoll ist erledigt. Was noch
        // ohne Klasse im Eingang liegt, zeigt nur der Reiter „Eingang“ (23.11.2026).
        // Ohne Reiter in der Adresse beginnt die Liste im Eingang (8.12.2026)
        $liste = Livewire::test(Dokumentliste::class)
            ->assertSet('activeTab', 'eingang')
            ->set('activeTab', 'alle')
            ->assertCanSeeTableRecords($alle([$rechnung, $scan, $beitritt]))
            ->assertCanNotSeeTableRecords($alle([$protokoll, $neu]))
            // Eingang und Ablage stehen als Reiter in der Leiste; die Bereiche sind ein Filter (18.12.2026)
            ->assertSeeText('Eingang')->assertSeeText('Ablage')->assertSeeText('Postausgang');

        $liste->filterTable('erledigt', true)
            ->assertCanSeeTableRecords($alle([$protokoll]))
            ->assertCanNotSeeTableRecords($alle([$neu, $rechnung, $scan, $beitritt]));

        // Reiter: Eingang = noch ohne Klasse, mit Vorschlagsspalte; Filter Bereich = nur dessen Klassen
        $liste->filterTable('erledigt', '')->set('activeTab', 'eingang')
            ->assertCanSeeTableRecords($alle([$neu]))
            ->assertCanNotSeeTableRecords($alle([$rechnung, $protokoll, $scan, $beitritt]))
            ->assertTableColumnVisible('vorschlag');
        $liste->set('activeTab', 'alle')->filterTable('bereich', 'Vorstand')
            ->assertCanSeeTableRecords($alle([$protokoll, $scan]))
            ->assertCanNotSeeTableRecords($alle([$neu, $rechnung, $beitritt]))
            ->assertTableColumnHidden('vorschlag');

        // Nach der Sichtkontrolle ist der Vertrag erledigt; ein Link auf ihn findet ihn trotzdem
        app(Dokumente::class)->sichtkontrolleBestaetigen($this->version($scan));
        Livewire::test(Dokumentliste::class)->assertCanNotSeeTableRecords($alle([$scan]));
        Livewire::withQueryParams(['tableAction' => 'ansehen', 'tableActionRecord' => $scan])
            ->test(Dokumentliste::class)
            ->call('loadTable')->call('mountDefaultActions')
            ->assertMountedActionModalSee('Vertrag vom Papier');
    }

    #[Test]
    public function ohne_dokumentrecht_ist_der_reiter_nicht_erreichbar(): void
    {
        $this->anmelden(Rolle::Administrator);

        $this->get(Dokumentliste::getUrl())->assertForbidden();
    }

    #[Test]
    public function herunterladen_mit_recht_liefert_die_datei_mit_sicheren_kopfzeilen(): void
    {
        $this->anmelden(Rolle::Kasse);
        $version = $this->version($this->dokument('Rechnung', 'rechnung'));

        $antwort = $this->get(route('filament.verwaltung.dokument.herunterladen', ['version' => $version]));

        $antwort->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', (string) $antwort->headers->get('Content-Disposition'));
        $this->assertSame(self::PDF, $antwort->streamedContent());

        // Der Dialog „Ansehen“ zeigt die Datei in einem Rahmen der eigenen Seite, fremde Seiten dürfen das nicht
        $antwort->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $antwort->headers->get('Content-Security-Policy'));

        // „Herunterladen“ liefert dieselbe Datei als Download
        $download = $this->get(route('filament.verwaltung.dokument.herunterladen', ['version' => $version, 'herunterladen' => 1]));
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
    }

    /** Kleinste gültige TIFF-Datei: ein graues Bildpunkt, unkomprimiert (Baseline, Intel-Byte-Reihenfolge) */
    private static function tiff(): string
    {
        $eintrag = fn (int $tag, int $typ, int $wert): string => pack('vvVV', $tag, $typ, 1, $wert);
        $ifd = pack('v', 9)
            .$eintrag(256, 3, 1).$eintrag(257, 3, 1).$eintrag(258, 3, 8).$eintrag(259, 3, 1).$eintrag(262, 3, 1)
            .$eintrag(273, 4, 8 + 2 + 9 * 12 + 4).$eintrag(277, 3, 1).$eintrag(278, 3, 1).$eintrag(279, 4, 1)
            .pack('V', 0);

        return 'II'.pack('vV', 42, 8).$ifd."\x80";
    }

    #[Test]
    public function eine_tiff_datei_kommt_zum_ansehen_als_pdf_und_zum_herunterladen_als_original(): void
    {
        // 4.12.2026 (B5): Browser zeigen TIFF nicht an; tiff2pdf wandelt beim Ansehen, gespeichert wird nichts
        $this->anmelden(Rolle::Kasse);
        $version = $this->version($this->dokument('Fax', 'rechnung', self::tiff()));
        $this->assertSame('image/tiff', DB::table('dokument_version')->where('id', $version)->value('mime'));

        $ansehen = $this->get(route('filament.verwaltung.dokument.herunterladen', ['version' => $version]));
        $ansehen->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString('inline', (string) $ansehen->headers->get('Content-Disposition'));
        $this->assertInstanceOf(BinaryFileResponse::class, $ansehen->baseResponse);
        $pdf = $ansehen->baseResponse->getFile()->getPathname();
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($pdf));
        @unlink($pdf);   // im Test wird die Antwort nicht gesendet, also löscht sie die Datei nicht selbst

        $download = $this->get(route('filament.verwaltung.dokument.herunterladen', ['version' => $version, 'herunterladen' => 1]));
        $download->assertHeader('Content-Type', 'image/tiff');
        $this->assertSame(self::tiff(), $download->streamedContent());
    }

    #[Test]
    public function herunterladen_ohne_recht_sieht_aus_als_gaebe_es_die_datei_nicht(): void
    {
        $neu = $this->version($this->dokument('Unklarer Brief'));
        $this->anmelden(Rolle::Kassenpruefung, '[2027-01-01,2028-01-01)');

        $this->get(route('filament.verwaltung.dokument.herunterladen', ['version' => $neu]))->assertNotFound();
        $this->get(route('filament.verwaltung.dokument.herunterladen', ['version' => 999999]))->assertNotFound();
    }

    #[Test]
    public function eine_veraenderte_datei_wird_nicht_ausgeliefert(): void
    {
        $this->anmelden(Rolle::Kasse);
        $version = $this->version($this->dokument('Rechnung', 'rechnung'));
        $sha = (string) DB::table('dokument_version')->where('id', $version)->value('sha256');
        Storage::disk('dokumente')->put(Dokumente::ablagepfad($sha), "%PDF-1.4\n% heimlich geändert\n");

        $this->get(route('filament.verwaltung.dokument.herunterladen', ['version' => $version]))->assertStatus(500);
    }

    #[Test]
    public function sichtkontrolle_nur_bei_scans_und_dann_mit_namen(): void
    {
        $userId = $this->anmelden(Rolle::Kasse);
        $scan = $this->dokument('Quittung Papier', 'quittung', weg: Eingangsweg::Scan);
        $upload = $this->dokument('Rechnung digital', 'rechnung', "%PDF-1.4\n% digital\n");

        Livewire::test(Dokumentliste::class)
            ->assertActionHidden(TestAction::make('sichtkontrolle')->table(Dokument::liste()->find($upload)))
            ->callAction(TestAction::make('sichtkontrolle')->table(Dokument::liste()->find($scan)))
            ->assertNotified('Sichtkontrolle vermerkt');

        $this->assertSame($userId, (int) DB::table('dokument_version')->where('dokument_id', $scan)->value('sichtkontrolle_von'));
    }

    #[Test]
    public function klassifizieren_nur_in_sichtbare_arten(): void
    {
        $dokument = $this->dokument('Brief');
        $this->anmelden(Rolle::Mitgliederverwaltung);

        // Mitgliederverwaltung sieht keine Rechnungen, also kann sie auch nicht in „Rechnung“ einordnen
        Livewire::test(Dokumentliste::class)
            ->callAction(TestAction::make('klassifizieren')->table(Dokument::liste()->find($dokument)), ['dokumentklasse' => 'rechnung'])
            ->assertHasActionErrors(['dokumentklasse']);

        Livewire::test(Dokumentliste::class)
            ->callAction(TestAction::make('klassifizieren')->table(Dokument::liste()->find($dokument)), ['dokumentklasse' => 'kuendigung'])
            ->assertHasNoActionErrors();
        $this->assertSame('kuendigung', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));
    }

    #[Test]
    public function die_ansicht_verlinkt_jede_version(): void
    {
        $this->anmelden(Rolle::Kasse);
        $dokument = $this->dokument('Rechnung', 'rechnung');

        $html = Dokumentliste::ansicht($dokument)->render();

        $this->assertStringContainsString(route('filament.verwaltung.dokument.herunterladen', ['version' => $this->version($dokument)]), $html);
        $this->assertStringContainsString('Rechnung', $html);
        // Vorschau im Dialog statt Download (23.11.2026); Versionen öffnen im selben Rahmen
        $this->assertStringContainsString('<iframe name="dokumentvorschau"', $html);
        $this->assertStringContainsString('target="dokumentvorschau"', $html);
    }
}
