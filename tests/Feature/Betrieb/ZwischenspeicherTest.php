<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Betrieb\Zwischenspeicher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Audit 20.11.2026, B-08: Abgelaufene Einträge im Datenbank-Zwischenspeicher bleiben nicht für immer liegen.
 * Die Schlüssel sind erfunden.
 */
final class ZwischenspeicherTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function abgelaufene_eintraege_und_sperren_werden_geloescht_gueltige_bleiben(): void
    {
        config(['cache.default' => 'database']);
        $jetzt = now()->getTimestamp();
        DB::table('cache')->insert([
            ['key' => 'test-alt', 'value' => 'x', 'expiration' => $jetzt - 60],
            ['key' => 'test-neu', 'value' => 'x', 'expiration' => $jetzt + 3600],
        ]);
        DB::table('cache_locks')->insert([
            ['key' => 'test-sperre-alt', 'owner' => 'a', 'expiration' => $jetzt - 1],
            ['key' => 'test-sperre-neu', 'owner' => 'b', 'expiration' => $jetzt + 60],
        ]);

        $this->assertSame(2, app(Zwischenspeicher::class)->abgelaufeneLoeschen());

        $this->assertSame(['test-neu'], DB::table('cache')->where('key', 'like', 'test-%')->pluck('key')->all());
        $this->assertSame(['test-sperre-neu'], DB::table('cache_locks')->where('key', 'like', 'test-%')->pluck('key')->all());
    }

    #[Test]
    public function ohne_datenbank_zwischenspeicher_tut_der_lauf_nichts(): void
    {
        config(['cache.default' => 'array']);
        DB::table('cache')->insert(['key' => 'test-alt', 'value' => 'x', 'expiration' => now()->getTimestamp() - 60]);

        $this->assertSame(0, app(Zwischenspeicher::class)->abgelaufeneLoeschen());
        $this->assertTrue(DB::table('cache')->where('key', 'test-alt')->exists());
    }
}
