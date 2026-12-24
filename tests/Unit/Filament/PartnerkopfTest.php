<?php

declare(strict_types=1);

namespace Tests\Unit\Filament;

use App\Filament\Seiten\Mitglieder\Partnerkopf;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnertyp;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Reiter der Partneransicht je nach Recht, alte Reiter aus Links, ohne Datenbank (Audit B-13) */
final class PartnerkopfTest extends TestCase
{
    /**
     * Daten wie aus PartnerAnsicht::getViewData; null heißt „darf das nicht sehen“.
     *
     * @param  array<string, mixed>  $anders
     * @return array<string, mixed>
     */
    private static function daten(array $anders = []): array
    {
        return [
            'tag' => '2027-03-01',
            'typ' => Partnertyp::Organisation,
            'gruppen' => [],
            'mehrfach' => [
                ['gruppe' => Merkmalsgruppe::Anschrift, 'anker' => []],
                ['gruppe' => Merkmalsgruppe::Email, 'anker' => []],
                ['gruppe' => Merkmalsgruppe::Telefon, 'anker' => []],
            ],
            'mitgliedschaften' => [],
            'dokumente' => null,
            'bankverbindungen' => null,
            'mandate' => null,
            'beitraege' => null,
            'konto' => null,
            ...$anders,
        ];
    }

    #[Test]
    public function reiter_fehlen_ohne_recht_und_zeigen_anzahlen(): void
    {
        // Stammdaten, Mitgliedschaft und Beiträge & Bank stehen zusammen in der Übersicht (26.11.2026)
        $this->assertSame(['uebersicht', 'kommunikation'], array_keys(Partnerkopf::reiter(self::daten())));

        $reiter = Partnerkopf::reiter(self::daten(['bankverbindungen' => [], 'dokumente' => [new \stdClass, new \stdClass], 'aenderungen' => collect()]));
        $this->assertSame(['uebersicht', 'kommunikation', 'dokumente', 'aenderungen'], array_keys($reiter));
        $this->assertSame('Übersicht', $reiter['uebersicht']['titel']);
        $this->assertSame('2', $reiter['dokumente']['zusatz']);
    }

    #[Test]
    public function fruehere_reiter_aus_alten_links_oeffnen_die_uebersicht(): void
    {
        foreach (['stammdaten', 'mitgliedschaft', 'beitraege'] as $alt) {
            $this->assertSame('uebersicht', Partnerkopf::reiterAusAdresse($alt));
        }
        $this->assertSame('kommunikation', Partnerkopf::reiterAusAdresse('kommunikation'));
    }
}
