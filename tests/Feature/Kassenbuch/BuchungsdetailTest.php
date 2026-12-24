<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Kassenbuch\Belege;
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
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Fenster „Ansehen“ im Kassenbuch als Arbeitsplatz (23.11.2026): alle Aktionen einer Buchung im Fenster,
 * Belegsumme mit Sammelbelegen, Blättern, „Festschreiben und nächste“, Änderungsverlauf.
 */
final class BuchungsdetailTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $jahr;

    private int $giro;

    private int $beitrag;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->beitrag = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Beides, Sphaere::Ideell);

        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->actingAs($user);
    }

    private function buchung(string $tag, string $betrag, string $text = 'Beitrag'): int
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, $tag, $betrag);

        return app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, $tag, $text, [$umsatz],
            [new Buchungszeile($betrag, $this->beitrag, Sphaere::Ideell)]);
    }

    private function beleg(string $betrag, string $art = 'rechnung'): int
    {
        return app(Belege::class)->anlegen($this->jahr, $art, '2027-02-01', 'Testaussteller', $betrag, ablageort: 'Ordner');
    }

    #[Test]
    public function im_fenster_festschreiben_laesst_es_offen_und_zeigt_dann_stornieren(): void
    {
        $id = $this->buchung('2027-02-01', '24.00');
        app(Belege::class)->verknuepfen($this->beleg('24.00'), $id);

        Livewire::test(Buchungsliste::class)
            ->assertActionVisible([TestAction::make('ansehen')->table($id), TestAction::make('festschreiben')])
            ->assertActionHidden([TestAction::make('ansehen')->table($id), TestAction::make('stornieren')])
            ->callAction([TestAction::make('ansehen')->table($id), TestAction::make('festschreiben')])
            ->assertNotified('Festgeschrieben')
            // Das Fenster bleibt offen und kennt den neuen Stand
            ->assertActionMounted(TestAction::make('ansehen')->table($id))
            ->call('unmountAction')
            ->assertActionHidden([TestAction::make('ansehen')->table($id), TestAction::make('festschreiben')])
            ->assertActionVisible([TestAction::make('ansehen')->table($id), TestAction::make('stornieren')]);
        // Wer festgeschrieben hat, steht im Kopf (Abgleich „Daten ohne Anzeige“)
        $this->assertStringContainsString('von Testperson', Buchungsliste::ansicht($id)->render());

        $this->assertSame('festgeschrieben', DB::table('buchung')->where('id', $id)->value('status'));
    }

    #[Test]
    public function beleg_im_fenster_zuordnen_und_einzeln_wieder_loesen(): void
    {
        $id = $this->buchung('2027-02-01', '24.00');
        $beleg = $this->beleg('24.00');

        Livewire::test(Buchungsliste::class)
            ->callAction([TestAction::make('ansehen')->table($id), TestAction::make('beleg')], ['beleg_ids' => [$beleg]])
            ->assertNotified('Zugeordnet')
            ->assertActionMounted(TestAction::make('ansehen')->table($id))
            ->call('unmountAction')
            ->callAction([TestAction::make('ansehen')->table($id), TestAction::make('belegLoesen')],
                ['begruendung' => 'Falsche Rechnung'], ['belegLoesen' => ['beleg' => $beleg]])
            ->assertNotified('Gelöst')
            ->assertActionMounted(TestAction::make('ansehen')->table($id));

        $this->assertFalse(DB::table('belegverknuepfung')->where('buchung_id', $id)->exists());
    }

    #[Test]
    public function beleg_loesen_gibt_es_nach_dem_festschreiben_nicht_mehr(): void
    {
        $id = $this->buchung('2027-02-01', '24.00');
        $beleg = $this->beleg('24.00');
        app(Belege::class)->verknuepfen($beleg, $id);
        app(Buchungen::class)->festschreiben([$id]);

        Livewire::test(Buchungsliste::class)
            ->assertActionHidden([TestAction::make('ansehen')->table($id), TestAction::make('belegLoesen')], ['belegLoesen' => ['beleg' => $beleg]])
            ->assertActionHidden([TestAction::make('ansehen')->table($id), TestAction::make('verwerfen')]);
    }

    #[Test]
    public function anlage_im_fenster_einzeln_loesen(): void
    {
        $id = $this->buchung('2027-02-01', '24.00');
        $datei = UploadedFile::fake()->createWithContent('schreiben.pdf', "%PDF-1.4\n%%EOF\n");
        $dokumente = app(Dokumente::class);
        $dokument = $dokumente->ablegen($datei->getRealPath(), 'schreiben.pdf', 'Schreiben', Eingangsweg::Upload, '2027-02-01', 'schriftverkehr');
        $dokumente->buchungBezug($dokument, $id, Bezugsrolle::AnlageZu);
        $bezug = (int) DB::table('dokument_bezug')->where('buchung_id', $id)->value('id');

        Livewire::test(Buchungsliste::class)
            // Argumente je Aktion über ihren Namen. assertHasNoFormErrors() geht hier nicht: Danach ist nur noch
            // das Fenster offen, und das hat kein eigenes Formular
            ->callAction([TestAction::make('ansehen')->table($id), TestAction::make('anlageEntfernen')],
                ['begruendung' => 'Gehört zu einer anderen Buchung'], ['anlageEntfernen' => ['bezug' => $bezug]])
            ->assertNotified('Gelöst');

        $this->assertFalse(DB::table('dokument_bezug')->where('buchung_id', $id)->exists());
    }

    #[Test]
    public function verwerfen_im_fenster_schliesst_auch_das_fenster(): void
    {
        $id = $this->buchung('2027-02-01', '24.00');

        Livewire::test(Buchungsliste::class)
            ->callAction([TestAction::make('ansehen')->table($id), TestAction::make('verwerfen')], ['begruendung' => 'Doppelt erfasst'])
            ->assertNotified('Verworfen')
            ->assertActionNotMounted(TestAction::make('ansehen')->table($id));

        $this->assertFalse(DB::table('buchung')->where('id', $id)->exists());
    }

    #[Test]
    public function blaettern_und_festschreiben_und_naechste_folgen_der_liste(): void
    {
        // Liste: neueste zuerst, also c, b, a; b ist schon festgeschrieben und wird übersprungen
        $a = $this->buchung('2027-02-01', '10.00', 'Erste');
        $b = $this->buchung('2027-02-02', '20.00', 'Zweite');
        $c = $this->buchung('2027-02-03', '30.00', 'Dritte');
        foreach ([$a => '10.00', $b => '20.00', $c => '30.00'] as $id => $betrag) {
            app(Belege::class)->verknuepfen($this->beleg($betrag), $id);
        }
        app(Buchungen::class)->festschreiben([$b]);

        // Alle Buchungen, auch die festgeschriebene (sonst blendet die Vorgabe „zu erledigen“ b aus)
        Livewire::test(Buchungsliste::class)
            ->removeTableFilter('beleg')
            ->assertActionDisabled([TestAction::make('ansehen')->table($c), TestAction::make('vorige')])
            ->callAction([TestAction::make('ansehen')->table($c), TestAction::make('naechste')])
            ->assertActionMounted(TestAction::make('ansehen')->table($b))
            ->call('unmountAction')
            ->callAction([TestAction::make('ansehen')->table($b), TestAction::make('vorige')])
            ->assertActionMounted(TestAction::make('ansehen')->table($c))
            ->call('unmountAction')
            ->callAction([TestAction::make('ansehen')->table($c), TestAction::make('festschreibenWeiter')])
            ->assertNotified('Festgeschrieben')
            ->assertActionMounted(TestAction::make('ansehen')->table($a));

        $this->assertSame('festgeschrieben', DB::table('buchung')->where('id', $c)->value('status'));
        $this->assertSame('erfasst', DB::table('buchung')->where('id', $a)->value('status'));
    }

    #[Test]
    public function fenster_zeigt_belegsumme_sammelbeleg_und_aenderungen(): void
    {
        $id = $this->buchung('2027-02-01', '-120.00', 'Druckerei');
        $andere = $this->buchung('2027-02-02', '5.00');
        $belege = app(Belege::class);
        $belege->verknuepfen($this->beleg('70.00'), $id);
        $belege->verknuepfen($this->beleg('49.00'), $id);
        $belege->verknuepfenAlle([$this->beleg('500.00', 'kontoauszug')], [$id, $andere]);

        $html = Buchungsliste::ansicht($id)->render();
        $this->assertStringContainsString('Summe der Belege ohne Sammelbelege', $html);
        $this->assertStringContainsString('119,00 €', $html);
        $this->assertStringContainsString('Sammelbeleg', $html);
        $this->assertStringContainsString('1,00 € Abweichung', $html);
        // Reiter „Änderungen“
        $this->assertStringContainsString('Buchung erfassen', $html);
        $this->assertStringContainsString('Beleg verknüpfen', $html);

        // Im Test läuft alles in einer Transaktion: je Name des Vorgangs ein Eintrag, der älteste zuletzt
        $verlauf = app(Buchungen::class)->verlauf($id);
        $this->assertSame(['Belege verknüpfen', 'Beleg verknüpfen', 'Buchung erfassen'], array_column($verlauf, 'vorgang'));
    }
}
