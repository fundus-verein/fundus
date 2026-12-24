<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\PostUndDokumente\Vorlagenliste;
use App\Kommunikation\Mustertexte;
use App\Kommunikation\Textsatz;
use App\Kommunikation\Textthemen;
use App\Kommunikation\Vorlagen;
use App\Regelwerke\Regelwerke;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Seite „Texte“ (Fachkonzept 11.3): alle Texte nach Thema, Rechtstexte nur an einer Stelle */
final class TexteSeiteTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    private function als(Rolle $rolle): void
    {
        $user = $this->mitZweitemFaktor($this->konto($rolle->value));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);
    }

    #[Test]
    public function alle_texte_stehen_nach_thema_mit_einsatzort(): void
    {
        $this->als(Rolle::Vorsitz);
        app(Mustertexte::class)->uebernehmen(array_keys(app(Mustertexte::class)->fehlende()), now()->toDateString());
        $liste = app(Textthemen::class)->liste(now()->toDateString());

        // Reihenfolge der Themen und, darin, der Zwecke
        $this->assertSame(array_keys(Textthemen::THEMEN), array_values(array_unique(array_column($liste, 'thema'))));
        $zwecke = array_values(array_unique(array_column(array_filter($liste, fn (array $z): bool => $z['art'] === 'vorlage'), 'zweck')));
        $this->assertSame(array_values(array_intersect(array_keys(Textthemen::zwecke()), $zwecke)), $zwecke);
        // Jeder Text sagt, wo er erscheint
        $this->assertSame([], array_keys(array_filter($liste, fn (array $z): bool => blank($z['wo']))));
        // Jeder Zweck hat ein bekanntes Thema
        $this->assertSame([], array_diff(DB::table('kommunikationszweck')->distinct()->pluck('gruppe')->all(), array_keys(Textthemen::THEMEN)));
    }

    #[Test]
    public function impressum_wird_hier_und_nur_hier_gepflegt(): void
    {
        $this->als(Rolle::Vorsitz);
        Livewire::withQueryParams(['thema' => 'rechtliches'])->test(Vorlagenliste::class)
            ->assertCanSeeTableRecords(['wert:verein.impressum', 'wert:verein.datenschutzhinweise'])
            ->callAction(TestAction::make('wertAendern')->table('wert:verein.impressum'), ['wert' => "**Verein**\nSchulweg 1", 'ab' => now()->toDateString()])
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');
        $this->assertSame("**Verein**\nSchulweg 1", app(Vereinsparameter::class)->wert('verein.impressum', now()->toDateString()));
        $this->get(route('formulare.impressum'))->assertOk()->assertSee('<strong>Verein</strong><br>', false);

        // E-Mail-Adressen nicht im Klartext (Emailschutz), Seite nicht in Suchmaschinen
        app(Vereinsparameter::class)->festlegen('verein.impressum', now()->toDateString(), "Verein\nvorstand@verein.example.org", kommentar: 'Test');
        $this->get(route('formulare.impressum'))->assertOk()->assertDontSee('vorstand@verein.example.org')
            ->assertSee('vorstand [at] verein [punkt] example [punkt] org')->assertSee('<meta name="robots" content="noindex">', false);

        $this->assertArrayNotHasKey('impressum', Regelwerke::neueArten());
        $this->expectExceptionMessage('› Texte gepflegt');
        app(Regelwerke::class)->anlegen('impressum', 'Impressum', 'vorstand', true);
    }

    #[Test]
    public function versand_und_filter_darf_ich_aendern(): void
    {
        $this->als(Rolle::Vorsitz);
        app(Mustertexte::class)->uebernehmen(array_keys(app(Mustertexte::class)->fehlende()), now()->toDateString());
        $id = (string) DB::table('vorlage')->where('zweck', 'kuendigungsbestaetigung')->value('id');
        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->assertDontSee('Nur Texte, die ich ändern darf')
            ->callAction(TestAction::make('versand')->table($id), ['w_kommunikation__anlass_kuendigung' => 'automatisch', 'ab' => now()->toDateString()])
            ->assertHasNoActionErrors();
        $this->assertSame('automatisch', app(Vereinsparameter::class)->wert('kommunikation.anlass_kuendigung', now()->toDateString()));

        $this->als(Rolle::Schriftfuehrung);
        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->assertSee('Nur Texte, die ich')
            ->set('meine', true)
            ->assertCanNotSeeTableRecords(['wert:verein.impressum']);
    }

    #[Test]
    public function einfacher_umbruch_bleibt_und_html_wird_maskiert(): void
    {
        $this->assertSame("<p>Gruß<br>\nVorstand &lt;b&gt;</p>\n", Textsatz::seite("Gruß\nVorstand <b>"));
    }

    #[Test]
    public function kein_doppelter_punkt_nach_dem_vereinsnamen(): void
    {
        $werte = ['verein' => 'Testverein e. V.', 'name' => 'Muster'];
        $this->assertSame("Antrag an den Testverein e. V. Danke, Muster. Und …\n", Textsatz::text('Antrag an den {{verein}}. Danke, {{name}}. Und …', $werte));
        $this->assertSame("Testverein e. V.!\n", Textsatz::text('{{verein}}!', $werte));
    }

    #[Test]
    public function filter_eigene_und_geaenderte(): void
    {
        $this->als(Rolle::Vorsitz);
        $vorlagen = app(Vorlagen::class);
        app(Mustertexte::class)->uebernehmen(['rundbrief', 'mahnung'], '2026-01-01');
        $muster = (int) DB::table('vorlage')->where('zweck', 'rundbrief')->value('id');
        $geaendert = (int) DB::table('vorlage')->where('zweck', 'mahnung')->value('id');
        $vorlagen->neueFassung($geaendert, '2026-02-01', 'Mahnung', 'Erinnerung', '{{briefanrede}}, bitte zahlen.', 'kürzer');
        $eigen = $vorlagen->anlegen('spendendank', 'email', '2026-01-01', 'Dank', 'Danke', 'Danke!');
        app(Vereinsparameter::class)->festlegen('verein.impressum', now()->toDateString(), 'Eigenes Impressum');
        app(Vereinsparameter::class)->festlegen('kommunikation.qr_text', now()->toDateString(), 'Anderer Satz.');

        $seite = fn (string $h) => Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE, 'herkunft' => $h])->test(Vorlagenliste::class);
        $seite('eigen')->assertCanSeeTableRecords([(string) $eigen, 'wert:verein.impressum'])->assertCanNotSeeTableRecords([(string) $muster, (string) $geaendert, 'wert:kommunikation.qr_text']);
        $seite('geaendert')->assertCanSeeTableRecords([(string) $geaendert, 'wert:kommunikation.qr_text'])->assertCanNotSeeTableRecords([(string) $muster, (string) $eigen, 'wert:verein.impressum']);
        $seite('')->assertCanSeeTableRecords([(string) $geaendert, (string) $muster, (string) $eigen]);
    }
}
