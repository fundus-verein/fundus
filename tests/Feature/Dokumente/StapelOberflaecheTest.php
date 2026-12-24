<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Stapel\Stapelanalyse;
use App\Dokumente\Stapel\Stapelteilung;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Filament\Seiten\PostUndDokumente\Stapelpruefung;
use App\Zugang\Rolle;
use Dom\HTMLDocument;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\Support\MerkendeStapelerkennung;
use Tests\Support\Stapelscan;
use Tests\TestCase;

/** Post & Dokumente › Dokumente › Stapel aufteilen: prüfen, korrigieren, übernehmen */
final class StapelOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        // Echte Erkennung, aber jede Seite nur einmal je Testprozess (siehe dort)
        MerkendeStapelerkennung::einschalten($this->app);
    }

    private function anmelden(Rolle $rolle): int
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);

        return $user->id;
    }

    /** Ein Stapel mit zwei erkannten Schriftstücken auf vier Seiten (erfunden; dieselben Seiten wie in StapelTest) */
    private function stapel(): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'stapel');
        Stapelscan::schreiben([
            ['titel' => 'Beitrittserklärung', 'zeilen' => 8],
            [],
            ['titel' => 'Austrittserklärung', 'zeilen' => 8],
            ['zeilen' => 6],
        ], $pfad);
        try {
            $dokument = app(Dokumente::class)->ablegen($pfad, 'scan.pdf', 'Scan Elternabend', Eingangsweg::Scan, '2027-01-20');
        } finally {
            unlink($pfad);
        }

        return (int) DB::table('dokument_version')->where('dokument_id', $dokument)->value('id');
    }

    #[Test]
    public function die_liste_bietet_stapel_aufteilen_nur_fuer_pdf_an(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->stapel();
        $dokument = (int) DB::table('dokument_version')->where('id', $version)->value('dokument_id');

        Livewire::test(Dokumentliste::class)
            ->assertActionVisible(TestAction::make('stapel')->table($dokument));
    }

    #[Test]
    #[Group('langsam')]
    public function lesen_zeigt_den_vorschlag_und_aendert_noch_keine_dokumente(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->stapel();

        $seite = Livewire::test(Stapelpruefung::class, ['version' => $version])
            ->assertActionVisible(TestAction::make('erkennen')->table())
            ->assertActionHidden(TestAction::make('aufteilen')->table());

        $seite->callAction(TestAction::make('erkennen')->table())->assertNotified('Seiten gelesen');

        $seite->assertActionHidden(TestAction::make('erkennen')->table())
            ->assertActionVisible(TestAction::make('aufteilen')->table())
            ->assertActionHidden(TestAction::make('einordnen')->table())
            ->assertSee('2 Schriftstücke anlegen')
            ->assertSee('Seite 1 · Beitrittserklärung (am Text)')
            ->assertSee('Seite 3 · Kündigung (am Text)')
            ->assertSee('Schriftstück 2')
            ->assertActionVisible(TestAction::make('einzeln')->table())
            ->assertActionVisible(TestAction::make('zusammen')->table())
            ->assertActionVisible(TestAction::make('ansehen')->table(1))
            ->mountAction(TestAction::make('ansehen')->table(2))
            ->assertMountedActionModalSee(['Seite 2 · Schriftstück 1', 'In der PDF ansehen']);

        $this->assertSame(1, DB::table('dokument')->count());
    }

    #[Test]
    public function seitenweise_korrigieren_und_dann_aufteilen(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->stapel();

        $seite = Livewire::test(Stapelpruefung::class, ['version' => $version])
            ->callAction(TestAction::make('erkennen')->table());

        // Seite 4 (ohne Titel) ist ein eigener Antrag; Seite 3 soll doch nicht mit
        $seite->callAction(TestAction::make('beginn')->table(4))
            ->callAction(TestAction::make('weglassen')->table(3));
        $this->assertSame([[1, 2], [4]], array_map(
            fn ($t) => $t->seiten,
            app(Stapelteilung::class)->teile($version),
        ));

        // Haken = fertig (26.11.2026): Die Auswahl an der Kachel legt das Schriftstück sofort an und ordnet es ein
        $seite->call('einordnenAnKachel', 4, 'kuendigung')->assertNotified('Eingeordnet als Kündigung');
        $teil4 = (int) DB::table('dokument_teil')->whereRaw('seiten[1] = 4')->value('dokument_id');
        $this->assertSame(['kuendigung', 'klassifiziert'], array_values((array) DB::table('dokument')->where('id', $teil4)->first(['dokumentklasse', 'status'])));
        // Seine Seite steht fest; die übrigen bleiben im Stapel
        $seite->assertActionHidden(TestAction::make('beginn')->table(4))
            ->assertActionHidden(TestAction::make('weglassen')->table(4))
            ->assertActionVisible(TestAction::make('weglassen')->table(3))
            ->assertSee('eingeordnet, nicht mehr im Eingang');
        $this->assertNull(DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('uebernommen_am'));

        // „Anlegen“ legt nur noch den Rest in den Eingang
        $seite->callAction(TestAction::make('aufteilen')->table())
            ->assertHasNoActionErrors()
            ->assertNotified('1 Dokument im Eingang angelegt')
            ->assertNoRedirect();
        $this->assertSame(3, DB::table('dokument')->count());
        $this->assertSame(2, DB::table('dokument_teil')->count());
        // Scan und der Rest liegen im Eingang, bis der Rest eingeordnet ist
        $this->assertSame(2, DB::table('dokument')->where('status', 'neu')->count());
        $this->assertTrue(DB::table('dokument')->where('titel', 'like', 'Beitrittserklärung (Seite 1–2)%')->orWhere('titel', 'like', 'Beitrittserklärung (Seite 1-2)%')->exists());

        // Die Maske bleibt offen; der Haken an der Kachel ordnet den Rest ein, dann geht auch der Scan aus dem Eingang
        $seite->call('teilEinordnen', 1, 'beitrittserklaerung')->assertNotified('Eingeordnet');
        $teil1 = (int) DB::table('dokument_teil')->whereRaw('seiten[1] = 1')->value('dokument_id');
        $this->assertSame('beitrittserklaerung', DB::table('dokument')->where('id', $teil1)->value('dokumentklasse'));
        $scan = (int) DB::table('dokument_version')->where('id', $version)->value('dokument_id');
        $this->assertSame('scanstapel', DB::table('dokument')->where('id', $scan)->value('dokumentklasse'));
    }

    #[Test]
    public function alle_vorschlaege_uebernehmen_ordnet_jedes_schriftstueck_ein_und_schliesst_den_stapel(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->stapel();

        // Während des Lesens: zu sehen, sobald es Vorschläge gibt, aber ausgegraut, mit Lesebalken (26.11.2026)
        $seite = Livewire::test(Stapelpruefung::class, ['version' => $version])
            ->assertSee('Gelesen: 0 von 4 Seiten');
        // Wie ein halb gelesener Stapel: zwei Schriftstücke, das erste mit Vorschlag
        Kontextpflicht::testaufbau(fn () => DB::table('stapelanalyse_seite')->where('dokument_version_id', $version)->where('seite', 1)->update(['dokumentklasse' => 'beitrittserklaerung']));
        Kontextpflicht::testaufbau(fn () => DB::table('stapelanalyse_seite')->where('dokument_version_id', $version)->where('seite', 3)->update(['beginnt_dokument' => true]));
        $seite->call('$refresh')
            ->assertActionVisible(TestAction::make('alleUebernehmen')->table())
            ->assertActionDisabled(TestAction::make('alleUebernehmen')->table())
            ->assertActionDisabled(TestAction::make('alleVerwerfen')->table());
        try {
            app(Stapelteilung::class)->alleVorschlaegeUebernehmen($version);
            $this->fail('Vor dem Ende des Lesens darf nichts übernommen werden.');
        } catch (\DomainException) {
        }

        $seite->callAction(TestAction::make('erkennen')->table())
            ->assertDontSee('Gelesen: ')
            ->assertActionEnabled(TestAction::make('alleUebernehmen')->table())
            ->assertActionEnabled(TestAction::make('alleVerwerfen')->table())
            ->callAction(TestAction::make('alleUebernehmen')->table())
            ->assertNotified('2 Schriftstücke eingeordnet');

        $klassen = DB::table('dokument_teil as t')->join('dokument as d', 'd.id', '=', 't.dokument_id')
            ->where('t.quelle_version_id', $version)->orderByRaw('t.seiten[1]')->pluck('d.dokumentklasse')->all();
        $this->assertSame(['beitrittserklaerung', 'kuendigung'], $klassen);
        // Alles angelegt: Der Stapel ist abgeschlossen, der Scan verlässt als Scan-Stapel den Eingang
        $this->assertNotNull(DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('uebernommen_am'));
        $scan = (int) DB::table('dokument_version')->where('id', $version)->value('dokument_id');
        $this->assertSame('scanstapel', DB::table('dokument')->where('id', $scan)->value('dokumentklasse'));
        $this->assertSame(0, DB::table('dokument')->where('status', 'neu')->count());
    }

    #[Test]
    public function alle_vorschlaege_uebernehmen_geht_auch_nach_dem_anlegen(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->stapel();
        app(Stapelanalyse::class)->analysieren($version);

        // Erst alles ohne Klasse in den Eingang, dann auf einmal mit den Vorschlägen einordnen
        $seite = Livewire::test(Stapelpruefung::class, ['version' => $version])
            ->callAction(TestAction::make('aufteilen')->table())
            ->assertNotified('2 Dokumente im Eingang angelegt')
            ->assertActionEnabled(TestAction::make('alleUebernehmen')->table())
            ->callAction(TestAction::make('alleUebernehmen')->table())
            ->assertNotified('2 Schriftstücke eingeordnet')
            ->assertActionHidden(TestAction::make('alleUebernehmen')->table());

        $this->assertSame(['beitrittserklaerung', 'kuendigung'], DB::table('dokument_teil as t')->join('dokument as d', 'd.id', '=', 't.dokument_id')
            ->where('t.quelle_version_id', $version)->orderByRaw('t.seiten[1]')->pluck('d.dokumentklasse')->all());
        $scan = (int) DB::table('dokument_version')->where('id', $version)->value('dokument_id');
        $this->assertSame('scanstapel', DB::table('dokument')->where('id', $scan)->value('dokumentklasse'));
        $seite->assertSee('eingeordnet, nicht mehr im Eingang');
    }

    #[Test]
    public function oeffnen_zeigt_die_seiten_sofort_und_aufteilen_erst_nach_dem_lesen(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->stapel();

        // Schere aus der Liste: Kacheln sofort da, ohne Dialog; das Lesen kommt Seite für Seite nach (Fachkonzept 11.7)
        $seite = Livewire::test(Stapelpruefung::class, ['version' => $version])
            ->assertSee('Schriftstück 1')
            ->assertActionVisible(TestAction::make('erkennen')->table())
            ->assertActionHidden(TestAction::make('aufteilen')->table());
        $this->assertNull(DB::table('stapelanalyse')->where('dokument_version_id', $version)->value('fertig_am'));
        $this->assertSame(['wartet', 'wartet', 'wartet', 'wartet'], DB::table('stapelanalyse_seite')
            ->where('dokument_version_id', $version)->orderBy('seite')->pluck('lesestand')->all());

        // Von Hand gesetzter Beginn bleibt, auch wenn das Lesen danach etwas anderes vorschlägt
        $seite->callAction(TestAction::make('beginn')->table(4));
        $seite->callAction(TestAction::make('erkennen')->table())->assertNotified('Seiten gelesen')
            ->assertActionVisible(TestAction::make('aufteilen')->table());
        $this->assertSame([[1, 2], [3], [4]], array_map(fn ($t) => $t->seiten, app(Stapelteilung::class)->teile($version)));
        $this->assertSame(1, DB::table('stapelanalyse_seite')->where('von_hand', true)->count());

        // „Stimmt“ ordnet das erste Schriftstück ein; seine Seiten und die Trennstelle dahinter stehen danach fest
        $seite->call('einordnenAnKachel', 1, 'beitrittserklaerung')
            ->assertActionHidden(TestAction::make('beginn')->table(2))
            ->assertActionHidden(TestAction::make('beginn')->table(3))
            ->assertActionVisible(TestAction::make('beginn')->table(4))
            ->assertSee('2 Schriftstücke anlegen');
        $this->assertSame([1, 2, 3], app(Stapelteilung::class)->festeSeiten($version));
        $this->assertSame(4, DB::table('stapelanalyse_seite')->where('dokument_version_id', $version)->where('von_hand', true)->count());
        try {
            app(Stapelteilung::class)->beginnSetzen($version, 3, false);
            $this->fail('Die Trennstelle hinter einem eingeordneten Schriftstück steht fest.');
        } catch (\DomainException) {
        }
        // „In Einzelseiten auftrennen“ lässt das eingeordnete Schriftstück, wie es ist
        app(Stapelteilung::class)->alleSeitenTrennen($version, true);
        $this->assertSame([[1, 2], [3], [4]], array_map(fn ($t) => $t->seiten, app(Stapelteilung::class)->teile($version)));
    }

    #[Test]
    public function jede_seite_bleibt_eine_kachel_im_raster_auch_mit_knoepfen_fuer_die_klasse(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->stapel();
        app(Stapelanalyse::class)->analysieren($version);

        $html = Livewire::test(Stapelpruefung::class, ['version' => $version])
            ->assertSeeHtml('aria-label="Vorschlag Beitrittserklärung stimmt, einordnen"')
            ->html();

        // Gelesen wie im Browser (HTML5-Parser): Ein <button> um die Kachel mit Knöpfen darin schloss der Browser
        // vorzeitig, dann fielen alle folgenden Kacheln aus dem Raster (26.11.2026)
        $dom = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);
        $raster = $dom->querySelector('.fi-ta-content-grid');
        $this->assertNotNull($raster);
        $this->assertCount(4, $dom->querySelectorAll('.fi-ta-content-grid > .fi-ta-record'));
        $this->assertNull($dom->querySelector('.fi-ta-record button button'));
    }

    #[Test]
    public function die_kopfknoepfe_trennen_in_einzelseiten_und_verbinden_wieder(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->stapel();

        $seite = Livewire::test(Stapelpruefung::class, ['version' => $version])
            ->callAction(TestAction::make('erkennen')->table())
            ->callAction(TestAction::make('einzeln')->table());
        $this->assertSame([[1], [2], [3], [4]], array_map(fn ($t) => $t->seiten, app(Stapelteilung::class)->teile($version)));
        $seite->assertSee('Schriftstück 4');

        // Alles ein Schriftstück: nichts zu teilen, weiter zum Einordnen-Dialog
        $seite->callAction(TestAction::make('zusammen')->table())
            ->assertActionHidden(TestAction::make('zusammen')->table())
            ->assertActionHidden(TestAction::make('aufteilen')->table())
            ->assertActionVisible(TestAction::make('einordnen')->table());
        $this->assertSame([[1, 2, 3, 4]], array_map(fn ($t) => $t->seiten, app(Stapelteilung::class)->teile($version)));
    }

    #[Test]
    public function wer_keine_dokumente_bearbeiten_darf_kommt_nicht_hinein(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->stapel();
        $this->assertTrue(Stapelpruefung::canAccess());

        auth()->logout();
        $this->anmelden(Rolle::Datenschutz);
        $this->assertFalse(Stapelpruefung::canAccess());
        $this->get(Stapelpruefung::getUrl(['version' => $version]))->assertNotFound();
    }

    #[Test]
    public function das_vorschaubild_kommt_nur_mit_recht_und_nur_fuer_gelesene_stapel(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $version = $this->stapel();
        $url = route('filament.verwaltung.stapel.seite', ['version' => $version, 'seite' => 1]);

        // vor dem Lesen gibt es keine Vorschau
        $this->get($url)->assertNotFound();

        app(Stapelanalyse::class)->analysieren($version);

        $antwort = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringStartsWith("\xFF\xD8", (string) $antwort->getContent());
        // Feste Kachelgröße, unabhängig von den Seitenmaßen (26.11.2026: Smartphone lud nur wenige Seiten)
        $masse = getimagesizefromstring((string) $antwort->getContent());
        $this->assertNotFalse($masse);
        $this->assertSame(640, max($masse[0], $masse[1]));
        $this->assertStringContainsString('no-store', (string) $antwort->headers->get('Cache-Control'));
        // Die Großansicht (Lupe an der Kachel) ist dasselbe Bild in höherer Auflösung
        $gross = $this->get($url.'?gross=1')->assertOk();
        $this->assertGreaterThan(strlen((string) $antwort->getContent()), strlen((string) $gross->getContent()));
        // Seiten außerhalb des Stapels gibt es nicht
        $this->get(route('filament.verwaltung.stapel.seite', ['version' => $version, 'seite' => 5]))->assertNotFound();

        // Wer Dokumente nicht bearbeiten darf, sieht nicht einmal, dass es die Seite gibt
        auth()->logout();
        $this->anmelden(Rolle::Datenschutz);
        $this->get($url)->assertNotFound();
    }
}
