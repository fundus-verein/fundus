<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Mitgliedschaft;
use App\Partner\Listenbearbeitung;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Bearbeiten direkt in der Mitgliederliste: Zelle anklicken, „ab Datum“ oder „korrigieren“ (17.11.2026) */
final class ListenbearbeitungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $partner;

    private int $mitgliedschaft;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->partner = app(Partnerverwaltung::class)->personAnlegen(
            '2020-01-01',
            ['vorname' => 'Ole', 'nachname' => 'Listentest'],
            anschrift: ['strasse' => 'Q 7', 'hausnummer' => '12', 'plz' => '68161', 'ort' => 'Mannheim'],
            email: 'ole@beispiel.invalid',
        );
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Listentest-Art', true, true);
        $this->mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($this->partner, '2020-01-01', $art);
    }

    private function zeile(): Mitgliedschaft
    {
        $m = Mitgliedschaft::zumStichtag(now()->toDateString())->where('id', $this->mitgliedschaft)->first();
        $this->assertInstanceOf(Mitgliedschaft::class, $m);

        return $m;
    }

    /** @return array<int, \stdClass> */
    private function emailZustaende(): array
    {
        return DB::select(
            'select z.adresse, lower(z.gueltig)::text as ab, upper(z.gueltig)::text as bis from email_adresse e
               join email_adresse_zustand z on z.email_adresse_id = e.id where e.partner_id = ? order by lower(z.gueltig)',
            [$this->partner],
        );
    }

    #[Test]
    public function tippfehler_korrigieren_laesst_den_zeitraum_stehen(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        Livewire::test(Mitgliederliste::class)
            ->callAction(TestAction::make('zelle_email')->table($this->zeile()), [
                'art' => Listenbearbeitung::KORRIGIEREN,
                'adresse' => 'ole.listentest@beispiel.invalid',
                'kommentar' => 'Tippfehler laut Aufnahmeantrag',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');

        $zustaende = $this->emailZustaende();
        $this->assertCount(1, $zustaende, 'Korrektur: keine neue Zeitscheibe');
        $this->assertSame(['ole.listentest@beispiel.invalid', '2020-01-01'], [$zustaende[0]->adresse, $zustaende[0]->ab]);
    }

    #[Test]
    public function umzug_ab_datum_schreibt_die_zeitreihe_fort(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        Livewire::test(Mitgliederliste::class)
            ->mountAction(TestAction::make('zelle_ort')->table($this->zeile()))
            // Formular ist mit dem heutigen Wert gefüllt
            ->assertSchemaStateSet(['strasse' => 'Q 7', 'ort' => 'Mannheim', 'art' => Listenbearbeitung::AENDERN], 'mountedActionSchema0')
            ->fillForm(['strasse' => 'Augustaanlage', 'hausnummer' => '3', 'plz' => '68165', 'ab' => now()->toDateString()], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $reihe = DB::select(
            'select z.strasse, lower(z.gueltig)::text as ab from anschrift a join anschrift_zustand z on z.anschrift_id = a.id
              where a.partner_id = ? order by lower(z.gueltig)',
            [$this->partner],
        );
        $this->assertSame(['Q 7', 'Augustaanlage'], array_column($reihe, 'strasse'), 'Alter Wert bleibt bis zum Vortag');
        $this->assertSame(now()->toDateString(), $reihe[1]->ab);
    }

    #[Test]
    public function korrektur_braucht_eine_begruendung(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        Livewire::test(Mitgliederliste::class)
            ->callAction(TestAction::make('zelle_anzeigename')->table($this->zeile()), [
                'art' => Listenbearbeitung::KORRIGIEREN,
                'nachname' => 'Listentesst',
                'kommentar' => '',
            ])
            ->assertHasActionErrors(['kommentar' => 'required']);
    }

    #[Test]
    public function ohne_eintrag_wird_einer_angelegt(): void
    {
        // Telefon gibt es noch nicht: „ändern ab heute“ legt die erste Nummer an
        app(Listenbearbeitung::class)->speichern(
            Merkmalsgruppe::Telefon, $this->partner, now()->toDateString(), Listenbearbeitung::AENDERN, now()->toDateString(), ['nummer' => '0621 123456'],
        );

        $this->assertSame('0621 123456', $this->zeile()->telefon);
        $this->assertNull(app(Listenbearbeitung::class)->eintragAm(Merkmalsgruppe::Telefon, $this->partner, '2020-01-01'), 'Gilt erst ab heute');
    }

    #[Test]
    public function ohne_recht_bleibt_die_zelle_ein_link(): void
    {
        $this->anmelden(Rolle::Vorstand);

        Livewire::test(Mitgliederliste::class)
            ->assertCanSeeTableRecords([$this->zeile()])
            ->assertActionDoesNotExist(TestAction::make('zelle_email')->table($this->zeile()));
    }
}
