<?php

declare(strict_types=1);

namespace Tests\Feature\Antraege;

use App\Antraege\Antraege;
use App\Antraege\Antragsarten;
use App\Antraege\Antragsstatus;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\Vorstand\Antragsakte;
use App\Filament\Seiten\Vorstand\Antragsliste;
use App\Partner\Partnerverwaltung;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Reiter „Anträge“ und Antragsakte (Fachkonzept 13.4 bis 13.6) */
final class AntragOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $vorstand;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
    }

    private function anmelden(Rolle $rolle): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, $rolle, '2020-01-01');
        $this->actingAs($user);
    }

    private function antrag(): int
    {
        $schule = app(Partnerverwaltung::class)->organisationAnlegen('2026-01-01', ['name' => 'Grundschule Oberfläche']);

        return app(Antraege::class)->erfassen($schule, app(Antragsarten::class)->id('projektfoerderung'), '2026-03-02', 'koerperschaft',
            'Werkbank', 'Eine Werkbank für den Werkraum.', '600.00');
    }

    #[Test]
    public function antrag_mit_neuem_antragsteller_erfassen(): void
    {
        $this->anmelden(Rolle::Vorstand);

        Livewire::test(Antragsliste::class)
            ->callAction(TestAction::make('erfassen')->table(), data: [
                'antragsteller_art' => 'organisation', 'organisation' => 'Kita Sonnenschein', 'email' => 'kita@example.org',
                'antragsart_id' => app(Antragsarten::class)->id('sachfoerderung'), 'eingang_am' => '2026-03-05',
                'empfaengerart' => 'koerperschaft', 'titel' => 'Bobbycars', 'beschreibung' => 'Zwei Bobbycars für den Garten.',
                'betrag' => '90', 'zeitraum_ab' => '2026-04-01', 'zeitraum_bis' => '2026-04-30',
            ])
            ->assertHasNoActionErrors()
            ->assertRedirect();

        $antrag = DB::table('antrag')->first();
        $this->assertNotNull($antrag);
        $this->assertSame('Kita Sonnenschein', DB::table('organisationsname')->where('partner_id', $antrag->antragsteller_id)->value('name'));
        $this->assertFalse(DB::table('mitgliedschaft')->where('partner_id', $antrag->antragsteller_id)->exists(), 'kein Mitglied nötig');

        Livewire::test(Antragsliste::class)->assertSee('Bobbycars')->assertSee('Kita Sonnenschein')
            ->assertSeeHtml('href="'.e(PartnerAnsicht::getUrl(['partner' => (int) $antrag->antragsteller_id])).'"');
    }

    #[Test]
    public function in_der_akte_rueckfrage_beantworten_und_entscheiden(): void
    {
        $this->anmelden(Rolle::Vorstand);
        $id = $this->antrag();

        $akte = Livewire::test(Antragsakte::class, ['antrag' => $id])
            ->callAction('status', data: ['status' => 'in_vorpruefung'])
            ->callAction('status', data: ['status' => 'in_beratung'])
            ->callAction('notiz', data: ['text' => 'Werkraum wird 2027 renoviert.'])
            ->callAction('rueckfrage', data: ['frage' => 'Gibt es ein zweites Angebot?', 'gestellt_am' => '2026-03-10'])
            ->assertHasNoActionErrors();
        $this->assertSame(Antragsstatus::RueckfrageOffen, app(Antraege::class)->status($id));

        $rueckfrage = (int) DB::table('rueckfrage')->where('antrag_id', $id)->value('id');
        $akte->callAction(TestAction::make('antwort')->arguments(['rueckfrage' => $rueckfrage]),
            data: ['antwort' => 'Ja, liegt bei.', 'eingegangen_am' => '2026-03-12'])
            ->assertHasNoActionErrors()
            ->callAction('entscheiden', data: [
                'ergebnis' => 'bewilligt', 'gremium_id' => $this->vorstand, 'gefasst_am' => '2026-03-20', 'verfahren' => 'umlauf',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Werkraum wird 2027 renoviert.')
            ->assertSee('V-2026-001');

        $this->assertSame(Antragsstatus::Bewilligt, app(Antraege::class)->status($id));
        $this->assertSame('600.00', DB::table('beschluss')->value('betrag'));
    }

    #[Test]
    public function ablehnung_ohne_begruendung_wird_als_meldung_abgelehnt(): void
    {
        $this->anmelden(Rolle::Vorsitz);
        $id = $this->antrag();
        app(Antraege::class)->statusWechseln($id, Antragsstatus::InVorpruefung);

        Livewire::test(Antragsakte::class, ['antrag' => $id])
            ->callAction('status', data: ['status' => 'formal_abgelehnt'])
            ->assertHasActionErrors(['kommentar' => 'required']);
        $this->assertSame(Antragsstatus::InVorpruefung, app(Antraege::class)->status($id));
    }

    #[Test]
    public function kasse_sieht_antraege_aber_bearbeitet_sie_nicht(): void
    {
        $this->anmelden(Rolle::Kasse);
        $id = $this->antrag();
        app(Antraege::class)->statusWechseln($id, Antragsstatus::InVorpruefung);

        Livewire::test(Antragsliste::class)->assertActionDisabled(TestAction::make('erfassen')->table());
        Livewire::test(Antragsakte::class, ['antrag' => $id])
            ->assertActionDisabled('status')
            ->assertActionDisabled('rueckfrage');
    }

    #[Test]
    public function mitgliederverwaltung_sieht_keine_antraege(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        $this->get(Antragsliste::getUrl())->assertForbidden();
    }

    #[Test]
    public function ueberfaellige_rueckfrage_steht_auf_der_startseite(): void
    {
        $this->anmelden(Rolle::Vorstand);
        $id = $this->antrag();
        app(Antraege::class)->statusWechseln($id, Antragsstatus::InVorpruefung);
        app(Antraege::class)->rueckfrageStellen($id, 'Wo steht die Werkbank?', '2026-03-10', '2026-03-17');
        $anzahl = fn (string $titel): ?int => collect(Arbeitslisten::fuer((int) auth()->id()))->firstWhere('titel', $titel)['anzahl'] ?? null;

        $this->travelTo('2026-03-17');
        $this->assertSame(1, $anzahl('Anträge offen'));
        $this->assertSame(0, $anzahl('Rückfragen überfällig'), 'am letzten Tag der Frist noch nicht');

        $this->travelTo('2026-03-18');
        $this->assertSame(1, $anzahl('Rückfragen überfällig'));
        Livewire::test(Antragsliste::class)->filterTable('ansicht', 'ueberfaellig')->assertSee('Werkbank');
    }
}
