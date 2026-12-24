<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Erkennung\Girocode;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Rechnungszahlung;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Models\Beleg;
use App\Models\User;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Erkannte Rechnungen per GiroCode bezahlen (Fachkonzept 10.6.2, 2.12.2026).
 */
final class RechnungBezahlenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** Beispiel-IBANs mit richtiger Prüfziffer, erfunden */
    private const string IBAN = 'DE89370400440532013000';

    private const string ANDERE_IBAN = 'DE02120300000000202051';

    private Belege $belege;

    private int $jahr;

    private User $kasse;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->belege = app(Belege::class);
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($this->kasse, Rolle::Kasse);
        $this->actingAs($this->kasse);
    }

    private function rechnung(?string $iban = self::IBAN, ?string $betrag = '84.50', string $aussteller = 'Bäckerei Krause',
        ?string $nummer = 'R-17', ?string $referenz = 'Kundennr. 4711', string $datum = '2027-03-01'): int
    {
        return $this->belege->anlegen($this->jahr, 'rechnung', $datum, $aussteller, $betrag, ablageort: 'Ordner 1',
            rechnungsnummer: $nummer, iban: $iban, zahlungsreferenz: $referenz);
    }

    #[Test]
    public function der_code_enthaelt_empfaenger_iban_betrag_und_zweck_und_laesst_sich_wieder_lesen(): void
    {
        $zahlung = app(Rechnungszahlung::class)->fuerBeleg($this->rechnung());

        $this->assertNull($zahlung['sperre']);
        $gelesen = Girocode::lesen((string) $zahlung['inhalt']);
        $this->assertNotNull($gelesen);
        $this->assertSame(['Bäckerei Krause', self::IBAN, '84.50', 'Kundennr. 4711, Rechnung R-17'],
            [$gelesen->empfaenger, $gelesen->iban, $gelesen->betrag, $gelesen->zweck]);
        $this->assertSame([], $gelesen->hinweise);
    }

    #[Test]
    public function der_verwendungszweck_faellt_auf_rechnungsnummer_und_belegnummer_zurueck(): void
    {
        $this->assertSame('Rechnung R-17', Rechnungszahlung::zweck(null, 'R-17', '2027-0001'));
        $this->assertSame('Kd 1, R-17', Rechnungszahlung::zweck('Kd 1, R-17', 'R-17', '2027-0001'));
        $this->assertSame('Beleg 2027-0001', Rechnungszahlung::zweck('  ', null, '2027-0001'));
        $this->assertSame(140, mb_strlen(Rechnungszahlung::zweck(str_repeat('x', 200), null, '1')));
    }

    #[Test]
    public function eine_gutschrift_als_negativer_betrag_wird_mit_dem_betrag_ohne_vorzeichen_bezahlt(): void
    {
        $zahlung = app(Rechnungszahlung::class)->fuerBeleg($this->rechnung(betrag: '-12.30'));

        $this->assertSame('12.30', $zahlung['betrag']);
    }

    #[Test]
    public function ohne_iban_betrag_oder_aussteller_gibt_es_keinen_code(): void
    {
        $dienst = app(Rechnungszahlung::class);

        $this->assertStringContainsString('IBAN', (string) $dienst->fuerBeleg($this->rechnung(iban: null))['sperre']);
        $this->assertStringContainsString('Betrag', (string) $dienst->fuerBeleg($this->rechnung(betrag: null, nummer: 'R-18'))['sperre']);
        $ohneName = $dienst->fuerBeleg($this->rechnung(aussteller: '  ', nummer: 'R-19'));
        $this->assertStringContainsString('Aussteller', (string) $ohneName['sperre']);
        $this->assertNull($ohneName['inhalt']);
    }

    #[Test]
    public function ein_verknuepfter_oder_stornierter_beleg_bekommt_keinen_code(): void
    {
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testkauf', Richtung::Ausgabe, Sphaere::Ideell);
        $umsatz = app(Kontoumsaetze::class)->erfassen($giro, '2027-03-05', '-84.50');
        $buchung = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-05', 'Brötchen', [$umsatz], [
            new Buchungszeile('-84.50', $kategorie, Sphaere::Ideell),
        ]);
        $bezahlt = $this->rechnung();
        $this->belege->verknuepfen($bezahlt, $buchung);
        $storniert = $this->rechnung(nummer: 'R-20');
        $this->belege->stornieren($storniert, 'irrtümlich');

        $this->assertStringContainsString('Buchung', (string) app(Rechnungszahlung::class)->fuerBeleg($bezahlt)['sperre']);
        $this->assertStringContainsString('storniert', (string) app(Rechnungszahlung::class)->fuerBeleg($storniert)['sperre']);
    }

    #[Test]
    public function eine_neue_iban_und_eine_geaenderte_iban_beim_selben_aussteller_werden_gewarnt(): void
    {
        $erste = app(Rechnungszahlung::class)->fuerBeleg($this->rechnung());
        $this->assertCount(1, $erste['warnungen']);
        $this->assertStringContainsString('Erste Zahlung an diese IBAN', $erste['warnungen'][0]);

        // Derselbe Aussteller, jetzt mit anderer IBAN: Schutz vor Rechnungsbetrug (10.6.1)
        $geaendert = app(Rechnungszahlung::class)->fuerBeleg($this->rechnung(iban: self::ANDERE_IBAN, nummer: 'R-21', datum: '2027-05-01'));
        $this->assertNotEmpty(array_filter($geaendert['warnungen'], fn (string $w): bool => str_contains($w, 'Geänderte IBAN')));

        // Wieder die bekannte IBAN: keine Warnung mehr zur ersten Zahlung
        $bekannt = app(Rechnungszahlung::class)->fuerBeleg($this->rechnung(nummer: 'R-22', datum: '2027-07-01'));
        $this->assertEmpty(array_filter($bekannt['warnungen'], fn (string $w): bool => str_contains($w, 'Erste Zahlung')));
    }

    #[Test]
    public function ohne_recht_kassenbuch_buchen_gibt_es_keinen_code(): void
    {
        $beleg = $this->rechnung();
        $vorstand = $this->mitZweitemFaktor($this->konto('Vorstand'));
        $this->aktiveRolle($vorstand, Rolle::Schriftfuehrung);
        $this->actingAs($vorstand);

        $this->expectException(\DomainException::class);
        app(Rechnungszahlung::class)->fuerBeleg($beleg);
    }

    #[Test]
    public function bezahlt_kennzeichnen_und_mit_begruendung_zuruecknehmen(): void
    {
        $beleg = $this->rechnung();
        $this->belege->bezahltKennzeichnen($beleg);

        $zeile = DB::table('beleg')->where('id', $beleg)->first(['bezahlt_am', 'bezahlt_von']);
        $this->assertNotNull($zeile?->bezahlt_am);
        $this->assertSame($this->kasse->id, (int) $zeile->bezahlt_von);
        $this->assertSame(Beleg::UEBERWIESEN, Beleg::liste()->where('beleg.id', $beleg)->value('zustand'));
        $this->assertStringContainsString('Schon als bezahlt', app(Rechnungszahlung::class)->fuerBeleg($beleg)['warnungen'][0]);

        try {
            $this->belege->bezahltKennzeichnen($beleg);
            $this->fail('Doppelt kennzeichnen darf nicht gehen.');
        } catch (\DomainException) {
        }

        $this->belege->bezahltZuruecknehmen($beleg, 'Überweisung im Banking abgebrochen');
        $this->assertNull(DB::table('beleg')->where('id', $beleg)->value('bezahlt_am'));
        $this->assertSame(Beleg::OFFEN, Beleg::liste()->where('beleg.id', $beleg)->value('zustand'));
        $this->assertSame('Überweisung im Banking abgebrochen', DB::table('aenderungsprotokoll')->where('tabelle', 'beleg')
            ->where('datensatz', (string) $beleg)->orderByDesc('lfd_nr')->value('kommentar'));
    }

    #[Test]
    public function die_datenbank_verlangt_bezahlt_am_und_von_zusammen_und_schuetzt_die_zahlungsreferenz_nach_dem_festschreiben(): void
    {
        $beleg = $this->rechnung();
        try {
            DB::transaction(fn () => DB::table('beleg')->where('id', $beleg)->update(['bezahlt_am' => now()]));
            $this->fail('bezahlt_am ohne bezahlt_von darf nicht gehen.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('beleg_bezahlt_vollstaendig', $e->getMessage());
        }

        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testkauf', Richtung::Ausgabe, Sphaere::Ideell);
        $umsatz = app(Kontoumsaetze::class)->erfassen($giro, '2027-03-05', '-84.50');
        $buchung = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-05', 'Brötchen', [$umsatz], [
            new Buchungszeile('-84.50', $kategorie, Sphaere::Ideell),
        ]);
        $this->belege->verknuepfen($beleg, $buchung);
        app(Buchungen::class)->festschreiben([$buchung]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('I19');
        $this->belege->berichtigen($beleg, ['zahlungsreferenz' => 'Kd 9'], 'Tippfehler');
    }

    #[Test]
    public function berichtigen_traegt_die_fehlende_iban_nach(): void
    {
        $beleg = $this->rechnung(iban: null);

        Livewire::test(Belegliste::class)
            ->callAction(TestAction::make('berichtigen')->table($beleg), data: [
                'iban' => 'DE89 3704 0044 0532 0130 00', 'begruendung' => 'IBAN von der Rechnung nachgetragen',
            ])
            ->assertHasNoActionErrors();

        $this->assertNull(app(Rechnungszahlung::class)->fuerBeleg($beleg)['sperre']);
    }

    #[Test]
    public function die_belegliste_zeigt_den_code_und_kennzeichnet_als_bezahlt(): void
    {
        $beleg = $this->rechnung();
        $ohneIban = $this->rechnung(iban: null, nummer: 'R-30');

        Livewire::test(Belegliste::class)
            ->assertActionVisible(TestAction::make('bezahlen')->table($beleg))
            ->assertActionHidden(TestAction::make('bezahlen')->table($ohneIban))
            ->mountAction(TestAction::make('bezahlen')->table($beleg))
            ->assertMountedActionModalSee('Kundennr. 4711, Rechnung R-17')
            ->assertMountedActionModalSee('DE89 3704 0044 0532 0130 00')
            ->assertMountedActionModalSeeHtml('<svg')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame($this->kasse->id, (int) DB::table('beleg')->where('id', $beleg)->value('bezahlt_von'));
        $this->assertSame(1, DB::table('zugriffsprotokoll')->where('gegenstand', 'like', 'GiroCode zu Beleg%')->count());
    }
}
