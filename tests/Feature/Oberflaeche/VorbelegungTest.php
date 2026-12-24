<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * ->fillForm([...]) lässt alle ->default()-Werte eines Dialogs leer, sobald es Daten bekommt (auch []).
 * Darum füllen alle Dialoge mit ->vorbelegen() (App\Filament\Vorbelegung), das erst die Vorschläge der
 * Felder setzt und dann die übergebenen Werte. Dieser Test liest den Quelltext, damit kein neuer Dialog
 * wieder ->fillForm() nimmt. Dass die Vorschläge ankommen, prüft MitgliedschaftOberflaecheTest
 * (schritt_dialoge_zeigen_ihre_vorschlaege).
 */
final class VorbelegungTest extends TestCase
{
    #[Test]
    public function kein_dialog_fuellt_mit_fill_form(): void
    {
        $treffer = [];
        $vorbelegt = 0;
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'), FilesystemIterator::SKIP_DOTS));
        foreach ($dateien as $datei) {
            /** @var SplFileInfo $datei */
            if ($datei->getExtension() !== 'php') {
                continue;
            }
            $inhalt = (string) file_get_contents($datei->getPathname());
            $vorbelegt += substr_count($inhalt, '->vorbelegen(');
            foreach (explode("\n", $inhalt) as $nr => $zeile) {
                // Kommentare (etwa die Erklärung in Vorbelegung) zählen nicht
                if (str_contains($zeile, '->fillForm(') && ! str_starts_with(ltrim($zeile), '*') && ! str_starts_with(ltrim($zeile), '//')) {
                    $treffer[] = str_replace(base_path().'/', '', $datei->getPathname()).':'.($nr + 1);
                }
            }
        }

        // Schutz gegen einen Test, der nichts mehr findet (etwa nach einem Umbau der Schreibweise)
        $this->assertGreaterThan(100, $vorbelegt, 'Der Test findet kaum noch ->vorbelegen(); liest er noch richtig?');
        $this->assertSame([], $treffer, '->fillForm() verliert die ->default()-Werte; bitte ->vorbelegen() nehmen.');
    }
}
