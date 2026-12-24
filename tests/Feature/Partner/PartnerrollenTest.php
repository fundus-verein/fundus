<?php

declare(strict_types=1);

namespace Tests\Feature\Partner;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\Mitglieder\Partnerliste;
use App\Filament\Seiten\Mitglieder\Partnerrollenliste;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerrollen;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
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
 * Rollen eines Partners (18.12.2026, Entscheidung „Abgeleitet + Katalog“): Organisation, Mitglied und Vorstand
 * abgeleitet, Lehrer/in und Schüler/in gepflegt mit von–bis, mehrere zugleich. Alle Daten sind erfunden.
 */
final class PartnerrollenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Partnerrollen $rollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->rollen = app(Partnerrollen::class);
    }

    private function person(string $vorname): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => $vorname, 'nachname' => 'Beispiel']);
    }

    /** @return list<string> */
    private function rollenAm(int $partner, string $tag): array
    {
        return array_map(fn (\stdClass $r): string => $r->rolle, $this->rollen->am($partner, $tag));
    }

    #[Test]
    public function abgeleitete_und_gepflegte_rollen_gelten_zugleich(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $anna = $this->person('Anna');
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Rollentest-Art', true, true);
        app(Mitgliederverwaltung::class)->aufnehmen($anna, '2025-01-01', $art);
        $this->rollen->geben($anna, 'lehrkraft', '2025-08-01', '2026-08-01');
        $schule = app(Partnerverwaltung::class)->organisationAnlegen('2020-01-01', ['name' => 'Beispielschule']);

        $this->assertSame(['mitglied'], $this->rollenAm($anna, '2025-03-01'));
        $this->assertSame(['mitglied', 'lehrkraft'], $this->rollenAm($anna, '2026-02-01'));
        $this->assertSame(['mitglied'], $this->rollenAm($anna, '2026-08-01'), 'bis ist der erste Tag ohne Rolle');
        $this->assertSame(['organisation'], $this->rollenAm($schule, '2026-02-01'));

        // Rolle beenden: am Tag davor noch, danach nicht mehr
        $this->rollen->geben($anna, 'schueler', '2024-01-01');
        $this->rollen->beenden($anna, 'schueler', '2025-01-01', 'Abitur');
        $this->assertSame(['schueler'], $this->rollenAm($anna, '2024-12-31'));
        $this->assertNotContains('schueler', $this->rollenAm($anna, '2025-01-01'));
    }

    #[Test]
    public function die_datenbank_prueft_partnertyp_und_abgeleitete_namen(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $schule = app(Partnerverwaltung::class)->organisationAnlegen('2020-01-01', ['name' => 'Beispielschule']);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('passt nicht');
        DB::transaction(function () use ($schule): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            DB::table('partner_rolle')->insert(['partner_id' => $schule, 'partnerrolle' => 'schueler', 'gueltig' => '[2026-01-01,)']);
        });
    }

    #[Test]
    public function mitglied_laesst_sich_nicht_als_rolle_anlegen(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->expectExceptionMessage('ergibt sich schon aus den Daten');
        $this->rollen->anlegen('Mitglied');
    }

    #[Test]
    public function oberflaeche_partneransicht_einstellungen_und_liste(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $anna = $this->person('Anna');

        Livewire::test(Partnerrollenliste::class)
            ->assertSee('Organisation')->assertSee('ergibt sich aus der Mitgliedschaft')
            ->callAction(TestAction::make('anlegen')->table(), ['bezeichnung' => 'Elternvertretung', 'gilt_fuer' => 'person'])
            ->assertHasNoFormErrors();
        $this->assertArrayHasKey('elternvertretung', $this->rollen->auswahl(nurGepflegte: true));

        Livewire::test(PartnerAnsicht::class, ['partner' => $anna])
            ->assertSee('Keine Rolle.')
            ->callAction('rolleGeben', ['rolle' => 'elternvertretung', 'ab' => '2026-01-01'])
            ->assertHasNoActionErrors()
            ->assertSee('Elternvertretung');
        $this->assertSame(['elternvertretung'], $this->rollenAm($anna, now()->toDateString()));

        // Partnerliste: Spalte „Rollen“ gleich sichtbar
        Livewire::test(Partnerliste::class)->assertTableColumnVisible('rollen')->assertSee('Elternvertretung');
    }
}
