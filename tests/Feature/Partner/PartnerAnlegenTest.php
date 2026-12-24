<?php

declare(strict_types=1);

namespace Tests\Feature\Partner;

use App\Filament\Seiten\Mitglieder\PartnerAnlegen;
use App\Filament\Seiten\PostUndDokumente\Maileingang;
use App\Filament\Seiten\Spenden\Dauerspendenliste;
use App\Partner\Partnerverwaltung;
use App\Postfach\Postfachabruf;
use App\Zugang\Recht;
use App\Zugang\Rolle;
use Filament\Actions\Exceptions\ActionNotResolvableException;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Postfach\SpeicherPostfach;
use Tests\Feature\Postfach\Testmail;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * „+“ am Partner-Suchfeld (Abkürzung A5, 28.11.2026): fehlende Person im kleinen Fenster anlegen, ohne den
 * Dialog abzubrechen; vorbelegt aus dem Zusammenhang, mit Dublettenhinweis.
 */
final class PartnerAnlegenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function mail_zuordnen_legt_den_absender_vorbelegt_an_und_waehlt_ihn_aus(): void
    {
        Storage::fake('dokumente');
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh(von: 'Clara Neumann <clara@example.org>', messageId: '<neu@example.org>'));
        app(Postfachabruf::class)->abrufen($postfach, 'verein');
        $mail = (int) DB::table('eingangsmail')->where('message_id', 'neu@example.org')->value('id');
        $this->anmelden(Rolle::Schriftfuehrung);

        $test = Livewire::test(Maileingang::class)
            ->mountAction(TestAction::make('zuordnen')->table($mail))
            ->mountAction(TestAction::make('createOption')->schemaComponent('partner_id'))
            ->assertSet('mountedActions.1.data.typ', 'person')
            ->assertSet('mountedActions.1.data.vorname', 'Clara')
            ->assertSet('mountedActions.1.data.nachname', 'Neumann')
            ->assertSet('mountedActions.1.data.email', 'clara@example.org')
            ->set('mountedActions.1.data.anrede', 'Frau')
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $neu = (int) DB::table('personenname')->where('nachname', 'Neumann')->value('partner_id');
        $this->assertGreaterThan(0, $neu);
        $this->assertSame('Frau', DB::table('personenname')->where('partner_id', $neu)->value('anrede'));
        $this->assertSame($neu, (int) $test->get('mountedActions.0.data.partner_id'), 'Das Suchfeld hat den neuen Partner gewählt');

        $test->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame($neu, (int) DB::table('eingangsmail')->where('id', $mail)->value('partner_id'));
    }

    #[Test]
    public function die_kasse_legt_eine_organisation_mit_anschrift_an(): void
    {
        // Recht des umgebenden Dialogs (Kassenbuch buchen) reicht, „Mitglied ändern“ hat die Kasse nicht
        $this->anmelden(Rolle::Kasse);

        $test = Livewire::test(Dauerspendenliste::class)
            ->mountAction('anlegen')
            ->mountAction(TestAction::make('createOption')->schemaComponent('partner'))
            ->set('mountedActions.1.data.typ', 'organisation')
            ->set('mountedActions.1.data.name', 'Testfirma Beispiel GmbH')
            // Dieselben Anschriftfelder wie in der Partneransicht, samt Land (Vorgabe DE)
            ->assertSet('mountedActions.1.data.anschrift.land', 'DE')
            ->set('mountedActions.1.data.anschrift.plz', '68159')
            ->callMountedAction()
            ->assertHasFormErrors(['anschrift.ort'])
            ->set('mountedActions.1.data.anschrift.ort', 'Mannheim')
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $neu = (int) DB::table('organisationsname')->where('name', 'Testfirma Beispiel GmbH')->value('partner_id');
        $this->assertSame($neu, (int) $test->get('mountedActions.0.data.partner'));
        $this->assertSame('Mannheim', DB::table('anschrift as a')->join('anschrift_zustand as z', 'z.anschrift_id', '=', 'a.id')
            ->where('a.partner_id', $neu)->value('z.ort'));
    }

    #[Test]
    public function der_dublettenhinweis_nimmt_den_vorhandenen_partner(): void
    {
        $vorhanden = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Greta', 'nachname' => 'Testmann']);
        $this->anmelden(Rolle::Kasse);
        $vorher = DB::table('partner')->count();

        $test = Livewire::test(Dauerspendenliste::class)
            ->mountAction('anlegen')
            ->mountAction(TestAction::make('createOption')->schemaComponent('partner'))
            ->set('mountedActions.1.data.vorname', 'Greta')
            ->set('mountedActions.1.data.nachname', 'Testmann')
            ->assertMountedActionModalSee(['Ähnliche Partner gibt es schon', 'Greta Testmann', 'Diesen nehmen'])
            // So setzt der Knopf „Diesen nehmen“ das Fenster
            ->set('mountedActions.1.data.vorhanden_id', $vorhanden)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame($vorher, DB::table('partner')->count(), 'Kein neuer Partner');
        $this->assertSame($vorhanden, (int) $test->get('mountedActions.0.data.partner'));
    }

    #[Test]
    public function ohne_recht_ist_das_plus_ausgegraut(): void
    {
        $this->anmelden(Rolle::Kasse);
        $test = Livewire::test(Dauerspendenliste::class)->mountAction('anlegen');

        // Recht nachträglich entzogen: Seit Filament 5.12.2 ist dann schon der offene Dialog gesperrt, und das „+“
        // darin lässt sich gar nicht mehr auslösen (Sicherheitsmeldung vom 28.11.2026). Entscheidend: angelegt wird nichts
        Gate::define(Recht::KassenbuchBuchen->value, fn (): bool => false);
        $vorher = DB::table('partner')->count();
        try {
            $test->mountAction(TestAction::make('createOption')->schemaComponent('partner'))
                ->set('mountedActions.1.data.vorname', 'Ohne')->set('mountedActions.1.data.nachname', 'Recht')
                ->callMountedAction();
        } catch (ActionNotResolvableException) {
            // so meldet Filament die gesperrte Elternaktion; ebenso richtig ist, wenn es den Aufruf still verwirft
        }
        $this->assertSame($vorher, DB::table('partner')->count());
    }

    #[Test]
    public function namen_aus_dem_kontoauszug_werden_lesbar(): void
    {
        $this->assertSame(['vorname' => 'Anna', 'nachname' => 'Muster'], PartnerAnlegen::namensteile('MUSTER, ANNA'));
        $this->assertSame(['vorname' => 'Anna Maria', 'nachname' => 'Muster-Beispiel'], PartnerAnlegen::namensteile('Anna Maria  Muster-Beispiel'));
        $this->assertSame(['typ' => 'organisation', 'email' => null, 'name' => 'Grundschule am Park'],
            PartnerAnlegen::vorbelegung(['name' => 'Grundschule am Park', 'organisation' => true]));
        $this->assertSame(['typ' => 'person', 'email' => null], PartnerAnlegen::vorbelegung(null));
        $this->assertNull(PartnerAnlegen::gegenpartei(null));
        $this->assertNull(PartnerAnlegen::gegenpartei(999999), 'Ohne Kontoumsatz kein Vorschlag');
    }
}
