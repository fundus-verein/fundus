<?php

declare(strict_types=1);

namespace Tests\Feature\Veranstaltungen;

use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Vereinsleben\Anmeldeliste;
use App\Filament\Seiten\Vereinsleben\Helferplan;
use App\Filament\Seiten\Vereinsleben\Veranstaltungsdruck;
use App\Filament\Seiten\Vereinsleben\Veranstaltungsliste;
use App\Gruppen\Gruppen;
use App\Models\Dienst;
use App\Models\Veranstaltung;
use App\Models\VeranstaltungAnmeldung;
use App\Partner\Partnerverwaltung;
use App\Veranstaltungen\Anmeldungen;
use App\Veranstaltungen\Dienste;
use App\Veranstaltungen\Veranstaltungen;
use App\Veranstaltungen\Veranstaltungsart;
use App\Veranstaltungen\Zielgruppe;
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
 * Vereinsleben › Veranstaltungen, Anmeldungen, Helferplan und Drucklisten; Arbeitslisten der
 * Startseite. Alle Daten sind erfunden.
 */
final class VeranstaltungenOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    private function person(string $vorname): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => $vorname, 'nachname' => 'Beispiel']);
    }

    private function fest(int $grenze): int
    {
        return app(Veranstaltungen::class)->anlegen([
            'bezeichnung' => 'Einschulungscafé',
            'art' => Veranstaltungsart::Fest,
            'beginn' => now()->addDays(20)->setTime(9, 0)->toDateTimeString(),
            'ende' => now()->addDays(20)->setTime(12, 0)->toDateTimeString(),
            'zielgruppe' => Zielgruppe::Oeffentlich,
            'anmeldung_erforderlich' => true,
            'teilnehmergrenze' => $grenze,
        ]);
    }

    #[Test]
    public function schriftfuehrung_legt_an_und_meldet_an_bis_zur_warteliste(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $tag = now()->addDays(30)->toDateString();

        Livewire::test(Veranstaltungsliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'bezeichnung' => 'Schulfest', 'art' => 'fest', 'beginn' => $tag.' 14:00', 'ende' => $tag.' 18:00',
                'ort' => 'Schulhof', 'zielgruppe' => 'oeffentlich', 'anmeldung_erforderlich' => true, 'teilnehmergrenze' => 2,
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Angelegt');
        $id = (int) DB::table('veranstaltung')->where('bezeichnung', 'Schulfest')->value('id');

        $anna = $this->person('Anna');
        $ben = $this->person('Ben');
        Livewire::test(Anmeldeliste::class, ['veranstaltung' => $id])
            ->assertSee('Schulfest')
            ->callAction(TestAction::make('anmelden')->table(), ['partner_id' => $anna, 'personen' => 2])
            ->assertNotified('Angemeldet')
            ->callAction(TestAction::make('anmelden')->table(), ['partner_id' => $ben, 'personen' => 1])
            ->assertNotified('Auf der Warteliste');

        $v = Veranstaltung::zumStichtag(now()->toDateString())->find($id);
        $this->assertSame([2, 1], [$v?->belegt, $v?->warteliste]);

        // Anna meldet sich ab, Ben rückt nach; die Startseite zeigt den freien Platz vorher an
        $annaAnmeldung = VeranstaltungAnmeldung::zurVeranstaltung($id)->where('partner_id', $anna)->firstOrFail();
        Livewire::test(Anmeldeliste::class, ['veranstaltung' => $id])
            ->callAction(TestAction::make('abmelden')->table($annaAnmeldung), ['bemerkung' => 'krank'])
            ->assertNotified('Abgemeldet');
        $listen = array_column(Arbeitslisten::fuer((int) auth()->id()), 'anzahl', 'titel');
        $this->assertSame(1, $listen['Warteliste: Platz frei']);

        $benAnmeldung = VeranstaltungAnmeldung::zurVeranstaltung($id)->where('partner_id', $ben)->firstOrFail();
        Livewire::test(Anmeldeliste::class, ['veranstaltung' => $id])
            ->callAction(TestAction::make('nachruecken')->table($benAnmeldung))
            ->assertNotified('Nachgerückt');
        $this->assertSame('angemeldet', VeranstaltungAnmeldung::zurVeranstaltung($id)->where('partner_id', $ben)->value('status'));

        $this->get(Veranstaltungsdruck::getUrl(['veranstaltung' => $id, 'liste' => 'teilnehmer']))
            ->assertOk()->assertSee('Teilnehmerliste')->assertSee('Ben Beispiel')->assertDontSee('Anna Beispiel');
    }

    #[Test]
    public function helferplan_mit_diensten_und_unbesetzt_auf_der_startseite(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $id = $this->fest(50);
        $beginn = now()->addDays(20)->setTime(9, 0)->toDateTimeString();
        $ende = now()->addDays(20)->setTime(11, 0)->toDateTimeString();

        Livewire::test(Helferplan::class, ['veranstaltung' => $id])
            ->callAction(TestAction::make('anlegen')->table(), ['bezeichnung' => 'Kuchenstand', 'beginn' => $beginn, 'ende' => $ende, 'benoetigt' => 2])
            ->assertHasNoFormErrors()
            ->assertNotified('Angelegt');
        $dienst = Dienst::zurVeranstaltung($id, now()->toDateString())->firstOrFail();

        $listen = array_column(Arbeitslisten::fuer((int) auth()->id()), 'anzahl', 'titel');
        $this->assertSame(1, $listen['Helferdienste unbesetzt']);

        $cleo = $this->person('Cleo');
        Livewire::test(Helferplan::class, ['veranstaltung' => $id])
            ->callAction(TestAction::make('eintragen')->table($dienst), ['partner_id' => $cleo])
            ->assertNotified('Eingetragen');
        $this->assertSame('Cleo Beispiel', Dienst::zurVeranstaltung($id, now()->toDateString())->value('helfer'));

        $this->get(Veranstaltungsdruck::getUrl(['veranstaltung' => $id, 'liste' => 'helfer']))
            ->assertOk()->assertSee('Helferliste')->assertSee('Kuchenstand')->assertSee('1 / 2');
    }

    #[Test]
    public function absage_mit_grund_und_rechte(): void
    {
        $this->anmelden(Rolle::Kasse);
        $this->get(Veranstaltungsliste::getUrl())->assertForbidden();

        $this->anmelden(Rolle::Vorstand);
        $id = $this->fest(10);
        app(Anmeldungen::class)->anmelden($id, $this->person('Dora'));
        app(Dienste::class)->anlegen($id, 'Aufbau', now()->addDays(20)->setTime(8, 0)->toDateTimeString(), now()->addDays(20)->setTime(9, 0)->toDateTimeString(), 2);

        Livewire::test(Veranstaltungsliste::class)
            ->callAction(TestAction::make('absagen')->table(Veranstaltung::zumStichtag(now()->toDateString())->find($id)), ['grund' => 'Unwetterwarnung'])
            ->assertNotified('Abgesagt');
        $this->assertTrue(Veranstaltung::zumStichtag(now()->toDateString())->find($id)?->abgesagt);

        // Abgesagt: nichts mehr offen auf der Startseite
        $listen = array_column(Arbeitslisten::fuer((int) auth()->id()), 'anzahl', 'titel');
        $this->assertSame(0, $listen['Helferdienste unbesetzt']);
    }

    #[Test]
    public function zielgruppe_gruppe_nennt_die_gruppe_und_ihre_groesse(): void
    {
        $this->anmelden(Rolle::Vorsitz);
        $gruppen = app(Gruppen::class);
        $helfer = $gruppen->anlegen('Helferpool', '2020-01-01');
        $gruppen->aufnehmen($helfer, [$this->person('Anna'), $this->person('Ben')], '2020-01-01');
        $tag = now()->addDays(30)->toDateString();

        Livewire::test(Veranstaltungsliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'bezeichnung' => 'Arbeitseinsatz Schulgarten', 'art' => 'arbeitseinsatz', 'beginn' => $tag.' 09:00', 'ende' => $tag.' 12:00',
                'zielgruppe' => 'gruppe', 'gruppe_id' => $helfer, 'anmeldung_erforderlich' => true,
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Angelegt')
            ->assertSee('Gruppe Helferpool');
        $id = (int) DB::table('veranstaltung')->where('bezeichnung', 'Arbeitseinsatz Schulgarten')->value('id');
        Livewire::test(Anmeldeliste::class, ['veranstaltung' => $id])->assertSee('für die Gruppe „Helferpool“ (2 Personen)');

        // Die Datenbank verlangt die Gruppe genau bei Zielgruppe „Gruppe“
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::update("update veranstaltung set zielgruppe = 'mitglieder' where id = ?", [$id]));
    }
}
