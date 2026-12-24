<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Geldkontenliste;
use App\Kassenbuch\Bankverbindungen;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Kontoart;
use App\Models\User;
use App\Vereinsparameter\Vereinsparameter;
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
 * Kassenbuch › Geldkonten: anlegen, Bankverbindung mit Vier-Augen-Prinzip (Fachkonzept 4.2),
 * Prüfziffer, eine IBAN nur an einem Konto.
 */
final class GeldkontenOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string IBAN = 'DE02120300000000202051';

    private int $giro;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        // Beginn in der Zukunft wie bei der Einrichtung vor dem ersten Geschäftsjahr: Das Konto
        // muss trotzdem in der Liste stehen und änderbar sein.
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, now()->addMonth()->toDateString(), 'Testgiro');
    }

    private function person(Rolle $rolle, string $name = 'Testperson', ?string $bezug = null): User
    {
        $user = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($user, $rolle, bezug: $bezug);

        return $user;
    }

    private function anmelden(Rolle $rolle, ?string $bezug = null): User
    {
        $user = $this->person($rolle, bezug: $bezug);
        $this->actingAs($user);

        return $user;
    }

    private function iban(int $konto): ?string
    {
        return DB::table('geldkonto_zustand')->where('geldkonto_id', $konto)->orderByDesc(DB::raw('lower(gueltig)'))->value('iban');
    }

    private function antrag(): \stdClass
    {
        return DB::table('geldkonto_aenderung')->where('geldkonto_id', $this->giro)->sole();
    }

    #[Test]
    public function iban_pruefziffer(): void
    {
        $this->assertTrue(Geldkonten::ibanGueltig('DE02 1203 0000 0000 2020 51'));
        $this->assertFalse(Geldkonten::ibanGueltig('DE02 1203 0000 0000 2020 52'));
        $this->assertFalse(Geldkonten::ibanGueltig('DE02'));

        // Fuzzing 30.11.2026, F12: geschützte Leerzeichen aus PDF/Webseite zählen wie Leerzeichen, die Länge je Land zählt mit
        $this->assertTrue(Geldkonten::ibanGueltig("DE02\u{00A0}1203\u{202F}0000 0000 2020 51"));
        $this->assertFalse(Geldkonten::ibanGueltig('DE45 1203 0000 0000 2020 5'), 'Prüfziffer passt, aber 21 statt 22 Zeichen');
        foreach (['AT611904300234573201', 'CH9300762011623852957', 'NL91ABNA0417164300', 'GB29NWBK60161331926819', 'FR1420041010050500013M02606'] as $iban) {
            $this->assertTrue(Geldkonten::ibanGueltig($iban), $iban);
        }
    }

    #[Test]
    public function kasse_beantragt_die_iban_und_der_vorsitz_setzt_um(): void
    {
        $kasse = $this->anmelden(Rolle::Kasse);

        Livewire::test(Geldkontenliste::class)
            ->assertCanSeeTableRecords([(string) $this->giro])
            ->callAction(TestAction::make('bankverbindung')->table((string) $this->giro), ['iban' => 'de02 1203 0000 0000 2020 51', 'bic' => 'byladem1001'])
            ->assertHasNoFormErrors()
            ->assertNotified('Beantragt');

        // Noch gilt nichts; die Antragstellerin kann nur zurückziehen
        $this->assertNull($this->iban($this->giro));
        $this->assertSame(self::IBAN, $this->antrag()->iban);
        Livewire::test(Geldkontenliste::class)
            ->assertActionHidden(TestAction::make('umsetzen')->table((string) $this->giro))
            ->assertActionVisible(TestAction::make('zurueckziehen')->table((string) $this->giro));

        $vorsitz = $this->person(Rolle::Vorsitz, 'Vorsitz');
        $this->actingAs($vorsitz);
        $this->assertSame(1, app(Bankverbindungen::class)->zuEntscheiden($vorsitz->id));
        Livewire::test(Geldkontenliste::class)
            ->callAction(TestAction::make('umsetzen')->table((string) $this->giro))
            ->assertNotified('Umgesetzt');

        $this->assertSame(self::IBAN, $this->iban($this->giro));
        $this->assertSame('BYLADEM1001', DB::table('geldkonto_zustand')->where('geldkonto_id', $this->giro)->value('bic'));
        $antrag = $this->antrag();
        $this->assertSame(['umgesetzt', $kasse->id, $vorsitz->id], [$antrag->status, $antrag->beantragt_von, $antrag->entschieden_von]);
    }

    #[Test]
    public function falsche_iban_und_bic_meldet_das_feld_selbst(): void
    {
        // Bankfelder (Analyse Dialoge 1.12.2026): Prüfung am Feld wie in allen IBAN-Dialogen, nicht erst im Dienst
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Geldkontenliste::class)
            ->callAction(TestAction::make('bankverbindung')->table((string) $this->giro), ['iban' => 'DE02 1203 0000 0000 2020 52', 'bic' => 'BYLA'])
            ->assertHasFormErrors(['iban', 'bic']);
        $this->assertFalse(DB::table('geldkonto_aenderung')->where('geldkonto_id', $this->giro)->exists());
    }

    #[Test]
    public function wer_beantragt_setzt_nicht_selbst_um(): void
    {
        $kasse = $this->person(Rolle::Kasse);
        $dienst = app(Bankverbindungen::class);
        $this->assertSame(Bankverbindungen::BEANTRAGT, $dienst->beantragen($kasse->id, $this->giro, now()->addMonth()->toDateString(), self::IBAN, null, null));
        $id = (int) $this->antrag()->id;

        try {
            $dienst->umsetzen($kasse->id, $id);
            $this->fail('Vier-Augen-Prinzip nicht beachtet');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('andere Person', $e->getMessage());
        }
        // Auch die Datenbank lässt es nicht zu (I63)
        $this->expectException(QueryException::class);
        DB::table('geldkonto_aenderung')->where('id', $id)->update(['status' => 'umgesetzt', 'entschieden_von' => $kasse->id, 'entschieden_am' => now()]);
    }

    #[Test]
    public function ablehnen_braucht_einen_grund_und_zurueckziehen_nur_die_eigene(): void
    {
        $kasse = $this->person(Rolle::Kasse);
        $vorsitz = $this->person(Rolle::Vorsitz, 'Vorsitz');
        $dienst = app(Bankverbindungen::class);
        $dienst->beantragen($kasse->id, $this->giro, now()->addMonth()->toDateString(), self::IBAN, null, null);
        $id = (int) $this->antrag()->id;

        try {
            $dienst->zurueckziehen($vorsitz->id, $id);
            $this->fail('fremden Antrag zurückgezogen');
        } catch (\DomainException) {
        }
        try {
            $dienst->ablehnen($vorsitz->id, $id, ' ');
            $this->fail('ohne Grund abgelehnt');
        } catch (\DomainException) {
        }

        $dienst->ablehnen($vorsitz->id, $id, 'IBAN gehört nicht dem Verein');
        $this->assertSame('abgelehnt', $this->antrag()->status);
        $this->assertNull($this->iban($this->giro));

        // Abgeschlossen bleibt abgeschlossen
        $this->expectException(QueryException::class);
        DB::table('geldkonto_aenderung')->where('id', $id)->update(['status' => 'beantragt']);
    }

    #[Test]
    public function ohne_freigabe_gilt_die_bankverbindung_sofort_und_bleibt_nachvollziehbar(): void
    {
        $heute = now()->toDateString();
        app(Vereinsparameter::class)->festlegen('freigabe.bankverbindung_verein', $heute, false, kommentar: 'Test', heute: $heute);
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Geldkontenliste::class)
            ->callAction(TestAction::make('bankverbindung')->table((string) $this->giro), ['iban' => self::IBAN])
            ->assertNotified('Gespeichert (ohne Zweitfreigabe)');

        $this->assertSame(self::IBAN, $this->iban($this->giro));
        $antrag = $this->antrag();
        $this->assertSame(['umgesetzt', true], [$antrag->status, (bool) $antrag->ohne_zweitfreigabe]);
    }

    #[Test]
    public function aendern_ab_laesst_die_bankverbindung_in_ruhe(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Geldkontenliste::class)
            ->callAction(TestAction::make('aendern')->table((string) $this->giro), ['bezeichnung' => 'Girokonto Hausbank'])
            ->assertHasNoFormErrors()
            ->assertNotified('Gespeichert');

        $this->assertSame('Girokonto Hausbank', DB::table('geldkonto_zustand')->where('geldkonto_id', $this->giro)->value('bezeichnung'));
        $this->assertFalse(DB::table('geldkonto_aenderung')->exists());
    }

    #[Test]
    public function falsche_pruefziffer_wird_im_formular_abgelehnt(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Geldkontenliste::class)
            ->callAction(TestAction::make('bankverbindung')->table((string) $this->giro), ['iban' => 'DE02120300000000202052'])
            ->assertHasFormErrors(['iban']);

        $this->assertFalse(DB::table('geldkonto_aenderung')->exists());
    }

    #[Test]
    public function kasse_legt_ein_konto_an_und_dieselbe_iban_geht_nicht_zweimal(): void
    {
        app(Geldkonten::class)->fortschreiben($this->giro, now()->addMonth()->toDateString(), ['iban' => self::IBAN]);
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Geldkontenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), ['ab' => now()->addMonth()->toDateString(), 'kontoart' => 'Tagesgeld', 'bezeichnung' => 'Testtagesgeld', 'iban' => self::IBAN])
            ->assertNotified('Nicht möglich');
        $this->assertFalse(DB::table('geldkonto_zustand')->where('bezeichnung', 'Testtagesgeld')->exists());

        Livewire::test(Geldkontenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), ['ab' => now()->addMonth()->toDateString(), 'kontoart' => 'Tagesgeld', 'bezeichnung' => 'Testtagesgeld',
                'kuendigungsfrist_tage' => '', 'iban' => 'DE89370400440532013000'])
            ->assertNotified('Geldkonto angelegt');
        $konto = (int) DB::table('geldkonto_zustand')->where('bezeichnung', 'Testtagesgeld')->value('geldkonto_id');
        $this->assertSame('Tagesgeld', DB::table('geldkonto')->where('id', $konto)->value('kontoart'));
        // Die IBAN des neuen Kontos wartet auf die zweite Person
        $this->assertNull($this->iban($konto));
        $this->assertSame('beantragt', DB::table('geldkonto_aenderung')->where('geldkonto_id', $konto)->value('status'));
    }

    #[Test]
    public function ohne_buchungsrecht_nur_ansehen(): void
    {
        $this->anmelden(Rolle::Kassenpruefung, '[2027-01-01,2028-01-01)');

        Livewire::test(Geldkontenliste::class)
            ->assertCanSeeTableRecords([(string) $this->giro])
            ->assertActionDisabled(TestAction::make('anlegen')->table())
            ->assertActionDisabled(TestAction::make('bankverbindung')->table((string) $this->giro));
    }
}
