<?php

declare(strict_types=1);

namespace Tests\Unit;

use Filament\Forms\Components\OneTimeCodeInput;
use Filament\Forms\Components\TextInput;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Anmeldecodes: Fokus beim Erscheinen und zentriert (App\Filament\Codeeingabe, 19.11.2026) */
final class CodeeingabeTest extends TestCase
{
    #[Test]
    public function code_feld_bekommt_fokus_und_zentrierung(): void
    {
        $feld = OneTimeCodeInput::make('code');

        // Die Klasse fu-code für die Zentrierung prüft der Bildschirmtest; die Rahmenattribute brauchen ein Formular
        $this->assertStringContainsString('focus()', (string) ($feld->getExtraAlpineAttributes()['x-init'] ?? ''));
    }

    #[Test]
    public function nur_das_feld_fuer_den_wiederherstellungscode_bekommt_den_fokus(): void
    {
        $this->assertStringContainsString('focus()', (string) (TextInput::make('recoveryCode')->getExtraInputAttributes()['x-init'] ?? ''));
        $this->assertArrayNotHasKey('x-init', TextInput::make('nachname')->getExtraInputAttributes());
    }
}
