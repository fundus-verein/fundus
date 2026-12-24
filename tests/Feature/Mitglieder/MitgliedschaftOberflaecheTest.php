<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Mitglieder\Mitgliedsartenliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederauskunft;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Status;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Bereich Mitglieder › Mitglieder, Mitgliedsarten und Mitgliedschaft in der Partneransicht */
final class MitgliedschaftOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $art;

    protected function setUp(): void
    {
        parent::setUp();

        // Uhr festhalten: Die Tests arbeiten mit festen Daten rund um den 1.1.2027. Ohne feste Uhr werden sie rot,
        // sobald diese mehr als 30 Tage zurückliegen (Begründungspflicht bei Rückwirkung, Fachkonzept 3.8).
        $this->travelTo('2026-12-15 10:00');
        Filament::setCurrentPanel('verwaltung');
        $this->art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Oberflächentest-Art', true, true);
    }

    private function person(string $nachname): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ole', 'nachname' => $nachname]);
    }

    #[Test]
    public function aufnehmen_und_kuendigen_in_der_partneransicht(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        app(Vereinsparameter::class)->festlegen('mitgliedschaft.kuendigungsfrist_monate', '2020-01-01', 3, grundlage: 'Satzung § 5', kommentar: 'Test', heute: '2020-01-01');
        app(Vereinsparameter::class)->festlegen('mitgliedschaft.kuendigungstermin', '2020-01-01', 'geschaeftsjahresende', grundlage: 'Satzung § 5', kommentar: 'Test', heute: '2020-01-01');
        $partner = $this->person('Aufnahmetest');

        $seite = Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->callAction('mitgliedschaftAufnehmen', ['ab' => '2026-02-01', 'mitgliedsart' => $this->art, 'nur_beantragt' => false])
            ->assertHasNoActionErrors()
            ->assertSee('Mitgliedsnummer')
            ->assertSee('Oberflächentest-Art');

        $id = app(Mitgliederauskunft::class)->mitgliedschaften($partner)[0]['id'];
        $seite->callAction(TestAction::make('schritt')->arguments(['mitgliedschaft' => $id, 'schritt' => 'kuendigen']),
            ['eingang_am' => '2026-09-12', 'beendet_ab' => '2026-12-31', 'bezug' => 'Brief vom 10.09.2026'])
            ->assertHasNoActionErrors()
            ->assertSee('Kündigung, eingegangen am 12.09.2026');

        $this->assertSame(Status::Beendet, app(Mitgliederauskunft::class)->statusAm($id, '2027-01-01'));
    }

    #[Test]
    public function nach_der_kuendigung_oeffnet_sich_die_bestaetigung_mit_dem_letzten_tag(): void
    {
        $this->travelTo('2026-09-12 10:00');
        $this->anmelden(Rolle::Mitgliederverwaltung, Rolle::Schriftfuehrung);
        // Anlass „kuendigung“ auf „vorschlagen“: der Haken öffnet den Dialog (Vorgabe ist „automatisch“)
        app(Vereinsparameter::class)->festlegen('kommunikation.anlass_kuendigung', '2020-01-01', 'vorschlagen', kommentar: 'Test', heute: '2020-01-01');
        foreach (['email', 'brief'] as $kanal) {
            app(Vorlagen::class)->anlegen('kuendigungsbestaetigung', $kanal, '2026-01-01', 'Kündigungsbestätigung', 'Bestätigung',
                "{{briefanrede}},\n\nIhre Mitgliedschaft endet mit Ablauf des {{mitglied_bis}}.");
        }
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Herr', 'vorname' => 'Ole', 'nachname' => 'Kuendigungstest'],
            anschrift: ['strasse' => 'Testweg 2', 'plz' => '68159', 'ort' => 'Mannheim']);
        $id = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2021-01-01', $this->art);

        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->mountAction(TestAction::make('schritt')->arguments(['mitgliedschaft' => $id, 'schritt' => 'kuendigen']))
            ->assertSchemaStateSet(['bestaetigung' => true])
            ->setActionData(['eingang_am' => '2026-09-12', 'beendet_ab' => '2026-12-31', 'bezug' => 'Brief'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            // ohne E-Mail-Adresse: der Brief, mit der Vorlage und dem gerade erfassten letzten Tag in der Legende
            ->assertActionMounted('briefSchreiben')
            ->assertSchemaStateSet(['betreff' => 'Bestätigung']);
    }

    #[Test]
    public function nach_der_kuendigung_liegt_die_bestaetigung_automatisch_im_ausgang(): void
    {
        // Vorgabe des Anlasses „kuendigung“ ist „automatisch“ (23.11.2026): kein Dialog, die Bestätigung aus der Vorlage im Ausgang
        $this->travelTo('2026-09-12 10:00');
        $this->anmelden(Rolle::Mitgliederverwaltung, Rolle::Schriftfuehrung);
        foreach (['email', 'brief'] as $kanal) {
            app(Vorlagen::class)->anlegen('kuendigungsbestaetigung', $kanal, '2026-01-01', 'Kündigungsbestätigung', 'Bestätigung',
                "{{briefanrede}},\n\nIhre Mitgliedschaft endet mit Ablauf des {{mitglied_bis}}.");
        }
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Herr', 'vorname' => 'Ole', 'nachname' => 'Automatiktest'],
            anschrift: ['strasse' => 'Testweg 2', 'plz' => '68159', 'ort' => 'Mannheim']);
        $id = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2021-01-01', $this->art);

        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->mountAction(TestAction::make('schritt')->arguments(['mitgliedschaft' => $id, 'schritt' => 'kuendigen']))
            ->setActionData(['eingang_am' => '2026-09-12', 'beendet_ab' => '2026-12-31', 'bezug' => 'Brief'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertActionNotMounted('briefSchreiben');

        $n = DB::table('nachricht')->where(['partner_id' => $partner, 'zweck' => 'kuendigungsbestaetigung'])->sole();
        $this->assertSame('brief', $n->kanal);
        $this->assertStringContainsString('31.12.2026', (string) $n->inhalt_text);
        $this->assertTrue(DB::table('nachricht_ausgang')->where('nachricht_id', $n->id)->exists(), 'liegt im Ausgang');
    }

    #[Test]
    public function schritt_dialoge_zeigen_ihre_vorschlaege(): void
    {
        // fillForm([...]) ließ alle ->default()-Werte leer: Eingangsdatum und Austritt der Kündigung fehlten
        $this->anmelden(Rolle::Mitgliederverwaltung);
        app(Vereinsparameter::class)->festlegen('mitgliedschaft.kuendigungsfrist_monate', '2020-01-01', 3, grundlage: 'Satzung § 5', kommentar: 'Test', heute: '2020-01-01');
        app(Vereinsparameter::class)->festlegen('mitgliedschaft.kuendigungstermin', '2020-01-01', 'geschaeftsjahresende', grundlage: 'Satzung § 5', kommentar: 'Test', heute: '2020-01-01');
        $this->travelTo('2026-09-12 10:00');
        $partner = $this->person('Vorschlagtest');
        $id = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2021-01-01', $this->art);
        $schritt = fn (string $schritt, array $mehr = []) => TestAction::make('schritt')->arguments(['mitgliedschaft' => $id, 'schritt' => $schritt] + $mehr);

        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->mountAction($schritt('kuendigen'))
            ->assertSchemaStateSet(['eingang_am' => '2026-09-12', 'beendet_ab' => '2026-12-31'])
            ->unmountAction()
            ->mountAction($schritt('ruhen'))
            ->assertSchemaStateSet(['ab' => '2026-09-12'])
            ->unmountAction()
            // ein vorgegebener Tag (z. B. aus dem Beitragslauf-Assistenten) geht weiter vor
            ->mountAction($schritt('art', ['ab' => '2026-01-01']))
            ->assertSchemaStateSet(['ab' => '2026-01-01'])
            ->unmountAction()
            ->mountAction($schritt('eintritt'))
            ->assertSchemaStateSet(['ab' => '2021-01-01']);
    }

    #[Test]
    public function die_liste_zeigt_laufende_und_auf_wunsch_ehemalige(): void
    {
        $this->anmelden(Rolle::Vorstand);
        $v = app(Mitgliederverwaltung::class);
        $v->aufnehmen($this->person('Laufendmitglied'), '2021-01-01', $this->art);
        $alt = $v->aufnehmen($this->person('Ehemaligmitglied'), '2021-01-01', $this->art);
        $v->verstorben($alt, '2024-03-01', kommentar: 'Rückwirkend nachgetragen (Test)');

        Livewire::test(Mitgliederliste::class)
            ->assertSee('Ole Laufendmitglied')->assertDontSee('Ole Ehemaligmitglied')
            ->filterTable('status', 'beendet')
            ->assertSee('Ole Ehemaligmitglied')->assertDontSee('Ole Laufendmitglied');

        // Suche (auch nach früheren Namen, über die Partnersuche)
        Livewire::test(Mitgliederliste::class)->searchTable('Laufendmit')
            ->assertSee('Ole Laufendmitglied');
    }

    #[Test]
    public function vorstand_sieht_mitgliedschaften_aber_die_knoepfe_sind_ausgegraut(): void
    {
        $this->anmelden(Rolle::Vorstand);
        $partner = $this->person('Nurlesen');
        $id = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2021-01-01', $this->art);

        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->assertSee('Mitgliedschaft Nr.')
            ->assertActionDisabled('mitgliedschaftAufnehmen')
            ->assertActionDisabled(TestAction::make('schritt')->arguments(['mitgliedschaft' => $id, 'schritt' => 'ruhen']));
    }

    #[Test]
    public function mitgliedsart_anlegen(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);

        Livewire::test(Mitgliedsartenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'ab' => '2026-01-01', 'bezeichnung' => 'Oberflächentest Ehrenmitglied',
                'stimmberechtigt' => true, 'beitragspflichtig' => false, 'erlaubt_fuer' => 'person',
            ])
            ->assertHasNoActionErrors();

        $this->assertNotNull(app(Mitgliedsarten::class)->idZurBezeichnung('Oberflächentest Ehrenmitglied', '2026-01-01'));
    }

    #[Test]
    public function mitgliedsart_beenden_nur_wenn_sie_niemand_mehr_hat(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $frei = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Oberflächentest Auslaufart', true, true);
        app(Mitgliederverwaltung::class)->aufnehmen($this->person('Artbesitzer'), '2021-01-01', $this->art);

        Livewire::test(Mitgliedsartenliste::class)
            ->callAction(TestAction::make('beenden')->table((string) $frei), ['ab' => '2025-12-31', 'kommentar' => 'Rückwirkend nachgetragen (Test)'])  // letzter gültiger Tag
            ->assertHasNoActionErrors();
        $this->assertNull(app(Mitgliedsarten::class)->am($frei, '2026-01-01'));
        $this->assertNotNull(app(Mitgliedsarten::class)->am($frei, '2025-12-31'), 'der Verlauf bleibt');

        // die Art aus setUp hat noch ein Mitglied: abgelehnt, bleibt gültig
        Livewire::test(Mitgliedsartenliste::class)
            ->callAction(TestAction::make('beenden')->table((string) $this->art), ['ab' => '2025-12-31', 'kommentar' => 'Rückwirkend nachgetragen (Test)'])
            ->assertNotified('Nicht möglich');
        $this->assertNotNull(app(Mitgliedsarten::class)->am($this->art, '2026-01-01'));
    }

    #[Test]
    public function vorstand_sieht_die_knoepfe_fuer_mitgliedsarten_nur_ausgegraut(): void
    {
        // Rechtematrix 4.3: anlegen und ändern nur Schriftführung und Mitgliederverwaltung
        $this->anmelden(Rolle::Vorstand);

        Livewire::test(Mitgliedsartenliste::class)
            ->assertActionDisabled(TestAction::make('anlegen')->table())
            ->assertActionDisabled(TestAction::make('beenden')->table((string) $this->art));
    }
}
