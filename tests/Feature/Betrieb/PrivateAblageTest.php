<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Die private Ablage hat keine eigene Download-Route (Sicherheitsprüfung 19.11.2026, N5) */
final class PrivateAblageTest extends TestCase
{
    #[Test]
    public function keine_ablage_wird_ueber_eine_route_ausgeliefert(): void
    {
        foreach (array_keys((array) config('filesystems.disks')) as $ablage) {
            $this->assertFalse(Route::has('storage.'.$ablage), "Ablage „{$ablage}“ hat eine Download-Route.");
        }
    }
}
