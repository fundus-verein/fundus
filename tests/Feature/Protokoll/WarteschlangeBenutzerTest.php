<?php

declare(strict_types=1);

namespace Tests\Feature\Protokoll;

use App\Jobs\VersandWelle;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\WarteschlangeBenutzer;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Queue;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Backlog 3, Teil A: Ein Job schreibt im Änderungsprotokoll unter dem Benutzer, der ihn ausgelöst hat.
 */
final class WarteschlangeBenutzerTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Kontext::benutzer(null);
        parent::tearDown();
    }

    /**
     * Nutzlast, wie die Warteschlange sie beim Anlegen eines Jobs baut
     *
     * @return array<string, mixed>
     */
    private function nutzlast(): array
    {
        $queue = new SyncQueue;
        $bauen = \Closure::bind(fn (object $job): string => $this->createPayload($job, 'sync'), $queue, Queue::class);

        return json_decode($bauen(new VersandWelle), true);
    }

    /** Der Benutzer im Protokollkontext; über eine Methode gelesen, damit die Analyse ihn nicht als festen Wert behandelt */
    private function aktuell(): ?int
    {
        return Kontext::benutzerId();
    }

    /**
     * @param  array<string, mixed>  $nutzlast
     */
    private function job(array $nutzlast): Job
    {
        $job = $this->createStub(Job::class);
        $job->method('payload')->willReturn($nutzlast);

        return $job;
    }

    #[Test]
    public function der_job_nimmt_den_benutzer_des_anlegens_mit(): void
    {
        Kontext::benutzer(7);
        $this->assertSame(7, $this->nutzlast()[WarteschlangeBenutzer::FELD]);

        Kontext::benutzer(null);
        $this->assertArrayNotHasKey(WarteschlangeBenutzer::FELD, $this->nutzlast(), 'Ohne Benutzer (Zeitplan, Konsole) steht nichts in der Nutzlast');
    }

    #[Test]
    public function der_arbeiter_setzt_den_benutzer_und_stellt_danach_den_alten_wieder_her(): void
    {
        // Der Arbeiter hat keinen Benutzer, der Job trägt die 7
        Kontext::benutzer(null);
        $job = $this->job([WarteschlangeBenutzer::FELD => 7]);

        Event::dispatch(new JobProcessing('database', $job));
        $this->assertSame(7, $this->aktuell());
        $this->assertSame('7', DB::scalar("select current_setting('fundus.benutzer_id', true)"));

        Event::dispatch(new JobProcessed('database', $job));
        $this->assertNull($this->aktuell());
    }

    #[Test]
    public function mit_der_synchronen_warteschlange_gilt_danach_wieder_der_benutzer_der_anfrage(): void
    {
        Kontext::benutzer(3);
        $job = $this->job([]);   // ohne Benutzer in der Nutzlast: der Job läuft als „System“

        Event::dispatch(new JobProcessing('sync', $job));
        $this->assertNull($this->aktuell());

        // Fehler und Ende melden sich beide; nur das erste stellt zurück
        Event::dispatch(new JobFailed('sync', $job, new \RuntimeException('Fehler')));
        $nachFehler = $this->aktuell();
        Event::dispatch(new JobProcessed('sync', $job));
        $this->assertSame([3, 3], [$nachFehler, $this->aktuell()]);
    }
}
