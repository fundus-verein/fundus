<?php

declare(strict_types=1);

namespace Tests\Feature\Datenbank;

use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Einmal setzbare Abschluss-Spalten (E-37, App\Support\Datenbank\Abschluss), am Beispiel der
 * Löschung einer Bankverbindung: genau einmal setzen, danach fest, sonst nichts ändern, nie löschen,
 * und das Änderungsprotokoll hält den Abschluss fest.
 */
final class AbschlussTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $bankverbindung;

    private int $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->konto('Kasse')->id;
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Berta', 'nachname' => 'Beispiel']);
        Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
        $this->bankverbindung = (int) DB::table('bankverbindung')->insertGetId(['partner_id' => $partner]);
    }

    #[Test]
    public function abschluss_nur_einmal_und_nur_vollstaendig(): void
    {
        // „alle oder keine“ (CHECK)
        $this->scheitert(fn () => DB::table('bankverbindung')->where('id', $this->bankverbindung)->update(['loeschgrund' => 'nur der Grund']));

        DB::table('bankverbindung')->where('id', $this->bankverbindung)
            ->update(['geloescht_am' => DB::raw('now()'), 'geloescht_von' => $this->user, 'loeschgrund' => 'Frist abgelaufen']);
        $this->assertSame('Frist abgelaufen', DB::table('bankverbindung')->where('id', $this->bankverbindung)->value('loeschgrund'));

        // Danach ist der Abschluss fest (Trigger einmal_setzen)
        $this->scheitert(fn () => DB::table('bankverbindung')->where('id', $this->bankverbindung)->update(['loeschgrund' => 'anderer Grund']), 'schon gesetzt');

        $protokoll = DB::table('aenderungsprotokoll')->where('tabelle', 'bankverbindung')->where('datensatz', (string) $this->bankverbindung)
            ->where('aktion', 'UPDATE')->value('neu');
        $this->assertSame('Frist abgelaufen', json_decode((string) $protokoll, true)['loeschgrund'], 'das Protokoll hält den Abschluss fest');
    }

    #[Test]
    public function andere_spalten_und_loeschen_bleiben_verboten(): void
    {
        // Die Anwendung hat UPDATE nur auf die Abschluss-Spalten (E-23)
        $this->scheitert(fn () => DB::table('bankverbindung')->where('id', $this->bankverbindung)->update(['partner_id' => 1]), 'permission denied');
        $this->scheitert(fn () => DB::table('bankverbindung')->where('id', $this->bankverbindung)->delete(), 'permission denied');
    }

    /** @param  \Closure(): mixed  $schritt */
    private function scheitert(\Closure $schritt, string $meldung = ''): void
    {
        try {
            // eigene Transaktion (Sicherungspunkt), damit die Testtransaktion weiterläuft
            DB::transaction($schritt);
            $this->fail('Die Datenbank hätte ablehnen müssen.');
        } catch (QueryException $e) {
            $this->assertStringContainsString($meldung, $e->getMessage());
        }
    }
}
