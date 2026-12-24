<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Zwischenablage;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Hochgeladene Dateien: nach dem Schritt weg, außer der Dialog bleibt für eine Korrektur offen */
final class ZwischenablageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function hochgeladen(string $name): string
    {
        Storage::disk('local')->put(Zwischenablage::ORDNER.'/'.$name, 'Inhalt');

        return Zwischenablage::ORDNER.'/'.$name;
    }

    #[Test]
    public function nach_erfolg_und_nach_fehler_ist_die_datei_weg(): void
    {
        $datei = $this->hochgeladen('a.pdf');
        $this->assertSame('ok', Zwischenablage::mitDatei(['datei' => $datei], fn (string $pfad, string $name): string => 'ok'));
        $this->assertFalse(Storage::disk('local')->exists($datei));

        $datei = $this->hochgeladen('b.pdf');
        try {
            Zwischenablage::mitDatei(['datei' => $datei], fn () => throw new \DomainException('abgelehnt'));
            $this->fail('Die Ablehnung hätte durchkommen müssen.');
        } catch (\DomainException) {
            $this->assertFalse(Storage::disk('local')->exists($datei));
        }
    }

    #[Test]
    public function bleibt_der_dialog_offen_bleibt_die_datei_fuer_den_naechsten_versuch(): void
    {
        $datei = $this->hochgeladen('c.pdf');
        try {
            Zwischenablage::mitDatei(['datei' => $datei], fn () => throw new Halt);
            $this->fail('Halt hätte durchkommen müssen.');
        } catch (Halt) {
            $this->assertTrue(Storage::disk('local')->exists($datei));
        }

        // Zweiter Versuch mit derselben Datei klappt, danach ist sie weg
        Zwischenablage::mitDatei(['datei' => $datei], fn (string $pfad): bool => is_file($pfad) ?: throw new \LogicException('Datei fehlt'));
        $this->assertFalse(Storage::disk('local')->exists($datei));
    }

    #[Test]
    public function liegengebliebene_dateien_aelter_als_ein_tag_werden_weggeraeumt(): void
    {
        $alt = $this->hochgeladen('alt.pdf');
        touch(Storage::disk('local')->path($alt), time() - 2 * 24 * 3600);
        $frisch = $this->hochgeladen('frisch.pdf');

        Zwischenablage::mitDatei(['datei' => $this->hochgeladen('jetzt.pdf')], fn (): bool => true);

        $this->assertFalse(Storage::disk('local')->exists($alt));
        $this->assertTrue(Storage::disk('local')->exists($frisch), 'Eine frische Datei kann zu einem offenen Dialog gehören.');
    }
}
