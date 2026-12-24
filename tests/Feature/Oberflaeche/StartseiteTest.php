<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Start;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Startseite: Einstieg Mitgliederliste, Arbeitslisten mit Zahlen und Links, Rollen in der Seitenleiste */
final class StartseiteTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 10:00:00');
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function kasse_sieht_die_kassenlisten_mit_zahlen_und_link_auf_die_gefilterte_liste(): void
    {
        app(Geschaeftsjahre::class)->anlegen(2027);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $ich = $this->anmelden(Rolle::Kasse);
        app(Kontoumsaetze::class)->erfassen($giro, '2027-02-01', '24.00');

        $listen = array_column(Arbeitslisten::fuer($ich->id), null, 'titel');
        $this->assertSame(1, $listen['Kontoumsätze ohne Buchung']['anzahl']);
        $this->assertSame(0, $listen['Buchungen ohne Beleg']['anzahl']);
        $this->assertStringContainsString('tableFilters', $listen['Kontoumsätze ohne Buchung']['url']);
        $this->assertArrayNotHasKey('Rollenanträge freigeben', $listen);

        Livewire::test(Start::class)->assertSee('Zu erledigen')->assertSee('Kontoumsätze ohne Buchung')
            ->assertDontSee('Meine Rechte heute');
    }

    #[Test]
    public function der_filter_aus_der_adresse_gilt_in_der_zielliste(): void
    {
        app(Geschaeftsjahre::class)->anlegen(2027);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->anmelden(Rolle::Kasse);
        $umsatz = app(Kontoumsaetze::class)->erfassen($giro, '2027-02-01', '24.00');

        Livewire::withQueryParams(Arbeitslisten::filter('stand', 'gebucht'))->test(Kontoumsatzliste::class)
            ->assertSet('tableFilters.stand.value', 'gebucht')
            ->assertCanNotSeeTableRecords([$umsatz]);
        Livewire::withQueryParams(Arbeitslisten::filter('stand', 'offen'))->test(Kontoumsatzliste::class)
            ->assertCanSeeTableRecords([$umsatz]);
    }

    #[Test]
    public function der_filter_aus_der_adresse_schlaegt_die_vorgabe_der_mitgliederliste(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        Livewire::test(Mitgliederliste::class)->assertSet('tableFilters.status.values', ['aktiv_ungekuendigt', 'aktiv_gekuendigt', 'beantragt', 'ruhend_ungekuendigt', 'ruhend_gekuendigt']);
        // Status ist eine Mehrfachauswahl (Spaltenfilter); ältere Links mit „value“ wirken weiter
        Livewire::withQueryParams(['tableFilters' => ['status' => ['values' => ['beantragt']]]])->test(Mitgliederliste::class)
            ->assertSet('tableFilters.status.values', ['beantragt']);
        Livewire::withQueryParams(Arbeitslisten::filter('status', 'beantragt'))->test(Mitgliederliste::class)
            ->assertSet('tableFilters.status.value', 'beantragt');
    }

    #[Test]
    public function der_knopf_zur_mitgliederliste_erscheint_nur_mit_recht(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        Livewire::test(Start::class)->assertSee('Zur Mitgliederliste')->assertSee(Mitgliederliste::getUrl(), false);

        $this->anmelden(Rolle::Betreiber);
        Livewire::test(Start::class)->assertDontSee('Zur Mitgliederliste');
    }

    /** Neues Layout (11.12.2026): Kachel „Kontenstände“ je Konto mit Summe, Posteingang mit den neuesten Dokumenten */
    #[Test]
    public function kontenstaende_je_konto_mit_summe_und_posteingang_mit_den_neuesten_dokumenten(): void
    {
        app(Geschaeftsjahre::class)->anlegen(2027);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $tagesgeld = app(Geldkonten::class)->anlegen(Kontoart::Tagesgeld, '2027-01-01', 'Testtagesgeld');
        $this->anmelden(Rolle::Kasse);
        app(Kontoumsaetze::class)->erfassen($giro, '2027-02-01', '24.00');
        app(Kontoumsaetze::class)->erfassen($tagesgeld, '2027-02-01', '1000.50');
        $pfad = (string) tempnam(sys_get_temp_dir(), 'start');
        file_put_contents($pfad, "%PDF-1.4\n% Starttest\n%%EOF\n");
        app(Dokumente::class)->ablegen($pfad, 'Rechnung.pdf', 'Rechnung Druckerei Starttest', Eingangsweg::Upload, '2027-02-27', null);

        $seite = Livewire::test(Start::class)->assertActionHidden('umsaetzeAbrufen');
        $seite->assertSeeInOrder(['Posteingang', 'Rechnung Druckerei Starttest', 'Meine Wiedervorlagen', 'Zu erledigen',
            'Kontenstände', 'Testgiro', '24,00', 'Testtagesgeld', '1.000,50', 'Summe', '1.024,50', 'Mitglieder', 'Beiträge überfällig']);
    }
}
