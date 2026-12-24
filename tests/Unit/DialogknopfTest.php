<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Filament\Dialogknopf;
use Filament\Actions\Action;
use Filament\Support\Enums\Alignment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Knöpfe unter Dialogen sagen, was passiert (Audit 22.12.2026, N12) */
final class DialogknopfTest extends TestCase
{
    /** @return list<array{string, string}> */
    public static function worte(): array
    {
        return [
            ['Freigeben', 'Freigeben'], ['Ablehnen …', 'Ablehnen'], ['Ändern ab …', 'Ändern'], ['Rolle anlegen', 'Rolle anlegen'],
            ['anderes Datum …', 'Anderes Datum'], ['Geschäftsjahr: 2026', 'Anzeigen'], ['', 'Speichern'],
        ];
    }

    #[Test]
    #[DataProvider('worte')]
    public function wort_kommt_aus_dem_namen_der_aktion(string $name, string $wort): void
    {
        $this->assertSame($wort, Dialogknopf::wort($name));
    }

    #[Test]
    public function rueckfrage_und_formular_haben_dieselbe_reihenfolge(): void
    {
        foreach ([Action::make('a')->label('Freigeben')->requiresConfirmation(), Action::make('b')->label('Freigeben')->schema([])] as $aktion) {
            $this->assertSame(Alignment::Start, $aktion->getModalFooterActionsAlignment());
            $this->assertSame('Freigeben', $aktion->getModalSubmitActionLabel());
            $this->assertSame('Abbrechen', $aktion->getModalCancelActionLabel());
            $this->assertSame(['submit', 'cancel'], array_keys($aktion->getModalFooterActions()));
        }
        $this->assertSame('Speichern', Action::make('c')->label('Anwesenheit')->modalSubmitActionLabel('Speichern')->getModalSubmitActionLabel());
        $endgueltig = Action::make('d')->label('Festschreiben')->color('success')->requiresConfirmation()->endgueltig();
        $this->assertSame('danger', $endgueltig->getModalSubmitAction()?->getColor());
        $this->assertSame('success', $endgueltig->getColor());
    }

    /** Ohne Beschreibung stünde dort Filaments „Sind Sie sicher, dass Sie dies tun möchten?“ */
    #[Test]
    public function jede_rueckfrage_nennt_die_folge(): void
    {
        $ohne = $doppelt = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Filament'), \FilesystemIterator::SKIP_DOTS)) as $datei) {
            $quelle = (string) preg_replace('~^\s*(?://|\*|/\*).*$~m', '', (string) file_get_contents((string) $datei));
            // Eine Aktion reicht von ihrem make() bis zum nächsten
            foreach (preg_split('/(?=\b(?:Bulk)?Action::make\(|\bSammelaktion::(?:jeZeile|fuerAlle)\()/', $quelle) ?: [] as $aktion) {
                if (str_contains($aktion, '->requiresConfirmation(') && ! str_contains($aktion, 'modalDescription(')) {
                    $ohne[] = basename((string) $datei).': '.mb_substr(trim($aktion), 0, 60);
                }
                if (str_contains($aktion, '->endgueltig(') && str_contains($aktion, '->modalSubmitAction(')) {
                    $doppelt[] = basename((string) $datei).': '.mb_substr(trim($aktion), 0, 60);
                }
            }
        }
        $this->assertSame([], $doppelt, 'endgueltig() ersetzt modalSubmitAction() und hebt dessen Sperre auf; dort ->color(\'danger\').');
        $this->assertSame([], $ohne, 'Rückfragen brauchen ->modalDescription() mit der Folge.');
    }
}
