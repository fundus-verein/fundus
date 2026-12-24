<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Mitglieder\Anlaesse;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Jubiläumsliste (Mitglieder › Jubiläen): Mitgliedsjubiläen gelten für jede Mitgliedschaft, auch für Familien und
 * Organisationen (E-39). Vorher fielen sie heraus, weil nur personenname gelesen wurde (Durchsicht Datenmodell
 * 1.12.2026). Daten erfunden.
 */
final class JubilaeenTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function familien_und_organisationen_haben_mitgliedsjubilaeen(): void
    {
        $this->travelTo('2026-03-01 10:00');
        $art = app(Mitgliedsarten::class)->anlegen('2000-01-01', 'Jubiläumstest-Art', true, true);
        $partner = app(Partnerverwaltung::class);
        $verwaltung = app(Mitgliederverwaltung::class);
        $person = $partner->personAnlegen('2001-01-01', ['vorname' => 'Ida', 'nachname' => 'Jubiläumstest']);
        $familie = $partner->familieAnlegen('2001-01-01', ['name' => 'Anna u. Ben Jubiläumstest']);
        $verein = $partner->organisationAnlegen('2001-01-01', ['name' => 'Jubiläumstest e. V.']);
        foreach ([$person, $familie, $verein] as $id) {
            $verwaltung->aufnehmen($id, '2001-05-01', $art);
        }

        $jubilaeen = array_filter(app(Anlaesse::class)->anlaesse(2026, [25]), fn (array $a): bool => str_contains($a['name'], 'Jubiläumstest'));

        $this->assertEqualsCanonicalizing(['Ida Jubiläumstest', 'Anna u. Ben Jubiläumstest', 'Jubiläumstest e. V.'], array_column($jubilaeen, 'name'));
        $this->assertSame(['25 Jahre Mitglied'], array_values(array_unique(array_column($jubilaeen, 'anlass'))));
    }
}
