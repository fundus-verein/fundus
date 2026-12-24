<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumentklassen;
use App\Filament\Seiten\Kassenbuch\Belegartenliste;
use App\Filament\Seiten\PostUndDokumente\Dokumentklassenliste;
use App\Kassenbuch\Belegarten;
use App\Models\User;
use App\Support\Datenbank\Katalogschluessel;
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
 * Dokumentklassen und Belegarten pflegen (Fachkonzept 11.7, 10.6, 5.12): anlegen, ändern, abschalten;
 * die Datenbank hält feste Arten aktiv und lässt die Aufbewahrung nie kürzer werden.
 */
final class KatalogpflegeDokumenteTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    private function anmelden(Rolle $rolle, string $name = 'Testperson'): User
    {
        $user = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);

        return $user;
    }

    private function fehler(callable $schritt, string $erwartet): void
    {
        try {
            DB::transaction(fn () => $schritt());
            $this->fail('Die Datenbank hätte ablehnen müssen: '.$erwartet);
        } catch (QueryException $e) {
            $this->assertStringContainsString($erwartet, $e->getMessage());
        }
    }

    #[Test]
    public function schluessel_aus_der_bezeichnung(): void
    {
        $this->assertSame('elternbrief', Katalogschluessel::neu('dokumentklasse', 'Elternbrief'));
        $this->assertSame('kuendigung_b', Katalogschluessel::neu('dokumentklasse', 'Kündigung!'));
        $this->assertSame('foerderbescheid_der_stadt', Katalogschluessel::neu('dokumentklasse', 'Förderbescheid der Stadt 2027'));
    }

    #[Test]
    public function vorsitz_legt_eine_dokumentklasse_an_und_aendert_sie(): void
    {
        $this->anmelden(Rolle::Vorsitz);

        Livewire::test(Dokumentklassenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'bezeichnung' => 'Elternbrief', 'bereich' => 'Allgemein', 'recht_sehen' => 'mitglieder_sehen',
                'aufbewahrungsklasse' => 'geschaeftsbrief', 'extern_ausgeschlossen' => false,
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Gespeichert');
        $art = DB::table('dokumentklasse')->where('schluessel', 'elternbrief')->sole();
        $this->assertSame(['Elternbrief', 'mitglieder_sehen', true, false], [$art->bezeichnung, $art->recht_sehen, $art->aktiv, $art->fest]);
        $this->assertSame((int) DB::table('dokumentklasse')->max('reihenfolge'), (int) $art->reihenfolge);

        Livewire::test(Dokumentklassenliste::class)
            ->callAction(TestAction::make('aendern')->table('elternbrief'), [
                'bezeichnung' => 'Elternbrief', 'bereich' => 'Allgemein', 'recht_sehen' => 'mitglieder_sehen',
                'aufbewahrungsklasse' => 'buecher', 'extern_ausgeschlossen' => true, 'aktiv' => false,
            ])
            ->assertNotified('Gespeichert');
        $art = DB::table('dokumentklasse')->where('schluessel', 'elternbrief')->sole();
        $this->assertSame(['buecher', true, false], [$art->aufbewahrungsklasse, $art->extern_ausgeschlossen, $art->aktiv]);
    }

    #[Test]
    public function stichwoerter_je_klasse_anzeigen_anlegen_und_abschalten(): void
    {
        $this->anmelden(Rolle::Vorsitz);
        $id = (int) DB::table('erkennungsregel')->where('dokumentklasse', 'kuendigung')->where('stichwort', 'Austrittserklärung')->value('id');
        $andere = DB::table('erkennungsregel')->where('dokumentklasse', 'kuendigung')->where('id', '<>', $id)->pluck('id')->map(intval(...))->all();
        $andere = array_values($andere);

        Livewire::test(Dokumentklassenliste::class)
            ->assertSee('Austrittserklärung')
            ->callAction(TestAction::make('stichwoerter')->table('kuendigung'), [
                'aktiv' => $andere, 'neu' => ['Kündigung meiner Mitgliedschaft'],
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Gespeichert')
            ->assertSee('Kündigung meiner Mitgliedschaft')
            ->assertSee('(+1 abgeschaltet)');

        $this->assertFalse((bool) DB::table('erkennungsregel')->where('id', $id)->value('aktiv'), 'abgeschaltet, nicht gelöscht');
        $this->assertTrue((bool) DB::table('erkennungsregel')->where('stichwort', 'Kündigung meiner Mitgliedschaft')->value('aktiv'));

        // Ein schon vorhandenes Wort als neu eingeben schaltet es wieder ein
        app(Dokumentklassen::class)->stichwoerterPflegen('kuendigung', $andere, ['Austrittserklärung']);
        $this->assertTrue((bool) DB::table('erkennungsregel')->where('id', $id)->value('aktiv'));

        $this->expectExceptionMessage('zu kurz');
        app(Dokumentklassen::class)->stichwoerterPflegen('kuendigung', $andere, ['K.O.']);
    }

    #[Test]
    public function aufbewahrung_wird_nie_kuerzer(): void
    {
        $this->anmelden(Rolle::Vorsitz);

        // Rechnung: Buchungsbeleg (8 Jahre) → Geschäftsbrief (6 Jahre) lehnt die Datenbank ab …
        $this->fehler(fn () => app(Dokumentklassen::class)->aendern('rechnung', ['aufbewahrungsklasse' => 'geschaeftsbrief']), 'nicht kürzer');
        // … ebenso „6 Monate ab Eingang“ statt „3 Jahre ab Jahresende“; länger geht immer
        $this->fehler(fn () => app(Dokumentklassen::class)->aendern('kuendigung', ['aufbewahrungsklasse' => 'posteingang']), 'nicht kürzer');
        app(Dokumentklassen::class)->aendern('sonstiges', ['aufbewahrungsklasse' => 'mitgliedsunterlage']);
        app(Dokumentklassen::class)->aendern('rechnung', ['aufbewahrungsklasse' => 'vereinsgedaechtnis']);

        // Die Auswahl im Dialog bietet nur gleich lange oder längere Klassen an
        Livewire::test(Dokumentklassenliste::class)
            ->mountAction(TestAction::make('aendern')->table('kuendigung'))
            ->assertFormFieldExists('aufbewahrungsklasse', fn ($feld): bool => ! array_key_exists('posteingang', $feld->getOptions())
                && array_key_exists('buecher', $feld->getOptions()));
        $this->assertSame('vereinsgedaechtnis', DB::table('dokumentklasse')->where('schluessel', 'rechnung')->value('aufbewahrungsklasse'));
    }

    #[Test]
    public function feste_arten_bleiben_aktiv_und_nichts_wird_geloescht(): void
    {
        $this->fehler(fn () => app(Dokumentklassen::class)->aendern('kontoauszug', ['aktiv' => false]), 'bleibt aktiv');
        $this->fehler(fn () => app(Belegarten::class)->aendern('eigenbeleg', ['aktiv' => false]), 'bleibt aktiv');
        $this->fehler(fn () => app(Belegarten::class)->aendern('systembeleg', ['dokumentklasse' => 'rechnung']), 'behält ihre Dokumentklasse');
        $this->fehler(fn () => DB::table('dokumentklasse')->where('schluessel', 'sonstiges')->delete(), 'nur abgeschaltet');
        $this->fehler(fn () => DB::table('belegart')->where('schluessel', 'quittung')->delete(), 'nur abgeschaltet');
        $this->fehler(fn () => DB::table('belegart')->where('schluessel', 'quittung')->update(['schluessel' => 'quittung_alt']), 'ändern sich nie');
        // Eine Dokumentklasse mit aktiver Belegart bleibt aktiv; erst die Belegart abschalten
        $this->fehler(fn () => app(Dokumentklassen::class)->aendern('quittung', ['aktiv' => false]), 'aktive Belegart');
        app(Belegarten::class)->aendern('quittung', ['aktiv' => false]);
        app(Dokumentklassen::class)->aendern('quittung', ['aktiv' => false]);
        $this->fehler(fn () => app(Belegarten::class)->aendern('quittung', ['aktiv' => true]), 'abgeschaltet');

        // Fest bleibt änderbar in der Bezeichnung
        app(Belegarten::class)->aendern('eigenbeleg', ['bezeichnung' => 'Eigenbeleg (ohne Rechnung)']);
        $this->assertSame('Eigenbeleg (ohne Rechnung)', DB::table('belegart')->where('schluessel', 'eigenbeleg')->value('bezeichnung'));
    }

    #[Test]
    public function kasse_pflegt_belegarten_und_sieht_die_dokumentklassen_nicht(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Belegartenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), ['bezeichnung' => 'Spendenquittung', 'dokumentklasse' => 'quittung'])
            ->assertHasNoFormErrors()
            ->assertNotified('Gespeichert');
        $this->assertSame('quittung', DB::table('belegart')->where('schluessel', 'spendenquittung')->value('dokumentklasse'));

        Livewire::test(Belegartenliste::class)
            ->callAction(TestAction::make('aendern')->table('spendenquittung'), ['bezeichnung' => 'Spendenquittung', 'dokumentklasse' => 'quittung', 'aktiv' => false])
            ->assertNotified('Gespeichert');
        $this->assertFalse((bool) DB::table('belegart')->where('schluessel', 'spendenquittung')->value('aktiv'));

        // Kasse hat „Dokumente bearbeiten“, darf die Dokumentklassen also sehen, aber nicht ändern
        Livewire::test(Dokumentklassenliste::class)->assertActionDisabled(TestAction::make('anlegen')->table());
    }

    #[Test]
    public function ohne_recht_kein_zugang(): void
    {
        $this->anmelden(Rolle::Datenschutz);
        $this->assertFalse(Belegartenliste::canAccess());
    }
}
