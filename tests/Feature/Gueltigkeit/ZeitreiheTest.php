<?php

declare(strict_types=1);

namespace Tests\Feature\Gueltigkeit;

use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\FolgezustaendeVorhanden;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Die Grundoperationen der Gültigkeitszeit (Fachkonzept 5.3), geprüft an der Tabelle parameter_wert.
 * Schreibweise der Erwartungen: "ab–bis" mit bis exklusiv, leer = offen.
 */
final class ZeitreiheTest extends TestCase
{
    use DatabaseTransactions;

    private Zeitreihe $reihe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reihe = new Zeitreihe('parameter_wert', ['schluessel' => 'anmeldung.abmeldung_nach_minuten']);
        Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Konsole);
    }

    #[Test]
    public function fortschreiben_beendet_den_alten_zustand_am_stichtag(): void
    {
        $this->schreibe('2026-01-01', 30);
        $this->schreibe('2026-07-01', 20);

        $this->assertSame(['2026-01-01–2026-07-01 = 30', '2026-07-01– = 20'], $this->verlauf());
        $this->assertSame('30', $this->reihe->am('2026-06-30')?->wert);
        $this->assertSame('20', $this->reihe->am('2026-07-01')?->wert);
        $this->assertNull($this->reihe->am('2025-12-31'));
    }

    #[Test]
    public function fortschreiben_am_selben_tag_ersetzt_den_zustand(): void
    {
        $this->schreibe('2026-01-01', 30);
        $this->schreibe('2026-01-01', 25);

        $this->assertSame(['2026-01-01– = 25'], $this->verlauf());
    }

    #[Test]
    public function bei_spaeteren_zustaenden_wird_nachgefragt(): void
    {
        $this->schreibe('2026-01-01', 30);
        $this->schreibe('2027-01-01', 15);   // geplante Änderung

        $this->expectException(FolgezustaendeVorhanden::class);
        $this->schreibe('2026-07-01', 20);
    }

    #[Test]
    public function erhalten_laesst_spaetere_zustaende_stehen(): void
    {
        $this->schreibe('2026-01-01', 30);
        $this->schreibe('2027-01-01', 15);
        $this->schreibe('2026-07-01', 20, Folgezustaende::Erhalten);

        $this->assertSame(['2026-01-01–2026-07-01 = 30', '2026-07-01–2027-01-01 = 20', '2027-01-01– = 15'], $this->verlauf());
    }

    #[Test]
    public function ersetzen_entfernt_spaetere_zustaende(): void
    {
        $this->schreibe('2026-01-01', 30);
        $this->schreibe('2027-01-01', 15);
        $this->schreibe('2026-07-01', 20, Folgezustaende::Ersetzen);

        $this->assertSame(['2026-01-01–2026-07-01 = 30', '2026-07-01– = 20'], $this->verlauf());
    }

    #[Test]
    public function beenden_laesst_den_zustand_am_stichtag_enden(): void
    {
        $this->schreibe('2026-01-01', 30);
        $this->reihe->beenden('2026-10-01');

        $this->assertSame(['2026-01-01–2026-10-01 = 30'], $this->verlauf());
    }

    #[Test]
    public function die_datenbank_verhindert_ueberschneidungen_auch_ohne_dienst(): void
    {
        // Selbst wenn der PHP-Code einen Fehler hätte: WITHOUT OVERLAPS lässt es nicht zu.
        $this->schreibe('2026-01-01', 30);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('parameter_wert_ohne_ueberschneidung');

        DB::insert("insert into parameter_wert (schluessel, gueltig, wert, herkunft)
                    values ('anmeldung.abmeldung_nach_minuten', daterange('2026-06-01', null), '10', 'vom Verein festgelegt')");
    }

    private function schreibe(string $ab, int $minuten, ?Folgezustaende $folge = null): void
    {
        $this->reihe->fortschreiben($ab, ['wert' => (string) $minuten, 'herkunft' => 'vom Verein festgelegt'], $folge);
    }

    /** @return list<string> */
    private function verlauf(): array
    {
        return array_map(fn (\stdClass $z): string => "{$z->ab}–{$z->bis} = {$z->wert}", $this->reihe->verlauf());
    }
}
