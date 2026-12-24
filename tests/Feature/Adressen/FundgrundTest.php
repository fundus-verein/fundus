<?php

declare(strict_types=1);

namespace Tests\Feature\Adressen;

use App\Adressen\Fundgrund;
use App\Adressen\Massenabgleich;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Mitglieder\Adressabgleichliste;
use App\Models\Adressabgleichergebnis;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Warum „nicht gefunden“ (Fachkonzept 18.7; 30.11.2026): Der Massenabgleich speichert den Grund aus der Prüfung
 * gegen das Adressverzeichnis, die Liste zeigt ihn. Die Gründe selbst prüft AdressabgleichTest.
 */
final class FundgrundTest extends TestCase
{
    use DatabaseTransactions;
    use MitAdressverzeichnis;
    use MitRollen;

    private const STICHTAG = '2026-06-01';

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->adressverzeichnisEinschalten();
        $this->verzeichnis();
    }

    #[Test]
    public function lauf_speichert_den_grund_und_die_liste_zeigt_ihn(): void
    {
        $v = app(Partnerverwaltung::class);
        foreach ([
            'Falsch' => ['strasse' => 'Erfundene Straße', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim'],
            'Haus' => ['strasse' => 'Trützschlerstraße', 'hausnummer' => '99', 'plz' => '68199', 'ort' => 'Mannheim'],
            'Weit' => ['strasse' => 'Jungfernstieg', 'hausnummer' => '1', 'plz' => '20354', 'ort' => 'Hamburg'],
        ] as $name => $anschrift) {
            $v->personAnlegen('2026-01-01', ['vorname' => 'Test', 'nachname' => $name], anschrift: $anschrift);
        }
        $konto = $this->anmelden(Rolle::Mitgliederverwaltung);
        $abgleich = app(Massenabgleich::class);
        $lauf = $abgleich->starten(self::STICHTAG, $konto->id);
        $abgleich->anstossen();

        $gruende = DB::table('adressabgleich_ergebnis')->where('adressabgleich_lauf_id', $lauf)->orderBy('grund')->pluck('grund')->all();
        $this->assertSame(['hausnummer_fehlt', 'ort_unbekannt', 'strasse_fehlt'], $gruende);
        $this->assertSame(['geprueft' => 3, 'zu_klaeren' => 0, 'nicht_gefunden' => 2, 'hausnummer_unbekannt' => 1, 'ausserhalb' => 0], $abgleich->zahlen($lauf));

        $ergebnis = fn (string $nachname): Adressabgleichergebnis => Adressabgleichergebnis::liste($lauf)->get()
            ->firstOrFail(fn (Adressabgleichergebnis $e): bool => str_ends_with((string) $e->partnername, $nachname));
        // „Zu klären“ (Vorgabe) ohne die Anschrift, deren Hausnummer nur OpenStreetMap nicht kennt; die hat einen eigenen Filter
        Livewire::test(Adressabgleichliste::class)
            ->assertCanSeeTableRecords([$ergebnis('Falsch'), $ergebnis('Weit')])
            ->assertCanNotSeeTableRecords([$ergebnis('Haus')])
            ->assertSee('Straße gibt es in Mannheim nicht')
            ->assertSee('Ort und Postleitzahl unbekannt')
            ->filterTable('stand', 'hausnummer')
            ->assertCanSeeTableRecords([$ergebnis('Haus')])
            ->assertCanNotSeeTableRecords([$ergebnis('Falsch'), $ergebnis('Weit')])
            ->assertSee('Hausnummer in OpenStreetMap unbekannt, Straße stimmt');

        $liste = collect(Arbeitslisten::fuer($konto->id))->firstWhere('titel', 'Anschriften zu klären');
        // Nur die Hausnummer unbekannt: eigene Gruppe, nicht „zu klären“ (30.11.2026)
        $this->assertSame(2, $liste['anzahl'] ?? null);
    }

    #[Test]
    public function alte_gruende_aus_der_zeit_von_photon_bleiben_lesbar(): void
    {
        $this->assertSame('Ort außerhalb des Kartenauszugs', Fundgrund::from('ausserhalb')->bezeichnung('Hamburg'));
        $this->assertFalse(Fundgrund::Ausserhalb->bittePruefen());
        $this->assertFalse(Fundgrund::HausnummerFehlt->bittePruefen());
        $this->assertTrue(Fundgrund::HausnummerUnplausibel->bittePruefen());
    }

    #[Test]
    public function grund_ist_unveraenderlich_und_nur_bei_nicht_gefunden(): void
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2026-01-01', ['vorname' => 'Test', 'nachname' => 'Falsch'],
            anschrift: ['strasse' => 'Erfundene Straße', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim']);
        $konto = $this->konto('Mitgliederverwaltung');
        $lauf = app(Massenabgleich::class)->starten(self::STICHTAG, $konto->id);
        app(Massenabgleich::class)->anstossen();
        $ergebnis = (int) DB::scalar('select id from adressabgleich_ergebnis where adressabgleich_lauf_id = ?', [$lauf]);

        foreach (["update adressabgleich_ergebnis set grund = 'hausnummer_fehlt' where id = {$ergebnis}",
            "update adressabgleich_ergebnis set ergebnis = 'bestaetigt', grund = 'rand' where id = {$ergebnis}"] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail("Erwartet abgelehnt: {$sql}");
            } catch (QueryException) {
            }
        }
        $this->assertSame('strasse_fehlt', DB::scalar('select grund from adressabgleich_ergebnis where id = ?', [$ergebnis]));
        $this->assertGreaterThan(0, $id);
    }
}
