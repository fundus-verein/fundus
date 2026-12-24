<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Seiten\Verwaltung\Benutzer;
use App\Models\User;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Der Spaltenfilter nimmt aus der Adresse nur Spalten an, die die Tabelle zeigt (Audit 20.11.2026, B-01).
 * Sonst verriete das Ergebnis den Inhalt versteckter Spalten, etwa den Kennwort-Hash. Daten erfunden.
 */
final class SpaltenfilterVersteckteSpaltenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    #[Test]
    public function nach_einer_nicht_angezeigten_spalte_laesst_sich_nicht_filtern_nach_einer_angezeigten_schon(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $admin = $this->mitZweitemFaktor($this->konto('Admin'));
        $this->aktiveRolle($admin, Rolle::Administrator);
        User::factory()->create(['name' => 'Berta Beispiel', 'email' => 'berta@example.org']);
        $this->actingAs($admin);

        // Ein Text, der in keinem Hash vorkommt: Würde der Filter wirken, verschwände die Zeile.
        foreach (['password', 'remember_token', 'app_authentication_secret'] as $spalte) {
            Livewire::withQueryParams(['spalten' => [$spalte => ['art' => 'text', 'text' => 'kommt-nicht-vor', 'leer' => false]]])
                ->test(Benutzer::class)
                ->assertSee('berta@example.org');
        }

        // Und ein passendes Stück des Hashes darf andere Zeilen nicht ausblenden
        $stueck = substr((string) DB::table('users')->where('email', 'berta@example.org')->value('password'), 10, 12);
        Livewire::withQueryParams(['spalten' => ['password' => ['art' => 'text', 'text' => $stueck, 'leer' => false]]])
            ->test(Benutzer::class)
            ->assertSee('berta@example.org')
            ->assertSee($admin->email);

        // Gegenprobe: Eine angezeigte Spalte filtert weiter
        Livewire::withQueryParams(['spalten' => ['email' => ['art' => 'text', 'text' => 'kommt-nicht-vor', 'leer' => false]]])
            ->test(Benutzer::class)
            ->assertDontSee('berta@example.org');
    }
}
