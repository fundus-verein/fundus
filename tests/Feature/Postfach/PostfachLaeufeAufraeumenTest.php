<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Protokoll der Postfachabrufe: nicht im Änderungsprotokoll und nach Frist gelöscht (Fachkonzept 11.6, 18.1;
 * Migration protokoll_entlasten).
 */
final class PostfachLaeufeAufraeumenTest extends TestCase
{
    use DatabaseTransactions;

    private function lauf(string $postfach, int $tageAlt): int
    {
        return (int) DB::scalar(
            'insert into postfach_lauf (postfach, begonnen_am, beendet_am, neu, doppelt, fehlgeschlagen, aufgeraeumt)
             values (?, now() - make_interval(days => ?), now() - make_interval(days => ?), 0, 0, 0, 0) returning id',
            [$postfach, $tageAlt, $tageAlt],
        );
    }

    #[Test]
    public function der_taegliche_lauf_loescht_alte_laeufe_und_laesst_den_letzten_stehen(): void
    {
        $alt = $this->lauf('verein', 40);
        $frisch = $this->lauf('verein', 10);
        // Ein zweites Postfach, das lange nicht abgerufen wurde: sein letzter Lauf bleibt trotz Frist
        $ruhendAlt = $this->lauf('ruhend', 90);
        $ruhendLetzter = $this->lauf('ruhend', 60);

        $befehl = $this->artisan('fundus:postfach-laeufe-aufraeumen');
        $this->assertInstanceOf(PendingCommand::class, $befehl);
        $befehl->expectsOutputToContain('2 alte Postfachabrufe gelöscht')->assertSuccessful()->run();

        $this->assertSame([$frisch, $ruhendLetzter], DB::table('postfach_lauf')->whereIn('id', [$alt, $frisch, $ruhendAlt, $ruhendLetzter])
            ->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    #[Test]
    public function laeufe_stehen_nicht_im_aenderungsprotokoll(): void
    {
        $vorher = (int) DB::scalar('select count(*) from aenderungsprotokoll');
        $this->lauf('verein', 0);

        $this->assertSame($vorher, (int) DB::scalar('select count(*) from aenderungsprotokoll'));
    }

    #[Test]
    public function die_datenbank_haelt_mindestens_sieben_tage(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('mindestens 7 Tage');

        DB::select('select postfach_lauf_aufraeumen(6)');
    }

    #[Test]
    public function die_anwendung_loescht_nicht_am_dienst_vorbei(): void
    {
        $this->expectException(QueryException::class);

        DB::delete('delete from postfach_lauf');
    }
}
