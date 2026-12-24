<?php

declare(strict_types=1);

namespace Tests\Feature\Beitraege;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragssatzliste;
use App\Mitglieder\Mitgliedsarten;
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

/** Beitragsarten und Beitragssätze mit Vier-Augen-Prinzip (Fachkonzept 7.2, 5.12 Regel 8) */
final class BeitragssaetzeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $art;

    private int $ordentlich;

    private string $zeile;

    protected function setUp(): void
    {
        parent::setUp();

        // Uhr festhalten: Die Tests arbeiten mit festen Daten rund um den 1.1.2027. Ohne feste Uhr werden sie rot,
        // sobald diese mehr als 30 Tage zurückliegen (Begründungspflicht bei Rückwirkung, Fachkonzept 3.8).
        $this->travelTo('2026-12-15 10:00');
        Filament::setCurrentPanel('verwaltung');
        $this->art = app(Beitragsarten::class)->anlegen('2026-01-01', 'Mitgliedsbeitrag');
        $this->ordentlich = app(Mitgliedsarten::class)->anlegen('2026-01-01', 'Testmitglied', true, true);
        app(Mitgliedsarten::class)->anlegen('2026-01-01', 'Testehrenmitglied', true, false);
        $this->zeile = $this->art.'-'.$this->ordentlich;
    }

    private function person(Rolle $rolle, string $name): User
    {
        $user = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($user, $rolle);

        return $user;
    }

    private function satz(string $stichtag): ?string
    {
        return app(Beitragssaetze::class)->am($this->art, $this->ordentlich, $stichtag)?->mindestbetrag;
    }

    #[Test]
    public function vorsitz_beantragt_administrator_setzt_um(): void
    {
        $vorsitz = $this->person(Rolle::Vorsitz, 'Vorsitz');
        $this->actingAs($vorsitz);

        Livewire::test(Beitragssatzliste::class)
            ->assertCanSeeTableRecords([$this->zeile])
            ->callAction(TestAction::make('festlegen')->table(), [
                'beitragsart_id' => $this->art, 'mitgliedsart_id' => $this->ordentlich, 'ab' => '2027-01-01',
                'mindestbetrag' => '10,22', 'vorschlagsbetrag' => '24,00', 'grundlage' => 'Beitragsordnung § 2',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Beantragt');
        $this->assertNull($this->satz('2027-01-01'), 'gilt erst nach der zweiten Person');

        $admin = $this->person(Rolle::Administrator, 'Administrator');
        $this->actingAs($admin);
        $listen = array_column(Arbeitslisten::fuer($admin->id), null, 'titel');
        $this->assertSame(1, $listen['Beitragssätze freigeben']['anzahl']);
        Livewire::test(Beitragssatzliste::class)
            ->callAction(TestAction::make('umsetzen')->table($this->zeile))
            ->assertNotified('Umgesetzt');

        $this->assertSame('10.22', $this->satz('2027-01-01'));
        $this->assertSame('24.00', app(Beitragssaetze::class)->am($this->art, $this->ordentlich, '2027-06-01')?->vorschlagsbetrag);
        $this->assertNull($this->satz('2026-12-31'));
    }

    #[Test]
    public function erhoehung_zum_naechsten_jahr_laesst_den_heutigen_satz_stehen(): void
    {
        $heute = now()->toDateString();
        app(Vereinsparameter::class)->festlegen('freigabe.finanzielle_parameter', $heute, false, kommentar: 'Test', heute: $heute);
        $vorsitz = $this->person(Rolle::Vorsitz, 'Vorsitz');
        $dienst = app(Beitragssaetze::class);

        $this->assertSame(Beitragssaetze::SOFORT, $dienst->festlegen($vorsitz->id, $this->art, $this->ordentlich, '2026-01-01', '10.22', null, 'Beitragsordnung 2026'));
        $dienst->festlegen($vorsitz->id, $this->art, $this->ordentlich, '2028-01-01', '12.00', null, 'MV 2027');
        // Korrektur des heutigen Satzes: die geplante Erhöhung bleibt
        $dienst->festlegen($vorsitz->id, $this->art, $this->ordentlich, '2026-01-01', '10.50', null, 'Tippfehler');

        $this->assertSame(['10.50', '12.00'], [$this->satz('2027-12-31'), $this->satz('2028-01-01')]);
        $this->assertTrue((bool) DB::table('beitragssatz_aenderung')->where('mindestbetrag', '12.00')->value('ohne_zweitfreigabe'));
    }

    #[Test]
    public function regeln_fuer_den_satz(): void
    {
        $vorsitz = $this->person(Rolle::Vorsitz, 'Vorsitz');
        $dienst = app(Beitragssaetze::class);

        foreach ([
            ['10.22', '5.00', 'Beitragsordnung', 'unter dem Mindestbetrag'],
            ['10.22', null, ' ', 'Grundlage'],
            ['10.22', null, 'Beitragsordnung', 'gilt am 01.01.2025 nicht', '2025-01-01'],
        ] as $fall) {
            try {
                $dienst->festlegen($vorsitz->id, $this->art, $this->ordentlich, $fall[4] ?? '2027-01-01', $fall[0], $fall[1], $fall[2]);
                $this->fail('angenommen: '.$fall[3]);
            } catch (\DomainException $e) {
                $this->assertStringContainsString($fall[3], $e->getMessage());
            }
        }

        // Kasse hat das Recht nicht (5.12 Regel 8)
        $this->expectExceptionMessage('Vereinsparameter ändern');
        $dienst->festlegen($this->person(Rolle::Kasse, 'Kasse')->id, $this->art, $this->ordentlich, '2027-01-01', '10.22', null, 'Beitragsordnung');
    }

    #[Test]
    public function vier_augen_auch_in_der_datenbank(): void
    {
        $vorsitz = $this->person(Rolle::Vorsitz, 'Vorsitz');
        app(Beitragssaetze::class)->festlegen($vorsitz->id, $this->art, $this->ordentlich, '2027-01-01', '10.22', null, 'Beitragsordnung');
        $id = (int) DB::table('beitragssatz_aenderung')->value('id');

        try {
            app(Beitragssaetze::class)->umsetzen($vorsitz->id, $id);
            $this->fail('selbst umgesetzt');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('andere Person', $e->getMessage());
        }
        $this->expectException(QueryException::class);
        DB::table('beitragssatz_aenderung')->where('id', $id)->update(['status' => 'umgesetzt', 'entschieden_von' => $vorsitz->id, 'entschieden_am' => now()]);
    }

    #[Test]
    public function beitragsfreie_mitgliedsart_braucht_keinen_satz_und_mitglieder_sehen_nur(): void
    {
        $this->actingAs($this->person(Rolle::Mitgliederverwaltung, 'Mitgliederverwaltung'));

        Livewire::test(Beitragssatzliste::class)
            ->assertCanSeeTableRecords([$this->zeile])
            ->assertCanNotSeeTableRecords([$this->art.'-'.(int) DB::table('mitgliedsart_zustand')->where('bezeichnung', 'Testehrenmitglied')->value('mitgliedsart_id')])
            ->assertActionDisabled(TestAction::make('festlegen')->table())
            ->assertActionDisabled(TestAction::make('beitragsart')->table());
    }
}
