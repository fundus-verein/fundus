<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Dokumente\Dokumente;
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
use App\Models\Buchung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * „Informationen zur Buchung“ (Fachkonzept 10.7, 24.11.2026): eine Notiz, die auch an einer festgeschriebenen
 * Buchung änderbar bleibt, und der Hinweis „gleiche Datei“, wenn zwei Belege byte-gleich sind (SHA-256).
 */
final class BuchungInformationenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $jahr;

    private int $giro;

    private int $kategorie;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testkauf', Richtung::Ausgabe, Sphaere::Ideell);

        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);
    }

    private function buchung(string $text = 'Brötchen'): int
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-03-01', '-84.50');

        return app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-01', $text, [$umsatz],
            [new Buchungszeile('-84.50', $this->kategorie, Sphaere::Ideell)]);
    }

    /** Beleg mit Datei; gleicher Inhalt ergibt dieselbe Datei (gleicher SHA-256) */
    private function belegMitDatei(string $inhalt, string $name = 'rechnung.pdf'): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'beleg');
        file_put_contents($pfad, "%PDF-1.4\n% {$inhalt}\n%%EOF\n");
        try {
            return app(Belege::class)->mitDateiAnlegen($this->jahr, 'rechnung', '2027-03-01', $pfad, $name,
                aussteller: 'Bäckerei Krause', betrag: '84.50');
        } finally {
            unlink($pfad);
        }
    }

    private function beschreibung(int $buchung): ?string
    {
        return DB::table('buchung')->where('id', $buchung)->value('beschreibung');
    }

    #[Test]
    public function die_notiz_bleibt_nach_dem_festschreiben_aenderbar_der_inhalt_nicht(): void
    {
        $buchung = $this->buchung();
        app(Belege::class)->verknuepfen($this->belegMitDatei('Rechnung 17'), $buchung);
        app(Buchungen::class)->festschreiben([$buchung]);

        app(Buchungen::class)->beschreiben($buchung, '  Beleg doppelt angehängt, kein Storno nötig ');
        $this->assertSame('Beleg doppelt angehängt, kein Storno nötig', $this->beschreibung($buchung));

        // Jeder Stand steht im Änderungsprotokoll, als Fortschreibung ohne Begründung
        $eintrag = DB::table('aenderungsprotokoll')->where('tabelle', 'buchung')->where('datensatz', (string) $buchung)
            ->orderByDesc('lfd_nr')->first(['aenderungsart', 'vorgang', 'neu']);
        $this->assertNotNull($eintrag);
        $this->assertSame('Fortschreibung', $eintrag->aenderungsart);
        $this->assertSame('Informationen zur Buchung ändern', $eintrag->vorgang);
        $this->assertSame('Beleg doppelt angehängt, kein Storno nötig', json_decode((string) $eintrag->neu, true)['beschreibung']);

        // Leer heißt: keine Notiz; Leerzeichen allein nimmt die Datenbank nicht
        app(Buchungen::class)->beschreiben($buchung, '   ');
        $this->assertNull($this->beschreibung($buchung));

        // Buchungstext bleibt fest (I19), auch zusammen mit der Notiz
        $this->expectException(QueryException::class);
        DB::table('buchung')->where('id', $buchung)->update(['beschreibung' => 'Neu', 'buchungstext' => 'Anders']);
    }

    #[Test]
    public function an_einer_stornierten_buchung_geht_die_notiz_auch(): void
    {
        $buchung = $this->buchung();
        app(Belege::class)->verknuepfen($this->belegMitDatei('Rechnung 18'), $buchung);
        app(Buchungen::class)->festschreiben([$buchung]);
        $storno = app(Buchungen::class)->stornieren($buchung, '2027-03-05', 'Falsche Kategorie');

        app(Buchungen::class)->beschreiben($buchung, 'Neu gebucht als Nr. 99');
        app(Buchungen::class)->beschreiben($storno, 'Rückfrage Kassenprüfung geklärt');

        $this->assertSame('Neu gebucht als Nr. 99', $this->beschreibung($buchung));
        $this->assertSame('Rückfrage Kassenprüfung geklärt', $this->beschreibung($storno));
    }

    #[Test]
    public function im_fenster_ergaenzen_und_die_liste_findet_den_text(): void
    {
        $buchung = $this->buchung();
        app(Belege::class)->verknuepfen($this->belegMitDatei('Rechnung 19'), $buchung);
        app(Buchungen::class)->festschreiben([$buchung]);
        $andere = $this->buchung('Getränke');

        Livewire::test(Buchungsliste::class)
            ->assertActionVisible([TestAction::make('ansehen')->table($buchung), TestAction::make('beschreiben')])
            ->callAction([TestAction::make('ansehen')->table($buchung), TestAction::make('beschreiben')], ['beschreibung' => 'Zweiter Beleg ist dieselbe Rechnung'])
            ->assertNotified('Gespeichert')
            // Das Fenster bleibt offen und zeigt die Notiz
            ->assertActionMounted(TestAction::make('ansehen')->table($buchung));
        $this->assertSame('Zweiter Beleg ist dieselbe Rechnung', $this->beschreibung($buchung));

        // Die Buchung ist festgeschrieben: ohne die Vorgabe „zu erledigen“ suchen
        Livewire::test(Buchungsliste::class)
            ->removeTableFilter('beleg')
            ->searchTable('dieselbe Rechnung')
            ->assertCanSeeTableRecords(Buchung::liste()->whereKey($buchung)->get())
            ->assertCanNotSeeTableRecords(Buchung::liste()->whereKey($andere)->get());

        $this->assertStringContainsString('Zweiter Beleg ist dieselbe Rechnung', Buchungsliste::ansicht($buchung)->render());
    }

    #[Test]
    public function zwei_belege_mit_derselben_datei_werden_erkannt(): void
    {
        $buchung = $this->buchung();
        $erster = $this->belegMitDatei('Rechnung 20', 'rechnung.pdf');
        $zweiter = $this->belegMitDatei('Rechnung 20', 'rechnung (1).pdf');
        $anderer = $this->belegMitDatei('Rechnung 21');
        foreach ([$erster, $zweiter, $anderer] as $beleg) {
            app(Belege::class)->verknuepfen($beleg, $buchung);
        }
        $nummer = fn (int $id): string => (string) DB::table('beleg')->where('id', $id)->value('belegnummer');
        $dokument = fn (int $id): int => (int) DB::table('beleg')->where('id', $id)->value('dokument_id');

        // Liste: ⚠ in der Spalte Beleg, mit beiden Nummern
        $zeile = Buchung::liste()->whereKey($buchung)->sole();
        $this->assertSame('Gleiche Datei: Beleg '.$nummer($erster).' und '.$nummer($zweiter).'.', $zeile->gleicheBelegdatei());

        // Dienst: je Dokument die anderen mit gleicher Datei, mit Belegnummer
        $gleich = app(Dokumente::class)->gleicheDateien([$dokument($erster), $dokument($anderer)], (int) Auth::id());
        $this->assertSame([$dokument($zweiter)], array_map(fn (\stdClass $d): int => (int) $d->id, $gleich[$dokument($erster)]));
        $this->assertArrayNotHasKey($dokument($anderer), $gleich);
        $this->assertSame('Beleg '.$nummer($zweiter).' (Dokument Nr. '.$dokument($zweiter).')', Dokumente::nennen($gleich[$dokument($erster)]));

        // Fenster „Ansehen“ nennt es am Beleg
        $this->assertStringContainsString('gleiche Datei wie Beleg '.$nummer($zweiter), Buchungsliste::ansicht($buchung)->render());

        // Vor dem Ablegen: Hinweis mit dem vorhandenen Beleg
        $pfad = (string) tempnam(sys_get_temp_dir(), 'beleg');
        file_put_contents($pfad, "%PDF-1.4\n% Rechnung 21\n%%EOF\n");
        try {
            $this->assertStringContainsString('Beleg '.$nummer($anderer), (string) app(Dokumente::class)->hinweisGleicheDatei($pfad, (int) Auth::id()));
            file_put_contents($pfad, "%PDF-1.4\n% ganz neu\n%%EOF\n");
            $this->assertNull(app(Dokumente::class)->hinweisGleicheDatei($pfad, (int) Auth::id()));
        } finally {
            unlink($pfad);
        }
    }

    #[Test]
    public function verborgene_dokumente_nennt_der_hinweis_nicht(): void
    {
        $beleg = $this->belegMitDatei('Rechnung 22');
        $dokument = (int) DB::table('beleg')->where('id', $beleg)->value('dokument_id');
        $fremd = $this->mitZweitemFaktor($this->konto('Ohne Rechte'));

        $this->assertSame([], app(Dokumente::class)->gleicheDateien([$dokument], (int) $fremd->id));
        $pfad = (string) tempnam(sys_get_temp_dir(), 'beleg');
        file_put_contents($pfad, "%PDF-1.4\n% Rechnung 22\n%%EOF\n");
        try {
            $this->assertNull(app(Dokumente::class)->hinweisGleicheDatei($pfad, (int) $fremd->id));
        } finally {
            unlink($pfad);
        }
    }
}
