<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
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
use App\Models\Kontoumsatz;
use App\Support\Iban;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Bereich Kassenbuch › Kontoumsätze und › Kassenbuch: erfassen, buchen, ändern, Rechte */
final class KassenbuchOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $jahr;

    private int $giro;

    private int $kasse;

    private int $beitrag;

    private int $sachspende;

    /** Repeater ohne zufällige Schlüssel, damit Tests Zeilen als einfache Liste übergeben können */
    private \Closure $repeaterZurueck;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->repeaterZurueck = Repeater::fake();

        // Wie bei der Nacherfassung 2027 (E-19): Konten und Kategorien gelten erst ab dem 1.1.2027
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $konten = app(Geldkonten::class);
        $this->giro = $konten->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->kasse = $konten->anlegen(Kontoart::Barkasse, '2027-01-01', 'Testkasse');
        $kategorien = app(Buchungskategorien::class);
        $this->beitrag = $kategorien->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
        $this->sachspende = $kategorien->mitSphaere('2027-01-01', 'Testsachspende', Richtung::Beides, Sphaere::Ideell);
    }

    protected function tearDown(): void
    {
        ($this->repeaterZurueck)();
        parent::tearDown();
    }

    private function anmelden(Rolle $rolle, ?string $bezug = null): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, $rolle, bezug: $bezug);
        $this->actingAs($user);
    }

    #[Test]
    public function kasse_erfasst_einen_umsatz_von_hand(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Kontoumsatzliste::class)
            ->callAction(TestAction::make('erfassen')->table(), [
                'geldkonto_id' => $this->giro, 'buchungstag' => '2027-02-01', 'betrag' => '1.234,56',
                'gegenpartei_name' => 'Testperson Beitrag', 'gegenpartei_iban' => 'de89 3704 0044 0532 0130 00',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Erfasst');

        $umsatz = DB::table('kontoumsatz')->where('geldkonto_id', $this->giro)->first();
        $this->assertNotNull($umsatz);
        $this->assertSame('1234.56', $umsatz->betrag);
        $this->assertSame('DE89370400440532013000', Iban::entschluesseln($umsatz->gegenpartei_iban_verschluesselt));
        $this->assertSame(Iban::suchwert('DE89370400440532013000'), $umsatz->gegenpartei_iban_suchwert);
        $this->assertSame('manuell', $umsatz->herkunft);
    }

    #[Test]
    public function ein_unlesbarer_betrag_wird_im_formular_abgelehnt(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Kontoumsatzliste::class)
            ->callAction(TestAction::make('erfassen')->table(), [
                'geldkonto_id' => $this->giro, 'buchungstag' => '2027-02-01', 'betrag' => 'zwölf',
            ])
            ->assertHasFormErrors(['betrag']);

        $this->assertSame(0, DB::table('kontoumsatz')->count());
    }

    #[Test]
    public function barkasse_im_minus_wird_als_meldung_abgelehnt(): void
    {
        $this->anmelden(Rolle::Kasse);

        // I48: Die Datenbank prüft den Bestand; die Oberfläche zeigt ihre Meldung statt einer Fehlerseite
        Livewire::test(Kontoumsatzliste::class)
            ->callAction(TestAction::make('erfassen')->table(), [
                'geldkonto_id' => $this->kasse, 'buchungstag' => '2027-02-01', 'betrag' => '-5,00',
            ])
            ->assertNotified('Nicht möglich');

        $this->assertSame(0, DB::table('kontoumsatz')->count());
    }

    #[Test]
    public function kasse_bucht_einen_offenen_umsatz_mit_dem_vorschlag_der_kategorie(): void
    {
        $this->anmelden(Rolle::Kasse);
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-02-01', '24.00', ['verwendungszweck' => 'Beitrag 2027']);
        $record = Kontoumsatz::liste()->findOrFail($umsatz);

        Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($record))
            ->assertSchemaStateSet(['buchungsdatum' => '2027-02-01', 'buchungstext' => 'Beitrag 2027'])
            // Kategorie wählen füllt die Zeilen mit dem Vorschlag (eine Zeile, Sphäre der Kategorie)
            ->fillForm(['vorschlag' => $this->beitrag])
            ->assertSchemaStateSet(['zeilen' => [['betrag' => '24,00', 'kategorie' => $this->beitrag, 'sphaere' => 'ideell', 'text' => null, 'aufteilungsschluessel' => null, 'projekt' => null]]])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Gebucht');

        $this->assertSame([], app(Kontoumsaetze::class)->klaerungsliste());
        $zeile = DB::table('buchung_zeile')->first();
        $this->assertNotNull($zeile);
        $this->assertSame('24.00', $zeile->betrag);
        $this->assertSame('ideell', $zeile->sphaere);
    }

    #[Test]
    public function zeilen_mit_falscher_summe_lehnt_die_datenbank_ab(): void
    {
        $this->anmelden(Rolle::Kasse);
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-02-01', '24.00');

        // I15: Summe der Zeilen = Summe der Umsätze
        Livewire::test(Kontoumsatzliste::class)
            ->callAction(TestAction::make('buchen')->table(Kontoumsatz::liste()->findOrFail($umsatz)), [
                'buchungsdatum' => '2027-02-01', 'buchungstext' => 'Beitrag',
                'zeilen' => [['betrag' => '20,00', 'kategorie' => $this->beitrag, 'sphaere' => 'ideell']],
            ])
            ->assertNotified('Nicht möglich');

        $this->assertSame(0, DB::table('buchung')->count());
    }

    #[Test]
    public function berichtigen_und_loeschen_nur_mit_begruendung_und_nur_solange_offen(): void
    {
        $this->anmelden(Rolle::Kasse);
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-02-01', '24.00');
        $record = fn (): Kontoumsatz => Kontoumsatz::liste()->findOrFail($umsatz);

        Livewire::test(Kontoumsatzliste::class)
            ->callAction(TestAction::make('berichtigen')->table($record()), ['betrag' => '42,00', 'begruendung' => ''])
            ->assertHasFormErrors(['begruendung']);
        Livewire::test(Kontoumsatzliste::class)
            ->callAction(TestAction::make('berichtigen')->table($record()), ['betrag' => '42,00', 'begruendung' => 'Zahlendreher'])
            ->assertHasNoFormErrors();
        $this->assertSame('42.00', DB::table('kontoumsatz')->where('id', $umsatz)->value('betrag'));

        // Gebucht: Berichtigen und Löschen gibt es nicht mehr (E-30), erst die Buchung verwerfen
        app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-01', 'Beitrag', [$umsatz],
            [new Buchungszeile('42.00', $this->beitrag, Sphaere::Ideell)]);
        Livewire::test(Kontoumsatzliste::class)
            ->assertActionHidden(TestAction::make('berichtigen')->table($record()))
            ->assertActionHidden(TestAction::make('loeschen')->table($record()))
            ->assertActionHidden(TestAction::make('buchen')->table($record()));
    }

    #[Test]
    public function markierte_umsaetze_werden_als_geldtransfer_gebucht(): void
    {
        $this->anmelden(Rolle::Kasse);
        $u = app(Kontoumsaetze::class);
        $einnahme = $u->erfassen($this->kasse, '2027-03-01', '100.00');
        $raus = $u->erfassen($this->kasse, '2027-03-02', '-100.00');
        $rein = $u->erfassen($this->giro, '2027-03-02', '100.00');

        Livewire::test(Kontoumsatzliste::class)
            ->selectTableRecords([$raus, $rein])
            ->callAction(TestAction::make('geldtransfer')->table()->bulk(), ['buchungstext' => 'Bareinzahlung'])
            ->assertHasNoFormErrors()
            ->assertNotified('Gebucht');

        $buchung = DB::table('buchung')->first();
        $this->assertNotNull($buchung);
        $this->assertSame(Buchungsart::Geldtransfer->value, $buchung->buchungsart);
        $this->assertSame('2027-03-02', $buchung->buchungsdatum);
        $this->assertSame([$einnahme], array_map(fn (\stdClass $z): int => (int) $z->id, app(Kontoumsaetze::class)->klaerungsliste()));
    }

    #[Test]
    public function im_kassenbuch_zeilen_aendern_und_buchung_verwerfen(): void
    {
        $this->anmelden(Rolle::Kasse);
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-02-01', '24.00');
        $id = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-01', 'Beitrag', [$umsatz],
            [new Buchungszeile('24.00', $this->beitrag, Sphaere::Ideell)]);

        Livewire::test(Buchungsliste::class)
            ->assertCanSeeTableRecords([$id])
            ->callAction(TestAction::make('zeilen')->table($id), ['zeilen' => [
                ['betrag' => '20,00', 'kategorie' => $this->beitrag, 'sphaere' => 'ideell'],
                ['betrag' => '4,00', 'kategorie' => $this->beitrag, 'sphaere' => 'zweckbetrieb'],
            ]])
            ->assertHasNoFormErrors()
            ->assertNotified('Gespeichert');
        $this->assertSame(2, DB::table('buchung_zeile')->where('buchung_id', $id)->count());

        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('verwerfen')->table($id), ['begruendung' => 'Falsch zugeordnet'])
            ->assertNotified('Verworfen');
        $this->assertSame(0, DB::table('buchung')->count());
        $this->assertCount(1, app(Kontoumsaetze::class)->klaerungsliste());
    }

    #[Test]
    public function verrechnung_ohne_geldfluss_erfassen(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('verrechnung')->table(), [
                'buchungsdatum' => '2027-04-01', 'buchungstext' => 'Sachspende Beamer',
                'zeilen' => [
                    ['betrag' => '300,00', 'kategorie' => $this->sachspende, 'sphaere' => 'ideell'],
                    ['betrag' => '-300,00', 'kategorie' => $this->sachspende, 'sphaere' => 'ideell'],
                ],
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Gebucht');

        $this->assertSame(Buchungsart::Verrechnung->value, DB::table('buchung')->value('buchungsart'));
    }

    #[Test]
    public function kassenpruefung_sieht_alles_aber_die_knoepfe_nur_ausgegraut(): void
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-02-01', '24.00');
        $this->anmelden(Rolle::Kassenpruefung, '[2027-01-01,2028-01-01)');

        Livewire::test(Kontoumsatzliste::class)
            ->assertCanSeeTableRecords([$umsatz])
            ->assertActionDisabled(TestAction::make('erfassen')->table())
            ->assertActionDisabled(TestAction::make('buchen')->table(Kontoumsatz::liste()->findOrFail($umsatz)));

        $id = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-01', 'Beitrag', [$umsatz],
            [new Buchungszeile('24.00', $this->beitrag, Sphaere::Ideell)]);
        Livewire::test(Buchungsliste::class)
            ->assertActionDisabled(TestAction::make('verwerfen')->table($id))
            ->assertActionEnabled(TestAction::make('ansehen')->table($id))
            ->mountAction(TestAction::make('ansehen')->table($id))
            ->assertActionMounted(TestAction::make('ansehen')->table($id));

        // Den Fensterinhalt rendert Filament außerhalb der Seite, darum hier direkt
        $html = Buchungsliste::ansicht($id)->render();
        $this->assertStringContainsString('Testbeitrag', $html);
        $this->assertStringContainsString('24,00 €', $html);
    }

    #[Test]
    public function ohne_recht_auf_das_kassenbuch_kein_zugang(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);

        $this->get(Kontoumsatzliste::getUrl())->assertForbidden();
        $this->get(Buchungsliste::getUrl())->assertForbidden();
    }

    #[Test]
    public function falscher_geldtransfer_wird_korrigiert_und_die_umsaetze_stehen_zum_neubuchen_bereit(): void
    {
        // 23.11.2026: drei Buchungen versehentlich als Geldtransfer erfasst, nicht festgeschrieben
        $this->anmelden(Rolle::Kasse);
        $u = app(Kontoumsaetze::class);
        $raus = $u->erfassen($this->giro, '2027-03-02', '-100.00');
        $rein = $u->erfassen($this->giro, '2027-03-02', '100.00');
        $id = app(Buchungen::class)->erfassen(Buchungsart::Geldtransfer, '2027-03-02', 'Geldtransfer', [$raus, $rein], []);

        Livewire::test(Buchungsliste::class)
            ->assertActionVisible(TestAction::make('korrigieren')->table($id))
            ->callAction(TestAction::make('korrigieren')->table($id), ['begruendung' => 'War kein Geldtransfer'])
            ->assertHasNoFormErrors()
            ->assertNotified('Verworfen, jetzt neu buchen')
            ->assertRedirect(Kontoumsatzliste::getUrl(['tableFilters' => ['umsaetze' => ['nrn' => $raus.','.$rein]]]));

        $this->assertSame(0, DB::table('buchung')->count());
        $this->assertSame('War kein Geldtransfer', DB::table('aenderungsprotokoll')->where('tabelle', 'buchung')->where('aktion', 'DELETE')->value('kommentar'));

        // Die Liste zeigt genau die beiden Umsätze, offen zum Buchen
        Livewire::test(Kontoumsatzliste::class, ['tableFilters' => ['umsaetze' => ['nrn' => $raus.','.$rein]]])
            ->assertCanSeeTableRecords(Kontoumsatz::liste()->whereIn('kontoumsatz.id', [$raus, $rein])->get())
            ->assertCountTableRecords(2)
            ->assertActionVisible(TestAction::make('buchen')->table(Kontoumsatz::liste()->where('kontoumsatz.id', $raus)->firstOrFail()));
    }

    #[Test]
    public function korrigieren_mit_einem_umsatz_oeffnet_gleich_den_buchen_dialog(): void
    {
        $this->anmelden(Rolle::Kasse);
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-02-01', '24.00');
        $id = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-01', 'Beitrag', [$umsatz],
            [new Buchungszeile('24.00', $this->beitrag, Sphaere::Ideell)]);

        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('korrigieren')->table($id), ['begruendung' => 'Falscher Umsatz'])
            ->assertRedirect(Kontoumsatzliste::getUrl(['tableFilters' => ['umsaetze' => ['nrn' => (string) $umsatz]],
                'tableAction' => 'buchen', 'tableActionRecord' => $umsatz]));
    }

    #[Test]
    public function markierte_buchungen_auf_einmal_verwerfen(): void
    {
        $this->anmelden(Rolle::Kasse);
        $u = app(Kontoumsaetze::class);
        $ids = [];
        foreach (['10.00', '20.00', '30.00'] as $betrag) {
            $umsatz = $u->erfassen($this->giro, '2027-02-01', $betrag);
            $ids[] = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-01', 'Beitrag', [$umsatz],
                [new Buchungszeile($betrag, $this->beitrag, Sphaere::Ideell)]);
        }

        Livewire::test(Buchungsliste::class)
            ->selectTableRecords($ids)
            ->callAction(TestAction::make('verwerfen')->table()->bulk(), ['begruendung' => 'Falsch erfasst'])
            ->assertHasNoFormErrors()
            ->assertNotified('3 Buchungen verworfen');

        $this->assertSame(0, DB::table('buchung')->count());
        $this->assertCount(3, $u->klaerungsliste());
    }

    #[Test]
    public function abweichender_belegbetrag_ist_ein_hinweis_und_sperrt_das_festschreiben_nicht(): void
    {
        // 23.11.2026: Hinweis, wenn Belege und Buchung nicht aufgehen (z. B. Skonto), keine Sperre
        $this->anmelden(Rolle::Kasse);
        $belege = app(Belege::class);
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-02-01', '-120.00');
        $id = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-01', 'Druckerei', [$umsatz],
            [new Buchungszeile('-120.00', $this->beitrag, Sphaere::Ideell)]);
        $belege->verknuepfen($belege->anlegen($this->jahr, 'rechnung', '2027-01-20', 'Druckerei', '119.00', ablageort: 'Ordner'), $id);
        // Ein Kontoauszug für mehrere Buchungen zählt nicht mit, auch wenn er einen Betrag hätte
        $andere = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-02', 'Beitrag',
            [app(Kontoumsaetze::class)->erfassen($this->giro, '2027-02-02', '5.00')], [new Buchungszeile('5.00', $this->beitrag, Sphaere::Ideell)]);
        $belege->verknuepfenAlle([$belege->anlegen($this->jahr, 'kontoauszug', '2027-02-28', betrag: '500.00', ablageort: 'Auszüge')], [$id, $andere]);

        $record = Buchung::liste()->where('buchung.id', $id)->firstOrFail();
        $this->assertSame('Belege 119,00 €, Buchung 120,00 €: 1,00 € Abweichung. Bitte im Buchungstext erklären, z. B. Skonto oder Gebühr.', $record->belegabweichung());
        $this->assertNull(Buchung::liste()->where('buchung.id', $andere)->firstOrFail()->belegabweichung(), 'ohne eigenen Beleg mit Betrag kein Hinweis');

        Livewire::test(Buchungsliste::class)
            ->assertSee('⚠')
            ->mountAction(TestAction::make('festschreiben')->table($id))
            ->assertSee('1,00 € Abweichung')
            ->callMountedAction()
            ->assertNotified('Festgeschrieben');
        $this->assertSame('festgeschrieben', DB::table('buchung')->where('id', $id)->value('status'));
    }
}
