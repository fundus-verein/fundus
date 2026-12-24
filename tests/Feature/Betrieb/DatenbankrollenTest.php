<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Betrieb\Datenbankrollen;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * Rollen und Schema legt seit 4.12.2026 der Dienst "migration" aus docker/postgres/rollen.sql an (E-06), statt eines
 * Skripts im Datenbank-Container. Den Weg gegen eine leere Datenbank prüft der echte Compose-Start; hier die Teile,
 * die ohne Superuser gehen.
 */
final class DatenbankrollenTest extends TestCase
{
    #[Test]
    public function rollen_sql_bekommt_zitierte_kennwoerter_und_den_datenbanknamen(): void
    {
        config([
            'database.connections.pgsql_owner.password' => "eigen'tümer",
            'database.connections.pgsql.password' => 'anwendung',
            'database.sicherung.password' => 'sicherung',
        ]);

        $sql = app(Datenbankrollen::class)->rollenSql(DB::connection()->getPdo());

        $this->assertStringContainsString("CREATE ROLE fundus_owner LOGIN PASSWORD 'eigen''tümer';", $sql);
        $this->assertStringContainsString("CREATE ROLE fundus_app LOGIN PASSWORD 'anwendung';", $sql);
        $this->assertStringContainsString("CREATE ROLE fundus_sicherung LOGIN PASSWORD 'sicherung';", $sql);
        $this->assertStringContainsString('REVOKE ALL ON DATABASE "'.config('database.connections.pgsql_owner.database').'" FROM PUBLIC;', $sql);
        $this->assertDoesNotMatchRegularExpression('/:[\'"][a-z_]+[\'"]/i', $sql, 'keine psql-Variable übrig');
    }

    #[Test]
    public function ohne_kennwort_legt_es_keine_rolle_an(): void
    {
        config(['database.sicherung.password' => '']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('fundus_sicherung');
        app(Datenbankrollen::class)->rollenSql(DB::connection()->getPdo());
    }

    #[Test]
    public function nur_mit_superuser_kennwort(): void
    {
        config(['database.superuser.password' => '']);
        $this->assertFalse(Datenbankrollen::moeglich());

        config(['database.superuser.password' => 'x']);
        $this->assertTrue(Datenbankrollen::moeglich());
    }
}
