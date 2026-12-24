<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Löschfrist des Anmeldeprotokolls (Fachkonzept 17.4, 17.5; Sicherheitsprüfung M10) */
final class AnmeldeprotokollLoeschfristTest extends TestCase
{
    use DatabaseTransactions;

    private function eintrag(int $tageAlt, string $email): void
    {
        DB::insert(
            "insert into anmeldeprotokoll (zeitpunkt, ereignis, email, ip) values (now() - make_interval(days => ?), 'fehlversuch', ?, '192.0.2.1')",
            [$tageAlt, $email],
        );
    }

    #[Test]
    public function der_taegliche_lauf_loescht_nur_eintraege_nach_der_frist(): void
    {
        $this->eintrag(91, 'alt@example.org');
        $this->eintrag(89, 'frisch@example.org');

        $lauf = $this->artisan('fundus:anmeldeprotokoll-aufraeumen');
        $this->assertInstanceOf(PendingCommand::class, $lauf);
        $lauf->assertSuccessful()->run();

        $this->assertDatabaseMissing('anmeldeprotokoll', ['email' => 'alt@example.org']);
        $this->assertDatabaseHas('anmeldeprotokoll', ['email' => 'frisch@example.org']);
    }

    #[Test]
    public function die_datenbank_haelt_mindestens_sieben_tage(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('mindestens 7 Tage');

        DB::select('select anmeldeprotokoll_aufraeumen(1)');
    }

    #[Test]
    public function die_anwendung_loescht_nicht_am_dienst_vorbei(): void
    {
        $this->expectException(QueryException::class);

        DB::delete('delete from anmeldeprotokoll');
    }
}
