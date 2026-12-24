<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Antraege\Antragsstatus;
use App\Filament\Ablauf\Ablaufstand;
use App\Filament\Ablauf\Antragsablauf;
use App\Filament\Ablauf\Schrittzustand;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Baukasten „Ablauf“ (24.11.2026): Zustände der Schrittleiste, der Satz für Vier Augen und die
 * Ansicht, die alle Abläufe teilen.
 */
final class AblaufTest extends TestCase
{
    #[Test]
    public function linear_erledigt_aktuell_offen_und_ende(): void
    {
        $zustaende = fn (Ablaufstand $a): array => array_map(fn ($s) => $s->zustand, $a->schritte);

        $this->assertSame([Schrittzustand::Erledigt, Schrittzustand::Aktuell, Schrittzustand::Offen],
            $zustaende(Ablaufstand::linear(['A', 'B', 'C'], 1)));
        // Jenseits des letzten Schritts ist alles erledigt
        $this->assertSame([Schrittzustand::Erledigt, Schrittzustand::Erledigt, Schrittzustand::Erledigt],
            $zustaende(Ablaufstand::linear(['A', 'B', 'C'], 3)));
        $this->assertNull(Ablaufstand::linear(['A', 'B'], 2)->aktuell());
        // Beendet (verworfen, abgelehnt): ab dem laufenden Schritt entfällt alles
        $this->assertSame([Schrittzustand::Erledigt, Schrittzustand::Entfaellt, Schrittzustand::Entfaellt],
            $zustaende(Ablaufstand::linear(['A', 'B', 'C'], 1, ende: 'Verworfen')));
    }

    #[Test]
    public function vier_augen_satz_ist_ueberall_gleich(): void
    {
        $this->assertSame('Wartet auf Freigabe durch eine zweite Person (nicht Katrin Kühn).', Ablaufstand::wartetAufZweitePerson('Katrin Kühn'));
        $this->assertSame('Wartet auf Freigabe durch eine zweite Person (nicht durch dich, du hast ihn ausgelöst).', Ablaufstand::wartetAufZweitePerson('Katrin Kühn', true));
    }

    #[Test]
    public function ansicht_zeigt_leiste_naechsten_schritt_und_hinweis(): void
    {
        $html = Ablaufstand::linear(['Erstellen', 'Freigeben'], 1, naechster: 'Jetzt freigeben.', wartet: 'Wartet auf X.', hinweis: 'Frist beachten.')
            ->ansicht()->render();
        $this->assertStringContainsString('✓ Erstellen', $html);
        $this->assertStringContainsString('aria-current="step"', $html);
        $this->assertStringContainsString('2. Freigeben', $html);
        $this->assertStringContainsString('Nächster Schritt:</strong> Jetzt freigeben.', $html);
        $this->assertStringContainsString('Wartet auf X.', $html);
        $this->assertStringContainsString('Frist beachten.', $html);
        // Kompakt (in Tabellenzeilen): nur die Leiste
        $kurz = (string) Ablaufstand::linear(['A', 'B'], 0, naechster: 'Nicht zeigen')->kurz();
        $this->assertStringNotContainsString('Nicht zeigen', $kurz);
    }

    #[Test]
    public function jeder_antragsstatus_hat_einen_stand(): void
    {
        foreach (Antragsstatus::cases() as $status) {
            $stand = Antragsablauf::stand($status);
            $this->assertCount(count(Antragsablauf::SCHRITTE), $stand->schritte, $status->value);
            // Offene Anträge haben einen nächsten Schritt, beendete einen Schlusssatz oder sind fertig
            if ($status->offen()) {
                $this->assertNotNull($stand->naechster, $status->value);
            }
        }
        $this->assertNotNull(Antragsablauf::stand(Antragsstatus::Abgelehnt)->ende);
        $this->assertNull(Antragsablauf::stand(Antragsstatus::Abgeschlossen)->aktuell());
    }
}
