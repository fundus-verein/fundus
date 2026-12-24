<?php

declare(strict_types=1);

namespace Tests\Feature\Vereinsparameter;

use App\Filament\Einstellungsknopf;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Verwaltung\Einrichtung;
use App\Filament\Seiten\Verwaltung\Rechte;
use App\Vereinsparameter\Themen;
use App\Vereinsparameter\Themenseiten;
use App\Vereinsparameter\Vereinsparameter;
use App\Vereinsparameter\Werteliste;
use App\Vereinsparameter\Werttyp;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Verwaltung › Einrichtung: Vereinsparameter ändern, finanzielle mit zweiter Person (Fachkonzept 5.12) */
final class EinrichtungOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    private function anmelden(Rolle $rolle, string $name): int
    {
        $user = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);

        return $user->id;
    }

    private function wertHeute(string $schluessel): mixed
    {
        return app(Vereinsparameter::class)->wert($schluessel, now()->toDateString());
    }

    #[Test]
    public function jedes_verwaltungskonto_liest_aber_nur_mit_recht_aendert(): void
    {
        // Leserecht ausdrücklich festgelegt (Sicherheitsprüfung N11): Einrichtung und Rechte für alle
        // Verwaltungskonten, ändern nur mit „Vereinsparameter ändern“
        $this->anmelden(Rolle::Schriftfuehrung, 'Schrift');

        $this->assertTrue(Einrichtung::canAccess());
        $this->assertTrue(Rechte::canAccess());
        // Prüfrollen mit Kennzeichen (Abgleich „Daten ohne Anzeige“)
        Livewire::test(Rechte::class)->assertSee('Kassenprüfung (nur lesend)');
        Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->assertActionDisabled(TestAction::make('aendern')->table('anmeldung.abmeldung_nach_minuten'));

        auth()->logout();
        $this->assertFalse(Einrichtung::canAccess());
        $this->assertFalse(Rechte::canAccess());
    }

    #[Test]
    public function nicht_finanziellen_parameter_direkt_aendern(): void
    {
        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');

        Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->callAction(TestAction::make('aendern')->table('anmeldung.abmeldung_nach_minuten'), [
                'wert' => '45',
                'ab' => now()->toDateString(),
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');

        $this->assertSame(45, $this->wertHeute('anmeldung.abmeldung_nach_minuten'));
    }

    #[Test]
    public function mehrfachauswahl_wird_in_der_reihenfolge_der_auswahl_gespeichert(): void
    {
        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');
        $this->assertSame(['jaehrlich'], $this->wertHeute('beitrag.rhythmen'));

        // Häkchen in beliebiger Reihenfolge; gespeichert wird wie in der Auswahl
        Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->callAction(TestAction::make('aendern')->table('beitrag.rhythmen'), [
                'wert' => ['monatlich', 'jaehrlich'],
                'ab' => now()->toDateString(),
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');
        $this->assertSame(['jaehrlich', 'monatlich'], $this->wertHeute('beitrag.rhythmen'));

        // Keins angehakt: Pflichtfeld
        Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->callAction(TestAction::make('aendern')->table('beitrag.rhythmen'), [
                'wert' => [],
                'ab' => now()->toDateString(),
            ])
            ->assertHasActionErrors(['wert' => 'required']);
    }

    #[Test]
    public function abgelehnter_wert_laesst_den_dialog_mit_den_eingaben_offen(): void
    {
        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');
        $aendern = TestAction::make('aendern')->table('anmeldung.abmeldung_nach_minuten');
        $rueckwirkend = now()->subDays(60)->toDateString();
        // Die Begründungspflicht (3.8) gilt erst, wenn der Verein schon einen eigenen Wert hat
        app(Vereinsparameter::class)->festlegen('anmeldung.abmeldung_nach_minuten', now()->subDays(100)->toDateString(), 30, kommentar: 'Erster Wert');

        // Rückwirkend ohne Begründung: Das Anlassfeld (Gueltigkeitsfelder::anlass, V15) wird Pflicht, der Dialog bleibt offen
        $seite = Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->mountAction($aendern)
            ->fillForm(['wert' => '45', 'ab' => $rueckwirkend], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasActionErrors(['kommentar' => 'required'])
            ->assertActionMounted($aendern)
            ->assertSchemaStateSet(['wert' => '45', 'ab' => $rueckwirkend], 'mountedActionSchema0');
        $this->assertSame(30, $this->wertHeute('anmeldung.abmeldung_nach_minuten'));

        // Nur die Begründung ergänzen und noch einmal speichern; die anderen Eingaben sind noch da
        $seite->fillForm(['kommentar' => 'Nachtrag laut Vorstandsbeschluss'], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert')
            ->assertActionNotMounted($aendern);
        $this->assertSame(45, $this->wertHeute('anmeldung.abmeldung_nach_minuten'));
    }

    #[Test]
    public function finanziellen_parameter_beantragen_und_von_zweiter_person_umsetzen(): void
    {
        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');

        // Geschäftsjahresbeginn: finanziell und mit Grundlage aus der Satzung; Eingabe als Tag.Monat.
        Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->callAction(TestAction::make('aendern')->table('verein.geschaeftsjahr_beginn'), [
                'wert' => '1.7.',
                'ab' => now()->toDateString(),
                'grundlage' => 'Satzung Fassung 2, § 3',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Beantragt')
            ->assertActionHidden(TestAction::make('umsetzen')->table('verein.geschaeftsjahr_beginn'))
            ->assertActionVisible(TestAction::make('zurueckziehen')->table('verein.geschaeftsjahr_beginn'));
        $this->assertSame('01-01', $this->wertHeute('verein.geschaeftsjahr_beginn'), 'Vor der Freigabe gilt der alte Wert.');

        // Eine zweite Person setzt um
        $this->anmelden(Rolle::Administrator, 'Admin');
        Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->callAction(TestAction::make('umsetzen')->table('verein.geschaeftsjahr_beginn'))
            ->assertNotified('Umgesetzt');

        $this->assertSame('07-01', $this->wertHeute('verein.geschaeftsjahr_beginn'));
        $this->assertSame('umgesetzt', DB::table('parameter_aenderung')->value('status'));
    }

    #[Test]
    public function fehlende_grundlage_wird_im_formular_gemeldet(): void
    {
        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');

        Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->callAction(TestAction::make('aendern')->table('mitgliedschaft.kuendigungsfrist_monate'), [
                'wert' => '6',
                'ab' => now()->toDateString(),
                'grundlage' => '',
            ])
            ->assertHasActionErrors(['grundlage' => 'required']);
    }

    #[Test]
    public function ohne_recht_nur_ansehen(): void
    {
        $this->anmelden(Rolle::Kasse, 'Kasse');

        Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->assertCanSeeTableRecords(['anmeldung.abmeldung_nach_minuten'])
            ->assertActionDisabled(TestAction::make('aendern')->table('anmeldung.abmeldung_nach_minuten'))
            ->assertActionEnabled(TestAction::make('verlauf')->table('anmeldung.abmeldung_nach_minuten'));
    }

    #[Test]
    public function verlauf_zeigt_staende_und_antraege(): void
    {
        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');
        Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->callAction(TestAction::make('aendern')->table('freigabe.lastschriftlauf'), [
                'wert' => false,
                'ab' => now()->toDateString(),
            ])
            ->mountAction(TestAction::make('verlauf')->table('freigabe.lastschriftlauf'))
            ->assertMountedActionModalSee(['wartet auf zweite Person', 'Noch kein eigener Wert']);
    }

    /** Ein kleines gültiges PNG als Dateiinhalt. */
    private function png(): string
    {
        $chunk = static fn (string $typ, string $daten): string => pack('N', strlen($daten)).$typ.$daten.pack('N', crc32($typ.$daten));

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 4, 4, 8, 2, 0, 0, 0))
            .$chunk('IDAT', (string) gzcompress(str_repeat("\x00".str_repeat("\x1f\x5f\x8b", 4), 4))).$chunk('IEND', '');
    }

    #[Test]
    public function das_logo_wird_hochgeladen_als_dokument_abgelegt_und_als_parameter_festgelegt(): void
    {
        Storage::fake('local');
        Storage::fake('dokumente');
        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');

        Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->callAction(TestAction::make('aendern')->table('verein.logo'), [
                'wert' => UploadedFile::fake()->createWithContent('logo.png', $this->png()),
                'ab' => now()->toDateString(),
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');

        $id = $this->wertHeute('verein.logo');
        $this->assertIsInt($id);
        $this->assertSame('erscheinungsbild', DB::table('dokument')->where('id', $id)->value('dokumentklasse'));
        $this->assertSame('Dokument Nr. '.$id, Werttyp::VerweisDokument->anzeigen($id));
    }

    #[Test]
    public function ein_abgeschnittenes_logo_wird_abgelehnt(): void
    {
        Storage::fake('local');
        Storage::fake('dokumente');
        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');

        Livewire::withQueryParams(['reiter' => Einrichtung::ALLE])->test(Einrichtung::class)
            ->callAction(TestAction::make('aendern')->table('verein.logo'), [
                'wert' => UploadedFile::fake()->createWithContent('logo.png', substr($this->png(), 0, 40)),
                'ab' => now()->toDateString(),
            ]);

        $this->assertNull($this->wertHeute('verein.logo'));
        $this->assertSame(0, DB::table('dokument')->where('dokumentklasse', 'erscheinungsbild')->count());
    }

    #[Test]
    public function jeder_parameter_hat_genau_eine_gruppe_und_einen_platz(): void
    {
        $this->assertSame(array_unique(Themen::gruppen()), Themen::gruppen(), 'Eine Gruppe steht in zwei Themen.');
        $benutzt = DB::table('parameter_definition')->distinct()->pluck('gruppe')->all();
        $this->assertEqualsCanonicalizing(Themen::gruppen(), $benutzt, 'Neue Gruppe im Katalog: bitte in Themen einordnen; leere Gruppen entfernen.');
        $this->assertSame([], DB::table('parameter_definition')->select('gruppe', 'reihenfolge')->groupBy('gruppe', 'reihenfolge')->havingRaw('count(*) > 1')->get()->all(), 'Zwei Parameter teilen sich einen Platz.');
        // Jeder Schalter einer Gruppe und jede Gruppe einer Fachseite gibt es
        foreach (Themen::THEMEN as $t) {
            foreach (array_filter(array_column($t['gruppen'], 'schalter')) as $schalter) {
                $this->assertTrue(DB::table('parameter_definition')->where('schluessel', $schalter)->exists(), $schalter);
            }
        }
        foreach (Themenseiten::SEITEN as $seite => $gruppen) {
            $this->assertTrue(class_exists($seite), $seite);
            $this->assertSame([], array_diff($gruppen, Themen::gruppen()), $seite);
        }
    }

    #[Test]
    public function themen_zeigen_ihre_werte_in_fachlicher_reihenfolge(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung, 'Schrift');

        $sicherheit = Livewire::withQueryParams(['reiter' => 'sicherheit'])->test(Einrichtung::class)->html();
        $this->assertLessThan(strpos($sicherheit, 'Automatische Abmeldung nach Inaktivität'), strpos($sicherheit, 'Mindestlänge von Kennwörtern'));

        $seite = Livewire::withQueryParams([])->test(Einrichtung::class)
            ->assertSet('reiter', 'verein');
        $seite->assertSeeInOrder(['Name und Anschrift', 'Name des Vereins', 'Anschrift des Vereins', 'Register, Steuern', 'Logo, Farbe und Schrift', 'Vereinslogo', 'Schriftgröße in Briefen (pt)']);
        $seite->assertDontSee('Automatische Abmeldung nach Inaktivität')
            ->set('suche', 'kündigungsfrist')
            ->assertSee('Mitglieder & Portal › Kündigung')
            ->assertDontSee('Mindestlänge von Kennwörtern')
            ->set('reiter', Einrichtung::ALLE)
            ->assertCanSeeTableRecords(['verein.name', 'anmeldung.abmeldung_nach_minuten']);
        // Erste Zeilen der Tabelle in derselben Ordnung
        $this->assertSame(['verein.name', 'verein.anschrift'], array_slice(array_keys(app(Werteliste::class)->zeilen()), 0, 2));
    }

    #[Test]
    public function eine_gruppe_wird_zusammen_gespeichert_und_nur_geaendertes(): void
    {
        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');
        $vorher = DB::table('parameter_wert')->count();

        Livewire::test(Einrichtung::class)
            ->callAction(TestAction::make('werte')->arguments(['titel' => 'Anmeldung', 'gruppen' => ['anmeldung']]), [
                'w_anmeldung__abmeldung_nach_minuten' => '45',
                'ab' => now()->toDateString(),
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');

        $this->assertSame(45, $this->wertHeute('anmeldung.abmeldung_nach_minuten'));
        $this->assertSame($vorher + 1, DB::table('parameter_wert')->count(), 'Unverändertes bekommt keinen neuen Stand.');

        // Alles oder nichts: ohne Grundlage scheitert der eine Wert, und der andere bleibt ebenfalls beim Alten
        $frist = $this->wertHeute('mitgliedschaft.kuendigungsfrist_monate');
        $anhoerung = $this->wertHeute('mitgliedschaft.ausschluss_anhoerung_tage');
        Livewire::test(Einrichtung::class)
            ->mountAction(TestAction::make('werte')->arguments(['gruppen' => ['austritt']]))
            ->fillForm(['w_mitgliedschaft__kuendigungsfrist_monate' => '7', 'w_mitgliedschaft__ausschluss_anhoerung_tage' => '33', 'ab' => now()->toDateString()], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertNotified('Nicht möglich');
        $this->assertSame([$frist, $anhoerung], [$this->wertHeute('mitgliedschaft.kuendigungsfrist_monate'), $this->wertHeute('mitgliedschaft.ausschluss_anhoerung_tage')]);

        // Finanziell: Antrag statt Wert, der Antrag steht in der Themenansicht
        Livewire::withQueryParams(['reiter' => 'freigaben'])->test(Einrichtung::class)
            ->callAction(TestAction::make('werte')->arguments(['gruppen' => ['freigaben']]), ['w_freigabe__eigenbeleg' => ! $this->wertHeute('freigabe.eigenbeleg'), 'ab' => now()->toDateString()])
            ->assertNotified('Beantragt')
            ->assertSee('Offener Antrag')
            ->assertActionVisible(TestAction::make('zurueckziehen')->arguments(['schluessel' => 'freigabe.eigenbeleg']));
    }

    #[Test]
    public function ausgeschaltete_funktionen_und_filter(): void
    {
        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');
        app(Vereinsparameter::class)->festlegen('inventar.aktiv', now()->toDateString(), false);

        Livewire::withQueryParams(['reiter' => 'vereinsleben'])->test(Einrichtung::class)
            ->assertSee('ist ausgeschaltet')
            ->assertDontSee('Abgang mit Beschluss ab Anschaffungswert')
            ->set('reiter', 'funktionen')->set('nur', 'abweichend')
            ->assertDontSee('In diesem Thema weicht nichts vom Standard ab.')
            ->assertSee('Inventar');
    }

    #[Test]
    public function ein_link_auf_einen_parameter_oeffnet_die_tabelle(): void
    {
        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');

        Livewire::withQueryParams(['tableActionRecord' => 'anmeldung.abmeldung_nach_minuten'])->test(Einrichtung::class)
            ->assertSet('reiter', Einrichtung::ALLE);
        Livewire::withQueryParams(['tableFilters' => ['bereich' => ['value' => 'Lastschrift']]])->test(Einrichtung::class)
            ->assertSet('reiter', Einrichtung::ALLE);
    }

    #[Test]
    public function das_zahnrad_zeigt_die_werte_der_seite_nur_mit_recht(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung, 'Schrift');
        $this->assertFalse(Einstellungsknopf::werteAenderbar(Buchungsliste::class));
        // ohne Recht steht der Eintrag ausgegraut im Zahnrad-Menü
        Livewire::test(Einstellungsknopf::class, ['seite' => Buchungsliste::class])
            ->assertSee('Werte für diese Seite')->assertSee('Dafür fehlt dir das Recht')->assertActionDisabled('einstellungen');

        $this->anmelden(Rolle::Vorsitz, 'Vorsitz');
        $this->assertTrue(Einstellungsknopf::werteAenderbar(Buchungsliste::class));
        $this->assertFalse(Einstellungsknopf::werteAenderbar(Einrichtung::class));
        $this->get(Mitgliederliste::getUrl())->assertOk()->assertSee('Werte für diese Seite')->assertSee('Mitgliedschaft · Kündigung, Streichung, Ausschluss …');
        Livewire::test(Einstellungsknopf::class, ['seite' => Buchungsliste::class])
            ->callAction('einstellungen', ['w_kassenbuch__belegabgleich_tage' => '9', 'ab' => now()->toDateString()])
            ->assertNotified('Gespeichert');
        $this->assertSame(9, $this->wertHeute('kassenbuch.belegabgleich_tage'));
    }
}
