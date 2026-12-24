<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Betrieb\Sicherungslaeufe;
use App\Filament\Seiten\Verwaltung\Sicherung;
use App\Models\User;
use App\Zugang\Ersteinrichtung;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Sicherungsläufe, von sichern.sh gemeldet, und ihre Anzeige unter Verwaltung › Sicherung (19.11.2026). */
final class SicherungslaeufeTest extends TestCase
{
    use DatabaseTransactions;

    private function letzteMigration(): string
    {
        $m = Sicherungslaeufe::migrationen();

        return (string) end($m);
    }

    /** @param  array<string, string>  $optionen */
    private function melden(string $ergebnis, array $optionen = []): void
    {
        $lauf = $this->artisan('fundus:sicherung-melden', ['ergebnis' => $ergebnis, ...$optionen]);
        $this->assertInstanceOf(PendingCommand::class, $lauf);
        $lauf->assertSuccessful();
    }

    #[Test]
    public function ohne_meldung_fehlt_die_sicherung(): void
    {
        $this->assertSame('fehlt', app(Sicherungslaeufe::class)->stand()['status']);
    }

    #[Test]
    public function erfolg_mit_aktuellem_migrationsstand_ist_ok(): void
    {
        $this->melden('erfolg', ['--buendel' => 'fundus-2026-11-19.tar.age', '--groesse' => '2048', '--dokumente' => '3',
            '--migrationen' => (string) count(Sicherungslaeufe::migrationen()), '--letzte-migration' => $this->letzteMigration(), '--ausser-haus' => 'Cloud']);

        $stand = app(Sicherungslaeufe::class)->stand();
        $this->assertSame('ok', $stand['status']);
        $this->assertNotNull($stand['letzte']);
        $this->assertSame('fundus-2026-11-19.tar.age', $stand['letzte']->buendel);
    }

    #[Test]
    public function alter_migrationsstand_heisst_seit_dem_update_nicht_gesichert(): void
    {
        $this->melden('erfolg', ['--buendel' => 'b.tar.age', '--migrationen' => '1', '--letzte-migration' => '2026_11_17_100000_alt']);

        $this->assertSame('veraltet', app(Sicherungslaeufe::class)->stand()['status']);
    }

    #[Test]
    public function fehler_nach_erfolg_und_alte_sicherung_werden_gemeldet(): void
    {
        $this->travelTo(now()->subDays(3));
        $this->melden('erfolg', ['--buendel' => 'b.tar.age', '--migrationen' => '1', '--letzte-migration' => $this->letzteMigration()]);
        $this->travelBack();
        $this->assertSame('ueberfaellig', app(Sicherungslaeufe::class)->stand()['status']);

        $this->melden('fehler', ['--meldung' => 'pg_dump ist fehlgeschlagen.']);
        $this->assertSame('fehler', app(Sicherungslaeufe::class)->stand()['status']);
    }

    #[Test]
    public function die_datenbank_verlangt_vollstaendige_eintraege_und_die_anwendung_aendert_nichts(): void
    {
        $id = app(Sicherungslaeufe::class)->melden(true, ['buendel' => 'b.tar.age', 'migrationen' => 1]);

        try {
            DB::table('sicherung_lauf')->where('id', $id)->update(['meldung' => 'geschönt']);
            $this->fail('Die Anwendung darf Sicherungsläufe nicht ändern.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('permission denied', $e->getMessage());
        }
    }

    #[Test]
    public function erfolg_ohne_buendel_lehnt_die_datenbank_ab(): void
    {
        $this->expectException(QueryException::class);
        DB::table('sicherung_lauf')->insert(['erfolg' => true]);
    }

    #[Test]
    public function die_seite_zeigt_stand_und_laeufe(): void
    {
        Notification::fake();
        $admin = app(Ersteinrichtung::class)->einrichten('Lena Brandt', 'lena@example.org', 'ein-langes-kennwort')['administrator'];
        $this->assertInstanceOf(User::class, $admin);
        $this->actingAs($admin);
        $this->melden('fehler', ['--meldung' => 'Übertragung in den Cloud-Speicher ist fehlgeschlagen.']);

        Livewire::test(Sicherung::class)
            ->assertSuccessful()
            ->assertSee('Noch keine erfolgreiche Sicherung')
            ->assertSee('Übertragung in den Cloud-Speicher ist fehlgeschlagen.')
            ->assertSee($this->letzteMigration());
    }
}
