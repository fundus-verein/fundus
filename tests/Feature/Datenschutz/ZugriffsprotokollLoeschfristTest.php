<?php

declare(strict_types=1);

namespace Tests\Feature\Datenschutz;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Löschfrist des Zugriffsprotokolls (Fachkonzept 17.4: Ansichten 1 Jahr, Exporte 3 Jahre; 18.1). Daten erfunden. */
final class ZugriffsprotokollLoeschfristTest extends TestCase
{
    use DatabaseTransactions;

    private function eintrag(string $art, int $tageAlt, string $gegenstand): void
    {
        DB::insert('insert into zugriffsprotokoll (zeitpunkt, art, gegenstand) values (now() - make_interval(days => ?), ?, ?)', [$tageAlt, $art, $gegenstand]);
    }

    #[Test]
    public function der_taegliche_lauf_loescht_ansichten_nach_einem_jahr_und_exporte_nach_drei(): void
    {
        $this->eintrag('ansicht', 366, 'Ansicht alt');
        $this->eintrag('ansicht', 364, 'Ansicht frisch');
        $this->eintrag('export', 1096, 'Export alt');
        $this->eintrag('export', 400, 'Export frisch');

        $lauf = $this->artisan('fundus:zugriffsprotokoll-aufraeumen');
        $this->assertInstanceOf(PendingCommand::class, $lauf);
        $lauf->assertSuccessful()->run();

        $this->assertSame(['Ansicht frisch', 'Export frisch'], DB::table('zugriffsprotokoll')
            ->whereIn('gegenstand', ['Ansicht alt', 'Ansicht frisch', 'Export alt', 'Export frisch'])->orderBy('gegenstand')->pluck('gegenstand')->all());
    }

    #[Test]
    public function die_datenbank_haelt_die_untergrenzen(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('mindestens 365 Tage');

        DB::select('select zugriffsprotokoll_aufraeumen(30, 100)');
    }

    #[Test]
    public function die_anwendung_aendert_und_loescht_nicht_am_dienst_vorbei(): void
    {
        $this->eintrag('ansicht', 500, 'Ansicht sehr alt');
        try {
            DB::update("update zugriffsprotokoll set gegenstand = 'anders' where gegenstand = 'Ansicht sehr alt'");
            $this->fail('Ändern ist verboten');
        } catch (QueryException) {
            DB::rollBack();
            DB::beginTransaction();
        }
        $this->expectException(QueryException::class);
        DB::delete("delete from zugriffsprotokoll where gegenstand = 'Ansicht sehr alt'");
    }
}
