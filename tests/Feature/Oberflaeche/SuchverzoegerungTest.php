<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use Filament\Forms\Components\Select;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Auswahlfelder suchen zügig (25.11.2026); die Vorgabe von Filament ist eine Sekunde. */
final class SuchverzoegerungTest extends TestCase
{
    #[Test]
    public function auswahlfelder_warten_200_millisekunden(): void
    {
        $this->assertSame(200, Select::make('x')->searchable()->getSearchDebounce());
    }
}
