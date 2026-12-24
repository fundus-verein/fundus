<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Die Funktionen zum Schwärzen prüfen selbst, was sie schwärzen dürfen, nicht nur der PHP-Dienst
 * (Sicherheitsprüfung 19.11.2026, H2). Aufrufe als fundus_app, wie es ein Angreifer mit SQL könnte.
 * Daten erfunden.
 */
final class SchwaerzenInDerDatenbankTest extends TestCase
{
    use DatabaseTransactions;

    private int $anna;

    private int $ben;

    protected function setUp(): void
    {
        parent::setUp();
        $art = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Schwärztest-Art', true, true);
        $p = app(Partnerverwaltung::class);
        $v = app(Mitgliederverwaltung::class);
        $this->anna = $p->personAnlegen('2010-01-01', ['vorname' => 'Anna', 'nachname' => 'Schwärztest'], email: 'anna@example.org');
        $this->ben = $p->personAnlegen('2010-01-01', ['vorname' => 'Ben', 'nachname' => 'Schwärztest'], email: 'ben@example.org');
        $v->aufnehmen($this->ben, '2015-01-01', $art);
    }

    private function scheitert(string $funktion, int $partner, int $lfdNr, string $erwartet): void
    {
        try {
            DB::transaction(fn () => DB::scalar("select {$funktion}(?, 'Test', ?::bigint[])", [$partner, '{'.$lfdNr.'}']));
            $this->fail("{$funktion} hätte Eintrag {$lfdNr} ablehnen müssen");
        } catch (QueryException $e) {
            $this->assertStringContainsString($erwartet, $e->getMessage());
        }
        $this->assertNotSame('{"geschwaerzt": true}', DB::scalar('select coalesce(neu, alt)::text from aenderungsprotokoll where lfd_nr = ?', [$lfdNr]));
    }

    private function eintrag(string $tabelle, int $partner): int
    {
        return (int) DB::scalar("select max(lfd_nr) from aenderungsprotokoll where tabelle = ? and ?::text in (neu ->> 'partner_id', alt ->> 'partner_id')", [$tabelle, $partner]);
    }

    #[Test]
    public function fremde_tabellen_lassen_sich_nie_schwaerzen(): void
    {
        // Mitgliedschaften (und erst recht Buchungen, Belege, Forderungen) stehen in keiner Liste
        $fremd = (int) DB::scalar("select max(lfd_nr) from aenderungsprotokoll where tabelle = 'mitgliedschaft'");

        foreach (['protokoll_schwaerzen', 'protokoll_schwaerzen_merkmale', 'protokoll_schwaerzen_bankdaten'] as $funktion) {
            $this->scheitert($funktion, $this->ben, $fremd, 'nicht vorgesehen');
        }
    }

    #[Test]
    public function nur_eintraege_der_genannten_person(): void
    {
        $this->scheitert('protokoll_schwaerzen', $this->anna, $this->eintrag('personenname', $this->ben), 'gehört nicht zu Partner');
    }

    #[Test]
    public function erst_wenn_die_daten_geloescht_sind_und_keine_mitgliedschaft_laeuft(): void
    {
        // Ben ist aktives Mitglied, Anna nie Mitglied gewesen: beide nicht auf der Löschliste
        $this->scheitert('protokoll_schwaerzen', $this->ben, $this->eintrag('personenname', $this->ben), 'Mitgliedschaft');
        $this->scheitert('protokoll_schwaerzen', $this->anna, $this->eintrag('personenname', $this->anna), 'Mitgliedschaft');
    }

    #[Test]
    public function merkmalswerte_und_bankdaten_nur_wenn_geloescht(): void
    {
        $this->scheitert('protokoll_schwaerzen_merkmale', $this->ben, $this->eintrag('personenname', $this->ben), 'nicht vorgesehen');
        $this->scheitert('protokoll_schwaerzen_bankdaten', $this->ben, $this->eintrag('personenname', $this->ben), 'nicht vorgesehen');
    }
}
