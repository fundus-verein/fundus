<?php

declare(strict_types=1);

namespace Tests\Feature\Projekte;

use App\Filament\Seiten\Kassenbuch\Projektliste;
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
use App\Models\Projekt;
use App\Projekte\Projektart;
use App\Projekte\Projekte;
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

/** Projekte als Auswertungsdimension (Fachkonzept 10.11, I27). Alle Daten sind erfunden. */
final class ProjekteTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Projekte $projekte;

    protected function setUp(): void
    {
        parent::setUp();
        // Feste Uhr: Die Projekte unten laufen 2027. Ohne sie wären sie irgendwann beendet, und Umbenennungen brauchten
        // eine Begründung, weil sie über 30 Tage zurückwirken (3.8)
        $this->travelTo('2027-01-15 10:00');
        Filament::setCurrentPanel('verwaltung');
        $this->projekte = app(Projekte::class);
        $this->anmelden(Rolle::Kasse);
    }

    #[Test]
    public function laufzeit_nummer_und_hinweis_ausserhalb(): void
    {
        $fest = $this->projekte->anlegen('Schulfest 2027', Projektart::Veranstaltung, '2027-05-01', '2027-08-01');
        $garten = $this->projekte->anlegen('Schulgarten', Projektart::Spendenaktion, '2027-01-01');

        $this->assertSame(['2027-05-01', '2027-08-01'], $this->projekte->laufzeit($fest));
        $this->assertSame(['2027-01-01', null], $this->projekte->laufzeit($garten));

        // I27: Projekte außerhalb der Laufzeit bleiben wählbar, tragen aber einen Hinweis
        $auswahl = $this->projekte->auswahl('2027-09-15');
        $this->assertStringContainsString('Schulfest 2027 (außerhalb der Laufzeit)', $auswahl[$fest]);
        $this->assertStringEndsWith('Schulgarten', $auswahl[$garten]);
        $this->assertMatchesRegularExpression('/^P-\d{3} /', $auswahl[$garten]);
        $this->assertTrue($this->projekte->ausserhalbDerLaufzeit($fest, '2027-08-01'));
        $this->assertFalse($this->projekte->ausserhalbDerLaufzeit($fest, '2027-07-31'));

        // Umbenennen ab einem Tag: vorher alter, danach neuer Name
        $this->projekte->aendern($fest, '2027-06-01', 'Sommerfest 2027', Projektart::Veranstaltung, null, null);
        $this->assertSame('Schulfest 2027', $this->projekte->am($fest, '2027-05-15')?->bezeichnung);
        $this->assertSame('Sommerfest 2027', $this->projekte->am($fest, '2027-07-15')?->bezeichnung);

        $this->expectException(\DomainException::class);
        $this->projekte->anlegen('Rückwärts', Projektart::Sonstiges, '2027-05-01', '2027-04-01');
    }

    #[Test]
    public function abrechnung_summiert_zeilen_und_storno_hebt_auf(): void
    {
        $jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorien = app(Buchungskategorien::class);
        $verkauf = $kategorien->mitSphaere('2027-01-01', 'Testverkauf', Richtung::Einnahme, Sphaere::Wirtschaftlich);
        $spende = $kategorien->mitSphaere('2027-01-01', 'Testspende', Richtung::Einnahme, Sphaere::Ideell);
        $einkauf = $kategorien->mitSphaere('2027-01-01', 'Testeinkauf', Richtung::Ausgabe, Sphaere::Wirtschaftlich);
        $fest = $this->projekte->anlegen('Schulfest 2027', Projektart::Veranstaltung, '2027-05-01');

        $buchungen = app(Buchungen::class);
        $umsaetze = app(Kontoumsaetze::class);
        $einnahme = $buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-06-10', 'Einnahmen Schulfest', [
            $umsaetze->erfassen($giro, '2027-06-10', '350.00', ['verwendungszweck' => 'KASSE SCHULFEST']),
        ], [
            new Buchungszeile('300.00', $verkauf, Sphaere::Wirtschaftlich, projekt: $fest),
            new Buchungszeile('50.00', $spende, Sphaere::Ideell, projekt: $fest),
        ]);
        $ausgabe = $buchungen->erfassen(Buchungsart::EinnahmeAusgabe, '2027-06-05', 'Einkauf Getränke', [
            $umsaetze->erfassen($giro, '2027-06-05', '-120.00', ['verwendungszweck' => 'GETRAENKE']),
        ], [new Buchungszeile('-120.00', $einkauf, Sphaere::Wirtschaftlich, projekt: $fest)]);

        $belege = app(Belege::class);
        $belege->verknuepfen($belege->anlegen($jahr, 'rechnung', '2027-06-05', ablageort: 'Ordner Fest'), $ausgabe);
        $buchungen->festschreiben([$ausgabe]);

        $summe = fn (): array => array_column(array_map(fn (\stdClass $z): array => [$z->kategorie, [$z->einnahmen, $z->ausgaben, $z->ergebnis, $z->offen]],
            $this->projekte->abrechnung($fest)), 1, 0);
        $this->assertSame([
            'Testspende' => ['50.00', '0', '50.00', '50.00'],
            'Testeinkauf' => ['0', '-120.00', '-120.00', '0'],
            'Testverkauf' => ['300.00', '0', '300.00', '300.00'],
        ], $summe());
        $this->assertSame('230.00', Projekt::uebersicht()->findOrFail($fest)->ergebnis);

        // Storno übernimmt das Projekt mit umgekehrtem Vorzeichen: die Ausgabe ist aufgehoben
        $buchungen->stornieren($ausgabe, '2027-06-20', 'Falsches Projekt');
        $this->assertSame(['0', '0.00', '0.00', '0'], $summe()['Testeinkauf']);
        $this->assertSame('350.00', Projekt::uebersicht()->findOrFail($fest)->ergebnis);
        $this->assertSame(1, DB::table('buchung')->where('id', $einnahme)->count());
    }

    #[Test]
    public function die_datenbank_verlangt_eine_bezeichnung(): void
    {
        $id = $this->projekte->anlegen('Tablets', Projektart::Anschaffung, '2027-01-01');
        $this->expectException(QueryException::class);
        DB::table('projekt_zustand')->where('projekt_id', $id)->update(['bezeichnung' => ' ']);
    }

    #[Test]
    public function kasse_legt_an_vorstand_sieht_nur(): void
    {
        Livewire::test(Projektliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'bezeichnung' => 'Anschaffung Tablets', 'art' => Projektart::Anschaffung->value, 'ab' => '2027-01-01', 'bis' => '2027-12-31',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Angelegt')
            ->assertSee('Anschaffung Tablets')
            ->assertSee('31.12.2027');
        $id = (int) DB::table('projekt_zustand')->where('bezeichnung', 'Anschaffung Tablets')->value('projekt_id');
        $this->assertSame(['2027-01-01', '2028-01-01'], $this->projekte->laufzeit($id));

        $this->anmelden(Rolle::Vorstand);
        $record = Projekt::uebersicht()->findOrFail($id);
        Livewire::test(Projektliste::class)
            ->assertActionDisabled(TestAction::make('anlegen')->table())
            ->assertActionDisabled(TestAction::make('aendern')->table($record))
            ->mountAction(TestAction::make('abrechnung')->table($record))
            ->assertMountedActionModalSee('Noch keine Buchungszeilen');

        $this->anmelden(Rolle::Datenschutz);
        $this->get(Projektliste::getUrl())->assertForbidden();
    }
}
