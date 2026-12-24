<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Ablage\Exportanforderungen;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Vereins-Export im Hintergrund bauen (18.4 a). Verschlüsselt in der Warteschlange, weil der Auftrag das Kennwort trägt. */
final class VereinsexportErstellen implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(private readonly int $id, #[\SensitiveParameter] private readonly string $kennwort) {}

    public function handle(Exportanforderungen $anforderungen): void
    {
        $anforderungen->erstellen($this->id, $this->kennwort);
    }
}
