<?php

declare(strict_types=1);

namespace Tests\Feature\Datenbank;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Prüft die Grundannahmen, auf denen alles andere aufbaut:
 * richtige Datenbankversion, richtige Rolle, keine Rechte für DDL.
 *
 * Wenn einer dieser Tests fehlschlägt, ist die Testumgebung falsch eingerichtet
 * (siehe scripts/datenbank-neu-aufsetzen.sh), nicht die Anwendung kaputt.
 */
final class GrundlagenTest extends TestCase
{
    #[Test]
    public function die_datenbank_ist_mindestens_postgresql_18(): void
    {
        // server_version_num ist z. B. 180007 für 18.7
        $version = (int) DB::scalar('show server_version_num');

        $this->assertGreaterThanOrEqual(180000, $version, 'Fundus braucht PostgreSQL 18 (WITHOUT OVERLAPS, PERIOD).');
    }

    #[Test]
    public function die_anwendung_arbeitet_als_rolle_fundus_app(): void
    {
        $this->assertSame('fundus_app', DB::scalar('select current_user'));
    }

    #[Test]
    public function die_anwendung_darf_keine_tabellen_anlegen(): void
    {
        // Entscheidung E-06: Nur fundus_owner darf das Schema ändern.
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('permission denied');

        DB::statement('create table fundus.darf_nicht_entstehen (i int)');
    }

    #[Test]
    public function neue_tabellen_landen_im_schema_fundus(): void
    {
        $schema = DB::scalar("select table_schema from information_schema.tables where table_name = 'sessions'");

        $this->assertSame('fundus', $schema);
    }
}
