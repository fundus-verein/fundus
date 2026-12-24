<?php

declare(strict_types=1);

namespace Tests\Unit\Lastschrift;

use App\Lastschrift\Bankarbeitstage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** TARGET2-Kalender für Einzugstermine (Fachkonzept 8.1) */
final class BankarbeitstageTest extends TestCase
{
    #[Test]
    public function wochenende_und_bankfeiertage_sind_keine_bankarbeitstage(): void
    {
        // Ostern 2027 am 28.03.: Karfreitag 26.03., Ostermontag 29.03.
        foreach (['2027-01-01', '2027-03-26', '2027-03-29', '2027-05-01', '2027-12-25', '2027-12-26', '2026-12-05', '2026-12-06'] as $tag) {
            $this->assertFalse(Bankarbeitstage::ist($tag), $tag);
        }
        // Regionale Feiertage zählen für SEPA nicht (Fronleichnam, Tag der Deutschen Einheit, Heiligabend)
        foreach (['2027-05-27', '2026-10-02', '2026-12-24', '2026-12-07'] as $tag) {
            $this->assertTrue(Bankarbeitstage::ist($tag), $tag);
        }
        $this->assertSame('2026-12-28', Bankarbeitstage::abHeute('2026-12-25'));
    }

    #[Test]
    public function vorlauf_zaehlt_nur_bankarbeitstage(): void
    {
        // Einzug Montag 04.01.2027 mit zwei Tagen Vorlauf: Neujahr zählt nicht, also Mittwoch 30.12.
        $this->assertSame('2026-12-30', Bankarbeitstage::spaetesteEinreichung('2027-01-04', 2));
        // Heute 23.12.2026: 24.12. ginge nur mit Einreichung am 22.12.; die Feiertage überspringen, frühestens Montag 28.12.
        $this->assertSame('2026-12-28', Bankarbeitstage::fruehesterTermin('2026-12-23', 2));
        $this->assertSame('2026-12-24', Bankarbeitstage::fruehesterTermin('2026-12-23', 1));
    }
}
