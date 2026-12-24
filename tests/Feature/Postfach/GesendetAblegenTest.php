<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Jobs\GesendeteMailAblegen;
use App\Postfach\Postfachtreiber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Kopie jeder versendeten Mail im Ordner „Gesendet“ des Vereinspostfachs (Fachkonzept 11.3, 21.11.2026). Daten erfunden. */
final class GesendetAblegenTest extends TestCase
{
    use DatabaseTransactions;

    private SpeicherPostfach $postfach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->postfach = new SpeicherPostfach;
        $this->app->instance(Postfachtreiber::class, $this->postfach);

        // Ein Mailer, der wirklich „versendet“: „array“ und „log“ gelten als nicht eingerichtet, dort gibt es keine Kopie
        config([
            'postfach.host' => 'imap.example.org',
            'postfach.gesendet_ablegen' => true,
            'mail.mailers.versuch' => ['transport' => 'array'],
            'mail.default' => 'versuch',
        ]);
    }

    private function senden(string $betreff = 'Einladung zum Sommerfest'): void
    {
        Mail::raw('Hallo Eva, wir laden ein.', fn (Message $m) => $m->to('eva.versand@example.org')->subject($betreff));
    }

    #[Test]
    public function die_gesendete_mail_liegt_gelesen_im_ordner_gesendet(): void
    {
        $this->travelTo('2026-05-04 10:00');

        $this->senden();

        $this->assertCount(1, $this->postfach->abgelegt['Sent'] ?? []);
        $kopie = $this->postfach->abgelegt['Sent'][0];
        // Genau die Mail, die hinausging: Kopf mit Empfänger, Betreff und Message-ID
        $this->assertStringContainsString('Subject: Einladung zum Sommerfest', $kopie['roh']);
        $this->assertStringContainsString('To: eva.versand@example.org', $kopie['roh']);
        $this->assertMatchesRegularExpression('/^Message-ID: /mi', $kopie['roh']);
        $this->assertSame('2026-05-04 10:00', $kopie['versendet']->format('Y-m-d H:i'));
        $this->assertTrue($this->postfach->geschlossen);
    }

    #[Test]
    public function ausgeschaltet_oder_ohne_postfach_oder_nur_protokoll_gibt_es_keine_kopie(): void
    {
        Queue::fake();

        config(['postfach.gesendet_ablegen' => false]);
        $this->senden();
        config(['postfach.gesendet_ablegen' => true, 'postfach.host' => null]);
        $this->senden();
        config(['postfach.host' => 'imap.example.org', 'mail.default' => 'array']);
        $this->senden();

        Queue::assertNothingPushed();
    }

    #[Test]
    public function scheitert_die_ablage_bleibt_der_versand_gueltig_und_die_ablage_wird_wiederholt(): void
    {
        Queue::fake();

        $this->senden();

        // Der Versand selbst ist durch: Die Mail ist beim Mailer, die Ablage steht als eigener Auftrag an
        Queue::assertPushed(GesendeteMailAblegen::class, 1);
        $auftrag = null;
        Queue::assertPushed(GesendeteMailAblegen::class, function (GesendeteMailAblegen $a) use (&$auftrag): bool {
            $auftrag = $a;

            return true;
        });
        $this->assertInstanceOf(GesendeteMailAblegen::class, $auftrag);
        $this->assertSame(5, $auftrag->tries);

        // Postfach gestört: Der Auftrag wirft, damit die Warteschlange ihn wiederholt, und schließt die Verbindung
        $this->postfach->ablegenScheitert = new \RuntimeException('Postfach nicht erreichbar');
        try {
            $auftrag->handle($this->postfach);
            $this->fail('Die Ablage hätte scheitern sollen.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Postfach nicht erreichbar', $e->getMessage());
        }
        $this->assertTrue($this->postfach->geschlossen);

        // Endgültig gescheitert: ins Log mit Message-ID, ohne Empfängeradresse (DSGVO)
        Log::shouldReceive('error')->once()->withArgs(fn (string $text): bool => str_contains($text, 'nicht im Postfach abgelegt: <')
            && ! str_contains($text, 'eva.versand@example.org'));
        $auftrag->failed(new \RuntimeException('Postfach nicht erreichbar'));
    }

    #[Test]
    public function ohne_ordner_gesendet_nennt_der_fehler_die_einstellung(): void
    {
        $this->postfach->ordnerGesendet = null;
        Queue::fake();
        $this->senden();

        Queue::assertPushed(GesendeteMailAblegen::class, function (GesendeteMailAblegen $a): bool {
            $this->expectExceptionMessage('Ordner „Gesendet“');
            $a->handle($this->postfach);

            return true;
        });
    }
}
