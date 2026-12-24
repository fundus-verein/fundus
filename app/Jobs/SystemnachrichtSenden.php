<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Kommunikation\Systemnachricht;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Eine Systemmail im Hintergrund verschicken (App\Kommunikation\Systemnachricht::senden). Ist der Mailserver
 * gestört, versucht die Warteschlange es über gut eine Stunde verteilt noch einmal.
 */
final class SystemnachrichtSenden implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> Sekunden bis zum nächsten Versuch */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  view-string  $ansicht  Blade-Ansicht mit dem Text der Mail
     * @param  array<string, mixed>  $daten
     */
    public function __construct(
        public readonly string $an,
        public readonly string $betreff,
        public readonly string $ansicht,
        public readonly array $daten,
        public readonly ?int $partnerId = null,
    ) {}

    public function handle(): void
    {
        Systemnachricht::verschicken($this->an, $this->betreff, $this->ansicht, $this->daten, $this->partnerId);
    }

    public function failed(\Throwable $fehler): void
    {
        // Die Adresse gehört nicht ins Log (DSGVO), der Betreff reicht zum Wiederfinden
        Log::error('Systemmail endgültig nicht zugestellt: '.$this->betreff, ['fehler' => $fehler->getMessage()]);
    }
}
