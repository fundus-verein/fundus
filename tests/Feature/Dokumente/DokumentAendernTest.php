<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumentaenderung;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Belegzuordnung;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Models\Beleg;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Eingeordnete Dokumente nachträglich ändern (Fachkonzept 11.7, 10.6; 24.11.2026): Klasse, Titel und
 * Belegangaben, vor dem Festschreiben direkt, danach über „Buchung stornieren und neu erfassen“.
 */
final class DokumentAendernTest extends TestCase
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
        $this->travelTo('2027-02-10 10:00');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->actingAs($user);
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Bastelbedarf', Richtung::Ausgabe, Sphaere::Ideell);
    }

    private function dokument(string $art): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'dok');
        file_put_contents($pfad, "%PDF-1.4\n% Test\n%%EOF\n");
        try {
            return app(Dokumente::class)->ablegen($pfad, 'quittung.pdf', 'Quittung Bäcker', Eingangsweg::Upload, '2027-02-01', $art);
        } finally {
            unlink($pfad);
        }
    }

    /**
     * Quittung über 12,50 € mit gebuchtem Umsatz
     *
     * @return array{int, int, int} Dokument, Beleg, Buchung
     */
    private function gebuchteQuittung(bool $festschreiben): array
    {
        $dokument = $this->dokument('quittung');
        $beleg = app(Belege::class)->anlegen($this->jahr, 'quittung', '2027-01-20', 'Bäckerei Beispiel', '12.50', $dokument);
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-01-21', '-12.50', ['gegenpartei_name' => 'Bäckerei Beispiel']);
        $buchung = app(Belegzuordnung::class)->zuordnen($beleg, $umsatz, $this->kategorie);
        if ($festschreiben) {
            app(Buchungen::class)->festschreiben([$buchung]);
        }

        return [$dokument, $beleg, $buchung];
    }

    #[Test]
    public function vor_dem_festschreiben_wird_der_beleg_mit_begruendung_berichtigt(): void
    {
        [$dokument, $beleg] = $this->gebuchteQuittung(false);

        app(Dokumentaenderung::class)->aendern($dokument, ['dokumentklasse' => 'quittung', 'titel' => 'Brötchen Sommerfest',
            'beleg' => ['belegdatum' => '2027-01-19', 'aussteller' => 'Bäckerei Beispiel', 'betrag' => '12.05', 'beschreibung' => 'Brötchen']],
            'Betrag vertippt');

        $zeile = DB::table('beleg')->where('id', $beleg)->sole();
        $this->assertSame('12.05', (string) $zeile->betrag);
        $this->assertSame('2027-01-19', $zeile->belegdatum);
        $this->assertSame('Brötchen', $zeile->beschreibung);
        $this->assertSame('Brötchen Sommerfest', DB::table('dokument')->where('id', $dokument)->value('titel'));
    }

    #[Test]
    public function ohne_begruendung_wird_der_beleginhalt_nicht_berichtigt(): void
    {
        [$dokument] = $this->gebuchteQuittung(false);

        $this->expectException(\DomainException::class);
        app(Dokumentaenderung::class)->aendern($dokument, ['dokumentklasse' => 'quittung', 'beleg' => ['betrag' => '99.00']]);
    }

    #[Test]
    public function nur_informationen_zum_beleg_aendern_braucht_keine_begruendung(): void
    {
        [$dokument, $beleg] = $this->gebuchteQuittung(true);

        app(Dokumentaenderung::class)->aendern($dokument, ['dokumentklasse' => 'quittung', 'titel' => 'Neuer Titel',
            'beleg' => ['belegdatum' => '2027-01-20', 'betrag' => '12.50', 'beschreibung' => 'Sommerfest']]);

        $this->assertSame('Sommerfest', DB::table('beleg')->where('id', $beleg)->value('beschreibung'));
    }

    #[Test]
    public function klassenwechsel_vor_dem_festschreiben_storniert_den_beleg_und_haengt_den_neuen_an_dieselbe_buchung(): void
    {
        [$dokument, $beleg, $buchung] = $this->gebuchteQuittung(false);

        $neu = app(Dokumentaenderung::class)->aendern($dokument, ['dokumentklasse' => 'rechnung',
            'neuer_beleg' => ['geschaeftsjahr_id' => $this->jahr, 'belegart' => 'rechnung', 'belegdatum' => '2027-01-20', 'aussteller' => 'Bäckerei Beispiel',
                'betrag' => '12.50', 'rechnungsnummer' => 'R-17', 'iban' => null, 'umsatz_id' => null, 'kategorie_id' => null]],
            'War eine Rechnung, keine Quittung');

        $this->assertNotNull($neu);
        $this->assertSame('rechnung', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));
        $this->assertNotNull(DB::table('beleg')->where('id', $beleg)->value('storniert_am'));
        $this->assertSame('rechnung', DB::table('beleg')->where('id', $neu)->value('belegart'));
        $this->assertSame([$buchung], DB::table('belegverknuepfung')->where('beleg_id', $neu)->pluck('buchung_id')->map(intval(...))->all());
        $this->assertFalse(DB::table('belegverknuepfung')->where('beleg_id', $beleg)->exists());
    }

    #[Test]
    public function klassenwechsel_zu_einer_nicht_belegklasse_laesst_die_buchung_ohne_beleg(): void
    {
        [$dokument, $beleg, $buchung] = $this->gebuchteQuittung(false);

        app(Dokumentaenderung::class)->aendern($dokument, ['dokumentklasse' => 'schriftverkehr'], 'Nur ein Begleitschreiben');

        $this->assertSame('schriftverkehr', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));
        $this->assertNotNull(DB::table('beleg')->where('id', $beleg)->value('storniert_am'));
        $this->assertFalse(DB::table('belegverknuepfung')->where('buchung_id', $buchung)->exists());
    }

    #[Test]
    public function nach_dem_festschreiben_geht_der_inhalt_nur_ueber_stornieren_und_neu(): void
    {
        [$dokument] = $this->gebuchteQuittung(true);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Buchung stornieren und neu erfassen');
        app(Dokumentaenderung::class)->aendern($dokument, ['dokumentklasse' => 'quittung', 'beleg' => ['betrag' => '21.50']], 'Zahlendreher');
    }

    #[Test]
    public function stornieren_und_neu_ersetzt_den_beleg_und_bucht_den_umsatz_als_entwurf(): void
    {
        [$dokument, $beleg, $buchung] = $this->gebuchteQuittung(true);

        $ergebnis = app(Dokumentaenderung::class)->stornierenUndNeu($dokument, ['dokumentklasse' => 'rechnung', 'geschaeftsjahr_id' => $this->jahr,
            'belegdatum' => '2027-01-20', 'aussteller' => 'Bäckerei Beispiel GmbH', 'betrag' => '12.50', 'rechnungsnummer' => 'R-17', 'iban' => null],
            'War eine Rechnung', '2027-02-10');

        // Alte Buchung storniert, alter Beleg bleibt an Buchung und Storno und zeigt auf den neuen
        $storno = (int) DB::table('buchung')->where('storno_von', $buchung)->value('id');
        $this->assertSame('festgeschrieben', DB::table('buchung')->where('id', $storno)->value('status'));
        $this->assertSame($ergebnis['beleg_id'], (int) DB::table('beleg')->where('id', $beleg)->value('ersetzt_durch'));
        $this->assertNull(DB::table('beleg')->where('id', $beleg)->value('storniert_am'));
        $this->assertEqualsCanonicalizing([$buchung, $storno], DB::table('belegverknuepfung')->where('beleg_id', $beleg)->pluck('buchung_id')->map(intval(...))->all());

        // Neuer Beleg mit neuer Nummer an einer neuen Buchung (Entwurf) zum selben Umsatz, Klasse gewechselt
        $neu = DB::table('beleg')->where('id', $ergebnis['beleg_id'])->sole();
        $this->assertSame('rechnung', $neu->belegart);
        $this->assertSame('R-17', $neu->rechnungsnummer);
        $this->assertNotNull($ergebnis['buchung_id']);
        $this->assertSame('erfasst', DB::table('buchung')->where('id', $ergebnis['buchung_id'])->value('status'));
        $this->assertSame('rechnung', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));
    }

    #[Test]
    public function nach_dem_festschreiben_bleibt_das_dokument_eine_belegklasse(): void
    {
        [$dokument] = $this->gebuchteQuittung(true);

        $this->expectException(\DomainException::class);
        app(Dokumentaenderung::class)->stornierenUndNeu($dokument, ['dokumentklasse' => 'schriftverkehr', 'geschaeftsjahr_id' => $this->jahr,
            'belegdatum' => '2027-01-20', 'aussteller' => null, 'betrag' => '12.50', 'rechnungsnummer' => null, 'iban' => null], 'Grund', '2027-02-10');
    }

    #[Test]
    public function die_datenbank_ersetzt_keinen_beleg_einer_noch_gueltigen_buchung(): void
    {
        [$dokument, $beleg] = $this->gebuchteQuittung(true);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('alle seine Buchungen storniert');
        DB::transaction(function () use ($dokument, $beleg): void {
            DB::statement('SET CONSTRAINTS beleg_ein_gueltiger_je_dokument DEFERRED');
            $neu = app(Belege::class)->anlegen($this->jahr, 'quittung', '2027-01-20', null, '12.50', $dokument);
            app(Belege::class)->ersetzen($beleg, $neu, 'Versuch');
        });
    }

    #[Test]
    public function zwei_gueltige_belege_zum_selben_dokument_gibt_es_nicht(): void
    {
        [$dokument] = $this->gebuchteQuittung(false);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('beleg_ein_gueltiger_je_dokument');
        app(Belege::class)->anlegen($this->jahr, 'quittung', '2027-01-20', null, '12.50', $dokument);
    }

    #[Test]
    public function ein_stornierter_beleg_sperrt_keinen_neuen_zum_selben_dokument(): void
    {
        $dokument = $this->dokument('quittung');
        $alt = app(Belege::class)->anlegen($this->jahr, 'quittung', '2027-01-20', null, '12.50', $dokument);
        app(Belege::class)->stornieren($alt, 'Doppelt erfasst');

        $neu = app(Belege::class)->anlegen($this->jahr, 'quittung', '2027-01-20', null, '12.50', $dokument);

        $this->assertNotSame($alt, $neu);
    }

    #[Test]
    public function in_der_maske_wird_der_betrag_eines_erledigten_dokuments_berichtigt(): void
    {
        [$dokument, $beleg] = $this->gebuchteQuittung(false);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('aendern')->table($dokument))
            ->assertSchemaStateSet(['dokumentklasse' => 'quittung', 'betrag' => '12,50', 'aussteller' => 'Bäckerei Beispiel'])
            ->assertMountedActionModalSee('Beleg 2027-0001 · Quittung · Buchung Nr.')
            ->setActionData(['betrag' => '21,50'])
            ->callMountedAction()
            ->assertHasActionErrors(['begruendung' => 'required'])
            ->setActionData(['begruendung' => 'Zahlendreher'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Geändert');

        $this->assertSame('21.50', (string) DB::table('beleg')->where('id', $beleg)->value('betrag'));
    }

    #[Test]
    public function in_der_maske_storniert_ein_knopf_die_festgeschriebene_buchung_und_erfasst_neu(): void
    {
        [$dokument, $beleg, $buchung] = $this->gebuchteQuittung(true);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('aendern')->table($dokument))
            ->assertFormFieldDisabled('betrag')
            ->assertFormFieldDisabled('dokumentklasse')
            ->setActionData(['storno_neu' => true])
            ->assertFormFieldEnabled('betrag')
            ->assertSchemaStateSet(['kategorie_id' => $this->kategorie])
            ->setActionData(['dokumentklasse' => 'rechnung', 'rechnungsnummer' => 'R-17', 'begruendung' => 'War eine Rechnung'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Geändert');

        $this->assertTrue(DB::table('buchung')->where('storno_von', $buchung)->exists());
        $neu = (int) DB::table('beleg')->where('id', $beleg)->value('ersetzt_durch');
        $this->assertSame('R-17', DB::table('beleg')->where('id', $neu)->value('rechnungsnummer'));
        $this->assertSame('rechnung', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));
        // Die Belegliste zeigt den alten als „ersetzt“
        $this->assertSame(Beleg::ERSETZT, Beleg::liste()->where('beleg.id', $beleg)->sole()->zustand);
    }

    #[Test]
    public function ansehen_eines_erledigten_dokuments_fuehrt_zum_aendern(): void
    {
        [$dokument] = $this->gebuchteQuittung(false);

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->assertActionVisible(TestAction::make('zuAendern')->table($dokument)->arguments([]));
    }
}
