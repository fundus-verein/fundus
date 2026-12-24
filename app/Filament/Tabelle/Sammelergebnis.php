<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

/**
 * Was eine Sammelaktion mit den markierten Zeilen getan hat: wie viele erledigt, welche übersprungen und warum. Daraus
 * entsteht eine einzige Meldung statt einer je Zeile (8.12.2026).
 */
final class Sammelergebnis
{
    /** Höchstens so viele Gründe stehen in der Meldung, der Rest als „… und n weitere“ */
    private const int GRUENDE_IN_MELDUNG = 10;

    public int $erledigt = 0;

    /** @var list<array{0: string, 1: string}> je übersprungene Zeile: Bezeichnung und Grund */
    public array $uebersprungen = [];

    /**
     * @param  array{0: string, 1: string}  $einheit  Einzahl und Mehrzahl, z. B. ['Mahnung', 'Mahnungen']
     * @param  string  $verb  Partizip, z. B. „freigegeben“
     */
    public function __construct(
        public readonly array $einheit,
        public readonly string $verb,
    ) {}

    public function erledigt(int $anzahl = 1): void
    {
        $this->erledigt += $anzahl;
    }

    public function uebersprungen(string $bezeichnung, string $grund): void
    {
        $this->uebersprungen[] = [$bezeichnung, $grund];
    }

    public function titel(): string
    {
        return match ($this->erledigt) {
            0 => 'Nichts '.$this->verb,
            1 => '1 '.$this->einheit[0].' '.$this->verb,
            default => $this->erledigt.' '.$this->einheit[1].' '.$this->verb,
        };
    }

    /** Die übersprungenen Zeilen mit Grund, gleiche Gründe zusammengefasst; null, wenn nichts übersprungen wurde */
    public function bericht(): ?string
    {
        if ($this->uebersprungen === []) {
            return null;
        }
        $nachGrund = [];
        foreach ($this->uebersprungen as [$bezeichnung, $grund]) {
            $nachGrund[$grund][] = $bezeichnung;
        }
        $zeilen = [count($this->uebersprungen).' übersprungen:'];
        foreach (array_slice($nachGrund, 0, self::GRUENDE_IN_MELDUNG, true) as $grund => $namen) {
            $zeilen[] = '• '.(count($namen) > 3 ? count($namen).' Zeilen' : implode(', ', $namen)).': '.$grund;
        }
        if (count($nachGrund) > self::GRUENDE_IN_MELDUNG) {
            $zeilen[] = '• … und '.(count($nachGrund) - self::GRUENDE_IN_MELDUNG).' weitere Gründe';
        }

        return implode("\n", $zeilen);
    }
}
