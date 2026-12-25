<?php

declare(strict_types=1);

namespace Tests\Feature\Partner;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\Mitglieder\Partnerliste;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Partner;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerauskunft;
use App\Partner\Partnerverwaltung;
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

/** Bereich Mitglieder › Partner: Liste, Anlegen, Ansicht mit Verlauf, Rechte */
final class PartnerOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function schriftfuehrung_legt_eine_person_an_und_landet_in_der_ansicht(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);

        Livewire::test(Partnerliste::class)
            ->callAction(TestAction::make('personAnlegen')->table(), [
                'ab' => '2026-03-01', 'anrede' => 'Herr', 'vorname' => 'Jonas', 'nachname' => 'Testbrenner',
                'anschrift' => ['strasse' => 'Q 7', 'hausnummer' => '24', 'plz' => '68161', 'ort' => 'Mannheim', 'land' => 'DE'],
                'email' => 'jonas@example.org',
            ])
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $p = Partner::zumStichtag('2026-03-01')->get()->firstWhere('anzeigename', 'Jonas Testbrenner');
        $this->assertNotNull($p);
        $this->assertSame('68161 Mannheim', $p->ort);
    }

    #[Test]
    public function mitglied_ab_sofort_nimmt_die_mitgliedschaft_gleich_mit_auf(): void
    {
        // Feste Uhr: Die Termine unten liegen 2030 und brauchen sonst irgendwann eine Begründung (über 30 Tage zurück, 3.8)
        $this->travelTo('2027-01-15 10:00');
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $arten = app(Mitgliedsarten::class);
        $art = $arten->anlegen('2020-01-01', 'Sofortmitglied-Art', true, true);
        $heute = now()->toDateString();

        // Organisationen nehmen hier gleich die Mitgliedschaft mit auf; Personen über „Neues Mitglied“ (Aufnahmedialog)
        Livewire::test(Partnerliste::class)
            ->callAction(TestAction::make('organisationAnlegen')->table(),
                ['ab' => $heute, 'name' => 'Sofortmitglied GmbH', 'mitglied' => true, 'mitgliedsart' => $art])
            ->assertHasNoFormErrors()
            ->assertNotified('Angelegt und als Mitglied aufgenommen');
        $p = Partner::zumStichtag($heute)->get()->firstWhere('anzeigename', 'Sofortmitglied GmbH');
        $this->assertNotNull($p);
        $m = DB::selectOne('select m.id, s.status, lower(s.gueltig)::text as ab from mitgliedschaft m
            join mitgliedschaft_status s on s.mitgliedschaft_id = m.id where m.partner_id = ?', [$p->id]);
        $this->assertSame(['aktiv', $heute], [$m->status, $m->ab]);
        Livewire::test(Partnerliste::class)->mountAction(TestAction::make('personAnlegen')->table())
            ->assertFormFieldDoesNotExist('mitglied', 'mountedActionSchema0');

        // Ohne Haken nur der Partner
        Livewire::test(Partnerliste::class)
            ->callAction(TestAction::make('personAnlegen')->table(), ['ab' => $heute, 'vorname' => 'Tom', 'nachname' => 'Nurpartner'])
            ->assertHasNoFormErrors()->assertNotified('Angelegt');
        $tom = Partner::zumStichtag($heute)->get()->firstWhere('anzeigename', 'Tom Nurpartner');
        $this->assertNotNull($tom);
        $this->assertFalse(DB::table('mitgliedschaft')->where('partner_id', $tom->id)->exists());

        // Scheitert die Aufnahme, gibt es auch den Partner nicht (ein Vorgang)
        $alt = $arten->anlegen('2020-01-01', 'Auslaufende Art', true, true);
        $arten->beenden($alt, '2030-01-01');
        Livewire::test(Partnerliste::class)
            ->callAction(TestAction::make('organisationAnlegen')->table(),
                ['ab' => '2031-01-01', 'name' => 'Zuspaet AG', 'mitglied' => true, 'mitgliedsart' => $alt])
            ->assertNotNotified('Angelegt und als Mitglied aufgenommen');
        $this->assertNull(Partner::zumStichtag('2031-01-01')->get()->firstWhere('anzeigename', 'Zuspaet AG'));
    }

    #[Test]
    public function anschrift_nur_mit_land_heisst_keine_anschrift(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);

        Livewire::test(Partnerliste::class)
            ->callAction(TestAction::make('organisationAnlegen')->table(), ['ab' => '2026-03-01', 'name' => 'Testfirma ohne Anschrift', 'anschrift' => ['land' => 'DE']])
            ->assertHasNoFormErrors();

        $p = Partner::zumStichtag('2026-03-01')->get()->firstWhere('anzeigename', 'Testfirma ohne Anschrift');
        $this->assertNotNull($p);
        $this->assertSame([], app(Partnerauskunft::class)->anker(Merkmalsgruppe::Anschrift, $p->id));
    }

    #[Test]
    public function die_liste_zeigt_den_stand_am_stichtag(): void
    {
        $this->anmelden(Rolle::Vorstand);
        $id = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Eva', 'nachname' => 'Lang']);
        app(Partnerverwaltung::class)->fortschreiben(Merkmalsgruppe::Personenname, $id, '2026-06-01', ['nachname' => 'Kurz'], kommentar: 'Rückwirkend nachgetragen (Test)');

        $liste = Livewire::test(Partnerliste::class, ['stichtag' => '2026-05-31']);
        $liste->assertCanSeeTableRecords(Partner::zumStichtag('2026-05-31')->whereKey($id)->get())
            ->assertSee('Eva Lang')->assertDontSee('Eva Kurz');

        // Suche in der Liste, auch nach dem früheren Namen
        $andere = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Udo', 'nachname' => 'Sucheandere']);
        Livewire::test(Partnerliste::class, ['stichtag' => '2026-07-01'])->searchTable('Lang')
            ->assertSee('Eva Kurz')->assertDontSee('Udo Sucheandere');

        // Vorstand darf sehen, aber nicht anlegen (Rechtematrix 4.3)
        $liste->assertActionDisabled(TestAction::make('personAnlegen')->table());
    }

    #[Test]
    public function ansicht_zeigt_den_verlauf_und_aendert_ab_datum(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $id = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Eva', 'nachname' => 'Lang'],
            anschrift: ['plz' => '68159', 'ort' => 'Mannheim']);
        $anschrift = app(Partnerauskunft::class)->anker(Merkmalsgruppe::Anschrift, $id)[0]['id'];

        Livewire::test(PartnerAnsicht::class, ['partner' => $id, 'stichtag' => '2026-08-01'])
            ->assertSee('Eva Lang')->assertSee('68159 Mannheim')
            ->callAction('aendern', ['ab' => '2026-07-01', 'plz' => '69117', 'ort' => 'Heidelberg', 'kommentar' => 'Rückwirkend nachgetragen (Test)'],
                arguments: ['gruppe' => Merkmalsgruppe::Anschrift->value, 'schluessel' => $anschrift])
            ->assertHasNoFormErrors()
            ->assertSee('01.01.2026 bis 30.06.2026')
            ->assertSee('69117 Heidelberg')
            // Stammdaten als eine Tabelle, der frühere Wert hinter „Verlauf (1)“ (22.11.2026)
            ->assertSee('Verlauf (1)');

        $verlauf = app(Partnerauskunft::class)->verlauf(Merkmalsgruppe::Anschrift, $anschrift);
        $this->assertSame(['2026-01-01', '2026-07-01'], array_column($verlauf, 'ab'));
    }

    /** Notizen zur Person (5.4.10, 6.4): anfügen und lesen, aber nie ändern, auch nicht an der Oberfläche vorbei */
    #[Test]
    public function notizen_hinzufuegen_und_unveraenderlich(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $id = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Eva', 'nachname' => 'Lang']);

        Livewire::test(PartnerAnsicht::class, ['partner' => $id])
            ->assertDontSee('Notizen</td>', false)
            ->callAction('notizAnlegen', ['datum' => '2026-03-04', 'text' => "Ruft lieber abends an.\nBitte nur per Brief."])
            ->assertHasNoFormErrors()
            ->assertSee('04.03.2026')
            ->assertSee('Ruft lieber abends an.')
            ->assertSee('Notizen</td>', false);

        $notiz = DB::table('notiz')->where('partner_id', $id)->sole();
        $this->assertSame(['intern', "Ruft lieber abends an.\nBitte nur per Brief."], [$notiz->sichtbarkeit, $notiz->text]);
        $this->assertSame(1, DB::table('aenderungsprotokoll')->where('tabelle', 'notiz')->where('datensatz', (string) $notiz->id)->count());

        // Die Anwendung darf eine Notiz nicht ändern (nur anfügen; löschen nur für die Anonymisierung)
        $this->expectException(QueryException::class);
        DB::table('notiz')->where('id', $notiz->id)->update(['text' => 'geschönt']);
    }

    #[Test]
    public function den_namen_kann_man_nicht_beenden_und_es_gibt_keinen_knopf_dafuer(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $id = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Eva', 'nachname' => 'Lang']);

        Livewire::test(PartnerAnsicht::class, ['partner' => $id])
            ->assertActionHidden('beenden', ['gruppe' => Merkmalsgruppe::Personenname->value, 'schluessel' => $id]);
    }

    #[Test]
    public function ohne_recht_auf_mitglieder_kein_zugang(): void
    {
        $this->anmelden(Rolle::Administrator);   // Administrator hat keine Fachdaten (4.1)

        $this->get(Partnerliste::getUrl())->assertForbidden();
    }
}
