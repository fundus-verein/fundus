<?php

declare(strict_types=1);

namespace Tests\Feature\Protokoll;

use App\Protokoll\Erfassung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Berechtigungen;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** „Wer und wann“ einheitlich anzeigen, aus Spalten oder dem Änderungsprotokoll (Abgleich „Daten ohne Anzeige“) */
final class ErfassungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Erfassung::vergessen();
    }

    #[Test]
    public function vermerk_mit_person_tag_und_grund(): void
    {
        $user = $this->konto('Erika Vermerk');

        $this->assertSame('Aufgehoben von Erika Vermerk am 03.04.2027: falsches Mitglied',
            Erfassung::vermerk('Aufgehoben', $user->id, '2027-04-03 10:15:00', ' falsches Mitglied '));
        $this->assertSame('am 03.04.2027', Erfassung::vermerk('', null, '2027-04-03'));
        $this->assertSame('Geprüft von Erika Vermerk', Erfassung::vermerk('Geprüft', $user->id));
        $this->assertSame('nur Grund', Erfassung::vermerk('', null, null, 'nur Grund'));
        $this->assertNull(Erfassung::vermerk('Aufgehoben', null, null, '  '));
        $this->assertSame('von Benutzer 999999', Erfassung::vermerk('', 999999), 'gelöschtes Konto');
    }

    #[Test]
    public function aus_dem_protokoll_nur_mit_recht(): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Protokollleserin'));
        $id = DB::transaction(function () use ($user): int {
            Kontext::benutzer($user->id);
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');

            return (int) DB::table('erkennungsregel')->insertGetId(['dokumentklasse' => 'kuendigung', 'stichwort' => 'Testkündigung']);
        });
        DB::transaction(function () use ($user, $id): void {
            Kontext::benutzer($user->id);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            DB::table('erkennungsregel')->where('id', $id)->update(['aktiv' => false]);
        });

        $this->actingAs($user);
        $this->assertSame([], Erfassung::ausProtokoll('erkennungsregel', [$id]), 'ohne „Änderungsprotokoll sehen“ nichts');

        $this->aktiveRolle($user, Rolle::Vorsitz, '2020-01-01');
        app(Berechtigungen::class)->vergessen();
        $alle = Erfassung::ausProtokoll('erkennungsregel', [$id, 0]);
        $this->assertArrayHasKey($id, $alle);
        $stand = $alle[$id];
        $this->assertSame([$user->id, $user->id], [$stand['angelegt_von'], $stand['geaendert_von']]);
        $this->assertNotNull($stand['angelegt_am']);
        $this->assertNotNull($stand['geaendert_am']);

        $gesetzt = Erfassung::gesetzt('erkennungsregel', [$id], 'stichwort');
        $this->assertArrayHasKey($id, $gesetzt);
        $this->assertSame($user->id, $gesetzt[$id]['von'], 'beim Anlegen gesetzt');
    }
}
